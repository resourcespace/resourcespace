<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

require_once dirname(__DIR__, 2) . '/include/mcp_functions.php';
require_once dirname(__DIR__, 2) . '/include/api_bindings.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'pagename', 'userpermissions', 'usersearchfilter', 'thumbs_display_fields', 'execution_lockout',
        'resource_type_config_override_last', 'resource_type_config_override_snapshot',
        'comments_resource_enable', 'comments_flat_view', 'comments_responses_max_level',
        'open_access_for_contributor', 'edit_access_for_contributor', 'custom_access', 'resource_access_cache',
        'hook_cache', 'get_resource_data_cache',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('applies group and overriding user filters to MCP search and counts with a type override', function () use (&$fixtures): void {
    $field = $fixtures->field('MCP audience', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $group = $fixtures->group('MCP audience', 's,g,f*');
    $refs = [];
    $filters = [];
    foreach (['Group audience', 'User audience'] as $label) {
        $node = set_node(null, $field, $label, null, 1);
        $ref = $fixtures->resource(1, 0);
        add_resource_nodes($ref, [$node]);
        $refs[] = $ref;
        $filter = save_filter(0, $label, (string) RS_FILTER_ALL);
        $fixtures->onCleanup(static fn () => delete_filter($filter));
        save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]);
        $filters[] = $filter;
    }
    expect(save_usergroup($group, ['search_filter_id' => $filters[0]]))->toBeTrue();
    $fixtures->onCleanup(static fn () => save_usergroup($group, ['search_filter_id' => 0]));
    $group_user = $fixtures->user('group' . generateRandomTestID(12), $group);
    $override_user = $fixtures->user('override' . generateRandomTestID(12), $group);
    ps_query('UPDATE user SET search_filter_o_id = ? WHERE ref = ?', ['i', $filters[1], 'i', $override_user]);
    $fixtures->onCleanup(static fn () => ps_query('UPDATE user SET search_filter_o_id = NULL WHERE ref = ?', ['i', $override_user]));
    unset($GLOBALS['udata_cache'][$override_user]);

    $previous = ps_value('SELECT config_options AS value FROM resource_type WHERE ref = ?', ['i', 1], '');
    $fixtures->onCleanup(static fn () => save_resource_type(1, ['config_options' => $previous]));
    $GLOBALS['execution_lockout'] = false;
    $GLOBALS['thumbs_display_fields'] = [];
    $code = '$thumbs_display_fields = [' . $field . '];';
    expect(save_resource_type(1, ['config_options' => '//SIG' . sign_code($code) . "\n" . $code]))->toBeTrue();
    $args = ['query' => '!list' . implode(':', $refs)];
    foreach ([$group_user, $override_user] as $index => $user) {
        setup_user(get_user($user));
        unset($GLOBALS['resource_type_config_override_last']);
        $result = mcp_search($args)['structuredContent'];
        expect($result['total'])->toBe(1)
            ->and(array_column($result['resources'], 'ref'))->toBe([$refs[$index]])
            ->and(array_column($result['resources'][0]['thumbnail_fields'], 'field'))->toContain($field);
        expect(mcp_report('get_resource_counts', $args)['structuredContent']['total'])->toBe(1)
            ->and(array_keys(mcp_report_population($args, true)))->toBe([$refs[$index]]);
    }
});

it('reads the second report population page and rejects grouped reports above 10000 matches', function () use (&$fixtures): void {
    $type = create_resource_type('MCP volume ' . generateRandomTestID(12));
    $fixtures->onCleanup(static function () use ($type): void {
        ps_query('DELETE FROM resource WHERE resource_type = ?', ['i', $type]);
        ps_query('DELETE FROM resource_type WHERE ref = ?', ['i', $type]);
        clear_query_cache('schema');
    });
    // These reports need only database rows. Batch the fixtures to keep the limit test inexpensive.
    $insert = static function (int $number, string $extension) use ($type): void {
        $values = implode(',', array_fill(0, $number, '(?, ?, 0, 0, NOW())'));
        ps_query(
            "INSERT INTO resource (resource_type, file_extension, archive, access, creation_date) VALUES {$values}",
            array_merge(...array_fill(0, $number, ['i', $type, 's', $extension]))
        );
    };
    $insert(250, 'jpg');
    $insert(1, 'png');
    $args = ['resource_type' => $type, 'group_by' => 'file_extension'];
    $report = mcp_report('get_resource_counts', $args)['structuredContent'];
    expect($report['total'])->toBe(251)
        ->and(array_column($report['groups'], 'count', 'value'))->toBe(['jpg' => 250, 'png' => 1]);

    for ($remaining = 10001 - 251; $remaining > 0; $remaining -= 500) {
        $insert(min(500, $remaining), 'jpg');
    }
    expect(mcp_report('get_resource_counts', ['resource_type' => $type])['structuredContent']['total'])->toBe(10001);
    expect(fn () => mcp_report('get_resource_counts', $args))
        ->toThrow(DomainException::class, 'The report limit is 10000 matching resources.');
});

it('pages visible MCP comments including replies to hidden parents', function (bool $flat) use (&$fixtures): void {
    $GLOBALS['comments_flat_view'] = $flat;
    $GLOBALS['comments_resource_enable'] = true;
    $GLOBALS['comments_responses_max_level'] = 3;
    $ref = $fixtures->resource(1, 0);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $ref]));
    $add = static function (string $body, int $day, int $hidden, ?int $parent = null) use ($ref): int {
        ps_query(
            'INSERT INTO comment (resource_ref, ref_parent, body, hide, created) VALUES (?, ?, ?, ?, ?)',
            ['i', $ref, 'i', $parent, 's', $body, 'i', $hidden, 's', "2026-01-0{$day} 12:00:00"]
        );
        return (int) sql_insert_id();
    };
    $hidden = $add('Hidden parent', 1, 1);
    $root = $add('Visible root', 2, 0);
    $reply = $add('Visible reply', 3, 0, $hidden);
    $expected = $flat ? [$reply, $root] : [$root, $reply];
    foreach ([[$expected[0]], [$expected[1]], []] as $offset => $ids) {
        $page = mcp_read_tool('get_resource_comments', ['ref' => $ref, 'limit' => 1, 'offset' => $offset]);
        expect(array_column($page['structuredContent']['comments'], 'ref'))->toBe($ids);
    }
})->with(['flat' => true, 'threaded' => false]);

it('matches native effective access before paging searches and counting resources', function () use (&$fixtures): void {
    $group = $fixtures->group('MCP access precedence', 's,g,f*');
    $user = $fixtures->user('precedence' . generateRandomTestID(12), $group);
    $other = (int) $GLOBALS['userref'];
    $denied = $fixtures->resource(1, 0, $other);
    $owned = $fixtures->resource(1, 0, $user);
    $open = $fixtures->resource(1, 0, $other);
    $user_grant = $fixtures->resource(1, 0, $other);
    $group_denial = $fixtures->resource(1, 0, $other);
    $refs = [$denied, $owned, $open, $user_grant, $group_denial];
    foreach ([$denied, $owned, $user_grant, $group_denial] as $ref) {
        expect(put_resource_data($ref, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
    }
    foreach ($refs as $ref) {
        ps_query(
            'INSERT INTO resource_custom_access (resource, usergroup, access) VALUES (?, ?, ?)',
            ['i', $ref, 'i', $group, 'i', RESOURCE_ACCESS_CONFIDENTIAL]
        );
    }
    foreach ([$owned, $open, $user_grant] as $ref) {
        ps_query(
            'INSERT INTO resource_custom_access (resource, user, access) VALUES (?, ?, ?)',
            ['i', $ref, 'i', $user, 'i', $ref === $user_grant ? RESOURCE_ACCESS_FULL : RESOURCE_ACCESS_CONFIDENTIAL]
        );
    }

    setup_user(get_user($user));
    get_resource_data_batch($refs);
    $GLOBALS['custom_access'] = true;
    $GLOBALS['edit_access_for_contributor'] = false;
    $args = ['query' => '!list' . implode(':', $refs), 'order_by' => 'resourceid', 'sort' => 'asc'];
    foreach ([
        [true, ['g'], [$owned, $open, $user_grant]],
        [false, ['g'], [$open, $user_grant]],
        [true, ['g', 'X1'], [$owned, $user_grant]],
        [false, ['g', 'rws0'], [$user_grant]],
        [false, [], [$user_grant]],
        [false, ['g', 'e0'], $refs],
    ] as [$contributor_access, $permissions, $expected]) {
        $GLOBALS['open_access_for_contributor'] = $contributor_access;
        $GLOBALS['userpermissions'] = ['s', 'f*', ...$permissions];
        $GLOBALS['resource_access_cache'] = [];
        $native = array_values(array_filter($refs, static fn ($ref) => get_resource_access($ref) < RESOURCE_ACCESS_CONFIDENTIAL));
        expect($native)->toBe($expected);
        $GLOBALS['resource_access_cache'] = [];
        foreach ([...$expected, null] as $offset => $id) {
            $page = mcp_search($args + ['limit' => 1, 'offset' => $offset])['structuredContent'];
            expect($page['total'])->toBe(count($native))
                ->and(array_column($page['resources'], 'ref'))->toBe($id === null ? [] : [$id]);
        }
        expect(mcp_report('get_resource_counts', $args)['structuredContent']['total'])->toBe(count($native))
            ->and(array_keys(mcp_report_population($args, true)))->toBe($native);
    }
});

it('bounds edit checks to the search and visits report candidates once across pages', function () use (&$fixtures): void {
    $type = create_resource_type('MCP edit population ' . generateRandomTestID(12));
    $group = $fixtures->group('MCP scoped editor', 's,g,f*');
    $user = $fixtures->user('scoped' . generateRandomTestID(12), $group);
    $fixtures->onCleanup(static function () use ($type, $group): void {
        ps_query('DELETE FROM resource_custom_access WHERE usergroup = ?', ['i', $group]);
        ps_query('DELETE FROM resource WHERE resource_type = ?', ['i', $type]);
        ps_query('DELETE FROM resource_type WHERE ref = ?', ['i', $type]);
        clear_query_cache('schema');
    });

    // Include unrelated confidential rows. The hook below fails on the first unrelated edit check,
    // so the regular integration suite can detect an installation-wide scan with a small fixture.
    $count = 1008;
    ps_query('INSERT INTO resource (resource_type, access, archive) VALUES (?, 1, 0)', ['i', $type]);
    for ($inserted = 1; $inserted < $count; $inserted *= 2) {
        ps_query(
            'INSERT INTO resource (resource_type, access, archive)
             SELECT resource_type, access, archive FROM resource WHERE resource_type = ? LIMIT ?',
            ['i', $type, 'i', min($inserted, $count - $inserted)]
        );
    }
    ps_query(
        'INSERT INTO resource_custom_access (resource, usergroup, access)
         SELECT ref, ?, 2 FROM resource WHERE resource_type = ?',
        ['i', $group, 'i', $type]
    );
    $refs = array_map('intval', ps_array(
        'SELECT ref AS value FROM resource WHERE resource_type = ? ORDER BY ref LIMIT 504',
        ['i', $type]
    ));
    $permitted = array_values(array_filter($refs, static fn ($ref) => $ref % 2 === 0));
    $calls = [];
    setup_user(get_user($user));
    $GLOBALS['custom_access'] = true;
    $GLOBALS['pagename'] = 'search';
    $hook = 'customediteaccess|search';
    $original = $GLOBALS['hook_cache'][$hook] ?? null;
    $fixtures->onCleanup(static function () use ($hook, $original): void {
        if ($original === null) {
            unset($GLOBALS['hook_cache'][$hook]);
        } else {
            $GLOBALS['hook_cache'][$hook] = $original;
        }
    });
    $GLOBALS['hook_cache'][$hook] = [static function ($ref) use (&$calls, $refs): string {
        if (!in_array((int) $ref, $refs, true)) {
            throw new RuntimeException('Edit access checked outside the requested population.');
        }
        $calls[$ref] = ($calls[$ref] ?? 0) + 1;
        return $ref % 2 === 0 ? 'true' : 'false';
    }];

    $one = mcp_native_search('!list' . $permitted[0], '', 'resourceid', 0, 0, 1, 'asc');
    expect($one['total'])->toBe(1)->and($calls)->toBe([$permitted[0] => 1]);
    $statement = do_search('!list' . $permitted[0], returnsql: true, exclude_confidential_overrides: true);
    expect($statement)->toBeInstanceOf(PreparedStatementQuery::class)
        ->and(substr_count($statement->sql, '?'))->toBeLessThan(count($refs));
    $query = '!list' . implode(':', $refs);
    $page = mcp_native_search($query, '', 'resourceid', 0, 249, 3, 'asc');
    expect($page['total'])->toBe(count($permitted))
        ->and(array_map('intval', array_column($page['data'], 'ref')))->toBe(array_slice($permitted, 249, 3));
    $calls = [];
    $GLOBALS['resource_access_cache'] = [];
    $population = mcp_report_population(['query' => $query], true);
    expect(array_keys($population))->toBe($permitted)
        ->and(count($calls))->toBe(count($refs))
        ->and(max($calls))->toBe(1);
});

it('counts editable keyword matches once with an external provider', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/plugins/typesense_search/include/typesense_search_functions.php';

    $keyword = 'provider' . generateRandomTestID(10);
    $type = create_resource_type($keyword);
    $group = $fixtures->group($keyword, 's,g,e0,f*');
    $user = $fixtures->user($keyword, $group);
    $field = $fixtures->field($keyword, $type, FIELD_TYPE_CHECK_BOX_LIST, '', true);
    $node = set_node(null, $field, $keyword, null, 1);
    $fixtures->onCleanup(static function () use ($type, $group, $node): void {
        ps_query('DELETE FROM resource_node WHERE node = ?', ['i', $node]);
        ps_query('DELETE FROM resource_custom_access WHERE usergroup = ?', ['i', $group]);
        ps_query('DELETE FROM resource WHERE resource_type = ?', ['i', $type]);
        ps_query('DELETE FROM resource_type WHERE ref = ?', ['i', $type]);
        clear_query_cache('schema');
    });
    $values = implode(',', array_fill(0, 300, '(?, 0, 0, NOW())'));
    ps_query(
        "INSERT INTO resource (resource_type, archive, access, creation_date) VALUES {$values}",
        ps_param_fill(array_fill(0, 300, $type), 'i')
    );
    $refs = array_map('intval', ps_array(
        'SELECT ref AS value FROM resource WHERE resource_type = ? ORDER BY ref',
        ['i', $type]
    ));
    add_resource_nodes_multi($refs, [$node], false);
    setup_user(get_user($user));
    $GLOBALS['custom_access'] = true;
    $GLOBALS['pagename'] = 'search';

    // Supply the ordered matches locally and use Typesense's real hydration without a remote index.
    $calls = 0;
    $GLOBALS['hook_cache']['external_search|search'] = [static function (...$args) use ($refs, &$calls): array {
        $calls++;
        [5 => $order, 7 => $page, 13 => $refs_only, 19 => $join, 20 => $select] = $args;
        setup_search_chunks($page, $offset, $limit);
        return typesense_search_hydrate_refs(
            array_slice($refs, $offset, $limit),
            count($refs),
            $page,
            $refs_only,
            $select,
            $join,
            $order
        );
    }];
    $args = ['query' => $keyword, 'order_by' => 'resourceid', 'sort' => 'asc'];
    expect(do_search($keyword, fetchrows: [0, 1])['total'])->toBe(300)->and($calls)->toBe(1);
    foreach ([0, 250, 251] as $exceptions) {
        if ($exceptions > 0) {
            ps_query(
                'INSERT INTO resource_custom_access (resource, usergroup, access)
                 SELECT ref, ?, 2 FROM resource WHERE resource_type = ? AND access = 0 AND ref <= ?',
                ['i', $group, 'i', $type, 'i', $refs[$exceptions - 1]]
            );
            ps_query('UPDATE resource SET access = 1 WHERE resource_type = ? AND ref <= ?', [
                'i', $type, 'i', $refs[$exceptions - 1],
            ]);
            $GLOBALS['resource_access_cache'] = [];
            $GLOBALS['get_resource_data_cache'] = [];
        }
        $page = mcp_search($args + ['offset' => 249, 'limit' => 3])['structuredContent'];
        expect($page['total'])->toBe(300)
            ->and(array_column($page['resources'], 'ref'))->toBe(array_slice($refs, 249, 3))
            ->and(mcp_report('get_resource_counts', $args)['structuredContent']['total'])->toBe(300)
            ->and(mcp_native_search($keyword, '', 'resourceid', 0, 300, 1, 'asc')['data'])->toBeEmpty()
            ->and($calls)->toBe(1);
    }
});
