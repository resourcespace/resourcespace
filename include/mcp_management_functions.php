<?php

/**
 * Declare bounded management and inspection reads. The catalogue is public, data access is checked on every call.
 * @return array Tool declarations in the format used by mcp_extended_tools().
 */
function mcp_management_tools(): array
{
    $page = ['offset', 'limit'];
    $dates = ['date_from', 'date_to'];
    $rows = ['rows' => ['type' => 'array', 'items' => ['type' => 'object']], 'total' => ['type' => 'integer']];
    $scope = ['ref', 'record', 'query', ...$dates, ...$page];
    return [
        'get_resources' => ['Inspect up to ten resource references. Each item has independent access checks. Select metadata_fields or limit per-resource metadata and alternatives. Administrators can check original file presence with inspection=storage.',
            ['refs', 'metadata_fields', ...$page], ['refs'], ['resources' => $rows['rows']], ['inspection' => ['metadata', 'storage']]],
        'audit_resources' => ['Find visible assets missing every supplied metadata field, with licence or consent gaps, recorded integrity failures, missing previews or no retained downloads. Resource dates refer to creation or modification. Order by largest original file if needed.',
            ['missing_fields', 'record', 'query', 'resource_type', 'workflow_state', ...$dates, ...$page], [], $rows,
            ['condition' => ['inventory', 'no_licence', 'linked_licence', 'multiple_licence', 'expired_licence', 'no_consent', 'linked_consent', 'multiple_consent', 'withdrawn_consent', 'no_preview', 'no_download', 'integrity_failure'],
            'access' => ['open', 'restricted'], 'date_basis' => ['created', 'modified'], 'order_by' => ['ref', 'largest']]],
        'get_processing_jobs' => ['Read recorded job states and scheduled dates. Administrators can inspect the queue. Other users see their own jobs.',
            $page, [], $rows, []],
        'get_collection_searches' => ['Inspect stored search criteria for a collection you own or manage. Does not execute or refresh its searches.',
            ['collection', ...$page], ['collection'], $rows, []],
        'get_brand_guidelines' => ['List Brand Guidelines pages and sections with links to the current guidance.', $page, [], $rows, []],
        'get_workflow_transitions' => ['Describe transitions the Workflow plugin would offer on this resource. Returns actions as data.',
            ['ref', ...$page], ['ref'], $rows, []],
        'get_notifications' => ['Inspect your notification dates, IDs and read status. Message bodies and links may contain private credentials and are omitted.',
            $page, [], $rows, []],
        'get_search_statistics' => ['Installation administrator report of recorded keyword usage or keywords returning no results. Inclusive dates span at most four years.',
            [...$dates, ...$page], $dates, $rows, ['metric' => ['keyword_usage', 'no_results']]],
        'get_plugin_fields' => ['Discover existing transcript, OCR, AI-tag and other plugin metadata for an accessible resource type. Use the returned field IDs with search_resources or get_resource.',
            ['resource_type', ...$page], ['resource_type'], $rows, []],
        'get_metadata_completeness' => ['Compare completeness for up to ten specified fields over the same accessible search population. Percentages exclude inapplicable or hidden fields.',
            ['metadata_fields', 'query', 'resource_type', 'workflow_state'], ['metadata_fields'], $rows, []],
        'find_similar_resources' => ['Find visible images using stored CLIP image vectors. Near-duplicate uses the higher configured threshold. Results are a bounded candidate set. Named-person mode uses visible, recorded face tags.',
            ['ref', ...$page], ['ref'], $rows, ['similarity' => ['visual', 'near_duplicate', 'same_named_person']]],
        'get_resource_representations' => ['List authorised stored image renditions for a page and any downloadable audio or video preview, with OAuth URLs. Use get_resource for named alternative files.',
            ['ref', 'page'], ['ref'], $rows, []],
        'get_collection_history' => ['Read collection-level events subject to collection log access. Resource-specific events are available through get_resource_log.',
            ['collection', ...$dates, ...$page], ['collection'], $rows, []],
        'get_current_user' => ['Read your account ID, display name, group and current effective permission codes.', [], [],
            ['ref' => ['type' => 'integer'], 'permissions' => ['type' => 'array', 'items' => ['type' => 'string']]], []],
        'search_users' => ['List manageable accounts. Dates select last activity (default), creation or expiry. Search names, select account or group IDs, or filter approval status.',
            ['account', 'group', 'query', ...$dates, ...$page], [], $rows, ['status' => ['pending', 'approved', 'disabled'], 'date_basis' => ['last_active', 'created', 'expires']]],
        'get_user_statistics' => ['Count manageable accounts by group or approval status. Dates select last activity (default), creation or expiry.',
            ['group', ...$dates, ...$page], [], $rows, ['group_by' => ['group', 'status'], 'status' => ['pending', 'approved', 'disabled'], 'date_basis' => ['last_active', 'created', 'expires']]],
        'get_user_groups' => ['Administrators can inspect group names, parent IDs and configured permission codes.', ['group', ...$page], [], $rows, []],
        'get_workflow_states' => ['List visible workflow state IDs and their localised labels.', $page, [], $rows, []],
        'get_resource_requests' => ['List managed resource requests visible on the request management page. Dates apply to request creation.',
            ['record', ...$dates, ...$page], [], $rows, ['status' => ['pending', 'approved', 'declined']]],
        'list_reports' => ['List visible native report definitions by ID and name. Use dedicated statistics tools for numeric results.', $page, [], $rows, []],
        'get_activity_statistics' => ['Administrator installation-wide event totals from retained daily statistics. Supply inclusive dates spanning at most four years.',
            [...$dates, 'group', ...$page], $dates, $rows, ['metric' => ['uploads', 'downloads', 'views', 'searches', 'sessions', 'active_users', 'logins'],
            'group_by' => ['day', 'week', 'month', 'year', 'group', 'account']]],
        'get_storage_statistics' => ['Administrator inventory of recorded original and total disk usage in bytes, grouped by type or extension. Missing measurements are counted separately.',
            ['resource_type', ...$page], [], $rows, ['group_by' => ['resource_type', 'file_extension']]],
        'get_licences' => ['Read Licence Manager records and conditions. Supply ref for associations to an accessible asset, or use catalogue permissions. Dates filter expiry. Choose summary for counts by recorded status.',
            $scope, [], $rows, ['status' => ['expired', 'current', 'undated'], 'result' => ['records', 'summary'], 'association' => ['all', 'unlinked']]],
        'get_consent' => ['Read Consent Manager records, recorded usage and withdrawal status. Supply ref for resource associations. Dates filter expiry. Names require catalogue access. Contact details and signatures are excluded.',
            $scope, [], $rows, ['status' => ['withdrawn', 'expired', 'current', 'undated'], 'result' => ['records', 'summary'], 'association' => ['all', 'unlinked']]],
        'get_external_shares' => ['Inspect existing outgoing shares. Supply an accessible resource or collection to inspect your own shares. Administrators can query across shares. Dates filter expiry.',
            ['ref', 'collection', ...$dates, ...$page], [], $rows, ['status' => ['active', 'expired']]],
        'get_resource_annotations' => ['Read visible annotation rectangles for a resource. Geometry is expressed as fractions of preview dimensions. Optional page is one-based.',
            ['ref', 'page', ...$page], ['ref'], $rows, []],
    ];
}

/**
 * Page a parameterised read in SQL and include the exact matching total.
 * @param string $sql Internal SELECT with deterministic ordering.
 * @param array $params Bound parameters.
 * @param array $args Validated tool inputs.
 * @param array $context Additional result information.
 * @return array MCP result.
 */
function mcp_query_page(string $sql, array $params, array $args, array $context = []): array
{
    $offset = $args['offset'] ?? 0;
    $limit = $args['limit'] ?? 25;
    $rows = sql_limit_with_total_count(new PreparedStatementQuery($sql, $params), $limit, $offset);
    foreach ($rows['data'] as &$row) {
        foreach (['accounts', 'records', 'events', 'resources', 'original_bytes', 'total_bytes', 'measured_originals', 'measured_totals'] as $measure) {
            if (isset($row[$measure])) {
                $row[$measure] = (int) $row[$measure];
            }
        }
    }
    return mcp_result($context + ['rows' => $rows['data'], 'total' => $rows['total'], 'returned' => count($rows['data']),
        'offset' => $offset, 'limit' => $limit]);
}

/**
 * Read native licence or consent records with separate resource and catalogue permissions and an explicit column allowlist.
 *
 * @param bool $consent Select the consent catalogue when true, otherwise the licence catalogue.
 * @param array $args Validated tool arguments.
 * @return array Structured MCP result or permission/availability error.
 */
function mcp_rights_records(bool $consent, array $args): array
{
    $plugin = $consent ? 'consentmanager' : 'licensemanager';
    if (!in_array($plugin, $GLOBALS['plugins'], true)) {
        return mcp_error_result('This plugin is unavailable to your account.', 'feature_unavailable');
    }
    $ref = $args['ref'] ?? null;
    if ($ref !== null) {
        mcp_visible_resource($ref);
    }
    if ($consent) {
        require_once dirname(__DIR__) . '/plugins/consentmanager/include/consent_functions.php';
        $catalogue = consentmanager_check_read();
        $allowed = $ref === null ? $catalogue : consentmanager_check_read($ref);
        $table = 'consent';
        $columns = 'r.date_of_consent, r.consent_usage' . ($catalogue ? ', r.name' : '');
        $withdrawn = "WHEN EXISTS (SELECT 1 FROM consent_request cr WHERE cr.consent = r.ref AND cr.withdrawn IS NOT NULL) THEN 'withdrawn'";
    } else {
        require_once dirname(__DIR__) . '/plugins/licensemanager/include/license_functions.php';
        $catalogue = checkperm('a') || checkperm('lm');
        $allowed = $ref === null ? $catalogue : licensemanager_check_read($ref);
        $table = 'license';
        $columns = 'r.holder, r.description, r.outbound, r.license_usage';
        $withdrawn = '';
    }
    if (!$allowed) {
        return mcp_error_result('Record access is unavailable to your account.', 'permission_denied');
    }
    $range = mcp_event_dates($args, 'r.expires');
    $where = $range->sql;
    $params = $range->parameters;
    if ($ref !== null) {
        $where .= " AND EXISTS (SELECT 1 FROM resource_{$table} links WHERE links.{$table} = r.ref AND links.resource = ?)";
        array_push($params, 'i', $ref);
    }
    if (isset($args['record'])) {
        $where .= ' AND r.ref = ?';
        array_push($params, 'i', $args['record']);
    }
    if (isset($args['query'])) {
        $search_columns = $consent ? ['r.consent_usage'] : ['r.holder', 'r.description', 'r.license_usage'];
        if ($consent && $catalogue) {
            $search_columns[] = 'r.name';
        }
        $where .= ' AND (' . implode(' OR ', array_map(static fn($column) => $column . ' LIKE ?', $search_columns)) . ')';
        $params = array_merge($params, ps_param_fill(array_fill(0, count($search_columns), '%' . $args['query'] . '%'), 's'));
    }
    if (($args['association'] ?? '') === 'unlinked') {
        if ($ref !== null || !$catalogue || !checkperm('a')) {
            return mcp_error_result('Installation-wide record access is required.', 'permission_denied');
        }
        $where .= " AND NOT EXISTS (SELECT 1 FROM resource_{$table} links WHERE links.{$table} = r.ref)";
    }
    $state = "CASE {$withdrawn} WHEN r.expires IS NULL THEN 'undated' WHEN r.expires < CURDATE() THEN 'expired' ELSE 'current' END";
    $sql = " FROM (SELECT r.ref, r.expires, {$columns}, {$state} AS status FROM {$table} r WHERE {$where}) records";
    if (isset($args['status'])) {
        $sql .= ' WHERE status = ?';
        array_push($params, 's', $args['status']);
    }
    if (($args['result'] ?? '') === 'summary') {
        return mcp_query_page('SELECT status, COUNT(*) AS records' . $sql . ' GROUP BY status ORDER BY status', $params, $args);
    }
    return mcp_query_page('SELECT *' . $sql . ' ORDER BY ref', $params, $args, ['scope' => $ref === null ? 'catalogue' : 'resource']);
}

/**
 * List or count accounts using the same group restrictions as Manage users.
 *
 * @param bool $statistics Return grouped counts when true.
 * @param array $args Validated tool arguments.
 * @return array Structured MCP result or permission/availability error.
 */
function mcp_user_directory(bool $statistics, array $args): array
{
    if (!checkPermission_manage_users()) {
        return mcp_error_result('Manage users permission is required.', 'permission_denied');
    }
    $states = ['pending' => 0, 'approved' => 1, 'disabled' => 2];
    $users = get_users(
        $args['group'] ?? 0,
        usepermissions: true,
        approvalstate: $states[$args['status'] ?? ''] ?? '',
        returnsql: true,
        selectcolumns: 'u.last_active,u.account_expires'
    );
    $date_column = match ($args['date_basis'] ?? 'last_active') {
        'created' => 'directory.created', 'expires' => 'directory.account_expires', default => 'directory.last_active',
    };
    $range = mcp_event_dates($args, $date_column);
    $sql = " FROM ({$users->sql}) directory WHERE {$range->sql}";
    $params = array_merge($users->parameters, $range->parameters);
    if (isset($args['account'])) {
        $sql .= ' AND ref = ?';
        array_push($params, 'i', $args['account']);
    }
    if (isset($args['query'])) {
        $sql .= ' AND (username LIKE ? OR fullname LIKE ?)';
        $pattern = '%' . $args['query'] . '%';
        array_push($params, 's', $pattern, 's', $pattern);
    }
    if ($statistics) {
        $group = ($args['group_by'] ?? 'group') === 'group' ? 'usergroup' : 'approved';
        return mcp_query_page("SELECT {$group}, COUNT(*) AS accounts" . $sql . " GROUP BY {$group} ORDER BY accounts DESC, {$group}", $params, $args);
    }
    return mcp_query_page('SELECT ref, username, fullname, usergroup, approved, created, last_active, account_expires'
        . $sql . ' ORDER BY username, ref', $params, $args);
}

/**
 * Aggregate retained installation-wide events using indexed years and a strictly bounded date range.
 *
 * @param array $args Validated tool arguments.
 * @return array Structured MCP result or permission/availability error.
 */
function mcp_activity_statistics(array $args): array
{
    if (!checkperm('a') || !checkperm('t')) {
        return mcp_error_result('Installation-wide reporting permission is required.', 'permission_denied');
    }
    $range = mcp_event_dates($args, "STR_TO_DATE(CONCAT_WS('-', year, month, day), '%Y-%c-%e')");
    $from = new DateTimeImmutable($args['date_from']);
    $to = new DateTimeImmutable($args['date_to']);
    if ($to > $from->modify('+4 years')) {
        throw new DomainException('Select a period of four years or less.');
    }
    $metric = $args['metric'] ?? 'uploads';
    if ($metric === 'logins') {
        $group = match ($args['group_by'] ?? 'month') {
            'day' => 'DATE(a.logged)', 'week' => "DATE_FORMAT(a.logged, '%x-W%v')",
            'month' => "DATE_FORMAT(a.logged, '%Y-%m')", 'year' => 'YEAR(a.logged)', 'account' => 'a.user',
            default => throw new DomainException('Group recorded logins by account or time period.'),
        };
        if (isset($args['group'])) {
            throw new DomainException('Historical account groups are unavailable for login events.');
        }
        $dates = mcp_event_dates($args, 'a.logged');
        return mcp_query_page(
            "SELECT {$group} AS bucket, COUNT(*) AS events, MAX(a.logged) AS last_login
            FROM activity_log a WHERE a.remote_table = 'user' AND a.remote_column = 'last_ip'
            AND BINARY a.log_code = ? AND a.user > 0 AND {$dates->sql} GROUP BY bucket ORDER BY bucket",
            ['s', LOG_CODE_LOGGED_IN, ...$dates->parameters],
            $args,
            ['unit' => 'recorded_login_events', 'metric' => $metric]
        );
    }
    if (($args['group_by'] ?? null) === 'account' && $metric !== 'sessions') {
        throw new DomainException('Group by account with recorded sessions or logins.');
    }
    $events = ['uploads' => 'Resource upload', 'downloads' => 'Resource download', 'views' => 'Resource view',
        'sessions' => 'User session', 'active_users' => 'User session', 'searches' => 'Search'];
    if (in_array($metric, ['keyword_usage', 'no_results'], true)) {
        $event = $metric === 'keyword_usage' ? 'Keyword usage' : 'Keyword usage - no results found';
        return mcp_query_page("SELECT k.keyword, SUM(ds.count) AS events FROM daily_stat ds JOIN keyword k ON k.ref = ds.object_ref
            WHERE ds.year BETWEEN ? AND ? AND ds.activity_type = ? AND {$range->sql}
            GROUP BY k.ref, k.keyword ORDER BY events DESC, k.ref", ['i', $from->format('Y'), 'i', $to->format('Y'), 's', $event,
                ...$range->parameters], $args, ['metric' => $metric, 'unit' => 'recorded_keyword_events']);
    }
    $group = match ($args['group_by'] ?? 'month') {
        'day' => "CONCAT(year, '-', LPAD(month, 2, '0'), '-', LPAD(day, 2, '0'))",
        'week' => "DATE_FORMAT(STR_TO_DATE(CONCAT_WS('-', year, month, day), '%Y-%c-%e'), '%x-W%v')",
        'account' => 'object_ref',
        'month' => "CONCAT(year, '-', LPAD(month, 2, '0'))",
        'year' => 'year',
        'group' => 'usergroup',
    };
    $unique_users = $metric === 'active_users';
    $measure = $unique_users ? 'COUNT(DISTINCT object_ref) AS accounts' : 'SUM(count) AS events';
    $sql = "SELECT {$group} AS bucket, {$measure} FROM daily_stat WHERE year BETWEEN ? AND ?
        AND activity_type = ? AND {$range->sql}";
    if ($unique_users) {
        $sql .= ' AND object_ref > 0 AND daily_stat.external = 0';
    }
    $params = ['i', $from->format('Y'), 'i', $to->format('Y'), 's', $events[$metric], ...$range->parameters];
    if (isset($args['group'])) {
        $sql .= ' AND usergroup = ?';
        array_push($params, 'i', $args['group']);
    }
    return mcp_query_page(
        $sql . ' GROUP BY bucket ORDER BY bucket',
        $params,
        $args,
        ['unit' => $unique_users ? 'distinct_session_accounts' : 'recorded_events', 'metric' => $metric, 'date_from' => $args['date_from'], 'date_to' => $args['date_to']]
    );
}

/**
 * Summarise recorded shares. Bearer keys are used only to derive an opaque management identifier on the server.
 *
 * @param array $args Validated tool arguments.
 * @return array Structured MCP result or permission/availability error.
 */
function mcp_share_inventory(array $args): array
{
    $filters = ['share_type' => 0];
    if (!checkperm('a')) {
        $filters['share_user'] = $GLOBALS['userref'];
        if (!isset($args['ref']) && !isset($args['collection'])) {
            return mcp_error_result('Select an accessible resource or collection for your own shares.', 'scope_required');
        }
    }
    if (isset($args['ref'])) {
        mcp_visible_resource($args['ref']);
        $filters['share_resource'] = $args['ref'];
    }
    if (isset($args['collection'])) {
        if (checkperm('b') || !collection_readable($args['collection'])) {
            throw new DomainException('Collection unavailable.');
        }
        $filters['share_collection'] = $args['collection'];
    }
    $shares = get_external_shares($filters, true);
    $range = mcp_event_dates($args, 'expires');
    $sql = "SELECT access_key, user AS creator, resource, collection, date, expires, access, lastused FROM ({$shares->sql}) shares WHERE {$range->sql}";
    if (isset($args['status'])) {
        $sql .= $args['status'] === 'active' ? ' AND (expires IS NULL OR expires >= NOW())' : ' AND expires < NOW()';
    }
    $rows = sql_limit_with_total_count(new PreparedStatementQuery(
        $sql . ' ORDER BY date DESC, access_key',
        array_merge($shares->parameters, $range->parameters)
    ), $args['limit'] ?? 25, $args['offset'] ?? 0);
    foreach ($rows['data'] as &$row) {
        if (!empty($GLOBALS['scramble_key'])) {
            $row['share_reference'] = hash_hmac('sha256', 'mcp-share:' . $row['access_key'], $GLOBALS['scramble_key']);
        }
        unset($row['access_key']);
        if (!is_positive_int_loose($row['collection']) || checkperm('b') || !collection_readable((int) $row['collection'])) {
            unset($row['collection']);
        }
        if (is_positive_int_loose($row['resource'])) {
            try {
                mcp_visible_resource((int) $row['resource']);
            } catch (DomainException $error) {
                unset($row['resource']);
            }
        } else {
            unset($row['resource']);
        }
    }
    return mcp_result(['total' => $rows['total'], 'rows' => $rows['data']]);
}

/**
 * Dispatch only named management reads. Each handler enforces the equivalent web permissions.
 *
 * @param string $name Registered read-only tool name.
 * @param array $args Validated tool arguments.
 * @return array Structured MCP result or permission/availability error.
 */
function mcp_management_read(string $name, array $args): array
{
    switch ($name) {
        case 'audit_resources':
            if (!checkperm('s')) {
                return mcp_error_result('Search permission is required.', 'permission_denied');
            }
            return mcp_resource_audit($args);
        case 'get_processing_jobs':
            require_once __DIR__ . '/job_functions.php';
            if (!$GLOBALS['offline_job_queue']) {
                return mcp_error_result('Offline jobs are disabled.', 'feature_unavailable');
            }
            $jobs = job_queue_get_jobs(user: checkperm('a') ? 0 : $GLOBALS['userref'], returnsql: true);
            return mcp_query_page("SELECT ref, type, status, start_date FROM ({$jobs->sql}) jobs ORDER BY ref DESC", $jobs->parameters, $args);
        case 'get_collection_searches':
            $collection = get_collection($args['collection']);
            if (
                !$collection || checkperm('b') || !collection_readable($args['collection'])
                || ((int) $collection['user'] !== (int) $GLOBALS['userref'] && !checkperm('a'))
            ) {
                throw new DomainException('Collection unavailable.');
            }
            return mcp_list_page('rows', array_map(
                static fn($row) => array_intersect_key(
                    $row,
                    array_flip(['ref', 'search', 'restypes', 'archive', 'created', 'last_updated', 'result_limit'])
                ),
                get_saved_searches($args['collection'])
            ), $args);
        case 'get_notifications':
            return mcp_query_page('SELECT um.ref, um.seen, m.created, m.expires FROM user_message um JOIN message m ON m.ref = um.message
                WHERE um.user = ? AND m.expires > NOW() ORDER BY m.created DESC, um.ref DESC', ['i', $GLOBALS['userref']], $args);
        case 'get_brand_guidelines':
            if (!in_array('brand_guidelines', $GLOBALS['plugins'], true)) {
                return mcp_error_result('Brand Guidelines unavailable.', 'feature_unavailable');
            }
            if (!\Montala\ResourceSpace\Plugins\BrandGuidelines\acl_can_view_brand_guidelines()) {
                return mcp_error_result('Brand Guidelines unavailable.', 'permission_denied');
            }
            $pages = [];
            foreach (\Montala\ResourceSpace\Plugins\BrandGuidelines\get_all_pages() as $page) {
                $pages[] = ['ref' => (int) $page['ref'], 'name' => $page['name'], 'parent' => $page['parent'],
                    'url' => generateURL($GLOBALS['baseurl'] . '/plugins/brand_guidelines/pages/guidelines.php', ['spage' => $page['ref']])];
            }
            return mcp_list_page('rows', $pages, $args);
        case 'get_workflow_transitions':
            if (!core_feature_enabled('rse_workflow')) {
                return mcp_error_result('Workflow actions unavailable.', 'feature_unavailable');
            }
            require_once dirname(__DIR__) . '/include/rse_workflow/rse_workflow_functions.php';
            $resource = mcp_visible_resource($args['ref']);
            $actions = [];
            foreach (rse_workflow_get_actions() as $action) {
                if (rse_workflow_validate_action($action, $resource) && !checkperm('z' . $action['statusto'])) {
                    $actions[] = ['ref' => (int) $action['ref'], 'name' => $action['name'], 'destination' => (int) $action['statusto']];
                }
            }
            return mcp_list_page('rows', $actions, $args);
        case 'get_search_statistics':
            return mcp_activity_statistics($args + ['metric' => 'keyword_usage']);
        case 'get_plugin_fields':
            if (!checkperm('s')) {
                return mcp_error_result('Search permission is required.', 'permission_denied');
            }
            $fields = mcp_field_catalogue($args['resource_type']);
            $mappings = [];
            foreach ($GLOBALS['plugins'] as $plugin) {
                $manifest = get_plugin_yaml($plugin, true, false);
                if (
                    empty($manifest['mcp_field_settings'])
                    || (!empty($manifest['mcp_hide_permission']) && checkperm($manifest['mcp_hide_permission']))
                ) {
                    continue;
                }
                foreach (explode(',', $manifest['mcp_field_settings']) as $setting) {
                    $setting = trim($setting);
                    if (!str_starts_with($setting, $plugin . '_') || !str_ends_with($setting, '_field')) {
                        continue;
                    }
                    $id = $GLOBALS[$setting] ?? null;
                    if (is_positive_int_loose($id) && isset($fields[$id])) {
                        $mappings[] = ['plugin' => $plugin, 'field' => (int) $id, 'title' => $fields[$id]['title']];
                    }
                }
            }
            return mcp_list_page('rows', $mappings, $args);
        case 'get_metadata_completeness':
            if (!checkperm('s') || !$args['metadata_fields'] || count($args['metadata_fields']) > 10) {
                throw new DomainException('Choose one to ten visible metadata fields with search access.');
            }
            $population = mcp_report_population($args, false);
            $fields = [];
            foreach (array_unique($args['metadata_fields']) as $id) {
                $fields[] = mcp_field_report('get_field_statistics', ['field' => $id] + $args, $population)['structuredContent'];
            }
            usort($fields, static fn($left, $right) =>
                [$left['percentage_populated'] ?? 101, $left['field']] <=> [$right['percentage_populated'] ?? 101, $right['field']]);
            return mcp_list_page('rows', $fields, []);
        case 'find_similar_resources':
            return mcp_similar_resources($args);
        case 'get_collection_history':
            $collection = get_collection($args['collection']);
            if (!$collection || checkperm('b') || !collection_readable($args['collection']) || !can_view_collection_log($collection)) {
                throw new DomainException('Collection history unavailable.');
            }
            $range = mcp_event_dates($args, 'c.date');
            $log = collection_log_query(new PreparedStatementQuery(
                "c.collection = ? AND COALESCE(c.resource, 0) = 0 AND {$range->sql}",
                ['i', $args['collection'], ...$range->parameters]
            ));
            return mcp_query_page("SELECT ref, date, type FROM ({$log->sql}) history ORDER BY ref DESC", $log->parameters, $args);
        case 'get_resource_representations':
            $resource = mcp_visible_resource($args['ref']);
            $rows = [];
            $page = $args['page'] ?? 1;
            foreach (['thumbnail' => 'thm', 'screen' => 'pre', 'large' => 'scr'] as $size => $native) {
                $preview = mcp_stored_preview($resource, [$native], $size !== 'thumbnail', $page);
                if ($preview !== null) {
                    $rows[] = ['size' => $size, 'page' => $page, 'width' => $preview['width'], 'height' => $preview['height'],
                        'ref' => $args['ref'], 'url' => generateURL(
                            $GLOBALS['baseurl'] . '/api/mcp/file.php',
                            ['ref' => $args['ref'], 'preview' => $size, 'page' => $page]
                        )];
                }
            }
            $media = $page === 1 ? mcp_downloadable_media_preview($resource) : null;
            if ($media !== null) {
                $rows[] = ['size' => 'media', 'ref' => $args['ref'], 'extension' => $media['ext'],
                    'url' => generateURL($GLOBALS['baseurl'] . '/api/mcp/file.php', ['ref' => $args['ref'], 'rendition' => 'media'])];
            }
            return mcp_list_page('rows', $rows, []);
        case 'get_resources':
            if (!$args['refs']) {
                throw new DomainException('Supply at least one resource reference.');
            }
            $storage = ($args['inspection'] ?? 'metadata') === 'storage';
            if ($storage && !checkperm('a')) {
                return mcp_error_result('Administrator access is required for storage inspection.', 'permission_denied');
            }
            $rows = [];
            get_resource_data_batch($args['refs']);
            foreach (array_unique($args['refs']) as $id) {
                try {
                    $item = mcp_get_resource($id, $args['offset'] ?? 0, $args['limit'] ?? 10, $args['metadata_fields'] ?? null);
                    if ($storage) {
                        $asset = get_resource_data($id);
                        $item['integrity_failure_recorded'] = (bool) $asset['integrity_fail'];
                        if (in_array($asset['resource_type'], $GLOBALS['data_only_resource_types']) || $asset['no_file']) {
                            $item['original_status'] = 'no_file_expected';
                        } else {
                            $file = validate_resource_files([$asset], ['is_readable' => true]);
                            $item['original_status'] = $file[$id] ? 'readable' : 'unavailable';
                        }
                        if (!empty($asset['file_checksum'])) {
                            $item['recorded_checksum'] = $asset['file_checksum'];
                        }
                    }
                    $rows[] = $item;
                } catch (DomainException $error) {
                    $rows[] = ['ref' => $id, 'status' => 'unavailable'];
                }
            }
            return mcp_result(['resources' => $rows]);
        case 'get_current_user':
            return mcp_result(['ref' => (int) $GLOBALS['userref'], 'display_name' => $GLOBALS['userfullname'],
                'group' => (int) $GLOBALS['usergroup'], 'permissions' => array_values($GLOBALS['userpermissions'])]);
        case 'search_users':
        case 'get_user_statistics':
            return mcp_user_directory($name === 'get_user_statistics', $args);
        case 'get_user_groups':
            if (!checkperm('a')) {
                return mcp_error_result('Group administration permission is required.', 'permission_denied');
            }
            $rows = [];
            foreach (get_usergroups(true) as $group) {
                if (!isset($args['group']) || $args['group'] === (int) $group['ref']) {
                    $rows[] = ['ref' => (int) $group['ref'], 'name' => $group['name'], 'parent' => $group['parent'],
                        'permissions' => trim_array(explode(',', (string) $group['permissions']))];
                }
            }
            return mcp_list_page('rows', $rows, $args);
        case 'get_workflow_states':
            $rows = [];
            foreach (get_workflow_state_names() as $id => $label) {
                if (!checkperm('z' . $id)) {
                    $rows[] = ['id' => $id, 'label' => $label];
                }
            }
            return mcp_list_page('rows', $rows, $args);
        case 'get_resource_requests':
            if (!checkperm('R')) {
                return mcp_error_result('Resource request management permission is required.', 'permission_denied');
            }
            require_once __DIR__ . '/request_functions.php';
            $requests = get_requests(returnsql: true);
            $range = mcp_event_dates($args, 'created');
            $sql = "SELECT ref, created, status, expires FROM ({$requests->sql}) requests WHERE {$range->sql}";
            $params = array_merge($requests->parameters, $range->parameters);
            if (isset($args['record'])) {
                $sql .= ' AND ref = ?';
                array_push($params, 'i', $args['record']);
            }
            if (isset($args['status'])) {
                $sql .= ' AND status = ?';
                array_push($params, 'i', array_search($args['status'], ['pending', 'approved', 'declined'], true));
            }
            return mcp_query_page($sql . ' ORDER BY created DESC, ref DESC', $params, $args);
        case 'list_reports':
            if (!checkperm('t')) {
                return mcp_error_result('Report access is required.', 'permission_denied');
            }
            require_once __DIR__ . '/reporting_functions.php';
            return mcp_list_page('rows', array_map(static fn($row) => array_intersect_key(
                $row,
                array_flip(['ref', 'name', 'contains_date', 'support_non_correlated_sql'])
            ), get_reports()), $args);
        case 'get_activity_statistics':
            return mcp_activity_statistics($args);
        case 'get_storage_statistics':
            if (!checkperm('a') || !checkperm('t')) {
                return mcp_error_result('Installation-wide reporting permission is required.', 'permission_denied');
            }
            $group = ($args['group_by'] ?? 'resource_type') === 'resource_type' ? 'resource_type' : 'file_extension';
            $sql = "SELECT {$group}, COUNT(*) AS resources, SUM(file_size) AS original_bytes, SUM(disk_usage) AS total_bytes,
                COUNT(file_size) AS measured_originals, COUNT(disk_usage) AS measured_totals FROM resource WHERE ref > 0";
            $params = [];
            if (isset($args['resource_type'])) {
                $sql .= ' AND resource_type = ?';
                $params = ['i', $args['resource_type']];
            }
            return mcp_query_page($sql . " GROUP BY {$group} ORDER BY total_bytes DESC, {$group}", $params, $args, ['unit' => 'bytes']);
        case 'get_licences':
        case 'get_consent':
            return mcp_rights_records($name === 'get_consent', $args);
        case 'get_external_shares':
            return mcp_share_inventory($args);
        case 'get_resource_annotations':
            require_once __DIR__ . '/annotation_functions.php';
            $row = mcp_visible_resource($args['ref']);
            $fields = canSeeAnnotationsFields();
            if (!$fields || !resource_type_applicable_for_annotations($row['resource_type'])) {
                return mcp_error_result('Annotations unavailable.', 'feature_unavailable');
            }
            $fields = array_intersect($fields, [0, ...array_keys(mcp_search_fields((int) $row['resource_type']))]);
            if (get_resource_access($row) === RESOURCE_ACCESS_RESTRICTED) {
                $fields = array_filter($fields, static fn($id) => !$id || !get_resource_type_field($id)['hide_when_restricted']);
            }
            if (!$fields) {
                return mcp_list_page('rows', [], $args);
            }
            $sql = 'SELECT ref, page, resource_type_field, x, y, width, height FROM annotation WHERE resource = ?
                AND resource_type_field IN (' . ps_param_insert(count($fields)) . ')
                AND NOT EXISTS (SELECT 1 FROM comment c WHERE c.annotation = annotation.ref AND c.hide = 1)';
            $params = ['i', $args['ref'], ...ps_param_fill($fields, 'i')];
            if (isset($args['page'])) {
                $sql .= ' AND page = ?';
                array_push($params, 'i', $args['page']);
            }
            return mcp_query_page($sql . ' ORDER BY page, ref', $params, $args);
        default:
            throw new DomainException('Unknown read operation.');
    }
}

/**
 * Filter a bounded native search population using recorded facts. Missing metadata requires every selected field to apply.
 *
 * @param array $args Validated tool arguments.
 * @return array Structured MCP result or permission/availability error.
 */
function mcp_resource_audit(array $args): array
{
    $population = mcp_report_population($args, false);
    if (isset($args['access'])) {
        $access = $args['access'] === 'open' ? RESOURCE_ACCESS_FULL : RESOURCE_ACCESS_RESTRICTED;
        $population = array_filter($population, static fn($row) => $row['access'] === $access);
    }
    $condition = $args['condition'] ?? 'inventory';
    $missing = array_unique($args['missing_fields'] ?? []);
    $catalogue = $missing ? mcp_field_catalogue($args['resource_type'] ?? null) : [];
    foreach ($missing as $id) {
        if (!isset($catalogue[$id])) {
            throw new DomainException('Metadata field unavailable.');
        }
        $field = get_resource_type_field($id);
        $population = array_filter($population, static function ($row) use ($catalogue, $id, $field) {
            resource_type_config_override($row['resource_type']);
            return in_array($row['resource_type'], $catalogue[$id]['resource_types'], true)
                && metadata_field_view_access($id)
                && (!$field['hide_when_restricted'] || $row['access'] === RESOURCE_ACCESS_FULL);
        });
    }
    $consent = str_ends_with($condition, 'consent');
    if ($consent || str_ends_with($condition, 'licence')) {
        $plugin = $consent ? 'consentmanager' : 'licensemanager';
        if (!in_array($plugin, $GLOBALS['plugins'], true)) {
            return mcp_error_result('Record management unavailable.', 'feature_unavailable');
        }
        if (!checkperm($consent ? 'cm' : 'lm')) {
            $population = array_filter($population, static fn($r) => $r['access'] === RESOURCE_ACCESS_FULL);
        }
    }
    $where = ['r.ref IN (' . ($population ? ps_param_insert(count($population)) : 'NULL') . ')'];
    $params = ps_param_fill(array_keys($population), 'i');
    if ($missing) {
        $where[] = 'NOT EXISTS (SELECT 1 FROM resource_node rn JOIN node n ON n.ref = rn.node WHERE rn.resource = r.ref
            AND n.active = 1 AND TRIM(n.name) <> \'\' AND n.resource_type_field IN (' . ps_param_insert(count($missing)) . '))';
        $params = array_merge($params, ps_param_fill($missing, 'i'));
    }
    $predicate = match ($condition) {
        'linked_licence', 'linked_consent', 'multiple_licence', 'multiple_consent' => null,
        'no_licence' => 'NOT EXISTS (SELECT 1 FROM resource_license rl WHERE rl.resource = r.ref)',
        'no_consent' => 'NOT EXISTS (SELECT 1 FROM resource_consent rc WHERE rc.resource = r.ref)',
        'withdrawn_consent' => 'EXISTS (SELECT 1 FROM resource_consent rc JOIN consent_request cr ON cr.consent = rc.consent
            WHERE rc.resource = r.ref AND cr.withdrawn IS NOT NULL)',
        'expired_licence' => 'EXISTS (SELECT 1 FROM resource_license rl JOIN license l ON l.ref = rl.license
            WHERE rl.resource = r.ref AND l.expires < CURDATE())',
        'no_preview' => 'r.has_image = 0',
        'no_download' => "NOT EXISTS (SELECT 1 FROM resource_log rl WHERE rl.resource = r.ref AND BINARY rl.type = 'd')",
        'integrity_failure' => 'r.integrity_fail = 1',
        default => '1 = 1',
    };
    if ($predicate === null) {
        $table = $consent ? 'consent' : 'license';
        $subquery = " FROM resource_{$table} links WHERE links.resource = r.ref";
        if (str_starts_with($condition, 'multiple_')) {
            if (isset($args['record'])) {
                throw new DomainException('Supply record with linked_licence or linked_consent.');
            }
            $predicate = "(SELECT COUNT(DISTINCT links.{$table}) {$subquery}) > 1";
        } else {
            $predicate = "EXISTS (SELECT 1 {$subquery}" . (isset($args['record']) ? " AND links.{$table} = ?" : '') . ')';
            if (isset($args['record'])) {
                array_push($params, 'i', $args['record']);
            }
        }
    } elseif (isset($args['record'])) {
        throw new DomainException('Supply record with linked_licence or linked_consent.');
    }
    if ($condition === 'integrity_failure' && !checkperm('a')) {
        return mcp_error_result('Administrator access is required for integrity checks.', 'permission_denied');
    }
    $column = ($args['date_basis'] ?? 'created') === 'modified' ? 'r.modified' : 'r.creation_date';
    $range = mcp_event_dates($args, $column);
    $order = ($args['order_by'] ?? 'ref') === 'largest' ? 'r.file_size DESC, r.ref' : 'r.ref';
    return mcp_query_page(
        'SELECT r.ref, r.resource_type, r.creation_date, r.modified, r.file_size, r.file_extension FROM resource r WHERE '
        . implode(' AND ', $where) . " AND {$predicate} AND {$range->sql} ORDER BY {$order}",
        array_merge($params, $range->parameters),
        $args,
        ['condition' => $condition, 'date_basis' => $args['date_basis'] ?? 'created']
    );
}

/**
 * Retrieve a permission-filtered page of similar resources without triggering recognition or generating embeddings.
 *
 * @param array $args Validated tool arguments.
 * @return array Structured MCP result or permission/availability error.
 */
function mcp_similar_resources(array $args): array
{
    $source = mcp_visible_resource($args['ref']);
    if (!checkperm('s')) {
        return mcp_error_result('Search permission required.', 'permission_denied');
    }
    $mode = $args['similarity'] ?? 'visual';
    if ($mode === 'same_named_person') {
        $field = (int) ($GLOBALS['faces_tag_field'] ?? 0);
        if (
            !in_array('faces', $GLOBALS['plugins'], true) || checkperm('faces-v')
            || !$field || !isset(mcp_search_fields((int) $source['resource_type'])[$field])
        ) {
            return mcp_error_result('Named-person search unavailable.', 'feature_unavailable');
        }
        mcp_check_search_source('!hasdata' . $field);
        $nodes = get_resource_nodes($args['ref'], $field);
        if (!$nodes) {
            return mcp_list_page('rows', [], $args);
        }
        if (count($nodes) > 25) {
            throw new DomainException('This asset has too many named people. Search one visible name instead.');
        }
        $query = implode('', array_map(static fn($id) => NODE_TOKEN_PREFIX . $id, $nodes));
        mcp_check_search_source($query);
        $matches = mcp_search(['query' => $query, 'offset' => $args['offset'] ?? 0, 'limit' => $args['limit'] ?? 25]);
        return mcp_result(['rows' => $matches['structuredContent']['resources'], 'total' => $matches['structuredContent']['total'],
            'basis' => 'recorded_person_tags']);
    }
    if (!in_array('clip', $GLOBALS['plugins'], true) || checkperm('clip-v')) {
        return mcp_error_result('Stored visual similarity search unavailable.', 'feature_unavailable');
    }
    require_once dirname(__DIR__) . '/plugins/clip/include/clip_functions.php';
    $limit = min(100, max(1, (int) $GLOBALS['clip_results_limit_similar']));
    $matches = clip_stored_image_matches($args['ref'], $limit);
    if ($matches === null) {
        return mcp_error_result('A stored vector or its search service is unavailable.', 'index_unavailable');
    }
    $cutoff = $mode === 'near_duplicate' ? $GLOBALS['clip_duplicate_cutoff'] : $GLOBALS['clip_similar_cutoff'];
    return mcp_visible_vector_matches($matches, $args, $cutoff, $limit);
}

/**
 * Filter the vector index's ranked candidates through native asset access before counting or paging.
 * @param array $matches Results from the configured index.
 * @param array $args Validated source reference and paging arguments.
 * @param float $cutoff Minimum configured similarity score.
 * @param int $limit Number of candidates requested from the index.
 * @return array Visible matches with stable ordering.
 */
function mcp_visible_vector_matches(array $matches, array $args, float $cutoff, int $limit): array
{
    $scores = [];
    foreach ($matches as $match) {
        if (
            is_positive_int_loose($match['resource'] ?? null) && $match['resource'] != $args['ref']
            && is_numeric($match['score'] ?? null) && $match['score'] >= $cutoff
        ) {
            $scores[(int) $match['resource']] = (float) $match['score'];
        }
    }
    $rows = [];
    if ($scores) {
        $visible = mcp_native_search('!list' . implode(':', array_keys($scores)), '', 'resourceid', 0, 0, 100, 'asc');
        foreach ($visible['data'] as $row) {
            resource_type_config_override($row['resource_type']);
            if (!checkperm('T' . $row['resource_type']) && in_array(get_resource_access($row), [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED])) {
                $rows[] = ['ref' => (int) $row['ref'], 'resource_type' => (int) $row['resource_type'], 'score' => $scores[$row['ref']]];
            }
        }
        usort($rows, static fn($a, $b) => $b['score'] <=> $a['score'] ?: $a['ref'] <=> $b['ref']);
    }
    return mcp_result(['rows' => array_slice($rows, $args['offset'] ?? 0, $args['limit'] ?? 25), 'total' => count($rows),
        'candidate_limit' => $limit, 'basis' => 'stored_image_vectors']);
}
