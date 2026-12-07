<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('purges expired query files and tolerates a cache that has never been used', function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['tempdir', 'query_cache_expires_minutes']);
    $tempdir = get_temp_dir(false, generateRandomTestID(16));
    $fixtures->onCleanup(static fn () => rcRmdir($tempdir));
    $GLOBALS['tempdir'] = $tempdir;
    $GLOBALS['query_cache_expires_minutes'] = 60;

    $cache = get_query_cache_location();
    purge_query_cache();
    expect(file_exists($cache))->toBeFalse();

    expect(mkdir($cache))->toBeTrue()
        ->and(touch($cache . '/expired.json', time() - 7200))->toBeTrue()
        ->and(touch($cache . '/current.json'))->toBeTrue();
    purge_query_cache();
    expect(file_exists($cache . '/expired.json'))->toBeFalse()
        ->and(is_file($cache . '/current.json'))->toBeTrue();
});
