<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['hook_cache', 'disable_daily_stat', 'stemming']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('navigates ordered results without recording another keyword search', function () use (&$fixtures): void {
    $term = 'nav' . generateRandomTestID(12);
    $GLOBALS['disable_daily_stat'] = false;
    $GLOBALS['stemming'] = false;
    $refs = [];
    $errors = [];
    for ($i = 0; $i < 6; ++$i) {
        $ref = $fixtures->resource(1, 0);
        expect(update_field($ref, $GLOBALS['view_title_field'], $term, $errors))->toBeTrue();
        $refs[] = $ref;
    }
    $params = ['s', 'Keyword usage', 'i', resolve_keyword($term)];
    $fixtures->onCleanup(static fn() => ps_query(
        'DELETE FROM daily_stat WHERE activity_type = ? AND object_ref = ?',
        $params
    ));
    $usage = static fn(): int => (int) ps_value(
        'SELECT SUM(count) AS value FROM daily_stat WHERE activity_type = ? AND object_ref = ?',
        $params,
        0
    );
    expect(array_column(do_search($term, order_by: 'resourceid', sort: 'asc'), 'ref'))->toBe($refs)
        ->and($usage())->toBe(1);

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'disable_daily_stat' => false, 'stemming' => false]);
    $user = $fixtures->user('nav' . generateRandomTestID(10), 3);
    $headers = [...$server->signInFixtureUser($user), 'X-Modal-Request: 1'];
    $url = "/pages/view.php?search=$term&order_by=resourceid&sort=asc&per_page=2";
    foreach ([0, 2, 5] as $i) {
        $response = $server->request($url . "&ref={$refs[$i]}&navigation_only=true", headers: $headers);
        expect($response['status'])->toBe(200)
            ->and(json_decode($response['body'], true))->toBe(['previous' => $i > 0, 'next' => $i < 5]);
    }
    foreach (['next' => [1, 2, 0], 'previous' => [2, 1, 2]] as $go => [$from, $to, $offset]) {
        $view = $server->request($url . "&ref={$refs[$from]}&offset=$offset&go=$go", headers: $headers);
        expect($view['status'])->toBe(200)->and($view['body'])->toContain('data-resource-ref="' . $refs[$to] . '"');
    }
    expect($usage())->toBe(1);
});

it('bounds page reads and preserves provider direction, override ordering and removed positions', function (): void {
    $options = [
        'search' => '', 'restypes' => '', 'archive' => '0', 'sort' => 'desc',
        'order_by' => 'resourceid', 'stats_logging' => false, 'go' => 'previous',
    ];
    $calls = [];
    $page = $GLOBALS['pagename'];
    $GLOBALS['hook_cache']['alternativeresults|' . $page] = [
        static function ($direction) use (&$calls): array {
            $calls[] = $direction;
            return ['total' => 100000, 'data' => [['ref' => 10], ['ref' => 8], ['ref' => 4], ['ref' => 2]]];
        },
    ];
    $GLOBALS['hook_cache']['modifyfetchrows|' . $page] = [
        static function ($window) use (&$calls) {
            $calls[] = $window;
            return $window;
        },
    ];
    expect(search_resource_neighbours(8, $options, 100, 2, null))
        ->toBe(['position' => 100, 'previous' => 10, 'next' => 4])
        ->and($calls)->toBe([[99, 4], 'previous']);

    $GLOBALS['hook_cache']['modifypagingresult|' . $page] = [
        static fn(): array => [['ref' => 5], ['ref' => 21], ['ref' => 3]],
    ];
    expect(search_resource_neighbours(21, $options, 0, 2, null))
        ->toBe(['position' => 1, 'previous' => 5, 'next' => 3])
        ->and(search_resource_neighbours(22, $options, 0, 2, 1))
        ->toBe(['position' => 1, 'previous' => 5, 'next' => 21])
        ->and($calls)->toHaveCount(2);
});

it('keeps special search order on a stale page and excludes confidential results', function () use (&$fixtures): void {
    $refs = [];
    for ($i = 0; $i < 7; ++$i) {
        $refs[] = $fixtures->resource(1, 0);
    }
    expect(put_resource_data($refs[1], ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $reader = $fixtures->user('navreader' . generateRandomTestID(10), 2);
    setup_user(get_user($reader));
    $options = [
        'search' => '!list' . implode(':', $refs), 'restypes' => '', 'archive' => '0', 'sort' => 'desc',
        'order_by' => 'resourceid', 'stats_logging' => false, 'go' => '', 'exclude_confidential_overrides' => true,
    ];
    expect(search_resource_neighbours($refs[2], $options, 0, 1, null))
        ->toBe(['position' => 4, 'previous' => $refs[3], 'next' => $refs[0]]);
});
