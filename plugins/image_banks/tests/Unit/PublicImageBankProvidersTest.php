<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use ImageBanks\Openverse;
use ImageBanks\Unsplash;

require_once dirname(__DIR__, 2) . '/include/image_banks_functions.php';
require_once dirname(__DIR__, 2) . '/providers/Unsplash.php';
require_once dirname(__DIR__, 2) . '/providers/Openverse.php';

$case = new class () {
    public string $cache;
    public array $requests;
    public ?string $previous_scramble_key;
};

beforeEach(function () use ($case): void {
    $case->cache = sys_get_temp_dir() . '/rs-public-image-banks-' . bin2hex(random_bytes(12));
    mkdir($case->cache, 0700);
    $case->requests = [];
    $case->previous_scramble_key = $GLOBALS['scramble_key'] ?? null;
    $GLOBALS['scramble_key'] = 'image-bank-test-fixture';
});

afterEach(function () use ($case): void {
    foreach (glob($case->cache . '/*') as $file) {
        unlink($file);
    }
    rmdir($case->cache);
    if ($case->previous_scramble_key === null) {
        unset($GLOBALS['scramble_key']);
    } else {
        $GLOBALS['scramble_key'] = $case->previous_scramble_key;
    }
});

it('uses a server-side Unsplash key and renders hotlinked, attributed results without a local import', function () use (
    $case
): void {
    $preview = 'https://images.unsplash.com/photo-test?ixid=view-tracking&w=400';
    $body = ['total' => 30, 'total_pages' => 1, 'results' => [[
        'id' => 'test-photo', 'width' => 800, 'height' => 600, 'alt_description' => 'River',
        'urls' => ['small' => $preview],
        'links' => ['html' => 'https://unsplash.com/photos/test-photo?utm_source=previous'],
        'user' => ['name' => 'Test Photographer', 'links' => ['html' => 'https://unsplash.com/@test']],
    ]]];
    $stack = HandlerStack::create(new MockHandler([new Response(200, [], json_encode($body))]));
    $stack->push(Middleware::history($case->requests));
    $provider = new Unsplash([], $case->cache, new Client(['handler' => $stack]));
    $provider->registerConfigurationNeeds(['unsplash_access_key' => rsEncrypt('test-key', 'unsplash_access_key')]);

    $results = $provider->search('river', 60);
    expect($results)->toHaveCount(1)
        ->and($results[0]->getPreviewUrl())->toBe($preview)
        ->and($results[0]->getOriginalFileUrl())->toBeNull()
        ->and($results[0]->getProviderUrl())->toBe(
            'https://unsplash.com/photos/test-photo?utm_source=resourcespace&utm_medium=referral'
        )
        ->and($results[0]->getAttribution()['author'])->toBe('Test Photographer')
        ->and($results[0]->getAttribution()['author_url'])->toContain('/@test?utm_source=resourcespace')
        ->and(ImageBanks\validFileSource($preview, $provider))->toBeFalse();
    $request = $case->requests[0]['request'];
    expect($request->getHeaderLine('Authorization'))->toBe('Client-ID test-key')
        ->and((string) $request->getUri())->toContain('per_page=30')->not->toContain('test-key');
    expect($provider->search('river', 60))->toHaveCount(1)->and($case->requests)->toHaveCount(1);
});

it('imports verified Commons files from Openverse with their licence', function () use ($case): void {
    $id = 'f4e3679a-2e35-4f67-b651-2a769099ef65';
    $file = 'https://upload.wikimedia.org/wikipedia/commons/a/ab/Test.jpg';
    $photo = [
        'id' => $id, 'url' => $file, 'title' => 'Example photo', 'creator' => 'Test photographer', 'width' => 800,
        'license' => 'by', 'license_version' => '4.0',
        'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
        'attribution' => 'Example photo by Test photographer',
        'description' => '<p>A village &amp; a river</p>',
        'foreign_landing_url' => 'https://commons.wikimedia.org/w/index.php?curid=148315845',
        'tags' => [['name' => 'river'], ['name' => 'village']],
    ];
    $other = array_replace($photo, [
        'id' => 'e4e3679a-2e35-4f67-b651-2a769099ef66', 'url' => 'https://example.invalid/photo.jpg',
    ]);
    $small = array_replace($photo, [
        'id' => 'f4e3679a-2e35-4f67-b651-2a769099ef66', 'url' => dirname($file) . '/Small.png', 'width' => 250,
    ]);
    $stack = HandlerStack::create(new MockHandler([
        new Response(200, [], json_encode([
            'result_count' => 3, 'page_count' => 1, 'results' => [$photo, $other, $small],
        ])),
        new Response(200, [], json_encode($photo)),
    ]));
    $provider = new Openverse([], $case->cache, new Client(['handler' => $stack]));
    $results = $provider->search('photos', 50);
    $thumbnail = 'https://upload.wikimedia.org/wikipedia/commons/thumb/a/ab/Test.jpg/330px-Test.jpg';
    $import = $provider->prepareImport($id, $file, true);

    expect($results)->toHaveCount(3)
        ->and($results[0]->getOriginalFileUrl())->toBe($file)
        ->and($results[0]->getPreviewUrl())->toBe($thumbnail)
        ->and($results[1]->getOriginalFileUrl())->toBeNull()
        ->and($results[1]->getPreviewUrl())->toBe('https://api.openverse.org/v1/images/' . $other['id'] . '/thumb/')
        ->and($results[2]->getPreviewUrl())->toBe($small['url'])
        ->and($results[0]->getAttribution()['license'])->toBe('BY 4.0')
        ->and($import['licenses'][0]['holder'])->toBe($photo['creator'])
        ->and($import['licenses'][0]['description'])->toContain($photo['license_url'], $photo['foreign_landing_url'])
        ->and($import['metadata'])->toMatchArray([
            'title' => $photo['title'], 'credit' => $photo['creator'],
            'caption' => 'A village & a river', 'keywords' => ['river', 'village'],
        ])
        ->and($provider->prepareImport($id, $file, false))->toBe(['metadata' => $import['metadata']])
        ->and($provider->prepareImport($id, $file . '?different', true))->toBeNull()
        ->and($provider->prepareImport('invalid', $file, true))->toBeNull();
});
