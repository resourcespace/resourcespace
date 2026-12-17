<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * !archivepending, !userpending and !listall return resources whatever archive states were passed to do_search().
 * !resource applies them like a standard search.
 */
it('selects resources by workflow state or reference in special searches', function (
    string $search,
    string $archive,
    array $expected_indexes,
) use (&$fixtures): void {
    $active = $fixtures->resource(1, 0);
    $pending_review = $fixtures->resource(1, -1);
    $pending_archive = $fixtures->resource(1, 1);
    $archived = $fixtures->resource(1, 2);
    $resources = [$active, $pending_review, $pending_archive, $archived];

    $search = strtr($search, [
        '{active}' => (string) $active,
        '{archived}' => (string) $archived,
        '{review}' => (string) $pending_review,
    ]);
    $expected = array_map(static fn (int $index): int => $resources[$index], $expected_indexes);
    $results = do_search($search, order_by: 'resourceid', archive: $archive, sort: 'asc', stats_logging: false);
    // Only compare the fixtures: other tests may leave resources in these states
    $found = is_array($results) ? array_intersect(array_column($results, 'ref'), $resources) : [];
    expect(array_values($found))->toEqualCanonicalizing($expected);
})->with([
    '!archivepending returns resources awaiting archive' => ['!archivepending', '0', [2]],
    '!userpending returns resources awaiting review' => ['!userpending', '0', [1]],
    '!resource returns the one active resource' => ["!resource{active}", '0', [0]],
    '!resource applies the archive state filter' => ["!resource{archived}", '0', []],
    '!resource finds an archived resource when that state is searched' => [
        "!resource{archived}", '2', [3],
    ],
    '!listall returns listed resources in every state' => [
        "!listall{active}:{archived}:{review}", '0', [0, 3, 1],
    ],
    '!listall with no valid reference returns nothing' => ['!listallabc', '0', []],
]);
