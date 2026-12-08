<?php

declare(strict_types=1);

use Montala\ResourceSpace\Plugins\SharePoint\GraphClient;
use Montala\ResourceSpace\Plugins\SharePoint\GraphException;
use Montala\ResourceSpace\Plugins\SharePoint\SyncException;

/**
 * Advance the drive delta cursor after durably queuing all changes in a page. Workers re-read the current item
 * by ID, so repeated or out-of-order events, interrupted transfers and replayed pages are safe.
 *
 * @param array $rule Locked import rule with decoded configuration and state.
 * @param GraphClient $graph Authenticated Graph provider.
 * @return bool Whether the current delta round and all its transfers completed.
 */
function sharepoint_run_import(array $rule, GraphClient $graph): bool
{
    $ref = (int) $rule['ref'];
    $drive = '/drives/' . rawurlencode($rule['drive_id']);
    $folder_id = $rule['folder_id'] ?? '';
    $folder_path = in_array($folder_id, ['', 'root'], true) ? '/root' : '/items/' . rawurlencode($folder_id);
    $folder = $graph->request('GET', $drive . $folder_path . '?$select=id,folder');
    if (!isset($folder['id'], $folder['folder'])) {
        throw new SyncException('The configured source is no longer an accessible folder.');
    }
    $rule['folder_id'] = $folder['id'];
    $state = $rule['state'];
    $availability_error = null;
    if (empty($state['draining'])) {
        if (empty($state['listing'])) {
            if (empty($state['recheck_needed'])) {
                $state = sharepoint_import_delta_page($rule, $graph, $state);
            }
            if (!empty($state['recheck_needed']) && sharepoint_import_recheck_mappings($ref, $state)) {
                unset($state['recheck_needed'], $state['recheck_after']);
                $state['draining'] = true;
            }
            sharepoint_save_state($ref, $state);
        }
        if (!empty($state['listing'])) {
            try {
                $state = sharepoint_import_directory_page($rule, $graph, $state);
                sharepoint_save_state($ref, $state);
            } catch (GraphException $error) {
                if (in_array($error->getCode(), [401, 429, 503], true)) {
                    throw $error;
                }
                $availability_error = $error;
            } catch (SyncException $error) {
                $availability_error = $error;
            }
        }
    }
    // A partial directory walk is never evidence that managed files should be archived.
    $rule['defer_removals'] = !empty($state['listing']) && empty($state['walk_complete']);
    $work = ps_query(
        "SELECT ref, item_id, attempts FROM sharepoint_import_queue WHERE rule_id = ? AND kind = 'file'
         AND (next_attempt IS NULL OR next_attempt <= NOW()) ORDER BY ref LIMIT 20",
        ['i', $ref],
        logthis: 0
    );
    $parents = [];
    $started = microtime(true);
    $bytes = 0;
    foreach ($work as $job) {
        sharepoint_import_claim((int) $job['ref']);
        try {
            $bytes += sharepoint_import_item($rule, $graph, $job['item_id'], $parents);
            ps_query('DELETE FROM sharepoint_import_queue WHERE ref = ?', ['i', $job['ref']]);
        } catch (Throwable $error) {
            sharepoint_import_retry($ref, $job, $error);
            if ($error instanceof GraphException && in_array($error->getCode(), [401, 429, 503], true)) {
                throw $error;
            }
        }
        if (microtime(true) - $started >= SHAREPOINT_BATCH_SECONDS || $bytes >= SHAREPOINT_BATCH_BYTES) {
            break;
        }
    }
    if ($availability_error !== null) {
        throw $availability_error;
    }
    if (empty($state['draining'])) {
        return false;
    }
    if (
        ps_query(
            'SELECT ref FROM sharepoint_import_queue WHERE rule_id = ?
         AND (next_attempt IS NULL OR next_attempt <= NOW()) LIMIT 1',
            ['i', $ref],
            logthis: 0
        )
    ) {
        return false;
    }
    if (!empty($state['rescan'])) {
        sharepoint_save_state($ref, []);
        return false;
    }
    if (!empty($state['listing'])) {
        $state = ['listing' => true];
    } else {
        unset($state['draining']);
    }
    sharepoint_save_state($ref, $state);
    if (ps_query('SELECT ref FROM sharepoint_import_queue WHERE rule_id = ? LIMIT 1', ['i', $ref], logthis: 0)) {
        throw new SyncException('Some files are awaiting retry. See the individual activity entries.');
    }
    return true;
}

/**
 * Resolve current ancestry by identifiers. Delta can omit paths, and a folder rename does not change its ID.
 *
 * @param array $rule Source identifiers and recursion setting.
 * @param GraphClient $graph Authenticated provider.
 * @param array $item Current drive item.
 * @param array $parents Parent links cached for this batch only.
 * @return bool Whether the file falls within scope.
 */
function sharepoint_import_in_scope(array $rule, GraphClient $graph, array $item, array &$parents): bool
{
    $parent = $item['parentReference'] ?? [];
    $visited = [];
    while (isset($parent['id']) && ($parent['driveId'] ?? $rule['drive_id']) === $rule['drive_id']) {
        $id = $parent['id'];
        if ($id === $rule['folder_id']) {
            return true;
        }
        if (empty($rule['config']['include_subfolders'])) {
            return false;
        }
        if (isset($visited[$id]) || count($visited) >= 256) {
            throw new SyncException('Invalid folder ancestry.');
        }
        $visited[$id] = true;
        if (!isset($parents[$id])) {
            $ancestor = $graph->request(
                'GET',
                '/drives/' . rawurlencode($rule['drive_id']) . '/items/' . rawurlencode($id)
                    . '?$select=id,root,parentReference'
            );
            if (!isset($ancestor['root']) && empty($ancestor['parentReference']['id'])) {
                throw new SyncException('Graph omitted the parent of a folder.');
            }
            $parents[$id] = isset($ancestor['root']) ? [] : $ancestor['parentReference'];
        }
        $parent = $parents[$id];
    }
    return false;
}

/** Whether the workflow state denotes deletion, including a site's optional custom deletion state. */
function sharepoint_import_deletion_state(int $state): bool
{
    $deleted = $GLOBALS['resource_deletion_state'] ?? null;
    return $state === 3 || ($deleted !== null && $state === (int) $deleted);
}

/**
 * Retain the mapping even when a source leaves scope, so a restored or moved-back file reuses its original resource.
 *
 * @param array $rule Locked import rule.
 * @param array|null $mapping Existing association, if any.
 * @return void
 */
function sharepoint_import_removed(array $rule, ?array $mapping): void
{
    if (!empty($rule['defer_removals']) || $mapping === null || !empty($mapping['data']['removed'])) {
        return;
    }
    $ref = (int) $mapping['resource'];
    $archive = $rule['config']['removal_state'] ?? null;
    $resource = get_resource_data($ref, false);
    if (
        $archive !== null && $resource && !sharepoint_import_deletion_state((int) $resource['archive'])
        && (int) $resource['archive'] !== (int) $archive
    ) {
        $archive = (int) $archive;
        if (
            $archive <= 0 || sharepoint_import_deletion_state($archive)
            || !in_array($archive, get_workflow_states()) || !checkperm('e' . $archive)
            || !get_edit_access($ref, (int) $resource['archive'], $resource)
            || ($resource['lock_user'] && $resource['lock_user'] != $GLOBALS['userref'])
        ) {
            throw new SyncException('The configured archive transition is unavailable.');
        }
        update_archive_status($ref, $archive, [$resource['archive']]);
    }
    $data = $mapping['data'];
    $data['removed'] = true;
    sharepoint_put_mapping((int) $rule['ref'], $ref, $mapping['item_id'], $data);
    sharepoint_log((int) $rule['ref'], 'info', "Source removed for resource #{$ref}.");
}

/**
 * Find the existing source owner across the drive on the primary. An overlapping rule never silently takes over
 * metadata or archive policies. Repeated observations of the same overlap generate at most one warning a day.
 *
 * @param array $rule Current import rule.
 * @param string $id Stable original item ID, case sensitive.
 * @return array|null Owning rule and resource, if any.
 */
function sharepoint_import_owner(array $rule, string $id): ?array
{
    $owner = ps_query(
        "SELECT m.rule_id, m.resource FROM sharepoint_map m JOIN sharepoint_rule r ON r.ref = m.rule_id
         WHERE r.direction = 'import' AND r.drive_id = ? AND m.item_id = ? ORDER BY m.ref LIMIT 1",
        ['s', $rule['drive_id'], 's', $id],
        logthis: 0
    )[0] ?? null;
    if ($owner !== null && (int) $owner['rule_id'] !== (int) $rule['ref']) {
        $message = 'Skipped a source file already owned by import rule #' . $owner['rule_id']
            . ' as resource #' . $owner['resource'] . '. Review the overlapping rules.';
        if (
            !ps_query(
                'SELECT ref FROM sharepoint_activity WHERE rule_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)
             AND message = ? LIMIT 1',
                ['i', $rule['ref'], 's', $message],
                logthis: 0
            )
        ) {
            sharepoint_log((int) $rule['ref'], 'warning', $message);
        }
    }
    return $owner;
}

/**
 * Reserve one ResourceSpace reference and its source identity in a short transaction before writing the file.
 *
 * @param array $rule Validated import rule.
 * @param string $id Graph drive item ID.
 * @return int|null Reserved reference, or null when another import rule already owns the file.
 */
function sharepoint_import_reserve(array $rule, string $id): ?int
{
    $config = $rule['config'];
    $type = (int) $config['resource_type'];
    $target = (int) $config['initial_state'];
    if (
        (!checkperm('c') && !checkperm('d')) || checkperm("XU{$type}") || !acl_can_edit_resource_of_type($type)
        || !checkperm("e{$target}") || sharepoint_import_deletion_state($target)
        || !in_array($target, get_workflow_states())
    ) {
        throw new SyncException('The synchronisation user cannot create this resource type or workflow state.');
    }
    $key = 'import/' . rawurlencode($rule['drive_id']) . '/' . rawurlencode($id);
    return sharepoint_locked($key, static function () use ($rule, $type, $target, $id): ?int {
        $owner = sharepoint_import_owner($rule, $id);
        if ($owner !== null) {
            return (int) $owner['rule_id'] === (int) $rule['ref'] ? (int) $owner['resource'] : null;
        }
        $transaction = 'sharepoint_import_reserve';
        if (!db_begin_transaction($transaction, true)) {
            throw new SyncException('Could not start the import reservation.');
        }
        // Optional transactions inside core defaults must not commit the surrounding identity reservation.
        $optional = $GLOBALS['use_db_transaction'];
        $GLOBALS['use_db_transaction'] = false;
        try {
            $resource = create_resource($type, $target, -1, 'SharePoint');
            if (!$resource) {
                throw new SyncException('ResourceSpace could not create the resource.');
            }
            sharepoint_put_mapping(
                (int) $rule['ref'],
                (int) $resource,
                $id,
                ['initialising' => true, 'initial_state' => $target]
            );
            if (!db_end_transaction($transaction, true)) {
                throw new SyncException('Could not commit the import reservation.');
            }
            return (int) $resource;
        } catch (Throwable $error) {
            db_rollback_transaction($transaction, true);
            throw $error;
        } finally {
            $GLOBALS['use_db_transaction'] = $optional;
        }
    });
}

/**
 * Read only the named library columns, converting simple values into ResourceSpace field values.
 *
 * @param array $rule Source site and parsed column mapping.
 * @param GraphClient $graph Authenticated provider.
 * @param array $item Current drive item with its list and item identifiers.
 * @return array Field reference to value. A missing or unsupported column never silently erases a field.
 */
function sharepoint_import_fields(array $rule, GraphClient $graph, array $item): array
{
    $columns = $rule['config']['columns'];
    if (!$columns) {
        return [];
    }
    $ids = $item['sharepointIds'] ?? [];
    if (empty($ids['listId']) || empty($ids['listItemId'])) {
        throw new SyncException('Graph omitted the library identifiers required for the mapped columns.');
    }
    $path = '/sites/' . rawurlencode($rule['site_id']) . '/lists/' . rawurlencode($ids['listId'])
        . '/items/' . rawurlencode($ids['listItemId']) . '?expand=fields(select='
        . implode(',', array_map('rawurlencode', array_keys($columns))) . ')';
    $list_item = $graph->request('GET', $path);
    if (!is_array($list_item['fields'] ?? null)) {
        throw new SyncException('The mapped library columns could not be read.');
    }
    $values = [];
    foreach ($columns as $column => $field) {
        if (!array_key_exists($column, $list_item['fields'])) {
            continue;
        }
        $value = $list_item['fields'][$column];
        if (is_array($value) && array_is_list($value) && count(array_filter($value, 'is_scalar')) === count($value)) {
            $value = implode(',', $value);
        }
        if (!is_null($value) && !is_scalar($value)) {
            throw new SyncException("Unsupported library column type for ResourceSpace field #{$field}.");
        }
        $values[$field] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }
    return $values;
}

/**
 * Ingest one locally staged file using the standard upload/replacement, MIME validation and preview pipeline.
 *
 * @param int $ref Resource reference.
 * @param string $path Private local file.
 * @param string $name Validated SharePoint filename.
 * @param bool $initial Whether embedded metadata may populate a newly created resource.
 * @return void
 */
function sharepoint_import_upload(int $ref, string $path, string $name, bool $initial): void
{
    require_once dirname(__DIR__, 3) . '/include/image_processing.php';
    $overrides = [
        'valid_upload_paths' => [...$GLOBALS['valid_upload_paths'], dirname($path)],
        // Apply defaults and mapped columns after normal processing has completed.
        'upload_then_process' => false,
    ];
    if (!$initial) {
        // Replacement must preserve editorial metadata, including the filename and extracted-text fields.
        $overrides += ['filename_field' => null, 'extracted_text_field' => null, 'merge_filename_with_title' => false];
    }
    $previous = array_intersect_key($GLOBALS, $overrides);
    $old_request = $_REQUEST;
    foreach ($overrides as $key => $value) {
        $GLOBALS[$key] = $value;
    }
    $_REQUEST['file_name'] = $name;
    try {
        $uploaded = $initial
            ? upload_file($ref, file_path: $path, deletesource: false)
            : replace_resource_file($ref, $path, true, false, false);
        if (!$uploaded) {
            throw new SyncException('ResourceSpace rejected the file or could not generate its stored copy.');
        }
    } finally {
        $_REQUEST = $old_request;
        foreach ($overrides as $key => $unused) {
            if (array_key_exists($key, $previous)) {
                $GLOBALS[$key] = $previous[$key];
            } else {
                unset($GLOBALS[$key]);
            }
        }
    }
}

/**
 * Bring one current drive item into agreement with its mapping. The queue retains failures for later retry.
 *
 * @param array $rule Locked import rule.
 * @param GraphClient $graph Authenticated provider.
 * @param string $id Stable drive item ID.
 * @param array $parents Batch-local folder ancestry cache.
 * @return int Number of file bytes downloaded.
 */
function sharepoint_import_item(array $rule, GraphClient $graph, string $id, array &$parents): int
{
    $rule_id = (int) $rule['ref'];
    $config = $rule['config'];
    $mapping = sharepoint_mapping($rule_id, $id);
    $path = '/drives/' . rawurlencode($rule['drive_id']) . '/items/' . rawurlencode($id);
    try {
        $item = $graph->request(
            'GET',
            $path . '?$select=id,name,size,file,folder,remoteItem,parentReference,eTag,cTag,sharepointIds'
        );
    } catch (GraphException $error) {
        if ($error->getCode() !== 404) {
            throw $error;
        }
        sharepoint_import_removed($rule, $mapping);
        return 0;
    }
    if (($item['id'] ?? '') !== $id) {
        throw new SyncException('Graph returned a different item identifier.');
    }
    if (!isset($item['file']) || isset($item['remoteItem'])) {
        return 0;
    }
    if (empty($item['parentReference']['id'])) {
        throw new SyncException('Graph omitted the file parent.');
    }
    if (!sharepoint_import_in_scope($rule, $graph, $item, $parents)) {
        sharepoint_import_removed($rule, $mapping);
        return 0;
    }
    if ($mapping === null && sharepoint_import_owner($rule, $id) !== null) {
        return 0;
    }
    $resource = (int) ($mapping['resource'] ?? 0);
    $data = $mapping['data'] ?? ['initialising' => true];
    $initial = !empty($data['initialising']);
    if ($resource) {
        $local = get_resource_data($resource, false);
        if (!$local || sharepoint_import_deletion_state((int) $local['archive'])) {
            // Respect an administrator who removed the ResourceSpace copy. Never resurrect it on a later change.
            return 0;
        }
        if (!$initial && !$config['update_existing']) {
            return 0;
        }
        if (
            !get_edit_access($resource, (int) $local['archive'], $local)
            || ($local['lock_user'] && $local['lock_user'] != $GLOBALS['userref'])
        ) {
            throw new SyncException("The synchronisation account cannot edit resource #{$resource}.");
        }
    }
    $type = (int) ($local['resource_type'] ?? $config['resource_type']);
    $previous_type = $GLOBALS['resource_type_config_override_last'] ?? 0;
    try {
        resource_type_config_override($type);
        if (
            in_array($type, $GLOBALS['data_only_resource_types'])
            || $type === (int) ($GLOBALS['metadata_template_resource_type'] ?? 0)
            || checkperm("T{$type}") || checkperm("XU{$type}")
        ) {
            throw new SyncException('This resource type cannot receive files for the synchronisation user.');
        }
        $name = $item['name'] ?? '';
        $extension = parse_filename_extension($name);
        if (
            $name === '' || preg_match('/[\x00-\x1F\x7F\/\\\\]/', $name) || is_banned_extension($extension)
            || in_array(
                strtolower($name),
                ['crossdomain.xml', 'clientaccesspolicy.xml', '.htaccess', '.htpasswd'],
                true
            )
        ) {
            sharepoint_log($rule_id, 'warning', 'Skipped a file with an unsafe filename or blocked extension.');
            return 0;
        }
        $size = $item['size'] ?? null;
        $tag = $item['eTag'] ?? '';
        $content = $item['cTag'] ?? $tag;
        if (!is_int($size) || $size < 0 || $tag === '' || $content === '') {
            throw new SyncException('Graph did not return a usable file size and revision.');
        }
        if ($size === 0 || $size > sharepoint_file_limit()) {
            sharepoint_log(
                $rule_id,
                'warning',
                'Skipped an empty file or one exceeding the configured file size limit.'
            );
            return 0;
        }
        $columns_signature = hash('sha256', json_encode($config['columns'], JSON_THROW_ON_ERROR));
        if (
            !$initial && empty($data['removed']) && ($data['etag'] ?? '') === $tag
            && ($data['columns'] ?? '') === $columns_signature
        ) {
            return 0;
        }
        $fields = sharepoint_import_fields($rule, $graph, $item);
        if ($initial) {
            foreach ($config['defaults'] as $field => $value) {
                if (!isset($fields[$field]) || trim($fields[$field]) === '') {
                    $fields[$field] = $value;
                }
            }
        }
        foreach ($fields as $field => $value) {
            if (trim($value) === '' && !empty(get_resource_type_field((int) $field)['required'])) {
                unset($fields[$field]);
            }
        }
        foreach (array_keys($fields) as $field) {
            if (!metadata_field_view_access($field) || !metadata_field_edit_access($field)) {
                throw new SyncException("The synchronisation user cannot edit mapped field #{$field}.");
            }
        }
        $transferred = 0;
        if (($data['content_tag'] ?? '') !== $content) {
            // The private staging file and the ResourceSpace ingestion pipeline may both need disk space.
            $available = disk_free_space(sys_get_temp_dir());
            if ($available === false || $available < $size + SHAREPOINT_BATCH_BYTES) {
                throw new SyncException('Insufficient temporary disk space to stage the SharePoint file.');
            }
            $dir = sys_get_temp_dir() . '/rs-sharepoint-' . bin2hex(random_bytes(16));
            if (!mkdir($dir, 0700)) {
                throw new SyncException('A private transfer directory could not be created.');
            }
            $temp = $dir . '/source.' . $extension;
            try {
                $graph->download($rule['drive_id'], $id, $temp, $size);
                if (!is_file($temp) || filesize($temp) !== $size) {
                    throw new SyncException('The downloaded size differed from the expected file size.');
                }
                $allowed = get_allowed_extensions_by_type($type);
                if ($allowed !== null && trim($allowed) !== '') {
                    $mime_types = array_map('allowed_type_mime', array_map('trim', explode(',', strtolower($allowed))));
                    if (!array_intersect($mime_types, get_mime_type($temp))) {
                        throw new SyncException("The file is outside the upload allowlist for resource type #{$type}.");
                    }
                }
                $check = $graph->request('GET', $path . '?$select=eTag');
                if (($check['eTag'] ?? '') !== $tag) {
                    throw new SyncException('The source changed during download.');
                }
                if (!$resource) {
                    $resource = sharepoint_import_reserve($rule, $id);
                    if ($resource === null) {
                        // A concurrent rule reserved this item while the bytes were in flight.
                        return $size;
                    }
                    $data['initial_state'] = (int) $config['initial_state'];
                }
                sharepoint_import_upload($resource, $temp, $name, $initial);
                $data['content_tag'] = $content;
                sharepoint_put_mapping($rule_id, $resource, $id, $data);
                $transferred = $size;
            } finally {
                if (is_file($temp)) {
                    unlink($temp);
                }
                rmdir($dir);
            }
        }
        foreach ($fields as $field => $value) {
            $field = (int) $field;
            $hash = hash('sha256', $value);
            if (($data['field_hashes'][$field] ?? null) === $hash) {
                continue;
            }
            if (!update_field($resource, $field, $value)) {
                throw new SyncException("ResourceSpace could not set field #{$field} on resource #{$resource}.");
            }
            $data['field_hashes'][$field] = $hash;
        }
        if ($initial) {
            $collection = (int) $config['collection'];
            if (
                $collection && (!collection_writeable($collection)
                || (!get_collection_resources($collection, [$resource], true)
                    && add_resource_to_collection($resource, $collection) !== true))
            ) {
                throw new SyncException("Resource #{$resource} could not be added to its destination collection.");
            }
        }
        // Complete unfinished imports created in the staging state by earlier versions.
        $target = (int) $config['initial_state'];
        if ($initial && !isset($data['initial_state']) && (int) ($local['archive'] ?? 0) === -2 && $target !== -2) {
            if (
                !checkperm("e{$target}") || !in_array($target, get_workflow_states())
                || sharepoint_import_deletion_state($target)
            ) {
                throw new SyncException(
                    "The synchronisation account cannot move resource #{$resource} to its rule state."
                );
            }
            update_archive_status($resource, $target, [$local['archive']]);
        }
        unset($data['initialising'], $data['initial_state'], $data['removed']);
        $data['etag'] = $tag;
        $data['name'] = $name;
        $data['columns'] = $columns_signature;
        sharepoint_put_mapping($rule_id, $resource, $id, $data);
        sharepoint_log($rule_id, 'info', ($initial ? 'Imported' : 'Updated') . " resource #{$resource}.");
        return $transferred;
    } finally {
        resource_type_config_override($previous_type);
    }
}

/** Defer a claimed queue row briefly so a fatal third-party upload hook cannot starve other files on restart. */
function sharepoint_import_claim(int $ref): void
{
    ps_query(
        'UPDATE sharepoint_import_queue SET next_attempt = DATE_ADD(NOW(), INTERVAL 2 MINUTE) WHERE ref = ?',
        ['i', $ref]
    );
}

/** Retain the affected queue item for retry and log a credential-free diagnostic. */
function sharepoint_import_retry(int $rule, array $job, Throwable $error): void
{
    $detail = $error instanceof SyncException || $error instanceof GraphException
        ? $error->getMessage() : 'ResourceSpace could not complete ingestion.';
    $delay = min(3600, 60 * (2 ** min(6, (int) $job['attempts'])));
    if ($error instanceof GraphException) {
        $delay = max($delay, $error->retryAfter);
    }
    ps_query(
        'UPDATE sharepoint_import_queue SET attempts = attempts + 1,
         next_attempt = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE ref = ?',
        ['i', $delay, 'i', $job['ref']]
    );
    sharepoint_log($rule, 'error', 'Import queue item #' . $job['ref'] . ' will retry. ' . $detail);
}

/** Durably queue a file or traversal location. Replayed pages leave a waiting job's backoff intact. */
function sharepoint_import_enqueue(int $rule, mixed $id, string $kind = 'file'): void
{
    if (!is_string($id) || $id === '' || strlen($id) > 255) {
        throw new SyncException('Microsoft returned an invalid item identifier.');
    }
    ps_query(
        'INSERT INTO sharepoint_import_queue (rule_id, item_id, kind) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE kind = VALUES(kind)',
        ['i', $rule, 's', $id, 's', $kind]
    );
}

/** Queue a bounded page of existing mappings to confirm moves and removals independently by current item ID. */
function sharepoint_import_recheck_mappings(int $rule, array &$state): bool
{
    $rows = ps_query(
        'SELECT ref, item_id FROM sharepoint_map WHERE rule_id = ? AND ref > ? ORDER BY ref LIMIT 20',
        ['i', $rule, 'i', $state['recheck_after'] ?? 0],
        logthis: 0
    );
    foreach ($rows as $row) {
        sharepoint_import_enqueue($rule, $row['item_id']);
        $state['recheck_after'] = $row['ref'];
    }
    return count($rows) < 20;
}

/**
 * Read one drive delta page. Invalidated cursors re-baseline without deleting mappings. A denied delta switches
 * to paged enumeration of the already authorised source folder, without requesting broader application permissions.
 *
 * @param array $rule Locked rule and verified source folder.
 * @param GraphClient $graph Authenticated provider.
 * @param array $state Persistent cursor and reconciliation position.
 * @return array Next checkpoint.
 */
function sharepoint_import_delta_page(array $rule, GraphClient $graph, array $state): array
{
    $ref = (int) $rule['ref'];
    $baseline = empty($state['delta']);
    try {
        $page = $graph->request(
            'GET',
            $state['next'] ?? $state['delta']
                ?? '/drives/' . rawurlencode($rule['drive_id'])
                . '/root/delta?$top=20&$select=id,file,folder,deleted,root,parentReference',
            null,
            ['deltaExcludeParent: true']
        );
    } catch (GraphException $error) {
        if ($error->getCode() === 403) {
            sharepoint_log($ref, 'warning', 'Graph denied drive delta. Switching to scoped folder enumeration.');
            return ['listing' => true];
        }
        if (in_array($error->getCode(), [400, 410], true) && (!$baseline || !empty($state['next']))) {
            sharepoint_log($ref, 'warning', 'The change token expired. A new baseline will check existing mappings.');
            return [];
        }
        throw $error;
    }
    if (!is_array($page['value'] ?? null) || (empty($page['@odata.nextLink']) && empty($page['@odata.deltaLink']))) {
        throw new SyncException('The delta response omitted its items or continuation.');
    }
    foreach ($page['value'] as $change) {
        if (isset($change['root'])) {
            continue;
        }
        // A moved/deleted folder need not produce events for its children. A tombstone can lack its type.
        if (
            !$baseline && !empty($rule['config']['include_subfolders'])
            && (isset($change['folder']) || (isset($change['deleted']) && !isset($change['file'])))
        ) {
            $state['rescan'] = true;
        }
        if (isset($change['folder'])) {
            continue;
        }
        $id = $change['id'] ?? null;
        $parent = $change['parentReference']['id'] ?? null;
        if (
            !$rule['config']['include_subfolders'] && isset($change['file']) && is_string($id)
            && $parent !== null && $parent !== $rule['folder_id'] && sharepoint_mapping($ref, $id) === null
        ) {
            // A known out-of-scope file with no mapping needs neither a transfer nor a move check.
            continue;
        }
        sharepoint_import_enqueue($ref, $id);
    }
    if (!empty($page['@odata.nextLink'])) {
        $state['next'] = $page['@odata.nextLink'];
    } else {
        unset($state['next'], $state['recheck_after']);
        $state['delta'] = $page['@odata.deltaLink'];
        if ($baseline) {
            $state['recheck_needed'] = true;
        } else {
            $state['draining'] = true;
        }
    }
    return $state;
}

/**
 * Traverse one folder page per invocation when drive delta is unavailable. Queue children before checkpointing.
 * Confirm the entire tree is readable before rechecking mapped items for removal, including across crashes.
 *
 * @param array $rule Locked rule and verified source folder.
 * @param GraphClient $graph Authenticated provider.
 * @param array $state Persistent traversal and reconciliation position.
 * @return array Next checkpoint.
 */
function sharepoint_import_directory_page(array $rule, GraphClient $graph, array $state): array
{
    $ref = (int) $rule['ref'];
    if (empty($state['walk_started'])) {
        sharepoint_import_enqueue($ref, $rule['folder_id'], 'folder');
        $state['walk_started'] = true;
        sharepoint_save_state($ref, $state);
    }
    if (empty($state['walk_complete'])) {
        $job = ps_query(
            "SELECT ref, item_id, attempts, next_url FROM sharepoint_import_queue WHERE rule_id = ? AND kind = 'folder'
             AND (next_attempt IS NULL OR next_attempt <= NOW()) ORDER BY ref LIMIT 1",
            ['i', $ref],
            logthis: 0
        )[0] ?? null;
        if ($job !== null) {
            sharepoint_import_claim((int) $job['ref']);
            try {
                $path = $job['next_url'] ?? '/drives/' . rawurlencode($rule['drive_id']) . '/items/'
                    . rawurlencode($job['item_id']) . '/children?$top=20&$select=id,file,folder,remoteItem';
                $page = $graph->request('GET', $path);
                if (!is_array($page['value'] ?? null)) {
                    throw new SyncException('Graph omitted the folder listing.');
                }
                foreach ($page['value'] as $child) {
                    if (isset($child['remoteItem'])) {
                        continue;
                    }
                    if (isset($child['file'])) {
                        sharepoint_import_enqueue($ref, $child['id'] ?? null);
                    } elseif (isset($child['folder']) && $rule['config']['include_subfolders']) {
                        sharepoint_import_enqueue($ref, $child['id'] ?? null, 'folder');
                    }
                }
                if (!empty($page['@odata.nextLink'])) {
                    ps_query(
                        'UPDATE sharepoint_import_queue SET next_url = ?, next_attempt = NULL WHERE ref = ?',
                        ['s', $page['@odata.nextLink'], 'i', $job['ref']]
                    );
                } else {
                    ps_query('DELETE FROM sharepoint_import_queue WHERE ref = ?', ['i', $job['ref']]);
                }
            } catch (Throwable $error) {
                if (
                    $error instanceof GraphException
                    && (($job['next_url'] !== null && in_array($error->getCode(), [400, 404, 410], true))
                        || ($error->getCode() === 404 && $job['item_id'] !== $rule['folder_id']))
                ) {
                    // A child disappeared or its enumeration cursor expired. Finish the other directories and
                    // start a fresh walk; do not apply absence-based changes following an incomplete listing.
                    $state['restart_walk'] = true;
                    sharepoint_save_state($ref, $state);
                    ps_query('DELETE FROM sharepoint_import_queue WHERE ref = ?', ['i', $job['ref']]);
                    return $state;
                }
                sharepoint_import_retry($ref, $job, $error);
                throw $error;
            }
            return $state;
        }
        if (
            ps_query(
                "SELECT ref FROM sharepoint_import_queue WHERE rule_id = ? AND kind = 'folder' LIMIT 1",
                ['i', $ref],
                logthis: 0
            )
        ) {
            throw new SyncException('Folder enumeration is incomplete. Waiting to retry an unavailable directory.');
        }
        if (!empty($state['restart_walk'])) {
            return ['listing' => true];
        }
        $state['walk_complete'] = true;
    }
    if (sharepoint_import_recheck_mappings($ref, $state)) {
        $state['draining'] = true;
    }
    return $state;
}
