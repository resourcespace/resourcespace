<?php

/**
 * Ordering resolution is shared by MySQL and external search adapters. Criteria contain logical fields,
 * comparison methods and directions. Rendering SQL never reads permissions, field configuration or hooks.
 */

/**
 * Resolve the query ordering once, keeping its criteria for a provider's search plan.
 *
 * @param ParsedSearch  $parsed Parsed search
 * @param SearchContext $ctx    Call options
 * @param SearchQuery   $query  Query to update
 *
 * @return void
 */
function search_query_order(ParsedSearch $parsed, SearchContext $ctx, SearchQuery $query): void
{
    $resolved = search_order_resolve($parsed->search, $ctx->requested_order_by, $ctx->sort);
    $query->order_criteria = $resolved['criteria'];
    $query->promoted_ref = !$ctx->search_for_number && is_int_loose($parsed->search)
        ? (int) $parsed->search : null;
    $query->order_by = $resolved['sql'];
    $query->order_needs_fields = $resolved['needs_fields'];
}

/**
 * Compatibility wrapper returning the SQL ORDER BY and its field-selection requirement.
 *
 * @param string $search   Search string
 * @param string $order_by Requested order
 * @param string $sort     Direction, defaulting to asc when invalid
 *
 * @return array{order_by: string, needs_fields: bool}
 */
function resolve_search_order_by(string $search, string $order_by, string $sort): array
{
    $resolved = search_order_resolve($search, $order_by, $sort);
    return ['order_by' => $resolved['sql'], 'needs_fields' => $resolved['needs_fields']];
}

/**
 * Resolve requested ordering to logical criteria, including fallbacks and reference tie-breaking.
 *
 * The existing modifyorderarray notification is retained. search_order_criteria receives an ArrayObject of
 * criteria and the search string. Hooks edit that list in execution order and return nothing. The final list
 * is validated by the SQL renderer before either backend can execute.
 *
 * @param string $search   Search string
 * @param string $order_by Requested order
 * @param string $sort     Direction
 *
 * @return array{criteria: array, needs_fields: bool, sql: string}
 */
function search_order_resolve(string $search, string $order_by, string $sort): array
{
    $sort = validate_sort_value($sort) ? $sort : 'asc';
    $criterion = static fn(string $field): array => ['field' => $field, 'direction' => $sort];
    $metadata = static fn(int $ref): array => [
        'field' => 'metadata', 'ref' => $ref, 'comparison' => 'text', 'direction' => $sort,
    ];
    $ref = $criterion('resourceid');
    $date = metadata_field_view_access($GLOBALS['date_field']) ? [$metadata((int) $GLOBALS['date_field'])] : [];
    $orders = [
        'relevance' => [$criterion('score'), $criterion('user_rating'), $criterion('total_hit_count'), ...$date, $ref],
        'popularity' => [$criterion('user_rating'), $criterion('total_hit_count'), ...$date, $ref],
        'rating' => [$criterion('rating'), $criterion('user_rating'), $criterion('score'), $ref],
        'date' => [...$date, $ref],
        'colour' => [
            $criterion('has_image'), $criterion('image_blue'), $criterion('image_green'),
            $criterion('image_red'), ...$date, $ref,
        ],
        'title' => [$metadata((int) $GLOBALS['view_title_field']), $ref],
        'file_path' => [$criterion('file_path'), $ref],
        'resourceid' => [$ref],
        'resourcetype' => [$criterion('resource_type_order'), $criterion('resource_type'), $ref],
        'extension' => [$criterion('file_extension'), $ref],
        'status' => [$criterion('archive'), $ref],
        'modified' => [$criterion('modified'), $ref],
        'random' => [$criterion('random')],
    ];
    if (in_array(3, get_resource_table_joins())) {
        $orders['country'] = [$metadata(3), $ref];
        $orders['titleandcountry'] = [$metadata((int) $GLOBALS['view_title_field']), $metadata(3), $ref];
    }
    $collection = str_starts_with($search, '!collection');
    if ($collection) {
        $orders['collection'] = [
            $criterion('collection_order'),
            ['field' => 'collection_date', 'direction' => strtoupper($sort) === 'ASC' ? 'desc' : 'asc'],
            $ref,
        ];
    }
    if (str_starts_with($order_by, 'field')) {
        $order_by = check_order_by_in_table_joins($order_by);
        if (str_starts_with($order_by, 'field')) {
            $orders[$order_by] = [search_order_field((int) substr($order_by, 5), $sort), $ref];
        }
    }
    hook('modifyorderarray');
    $criteria = $orders[$order_by === '' ? 'relevance' : $order_by]
        ?? $orders[$collection ? 'collection' : 'relevance'];
    $editable = new ArrayObject($criteria);
    hook('search_order_criteria', '', [$editable, $search]);
    $criteria = array_values($editable->getArrayCopy());
    // Validate hook-supplied criteria before exposing the resolved order to an external adapter.
    $sql = search_order_sql($criteria);
    return [
        'criteria' => $criteria,
        'needs_fields' => in_array('metadata', array_column($criteria, 'field'), true),
        'sql' => $sql,
    ];
}

/**
 * Read the comparison method of one metadata field.
 *
 * @param int    $ref       Joined metadata field reference
 * @param string $direction Validated sort direction
 *
 * @return array Resolved criterion
 */
function search_order_field(int $ref, string $direction): array
{
    $field = ps_query(
        'SELECT field_constraint, sort_method FROM resource_type_field WHERE ref = ? LIMIT 1',
        ['i', $ref],
        '',
        'schema'
    )[0];
    return [
        'field' => 'metadata', 'ref' => $ref, 'direction' => $direction,
        'comparison' => $field['sort_method'] == FIELD_SORT_METHODS['dot-notation']
            ? 'dot_notation' : ($field['field_constraint'] == 1 ? 'numeric' : 'text'),
    ];
}

/**
 * Render resolved order criteria as SQL, without re-evaluating the ordering policy.
 *
 * @param array $criteria Ordered logical criteria
 *
 * @return string SQL ORDER BY body
 * @throws InvalidArgumentException For unsupported fields, comparisons or directions
 */
function search_order_sql(array $criteria): string
{
    $columns = [
        'resourceid' => 'r.ref', 'score' => 'score', 'user_rating' => 'user_rating',
        'total_hit_count' => 'total_hit_count', 'rating' => 'r.rating', 'has_image' => 'has_image',
        'image_blue' => 'image_blue', 'image_green' => 'image_green', 'image_red' => 'image_red',
        'file_path' => 'file_path', 'resource_type_order' => 'order_by', 'resource_type' => 'resource_type',
        'file_extension' => 'file_extension', 'archive' => 'archive', 'modified' => 'modified',
        'collection_order' => 'c.sortorder', 'collection_date' => 'c.date_added',
    ];
    $parts = [];
    foreach ($criteria as $criterion) {
        $field = $criterion['field'] ?? '';
        $sort = $criterion['direction'] ?? '';
        if (!is_string($sort) || !validate_sort_value($sort)) {
            throw new InvalidArgumentException('Invalid search order direction.');
        }
        if ($field === 'metadata' && is_int($criterion['ref'] ?? null) && $criterion['ref'] > 0) {
            $parts[] = search_order_metadata_sql($criterion);
        } elseif ($field === 'random') {
            $parts[] = 'RAND()';
        } elseif (isset($columns[$field])) {
            $parts[] = $columns[$field] . ' ' . $sort;
        } else {
            throw new InvalidArgumentException('Unknown search order field.');
        }
    }
    if ($parts === []) {
        throw new InvalidArgumentException('A search needs an ordering.');
    }
    return implode(', ', $parts);
}

/**
 * Compatibility wrapper for ordering by a metadata field and then the resource reference.
 *
 * @param string $column fieldN
 * @param string $sort   Validated direction
 *
 * @return string SQL ORDER BY body
 */
function search_order_by_field(string $column, string $sort): string
{
    return search_order_sql([
        search_order_field((int) substr($column, 5), $sort),
        ['field' => 'resourceid', 'direction' => $sort],
    ]);
}

/**
 * Render a metadata comparison, without reading the field definition again.
 *
 * @param array $criterion Resolved metadata criterion
 *
 * @return string SQL expression and direction
 * @throws InvalidArgumentException For an unsupported comparison
 */
function search_order_metadata_sql(array $criterion): string
{
    $column = 'field' . $criterion['ref'];
    $sort = $criterion['direction'];
    switch ($criterion['comparison'] ?? '') {
        case 'numeric':
            return $column . ' +0 ' . $sort;
        case 'text':
            return $column . ' ' . $sort;
        case 'dot_notation':
            $parts = [
                "CASE WHEN TRIM($column) = '' THEN 0 ELSE 1 END $sort",
                "ISNULL(REGEXP_SUBSTR(SUBSTRING_INDEX($column, '.', 1), '[^0-9]+')) $sort",
                "IFNULL(REGEXP_SUBSTR(SUBSTRING_INDEX($column, '.', 1), '[^0-9]+'), '') $sort",
                "CAST(REGEXP_SUBSTR(SUBSTRING_INDEX($column, '.', 1), '[0-9]+') AS UNSIGNED) $sort",
            ];
            for ($n = 2; $n <= 10; $n++) {
                $parts[] = "CAST(SUBSTRING_INDEX(SUBSTRING_INDEX($column, '.', $n), '.', -1) AS UNSIGNED) $sort";
            }
            return implode(', ', $parts);
    }
    throw new InvalidArgumentException('Unknown metadata comparison.');
}
