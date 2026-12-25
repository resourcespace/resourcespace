<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('embeds a supported resource through a revocable external share', function (
    string $extension,
    string $fixture,
    string $element,
    int $type
): void {
    $fixtures = new IntegrationFixtures();
    try {
        $feature = $element === 'img' ? 'embeddocument' : 'embedvideo';
        $fixtures->systemSwitch($feature);
        $admin = $fixtures->user('embed' . generateRandomTestID(12), 3);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $config = ['baseurl' => $server->url, 'session_autologout' => false, 'video_preview_original' => true];
        $server->configure($config);
        $headers = $server->signInFixtureUser($admin);
        $file = testFixture($fixture);
        $ref = $fixtures->resource($type, 0, $admin, file_extension: $extension);
        expect(copy($file, get_resource_path($ref, true, '', true, $extension)))->toBeTrue();
        if ($element === 'img') {
            require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
            expect(create_previews($ref, extension: $extension, ingested: true, checksum_required: false))->toBeTrue();
        }

        $view = $server->request('/pages/view.php?ajax=true&modal=true&ref=' . $ref, headers: $headers);
        expect($view['status'])->toBe(200)
            ->and(get_resource_external_access($ref))->toBe([]);
        $share = '/pages/resource_share.php?ref=' . $ref;
        $form = $server->request($share, headers: $headers);
        $hidden = LocalTestServer::hiddenFields($form['body'], '//form[@id="resourceshareform"]');
        $submit = array_replace($hidden, ['generateurl' => '1', 'access' => '0']);
        $result = $server->request($share, $submit, $headers);
        $document = new DOMDocument();
        $document->loadHTML($result['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $code = (new DOMXPath($document))->evaluate('string(//textarea[@id="resource_embed_code"])');
        expect($code)->not->toBeEmpty();
        $document->loadHTML($code, LIBXML_NOERROR | LIBXML_NOWARNING);
        $iframe = $document->getElementsByTagName('iframe')->item(0);
        if ($element === 'img') {
            expect($iframe->getAttribute('title'))->toBe('Embed image');
        }
        $url = parse_url($iframe->getAttribute('src'));
        $external = $server->sessionHeaders('');
        $path = $url['path'] . '?' . $url['query'];
        $server->configure($config + [$feature . '_resourcetype' => $element === 'img' ? 2 : 3]);
        expect($server->request($path, headers: $external)['status'])->toBe(403);
        $server->configure($config + [$feature . '_resourcetype' => $type]);
        $viewer = $server->request($path, headers: $external);
        expect($viewer['status'])->toBe(200);
        $document->loadHTML($viewer['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($element === 'img') {
            expect(preg_match('/embeddocument_pages\[1\] = ("[^"]+");/', $viewer['body'], $matches))->toBe(1);
            $src = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
        } else {
            $src = (new DOMXPath($document))->evaluate("string(//{$element}[@controls]/source/@src)");
        }
        expect($src)->not->toBeEmpty();
        $url = parse_url($src);
        $media = $server->request($url['path'] . '?' . $url['query'], headers: $external);
        parse_str($url['query'], $parameters);
        $expected = $element === 'img' ? get_resource_path($ref, true, $parameters['size'], false, $extension) : $file;
        expect($media['status'])->toBe(200)->and(hash('sha256', $media['body']))->toBe(hash_file('sha256', $expected));

        expect($fixtures->systemOptions([$feature . '_resourcetype' => 99]))->toBeTrue()
            ->and($server->request($path, headers: $external)['status'])->toBe(403);
        expect($fixtures->systemOptions([$feature . '_resourcetype' => 0]))->toBeTrue();
        delete_resource_access_key($ref, $parameters['k']);
        expect($server->request($path, headers: $external)['status'])->toBe(403);
    } finally {
        $fixtures->cleanUp();
    }
})->with([
    'image preview on a video resource type' => ['jpg', 'Images/image_1.jpg', 'img', 3],
    'video on an image resource type' => ['mp4', 'Videos/short_5seconds.mp4', 'video', 1],
    'audio on a document resource type' => ['mp3', 'Audio/simple_short.mp3', 'audio', 2],
]);
