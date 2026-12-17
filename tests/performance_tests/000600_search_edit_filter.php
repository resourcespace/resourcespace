<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

command_line_only();

// Run independently: RS_BENCHMARK=600 composer test:performance
// Optional JSON report: RS_BENCHMARK_REPORT=/tmp/search-edit-filter-benchmark.json
return (static function (): bool {
    ResourceSpaceTestEnvironment::guardDatabaseName($GLOBALS['mysql_db']);
    $fixtures = new IntegrationFixtures([
        'query_cache_enabled', 'config_show_performance_footer', 'querycount', 'querytime', 'querylog',
        'userpermissions', 'usereditfilter', 'usersearchfilter', 'userderestrictfilter', 'hidden_fields_cache',
        'edit_access_for_contributor', 'edit_only_own_contributions', 'open_access_for_contributor',
        'custom_access_overrides_search_filter', 'stemming', 'wildcard_always_applied', 'archive_standard',
        'search_all_workflow_states', 'resource_created_by_filter', 'heightmin', 'plugins', 'hook_cache',
    ]);
    try {
        $id = generateSecureKey(16);
        $creator = (int) $GLOBALS['userref'];
        $types = [create_resource_type('Edit benchmark A ' . $id), create_resource_type('Edit benchmark B ' . $id)];
        if (!is_int($types[0]) || !is_int($types[1])) {
            throw new RuntimeException('Could not create benchmark resource types.');
        }
        $field = $fixtures->field('Edit benchmark ' . $id, 0, FIELD_TYPE_CHECK_BOX_LIST, 'editbench' . $id, true);
        $words = ['broad' => 'editwide' . $id, 'selective' => 'editrare' . $id];
        $nodes = [];
        foreach ([$words['broad'], $words['selective'], 'Allowed ' . $id, 'Forbidden ' . $id] as $name) {
            $node = set_node(null, $field, $name, null, 10);
            if (!is_int($node)) {
                throw new RuntimeException('Could not create a benchmark node.');
            }
            $nodes[] = $node;
        }
        foreach (range(0, 9) as $index) {
            $nodes[] = set_node(null, $field, 'Filler ' . $index . ' ' . $id, null, 10);
        }
        $fixtures->onCleanup(static function () use ($types, $nodes): void {
            $refs = ps_array(
                'SELECT ref AS value FROM resource WHERE resource_type IN (?, ?)',
                ps_param_fill($types, 'i')
            );
            delete_resource_nodes_multi($refs, $nodes);
            // These synthetic rows have no files or other dependent records; writes are not under measurement.
            ps_query('DELETE FROM resource WHERE resource_type IN (?, ?)', ps_param_fill($types, 'i'));
            ps_query('DELETE FROM resource_type WHERE ref IN (?, ?)', ps_param_fill($types, 'i'));
            clear_query_cache('schema');
            clear_restype_cache();
        });
        $filters = [];
        $filter_rules = [
            'all' => [[RS_FILTER_NODE_IN, [$nodes[0]]]],
            'sparse' => [[RS_FILTER_NODE_IN, [$nodes[2]]], [RS_FILTER_NODE_NOT_IN, [$nodes[3]]]],
        ];
        foreach ($filter_rules as $name => $rules) {
            $filter = save_filter(0, 'Edit benchmark ' . $name . ' ' . $id, (string) RS_FILTER_ALL);
            if (!is_int($filter) || !is_int(save_filter_rule(0, $filter, $rules))) {
                throw new RuntimeException('Could not create a benchmark filter.');
            }
            $filters[$name] = $filter;
            $fixtures->onCleanup(static fn () => delete_filter($filter));
        }
        $group = $fixtures->group('Edit benchmark ' . $id, 's,g,f*,v,t,e-1,e0');
        $user = $fixtures->user('edit_benchmark_' . $id, $group);
        $userdata = get_user($user);
        if (!is_array($userdata)) {
            throw new RuntimeException('Could not load the benchmark user.');
        }
        setup_user($userdata);
        $GLOBALS['query_cache_enabled'] = false;
        $GLOBALS['config_show_performance_footer'] = true;
        $GLOBALS['usersearchfilter'] = $GLOBALS['userderestrictfilter'] = '';
        $GLOBALS['edit_only_own_contributions'] = false;
        $GLOBALS['open_access_for_contributor'] = $GLOBALS['custom_access_overrides_search_filter'] = false;
        $GLOBALS['stemming'] = $GLOBALS['wildcard_always_applied'] = false;
        $GLOBALS['archive_standard'] = $GLOBALS['search_all_workflow_states'] = false;
        $GLOBALS['resource_created_by_filter'] = [];
        $GLOBALS['heightmin'] = '';
        $GLOBALS['plugins'] = $GLOBALS['hook_cache'] = [];
        $GLOBALS['hidden_fields_cache'] = null;

        /**
         * Build both queries from one resolved search, replacing only the edit-filter predicate for the baseline.
         *
         * @param string $search  Indexed test word
         * @param array  $options Native search options
         * @param int    $filter  Saved edit filter
         *
         * @return array Result and count statements before and after adding edit exceptions
         */
        $queries = static function (string $search, array $options, int $filter): array {
            $ctx = search_context_create($options);
            $parsed = search_parse($search);
            $query = search_query_base($parsed, $ctx);
            if (search_query_classify($parsed, $ctx, $query) !== null) {
                throw new RuntimeException('Unexpected benchmark classification failure.');
            }
            $before = clone $query;
            $condition = $query->conditions[array_key_last($query->conditions)];
            $corrected = search_condition_sql($condition);
            $original = search_condition_sql(search_query_saved_filter($query, $filter));
            if (!str_ends_with($query->filter->sql, $corrected->sql)) {
                throw new RuntimeException('The saved edit filter must be the final base-query predicate.');
            }
            // Before this fix, the saved condition was appended without edit exceptions at exactly this point.
            $before->filter = new PreparedStatementQuery(
                substr($query->filter->sql, 0, -strlen($corrected->sql)) . $original->sql,
                array_merge(
                    array_slice(
                        $query->filter->parameters,
                        0,
                        count($query->filter->parameters) - count($corrected->parameters)
                    ),
                    $original->parameters
                )
            );
            $result = [];
            foreach (['before' => $before, 'after' => $query] as $version => $built) {
                if (search_query_match($parsed, $ctx, $built) !== null) {
                    throw new RuntimeException('Unexpected benchmark matching failure.');
                }
                $count = search_query_compile_count($built);
                $result[$version] = [
                    'rows' => search_query_compile($built),
                    'count' => new PreparedStatementQuery(
                        'SELECT COUNT(*) AS value FROM (' . $count->sql . ') AS edit_benchmark_count',
                        $count->parameters
                    ),
                ];
            }
            return $result;
        };
        /**
         * Summarise repeated warm timings.
         *
         * @param float[] $values Elapsed milliseconds
         * @return array Median and nearest-rank 95th percentile in milliseconds
         */
        $summary = static function (array $values): array {
            sort($values);
            return [
                'median_ms' => $values[intdiv(count($values), 2)],
                'p95_ms' => $values[(int) ceil(count($values) * 0.95) - 1],
            ];
        };
        $report = ['database' => ps_value('SELECT VERSION() AS value', [], ''), 'cases' => []];
        $query_counts = [];
        $start = (int) ps_value('SELECT COALESCE(MAX(ref), 0) + 1 AS value FROM resource', [], 1);
        $inserted = 0;
        foreach ([1000, 30000] as $size) {
            while ($inserted < $size) {
                $values = $parameters = $refs = $rare = $allowed = $forbidden = [];
                $fillers = array_fill(0, 10, []);
                for ($end = min($size, $inserted + 500); $inserted < $end; $inserted++) {
                    $ref = $start + $inserted;
                    $values[] = '(?, ?, ?, ?, 0, 1)';
                    array_push(
                        $parameters,
                        'i',
                        $ref,
                        'i',
                        $types[$inserted % 3 === 0 ? 0 : 1],
                        'i',
                        $inserted % 7 === 0 ? -1 : 0,
                        'i',
                        $inserted % 4 === 0 ? $user : $creator
                    );
                    $refs[] = $ref;
                    $fillers[$inserted % 10][] = $ref;
                    if ($inserted % 997 === 0) {
                        $rare[] = $ref;
                    }
                    if ($inserted % 20 === 0) {
                        $allowed[] = $ref;
                    }
                    if ($inserted % 37 === 0) {
                        $forbidden[] = $ref;
                    }
                }
                ps_query('INSERT INTO resource (ref, resource_type, archive, created_by, access, no_file) VALUES '
                    . implode(', ', $values), $parameters);
                $memberships = [
                    [$refs, [$nodes[0]]], [$rare, [$nodes[1]]],
                    [$allowed, [$nodes[2]]], [$forbidden, [$nodes[3]]],
                ];
                foreach ($memberships as [$resources, $options]) {
                    if ($resources !== []) {
                        add_resource_nodes_multi($resources, $options, false);
                    }
                }
                foreach ($fillers as $index => $resources) {
                    add_resource_nodes_multi($resources, [
                        $nodes[4 + $index], $nodes[4 + ($index + 3) % 10], $nodes[4 + ($index + 6) % 10],
                    ], false);
                }
            }
            ps_query('ANALYZE TABLE resource, resource_node, node_keyword, keyword');
            $report['populations'][$size] = [
                'resources' => $size,
                'node_memberships' => (int) ps_value('SELECT COUNT(*) AS value FROM resource_node', [], 0),
                'statistics_refreshed' => true,
            ];
            $cases = [
                'ordinary' => [false, false, 'sparse', '0'],
                'contributor same results' => [true, false, 'all', '0'],
                'contributor extra results' => [true, false, 'sparse', '0'],
                'forced type same results' => [false, true, 'all', '0'],
                'forced type extra results' => [false, true, 'sparse', '0'],
                'own pending extra results' => [false, false, 'sparse', '-1,0'],
            ];
            foreach ($cases as $case => [$contributor, $forced, $filter_name, $archive]) {
                $GLOBALS['userpermissions'] = [
                    's', 'g', 'f*', 'v', 't', 'e-1', 'e0', ...($forced ? ['ert' . $types[0]] : []),
                ];
                $GLOBALS['edit_access_for_contributor'] = $contributor;
                $GLOBALS['usereditfilter'] = $filters[$filter_name];
                clear_restype_cache();
                foreach ($words as $scope => $word) {
                    $options = [
                        'restypes' => implode(',', $types),
                        'order_by' => 'resourceid',
                        'sort' => 'asc',
                        'archive' => $archive,
                        'editable_only' => true,
                        'stats_logging' => false,
                    ];
                    $statements = $queries($word, $options, $filters[$filter_name]);
                    $expected = ['before' => [], 'after' => []];
                    for ($index = 0; $index < $size; $index++) {
                        if (($scope === 'selective' && $index % 997 !== 0) || ($archive === '0' && $index % 7 === 0)) {
                            continue;
                        }
                        $matches = $filter_name === 'all' || ($index % 20 === 0 && $index % 37 !== 0);
                        if ($matches) {
                            $expected['before'][] = $start + $index;
                        }
                        if (
                            $matches || ($contributor && $index % 4 === 0) || ($forced && $index % 3 === 0)
                            || ($index % 7 === 0 && $index % 4 === 0)
                        ) {
                            $expected['after'][] = $start + $index;
                        }
                    }
                    $calls = [];
                    foreach (['count' => [0, 0], 'all' => -1] as $mode => $window) {
                        do_search($word, ...array_merge($options, ['fetchrows' => $window]));
                        $GLOBALS['querycount'] = 0;
                        do_search($word, ...array_merge($options, ['fetchrows' => $window]));
                        $calls[$mode] = $GLOBALS['querycount'];
                        $key = $case . '/' . $scope . '/' . $mode;
                        if (isset($query_counts[$key]) && $query_counts[$key] !== $calls[$mode]) {
                            throw new RuntimeException('Query count grew with the resource population: ' . $key);
                        }
                        $query_counts[$key] = $calls[$mode];
                    }
                    foreach ([0, 500] as $offset) {
                        $entry = [
                            'resources' => $size,
                            'case' => $case,
                            'scope' => $scope,
                            'offset' => $offset,
                            'search_queries' => $calls,
                        ];
                        foreach (['rows', 'count'] as $kind) {
                            $timings = ['before' => [], 'after' => []];
                            for ($repeat = -1; $repeat < 11; $repeat++) {
                                foreach ($repeat % 2 === 0 ? ['before', 'after'] : ['after', 'before'] as $version) {
                                    $statement = $statements[$version][$kind];
                                    $sql = $statement->sql . ($kind === 'rows' ? ' ' . sql_limit($offset, 20) : '');
                                    $GLOBALS['querylog'] = [];
                                    $GLOBALS['querycount'] = 0;
                                    $began = microtime(true);
                                    $rows = ps_query($sql, $statement->parameters);
                                    $elapsed = (microtime(true) - $began) * 1000;
                                    if ($GLOBALS['querycount'] !== 1) {
                                        throw new RuntimeException('A measured statement did not execute once.');
                                    }
                                    $actual = $kind === 'rows'
                                        ? array_map('intval', array_column($rows, 'ref'))
                                        : (int) $rows[0]['value'];
                                    $wanted = $kind === 'rows'
                                        ? array_slice($expected[$version], $offset, 20)
                                        : count($expected[$version]);
                                    if ($actual !== $wanted) {
                                        throw new RuntimeException(
                                            'Unexpected benchmark result: ' . $case . '/' . $scope . '/' . $version
                                        );
                                    }
                                    if ($repeat >= 0) {
                                        $timings[$version][] = $elapsed;
                                    }
                                    if ($repeat === -1) {
                                        $entry[$kind][$version]['sql'] = $sql;
                                        $entry[$kind][$version]['parameters'] = $statement->parameters;
                                        $entry[$kind][$version]['plan'] = ps_query(
                                            'EXPLAIN ' . $sql,
                                            $statement->parameters
                                        );
                                    }
                                }
                            }
                            foreach ($timings as $version => $samples) {
                                $entry[$kind][$version] += $summary($samples);
                                $entry[$kind][$version]['matches'] = count($expected[$version]);
                            }
                        }
                        $report['cases'][] = $entry;
                        echo sprintf(
                            "%6d %-26s %-9s offset %3d: rows %.2f -> %.2f ms; "
                                . "count %.2f -> %.2f ms; matches %d -> %d; queries count/all %d/%d\n",
                            $size,
                            $case,
                            $scope,
                            $offset,
                            $entry['rows']['before']['median_ms'],
                            $entry['rows']['after']['median_ms'],
                            $entry['count']['before']['median_ms'],
                            $entry['count']['after']['median_ms'],
                            count($expected['before']),
                            count($expected['after']),
                            $calls['count'],
                            $calls['all']
                        );
                    }
                }
            }
        }
        $path = getenv('RS_BENCHMARK_REPORT');
        if (is_string($path) && $path !== '') {
            $json = json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
            if (file_put_contents($path, $json) !== strlen($json)) {
                throw new RuntimeException('Could not write the benchmark report.');
            }
        }
        return true;
    } finally {
        $fixtures->cleanUp();
    }
})();
