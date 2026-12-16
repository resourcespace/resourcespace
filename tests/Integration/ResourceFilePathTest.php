<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

require_once RESOURCESPACE_BASE_PATH . '/include/api_bindings.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'hide_real_filepath', 'scramble_key', 'syncdir', 'originals_separate_storage', 'fstemplate_alt_threshold',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('builds consistent scrambled paths and URLs for tagged versions of a resource', function () use (&$fixtures): void {
    $GLOBALS['hide_real_filepath'] = false;
    $GLOBALS['originals_separate_storage'] = false;
    $GLOBALS['fstemplate_alt_threshold'] = 0;
    $GLOBALS['scramble_key'] = 'resource-path fixture seed';
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $disk = get_resource_path($ref, true, generate: false);
    $folder = dirname($disk);
    $fixtures->onCleanup(static function () use ($folder): void {
        if (is_dir($folder)) {
            rmdir($folder);
        }
    });
    expect($folder)->not->toBeDirectory();
    expect(get_resource_path($ref, true))->toBe($disk);
    expect($folder)->toBeDirectory();
    expect(basename($folder))->toMatch('/^\d_[a-f0-9]{15}$/');
    expect(basename($disk))->toMatch("/^{$ref}_[a-f0-9]{15}\\.jpg$/");
    expect(get_resource_path($ref, true, null))->toBe($disk);

    $preview = get_resource_path($ref, true, 'pre', false);
    expect($preview)->not->toBe($disk);
    expect(get_resource_path($ref, true, 'pre', false, 'mp4'))->toBe(substr($preview, 0, -3) . 'mp4');
    expect(get_resource_path($ref, true, 'pre', false, null))->toBe($preview);
    expect(get_resource_path($ref, true, 'pre', false, 'php'))->toBe(substr($preview, 0, -3) . 'php');
    expect(basename(get_resource_path($ref, true, 'pre', false, scramble: false)))->toBe("{$ref}pre.jpg");
    expect(basename(get_resource_path($ref, true, 'pre', false, page: 3)))->toMatch("/^{$ref}pre_3_[a-f0-9]{15}\\.jpg$/");
    expect(basename(get_resource_path($ref, true, 'pre', false, watermarked: true)))
        ->toMatch("/^{$ref}pre_wm_[a-f0-9]{15}\\.jpg$/");
    expect(basename(get_resource_path($ref, true, 'pre', false, alternative: 10)))
        ->toMatch("/^{$ref}pre_alt_10_[a-f0-9]{15}\\.jpg$/");

    $url = rtrim($GLOBALS['storageurl'], '/') . substr($preview, strlen(rtrim($GLOBALS['storagedir'], '/')));
    expect(get_resource_path($ref, false, 'pre', false, file_modified: '1234'))->toBe($url . '?v=1234')
        ->and(get_resource_path($ref, false, 'pre', false, includemodified: false))->toBe($url);
    expect(get_resource_path($ref, true, '/../../../some/file', false))
        ->toBe(get_resource_path($ref, true, 'somefile', false));
    expect(get_resource_path($ref, true, 'pre', false, '/../../../some/file'))
        ->toBe(get_resource_path($ref, true, 'pre', false, 'somefile'));

    $GLOBALS['hide_real_filepath'] = true;
    $download = parse_url(get_resource_path($ref, false, 'pre', false, page: 3, file_modified: '1234'));
    parse_str($download['query'], $params);
    expect($download['path'])->toEndWith('/pages/download.php')
        ->and($params)->toMatchArray(['ref' => (string) $ref, 'size' => 'pre', 'page' => '3', 'v' => '1234']);
});

it('validates current and future file paths against the configured storage roots', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $photo = get_resource_path($resource, true, '', true, 'jpg');
    $future = get_resource_path($resource, true, 'future', false, 'jpg');
    $temporary = get_temp_dir(false) . '/pest_' . generateRandomTestID(10) . '.txt';
    $directory = sys_get_temp_dir() . '/rs_path_' . generateRandomTestID(10);
    $link = $GLOBALS['storagedir'] . '/fixture_' . generateRandomTestID(10);
    $GLOBALS['syncdir'] = $directory . '/sync';
    $sync = $GLOBALS['syncdir'] . '/sync.jpg';
    $unrelated = $directory . '/unrelated.txt';
    $fixtures->onCleanup(static function () use ($temporary, $directory, $sync, $unrelated, $link): void {
        if (is_link($link)) {
            unlink($link);
        }
        foreach ([$temporary, $sync, $unrelated] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        foreach ([$directory . '/sync', $directory] as $folder) {
            if (is_dir($folder)) {
                rmdir($folder);
            }
        }
    });
    expect(mkdir($GLOBALS['syncdir'], 0700, true))->toBeTrue();
    foreach ([$photo, $sync, $temporary, $unrelated] as $path) {
        expect(file_put_contents($path, 'path fixture'))->toBeInt();
    }

    expect(is_valid_rs_path(RESOURCESPACE_BASE_PATH . '/gfx/watermark.png'))->toBeTrue()
        ->and(is_valid_rs_path($photo))->toBeTrue()
        ->and(is_valid_rs_path($future))->toBeTrue()
        ->and(is_valid_rs_path($sync))->toBeTrue()
        ->and(is_valid_rs_path($temporary))->toBeTrue()
        ->and(is_valid_rs_path($unrelated))->toBeFalse()
        ->and(is_valid_rs_path($GLOBALS['storagedir'] . '/../../index.php'))->toBeFalse()
        ->and(is_valid_rs_path($GLOBALS['storagedir'] . '/../../no-fixture.php'))->toBeFalse()
        ->and(is_valid_rs_path(dirname($photo) . "/some'bad_file.jpg"))->toBeFalse();

    expect(symlink($directory, $link))->toBeTrue();
    expect(is_valid_rs_path($link . '/unrelated.txt'))->toBeTrue()
        ->and(is_valid_rs_path($link . '/future.jpg', [$link]))->toBeTrue();
});

it('confines staticsync alternative paths and rejects API-supplied paths', function () use (&$fixtures): void {
    $server = $_SERVER;
    $fixtures->onCleanup(static function () use ($server): void {
        $_SERVER = $server;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';

    $directory = sys_get_temp_dir() . '/rs_alt_path_' . generateRandomTestID(10);
    $GLOBALS['syncdir'] = $directory . '/sync';
    expect(mkdir($GLOBALS['syncdir'], 0700, true))->toBeTrue();
    $outside = $directory . '/outside.txt';
    $inside = $GLOBALS['syncdir'] . '/asset_alt.txt';
    $link = $GLOBALS['syncdir'] . '/linked.txt';
    $fixtures->onCleanup(static function () use ($outside, $inside, $link, $directory): void {
        foreach ([$link, $inside, $outside] as $path) {
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
        }
        rmdir($directory . '/sync');
        rmdir($directory);
    });
    expect(file_put_contents($outside, 'outside fixture'))->toBeGreaterThan(0)
        ->and(file_put_contents($inside, 'inside fixture'))->toBeGreaterThan(0)
        ->and(symlink($outside, $link))->toBeTrue();

    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    ps_query('UPDATE resource SET file_path = ? WHERE ref = ?', ['s', 'asset.jpg', 'i', $resource]);
    unset($GLOBALS['get_resource_path_fpcache'][$resource], $GLOBALS['get_resource_data_cache'][$resource]);
    $group = $fixtures->group('Static alternative editor ' . generateRandomTestID(10), 's,g,e0,f*');
    $user = $fixtures->user('static_alt_' . generateRandomTestID(10), $group);
    setup_user(get_user($user));

    expect(api_add_alternative_file($resource, 'Outside', file_name: $outside, file_extension: 'txt'))->toBeFalse()
        ->and(api_add_alternative_file($resource, 'Traversal', file_name: '../outside.txt', file_extension: 'txt'))
        ->toBeFalse()
        ->and(api_add_alternative_file($resource, 'Banned', file_name: 'payload.PHP', file_extension: 'php'))
        ->toBeFalse()
        ->and(api_add_alternative_file($resource, 'Dotted', file_name: 'report.v2.pdf', file_extension: 'pdf'))
        ->toBeInt()
        ->and(api_add_alternative_file($resource, 'Unicode', file_name: 'café (final).jpg', file_extension: 'jpg'))
        ->toBeInt()
        ->and(api_add_alternative_file($resource, 'Ordinary', file_name: 'asset_note.txt', file_extension: 'txt'))
        ->toBeInt();

    $rogue = add_alternative_file($resource, 'Stored outside', '', $outside, 'txt');
    $linked = add_alternative_file($resource, 'Stored symlink', '', $link, 'txt');
    $valid = add_alternative_file($resource, 'Stored inside', '', $inside, 'txt');
    expect(get_resource_path($resource, true, '', false, 'txt', alternative: $rogue))->not->toBe($outside)
        ->and(get_resource_path($resource, true, '', false, 'txt', alternative: $linked))->not->toBe($link)
        ->and(get_resource_path($resource, true, '', false, 'txt', alternative: $valid))->toBe($inside);

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'syncdir' => $GLOBALS['syncdir']]);
    $headers = $server->signInFixtureUser($user);
    $download = '/pages/download.php?ref=' . $resource . '&size=&ext=txt&alternative=';
    $denied = $server->request($download . $rogue, headers: $headers);
    $permitted = $server->request($download . $valid, headers: $headers);
    expect($denied['body'])->not->toContain('outside fixture')
        ->and($permitted['status'])->toBe(200)
        ->and($permitted['body'])->toBe('inside fixture');
});

it('keeps ordinary original filenames when the API uploads an alternative', function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $server = $_SERVER;
    $fixtures->onCleanup(static function () use ($server): void {
        $_SERVER = $server;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';

    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $source = $GLOBALS['storagedir'] . '/api_alt_' . generateRandomTestID(12) . '.txt';
    $bytes = 'Alternative upload fixture';
    expect(file_put_contents($source, $bytes))->toBe(strlen($bytes));
    $fixtures->onCleanup(static function () use ($source): void {
        if (is_file($source)) {
            unlink($source);
        }
    });

    $filename = 'café.v2 (final).txt';
    expect(is_safe_original_filename($filename))->toBeTrue()
        ->and(resource_alternative_write_allowed($resource))->toBeTrue()
        ->and(is_valid_upload_path($source, $GLOBALS['valid_upload_paths']))->toBeTrue();
    $alternative = api_add_alternative_file(
        $resource,
        'Uploaded',
        file_name: $filename,
        file_extension: 'txt',
        file: $source
    );
    expect($alternative)->toBeInt();
    $record = get_alternative_file($resource, $alternative);
    expect($record['file_name'])->toBe($filename)
        ->and(file_get_contents(get_resource_path($resource, true, '', false, 'txt', alternative: $alternative)))
        ->toBe($bytes);
});
