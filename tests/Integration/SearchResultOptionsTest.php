<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'plugins', 'hook_cache', 'category_tree_search_use_and_logic', 'userpermissions',
        'config_show_performance_footer', 'query_cache_enabled', 'querylog', 'querytime', 'querycount',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * Options that shape the returned rows rather than the match: a row limit with legacy padding, chunked fetchrows,
 * refs only, disk usage totals, the recent days limit and the archive state list.
 */
it('shapes the rows of a standard search by the result options', function () use (&$fixtures): void {
    $title_node = set_node(null, $GLOBALS['view_title_field'], 'result options ' . generateRandomTestID(8), '', 1000);
    expect($title_node)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_node($title_node));

    $recent_a = $fixtures->resource(1, 0);
    $recent_b = $fixtures->resource(1, 0);
    $old = $fixtures->resource(1, 0);
    $pending = $fixtures->resource(1, 1);
    foreach ([$recent_a, $recent_b, $old, $pending] as $resource) {
        add_resource_nodes($resource, [$title_node]);
    }
    ps_query('UPDATE resource SET disk_usage = 100 WHERE ref = ?', ['i', $recent_a]);
    ps_query('UPDATE resource SET disk_usage = 200 WHERE ref = ?', ['i', $recent_b]);
    ps_query(
        'UPDATE resource SET disk_usage = 300, creation_date = (NOW() - INTERVAL 40 DAY) WHERE ref = ?',
        ['i', $old]
    );

    // The node search for these resources, with the given do_search() options
    $search = static fn (mixed ...$options): mixed => do_search(
        NODE_TOKEN_PREFIX . $title_node,
        ...['order_by' => 'resourceid', 'sort' => 'asc', 'stats_logging' => false, ...$options]
    );
    $only_refs = static fn (array $rows): bool => array_filter(
        $rows,
        static fn ($row): bool => !is_array($row) || array_keys($row) !== ['ref']
    ) === [];

    // A row limit returns that many rows padded with 0 up to the total
    $results = $search(fetchrows: 2);
    expect($results)->toHaveCount(3)
        ->and(array_filter($results, 'is_array'))->toHaveCount(2)
        ->and(end($results))->toBe(0);

    // Chunked fetchrows returns the total and the requested slice without padding
    $results = $search(fetchrows: [1, 1]);
    expect($results)->toHaveKeys(['total', 'data'])
        ->and((int) $results['total'])->toBe(3)
        ->and(array_column($results['data'], 'ref'))->toEqual([$recent_b]);

    // Refs only returns rows holding nothing but the reference
    $results = $search(return_refs_only: true);
    expect($results)->toHaveCount(3)->and($only_refs($results))->toBeTrue();

    // Refs only with a row limit returns just that many references: unlike a special search, nothing is padded
    $results = $search(return_refs_only: true, fetchrows: 2);
    expect($results)->toHaveCount(2)->and($only_refs($results))->toBeTrue();

    // A search that matches nothing returns an empty array, with or without refs only
    expect($search(archive: '2'))->toBe([])
        ->and($search(archive: '2', return_refs_only: true))->toBe([]);

    // Disk usage returns one row totalling the matched resources
    $results = $search(return_disk_usage: true);
    expect($results)->toHaveCount(1)
        ->and((int) $results[0]['total_disk_usage'])->toBe(600)
        ->and((int) $results[0]['total_resources'])->toBe(3);

    // The recent days limit drops resources created before the window
    expect(array_column($search(recent_search_daylimit: '30'), 'ref'))->toEqual([$recent_a, $recent_b]);

    // The archive list adds the pending resource
    expect(array_column($search(archive: '0,1'), 'ref'))->toEqual([$recent_a, $recent_b, $old, $pending]);
});

it('applies the API offset and legacy limit or returns a structured search page', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/api_bindings.php';
    $word = 'page' . generateRandomTestID(12);
    $refs = [];
    for ($i = 0; $i < 3; $i++) {
        $ref = $fixtures->resource(1, 0);
        expect(update_field($ref, $GLOBALS['view_title_field'], $word))->toBeTrue();
        $refs[] = $ref;
    }
    $find = static fn (string $window, int $offset = 0): array =>
        api_do_search($word, order_by: 'resourceid', fetchrows: $window, sort: 'asc', offset: $offset);
    expect(array_column($find('2'), 'ref'))->toEqual(array_slice($refs, 0, 2))
        ->and(array_column($find('2', 1), 'ref'))->toEqual(array_slice($refs, 1))
        ->and(array_column($find('1,1')['data'], 'ref'))->toEqual([$refs[1]]);
    $count = $find('0,0');
    expect((int) $count['total'])->toBe(3)->and($count['data'])->toBe([]);
});

it('ranks a page before loading display columns only for safe joins and ordering', function () use (&$fixtures): void {
    $field = $fixtures->field('Ranked page', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $first = set_node(null, $field, 'First', null, 10);
    $second = set_node(null, $field, 'Second', null, 20);
    expect($first)->toBeInt()->and($second)->toBeInt();
    $ref = $fixtures->resource(1, 0);
    add_resource_nodes($ref, [$first, $second]);

    $GLOBALS['plugins'] = [];
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['category_tree_search_use_and_logic'] = false;
    $GLOBALS['config_show_performance_footer'] = true;
    $GLOBALS['query_cache_enabled'] = false;
    $ranked = static function (string $term) use ($ref): bool {
        $GLOBALS['querylog'] = [];
        $page = do_search($term, fetchrows: [0, 1]);
        expect(array_column($page['data'], 'ref'))->toBe([$ref])
            ->and($page['total'])->toBe(1);
        foreach (array_keys($GLOBALS['querylog']) as $sql) {
            if (str_contains($sql, 'ranked JOIN resource r ON r.ref = ranked.ref')) {
                return true;
            }
        }
        return false;
    };

    foreach ([['s', 'g', 'f*'], ['s', 'g', 'f*', 'v']] as $permissions) {
        $GLOBALS['userpermissions'] = $permissions;
        expect($ranked("@@{$first}"))->toBeTrue()
            ->and($ranked("@@{$first}@@{$second}"))->toBeFalse();
    }

    $GLOBALS['hook_cache']['search_order_criteria|' . ($GLOBALS['pagename'] ?? '')] = [
        static function (ArrayObject $order): void {
            $order->exchangeArray([['field' => 'resourceid', 'direction' => 'asc']]);
        },
    ];
    expect($ranked("@@{$first}"))->toBeFalse();
});
