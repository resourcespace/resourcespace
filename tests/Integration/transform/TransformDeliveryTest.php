<?php

declare(strict_types=1);

use Montala\ResourceSpace\CommandPlaceholderArg;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('delivers the cropped image to the selected destination', function (
    string $action,
    string $extension,
    string $mime
) use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/slideshow_functions.php';
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Transform requires ImageMagick.');
    }
    $fixtures->coreFeature('transform');
    expect(set_core_feature_options('transform', [
        'cropper_transform_original' => true, 'cropper_formatarray' => ['JPG', 'PNG', 'TIF', 'GIF'],
    ]))->toBeTrue();
    $id = generateRandomTestID(12);
    $user = $fixtures->user('crop' . $id, 3);
    $ref = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    $check_pixels = $action === 'slideshow' || ($action === 'download' && $extension === 'png');
    if ($check_pixels) {
        // The grey quadrants identify rotation and flip order. The black border must disappear in the crop.
        $image = imagecreatetruecolor(600, 600);
        foreach ([[80, 80, 36], [300, 80, 81], [80, 300, 144], [300, 300, 196]] as [$x, $y, $grey]) {
            imagefilledrectangle(
                $image,
                $x,
                $y,
                $x === 80 ? 299 : 519,
                $y === 80 ? 299 : 519,
                imagecolorallocate($image, $grey, $grey, $grey)
            );
        }
        expect(imagejpeg($image, $original, 98))->toBeTrue();
    } else {
        expect(copy(testFixture('Images/simple_with_embedded_metadata.jpg'), $original))->toBeTrue();
    }
    $source_hash = hash_file('sha256', $original);
    expect(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
    $temp = get_temp_dir(false, 'transform-' . $id);
    $fixtures->onCleanup(static fn () => rcRmdir($temp));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false,
        'download_usage' => false, 'terms_download' => false, 'save_as' => false, 'tempdir' => $temp,
    ]);
    $headers = $server->signInFixtureUser($user);
    $path = '/pages/transform/crop.php?ref=' . $ref;
    $page = $server->request($path, headers: $headers);
    expect($page['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//select[@name="new_ext"]/option[@value="GIF"]')->length)->toBe(1);
    $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="imagetools_form"]');
    expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $data = [
        'saveaction' => $action, 'new_ext' => $extension, 'tfactions' => 'x,r90', 'gamma' => 60,
        'width' => 120, 'height' => 80, 'new_width' => 60, 'new_height' => 40,
        'filename' => 'Catalogue crop', 'description' => 'Cropped detail',
    ];
    if ($check_pixels) {
        $data = array_replace($data, ['gamma' => 100, 'xcoord' => 150, 'ycoord' => 200, 'width' => 300, 'height' => 200]);
    }
    if ($action === 'slideshow') {
        $slide = set_slideshow(null, $ref);
        $fixtures->onCleanup(static fn () => delete_slideshow($slide));
        $data['sequence'] = $slide;
    }
    $saved = $server->request($path, array_replace($form, $data), $headers);
    expect($saved['status'])->toBe(302);
    $download = '/pages/download.php?' . http_build_query(['ref' => $ref, 'ext' => $extension]);
    switch ($action) {
        case 'download':
            parse_str(parse_url($saved['headers']['location'], PHP_URL_QUERY), $terms);
            parse_str(parse_url($terms['url'], PHP_URL_QUERY), $progress);
            $download = $progress['url'];
            break;
        case 'alternative':
            $alts = get_alternative_files($ref);
            expect($alts)->toHaveCount(1)->and($alts[0]['name'])->toBe('Catalogue crop')
                ->and($alts[0]['description'])->toContain('Cropped detail', '60 x 40');
            $view = $server->request('/pages/view.php?ref=' . $ref, headers: $headers);
            $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $row = '//tr[@id="alt_file_preview_' . $alts[0]['ref'] . '"]';
            $xpath = new DOMXPath($document);
            expect($xpath->evaluate('string(' . $row . ')'))->toContain('Catalogue crop');
            $click = $xpath->evaluate('string(' . $row . '//td[contains(@class,"DownloadButton")]/a/@onclick)');
            expect(preg_match("/directDownload\('([^']+)'/", $click, $match))->toBe(1);
            $progress = parse_url($match[1]);
            expect($progress['path'])->toBe('/pages/download_progress.php');
            $loading = $server->request($progress['path'] . '?' . $progress['query'], headers: $headers);
            expect(preg_match("/document\.location='([^']+)'/", $loading['body'], $match))->toBe(1);
            $download = $match[1];
            break;
        case 'slideshow':
            $download = '/pages/download.php?slideshow=' . $slide;
            break;
        case 'preview':
            $download .= '&size=pre';
            break;
    }
    if ($action === 'original') {
        expect(array_slice(getimagesize($original), 0, 2))->toBe([60, 40]);
    } else {
        expect(hash_file('sha256', $original))->toBe($source_hash);
    }
    $url = parse_url($download);
    $result = $server->request('/' . ltrim($url['path'], '/') . '?' . $url['query'], headers: $headers);
    expect($result['status'])->toBe(200);
    $size = getimagesizefromstring($result['body']);
    expect($size)->toBeArray()->and($size['mime'])->toBe($mime);
    if ($check_pixels) {
        $image = imagecreatefromstring($result['body']);
        expect($image)->toBeInstanceOf(GdImage::class);
        // Horizontal flip then clockwise rotation gives bottom-right, top-right, bottom-left, top-left.
        foreach ([[2, 2, 196], [57, 2, 81], [2, 37, 144], [57, 37, 36]] as [$x, $y, $original_grey]) {
            $colour = imagecolorsforindex($image, imagecolorat($image, $x, $y));
            $expected = 255 * sqrt($original_grey / 255);
            foreach (['red', 'green', 'blue'] as $channel) {
                expect($colour[$channel])->toEqualWithDelta($expected, 3);
            }
        }
    }
    if ($action === 'preview') {
        expect($size[0] / $size[1])->toEqualWithDelta(1.5, 0.02);
    } else {
        expect(array_slice($size, 0, 2))->toBe([60, 40]);
    }
})->with([
    'JPEG download' => ['download', 'jpg', 'image/jpeg'],
    'PNG download' => ['download', 'png', 'image/png'],
    'TIFF download' => ['download', 'tif', 'image/tiff'],
    'named alternative' => ['alternative', 'png', 'image/png'],
    'replace original' => ['original', 'jpg', 'image/jpeg'],
    'replace preview' => ['preview', 'jpg', 'image/jpeg'],
    'slideshow image' => ['slideshow', 'jpg', 'image/jpeg'],
]);

it('creates, recrops and replaces a managed slideshow image at its original sequence', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/slideshow_functions.php';
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Transform requires ImageMagick.');
    }
    $fixtures->coreFeature('transform');
    expect(set_core_feature_options('transform', ['cropper_enable_replace_slideshow' => true]))->toBeTrue();
    $admin = $fixtures->user('slidemanager' . generateRandomTestID(12), 3);
    $refs = [];
    foreach (['Images/image_1.jpg', 'Images/simple_with_embedded_metadata.jpg'] as $source) {
        $ref = $fixtures->resource(1, 0, $admin, file_extension: 'jpg');
        expect(copy(testFixture($source), get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue()
            ->and(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
        $refs[] = $ref;
    }
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($admin);
    $crop = '/pages/transform/crop.php';
    $sequence = null;
    foreach (['new', 'recrop', 'replace'] as $index => $action) {
        $ref = $refs[(int) ($action === 'replace')];
        $form_id = match ($action) {
            'new' => 'new_slideshow_form',
            'recrop' => 'RecropSlideshowImage_' . $sequence,
            'replace' => 'replace_slideshow_image_form_' . $sequence,
        };
        $manage = $server->request('/pages/admin/admin_manage_slideshow.php', headers: $headers);
        $fields = LocalTestServer::hiddenFields($manage['body'], "//form[@id='{$form_id}']");
        expect($fields)->toHaveKey('manage_slideshow_id');
        if ($sequence === null) {
            $sequence = (int) $fields['manage_slideshow_id'];
            $fixtures->onCleanup(static fn () => delete_slideshow($sequence));
        }
        expect((int) $fields['manage_slideshow_id'])->toBe($sequence);
        $editor = $server->request($crop, $fields + ['ref' => $ref], $headers);
        $form = LocalTestServer::hiddenFields($editor['body'], '//form[@id="imagetools_form"]');
        expect($form['saveaction'])->toBe('slideshow');
        $width = 60 + $index * 10;
        $saved = $server->request($crop . '?ref=' . $ref, array_replace($form, [
            'saveaction' => 'slideshow', 'sequence' => $sequence, 'new_ext' => 'jpg',
            'width' => 140, 'height' => 90, 'new_width' => $width, 'new_height' => 40,
        ]), $headers);
        expect($saved['status'])->toBe(302);
        $slides = array_column(get_slideshow_files_data(), 'resource_ref', 'ref');
        expect((int) $slides[$sequence])->toBe($ref);
        $image = $server->request('/pages/download.php?slideshow=' . $sequence, headers: $headers);
        expect(array_slice(getimagesizefromstring($image['body']), 0, 2))->toBe([$width, 40]);
    }
});

it('preserves or converts a linear RGB profile when downloading a TIFF crop', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $convert = get_utility_path('im-convert');
    if (!$convert) {
        $this->markTestSkipped('TIFF colour-profile checks require ImageMagick.');
    }
    $fixtures->coreFeature('transform');
    expect(set_core_feature_options('transform', [
        'cropper_formatarray' => ['TIF'], 'cropper_jpeg_rgb' => true, 'use_system_icc_profile_config' => true,
    ]))->toBeTrue();
    $id = generateRandomTestID(10);
    $user = $fixtures->user('colour' . $id, 3);
    $ref = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    $linear = testFixture('Images/linear-srgb.icc');
    run_command($convert . ' -size 800x600 xc:"#404040" -profile %%ICC%% %%JPEG%%', false, [
        '%%ICC%%' => new CommandPlaceholderArg($linear, 'is_file'),
        '%%JPEG%%' => new CommandPlaceholderArg($original, 'is_valid_rs_path'),
    ]);
    expect(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue()
        ->and(extract_icc_profile($ref, 'jpg'))->toBeTrue();
    $temp = get_temp_dir(false, 'colour-crop-' . $id);
    $fixtures->onCleanup(static fn () => rcRmdir($temp));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $headers = $server->signInFixtureUser($user);
    $editor = '/pages/transform/crop.php?ref=' . $ref;
    $target_name = 'sRGB_IEC61966-2-1_black_scaled.icc';
    foreach ([true, false] as $preserve) {
        $server->configure([
            'baseurl' => $server->url, 'tempdir' => $temp, 'session_autologout' => false, 'download_usage' => false,
            'icc_extraction' => true, 'imagemagick_preserve_profiles' => $preserve, 'icc_preview_profile_embed' => true,
            'icc_embed_source_profile' => false, 'icc_preview_profile' => $target_name,
        ]);
        $page = $server->request($editor, headers: $headers);
        $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="imagetools_form"]');
        expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $saved = $server->request($editor, array_replace($form, [
            'saveaction' => 'download', 'new_ext' => 'tif', 'width' => 120, 'height' => 80,
            'new_width' => 60, 'new_height' => 40,
        ]), $headers);
        expect($saved['status'])->toBe(302);
        parse_str(parse_url($saved['headers']['location'], PHP_URL_QUERY), $terms);
        parse_str(parse_url($terms['url'], PHP_URL_QUERY), $progress);
        $route = parse_url($progress['url']);
        $file = $server->request($route['path'] . '?' . $route['query'], headers: $headers);
        $size = getimagesizefromstring($file['body']);
        expect($file['status'])->toBe(200)->and($size['mime'])->toBe('image/tiff')
            ->and(array_slice($size, 0, 2))->toBe([60, 40]);

        $tiff = $temp . '/crop.tif';
        expect(file_put_contents($tiff, $file['body']))->toBe(strlen($file['body']));
        $sample = run_command($convert . ' %%TIFF%% -format "%[fx:round(255*p{5,5}.r)]" info:', false, [
            '%%TIFF%%' => new CommandPlaceholderArg($tiff, 'is_valid_rs_path'),
        ]);
        $profile = $preserve ? $linear : RESOURCESPACE_BASE_PATH . '/iccprofiles/' . $target_name;
        // Linear 64/255 is displayed at about 137/255 once encoded for sRGB.
        expect(is_numeric(trim($sample)))->toBeTrue()
            ->and((int) $sample)->toEqualWithDelta($preserve ? 64 : 137, 3)
            ->and(extract_icc($tiff))->toBeTrue()
            ->and(hash_file('sha256', $tiff . '.icc'))->toBe(hash_file('sha256', $profile));
    }
});
