<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/api_functions.php';
require_once RESOURCESPACE_BASE_PATH . '/include/api_bindings.php';

it('limits API uploads to public hosts by default and pins configured destinations', function (): void {
    $fixtures = new IntegrationFixtures(['api_upload_urls', 'userpermissions', 'valid_upload_remote_sources']);
    $request_method = $_SERVER['REQUEST_METHOD'] ?? null;
    $fixtures->onCleanup(static function () use ($request_method): void {
        if ($request_method === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $request_method;
        }
    });
    try {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $url = $server->url . '/tests/Fixtures/Files/Images/image_1.jpg';
        $user = $fixtures->user(
            'remote_api_' . generateRandomTestID(10),
            $fixtures->group('Remote API uploader', 's,g,c,e0,f*')
        );
        setup_user(get_user($user));
        $ref = $fixtures->resource(1, 0, $user);

        unset($GLOBALS['api_upload_urls']);
        expect(api_public_upload_ip('100.64.0.1'))->toBeFalse()
            ->and(api_public_upload_ip('198.18.0.1'))->toBeFalse()
            ->and(api_public_upload_ip('64:ff9b::7f00:1'))->toBeFalse()
            ->and(api_public_upload_ip('1.1.1.1'))->toBeTrue()
            ->and(api_validate_upload_url($url))->toBeFalse()
            ->and(api_validate_upload_url('https://1.1.1.1/image.jpg'))->toBeTrue()
            ->and(api_download_remote_file($url))->toBeFalse()
            ->and(api_create_resource(1, 999, $url))->toBeFalse()
            ->and(api_upload_file_by_url($ref, url: $url))->toBeFalse();
        $replacement = api_replace_resource_file($ref, $url);
        expect($replacement['Status'])->toBe('FAILED');

        $GLOBALS['api_upload_urls'] = [];
        expect(api_validate_upload_url('https://1.1.1.1/image.jpg'))->toBeFalse();
        $GLOBALS['api_upload_urls'] = ['127.0.0.1'];
        expect(api_validate_upload_url($url))->toBeTrue()
            ->and(api_validate_upload_url($server->url . '/café.jpg'))->toBeTrue()
            ->and(api_validate_upload_url('file:///etc/passwd'))->toBeFalse()
            ->and(api_validate_upload_url('http://user@127.0.0.1/secret.jpg'))->toBeFalse()
            ->and(api_validate_upload_url('http://127.0.0.2/secret.jpg'))->toBeFalse();
        $download = api_download_remote_file($url, generateRandomTestID(10));
        expect($download)->toBeString()->toBeFile()
            ->and(hash_file('sha256', $download))->toBe(hash_file('sha256', testFixture('Images/image_1.jpg')));
        $fixtures->onCleanup(static function () use ($download): void {
            unlink($download);
            rmdir(dirname($download));
        });

        $dynamic = $server->url . '/__rs_test_dynamic.html';
        $GLOBALS['valid_upload_remote_sources'] = [$dynamic];
        $asset = api_download_remote_file($dynamic, generateRandomTestID(10));
        expect($asset)->toBeString()->toBeFile();
        $fixtures->onCleanup(static function () use ($asset): void {
            unlink($asset);
            rmdir(dirname($asset));
        });
        expect(basename($asset))->toBe('asset.jpg');

        // The test router redirects to a local asset. Uploads do not follow it.
        expect($server->request('/__rs_test_redirect')['status'])->toBe(302)
            ->and(api_download_remote_file($server->url . '/__rs_test_redirect'))->toBeFalse();
    } finally {
        $fixtures->cleanUp();
    }
});
