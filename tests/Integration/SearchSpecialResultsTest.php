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
 * Special searches shape their rows separately from standard searches: a row limit with legacy padding, chunked
 * fetchrows, the reduced refs-only query, disk usage totals and the returned SQL.
 */
it('shapes the rows of a special search by the result options', function () use (&$fixtures): void {
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    $third = $fixtures->resource(1, 0);
    ps_query('UPDATE resource SET disk_usage = 100 WHERE ref = ?', ['i', $first]);
    ps_query('UPDATE resource SET disk_usage = 200 WHERE ref = ?', ['i', $second]);
    ps_query('UPDATE resource SET disk_usage = 300 WHERE ref = ?', ['i', $third]);

    $list = "!list{$first}:{$second}:{$third}";
    $missing = '!list999999999';
    $search = static fn (string $search, mixed ...$options): mixed => do_search(
        $search,
        ...['order_by' => 'resourceid', 'sort' => 'asc', 'stats_logging' => false, ...$options]
    );

    // A row limit returns that many rows padded with 0 up to the total
    $results = $search($list, fetchrows: 2);
    expect($results)->toHaveCount(3)
        ->and(array_filter($results, 'is_array'))->toHaveCount(2)
        ->and(end($results))->toBe(0);

    // Chunked fetchrows returns the total and the requested slice without padding
    $results = $search($list, fetchrows: [1, 1]);
    expect($results)->toHaveKeys(['total', 'data'])
        ->and((int) $results['total'])->toBe(3)
        ->and(array_column($results['data'], 'ref'))->toEqual([$second]);

    // All rows requested: every row is returned and nothing is padded
    $results = $search($list);
    expect($results)->toHaveCount(3)->and(array_filter($results, 'is_array'))->toHaveCount(3);

    // A special search that matches nothing returns an empty array, or an empty chunk
    expect($search($missing))->toBe([]);
    $results = $search($missing, fetchrows: [0, 10]);
    expect($results)->toHaveKeys(['total', 'data'])
        ->and((int) $results['total'])->toBe(0)
        ->and($results['data'])->toBe([]);

    // Refs only with a row limit: unlike a standard search, the reduced rows are still padded up to the total
    $results = $search($list, return_refs_only: true, fetchrows: 2);
    expect($results)->toHaveCount(3)
        ->and(array_filter($results, 'is_array'))->toHaveCount(2)
        ->and(end($results))->toBe(0);

    // Refs only runs the reduced query: every row has a ref and the display columns are left out
    $results = $search($list, return_refs_only: true);
    expect($results)->toHaveCount(3);
    foreach ($results as $row) {
        expect($row)->toHaveKey('ref')->not->toHaveKey('file_extension');
    }

    // Disk usage returns one row totalling the matched resources
    $results = $search($list, return_disk_usage: true);
    expect($results)->toHaveCount(1)
        ->and((int) $results[0]['total_disk_usage'])->toBe(600)
        ->and((int) $results[0]['total_resources'])->toBe(3);

    // The returned SQL is complete, with a parameter for every placeholder
    $results = $search($list, returnsql: true);
    expect($results)->toBeInstanceOf(PreparedStatementQuery::class)
        ->and($results->sql)->toContain('ORDER BY')->not->toContain('[SELECT_SQL]')
        ->and(count($results->parameters))->toBe(substr_count($results->sql, '?') * 2);
});
