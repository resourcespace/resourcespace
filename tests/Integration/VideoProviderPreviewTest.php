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
) use (&$fixtures): void {
    $fixtures->plugin($plugin);
    $user = $fixtures->user('videoview' . generateRandomTestID(12), 3);
    $field = $fixtures->field('Provider URL');
    $resource = $fixtures->resource(1, 0);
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
    $restricted = $server->signInFixtureUser($reader);
    $errors = [];
    foreach ([$url => true, '' => false] as $value => $has_player) {
        expect(update_field($resource, $field, $value, $errors))->toBeTrue();
        $view = $server->request('/pages/view.php?ref=' . $resource, headers: [...$headers, 'X-Modal-Request: 1']);
        expect($view['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $iframes = $xpath->query('//*[@id="videoContainer"]//iframe');
        if ($has_player) {
            $hidden = $server->request(
                '/pages/view.php?ref=' . $resource,
                headers: [...$restricted, 'X-Modal-Request: 1']
            );
            expect($hidden['status'])->toBe(200)->and($hidden['body'])->not->toContain($player);
            expect($iframes->length)->toBe(1)
                ->and($iframes->item(0)->getAttribute('src'))->toBe($player);
        } else {
            expect($iframes->length)->toBe(0);
        }
    }
})->with([
    'Vimeo' => ['vm2rs', 'https://vimeo.com/92066943', 'https://player.vimeo.com/video/92066943'],
    'YouTube' => ['yt2rs', 'https://www.youtube.com/watch?v=video123abc', 'https://www.youtube.com/embed/video123abc'],
]);
