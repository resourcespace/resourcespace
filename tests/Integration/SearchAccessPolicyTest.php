<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'usersearchfilter', 'usereditfilter', 'userderestrictfilter',
        'search_all_workflow_states', 'uploader_view_override', 'hidden_fields_cache', 'restype_cache',
        'resource_access_cache', 'edit_access_for_contributor',
    ]);
    $GLOBALS['usersearchfilter'] = '';
    $GLOBALS['usereditfilter'] = '';
    $GLOBALS['userderestrictfilter'] = '';
    $GLOBALS['search_all_workflow_states'] = false;
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('applies custom grants and their expiry to search visibility', function (
    int $access,
    string $grant,
    bool $expired,
    bool $visible,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $group = $fixtures->group('Search access ' . $id, 's,g,f*');
    $reader = $fixtures->user('search_access_' . $id, $group);
    $other_group = $fixtures->group('Other search access ' . $id, 's,g,f*');
    $other_user = $fixtures->user('other_search_access_' . $id, $other_group);
    $word = 'accesspolicy' . $id;
    $open = $fixtures->resource(1, 0);
    $granted = $fixtures->resource(1, 0);
    $denied = $fixtures->resource(1, 0);
    $resources = [$open, $granted, $denied];
    $errors = [];
    foreach ($resources as $resource) {
        expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue();
    }
    expect(put_resource_data($granted, ['access' => $access]))->toBeTrue()
        ->and(put_resource_data($denied, ['access' => $access]))->toBeTrue();

    $expires = $expired ? '2000-01-01' : '2999-01-01';
    if (in_array($grant, ['user', 'both'])) {
        expect(open_access_to_user($reader, $granted, $expires))->toBeTrue();
    } elseif ($grant === 'other user') {
        expect(open_access_to_user($other_user, $granted, ''))->toBeTrue();
    }
    if (in_array($grant, ['group', 'both'])) {
        expect(open_access_to_group($group, $granted, ''))->toBeTrue();
    } elseif ($grant === 'other group') {
        expect(open_access_to_group($other_group, $granted, ''))->toBeTrue();
    }

    // The fixtures exist and are all searchable by the administrator.
    expect(array_column(do_search($word, order_by: 'resourceid', sort: 'asc'), 'ref'))->toBe($resources);
    $user = get_user($reader);
    expect($user)->toBeArray();
    setup_user($user);
    $result = do_search($word, order_by: 'resourceid', sort: 'asc', fetchrows: [0, 10]);
    $expected = $visible ? [$open, $granted] : [$open];
    expect(array_column($result['data'], 'ref'))->toBe($expected)
        ->and((int) $result['total'])->toBe(count($expected));
})->with([
    'no confidential grant' => [RESOURCE_ACCESS_CONFIDENTIAL, 'none', false, false],
    'user grant' => [RESOURCE_ACCESS_CONFIDENTIAL, 'user', false, true],
    'expired user grant' => [RESOURCE_ACCESS_CONFIDENTIAL, 'user', true, false],
    'another user grant' => [RESOURCE_ACCESS_CONFIDENTIAL, 'other user', false, false],
    'group grant' => [RESOURCE_ACCESS_CONFIDENTIAL, 'group', false, true],
    'another group grant' => [RESOURCE_ACCESS_CONFIDENTIAL, 'other group', false, false],
    'user and group grants' => [RESOURCE_ACCESS_CONFIDENTIAL, 'both', false, true],
    'group grant survives expired user grant' => [RESOURCE_ACCESS_CONFIDENTIAL, 'both', true, true],
    'custom access with group grant' => [RESOURCE_ACCESS_CUSTOM_GROUP, 'group', false, true],
    'custom access without grant' => [RESOURCE_ACCESS_CUSTOM_GROUP, 'none', false, false],
]);

it('respects resource type permissions when switching users between searches', function () use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $resource = $fixtures->resource(1, 0);
    $users = [];
    $cases = [
        's,g,T1' => [],
        's,g,X1' => [$resource => RESOURCE_ACCESS_RESTRICTED],
        's,g' => [$resource => RESOURCE_ACCESS_FULL],
    ];
    foreach ($cases as $permissions => $expected) {
        $index = count($users);
        $group = $fixtures->group('Type access ' . $index . $id, $permissions);
        $users[$fixtures->user('type_access_' . $index . $id, $group)] = $expected;
    }

    // Start with a cold cache and reuse it across users, as scheduled search notifications do.
    clear_restype_cache();
    foreach ($users as $user => $expected) {
        $reader = get_user($user);
        expect($reader)->toBeArray();
        setup_user($reader);
        $page = do_search('!list' . $resource, fetchrows: [0, 10], stats_logging: false);
        expect(array_column($page['data'], 'resultant_access', 'ref'))->toBe($expected)
            ->and((int) $page['total'])->toBe(count($expected));
    }
});

it('matches direct access checks for empty saved filters', function (
    int $mode,
    bool $matches,
    bool $delete_last_rule = false,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $filter = save_filter(0, 'Empty filter ' . $id, (string) $mode);
    expect($filter)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_filter($filter));
    $ordinary = $fixtures->resource(1, 0);
    $forced = $fixtures->resource(2, 0);
    if ($delete_last_rule) {
        $field = $fixtures->field('Filter options ' . $id, 0, FIELD_TYPE_CHECK_BOX_LIST);
        $node = set_node(null, $field, 'Allowed ' . $id, null, 10);
        expect($node)->toBeInt();
        add_resource_nodes($ordinary, [$node]);
        $rule = save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]);
        expect($rule)->toBeInt()
            ->and(filter_check($filter, get_resource_nodes($ordinary)))->toBeTrue()
            ->and(delete_filter_rule($rule))->toBeTrue();
    }

    $group = $fixtures->group('Empty filter ' . $id, 's,f*,e0,ert2');
    $reader = get_user($fixtures->user('empty_filter_' . $id, $group));
    expect($reader)->toBeArray();
    setup_user($reader);
    $GLOBALS['resource_access_cache'] = [];
    $GLOBALS['userderestrictfilter'] = $filter;
    $GLOBALS['usereditfilter'] = $filter;
    $access = $matches ? RESOURCE_ACCESS_FULL : RESOURCE_ACCESS_RESTRICTED;
    expect(filter_check($filter, get_resource_nodes($ordinary)))->toBe($matches)
        ->and(get_resource_access($ordinary))->toBe($access)
        ->and(get_edit_access($ordinary))->toBe($matches)
        ->and(get_edit_access($forced))->toBeTrue();

    $search = static fn (bool $editable): array => do_search(
        '!list' . $ordinary . ':' . $forced,
        order_by: 'resourceid',
        fetchrows: [0, 10],
        sort: 'asc',
        stats_logging: false,
        editable_only: $editable
    );
    $page = $search(false);
    expect(array_column($page['data'], 'ref'))->toBe([$ordinary, $forced])
        ->and(array_column($page['data'], 'resultant_access'))->toBe([$access, $access]);

    $expected = $matches ? [$ordinary, $forced] : [$forced];
    $page = $search(true);
    expect(array_column($page['data'], 'ref'))->toBe($expected)
        ->and((int) $page['total'])->toBe(count($expected));

    $GLOBALS['usersearchfilter'] = $filter;
    $page = $search(false);
    expect(array_column($page['data'], 'ref'))->toBe($matches ? [$ordinary, $forced] : [])
        ->and((int) $page['total'])->toBe($matches ? 2 : 0);
})->with([
    'all' => [RS_FILTER_ALL, true],
    'none' => [RS_FILTER_NONE, true],
    'any' => [RS_FILTER_ANY, false],
    'any after deleting the last rule' => [RS_FILTER_ANY, false, true],
]);

it('combines saved filters with type and workflow restrictions before counting and paging', function (
    bool $uploader_view,
    bool $contributor_edit,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $group = $fixtures->group('Filtered search ' . $id, 's,g,f*,e0,e1,T2,z1');
    $reader = $fixtures->user('filtered_search_' . $id, $group);
    $field = $fixtures->field('Search policy options', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $search_node = set_node(null, $field, 'Search allowed ' . $id, null, 10);
    $edit_node = set_node(null, $field, 'Edit allowed ' . $id, null, 20);
    expect($search_node)->toBeInt()->and($edit_node)->toBeInt();

    $search_filter = save_filter(0, 'Search policy ' . $id, (string) RS_FILTER_ALL);
    expect($search_filter)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_filter($search_filter));
    expect(save_filter_rule(0, $search_filter, [[RS_FILTER_NODE_IN, [$search_node]]]))->toBeInt();
    $edit_filter = save_filter(0, 'Edit policy ' . $id, (string) RS_FILTER_ALL);
    expect($edit_filter)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_filter($edit_filter));
    expect(save_filter_rule(0, $edit_filter, [[RS_FILTER_NODE_IN, [$edit_node]]]))->toBeInt();

    $both = [$search_node, $edit_node];
    $word = 'combinedpolicy' . $id;
    $resources = [];
    $errors = [];
    $records = [
        [1, 0, $GLOBALS['userref'], $both, RESOURCE_ACCESS_FULL],
        [1, 0, $GLOBALS['userref'], [$search_node], RESOURCE_ACCESS_FULL],
        [1, 0, $GLOBALS['userref'], [$edit_node], RESOURCE_ACCESS_FULL],
        [1, 0, $GLOBALS['userref'], [], RESOURCE_ACCESS_FULL],
        [1, 1, $GLOBALS['userref'], $both, RESOURCE_ACCESS_FULL],
        [2, 0, $GLOBALS['userref'], $both, RESOURCE_ACCESS_FULL],
        [1, 1, $reader, $both, RESOURCE_ACCESS_FULL],
        [1, 0, $reader, $both, RESOURCE_ACCESS_CONFIDENTIAL],
    ];
    foreach ($records as [$type, $state, $owner, $nodes, $access]) {
        $resource = $fixtures->resource($type, $state, $owner);
        expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue();
        if ($access !== RESOURCE_ACCESS_FULL) {
            expect(put_resource_data($resource, ['access' => $access]))->toBeTrue();
        }
        if ($nodes !== []) {
            add_resource_nodes($resource, $nodes);
        }
        $resources[] = $resource;
    }

    $user = get_user($reader);
    expect($user)->toBeArray();
    setup_user($user);
    $GLOBALS['usersearchfilter'] = $search_filter;
    $GLOBALS['usereditfilter'] = $edit_filter;
    $GLOBALS['uploader_view_override'] = $uploader_view;
    $GLOBALS['edit_access_for_contributor'] = $contributor_edit;
    expect(get_edit_access($resources[6]))->toBe($contributor_edit);
    $expected = [$resources[0], $resources[1]];
    $editable = [$resources[0]];
    if ($uploader_view) {
        $expected[] = $resources[6];
    }
    if ($uploader_view && $contributor_edit) {
        $editable[] = $resources[6];
    }
    $search = static fn (array $window, bool $edit = false): array => do_search(
        $word,
        restypes: '1,2',
        order_by: 'resourceid',
        archive: '0,1',
        fetchrows: $window,
        sort: 'asc',
        editable_only: $edit
    );

    $found = [];
    for ($offset = 0; $offset <= count($expected); $offset++) {
        $page = $search([$offset, 1]);
        expect((int) $page['total'])->toBe(count($expected))
            ->and(array_column($page['data'], 'ref'))->toBe(array_slice($expected, $offset, 1));
        array_push($found, ...array_column($page['data'], 'ref'));
    }
    expect($found)->toBe($expected)->and(array_unique($found))->toBe($found);
    $page = $search([0, 10], true);
    expect(array_column($page['data'], 'ref'))->toBe($editable)
        ->and((int) $page['total'])->toBe(count($editable));
})->with([
    'own contributions are visible only' => [true, false],
    'own contributions are visible and editable' => [true, true],
    'blocked state hides own contributions' => [false, false],
    'contributor editing alone does not grant visibility' => [false, true],
]);
