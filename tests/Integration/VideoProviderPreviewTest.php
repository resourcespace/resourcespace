<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('renders the configured provider video on the resource view page', function (
    string $plugin,
    string $url,
    string $player,
    bool $has_file,
) use (&$fixtures): void {
    $fixtures->plugin($plugin);
    $user = $fixtures->user('videoview' . generateRandomTestID(12), 3);
    $field = $fixtures->field('Provider URL');
    $resource = $fixtures->resource(1, 0, file_extension: $has_file ? 'jpg' : '');
    if ($has_file) {
        $original = get_resource_path($resource, true, '', true, 'jpg');
        expect(copy(testFixture('Images/image_1.jpg'), $original))->toBeTrue();
    }
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $headers = $server->signInFixtureUser($user);

    $setting = $plugin . '_field_id';
    $setup = "/plugins/{$plugin}/pages/setup.php";
    $form = $server->request($setup, headers: $headers);
    expect($form['status'])->toBe(200);
    $hidden = LocalTestServer::hiddenFields($form['body'], "//form[.//input[@name='{$setting}']]");
    expect($hidden)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $saved = $server->request($setup, $hidden + ['save' => 'yes', $setting => $field], $headers);
    expect($saved['status'])->toBe(200);

    $group = $fixtures->group('Hidden provider ' . generateRandomTestID(12), "s,g,f*,f-{$field}");
    $reader = $fixtures->user('videoreader' . generateRandomTestID(12), $group);
    $restricted = [...$server->signInFixtureUser($reader), 'X-Modal-Request: 1'];
    $viewer = $fixtures->user('viewer' . generateRandomTestID(12), $fixtures->group('Viewer ' . $field, 's,g,f*'));
    $no_request = [...$server->signInFixtureUser($viewer), 'X-Modal-Request: 1'];
    $errors = [];
    $files_url = '/pages/view/files.php?ref=' . $resource;
    $modal = [...$headers, 'X-Modal-Request: 1'];
    foreach ([$url => true, 'invalid' => false, '' => false] as $value => $has_player) {
        expect(update_field($resource, $field, $value, $errors))->toBeTrue();
        $view = $server->request('/pages/view.php?ref=' . $resource, headers: $modal);
        $refresh = $server->request("/pages/view.php?ref=$resource&preview_only=true", headers: $modal);
        $files = $server->request($files_url, headers: $modal);
        expect($view['status'])->toBe(200)
            ->and($refresh['status'])->toBe(200)
            ->and(str_contains($refresh['body'], $player))->toBe($has_player)
            ->and($files['status'])->toBe(200)
            ->and(str_contains($files['body'], 'resource_request.php?ref=' . $resource))->toBe($has_player)
            ->and(str_contains($files['body'], 'id="resource-download-original"'))->toBe($has_file && !$has_player)
            ->and(str_contains($view['body'], 'data-resource-download-toggle'))->toBe($has_file && !$has_player);
        $document = new DOMDocument();
        $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $iframes = $xpath->query('//*[@id="videoContainer"]//iframe');
        if ($has_player) {
            $path = '/pages/view.php?ref=' . $resource;
            $hidden = $server->request($path, headers: $restricted);
            $hidden_files = $server->request($files_url, headers: $restricted);
            $viewer_files = $server->request($files_url, headers: $no_request);
            expect($hidden['status'])->toBe(200)->and($hidden['body'])->not->toContain($player)
                ->and($server->request($path . '&preview_only=true', headers: $restricted)['body'])
                ->not->toContain($player)
                ->and($hidden_files['status'])->toBe(200)
                ->and(str_contains($hidden_files['body'], 'id="resource-download-original"'))->toBe($has_file)
                ->and($viewer_files['status'])->toBe(200)
                ->and($viewer_files['body'])->not->toContain('resource_request.php', 'id="resource-download-original"');
            expect($iframes->length)->toBe(1)
                ->and($iframes->item(0)->getAttribute('src'))->toBe($player);
        } else {
            expect($iframes->length)->toBe(0);
        }
    }
})->with([
    'Vimeo' => ['vm2rs', 'https://vimeo.com/92066943', 'https://player.vimeo.com/video/92066943'],
    'YouTube' => ['yt2rs', 'https://www.youtube.com/watch?v=video123abc', 'https://www.youtube.com/embed/video123abc'],
])->with(['hosted only' => false, 'with a local file' => true]);
