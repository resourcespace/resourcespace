<?php

/**
 * Validate setup values before saving them or starting a worker.
 *
 * @param array $settings Plugin configuration keyed by variable name.
 * @return bool Whether all settings have safe, usable types and ranges.
 */
function video_scene_valid_config(array $settings): bool
{
    global $video_scene_python;

    foreach (['threshold', 'api_key', 'model', 'timeout', 'audio', 'prompt', 'audio_overlap'] as $name) {
        $value = $settings['video_scene_' . $name] ?? null;
        if (!is_scalar($value)) {
            return false;
        }
    }
    if (
        array_key_exists('video_scene_python', $settings)
        && $settings['video_scene_python'] !== $video_scene_python
    ) {
        return false;
    }
    $field = $settings['video_scene_search_field'] ?? '';
    if (
        !in_array($field, ['', '0', 0], true)
        && (filter_var($field, FILTER_VALIDATE_INT) === false || !video_scene_searchable_field((int) $field))
    ) {
        return false;
    }
    $python = (string) $video_scene_python;
    return is_file($python)
        && is_executable($python)
        && realpath($python) !== false
        && ($python[0] === '/' || preg_match('/^[A-Za-z]:[\\\\\/]/', $python))
        && is_numeric($settings['video_scene_threshold'])
        && $settings['video_scene_threshold'] > 0
        && $settings['video_scene_threshold'] < 1
        && filter_var($settings['video_scene_timeout'], FILTER_VALIDATE_INT) !== false
        && $settings['video_scene_timeout'] >= 60
        && $settings['video_scene_timeout'] <= 86400
        && preg_match('/^[a-zA-Z0-9._-]{1,100}$/D', $settings['video_scene_model'])
        && strlen($settings['video_scene_api_key']) <= 512
        && !preg_match('/[\x00-\x20\x7f]/', $settings['video_scene_api_key'])
        && trim($settings['video_scene_prompt']) !== ''
        && strlen($settings['video_scene_prompt']) <= 8000
        && filter_var($settings['video_scene_audio_overlap'], FILTER_VALIDATE_INT) !== false
        && $settings['video_scene_audio_overlap'] >= 0
        && $settings['video_scene_audio_overlap'] <= 30
        && in_array((string) $settings['video_scene_audio'], ['', '0', '1'], true);
}

/**
 * Identify a readable original video using ResourceSpace's configured video extensions.
 *
 * @param int $ref Resource reference.
 * @param bool $verify Read the bytes again at publication boundaries, even on a cache hit.
 * @return array Empty when absent, changing or unsupported, otherwise resource, path and content signature.
 */
function video_scene_source(int $ref, bool $verify = false): array
{
    global $ffmpeg_supported_extensions, $ffmpeg_audio_extensions;

    $resource = $ref > 0 ? get_resource_data($ref, false) : false;
    if (
        !$resource
        || !in_array(strtolower((string) $resource['file_extension']), $ffmpeg_supported_extensions, true)
        || in_array(strtolower((string) $resource['file_extension']), $ffmpeg_audio_extensions, true)
    ) {
        return [];
    }
    // Recheck staticsync paths after a replacement, including within a long-running worker.
    unset($GLOBALS['get_resource_path_fpcache'][$ref]);
    $path = get_resource_path($ref, true, '', false, $resource['file_extension']);
    clearstatcache(true, $path);
    $stat = is_readable($path) && is_file($path) ? stat($path) : false;
    if ($stat === false) {
        return [];
    }
    // A stat change invalidates the digest cache, not the captions. ResourceSpace's optional
    // file_checksum may cover only part of the file and can be populated after publication.
    $stamp = static fn(array $info): string => hash('sha256', serialize([
        $path, $info['dev'], $info['ino'], $info['size'], $info['mtime'], $info['ctime'],
    ]));
    $file_stamp = $stamp($stat);
    $signature = $verify ? '' : ps_value(
        'SELECT content_hash AS value FROM resource_scene_source WHERE resource = ? AND file_stamp = ?',
        ['i', $ref, 's', $file_stamp],
        ''
    );
    if ($signature === '') {
        $signature = hash_file('sha256', $path);
        clearstatcache(true, $path);
        $after = is_file($path) ? stat($path) : false;
        if (!$signature || !$after || $stamp($after) !== $file_stamp) {
            return [];
        }
        // PHP stat timestamps have one-second resolution. Do not cache while a same-second
        // rewrite could still have the same inode, size and timestamps.
        if ($stat['ctime'] < time()) {
            ps_query(
                'INSERT INTO resource_scene_source (resource, file_stamp, content_hash) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE file_stamp = VALUES(file_stamp), content_hash = VALUES(content_hash)',
                ['i', $ref, 's', $file_stamp, 's', $signature]
            );
        }
    }
    return ['resource' => $resource, 'path' => $path, 'signature' => $signature];
}

/**
 * Remove previously exported captions when an original changes, before a queued job can fail or be delayed.
 * Leave unrelated values alone if the configured destination changed since the last export.
 *
 * @param int $ref Resource being replaced.
 * @param string $signature The current original, or an empty string when discarding all rows after upload.
 * @return void Logs failures when the uploader cannot clear the old field.
 */
function video_scene_clear_previous_field(int $ref, string $signature = ''): void
{
    $field = (int) $GLOBALS['video_scene_search_field'];
    if (!$field) {
        return;
    }
    $old = ps_array(
        "SELECT description AS value FROM resource_scene
         WHERE resource = ? AND description <> '' AND (source_signature IS NULL OR source_signature <> ?)
         ORDER BY start_frame, ref",
        ['i', $ref, 's', $signature]
    );
    if (!$old || !video_scene_searchable_field($field)) {
        return;
    }
    $node = get_resource_nodes($ref, $field, true)[0] ?? null;
    if ($node && $node['name'] === trim(implode("\n", $old))) {
        if (!get_edit_access($ref) || !update_field($ref, $field, '', log: false)) {
            video_scene_log("Could not clear previous scene text in field #{$field} on resource #{$ref}.");
        }
    }
}

/**
 * Queue one scene job per original version, suppressing queued/running duplicates.
 *
 * @param int $ref Resource reference, supplied by a successful upload/preview hook.
 * @param array|null $source Original already checked by the upload hook.
 * @return void
 */
function video_scene_queue(int $ref, ?array $source = null): void
{
    global $lang, $userref;

    $source ??= video_scene_source($ref);
    if ($source === []) {
        return;
    }
    video_scene_clear_previous_field($ref, $source['signature']);
    $code = 'video_scene_' . $ref . '_' . $source['signature'];
    foreach (job_queue_get_jobs('video_scene', -1, '', $code) as $job) {
        if (in_array((int) $job['status'], [STATUS_ACTIVE, STATUS_INPROGRESS], true)) {
            return;
        }
    }
    job_queue_add(
        'video_scene',
        ['resource' => $ref, 'signature' => $source['signature']],
        (int) ($userref ?? 0) > 0 ? $userref : (int) $source['resource']['created_by'],
        '',
        $lang['video_scene_job_success'],
        $lang['video_scene_job_failure'],
        $code
    );
}

/**
 * Queue scene analysis after original video preview creation.
 *
 * @param int $ref Resource reference.
 * @param int $alternative Alternative reference; -1 represents the original.
 * @return void
 */
function video_scene_on_preview_creation(int $ref, int $alternative): void
{
    if ($alternative === -1) {
        video_scene_queue($ref);
    }
}

/**
 * Keep unverified captions outside all scene display, editing and indexing paths. Administrators
 * can recover them by resource and original frame range without linking them to another video.
 *
 * @param int $ref Resource whose old scene rows are about to be removed.
 * @param string $signature Verified content digest, or empty if there is no current video.
 */
function video_scene_archive_captions(int $ref, string $signature): void
{
    ps_query(
        "INSERT INTO resource_scene_recovery
             (scene, resource, start_frame, end_frame, start_time, end_time,
              description, manual_description, source_signature)
         SELECT ref, resource, start_frame, end_frame, start_time, end_time,
                description, manual_description, source_signature
         FROM resource_scene WHERE resource = ? AND (source_signature IS NULL OR source_signature <> ?)
             AND (manual_description = 1 OR description <> '')
         ON DUPLICATE KEY UPDATE description = VALUES(description), manual_description = VALUES(manual_description)",
        ['i', $ref, 's', $signature]
    );
}

/**
 * Queue uploaded videos and keep previous rows until publication can reconcile their captions.
 *
 * @param int $resource_ref Uploaded resource reference.
 * @return void
 */
function video_scene_on_upload(int $resource_ref): void
{
    $source = video_scene_source($resource_ref);
    if ($source) {
        video_scene_queue($resource_ref, $source);
        return;
    }
    // Replacement with a non-video will never run the scene worker.
    video_scene_clear_previous_field($resource_ref);
    $resource = get_resource_data($resource_ref, false);
    if ($resource) {
        video_scene_remove_scene_files($resource_ref, $resource['file_extension']);
    }
    video_scene_archive_captions($resource_ref, '');
    ps_query('DELETE FROM resource_scene WHERE resource = ?', ['i', $resource_ref]);
    ps_query('DELETE FROM resource_scene_source WHERE resource = ?', ['i', $resource_ref]);
}

/**
 * Remove scene data when a resource is permanently deleted.
 *
 * @param int $resource_ref Resource reference.
 * @return void
 */
function video_scene_delete_resource(int $resource_ref, array $resource = []): void
{
    $resource = $resource ?: (get_resource_data($resource_ref, false) ?: []);
    if (isset($resource['file_extension'])) {
        video_scene_remove_scene_files($resource_ref, $resource['file_extension']);
    }
    ps_query('DELETE FROM resource_scene_recovery WHERE resource = ?', ['i', $resource_ref]);
    ps_query('DELETE FROM resource_scene_source WHERE resource = ?', ['i', $resource_ref]);
    ps_query('DELETE FROM resource_scene WHERE resource = ?', ['i', $resource_ref]);
}

/**
 * Get the scrambled preview-storage path for a scene thumbnail.
 *
 * @param int  $resource_ref Resource reference.
 * @param int  $scene        Scene reference.
 * @param bool $generate     Create the preview storage directory if needed.
 * @return string Physical path. The compound extension keeps the file outside download.php's size lookup.
 */
function video_scene_thumbnail_path(int $resource_ref, int $scene, bool $generate = false): string
{
    return get_resource_path($resource_ref, true, 'video_scene_' . $scene, $generate, 'scene') . '.jpg';
}

/**
 * Remove files belonging to stored scene rows.
 *
 * @param int    $resource_ref Resource reference.
 * @param string $extension    Original resource file extension.
 * @param ?array $rows         Scene references to remove, or null to load the current scenes.
 * @return void
 */
function video_scene_remove_scene_files(int $resource_ref, string $extension, ?array $rows = null): void
{
    $rows ??= ps_query('SELECT ref FROM resource_scene WHERE resource = ?', ['i', $resource_ref]);
    $original_path = get_resource_path($resource_ref, true, '', false, $extension);
    $directory = dirname($original_path);
    foreach ($rows as $row) {
        $scene = (int) $row['ref'];
        $legacy_path = $directory . '/scene_' . $scene . '.jpg';
        foreach ([video_scene_thumbnail_path($resource_ref, $scene), $legacy_path] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}

/**
 * Serve a stored scene thumbnail after applying resource and share permissions.
 *
 * @return void
 */
function video_scene_serve_thumbnail(): void
{
    global $plugins, $pagename, $access, $internal_share_access;

    $ref = (int) getval('ref', 0, true);
    $scene = (int) getval('scene', 0, true);
    if (!in_array('video_scenes', $plugins, true)) {
        http_response_code(404);
        exit();
    }
    $resource = $ref > 0 ? get_resource_data($ref) : false;
    $internal_share_access = internal_share_access();
    if ($resource) {
        resource_type_config_override($resource['resource_type']);
    }
    $access = $resource ? get_resource_access($resource) : RESOURCE_ACCESS_INVALID_REQUEST;
    $pagename = 'view';
    if (!$resource || $scene <= 0 || !video_scene_can_view($resource) || check_use_watermark('', $ref)) {
        http_response_code(403);
        exit();
    }
    $source = video_scene_source($ref);
    if (
        !$source
        || !ps_value(
            'SELECT ref AS value FROM resource_scene WHERE ref = ? AND resource = ? AND source_signature = ?',
            ['i', $scene, 'i', $ref, 's', $source['signature']],
            0
        )
    ) {
        http_response_code(404);
        exit();
    }
    $thumbnail_path = video_scene_thumbnail_path($ref, $scene);
    if (!is_file($thumbnail_path)) {
        // Move thumbnails created by earlier versions when an authorised viewer requests them.
        $legacy_path = dirname($source['path']) . '/scene_' . $scene . '.jpg';
        if (is_file($legacy_path) && !is_link($legacy_path) && filesize($legacy_path) <= 65536) {
            $previous_error_mode = $GLOBALS['use_error_exception'] ?? null;
            $thumbnail_path = video_scene_thumbnail_path($ref, $scene, true);
            $GLOBALS['use_error_exception'] = true;
            try {
                rename($legacy_path, $thumbnail_path);
            } catch (Exception $error) {
                if (!is_file($thumbnail_path)) {
                    debug('video_scenes: Could not migrate thumbnail for scene ' . $scene);
                    $thumbnail_path = $legacy_path;
                }
            } finally {
                $GLOBALS['use_error_exception'] = $previous_error_mode;
            }
        }
    }
    $thumbnail_directory = realpath(dirname($thumbnail_path));
    $resolved_thumbnail = realpath($thumbnail_path);
    if (
        $thumbnail_directory === false
        || $resolved_thumbnail === false
        || dirname($resolved_thumbnail) !== $thumbnail_directory
        || !is_file($resolved_thumbnail)
        || !is_readable($resolved_thumbnail)
        || filesize($resolved_thumbnail) > 65536
    ) {
        http_response_code(404);
        exit();
    }
    header('Content-Type: image/jpeg');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('Content-Length: ' . filesize($resolved_thumbnail));
    readfile($resolved_thumbnail);
}

/**
 * Check that a configured destination supports ordinary keyword searches.
 *
 * @param int $field Metadata field reference.
 * @return bool Whether this user can write the indexed text field.
 */
function video_scene_searchable_field(int $field): bool
{
    $info = get_resource_type_field($field);
    return $info && in_array($info['type'], $GLOBALS['TEXT_FIELD_TYPES'])
        && !empty($info['keywords_index']) && empty($info['complete_index'])
        && metadata_field_edit_access($field);
}

/**
 * Check whether the field audience can include viewers barred from previews of this type.
 * A download quota or a conditional preview grant cannot protect an ordinary metadata field.
 *
 * @param int $field Dedicated caption field.
 * @param int $type Resource type being indexed.
 * @return bool True only when groups with preview restrictions cannot read this field.
 */
function video_scene_field_audience_allowed(int $field, int $type): bool
{
    global $global_permissions, $global_permissions_mask, $sizes_always_allowed;

    if (
        !in_array('pre', $sizes_always_allowed, true)
        && !ps_value('SELECT allow_restricted AS value FROM preview_size WHERE id = ?', ['s', 'pre'], 0, 'schema')
    ) {
        return false;
    }

    $groups = ps_query(
        "SELECT g.download_limit,
                IF(FIND_IN_SET('permissions', g.inherit_flags) AND p.permissions IS NOT NULL,
                   p.permissions, g.permissions) AS permissions
           FROM usergroup g LEFT JOIN usergroup p ON p.ref = g.parent",
        [],
        'usergroup'
    );
    $defaults = explode(',', trim($global_permissions ?? ''));
    $mask = explode(',', trim($global_permissions_mask ?? ''));
    foreach ($groups as $group) {
        $permissions = array_diff(array_merge($defaults, explode(',', trim($group['permissions'] ?? ''))), $mask);
        if (
            !in_array("f-{$field}", $permissions, true)
            && array_intersect(['f*', "f{$field}"], $permissions)
            && ($group['download_limit'] > 0
                || array_intersect(["T{$type}", "T{$type}_pre", "X{$type}_pre"], $permissions))
        ) {
            return false;
        }
    }
    return true;
}

/**
 * Rebuild the dedicated field from verified descriptions in playback order.
 *
 * @param int $ref Resource reference.
 * @param bool $backfill Refresh values previously indexed with a character limit.
 * @return bool Whether the field was synchronised or disabled.
 */
function video_scene_sync_field(int $ref, bool $backfill = false): bool
{
    $field = (int) $GLOBALS['video_scene_search_field'];
    if (!$field) {
        return true;
    }
    $source = video_scene_source($ref);
    if (!$source || !video_scene_searchable_field($field) || !video_scene_can_edit($source['resource'])) {
        return false;
    }
    $text = trim(implode("\n", ps_array(
        "SELECT description AS value FROM resource_scene
         WHERE resource = ? AND source_signature = ? AND description <> '' ORDER BY start_frame, ref",
        ['i', $ref, 's', $source['signature']]
    )));
    if ($text !== '' && !video_scene_field_audience_allowed($field, (int) $source['resource']['resource_type'])) {
        return false;
    }
    if (!update_field($ref, $field, $text)) {
        return false;
    }
    if (!$backfill || mb_strlen($text) <= $GLOBALS['node_keyword_index_chars']) {
        return true;
    }

    // A final word truncated by the old limit can have the same keyword count as the full text.
    // Lock and rebuild the actual destination node, including when another resource already uses it.
    if (!db_begin_transaction('scene_reindex', true)) {
        return false;
    }
    try {
        $nodes = ps_query(
            'SELECT n.ref, n.name, n.resource_type_field FROM node n JOIN resource_node rn ON rn.node = n.ref
             WHERE rn.resource = ? AND n.resource_type_field = ? FOR UPDATE',
            ['i', $ref, 'i', $field]
        );
        if (count($nodes) !== 1 || $nodes[0]['name'] !== $text) {
            db_rollback_transaction('scene_reindex', true);
            return false;
        }
        remove_all_node_keyword_mappings($nodes[0]['ref']);
        if (!add_node_keyword_mappings($nodes[0], null) || !db_end_transaction('scene_reindex', true)) {
            db_rollback_transaction('scene_reindex', true);
            return false;
        }
        return true;
    } catch (Throwable $error) {
        db_rollback_transaction('scene_reindex', true);
        throw $error;
    }
}

/**
 * Populate the selected field without processing media or calling OpenAI.
 *
 * @param int $field Destination at the time of scheduling.
 * @return void Throws if any eligible resource could not be synchronised.
 */
function video_scene_backfill(int $field): void
{
    if ($field <= 0 || $field !== (int) $GLOBALS['video_scene_search_field']) {
        return;
    }
    if (!checkperm('a') || !video_scene_searchable_field($field)) {
        throw new RuntimeException('Scene field unavailable or access denied.');
    }
    $after = $failed = 0;
    do {
        $refs = ps_array(
            "SELECT DISTINCT resource AS value FROM resource_scene
             WHERE resource > ? AND source_signature IS NOT NULL AND description <> '' ORDER BY resource LIMIT 100",
            ['i', $after]
        );
        foreach ($refs as $ref) {
            $after = (int) $ref;
            if (!video_scene_sync_field($after, true)) {
                video_scene_log("Could not update field #{$field} on resource #{$after}.");
                $failed++;
            }
        }
    } while (count($refs) === 100);
    if ($failed) {
        throw new RuntimeException("Could not update field #{$field} on {$failed} resources.");
    }
}

/**
 * Validate and save a scene description submitted by an authorised resource editor.
 *
 * @return void Emits a JSON response and appropriate HTTP status.
 */
function video_scene_update_description_endpoint(): void
{
    global $lang, $plugins, $CSRF_token_identifier, $usersession;

    header('Cache-Control: no-store');
    header('Content-Type: application/json');
    enforcePostRequest(true);
    if (!isValidCSRFToken(getval($CSRF_token_identifier, ''), $usersession)) {
        ajax_send_response(400, ajax_response_fail(ajax_build_message($lang['error-csrf-verification-failed'])));
    }

    $ref = filter_var($_POST['ref'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $scene = filter_var($_POST['scene'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $resource = $ref ? get_resource_data($ref) : false;
    if (!in_array('video_scenes', $plugins, true) || !$resource || !video_scene_can_edit($resource)) {
        ajax_send_response(403, ajax_response_fail(ajax_build_message($lang['error-permissiondenied'])));
    }

    $description = $_POST['description'] ?? null;
    if (!$scene || !is_string($description) || strlen($description) > 65535 || preg_match('//u', $description) !== 1) {
        ajax_send_response(400, ajax_response_fail(ajax_build_message($lang['video_scene_invalid_description'])));
    }
    // Resolve schema upgrades before locking the row against concurrent preview recreation.
    $source = video_scene_source($ref);
    if (!$source) {
        ajax_send_response(404, ajax_response_fail(ajax_build_message($lang['video_scene_description_missing'])));
    }
    ps_query('SELECT manual_description, source_signature FROM resource_scene LIMIT 0');
    if (!db_begin_transaction('scene_edit', true)) {
        ajax_send_response(500, ajax_response_fail(ajax_build_message($lang['video_scene_description_save_failed'])));
    }
    $rows = ps_query(
        'SELECT description, start_time FROM resource_scene WHERE ref = ? AND resource = ?
         AND source_signature = ? FOR UPDATE',
        ['i', $scene, 'i', $ref, 's', $source['signature']]
    );
    if ($rows === []) {
        db_rollback_transaction('scene_edit', true);
        ajax_send_response(404, ajax_response_fail(ajax_build_message($lang['video_scene_description_missing'])));
    }
    if ($description !== (string) $rows[0]['description']) {
        ps_query(
            'UPDATE resource_scene SET description = ?, manual_description = 1 WHERE ref = ? AND resource = ?',
            ['s', $description, 'i', $scene, 'i', $ref]
        );
        if (!video_scene_sync_field($ref)) {
            db_rollback_transaction('scene_edit', true);
            ajax_send_response(400, ajax_response_fail(ajax_build_message($lang['video_scene_field_failed'])));
        }
        resource_log(
            $ref,
            '',
            0,
            $lang['video_scene_description'] . ' (' . video_scene_timestamp((float) $rows[0]['start_time']) . ')',
            (string) $rows[0]['description'],
            $description
        );
    }
    if (!db_end_transaction('scene_edit', true)) {
        ajax_send_response(500, ajax_response_fail(ajax_build_message($lang['video_scene_description_save_failed'])));
    }
    ajax_send_response(200, ajax_response_ok(['description' => $description]));
}

/**
 * Check scene visibility using resource and video preview permissions.
 *
 * @param array $resource Resource data; current share context is honoured by the access helpers.
 * @return bool Whether the current viewer may see the video scene table.
 */
function video_scene_can_view(array $resource): bool
{
    return in_array(get_resource_access($resource), [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true)
        && resource_download_allowed((int) $resource['ref'], 'pre', (int) $resource['resource_type']);
}

/**
 * Check resource edit access for scene descriptions, excluding external-share views.
 *
 * @param array $resource Resource data for the scene's owning resource.
 * @return bool Whether the current viewer may edit its scene descriptions.
 */
function video_scene_can_edit(array $resource): bool
{
    global $k;

    return empty($k) && video_scene_can_view($resource)
        && get_edit_access((int) $resource['ref'], -999, $resource);
}

/**
 * Format a timestamp without wrapping after 24 hours.
 *
 * @param float $seconds Seconds from the start of the video.
 * @return string HH:MM:SS, with hours allowed to exceed two digits.
 */
function video_scene_timestamp(float $seconds): string
{
    $seconds = (int) floor(max(0, $seconds));
    return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
}

/**
 * Run the local Python pipeline, passing credentials only over stdin.
 *
 * @param array  $request Worker configuration, including original path and optional API key.
 * @param string $dir     Private temporary directory for generated images and diagnostic files.
 * @param mixed  $job_log Writable offline job log resource, when available.
 * @return array Validated JSON result. Throws RuntimeException on worker failure or timeout.
 */
function video_scene_worker(array $request, string $dir, $job_log = null): array
{
    global $video_scene_python, $video_scene_timeout;

    $process = proc_open(
        [$video_scene_python, '-B', __DIR__ . '/../scripts/process.py'],
        [0 => ['pipe', 'r'], 1 => ['file', $dir . '/result.json', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start Python worker.');
    }
    $error_pipe = $pipes[2];
    stream_set_blocking($error_pipe, false);
    $pending_log_line = '';
    video_scene_log('Starting Python scene worker.', $job_log);
    try {
        $input = json_encode($request, JSON_THROW_ON_ERROR);
        $written = 0;
        while ($written < strlen($input)) {
            $bytes = fwrite($pipes[0], substr($input, $written));
            if ($bytes === false || $bytes === 0) {
                throw new RuntimeException('Unable to send worker configuration.');
            }
            $written += $bytes;
        }
        fclose($pipes[0]);
        $deadline = microtime(true) + ($request['mode'] === 'test' ? 25 : (int) $video_scene_timeout);
        do {
            $worker_output = stream_get_contents($error_pipe);
            if ($worker_output !== false && $worker_output !== '') {
                $pending_log_line .= $worker_output;
                while (($newline = strpos($pending_log_line, "\n")) !== false) {
                    $line = trim(substr($pending_log_line, 0, $newline));
                    $pending_log_line = substr($pending_log_line, $newline + 1);
                    if ($line !== '') {
                        video_scene_log($line, $job_log);
                    }
                }
            }
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Video scene processing timed out.');
            }
            usleep(200000);
        } while (true);
    } finally {
        $worker_output = stream_get_contents($error_pipe);
        if ($worker_output !== false && $worker_output !== '') {
            $pending_log_line .= $worker_output;
        }
        if (trim($pending_log_line) !== '') {
            video_scene_log(trim($pending_log_line), $job_log);
        }
        if (is_resource($pipes[0])) {
            fclose($pipes[0]);
        }
        fclose($error_pipe);
        if (proc_get_status($process)['running']) {
            proc_terminate($process);
        }
        proc_close($process);
    }
    $result = json_decode(file_get_contents($dir . '/result.json'), true);
    if (is_array($result) && is_string($result['error'] ?? null)) {
        throw new RuntimeException('Video scene worker: ' . $result['error']);
    }
    if (!is_array($result) || !isset($result['scenes']) || !is_array($result['scenes'])) {
        // Do not copy third-party stderr or API responses into application logs.
        throw new RuntimeException(
            'Python worker failed. Check transnetv2-pytorch installation and the configured Python executable.'
        );
    }
    return $result;
}

/**
 * Write a progress message to the active offline job log when available.
 *
 * @param string $message Progress detail from the scene worker.
 * @param mixed  $job_log Writable offline job log resource, when available.
 * @return void
 */
function video_scene_log(string $message, $job_log = null): void
{
    logScript('[video_scene] ' . $message, $job_log);
}

/**
 * Match existing captions to the new shot with the largest shared frame range.
 * Prefer manual edits, including intentional blanks, when shots merge.
 *
 * @param array $scenes New shots in frame order.
 * @param array $old Previous shots in frame order.
 * @return array Shots with preserved captions and edit flags.
 */
function video_scene_keep_descriptions(array $scenes, array $old): array
{
    $first = 0;
    foreach ($scenes as &$scene) {
        $scene['manual_description'] = 0;
    }
    unset($scene);
    foreach ($old as $row) {
        if (!$row['manual_description'] && trim((string) $row['description']) === '') {
            continue;
        }
        while (isset($scenes[$first]) && $scenes[$first]['end_frame'] < $row['start_frame']) {
            $first++;
        }
        $best = 0;
        $match = $first;
        for ($i = $first; isset($scenes[$i]) && $scenes[$i]['start_frame'] <= $row['end_frame']; $i++) {
            $shared = min($row['end_frame'], $scenes[$i]['end_frame'])
                - max($row['start_frame'], $scenes[$i]['start_frame']) + 1;
            if ($shared > $best) {
                $best = $shared;
                $match = $i;
            }
        }
        if ($best === 0 || $scenes[$match]['manual_description'] > $row['manual_description']) {
            continue;
        }
        $scene = &$scenes[$match];
        if ($scene['manual_description'] < $row['manual_description']) {
            $scene['description'] = '';
        }
        $scene['manual_description'] = (int) $row['manual_description'];
        $scene['description'] = $scene['description'] === '' ? (string) $row['description']
            : $scene['description'] . "\n" . $row['description'];
        if (strlen($scene['description']) > 65535) {
            throw new RuntimeException('Merged captions exceed storage capacity. Previous scenes retained.');
        }
        unset($scene);
    }
    return $scenes;
}

/**
 * Detect and publish thumbnails, retaining descriptions from the same original.
 *
 * @param int $ref Resource reference.
 * @param array $source Checked original.
 * @param array $worker_request Worker configuration.
 * @param string $dir Private workspace.
 * @param mixed $job_log Optional log stream.
 * @return array Detector result or an empty array if the source changed.
 */
function video_scene_publish(int $ref, array $source, array $worker_request, string $dir, $job_log): array
{
    $worker_request['mode'] = 'thumbnails';
    unset($worker_request['api_key']);
    $result = video_scene_worker($worker_request, $dir, $job_log);
    video_scene_log('Detector returned ' . count($result['scenes']) . ' scenes; validating results.', $job_log);
    $scenes = video_scene_validate_scenes($result['scenes'], $dir);
    $current = video_scene_source($ref, true);
    if ($current === [] || !hash_equals($source['signature'], $current['signature'])) {
        video_scene_queue($ref);
        return []; // Do not publish results from a deleted/replaced original.
    }
    // Schema upgrades can issue DDL, which commits transactions; finish them before replacing old rows.
    ps_query('SELECT shot_id, probability, manual_description, source_signature FROM resource_scene LIMIT 0');
    ps_query('SELECT scene FROM resource_scene_recovery LIMIT 0');
    $created_files = [];
    video_scene_log('Publishing ' . count($scenes) . ' scene rows and thumbnails.', $job_log);
    if (!db_begin_transaction('video_scene', true)) {
        throw new RuntimeException('Unable to start scene publication.');
    }
    try {
        $old_scene_rows = ps_query(
            'SELECT ref, start_frame, end_frame, description, manual_description, source_signature FROM resource_scene
             WHERE resource = ? ORDER BY start_frame FOR UPDATE',
            ['i', $ref]
        );
        $matching = array_filter(
            $old_scene_rows,
            static fn(array $row): bool => $row['source_signature'] === $source['signature']
        );
        $scenes = video_scene_keep_descriptions($scenes, $matching);
        if (count($matching) < count($old_scene_rows)) {
            video_scene_archive_captions($ref, $source['signature']);
        }
        ps_query('DELETE FROM resource_scene WHERE resource = ?', ['i', $ref]);
        foreach ($scenes as $scene) {
            ps_query(
                'INSERT INTO resource_scene '
                . '(resource, shot_id, probability, start_frame, end_frame, '
                . 'start_time, end_time, description, manual_description, source_signature) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                ['i', $ref, 'i', $scene['shot_id'], 'd', $scene['probability'],
                'i', $scene['start_frame'], 'i', $scene['end_frame'],
                'd', $scene['start_time'], 'd', $scene['end_time'],
                's', $scene['description'], 'i', $scene['manual_description'], 's', $source['signature']]
            );
            $scene_ref = (int) sql_insert_id();
            $thumbnail_path = video_scene_thumbnail_path($ref, $scene_ref, true);
            $thumbnail_directory = dirname($thumbnail_path);
            $temporary_path = tempnam($thumbnail_directory, '.video_scene_');
            try {
                if (
                    $temporary_path === false
                    || dirname($temporary_path) !== realpath($thumbnail_directory)
                    || !copy($scene['thumbnail_path'], $temporary_path)
                    || !chmod($temporary_path, 0644)
                    || !rename($temporary_path, $thumbnail_path)
                ) {
                    throw new RuntimeException('Unable to save scene thumbnail.');
                }
            } finally {
                if ($temporary_path !== false && is_file($temporary_path)) {
                    unlink($temporary_path);
                }
            }
            $created_files[] = $thumbnail_path;
        }
        if (count($matching) !== count($old_scene_rows) && !video_scene_sync_field($ref)) {
            throw new RuntimeException('Could not clear metadata from the previous video.');
        }
        if (!db_end_transaction('video_scene', true)) {
            throw new RuntimeException('Unable to commit scene publication.');
        }
    } catch (Throwable $error) {
        db_rollback_transaction('video_scene', true);
        foreach ($created_files as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        throw $error;
    }
    video_scene_remove_scene_files($ref, $source['resource']['file_extension'], $old_scene_rows);
    video_scene_log('Saved ' . count($scenes) . ' scenes and thumbnails for resource ' . $ref . '.', $job_log);
    return $result;
}

/**
 * Process an original video and replace its scenes only after the pipeline succeeds.
 *
 * @param array $job_data Resource and original-version signature from the queue.
 * @param mixed $job_log  Writable offline job log resource, when available.
 * @param array $summary Retry state and safe diagnostics for the queue.
 * @return bool False when detection succeeded but optional descriptions failed. Throws on other failures.
 */
function video_scene_process(array $job_data, $job_log = null, array &$summary = []): bool
{
    global $video_scene_python, $video_scene_threshold,
        $video_scene_api_key, $video_scene_model, $video_scene_audio, $video_scene_timeout,
        $video_scene_prompt, $video_scene_search_field, $video_scene_audio_overlap;

    $ref = filter_var($job_data['resource'] ?? null, FILTER_VALIDATE_INT);
    if ($ref === false || $ref <= 0 || !is_string($job_data['signature'] ?? null)) {
        throw new RuntimeException('Invalid scene job data.');
    }
    $source = video_scene_source($ref);
    if ($source === []) {
        video_scene_log('Resource ' . $ref . ' is no longer a supported video; skipping.', $job_log);
        return true; // Removed resource or an original replaced with a non-video file.
    }
    if (!hash_equals($source['signature'], $job_data['signature'])) {
        video_scene_log('The original for resource ' . $ref . ' changed; queueing current version.', $job_log);
        video_scene_queue($ref);
        return true;
    }
    if (get_resource_access($ref) !== RESOURCE_ACCESS_FULL && !get_edit_access($ref)) {
        throw new RuntimeException('Original video access denied for the job user.');
    }
    $settings = compact(
        'video_scene_python',
        'video_scene_threshold',
        'video_scene_api_key',
        'video_scene_model',
        'video_scene_audio',
        'video_scene_prompt',
        'video_scene_search_field',
        'video_scene_audio_overlap',
        'video_scene_timeout'
    );
    if (!video_scene_valid_config($settings)) {
        throw new RuntimeException('Invalid video scene configuration.');
    }
    video_scene_log('Preparing scene job for resource ' . $ref . '.', $job_log);
    // Utility helpers return shell-quoted commands; subprocess argument arrays need the raw checked path.
    $ffmpeg = $ffprobe = null;
    if (get_utility_path('ffmpeg', $ffmpeg) === false || get_utility_path('ffprobe', $ffprobe) === false) {
        throw new RuntimeException('FFmpeg and FFprobe must be configured.');
    }
    // OS temporary storage keeps intermediate originals, audio and collages outside the web filestore.
    $dir = video_scene_workspace();
    try {
        $worker_request = [
            'video' => $source['path'],
            'directory' => $dir,
            'ffmpeg' => $ffmpeg,
            'ffprobe' => $ffprobe,
            'timeout' => (int) $video_scene_timeout,
            'threshold' => (float) $video_scene_threshold,
            'api_key' => $video_scene_api_key,
            'model' => $video_scene_model,
            'audio' => (bool) $video_scene_audio,
            'prompt' => $video_scene_prompt,
            'audio_overlap' => (int) $video_scene_audio_overlap,
        ];
        if (empty($job_data['retry_descriptions'])) {
            $result = video_scene_publish($ref, $source, $worker_request, $dir, $job_log);
            if ($result === []) {
                return true;
            }
        }
        $rows = ps_query(
            'SELECT ref, shot_id, start_time, end_time, end_frame, description, manual_description
             FROM resource_scene WHERE resource = ? AND source_signature = ? ORDER BY start_frame',
            ['i', $ref, 's', $source['signature']]
        );
        if (!$rows) {
            throw new RuntimeException('Recreate video scenes before retrying descriptions for this original.');
        }
        $pending = [];
        foreach ($rows as $index => $row) {
            if (!$row['manual_description'] && (string) $row['description'] === '') {
                $pending[] = [
                    'ref' => (int) $row['ref'],
                    'shot_id' => $index + 1,
                    'start_time' => (float) $row['start_time'],
                    'end_time' => (float) $row['end_time'],
                    'end_frame' => (int) $row['end_frame'],
                    'thumbnail_index' => $index,
                ];
            }
        }
        $summary['retry_descriptions'] = true;
        if ($video_scene_api_key === '' && !empty($job_data['retry_descriptions']) && $pending !== []) {
            throw new RuntimeException('Configure an OpenAI key before retrying missing descriptions.');
        }
        if ($video_scene_api_key !== '' && $pending !== []) {
            $worker_request['mode'] = 'descriptions';
            $worker_request['scenes'] = $pending;
            if (isset($result)) {
                $worker_request['has_audio'] = $result['has_audio'];
                $worker_request['duration'] = $result['duration'];
                foreach ($pending as $i => $shot) {
                    $worker_request['scenes'][$i]['last_frame_time']
                        = $result['scenes'][$shot['thumbnail_index']]['last_frame_time'];
                }
            }
            $response = video_scene_worker($worker_request, $dir, $job_log);
            $current = video_scene_source($ref, true);
            if (!$current || $current['signature'] !== $source['signature']) {
                video_scene_queue($ref);
                return true;
            }
            foreach ($pending as $i => $shot) {
                $answer = $response['scenes'][$i] ?? [];
                $text = $answer['description'] ?? null;
                if (($answer['ref'] ?? null) !== $shot['ref'] || !is_string($text) || strlen($text) > 16000) {
                    throw new RuntimeException('Invalid description response.');
                }
                if ($text !== '') {
                    ps_query(
                        "UPDATE resource_scene SET description = ? WHERE ref = ? AND resource = ?
                         AND manual_description = 0 AND COALESCE(description, '') = ''",
                        ['s', $text, 'i', $shot['ref'], 'i', $ref]
                    );
                }
            }
            $missing = (int) ps_value(
                "SELECT COUNT(*) AS value FROM resource_scene WHERE resource = ?
                 AND manual_description = 0 AND COALESCE(description, '') = ''",
                ['i', $ref],
                0
            );
            if ($missing > 0) {
                $summary['missing'] = $missing;
                $summary['total'] = count($rows);
                $summary['diagnostic'] = $response['diagnostic'] ?? 'Description generation failed.';
                video_scene_log(
                    "Missing {$missing} of " . count($rows) . " descriptions. " . $summary['diagnostic'],
                    $job_log
                );
            }
        }
        if (!video_scene_sync_field($ref)) {
            throw new RuntimeException('Could not synchronise the scene field. Check access, type and resource locks.');
        }
        if (isset($summary['missing'])) {
            return false;
        }
        video_scene_log('Scene processing completed successfully for resource ' . $ref . '.', $job_log);
        return true;
    } finally {
        rcRmdir($dir, allowed_root: sys_get_temp_dir());
    }
}

/**
 * Validate the worker manifest and thumbnails before changing the database.
 *
 * @param array  $scenes Manifest scenes, with inclusive frame ends and exclusive time ends.
 * @param string $dir    Private worker directory. Filenames are derived locally, never from the manifest.
 * @return array Scenes including private thumbnail paths. Throws on malformed output.
 */
function video_scene_validate_scenes(array $scenes, string $dir): array
{
    if ($scenes === [] || !array_is_list($scenes)) {
        throw new RuntimeException('No scenes detected.');
    }
    $last_frame = -1;
    $last_time = -1;
    foreach ($scenes as $index => &$scene) {
        if (
            !is_array($scene)
            || !is_int($scene['shot_id'] ?? null)
            || $scene['shot_id'] !== $index + 1
            || !is_numeric($scene['probability'] ?? null)
            || !is_finite((float) $scene['probability'])
            || $scene['probability'] < 0 || $scene['probability'] > 1
            || !is_int($scene['start_frame'] ?? null)
            || !is_int($scene['end_frame'] ?? null)
            || $scene['start_frame'] <= $last_frame
            || $scene['end_frame'] < $scene['start_frame']
            || !is_numeric($scene['start_time'] ?? null)
            || !is_numeric($scene['end_time'] ?? null)
            || !is_finite((float) $scene['start_time'])
            || !is_finite((float) $scene['end_time'])
            || $scene['start_time'] < max(0, $last_time)
            || $scene['end_time'] <= $scene['start_time']
            || !is_string($scene['description'] ?? null)
            || strlen($scene['description']) > 16000
        ) {
            throw new RuntimeException('Invalid scene manifest.');
        }
        $thumbnail = $dir . '/thumb_' . (int) $index . '.jpg';
        $image = is_file($thumbnail) ? getimagesize($thumbnail) : false;
        if (
            !$image || $image[2] !== IMAGETYPE_JPEG || $image[0] > 320 || $image[1] > 180
            || filesize($thumbnail) > 65536
        ) {
            throw new RuntimeException('Missing or invalid scene thumbnail.');
        }
        $scene['thumbnail_path'] = $thumbnail;
        $last_frame = $scene['end_frame'];
        $last_time = $scene['end_time'];
    }
    unset($scene);
    return $scenes;
}

/**
 * Validate the submitted Realtime configuration without sending resource media.
 *
 * @param array $settings Current setup form values.
 * @return void Ends the request with a JSON response.
 */
function video_scene_test_connection(array $settings): void
{
    global $lang, $CSRF_token_identifier, $usersession;

    enforcePostRequest(true);
    if (!isValidCSRFToken(getval($CSRF_token_identifier, ''), $usersession)) {
        ajax_send_response(400, ajax_response_fail(ajax_build_message($lang['error-csrf-verification-failed'])));
    }
    unset($settings['video_scene_search_field']);
    if (!video_scene_valid_config($settings) || $settings['video_scene_api_key'] === '') {
        $key = $settings['video_scene_api_key'] === '' ? 'video_scene_require_key' : 'video_scene_invalid_config';
        ajax_send_response(400, ajax_response_fail(ajax_build_message($lang[$key])));
    }

    $message = $lang['video_scene_test_failed'];
    $ok = false;
    try {
        $dir = video_scene_workspace();
        video_scene_worker([
            'mode' => 'test',
            'api_key' => $settings['video_scene_api_key'],
            'model' => $settings['video_scene_model'],
        ], $dir);
        $ok = true;
    } catch (RuntimeException $error) {
        $message .= ' ' . $error->getMessage();
        video_scene_log($message);
    } finally {
        if (isset($dir)) {
            rcRmdir($dir, allowed_root: sys_get_temp_dir());
        }
    }
    if (!$ok) {
        ajax_send_response(400, ajax_response_fail(ajax_build_message($message)));
    }
    ajax_send_response(200, ajax_response_ok(ajax_build_message($lang['video_scene_connected'])));
}

/**
 * Create a private directory outside web storage, removed by the caller.
 *
 * @return string Directory path. Throws on creation failure.
 */
function video_scene_workspace(): string
{
    $dir = sys_get_temp_dir() . '/rs_video_scene_' . bin2hex(random_bytes(16));
    if (!mkdir($dir, 0700)) {
        throw new RuntimeException('Unable to create private scene workspace.');
    }
    return $dir;
}
