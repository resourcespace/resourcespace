<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;
use Pest\Browser\Playwright\Playwright;

test('dashboard slideshow decodes both images and loops with overlapping fades at the configured interval', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/slideshow_functions.php';
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    $original_config = getTestConfiguration();
    $original_folder = $GLOBALS['homeanim_folder'];
    try {
        $directory = get_temp_dir(false, 'home-slides-' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => rcRmdir($directory));
        $folder = substr($directory, strlen(RESOURCESPACE_BASE_PATH) + 1);
        $GLOBALS['homeanim_folder'] = $folder;
        setTestConfiguration('$homeanim_folder = ' . var_export($folder, true) . ';'
            . '$static_slideshow_image = false; $slideshow_photo_delay = 2;');
        $expected = [];
        foreach ([[225, 25, 25], [25, 25, 225]] as $index => $colour) {
            $slide = set_slideshow(null, $fixtures->resource(1, 0), 1, 0);
            expect($slide)->toBeInt()->toBeGreaterThan(0);
            $fixtures->onCleanup(static fn () => delete_slideshow($slide));
            $image = imagecreatetruecolor(64, 40);
            imagefill($image, 0, 0, imagecolorallocate($image, ...$colour));
            expect(imagejpeg($image, $directory . '/' . $slide . '.jpg'))->toBeTrue();
            $expected[$slide] = $index === 0 ? 'red' : 'blue';
        }

        $page = $this->loginAsAdmin();
        $page->page()->locator('#hero_banner .hero-slide.active')->waitFor(['state' => 'visible']);
        $frames = $page->page()->evaluate(<<<'JS'
            async () => Promise.all([...document.querySelectorAll('#hero_banner .hero-slide')].map(async slide => {
                const image = new Image();
                const background = getComputedStyle(slide).backgroundImage;
                image.src = background.slice(4, -1).replace(/^["']|["']$/g, '');
                await image.decode();
                const context = document.createElement('canvas').getContext('2d');
                context.drawImage(image, 0, 0);
                const [red, , blue] = context.getImageData(1, 1, 1, 1).data;
                return {
                    ref: Number(new URL(image.src).searchParams.get('slideshow')),
                    colour: red > blue ? 'red' : 'blue', width: image.naturalWidth, height: image.naturalHeight,
                };
            }))
            JS);
        expect($frames)->toHaveCount(2);
        expect(array_column($frames, 'colour', 'ref'))->toEqual($expected);
        foreach ($frames as $frame) {
            expect([$frame['width'], $frame['height']])->toBe([64, 40]);
        }

        $observation = Playwright::usingTimeout(12_000, fn () => $page->page()->evaluate(<<<'JS'
            async () => {
                const slides = [...document.querySelectorAll('#hero_banner .hero-slide')];
                const active = () => slides.findIndex(slide => slide.classList.contains('active'));
                const opacity = slide => Number(getComputedStyle(slide).opacity);
                const nextFrame = () => new Promise(resolve => requestAnimationFrame(resolve));
                const start = performance.now();
                const deadline = start + 9500;
                while (performance.now() < deadline && opacity(slides[active()]) < 0.99) await nextFrame();
                const sequence = [active()];
                const times = [];
                let minOpacitySum = 2;
                let overlap = 0;
                let middleOfFade = false;
                while (performance.now() < deadline) {
                    const now = await nextFrame();
                    const index = active();
                    if (index !== sequence.at(-1)) {
                        sequence.push(index);
                        times.push(now);
                        middleOfFade = false;
                    }
                    const values = slides.map(opacity);
                    minOpacitySum = Math.min(minOpacitySum, values[0] + values[1]);
                    if (times.length && !middleOfFade && values.every(value => value > 0.1 && value < 0.9)) {
                        overlap++;
                        middleOfFade = true;
                    }
                    if (times.length === 2 && middleOfFade && values[index] > 0.99) break;
                }
                return { sequence, interval: times[1] - times[0], overlap, minOpacitySum };
            }
            JS));
        $first = $observation['sequence'][0];
        expect($observation['sequence'])->toBe([$first, 1 - $first, $first])
            ->and($observation['interval'])->toBeGreaterThan(1500)->toBeLessThan(3000)
            ->and($observation['overlap'])->toBe(2)
            ->and($observation['minOpacitySum'])->toBeGreaterThan(0.9);
    } finally {
        try {
            $fixtures->cleanUp();
        } finally {
            $GLOBALS['homeanim_folder'] = $original_folder;
            setTestConfiguration($original_config, false);
        }
    }
});
