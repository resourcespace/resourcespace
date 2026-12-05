<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('applies the current CLIP similarity threshold and result limit on each search', function (): void {
    require_once dirname(__DIR__, 2) . '/hooks/all.php';
    $fixtures = new IntegrationFixtures([
        'clip_service_url', 'clip_results_limit_similar', 'clip_similar_cutoff', 'clip_query_time', 'plugins', 'hook_cache',
    ]);
    try {
        $GLOBALS['plugins'][] = 'clip';
        $GLOBALS['plugins'] = array_unique($GLOBALS['plugins']);
        $GLOBALS['hook_cache'] = [];
        $source = $fixtures->resource(1, 0);
        $best = $fixtures->resource(1, 0);
        $next = $fixtures->resource(1, 0);
        $weak = $fixtures->resource(1, 0);
        $directory = get_temp_dir(false, 'clip-response-' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => rcRmdir($directory));
        $rows = [
            ['resource' => $best, 'score' => 0.98],
            ['resource' => $next, 'score' => 0.85],
            ['resource' => $weak, 'score' => 0.50],
        ];
        file_put_contents($directory . '/search', json_encode($rows, JSON_THROW_ON_ERROR));
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $GLOBALS['clip_service_url'] = $server->url . substr($directory, strlen(RESOURCESPACE_BASE_PATH));
        $cases = [[0.85, 3, [$best, $next]], [0.5, 3, [$best, $next, $weak]], [0.5, 1, [$best]]];
        foreach ($cases as [$cutoff, $limit, $expected]) {
            $GLOBALS['clip_similar_cutoff'] = $cutoff;
            $GLOBALS['clip_results_limit_similar'] = $limit;
            expect(array_map('intval', array_column(do_search('!clipsimilar' . $source), 'ref')))->toBe($expected);
        }
    } finally {
        $fixtures->cleanUp();
    }
});
