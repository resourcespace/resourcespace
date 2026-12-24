<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures(['valid_upload_paths']);
    setTestConfiguration(<<<'CONFIG'
        $custom_cropper_preset_sizes = ['Test sizes' => [
            'Wide crop' => '160x100', 'Exact fit' => '800x1200',
            'Too wide' => '801x100', 'Too tall' => '100x1201', 'Width only' => '800',
        ]];
        CONFIG);
});

afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
    setTestConfiguration('');
});

it('matches a preview crop to the entered size and saves the target dimensions', function (
    int $viewport,
    bool $usePreset,
    array $manualSize,
    bool $legacyCoordinates = false
) use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $resource = $fixtures->resource(1, 0);
    $image = get_temp_dir() . '/crop-panel-' . generateRandomTestID(16) . '.jpg';
    $source = imagecreatetruecolor(800, 1200);
    for ($x = 0; $x < 800; $x += 4) {
        for ($y = 0; $y < 1200; $y += 6) {
            $color = imagecolorallocate($source, intdiv($x, 4), intdiv($y, 6), 80);
            imagefilledrectangle($source, $x, $y, $x + 3, $y + 5, $color);
        }
    }
    expect(imagejpeg($source, $image, 100))->toBeTrue();
    $fixtures->onCleanup(static fn () => unlink($image));
    $GLOBALS['valid_upload_paths'][] = dirname($image);
    expect(upload_file($resource, true, false, false, $image, false, false))->toBeTrue();

    $page = $this->loginAsAdmin();
    $browser = $page->page();
    $browser->setViewportSize($viewport, 850);
    $page->navigate($this->browserUrl('/pages/view.php?ref=' . $resource));
    $browser->locator('.single-resource-content .info-global-detail')->waitFor(['state' => 'visible']);
    $browser->locator('[data-resource-image-panel-target=edit]')->click();
    $browser->locator('[data-image-edit-heading]')->waitFor(['state' => 'visible']);
    $crop = $browser->locator('[data-image-crop-tool]');
    $crop->click();
    $browser->locator('#new_width')->waitFor(['state' => 'visible']);
    $browser->locator('[data-image-edit-heading]')->waitFor(['state' => 'hidden']);
    expect($crop->getAttribute('aria-pressed'))->toBe('true');
    expect($page->script("document.getElementById('imagetools_form').action"))->toEndWith('/image_crop.php');
    expect(trim($browser->locator('#original-width')->textContent()))->toBe('Original: 800px');
    expect(trim($browser->locator('#original-height')->textContent()))->toBe('Original: 1200px');

    $browser->locator('.cropper-container')->waitFor(['state' => 'visible', 'timeout' => 4000]);
    $page->assertScript('cropper?.ready', true);
    $preset = $browser->locator('#size_preset_select');
    if ($usePreset) {
        expect($page->script('Number(document.imagetools_form.width.value)'))->toBe(0);
        $preset->selectOption('160x100');
        $selection = $page->script('cropper.getData()');
        expect((int) $page->value('#width'))->toBe(160);
        expect(abs($selection['width'] / $selection['height'] - 1.6))->toBeLessThan(0.03);
        $preview = $page->script('cropper.getImageData()');
        expect(abs(2 * $selection['x'] + $selection['width'] - $preview['naturalWidth']))->toBeLessThan(2);
        expect(abs(2 * $selection['y'] + $selection['height'] - $preview['naturalHeight']))->toBeLessThan(2);
        $page->assertVisible('.cropper-crop-box');
        expect($page->script(<<<'JS'
            Array.from(document.querySelector('optgroup[label="Test sizes"]').children, option => option.disabled)
            JS))->toBe([false, false, true, true, false]);
        $preset->selectOption('800x1200');
        expect($page->script('document.imagetools_form.new_height.value'))->toBe('1200');
        $page->script('cropper.clear()');
        $preset->selectOption('800');
        expect($page->script('document.imagetools_form.new_height.value'))->toBe('');
        $page->assertVisible('.cropper-crop-box');
        $preset->selectOption('');
        $page->script('cropper.clear()');
    }

    $browser->locator('#new_width')->fill((string) $manualSize[0]);
    $browser->locator('#new_height')->fill((string) $manualSize[1]);
    $target = $page->script('[+document.imagetools_form.width.value, +document.imagetools_form.height.value]');
    foreach ($manualSize as $axis => $pixels) {
        expect($target[$axis])->toBeGreaterThan(0);
        if ($pixels !== null) {
            expect($target[$axis])->toBe($pixels);
        }
    }
    if ($usePreset) {
        $browser->locator('#size_preset_select')->selectOption('160x100');
        expect($page->script("[document.getElementById('new_width').value, document.getElementById('new_height').value]"))
            ->toBe(['160', '100']);
        $selection = $page->script('cropper.getData()');
        expect(abs($selection['width'] / $selection['height'] - 160 / 100))->toBeLessThan(0.03);
        $preset->selectOption('');
        $page->script('cropper.clear()');
        $preset->selectOption('160x100');
        $target = [160, 100];
    }
    $before = $page->script('[+document.imagetools_form.xcoord.value, +document.imagetools_form.ycoord.value]');
    $box = $browser->locator('.cropper-face');
    $canvas = $browser->locator('.cropper-canvas');
    $destination = $page->script(<<<'JS'
        (() => {
            const rect = document.querySelector('.cropper-face').getBoundingClientRect();
            const holder = document.querySelector('.cropper-canvas').getBoundingClientRect();
            return rect.width > holder.width / 2 && rect.height > holder.height / 2
                ? {x: holder.width - 1, y: holder.height - 1}
                : {x: rect.left + rect.width / 2 - holder.left + 30, y: rect.top + rect.height / 2 - holder.top + 45};
        })()
        JS);
    $box->dragTo($canvas, ['steps' => 12, 'targetPosition' => $destination, 'force' => true]);
    $after = $page->script(<<<'JS'
        (() => {
            const form = document.imagetools_form;
            const holder = document.querySelector('.cropper-canvas').getBoundingClientRect();
            const box = document.querySelector('.cropper-crop-box').getBoundingClientRect();
            return [+form.xcoord.value, +form.ycoord.value, +form.width.value, +form.height.value,
                box.width * 800 / holder.width, box.height * 1200 / holder.height];
        })()
        JS);
    expect($after[0])->toBeGreaterThan($before[0]);
    expect($after[1])->toBeGreaterThan($before[1]);
    expect(array_slice($after, 2, 2))->toBe($target);
    // The preview border is rounded to screen pixels.
    expect(abs($after[4] - $target[0]))->toBeLessThan(4);
    expect(abs($after[5] - $target[1]))->toBeLessThan(4);
    if ($manualSize === [641, 903]) {
        expect([$after[0] + $target[0], $after[1] + $target[1]])->toBe([800, 1200]);
    }
    if ($legacyCoordinates) {
        // A form opened before the change posts positions in the generated preview.
        $page->script(<<<'JS'
            (() => {
                const form = document.imagetools_form;
                const preview = document.getElementById('cropimage');
                for (const field of [form.xcoord, form.width]) field.value *= preview.naturalWidth / 800;
                for (const field of [form.ycoord, form.height]) field.value *= preview.naturalHeight / 1200;
                form.elements.crop_units.remove();
            })()
            JS);
    }
    $browser->locator('#filename_input')->fill('Crop fixture');
    $browser->locator('input[name=savealternative]')->click();
    $browser->locator('[data-resource-image-panel=edit]')->waitFor(['state' => 'hidden']);
    expect($page->script('window.cropper === null && !document.querySelector(".cropper-container")'))->toBeTrue();

    $alternatives = get_alternative_files($resource);
    expect($alternatives)->toHaveCount(1);
    $alternative = $alternatives[0];
    $path = get_resource_path(
        $resource,
        true,
        '',
        false,
        $alternative['file_extension'],
        true,
        1,
        false,
        '',
        $alternative['ref']
    );
    expect(array_slice(getimagesize($path), 0, 2))->toBe($target);

    $saved = imagecreatefromstring(file_get_contents($path));
    foreach ([[5, 5], [$target[0] - 6, $target[1] - 6]] as [$x, $y]) {
        $color = imagecolorsforindex($saved, imagecolorat($saved, $x, $y));
        expect(abs($color['red'] - intdiv($after[0] + $x, 4)))->toBeLessThan(4);
        expect(abs($color['green'] - intdiv($after[1] + $y, 6)))->toBeLessThan(4);
    }

    if ($usePreset) {
        $page->navigate($this->browserUrl('/pages/transform/crop.php?ref=' . $resource));
        $browser->locator('[onclick^="toggleCropper()"]')->click();
        $browser->locator('.cropper-container')->waitFor(['state' => 'visible', 'timeout' => 5000]);
        $browser->locator('#size_preset_select')->selectOption('160x100');
        expect($page->script('[+document.imagetools_form.width.value, +document.imagetools_form.height.value]'))
            ->toBe([160, 100]);
        expect($page->script('document.querySelector("#size_preset_select option[value=\"801x100\"]").disabled'))->toBeTrue();
        $browser->locator("a[onclick^=\"cropReload('rotate')\"]")->click();
        $browser->locator('#origwidth[value="1200"]')->waitFor(['state' => 'attached', 'timeout' => 10000]);
        $browser->locator('.cropper-container')->waitFor(['state' => 'visible']);
        expect($page->script('[+document.imagetools_form.width.value, +document.imagetools_form.height.value]'))
            ->toBe([100, 160]);
        expect($page->script('document.querySelector("#size_preset_select option[value=\"801x100\"]").disabled'))->toBeFalse();
        $page->script("CentralSpaceLoad(baseurl_short + 'pages/home.php');");
        $browser->locator('#HomePanelContainer')->waitFor(['state' => 'visible', 'timeout' => 8000]);
        expect($page->script('window.cropper === null && !document.querySelector(".cropper-container")'))->toBeTrue();
    }
})->with([
    'desktop preset' => [1366, true, [120, 180]],
    'manual size larger than preview' => [1366, false, [641, 903]],
    'height only' => [1366, false, [null, 180]],
    'width only' => [1366, false, [121, null]],
    'narrow manual size' => [600, false, [120, 180]],
    'previous form using preview coordinates' => [1366, false, [120, 180], true],
]);
