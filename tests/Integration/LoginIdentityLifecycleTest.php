<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'username', 'password', 'password_hash', 'session_hash', 'usergroup', 'randomised_session_hash',
        'udata_cache', 'password_brute_force_delay', 'password_hash_info',
    ]);
    $GLOBALS['password_hash_info'] = ['algo' => PASSWORD_BCRYPT, 'options' => ['cost' => 4]];
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('creates fresh sessions and rejects wrong passwords or inactive accounts', function () use (&$fixtures): void {
    include_once dirname(__DIR__, 2) . '/include/login_functions.php';
    $name = 'login_identity_' . generateRandomTestID(6);
    $user = $fixtures->user($name);
    $hash = rs_password_hash('RS' . $name . 'LoginPassword1');
    ps_query('UPDATE user SET password = ?, approved = 1, login_tries = 0 WHERE ref = ?', ['s', $hash, 'i', $user]);
    unset($GLOBALS['udata_cache']);
    $GLOBALS['randomised_session_hash'] = true;
    $GLOBALS['password_brute_force_delay'] = 0;
    $login = perform_login($name, 'LoginPassword1');
    expect($login['valid'] && $login['ref'] == $user)->toBeTrue('Login did not identify fixture user');
    $session = ps_value('SELECT session value FROM user WHERE ref = ?', ['i', $user], '');
    expect($session !== '' && $session === $login['session_hash'])->toBeTrue('Login session not persisted');
    $second = perform_login($name, 'LoginPassword1');
    expect($second['valid'] && $second['session_hash'] !== $session)->toBeTrue('New randomized login reused old session');
    $before = ps_value('SELECT session value FROM user WHERE ref = ?', ['i', $user], '');
    expect(!perform_login($name, 'WrongPassword2')['valid'])->toBeTrue('Wrong password logged in');
    expect(ps_value('SELECT session value FROM user WHERE ref = ?', ['i', $user], '') === $before)->toBeTrue('Rejected login changed authenticated session');
    ps_query('UPDATE user SET approved = 2 WHERE ref = ?', ['i', $user]);
    unset($GLOBALS['udata_cache']);
    expect(!perform_login($name, 'LoginPassword1')['valid'])->toBeTrue('Disabled account logged in');
    ps_query('UPDATE user SET approved = 1, account_expires = NOW() - INTERVAL 1 DAY WHERE ref = ?', ['i', $user]);
    unset($GLOBALS['udata_cache']);
    expect(!perform_login($name, 'LoginPassword1')['valid'])->toBeTrue('Expired account logged in');
});

it('accepts a mixed-case username with an apostrophe and directs first login to terms', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $name = "o'brien" . strtolower($id);
    $user = $fixtures->user($name);
    $password = 'FirstLogin!' . $id;
    expect(save_user($user, ['fullname' => 'Test member', 'password' => $password, 'approved' => 1]))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'terms_login' => false, 'case_insensitive_username' => true,
        'password_brute_force_delay' => 0, 'anonymous_login' => null,
    ]);
    $prior = null;
    $had_setting = get_config_option([], 'terms_login', $prior);
    $fixtures->onCleanup(static fn () => $had_setting
        ? set_config_option(null, 'terms_login', $prior)
        : delete_config_option([], 'terms_login'));
    $admin = $fixtures->user('termsadmin' . $id, 3);
    $admin_headers = $server->signInFixtureUser($admin);
    $settings = '/pages/admin/admin_system_config.php?section=SystemConfigUserAccountsSection';
    $page = $server->request($settings, headers: $admin_headers);
    $controls = LocalTestServer::hiddenFields($page['body'], '//form[@id="SearchSystemPages"]');
    expect($page['body'])->toContain('id="terms_login"');
    $saved = $server->request($settings, $controls + [
        'ajax' => 'true', 'autosave' => 'true', 'autosave_option_name' => 'terms_login', 'autosave_option_value' => '1',
    ], $admin_headers);
    expect(json_decode($saved['body'], true, flags: JSON_THROW_ON_ERROR)['success'])->toBeTrue();
    $guest = $server->sessionHeaders('');
    $login = $server->request('/login.php', headers: $guest);
    $document = new DOMDocument();
    $document->loadHTML($login['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//*[@id="login-footer"]//a[contains(@href,"resourcespace.com")]')->length)->toBeGreaterThan(0);
    $form = LocalTestServer::hiddenFields($login['body'], '//form[@id="loginform"]');
    $signed_in = $server->request('/login.php', array_replace($form, [
        'username' => strtoupper($name), 'password' => $password,
    ]), $guest);
    expect($signed_in['status'])->toBe(200)
        ->and($signed_in['body'])->toContain('/pages/terms.php');
    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], '');
    expect($session)->not->toBeEmpty();
    $headers = $server->sessionHeaders($session);
    $home = $server->request('/pages/home.php', headers: $headers);
    expect($home['status'])->toBe(302);
    $location = parse_url($home['headers']['location']);
    expect($location['path'])->toBe('/pages/terms.php');
    $terms = $server->request($location['path'] . '?' . $location['query'], headers: $headers);
    $fields = LocalTestServer::hiddenFields($terms['body'], '//form[contains(@action, "pages/terms.php")]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $unchecked = $server->request('/pages/terms.php', $fields + ['save' => 'yes'], $headers);
    expect($unchecked['status'])->toBe(200)
        ->and($unchecked['body'])->toContain('id="iaccept"')
        ->and(ps_value('SELECT accepted_terms AS value FROM user WHERE ref = ?', ['i', $user], null))->toBe(0);
    $accepted = $server->request('/pages/terms.php', $fields + ['save' => 'yes', 'iaccept' => 'on'], $headers);
    expect($accepted['status'])->toBe(302)
        ->and(parse_url($accepted['headers']['location'], PHP_URL_PATH))->toBe('/pages/home.php')
        ->and($server->request('/pages/home.php', headers: $headers)['status'])->toBe(200);
});

it('applies the autocomplete preference to full-page and modal login forms', function () use (&$fixtures): void {
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $stored = get_config_option([], 'login_autocomplete', $previous);
    $fixtures->onCleanup(static fn () => $stored
        ? set_config_option(null, 'login_autocomplete', $previous)
        : delete_config_option([], 'login_autocomplete'));

    $headers = $server->sessionHeaders('');
    foreach (['off', 'current-password'] as $enabled => $value) {
        expect(set_config_option(null, 'login_autocomplete', (string) $enabled))->toBeTrue();
        foreach (['/login.php', '/login.php?modal=true&ajax=true'] as $url) {
            $login = $server->request($url, headers: $headers);
            $document = new DOMDocument();
            $document->loadHTML($login['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            expect($document->getElementById('password')->getAttribute('autocomplete'))->toBe($value)
                ->and($document->getElementById('username')->getAttribute('autocomplete'))->toBe($enabled ? '' : 'off');
        }
    }
});

it('rejects blank sessions and clears idle credentials without disabling anonymous login', function () use (
    &$fixtures,
): void {
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $config = [
        'baseurl' => $server->url,
        'terms_login' => false,
        'session_autologout' => true,
        'session_length' => 10,
    ];
    $server->configure($config + ['anonymous_login' => null]);
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Session readers ' . $id, 's,g,f*');
    $user = $fixtures->user('reader_' . $id, $group);
    $anonymous = $fixtures->user('guest_' . $id, $group);
    $guest = $server->sessionHeaders('');
    $empty_cookie = str_replace('Cookie: ', 'Cookie: user=; ', $guest);
    $home = '/pages/home.php';
    $denied = static function (string $path, array $headers) use ($server): void {
        $response = $server->request($path, headers: $headers);
        expect($response['status'])->toBe(302)
            ->and(parse_url($response['headers']['location'], PHP_URL_PATH))->toBe('/login.php');
    };

    ps_query("UPDATE user SET approved = 1, session = '', last_active = NOW() WHERE ref = ?", ['i', $user]);
    $denied($home, $guest);
    $denied($home . '?user=', $guest);
    $denied($home . '?user=%20', $guest);
    $denied($home, $empty_cookie);
    ps_query('UPDATE user SET session = NULL WHERE ref = ?', ['i', $user]);
    $denied($home . '?user=', $guest);

    $headers = $server->signInFixtureUser($user);
    expect($server->request($home, headers: $headers)['status'])->toBe(200);
    ps_query('UPDATE user SET approved = 0 WHERE ref = ?', ['i', $user]);
    $denied($home, $headers);
    ps_query('UPDATE user SET approved = 1, account_expires = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE ref = ?', [
        'i', $user,
    ]);
    $denied($home, $headers);
    ps_query(
        'UPDATE user SET account_expires = NULL, last_active = DATE_SUB(NOW(), INTERVAL 1 HOUR),
                         logged_in = 1, csrf_token = ? WHERE ref = ?',
        ['s', generateSecureKey(16), 'i', $user]
    );
    $denied($home, $headers);
    expect(ps_value(
        'SELECT COUNT(*) AS value FROM user WHERE ref = ? AND session IS NULL AND csrf_token IS NULL AND logged_in = 0',
        ['i', $user],
        0
    ))->toBe(1);

    ps_query("UPDATE user SET session = '', last_active = NOW() WHERE ref = ?", ['i', $user]);
    ps_query('UPDATE user SET approved = 1 WHERE ref = ?', ['i', $anonymous]);
    $server->configure($config + ['anonymous_login' => 'guest_' . $id]);
    $denied($home . '?user=', $guest);
    $denied($home, $empty_cookie);
    expect($server->request($home, headers: $guest)['status'])->toBe(200);
});
