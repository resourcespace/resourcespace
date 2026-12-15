<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('rejects unsafe names selected by the TUS server', function (): void {
    $server = new LocalTestServer();
    $server->configure(['baseurl' => $server->url]);
    $upload_session = generateSecureKey(32);
    $token = generateCSRFToken($upload_session, 'companion_upload');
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
