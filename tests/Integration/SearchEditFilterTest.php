<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'edit_access_for_contributor', 'edit_only_own_contributions', 'usereditfilter',
        'usersearchfilter', 'userderestrictfilter', 'hidden_fields_cache', 'k',
        'open_access_for_contributor', 'custom_access_overrides_search_filter', 'uploader_view_override',
        'search_all_workflow_states',
    ]);
    $GLOBALS['open_access_for_contributor'] = false;
    $GLOBALS['custom_access_overrides_search_filter'] = false;
    $GLOBALS['uploader_view_override'] = false;
    $GLOBALS['search_all_workflow_states'] = false;
    $GLOBALS['usersearchfilter'] = '';
    $GLOBALS['userderestrictfilter'] = '';
    $GLOBALS['hidden_fields_cache'] = null;
    $GLOBALS['k'] = '';
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('agrees with direct edit access when a saved edit filter has exceptions', function (
    bool $contributor,
    array $permissions,
    array $expected_indexes,
    string $archive,
    bool $own_only,
    string $scope = 'standard',
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $creator = $GLOBALS['userref'];
    $field = $fixtures->field('Edit filter exception ' . $id, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $field, 'Edit allowed ' . $id, null, 10);
    expect($node)->toBeInt();
    $filter = save_filter(0, 'Edit exception ' . $id, (string) RS_FILTER_ALL);
    expect($filter)->toBeInt();
    $group = $fixtures->group('Edit exception ' . $id, implode(',', [
        's', 'g', 'f*', 't', 'e-1', 'e0', 'e2', ...$permissions,
    ]));
    $fixtures->onCleanup(static function () use ($filter, $group): void {
        save_usergroup($group, ['edit_filter_id' => 0]);
        delete_filter($filter);
    });
    expect(save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]))->toBeInt()
        ->and(save_usergroup($group, ['edit_filter_id' => $filter]))->toBeTrue();
    $user = $fixtures->user('edit_exception_' . $id, $group);
    $records = [
        [1, 0, $creator, true],
        [1, 0, $user, false],
        [1, 0, $creator, false],
        [2, 0, $user, false],
        [2, 0, $creator, false],
        [1, -1, $user, false],
        [1, -1, $creator, false],
        [1, 2, $user, false],
        [1, 2, $creator, false],
        [2, 0, $creator, true],
    ];
    $resources = [];
    $word = 'editexception' . $id;
    $errors = [];
    foreach ($records as [$type, $state, $owner, $matches]) {
        $resource = $fixtures->resource($type, $state, $owner);
        expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue();
        if ($matches) {
            add_resource_nodes($resource, [$node]);
        }
        $resources[] = $resource;
    }
    $userdata = get_user($user);
    expect($userdata)->toBeArray();
    setup_user($userdata);
    $GLOBALS['uploader_view_override'] = true;
    $GLOBALS['edit_access_for_contributor'] = $contributor;
    $GLOBALS['edit_only_own_contributions'] = $own_only;
    $GLOBALS['search_all_workflow_states'] = $scope === 'all workflow';
    $search = $scope === 'list' ? '!list' . implode(':', $resources) . ' ' . $word : $word;

    $expected = array_map(static fn (int $index): int => $resources[$index], $expected_indexes);
    $states = $scope === 'standard' ? explode(',', $archive) : ['-1', '0', '2'];
    $editable = array_filter($resources, static function (int $ref, int $index) use ($records, $states): bool {
        return in_array((string) $records[$index][1], $states, true) && get_edit_access($ref);
    }, ARRAY_FILTER_USE_BOTH);
    expect(array_values($editable))->toBe($expected, 'direct edit access');
    foreach (array_unique([0, 1, count($expected)]) as $offset) {
        $page = do_search(
            $search,
            order_by: 'resourceid',
            archive: $archive,
            fetchrows: [$offset, 1],
            sort: 'asc',
            stats_logging: false,
            editable_only: true
        );
        expect(array_column($page['data'], 'ref'))->toBe(array_slice($expected, $offset, 1))
            ->and((int) $page['total'])->toBe(count($expected));
    }
})->with([
    'ordinary active edits require the filter' => [false, [], [0, 9], '0', false],
    'own pending bypasses the filter' => [false, [], [0, 5, 9], '-1,0,2', false],
    'own pending respects blocked state' => [false, ['z-1'], [0, 9], '-1,0', false],
    'forced type respects blocked state' => [false, ['ert1', 'z2'], [0, 1, 2, 9], '0,2', false],
    'contributor bypasses the filter' => [true, [], [0, 1, 3, 5, 7, 9], '-1,0,2', false],
    'forced type one bypasses the filter' => [false, ['ert1'], [0, 1, 2, 5, 6, 7, 8, 9], '-1,0,2', false],
    'forced type two remains specific' => [false, ['ert2'], [0, 3, 4, 5, 9], '-1,0,2', false],
    'contributor combines with a forced type' => [true, ['ert2'], [0, 1, 3, 4, 5, 7, 9], '-1,0,2', false],
    'contributor combines with XE' => [true, ['XE', 'XE-1'], [0, 1, 3, 5, 7], '-1,0,2', false],
    'forced type combines with XE blocks' => [false, ['ert1', 'XE1', 'XE2'], [0, 1, 2, 5, 6, 7, 8], '-1,0,2', false],
    'own contributions restriction applies' => [false, [], [5], '-1,0,2', true],
    'forced type retains own contributions' => [false, ['ert1'], [1, 5, 7], '-1,0,2', true],
    'own pending in all workflow states' => [false, [], [0, 5, 9], '0', false, 'all workflow'],
    'own pending in a special list' => [false, [], [0, 5, 9], '0', false, 'list'],
]);

it('retains search visibility restrictions around saved edit filter exceptions', function (
    bool $contributor,
    array $permissions,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $creator = $GLOBALS['userref'];
    $field = $fixtures->field('Visible edit exception ' . $id, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $search_node = set_node(null, $field, 'Search allowed ' . $id, null, 10);
    $edit_node = set_node(null, $field, 'Edit allowed ' . $id, null, 20);
    expect($search_node)->toBeInt()->and($edit_node)->toBeInt();
    $search_filter = save_filter(0, 'Visible search ' . $id, (string) RS_FILTER_ALL);
    $edit_filter = save_filter(0, 'Visible edit ' . $id, (string) RS_FILTER_ALL);
    expect($search_filter)->toBeInt()->and($edit_filter)->toBeInt();
    $group = $fixtures->group('Visible edit ' . $id, implode(',', [
        's', 'g', 'f*', 't', 'e0', 'e2', 'T2', 'z2', ...$permissions,
    ]));
    $fixtures->onCleanup(static function () use ($group, $search_filter, $edit_filter): void {
        save_usergroup($group, ['search_filter_id' => 0, 'edit_filter_id' => 0]);
        delete_filter($search_filter);
        delete_filter($edit_filter);
    });
    expect(save_filter_rule(0, $search_filter, [[RS_FILTER_NODE_IN, [$search_node]]]))->toBeInt()
        ->and(save_filter_rule(0, $edit_filter, [[RS_FILTER_NODE_IN, [$edit_node]]]))->toBeInt()
        ->and(save_usergroup($group, [
            'search_filter_id' => $search_filter,
            'edit_filter_id' => $edit_filter,
        ]))->toBeTrue();
    $user = $fixtures->user('visible_edit_' . $id, $group);
    $resources = [];
    $word = 'visibleedit' . $id;
    $errors = [];
    $records = [
        [1, 0, $user, true, RESOURCE_ACCESS_FULL],
        [1, 0, $user, false, RESOURCE_ACCESS_FULL],
        [2, 0, $user, true, RESOURCE_ACCESS_FULL],
        [1, 0, $creator, true, RESOURCE_ACCESS_CONFIDENTIAL],
        [1, 2, $user, true, RESOURCE_ACCESS_FULL],
    ];
    foreach ($records as [$type, $state, $owner, $searchable, $access]) {
        $resource = $fixtures->resource($type, $state, $owner);
        expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue();
        if ($searchable) {
            add_resource_nodes($resource, [$search_node]);
        }
        if ($access !== RESOURCE_ACCESS_FULL) {
            expect(put_resource_data($resource, ['access' => $access]))->toBeTrue();
        }
        $resources[] = $resource;
    }
    $userdata = get_user($user);
    expect($userdata)->toBeArray();
    setup_user($userdata);
    $GLOBALS['edit_access_for_contributor'] = $contributor;
    $GLOBALS['edit_only_own_contributions'] = false;
    expect(get_edit_access($resources[0]))->toBeTrue();
    foreach ([false, true] as $editable) {
        $page = do_search($word, archive: '0,2', fetchrows: [0, 10], editable_only: $editable);
        expect(array_column($page['data'], 'ref'))->toBe([$resources[0]])
            ->and((int) $page['total'])->toBe(1);
    }
})->with([
    'contributor exception' => [true, []],
    'forced type exception' => [false, ['ert1']],
]);
