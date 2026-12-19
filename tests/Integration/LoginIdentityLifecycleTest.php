<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'username', 'password', 'password_hash', 'session_hash', 'usergroup', 'randomised_session_hash',
        'udata_cache', 'password_brute_force_delay', 'password_hash_info',
        'case_insensitive_username',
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
    ps_query('UPDATE user SET password_last_change = NOW() - INTERVAL 2 DAY WHERE ref = ?', ['i', $anonymous]);
    $server->configure($config + [
        'anonymous_login' => 'guest_' . $id,
        'password_expiry' => 1,
        'allow_password_change' => true,
    ]);
    expect($server->request($home, headers: $guest)['status'])->toBe(200);
});

it('shares only live logins and revokes credentials after a password change', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/login_functions.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/api_functions.php';
    $name = 'revocation_' . generateRandomTestID(10);
    $user = $fixtures->user($name);
    $password = 'Pass_' . generateRandomTestID(12) . '1a';
    expect(save_user($user, ['password' => $password, 'fullname' => 'Session test']))->toBeTrue();
    $GLOBALS['randomised_session_hash'] = false;
    $first = perform_login($name, $password);
    expect($first['valid'])->toBeTrue();
    $second = perform_login($name, $password);
    expect(hash_equals($first['session_hash'], $second['session_hash']))->toBeTrue();
    ps_query('UPDATE user SET session = NULL WHERE ref = ?', ['i', $user]);
    $third = perform_login($name, $password);
    expect($third['valid'])->toBeTrue()
        ->and(hash_equals($first['session_hash'], $third['session_hash']))->toBeFalse();
    setup_user(get_user($user));
    expect(change_password('New_' . $password))->toBeTrue()
        ->and(get_session_api_key($user) === '')->toBeTrue();
});

it('rejects idle session API keys and enforces expired local passwords on direct requests', function () use (
    &$fixtures
): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/api_functions.php';
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'enable_remote_apis' => true, 'session_autologout' => true,
        'session_length' => 10, 'password_expiry' => 1, 'allow_password_change' => true, 'terms_login' => false,
    ]);
    $name = 'idle_api_' . generateRandomTestID(10);
    $user = $fixtures->user($name, $fixtures->group('Idle ' . generateRandomTestID(8), 's,g,f*'));
    $server->signInFixtureUser($user);
    $query = http_build_query(['user' => $name, 'function' => 'get_user_collections']);
    $signed = static fn (string $mode, string $key): string =>
        '/api/index.php?' . $query . '&authmode=' . $mode . '&sign=' . hash('sha256', $key . $query);
    $url = $signed('sessionkey', get_session_api_key($user));
    expect($server->request($url)['status'])->toBe(200);
    ps_query('UPDATE user SET last_active = NOW() - INTERVAL 1 HOUR WHERE ref = ?', ['i', $user]);
    expect($server->request($url)['status'])->toBe(401)
        ->and(get_session_api_key($user) === '')->toBeTrue();
    $headers = $server->signInFixtureUser($user);
    ps_query('UPDATE user SET password_last_change = NOW() - INTERVAL 2 DAY WHERE ref = ?', ['i', $user]);
    $direct = $server->request('/pages/download.php?ref=1&modal=true', headers: $headers);
    expect($direct['status'])->toBe(302)
        ->and($direct['headers']['location'])->toContain('/user_change_password.php')
        ->and($server->request($signed('userkey', get_api_key($name)))['status'])->toBe(401)
        ->and($server->request('/pages/user/user_change_password.php', headers: $headers)['status'])->toBe(200);
});

it('enforces username case policy before and after a rename', function () use (&$fixtures): void {
    include_once RESOURCESPACE_BASE_PATH . '/include/login_functions.php';
    $name = 'case_' . generateRandomTestID(10);
    $renamed = $name . '_renamed';
    $email = $name . '@example.invalid';
    $password = 'CasePassword1!';
    $user = $fixtures->user($name);
    expect(save_user($user, [
        'fullname' => 'Case test', 'email' => $email, 'password' => $password, 'approved' => 1,
    ]))->toBeTrue();
    $GLOBALS['password_brute_force_delay'] = 0;
    $GLOBALS['case_insensitive_username'] = false;
    expect(perform_login($name, $password)['valid'])->toBeTrue()
        ->and(perform_login(strtoupper($name), $password)['valid'])->toBeFalse()
        ->and(perform_login($email, $password)['valid'])->toBeTrue();

    $GLOBALS['case_insensitive_username'] = true;
    expect(perform_login(strtoupper($name), $password)['valid'])->toBeTrue();
    expect(save_user($user, ['username' => $renamed]))->toBeTrue();

    $GLOBALS['case_insensitive_username'] = false;
    expect(perform_login(strtoupper($renamed), $password)['valid'])->toBeFalse()
        ->and(perform_login($renamed, $password)['valid'])->toBeTrue()
        ->and(perform_login($email, $password)['valid'])->toBeTrue();
    $GLOBALS['case_insensitive_username'] = true;
    expect(perform_login(strtoupper($renamed), $password)['valid'])->toBeTrue();
});

it('keeps the password through repeated renames until login or replacement', function () use (&$fixtures): void {
    $name = 'rename_' . generateRandomTestID(8);
    $user = $fixtures->user($name);
    $email = $name . '@example.invalid';
    $password = 'RenamePassword1!';
    expect(save_user($user, [
        'fullname' => 'Rename test', 'email' => $email, 'password' => $password, 'approved' => 1,
    ]))->toBeTrue()
        ->and(save_user($user, ['username' => $name . 'a']))->toBeTrue()
        ->and(save_user($user, ['username' => $name . 'b']))->toBeTrue()
        ->and(perform_login($name . 'b', $password)['valid'])->toBeTrue()
        ->and(rs_password_verify($password, get_user($user)['password'], ['username' => $name . 'b']))->toBeTrue()
        ->and(save_user($user, ['username' => $name . 'c']))->toBeTrue()
        ->and(perform_login($email, $password)['valid'])->toBeTrue()
        ->and(save_user($user, ['username' => $name . 'd', 'password' => 'NewPassword2!']))->toBeTrue()
        ->and(perform_login($name . 'd', 'NewPassword2!')['valid'])->toBeTrue();
});
