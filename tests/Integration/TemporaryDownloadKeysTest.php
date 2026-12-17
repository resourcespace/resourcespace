<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['usersession']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('accepts unexpired download keys from current and earlier releases', function (string $format) use (&$fixtures): void {
    $ref = $fixtures->resource(1, 0);
    $user = (int) $GLOBALS['userref'];
    if ($format === 'current') {
        $key = generate_temp_download_key($user, $ref, '');
    } else {
        $mac = hash_hmac('sha256', 'user_pass_mac', get_user($user)['password']);
        $secret = hash_hmac('sha512', 'dld_key', $GLOBALS['api_scramble_key'] . $GLOBALS['scramble_key']);
        $payload = implode(':', [generateSecureKey(128), $user, $ref, '', time(), $mac]);
        $encrypted = rsEncrypt($payload, $secret);
        $key = $format === 'raw' ? $encrypted : base64_encode($encrypted);
    }

    expect(validate_temp_download_key($ref, $key, '', 3600, false))->toBeTrue();
})->with(['before 10.3' => 'raw', '10.3 and 10.4' => 'base64', 'current' => 'current']);

it('rejects temporary keys for another resource, size, or expired or deleted account', function () use (&$fixtures): void {
    $user = $fixtures->user('downloadkey' . generateRandomTestID(12));
    $ref = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    $key = generate_temp_download_key($user, $ref, 'pre');

    expect(validate_temp_download_key($ref, $key, 'pre', 3600, false))->toBeTrue()
        ->and(validate_temp_download_key($other, $key, 'pre', 3600, false))->toBeFalse()
        ->and(validate_temp_download_key($ref, $key, 'thm', 3600, false))->toBeFalse()
        ->and(validate_temp_download_key($ref, 'tampered', 'pre', 3600, false))->toBeFalse();

    $secret = hash_hmac('sha256', 'dld_key', $GLOBALS['scramble_key']);
    $expired = base64_encode(rsEncrypt("{$user}:{$ref}:pre:" . (time() - 7200), $secret, 32));
    expect(validate_temp_download_key($ref, $expired, 'pre', 3600, false))->toBeFalse();

    ps_query('UPDATE user SET approved = 2 WHERE ref = ?', ['i', $user]);
    expect(validate_temp_download_key($ref, $key, 'pre', 3600, false))->toBeFalse();
    ps_query('UPDATE user SET approved = 1, account_expires = NOW() - INTERVAL 1 DAY WHERE ref = ?', ['i', $user]);
    expect(validate_temp_download_key($ref, $key, 'pre', 3600, false))->toBeFalse();

    $_POST = ['deleteme' => 'yes'];
    expect(save_user($user))->toBeTrue();
    unset($GLOBALS['udata_cache'][$user]);
    expect(validate_temp_download_key($ref, $key, 'pre', 3600, false))->toBeFalse();
});

it('binds download links to the original resource and current session', function () use (&$fixtures): void {
    $ref = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    $GLOBALS['usersession'] = 'pest-session-one';
    $key = download_link_generate_key((int) $GLOBALS['userref'], $ref);
    expect(download_link_check_key($key, $ref))->toBeTrue()
        ->and(download_link_check_key($key, $other))->toBeFalse();

    $GLOBALS['usersession'] = 'pest-session-two';
    expect(download_link_check_key($key, $ref))->toBeFalse();
});

it('does not let an original media key select an alternative file', function () use (&$fixtures): void {
    $resource = $fixtures->resource(3, 0, file_extension: 'mp4');
    $original = get_resource_path($resource, true, '', true, 'mp4');
    expect(file_put_contents($original, 'public media fixture'))->toBeGreaterThan(0);
    $alternative = add_alternative_file($resource, 'Separate alternative', '', 'separate.txt', 'txt');
    $alternative_path = get_resource_path($resource, true, '', true, 'txt', alternative: $alternative);
    expect(file_put_contents($alternative_path, 'private alternative fixture'))->toBeGreaterThan(0);
    $reader = $fixtures->user(
        'media_reader_' . generateRandomTestID(10),
        $fixtures->group('Media reader ' . generateRandomTestID(10), 's,g,f*')
    );
    setup_user(get_user($reader));
    $key = generate_temp_download_key($reader, $resource, '');
    expect($key)->not->toBe('');

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $download = '/pages/download.php?' . http_build_query([
        'ref' => $resource,
        'size' => '',
        'ext' => 'mp4',
        'access_key' => $key,
    ]);
    $media = $server->request($download);
    foreach (['userfile', 'tempfile'] as $mode) {
        expect($server->request($download . '&' . $mode . '=1_fixture.txt')['status'])->toBe(403);
    }
    $modified = $server->request($download . '&alternative=' . $alternative . '&ext=txt');
    $alternative_key = generate_temp_download_key($reader, $resource, '', $alternative);
    $previous_hide_real_filepath = $GLOBALS['hide_real_filepath'];
    $GLOBALS['hide_real_filepath'] = true;
    try {
        $api_url = api_get_resource_path((string) $resource, null, '', false, 'txt', 1, false, $alternative);
    } finally {
        $GLOBALS['hide_real_filepath'] = $previous_hide_real_filepath;
    }
    parse_str((string) parse_url($api_url, PHP_URL_QUERY), $api_query);
    $permitted = $server->request('/pages/download.php?' . http_build_query([
        'ref' => $resource,
        'size' => '',
        'ext' => 'txt',
        'alternative' => $alternative,
        'access_key' => $alternative_key,
    ]));
    $legacy = base64_encode(rsEncrypt(
        "{$reader}:{$resource}::" . time(),
        hash_hmac('sha256', 'dld_key', $GLOBALS['scramble_key']),
        32
    ));
    expect($media['status'])->toBe(200)
        ->and($media['body'])->toBe('public media fixture')
        ->and($modified['body'])->not->toContain('private alternative fixture')
        ->and($permitted['status'])->toBe(200)
        ->and($permitted['body'])->toBe('private alternative fixture')
        ->and($api_query['access_key'] ?? '')->not->toBe('')
        ->and(validate_temp_download_key($resource, $api_query['access_key'], '', 3600, false, $alternative))
        ->toBeTrue()
        ->and(validate_temp_download_key($resource, $legacy, '', 3600, false, $alternative))->toBeFalse();
});
