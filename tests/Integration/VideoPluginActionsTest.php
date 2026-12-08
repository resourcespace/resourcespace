<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/plugins/video_bookend/hooks/view.php';
require_once RESOURCESPACE_BASE_PATH . '/plugins/video_splice/hooks/view.php';
require_once RESOURCESPACE_BASE_PATH . '/plugins/video_tracks/hooks/view.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'resource', 'ref', 'access', 'lang', 'urlparams', 'userpermissions', 'videosplice_allowed_extensions',
        'video_tracks_allow_original_custom_formats', 'video_tracks_permitted_video_extensions',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('renders the Trim action for configured extensions and users that can trim the source', function () use (&$fixtures): void {
    $fixtures->plugin('video_splice');
    register_plugin_language('video_splice');
    expect(set_plugin_config('video_splice', ['videosplice_allowed_extensions' => ['mp4', 'mov']]))->toBeTrue();
    $GLOBALS['videosplice_allowed_extensions'] = get_plugin_config('video_splice')['videosplice_allowed_extensions'];
    $GLOBALS['access'] = RESOURCE_ACCESS_FULL;
    foreach (['mp4' => true, 'mov' => true, 'avi' => false] as $extension => $visible) {
        $ref = $fixtures->resource(3, 0, file_extension: $extension);
        $GLOBALS['resource'] = get_resource_data($ref, false);
        $GLOBALS['urlparams'] = ['ref' => $ref, 'search' => '!list' . $ref];
        $output = cast_echo_to_string(HookVideo_spliceViewAfterresourceactions(...));
        expect(str_contains($output, 'plugins/video_splice/pages/trim.php?ref=' . $ref))->toBe($visible);
    }

    $resource = $fixtures->resource(3, 0, file_extension: 'mp4');
    $GLOBALS['resource'] = get_resource_data($resource, false);
    $GLOBALS['userpermissions'] = ['s', 'g', 'A'];
    $GLOBALS['access'] = RESOURCE_ACCESS_RESTRICTED;
    expect(cast_echo_to_string(HookVideo_spliceViewAfterresourceactions(...)))->toBeEmpty();
});

it('detects a real video before offering the Bookend action', function () use (&$fixtures): void {
    register_plugin_language('video_bookend');
    $resource = $fixtures->resource(3, 0, file_extension: 'mp4');
    $original = get_resource_path($resource, true, '', true, 'mp4');
    $GLOBALS['ref'] = $resource;
    $GLOBALS['resource'] = get_resource_data($resource, false);
    $GLOBALS['resource']['has_image'] = RESOURCE_PREVIEWS_ALL;
    $GLOBALS['access'] = RESOURCE_ACCESS_FULL;

    $action = static fn (): string => trim(cast_echo_to_string(HookVideo_bookendViewAfterresourceactions(...)));
    expect($action())->toBeEmpty();
    expect(copy(testFixture('Images/image_1.jpg'), $original))->toBeTrue()
        ->and($action())->toBeEmpty();
    expect(copy(testFixture('Videos/short_5seconds.mp4'), $original))->toBeTrue()
        ->and($action())->toContain('plugins/video_bookend/pages/bookend.php?ref=' . $resource);
    $GLOBALS['access'] = RESOURCE_ACCESS_RESTRICTED;
    expect($action())->toBeEmpty();
});

it('renders original video conversion only when configured, permitted and open', function () use (&$fixtures): void {
    register_plugin_language('video_tracks');
    $GLOBALS['video_tracks_permitted_video_extensions'] = ['mp4', 'mov'];
    $video = $fixtures->resource(3, 0, file_extension: 'mp4');
    $unsupported = $fixtures->resource(3, 0, file_extension: 'mkv');
    $render = static fn (int $ref, int $access): string => trim(cast_echo_to_string(
        HookVideo_tracksViewAdditionalresourcetools2(...),
        [get_resource_data($ref, false), $access]
    ));

    $GLOBALS['video_tracks_allow_original_custom_formats'] = false;
    expect($render($video, RESOURCE_ACCESS_FULL))->toBeEmpty();
    $GLOBALS['video_tracks_allow_original_custom_formats'] = true;
    expect($render($video, RESOURCE_ACCESS_FULL))->toContain(
        'plugins/video_tracks/pages/create_video.php?ref=' . $video,
        'for_original=true'
    );
    expect($render($unsupported, RESOURCE_ACCESS_FULL))->toBeEmpty()
        ->and($render($video, RESOURCE_ACCESS_RESTRICTED))->toBeEmpty();
});

it('generates both video containers as downloads and named alternative files', function () use (&$fixtures): void {
    if (!get_utility_path('ffmpeg') || !get_utility_path('ffprobe')) {
        $this->markTestSkipped('Video track conversion requires FFmpeg and ffprobe.');
    }
    $fixtures->plugin('video_tracks');
    $formats = [
        'MP4 copy' => ['command' => '-c copy -f mp4', 'extension' => 'mp4'],
        'Matroska copy' => ['command' => '-c copy -f matroska', 'extension' => 'mkv'],
    ];
    expect(set_plugin_config('video_tracks', [
        'video_tracks_allow_original_custom_formats' => true, 'video_tracks_output_formats' => $formats,
    ]))->toBeTrue();
    $user = $fixtures->user('videotracks' . generateRandomTestID(12), 3);
    $ref = $fixtures->resource(3, 0, $user, file_extension: 'mp4');
    $source = testFixture('Videos/short_5seconds.mp4');
    $original = get_resource_path($ref, true, '', true, 'mp4');
    expect(copy($source, $original))->toBeTrue();
    $errors = [];
    expect(update_field($ref, $GLOBALS['filename_field'], 'sample.mp4', $errors))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'offline_job_queue' => false,
        'alternative_file_previews' => false,
    ]);
    expect(put_resource_data($ref, ['no_file' => 0]))->toBeTrue();
    $headers = $server->signInFixtureUser($user);
    $path = '/plugins/video_tracks/pages/create_video.php?ref=' . $ref . '&for_original=true';
    $form = $server->request($path, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="video_tracks_create_form"]');
    expect($fields)->toHaveKeys(['ref', 'generate', $GLOBALS['CSRF_token_identifier']]);
    foreach ($formats as $label => $format) {
        expect($form['body'])->toContain(escape($label));
        $description = 'Screening copy in ' . $label;
        foreach (['video_track_download', 'video_track_save_alt'] as $action) {
            $response = $server->request($path, $fields + [
                'video_track_format' => $label, $action => 'yes', 'video_track_alt_desc' => $description,
            ], $headers);
            expect($response['status'])->toBe(200);
            if ($action === 'video_track_download') {
                expect($response['headers']['content-disposition'] ?? '')->toContain('attachment', '.' . $format['extension']);
                $bytes = $response['body'];
            } else {
                $alternatives = array_column(get_alternative_files($ref), null, 'name');
                expect($alternatives)->toHaveKey($label);
                $alternative = $alternatives[$label];
                expect($alternative['description'])->toBe($description)
                    ->and($alternative['file_extension'])->toBe($format['extension']);
                $bytes = file_get_contents(get_resource_path($ref, true, '', false, $format['extension'], alternative: $alternative['ref']));
                expect((int) $alternative['file_size'])->toBe(strlen($bytes));
            }
            if ($format['extension'] === 'mp4') {
                expect(substr($bytes, 4, 4))->toBe('ftyp');
            } else {
                expect(bin2hex(substr($bytes, 0, 4)))->toBe('1a45dfa3');
            }
        }
    }
    expect(get_alternative_files($ref))->toHaveCount(2)
        ->and(hash_file('sha256', $original))->toBe(hash_file('sha256', $source));
    $view = $server->request('/pages/view.php?ref=' . $ref, headers: $headers);
    expect($view['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    foreach (get_alternative_files($ref) as $alternative) {
        $row = '//tr[@id="alt_file_preview_' . (int) $alternative['ref'] . '"]';
        $text = $row . '//div[@class="AlternativeFileText"]';
        expect($xpath->evaluate('string(' . $text . '/h2)'))->toBe($alternative['name'])
            ->and($xpath->evaluate('string(' . $text . '/p[1])'))->toBe($alternative['description']);
    }
});

/** Read the dominant RGB channel of a frame from one of the solid-colour test videos. */
$dominant_channel = static function (string $file, float $second): int {
    $process = new Symfony\Component\Process\Process([
        'ffmpeg', '-v', 'error', '-ss', (string) $second, '-i', $file, '-vf', 'scale=1:1',
        '-frames:v', '1', '-f', 'rawvideo', '-pix_fmt', 'rgb24', 'pipe:1',
    ]);
    $process->mustRun();
    $bytes = $process->getOutput();
    expect(strlen($bytes))->toBe(3);
    $channels = array_values(unpack('C3', $bytes));
    expect(max($channels) - min($channels))->toBeGreaterThan(80);
    return array_search(max($channels), $channels, true);
};

it('uses the selected alternative images for the opening and closing frames of a bookended download', function () use (
    &$fixtures,
    $dominant_channel,
): void {
    $fixtures->plugin('video_bookend');
    expect(set_plugin_config('video_bookend', ['video_bookend_seconds' => 1]))->toBeTrue();
    $user = $fixtures->user('bookends' . generateRandomTestID(12), 3);
    $ref = $fixtures->resource(3, 0, $user, file_extension: 'mp4');
    $original = get_resource_path($ref, true, '', true, 'mp4');
    (new Symfony\Component\Process\Process([
        'ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=blue:s=128x96:r=25:d=1',
        '-c:v', 'libx264', '-pix_fmt', 'yuv420p', $original,
    ]))->mustRun();
    expect(copy($original, get_resource_path($ref, true, 'pre', true, 'mp4')))->toBeTrue();
    $images = [];
    foreach (['opening' => [255, 0, 0], 'closing' => [0, 255, 0]] as $name => $rgb) {
        $alt = add_alternative_file($ref, $name, '', $name . '.jpg', 'jpg');
        $image = imagecreatetruecolor(128, 96);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));
        expect(imagejpeg($image, get_resource_path($ref, true, '', true, 'jpg', alternative: $alt)))->toBeTrue();
        $images[] = $alt;
    }
    $directory = get_temp_dir(false, 'bookend-' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($directory));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'tempdir' => $directory, 'ffmpeg_preview_extension' => 'mp4',
    ]);
    $headers = $server->signInFixtureUser($user);
    $path = '/plugins/video_bookend/pages/bookend.php?ref=' . $ref;
    $form = $server->request($path, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[.//select[@name="image1"]]');
    $video = $server->request($path, ['image1' => $images[0], 'image2' => $images[1], 'submit' => '1'] + $fields, $headers);
    expect($video['status'])->toBe(200)->and($video['headers']['content-type'] ?? '')->toBe('video/mp4');
    $download = $directory . '/result.mp4';
    file_put_contents($download, $video['body']);
    expect($dominant_channel($download, 0.5))->toBe(0)
        ->and($dominant_channel($download, 1.5))->toBe(2)
        ->and($dominant_channel($download, 2.5))->toBe(1);
});

it('trims the selected source interval into a new resource or downloadable alternative', function (string $output) use (
    &$fixtures,
    $dominant_channel,
): void {
    $fixtures->plugin('video_splice');
    $user = $fixtures->user('videotrim' . generateRandomTestID(12), 3);
    $ref = $fixtures->resource(3, 0, $user, file_extension: 'mp4');
    $original = get_resource_path($ref, true, '', true, 'mp4');
    (new Symfony\Component\Process\Process([
        'ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=red:s=128x96:r=10:d=1',
        '-f', 'lavfi', '-i', 'color=blue:s=128x96:r=10:d=2',
        '-filter_complex', '[0:v][1:v]concat=n=2:v=1:a=0', '-c:v', 'libx264', '-g', '1', $original,
    ]))->mustRun();
    expect(copy($original, get_resource_path($ref, true, 'pre', true, 'mp4')))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'ffmpeg_preview_extension' => 'mp4', 'alternative_file_previews' => false,
        'session_autologout' => false, 'terms_download' => false, 'download_usage' => false,
    ]);
    $headers = $server->signInFixtureUser($user);
    $path = '/plugins/video_splice/pages/trim.php?ref=' . $ref;
    $form = $server->request($path, headers: $headers);
    $selector = '//form[.//select[@name="output_type"]]';
    $fields = LocalTestServer::hiddenFields($form['body'], $selector);
    $saved = $server->request($path, ['input_start' => 1, 'input_end' => 3, 'output_type' => $output] + $fields, $headers);
    expect($saved['status'])->toBe(200);
    $result = LocalTestServer::hiddenFields($saved['body'], $selector);
    $result_ref = (int) $result['trimmed_resources_' . $output];
    expect($result_ref)->toBeGreaterThan(0);
    if ($output === 'new') {
        $fixtures->trackResource($result_ref);
        $view = $server->request('/pages/view.php?ref=' . $result_ref, headers: $headers);
        expect($view['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $source = (new DOMXPath($document))->evaluate('string((//video/source[@type="video/mp4"])[1]/@src)');
        expect($source)->not->toBeEmpty();
        $url = parse_url($source);
        $preview = $server->request($url['path'] . (isset($url['query']) ? '?' . $url['query'] : ''), headers: $headers);
        expect($preview['status'])->toBe(200);
        $video = tempnam(sys_get_temp_dir(), 'trim-player-');
        expect($video)->not->toBeFalse();
        $fixtures->onCleanup(static fn () => unlink($video));
        expect(file_put_contents($video, $preview['body']))->toBeGreaterThan(0);
    } else {
        $video = get_resource_path($ref, true, '', false, 'mp4', alternative: $result_ref);
        $download = $server->request('/pages/download.php?' . http_build_query([
            'ref' => $ref, 'alternative' => $result_ref, 'ext' => 'mp4',
        ]), headers: $headers);
        expect($download['status'])->toBe(200)->and($download['body'])->toBe(file_get_contents($video));
    }
    expect((float) get_video_duration($video))->toBeGreaterThan(1.8)->toBeLessThan(2.2)
        ->and($dominant_channel($video, 0.2))->toBe(2)->and($dominant_channel($video, 1.7))->toBe(2);
})->with(['new resource' => 'new', 'alternative file' => 'alt']);

it('splices videos in the selected order with the requested resolution and frame rate', function (
    string $resolution,
    int $width,
    int $height,
    int $fps,
) use (
    &$fixtures,
    $dominant_channel
): void {
    $fixtures->plugin('video_splice');
    $user = $fixtures->user('spliced' . generateRandomTestID(12), 3);
    $collection = $fixtures->collection($user, 'Source clips');
    set_user_collection($user, $collection);
    $refs = [];
    foreach (['red', 'blue'] as $colour) {
        $ref = $fixtures->resource(3, 0, $user, file_extension: 'mp4');
        $path = get_resource_path($ref, true, '', true, 'mp4');
        (new Symfony\Component\Process\Process([
            'ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=' . $colour . ':s=128x96:r=25:d=1',
            '-c:v', 'libx264', $path,
        ]))->mustRun();
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        $refs[] = 'splice_' . $ref;
    }
    $directory = get_temp_dir(false, 'merged-' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($directory));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'tempdir' => $directory, 'offline_job_queue' => false]);
    $headers = $server->signInFixtureUser($user);
    $path = '/plugins/video_splice/pages/splice.php?collection=' . $collection;
    $form = $server->request($path, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="spliceform"]');
    $merged = $server->request($path, [
        'splice_submit' => '1', 'splice_order' => implode(',', array_reverse($refs)),
        'video_splice_type' => 'video_splice_download', 'video_splice_resolution' => $resolution,
        'video_splice_frame_rate' => $fps . '(fps)', 'video_splice_video' => 'MP4 700kbps',
        'video_splice_audio' => 'AAC 64 kbps 44.1 kHz Mono',
    ] + $fields, $headers);
    expect($merged['status'])->toBe(200)->and($merged['headers']['content-disposition'] ?? '')->toContain('.mp4');
    $download = $directory . '/download.mp4';
    file_put_contents($download, $merged['body']);
    $stream = get_video_info($download)['streams'][0];
    expect((int) $stream['width'])->toBe($width)->and((int) $stream['height'])->toBe($height)
        ->and($stream['r_frame_rate'])->toBe($fps . '/1')
        ->and($dominant_channel($download, 0.3))->toBe(2)->and($dominant_channel($download, 1.5))->toBe(0);
})->with([
    'small at 30 fps' => ['426 x 240', 426, 240, 30],
    'large at 60 fps' => ['640 x 360', 640, 360, 60],
]);
