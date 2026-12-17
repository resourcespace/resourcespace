<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['use_native_input_for_date_field']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * A date range is stored as two nodes, its start and its end, named YYYY-MM-DD with 00 for a part that was not
 * given. search_keyword_date() joins the nodes of the field twice and asks for one on or after the start of the
 * searched period and one on or before its end.
 */
it('finds a date range by a date inside it, or a month or year it overlaps', function (
    string $date,
    array $expected_indexes,
) use (&$fixtures): void {
    $name = 'range' . generateRandomTestID(8);
    $field = $fixtures->field('Searched date range', 0, FIELD_TYPE_DATE_RANGE, $name, true);
    $may = $fixtures->resource(1, 0);
    $year = $fixtures->resource(1, 0);
    $open = $fixtures->resource(1, 0);
    $none = $fixtures->resource(1, 0);
    $resources = [$may, $year, $open, $none];
    $errors = [];
    expect(update_field($may, $field, '2024-05-01/2024-05-31', $errors))->toBeTrue()
        ->and(update_field($year, $field, '2023-01-01/2023-12-31', $errors))->toBeTrue()
        // A start given as a year only is stored as 2022-00-00
        ->and(update_field($open, $field, '2022/2022-06-30', $errors))->toBeTrue();

    $expected = array_map(static fn (int $index): int => $resources[$index], $expected_indexes);
    $results = do_search("{$name}:{$date}", order_by: 'resourceid', sort: 'asc', stats_logging: false);
    $found = is_array($results) ? array_intersect(array_column($results, 'ref'), $resources) : [];
    expect(array_values($found))->toBe($expected);
})->with([
    'a date inside a range' => ['2024|05|17', [0]],
    'the first day of a range' => ['2024|05|01', [0]],
    'the last day of a range' => ['2024|05|31', [0]],
    'the day before a range' => ['2024|04|30', []],
    'the day after a range' => ['2024|06|01', []],
    'a date inside the other range' => ['2023|07|04', [1]],
    'a date between the two ranges' => ['2024|02|10', []],
    'a date written with hyphens, as the search form sends it' => ['2024-05-17', [0]],
    'a date inside a range whose start is a year only' => ['2022|03|10', [2]],
    'a date after a range whose start is a year only' => ['2022|07|01', []],

    // A month or a year finds every range that overlaps it, as the search form can send either
    'the month a range covers' => ['2024-05', [0]],
    'the month before a range' => ['2024-04', []],
    'the month after a range' => ['2024-06', []],
    'a month inside a longer range' => ['2023-07', [1]],
    'the last month of a range' => ['2023-12', [1]],
    'a month written with a vertical bar' => ['2024|05', [0]],
    'the year a range covers' => ['2023', [1]],
    'the year a shorter range falls in' => ['2024', [0]],
    'the year of a range whose start is a year only' => ['2022', [2]],
    'a year with no range' => ['2021', []],
]);

it('matches partial dates and date-time values in unindexed fields', function (
    int $type,
    string $value,
    array $parts,
) use (&$fixtures): void {
    // The legacy date selectors store unknown month and day components as zero.
    $GLOBALS['use_native_input_for_date_field'] = false;
    $name = 'calendar' . generateRandomTestID(8);
    $field = $fixtures->field('Unindexed calendar', 0, $type, $name);
    $ref = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    expect(update_field($ref, $field, $value))->toBeTrue()
        ->and(update_field($other, $field, '2023-12-01'))->toBeTrue();
    foreach ($parts as $part) {
        $result = do_search("$name:$part", fetchrows: [0, 1]);
        expect((int) $result['total'])->toBe(1)
            ->and(array_column($result['data'], 'ref'))->toBe([$ref]);
    }
})->with([
    'year precision' => [FIELD_TYPE_DATE, '2024-00-00', ['2024']],
    'month precision' => [FIELD_TYPE_DATE, '2024-05-00', ['2024', '2024-05']],
    'time of day' => [
        FIELD_TYPE_DATE_AND_OPTIONAL_TIME, '2024-05-31 14:25',
        ['2024', '2024-05-31', 'rangestart2024-05-01end2024-05-31'],
    ],
]);
