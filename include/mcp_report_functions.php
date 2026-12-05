<?php

const MCP_REPORT_MAX_RESOURCES = 10000;

/** Validate inclusive event dates and return a parameterised restriction on the log event date. */
function mcp_event_dates(array $args, string $column = 'r.date'): PreparedStatementQuery
{
    require_once __DIR__ . '/log_functions.php';
    $from = $args['date_from'] ?? '';
    $to = $args['date_to'] ?? '';
    if (($args['date_from'] ?? null) === '' || ($args['date_to'] ?? null) === '') {
        throw new DomainException('Use YYYY-MM-DD for event dates.');
    }
    foreach ([$from, $to] as $date) {
        if ($date !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || !validateDatetime($date, 'Y-m-d'))) {
            throw new DomainException('Use YYYY-MM-DD for event dates.');
        }
    }
    if ($from !== '' && $to !== '' && $from > $to) {
        throw new DomainException('The end date precedes the start date.');
    }
    return log_date_condition($column, ['from' => $from, 'to' => $to]);
}

/**
 * Collect authorised resource references from native search in bounded pages.
 * Applying effective access in PHP retains custom group, workflow and plugin behaviour.
 * @param array $args Search and report arguments.
 * @param bool $metadata_dates Filter metadata dates rather than download event dates.
 * @param bool $count_only Request only the native search total.
 * @return ($count_only is true ? int : array) Lightweight rows keyed by resource ID, or the accessible search count.
 */
function mcp_report_population(array $args, bool $metadata_dates, bool $count_only = false): array|int
{
    $type = $args['resource_type'] ?? 0;
    if ($type && !in_array($type, array_column(get_resource_types(), 'ref'))) {
        throw new DomainException('Resource type unavailable.');
    }
    $state = $args['workflow_state'] ?? 0;
    if (isset($args['workflow_state']) && (!in_array($state, get_workflow_states()) || checkperm('z' . $state))) {
        throw new DomainException('Workflow state unavailable.');
    }
    $query = $args['query'] ?? '';
    mcp_check_search_source($query);
    $search_args = $metadata_dates ? $args : array_diff_key($args, array_flip(['date_from', 'date_to']));
    $query = mcp_search_expression($search_args, null, $query);
    $population = [];
    $GLOBALS['pagename'] = 'search';
    foreach ($GLOBALS['plugins'] as $plugin) {
        register_plugin($plugin);
    }
    if ($count_only) {
        $result = mcp_native_search($query, (string) ($type ?: ''), 'resourceid', $state, 0, 1, 'asc');
        return (int) $result['total'];
    }
    for ($offset = 0; ; $offset += 250) {
        $result = mcp_native_search($query, (string) ($type ?: ''), 'resourceid', $state, $offset, 250, 'asc', check_each_resource: true);
        // Seed the native access cache's resource data for rows without custom access joins.
        get_resource_data_batch(array_column($result['data'], 'ref'));
        foreach ($result['data'] as $row) {
            resource_type_config_override($row['resource_type']);
            $access = (int) get_resource_access($row['ref']);
            if (checkperm('T' . $row['resource_type']) || !in_array($access, [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true)) {
                continue;
            }
            $id = (int) $row['ref'];
            if (count($population) >= MCP_REPORT_MAX_RESOURCES && !isset($population[$id])) {
                throw new DomainException('Narrow the report search or resource type. The report limit is 10000 matching resources.');
            }
            $population[$id] = [
                'ref' => $id, 'resource_type' => (int) $row['resource_type'], 'workflow_state' => (int) $row['archive'],
                'file_extension' => $row['file_extension'], 'creation_month' => substr((string) $row['creation_date'], 0, 7),
                'access' => $access,
            ];
        }
        if ($offset + 250 >= $result['total'] || !$result['data']) {
            break;
        }
    }
    return $population;
}

/** Aggregate visible values of an applicable field, counting distinct resources per value. */
function mcp_field_report(string $name, array $args, array $population): array
{
    $field = $args['field'];
    $entry = mcp_field_catalogue($args['resource_type'] ?? null)[$field] ?? null;
    if (!$entry) {
        throw new DomainException('Metadata field unavailable.');
    }
    $definition = get_resource_type_field($field);
    $refs = [];
    foreach ($population as $id => $row) {
        resource_type_config_override($row['resource_type']);
        if (
            in_array($row['resource_type'], $entry['resource_types']) && metadata_field_view_access($field)
            && (!$definition['hide_when_restricted'] || $row['access'] === RESOURCE_ACCESS_FULL)
        ) {
            $refs[] = $id;
        }
    }
    if ($name === 'get_field_value_counts' && ($args['usage'] ?? '') === 'unused') {
        if (!$entry['options_available']) {
            throw new DomainException('Select a visible field with a discoverable option list.');
        }
        $where = '';
        $params = ['i', $field];
        if ($refs) {
            $where = ' AND NOT EXISTS (SELECT 1 FROM resource_node rn WHERE rn.node = n.ref AND rn.resource IN ('
                . ps_param_insert(count($refs)) . '))';
            $params = array_merge($params, ps_param_fill($refs, 'i'));
        }
        $query = new PreparedStatementQuery("SELECT n.ref AS node, n.parent, n.name AS value, 0 AS resources
            FROM node n WHERE n.resource_type_field = ? AND n.active = 1 {$where} ORDER BY n.name, n.ref", $params);
        $page = sql_limit_with_total_count($query, $args['limit'] ?? 25, $args['offset'] ?? 0);
        foreach ($page['data'] as &$value) {
            $value['value'] = i18n_get_translated($value['value']);
            $value['resources'] = 0;
        }
        return mcp_result(['field' => $field, 'values' => $page['data'], 'total' => $page['total']]);
    }
    $values = [];
    $populated = $distinct = 0;
    if ($refs) {
        $where = ' FROM resource_node rn JOIN node n ON n.ref = rn.node WHERE n.resource_type_field = ?
            AND rn.resource IN (' . ps_param_insert(count($refs)) . ") AND TRIM(n.name) <> '' AND n.active = 1";
        $params = ['i', $field, ...ps_param_fill($refs, 'i')];
        if ($name === 'get_field_value_counts') {
            $fixed = in_array($definition['type'], $GLOBALS['FIXED_LIST_FIELD_TYPES']);
            $option_columns = $fixed ? ', n.ref AS node, n.parent' : '';
            $group = $fixed ? 'n.ref, n.name, n.parent' : 'n.name';
            $order = ($args['sort_by'] ?? '') === 'value' ? 'n.name ASC' : 'resources DESC, n.name ASC';
            $order .= $fixed ? ', n.ref ASC' : '';
            $values = ps_query('SELECT n.name AS value, COUNT(DISTINCT rn.resource) AS resources' . $option_columns . $where
                . " GROUP BY $group ORDER BY $order LIMIT ?, ?", [...$params, 'i', $args['offset'] ?? 0, 'i', $args['limit'] ?? 25]);
            foreach ($values as &$value) {
                $value['value'] = i18n_get_translated($value['value']);
                $value['resources'] = (int) $value['resources'];
            }
        } else {
            $distinct_column = in_array($definition['type'], $GLOBALS['FIXED_LIST_FIELD_TYPES']) ? 'n.ref' : 'n.name';
            $stats = ps_query("SELECT COUNT(DISTINCT rn.resource) AS populated, COUNT(DISTINCT $distinct_column) AS distinct_values"
                . $where, $params)[0];
            $populated = (int) $stats['populated'];
            $distinct = (int) $stats['distinct_values'];
        }
    }
    if ($name === 'get_field_value_counts') {
        return mcp_result(['field' => $field, 'values' => $values]);
    }
    $applicable = count($refs);
    return mcp_result(['field' => $field, 'applicable' => $applicable, 'populated' => $populated,
        'empty' => $applicable - $populated, 'distinct_values' => $distinct,
        'percentage_populated' => $applicable ? round(100 * $populated / $applicable, 2) : null]);
}

/** Report recorded downloads on an authorised resource population, without user identities. */
function mcp_download_report(array $args, array $population): array
{
    $refs = array_keys($population);
    $range = mcp_event_dates($args);
    if (!$refs) {
        return mcp_result(['total' => 0, 'groups' => []]);
    }
    $group = match ($args['group_by'] ?? 'resource') {
        'day' => 'DATE(r.date)',
        'month' => "DATE_FORMAT(r.date, '%Y-%m')",
        default => 'r.resource',
    };
    $where = ' FROM resource_log r WHERE r.resource IN (' . ps_param_insert(count($refs)) . ')
        AND BINARY r.type = ? AND ' . $range->sql;
    $params = [...ps_param_fill($refs, 'i'), 's', LOG_CODE_DOWNLOADED, ...$range->parameters];
    $total = ps_value('SELECT COUNT(*) AS value' . $where, $params, 0);
    $rows = ps_query("SELECT $group AS value, COUNT(*) AS downloads" . $where
        . " GROUP BY $group ORDER BY downloads DESC, value LIMIT ?, ?", [...$params, 'i', $args['offset'] ?? 0, 'i', $args['limit'] ?? 25]);
    foreach ($rows as &$row) {
        $row['downloads'] = (int) $row['downloads'];
    }
    return mcp_result(['total' => (int) $total, 'groups' => $rows]);
}

/** Identify matching stored original-file checksums within the authorised population. */
function mcp_duplicates(array $args, array $population): array
{
    $refs = array_keys($population);
    $groups = [];
    if ($refs) {
        $rows = ps_query("SELECT ref, file_checksum FROM resource WHERE file_checksum <> '' AND ref IN ("
            . ps_param_insert(count($refs)) . ') ORDER BY ref', ps_param_fill($refs, 'i'));
        foreach ($rows as $row) {
            $groups[$row['file_checksum']][] = $row['ref'];
        }
    }
    $groups = array_values(array_filter($groups, static fn(array $members): bool => count($members) > 1));
    $page = array_slice($groups, $args['offset'] ?? 0, $args['limit'] ?? 25);
    $result = [];
    foreach ($page as $members) {
        $resources = [];
        foreach (array_slice($members, 0, 100) as $id) {
            $resources[] = ['ref' => (int) $id, 'resource_type' => $population[$id]['resource_type'],
                'file_extension' => $population[$id]['file_extension'],
                'url' => generateURL($GLOBALS['baseurl'] . '/pages/view.php', ['ref' => $id])];
        }
        $result[] = ['basis' => 'matching_original_file_checksum', 'count' => count($members), 'resources' => $resources];
    }
    return mcp_result(['total' => count($groups), 'groups' => $result]);
}

/** Run one of the explicitly supported analytical operations over a permission-filtered search. */
function mcp_report(string $name, array $args): array
{
    if ($name === 'get_resource_counts' && !isset($args['group_by'])) {
        return mcp_result(['total' => mcp_report_population($args, true, true), 'groups' => []]);
    }
    $population = mcp_report_population($args, $name === 'get_resource_counts');
    switch ($name) {
        case 'get_field_statistics':
        case 'get_field_value_counts':
            return mcp_field_report($name, $args, $population);
        case 'get_download_statistics':
            return mcp_download_report($args, $population);
        case 'find_duplicate_resources':
            return mcp_duplicates($args, $population);
        case 'get_resource_counts':
            $rows = [];
            if (isset($args['group_by'])) {
                $counts = array_count_values(array_map('strval', array_column($population, $args['group_by'])));
                arsort($counts);
                foreach ($counts as $value => $count) {
                    $rows[] = ['value' => $value, 'count' => $count];
                }
            }
            return mcp_result(['total' => count($population), 'groups' => array_slice($rows, $args['offset'] ?? 0, $args['limit'] ?? 25)]);
        default:
            throw new DomainException('Unknown report.');
    }
}
