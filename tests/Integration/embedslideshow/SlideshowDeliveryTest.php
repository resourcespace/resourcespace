<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('serves the generated slideshow preview and direct link with the selected size and duration', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->systemSwitch('embedslideshow');
        expect($fixtures->systemOptions(['embedslideshow_max_size' => 1400]))->toBeTrue();
        $admin = $fixtures->user('slides' . generateRandomTestID(12), 3);
        $collection = $fixtures->collection($admin, 'Slideshow');
        $refs = [];
        foreach (['Images/image_1.jpg', 'Images/simple_with_embedded_metadata.jpg'] as $source) {
            $ref = $fixtures->resource(1, 0, $admin, file_extension: 'jpg');
            expect(copy(testFixture($source), get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue()
                ->and(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue()
                ->and(add_resource_to_collection($ref, $collection))->toBeTrue();
            $refs[] = $ref;
        }
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
        $headers = $server->signInFixtureUser($admin);
        $results = $server->request('/pages/search.php?search=!collection' . $collection, headers: $headers);
        expect($results['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($results['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $actions = '//select[@id="search_action_selection_' . $collection . '"]';
        $action = parse_url($xpath->evaluate('string(' . $actions . '//option[@value="share_collection"]/@data-url)'));
        expect($action['path'])->toBe('/pages/collection_share.php');
        parse_str($action['query'], $parameters);
        expect((int) $parameters['ref'])->toBe($collection);
        $share = $server->request($action['path'] . '?' . $action['query'], headers: $headers);
        expect($share['status'])->toBe(200);
        $document->loadHTML($share['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $href = (new DOMXPath($document))->evaluate('string(//a[contains(@href,"embedslideshow=true")]/@href)');
        expect($href)->toBe('collection_share.php?ref=' . $collection . '&embedslideshow=true');
        $path = dirname($action['path']) . '/' . $href;
        $form = $server->request($path, headers: $headers);
        $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="collectionform"]');
        expect($form['body'])->toContain('name="generateslideshow"');
        foreach (['pre' => 4, 'scr' => 0] as $size => $seconds) {
            $response = $server->request($path, array_replace($fields, [
                'generateslideshow' => '1', 'size' => $size, 'transition' => $seconds,
            ]), $headers);
            expect($response['status'])->toBe(200, $size);
            $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $url = $xpath->evaluate("string(//iframe[@id='embedslideshow_{$collection}']/@src)");
            expect($url)->not->toBeEmpty()
                ->and($xpath->evaluate('string(//a[contains(@href,"/pages/embedslideshow/viewer.php")]/@href)'))->toBe($url)
                ->and($xpath->evaluate('string(//textarea[contains(.,"<iframe")])'))->toContain('embedslideshow_' . $collection);
            $query = parse_url($url, PHP_URL_QUERY);
            $legacy = $server->request('/plugins/embedslideshow/pages/viewer.php?' . $query, headers: $server->sessionHeaders(''));
            expect($legacy['status'])->toBe(307)
                ->and($legacy['headers']['location'])->toBe('../../../pages/embedslideshow/viewer.php?' . $query);
            parse_str($query, $params);
            expect($params['size'])->toBe($size)->and((int) $params['transition'])->toBe($seconds);
            $viewer = $server->request(parse_url($url, PHP_URL_PATH) . '?' . $query, headers: $server->sessionHeaders(''));
            expect($viewer['status'])->toBe(200)
                ->and($viewer['body'])->toContain('var embedslideshow_auto=' . ($seconds ? 'true' : 'false'));
            $document->loadHTML($viewer['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $images = (new DOMXPath($document))->query('//a[@class="embedslideshow_preview_inner"]/img');
            expect($images->length)->toBe(2);
            $displayed = [];
            foreach ($images as $image) {
                parse_str(parse_url($image->getAttribute('src'), PHP_URL_QUERY), $image_params);
                $displayed[] = (int) $image_params['ref'];
            }
            expect($displayed)->toEqualCanonicalizing($refs);
        }
    } finally {
        $fixtures->cleanUp();
    }
});
