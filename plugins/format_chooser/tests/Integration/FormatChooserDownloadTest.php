<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBootTestCase;
use Montala\ResourceSpace\CommandPlaceholderArg;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['lang']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('warns only on output for a read-only ImageMagick format in setup', function () use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    $formats = get_imagemagick_formats();
    $read_only = array_diff($formats['readable'], $formats['writable']);
    if (!$read_only) {
        $this->markTestSkipped('Requires an ImageMagick module with a reader but no writer.');
    }
    $format = reset($read_only);

    $fixtures->plugin('format_chooser');
    register_plugin_language('format_chooser');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($fixtures->user('formatadmin' . generateRandomTestID(12), 3));
    $path = '/plugins/format_chooser/pages/setup.php';
    $page = $server->request($path, headers: $headers);
    expect($page['status'])->toBe(200);
    $fields = LocalTestServer::hiddenFields($page['body'], '//form[@id="form1"]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $saved = $server->request($path, $fields + [
        'save' => '1',
        'plugin_setup_version' => plugin_setup_version('format_chooser'),
        'format_chooser_input_formats' => strtoupper($format),
        'format_chooser_output_formats' => strtoupper($format),
    ], $headers);
    expect($saved['status'])->toBe(200);
    $result = json_decode($saved['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($result['data']['message'])
        ->toBe(strip_tags(sprintf($GLOBALS['lang']['format_chooser_blocked_outputs'], $format)));
});

it('converts image downloads to configured formats and preserves original JPEG bytes', function () use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Format conversion requires ImageMagick.');
    }
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $user = $fixtures->user('formatreader' . generateRandomTestID(12), 3);
    $session = generateSecureKey(32);
    ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
        's', $session, 'i', $user,
    ]);
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original_path = get_resource_path($ref, true, '', true, 'jpg');
    $image = imagecreatetruecolor(1600, 800);
    expect($image)->toBeInstanceOf(GdImage::class);
    expect(imagejpeg($image, $original_path))->toBeTrue();
    expect(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
    $original_bytes = file_get_contents($original_path);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'terms_download' => false,
        'exiftool_write' => false, 'imagemagick_preserve_profiles' => true,
    ]);
    $headers = $server->sessionHeaders($session);
    $original_url = '/pages/download.php?' . http_build_query(['ref' => $ref, 'ext' => 'jpg']);
    $baseline = $server->request($original_url, headers: $headers);
    expect($baseline['status'])->toBe(200);
    expect(hash('sha256', $baseline['body']))->toBe(hash('sha256', $original_bytes));

    $plugin = 'format_chooser';
    $fixtures->plugin($plugin);
    $config = [
        'format_chooser_input_formats' => ['JPG', 'PNG'],
        'format_chooser_output_formats' => ['JPG', 'PNG', 'TIF', 'GIF'],
    ];
    set_plugin_config($plugin, $config);
    $with_plugin = $server->request($original_url, headers: $headers);
    expect($with_plugin['status'])->toBe(200);
    expect(hash('sha256', $with_plugin['body']))->toBe(hash('sha256', $original_bytes));

    $view_url = '/pages/view/files.php?ajax=true&modal=true&ref=' . $ref;
    $view = $server->request($view_url, headers: $headers);
    expect($view['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $formats = '//select[option[@value="JPG"] and option[@value="GIF"]]';
    expect((new DOMXPath($document))->evaluate('count(' . $formats . ')'))->toBeGreaterThan(0);

    $screen = getimagesize(get_resource_path($ref, true, 'scr', false, 'jpg'));
    expect($screen)->toBeArray();
    foreach (['jpg' => 'image/jpeg', 'png' => 'image/png', 'tif' => 'image/tiff', 'gif' => 'image/gif'] as $ext => $mime) {
        $route = '/plugins/format_chooser/pages/convert.php?' . http_build_query([
            'ref' => $ref, 'ext' => $ext, 'size' => 'scr',
        ]);
        $conversion = $server->request($route, headers: $headers);
        expect($conversion['status'])->toBe(302);
        $download = parse_url($conversion['headers']['location']);
        expect($download['path'])->toBe('/pages/download.php');
        $file = $server->request($download['path'] . '?' . $download['query'], headers: $headers);
        expect($file['status'])->toBe(200)->and($file['headers']['content-disposition'] ?? '')->toContain('.' . $ext);
        $image_info = getimagesizefromstring($file['body']);
        expect($image_info)->toBeArray();
        expect(array_slice($image_info, 0, 2))->toBe(array_slice($screen, 0, 2));
        expect($image_info['mime'])->toBe($mime);
    }

    $group = $fixtures->group('Preview only ' . generateRandomTestID(10), 's,g,f*,X1_');
    $reader = $fixtures->user('preview_' . generateRandomTestID(10), $group);
    $limited = $server->signInFixtureUser($reader);
    $convert = '/plugins/format_chooser/pages/convert.php?ref=' . $ref . '&ext=jpg';
    expect($server->request($convert, headers: $limited)['status'])->toBe(403);
    $preview = $convert . '&size=scr';
    foreach (['-1&height=50', '0&height=50', '5000&height=5000'] as $dimensions) {
        expect($server->request($preview . '&width=' . $dimensions, headers: $limited)['status'])->toBe(403);
    }
    $small = $server->request($preview . '&width=160&height=80', headers: $limited);
    expect($small['status'])->toBe(302);
    $location = parse_url($small['headers']['location']);
    $download = $server->request($location['path'] . '?' . $location['query'], headers: $limited);
    expect(array_slice(getimagesizefromstring($download['body']), 0, 2))->toBe([160, 80]);

    $config['format_chooser_input_formats'] = ['PNG'];
    set_plugin_config($plugin, $config);
    $unsupported = $server->request($view_url, headers: $headers);
    expect($unsupported['status'])->toBe(200);
    $document->loadHTML($unsupported['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->evaluate('count(' . $formats . ')'))->toBe(0.0);
    expect(hash_file('sha256', $original_path))->toBe(hash('sha256', $original_bytes));
});

it('denies a full-resolution conversion after EXIF auto-orientation', function () use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    $exiftool = get_utility_path('exiftool');
    if (!$exiftool || !get_utility_path('im-convert')) {
        $this->markTestSkipped('Orientation conversion requires ExifTool and ImageMagick.');
    }
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    $image = imagecreatetruecolor(800, 1200);
    expect(imagejpeg($image, $original))->toBeTrue();
    run_command(
        $exiftool . ' -overwrite_original -Orientation#=6 %%FILE%%',
        false,
        ['%%FILE%%' => new CommandPlaceholderArg($original, 'is_valid_rs_path')]
    );
    expect((int) get_image_orientation($original))->toBe(90);

    $fixtures->plugin('format_chooser');
    expect(set_plugin_config('format_chooser', [
        'format_chooser_input_formats' => ['JPG'],
        'format_chooser_output_formats' => ['JPG'],
    ]))->toBeTrue();
    $reader = $fixtures->user(
        'oriented_preview_' . generateRandomTestID(10),
        $fixtures->group('Oriented preview only', 's,g,f*,X1_')
    );
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'exiftool_write' => false]);
    $route = '/plugins/format_chooser/pages/convert.php?' . http_build_query([
        'ref' => $ref, 'ext' => 'jpg', 'size' => 'scr', 'width' => 1200, 'height' => 800,
    ]);
    $admin = $fixtures->user('oriented_admin_' . generateRandomTestID(10), 3);
    expect($server->request($route, headers: $server->signInFixtureUser($reader))['status'])->toBe(403);
    expect($server->request($route, headers: $server->signInFixtureUser($admin))['status'])->toBe(302);
});

it('converts mixed image originals to the selected format in a collection ZIP', function () use (&$fixtures): void {
    $fixtures->plugin('format_chooser');
    expect(set_plugin_config('format_chooser', [
        'format_chooser_input_formats' => ['JPG', 'PNG'],
        'format_chooser_output_formats' => ['GIF', 'PNG'],
    ]))->toBeTrue();
    $user = $fixtures->user('formatzip' . generateRandomTestID(12), 3);
    $collection = $fixtures->collection($user, 'Mixed image formats');
    $dimensions = [];
    foreach (['jpg' => 80, 'png' => 60] as $extension => $width) {
        $ref = $fixtures->resource(1, 0, $user, file_extension: $extension);
        $image = imagecreatetruecolor($width, 40);
        $path = get_resource_path($ref, true, '', true, $extension);
        expect($extension === 'jpg' ? imagejpeg($image, $path) : imagepng($image, $path))->toBeTrue()
            ->and(add_resource_to_collection($ref, $collection))->toBeTrue();
        $dimensions[$ref] = [$width, 40];
    }

    $directory = get_temp_dir(false, 'format-zip-' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($directory));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'tempdir' => $directory, 'collection_download' => true,
        'collection_download_original' => true, 'offline_job_queue' => false, 'terms_download' => false,
        'download_usage' => false, 'exiftool_write' => false, 'download_filename_format' => '%resource.%extension',
    ]);
    $headers = $server->signInFixtureUser($user);
    $path = '/pages/collection_download.php?collection=' . $collection;
    $form = $server->request($path, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="collection_download_form"]');
    $document = new DOMDocument();
    $document->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    foreach (['GIF', 'PNG'] as $format) {
        expect($xpath->evaluate('count(//select[@name="ext"]/option[@value="' . $format . '"])'))->toBeGreaterThan(0);
        $response = $server->request($path, [
            'submitted' => 'true', 'size' => 'original', 'tardownload' => 'off', 'ext' => $format,
        ] + $fields, $headers);
        expect($response['status'])->toBe(200)->and($response['headers']['content-type'])->toStartWith('application/zip');
        $archive = $directory . '/download.zip';
        file_put_contents($archive, $response['body']);
        $zip = new ZipArchive();
        expect($zip->open($archive))->toBeTrue();
        try {
            expect($zip->numFiles)->toBe(count($dimensions));
            foreach ($dimensions as $ref => $size) {
                $bytes = $zip->getFromName($ref . '.' . strtolower($format));
                expect($bytes)->toBeString();
                $info = getimagesizefromstring($bytes);
                expect($info['mime'])->toBe('image/' . strtolower($format))->and(array_slice($info, 0, 2))->toBe($size);
            }
        } finally {
            $zip->close();
        }
    }
});

it('converts only the watermarked rendition for restricted downloads', function () use (&$fixtures): void {
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Format conversion requires ImageMagick.');
    }
    $fixtures->plugin('format_chooser');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'watermark' => 'watermark.jpg', 'terms_download' => false, 'exiftool_write' => false,
    ]);
    $group = $fixtures->group('Watermarked ' . generateRandomTestID(10), 's,g,f*,w');
    $user = $fixtures->user('marked' . generateRandomTestID(10), $group);
    $headers = $server->signInFixtureUser($user);
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    expect(put_resource_data($ref, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
    $image = imagecreatetruecolor(512, 512);
    expect(imagejpeg($image, get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue();
    $previous = ps_value('SELECT allow_restricted AS value FROM preview_size WHERE id = ?', ['s', 'scr'], 0);
    $fixtures->onCleanup(static function () use ($previous): void {
        ps_query('UPDATE preview_size SET allow_restricted = ? WHERE id = ?', ['i', $previous, 's', 'scr']);
        clear_query_cache('schema');
    });
    ps_query('UPDATE preview_size SET allow_restricted = 1 WHERE id = ?', ['s', 'scr']);
    clear_query_cache('schema');
    $route = "/plugins/format_chooser/pages/convert.php?ref={$ref}&size=scr&ext=jpg&width=64&height=64";
    expect($server->request($route, headers: $headers)['status'])->toBe(403);

    // A white rendition makes it easy to distinguish the result from the black original.
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    expect(imagejpeg($image, get_resource_path($ref, true, 'scr', true, 'jpg', watermarked: true)))->toBeTrue();
    $response = $server->request($route, headers: $headers);
    expect($response['status'])->toBe(302);
    $location = parse_url($response['headers']['location']);
    $file = $server->request($location['path'] . '?' . $location['query'], headers: $headers);
    expect($file['status'])->toBe(200);
    $converted = imagecreatefromstring($file['body']);
    expect(imagecolorat($converted, 32, 32))->toBe(0xffffff);
});
