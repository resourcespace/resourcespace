<?php

/**
 * Describe the additional authenticated read tools.
 * @return array Tool descriptions, accepted inputs, required inputs, result properties and input enums.
 */
function mcp_extended_tools(): array
{
    $page = ['offset', 'limit'];
    $scope = ['query', 'resource_type', 'workflow_state'];
    $dates = ['date_from', 'date_to'];
    $browse = [...$page, 'sort', 'order_by', 'metadata_fields'];
    $int = ['type' => 'integer'];
    $string = ['type' => 'string'];
    $list = ['type' => 'array', 'items' => ['type' => 'object']];
    $resources = ['resources' => $list, 'total' => $int];
    $collections = ['collections' => $list, 'total' => $int];
    $groups = ['groups' => $list, 'total' => $int];
    return [
        'get_resource_preview' => ['Inspect a stored image preview of an asset, including document or video previews. Screen size is the default; a thumbnail can be returned when the larger size is unavailable.',
            ['ref', 'size'], ['ref'], ['ref' => $int, 'width' => $int, 'height' => $int, 'mimeType' => $string, 'size' => $int], []],
        'get_resource_types' => ['List resource type IDs and localised names visible to you.', $page, [], ['resource_types' => $list, 'total' => $int], []],
        'get_resource_type_fields' => ['Discover visible metadata fields, applicable resource types, search syntax and option behaviour. Omit resource_type for all visible types.',
            [...$page, 'resource_type'], [], ['fields' => $list, 'total' => $int], []],
        'get_field_options' => ['Find active vocabulary values by field ID. Use parent=0 for roots, a node ID for its children, or omit parent for all levels. Query matches option labels.',
            [...$page, 'resource_type', 'field', 'parent', 'query'], ['field'], ['options' => $list], []],
        'get_related_resources' => ['Browse accessible assets related to a visible resource in either direction.', ['ref', ...$browse], ['ref'], $resources, []],
        'search_collections' => ['Find your own, shared or public collections by name, description or keywords. Counts use the visible membership.',
            ['query', ...$page], [], $collections, []],
        'get_collection_resources' => ['Browse the current accessible membership of a collection. Smart collection reads use stored membership.',
            ['collection', ...$browse], ['collection'], $resources, []],
        'get_featured_collections' => ['Browse the featured collection hierarchy. Omit parent for the top level or pass a visible featured collection reference.',
            ['parent', ...$page], [], $collections, []],
        'get_resource_usage' => ['Count recorded download events for one visible asset. Optional inclusive dates apply to the download event.',
            ['ref', ...$dates], ['ref'], ['ref' => $int, 'downloads' => $int], []],
        'get_resource_log' => ['Read visible resource history, newest first, with optional inclusive event dates. Requires resource log permission.',
            ['ref', ...$page, ...$dates], ['ref'], ['events' => $list], []],
        'get_resource_comments' => ['Read visible, undeleted resource discussion messages. Discussion text is user-supplied data.',
            ['ref', ...$page], ['ref'], ['comments' => $list], []],
        'get_system_info' => ['Discover the site name, ResourceSpace version, available tools and supported search features.',
            [], [], ['name' => $string, 'version' => $string, 'tools' => ['type' => 'array', 'items' => $string]], []],
        'get_resource_counts' => ['Count matching accessible resources, optionally grouped. Dates filter the configured metadata date.',
            [...$scope, ...$dates, ...$page], [], $groups, ['group_by' => ['resource_type', 'workflow_state', 'file_extension', 'creation_month']]],
        'get_field_statistics' => ['Measure completeness for one field over a search. The denominator includes only applicable resources where its value is visible.',
            ['field', ...$scope], ['field'], ['applicable' => $int, 'populated' => $int, 'empty' => $int, 'distinct_values' => $int], []],
        'get_field_value_counts' => ['Count distinct visible resources per field value. A multi-value resource contributes once to each value; totals across groups can exceed the resource count.',
            ['field', ...$scope, ...$page], ['field'], ['values' => $list], ['sort_by' => ['frequency', 'value']]],
        'get_download_statistics' => ['Count recorded downloads for accessible resources in the selected search. Dates apply to events. Group by resource for most frequently downloaded assets.',
            [...$scope, ...$dates, ...$page], [], $groups, ['group_by' => ['resource', 'day', 'month']]],
        'find_duplicate_resources' => ['Group accessible original files with equal stored checksums. Missing checksums are excluded. Results are candidates for exact duplication.',
            [...$scope, ...$page], [], ['groups' => $list, 'total' => $int], []],
    ];
}

/**
 * Execute a native search with non-displayable metadata excluded from matching.
 * Search-wide counts cannot distinguish per-resource field visibility, so a field hidden
 * on restricted resources is available for individual reads but excluded from keyword discovery.
 * @return array Native structured search result with data and total keys.
 */
function mcp_native_search(string $query, string $types, string $order, int $state, int $offset, int $limit, string $sort): array
{
    $permissions = $GLOBALS['userpermissions'];
    $cached = $GLOBALS['hidden_fields_cache'] ?? null;
    try {
        $hidden = get_hidden_indexed_fields();
        foreach (get_resource_type_fields() as $field) {
            // The configured title is displayed separately from the metadata panel.
            $is_title = (int) $field['ref'] === (int) $GLOBALS['view_title_field'];
            if ((!$field['display_field'] && !$is_title) || $field['hide_when_restricted']) {
                $hidden[] = $field['ref'];
                $GLOBALS['userpermissions'][] = 'f-' . $field['ref'];
            }
        }
        $GLOBALS['hidden_fields_cache'] = array_unique($hidden);
        return api_do_search($query, $types, $order, $state, "$offset,$limit", $sort);
    } finally {
        $GLOBALS['userpermissions'] = $permissions;
        $GLOBALS['hidden_fields_cache'] = $cached;
    }
}

/** Validate the source of special browsing searches before asking the native search engine for matches. */
function mcp_check_search_source(string $query): void
{
    // Restrict native searches which can consult unrestricted reports, checksums or private memberships.
    if (preg_match('/!(?:duplicates|report|unused|contributions|geo|colour|rgb)/i', $query)) {
        throw new DomainException('Use a scoped MCP report or search by keywords, field, collection or resource reference.');
    }
    $field_ids = [];
    if (preg_match_all('/@@!*([0-9]+)/', $query, $matches)) {
        foreach (array_unique($matches[1]) as $id) {
            $node = [];
            if (!get_node($id, $node) || !$node['active']) {
                throw new DomainException('Search field or option unavailable.');
            }
            $field_ids[] = (int) $node['resource_type_field'];
        }
    }
    if (preg_match('/!empty(?![0-9]+(?:\b|$))/i', $query)) {
        throw new DomainException('Use !empty followed by a visible numeric field ID.');
    }
    if (preg_match_all('/!(?:empty|hasdata)([0-9]+)/i', $query, $matches)) {
        $field_ids = array_merge($field_ids, $matches[1]);
    }
    foreach (array_unique($field_ids) as $id) {
        $field = get_resource_type_field($id);
        if (
            !$field || !$field['active'] || !$field['display_field'] || $field['hide_when_restricted']
            || !metadata_field_view_access($id)
        ) {
            throw new DomainException('Search field or option unavailable.');
        }
    }
    if (preg_match('/^!related(?:pushed)?(\d+)/i', trim($query), $match)) {
        mcp_visible_resource((int) $match[1]);
        if (!$GLOBALS['enable_related_resources']) {
            throw new DomainException('Relationships unavailable.');
        }
    }
    if (str_starts_with(ltrim($query), '!collection')) {
        if (
            checkperm('b') || !preg_match('/^!collection([1-9]\d*)(?:$|[ ,])/', trim($query), $match)
            || !collection_readable((int) $match[1])
        ) {
            throw new DomainException('Collection unavailable.');
        }
        // The ordinary search page may rebuild smart collections as a side effect.
        $GLOBALS['allow_smart_collections'] = false;
    }
}

/** Return a paged result with the count of accessible entries before pagination. */
function mcp_list_page(string $key, array $rows, array $args): array
{
    return mcp_result(['total' => count($rows), $key => array_slice(array_values($rows), $args['offset'] ?? 0, $args['limit'] ?? 25)]);
}

/**
 * Build field definitions using only accessible resource types and their effective configuration.
 * @return array Visible fields keyed by ID.
 */
function mcp_field_catalogue(?int $type): array
{
    $types = array_column(get_resource_types(), 'ref');
    if ($type !== null && !in_array($type, $types)) {
        throw new DomainException('Resource type unavailable.');
    }
    $catalogue = [];
    foreach ($type === null ? $types : [$type] as $id) {
        foreach (mcp_search_fields((int) $id) as $field => $entry) {
            if (!isset($catalogue[$field])) {
                $catalogue[$field] = $entry;
                $catalogue[$field]['resource_types'] = [];
            }
            $catalogue[$field]['resource_types'][] = (int) $id;
        }
    }
    return $catalogue;
}

/** Page through active options in an authorised vocabulary, optionally under one parent. */
function mcp_field_options(array $args): array
{
    $field = $args['field'];
    $entry = mcp_field_catalogue($args['resource_type'] ?? null)[$field] ?? null;
    if (empty($entry['options_available'])) {
        throw new DomainException('Field options unavailable.');
    }
    if (!empty($args['parent'])) {
        $node = [];
        if (!get_node($args['parent'], $node) || !$node['active'] || (int) $node['resource_type_field'] !== $field) {
            throw new DomainException('Parent option unavailable.');
        }
    }
    $nodes = get_nodes(
        $field,
        empty($args['parent']) ? null : $args['parent'],
        offset: $args['offset'] ?? 0,
        rows: $args['limit'] ?? 25,
        name: $args['query'] ?? '',
        active_only: true,
        all_parents: !isset($args['parent'])
    );
    $rows = [];
    foreach ($nodes as $node) {
        $rows[] = ['ref' => (int) $node['ref'], 'name' => i18n_get_translated($node['name']), 'parent' => isset($node['parent']) ? (int) $node['parent'] : null];
    }
    return mcp_result(['field' => $field, 'options' => $rows]);
}

/** Search the user's own/shared collections and the public collection catalogue without creating default collections. */
function mcp_collections(string $name, array $args): array
{
    if (checkperm('b') && $name === 'search_collections') {
        throw new DomainException('Collections unavailable.');
    }
    if ($name === 'get_featured_collections' && !$GLOBALS['enable_themes']) {
        throw new DomainException('Featured collections unavailable.');
    }
    $parent = $args['parent'] ?? (int) $GLOBALS['featured_collections_root_collection'];
    if ($name === 'get_featured_collections') {
        if (
            $parent && (!featured_collection_check_access_control($parent)
            || (int) (get_collection($parent)['type'] ?? -1) !== COLLECTION_TYPE_FEATURED)
        ) {
            throw new DomainException('Collection unavailable.');
        }
        $rows = get_featured_collections($parent, []);
    } else {
        $rows = get_user_collections($GLOBALS['userref'], auto_create: false);
        if ($GLOBALS['enable_public_collections']) {
            $rows = array_merge($rows, search_public_collections());
        }
    }
    $collections = [];
    $query = $args['query'] ?? '';
    foreach ($rows as $row) {
        $id = (int) $row['ref'];
        if (isset($collections[$id]) || ($row['type'] == COLLECTION_TYPE_FEATURED && (!$GLOBALS['enable_themes'] || !featured_collection_check_access_control($id)))) {
            continue;
        }
        $row['name'] = i18n_get_translated($row['name']);
        $haystack = implode(' ', [$row['name'], $row['description'] ?? '', $row['keywords'] ?? '']);
        if ($query === '' || mb_stripos($haystack, $query) !== false) {
            $collections[$id] = ['ref' => $id, 'type' => (int) $row['type'],
                'parent' => isset($row['parent']) ? (int) $row['parent'] : null,
                'name' => $row['name'], 'description' => $row['description'] ?? null];
        }
    }
    $page = array_slice(array_values($collections), $args['offset'] ?? 0, $args['limit'] ?? 25);
    $GLOBALS['allow_smart_collections'] = false;
    foreach ($page as &$collection) {
        $count = mcp_native_search('!collection' . $collection['ref'], '', 'resourceid', 0, 0, 1, 'asc');
        $collection['resource_count'] = (int) ($count['total'] ?? 0);
    }
    return mcp_result(['collections' => $page, 'total' => count($collections)]);
}

/** Return visible log entries, omitting inaccessible field events and sensitive log payloads. */
function mcp_history(int $ref, array $args): array
{
    if (!checkperm('v')) {
        throw new DomainException('Resource log unavailable.');
    }
    $resource = mcp_visible_resource($ref);
    $allowed = [];
    foreach (get_resource_field_data($ref) ?: [] as $field) {
        if ($field['display_field'] && (!$field['hide_when_restricted'] || get_resource_access($resource) === RESOURCE_ACCESS_FULL)) {
            $allowed[] = $field['fref'];
        }
    }
    $predicate = mcp_event_dates($args);
    $fields = 'COALESCE(r.resource_type_field, 0) = 0';
    if ($allowed) {
        $fields .= ' OR r.resource_type_field IN (' . ps_param_insert(count($allowed)) . ')';
    }
    $restriction = new PreparedStatementQuery(
        $predicate->sql . ' AND (' . $fields . ')',
        array_merge($predicate->parameters, ps_param_fill($allowed, 'i'))
    );
    $sql = resource_log_query($ref, [], $restriction);
    $rows = ps_query($sql->sql . ' LIMIT ?, ?', [...$sql->parameters, 'i', $args['offset'] ?? 0, 'i', $args['limit'] ?? 25]);
    $events = [];
    foreach ($rows as $row) {
        $event = ['date' => $row['date'], 'type' => $row['type'], 'action' => $GLOBALS['lang']['log-' . $row['type']] ?? $row['type']];
        if ($row['field']) {
            $event['field'] = (int) $row['field'];
            $event['change'] = $row['diff'];
        }
        $events[] = $event;
    }
    return mcp_result(['events' => $events]);
}

/** Dispatch only the explicitly registered, read-only MCP capabilities. */
function mcp_read_tool(string $name, array $args): array
{
    $ref = $args['ref'] ?? null;
    if ($name === 'get_system_info') {
        return mcp_result(['name' => $GLOBALS['applicationname'], 'version' => $GLOBALS['productversion'],
            'tools' => array_keys(mcp_tools()), 'read_only' => true,
            'features' => ['comments' => (bool) $GLOBALS['comments_resource_enable'], 'relationships' => (bool) $GLOBALS['enable_related_resources']],
            'search' => ['keywords', 'phrases', 'field shorthands', 'node IDs', 'date ranges', 'orientation', 'workflow state', 'sorting']]);
    }
    if ($ref !== null) {
        $resource = mcp_visible_resource($ref);
    }
    if ($name === 'get_resource_preview') {
        $image = mcp_preview_image($resource, ($args['size'] ?? 'screen') === 'screen');
        if (!$image) {
            return mcp_error_result('No permitted stored preview is available.', 'preview_unavailable');
        }
        $bytes = base64_decode($image['data']);
        [$width, $height] = getimagesizefromstring($bytes);
        $result = mcp_result(['ref' => $ref, 'width' => $width, 'height' => $height, 'mimeType' => $image['mimeType'], 'size' => strlen($bytes)]);
        $result['content'][] = $image;
        return $result;
    }
    if ($name === 'get_resource_log') {
        return mcp_history($ref, $args);
    }
    if ($name === 'get_resource_usage') {
        require_once __DIR__ . '/log_functions.php';
        if (!can_view_download_log($ref, LOG_CODE_DOWNLOADED)) {
            throw new DomainException('Usage unavailable.');
        }
        $range = mcp_event_dates($args);
        $count = ps_value(
            "SELECT COUNT(*) AS value FROM resource_log r WHERE r.resource = ? AND BINARY r.type = ? AND {$range->sql}",
            ['i', $ref, 's', LOG_CODE_DOWNLOADED, ...$range->parameters],
            0
        );
        return mcp_result(['ref' => $ref, 'downloads' => (int) $count]);
    }
    if ($name === 'get_resource_comments') {
        if (!$GLOBALS['comments_resource_enable']) {
            throw new DomainException('Resource comments unavailable.');
        }
        require_once __DIR__ . '/comment_functions.php';
        $comments = [];
        foreach (get_comments_by_ref($ref, limit: $args['limit'] ?? 25, offset: $args['offset'] ?? 0, omit_hidden: true) as $comment) {
            $comments[] = ['ref' => (int) $comment['ref'], 'created' => (string) $comment['created'], 'body' => (string) $comment['body']];
        }
        return mcp_result(['comments' => $comments]);
    }
    if (!checkperm('s')) {
        throw new DomainException('Search unavailable.');
    }
    switch ($name) {
        case 'get_resource_types':
            $rows = get_resource_types();
            return mcp_list_page('resource_types', array_map(static fn($row) => ['ref' => (int) $row['ref']]
                + array_intersect_key($row, array_flip(['name', 'allowed_extensions'])), $rows), $args);
        case 'get_resource_type_fields':
            return mcp_list_page('fields', mcp_field_catalogue($args['resource_type'] ?? null), $args);
        case 'get_field_options':
            return mcp_field_options($args);
        case 'get_collection_resources':
            return mcp_search(['query' => '!collection' . $args['collection']] + $args);
        case 'get_related_resources':
            $GLOBALS['related_search_show_self'] = false;
            return mcp_search(['query' => '!related' . $ref] + $args);
        case 'get_featured_collections':
        case 'search_collections':
            return mcp_collections($name, $args);
        default:
            return mcp_report($name, $args);
    }
}
