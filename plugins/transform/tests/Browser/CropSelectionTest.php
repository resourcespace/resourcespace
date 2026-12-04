<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

it('submits crop coordinates in preview pixels after rotate, flip and reset', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('transform');
        $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
        $original = get_resource_path($ref, true, '', true, 'jpg');
        expect(copy(testFixture('Images/simple_with_embedded_metadata.jpg'), $original))->toBeTrue();
        expect(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
        $page = $this->loginAsAdmin();
        $browser = new BrowserPage($page);
        $browser->openAndWaitFor($this->browserUrl("/plugins/transform/pages/crop.php?ref={$ref}"), '#cropimage');
        $page->click('[onclick*="toggleCropper()"]')->assertScript('cropper?.ready', true);
        $canvas = $page->page()->locator('.cropper-drag-box');
        $canvas->dragTo($canvas, [
            'steps' => 12,
            'sourcePosition' => ['x' => 12, 'y' => 20],
            'targetPosition' => ['x' => 92, 'y' => 65],
        ]);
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
    } finally {
        $fixtures->cleanUp();
    }
});
