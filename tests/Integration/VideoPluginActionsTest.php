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
});
