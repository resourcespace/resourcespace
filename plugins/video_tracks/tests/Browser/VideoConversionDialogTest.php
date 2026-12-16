<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

it('closes the video conversion form without generating the selected output', function (string $action): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('video_tracks');
        expect(set_plugin_config('video_tracks', [
            'video_tracks_allow_original_custom_formats' => true,
            'video_tracks_output_formats' => ['Matroska' => ['command' => '-c copy -f matroska', 'extension' => 'mkv']],
        ]))->toBeTrue();
        $ref = $fixtures->resource(3, 0, file_extension: 'mp4');
        $original = get_resource_path($ref, true, '', true, 'mp4');
        $source = testFixture('Videos/short_5seconds.mp4');
        expect(copy($source, $original))->toBeTrue();
        $login = visit($this->browserUrl('/login.php'));
        $page = $this->loginAsAdmin($login);
        $browser = new BrowserPage($page);
        $convert = 'a[href*="video_tracks/pages/create_video.php"][href*="for_original"]';
        $browser->openAndWaitFor($this->browserUrl('/pages/view.php?ref=' . $ref), $convert);
        $page->page()->locator($convert)->click();
        $page->page()->locator('#video_track_format')->waitFor(['state' => 'visible', 'timeout' => 15_000]);
        $page->page()->locator('#video_track_format')->selectOption('Matroska');
        $page->click($action === 'download' ? '#video_track_download' : '#video_track_save_alt');
        $page->page()->locator('#question_alternative_description')->waitFor([
            'state' => $action === 'download' ? 'hidden' : 'visible',
        ]);
        $page->click('#video_tracks_create_form input[name=submit][onclick*=CentralSpaceLoad]');
        $page->page()->locator('#video_tracks_create_form')->waitFor(['state' => 'hidden', 'timeout' => 12000]);
        $page->assertVisible($convert);
        expect(parse_url($page->page()->url(), PHP_URL_PATH))->toBe('/pages/view.php')
            ->and(get_alternative_files($ref))->toBeEmpty()
            ->and(hash_file('sha256', $original))->toBe(hash_file('sha256', $source));
    } finally {
        $fixtures->cleanUp();
    }
})->with(['download', 'alternative']);

it('renders subtitle and audio alternative names as text', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('video_tracks');
        expect(set_plugin_config('video_tracks', [
            'video_tracks_allow_original_custom_formats' => true,
        ]))->toBeTrue();
        $id = generateRandomTestID(12);
        $group = $fixtures->group('Track editors ' . $id, 's,g,e0');
        $owner = $fixtures->user('trackowner' . $id, $group);
        $ref = $fixtures->resource(3, 0, $owner, file_extension: 'mp4');
        expect(copy(
            testFixture('Videos/short_5seconds.mp4'),
            get_resource_path($ref, true, '', true, 'mp4')
        ))->toBeTrue();
        $name = 'Track </select><svg data-rs-track-probe="1" onload="globalThis.rsTrackProbe=true">';
        $subtitle = add_alternative_file($ref, $name, 'Subtitles', 'subtitles.srt', 'srt');
        $audio = add_alternative_file($ref, $name, 'Audio', 'audio.mp3', 'mp3');

        $login = visit($this->browserUrl('/login.php'));
        $tab = $this->loginAsAdmin($login);
        $tab->page()->goto($this->browserUrl(
            '/plugins/video_tracks/pages/create_video.php?ref=' . $ref . '&for_original=true'
        ));
        $tab->assertScript("document.querySelectorAll('[data-rs-track-probe]').length", 0)
            ->assertScript('globalThis.rsTrackProbe === undefined', true);
        expect($tab->page()->locator('#video_subtitle_file option[value="' . $subtitle . '"]')->textContent())
            ->toContain($name);
        expect($tab->page()->locator('#video_audio_file option[value="' . $audio . '"]')->textContent())
            ->toContain($name);
    } finally {
        $fixtures->cleanUp();
    }
});
