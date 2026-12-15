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

it('applies group permissions when opening a management page directly', function (
    string $permission,
    bool $inverted,
    string $path,
    string $selector,
    string $denial
) use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'allow_password_change' => true]);
    if (str_contains($path, '{resource}')) {
        $path = str_replace('{resource}', (string) $fixtures->resource(1, 0), $path);
    }
    foreach ([false, true] as $allowed) {
        $permissions = $allowed !== $inverted ? 's,g,' . $permission : 's,g';
        $group = $fixtures->group("Page access {$id} " . (int) $allowed, $permissions);
        $user = $fixtures->user("page{$id}" . (int) $allowed, $group);
        $response = $server->request($path, headers: $server->signInFixtureUser($user));
        expect($response['status'])->toBe(200);
        if (!$allowed) {
            expect(trim($response['body']))->toBe($GLOBALS['lang'][$denial] ?? $denial);
            continue;
        }
        $document = new DOMDocument();
        $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        expect((new DOMXPath($document))->query($selector)->length)->toBeGreaterThan(0);
    }
})->with([
    'archive management' => ['i', false, '/pages/team/team_archive.php', '//a[contains(@href,"search_advanced.php")]', 'Permission denied.'],
    'admin area' => ['t', false, '/pages/team/team_home.php', '//*[@id="CentralSpace"]//h1', 'Permission denied.'],
    'alternative file management' => [
        'e0',
        false,
        '/pages/alternative_files.php?ref={resource}',
        '//form[@id="fileform"]',
        'Permission denied.',
    ],
    'collection bar' => ['b', true, '/pages/collections.php', '//select[@id="collection"]', 'error-permissiondenied'],
    'change own password' => ['p', true, '/pages/user/user_change_password.php', '//form//input[@name="password2"]', 'not_allowed'],
]);

it('allows a search-enabled group to find an indexed resource and hides the search form for other groups', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $ref = $fixtures->resource(1, 0);
    $term = 'CatalogueSearch' . $id;
    expect(update_field($ref, $GLOBALS['view_title_field'], $term))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'xlthumbs' => true]);
    foreach ([false, true] as $can_search) {
        $group = $fixtures->group('Search rights ' . $id . (int) $can_search, $can_search ? 's,g,f*' : 'g,f*');
        $user = $fixtures->user('searcher' . $id . (int) $can_search, $group);
        $headers = $server->signInFixtureUser($user);
        $home = $server->request('/pages/home.php', headers: $headers);
        $document = new DOMDocument();
        $document->loadHTML($home['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        expect((new DOMXPath($document))->query('//form[@id="simple_search_form"]')->length)->toBe((int) $can_search);
        if ($can_search) {
            foreach (['thumbs', 'list', 'xlthumbs', 'strip'] as $layout) {
                $page = $server->request('/pages/search.php?' . http_build_query(['search' => $term, 'display' => $layout]), headers: $headers);
                expect($page['status'])->toBe(200);
                $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
                $links = (new DOMXPath($document))->query("//*[@id='CentralSpace']//a[contains(@href,'view.php?') and contains(@href,'ref={$ref}')]");
                expect($links->length)->toBeGreaterThan(0, $layout);
            }
        }
    }
});

it('changes the account password and accepts only the new password after logout', function () use (
    &$fixtures,
): void {
    $suffix = generateRandomTestID(12);
    $name = 'changeown' . $suffix;
    $group = $fixtures->group('Change password ' . $suffix, 's,g');
    $user = $fixtures->user($name, $group);
    $old = 'Previous!' . $suffix . '1';
    $new = 'Updated!' . $suffix . '2';
    expect(save_user($user, ['fullname' => 'Password fixture', 'password' => $old, 'approved' => 1]))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'allow_password_change' => true, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($user);
    $path = '/pages/user/user_change_password.php';
    $form = $server->request($path, headers: $headers);
    expect($form['status'])->toBe(200);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action,"user_change_password.php")]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $attempts = [[$new, $new, false], [$old, $old, false], [$old, $new, true]];
    foreach ($attempts as [$current, $confirmation, $accepted]) {
        $response = $server->request($path, $fields + [
            'currentpassword' => $current, 'password' => $new, 'password2' => $confirmation, 'save' => 'yes',
        ], $headers);
        $hash = ps_value('SELECT password AS value FROM user WHERE ref = ?', ['i', $user], '');
        expect($response['status'])->toBe($accepted ? 302 : 200)
            ->and(rs_password_verify($new, $hash, ['username' => $name]))->toBe($accepted)
            ->and(rs_password_verify($old, $hash, ['username' => $name]))->toBe(!$accepted);
    }

    $logout = $server->request('/login.php?logout=true', headers: $headers);
    expect($logout['status'])->toBe(200)->and($logout['body'])->toContain('id="loginform"');
    expect(ps_value('SELECT COUNT(*) AS value FROM user WHERE ref = ? AND session IS NULL', ['i', $user], 0))
        ->toEqual(1);
    $guest = $server->sessionHeaders('');
    $login = LocalTestServer::hiddenFields($logout['body'], '//form[@id="loginform"]') + ['username' => $name];
    $rejected = $server->request('/login.php', $login + ['password' => $old], $guest);
    expect($rejected['body'])->toContain('id="login-errors"')->and($rejected['cookies'])->not->toHaveKey('user');
    $accepted = $server->request('/login.php', $login + ['password' => $new], $guest);
    expect($accepted['cookies'])->toHaveKey('user');
    $account = $server->request($path, headers: $server->sessionHeaders($accepted['cookies']['user']));
    expect($account['status'])->toBe(200)->and($account['body'])->toContain('id="currentpassword"');
});
