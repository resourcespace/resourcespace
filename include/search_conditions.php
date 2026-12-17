<?php

/**
 * Resolved search conditions shared by SQL and external search adapters.
 *
 * Conditions contain data, never SQL: all/any groups, comparisons on logical fields, and membership in nodes or
 * collections. Permission decisions belong to the functions which construct them. An adapter only translates
 * these operations, including the contextual custom-access relations described by SearchPlan::$relations.
 */

/**
 * Describe a comparison or membership condition.
 *
 * @param string $field    Logical field name, or nodes/collections for membership
 * @param string $operator equals, not_equals, in, not_in, less, greater, at_least, is_null, not_null,
 *                         after_days or after_now
 * @param mixed  $value    Comparison value; null for null checks and after_now, null membership means any collection
 *
 * @return array{field: string, operator: string, value: mixed}
 */
function search_condition(string $field, string $operator, mixed $value = null): array
{
    return ['field' => $field, 'operator' => $operator, 'value' => $value];
}

/**
 * Group resolved conditions, retaining their order. An empty all group is true; an empty any group is false.
 *
 * @param string $operator all or any
 * @param array  $conditions Child conditions
 *
 * @return array
 */
function search_condition_group(string $operator, array $conditions): array
{
    if (!in_array($operator, ['all', 'any'], true)) {
        throw new InvalidArgumentException('Unknown search condition group.');
    }
    return [$operator => array_values($conditions)];
}

/**
 * Render a resolved condition as a prepared SQL predicate.
 *
 * Logical identifiers and operators are allowlisted. Empty lists are handled explicitly. No permissions,
 * configuration or hooks are read here, so rendering a condition never repeats a search decision.
 *
 * @param array       $condition Resolved condition
 * @param string|null $relation  rca or rca2 when rendering a custom-access relation's row conditions
 *
 * @return PreparedStatementQuery
 * @throws InvalidArgumentException For an unknown field, operator or malformed condition
 */
function search_condition_sql(array $condition, ?string $relation = null): PreparedStatementQuery
{
    foreach (['all' => ' AND ', 'any' => ' OR '] as $group => $glue) {
        if (!array_key_exists($group, $condition)) {
            continue;
        }
        if (!is_array($condition[$group]) || count($condition) !== 1) {
            throw new InvalidArgumentException('Invalid search condition group.');
        }
        if ($condition[$group] === []) {
            return new PreparedStatementQuery($group === 'all' ? '1 = 1' : '1 = 0');
        }
        $parts = array_map(
            static fn(array $part): PreparedStatementQuery => search_condition_sql($part, $relation),
            $condition[$group]
        );
        return new PreparedStatementQuery(
            '(' . implode($glue, array_column($parts, 'sql')) . ')',
            array_merge(...array_column($parts, 'parameters'))
        );
    }

    $field = $condition['field'] ?? '';
    $operator = $condition['operator'] ?? '';
    $value = $condition['value'] ?? null;
    if (in_array($field, ['nodes', 'collections'], true)) {
        if (!in_array($operator, ['in', 'not_in'], true) || (!is_array($value) && $value !== null)) {
            throw new InvalidArgumentException('Invalid search membership condition.');
        }
        if ($value === []) {
            return new PreparedStatementQuery($operator === 'in' ? '1 = 0' : '1 = 1');
        }
        if ($field === 'nodes' && $value === null) {
            throw new InvalidArgumentException('A node condition needs node references.');
        }
        $table = $field === 'nodes' ? 'resource_node' : 'collection_resource';
        $column = $field === 'nodes' ? 'node' : 'collection';
        return new PreparedStatementQuery(
            'r.ref ' . ($operator === 'not_in' ? 'NOT ' : '') . 'IN (SELECT resource FROM ' . $table
                . ($value === null ? '' : ' WHERE ' . $column . ' IN (' . ps_param_insert(count($value)) . ')') . ')',
            $value === null ? [] : ps_param_fill($value, 'i')
        );
    }

    $columns = [
        'ref' => 'r.ref', 'resource_type' => 'resource_type', 'archive' => 'archive',
        'created_by' => 'created_by', 'creation_date' => 'creation_date', 'access' => 'r.access',
        'height' => 'dim.height', 'group_access' => 'rca.access', 'user_access' => 'rca2.access',
        'group_grant' => 'rca.resource', 'user_grant' => 'rca2.resource',
    ];
    if ($relation !== null) {
        if (!in_array($relation, ['rca', 'rca2'], true)) {
            throw new InvalidArgumentException('Unknown search relation.');
        }
        $columns = array_combine(
            ['user', 'usergroup', 'access', 'user_expires'],
            array_map(
                static fn(string $name): string => $relation . '.' . $name,
                ['user', 'usergroup', 'access', 'user_expires']
            )
        );
    }
    if (!isset($columns[$field])) {
        throw new InvalidArgumentException('Unknown search condition field.');
    }
    $column = $columns[$field];
    if ($operator === 'after_now' && $relation !== null && $field === 'user_expires') {
        return new PreparedStatementQuery($column . ' > NOW()');
    }
    if (in_array($operator, ['is_null', 'not_null'], true)) {
        return new PreparedStatementQuery($column . ($operator === 'is_null' ? ' IS NULL' : ' IS NOT NULL'));
    }
    if ($operator === 'after_days' && $field === 'creation_date' && is_numeric($value)) {
        return new PreparedStatementQuery($column . ' > (CURDATE() - INTERVAL ? DAY)', ['i', $value]);
    }
    if (in_array($operator, ['in', 'not_in'], true) && is_array($value)) {
        if ($value === []) {
            return new PreparedStatementQuery($operator === 'in' ? '1 = 0' : '1 = 1');
        }
        return new PreparedStatementQuery(
            $column . ($operator === 'in' ? ' IN (' : ' NOT IN (') . ps_param_insert(count($value)) . ')',
            ps_param_fill($value, 'i')
        );
    }
    $operators = ['equals' => '=', 'not_equals' => '<>', 'less' => '<', 'greater' => '>', 'at_least' => '>='];
    if (!isset($operators[$operator]) || !is_numeric($value)) {
        throw new InvalidArgumentException('Invalid search comparison.');
    }
    return new PreparedStatementQuery($column . ' ' . $operators[$operator] . ' ?', ['i', $value]);
}

/**
 * Resolve the conditions of a saved search/edit filter, including its configured exceptions.
 * Required and forbidden nodes must both satisfy each rule. NONE negates each complete rule.
 *
 * @param int $filterid Filter reference
 * @param bool $apply_access_overrides Include ownership and custom grants for visibility checks.
 *
 * @return array|false Resolved condition; false when the filter does not exist
 * @uses hook() The existing modifysearchfilterrules hook runs once per resolution
 */
function search_saved_filter_condition(int $filterid, bool $apply_access_overrides = true): array|false
{
    global $userref, $access_override, $custom_access_overrides_search_filter, $open_access_for_contributor;

    $filter = get_filter($filterid);
    if (!$filter) {
        return false;
    }
    $rules = get_filter_rules($filterid);
    $modified = hook('modifysearchfilterrules');
    if ($modified) {
        $rules = $modified;
    }
    $none = (int) $filter['filter_condition'] === RS_FILTER_NONE;
    $parts = [];
    foreach ($rules as $rule) {
        $nodes = [];
        if ($rule['nodes_on'] !== []) {
            $nodes[] = search_condition('nodes', $none ? 'not_in' : 'in', $rule['nodes_on']);
        }
        if ($rule['nodes_off'] !== []) {
            $nodes[] = search_condition('nodes', $none ? 'in' : 'not_in', $rule['nodes_off']);
        }
        if ($nodes !== []) {
            // NOT (required AND NOT forbidden) becomes (NOT required OR forbidden).
            $parts[] = search_condition_group($none ? 'any' : 'all', $nodes);
        }
    }
    $condition = search_condition_group((int) $filter['filter_condition'] === RS_FILTER_ANY ? 'any' : 'all', $parts);
    // Match filter_check() for empty filters: ANY fails, ALL and NONE pass.
    if ($rules === [] || !$apply_access_overrides) {
        return $condition;
    }
    $exceptions = [$condition];
    if (!$access_override && $custom_access_overrides_search_filter) {
        foreach (['group_access', 'user_access'] as $field) {
            $exceptions[] = search_condition_group('all', [
                search_condition($field, 'not_null'),
                search_condition($field, 'not_equals', 2),
            ]);
        }
    }
    if ($open_access_for_contributor) {
        $exceptions[] = search_condition('created_by', 'equals', $userref);
    }
    return count($exceptions) === 1 ? $condition : search_condition_group('any', $exceptions);
}
