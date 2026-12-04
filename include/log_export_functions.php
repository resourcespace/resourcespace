<?php

declare(strict_types=1);

/**
 * Read and validate export filters before running or queuing an export.
 *
 * @return array Normalised log filters.
 * @throws InvalidArgumentException For an invalid scope, target or date range.
 */
function log_export_request(): array
{
    global $lang;
    $scope = getval('scope', '');
    $range = log_date_range();
    if ($range === null) {
        throw new InvalidArgumentException($lang['log_export_dates']);
    }
    $filters = ['scope' => $scope] + $range;
    if ($scope === 'system') {
        foreach (['actasuser', 'table_reference'] as $key) {
            $value = getval($key, '0');
            if (!ctype_digit($value)) {
                throw new InvalidArgumentException($lang['error_invalid_input']);
            }
            $filters[$key] = (int) $value;
        }
        $filters['table'] = getval('table', '');
        $filters['log_search'] = getval('log_search', '');
    } elseif (in_array($scope, ['resource', 'collection'], true)) {
        $filters['ref'] = (int) getval('ref', 0, false, 'is_int_loose');
        if ($filters['ref'] <= 0) {
            throw new InvalidArgumentException($lang['error_invalid_input']);
        }
        if ($scope === 'resource') {
            $filters['filter_by_type'] = getval('filter_by_type', '');
            $filters['filter_by_usageoption'] = getval('filter_by_usageoption', null, false, 'is_int_loose');
        }
    } else {
        throw new InvalidArgumentException($lang['error_invalid_input']);
    }
    return $filters;
}

/**
 * Check current log permissions in the request, worker and prepared-download paths.
 *
 * @param array $filters Normalised filters.
 * @return bool Whether the active user can export this scope.
 */
function log_export_allowed(array $filters): bool
{
    global $userref, $k;
    if (!$userref || is_anonymous_user() || !empty($k)) {
        return false;
    }
    switch ($filters['scope']) {
        case 'resource':
            return checkperm('v') || can_view_download_log($filters['ref'], $filters['filter_by_type']);
        case 'collection':
            return collection_readable($filters['ref']) && can_view_collection_log(get_collection($filters['ref']));
        case 'system':
            if (!checkperm_user_edit($userref)) {
                return false;
            }
            return !$filters['actasuser'] || checkperm('a')
                || (($user = get_user($filters['actasuser'])) && checkperm_user_edit($user));
    }
    return false;
}

/**
 * Bind prepared files to the requesting user's effective permissions and plugin set.
 *
 * @return string Opaque authorisation fingerprint.
 */
function log_export_access_signature(): string
{
    global $userref, $usergroup, $userpermissions;
    $permissions = array_values($userpermissions);
    sort($permissions);
    // Match the order used by a fresh request so existing queued jobs and prepared files remain valid.
    $plugins = register_group_access_plugins((int) $usergroup, get_global_plugin_names(), false);
    return hash('sha256', serialize([(int) $userref, (int) $usergroup, $permissions, $plugins]));
}

/**
 * Read a log in bounded keyset pages. Combined log sources use timestamp and ID
 * so equal timestamps and identical-looking events retain separate identities.
 *
 * @param array $filters Normalised and authorised filters.
 * @param string $source Activity, collection or resource.
 * @return Generator Log records for the selected source.
 */
function log_export_source(array $filters, string $source): Generator
{
    $system = $filters['scope'] === 'system';
    $table = $source . '_log';
    $alias = $system ? $table : ($source === 'resource' ? 'r' : 'c');
    $date = $alias . ($source === 'activity' ? '.logged' : '.date');
    $range = $system ? new PreparedStatementQuery('TRUE') : log_date_condition($date, $filters);
    $cursor = new PreparedStatementQuery();
    do {
        $restriction = $range->withStatement($cursor);
        if ($system) {
            $conditions = system_log_conditions($filters);
            $conditions[$table] = $conditions[$table]->withStatement($restriction, new PreparedStatementQuery(' AND '));
            $candidate_limit = $filters['log_search'] === '' && $filters['table'] === '' ? 256 : null;
            $query = activity_log_source_queries($filters['log_search'], $conditions, $candidate_limit)[$source];
            $query = activity_log_table_filter($query, $filters['table'], $filters['table_reference']);
            $query->sql .= ' ORDER BY datetime DESC, event_ref DESC';
        } elseif ($source === 'resource') {
            $columns = [];
            if ($filters['filter_by_type'] !== '') {
                $columns['r.type'] = $filters['filter_by_type'];
            }
            if ($filters['filter_by_usageoption'] !== null && $filters['filter_by_usageoption'] >= 0) {
                $columns['r.usageoption'] = $filters['filter_by_usageoption'];
            }
            $query = resource_log_query($filters['ref'], $columns, $restriction);
        } else {
            $collection = new PreparedStatementQuery('c.collection = ? AND ', ['i', $filters['ref']]);
            $query = collection_log_query($collection->withStatement($restriction));
        }
        $rows = ps_query($query->sql . ' LIMIT 256', $query->parameters);
        foreach ($rows as $row) {
            yield $row;
        }
        if (count($rows) < 256) {
            return;
        }
        $last = end($rows);
        $ref = $last['event_ref'] ?? $last['ref'];
        $cursor = new PreparedStatementQuery(" AND {$alias}.ref < ?", ['i', $ref]);
        if ($system) {
            $stamp = $last['datetime'];
            $cursor = $stamp === null
                ? $cursor->withStatement(new PreparedStatementQuery(" AND {$date} IS NULL"))
                : new PreparedStatementQuery(
                    " AND ({$date} < ? OR ({$date} = ? AND {$alias}.ref < ?) OR {$date} IS NULL)",
                    ['s', $stamp, 's', $stamp, 'i', $ref]
                );
        }
    } while (true);
}

/**
 * Project a log event onto the public CSV columns. Free-form system configuration,
 * job payloads and sharing notes may contain secrets and are never serialised.
 *
 * @param array $filters Authorised scope.
 * @param string $source Log source.
 * @param array $row Database record.
 * @return array Scalar CSV cells.
 */
function log_export_cells(array $filters, string $source, array $row): array
{
    global $lang, $download_usage_options, $download_usage_options_retired;
    $system = $filters['scope'] === 'system';
    $code = $row['event_code'] ?? $row['type'];
    $stamp = $row['datetime'] ?? $row['date'] ?? '';
    $action = $row['operation'] ?? $lang[($source === 'collection' ? 'collectionlog-' : 'log-') . $code]
        ?? $lang['log_code_' . $code] ?? $code;
    $user = $system ? ($row['user'] ?? $lang['system_user_default']) : ($row['fullname'] ?? '');
    $resource = $row['resource'] ?? null;
    $collection = $row['collection_ref'] ?? ($filters['scope'] === 'collection' ? $filters['ref'] : null);
    if ($system && ($row['table'] ?? '') === 'resource') {
        $resource = $row['table_reference'];
    } elseif ($system && ($row['table'] ?? '') === 'collection') {
        $collection = $row['table_reference'];
    }
    $notes = $field = $change = $usage = '';
    if ($source === 'resource') {
        $external = !empty($row['access_key']);
        if (!$system && $external) {
            $user = $lang['externalusersharing'];
        }
        $field_id = $row['field_ref'] ?? $row['field'] ?? 0;
        if ($code === LOG_CODE_DOWNLOADED) {
            $option = $row['usageoption'];
            $label = $download_usage_options[$option] ?? $download_usage_options_retired[$option] ?? '';
            $usage = $option !== null && $option >= 0 ? i18n_get_translated($label) : '';
            $notes = $row['notes'] ?? '';
        } elseif (
            $field_id && metadata_field_view_access($field_id)
            && in_array($code, [LOG_CODE_EDITED, LOG_CODE_MULTI_EDITED], true)
        ) {
            $field = lang_or_i18n_get_translated($row['resource_field'] ?? $row['title'] ?? '', 'fieldtitle-');
            $change = $row['diff'] ?? preg_replace('/^<pre>|<\/pre>$/', '', (string) ($row['difference'] ?? ''));
        }
        if ($external) {
            $notes = str_replace($row['access_key'], '', $notes);
        }
    }
    if ($system || $source === 'resource') {
        $hook_row = $system ? ['username' => $row['user'], 'access_key' => $row['access_key']] : $row;
        ob_start();
        try {
            $hidden = hook('userdisplay', $system ? 'admin_system_log' : 'log', [$hook_row]);
        } finally {
            ob_end_clean();
        }
        if ($hidden) {
            $user = $notes = '';
        }
    }
    return [
        $stamp ? (new DateTimeImmutable($stamp))->format(DATE_ATOM) : '',
        $user, $action, $resource ?: '', $collection ?: '', $field, $change, $usage, $notes,
    ];
}

/**
 * Write matching events to a stream using an indexed cursor per source and a
 * consistent transaction. Stop after detecting the first row above the inline limit.
 *
 * @param resource $stream Writable temporary stream.
 * @param array $filters Authorised log filters.
 * @param ?int $limit Maximum rows to write, or null for the background worker.
 * @return int Number of rows seen, capped at limit plus one.
 */
function write_log_export($stream, array $filters, ?int $limit): int
{
    global $lang;
    $sources = $filters['scope'] === 'system' ? ['activity', 'collection', 'resource'] : [$filters['scope']];
    $streams = [];
    $count = 0;
    if (!db_begin_transaction('log_export', true)) {
        throw new RuntimeException('Unable to start log export transaction');
    }
    try {
        foreach ($sources as $source) {
            $streams[$source] = log_export_source($filters, $source);
        }
        $header = [
            'date', 'user', 'action', 'resourceid', 'collectionid', 'field', 'difference', 'usage', 'fieldtitle-notes',
        ];
        if (fputcsv($stream, array_map(static fn ($key) => $lang[$key], $header), ',', '"', '', "\r\n") === false) {
            throw new RuntimeException('Unable to write log export header');
        }
        while ($streams !== []) {
            $selected = null;
            foreach ($streams as $source => $rows) {
                if (!$rows->valid()) {
                    unset($streams[$source]);
                    continue;
                }
                $date = $rows->current()['datetime'] ?? '';
                if ($selected === null || $date > ($streams[$selected]->current()['datetime'] ?? '')) {
                    $selected = $source;
                }
            }
            if ($selected === null) {
                break;
            }
            ++$count;
            if ($limit !== null && $count > $limit) {
                break;
            }
            $cells = log_export_cells($filters, $selected, $streams[$selected]->current());
            foreach ($cells as &$cell) {
                $cell = (string) $cell;
                if (preg_match('/^(?:[\t\r\n]|[\s\x{FEFF}]*[=+@\-＝＋＠－])/u', $cell)) {
                    $cell = "'" . $cell;
                }
            }
            unset($cell);
            if (fputcsv($stream, $cells, ',', '"', '', "\r\n") === false) {
                throw new RuntimeException('Unable to write log export row');
            }
            $streams[$selected]->next();
        }
    } finally {
        db_end_transaction('log_export', true);
    }
    return $count;
}

/**
 * Return the protected storage path for a job's prepared export.
 *
 * @param int $job Job reference.
 * @return string Absolute path in the temporary download store.
 */
function log_export_path(int $job): string
{
    global $scramble_key;
    $name = hash_hmac('sha256', 'log_export:' . $job, $scramble_key);
    return get_temp_dir(false, 'user_downloads') . '/' . $name . '.csv';
}

/**
 * Send the contents of an opened CSV file.
 *
 * @param resource $stream Readable CSV stream positioned at the beginning.
 * @param string $scope Validated log scope used for the download filename.
 * @return void
 */
function send_log_export($stream, string $scope): void
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $scope . '-log.csv"');
    header('Cache-Control: private, no-store');
    fpassthru($stream);
}

/**
 * Prepare a small export immediately or submit an oversized result for background processing.
 *
 * @param array $filters Validated export request.
 * @return string Status message, or an empty string after delivering the file.
 */
function process_log_export(array $filters): string
{
    global $log_export_offline_limit, $offline_job_queue, $lang, $userref;
    if (!log_export_allowed($filters)) {
        http_response_code(403);
        return $lang['error-permissiondenied'];
    }
    $limit = max(0, (int) $log_export_offline_limit);
    $stream = fopen('php://temp', 'w+b');
    if ($stream === false) {
        throw new RuntimeException('Unable to open temporary log export');
    }
    try {
        $count = write_log_export($stream, $filters, $limit);
        if ($count === 0) {
            return $lang['nodata'];
        }
        if ($count <= $limit) {
            rewind($stream);
            send_log_export($stream, $filters['scope']);
            return '';
        }
    } finally {
        fclose($stream);
    }
    if (!$offline_job_queue) {
        return $lang['log_export_limit'];
    }
    $data = ['filters' => $filters, 'access' => log_export_access_signature()];
    if (function_exists('posix_geteuid')) {
        $data['web_uid'] = posix_geteuid();
    }
    $job = job_queue_add(
        'log_export',
        $data,
        $userref,
        '',
        $lang['log_export_ready'],
        $lang['log_export_failed'],
        'log_export_' . hash('sha256', serialize([$userref, $data]))
    );
    return is_int_loose($job) ? str_replace('[jobnumber]', (string) $job, $lang['oj-creation-success'])
        : ($job ?: $lang['log_export_failed']);
}

/**
 * Deliver a finished export only to its owner with the required current access.
 *
 * @param int $jobref Requested job.
 * @return string Error message, or an empty string after sending the CSV.
 */
function download_prepared_log_export(int $jobref): string
{
    global $lang, $userref;
    $job = job_queue_get_job($jobref);
    if (
        !$job || $job['type'] !== 'log_export'
        || (int) $job['user'] !== (int) $userref || $job['status'] != STATUS_COMPLETE
    ) {
        http_response_code(404);
        return $lang['downloadfile_nofile'];
    }
    $data = json_decode($job['job_data'], true);
    if (!log_export_allowed($data['filters']) || $data['access'] !== log_export_access_signature()) {
        http_response_code(403);
        return $lang['error-permissiondenied'];
    }
    $path = log_export_path($jobref);
    if (time() >= ($data['expires'] ?? 0) || !is_file($path)) {
        http_response_code(404);
        return $lang['downloadfile_nofile'];
    }
    if (!is_readable($path)) {
        http_response_code(503);
        return str_replace('[jobnumber]', (string) $jobref, $lang['log_export_file_unreadable']);
    }
    $stream = fopen($path, 'rb');
    if ($stream === false) {
        http_response_code(503);
        return str_replace('[jobnumber]', (string) $jobref, $lang['log_export_file_unreadable']);
    }
    try {
        send_log_export($stream, $data['filters']['scope']);
    } finally {
        fclose($stream);
    }
    return '';
}
