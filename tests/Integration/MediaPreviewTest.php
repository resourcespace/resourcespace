<?php

declare(strict_types=1);

use Montala\ResourceSpace\CommandPlaceholderArg;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\ResourceSpaceBootTestCase;

require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
require_once RESOURCESPACE_BASE_PATH . '/include/video_functions.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'valid_upload_paths', 'enable_thumbnail_creation_on_upload', 'offline_job_queue', 'upload_then_process',
        'ffmpeg_preview', 'ffmpeg_preview_seconds', 'ffmpeg_preview_extension', 'image_alternatives',
        'ffmpeg_preview_options', 'ffmpeg_snapshot_frames', 'ffmpeg_alternatives',
        'preview_tiles', 'preview_tiles_create_auto', 'preview_tile_size', 'preview_tile_scale_factors',
        'previews_allow_enlarge', 'preview_generate_max_file_size', 'use_error_exception', 'watermark', 'watermark_single_image',
        'icc_extraction', 'icc_preview_profile_embed', 'icc_embed_source_profile',
        'unoconv_path', 'non_image_types_generate_preview_only', 'dUseCIEColor', 'pdf_pages',
    ]);
    $GLOBALS['use_error_exception'] = true;
    $GLOBALS['valid_upload_paths'][] = RESOURCESPACE_BASE_PATH . '/tests/Fixtures/Files';
    $GLOBALS['enable_thumbnail_creation_on_upload'] = true;
    $GLOBALS['offline_job_queue'] = false;
    $GLOBALS['upload_then_process'] = false;
    $GLOBALS['image_alternatives'] = [];
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('creates document previews without altering the uploaded originals', function (
    string $extension,
) use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    $office = in_array($extension, ['docx', 'pptx', 'odt'], true);
    if ($office) {
        $bin = getenv('RS_TEST_UNOSERVER_BIN') ?: ($GLOBALS['unoconv_path'] ?? '');
        if ($bin === '') {
            $this->markTestSkipped('Set RS_TEST_UNOSERVER_BIN to the client directory of a running test Unoserver.');
        }
        $GLOBALS['unoconv_path'] = $bin;
        $GLOBALS['non_image_types_generate_preview_only'] = false;
        expect(get_utility_path('unoconvert'))->toBeString();
    } else {
        unset($GLOBALS['unoconv_path']);
    }
    if (!get_utility_path('im-convert') || ($extension !== 'txt' && !get_utility_path('ghostscript'))) {
        $this->markTestSkipped('Document previews require ImageMagick and PDF rendering requires Ghostscript.');
    }

    $directory = $fixtures->temporaryFilestore();
    $source = $directory . '/document.' . $extension;
    if ($extension !== 'txt') {
        $document = $extension === 'pdf' ? 'basic.pdf' : 'sample.' . $extension;
        expect(copy(testFixture('Documents/' . $document), $source))->toBeTrue();
    } else {
        $text = 'ResourceSpace document preview' . PHP_EOL;
        expect(file_put_contents($source, $text))->toBe(strlen($text));
    }
    $resource = $fixtures->resource(2, 0);
    expect(upload_file($resource, no_exif: true, file_path: $source, deletesource: false))->toBeTrue();

    if ($office) {
        $files = get_alternative_files($resource);
        expect($files)->toHaveCount(1)->and($files[0]['file_extension'])->toBe('pdf');
        $pdf = get_resource_path($resource, true, '', false, 'pdf', alternative: (int) $files[0]['ref']);
        expect(file_get_contents($pdf, length: 5))->toBe('%PDF-');
    }
    $original = get_resource_path($resource, true, '', false, $extension);
    $preview = get_resource_path($resource, true, 'pre', false, 'jpg');
    expect(hash_file('sha256', $original))->toBe(hash_file('sha256', $source))
        ->and($preview)->toBeFile();
    $size = getimagesize($preview);
    expect($size[2] ?? null)->toBe(IMAGETYPE_JPEG)
        ->and($size[0] ?? 0)->toBeGreaterThan(0)
        ->and($size[1] ?? 0)->toBeGreaterThan(0);
    $image = imagecreatefromjpeg($preview);
    imagetruecolortopalette($image, false, 16);
    expect(imagecolorstotal($image))->toBeGreaterThan(1);
})->with(['PDF' => 'pdf', 'plain text' => 'txt', 'DOCX' => 'docx', 'PPTX' => 'pptx', 'ODT' => 'odt']);

it('recreates a shorter playable video preview without modifying the original', function () use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    if (!get_utility_path('ffmpeg') || !get_utility_path('ffprobe')) {
        $this->markTestSkipped('Video previews require FFmpeg and FFprobe.');
    }
    $GLOBALS['ffmpeg_preview'] = true;
    $GLOBALS['ffmpeg_preview_extension'] = 'mp4';
    $GLOBALS['ffmpeg_preview_options'] = '-c:v libx264 -pix_fmt yuv420p -an -movflags +faststart';
    $GLOBALS['ffmpeg_snapshot_frames'] = 1;
    $GLOBALS['ffmpeg_preview_seconds'] = 4;
    $resource = $fixtures->resource(3, 0);
    $fixture = testFixture('Videos/short_5seconds.mp4');
    expect(upload_file($resource, no_exif: true, file_path: $fixture, deletesource: false))->toBeTrue();
    $original = get_resource_path($resource, true, '', false, 'mp4');
    $preview = get_resource_path($resource, true, 'pre', false, 'mp4');
    expect($preview)->toBeFile();
    $duration = (float) (get_video_info($preview)['streams'][0]['duration'] ?? 0);
    expect($duration)->toBeGreaterThan(3.5)->toBeLessThan(4.5);

    $GLOBALS['ffmpeg_preview_seconds'] = 2;
    $GLOBALS['ffmpeg_alternatives'] = [[
        'name' => 'Lower resolution', 'filename' => 'lower', 'extension' => 'mp4', 'lines_min' => 240,
        'params' => '-vf scale=120:-2 -c:v libx264 -pix_fmt yuv420p -an',
    ]];
    create_previews($resource, extension: 'mp4');
    expect($preview)->toBeFile();
    $duration = (float) (get_video_info($preview)['streams'][0]['duration'] ?? 0);
    expect($duration)->toBeGreaterThan(1.5)->toBeLessThan(2.5)
        ->and(hash_file('sha256', $original))->toBe(hash_file('sha256', $fixture));

    $alternatives = get_alternative_files($resource);
    expect($alternatives)->toHaveCount(1);
    $alternative = $alternatives[0];
    expect($alternative)->toMatchArray([
        'name' => 'Lower resolution', 'file_name' => 'lower.mp4', 'file_extension' => 'mp4',
    ]);
    $rendered = get_resource_path($resource, true, '', false, 'mp4', alternative: $alternative['ref']);
    $stream = get_video_info($rendered)['streams'][0];
    expect([(int) $stream['width'], (int) $stream['height']])->toBe([120, 120]);

    $user = $fixtures->user('video_sources_' . generateRandomTestID(10), 3);
    $session = generateSecureKey(32);
    ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
        's', $session, 'i', $user,
    ]);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'hide_real_filepath' => true, 'ffmpeg_preview_extension' => 'mp4',
        'video_preview_original' => false, 'session_autologout' => false,
        'videojs_resolution_selection' => [
            ['label' => 'Main', 'name' => ''], ['label' => 'Low', 'name' => 'Lower resolution'],
        ],
        'videojs_resolution_selection_default_res' => 'Main',
    ]);
    foreach (['pre' => false, 'videojs' => true] as $expected_size => $use_original) {
        $server->configure(['video_preview_original' => $use_original]);
        $view = $server->request('/pages/view.php?ref=' . $resource, headers: $server->sessionHeaders($session));
        expect($view['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $sources = (new DOMXPath($document))->query('//video/source');
        expect($sources->length)->toBe(2);
        $params = [];
        foreach ($sources as $source) {
            parse_str(parse_url($source->getAttribute('src'), PHP_URL_QUERY) ?? '', $url_params);
            $params[] = $url_params;
        }
        expect($params[0]['size'])->toBe($expected_size)
            ->and($params[1]['alternative'])->toBe((string) $alternative['ref']);
    }
});

it('writes tiles at each configured scale from the stored original', function () use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Image tiles require ImageMagick.');
    }
    $GLOBALS['preview_tiles'] = true;
    $GLOBALS['preview_tiles_create_auto'] = true;
    $GLOBALS['preview_tile_size'] = 64;
    $GLOBALS['preview_tile_scale_factors'] = [1, 2, 4];
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($resource, true, '', true, 'jpg');
    $image = imagecreatetruecolor(272, 272);
    expect($image)->toBeInstanceOf(GdImage::class);
    expect(imagejpeg($image, $original))->toBeTrue();
    create_previews($resource, extension: 'jpg', ingested: true, checksum_required: false, onlysizes: ['tiles']);

    foreach ([1, 2, 4] as $scale) {
        $source_size = 64 * $scale;
        $tile = get_resource_path($resource, true, "tile_{$scale}_0_0_{$source_size}_{$source_size}");
        expect($tile)->toBeFile();
        $size = getimagesize($tile);
        expect($size[0] ?? null)->toBe(64)->and($size[1] ?? null)->toBe(64);
    }
});

it('generates an image preview with the same aspect ratio and colour as the original', function (
    string $extension,
) use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    $convert = get_utility_path('im-convert');
    if (!$convert) {
        $this->markTestSkipped('Image preview generation requires ImageMagick.');
    }
    $GLOBALS['preview_generate_max_file_size'] = 20;
    $GLOBALS['preview_tiles'] = false;
    $GLOBALS['previews_allow_enlarge'] = true;
    if ($extension === 'eps') {
        if (!get_utility_path('ghostscript')) {
            $this->markTestSkipped('EPS previews require Ghostscript.');
        }
        $directory = $fixtures->temporaryFilestore();
    } else {
        $directory = get_temp_dir(false, 'preview-fixture-' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => rcRmdir($directory));
    }
    $source = $directory . '/source.' . $extension;
    $width = 640;
    $height = 320;
    $image = imagecreatetruecolor($width, $height);
    $colour = imagecolorallocate($image, 40, 120, 200);
    imagefill($image, 0, 0, $colour);

    if ($extension === 'tiff') {
        $png = $directory . '/conversion-source.png';
        expect(imagepng($image, $png))->toBeTrue();
        run_command("{$convert} %%SOURCE%% %%DESTINATION%%", false, [
            '%%SOURCE%%' => new CommandPlaceholderArg($png, 'is_valid_rs_path'),
            '%%DESTINATION%%' => new CommandPlaceholderArg($source, 'is_valid_rs_path'),
        ]);
    } elseif ($extension === 'svg') {
        $svg = <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" width="{$width}" height="{$height}">
                <rect width="{$width}" height="{$height}" fill="#2878c8"/>
            </svg>
            SVG;
        expect(file_put_contents($source, $svg))->toBe(strlen($svg));
    } elseif ($extension === 'eps') {
        $eps = <<<EPS
            %!PS-Adobe-3.0 EPSF-3.0
            %%BoundingBox: 0 0 {$width} {$height}
            40 255 div 120 255 div 200 255 div setrgbcolor
            0 0 {$width} {$height} rectfill
            showpage
            %%EOF
            EPS;
        expect(file_put_contents($source, $eps))->toBe(strlen($eps));
    } else {
        $save = match ($extension) {
            'jpg' => imagejpeg(...),
            'png' => imagepng(...),
            'gif' => imagegif(...),
        };
        expect($save($image, $source))->toBeTrue();
    }

    expect($source)->toBeFile();
    $ref = $fixtures->resource(1, 0);
    expect(upload_file($ref, no_exif: true, file_path: $source, deletesource: false))->toBeTrue();
    $original = get_resource_path($ref, true, '', false, $extension);
    expect($original)->toBeFile()->and(hash_file('sha256', $original))->toBe(hash_file('sha256', $source));
    $preview = get_resource_path($ref, true, 'pre', false, 'jpg');
    expect($preview)->toBeFile();
    $dimensions = getimagesize($preview);
    expect($dimensions[2])->toBe(IMAGETYPE_JPEG)
        ->and($dimensions[0] / $dimensions[1])->toEqualWithDelta(2.0, 0.02);
    $jpeg = imagecreatefromjpeg($preview);
    $pixel = imagecolorat($jpeg, (int) ($dimensions[0] / 2), (int) ($dimensions[1] / 2));
    foreach ([16 => 40, 8 => 120, 0 => 200] as $shift => $expected) {
        expect(($pixel >> $shift) & 0xFF)->toEqualWithDelta($expected, 8);
    }
})->with(['JPEG' => 'jpg', 'PNG' => 'png', 'GIF' => 'gif', 'TIFF' => 'tiff', 'SVG' => 'svg', 'EPS' => 'eps']);

it('uses original MP3 audio and creates a playable MP3 for other supported formats', function (
    string $extension,
    ?string $codec,
) use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    $ffmpeg = get_utility_path('ffmpeg');
    if (!$ffmpeg || !get_utility_path('ffprobe')) {
        $this->markTestSkipped('Audio preview generation requires FFmpeg and FFprobe.');
    }
    $directory = get_temp_dir(false, 'audio-fixture-' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($directory));
    $input = testFixture('Audio/simple_short.mp3');
    $source = $directory . '/audio.' . $extension;
    if ($codec === null) {
        expect(copy($input, $source))->toBeTrue();
    } else {
        $staged = $directory . '/input.mp3';
        expect(copy($input, $staged))->toBeTrue();
        run_command("{$ffmpeg} -v error -y -i %%INPUT%% -t 1 -vn -ac 1 -c:a {$codec} %%OUTPUT%%", false, [
            '%%INPUT%%' => new CommandPlaceholderArg($staged, 'is_valid_rs_path'),
            '%%OUTPUT%%' => new CommandPlaceholderArg($source, 'is_valid_rs_path'),
        ]);
    }
    expect($source)->toBeFile();
    $resource = $fixtures->resource(4, 0);
    expect(upload_file($resource, no_exif: true, file_path: $source, deletesource: false))->toBeTrue();

    $original = get_resource_path($resource, true, '', false, $extension);
    $playback = get_resource_path($resource, true, '', false, 'mp3');
    expect($playback)->toBeFile()
        ->and(hash_file('sha256', $original))->toBe(hash_file('sha256', $source))
        ->and($playback === $original)->toBe($extension === 'mp3');
    $info = get_video_info($playback);
    expect(array_column($info['streams'], 'codec_name'))->toContain('mp3');
    $audio = array_values(array_filter($info['streams'], static fn (array $stream): bool => $stream['codec_type'] === 'audio'));
    expect((float) $audio[0]['duration'])->toBeGreaterThan(0.5);

    $user = $fixtures->user('audio_listener_' . generateRandomTestID(10), 3);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'hide_real_filepath' => true, 'mp3_player' => true,
    ]);
    $session = $server->signInFixtureUser($user);
    $view = $server->request('/pages/view.php?ref=' . $resource, headers: $session);
    expect($view['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $sources = (new DOMXPath($document))->query('//audio[@controls]/source[@type="audio/mp3"]');
    expect($sources)->toHaveCount(1);
    $url = parse_url($sources[0]->getAttribute('src'));
    expect($url['path'])->toBe('/pages/download.php');
    parse_str($url['query'], $params);
    expect((int) $params['ref'])->toBe($resource)->and($params['ext'])->toBe('mp3');
    $stream = $server->request($url['path'] . '?' . $url['query'], headers: $session);
    expect($stream['status'])->toBe(200)
        ->and(hash('sha256', $stream['body']))->toBe(hash_file('sha256', $playback));
})->with([
    'MP3' => ['mp3', null],
    'AAC' => ['aac', 'aac'],
    'WMA' => ['wma', 'wmav2'],
    'OGG' => ['ogg', 'libvorbis'],
]);

it('writes clean previews and tiles alongside watermarked JPEG previews', function (bool $single) use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Preview generation requires ImageMagick.');
    }

    $GLOBALS['preview_tiles'] = $single;
    $GLOBALS['preview_tiles_create_auto'] = true;
    $GLOBALS['preview_tile_scale_factors'] = [1];
    // A 33 by 32 grid exceeds the converter command limit on both Unix and Windows.
    $GLOBALS['preview_tile_size'] = 8;
    $GLOBALS['previews_allow_enlarge'] = false;
    $directory = get_temp_dir(false, 'watermark-' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($directory));
    $GLOBALS['watermark'] = $directory . '/mark.png';
    $mark = imagecreatetruecolor(32, 32);
    imagefill($mark, 0, 0, imagecolorallocate($mark, 255, 0, 0));
    expect(imagepng($mark, $GLOBALS['watermark']))->toBeTrue();
    if ($single) {
        $GLOBALS['watermark_single_image'] = ['scale' => 25, 'position' => 'Center'];
    } else {
        unset($GLOBALS['watermark_single_image']);
    }

    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $source = get_resource_path($resource, true, '', true, 'jpg');
    $image = imagecreatetruecolor(260, 252);
    imagefilledrectangle($image, 128, 0, 259, 127, 0x444444);
    imagefilledrectangle($image, 0, 128, 127, 251, 0x888888);
    imagefilledrectangle($image, 128, 128, 259, 251, 0xCCCCCC);
    expect(imagejpeg($image, $source))->toBeTrue();
    $hash = hash_file('sha256', $source);
    expect(create_previews($resource, ingested: true, checksum_required: false))->toBeTrue();
    foreach (['thm', 'pre', 'scr'] as $size) {
        $plain = get_resource_path($resource, true, $size, false);
        $marked = get_resource_path($resource, true, $size, false, watermarked: true);
        expect($plain)->toBeFile()->and($marked)->toBeFile();
        $image = imagecreatefromjpeg($marked);
        $red = imagecolorat($image, intdiv(imagesx($image), 2), intdiv(imagesy($image), 2)) >> 16;
        expect($red)->toBeGreaterThan(220)
            ->and(array_slice(getimagesize($plain), 0, 2))->toBe([imagesx($image), imagesy($image)]);
        $unmarked = imagecreatefromjpeg($plain);
        expect(imagecolorat($unmarked, 0, 0))->toBe(0);
    }
    if ($single) {
        // Sample each quadrant, including partial right and bottom tiles in separate batches.
        foreach ([[0, 0, 8, 8, 0], [256, 0, 4, 8, 68], [0, 248, 8, 4, 136], [256, 248, 4, 4, 204]] as $region) {
            [$x, $y, $width, $height, $grey] = $region;
            $tile = get_resource_path($resource, true, "tile_1_{$x}_{$y}_{$width}_{$height}");
            expect($tile)->toBeFile();
            $image = imagecreatefromjpeg($tile);
            expect([imagesx($image), imagesy($image)])->toBe([$width, $height])
                ->and(imagecolorat($image, intdiv($width, 2), intdiv($height, 2)) & 255)->toEqualWithDelta($grey, 4);
        }
    }
    if (!$single) {
        $id = generateRandomTestID(10);
        $group = $fixtures->group('Watermarked viewers ' . $id, 's,g,w,f*');
        $reader = $fixtures->user('markedpreview' . $id, $group);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $headers = $server->signInFixtureUser($reader);
        foreach ([[RESOURCE_ACCESS_RESTRICTED, false, true], [RESOURCE_ACCESS_FULL, false, false], [RESOURCE_ACCESS_FULL, true, true]] as [$access, $mark_open, $marked]) {
            if ((int) get_resource_data($resource, false)['access'] !== $access) {
                expect(put_resource_data($resource, ['access' => $access]))->toBeTrue();
            }
            $server->configure([
                'baseurl' => $server->url, 'session_autologout' => false, 'hide_real_filepath' => true,
                'resource_view_use_pre' => true, 'retina_mode' => false, 'open_access_for_contributor' => false,
                'terms_download' => false, 'watermark' => $GLOBALS['watermark'], 'watermark_open' => $mark_open,
            ]);
            $view = $server->request('/pages/view.php?ref=' . $resource, headers: $headers);
            expect($view['status'])->toBe(200);
            $document = new DOMDocument();
            $document->loadHTML($view['body'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $preview = $document->getElementById('previewimage');
            expect($preview)->toBeInstanceOf(DOMElement::class);
            $url = parse_url($preview->getAttribute('src'));
            expect($url['path'])->toBe('/pages/download.php');
            parse_str($url['query'], $parameters);
            expect($parameters['size'])->toBe('pre')
                ->and((bool) ($parameters['watermarked'] ?? false))->toBe($marked);
            $image = $server->request($url['path'] . '?' . $url['query'], headers: $headers);
            $expected = get_resource_path($resource, true, 'pre', false, watermarked: $marked);
            expect($image['status'])->toBe(200)
                ->and(hash('sha256', $image['body']))->toBe(hash_file('sha256', $expected));
        }
    }
    expect(get_resource_path($resource, true, 'hpr', false))->not->toBeFile()
        ->and(get_resource_path($resource, true, 'lpr', false))->not->toBeFile()
        ->and(hash_file('sha256', $source))->toBe($hash);
})->with(['single watermark' => [true], 'tiled watermark' => [false]]);

it('renders linear RGB preview colours and honours ICC embedding', function (bool $embed, bool $keep_source) use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    $convert = get_utility_path('im-convert');
    if (!$convert) {
        $this->markTestSkipped('ICC conversion requires ImageMagick.');
    }

    $GLOBALS['icc_extraction'] = true;
    $GLOBALS['icc_preview_profile_embed'] = $embed;
    $GLOBALS['icc_embed_source_profile'] = $keep_source;
    $GLOBALS['preview_tiles'] = false;
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($resource, true, '', true, 'jpg');
    // The fixture has sRGB primaries and a linear (gamma 1.0) tone curve.
    $linear = testFixture('Images/linear-srgb.icc');
    $target = RESOURCESPACE_BASE_PATH . '/iccprofiles/' . $GLOBALS['icc_preview_profile'];
    run_command($convert . ' -size 800x600 xc:"#404040" -profile %%ICC%% %%JPEG%%', false, [
        '%%ICC%%' => new CommandPlaceholderArg($linear, 'is_file'),
        '%%JPEG%%' => new CommandPlaceholderArg($original, 'is_valid_rs_path'),
    ]);
    expect(create_previews($resource, ingested: true, checksum_required: false, onlysizes: ['pre', 'thm']))->toBeTrue();
    foreach (['pre', 'thm'] as $size) {
        $path = get_resource_path($resource, true, $size, false);
        $jpeg = imagecreatefromjpeg($path);
        $sample = imagecolorat($jpeg, 0, 0) & 255;
        // sRGB encodes linear 64/255 at approximately 137/255.
        expect($sample)->toEqualWithDelta($keep_source ? 64 : 137, 3);
        $info = [];
        getimagesize($path, $info);
        if ($embed) {
            expect(substr($info['APP2'] ?? '', 0, 14))->toBe("ICC_PROFILE\0\x01\x01")
                ->and(substr($info['APP2'], 14))->toBe(file_get_contents($keep_source ? $linear : $target));
        } else {
            expect($info['APP2'] ?? '')->not->toContain('ICC_PROFILE');
        }
    }
})->with(['convert and strip' => [false, false], 'embed converted' => [true, false], 'retain source' => [true, true]]);
