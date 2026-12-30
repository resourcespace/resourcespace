<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['lang']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('offers only the eligible restore action and shows pending restores in Info', function () use (&$fixtures): void {
    $fixtures->plugin('offline_archive');
    CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/offline_archive/dbstruct');
    $id = generateRandomTestID(10);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $ref = $fixtures->resource(1, 2);
    $active = $fixtures->resource(1, 0);
    $reader = $fixtures->user('reader' . $id, $fixtures->group('Reader ' . $id, 's,g,f*'));
    $user = [...$server->signInFixtureUser($reader), 'X-Modal-Request: 1'];
    $admin = [...$server->signInFixtureUser($fixtures->user('admin' . $id, 3)), 'X-Modal-Request: 1'];
    $url = "/pages/view.php?ref=$ref&search=birds&offset=12";
    $restore = "offline_archive/pages/restore.php?resources=$ref";
    $request = 'offline_archive/pages/restore_request.php?';
    $view = $server->request($url, headers: $user);
    expect($view['status'])->toBe(200)
        ->and($view['body'])->toContain($request . 'search=birds&amp;offset=12&amp;ref=' . $ref)
        ->not->toContain($restore)
        ->and($server->request($url, headers: $admin)['body'])->toContain($restore)->not->toContain($request)
        ->and($server->request("/pages/view.php?ref=$active", headers: $admin)['body'])
        ->not->toContain('offline_archive/pages/restore');

    ps_query('UPDATE resource SET pending_restore = 1 WHERE ref = ?', ['i', $ref]);
    register_plugin_language('offline_archive');
    foreach ([$user, $admin] as $headers) {
        expect($server->request($url, headers: $headers)['body'])->not->toContain('offline_archive/pages/restore')
            ->and($server->request("/pages/view/info.php?ref=$ref", headers: $headers)['body'])
            ->toContain(escape($GLOBALS['lang']['offline_archive_restore_pending']));
    }
});

it('limits publishing by type, download permission and account settings', function () use (&$fixtures): void {
    $fixtures->plugin('youtube_publish');
    $fixtures->plugin('vimeo_publish');
    $settings = ['vimeo_publish_restypes' => [3], 'vimeo_publish_allow_user_accounts' => true];
    expect(set_plugin_config('vimeo_publish', $settings))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $id = generateRandomTestID(10);
    $ref = $fixtures->resource(3, 0, file_extension: 'mp4');
    $photo = $fixtures->resource(1, 0);
    $publisher = [...$server->signInFixtureUser($fixtures->user('publisher' . $id, 3)), 'X-Modal-Request: 1'];
    $reader = $fixtures->user('reader' . $id, $fixtures->group('Restricted ' . $id, 's,g,f*,X3_'));
    $restricted = [...$server->signInFixtureUser($reader), 'X-Modal-Request: 1'];
    $url = "/pages/view.php?ref=$ref";
    $youtube = 'youtube_publish/pages/youtube_upload.php?resource=';
    $vimeo = 'vimeo_publish/pages/vimeo_api.php?resource=';
    $allowed = $server->request($url, headers: $publisher);
    $denied = $server->request($url, headers: $restricted);
    expect($allowed['status'])->toBe(200)->and($allowed['body'])->toContain($youtube . $ref, $vimeo . $ref)
        ->and($denied['status'])->toBe(200)->and($denied['body'])->not->toContain($youtube, $vimeo)
        ->and($server->request("/pages/view.php?ref=$photo", headers: $publisher)['body'])
        ->not->toContain($youtube, $vimeo);

    $settings['vimeo_publish_allow_user_accounts'] = false;
    expect(set_plugin_config('vimeo_publish', $settings))->toBeTrue()
        ->and($server->request($url, headers: $publisher)['body'])->toContain($youtube)->not->toContain($vimeo);
});
