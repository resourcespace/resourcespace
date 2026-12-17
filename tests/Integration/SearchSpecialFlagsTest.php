<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['open_access_for_contributor']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * Special searches driven by a single resource column or relation: !integrityfail, !locked, !nopreview, !hasdata,
 * !contributions (with and without $open_access_for_contributor) and !last with its count, ordering, archive
 * filter and non-integer fallback.
 */
it('selects resources by a column or relation in each flag special search', function (
    string $search,
    array $expected_indexes,
    array $options,
) use (&$fixtures): void {
    $userref = $GLOBALS['userref'];
    $other_user = 999712;
    $GLOBALS['open_access_for_contributor'] = false;
    $field = $fixtures->field('Flag data', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'flag' . generateRandomTestID(8), true);

    // Created in this order so that !last sees them as the newest resources
    $integrity = $fixtures->resource(1, 0);
    $nofile = $fixtures->resource(1, 0);
    $locked = $fixtures->resource(1, 0);
    $plain = $fixtures->resource(1, 0);
    $data = $fixtures->resource(1, 0);
    $archived = $fixtures->resource(1, 2);
    $active = [$integrity, $nofile, $locked, $plain, $data];
    $resources = [...$active, $archived];

    ps_query(
        'UPDATE resource SET has_image = 1, created_by = ? WHERE ref IN (?, ?, ?, ?, ?)',
        ['i', $userref, 'i', $integrity, 'i', $nofile, 'i', $locked, 'i', $data, 'i', $archived]
    );
    ps_query('UPDATE resource SET integrity_fail = 1, no_file = 0 WHERE ref = ?', ['i', $integrity]);
    // A missing file is flagged separately and is not an integrity failure
    ps_query('UPDATE resource SET integrity_fail = 1, no_file = 1 WHERE ref = ?', ['i', $nofile]);
    ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $userref, 'i', $locked]);
    $fixtures->onCleanup(static fn () => ps_query('UPDATE resource SET lock_user = 0 WHERE ref = ?', ['i', $locked]));
    ps_query('UPDATE resource SET has_image = 0, created_by = ? WHERE ref = ?', ['i', $other_user, 'i', $plain]);
    $errors = [];
    expect(update_field($data, $field, 'flag data', $errors))->toBeTrue();

    // Options: archive, sort, ordered (compare the order too), open_access (set $open_access_for_contributor)
    $search = strtr($search, [
        '{user}' => (string) $userref,
        '{other}' => (string) $other_user,
        '{field}' => (string) $field,
    ]);
    $expected = array_map(static fn (int $index): int => $resources[$index], $expected_indexes);
    $GLOBALS['open_access_for_contributor'] = $options['open_access'] ?? false;
    $results = do_search(
        $search,
        archive: $options['archive'] ?? '0',
        sort: $options['sort'] ?? 'desc',
        stats_logging: false
    );
    $GLOBALS['open_access_for_contributor'] = false;
    $found = is_array($results) ? array_intersect(array_column($results, 'ref'), $resources) : [];
    if ($options['ordered'] ?? false) {
        expect(array_values($found))->toBe($expected);
    } else {
        expect(array_values($found))->toEqualCanonicalizing($expected);
    }
})->with([
    '!integrityfail excludes missing files' => ['!integrityfail', [0], []],
    '!locked' => ['!locked', [2], []],
    '!nopreview' => ['!nopreview', [3], []],
    '!hasdata for a field' => ["!hasdata{field}", [4], []],
    '!hasdata for an unused field' => ['!hasdata0', [], []],
    '!contributions applies the archive filter' => ["!contributions{user}", [0, 1, 2, 4], []],
    '!contributions for another user' => ["!contributions{other}", [3], []],
    '!contributions with open access' => ["!contributions{user}", [0, 1, 2, 4], ['open_access' => true]],
    // !last reads the direction from the relevance ORDER BY and only recognises an upper case DESC, as the
    // search page sends
    '!last newest first' => [
        '!last5', [4, 3, 2, 1, 0], ['sort' => 'DESC', 'ordered' => true],
    ],
    '!last ascending' => [
        '!last5', [0, 1, 2, 3, 4], ['sort' => 'asc', 'ordered' => true],
    ],
    '!last count' => ['!last1', [4], []],
    '!last counts after the archive filter' => [
        '!last5',
        [5, 4, 3, 2, 1],
        ['archive' => '0,2', 'sort' => 'DESC', 'ordered' => true],
    ],
    '!last falls back to 1000' => ['!lastabc', [0, 1, 2, 3, 4], []],
]);
