<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'edit_access_for_contributor', 'edit_only_own_contributions', 'usereditfilter',
        'usersearchfilter', 'userderestrictfilter', 'hidden_fields_cache', 'k',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * A resource in an archive state the user has no 'e' permission for can still be edited by its contributor when
 * $edit_access_for_contributor is set, and by anyone holding an 'ert' permission for its resource type. Either
 * reason is enough. With $edit_only_own_contributions set, nobody can edit a resource they did not contribute,
 * whatever their permissions.
 *
 * Each case searches the archived state as a user who may edit only active resources, and compares the result
 * with the expected resources and with get_edit_access() for every fixture.
 */
it('agrees with get_edit_access() in editable-only searches of a state the user cannot edit', function (
    bool $contributor,
    array $permissions,
    array $expected_indexes,
    bool $own_only,
) use (&$fixtures): void {
    $GLOBALS['usereditfilter'] = '';
    $other_user = 999717;

    // Archived resources of two types, contributed by the user and by somebody else
    $own_type1 = $fixtures->resource(1, 2);
    $other_type1 = $fixtures->resource(1, 2);
    $own_type2 = $fixtures->resource(2, 2);
    $other_type2 = $fixtures->resource(2, 2);
    $resources = [$own_type1, $other_type1, $own_type2, $other_type2];
    ps_query(
        'UPDATE resource SET created_by = ? WHERE ref IN (?, ?)',
        ['i', $GLOBALS['userref'], 'i', $own_type1, 'i', $own_type2]
    );
    ps_query(
        'UPDATE resource SET created_by = ? WHERE ref IN (?, ?)',
        ['i', $other_user, 'i', $other_type1, 'i', $other_type2]
    );

    $expected = array_map(static fn (int $index): int => $resources[$index], $expected_indexes);
    $GLOBALS['userpermissions'] = ['s', 'e0', ...$permissions];
    $GLOBALS['edit_access_for_contributor'] = $contributor;
    $GLOBALS['edit_only_own_contributions'] = $own_only;

    $results = do_search(
        '',
        order_by: 'resourceid',
        archive: '2',
        sort: 'asc',
        stats_logging: false,
        editable_only: true
    );
    $found = is_array($results) ? array_intersect(array_column($results, 'ref'), $resources) : [];
    $editable = array_filter($resources, static fn (int $resource): bool => (bool) get_edit_access($resource));

    expect(array_values($found))->toBe($expected, "search")
        ->and(array_values($editable))->toBe($expected, "get_edit_access()");
})->with([
    'no exception' => [false, [], [], false],
    'contributor' => [true, [], [0, 2], false],
    'contributor with empty type allowlist' => [true, ['XE'], [0, 2], false],
    'ert for type 1' => [false, ['ert1'], [0, 1], false],
    'contributor and ert for type 1' => [true, ['ert1'], [0, 1, 2], false],
    'contributor and ert for type 2' => [true, ['ert2'], [0, 2, 3], false],
    'contributor and ert for both types' => [true, ['ert1', 'ert2'], [0, 1, 2, 3], false],
    'permission for the state' => [false, ['e2'], [0, 1, 2, 3], false],
    'own contributions only, permission for the state' => [false, ['e2'], [0, 2], true],
    'own contributions only, permission for the state and ert for type 1' => [false, ['e2', 'ert1'], [0, 2], true],
    'own contributions only, ert for type 1' => [false, ['ert1'], [0], true],
    'own contributions only, contributor' => [true, [], [0, 2], true],
    'own contributions only, no permission for the state' => [false, [], [], true],
]);

it('honours forced type access over XE restrictions in editable search pages', function (
    array $permissions,
    array $expected_indexes,
    bool $contributor,
    int $archive,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $creator = $GLOBALS['userref'];
    $group = $fixtures->group('Forced edit ' . $id, implode(',', ['s', 'f*', 'e0', 'e2', ...$permissions]));
    $user = $fixtures->user('forced_edit_' . $id, $group);
    $resources = [
        $fixtures->resource(1, $archive, $user),
        $fixtures->resource(1, $archive, $creator),
        $fixtures->resource(2, $archive, $user),
        $fixtures->resource(2, $archive, $creator),
    ];
    $word = 'forcededit' . $id;
    $errors = [];
    foreach ($resources as $resource) {
        expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue();
    }

    $userdata = get_user($user);
    expect($userdata)->toBeArray();
    setup_user($userdata);
    $GLOBALS['edit_access_for_contributor'] = $contributor;
    $GLOBALS['edit_only_own_contributions'] = false;
    $GLOBALS['usersearchfilter'] = '';
    $GLOBALS['usereditfilter'] = '';
    $GLOBALS['userderestrictfilter'] = '';
    $GLOBALS['hidden_fields_cache'] = null;
    $GLOBALS['k'] = '';

    $expected = array_map(static fn (int $index): int => $resources[$index], $expected_indexes);
    $editable = array_filter($resources, static fn (int $ref): bool => get_edit_access($ref));
    expect(array_values($editable))->toBe($expected, 'direct edit access');

    foreach (array_unique([0, 1, count($expected)]) as $offset) {
        $page = do_search(
            $word,
            order_by: 'resourceid',
            archive: (string) $archive,
            fetchrows: [$offset, 1],
            sort: 'asc',
            stats_logging: false,
            editable_only: true
        );
        expect($page)->toHaveKeys(['data', 'total'])
            ->and(array_column($page['data'], 'ref'))->toBe(array_slice($expected, $offset, 1))
            ->and((int) $page['total'])->toBe(count($expected));
    }
})->with([
    'forced type overrides explicit blocks' => [['ert1', 'XE1', 'XE2'], [0, 1], false],
    'forced type overrides empty allowlist' => [['ert1', 'XE'], [0, 1], false],
    'forced type overrides both restrictions' => [['ert1', 'XE', 'XE1', 'XE2'], [0, 1], false],
    'forced type supplements another allowed type' => [['ert1', 'XE', 'XE-2'], [0, 1, 2, 3], false],
    'explicit block wins over allowlist without force' => [['XE', 'XE-1', 'XE1'], [], false],
    'empty allowlist still denies without force' => [['XE'], [], false],
    'contributor overrides empty allowlist' => [['XE'], [0, 2], true],
    'contributor overrides empty allowlist and explicit blocks' => [['XE', 'XE1', 'XE2'], [0, 2], true],
    'explicit blocks still deny without force' => [['XE1', 'XE2'], [], false],
    'allowlist still permits ordinary edits' => [['XE', 'XE-1'], [0, 1], false],
    'force remains specific to its type' => [['ert2', 'XE', 'XE1'], [2, 3], false],
    'contributor exception survives overlapping restrictions' => [['XE', 'XE-1', 'XE1', 'XE2'], [0, 2], true],
    'contributor exception combines with forced type' => [['ert1', 'XE', 'XE1', 'XE2'], [0, 1, 2], true],
])->with([
    'active' => [0],
    'archived' => [2],
]);
