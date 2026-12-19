<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

it('autosaves a checkbox and toggles its dependent setting without reloading', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $browser = new BrowserPage($this->loginAsAdmin());
    $browser->openAndWaitFor(
        $this->browserUrl('/pages/admin/admin_system_config.php?section=SystemConfigResourceViewSection'),
        '#SystemConfigResourceViewSection'
    );
    $browser->assertNotPresent('.SearchBreadcrumbs a[href$="/admin/admin_home.php"]')
        ->assertSeeIn('.SearchBreadcrumbs a', 'Configuration')
        ->click('.SearchBreadcrumbs a[href$="/admin/admin_system_config.php"]')
        ->assertVisible('#CentralSpace .admin-page-link-grid')
        ->assertPathIs('/pages/admin/admin_system_config.php');
    $page = $browser->getPage();
    $browser_page = $page->page();
    $browser_page->locator('.admin-page-link-grid a[href*="SystemConfigUploadingSection"]')->click();
    $page->assertSee('Configuration')->assertNotPresent('#applicationname');
    $option = $browser_page->locator('#replace_resource_preserve_option');
    $dependent = $browser_page->locator('#replace_resource_preserve_default');

    $option->waitFor(['state' => 'attached']);
    $page->assertNotChecked('#replace_resource_preserve_option');
    $dependent->waitFor(['state' => 'attached']);
    $dependent->waitFor(['state' => 'hidden']);
    $page->script('window.originalUploadSettingsPage = true');
    $option->check();
    $dependent->waitFor(['state' => 'visible', 'timeout' => 15000]);
    $page->assertChecked('#replace_resource_preserve_option');

    $option->uncheck();
    $dependent->waitFor(['state' => 'hidden', 'timeout' => 15000]);
    expect($page->script('window.originalUploadSettingsPage === true'))->toBeTrue();
    $page->assertNotChecked('#replace_resource_preserve_option');
})->after(function (): void {
    remove_config_option(null, 'replace_resource_preserve_option');
});

it('edits download usage options without reloading System Configuration', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $browser = (new BrowserPage($this->loginAsAdmin()))
        ->navigate($this->browserUrl('/pages/admin/admin_system_config.php'), [
            'waitUntil' => 'domcontentloaded',
            'timeout' => 15000,
        ]);
    $page = $browser->getPage();
    $browser_page = $page->page();
    $option = $browser_page->locator('#download_usage');
    $editor_selector = '#question_download_usage_options';
    $editor = $browser_page->locator($editor_selector);

    $browser_page->locator('.admin-page-link-grid a[href*="SystemConfigDownloadsSection"]')->click();
    $editor->waitFor(['state' => 'hidden']);
    $page->script('window.downloadUsageOriginalPage = true');
    $option->check();
    $editor->waitFor(['state' => 'visible']);
    expect($page->script('window.downloadUsageOriginalPage === true'))->toBeTrue();
    expect($page->script(<<<'JS'
        (() => {
            const question = document.getElementById('question_download_usage_options');
            const left = element => element.getBoundingClientRect().left;
            const inputs = Array.from(question.querySelectorAll('[data-option-id] input'));
            const column = left(inputs[0]);
            return getComputedStyle(question).display === 'flex'
                && inputs.every(input => left(input) === column)
                && left(question.querySelector('.FormHelp')) === column
                && left(question.querySelector('label')) < column;
        })()
        JS))->toBeTrue();
    $browser_page->locator("$editor_selector [data-remove-option] .icon-x")->first()
        ->waitFor(['state' => 'visible']);

    $browser_page->locator("$editor_selector [data-option-id='0'] input")->fill('Printed publications');
    $browser_page->locator("$editor_selector [data-option-id='1'] [data-remove-option]")->click();
    $browser_page->locator("$editor_selector [data-add-option]")->click();
    $browser_page->locator("$editor_selector [data-option-id='5'] input")->fill('Exhibition');
    $browser_page->locator("$editor_selector [data-option-id='5'] [data-move-option-up]")->click();
    $page->script(<<<'JS'
        (() => {
            const input = document.getElementById('download_usage_options');
            window.downloadUsageVersion = input.dataset.optionVersion;
            input.dataset.optionVersion = 'outdated';
        })()
        JS);
    $browser_page->locator("$editor_selector [data-save-options]")->click();
    $page->assertSeeIn(
        '#AutoSaveStatus-download_usage_options',
        'Could not save the options. Refresh the page to get the latest options.'
    );
    $page->script(<<<'JS'
        document.getElementById('download_usage_options').dataset.optionVersion = window.downloadUsageVersion
        JS);
    $browser_page->locator("$editor_selector [data-save-options]")->click();
    $browser_page->locator('#AutoSaveStatus-download_usage_options')->waitFor(['state' => 'hidden']);
    $stored = null;
    expect(get_config_option([], 'download_usage_options', $stored))->toBeTrue();
    expect(json_decode($stored, true))->toBe([
        'active' => [0 => 'Printed publications', 2 => 'Web', 3 => 'TV', 5 => 'Exhibition', 4 => 'Other'],
        'retired' => [1 => 'Print'],
        'order' => [0, 2, 3, 5, 4],
    ]);

    $option->uncheck();
    $editor->waitFor(['state' => 'hidden']);
    expect($page->script('window.downloadUsageOriginalPage === true'))->toBeTrue();
})->after(function (): void {
    remove_config_option(null, 'download_usage');
    remove_config_option(null, 'download_usage_options');
});

it('adds, reorders and removes metadata fields using the search field pickers', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $browser = (new BrowserPage($this->loginAsAdmin()))
        ->navigate($this->browserUrl('/pages/admin/admin_system_config.php'), [
            'waitUntil' => 'domcontentloaded',
            'timeout' => 15000,
        ]);
    $page = $browser->getPage();
    $browser_page = $page->page();
    $browser_page->locator('.admin-page-link-grid a[href*="SystemConfigSearchSection"]')->click();
    foreach (CONFIG_SEARCH_FIELD_LISTS as $setting) {
        $picker = $browser_page->locator("#question_{$setting} select[data-option-value]");
        $picker->first()->waitFor(['state' => 'visible']);
    }

    $editor = '#question_sort_fields';
    $browser_page->locator("$editor [data-add-option]")->click();
    $browser_page->locator("$editor [data-option-id='1'] select")->selectOption('8');
    $browser_page->locator("$editor [data-option-id='1'] [data-move-option-up]")->click();
    $browser_page->locator("$editor [data-save-options]")->click();
    $browser_page->locator('#AutoSaveStatus-sort_fields')->waitFor(['state' => 'hidden', 'timeout' => 15000]);
    $stored = null;
    expect(get_config_option([], 'sort_fields', $stored))->toBeTrue()->and($stored)->toBe('8,12');
    $browser_page->locator('#default_sort option[value="field8"]')->waitFor(['state' => 'attached']);

    $browser_page->locator("$editor [data-option-id='0'] [data-remove-option]")->click();
    $browser_page->locator("$editor [data-save-options]")->click();
    $browser_page->locator('#AutoSaveStatus-sort_fields')->waitFor(['state' => 'hidden', 'timeout' => 15000]);
    expect(get_config_option([], 'sort_fields', $stored))->toBeTrue()->and($stored)->toBe('8');
    $browser_page->locator('#default_sort option[value="field12"]')->waitFor(['state' => 'detached']);
})->after(function (): void {
    remove_config_option(null, 'sort_fields');
});

it('retains nested slideshow settings when either parent is switched off', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->systemSwitch('embedslideshow');
        $field = $fixtures->field('Slide caption ' . generateRandomTestID(12));
        expect($fixtures->systemOptions([
            'embedslideshow_textfield' => true,
            'embedslideshow_resourcedatatextfield' => $field,
        ]))->toBeTrue();

        $browser = new BrowserPage($this->loginAsAdmin());
        $browser->openAndWaitFor(
            $this->browserUrl('/pages/admin/admin_system_config.php?section=SystemConfigSharingSection'),
            '#embedslideshow_resourcedatatextfield'
        )->startAjaxTracking();
        $page = $browser->getPage();
        $browser_page = $page->page();
        $caption = $browser_page->locator('#embedslideshow_resourcedatatextfield');
        $text = $browser_page->locator('#embedslideshow_textfield');
        $size = $browser_page->locator('#embedslideshow_dynamic_size');
        $setting = $browser_page->locator('#embedslideshow');
        $page->script('window.originalSlideshowSettingsPage = true');

        $text->uncheck();
        $caption->waitFor(['state' => 'hidden']);
        $size->waitFor(['state' => 'visible']);
        $browser->waitForAjax();

        $setting->uncheck();
        $text->waitFor(['state' => 'hidden']);
        $size->waitFor(['state' => 'hidden']);
        $browser->waitForAjax();
        $setting->check();
        $text->waitFor(['state' => 'visible']);
        $caption->waitFor(['state' => 'hidden']);
        $size->waitFor(['state' => 'visible']);
        $browser->waitForAjax();
        $text->check();
        $caption->waitFor(['state' => 'visible']);
        $browser->waitForAjax();

        expect($page->script("document.getElementById('embedslideshow_resourcedatatextfield').value"))->toBe((string) $field)
            ->and($page->script('window.originalSlideshowSettingsPage === true'))->toBeTrue();
        expect(get_config_option([], 'embedslideshow_resourcedatatextfield', $value))->toBeTrue()
            ->and((int) $value)->toBe($field)
            ->and(get_config_option([], 'embedslideshow_textfield', $enabled))->toBeTrue()
            ->and((bool) $enabled)->toBeTrue();
    } finally {
        $fixtures->cleanUp();
    }
});

it('refreshes desktop and mobile navigation after saving public collections visibility', function (): void {
    $setting = 'public_collections_top_nav';
    $was_stored = get_config_option([], $setting, $previous);
    try {
        set_config_option(null, $setting, '0');
        $browser = new BrowserPage($this->loginAsAdmin());
        $browser->openAndWaitFor(
            $this->browserUrl('/pages/admin/admin_system_config.php?section=SystemConfigNavigationSection'),
            '#public_collections_top_nav'
        );
        $page = $browser->getPage();
        $page->script('window.originalNavigationSettings = true');
        $option = $page->page()->locator('#public_collections_top_nav');
        $link = 'nav.primary-navigation a[href$="/collection_public.php"]';
        $page->assertNotPresent($link);
        $option->check();
        foreach (['#header-container > ', '#header-container .actions > '] as $container) {
            $page->page()->locator($container . $link)->waitFor(['state' => 'attached']);
        }
        $option->uncheck();
        $page->page()->locator($link)->first()->waitFor(['state' => 'detached']);
        $page->assertNotPresent($link);
        expect($page->script('window.originalNavigationSettings === true'))->toBeTrue();
    } finally {
        if ($was_stored) {
            set_config_option(null, $setting, $previous);
        } else {
            remove_config_option(null, $setting);
        }
    }
});

it('searches across sections from a category and clears back to the configuration index', function (): void {
    $browser = new BrowserPage($this->loginAsAdmin());
    $browser->openAndWaitFor(
        $this->browserUrl('/pages/admin/admin_system_config.php?section=SystemConfigNavigationSection'),
        '#configsearch'
    );
    $page = $browser->getPage();
    $form = $page->page()->locator('#SearchSystemPages');
    $form->locator('input[name="filter"]')->fill('relate_on_upload_default');
    $form->locator('input[type="submit"]')->click();
    $browser->assertVisible('#system-config-search-results')
        ->assertNotPresent('.admin-page-link-grid');
    foreach (['enable_related_resources', 'relate_on_upload', 'relate_on_upload_default'] as $name) {
        $page->page()->locator('#system-config-search-results #' . $name)->waitFor(['state' => 'attached']);
    }
    $form->locator('input[name="clear_search"]')->click();
    $browser->assertVisible('.admin-page-link-grid')
        ->assertNotPresent('#system-config-search-results');
});

it('autosaves login security settings', function (int $width, bool $dark): void {
    $fixtures = new IntegrationFixtures();
    $config = getTestConfiguration();
    try {
        $settings = ['case_insensitive_username', 'login_autocomplete'];
        foreach ($settings as $name) {
            $stored = get_config_option([], $name, $previous);
            $fixtures->onCleanup(static fn () => $stored
                ? set_config_option(null, $name, $previous)
                : delete_config_option([], $name));
            set_config_option(null, $name, '1');
        }
        setTestConfiguration('$user_pref_appearance = "device";');
        $login = visit($this->browserUrl('/login.php'));
        $page = $this->loginAsAdmin($dark ? $login->inDarkMode() : $login);
        $page->page()->setViewportSize($width, 900);
        $browser = new BrowserPage($page);
        $url = $this->browserUrl('/pages/admin/admin_system_config.php?section=SystemConfigSecuritySection');
        $browser->openAndWaitFor($url, '#login_autocomplete');
        foreach ($settings as $name) {
            $page->assertChecked("#{$name}")->click("#{$name}");
            $browser->waitForAjax();
        }
        $browser->openAndWaitFor($url, '#login_autocomplete');
        $page->assertNotChecked('#case_insensitive_username')->assertNotChecked('#login_autocomplete')
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
    } finally {
        $fixtures->cleanUp();
        setTestConfiguration($config, false);
    }
})->with(['desktop light' => [1280, false], 'mobile dark' => [390, true]]);

it('links directly to both workflow editors without an activation switch', function (bool $dark): void {
    $fixtures = new IntegrationFixtures();
    $config = getTestConfiguration();
    try {
        setTestConfiguration('$user_pref_appearance = "device";');
        $login = visit($this->browserUrl('/login.php'));
        $page = $this->loginAsAdmin($dark ? $login->inDarkMode() : $login);
        $browser = new BrowserPage($page);
        $url = $this->browserUrl('/pages/admin/admin_system_config.php?section=SystemConfigActionsSection');
        $grid = '.admin-page-link-grid:has(a[href*="edit_workflow_states.php"])';
        $browser->openAndWaitFor($url, $grid);
        $page->assertNotPresent('#rse_workflow')->assertVisible($grid);
        foreach ([390, 499, 500, 950, 1450] as $width) {
            $page->page()->setViewportSize($width, 900);
            $page->assertScript(<<<'JS'
                (() => {
                    const row = document.querySelector(
                        '.admin-page-link-grid:has(a[href*="edit_workflow_states.php"])'
                    );
                    const cards = row.querySelectorAll('li > a');
                    const [a, b] = [...cards].map(card => card.getBoundingClientRect());
                    return cards.length === 2 && Math.abs(a.left - row.getBoundingClientRect().left) < 1
                        && b.right <= innerWidth && (innerWidth < 500 ? b.top > a.bottom : b.top === a.top);
                })()
                JS, true);
        }
        $target = $dark ? 'states' : 'actions';
        $path = "/pages/rse_workflow/edit_workflow_{$target}.php";
        $link = $page->page()->locator($grid . ' a[href$="' . $path . '"]');
        $link->hover();
        $link->focus();
        $link->press('Enter');
        $page->assertVisible($dark ? '#rse_workflow_table' : '#filterstate');
    } finally {
        $fixtures->cleanUp();
        setTestConfiguration($config, false);
    }
})->with(['light' => [false], 'dark' => [true]]);

it('opens system settings without searching and shows group-only settings', function (bool $dark): void {
    $fixtures = new IntegrationFixtures();
    $config = getTestConfiguration();
    try {
        $fixtures->systemSwitch('propose_changes', false);
        $fixtures->preserveSystemOptions(['cropper_formatarray', 'cropper_allowed_extensions']);
        expect($fixtures->systemOptions([
            'cropper_formatarray' => ['JPG', 'PNG'],
            'cropper_allowed_extensions' => ['TIFF', 'JPG', 'PNG', 'GIF', 'BMP', 'PSD'],
        ]))->toBeTrue();
        $group = $fixtures->group('Contributors ' . generateRandomTestID(8), 's');
        expect(set_usergroup_config_option($group, 'propose_changes', '1'))->toBeTrue();
        setTestConfiguration('$user_pref_appearance = "device";');
        $login = visit($this->browserUrl('/login.php'));
        $page = $this->loginAsAdmin($dark ? $login->inDarkMode() : $login);
        $browser = new BrowserPage($page);
        $link = '#CentralSpace .admin-page-link-grid a[href*="section=SystemConfigImageToolsSection"]';
        $browser->openAndWaitFor($this->browserUrl('/pages/admin/admin_system_config.php'), $link);
        foreach ([390, 1280] as $width) {
            $page->page()->setViewportSize($width, 900);
            $page->assertNotPresent('#CentralSpace a[href*="section=Setting_"]');
            foreach (array_unique(SYSTEM_CONFIG_OPTION_SECTIONS) as $section) {
                $page->assertVisible('#CentralSpace .admin-page-link-grid a[href*="section=' . $section . '"]');
            }
        }
        $page->page()->locator($link)->focus();
        $page->page()->locator($link)->press('Enter');
        $page->assertVisible('#cropper_transform_original')->assertNotPresent('#transform');
        foreach ([390 => 'cropper_formatarray', 1280 => 'cropper_allowed_extensions'] as $width => $name) {
            $page->page()->setViewportSize($width, 900);
            $selector = "#question_{$name} [data-formats]";
            $page->assertVisible($selector)->assertScript('document.documentElement.scrollWidth <= innerWidth', true);
            $input = $page->page()->locator("#{$name}-add");
            $input->fill('webp');
            $input->press('Enter');
            $browser->waitForAjax();
            $page->assertSeeIn($selector, 'WEBP');
            $remove = $page->page()->locator($selector . ' button[aria-label$=" PNG"]');
            $remove->hover();
            $remove->focus();
            $page->script('window.confirm = message => { window.formatPrompt = message; return false; }');
            $remove->click();
            $page->assertScript("window.formatPrompt.includes('PNG')", true)
                ->assertScript("jQuery('#{$name}').val().includes('PNG')", true);
            $page->script('window.confirm = () => true');
            $remove->click();
            $browser->waitForAjax();
            $page->assertScript("jQuery('#{$name}').val().includes('PNG')", false);
        }
        $browser->openAndWaitFor(
            $this->browserUrl('/pages/admin/admin_system_config.php?filter=Image%20tools'),
            '#cropper_transform_original'
        );
        $page->assertScript("jQuery('#cropper_formatarray').val()", 'JPG,WEBP')
            ->assertScript("jQuery('#cropper_allowed_extensions').val()", 'TIFF,JPG,GIF,BMP,PSD,WEBP');
        $browser->openAndWaitFor(
            $this->browserUrl('/pages/admin/admin_system_config.php?section=SystemConfigMetadataSection'),
            '#propose_changes_always_allow'
        );
        $page->assertNotChecked('#propose_changes');
        $browser->openAndWaitFor(
            $this->browserUrl('/pages/admin/admin_system_config.php?section=SystemConfigDownloadsSection'),
            '#question_conditional_terms .FormHelpInner'
        );
        foreach ([390, 1280] as $width) {
            $page->page()->setViewportSize($width, 900);
            $page->assertSeeIn('#question_conditional_terms .FormHelpInner', 'Editorial use only')
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
        }
        $url = $this->browserUrl('/pages/admin/admin_group_config_edit.php?ref=' . $group);
        $browser->openAndWaitFor($url, '#UsergroupConfig');
        $page->assertNotPresent('#UsergroupSystemConfigSection');
        $sections = [
            'UsergroupConfigUserInterfaceSection' => ['cookies_notification'],
            'SystemConfigSharingSection' => ['embeddocument', 'embedslideshow', 'embedvideo'],
            'SystemConfigDownloadsSection' => ['conditional_terms'],
            'SystemConfigMetadataSection' => ['propose_changes', 'track_field_history'],
            'SystemConfigResourceViewSection' => ['video_timestamp_links'],
        ];
        foreach ($sections as $id => $settings) {
            $heading = $page->page()->locator('.CollapsibleSectionHead:has(+ #' . $id . ')');
            $heading->focus();
            $heading->press('Enter');
            foreach ($settings as $setting) {
                $page->assertVisible("#{$id} #{$setting}");
            }
        }
        foreach ([1280, 390] as $width) {
            $page->page()->setViewportSize($width, 900);
            foreach (GROUP_CONFIG_SWITCHES as $setting) {
                $page->assertVisible('#UsergroupConfig #' . $setting);
            }
            foreach (array_diff(RETIRED_PLUGINS, GROUP_CONFIG_SWITCHES) as $name) {
                $page->assertNotPresent('#UsergroupConfig #' . $name);
            }
        }
        $browser->openAndWaitFor($url . '&filter=timestamp', '#video_timestamp_links');
        $page->assertNotPresent('#embedvideo');
    } finally {
        $fixtures->cleanUp();
        setTestConfiguration($config, false);
    }
})->with(['light' => [false], 'dark' => [true]]);
