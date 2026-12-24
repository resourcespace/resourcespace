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
        expect(put_resource_data($ref, ['no_file' => 0]))->toBeTrue();
        expect(update_disk_usage($ref, 'mp4'))->toBeTrue();

        $page = $this->loginAsAdmin();
        $browser = new BrowserPage($page);
        $close = '#video_tracks_create_form input[type=button][data-view-url]';
        $edit = '#viewoverlay [data-resource-image-panel-target=edit]';
        $panel = '#resource-image-panel-edit:not([aria-busy])';
        $tracks = '#imagetool-toolbar a[href*="video_tracks/pages/create_video.php"][href*="for_original=true"]';
        $frame = $panel . ' iframe[src*="video_tracks/pages/create_video.php"][src*="for_original=true"]';

        // Direct Close must return to the same resource without the modal scripts.
        $direct = $this->browserUrl('/plugins/video_tracks/pages/create_video.php?ref=' . $ref . '&for_original=true');
        $browser->openAndWaitFor($direct, $close)->click($close)->assertVisible($edit);
        $resource = '#viewoverlay [data-resource-ref="' . $ref . '"]';
        $page->assertPresent($resource);
        $view_url = $page->page()->url();

        // The panel opens the first available tool automatically. Clicking it again would close it.
        $page->click($edit)->assertVisible($panel)->assertVisible($tracks);
        if ($page->attribute($tracks, 'aria-current') !== 'page') {
            $page->click($tracks);
        }
        $editor = null;
        $page->assertVisible($frame)->withinFrame($frame, static function ($child) use (&$editor): void {
            $editor = $child;
        });
        $option = $action === 'download' ? 'video_track_download' : 'video_track_save_alt';
        $editor->select('#video_track_format', 'Matroska')->click('label[for=' . $option . ']');
        $editor->page()->locator('#question_alternative_description')->waitFor([
            'state' => $action === 'download' ? 'hidden' : 'visible',
        ]);

        // Cancel the first discard, confirm the second and count submissions beyond the frame's lifetime.
        $page->script(<<<'JS'
            window.confirm = () => ++window.trackPrompts === 2;
            window.trackPrompts = 0;
            window.trackSubmits = 0;
            JS);
        $editor->script(<<<'JS'
            document.getElementById('video_tracks_create_form').addEventListener('submit', event => {
                event.preventDefault();
                window.parent.trackSubmits++;
            });
            JS);
        $editor->click($close);
        $page->assertScript('window.trackPrompts', 1)->assertVisible($frame);
        $editor->assertChecked('#' . $option)->assertSelected('#video_track_format', 'Matroska')->click($close);
        $page->assertNotPresent($frame)->assertVisible($edit . ':focus')->assertPresent($resource)
            ->assertScript('window.trackPrompts', 2)->assertScript('window.trackSubmits', 0);
        expect($page->page()->url())->toBe($view_url)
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

        $tab = $this->loginAsAdmin();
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
