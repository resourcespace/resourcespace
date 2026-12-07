<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Symfony\Component\Process\Process;

require_once dirname(__DIR__) . '/recorded_response.php';

it('makes the subtitle produced by the Whisper worker selectable in the video player', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    require_once dirname(__DIR__, 2) . '/include/whisper_functions.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/video_functions.php';
    $fixtures = new IntegrationFixtures([
        'lang', 'whisper_field', 'whisper_prompt', 'whisper_subtitles', 'whisper_transcript',
    ]);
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

        expect(process_recorded_whisper_response($ref, $fixtures))->toBeTrue();
        expect(array_column(get_alternative_files($ref), 'file_extension'))->toEqualCanonicalizing(['srt', 'vtt']);
        $login = visit($this->browserUrl('/login.php'));
        $tab = $this->loginAsAdmin($login);
        $page = $tab->page();
        $page->goto($this->browserUrl('/pages/view.php?ref=' . $ref), [
            'waitUntil' => 'domcontentloaded', 'timeout' => 15000,
        ]);
        $label = $GLOBALS['lang']['whisper_subtitles_name'];
        $page->locator('.vjs-big-play-button')->click(['timeout' => 15000]);
        $tab->assertScript("document.querySelector('video').readyState >= HTMLMediaElement.HAVE_CURRENT_DATA");
        $page->evaluate("() => { document.querySelector('video').pause(); }");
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
