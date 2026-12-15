<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

require_once RESOURCESPACE_BASE_PATH . '/include/pdf_functions.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'get_resource_data_cache', 'resource_access_cache', 'download_access_cache',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('uses only permitted local images in contact sheets', function () use (&$fixtures): void {
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    $screen = get_resource_path($ref, true, 'scr', true, 'jpg');
    $preview = get_resource_path($ref, true, 'pre', true, 'jpg');
    foreach ([$original => [600, 400], $screen => [300, 200], $preview => [150, 100]] as $path => $size) {
        $image = imagecreatetruecolor($size[0], $size[1]);
        expect(imagejpeg($image, $path))->toBeTrue();
    }
    $resource = ['ref' => $ref, 'resource_type' => 1, 'preview_extension' => 'jpg'];
    expect(contact_sheet_preview_path($resource, '', false))->toBe($original);

    $group = $fixtures->group('Contact sheet preview ' . generateRandomTestID(10), 's,g,f*,X1_,X1_lpr');
    $reader = $fixtures->user('contact_sheet_' . generateRandomTestID(10), $group);
    setup_user(get_user($reader));
    unset($GLOBALS['resource_access_cache'][$ref]);
    $GLOBALS['download_access_cache'] = [];
    expect(resource_download_allowed($ref, '', 1))->toBeFalse()
        ->and(contact_sheet_preview_path($resource, '', false))->toBe($screen)
        ->and(contact_sheet_preview_path($resource, '../private', false))->toBe($screen);

    $GLOBALS['userpermissions'][] = 'X1_scr';
    $GLOBALS['download_access_cache'] = [];
    expect(is_file($preview))->toBeTrue()
        ->and(resource_download_allowed($ref, 'pre', 1))->toBeTrue();
    expect(contact_sheet_preview_path($resource, 'scr', false))->toBe($preview);

    $GLOBALS['userpermissions'][] = 'X1_pre';
    $GLOBALS['download_access_cache'] = [];
    expect(contact_sheet_preview_path($resource, '', false))->toBe(
        RESOURCESPACE_BASE_PATH . '/gfx/no_preview/default.png'
    );
});
