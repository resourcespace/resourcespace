<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

it('submits crop coordinates in preview pixels after rotate, flip and reset', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/slideshow_functions.php';
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->preserveSystemOptions(array_column(config_option_fields('transform'), 1));
        expect($fixtures->systemOptions(['cropper_enable_replace_slideshow' => true]))->toBeTrue();
        $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
        $original = get_resource_path($ref, true, '', true, 'jpg');
        expect(copy(testFixture('Images/simple_with_embedded_metadata.jpg'), $original))->toBeTrue();
        expect(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
        $source_hash = hash_file('sha256', $original);
        $page = $this->loginAsAdmin();
        $browser = new BrowserPage($page);
        $crop_url = $this->browserUrl("/pages/transform/crop.php?ref={$ref}");
        $browser->openAndWaitFor($crop_url, '#cropimage');
        $page->click('[onclick*="toggleCropper()"]')->assertScript('cropper?.ready', true);
        $select_area = static function () use ($page): void {
            $canvas = $page->page()->locator('.cropper-drag-box');
            $canvas->dragTo($canvas, [
                'steps' => 12,
                'sourcePosition' => ['x' => 12, 'y' => 20],
                'targetPosition' => ['x' => 92, 'y' => 65],
            ]);
        };
        $select_area();
        $width = (int) $page->value('#width');
        $height = (int) $page->value('#height');
        $x = (int) $page->value('#xcoord');
        $y = (int) $page->value('#ycoord');
        expect($width)->toBeGreaterThan(60)->and($height)->toBeGreaterThan(30);
        $image_height = (int) $page->script('document.querySelector("#cropimage").naturalHeight');
        $page->click('[onclick*="cropReload(\'rotate\')"]')
            ->assertValue('#width', (string) $height)->assertValue('#height', (string) $width)
            ->assertValue('#xcoord', (string) ($image_height - $y - $height))->assertValue('#ycoord', (string) $x);
        $page->click('[onclick*="cropReload(\'flipx\')"]')->assertValue('#xcoord', (string) $y);
        $page->click('[onclick*="cropReload(\'reset\')"]')->assertValue('#width', '0')->assertValue('#height', '0');
        $page->click('[onclick*="toggleCropper()"]')->select('#size_preset_select', '180x180')
            ->assertValue('#new_width', '180')->assertValue('#new_height', '180');

        // Use a fresh editor so the preview action receives the dragged crop in its original aspect ratio.
        $browser->openAndWaitFor($crop_url, '#cropimage');
        $page->click('input[name="saveaction"][value="preview"]')
            ->click('[onclick*="toggleCropper()"]')->assertScript('cropper?.ready', true);
        $select_area();
        $aspect = (float) $page->value('#width') / (float) $page->value('#height');
        $browser->click('input[name="preview"]')->waitForAjax(30_000)->assertVisible('#ResourceDownloadOptions');
        // Docking and undocking developer tools resizes the window after the AJAX return.
        $page->page()->setViewportSize(390, 800);
        $page->script("window.dispatchEvent(new Event('resize'))");
        $page->page()->setViewportSize(1280, 800);
        $page->assertNoJavaScriptErrors();
        $preview = get_resource_path($ref, true, 'pre', false, 'jpg');
        [$actual_width, $actual_height] = getimagesize($preview);
        expect($actual_width / $actual_height)->toEqualWithDelta($aspect, 0.03)
            ->and(hash_file('sha256', $original))->toBe($source_hash);

        $sequence = (int) ps_value('SELECT COALESCE(MAX(ref), 0) + 1 AS value FROM slideshow', [], 1);
        expect(file_exists(RESOURCESPACE_BASE_PATH . '/' . $GLOBALS['homeanim_folder'] . '/' . $sequence . '.jpg'))->toBeFalse();
        $fixtures->onCleanup(static function () use ($sequence, $ref): void {
            if ((int) ps_value('SELECT resource_ref AS value FROM slideshow WHERE ref = ?', ['i', $sequence], 0) === $ref) {
                delete_slideshow($sequence);
            }
        });
        $page->script('CentralSpaceLoad(' . encode_js_value($crop_url) . ', true)');
        $page->assertVisible('#cropimage')->click('input[name="saveaction"][value="slideshow"]')
            ->assertScript('cropper?.ready', true);
        $select_area();
        $page->type('input[name="sequence"]', (string) $sequence);
        $browser->click('input[name="submitTransformAction"]')->waitForAjax(30_000)->assertVisible('#HomePanelContainer');
        expect((int) ps_value('SELECT resource_ref AS value FROM slideshow WHERE ref = ?', ['i', $sequence], 0))->toBe($ref);
        $slide = get_slideshow_image_file_path($sequence);
        expect($slide)->toBeFile()->and(getimagesize($slide)['mime'])->toBe('image/jpeg');
    } finally {
        $fixtures->cleanUp();
    }
});
