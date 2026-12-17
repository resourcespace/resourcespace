<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use ImageBanks\Openverse;
use ImageBanks\Pixabay;
use ImageBanks\Shutterstock;
use ImageBanks\Unsplash;

require_once dirname(__DIR__, 2) . '/include/image_banks_functions.php';
require_once dirname(__DIR__, 2) . '/providers/Unsplash.php';
require_once dirname(__DIR__, 2) . '/providers/Openverse.php';
require_once dirname(__DIR__, 2) . '/providers/Pixabay.php';
require_once dirname(__DIR__, 2) . '/providers/Shutterstock.php';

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
    $svg = array_replace($photo, [
        'id' => 'f4e3679a-2e35-4f67-b651-2a769099ef67',
        'url' => 'https://upload.wikimedia.org/wikipedia/commons/1/14/Font_Awesome_5_solid_car-side.svg',
        'width' => 100,
    ]);
    $stack = HandlerStack::create(new MockHandler([
        new Response(200, [], json_encode([
            'result_count' => 3, 'page_count' => 1, 'results' => [$photo, $small, $svg],
        ])),
        new Response(200, [], json_encode([
            'result_count' => 1, 'page_count' => 1, 'results' => [$other],
        ])),
        new Response(200, [], json_encode($photo)),
        new Response(200, [], json_encode($svg)),
    ]));
    $provider = new Openverse([], $case->cache, new Client(['handler' => $stack]));
    $results = $provider->search('photos', 50);
    $thumbnail = 'https://thumb.wikimedia.org/wikipedia/commons/thumb/a/ab/Test.jpg/330px-Test.jpg';
    $import = $provider->prepareImport($id, $file, true);

    expect($results)->toHaveCount(4)
        ->and($results[0]->getOriginalFileUrl())->toBe($file)
        ->and($results[0]->getPreviewUrl())->toBe($thumbnail)
        ->and($results[1]->getPreviewUrl())->toBe($small['url'])
        ->and($results[2]->getOriginalFileUrl())->toBe($svg['url'])
        ->and($results[2]->getPreviewUrl())->toBe(
            'https://thumb.wikimedia.org/wikipedia/commons/thumb/1/14/Font_Awesome_5_solid_car-side.svg/'
            . '330px-Font_Awesome_5_solid_car-side.svg.png'
        )
        ->and($results[2]->getPreviewFallbackUrl())->toBe($svg['url'])
        ->and($results[3]->getOriginalFileUrl())->toBeNull()
        ->and($results[3]->getPreviewUrl())->toBe('https://api.openverse.org/v1/images/' . $other['id'] . '/thumb/')
        ->and($results[0]->getAttribution()['license'])->toBe('BY 4.0')
        ->and($import['licenses'][0]['holder'])->toBe($photo['creator'])
        ->and($import['licenses'][0]['description'])->toContain($photo['license_url'], $photo['foreign_landing_url'])
        ->and($import['metadata'])->toMatchArray([
            'title' => $photo['title'], 'credit' => $photo['creator'],
            'caption' => 'A village & a river', 'keywords' => ['river', 'village'],
        ])
        ->and($provider->prepareImport($id, $file, false))->toBe(['metadata' => $import['metadata']])
        ->and($provider->prepareImport($svg['id'], $svg['url'], true))->toBe($import)
        ->and($provider->prepareImport($id, $file . '?different', true))->toBeNull()
        ->and($provider->prepareImport('invalid', $file, true))->toBeNull();
});

it('keeps Commons first across Openverse pages and can search an individual source', function () use ($case): void {
    $photos = static fn(int $first, int $last): array => array_map(static fn(int $number): array => [
        'id' => sprintf('f4e3679a-2e35-4f67-b651-%012d', $number), 'title' => 'Photo ' . $number,
    ], range($first, $last));
    $response = static fn(int $count, array $results): Response => new Response(200, [], json_encode([
        'result_count' => $count, 'page_count' => (int) ceil($count / 10), 'results' => $results,
    ]));
    $stack = HandlerStack::create(new MockHandler([
        new Response(200, [], json_encode([['source_name' => 'flickr', 'display_name' => 'Flickr']])),
        $response(12, $photos(1, 10)),
        $response(12, $photos(11, 12)),
        $response(13, $photos(13, 22)),
        $response(13, $photos(23, 25)),
        $response(13, $photos(13, 22)),
        $response(1, $photos(26, 26)),
        $response(1, $photos(27, 27)),
    ]));
    $stack->push(Middleware::history($case->requests));
    $provider = new Openverse([
        'unknown' => 'Unknown', 'image_banks_openverse_all_sources' => 'All sources',
        'image_banks_openverse_commons' => 'Wikimedia Commons (supports import)',
    ], $case->cache, new Client(['handler' => $stack]));
    expect($provider->getSearchSources())->toHaveKey('flickr', 'Flickr');

    $titles = static fn(Iterator $results): array => array_map(
        static fn($result): string => $result->getTitle(),
        iterator_to_array($results)
    );
    $second = $provider->search('photos', 10, 2);
    expect($second->total)->toBe(25)
        ->and($titles($provider->search('photos', 10, 1)))->toBe(array_column($photos(1, 10), 'title'))
        ->and($titles($second))->toBe(array_column($photos(11, 20), 'title'))
        ->and($titles($provider->search('photos', 10, 3)))->toBe(array_column($photos(21, 25), 'title'))
        ->and($titles($provider->search('photos', 10, 1, ['openverse_source' => 'flickr'])))
        ->toBe(array_column($photos(13, 22), 'title'))
        ->and($titles($provider->search('photos', 10, 1, [
            'openverse_source' => 'flickr', 'openverse_licence' => 'by-nc',
        ])))->toBe(['Photo 26'])
        ->and($titles($provider->search('photos', 10, 1, [
            'openverse_source' => 'flickr', 'openverse_licence' => 'all',
        ])))->toBe(['Photo 27']);
    expect(array_map(static fn($entry): string => $entry['request']->getUri()->getQuery(), $case->requests))
        ->toBe([
            '', 'q=photos&page_size=10&page=1&license_type=commercial&source=wikimedia',
            'q=photos&page_size=10&page=2&license_type=commercial&source=wikimedia',
            'q=photos&page_size=10&page=1&license_type=commercial&excluded_source=wikimedia',
            'q=photos&page_size=10&page=2&license_type=commercial&excluded_source=wikimedia',
            'q=photos&page_size=10&page=1&license_type=commercial&source=flickr',
            'q=photos&page_size=10&page=1&license=by-nc&source=flickr',
            'q=photos&page_size=10&page=1&source=flickr',
        ]);
});

it('uses a Pixabay description when available and keeps tags out of titles', function () use ($case): void {
    $provider = new Pixabay([], $case->cache);
    $provider->registerConfigurationNeeds(['pixabay_api_key' => 'test-key']);
    $photo = [
        'id' => 42, 'tags' => 'sea, wave', 'pageURL' => 'https://pixabay.com/photos/sea-wave-42/',
        'largeImageURL' => 'https://pixabay.com/get/sea.jpg',
        'previewURL' => 'https://cdn.pixabay.com/sea.jpg', 'previewWidth' => 150, 'previewHeight' => 80,
    ];
    $cache = $case->cache . '/' . md5('test-key--sea--24--1');
    file_put_contents($cache, json_encode(['hits' => [$photo + ['description' => 'A wave at dawn'], $photo]]));
    $results = $provider->search('sea');
    expect($results[0]->getTitle())->toBe('A wave at dawn')
        ->and($results[1]->getTitle())->toBe('Pixabay #42')
        ->and($provider->allowsPageImport())->toBeFalse();
});

it('prefers the larger Shutterstock thumbnail and falls back when unavailable', function () use ($case): void {
    $provider = new Shutterstock([], $case->cache);
    $provider->registerConfigurationNeeds(['shutterstock_token' => 'test-token', 'shutterstock_result_limit' => 1000]);
    $photo = ['id' => '42', 'description' => 'A wave at dawn', 'assets' => [
        'large_thumb' => ['url' => 'https://example.invalid/small.jpg', 'width' => 150, 'height' => 100],
    ]];
    $large = $photo;
    $large['assets']['huge_thumb'] = ['url' => 'https://example.invalid/large.jpg', 'width' => 390, 'height' => 260];
    $cache = $case->cache . '/' . md5('test-token--sea--24--1');
    file_put_contents($cache, json_encode(['data' => [$large, $photo]]));
    $results = $provider->search('sea');
    expect($results[0]->getPreviewUrl())->toBe($large['assets']['huge_thumb']['url'])
        ->and($results[1]->getPreviewUrl())->toBe($photo['assets']['large_thumb']['url']);
});

it('uses only the configured Shutterstock token and separates cached searches by credential', function () use (
    $case
): void {
    $response = new Response(200, [], '{"data":[]}');
    $stack = HandlerStack::create(new MockHandler([$response, $response]));
    $stack->push(Middleware::history($case->requests));
    $provider = new Shutterstock(
        ['image_banks_shutterstock_token_required' => 'Missing token'],
        $case->cache,
        new Client(['handler' => $stack])
    );
    foreach (['', 'ENTER_TOKEN_HERE', "bad\r\nheader"] as $invalid) {
        $provider->registerConfigurationNeeds(['shutterstock_token' => $invalid, 'shutterstock_result_limit' => 1000]);
        expect($provider->search('sea')->getError())->toBe('Missing token');
    }
    expect($case->requests)->toBeEmpty();
    foreach (['fixture-one', 'fixture-two'] as $index => $token) {
        $provider->registerConfigurationNeeds(['shutterstock_token' => $token, 'shutterstock_result_limit' => 1000]);
        expect($provider->search('sea')->getError())->toBe('')
            ->and($provider->search('sea')->getError())->toBe('')
            ->and($case->requests)->toHaveCount($index + 1)
            ->and($case->requests[$index]['request']->getHeaderLine('Authorization'))->toBe('Bearer ' . $token);
    }
});
