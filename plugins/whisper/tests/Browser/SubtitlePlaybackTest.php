<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Symfony\Component\Process\Process;

it('makes the subtitle produced by the Whisper worker selectable in the video player', function (): void {
    require_once dirname(__DIR__, 2) . '/include/whisper_functions.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/video_functions.php';
    $fixtures = new IntegrationFixtures(['lang', 'whisper_field', 'whisper_prompt', 'whisper_subtitles', 'whisper_transcript']);
    try {
        $fixtures->plugin('whisper');
        register_plugin_language('whisper');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        $GLOBALS['whisper_field'] = $fixtures->field('Whisper transcription');
        $GLOBALS['whisper_subtitles'] = true;
        $GLOBALS['whisper_transcript'] = false;
        $GLOBALS['whisper_prompt'] = '';
        $ref = $fixtures->resource(3, 0, file_extension: 'mp4');
        $source = get_resource_path($ref, true, '', true, 'mp4');
        (new Process([
            'ffmpeg', '-v', 'error', '-i', testFixture('Videos/short_5seconds.mp4'),
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=3', '-t', '3', '-c:v', 'copy', '-c:a', 'aac', $source,
        ]))->mustRun();
        expect(copy($source, get_resource_path($ref, true, 'pre', true, 'mp4')))->toBeTrue();

        // Replay the speech recogniser's response to the real worker without requiring a trained model.
        $bin = sys_get_temp_dir() . '/pest-whisper-' . generateRandomTestID(16);
        expect(mkdir($bin, 0700))->toBeTrue();
        $cli = $bin . '/whisper';
        $fixtures->onCleanup(static function () use ($cli, $bin, $source): void {
            foreach (['txt', 'vtt', 'srt', 'wav'] as $extension) {
                $file = dirname($source) . '/whisper.' . $extension;
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_file($cli)) {
                unlink($cli);
            }
            rmdir($bin);
        });
        file_put_contents($cli, <<<'SH'
            #!/bin/sh
            set -eu
            test -s "$1"
            test "$4" = "--output_dir"
            printf 'Recorded caption\n' > "$5/whisper.txt"
            printf 'WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nRecorded caption\n' > "$5/whisper.vtt"
            printf '1\n00:00:00,000 --> 00:00:02,000\nRecorded caption\n' > "$5/whisper.srt"
            SH);
        chmod($cli, 0700);
        $path = getenv('PATH');
        try {
            putenv('PATH=' . $bin . PATH_SEPARATOR . $path);
            expect(whisper_process($ref))->toBeTrue();
        } finally {
            putenv('PATH=' . $path);
        }
        expect(array_column(get_alternative_files($ref), 'file_extension'))->toEqualCanonicalizing(['srt', 'vtt']);
        $login = visit($this->browserUrl('/login.php'));
        $tab = $this->loginAsAdmin($login);
        $page = $tab->page();
        $page->goto($this->browserUrl('/pages/view.php?ref=' . $ref));
        $label = $GLOBALS['lang']['whisper_subtitles_name'];
        $tab->assertScript(<<<'JS'
            async () => {
                const player = window.videojs && Object.values(videojs.getPlayers()).find(Boolean);
                if (!player || !player.isReady_) return false;
                player.muted(true);
                try {
                    await player.play();
                    player.pause();
                    return player.readyState() >= 1;
                } catch (error) {
                    if (error.name === 'AbortError') return false;
                    throw error;
                }
            }
            JS);
        $page->locator('.vjs-subs-caps-button button')->first()->click(['force' => true, 'timeout' => 4000]);
        $page->locator('.vjs-subs-caps-button .vjs-menu-item-text:text-is("' . $label . '")')
            ->click(['force' => true, 'timeout' => 4000]);
        $page->evaluate("() => { document.querySelector('video').currentTime = 1; }");
        $tab->assertScript(<<<'JS'
            () => Array.from(Object.values(videojs.getPlayers()).find(Boolean).textTracks())
                .filter(track => track.mode === 'showing').map(track => track.label).join(',')
            JS, $label);
        $tab->assertScript(<<<'JS'
            () => {
                const player = Object.values(videojs.getPlayers()).find(Boolean);
                return Array.from(player.textTracks()).some(track => track.mode === 'showing' &&
                    Array.from(track.activeCues || []).some(cue => cue.text === 'Recorded caption'));
            }
            JS);
    } finally {
        $fixtures->cleanUp();
    }
});
