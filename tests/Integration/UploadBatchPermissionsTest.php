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

it('does not add an alternative file to a resource the uploader cannot edit', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $group = $fixtures->group('Alternative uploader ' . generateRandomTestID(12), 's,g,c,f*');
    $user = $fixtures->user('alternative_uploader_' . generateRandomTestID(12), $group);
    $session = generateSecureKey(32);
    ps_query(
        'UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?',
        ['s', $session, 'i', $user]
    );
    setup_user(get_user($user));
    expect(get_edit_access($resource))->toBeFalse();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $upload_session = generateSecureKey(64);
    $directory = get_tus_temp_dir() . '/tus/upload_'
        . hash('sha256', $upload_session . $GLOBALS['scramble_key']);
    expect(mkdir($directory, 0700, true))->toBeTrue();
    $fixtures->onCleanup(static fn () => rcRmdir($directory, [], get_tus_temp_dir() . '/tus'));
    $filename = 'alternative.jpg';
    $staged = $directory . '/' . get_tus_upload_filename($filename, '', 2);
    expect(copy(testFixture('Images/image_1.jpg'), $staged))->toBeTrue();

    $response = $server->request('/pages/upload_batch.php', [
        'ajax' => 'true', 'processupload' => 'true', 'upload_session' => $upload_session,
        'file_name' => $filename, 'key' => 2, 'file_size' => filesize_unlimited($staged),
        'alternative' => $resource,
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'upload_batch'),
    ], $server->sessionHeaders($session));
    expect($response['status'])->toBe(200);
    $result = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($result['status'])->toBeFalse()
        ->and(get_alternative_files($resource))->toBe([]);

    $editor = $fixtures->user('alternative_editor_' . generateRandomTestID(12), 3);
    $editor_session = generateSecureKey(32);
    ps_query(
        'UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?',
        ['s', $editor_session, 'i', $editor]
    );
    $editor_upload_session = generateSecureKey(64);
    $editor_directory = get_tus_temp_dir() . '/tus/upload_'
        . hash('sha256', $editor_upload_session . $GLOBALS['scramble_key']);
    expect(mkdir($editor_directory, 0700, true))->toBeTrue();
    $fixtures->onCleanup(static fn () => rcRmdir($editor_directory, [], get_tus_temp_dir() . '/tus'));
    $editor_staged = $editor_directory . '/' . get_tus_upload_filename($filename, '', 2);
    expect(copy(testFixture('Images/image_1.jpg'), $editor_staged))->toBeTrue();
    $editor_response = $server->request('/pages/upload_batch.php', [
        'ajax' => 'true', 'processupload' => 'true', 'upload_session' => $editor_upload_session,
        'file_name' => $filename, 'key' => 2, 'file_size' => filesize_unlimited($editor_staged),
        'alternative' => $resource,
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($editor_session, 'upload_batch'),
    ], $server->sessionHeaders($editor_session));
    $editor_result = json_decode($editor_response['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($editor_result['status'])->toBeTrue()
        ->and(get_alternative_files($resource))->toHaveCount(1);

    $alternative_ref = (int) $editor_result['alternative'];
    $alternative_path = get_resource_path($resource, true, '', false, 'jpg', alternative: $alternative_ref);
    $original_hash = hash_file('sha256', $alternative_path);
    $replace_session = generateSecureKey(64);
    $replace_directory = get_tus_temp_dir() . '/tus/upload_'
        . hash('sha256', $replace_session . $GLOBALS['scramble_key']);
    expect(mkdir($replace_directory, 0700, true))->toBeTrue();
    $fixtures->onCleanup(static fn () => rcRmdir($replace_directory, [], get_tus_temp_dir() . '/tus'));
    $replacement = $replace_directory . '/' . get_tus_upload_filename($filename, '', 2);
    $image = imagecreatetruecolor(8, 8);
    imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 250));
    expect(imagejpeg($image, $replacement))->toBeTrue();
    unset($image);
    $replace_response = $server->request('/pages/upload_batch.php', [
        'ajax' => 'true', 'processupload' => 'true', 'upload_session' => $replace_session,
        'file_name' => $filename, 'key' => 2, 'file_size' => filesize_unlimited($replacement),
        'replace_alternatives' => '1',
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'upload_batch'),
    ], $server->sessionHeaders($session));
    $replace_result = json_decode($replace_response['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($replace_result['status'])->toBeFalse()
        ->and(hash_file('sha256', $alternative_path))->toBe($original_hash);
});

it('does not replace uneditable resources with a duplicate filename', function () use (&$fixtures): void {
    $field = $fixtures->field('Batch filename ' . generateRandomTestID(12), 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
    $resources = [$fixtures->resource(1, 0, file_extension: 'txt'),
        $fixtures->resource(1, 0, file_extension: 'txt')];
    $filename = 'batch-target.txt';
    $original_paths = [];
    foreach ($resources as $ref) {
        $errors = [];
        expect(update_field($ref, $field, $filename, $errors))->toBeTrue();
        $path = get_resource_path($ref, true, '', true, 'txt');
        expect(file_put_contents($path, 'Original batch contents'))->toBe(23);
        $original_paths[] = $path;
    }
    $group = $fixtures->group('Batch replacement uploader ' . generateRandomTestID(12), 's,g,c,f*');
    $user = $fixtures->user('batch_replacement_uploader_' . generateRandomTestID(12), $group);
    $session = generateSecureKey(32);
    ps_query(
        'UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?',
        ['s', $session, 'i', $user]
    );
    setup_user(get_user($user));
    foreach ($resources as $ref) {
        expect(get_edit_access($ref))->toBeFalse();
    }

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'replace_batch_existing' => true,
    ]);
    $upload_session = generateSecureKey(64);
    $directory = get_tus_temp_dir() . '/tus/upload_'
        . hash('sha256', $upload_session . $GLOBALS['scramble_key']);
    expect(mkdir($directory, 0700, true))->toBeTrue();
    $fixtures->onCleanup(static fn () => rcRmdir($directory, [], get_tus_temp_dir() . '/tus'));
    $staged = $directory . '/' . get_tus_upload_filename($filename, '', 2);
    $replacement_bytes = 'Replacement batch contents';
    expect(file_put_contents($staged, $replacement_bytes))->toBe(strlen($replacement_bytes));

    $response = $server->request('/pages/upload_batch.php', [
        'ajax' => 'true', 'processupload' => 'true', 'upload_session' => $upload_session,
        'file_name' => $filename, 'key' => 2, 'file_size' => filesize_unlimited($staged),
        'replace' => '1', 'filename_field' => $field,
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'upload_batch'),
    ], $server->sessionHeaders($session));
    expect($response['status'])->toBe(200);
    $result = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($result['status'])->toBeFalse();
    foreach ($original_paths as $path) {
        expect(hash_file('sha256', $path))->toBe(hash('sha256', 'Original batch contents'));
    }

    $editor = $fixtures->user('batch_replacement_editor_' . generateRandomTestID(12), 3);
    $editor_session = generateSecureKey(32);
    ps_query(
        'UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?',
        ['s', $editor_session, 'i', $editor]
    );
    $editor_upload_session = generateSecureKey(64);
    $editor_directory = get_tus_temp_dir() . '/tus/upload_'
        . hash('sha256', $editor_upload_session . $GLOBALS['scramble_key']);
    expect(mkdir($editor_directory, 0700, true))->toBeTrue();
    $fixtures->onCleanup(static fn () => rcRmdir($editor_directory, [], get_tus_temp_dir() . '/tus'));
    $editor_staged = $editor_directory . '/' . get_tus_upload_filename($filename, '', 2);
    expect(file_put_contents($editor_staged, $replacement_bytes))->toBe(strlen($replacement_bytes));
    $editor_response = $server->request('/pages/upload_batch.php', [
        'ajax' => 'true', 'processupload' => 'true', 'upload_session' => $editor_upload_session,
        'file_name' => $filename, 'key' => 2, 'file_size' => filesize_unlimited($editor_staged),
        'replace' => '1', 'filename_field' => $field,
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($editor_session, 'upload_batch'),
    ], $server->sessionHeaders($editor_session));
    $editor_result = json_decode($editor_response['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($editor_result['status'])->toBeTrue();
    foreach ($original_paths as $path) {
        expect(hash_file('sha256', $path))->toBe(hash('sha256', $replacement_bytes));
    }
});

it('does not let an external upload link alter a resource outside its collection', function () use (&$fixtures): void {
    $owner = $fixtures->user('external_upload_owner_' . generateRandomTestID(12), 3);
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $collection = $fixtures->collection($owner, 'External upload destination ' . generateRandomTestID(12));
    $keys = create_upload_link($collection, [
        'usergroup' => 3, 'user' => $owner, 'expires' => date('Y-m-d', strtotime('+3 days')),
    ]);
    expect($keys)->toBeArray();
    $key = $keys[0];
    $fixtures->onCleanup(static fn () => delete_collection_access_key($collection, $key));

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $upload_session = generateSecureKey(64);
    $directory = get_tus_temp_dir() . '/tus/upload_'
        . hash('sha256', $upload_session . $GLOBALS['scramble_key']);
    expect(mkdir($directory, 0700, true))->toBeTrue();
    $fixtures->onCleanup(static fn () => rcRmdir($directory, [], get_tus_temp_dir() . '/tus'));
    $filename = 'shared-alternative.jpg';
    $staged = $directory . '/' . get_tus_upload_filename($filename, '', 2);
    expect(copy(testFixture('Images/image_1.jpg'), $staged))->toBeTrue();

    $response = $server->request('/pages/upload_batch.php', [
        'ajax' => 'true', 'processupload' => 'true', 'upload_session' => $upload_session,
        'file_name' => $filename, 'key' => 2, 'file_size' => filesize_unlimited($staged),
        'collection_add' => $collection, 'k' => $key, 'alternative' => $resource,
    ], $server->sessionHeaders(''));
    expect($response['status'])->toBe(200);
    $result = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($result['status'])->toBeFalse()
        ->and($result['error'])->toBe(111)
        ->and(get_alternative_files($resource))->toBe([]);
});

it('replaces a legacy SVG alternative using binary storage', function (string $extension) use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $filename = 'drawing' . generateRandomTestID(8) . '.' . $extension;
    $alt = add_alternative_file($resource, $filename, '', $filename, $extension);
    $binary = get_resource_path($resource, true, '', true, $extension, alternative: $alt);
    $legacy = str_replace('_' . $extension . '.bin', '.' . $extension, $binary);
    expect($binary)->toEndWith('.bin');
    file_put_contents($legacy, 'legacy');
    expect(get_resource_path($resource, true, '', false, $extension, alternative: $alt))->toBe($legacy);

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'alternative_file_previews' => false, 'save_as' => false]);
    $editor = $fixtures->user('svg_editor_' . generateRandomTestID(12), 3);
    $headers = $server->signInFixtureUser($editor);
    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $editor], '');
    $upload = generateSecureKey(64);
    $directory = get_tus_temp_dir() . '/tus/upload_' . hash('sha256', $upload . $GLOBALS['scramble_key']);
    expect(mkdir($directory, 0700, true))->toBeTrue();
    $fixtures->onCleanup(static fn () => rcRmdir($directory, [], get_tus_temp_dir() . '/tus'));
    $staged = $directory . '/' . get_tus_upload_filename($filename, '', 2);
    $params = [
        'ajax' => 'true', 'processupload' => 'true', 'upload_session' => $upload,
        'file_name' => $filename, 'key' => 2, 'replace_alternatives' => '1',
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'upload_batch'),
    ];
    file_put_contents($staged, '');
    $failed = $server->request('/pages/upload_batch.php', $params + ['file_size' => 0], $headers);
    expect(json_decode($failed['body'], true, flags: JSON_THROW_ON_ERROR)['status'])->toBeFalse()
        ->and(file_get_contents($legacy))->toBe('legacy')
        ->and(file_exists($binary))->toBeFalse();
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><circle r="2"/></svg>';
    $bytes = $extension === 'svgz' ? gzencode($svg) : $svg;
    file_put_contents($staged, $bytes);
    $response = $server->request('/pages/upload_batch.php', $params + ['file_size' => strlen($bytes)], $headers);
    expect($response['status'])->toBe(200);
    $result = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($result['status'])->toBeTrue($result['message'] ?? '');
    clearstatcache();
    expect(file_exists($legacy))->toBeFalse()
        ->and(file_get_contents($binary))->toBe($bytes);
    $url = get_resource_path($resource, false, '', false, $extension, alternative: $alt);
    $path = parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);
    $download = $server->request($path, headers: $headers);
    expect($download['status'])->toBe(200)
        ->and($download['body'])->toBe($bytes)
        ->and($download['headers']['content-disposition'])->toContain('attachment')
        ->and($download['headers']['content-security-policy'])->toBe('sandbox');
})->with(['svg', 'svgz']);
