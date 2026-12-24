<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

beforeEach(function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $this->fixtures = new IntegrationFixtures(['valid_upload_paths']);
});

afterEach(function (): void {
    $this->fixtures->cleanUp();
    setTestConfiguration('');
});

it('keeps the resource and a spinner visible until a keyword search returns', function (bool $dark): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    $ref = $this->fixtures->resource(1, 0);
    $field = $this->fixtures->field('Search ' . generateRandomTestID(12), 1, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $node = set_node(null, $field, generateRandomTestID(16), null, 10);
    expect($node)->toBeGreaterThan(0);
    add_resource_nodes($ref, [$node]);
    setTestConfiguration('$user_pref_appearance = "device"; $colour_theme = "blue";');
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($dark ? $login->inDarkMode() : $login->inLightMode());
    $keyword = ".resource-metadata-section [data-metadata-field='$field'] .fixedlistnodepill";
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref"))->assertVisible($keyword);
    $selector = encode_js_value($keyword);
    expect($page->script(<<<JS
        (() => {
            const pill = document.querySelector($selector);
            const label = pill.closest('[data-metadata-field]').querySelector('h3');
            return pill.getBoundingClientRect().top - label.getBoundingClientRect().bottom;
        })()
        JS))->toBe(8);
    $style = "getComputedStyle(document.querySelector($selector))";
    $background = $page->script("$style.backgroundColor");
    expect($background)->toBe('rgba(0, 0, 0, 0)')
        ->and($page->script("$style.borderTop"))->toBe('1px solid ' . $page->script("$style.color"))
        ->and($page->script("$style.borderRadius"))->toBe('16px');
    // Sample the rendered blue accent in sRGB, including relative CSS colours.
    [$red, , $blue] = $page->script(<<<JS
        (() => {
            const context = document.createElement('canvas').getContext('2d');
            context.fillStyle = $style.color;
            context.fillRect(0, 0, 1, 1);
            return Array.from(context.getImageData(0, 0, 1, 1).data);
        })()
        JS);
    expect($blue - $red)->toBeGreaterThan(100);
    $page->hover($keyword);
    expect($page->script("$style.backgroundColor"))->not->toBe($background);
    $page->script(<<<'JS'
        (() => {
            const ajax = jQuery.ajax;
            jQuery.ajax = function (options, ...args) {
                if (options.url?.includes('/pages/search.php')) {
                    jQuery.ajax = ajax;
                    window.finishSearch = () => ajax.call(this, options, ...args);
                    return;
                }
                return ajax.call(this, options, ...args);
            };
        })()
        JS);
    $page->click($keyword)->assertVisible('#viewoverlay .single-resource[aria-busy=true]');
    expect($page->script(<<<'JS'
        (() => {
            const spinner = getComputedStyle(document.getElementById('viewoverlay'), '::after');
            return [spinner.content, spinner.width, spinner.borderTopStyle];
        })()
        JS))->toBe(['""', '32px', 'solid']);
    $page->script('window.finishSearch()');
    $page->assertPathIs('/pages/search.php')->assertPresent("#ResourceShell$ref")
        ->assertNotPresent('#viewoverlay .single-resource');
})->with(['light' => false, 'dark' => true]);

it('styles and opens the Add and Edit location links in Info', function (bool $dark): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    $ref = $this->fixtures->resource(1, 0);
    setTestConfiguration(<<<'PHP'
        $disable_geocoding = false;
        $hide_geolocation_panel = false;
        $geo_tile_caching = false;
        $user_pref_appearance = 'device';
        PHP);
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($dark ? $login->inDarkMode() : $login->inLightMode());
    $page->resize(651, 844)->navigate($this->browserUrl("/pages/view.php?ref=$ref"));

    $open = static function (string $label, string $icon) use ($page): void {
        $link = '.resource-view-location > a';
        $page->assertSeeIn($link, $label)->assertVisible("$link > .$icon");
        $selector = encode_js_value($link);
        $page->script("document.querySelector($selector).scrollIntoView({block: 'center'})");
        $style = <<<JS
            (() => {
                const link = document.querySelector($selector);
                const style = getComputedStyle(link);
                return [style.fontSize, style.gap, style.textDecorationLine,
                    getComputedStyle(link.querySelector('i')).textDecorationLine,
                    getComputedStyle(link.querySelector('span')).textDecorationLine];
            })()
            JS;
        $expected = ['14px', '4px', 'none', 'none', 'underline'];
        expect($page->script($style))->toBe($expected);
        $page->hover($link);
        expect($page->script($style))->toBe($expected);
        $page->click("$link > .$icon")->assertVisible('#resource-location-coordinates');
    };
    $open($GLOBALS['lang']['location-add'], 'icon-plus');
    $page->fill('#resource-location-coordinates', '51.5, -0.12')
        ->click('[data-resource-location-editor] button[type=submit]');
    $open($GLOBALS['lang']['location-edit'], 'icon-pencil');
    $page->assertValue('#resource-location-coordinates', '51.5, -0.12');
})->with(['light' => false, 'dark' => true]);

it('opens and closes Transform on the left across layout changes', function (bool $reduced): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $ref = $this->fixtures->resource(1, 0);
    $image = get_temp_dir() . '/overlay-' . generateRandomTestID(12) . '.jpg';
    expect(imagejpeg(imagecreatetruecolor(400, 300), $image))->toBeTrue();
    $this->fixtures->onCleanup(static fn () => unlink($image));
    $GLOBALS['valid_upload_paths'][] = dirname($image);
    expect(upload_file($ref, true, false, false, $image, false, false))->toBeTrue();
    $page = $this->loginAsAdmin();
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref"))->assertPresent('.info-global-detail');
    $page->script('window.testReduced = ' . encode_js_value($reduced));
    $page->script(<<<'JS'
        (() => {
            const media = window.matchMedia.bind(window);
            window.matchMedia = query => query === '(prefers-reduced-motion: reduce)' ? {matches: window.testReduced} : media(query);
            window.toolSlides = [];
            window.travel = [];
            const animate = Element.prototype.animate;
            Element.prototype.animate = function (...args) {
                const animation = animate.apply(this, args);
                if (this.matches('.resource-image-panel-group')) {
                    window.toolSlides.push([!!this.querySelector('[data-resource-image-tools]'), ...args[0].map(frame => frame.transform)]);
                    const positions = [];
                    window.travel.push(positions);
                    const sample = () => {
                        if (animation.playState !== 'running') return;
                        positions.push(this.getBoundingClientRect().left);
                        requestAnimationFrame(sample);
                    };
                    animation.ready.then(sample);
                }
                return animation;
            };
        })()
        JS);
    $tool = '[data-resource-image-panel-target=edit]';
    $close = '[data-resource-image-panel=edit] [data-resource-image-panel-close]';
    $waitForSlide = static function () use ($page): void {
        $page->script(<<<'JS'
            Promise.all(document.querySelector('.resource-image-panel-group').getAnimations().map(a => a.finished))
            JS);
    };
    $open = static function () use ($page, $tool, $waitForSlide): void {
        $page->click($tool)->assertPresent('[data-image-edit-heading]');
        $waitForSlide();
    };
    $page->resize(1366, 850);
    $open();
    $flip = '#imagetool-toolbar a:has(.icon-flip-horizontal)';
    $style = "getComputedStyle(document.querySelector('$flip'))";
    $background = $page->script("$style.backgroundColor");
    $label = $page->script("document.querySelector('$flip').title");
    $page->hover($flip)->assertSeeIn('.resource-view-tooltip', $label);
    expect($page->script("document.querySelector('$flip').getAttribute('aria-label')"))->toBe($label);
    expect($page->script("$style.textDecorationLine"))->toBe('none')
        ->and($page->script("$style.backgroundColor"))->not->toBe($background);
    $page->hover('[data-image-crop-tool]')->assertVisible('.resource-view-tooltip')
        ->click('[data-image-crop-tool]')->assertNotPresent('.resource-view-tooltip')
        ->hover('.single-resource-header-text')->assertNotPresent('.resource-view-tooltip')
        ->keys('[data-image-crop-tool]', 'Tab')->keys(':focus', 'Shift+Tab')
        ->assertVisible('[data-image-crop-tool]:focus-visible')->assertVisible('.resource-view-tooltip')
        ->keys('[data-image-crop-tool]', 'Escape')->assertNotPresent('.resource-view-tooltip');
    $page->resize(390, 844)->click($close);
    $waitForSlide();
    expect($page->page()->locator('[data-resource-image-panel=edit]')->isHidden())->toBeTrue();
    $page->assertVisible($tool . ':focus');
    $page->assertNotPresent('.resource-view-tooltip');
    expect($page->script('window.toolSlides'))->toBe($reduced ? [] : [
        [true, 'translateX(-100%)', 'translateX(0)'], [true, 'translateX(0)', 'translateX(-100%)'],
    ]);
    if (!$reduced) {
        expect($page->script('window.travel[0].at(-1) - window.travel[0][0] > 20'))->toBeTrue();
        expect($page->script('window.travel[1][0] - window.travel[1].at(-1) > 20'))->toBeTrue();
    }
    $open();
    // A visible toolbar tooltip consumes Escape before the panel receives it.
    $page->hover('[data-image-edit-heading]')->assertNotPresent('.resource-view-tooltip');
    $page->page()->locator($close)->press('Escape');
    $waitForSlide();
    expect($page->page()->locator('[data-resource-image-panel=edit]')->isHidden())->toBeTrue();
    $page->assertVisible($tool . ':focus-visible')->assertNotPresent('.resource-view-tooltip');
    $open();
    $page->click('.tabs-container #files');
    $page->assertPresent('.single-resource-content .resource-content-overview');
    $waitForSlide();
    expect($page->page()->locator('[data-resource-image-panel=edit]')->isHidden())->toBeTrue();
    expect($page->script('document.activeElement.id'))->toBe('files');
    $page->assertNotPresent('.resource-view-tooltip');
    $page->script('void jQuery("#modal").html("<button>Close</button>").show().find("button").focus()');
    $page->page()->locator('#modal button')->press('Escape');
    $page->page()->locator('#modal')->waitFor(['state' => 'hidden']);
    $page->assertPresent('.single-resource-content .resource-content-overview');
})->with([false, true]);

it('uses the rendered subpage to choose its slide edge before and after a resize', function (
    string $kind,
    string $edge
): void {
    $ref = $this->fixtures->resource(1, 0);
    setTestConfiguration('$disable_geocoding = false; $hide_geolocation_panel = false;');
    [$tab, $link, $panel] = match ($kind) {
        'location' => ['info', '.resource-view-location a[data-resource-content-link]', '[data-resource-location-editor]'],
        'files' => ['files', 'a[href*="view/alternative_files.php"][data-resource-content-link]', '[data-alternative-manager]'],
        default => ['rights', '[data-segmented-panel]:not([hidden]) a[data-resource-rights-create]', '.resource-rights-editor'],
    };
    $params = ['ref' => $ref, 'tab' => $tab];
    if ($tab === 'rights') {
        $this->fixtures->plugin($kind);
        CheckDBStruct(RESOURCESPACE_BASE_PATH . "/plugins/$kind/dbstruct");
        $params['rights_panel'] = $kind === 'consentmanager' ? 'consents' : 'licenses';
    }
    $page = $this->loginAsAdmin();
    $page->resize(390, 844)->navigate(generateURL($this->browserUrl('/pages/view.php'), $params))->assertVisible($link);
    if ($tab === 'rights') {
        expect($page->script('document.querySelector(' . encode_js_value($link) . ').dataset.resourceRightsCreate'))
            ->toBe($params['rights_panel']);
    }
    $page->script(<<<'JS'
        (() => {
            const media = window.matchMedia.bind(window);
            window.matchMedia = query => query === '(prefers-reduced-motion: reduce)' ? {matches: false} : media(query);
            window.panelSlides = [];
            const animate = Element.prototype.animate;
            Element.prototype.animate = function (frames, options) {
                if (this.matches('.single-resource-content > .resource-content')) {
                    window.panelSlides.push(frames.map(frame => frame.transform));
                }
                return animate.call(this, frames, options);
            };
        })()
        JS);
    $page->click($link)->assertVisible($panel);
    $page->page()->locator('.single-resource-content:not([aria-busy])')->waitFor(['state' => 'visible']);
    $page->resize(1366, 850)->click("$panel [data-resource-content-transition=close]")->assertVisible($link);
    expect($page->script('window.panelSlides'))->toBe([[$edge, 'translateX(0)'], ['translateX(0)', $edge]]);
    $launcherOnLeft = $page->script('(() => {
        const link = document.querySelector(' . encode_js_value($link) . ');
        const box = link.getBoundingClientRect();
        const content = link.closest(".single-resource-content").getBoundingClientRect();
        return box.x + box.width / 2 < content.x + content.width / 2;
    })()');
    expect($launcherOnLeft)->toBe($edge === 'translateX(-100%)');
})->with([
    ['location', 'translateX(-100%)'],
    ['files', 'translateX(100%)'],
    ['consentmanager', 'translateX(100%)'],
    ['licensemanager', 'translateX(100%)'],
]);

it('centres fixed-list controls beside their labels and retains label activation', function (): void {
    $ref = $this->fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    foreach ([FIELD_TYPE_CHECK_BOX_LIST, FIELD_TYPE_RADIO_BUTTONS] as $type) {
        $field = $this->fixtures->field('Option test ' . $type, 0, $type);
        $node = set_node(null, $field, 'Example option', 0, 0);
        $page->navigate($this->browserUrl("/pages/view/edit.php?ref=$ref"));
        $control = $type === FIELD_TYPE_CHECK_BOX_LIST ? '#nodes_' . $node : 'input[type=radio][value="' . $node . '"]';
        $page->assertPresent($control);
        $page->script('window.choice = document.querySelector(' . encode_js_value($control) . ')');
        $page->script('window.choice.labels[0].scrollIntoView()');
        expect($page->script(<<<'JS'
            (() => {
                const control = window.choice.getBoundingClientRect();
                const label = window.choice.labels[0].getBoundingClientRect();
                return control.width === 36 && Math.abs(control.y + control.height / 2 - label.y - label.height / 2) <= 1;
            })()
            JS))->toBeTrue();
        $page->script('window.choice.labels[0].style.width = "4em"');
        expect($page->script('(() => {
            const box = window.choice.getBoundingClientRect();
            const label = window.choice.labels[0].getBoundingClientRect();
            return Math.abs(box.y + box.height / 2 - label.y - label.height / 2) <= 1;
        })()'))->toBeTrue();
        $page->click('label[for="' . $page->script('window.choice.id') . '"]')->assertChecked($control);
    }
});

it('fits localised Files requests for original and alternative files', function (): void {
    $ref = $this->fixtures->resource(1, 0, file_extension: 'txt');
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $ref]);
    $alt = add_alternative_file($ref, 'Alternative', '', 'alternative.txt', 'txt', 4);
    foreach ([-1, $alt] as $alternative) {
        file_put_contents(get_resource_path($ref, true, '', true, 'txt', alternative: $alternative), 'test');
    }
    $group = $this->fixtures->group(generateRandomTestID(16), 's,g,f*,q');
    $name = 'viewer' . generateRandomTestID(12);
    $user = $this->fixtures->user($name, $group);
    $password = 'RequestFixture123!';
    ps_query('UPDATE user SET password = ?, approved = 1, last_active = NOW() WHERE ref = ?', [
        's', rs_password_hash('RS' . $name . $password), 'i', $user,
    ]);
    $page = $this->loginAs($name, $password);
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref&tab=files"));
    foreach (['.resource-content-download[data-download-allowed="0"] a', '.resource-content-request'] as $selector) {
        $page->assertPresent($selector);
        expect($page->script('(() => {
            const a = document.querySelector(' . encode_js_value($selector) . ');
            const first = a.offsetWidth;
            a.textContent = "Demander cette ressource";
            return first > 36 && a.offsetWidth > first && a.scrollWidth <= a.clientWidth;
        })()'))->toBeTrue();
    }
});

it('sizes the Log column selector and applies its selected columns', function (): void {
    $ref = $this->fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    $summary = '.resource-log-columns summary';
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref&tab=log"))->assertPresent($summary);
    expect($page->script('(() => {
        const summary = document.querySelector(".resource-log-columns summary");
        const icon = summary.querySelector("i").getBoundingClientRect();
        return [summary.offsetHeight, getComputedStyle(summary.querySelector("span")).columnGap, icon.height];
    })()'))->toBe([30, '6px', 20]);
    $page->page()->locator($summary)->press('Enter');
    $page->check('.resource-log-columns [value=user]')->click('.resource-log-columns button[type=submit]')
        ->assertSeeIn('.LogTable th:last-child', $GLOBALS['lang']['user']);
    expect($page->script("getComputedStyle(document.querySelector('.LogTable')).borderRadius"))->toBe('4px');
});

it('opens a Log entry in the overlay and reverts a title change', function (int $width, bool $dark): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    $ref = $this->fixtures->resource(1, 0);
    $field = (int) $GLOBALS['view_title_field'];
    $original = 'Original ' . generateRandomTestID(16);
    $changed = 'Changed ' . generateRandomTestID(16);
    expect(update_field($ref, $field, $original))->toBeTrue();
    expect(update_field($ref, $field, $changed))->toBeTrue();
    $edits = ['r.type' => LOG_CODE_EDITED, 'r.resource_type_field' => $field];
    $entry = get_resource_log($ref, 1, $edits)['data'][0];
    expect($entry['previous_value'])->toBe($original);

    setTestConfiguration('$user_pref_appearance = "device";');
    $login = visit($this->browserUrl('/login.php'));
    $page = new BrowserPage($this->loginAsAdmin($dark ? $login->inDarkMode() : $login->inLightMode()));
    $table = '#viewoverlay [data-resource-log] .LogTable';
    $link = "a[href*='log_ref={$entry['ref']}']";
    $detail = '#viewoverlay .single-resource-content [data-resource-log-entry]';
    $submit = "$detail button[type=submit]";
    $title = '#viewoverlay .single-resource-header-text';
    $page->resize($width, 844)
        ->openAndWaitFor($this->browserUrl("/pages/view.php?ref=$ref&tab=log"), $table)
        ->assertSeeIn($title, $changed)
        ->click('[data-resource-log-display-all]')->waitForAjax()
        ->assertSeeIn("$table th:last-child", $GLOBALS['lang']['user'])
        ->assertVisible("$table $link")->keys("$table $link", 'Enter')->waitForAjax()
        ->assertVisible("$detail h1:focus")
        ->assertSeeIn("$detail table", $original)->assertSeeIn("$detail table", $changed)
        ->click("$detail [data-log-back]")->waitForAjax()
        ->assertVisible("$table $link:focus")
        ->assertSeeIn("$table th:last-child", $GLOBALS['lang']['user']);

    // Clicking a different cell in the same row must open the same entry.
    $page->click("$table tr:has($link) td:nth-child(2)")->waitForAjax()
        ->assertVisible("$detail details > summary")->assertMissing($submit)
        ->click("$detail details > summary")->assertVisible($submit)
        ->assertSeeIn("$detail details[open]", $original)
        ->assertScript(<<<'JS'
            () => {
                const panel = document.querySelector('#viewoverlay .single-resource-content');
                return panel.scrollWidth <= panel.clientWidth;
            }
            JS);
    expect(get_data_by_field($ref, $field))->toBe($changed);
    $page->click($submit)->waitForAjax()
        ->assertVisible($table)->assertNotPresent($detail)
        ->assertSeeIn($table, $GLOBALS['lang']['revert_log_note'])
        ->assertSeeIn($title, $original);
    expect(get_data_by_field($ref, $field))->toBe($original)
        ->and(get_resource_log($ref, 1, $edits)['data'][0]['previous_value'])->toBe($changed);
})->with(['light desktop' => [1366, false], 'dark phone' => [390, true]]);
