<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('uses only permitted tiles or previews for image zoom', function () use (&$cleanup): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $fixtures = new IntegrationFixtures([
        'image_preview_zoom', 'image_toolbar_allowed_extensions', 'preview_tiles', 'preview_tile_size',
        'preview_tile_scale_factors', 'userpermissions', 'watermark', 'watermark_open', 'download_access_cache',
    ]);
    $cleanup = $fixtures->cleanUp(...);
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $resource = get_resource_data($ref);
    $resource['has_image'] = RESOURCE_PREVIEWS_ALL;
    $resource['preview_extension'] = 'jpg';
    $resource['preview_tweaks'] = '90|1';
    $GLOBALS['image_preview_zoom'] = true;
    $GLOBALS['image_toolbar_allowed_extensions'] = ['jpg'];
    $GLOBALS['preview_tiles'] = true;
    $GLOBALS['preview_tile_size'] = 512;
    $GLOBALS['preview_tile_scale_factors'] = [1, 2];
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $zoom = static fn() => resource_view_zoom_button($resource, 'image/jpeg', ['ref' => $ref]);
    $source = static fn() => json_decode($zoom()['data_attributes']['zoom-source'], true);
    $image = testFixture('Images/simple_with_embedded_metadata.jpg');
    expect(copy($image, get_resource_path($ref, true, '')))->toBeTrue();
    expect($zoom())->toBeNull();

    foreach (['scr', 'lpr'] as $size) {
        expect(copy($image, get_resource_path($ref, true, $size)))->toBeTrue();
    }
    expect($source()['url'])->toBe(get_resource_path($ref, false, 'lpr'))
        ->and($zoom()['data_attributes']['zoom-degrees'])->toBe(270);

    $tiles = compute_tiles_at_scale_factor(1, 800, 600);
    foreach ($tiles as $tile) {
        expect(copy($image, get_resource_path($ref, true, $tile['id'])))->toBeTrue();
    }
    expect($source()['tileUrl'])->toContain('/pages/download.php')
        ->and($source()['tileSize'])->toBe(512);

    $GLOBALS['userpermissions'][] = 'T1_';
    $GLOBALS['userpermissions'][] = 'T1_lpr';
    expect($source()['url'])->toBe(get_resource_path($ref, false, 'scr'))
        ->and($zoom()['data_attributes']['zoom-degrees'])->toBe(0);
    $GLOBALS['userpermissions'][] = 'T1_scr';
    expect($zoom())->toBeNull();

    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'w'];
    $GLOBALS['watermark'] = 'test';
    $GLOBALS['watermark_open'] = true;
    expect($zoom())->toBeNull();
    expect(copy($image, get_resource_path($ref, true, 'scr', watermarked: true)))->toBeTrue();
    expect($source()['url'])->toBe(get_resource_path($ref, false, 'scr', watermarked: true));

    $GLOBALS['image_toolbar_allowed_extensions'] = [];
    expect($zoom())->toBeNull();
});

it('renders permitted image toolbar actions with the resource context', function () use (&$cleanup): void {
    $names = [
        'plugins', 'hook_cache', 'lang', 'access', 'imagemagick_path', 'cropper_allowed_extensions',
        'custompermshowfile', 'k', 'external_share_view_as_internal', 'top_nav_upload_type',
        'userpermissions', 'edit_access_for_contributor', 'data_only_resource_types',
        'annotate_enabled', 'embeddocument', 'embedvideo', 'download_access_cache', 'image_toolbar_allowed_extensions',
        'mime_types_by_extension',
    ];
    $saved = [];
    foreach ($names as $name) {
        $saved[$name] = $GLOBALS[$name] ?? null;
    }
    $request = [$_GET, $_POST, $_COOKIE];
    $check = static function (bool $condition, string $message): void {
        expect((bool) $condition)->toBeTrue($message);
    };
    $render = static function (array $resource): string {
        ob_start();
        render_preview_container($resource);
        return ob_get_clean();
    };

    $ref = null;
    $cleanup = static function () use (&$request, &$saved, &$ref): void {
        [$_GET, $_POST, $_COOKIE] = $request;
        foreach ($saved as $name => $value) {
            if ($value === null) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = $value;
            }
        }
        if ($ref !== null) {
            delete_resource($ref);
        }
    };

    $_GET = ['search' => 'toolbar & context', 'go' => 'next'];
    $_POST = $_COOKIE = [];
    $GLOBALS['image_toolbar_allowed_extensions'] = ['JPG', 'JPEG', 'HEIC'];
    $GLOBALS['cropper_allowed_extensions'] = [];
    $GLOBALS['annotate_enabled'] = false;
    $GLOBALS['embeddocument'] = false;
    $GLOBALS['embedvideo'] = false;
    $GLOBALS['plugins'] = [];
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['k'] = '';
    $GLOBALS['external_share_view_as_internal'] = false;
    $GLOBALS['custompermshowfile'] = false;
    $GLOBALS['top_nav_upload_type'] = 'local';
    $GLOBALS['data_only_resource_types'] = [];
    $GLOBALS['edit_access_for_contributor'] = false;
    $GLOBALS['userpermissions'] = ['s', 'e0', 'c', 'g', 'f*'];
    $ref = create_resource(1, 0);
    $resource = get_resource_data($ref);
    $resource['file_extension'] = 'jpg';
    $resource['has_image'] = RESOURCE_PREVIEWS_ALL;

    $html = $render($resource);
    $check(str_contains($html, 'id="view_upload_preview_link"'), 'Upload preview action missing');
    $check(str_contains($html, 'id="view_replace_link"'), 'Original file action missing');
    $check(!str_contains($html, 'icon-pencil-ruler'), 'Transform button shown with no allowed input formats');
    $document = new DOMDocument();
    @$document->loadHTML($html);
    $links = $document->getElementsByTagName('a');
    $check($links->length === 2, 'Placeholder buttons were not replaced with two links');
    foreach ($links as $link) {
        parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $params);
        $check((int) $params['ref'] === (int) $ref, 'Action targets wrong resource');
        $check($params['search'] === $_GET['search'] && !isset($params['go']), 'Navigation context incorrect');
        $check($link->getAttribute('aria-label') !== '', 'Missing accessible label');
        if ($link->getAttribute('id') === 'view_replace_link') {
            // A recorded extension and preview flag alone do not mean the original exists.
            expect($link->getAttribute('title'))->toBe($GLOBALS['lang']['upload_file'])
                ->and($link->getAttribute('aria-label'))->toBe($GLOBALS['lang']['upload_file']);
            $check(str_contains($link->getAttribute('href'), 'upload_batch.php'), 'Local uploader not mapped');
            $check((int) $params['replace_resource'] === (int) $ref, 'Replace target missing');
        }
    }

    $GLOBALS['userpermissions'][] = 'xupr';
    $check(!str_contains($render($resource), 'icon-image-up'), 'Upload preview permission ignored');
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $check(!str_contains($render($resource), 'image-toolbar-button'), 'Actions shown without edit permission');
    $GLOBALS['userpermissions'] = ['s', 'e0', 'c', 'g', 'f*'];
    $_GET['k'] = $GLOBALS['k'] = 'external-share';
    $check(!str_contains($render($resource), 'image-toolbar-button'), 'Actions shown to external share');

    $GLOBALS['cropper_allowed_extensions'] = ['JPG'];
    $check(!str_contains($render($resource), 'icon-pencil-ruler'), 'Transform shown to external share');
    unset($_GET['k']);
    $GLOBALS['k'] = '';
    $html = $render($resource);
    $check(str_contains($html, 'pages/transform/crop.php'), 'Standalone Transform link missing');
    $check(str_contains($html, 'pages/transform/image_edit.php'), 'Inline Transform link missing');
    $check(
        str_contains($html, 'aria-label="' . escape($GLOBALS['lang']['imagetools']) . '"'),
        'Image tools label missing'
    );
    $check(strpos($html, 'icon-pencil-ruler') < strpos($html, 'icon-image-up'), 'Editor order incorrect');

    // A supported MIME type must never bypass the configured input extensions.
    $input_formats = [
        ['heic', 'image/jpeg', false],
        ['heic', 'image/heic', false],
        ['jpeg', 'image/jpeg', false],
        ['JpG', 'image/jpeg', true],
        ['jpg', '', true],
        ['jpg', 'video/mp4', false],
    ];
    foreach ($input_formats as [$extension, $mime, $expected]) {
        $input = $resource;
        $input['file_extension'] = $extension;
        $buttons = resource_image_toolbar_buttons([], $input, ['ref' => $ref], $mime);
        $check(($buttons !== []) === $expected, 'Transform input allowlist ignored for ' . $extension);
    }

    $GLOBALS['image_toolbar_allowed_extensions'] = ['PNG'];
    $check(!str_contains($render($resource), 'icon-pencil-ruler'), 'Transform ignored the shared image list');
    $GLOBALS['image_toolbar_allowed_extensions'] = ['jpg', 'mp4', 'pdf'];
    $GLOBALS['cropper_allowed_extensions'] = ['JPG', 'MP4', 'PDF'];
    $check(!transform_supports_image(['file_extension' => 'mp4'], 'video/mp4'), 'Transform accepted a video');
    $check(!transform_supports_image(['file_extension' => 'pdf'], ''), 'Transform accepted a PDF');
    $GLOBALS['mime_types_by_extension']['rsunknown'] = 'image/x-rsunknown';
    $GLOBALS['image_toolbar_allowed_extensions'][] = 'rsunknown';
    $GLOBALS['cropper_allowed_extensions'][] = 'rsunknown';
    $unreadable = ['file_extension' => 'rsunknown'];
    $check(image_toolbar_supports_image($unreadable, ''), 'Configured image type missing');
    $check(!transform_supports_image($unreadable, ''), 'Transform offered an unavailable ImageMagick reader');
    $GLOBALS['cropper_allowed_extensions'] = ['JPG'];

    $GLOBALS['userpermissions'][] = 'T1_';
    $check(!str_contains($render($resource), 'icon-pencil-ruler'), 'Transform shown when the original is denied');
    array_pop($GLOBALS['userpermissions']);

    $locked = $resource;
    $locked['lock_user'] = (int) $GLOBALS['userref'] + 1;
    $check(!str_contains($render($locked), 'image-toolbar-button'), 'Actions shown for another user lock');
    $unsupported = $resource;
    $unsupported['file_extension'] = 'pdf';
    $check(!str_contains($render($unsupported), 'icon-pencil-ruler'), 'Transform shown for unsupported format');
    $unsupported['file_extension'] = 'jpg';
    $unsupported['has_image'] = RESOURCE_PREVIEWS_NONE;
    $check(!str_contains($render($unsupported), 'icon-pencil-ruler'), 'Transform shown without preview');
    unset($GLOBALS['imagemagick_path']);
    $check(!str_contains($render($resource), 'icon-pencil-ruler'), 'Transform shown without ImageMagick');

    ob_start();
    render_image_toolbar([]);
    $check(ob_get_clean() === '', 'Empty toolbar produced output');
    ob_start();
    render_image_toolbar([[
        'icon' => 'icon-image-up', 'label' => '"<Upload>"',
        'href' => '/upload?ref=1&test=2', 'onclick' => 'return ModalLoad(this, true);',
    ]]);
    $html = ob_get_clean();
    $check(str_contains($html, '&quot;&lt;Upload&gt;&quot;'), 'Button label not escaped');
    $check(str_contains($html, '/upload?ref=1&amp;test=2'), 'Button URL not escaped');
});
