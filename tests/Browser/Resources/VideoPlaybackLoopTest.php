<?php

declare(strict_types=1);

use Montala\ResourceSpace\CommandPlaceholderArg;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

it('restarts video playback with looping enabled and stops at the end after toggling it off', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $ref = $fixtures->resource(3, 0, file_extension: 'mp4');
        foreach (['', 'pre'] as $size) {
            expect(copy(testFixture('Videos/short_5seconds.mp4'), get_resource_path($ref, true, $size, true, 'mp4')))
                ->toBeTrue();
        }
        $login = visit($this->browserUrl('/login.php'));
        $tab = $this->loginAsAdmin($login);
        $page = $tab->page();
        $page->goto($this->browserUrl('/pages/view.php?ref=' . $ref));
        $page->locator('.vjs-loop-button')->waitFor(['state' => 'attached']);
        $page->evaluate("() => { const video = document.querySelector('video'); video.muted = true; return video.play(); }");
        $tab->assertScript("() => document.querySelector('video').currentTime > 0");
        $page->evaluate("() => document.querySelector('.vjs-loop-button').click()");
        $page->evaluate("() => { const video = document.querySelector('video'); video.currentTime = video.duration - 0.4; }");
        $tab->assertScript(<<<'JS'
            () => {
                const video = document.querySelector('video');
                return video.loop && !video.paused && video.currentTime < 1;
            }
            JS);
        $page->evaluate("() => document.querySelector('.vjs-loop-button').click()");
        $page->evaluate("() => { const video = document.querySelector('video'); video.currentTime = video.duration - 0.4; }");
        $tab->assertScript(<<<'JS'
            () => {
                const video = document.querySelector('video');
                return !video.loop && video.ended && video.paused;
            }
            JS);
    } finally {
        $fixtures->cleanUp();
    }
});

it('scrubs uploaded videos on search results and switches the rendered preview resolution during playback', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $ffmpeg = get_utility_path('ffmpeg');
    if (!$ffmpeg || !get_utility_path('ffprobe') || !get_utility_path('im-convert')) {
        $this->markTestSkipped('Creating video previews requires FFmpeg, FFprobe and ImageMagick.');
    }
    $settings = [
        'ffmpeg_preview' => true, 'ffmpeg_preview_extension' => 'mp4',
        'ffmpeg_preview_options' => '-c:v libx264 -pix_fmt yuv420p -an -movflags +faststart',
        'ffmpeg_snapshot_frames' => 2, 'ffmpeg_alternatives' => [], 'image_alternatives' => [],
        'enable_thumbnail_creation_on_upload' => true, 'upload_then_process' => false, 'offline_job_queue' => false,
    ];
    $fixtures = new IntegrationFixtures([...array_keys($settings), 'valid_upload_paths']);
    $previous_configuration = getTestConfiguration();
    try {
        foreach ($settings as $name => $value) {
            $GLOBALS[$name] = $value;
        }
        $directory = get_temp_dir(false, 'browser-video-' . generateRandomTestID(10));
        $fixtures->onCleanup(static fn () => rcRmdir($directory));
        $GLOBALS['valid_upload_paths'][] = $directory;
        $input = $directory . '/original.mp4';
        expect(copy(testFixture('Videos/short_5seconds.mp4'), $input))->toBeTrue();
        $resources = [];
        foreach (['mp4', 'mov', 'avi'] as $extension) {
            $source = $directory . '/original.' . $extension;
            if ($extension !== 'mp4') {
                // Copying the fixture's H.264 stream into AVI makes seeking to its first frame unreliable.
                $codec = $extension === 'avi' ? 'mpeg4' : 'copy';
                run_command("{$ffmpeg} -v error -y -i %%INPUT%% -map 0:v:0 -c:v {$codec} %%OUTPUT%%", false, [
                    '%%INPUT%%' => new CommandPlaceholderArg($input, 'is_valid_rs_path'),
                    '%%OUTPUT%%' => new CommandPlaceholderArg($source, 'is_valid_rs_path'),
                ]);
            }
            expect($source)->toBeFile();
            $ref = $fixtures->resource(3, 0);
            expect(upload_file($ref, no_exif: true, file_path: $source, deletesource: false))->toBeTrue()
                ->and(get_resource_path($ref, true, 'pre', false, 'mp4'))->toBeFile()
                ->and(get_video_snapshots($ref, true, true))->toBeGreaterThan(1);
            $resources[$extension] = $ref;
        }
        $primary = $resources['mp4'];
        $GLOBALS['ffmpeg_alternatives'] = [[
            'name' => 'Low resolution', 'filename' => 'low', 'extension' => 'mp4', 'lines_min' => 240,
            'params' => '-vf scale=120:-2 -c:v libx264 -pix_fmt yuv420p -an',
        ]];
        create_previews($primary, extension: 'mp4');
        $alternatives = get_alternative_files($primary);
        expect($alternatives)->toHaveCount(1)->and($alternatives[0]['name'])->toBe('Low resolution');
        $alternative = (int) $alternatives[0]['ref'];

        setTestConfiguration(<<<'PHP'
            $ffmpeg_snapshot_frames = 2;
            $hide_real_filepath = true;
            $ffmpeg_preview_extension = 'mp4';
            $video_preview_original = false;
            $videojs_resolution_selection = [['label' => 'Main', 'name' => ''], ['label' => 'Low', 'name' => 'Low resolution']];
            $videojs_resolution_selection_default_res = 'Main';
            PHP);
        $tab = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
        $page = $tab->page();
        $results = $this->browserUrl('/pages/search.php?') . http_build_query([
            'search' => '!list' . implode(':', $resources), 'display' => 'thumbs',
        ]);
        $page->goto($results, ['waitUntil' => 'domcontentloaded']);
        foreach ($resources as $ref) {
            $selector = "#CentralSpace #ResourceShell{$ref} .resource-card-image img";
            $image = $page->locator($selector)->first();
            $image->waitFor(['state' => 'visible']);
            $element = 'document.querySelector(' . json_encode($selector) . ')';
            $original = $page->evaluate("() => {$element}.currentSrc");
            $box = $image->boundingBox();
            expect($box)->toBeArray();
            $right = max(2, (int) $box['width'] - 2);
            foreach ([1 => 1, $right => get_video_snapshots($ref, true, true)] as $x => $frame) {
                $image->hover(['position' => ['x' => $x, 'y' => 3]]);
                $tab->assertScript("() => {$element}.complete && {$element}.naturalWidth > 0
                    && new URL({$element}.currentSrc).searchParams.get('snapshot_frame') === '{$frame}'");
            }
            $page->locator('#CentralSpace #ResourceShell' . $ref . ' .resource-card-content')->first()->hover();
            $tab->assertScript("() => {$element}.currentSrc", $original);
        }

        $page->goto($this->browserUrl('/pages/view.php?ref=' . $primary), ['waitUntil' => 'domcontentloaded']);
        $page->locator('.vjs-resolution-button')->waitFor(['state' => 'attached', 'timeout' => 10_000]);
        $page->evaluate("() => { const video = document.querySelector('video'); video.muted = true; video.loop = true; video.play(); }");
        $tab->assertScript("() => document.querySelector('video').currentTime > 0");
        foreach ([['Main', -1], ['Low', $alternative], ['Main', -1]] as [$label, $expected]) {
            $page->locator('.video-js')->hover(['timeout' => 10_000]);
            $page->locator('.vjs-resolution-button')->hover(['timeout' => 10_000]);
            $page->locator(".vjs-resolution-button ~ .vjs-menu .vjs-menu-item:has-text('{$label}')")
                ->click(['timeout' => 10_000]);
            $tab->assertScript("() => {
                const video = document.querySelector('video');
                const source = new URL(video.currentSrc).searchParams;
                return source.get('alternative') === '{$expected}' && video.readyState >= 2
                    && !video.paused && video.currentTime > 0
                    && ({$expected} === -1 ? source.get('size') === 'pre' : video.videoWidth === 120);
            }");
        }
    } finally {
        setTestConfiguration($previous_configuration, false);
        $fixtures->cleanUp();
    }
});
