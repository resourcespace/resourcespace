<?php

declare(strict_types=1);

use Montala\ResourceSpace\Plugins\SharePoint\GraphClient;
use Montala\ResourceSpace\Plugins\SharePoint\GraphException;
use Montala\ResourceSpace\Plugins\SharePoint\SyncException;

/**
 * Build the source query under the service user's normal search permissions.
 *
 * @return array{0: ?PreparedStatementQuery, 1: bool} Source query and whether access was explicitly denied.
 */
function sharepoint_publish_source(array $config): array
{
    if (!checkperm('s')) {
        return [null, true];
    }
    $mode = $config['source'] ?? 'collection';
    $search = '';
    $types = '';
    $archive = '0';
    $ceiling = 0;
    $filter = null;
    if ($mode === 'collection') {
        $collection = (int) $config['collection'];
        unset($GLOBALS['get_collection_cache'][$collection]);
        if ($collection <= 0 || !collection_readable($collection)) {
            return [null, true];
        }
        $details = get_collection($collection);
        $saved_ref = (int) (($config['saved_search'] ?? 0) ?: ($details['savedsearch'] ?? 0));
        $search = '!collection' . $collection;
        if ($saved_ref > 0) {
            $saved = array_column(get_saved_searches($collection), null, 'ref')[$saved_ref] ?? null;
            if ($saved === null) {
                return [null, false];
            }
            $search = $saved['search'];
            $types = $saved['restypes'] ?? '';
            $archive = $saved['archive'] ?: '0';
            $ceiling = (int) $saved['result_limit'];
        }
    } elseif ($mode === 'filter') {
        // Evaluate the named publishing filter strictly. Account visibility exceptions apply in do_search below.
        $filter = get_filter_match_sql((int) ($config['filter'] ?? 0));
        if ($filter === null) {
            return [null, false];
        }
    } elseif ($mode !== 'all') {
        return [null, false];
    }
    $sql = do_search(
        $search,
        $types,
        $ceiling > 0 ? 'relevance' : 'resourceid',
        $archive,
        stats_logging: false,
        return_refs_only: $ceiling === 0,
        returnsql: true
    );
    if (!$sql instanceof PreparedStatementQuery) {
        return [null, false];
    }
    if ($filter !== null) {
        $sql = new PreparedStatementQuery(
            "SELECT r.ref FROM ({$sql->sql}) r WHERE {$filter->sql}",
            [...$sql->parameters, ...$filter->parameters]
        );
    } elseif ($ceiling > 0) {
        // Preserve saved-search ranking and limit before applying the keyset cursor.
        $sql = new PreparedStatementQuery(
            "SELECT picked.ref FROM ({$sql->sql} LIMIT ?) picked",
            [...$sql->parameters, 'i', $ceiling]
        );
    }
    return [$sql, false];
}

/**
 * Select a page of source results and tracked mappings. An unavailable filter leaves membership unknown,
 * so its absence cannot turn every tracked resource into a removal.
 *
 * @return array{0: array, 1: bool, 2: bool} Candidates, known membership, and confirmed lack of source access.
 */
function sharepoint_publish_candidates(array $rule, int $cursor, int $limit): array
{
    [$source, $source_denied] = sharepoint_publish_source($rule['config']);
    $sql = 'SELECT tracked.resource AS ref, 0 AS member FROM (
        SELECT resource FROM sharepoint_map WHERE rule_id = ? AND resource > ? ORDER BY resource LIMIT ?
    ) tracked';
    $params = ['i', $rule['ref'], 'i', $cursor, 'i', $limit];
    if ($source !== null) {
        $sql .= " UNION ALL SELECT page.ref, 1 AS member FROM (
            SELECT DISTINCT matches.ref FROM ({$source->sql}) matches
            WHERE matches.ref > ? ORDER BY matches.ref LIMIT ?
        ) page";
        $params = array_merge($params, $source->parameters, ['i', $cursor, 'i', $limit]);
    }
    $rows = ps_query(
        "SELECT candidates.ref, MAX(member) AS member FROM ({$sql}) candidates
         GROUP BY candidates.ref ORDER BY candidates.ref LIMIT ?",
        array_merge($params, ['i', $limit])
    );
    return [$rows, $source !== null, $source_denied];
}

/**
 * Apply download and external sharing restrictions in the service account context. Expiry must
 * include hidden metadata fields, as in batch/expiry_notification.php.
 *
 * @param int $ref Resource reference.
 * @param array $config Publishing settings.
 * @return array|null Current resource data, or null where publication is forbidden.
 */
function sharepoint_publish_eligible(int $ref, array $config): ?array
{
    $resource = get_resource_data($ref, false);
    // Effective access can be broader for the worker account. Publication still requires an open, active resource.
    if (!$resource || (int) $resource['archive'] !== 0 || (int) $resource['access'] !== RESOURCE_ACCESS_FULL) {
        return null;
    }
    resource_type_config_override($resource['resource_type']);
    unset($GLOBALS['resource_access_cache'][$ref]);
    $access = get_resource_access($ref);
    if (
        $access !== RESOURCE_ACCESS_FULL || !checkperm('s') || is_anonymous_user() || !empty($GLOBALS['k'])
        || checkperm('T' . $resource['resource_type']) || checkperm('noex')
        || (int) ($GLOBALS['user_dl_limit'] ?? 0) > 0 || !can_share_resource($ref, $access)
        || !resource_download_allowed($ref, $config['rendition'], $resource['resource_type'])
        || !empty($GLOBALS['terms_download']) || core_feature_enabled('conditional_terms')
        || (checkperm('w') && !empty($GLOBALS['watermark']) && !empty($GLOBALS['watermark_open']))
    ) {
        return null;
    }
    $resource['sharepoint_fields'] = [];
    if ($config['columns']) {
        $visible = array_column(get_resource_field_data($ref, external_access: true) ?: [], null, 'ref');
        foreach ($config['columns'] as $column => $field) {
            if (!isset($visible[$field])) {
                return null;
            }
            $resource['sharepoint_fields'][$column] = (string) ($visible[$field]['value'] ?? '');
        }
    }
    $expired = ps_value(
        'SELECT 1 AS value FROM resource_node rn JOIN node n ON n.ref = rn.node
         JOIN resource_type_field f ON f.ref = n.resource_type_field
         WHERE rn.resource = ? AND f.type = ? AND n.name <> ? AND n.name <= NOW() LIMIT 1',
        ['i', $ref, 'i', FIELD_TYPE_EXPIRY_DATE, 's', ''],
        0
    );
    return $expired ? null : $resource;
}

/**
 * Locate a previously attempted reservation. Matching the random marker bytes is essential.
 * A file with the expected name alone can belong to someone else.
 *
 * @param array $rule Publishing rule.
 * @param GraphClient $graph Graph provider.
 * @param array $data Persisted reservation name and nonce.
 * @param string $temp Private temporary file for comparing marker bytes.
 * @return array|null Owned drive item, or null for a missing or unrelated item.
 */
function sharepoint_publish_find_marker(array $rule, GraphClient $graph, array $data, string $temp): ?array
{
    $drive = rawurlencode($rule['drive_id']);
    $folder = $rule['folder_id'] === 'root' ? 'root' : 'items/' . rawurlencode($rule['folder_id']);
    try {
        $item = $graph->request('GET', "/drives/{$drive}/{$folder}:/" . rawurlencode($data['name']));
        if (!isset($item['file'], $item['id']) || ($item['size'] ?? -1) !== strlen($data['marker'])) {
            return null;
        }
        $graph->download($rule['drive_id'], $item['id'], $temp, strlen($data['marker']));
        return file_get_contents($temp) === $data['marker'] ? $item : null;
    } catch (GraphException $e) {
        if ($e->getCode() === 404) {
            return null;
        }
        throw $e;
    }
}

/**
 * Reserve a create-only remote file before uploading customer data. The persisted random marker
 * recovers the exact drive item when the upload committed but its response was lost.
 *
 * @param array $rule Publishing rule.
 * @param GraphClient $graph Graph provider.
 * @param int $ref Resource reference.
 * @param array $data Persisted reservation.
 * @return array{0: array, 1: array} Confirmed drive item and its persisted local data.
 */
function sharepoint_publish_reserve(array $rule, GraphClient $graph, int $ref, array $data): array
{
    $temp = tempnam(sys_get_temp_dir(), 'rs-sp-');
    if ($temp === false) {
        throw new SyncException('Could not create a private reservation file.');
    }
    try {
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            if (file_put_contents($temp, $data['marker']) !== strlen($data['marker'])) {
                throw new SyncException('Could not initialise the reservation file.');
            }
            try {
                $item = $graph->upload($rule['drive_id'], $rule['folder_id'], $data['name'], $temp);
                break;
            } catch (GraphException $e) {
                if ($e->getCode() !== 409) {
                    throw $e;
                }
                $item = sharepoint_publish_find_marker($rule, $graph, $data, $temp);
                if ($item !== null) {
                    break;
                }
                if ($attempt !== 0 || isset($data['collision'])) {
                    throw new SyncException('Both reserved filenames are occupied by unrelated files.');
                }

                // Same suffix on every retry. Neither upload may replace an existing file.
                $suffix = substr(hash('sha256', $data['marker']), 0, 12);
                $data['name'] = pathinfo($data['name'], PATHINFO_FILENAME) . '-' . $suffix . '.'
                    . pathinfo($data['name'], PATHINFO_EXTENSION);
                $data['collision'] = true;
                sharepoint_put_mapping($rule['ref'], $ref, ':reserve-' . $ref, $data);
            }
        }
        if (empty($item['id']) || empty($item['eTag']) || !isset($item['file'])) {
            throw new SyncException('SharePoint did not confirm the file reservation.');
        }
        unset($data['marker']);
        sharepoint_put_mapping($rule['ref'], $ref, $item['id'], $data);
        return [$item, $data];
    } finally {
        if (is_file($temp)) {
            unlink($temp);
        }
    }
}

/**
 * Remove only a mapping's stable item. Never delete by filename or delete a folder. A reservation
 * whose success is uncertain is looked up and verified using its original random contents.
 *
 * @param array $rule Publishing rule.
 * @param GraphClient $graph Graph provider.
 * @param array $map Persisted item mapping.
 * @return void
 */
function sharepoint_publish_withdraw(array $rule, GraphClient $graph, array $map): void
{
    $id = $map['item_id'];
    if (isset($map['data']['marker'])) {
        $temp = tempnam(sys_get_temp_dir(), 'rs-sp-');
        if ($temp === false) {
            throw new SyncException('Could not check the file reservation.');
        }
        try {
            $id = sharepoint_publish_find_marker($rule, $graph, $map['data'], $temp)['id'] ?? '';
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
    if ($id !== '') {
        $path = '/drives/' . rawurlencode($rule['drive_id']) . '/items/' . rawurlencode($id);
        try {
            $item = $graph->request('GET', $path);
            if (($item['id'] ?? null) !== $id || !isset($item['file']) || empty($item['eTag'])) {
                throw new SyncException('SharePoint did not confirm the managed file identity.');
            }
            $graph->request('DELETE', $path, null, ['If-Match: ' . $item['eTag']]);
        } catch (GraphException $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
        }
    }
    sharepoint_drop_mapping((int) $map['ref']);
    sharepoint_log($rule['ref'], 'info', 'Withdrew managed copy of resource ' . $map['resource'] . '.');
}

/**
 * Publish or refresh one authorised resource. File hashes are streamed from disk. Content and
 * mapped metadata have independent fingerprints so changing a title need not resend the file.
 *
 * @param array $rule Publishing rule.
 * @param GraphClient $graph Graph provider.
 * @param array $resource Authorised resource.
 * @param array|null $map Persistent mapping.
 * @return int Source bytes examined, including unchanged files checked by content hash.
 */
function sharepoint_publish_file(array $rule, GraphClient $graph, array $resource, ?array $map): int
{
    $ref = (int) $resource['ref'];
    $config = $rule['config'];
    $size = $config['rendition'];
    if ($size !== '' && !in_array($size, array_column(get_all_image_sizes(false), 'id'), true)) {
        throw new SyncException('Choose a currently available public rendition.');
    }
    $extension = strtolower(get_extension($resource, $size));
    if (!preg_match('/^[a-z0-9]{1,10}$/D', $extension) || is_banned_extension($extension)) {
        throw new SyncException('File extension unavailable or disallowed.');
    }
    $path = get_resource_path($ref, true, $size, false, $extension);
    if (!is_file($path) || !is_readable($path)) {
        throw new SyncException('The requested original or rendition is unavailable.');
    }
    clearstatcache(true, $path);
    $bytes = filesize($path);
    if ($bytes === false || $bytes === 0 || $bytes > sharepoint_file_limit()) {
        throw new SyncException('File is empty or exceeds the transfer limit.');
    }
    $hash = hash_file('sha256', $path);
    if ($hash === false) {
        throw new SyncException('Could not read the selected file.');
    }
    $fields = $resource['sharepoint_fields'];
    $metadata_hash = hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
    $drive = '/drives/' . rawurlencode($rule['drive_id']) . '/items/';
    $data = $map['data'] ?? [];
    $item = null;
    if ($map && !isset($data['marker'])) {
        try {
            $item = $graph->request(
                'GET',
                $drive . rawurlencode($map['item_id']) . '?$select=id,name,file,eTag,cTag,parentReference'
            );
        } catch (GraphException $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
        }
        if ($item !== null && ($item['id'] ?? '') !== $map['item_id']) {
            throw new SyncException('SharePoint returned an unexpected drive item.');
        }
    }
    if ($item !== null) {
        if (!isset($item['file'], $item['parentReference']['id'], $item['eTag'], $item['name'])) {
            throw new SyncException('SharePoint did not confirm the managed file and its location.');
        }
        if (
            $item['parentReference']['id'] !== $rule['managed_folder_id']
            || $item['name'] !== $data['name']
            || strtolower(pathinfo($data['name'], PATHINFO_EXTENSION)) !== $extension
        ) {
            // An item moved elsewhere is still ours, but that location may have a different audience.
            // Recreate it in the rule's folder; never stream new bytes to a moved item or overwrite by name.
            sharepoint_publish_withdraw($rule, $graph, $map);
            $item = null;
            $data = [];
        }
    }
    if ($item === null) {
        if (!isset($data['marker'])) {
            $data = [
                'name' => 'RS-' . $rule['ref'] . '-' . $ref . '.' . $extension,
                'marker' => bin2hex(random_bytes(32)),
            ];
            sharepoint_put_mapping($rule['ref'], $ref, ':reserve-' . $ref, $data);
        }
        [$item, $data] = sharepoint_publish_reserve($rule, $graph, $ref, $data);
    }
    if (empty($item['id']) || !isset($item['file']) || empty($item['eTag'])) {
        throw new SyncException('SharePoint did not confirm the managed file.');
    }
    $remote_tag = $item['cTag'] ?? $item['eTag'];
    $remote_modified = ($data['etag'] ?? '') !== $item['eTag'];
    $content_changed = ($data['hash'] ?? null) !== $hash || ($data['content_tag'] ?? null) !== $remote_tag;
    $metadata_changed = $fields && (($data['metadata_hash'] ?? '') !== $metadata_hash || $remote_modified);
    if (!$content_changed && !$metadata_changed) {
        return $bytes;
    }

    $id = $item['id'];
    if ($content_changed) {
        $uploaded = $graph->upload($rule['drive_id'], $rule['folder_id'], $data['name'], $path, $id, $item['eTag']);
        if (($uploaded['id'] ?? null) !== $id || empty($uploaded['eTag'])) {
            throw new SyncException('SharePoint did not confirm the managed upload.');
        }
        $item = $uploaded;
        if ($metadata_changed) {
            // A later failed field PATCH must remain pending even after the file upload succeeds.
            unset($data['metadata_hash']);
        }
        $data['hash'] = $hash;
        $data['content_tag'] = $item['cTag'] ?? $item['eTag'];
        $data['etag'] = $item['eTag'];
        sharepoint_put_mapping($rule['ref'], $ref, $id, $data);
    }
    if ($metadata_changed) {
        $item_path = $drive . rawurlencode($id) . '?$select=id,eTag,cTag,sharepointIds';
        $info = $graph->request('GET', $item_path);
        $ids = $info['sharepointIds'] ?? [];
        if (empty($ids['listId']) || empty($ids['listItemId'])) {
            throw new SyncException('Document library column identifiers were unavailable.');
        }
        $fields_path = '/sites/' . rawurlencode($rule['site_id']) . '/lists/' . rawurlencode($ids['listId'])
            . '/items/' . rawurlencode((string) $ids['listItemId']) . '/fields';
        $graph->request('PATCH', $fields_path, $fields);
        $info = $graph->request('GET', $item_path);
        $data['metadata_hash'] = $metadata_hash;
        $data['etag'] = $info['eTag'];
        // A concurrent external edit between PATCH and GET must still be detected next time.
        $data['content_tag'] = isset($item['cTag']) ? $item['cTag'] : $info['eTag'];
        sharepoint_put_mapping($rule['ref'], $ref, $id, $data);
    }
    sharepoint_log($rule['ref'], 'info', 'Published resource ' . $ref . '.');
    return $bytes;
}

/**
 * Reconcile up to twenty resources. Checkpoint each decision; transient provider-wide failures
 * leave the cursor on the previous item. File-specific failures are reported and retried next cycle.
 *
 * @param array $rule Locked publishing rule.
 * @param GraphClient $graph Graph provider.
 * @return bool Whether the scan completed.
 */
function sharepoint_run_publish(array $rule, GraphClient $graph): bool
{
    $rule['ref'] = (int) $rule['ref'];
    $rule['config'] += [
        'saved_search' => 0,
        'rendition' => '',
        'columns' => [],
        'removed' => 'remove',
        'ineligible' => 'remove',
    ];
    $rule['managed_folder_id'] = $rule['folder_id'];
    if ($rule['folder_id'] === 'root') {
        $folder = $graph->request('GET', '/drives/' . rawurlencode($rule['drive_id']) . '/root?$select=id,folder');
        if (!isset($folder['folder'], $folder['id'])) {
            throw new SyncException('The destination library root is unavailable.');
        }
        $rule['managed_folder_id'] = $folder['id'];
    }
    $cursor = (int) ($rule['state']['cursor'] ?? 0);
    $errors = (int) ($rule['state']['errors'] ?? 0);
    [$rows, $known, $source_denied] = sharepoint_publish_candidates($rule, $cursor, 20);
    if (!$known && !$source_denied && ($rule['config']['source'] ?? 'collection') === 'filter') {
        throw new UnexpectedValueException('sharepoint_filter_unavailable');
    }
    $ineligible = 0;
    $bytes = 0;
    $processed = 0;
    $started = microtime(true);
    foreach ($rows as $row) {
        $ref = (int) $row['ref'];
        $map = sharepoint_resource_mapping($rule['ref'], $ref);
        $previous_type = $GLOBALS['resource_type_config_override_last'] ?? 0;
        try {
            $resource = $source_denied ? null : sharepoint_publish_eligible($ref, $rule['config']);
            if ($resource !== null && $known && $row['member']) {
                $bytes += sharepoint_publish_file($rule, $graph, $resource, $map);
            } elseif ($map === null) {
                ++$ineligible;
            } else {
                $policy = $resource === null ? 'ineligible' : 'removed';
                if (($resource === null || $known) && $rule['config'][$policy] === 'remove') {
                    sharepoint_publish_withdraw($rule, $graph, $map);
                }
            }
        } catch (RuntimeException $e) {
            if (
                $e instanceof GraphException
                && ($e->retryAfter > 0 || in_array($e->getCode(), [401, 429, 503, 504], true))
            ) {
                throw $e;
            }
            ++$errors;
            // Provider errors are sanitised at the transport boundary. Never log an unexpected exception's raw text.
            $detail = $e instanceof SyncException || $e instanceof GraphException
                ? $e->getMessage()
                : 'Operation failed.';
            sharepoint_log($rule['ref'], 'error', 'Resource ' . $ref . '. ' . $detail);
        } finally {
            // Restore the service account's context before selecting the next resource or rule.
            resource_type_config_override($previous_type);
        }
        sharepoint_save_state($rule['ref'], ['cursor' => $ref, 'errors' => $errors]);
        ++$processed;
        if ($bytes >= SHAREPOINT_BATCH_BYTES || microtime(true) - $started >= SHAREPOINT_BATCH_SECONDS) {
            break;
        }
    }
    if ($ineligible > 0) {
        sharepoint_log($rule['ref'], 'info', "$ineligible resources skipped by access, workflow or expiry checks.");
    }
    if ($processed < count($rows) || count($rows) === 20) {
        return false;
    }
    sharepoint_save_state($rule['ref'], []);
    if (!$known) {
        throw new SyncException('Source collection or saved search is unavailable.');
    }
    if ($errors > 0) {
        throw new SyncException('Some files could not be published. See the activity log.');
    }
    return true;
}
