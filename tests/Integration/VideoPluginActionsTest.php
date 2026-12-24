<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\Support\LocalTestScript;

require_once RESOURCESPACE_BASE_PATH . '/plugins/video_bookend/hooks/view.php';
require_once RESOURCESPACE_BASE_PATH . '/plugins/video_splice/hooks/view.php';
require_once RESOURCESPACE_BASE_PATH . '/plugins/video_tracks/hooks/view.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'watermark_open', 'terms_download', 'watermark', 'ffmpeg_preview_extension',
        'resource', 'ref', 'access', 'lang', 'urlparams', 'userpermissions', 'videosplice_allowed_extensions',
        'ffmpeg_preview', 'ffmpeg_snapshot_seconds', 'ffmpeg_supported_extensions',
        'video_tracks_allow_original_custom_formats', 'video_tracks_permitted_video_extensions', 'usercollection',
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

    $GLOBALS['ffmpeg_preview_extension'] = 'mp4';
    $preview = get_resource_path($resource, true, 'pre', true, 'mp4');
    expect(copy(testFixture('Videos/short_5seconds.mp4'), $preview))->toBeTrue();
    $action = static fn (): string => trim(cast_echo_to_string(HookVideo_bookendViewAfterresourceactions(...)));
    expect($action())->toBeEmpty();
    expect(copy(testFixture('Images/image_1.jpg'), $original))->toBeTrue()
        ->and($action())->toBeEmpty();
    expect(copy(testFixture('Videos/short_5seconds.mp4'), $original))->toBeTrue()
        ->and($action())->toContain('plugins/video_bookend/pages/bookend.php?ref=' . $resource);
    $GLOBALS['userpermissions'][] = 'w';
    $GLOBALS['watermark_open'] = true;
    $GLOBALS['terms_download'] = true;
    $GLOBALS['watermark'] = 'fixture';
    expect($action())->toBeEmpty();
    $marked = get_resource_path($resource, true, 'pre', true, 'mp4', true, 1, true);
    expect(copy($preview, $marked))->toBeTrue()
        ->and(video_bookend_preview($GLOBALS['resource']))->toBe($marked);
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
    $manager = $server->request(
        '/pages/view/alternative_files.php?ref=' . $ref,
        headers: [...$headers, 'X-Modal-Request: 1']
    );
    expect($manager['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($manager['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    foreach (get_alternative_files($ref) as $alternative) {
        $row = '//div[@data-alternative-row="' . (int) $alternative['ref'] . '"]';
        $details = $row . '/div[@class="resource-content-details"]';
        expect($xpath->evaluate('string(' . $details . '/h3)'))->toBe($alternative['name'])
            ->and($xpath->evaluate('string(' . $details . '/p[1])'))->toBe($alternative['description']);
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
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';

    $fixtures->plugin('video_bookend');
    expect(set_plugin_config('video_bookend', ['video_bookend_seconds' => 1]))->toBeTrue();
    $user = $fixtures->user('bookends' . generateRandomTestID(12), 3);
    $ref = $fixtures->resource(3, 0, $user, file_extension: 'mp4');
    $original = get_resource_path($ref, true, '', true, 'mp4');
    (new Symfony\Component\Process\Process([
        'ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=blue:s=128x96:r=25:d=1',
        '-c:v', 'libx264', '-pix_fmt', 'yuv420p', $original,
    ]))->mustRun();
    // Take the thumbnail at the start of the one-second clip and keep its MP4 preview frame-accurate.
    $GLOBALS['ffmpeg_snapshot_seconds'] = 0;
    $GLOBALS['ffmpeg_preview'] = false;
    expect(put_resource_data($ref, ['no_file' => 0]))->toBeTrue()
        ->and(create_previews($ref, extension: 'mp4', ingested: true, checksum_required: false, onlysizes: ['thm']))
        ->toBeTrue()
        ->and(copy($original, get_resource_path($ref, true, 'pre', true, 'mp4')))->toBeTrue();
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
        'CSRF_enabled' => true,
    ]);
    $headers = $server->signInFixtureUser($user);
    $path = '/plugins/video_bookend/pages/bookend.php?ref=' . $ref;
    $form = $server->request($path, headers: $headers);
    expect($form['status'])->toBe(200);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[.//select[@name="image1"]]');
    expect($fields[$GLOBALS['CSRF_token_identifier']] ?? '')->not->toBeEmpty();
    $other = $fixtures->resource(3, 0, $user, file_extension: 'mp4');
    $foreign = add_alternative_file($other, 'Foreign', '', 'foreign.jpg', 'jpg');
    $invalid = $server->request($path, ['image2' => $foreign, 'submit' => '1'] + $fields, $headers);
    expect($invalid['status'])->toBe(403)->and($invalid['headers']['content-disposition'] ?? '')->toBe('');
    $video = $server->request($path, ['image1' => $images[0], 'image2' => $images[1], 'submit' => '1'] + $fields, $headers);
    expect($video['status'])->toBe(200)->and($video['headers']['content-type'] ?? '')->toBe('video/mp4');
    $download = $directory . '/result.mp4';
    file_put_contents($download, $video['body']);
    expect($dominant_channel($download, 0.5))->toBe(0)
        ->and($dominant_channel($download, 1.5))->toBe(2)
        ->and($dominant_channel($download, 2.5))->toBe(1);

    $server->configure(['watermark_open' => true, 'watermark' => 'fixture', 'terms_download' => true]);
    $group = $fixtures->group('Marked video ' . generateRandomTestID(10), 's,g,f*,w,X3_');
    $viewer = $fixtures->user('marked' . generateRandomTestID(10), $group);
    $headers = $server->signInFixtureUser($viewer);
    expect($server->request($path, headers: $headers)['status'])->toBe(403);
    // A distinct colour makes the selected video variant observable in the downloaded frames.
    $marked = get_resource_path($ref, true, 'pre', true, 'mp4', watermarked: true);
    (new Symfony\Component\Process\Process([
        'ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=red:s=128x96:r=25:d=1',
        '-c:v', 'libx264', '-pix_fmt', 'yuv420p', $marked,
    ]))->mustRun();
    $form = $server->request($path, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[.//select[@name="image1"]]');
    $video = $server->request($path, ['submit' => '1'] + $fields, $headers);
    expect($video['status'])->toBe(200)->and($video['headers']['content-type'] ?? '')->toBe('video/mp4');
    file_put_contents($download, $video['body']);
    expect($dominant_channel($download, 0.5))->toBe(0);
});

it('trims the selected source interval into a new resource or downloadable alternative', function (
    string $output,
    bool $fragmented,
) use (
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
        '-filter_complex', '[0:v][1:v]concat=n=2:v=1:a=0', '-c:v', 'libx264', '-g', '1',
        ...($fragmented ? ['-movflags', '+frag_keyframe+empty_moov'] : []), $original,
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
    $document = new DOMDocument();
    $document->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    foreach (['input-start', 'input-end'] as $id) {
        expect($xpath->evaluate("string(//input[@id='{$id}']/@max)"))->toBe('3');
    }
    $saved = $server->request($path, ['input_start' => 1, 'input_end' => 3, 'output_type' => $output] + $fields, $headers);
    expect($saved['status'])->toBe(200);
    $result = LocalTestServer::hiddenFields($saved['body'], $selector);
    $result_ref = (int) $result['trimmed_resources_' . $output];
    expect($result_ref)->toBeGreaterThan(0);
    if ($output === 'new') {
        $fixtures->trackResource($result_ref);
        $view = $server->request('/pages/view.php?ref=' . $result_ref, headers: [...$headers, 'X-Modal-Request: 1']);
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
})->with([
    'new resource' => ['new', false],
    'alternative file' => ['alt', false],
    'fragmented MP4' => ['alt', true],
]);

it('denies trim and merge processing when original video downloads are restricted', function () use (&$fixtures): void {
    $fixtures->plugin('video_splice');
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Preview video ' . $id, 's,g,f*,X3_');
    $viewer = $fixtures->user('previewvideo' . $id, $group);
    $collection = $fixtures->collection($viewer, 'Preview video collection');
    set_user_collection($viewer, $collection);
    $refs = [];
    foreach (range(1, 2) as $index) {
        $ref = $fixtures->resource(3, 0, file_extension: 'mp4');
        expect(copy(testFixture('Videos/short_5seconds.mp4'), get_resource_path($ref, true, '', true, 'mp4')))
            ->toBeTrue();
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        $refs[] = $ref;
    }

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'offline_job_queue' => true,
        'session_autologout' => false, 'CSRF_enabled' => false,
    ]);
    $headers = $server->signInFixtureUser($viewer);
    $trim_path = '/plugins/video_splice/pages/trim.php?ref=' . $refs[0];
    $trim_form = $server->request($trim_path, headers: $headers);
    expect($trim_form['status'])->toBe(403);
    $trim = $server->request($trim_path, [
        'input_start' => 0, 'input_end' => 5, 'output_type' => 'download',
    ], $headers);
    expect($trim['status'])->toBe(403)
        ->and($trim['headers']['content-disposition'] ?? '')->toBe('');

    $splice_path = '/plugins/video_splice/pages/splice.php?collection=' . $collection;
    $splice_form = $server->request($splice_path, headers: $headers);
    $fields = LocalTestServer::hiddenFields($splice_form['body'], '//form[@id="spliceform"]');
    $before = (int) ps_value(
        'SELECT COUNT(*) AS value FROM job_queue WHERE type = ?', ['s', 'generate_merged_video'], 0
    );
    $splice = $server->request($splice_path, [
        'splice_submit' => '1', 'splice_order' => 'splice_' . implode(',splice_', $refs),
        'video_splice_type' => 'video_splice_download', 'video_splice_resolution' => '426 x 240',
        'video_splice_frame_rate' => '30(fps)', 'video_splice_video' => 'MP4 700kbps',
        'video_splice_audio' => 'AAC 64 kbps 44.1 kHz Mono',
    ] + $fields, $headers);
    expect($splice['headers']['content-disposition'] ?? '')->toBe('')
        ->and((int) ps_value(
            'SELECT COUNT(*) AS value FROM job_queue WHERE type = ?', ['s', 'generate_merged_video'], 0
        ))->toBe($before);

    require_once RESOURCESPACE_BASE_PATH . '/plugins/video_splice/include/splice_functions.php';
    $original_user = (int) $GLOBALS['userref'];
    expect(video_splice_can_process_original($refs[0]))->toBeTrue();
    $admin_headers = $server->signInFixtureUser($original_user);
    $get_trim = $server->request($trim_path . '&input_start=0&input_end=5&output_type=download', headers: $admin_headers);
    expect($get_trim['status'])->toBe(405)
        ->and($get_trim['headers']['content-disposition'] ?? '')->toBe('');
    $invalid_trim = $server->request($trim_path, [
        'input_start' => 0, 'input_end' => 500, 'output_type' => 'download',
    ], $admin_headers);
    expect($invalid_trim['status'])->toBe(400);
    $fixtures->onCleanup(static fn () => setup_user(get_user($original_user)));
    setup_user(get_user($viewer));
    expect(video_splice_can_process_original($refs[0]))->toBeFalse()
        ->and(generate_merged_video(
            array_map(static fn (int $ref): array => ['ref' => $ref], $refs),
            'video_splice_download', 'mp4 -b:v 700k -crf 20', 'mp4', '-acodec aac -b:a 64k',
            426, 240, 30, '', false, true
        ))->toBeFalse();
});

it('splices videos in order at the requested resolution and frame rate and respects the upload workflow', function (
    string $resolution,
    int $width,
    int $height,
    int $fps,
    string $permissions,
    int $archive,
) use (
    &$fixtures,
    $dominant_channel
): void {
    $fixtures->plugin('video_splice');
    $group = $fixtures->group('Splice ' . generateRandomTestID(12), $permissions);
    $user = $fixtures->user('spliced' . generateRandomTestID(12), $group);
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
    $payload = [
        'splice_submit' => '1', 'splice_order' => implode(',', array_reverse($refs)),
        'video_splice_resolution' => $resolution,
        'video_splice_frame_rate' => $fps . '(fps)', 'video_splice_video' => 'MP4 700kbps',
        'video_splice_audio' => 'AAC 64 kbps 44.1 kHz Mono',
    ] + $fields;
    $merged = $server->request($path, ['video_splice_type' => 'video_splice_download'] + $payload, $headers);
    expect($merged['status'])->toBe(200)->and($merged['headers']['content-disposition'] ?? '')->toContain('.mp4');
    $download = $directory . '/download.mp4';
    file_put_contents($download, $merged['body']);
    $stream = get_video_info($download)['streams'][0];
    expect((int) $stream['width'])->toBe($width)->and((int) $stream['height'])->toBe($height)
        ->and($stream['r_frame_rate'])->toBe($fps . '/1')
        ->and($dominant_channel($download, 0.3))->toBe(2)->and($dominant_channel($download, 1.5))->toBe(0);

    $saved = $server->request($path, ['video_splice_type' => 'video_splice_save_new'] + $payload, $headers);
    $outputs = ps_query(
        'SELECT ref, archive FROM resource WHERE created_by = ? AND ref > ?',
        ['i', $user, 'i', $ref]
    );
    foreach ($outputs as $output) {
        $fixtures->trackResource((int) $output['ref']);
    }
    expect($saved['status'])->toBe(200)->and($outputs)->toHaveCount(1)
        ->and((int) $outputs[0]['archive'])->toBe($archive);
})->with([
    'small at 30 fps' => ['426 x 240', 426, 240, 30, 's,g,f*,d,e-1', -1],
    'large at 60 fps' => ['640 x 360', 640, 360, 60, 's,g,f*,c,e0', 0],
]);

it('checks original download and alternative permissions before processing or queuing video', function () use (
    &$fixtures,
): void {
    $fixtures->plugin('video_tracks');
    $fixtures->plugin('vimeo_publish');
    $fixtures->plugin('youtube_publish');
    expect(set_plugin_config('video_tracks', [
        'video_tracks_allow_original_custom_formats' => true,
        'video_tracks_process_size_limit' => 0,
    ]))->toBeTrue();
    expect(set_plugin_config('vimeo_publish', ['vimeo_publish_restypes' => [3]]))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'offline_job_queue' => true]);
    $ref = $fixtures->resource(3, 0, file_extension: 'mp4');
    $original = get_resource_path($ref, true, '', true, 'mp4');
    expect(copy(testFixture('Videos/short_5seconds.mp4'), $original))->toBeTrue();
    expect(put_resource_data($ref, ['no_file' => 0]))->toBeTrue();
    expect(update_disk_usage($ref, 'mp4'))->toBeTrue();

    $path = '/plugins/video_tracks/pages/create_video.php?ref=' . $ref . '&for_original=true';
    $job_types = 'create_alt_file,create_download_file';
    $cases = [
        's,g,f*,e0' => [true, true],
        's,g,f*' => [true, false],
        's,g,f*,e0,A' => [true, false],
        's,g,f*,e0,X3_' => [false, false],
    ];
    foreach ($cases as $permissions => [$can_download, $can_save]) {
        $id = generateRandomTestID(10);
        $group = $fixtures->group('Video ' . $id, $permissions);
        $user = $fixtures->user('video_' . $id, $group);
        $headers = $server->signInFixtureUser($user);
        $form = $server->request($path, headers: $headers);
        expect($form['status'])->toBe($can_download ? 200 : 403);
        if ($can_download) {
            expect($form['body'])->toContain('id="video_track_download"', 'id="transcode_now"')
                ->and(str_contains($form['body'], 'id="video_track_save_alt"'))->toBe($can_save);
        }
        if ($can_save) {
            continue;
        }

        $fixtures->onCleanup(static function () use ($job_types, $user): void {
            foreach (job_queue_get_jobs($job_types, -1, $user) as $job) {
                job_queue_delete($job['ref']);
            }
        });
        $session = (string) ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], '');
        $payload = [
            'generate' => 'yes', 'video_track_format' => 'mp4',
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'video_tracks_create_form'),
        ];
        $save = $server->request($path, ['video_track_save_alt' => 'yes'] + $payload, $headers);
        expect($save['status'])->toBe(403);
        if (!$can_download) {
            $download = $server->request($path, ['video_track_download' => 'yes'] + $payload, $headers);
            expect($download['status'])->toBe(403);
            foreach (['youtube_publish/pages/youtube_upload', 'vimeo_publish/pages/vimeo_api'] as $page) {
                $result = $server->request("/plugins/{$page}.php?resource={$ref}", headers: $headers);
                expect($result['status'])->toBe(403);
            }
        }
        expect(get_alternative_files($ref))->toBeEmpty()
            ->and(job_queue_get_jobs($job_types, STATUS_ACTIVE, $user))->toBeEmpty();
    }
});

it('renders a Vimeo title as one attribute value for a separate publisher', function () use (&$fixtures): void {
    $fixtures->plugin('vimeo_publish');
    $link_field = $fixtures->field('Vimeo link ' . generateRandomTestID(8));
    expect(set_plugin_config('vimeo_publish', [
        'vimeo_publish_client_id' => 'local-client',
        'vimeo_publish_client_secret' => 'local-secret',
        'vimeo_publish_system_token' => 'local-token',
        'vimeo_publish_allow_user_accounts' => false,
        'vimeo_publish_vimeo_link_field' => $link_field,
        'vimeo_publish_video_title_field' => (int) $GLOBALS['view_title_field'],
        'vimeo_publish_video_description_field' => 18,
        'vimeo_publish_restypes' => [3],
    ]))->toBeTrue();
    $resource = $fixtures->resource(3, 0, file_extension: 'mp4');
    $title = 'Video " data-injected="title ' . generateRandomTestID(8);
    $editor = $fixtures->user(
        'vimeo_editor_' . generateRandomTestID(10),
        $fixtures->group('Vimeo editors ' . generateRandomTestID(10), 's,g,f*,e0')
    );
    $publisher = $fixtures->user('vimeo_publisher_' . generateRandomTestID(10), 3);
    $original_user = (int) $GLOBALS['userref'];
    setup_user(get_user($editor));
    $errors = [];
    $updated = update_field($resource, (int) $GLOBALS['view_title_field'], $title, $errors);
    setup_user(get_user($original_user));
    expect($updated)->toBeTrue();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $headers = $server->signInFixtureUser($publisher);
    $response = $server->request('/plugins/vimeo_publish/pages/vimeo_api.php?resource=' . $resource, headers: $headers);
    expect($response['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $input = (new DOMXPath($document))->query('//input[@name="video_title"]')->item(0);
    expect($input)->toBeInstanceOf(DOMElement::class)
        ->and($input->getAttribute('value'))->toBe($title)
        ->and($input->hasAttribute('data-injected'))->toBeFalse();

    $group = $fixtures->group('Vimeo limited ' . generateRandomTestID(10), 's,g,f*,f-' . $GLOBALS['view_title_field']);
    $limited = $fixtures->user('limited_' . generateRandomTestID(10), $group);
    $response = $server->request(
        '/plugins/vimeo_publish/pages/vimeo_api.php?resource=' . $resource,
        headers: $server->signInFixtureUser($limited)
    );
    expect($response['status'])->toBe(200);
    $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $input = (new DOMXPath($document))->query('//input[@name="video_title"]')->item(0);
    expect($input)->toBeInstanceOf(DOMElement::class)
        ->and($input->getAttribute('value'))->toBe('');
});

it('rechecks permissions in the conversion worker after a change of user group', function () use (&$fixtures): void {
    $fixtures->plugin('video_tracks');
    $id = generateRandomTestID(12);
    $user = $fixtures->user('former_editor_' . $id, 3);
    $group = $fixtures->group('Former video editors ' . $id, 's,g,f*,X3_');
    $resource = $fixtures->resource(3, 0, file_extension: 'mp4');
    $jobs = [];
    foreach (['create_alt_file', 'create_download_file'] as $type) {
        $job = job_queue_add($type, ['resource' => $resource], $user);
        expect($job)->toBeInt();
        $fixtures->onCleanup(static fn () => job_queue_delete($job));
        $jobs[] = $job;
    }
    ps_query('UPDATE user SET usergroup = ?, approved = 1 WHERE ref = ?', ['i', $group, 'i', $user]);
    foreach ($jobs as $ref) {
        LocalTestScript::run('pages/tools/offline_jobs.php', [
            'offline_job_queue' => true, 'offline_job_delete_completed' => false,
        ], ['--job=' . $ref]);
        expect((int) job_queue_get_job($ref)['status'])->toBe(STATUS_ERROR);
    }
    expect(get_alternative_files($resource))->toBeEmpty();
});

it('confirms and logs publications independently of permission to persist links', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/plugins/vimeo_publish/include/vimeo_publish_functions.php';
    require_once RESOURCESPACE_BASE_PATH . '/plugins/youtube_publish/include/youtube_functions.php';
    register_plugin_language('vimeo_publish');
    register_plugin_language('youtube_publish');
    $settings = new IntegrationFixtures([
        'youtube_publish_url_field', 'youtube_publish_allow_multiple', 'youtube_publish_add_anchor',
    ]);
    $fixtures->onCleanup($settings->cleanUp(...));
    $ref = $fixtures->resource(3, 0);
    $field = $fixtures->field('Published video');
    $GLOBALS['youtube_publish_url_field'] = $field;
    $GLOBALS['youtube_publish_allow_multiple'] = false;
    $GLOBALS['youtube_publish_add_anchor'] = false;
    foreach (['s,g,f*', 's,g,f*,e0,F' . $field, 's,g,f*,e0'] as $index => $permissions) {
        $GLOBALS['userpermissions'] = explode(',', $permissions);
        $vimeo = 'https://vimeo.com/1234' . $index;
        $youtube = 'https://www.youtube.com/watch?v=fixture' . $index;
        expect(vimeo_record_publication($ref, $field, $vimeo))->toBe($vimeo)
            ->and(vimeo_publication_message($ref, $vimeo, true, false))->toContain(
                'but Vimeo did not save the title and description'
            )
            ->and(vimeo_publication_message($ref, $vimeo, true, true))->toContain('has been published to Vimeo')
            ->and(get_data_by_field($ref, $field))->toBe($index === 2 ? $vimeo : '')
            ->and(youtube_record_publication($ref, '', $youtube))->toBe($youtube)
            ->and(get_data_by_field($ref, $field))->toBe($index === 2 ? $youtube : '');
        expect(ps_value(
            'SELECT diff AS value FROM resource_log WHERE resource = ? AND notes = ? ORDER BY ref DESC LIMIT 1',
            ['i', $ref, 's', $GLOBALS['lang']['youtube_publish_log_share']],
            ''
        ))->toContain('fixture' . $index);
    }
});

it('checks the final YouTube navigation target before starting authorisation', function () use (&$fixtures): void {
    $fixtures->plugin('youtube_publish');
    expect(set_plugin_config('youtube_publish', [
        'youtube_publish_client_id' => 'fixture',
        'youtube_publish_client_secret' => 'fixture',
        'youtube_publish_restypes' => [3],
    ]))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $group = $fixtures->group('Publisher ' . generateRandomTestID(10), 's,g,f*');
    $user = $fixtures->user('publisher' . generateRandomTestID(10), $group);
    $headers = $server->signInFixtureUser($user);
    $before = $fixtures->resource(3, 0, file_extension: 'mp4');
    $video = $fixtures->resource(3, 0, file_extension: 'mp4');
    $after = $fixtures->resource(3, 0, file_extension: 'mp4');
    foreach ([$before, $after] as $restricted) {
        expect(put_resource_data($restricted, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
    }
    $search = "!list{$before}:{$video}:{$after}";
    foreach (['next', 'previous'] as $go) {
        $path = '/plugins/youtube_publish/pages/youtube_upload.php?' . http_build_query([
            'resource' => $video, 'search' => $search, 'order_by' => 'resourceid', 'go' => $go,
        ]);
        expect($server->request($path, headers: $headers)['status'])->toBe(403);
    }
});

it('keeps YouTube credentials out of SQL diagnostics and the performance footer', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/plugins/youtube_publish/include/youtube_functions.php';
    $fixtures->plugin('youtube_publish');
    CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/youtube_publish/dbstruct');
    $user = $fixtures->user('youtube' . generateRandomTestID(10), 3);
    $file = tmpfile();
    expect($file)->toBeResource();
    $log = stream_get_meta_data($file)['uri'];
    $access = 'access-' . generateRandomTestID(12);
    $refresh = 'refresh-' . generateRandomTestID(12);
    $settings = new IntegrationFixtures([
        'debug_log_location', 'debug_log', 'config_show_performance_footer', 'querylog', 'querycount', 'querytime',
        'use_error_exception',
    ]);
    try {
        $GLOBALS['debug_log_location'] = $log;
        $GLOBALS['debug_log'] = true;
        $GLOBALS['config_show_performance_footer'] = true;
        $GLOBALS['querylog'] = [];
        youtube_store_tokens($user, $access, $refresh);
        $query = 'SELECT youtube_access_token, youtube_refresh_token FROM user WHERE ref = ?';
        $row = ps_query($query, ['i', $user])[0];
        $write = array_key_first(array_filter(
            $GLOBALS['querylog'],
            static fn (string $sql): bool => str_starts_with($sql, 'UPDATE user SET youtube_access_token'),
            ARRAY_FILTER_USE_KEY
        ));
        $formatted = format_query($write, $GLOBALS['querylog'][$write]['params']);
        expect($formatted)->toContain('[redacted]')->not->toContain($access, $refresh)
            ->and($row['youtube_access_token'])->toBe($access)
            ->and($row['youtube_refresh_token'])->toBe($refresh)
            ->and(file_get_contents($log))->toContain('[redacted]')->not->toContain($access, $refresh)
            ->and(json_encode($GLOBALS['querylog']))->not->toContain($access, $refresh);
    } finally {
        $settings->cleanUp();
        fclose($file);
    }
});
