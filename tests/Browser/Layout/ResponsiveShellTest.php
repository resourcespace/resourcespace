<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
});
afterEach(function () use (&$fixtures): void {
    setTestConfiguration('');
    $fixtures?->cleanUp();
});

test('keeps dark-mode navigation and all collection bar states usable at 360 pixels', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    require_once RESOURCESPACE_BASE_PATH . '/include/dash_functions.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $store = $fixtures->temporaryFilestore();
    setTestConfiguration('$storagedir = ' . var_export($store, true) . '; $hide_real_filepath = true;');
    setTestConfiguration(<<<'CONFIG'
        $user_pref_appearance = 'device';
        $thumbs_default = 'hide';
        $resource_view_modal = false;
        $video_preview_original = true;
        $home_dash = true;
        $managed_home_dash = false;
        $xlthumbs = true;
        CONFIG);
    $user = (int) $GLOBALS['userref'];
    $previous = (int) get_user($user)['current_collection'];
    $collection = $fixtures->collection($user, 'Responsive ' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => set_user_collection($user, $previous));
    set_user_collection($user, $collection);
    $media = ['Images/image_1.jpg', 'Documents/basic.pdf', 'Videos/short_5seconds.mp4'];
    $refs = [];
    for ($i = 0; $i < 8; $i++) {
        if (isset($media[$i])) {
            $file = testFixture($media[$i]);
            $extension = pathinfo($file, PATHINFO_EXTENSION);
            $ref = $fixtures->resource($i + 1, 0, file_extension: $extension);
            expect(copy($file, get_resource_path($ref, true, '', true, $extension)))->toBeTrue()
                ->and(put_resource_data($ref, ['no_file' => 0]))->toBeTrue()
                ->and(update_field($ref, $GLOBALS['view_title_field'], 'Responsive ' . $extension))->toBeTrue();
            if ($extension !== 'mp4') {
                expect(create_previews($ref, extension: $extension, ingested: true, checksum_required: false, onlysizes: ['pre', 'thm']))
                    ->toBeTrue();
            }
        } else {
            $ref = $fixtures->resource(1, 0);
        }
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        $refs[] = $ref;
    }

    $tile = create_dash_tile(
        'pages/ajax/dash_tile.php?tltype=ftxt',
        'pages/search.php?search=!collection' . $collection,
        'Mobile search ' . $collection,
        0,
        false,
        'append',
        false
    );
    $fixtures->onCleanup(static fn () => delete_dash_tile($tile, true, true));
    add_user_dash_tile($user, $tile, 1000, false);
    $page = $this->loginAsAdmin(dark: true);
    $browser = new BrowserPage($page);
    $holder = '#CollectionDiv .collection-bar-holder';
    $toggle = "{$holder} .collection-bar-toggle-button";
    $bar = "{$holder} .collection-bar-actions-section";
    $search = '#header-container #SearchBox input[name=search]';
    $assert_shell = static function () use ($page, $search): void {
        $page->assertVisible('#header-container')->assertVisible($search)->assertVisible('#CentralSpace');
        expect($page->script(<<<'JS'
            (() => {
                const style = getComputedStyle(document.documentElement);
                const dark = style.getPropertyValue('--colour-neutral-1000').trim();
                return dark !== '' && dark === style.getPropertyValue('--colour-surface-50').trim();
            })()
            JS))->toBeTrue();
    };

    $page->page()->setViewportSize(360, 780);
    $assert_shell();
    $tile_link = "#HomePanelContainer a.DashTile[tile='{$tile}']";
    $browser->openAndWaitFor($this->browserUrl('/pages/home.php'), $tile_link);
    $page->assertSeeIn($tile_link, 'Mobile search ' . $collection);
    $page->page()->locator("{$holder}.state-closed")->waitFor(['state' => 'visible']);
    $page->click($toggle)->assertVisible("{$holder}.state-actions .collection-bar-actions-section");
    $page->assertVisible("{$bar} select[name=collection]");
    $page->click($toggle)->assertVisible("{$holder}.state-closed");
    $page->click($toggle)->click("{$bar} .show-thumbs-button");
    $page->assertVisible("{$holder}.state-thumbs .collection-bar-thumbnail-row");
    expect($page->page()->locator("{$holder} .collection-bar-resource-card")->count())->toBe(8);

    $scroller = "{$holder} .collection-bar-thumbnail-row";
    $page->click("{$holder} button.thumbnail-row-arrow.right");
    $page->script(<<<JS
        (() => new Promise((resolve, reject) => {
            const row = document.querySelector('{$scroller}');
            const start = performance.now();
            const check = () => {
                if (row.scrollLeft > 0) return resolve(true);
                if (performance.now() - start > 1500) return reject('Collection thumbnail row did not scroll');
                requestAnimationFrame(check);
            };
            check();
        }))()
        JS);
    $page->click($toggle)->assertVisible("{$holder}.state-closed");

    foreach ([600, 900] as $width) {
        $page->resize($width, 780)->click($toggle);
        if (!$page->page()->locator("{$holder}.state-thumbs")->count()) {
            $page->click("{$bar} .show-thumbs-button");
        }
        $page->assertVisible($scroller)->click("{$bar} .show-thumbs-button");
        $page->assertVisible("{$holder}.state-actions select[name=collection]");
        $page->assertScript(<<<'JS'
            () => ['.collection-bar-toggle-button', '.collection-bar-actions-section select[name=collection]', '.show-thumbs-button'].every(selector => {
                const rect = document.querySelector('#CollectionDiv ' + selector).getBoundingClientRect();
                return rect.width > 0 && rect.left >= -1 && rect.right <= innerWidth + 1;
            })
            JS);
        $page->click($toggle)->assertVisible("{$holder}.state-closed");
    }
    $page->resize(360, 780);
    $query = $this->browserUrl('/pages/search.php');
    $collection_search = ['search' => '!collection' . $collection];
    $first_result = "#CentralSpace #ResourceShell{$refs[0]}";
    $browser->click($tile_link)->waitForAjax();
    $page->page()->locator($first_result)->waitFor(['state' => 'visible']);
    $assert_shell();
    foreach (['list' => 'tr', 'xlthumbs' => '.xl', 'thumbs' => '.normal'] as $display => $selector) {
        $browser->openAndWaitFor(generateURL($query, $collection_search, ['display' => $display]), "#CentralSpace {$selector}#ResourceShell{$refs[0]}");
        $assert_shell();
    }
    $page->page()->setViewportSize(1280, 800);
    $assert_shell();
    $page->page()->setViewportSize(360, 780);
    $page->page()->locator($first_result . ' a.resource-card-image')->click(['noWaitAfter' => true]);
    $page->assertVisible('#viewoverlay [data-resource-close]');
    $assert_shell();
    $previews = [['jpg', '> img'], ['pdf', '.resource-document-preview img'], ['mp4', 'video']];
    foreach ($previews as $index => [$extension, $media]) {
        $ref = $refs[$index];
        $selector = '#viewoverlay .preview-image-container ' . $media;
        $browser->openAndWaitFor($this->browserUrl("/pages/view.php?ref={$ref}"), $selector)->waitForAjax();
        $page->assertSeeIn('#viewoverlay', 'Responsive ' . $extension);
        $assert_shell();
        $bounds = $page->script('() => {
            const element = document.querySelector(' . encode_js_value($selector) . ');
            const rect = element.getBoundingClientRect();
            return [rect.width, rect.left, rect.right, innerWidth];
        }');
        expect($bounds[0])->toBeGreaterThan(0)
            ->and($bounds[1])->toBeGreaterThanOrEqual(-1)
            ->and($bounds[2])->toBeLessThanOrEqual($bounds[3] + 1);
    }
});

test('the account menu shows the full name above the links without overflowing', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $id = generateRandomTestID(12);
    $username = 'member' . $id;
    $password = 'Member2!' . $id;
    $fullname = 'Sam <Lee> & ' . str_repeat('W', 40);
    $user = $fixtures->user($username);
    expect(save_user($user, ['approved' => 1, 'fullname' => $fullname, 'password' => $password]))->toBeTrue();

    $page = $this->loginAs($username, $password);
    foreach ([1440, 360] as $width) {
        $page->resize($width, 780)->click('#user-menu-toggle')
            ->assertVisible('#user-menu-panel #profile_link')
            ->assertSeeIn('.user-menu-links > .user-menu-name:first-child', $fullname)
            ->assertScript(<<<'JS'
                () => {
                    const panel = document.querySelector('#user-menu-panel');
                    return panel.scrollWidth <= panel.clientWidth;
                }
                JS);
        $page->page()->locator('#profile_link')->press('Escape');
        $page->page()->locator('#user-menu-panel')->waitFor(['state' => 'hidden']);
    }
});

test('uses the shared segmented tabs in the admin menu', function (bool $dark): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$user_pref_appearance = "device";');
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($dark ? $login->inDarkMode() : $login->inLightMode());
    $tabs = '#admin-menu-content .segmented-control-container .segmented-control';
    foreach ([1440, 360] as $width) {
        $page->resize($width, 800)->click('#admin-menu-toggle')
            ->assertVisible($tabs)->assertVisible('#admin-menu-admin')
            ->hover('#admin-menu-tab-system');
        $page->page()->locator('#admin-menu-tab-admin')->press('ArrowRight');
        $page->assertVisible('#admin-menu-system')
            ->assertVisible('#admin-menu-tab-system[aria-selected=true]:focus-visible')
            ->assertScript(<<<'JS'
                (() => {
                    const panel = document.querySelector('#admin-menu-panel');
                    const group = panel.querySelector('.segmented-control');
                    const selected = group.querySelector('[aria-selected=true]');
                    return panel.scrollWidth <= panel.clientWidth
                        && parseFloat(getComputedStyle(group).borderRadius) >= 20
                        && parseFloat(getComputedStyle(selected).borderRadius) >= 20
                        && getComputedStyle(selected).backgroundColor !== getComputedStyle(group).backgroundColor;
                })()
                JS);
        $page->click('#admin-menu-tab-config')->assertVisible('#admin-menu-config');
        $page->page()->locator('#admin-menu-tab-config')->press('Escape');
        $page->page()->locator('#admin-menu-panel')->waitFor(['state' => 'hidden']);
    }
})->with([false, true]);

test('switches header menus on desktop and dismisses the account menu on mobile', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$offline_job_queue = true;');
    $page = $this->loginAsAdmin()->resize(1440, 900);
    $page->click('#admin-menu-toggle')->assertVisible('#admin-menu-panel');
    $page->click('#user-menu-toggle')->assertVisible('#user-menu-panel #profile_link');
    $page->page()->locator('#admin-menu-panel')->waitFor(['state' => 'hidden']);
    $page->click('[aria-controls="messages-menu-panel"]')->assertVisible('#messages-menu-panel #messages-list');
    $page->page()->locator('#user-menu-panel')->waitFor(['state' => 'hidden']);
    $page->click('[aria-controls="messages-menu-panel"]');
    $page->page()->locator('#messages-menu-panel')->waitFor(['state' => 'hidden']);

    $close_selector = '#header-container [data-menu-trigger-close]';
    $page->resize(360, 780)->click('#admin-menu-toggle')->assertVisible($close_selector);
    $page->click($close_selector)->resize(360, 780)->click('#user-menu-toggle')
        ->assertVisible('#user-menu-panel #profile_link');
    foreach ([360, 600] as $width) {
        $page->resize($width, 780)->hover('#user-menu-panel #profile_link');
        $page->assertVisible('.user-menu [data-menu-trigger-close]');
        $page->assertScript(<<<'JS'
            (() => {
                const panel = document.querySelector('#user-menu-panel').getBoundingClientRect();
                return panel.left >= 0 && panel.right <= innerWidth && panel.bottom <= innerHeight;
            })()
            JS);
    }
    $page->click('.user-menu [data-menu-trigger-close]');
    $page->page()->locator('#user-menu-panel')->waitFor(['state' => 'hidden']);
    $page->assertVisible('#user-menu-toggle:focus')->assertNoJavaScriptErrors();
});
