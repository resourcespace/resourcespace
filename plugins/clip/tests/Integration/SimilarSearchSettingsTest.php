<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('sends the configured credential to the CLIP service', function (): void {
    require_once dirname(__DIR__, 2) . '/include/clip_functions.php';
    $previous = getenv('CLIP_SERVICE_TOKEN');
    try {
        putenv('CLIP_SERVICE_TOKEN=test-service-secret');
        expect(clip_service_headers())->toContain('X-CLIP-Token: test-service-secret');
        putenv("CLIP_SERVICE_TOKEN=test\ninvalid");
        expect(clip_service_headers())->toContain('X-CLIP-Token: ');
    } finally {
        if ($previous === false) {
            putenv('CLIP_SERVICE_TOKEN');
        } else {
            putenv('CLIP_SERVICE_TOKEN=' . $previous);
        }
    }
});

it('applies the current CLIP similarity threshold and result limit on each search', function (): void {
    require_once dirname(__DIR__, 2) . '/hooks/all.php';
    $fixtures = new IntegrationFixtures([
        'clip_service_url', 'clip_results_limit_similar', 'clip_similar_cutoff', 'clip_query_time', 'plugins', 'hook_cache',
        'clip_search_cutoff', 'clip_duplicate_cutoff', 'clip_enable_full_duplicate_search',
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

        $GLOBALS['clip_search_cutoff'] = 0.85;
        $results = do_search('!clipsearch mountain');
        expect(array_map('intval', array_column($results, 'ref')))->toBe([$best, $next]);

        $GLOBALS['clip_enable_full_duplicate_search'] = true;
        $GLOBALS['clip_duplicate_cutoff'] = 0.95;
        $duplicates = [
            ['resource' => $source, 'score' => 0.99],
            ['resource' => $best, 'score' => 0.99],
            ['resource' => $weak, 'score' => 0.8],
        ];
        file_put_contents($directory . '/duplicates', json_encode($duplicates, JSON_THROW_ON_ERROR));
        $results = do_search('!clipduplicates');
        expect(array_map('intval', array_column($results, 'ref')))->toBe([$source, $best]);
    } finally {
        $fixtures->cleanUp();
    }
});

it('accepts only bounded JPEG search images and submits them without creating a temporary file', function (): void {
    require_once dirname(__DIR__, 2) . '/hooks/all.php';
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('clip');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        $directory = get_temp_dir(false, 'clip-vector-' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => rcRmdir($directory));
        $vector = array_fill(0, 512, 0.5);
        file_put_contents($directory . '/vector', json_encode($vector, JSON_THROW_ON_ERROR));
        $service = new LocalTestServer();
        $fixtures->onCleanup($service->close(...));
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $url = $service->url . substr($directory, strlen(RESOURCESPACE_BASE_PATH));
        expect(set_plugin_config('clip', ['clip_service_url' => $url]))->toBeTrue();
        $server->configure(['baseurl' => $server->url, 'clip_service_url' => $url]);
        $user = $fixtures->user('clip_' . generateRandomTestID(12), 3);
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM resource_clip_vector WHERE user = ?', ['i', $user]));
        $headers = $server->signInFixtureUser($user);
        $path = '/plugins/clip/pages/search.php';
        $page = $server->request($path, headers: $headers);
        $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="clipform"]');
        $encode = static function (int $width): string {
            ob_start();
            imagejpeg(imagecreatetruecolor($width, 256));
            return base64_encode(ob_get_clean());
        };
        $input = $encode(256);
        expect(clip_search_image($input))->toBeInstanceOf(CURLStringFile::class)
            ->and(clip_search_image($encode(257)))->toBeFalse()
            ->and(clip_search_image(base64_encode(str_repeat('A', 524289))))->toBeFalse()
            ->and(clip_search_image('%%%'))->toBeFalse();
        $get = $server->request($path . '?clip_image_base64=invalid', headers: $headers);
        expect($get['status'])->toBe(405);
        $invalid = $server->request($path, ['clip_image_base64' => $encode(257)] + $form, $headers);
        expect($invalid['status'])->toBe(400);
        $response = $server->request($path, ['clip_image_base64' => $input] + $form, $headers);
        expect($response['status'])->toBe(302)
            ->and(ps_query('SELECT ref FROM resource_clip_vector WHERE user = ?', ['i', $user]))->toHaveCount(1);
    } finally {
        $fixtures->cleanUp();
    }
});
