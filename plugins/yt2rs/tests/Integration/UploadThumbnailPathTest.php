<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('displays the thumbnail path for the YouTube video entered before upload', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('yt2rs');
        $user = $fixtures->user('ytupload' . generateRandomTestID(12), 3);
        $upload = $fixtures->trackResource(-$user);
        $field = $fixtures->field('YouTube URL');
        expect(set_plugin_config('yt2rs', ['yt2rs_field_id' => $field]))->toBeTrue();
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'upload_then_edit' => false, 'session_autologout' => false]);
        $headers = $server->signInFixtureUser($user);
        $edit = $server->request('/pages/edit.php?ref=' . $upload . '&uploader=batch&resource_type=1', headers: $headers);
        expect($edit['status'])->toBe(200);
        setup_user(get_user($user));
        $errors = [];
        $cases = [
            'https://youtu.be/bird123' => 'bird123',
            'https://www.youtube.com/watch?v=boat456&feature=share' => 'boat456',
            'https://example.invalid/video' => null,
        ];
        foreach ($cases as $url => $video) {
            expect(update_field($upload, $field, $url, $errors))->toBeTrue();
            $page = $server->request('/pages/upload_batch.php', headers: $headers);
            expect($page['status'])->toBe(200);
            if ($video === null) {
                expect($page['body'])->not->toContain('/mqdefault.jpg');
            } else {
                expect($page['body'])->toContain('Thumbnail Path', 'img.youtube.com/vi/' . $video . '/mqdefault.jpg');
            }
        }
    } finally {
        $fixtures->cleanUp();
    }
});
