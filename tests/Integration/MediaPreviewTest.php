<?php

declare(strict_types=1);

use Montala\ResourceSpace\CommandPlaceholderArg;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestScript;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\ResourceSpaceBootTestCase;

require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
require_once RESOURCESPACE_BASE_PATH . '/include/video_functions.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        '_SERVER', // TCPDF sets DOCUMENT_ROOT to '/' under CLI, making later TUS paths look web-accessible.
        'valid_upload_paths', 'enable_thumbnail_creation_on_upload', 'offline_job_queue', 'upload_then_process',
        'ffmpeg_preview', 'ffmpeg_preview_seconds', 'ffmpeg_preview_extension', 'image_alternatives',
        'ffmpeg_preview_options', 'ffmpeg_snapshot_frames', 'ffmpeg_alternatives',
        'image_preview_zoom', 'preview_tiles', 'preview_tiles_create_auto',
        'preview_tile_size', 'preview_tile_scale_factors',
        'previews_allow_enlarge', 'preview_generate_max_file_size', 'use_error_exception', 'watermark', 'watermark_single_image',
        'icc_extraction', 'icc_preview_profile_embed', 'icc_embed_source_profile',
        'unoconv_path', 'non_image_types_generate_preview_only', 'dUseCIEColor', 'pdf_pages',
        'exiftool_path', 'ffmpeg_path', 'config_windows', 'hook_cache',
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

it('reads the duration of an MP4 with spaces in its filename', function (
    string $utility,
    string $disabled_path,
) use (&$fixtures): void {
    if (!get_utility_path($utility)) {
        $this->markTestSkipped("This duration check requires {$utility}.");
    }
    unset($GLOBALS[$disabled_path]);
    $file = $fixtures->temporaryFilestore() . '/five second clip.mp4';
    expect(copy(testFixture('Videos/short_5seconds.mp4'), $file))->toBeTrue()
        ->and(get_video_duration($file))->toBe(5.0);
})->with([
    'ExifTool only' => ['exiftool', 'ffmpeg_path'],
    'FFprobe only' => ['ffprobe', 'exiftool_path'],
]);

it('returns zero for unknown media durations', function () use (&$fixtures): void {
    $file = $fixtures->temporaryFilestore() . '/invalid.mp4';
    expect(get_video_duration($file))->toBe(0.0);
    file_put_contents($file, 'Invalid video');
    expect(get_ffprobe_duration($file))->toBeNull()
        ->and(get_video_duration($file))->toBe(0.0);

    $GLOBALS['exiftool_path'] = __DIR__;
    $GLOBALS['ffmpeg_path'] = __DIR__;
    expect(get_video_duration(testFixture('Videos/short_5seconds.mp4')))->toBe(0.0);
});

it('generates the first snapshot for a one-frame FLV with zero duration', function () use (&$fixtures): void {
    if (!get_utility_path('ffmpeg', $ffmpeg) || !get_utility_path('ffprobe') || !get_utility_path('im-convert')) {
        $this->markTestSkipped('Video snapshots require FFmpeg, FFprobe and ImageMagick.');
    }
    $GLOBALS['ffmpeg_preview'] = false;
    $GLOBALS['ffmpeg_snapshot_frames'] = 2;
    $resource = $fixtures->resource(3, 0, file_extension: 'flv');
    $original = get_resource_path($resource, true, '', true, 'flv');

    // A non-seekable output leaves the FLV duration header at zero.
    $video = (new Symfony\Component\Process\Process([
        $ffmpeg, '-v', 'error', '-f', 'lavfi', '-i', 'color=s=128x96', '-frames:v', '1', '-f', 'flv', 'pipe:1',
    ]))->mustRun()->getOutput();
    expect(file_put_contents($original, $video))->toBeGreaterThan(0)
        ->and(get_ffprobe_duration($original))->toBe(0.0);

    create_previews($resource, extension: 'flv');
    $snapshots = get_video_snapshots($resource, true);
    expect($snapshots)->toHaveCount(1)
        ->and(getimagesize($snapshots[1])[2])->toBe(IMAGETYPE_JPEG);
});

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
        $view = $server->request(
            '/pages/view.php?ref=' . $resource,
            headers: [...$server->sessionHeaders($session), 'X-Modal-Request: 1']
        );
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

it('recreates collection tiles with the preview colours and original crop positions', function (
    bool $override,
) use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    $convert = get_utility_path('im-convert');
    if (!$convert) {
        $this->markTestSkipped('Image tiles require ImageMagick.');
    }
    $settings = [
        'image_preview_zoom' => true, 'preview_tiles' => true, 'preview_tiles_create_auto' => true,
        'preview_tile_size' => 64, 'preview_tile_scale_factors' => [1, 2, 4],
        'icc_extraction' => true, 'icc_preview_profile_embed' => false, 'icc_embed_source_profile' => false,
    ];
    foreach ($settings as $key => $value) {
        $GLOBALS[$key] = $value;
    }
    $collection = $fixtures->collection($GLOBALS['userref'], 'Tile recreation');
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    expect(put_resource_data($ref, ['no_file' => 0]))->toBeTrue();
    expect(add_resource_to_collection($ref, $collection))->toBeTrue();
    $original = get_resource_path($ref, true, '', true, 'jpg');
    // Distinct colours in each quadrant, with partial tiles along two edges.
    run_command($convert . ' -size 289x213 xc:"#404080"'
        . ' -fill "#804040" -draw "rectangle 128,0 288,127"'
        . ' -fill "#408040" -draw "rectangle 0,128 127,212"'
        . ' -fill "#808040" -draw "rectangle 128,128 288,212"'
        . ' -profile %%ICC%% %%JPEG%%', false, [
            '%%ICC%%' => new CommandPlaceholderArg(testFixture('Images/linear-srgb.icc'), 'is_file'),
            '%%JPEG%%' => new CommandPlaceholderArg($original, 'is_valid_rs_path'),
        ]);
    expect(create_previews($ref, ingested: true, checksum_required: false))->toBeTrue();
    $preview = get_resource_path($ref, true, 'pre', false);
    $hash = hash_file('sha256', $preview);
    $image = imagecreatefromjpeg($preview);
    $tiles = [];
    foreach ([1, 2, 4] as $scale) {
        foreach (compute_tiles_at_scale_factor($scale, 289, 213) as $region) {
            $path = get_resource_path($ref, true, $region['id'], false);
            expect($path)->toBeFile();
            $tiles[] = [$path, $scale, $region];
            unlink($path);
        }
    }
    if ($override) {
        // The CLI must honour the same type-specific ICC and tile settings as an upload.
        $previous = ps_value('SELECT config_options AS value FROM resource_type WHERE ref = ?', ['i', 1], '');
        $fixtures->onCleanup(static fn () => save_resource_type(1, ['config_options' => $previous]));
        $code = '$icc_extraction = true; $preview_tile_size = 64;';
        expect(save_resource_type(1, ['config_options' => '//SIG' . sign_code($code) . "\n" . $code]))->toBeTrue();
        $settings['preview_tile_size'] = 128;
        $settings['icc_extraction'] = false;
    }
    $output = LocalTestScript::run('batch/recreate_previews.php', $settings, [
        'collection', (string) $collection, 'sizes', 'tiles',
    ]);
    expect($output)->toContain("Recreating previews for resource #$ref", 'completed')
        ->and(hash_file('sha256', $preview))->toBe($hash);
    foreach ($tiles as [$path, $scale, $region]) {
        expect($path)->toBeFile();
        $tile = imagecreatefromjpeg($path);
        $width = (int) ceil($region['w'] / $scale);
        $height = (int) ceil($region['h'] / $scale);
        expect([imagesx($tile), imagesy($tile)])->toBe([$width, $height]);
        $x = intdiv($width, 4);
        $y = intdiv($height, 4);
        $expected = imagecolorat($image, $region['x'] + $x * $scale, $region['y'] + $y * $scale);
        $actual = imagecolorat($tile, $x, $y);
        foreach ([0, 8, 16] as $shift) {
            expect(($actual >> $shift) & 255)->toEqualWithDelta(($expected >> $shift) & 255, 5);
        }
    }
})->with(['global settings' => [false], 'resource type settings' => [true]]);

it('splits Windows preview commands enlarged by a plugin and reloads the source', function () use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    $convert = get_utility_path('im-convert');
    if (!$convert) {
        $this->markTestSkipped('Preview batches require ImageMagick.');
    }
    $directory = $fixtures->temporaryFilestore();
    $source = $convert . ' -size 64x64 xc:red -write mpr:source +delete';
    $outputs = [];
    $parts = [];
    foreach ([32, 16, 8, 4] as $index => $size) {
        $path = "$directory/preview $size.jpg";
        $outputs[] = $path;
        $input = $index === 0 ? 'mpr:source' : 'mpr:preview';
        $cache = $index === 0 ? ' -write mpr:preview' : '';
        $part = ' "(" ' . $input . " -resize {$size}x{$size}$cache -write %%OUT%% " . '")" +delete';
        $parts[] = escape_command_args($part, [
            '%%OUT%%' => new CommandPlaceholderArg($path, 'is_valid_rs_path'),
        ]);
    }
    // Resolve the native executable first, then exercise the Windows limit on any host.
    $GLOBALS['config_windows'] = true;
    $lengths = [];
    $padding = 8192 - strlen($source . implode('', $parts) . ' xc:none null:');
    $GLOBALS['hook_cache']['modify_mpr_command|' . $GLOBALS['pagename']] = [
        static function (string $command) use (&$lengths, &$padding): string {
            $command .= str_repeat(' ', $padding);
            $lengths[] = strlen($command);
            return $command;
        },
    ];
    expect(run_preview_batch($source, $parts, $outputs, 1, 'jpg', []))->toBeTrue()
        ->and($lengths)->toHaveCount(3)
        ->and($lengths[0])->toBe(8192)
        ->and(max(array_slice($lengths, 1)))->toBeLessThanOrEqual(8191);
    foreach ($outputs as $index => $path) {
        expect(getimagesize($path)[0])->toBe(32 >> $index);
    }
    $padding = 8192;
    expect(run_preview_batch($source, [$parts[0]], [$outputs[0]], 1, 'jpg', []))->toBeFalse();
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
    $view = $server->request('/pages/view.php?ref=' . $resource, headers: [...$session, 'X-Modal-Request: 1']);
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
        $previous = ps_value('SELECT pull_images AS value FROM resource_type WHERE ref = ?', ['i', 2], 0);
        $fixtures->onCleanup(static fn () => save_resource_type(2, ['pull_images' => $previous]));
        expect(save_resource_type(2, ['pull_images' => true]))->toBeTrue();
        $parent = $fixtures->resource(2, 0);
        expect(update_related_resource($parent, $resource))->toBeTrue();
        foreach ([[RESOURCE_ACCESS_RESTRICTED, false, true], [RESOURCE_ACCESS_FULL, false, false], [RESOURCE_ACCESS_FULL, true, true]] as [$access, $mark_open, $marked]) {
            if ((int) get_resource_data($resource, false)['access'] !== $access) {
                expect(put_resource_data($resource, ['access' => $access]))->toBeTrue();
            }
            $server->configure([
                'baseurl' => $server->url, 'session_autologout' => false, 'hide_real_filepath' => true,
                'resource_view_use_pre' => true, 'retina_mode' => false, 'open_access_for_contributor' => false,
                'terms_download' => false, 'watermark' => $GLOBALS['watermark'], 'watermark_open' => $mark_open,
            ]);
            // Both the related card and the pulled image must respect the source's watermark policy.
            $views = [
                ["view.php?ref=$resource", '//div[@class="preview-image-container"]/img', 'pre'],
                ["view.php?ref=$parent", '//div[@class="preview-image-container"]//img', 'pre'],
                ["view/relations.php?ref=$parent", '//*[contains(@class,"resource-related-grid")]//img', 'thm'],
            ];
            foreach ($views as [$path, $selector, $size]) {
                $view = $server->request('/pages/' . $path, headers: [...$headers, 'X-Modal-Request: 1']);
                expect($view['status'])->toBe(200);
                $document = new DOMDocument();
                $document->loadHTML($view['body'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                $preview = (new DOMXPath($document))->query($selector)->item(0);
                expect($preview)->toBeInstanceOf(DOMElement::class);
                expect($preview->hasAttribute('data-preview-placeholder'))->toBe(!$marked, $path);
                $url = parse_url($preview->getAttribute('src'));
                expect($url['path'])->toBe('/pages/download.php');
                parse_str($url['query'], $parameters);
                expect($parameters['size'])->toBe($size)
                    ->and((bool) ($parameters['watermarked'] ?? false))->toBe($marked);
                $image = $server->request($url['path'] . '?' . $url['query'], headers: $headers);
                $expected = get_resource_path($resource, true, $size, false, watermarked: $marked);
                expect($image['status'])->toBe(200)
                    ->and(hash('sha256', $image['body']))->toBe(hash_file('sha256', $expected));
            }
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
    $GLOBALS['preview_tiles'] = true;
    $GLOBALS['preview_tiles_create_auto'] = true;
    $GLOBALS['preview_tile_size'] = 400;
    $GLOBALS['preview_tile_scale_factors'] = [1, 2];
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($resource, true, '', true, 'jpg');
    // The fixture has sRGB primaries and a linear (gamma 1.0) tone curve.
    $linear = testFixture('Images/linear-srgb.icc');
    $target = RESOURCESPACE_BASE_PATH . '/iccprofiles/' . $GLOBALS['icc_preview_profile'];
    run_command($convert . ' -size 800x600 xc:"#404040" -profile %%ICC%% %%JPEG%%', false, [
        '%%ICC%%' => new CommandPlaceholderArg($linear, 'is_file'),
        '%%JPEG%%' => new CommandPlaceholderArg($original, 'is_valid_rs_path'),
    ]);
    $sizes = ['pre', 'thm', 'tiles'];
    expect(create_previews($resource, ingested: true, checksum_required: false, onlysizes: $sizes))->toBeTrue();
    foreach (['pre', 'thm', 'tile_1_400_400_400_200', 'tile_2_0_0_800_600'] as $size) {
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

it('limits restricted document pages to permitted viewers and watermarked previews', function () use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    if (!get_utility_path('im-convert') || !get_utility_path('ghostscript')) {
        $this->markTestSkipped('Document previews require ImageMagick and Ghostscript.');
    }

    $directory = $fixtures->temporaryFilestore();
    $GLOBALS['watermark'] = RESOURCESPACE_BASE_PATH . '/gfx/watermark.png';
    $GLOBALS['pdf_pages'] = 2;
    $pdf = new TCPDF();
    foreach (['First', 'Second'] as $text) {
        $pdf->AddPage();
        $pdf->Write(10, $text);
    }
    $source = $directory . '/pages.pdf';
    $pdf->Output($source, 'F');
    $ref = $fixtures->resource(2, 0);
    expect(upload_file($ref, no_exif: true, file_path: $source, deletesource: false))->toBeTrue()
        ->and(put_resource_data($ref, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
    $marked = get_resource_path($ref, true, 'pre', false, page: 2, watermarked: true);
    $plain = get_resource_path($ref, true, 'pre', false, page: 2);
    expect($marked)->toBeFile()->and($plain)->toBeFile()
        ->and(hash_file('sha256', $marked))->not->toBe(hash_file('sha256', $plain));

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'storagedir' => $directory, 'hide_real_filepath' => true,
        'session_autologout' => false, 'terms_download' => false,
        'watermark' => 'gfx/watermark.png', 'open_access_for_contributor' => false,
    ]);
    $id = generateRandomTestID(10);
    $group = $fixtures->group("Document readers $id", 's,g,q,f*,w');
    $other = $fixtures->group("Other readers $id", 's,g,q,f*');
    $reader = $server->signInFixtureUser($fixtures->user("reader$id", $group));
    $second = $server->signInFixtureUser($fixtures->user("other$id", $other));
    $admin = $fixtures->user("admin$id", 3);
    $headers = $server->signInFixtureUser($admin);
    $option = 'restricted_document_page_previews';
    $system = '/pages/admin/admin_system_config.php?section=SystemConfigResourceViewSection';
    $group_url = "/pages/admin/admin_group_config_edit.php?ref=$group";
    $form = $server->request($system, headers: $headers);
    $token = LocalTestServer::hiddenFields($form['body'], '//form[@id="SearchSystemPages"]');
    $save = static function (string $url) use ($server, $headers, $option, $token): void {
        expect($server->request($url, headers: $headers)['body'])->toContain('id="' . $option . '"');
        $response = $server->request($url, $token + [
            'ajax' => 'true', 'autosave' => 'true', 'autosave_option_name' => $option, 'autosave_option_value' => '1',
        ], $headers);
        expect(json_decode($response['body'], true)['success'])->toBeTrue();
    };
    $check = static function (array $user, int $pages, string $key = '') use ($server, $ref): void {
        $query = "?ref=$ref&k=$key";
        $view = $server->request('/pages/view.php' . $query . '&ajax=true&modal=true', headers: $user);
        $preview = $server->request('/pages/preview.php' . $query, headers: $user);
        expect($view['status'])->toBe(200)->and($preview['status'])->toBe(200)
            ->and(substr_count($view['body'], 'data-lightbox="resource-toolbar-' . $ref . '"'))->toBe($pages)
            ->and(str_contains($preview['body'], 'PDFnav pageNext'))->toBe($pages > 1);
    };
    $download = "/pages/download.php?ref=$ref&page=2&ext=jpg&size=pre";
    $check($reader, 1);
    expect($server->request($download, headers: $reader)['body'])->not->toBe(file_get_contents($marked));
    $save($group_url);
    $check($reader, 2);
    $check($second, 1);
    expect(hash('sha256', $server->request($download, headers: $reader)['body']))->toBe(hash_file('sha256', $marked))
        ->and($server->request("/pages/download.php?ref=$ref&ext=pdf", headers: $reader)['body'])->not->toStartWith('%PDF');
    $fixtures->onCleanup(static fn() => delete_config_option([], $option));
    $save($system);
    $check($second, 2);
    expect(hash('sha256', $server->request($download, headers: $second)['body']))->toBe(hash_file('sha256', $plain));
    $key = generate_resource_access_key($ref, $admin, RESOURCE_ACCESS_RESTRICTED, '', '');
    expect($key)->toBeString()->not->toBeEmpty();
    $fixtures->onCleanup(static fn() => delete_resource_access_key($ref, $key));
    $check($server->sessionHeaders(''), 1, $key);
    expect($server->request($download . '&k=' . $key, headers: $server->sessionHeaders(''))['body'])
        ->not->toBe(file_get_contents($plain));
    $alt = add_alternative_file($ref, 'Document', '', 'pages.pdf', 'pdf');
    $alt_page = get_resource_path($ref, true, 'pre', true, page: 2, alternative: $alt);
    expect(copy($plain, $alt_page))->toBeTrue()
        ->and($server->request($download . '&alternative=' . $alt, headers: $second)['body'])
        ->not->toBe(file_get_contents($plain));

    $blocked = $fixtures->group("No preview $id", 's,g,q,f*,X2_pre,w');
    $screen = $server->signInFixtureUser($fixtures->user("screen$id", $blocked));
    $previous = ps_value('SELECT allow_restricted AS value FROM preview_size WHERE id = ?', ['s', 'scr'], 0);
    $set_screen = static function (int $value): void {
        ps_query('UPDATE preview_size SET allow_restricted = ? WHERE id = ?', ['i', $value, 's', 'scr']);
        clear_query_cache('schema');
    };
    $fixtures->onCleanup(static fn () => $set_screen((int) $previous));
    $set_screen(0);
    $server->configure(['hide_real_filepath' => false]);
    $check($screen, 0);
    expect($server->request($download, headers: $screen)['body'])->not->toBe(file_get_contents($marked));
    $preview_url = "/pages/preview.php?ref=$ref";
    $denied = $server->request($preview_url, headers: $screen)['body'];
    expect($denied)->toContain('gfx/no_preview/default.png')->not->toContain('<option value="2"');

    foreach ([1, 2] as $number) {
        $path = get_resource_path($ref, true, 'scr', true, page: $number, watermarked: true);
        if (!is_file($path)) {
            expect(copy($marked, $path))->toBeTrue();
        }
    }
    $set_screen(1);
    $check($screen, 2);
    foreach ([1, 2] as $number) {
        $image = get_resource_path($ref, true, 'scr', false, page: $number, watermarked: true);
        $body = $server->request($preview_url . '&page=' . $number, headers: $screen)['body'];
        expect($body)->toContain('<option value="2"', basename($image))->not->toContain('gfx/no_preview/default.png');
    }
});

it('copies an authorised JPEG from the selected resource or its alternative', function () use (&$fixtures): void {
    $fixtures->temporaryFilestore();
    $destination = $fixtures->resource(1, 0, file_extension: 'jpg');
    $source = $fixtures->resource(1, 0, file_extension: 'jpg');
    $alt = add_alternative_file($source, 'Alternate', '', 'blue.jpg', 'jpg');
    $image = imagecreatetruecolor(960, 640);
    foreach ([[$destination, -1, 1], [$source, -1, 0], [$source, $alt, 2]] as [$ref, $alternative, $channel]) {
        $path = get_resource_path($ref, true, '', true, 'jpg', alternative: $alternative);
        $rgb = [0, 0, 0];
        $rgb[$channel] = 255;
        imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));
        expect(imagejpeg($image, $path))->toBeTrue();
    }

    $preview = get_resource_path($destination, true, 'pre', false, 'jpg');
    foreach ([-1 => 'red', $alt => 'blue'] as $alternative => $colour) {
        expect(replace_preview_from_resource($destination, $source, $alternative))->toBeTrue();
        $result = imagecreatefromjpeg($preview);
        expect(imagecolorsforindex($result, imagecolorat($result, 10, 10))[$colour])->toBeGreaterThan(220);
    }
    $document = $fixtures->resource(2, 0, file_extension: 'pdf');
    $hpr = get_resource_path($document, true, 'hpr', true, 'jpg');
    expect(copy(get_resource_path($source, true, '', false, 'jpg'), $hpr))->toBeTrue()
        ->and(replace_preview_from_resource($destination, $document, -1))->toBeTrue();
    $result = imagecreatefromjpeg($preview);
    expect(imagecolorsforindex($result, imagecolorat($result, 10, 10))['red'])->toBeGreaterThan(220);
    $before = hash_file('sha256', $preview);
    expect(replace_preview_from_resource($destination, $destination, $alt))->toBeFalse();
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Preview editors ' . $id, 's,g,c,e0,f*,X1_,X1_hpr');
    setup_user(get_user($fixtures->user('preview' . $id, $group)));
    expect(get_edit_access($destination))->toBeTrue()
        ->and(replace_preview_from_resource($destination, $source, -1))->toBeFalse()
        ->and(hash_file('sha256', $preview))->toBe($before);
});

it('checks video updates by resource type even after failed recreation', function () use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    if (!get_utility_path('ffmpeg') || !get_utility_path('ffprobe')) {
        $this->markTestSkipped('Video updates require FFmpeg and FFprobe.');
    }
    $previous = ps_value('SELECT config_options AS value FROM resource_type WHERE ref = ?', ['i', 3], '');
    $fixtures->onCleanup(static fn () => save_resource_type(3, ['config_options' => $previous]));
    $code = '$ffmpeg_preview_extension = "mp4"; $ffmpeg_supported_extensions = ["mp4"];';
    expect(save_resource_type(3, ['config_options' => '//SIG' . sign_code($code) . "\n" . $code]))->toBeTrue();
    $settings = [
        'ffmpeg_preview' => true, 'ffmpeg_preview_extension' => 'flv', 'ffmpeg_supported_extensions' => ['webm'],
        'ffmpeg_preview_options' => '-c:v libx264 -pix_fmt yuv420p -an -movflags +faststart',
        'ffmpeg_snapshot_frames' => 1, 'ffmpeg_preview_seconds' => 2, 'offline_job_queue' => false,
    ];
    $collection = $fixtures->collection($GLOBALS['userref'], 'Mixed video settings');
    $video = $fixtures->resource(3, 0, file_extension: 'mp4');
    $missing = $fixtures->resource(3, 0, file_extension: 'mp4');
    $other = $fixtures->resource(1, 0, file_extension: 'webm');
    foreach ([$video, $missing, $other] as $ref) {
        expect(put_resource_data($ref, ['no_file' => 0]))->toBeTrue();
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
    }
    $path = get_resource_path($video, true, '', true, 'mp4');
    expect(copy(testFixture('Videos/short_5seconds.mp4'), $path))->toBeTrue();
    file_put_contents(get_resource_path($video, true, 'pre', true, 'flv'), 'Legacy preview');
    file_put_contents(get_resource_path($other, true, 'pre', true, 'flv'), 'Current preview');
    $script = 'batch/recreate_previews.php';
    $output = LocalTestScript::run($script, $settings, ['resource', (string) $video, (string) $other, '-videoupdate']);
    $preview = get_resource_path($video, true, 'pre', false, 'mp4');
    expect($output)->toContain(
        "Recreating previews for resource #$video",
        "Recreating previews for resource #$missing",
        'FAILED - skipping',
        "Checking for video preview of resource #$other........already exists, skipping"
    )->and($preview)->toBeFile();
    $hash = hash_file('sha256', $preview);
    $output = LocalTestScript::run($script, $settings, ['collection', (string) $collection, '-videoupdate']);
    expect($output)->toContain("Checking for video preview of resource #$video........already exists, skipping")
        ->not->toContain("Recreating previews for resource #$video...", "Recreating previews for resource #$other...")
        ->and(hash_file('sha256', $preview))->toBe($hash);
});
