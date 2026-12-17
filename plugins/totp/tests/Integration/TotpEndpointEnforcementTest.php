<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/api_functions.php';
require_once dirname(__DIR__, 2) . '/include/totp_functions.php';

$fixtures = null;
$server = null;
beforeEach(function () use (&$fixtures, &$server): void {
    global $totp_date_binding, $totp_saml;

    $fixtures = new IntegrationFixtures(['totp_date_binding', 'totp_saml']);
    $fixtures->plugin('totp');
    include dirname(__DIR__, 2) . '/config/config.php';
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url,
        'enable_remote_apis' => true,
        'session_autologout' => false,
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('holds downloads and API access until the second factor is complete', function () use (&$fixtures, &$server): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('TOTP reader ' . $id, 's,g,f*');
    $name = 'totp_reader_' . $id;
    $user = $fixtures->user($name, $group);
    $password = 'SecondFactor_' . $id;
    expect(save_user($user, [
        'approved' => 1, 'fullname' => 'TOTP reader ' . $id, 'password' => $password,
    ]))->toBeTrue();
    ps_query('UPDATE user SET totp = 1 WHERE ref = ?', ['i', $user]);
    $headers = $server->signInFixtureUser($user);

    $resource = $fixtures->resource(1, 0, file_extension: 'txt');
    $marker = 'TOTP protected ' . $id;
    expect(file_put_contents(get_resource_path($resource, true, '', true, 'txt'), $marker))
        ->toBe(strlen($marker));
    $download = '/pages/download.php?ref=' . $resource . '&ext=txt';
    $denied = $server->request($download, headers: $headers);
    expect($denied['status'])->toBe(302)
        ->and($denied['headers']['location'])->toContain('/plugins/totp/pages/totp.php')
        ->and($denied['body'])->not->toContain($marker);
    $change_password = '/pages/user/user_change_password.php';
    $change_denied = $server->request($change_password, headers: $headers);
    expect($change_denied['status'])->toBe(302)
        ->and($change_denied['headers']['location'])->toContain('/plugins/totp/pages/totp.php');

    $query = http_build_query(['user' => $name, 'function' => 'get_user_collections']);
    $signed = '/api/index.php?' . $query . '&sign=' . hash('sha256', get_api_key($name) . $query);
    $native = '/api/index.php?function=get_user_message&ref=0&authmode=native';
    expect($server->request($signed, headers: $headers)['status'])->toBe(401)
        ->and($server->request($native, headers: $headers)['status'])->toBe(401);

    $factor_cookie = '; totp=' . TOTP_cookie($user);
    $verified_headers = array_map(
        static fn (string $header): string => str_starts_with($header, 'Cookie:')
            ? $header . $factor_cookie : $header,
        $headers
    );
    $verified_download = $server->request($download, headers: $verified_headers);
    expect($verified_download['status'])->toBe(200)
        ->and($verified_download['body'])->toBe($marker)
        ->and($server->request($change_password, headers: $verified_headers)['status'])->toBe(200)
        ->and($server->request($signed, headers: $verified_headers)['status'])->toBe(200)
        ->and($server->request($native, headers: $verified_headers)['status'])->toBe(200);

    $login = '/api/index.php?' . http_build_query([
        'function' => 'login', 'username' => $name, 'password' => $password,
    ]);
    $provisional = $server->request($login, headers: $server->sessionHeaders(''));
    expect($provisional['body'])->not->toContain(get_session_api_key($user));
    $verified_login_headers = array_map(
        static fn (string $header): string => str_starts_with($header, 'Cookie:')
            ? $header . $factor_cookie : $header,
        $server->sessionHeaders('')
    );
    expect($server->request($login, headers: $verified_login_headers)['body'])
        ->toContain(get_session_api_key($user));

    ps_query(
        'UPDATE user SET password_last_change = DATE_SUB(NOW(), INTERVAL 3 DAY) WHERE ref = ?',
        ['i', $user]
    );
    $server->configure([
        'baseurl' => $server->url,
        'enable_remote_apis' => true,
        'session_autologout' => false,
        'password_expiry' => 1,
        'allow_password_change' => true,
    ]);
    $expired_headers = $server->signInFixtureUser($user);
    expect($server->request($change_password, headers: $expired_headers)['status'])->toBe(200);
});

it('rotates the authenticator on reset and invalidates factor cookies after logout', function () use (
    &$fixtures,
    &$server
): void {
    require_once dirname(__DIR__, 2) . '/hooks/all.php';
    $user = $fixtures->user('factor_' . generateRandomTestID(10));
    $server->signInFixtureUser($user);
    $secret = TOTP_get_secret($user);
    $cookie = TOTP_cookie($user);
    ps_query('UPDATE user SET session = NULL WHERE ref = ?', ['i', $user]);
    expect(hash_equals($cookie, TOTP_cookie($user)))->toBeFalse();
    $previous = $_POST;
    try {
        $_POST['totp_reset'] = 'yes';
        $update = HookTotpTeam_user_editAdditionaluserfieldssave();
        ps_query(
            'UPDATE user SET login_tries = 0' . $update->sql . ' WHERE ref = ?',
            [...$update->parameters, 'i', $user]
        );
    } finally {
        $_POST = $previous;
    }
    $new_secret = TOTP_get_secret($user);
    expect(hash_equals($secret, $new_secret))->toBeFalse()
        ->and(TOTP_validate((new GoogleAuthenticator())->getCode($new_secret), $user))->toBeTrue();
});
