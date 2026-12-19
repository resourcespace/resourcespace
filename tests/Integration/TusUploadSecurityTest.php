<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['purge_temp_folder_age', 'tempdir', 'disksize']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('rejects unsafe names selected by the TUS server', function () use (&$fixtures): void {
    expect(parse_tus_upload_auth_header('cs:session-ct:part-one-two'))->toBe([
        'session' => 'session', 'token' => 'part-one-two',
    ])->and(parse_tus_upload_auth_header('cs:session-ct:'))->toBeFalse();
    $server = new LocalTestServer();
    $server->configure([
        'baseurl' => $server->url,
        'disksize' => (get_total_disk_usage() + 1_000_000) / 1e9,
    ]);
    $upload_session = generateSecureKey(32);
    $group = $fixtures->group('TUS uploader ' . generateRandomTestID(12), 's,g,c,f*');
    $user = $fixtures->user('tus_uploader_' . generateRandomTestID(12), $group);
    $renewal = $server->request(
        '/pages/upload_batch.php?renew_tus_token=1&upload_session=' . $upload_session,
        headers: $server->signInFixtureUser($user)
    );
    $token = json_decode($renewal['body'], true, flags: JSON_THROW_ON_ERROR)['token'];
    $headers = [
        ...$server->sessionHeaders(''),
        'Tus-Resumable: 1.0.0',
        'Uppy-Auth-Token: cs:' . $upload_session . '-ct:' . $token,
        'Upload-Length: 8',
    ];

    try {
        foreach (['payload.php', 'payload.PHP8', '..', 'photo.php.jpg'] as $name) {
            $metadata = 'filename ' . base64_encode('photo.jpg') . ',name ' . base64_encode($name);
            $response = $server->request('/pages/upload_batch.php', [], [
                ...$headers,
                'Upload-Metadata: ' . $metadata,
            ]);
            expect($response['status'])->toBe(400);
        }

        $unsafe_original = $server->request('/pages/upload_batch.php', [], [
            ...$headers,
            'Upload-Metadata: filename ' . base64_encode('payload.php') . ',name ' . base64_encode('photo.jpg'),
        ]);
        expect($unsafe_original['status'])->toBe(400);

        $wrong_purpose = $server->request('/pages/upload_batch.php', [], [
            ...$server->sessionHeaders(''),
            'Tus-Resumable: 1.0.0',
            'Uppy-Auth-Token: cs:' . $upload_session . '-ct:' . generateCSRFToken($upload_session, 'mainform'),
            'Upload-Length: 8',
            'Upload-Metadata: filename ' . base64_encode('photo.jpg'),
        ]);
        expect($wrong_purpose['status'])->not->toBe(201);

        $allowed = $server->request('/pages/upload_batch.php', [], [
            ...$headers,
            'Upload-Metadata: filename ' . base64_encode('photo.jpg') . ',name ' . base64_encode('photo.jpg'),
        ]);
        expect($allowed['status'])->toBe(201)
            ->and(is_valid_tus_upload_filename('café.v2.jpg'))->toBeTrue()
            ->and(is_valid_tus_upload_filename('photo.php.jpg'))->toBeFalse();
        $staging_root = get_tus_temp_dir();
        expect($staging_root)->toBeString()
            ->not->toStartWith(RESOURCESPACE_BASE_PATH);
        $staging_dir = $staging_root . '/tus/upload_' . hash('sha256', $upload_session . $GLOBALS['scramble_key']);
        expect($staging_dir)->toBeDirectory()
            ->and(mkdir($staging_dir . '/photo.jpg'))->toBeTrue();

        $location = $allowed['headers']['location'] ?? '';
        expect($location)->toStartWith($server->url);
        $curl = curl_init($location);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'PATCH',
            CURLOPT_POSTFIELDS => '12345678',
            CURLOPT_HTTPHEADER => [
                ...$server->sessionHeaders(''),
                'Tus-Resumable: 1.0.0',
                'Uppy-Auth-Token: cs:' . $upload_session . '-ct:' . $token,
                'Upload-Offset: 0',
                'Content-Type: application/offset+octet-stream',
            ],
        ]);
        $body = curl_exec($curl);
        expect(curl_getinfo($curl, CURLINFO_RESPONSE_CODE))->toBe(422)
            ->and($body)->toBe('Upload failed.');
        expect(rmdir($staging_dir . '/photo.jpg'))->toBeTrue()
            ->and(rmdir($staging_dir))->toBeTrue();
    } finally {
        if (isset($staging_dir)) {
            if (is_file($staging_dir . '/photo.jpg')) {
                unlink($staging_dir . '/photo.jpg');
            }
            if (is_dir($staging_dir . '/photo.jpg')) {
                rmdir($staging_dir . '/photo.jpg');
            }
            if (is_dir($staging_dir)) {
                rmdir($staging_dir);
            }
        }
        $server->close();
    }
});

it('renews an upload token for an active uploader and rejects the expired token', function () use (&$fixtures): void {
    $group = $fixtures->group('TUS renewal uploader ' . generateRandomTestID(12), 's,g,c,f*');
    $user = $fixtures->user('tus_renewal_' . generateRandomTestID(12), $group);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url,
        'session_autologout' => false,
        'disksize' => (get_total_disk_usage() + 1_000_000) / 1e9,
    ]);
    $headers = $server->signInFixtureUser($user);
    $upload_session = generateSecureKey(64);
    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], '');
    $expired = rsEncrypt(json_encode([
        'user' => (int) $user, 'login' => hash('sha256', $session),
        'nonce' => generateSecureKey(128), 'session' => $upload_session,
        'timestamp' => time() - 7 * 3600, 'form_id' => 'companion_upload',
    ]), $upload_session);
    $tus_headers = [
        ...$server->sessionHeaders(''),
        'Tus-Resumable: 1.0.0',
        'Upload-Length: 8',
        'Upload-Metadata: filename ' . base64_encode('renewed.jpg'),
    ];
    expect($server->request('/pages/upload_batch.php', [], $tus_headers)['status'])->toBe(401);
    $expired_request = $server->request('/pages/upload_batch.php', [], [
        ...$tus_headers,
        'Uppy-Auth-Token: cs:' . $upload_session . '-ct:' . $expired,
    ]);
    expect($expired_request['status'])->toBe(401);

    $renew_path = '/pages/upload_batch.php?renew_tus_token=1&upload_session=' . $upload_session;
    $unauthorised = $server->request($renew_path, headers: $server->sessionHeaders(''));
    expect($unauthorised['status'])->not->toBe(200);
    $renewal = $server->request($renew_path, headers: $headers);
    expect($renewal['status'])->toBe(200)
        ->and($renewal['headers']['content-type'])->toContain('application/json')
        ->and($renewal['cookies'])->not->toHaveKey('upload_session');
    $token = json_decode($renewal['body'], true, flags: JSON_THROW_ON_ERROR)['token'];
    expect(is_valid_tus_upload_token($token, $upload_session))->toBeTrue();
    $allowed = $server->request('/pages/upload_batch.php', [], [
        ...$tus_headers,
        'Uppy-Auth-Token: cs:' . $upload_session . '-ct:' . $token,
    ]);
    expect($allowed['status'])->toBe(201);
    expect($allowed['cookies'])->not->toHaveKey('upload_session');
    $upload_url = $allowed['headers']['location'];
    $head = static function (string $auth_token) use ($upload_url, $upload_session, $server): int {
        $curl = curl_init($upload_url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOBODY => true,
            CURLOPT_HTTPHEADER => [
                ...$server->sessionHeaders(''),
                'Tus-Resumable: 1.0.0',
                'Uppy-Auth-Token: cs:' . $upload_session . '-ct:' . $auth_token,
            ],
        ]);
        curl_exec($curl);
        return (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    };
    expect($head($expired))->toBe(200);
    $patch = curl_init($upload_url);
    curl_setopt_array($patch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'PATCH',
        CURLOPT_POSTFIELDS => '1234',
        CURLOPT_HTTPHEADER => [
            ...$server->sessionHeaders(''),
            'Tus-Resumable: 1.0.0',
            'Uppy-Auth-Token: cs:' . $upload_session . '-ct:' . $expired,
            'Upload-Offset: 0',
            'Content-Type: application/offset+octet-stream',
        ],
    ]);
    curl_exec($patch);
    expect(curl_getinfo($patch, CURLINFO_RESPONSE_CODE))->toBe(204);
    $overridden_patch = curl_init($upload_url);
    curl_setopt_array($overridden_patch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => '56',
        CURLOPT_HTTPHEADER => [
            ...$server->sessionHeaders(''),
            'Tus-Resumable: 1.0.0',
            'Uppy-Auth-Token: cs:' . $upload_session . '-ct:' . $expired,
            'X-HTTP-Method-Override: PATCH',
            'Upload-Offset: 4',
            'Content-Type: application/offset+octet-stream',
        ],
    ]);
    curl_exec($overridden_patch);
    expect(curl_getinfo($overridden_patch, CURLINFO_RESPONSE_CODE))->toBe(204);
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => true, 'session_length' => 10,
    ]);
    ps_query('UPDATE user SET last_active = NOW() - INTERVAL 1 HOUR WHERE ref = ?', ['i', $user]);
    expect($head($token))->toBe(401);
    $too_old = rsEncrypt(json_encode([
        'nonce' => generateSecureKey(128), 'session' => $upload_session,
        'timestamp' => time() - 25 * 3600, 'form_id' => 'companion_upload',
    ]), $upload_session);
    expect($head($too_old))->toBe(401);
    ps_query('UPDATE user SET approved = 2 WHERE ref = ?', ['i', $user]);
    expect($head($token))->toBe(401)->and($head($expired))->toBe(401);
    $server->signInFixtureUser($user);
    expect($head($token))->toBe(401);
    $staging_root = get_tus_temp_dir() . '/tus';
    $staging_dir = $staging_root . '/upload_' . hash('sha256', $upload_session . $GLOBALS['scramble_key']);
    $fixtures->onCleanup(static fn () => rcRmdir($staging_dir, [], $staging_root));
});

it('deletes only old application-owned TUS staging directories', function () use (&$fixtures): void {
    $staging = get_tus_temp_dir();
    expect($staging)->toBeString();
    $root = $staging . '/tus';
    expect(is_dir($root) || mkdir($root, 0700, true))->toBeTrue();
    $old = $root . '/upload_' . hash('sha256', generateSecureKey(24));
    $recent = $root . '/upload_' . hash('sha256', generateSecureKey(24));
    expect(mkdir($old, 0700))->toBeTrue()
        ->and(mkdir($recent, 0700))->toBeTrue();
    $fixtures->onCleanup(static function () use ($old, $recent, $root): void {
        if (is_dir($old)) {
            rcRmdir($old, [], $root);
        }
        if (is_dir($recent)) {
            rcRmdir($recent, [], $root);
        }
    });
    expect(file_put_contents($old . '/part.bin', 'old'))->toBe(3)
        ->and(file_put_contents($recent . '/part.bin', 'new'))->toBe(3);
    if (!$GLOBALS['config_windows'] && function_exists('symlink')) {
        $outside = tempnam(sys_get_temp_dir(), 'rs-tus-cleanup-');
        expect($outside)->toBeString()
            ->and(file_put_contents($outside, 'retain'))->toBe(6)
            ->and(symlink($outside, $old . '/outside-link'))->toBeTrue();
        $fixtures->onCleanup(static fn () => unlink($outside));
    }
    expect(touch($old, time() - 3 * 86400))->toBeTrue();
    $GLOBALS['purge_temp_folder_age'] = 1;
    delete_temp_files();
    expect($old)->not->toBeDirectory()
        ->and($recent)->toBeDirectory()
        ->and($recent . '/part.bin')->toBeFile();
    if (isset($outside)) {
        expect(file_get_contents($outside))->toBe('retain');
    }
});

it('cleans TUS staging when the configured temporary directory is external', function () use (&$fixtures): void {
    $external = sys_get_temp_dir() . '/rs-tus-external-' . generateRandomTestID(16);
    expect(mkdir($external, 0700))->toBeTrue();
    $fixtures->onCleanup(static fn () => rcRmdir($external, [], sys_get_temp_dir()));
    $GLOBALS['tempdir'] = $external;
    expect(get_tus_temp_dir())->toBe(realpath($external));

    $root = $external . '/tus';
    $old = $root . '/upload_' . hash('sha256', generateSecureKey(24));
    $recent = $root . '/upload_' . hash('sha256', generateSecureKey(24));
    expect(mkdir($old, 0700, true))->toBeTrue()
        ->and(mkdir($recent, 0700))->toBeTrue()
        ->and(file_put_contents($old . '/part.bin', 'old'))->toBe(3)
        ->and(file_put_contents($recent . '/part.bin', 'new'))->toBe(3)
        ->and(touch($old, time() - 3 * 86400))->toBeTrue();
    $GLOBALS['purge_temp_folder_age'] = 1;
    delete_temp_files();
    expect($old)->not->toBeDirectory()
        ->and($recent . '/part.bin')->toBeFile();
});

it('counts staged bytes against disk quota and rechecks upload share revocation', function () use (&$fixtures): void {
    $owner = $fixtures->user('tus_owner_' . generateRandomTestID(10), 3);
    $collection = $fixtures->collection($owner, 'TUS quota test');
    $keys = create_upload_link($collection, [
        'user' => $owner, 'usergroup' => 3, 'expires' => date('Y-m-d', strtotime('+3 days')),
    ]);
    $session = generateSecureKey(64);
    $token = generate_tus_upload_token($session, $collection, $keys[0]);
    expect(is_valid_tus_upload_token($token, $session, claims: $claims))->toBeTrue();
    expect(authorise_tus_upload($claims))->toBeTrue();
    ps_query('UPDATE user SET approved = 2 WHERE ref = ?', ['i', $owner]);
    expect(authorise_tus_upload($claims))->toBeFalse();
    ps_query('UPDATE user SET approved = 1 WHERE ref = ?', ['i', $owner]);
    ps_query('DELETE FROM external_access_keys WHERE collection = ? AND upload = 1', ['i', $collection]);
    expect(authorise_tus_upload($claims))->toBeFalse();

    $root = get_temp_dir(false, 'quota_' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($root));
    $directory = $root . '/upload_' . hash('sha256', $session);
    expect(mkdir($directory, 0700))->toBeTrue();
    $GLOBALS['disksize'] = (get_total_disk_usage() + 1024) / 1e9;
    expect(tus_staging_space_available($root, 800))->toBeTrue();
    expect(file_put_contents($directory . '/image.jpg', str_repeat('a', 512)))->toBe(512);
    expect(tus_staging_space_available($root, 800))->toBeFalse()
        ->and(tus_staging_space_available($root, 400))->toBeTrue();
    $first = tus_quota_reserve($root, 400);
    expect($first)->toBeString()
        ->and(tus_quota_reserve($root, 200))->toBeFalse();
    expect(file_put_contents($directory . '/second.jpg', str_repeat('b', 400)))->toBe(400);
    tus_quota_complete($root, $first, 400, false);
    expect(tus_quota_reserve($root, 200))->toBeFalse();
    expect(unlink($directory . '/image.jpg'))->toBeTrue()
        ->and(unlink($directory . '/second.jpg'))->toBeTrue();
    tus_quota_reconcile($root);
    $after_cleanup = tus_quota_reserve($root, 1000);
    expect($after_cleanup)->toBeString();
    tus_quota_complete($root, $after_cleanup, 0, false);
});
