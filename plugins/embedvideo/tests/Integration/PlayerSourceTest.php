<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('offers an external player only for the configured resource type and serves its original video', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('embedvideo');
        $id = generateRandomTestID(12);
        $admin = $fixtures->user('embed' . $id, 3);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'video_preview_original' => true]);
        $headers = $server->signInFixtureUser($admin);
        $file = testFixture('Videos/short_5seconds.mp4');
        $document = new DOMDocument();
        foreach ([1, 3] as $type) {
            $ref = $fixtures->resource($type, 0, $admin, file_extension: 'mp4');
            expect(copy($file, get_resource_path($ref, true, '', true, 'mp4')))->toBeTrue();
            $view = $server->request('/pages/view.php?ref=' . $ref, headers: $headers);
            $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $code = (new DOMXPath($document))->evaluate('string(//textarea[@id="embed-video"])');
            if ($type === 1) {
                expect($code)->toBe('');
                continue;
            }
            expect($code)->not->toBeEmpty();
            $document->loadHTML($code, LIBXML_NOERROR | LIBXML_NOWARNING);
            $src = (new DOMXPath($document))->evaluate('string(//video[@controls]/source/@src)');
            $url = parse_url($src);
            $video = $server->request($url['path'] . '?' . $url['query'], headers: $server->sessionHeaders(''));
            expect($video['status'])->toBe(200)->and(hash('sha256', $video['body']))->toBe(hash_file('sha256', $file));
        }
    } finally {
        $fixtures->cleanUp();
    }
});
