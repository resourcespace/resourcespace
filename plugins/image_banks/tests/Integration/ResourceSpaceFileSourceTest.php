<?php

declare(strict_types=1);

use ImageBanks\ResourceSpace;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

use function ImageBanks\validFileSource;

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/providers/ResourceSpace.php';

$instance = static function (string $base): ResourceSpace {
    $provider = new ResourceSpace([], sys_get_temp_dir());
    $provider->registerConfigurationNeeds([
        'resourcespace_instances_cfg' => "Fixture|{$base}|fixture|fixture|{}",
    ] + $GLOBALS);
    expect($provider->parseInstancesConfiguration())->toBeEmpty();
    return $provider->selectSystemInstance(array_key_first($provider->getAllInstances()));
};

it('confines file URLs to the configured origin and directory', function () use ($instance): void {
    $provider = $instance('https://media.example');
    $invalid = [
        'https://media.example@other.example/file',
        'https://other.example@media.example/file',
        'https://media.example.other.example/file',
        'http://media.example/file',
        'https://media.example:8443/file',
        'https://media.example/../file',
        'https://media.example/%2e%2e/file',
    ];
    foreach ($invalid as $url) {
        expect(validFileSource($url, $provider))->toBeFalse();
    }
    expect(validFileSource('https://MEDIA.example:443/pages/download.php?ref=1', $provider))->toBeTrue();
    $subdir = $instance('https://media.example/rs/');
    expect(validFileSource('https://media.example/rs/filestore/image.jpg', $subdir))->toBeTrue()
        ->and(validFileSource('https://media.example/rs2/file', $subdir))->toBeFalse();
    $ip = $instance('http://[::1]:8080');
    expect(validFileSource('http://[::1]:8080/file', $ip))->toBeTrue()
        ->and(validFileSource('http://[::1]:8081/file', $ip))->toBeFalse();
});

it('reads a local provider file and rejects a redirect response', function () use ($instance): void {
    $server = new LocalTestServer();
    try {
        $provider = $instance($server->url);
        $stream = $provider->openFileStream($server->url . '/gfx/ajax-loader.gif');
        expect(is_resource($stream))->toBeTrue();
        try {
            $expected = file_get_contents(RESOURCESPACE_BASE_PATH . '/gfx/ajax-loader.gif');
            expect(stream_get_contents($stream))->toBe($expected);
        } finally {
            fclose($stream);
        }
        $redirect = '/__rs_test_redirect';
        expect($server->request($redirect)['status'])->toBeIn([301, 302, 303, 307, 308])
            ->and($provider->openFileStream($server->url . $redirect))->toBeFalse();
    } finally {
        $server->close();
    }
});
