<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

it('masks sensitive images until an explicit reveal in the overlay', function (bool $lightbox): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Sensitive image previews require ImageMagick.');
    }
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures(['data_joins', 'always_make_previews']);
    $configuration = getTestConfiguration();
    try {
        setTestConfiguration($lightbox ? '$user_pref_appearance = "light";' : '$user_pref_appearance = "dark";');
        setTestConfiguration('$image_preview_zoom = true;');
        $GLOBALS['always_make_previews'][] = 'scr';
        $plugin = 'sensitive_images';
        $fixtures->plugin($plugin);
        $fixtures->preserveSystemOptions(['image_toolbar_allowed_extensions']);
        expect($fixtures->systemOptions(['image_toolbar_allowed_extensions' => $lightbox ? ['JPG'] : []]))->toBeTrue();
        $field = $fixtures->field('Sensitive image reason', 1);
        $GLOBALS['data_joins'][] = $field;
        check_db_structs();
        $flagged = $fixtures->resource(1, 0, file_extension: 'jpg');
        $standard = $fixtures->resource(1, 0, file_extension: 'jpg');
        foreach ([$flagged, $standard] as $resource) {
            $original = get_resource_path($resource, true, '', true, 'jpg');
            expect(copy(testFixture('Images/simple_with_embedded_metadata.jpg'), $original))->toBeTrue();
            create_previews($resource, extension: 'jpg', ingested: true, checksum_required: false);
            expect(get_resource_path($resource, true, 'pre', false, 'jpg'))->toBeFile();
        }
        $reason = 'Sensitive catalogue image';
        $errors = [];
        expect(update_field($flagged, $field, $reason, $errors))->toBeTrue();
        expect(update_related_resource($standard, $flagged))->toBeTrue();
        set_plugin_config($plugin, ['sensitive_images_field' => $field, 'sensitive_images_blur_level' => 8]);

        $page = $this->loginAsAdmin();
        $browser = new BrowserPage($page);
        $search = generateURL($this->browserUrl('/pages/search.php'), [
            'search' => '!list' . $flagged . ':' . $standard, 'display' => 'thumbs',
        ]);
        $flagged_card = '#CentralSpaceResources #ResourceShell' . $flagged;
        $standard_card = '#CentralSpaceResources #ResourceShell' . $standard;
        $browser->openAndWaitFor($search, $flagged_card . ' img');
        $page->assertScript("getComputedStyle(document.querySelector('{$flagged_card} img')).filter", 'blur(8px)')
            ->assertScript("getComputedStyle(document.querySelector('{$flagged_card}'), '::before').content", '"!"')
            ->assertScript("getComputedStyle(document.querySelector('{$flagged_card}'), '::before').color", 'rgb(255, 255, 255)')
            ->assertScript("getComputedStyle(document.querySelector('{$standard_card} img')).filter", 'none');

        set_plugin_config($plugin, ['sensitive_images_field' => $field, 'sensitive_images_blur_level' => 18]);
        $browser->openAndWaitFor($search, $flagged_card . ' img');
        $page->assertScript("getComputedStyle(document.querySelector('{$flagged_card} img')).filter", 'blur(18px)');
        $page->page()->locator($flagged_card . ' a.resource-card-image')->click([
            'position' => ['x' => 10, 'y' => 10],
            'noWaitAfter' => true,
            'timeout' => 15_000,
        ]);
        $preview = '#viewoverlay .preview-image-container > img';
        $reveal = '#viewoverlay .sensitive-image-reveal';
        $zoom = '#viewoverlay [data-resource-image-panel-target="zoom"]';
        $page->assertVisible($preview)->assertVisible($reveal)->assertSeeIn($reveal, $reason)
            ->assertNotPresent($zoom)
            ->assertScript("getComputedStyle(document.querySelector('$preview')).filter", 'blur(34px)');
        $control = $page->page()->locator($reveal);
        $check_label = static function () use ($page): void {
            $page->assertScript(<<<'JS'
                () => {
                    const button = document.querySelector('#viewoverlay .sensitive-image-reveal');
                    const label = button.querySelector('span');
                    const box = label.getBoundingClientRect();
                    const style = getComputedStyle(label);
                    const luminance = colour => {
                        const [r, g, b] = colour.match(/[\d.]+/g).map(value => {
                            const c = Number(value) / 255;
                            return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
                        });
                        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
                    };
                    const text = luminance(style.color);
                    const bg = luminance(style.backgroundColor);
                    const ratio = (Math.max(text, bg) + 0.05) / (Math.min(text, bg) + 0.05);
                    return ratio >= 4.5 && box.left >= 0 && box.right <= innerWidth
                        && button.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2));
                }
                JS);
        };
        $check_label();
        $control->hover();
        $check_label();
        $page->resize(390, 844)->assertVisible($reveal);
        $control->press('Tab');
        $page->keys(':focus', 'Shift+Tab')->assertVisible($reveal . ':focus-visible');
        $check_label();
        if ($lightbox) {
            $control->press('Enter');
            $page->assertVisible('#lightbox .lb-image')
                ->assertScript("getComputedStyle(document.querySelector('#lightbox .lb-image')).filter", 'none')
                ->assertScript("document.querySelector('#lightbox .lb-image').naturalWidth > 0")
                ->assertScript("getComputedStyle(document.querySelector('$preview')).filter", 'blur(34px)');
        } else {
            $control->click();
            $page->assertNotPresent($reveal)
                ->assertScript("getComputedStyle(document.querySelector('$preview')).filter", 'none');
        }
        $card = '#viewoverlay .resource-related-grid img';
        $page->navigate($this->browserUrl("/pages/view.php?ref=$standard&tab=relations"))
            ->assertVisible($preview)->assertNotPresent($reveal)
            ->assertScript("getComputedStyle(document.querySelector('$preview')).filter", 'none')
            ->assertVisible($card)
            ->assertScript("getComputedStyle(document.querySelector('$card')).filter", 'blur(18px)');
        if ($lightbox) {
            $page->assertVisible($zoom);
        }
        // A hidden reason must not be copied from the search join into the overlay.
        ps_query('UPDATE resource_type_field SET display_field = 0 WHERE ref = ?', ['i', $field]);
        $page->click($card)->assertVisible($reveal)->assertDontSeeIn($reveal, $reason)
            ->assertScript("getComputedStyle(document.querySelector('$preview')).filter", 'blur(34px)');
        $previous = ps_value('SELECT pull_images AS value FROM resource_type WHERE ref = ?', ['i', 2], 0);
        $fixtures->onCleanup(static fn () => save_resource_type(2, ['pull_images' => $previous]));
        expect(save_resource_type(2, ['pull_images' => true]))->toBeTrue();
        $parent = $fixtures->resource(2, 0);
        expect(update_related_resource($parent, $flagged))->toBeTrue();
        $page->navigate($this->browserUrl("/pages/view.php?ref=$parent"))
            ->assertVisible($reveal)->assertDontSeeIn($reveal, $reason)
            ->assertScript("getComputedStyle(document.querySelector('$preview')).filter", 'blur(34px)');
        // Let Info and navigation finish before deleting their resource fixtures.
        $browser->waitForAjax();
    } finally {
        setTestConfiguration($configuration, false);
        $fixtures->cleanUp();
        check_db_structs();
    }
})->with(['lightbox' => [true], 'inline' => [false]]);
