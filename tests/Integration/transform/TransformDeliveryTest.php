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
    $fixtures->preserveSystemOptions(array_column(config_option_fields('transform'), 1));
    expect($fixtures->systemOptions([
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
            $view = $server->request('/pages/view/files.php?ajax=true&modal=true&ref=' . $ref, headers: $headers);
            expect($view['status'])->toBe(200);
            $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $row = '//div[@class="resource-content-row"][.//h3[normalize-space(.)="Catalogue crop"]]';
            $link = $row . '//a[contains(@class, "icon-download")]';
            expect($xpath->evaluate('string(' . $link . '/@onclick)'))->toContain('directDownload(this.href');
            $progress = parse_url($xpath->evaluate('string(' . $link . '/@href)'));
            parse_str($progress['query'], $params);
            expect((int) $params['alternative'])->toBe((int) $alts[0]['ref']);
            expect($progress['path'])->toBe('/pages/download_progress.php');
            $loading = $server->request($progress['path'] . '?' . $progress['query'], headers: $headers);
            expect(preg_match('~document\.location\s*=\s*("[^"]+")~', $loading['body'], $match))->toBe(1);
            $download = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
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

it('rejects original-derived downloads and writes beyond the caller\'s rights', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Transform requires ImageMagick.');
    }
    $fixtures->preserveSystemOptions(array_column(config_option_fields('transform'), 1));
    expect($fixtures->systemOptions([
        'cropper_enable_alternative_files' => true,
        'cropper_transform_original' => true,
        'cropper_formatarray' => ['JPG'],
    ]))->toBeTrue();
    $id = generateRandomTestID(10);
    $original_denied = $fixtures->user(
        'cropdenied' . $id,
        $fixtures->group('Crop original denied ' . $id, 's,g,f*,X1_')
    );
    $viewer = $fixtures->user(
        'cropviewer' . $id,
        $fixtures->group('Crop viewer ' . $id, 's,g,f*')
    );
    $editor_without_upload = $fixtures->user(
        'cropedit' . $id,
        $fixtures->group('Crop editor without upload ' . $id, 's,g,e0,f*')
    );
    $alternative_denied = $fixtures->user(
        'cropalted' . $id,
        $fixtures->group('Crop alternative denied ' . $id, 's,g,e0,f*,A')
    );
    $watermarked = $fixtures->user(
        'cropmarked' . $id,
        $fixtures->group('Crop watermark ' . $id, 's,g,f*,w')
    );
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), $original))->toBeTrue()
        ->and(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
    $original_hash = hash_file('sha256', $original);
    $preview = get_resource_path($ref, true, 'pre', false, 'jpg');
    $preview_hash = hash_file('sha256', $preview);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'download_usage' => false, 'terms_download' => false]);
    $path = '/pages/transform/crop.php?ref=' . $ref;
    $save = static function (int $user, string $action) use ($server, $path, $ref): array {
        $headers = $server->signInFixtureUser($user);
        $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], '');
        return $server->request($path, [
            'ref' => $ref,
            'saveaction' => $action,
            'new_ext' => 'jpg',
            'filename' => 'Rejected crop',
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'imagetools_form'),
        ], $headers);
    };

    expect($save($original_denied, 'download')['status'])->toBe(403);
    $original_denied_page = $server->request($path, headers: $server->signInFixtureUser($original_denied));
    expect($original_denied_page['status'])->toBe(403);
    expect($save($viewer, 'alternative')['status'])->toBe(403)
        ->and(get_alternative_files($ref))->toBe([]);
    expect($save($viewer, 'preview')['status'])->toBe(403)
        ->and(hash_file('sha256', $preview))->toBe($preview_hash);
    expect($save($editor_without_upload, 'original')['status'])->toBe(403)
        ->and(hash_file('sha256', $original))->toBe($original_hash);
    expect($save($alternative_denied, 'alternative')['status'])->toBe(403)
        ->and(get_alternative_files($ref))->toBe([]);
    $server->configure([
        'watermark' => 'watermark.jpg', 'watermark_open' => true, 'terms_download' => true,
    ]);
    expect($save($watermarked, 'download')['status'])->toBe(403);
    $watermarked_page = $server->request($path, headers: $server->signInFixtureUser($watermarked));
    expect($watermarked_page['status'])->toBe(403);
});

it('initially hides Transform download controls when only edit actions are available', function () use (
    &$fixtures
): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $fixtures->preserveSystemOptions(array_column(config_option_fields('transform'), 1));
    expect($fixtures->systemOptions([
        'cropper_enable_alternative_files' => false,
        'cropper_enable_replace_slideshow' => false,
        'cropper_transform_original' => true,
    ]))->toBeTrue();
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Watermarked crop editor ' . $id, 's,g,e0,f*,w,c');
    $editor = $fixtures->user('cropmarked' . $id, $group);
    $ref = $fixtures->resource(1, 0, $editor, file_extension: 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue();
    expect(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url,
        'watermark' => 'watermark.jpg',
        'watermark_open' => true,
        'terms_download' => true,
    ]);
    $headers = $server->signInFixtureUser($editor);
    $response = $server->request(
        '/pages/transform/crop.php?ref=' . $ref,
        headers: $headers
    );
    expect($response['status'])->toBe(200);
    expect($response['body'])->toContain('imagetools_form');
    $document = new DOMDocument();
    $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->evaluate('string(//input[@name="saveaction" and @checked]/@value)'))
        ->toBe('original')
        ->and($xpath->evaluate('string(//*[@id="imagetools_download_actions"]/@style)'))
        ->toContain('display: none')
        ->and($xpath->evaluate('string(//input[@name="download"]/@onclick)'))
        ->toContain("postCrop('download', true)")
        ->and($xpath->evaluate('string(//input[@name="replace"]/@onclick)'))
        ->toContain("postCrop('original')");

    $session = (string) ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $editor], '');
    $previous_session = $GLOBALS['usersession'] ?? null;
    $previous_ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $GLOBALS['usersession'] = $session;
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    try {
        $key = download_link_generate_key($editor, $ref);
    } finally {
        $GLOBALS['usersession'] = $previous_session;
        if ($previous_ip === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $previous_ip;
        }
    }
    $path = '/pages/transform/crop.php?ref=' . $ref;
    $authorised = $server->request($path . '&dl_key=' . urlencode($key), headers: $headers);
    expect($authorised['status'])->toBe(200);
    $form = LocalTestServer::hiddenFields($authorised['body'], '//form[@id="imagetools_form"]');
    expect($form['dl_key'])->toBe($key);
    $download = [
        'saveaction' => 'download', 'new_ext' => 'jpg', 'width' => 120, 'height' => 80,
        'new_width' => 60, 'new_height' => 40, 'filename' => 'Authorised crop',
    ];
    expect($server->request($path, array_replace($form, $download, ['dl_key' => 'invalid']), $headers)['status'])
        ->toBe(403);
    expect($server->request($path, array_replace($form, $download), $headers)['status'])->toBe(302);
});

it('creates, recrops and replaces a managed slideshow image at its original sequence', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/slideshow_functions.php';
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Transform requires ImageMagick.');
    }
    $fixtures->preserveSystemOptions(array_column(config_option_fields('transform'), 1));
    expect($fixtures->systemOptions(['cropper_enable_replace_slideshow' => true]))->toBeTrue();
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
    $fixtures->preserveSystemOptions(array_column(config_option_fields('transform'), 1));
    expect($fixtures->systemOptions([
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

it('keeps image panel reloads and unsized crops aligned', function (bool $legacy) use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $user = $fixtures->user('panel' . generateRandomTestID(12), 3);
    $ref = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    $image = imagecreatetruecolor(2400, 1600);
    imagefilledrectangle($image, 1200, 0, 2399, 1599, imagecolorallocate($image, 255, 255, 255));
    expect(imagejpeg($image, $original, 100))->toBeTrue();
    expect(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
    expect(get_resource_path($ref, true, 'scr', false, 'jpg'))->toBeFile();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $settings = ['baseurl' => $server->url, 'resource_view_use_pre' => false, 'hide_real_filepath' => true];
    $server->configure($settings);
    $headers = $server->signInFixtureUser($user);
    $path = '/pages/transform/image_edit.php?ref=' . $ref;
    $page = $server->request($path, headers: $headers);
    expect($page['status'])->toBe(200)->and($page['body'])->not->toContain('tempfile=transform_');
    $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="imagetools_form"]');
    expect($form['crop_units'])->toBe('original');
    if ($legacy) {
        unset($form['crop_units']);
    }
    $save = [
        'saveaction' => 'alternative', 'filename' => 'Panel selection', 'new_ext' => 'jpg',
        'width' => $legacy ? 150 : 600, 'height' => $legacy ? 100 : 400,
        'xcoord' => $legacy ? 350 : 1400, 'ycoord' => 0,
    ];
    if (!$legacy) {
        // Format detection still works, but the actual transform cannot run without identify.
        $tools = get_temp_dir(false, 'crop-tools-' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => rcRmdir($tools));
        expect(get_utility_path('im-convert', $convert))->not->toBeFalse();
        expect(symlink($convert, $tools . '/convert'))->toBeTrue();
        $server->configure($settings + ['imagemagick_path' => $tools]);
        $failure = $server->request($path, array_replace($form, $save), $headers);
        $message = str_replace('%res', (string) $ref, $GLOBALS['lang']['error-transform-failed']);
        expect($failure['status'])->toBe(500)
            ->and($failure['body'])->toContain(escape($message))
            ->not->toContain('cropimage', 'tempfile=transform_')
            ->and(get_resource_path($ref, true, 'original_copy', false, 'jpg'))->not->toBeFile();
        $server->configure($settings + ['imagemagick_path' => $GLOBALS['imagemagick_path']]);
    }
    $reload = static function (string $actions, int $gamma = 50) use ($server, $path, $form, $headers): array {
        $response = $server->request($path, array_replace($form, [
            'reload_image' => 'true', 'tfactions' => $actions, 'gamma' => $gamma,
        ]), $headers);
        $data = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
        expect($data['message'])->toBe('SUCCESS');
        $url = parse_url($data['previewUrl']);
        $preview = $server->request($url['path'] . '?' . $url['query'], headers: $headers);
        expect($preview['status'])->toBe(200);
        return [$data['previewUrl'], ...array_slice(getimagesizefromstring($preview['body']), 0, 2)];
    };
    [$rotated, $width, $height] = $reload('r90');
    expect($rotated)->toContain('tempfile=transform_');
    if ($legacy) {
        expect([$width, $height])->toBe([400, 600]);
    } else {
        expect($height)->toBeGreaterThan(600);
        [, $flipped_width, $flipped_height] = $reload('x', 70);
        expect([$flipped_width, $flipped_height])->toBe([$height, $width]);
    }
    [$reset, $reset_width, $reset_height] = $reload('');
    if ($legacy) {
        expect(explode('&', $reset)[0])->toBe(explode('&', $rotated)[0]);
    } else {
        expect($reset)->not->toContain('tempfile=transform_');
    }
    expect([$reset_width, $reset_height])->toBe([$height, $width]);
    $saved = $server->request($path, array_replace($form, $save), $headers);
    expect($saved['status'])->toBe(200)->and($saved['body'])->toContain('resourceImagePanelComplete');
    $alts = get_alternative_files($ref);
    expect($alts)->toHaveCount(1);
    $result = imagecreatefromjpeg(get_resource_path($ref, true, '', false, 'jpg', alternative: $alts[0]['ref']));
    expect([imagesx($result), imagesy($result)])->toBe([600, 400])
        ->and(imagecolorat($result, 300, 200) & 255)->toBeGreaterThan(250);
})->with(['legacy 600px panel' => true, 'original pixel panel' => false]);
