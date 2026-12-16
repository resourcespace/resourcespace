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
    setTestConfiguration('$featured_collection_tiles_per_batch_target = 1;');
});
afterEach(function () use (&$fixtures): void {
    setTestConfiguration('');
    $fixtures?->cleanUp();
});

it('keeps the optional hierarchy open and highlights the current collection across navigation', function (
    int $width,
    bool $dark,
) use (&$fixtures): void {
    $user = (int) $GLOBALS['userref'];
    setTestConfiguration('$user_pref_appearance = "device"; $resource_view_modal = false;');
    $suffix = generateRandomTestID(10);
    $parent = $fixtures->collection($user, 'Hierarchy parent ' . $suffix);
    $leaf = $fixtures->collection($user, 'Hierarchy leaf ' . $suffix . ' with a name that wraps onto multiple lines');
    $other = $fixtures->collection($user, 'Hierarchy other ' . $suffix);
    $other_child = $fixtures->collection($user, 'Hierarchy other child ' . $suffix);
    foreach ([$parent => 0, $leaf => $parent, $other => 0, $other_child => $other] as $ref => $category) {
        save_collection($ref, ['featured_collections_changes' => [
            'update_parent' => $category, 'force_featured_collection_type' => true,
        ]]);
    }
    $resource = $fixtures->resource(1, 0);
    $another = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $leaf))->toBeTrue()
        ->and(add_resource_to_collection($another, $leaf))->toBeTrue();
    $previous = featured_collection_hierarchy_is_open();
    $fixtures->onCleanup(static fn () => set_featured_collection_hierarchy_open($previous));
    expect(set_featured_collection_hierarchy_open(false))->toBeTrue();

    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($dark ? $login->inDarkMode() : $login);
    $page->page()->setViewportSize($width, 900);
    $browser = new BrowserPage($page);
    $category_url = $this->browserUrl('/pages/collections_featured.php?parent=' . $parent);
    $browser->openAndWaitFor($category_url, '#fc-hierarchy-toggle');
    $panel = '#fc-hierarchy-panel';
    $toggle_all = $panel . ' [data-fc-action="toggle-all"]';
    $leaf_link = $panel . ' a:has-text("Hierarchy leaf ' . $suffix . '")';
    $other_branch = '[aria-controls="fc-hierarchy-branch-' . $other . '"]';
    $other_link = $panel . ' a:has-text("Hierarchy other child ' . $suffix . '")';
    $tile = '.FeaturedSimpleTile[href$="search=%21collection' . $leaf . '"]';
    $page->assertVisible($tile)->assertVisible('.page-title .BreadcrumbsBox')
        ->assertScript("document.querySelector('#fc-hierarchy-panel').hidden")
        ->assertScript("!performance.getEntriesByType('resource').some(e => e.name.includes('featured_collection_hierarchy.php'))");
    $toggle_right = $page->script("document.querySelector('#fc-hierarchy-toggle').getBoundingClientRect().right");
    $page->page()->locator('#fc-hierarchy-toggle')->press('Enter');
    $page->page()->locator($leaf_link)->waitFor(['state' => 'visible']);
    $page->assertScript("getComputedStyle(document.querySelector('.fc-hierarchy-tree li')).paddingBottom === '0px'");
    expect(abs($toggle_right - $page->script("document.querySelector('#fc-hierarchy-toggle').getBoundingClientRect().right")))
        ->toBeLessThan(2);
    $page->assertVisible($panel . ' a[aria-current="page"]:has-text("Hierarchy parent ' . $suffix . '")')
        ->assertNotPresent($other_link)->assertSeeIn($toggle_all, 'Collapse all');
    $page->assertPresent($leaf_link . ' .icon-layout-dashboard')
        ->assertPresent($panel . ' a[aria-current="page"] .icon-folder');
    $page->assertScript(<<<'JS'
        (() => {
            const folder = document.querySelector('#fc-hierarchy-panel a[aria-current="page"] .icon-folder');
            const style = getComputedStyle(folder);
            const verticalOffset = Number.parseFloat(style.translate.split(' ')[1]);
            const rowStyle = getComputedStyle(folder.closest('.fc-hierarchy-row'));
            return verticalOffset > 0 && verticalOffset < 3 && style.fontWeight === '400'
                && rowStyle.columnGap === '4px'
                && getComputedStyle(folder.parentElement).columnGap === '6px';
        })()
        JS);
    if ($width > 1235) {
        $positions = <<<'JS'
            ['#fc-hierarchy-panel', '.fc-hierarchy-content'].map(selector => {
                const {left, top, width} = document.querySelector(selector).getBoundingClientRect();
                return [left, top, width];
            })
            JS;
        $before = $page->script($positions);
        $page->click('.BreadcrumbsBox .top-right-menu')
            ->click('.BreadcrumbsBox .flyout-menu .icon-square-pen')
            ->assertVisible('#modal #collectionform');
        expect($page->script($positions))->toBe($before);
        $page->script('ModalClose()');
        $page->assertNotPresent('#modal #collectionform');
        expect($page->script($positions))->toBe($before);
    }
    $page->page()->locator($other_branch)->click();
    $page->assertVisible($other_link);
    $page->page()->locator($leaf_link)->click();
    $page->page()->locator($leaf_link . '[aria-current="page"]')->waitFor(['state' => 'visible']);
    $page->assertVisible('#ResourceShell' . $resource)->assertVisible($other_link);
    $page->page()->locator($leaf_link)->hover();
    $page->assertScript(<<<'JS'
        (() => {
            const link = document.querySelector('#fc-hierarchy-panel a[aria-current="page"]');
            const label = link.querySelector('span');
            const icon = link.querySelector('i');
            const lineHeight = parseFloat(getComputedStyle(label).lineHeight);
            const labelBounds = label.getBoundingClientRect();
            const iconBounds = icon.getBoundingClientRect();
            const iconStyle = getComputedStyle(icon);
            return labelBounds.height > lineHeight
                && Math.abs(iconBounds.top - labelBounds.top) < lineHeight / 3
                && Number.parseFloat(iconStyle.translate.split(' ')[1]) > 0
                && getComputedStyle(link).columnGap === '6px'
                && link.matches(':hover') && getComputedStyle(link).textDecorationLine === 'none'
                && iconStyle.textDecorationLine === 'none'
                && getComputedStyle(label).textDecorationLine === 'underline'
                && iconStyle.fontWeight === '400' && iconStyle.fontSynthesis === 'none';
        })()
        JS);
    $page->assertVisible('.page-title .BreadcrumbsBox')
        ->assertVisible('.fc-hierarchy-content .SearchSticky #SearchResultFound')
        ->assertPresent('#sort_order_selection option[data-url*="featured_navigation=1"]');
    $page->assertScript(sprintf(<<<'JS'
        (() => {
            const toolbar = document.querySelector('.fc-hierarchy-content .SearchSticky .TopInpageNavLeft');
            const controls = Array.from(toolbar.children)
                .filter(control => control.matches('.InpageNavLeftBlock') && control.getClientRects().length);
            const centres = controls.map(control => {
                const bounds = control.getBoundingClientRect();
                return bounds.top + bounds.height / 2;
            });
            return toolbar.scrollWidth <= toolbar.clientWidth + 1
                && (%s || Math.max(...centres) - Math.min(...centres) < 2);
        })()
        JS, $width <= 768 ? 'true' : 'false'));
    $page->assertScript(sprintf(<<<'JS'
        (() => {
            const panel = document.querySelector('#fc-hierarchy-panel').getBoundingClientRect();
            const content = document.querySelector('.fc-hierarchy-content').getBoundingClientRect();
            return %s ? panel.bottom <= content.top : panel.right <= content.left;
        })()
        JS, $width <= 768 ? 'true' : 'false'));
    expect(featured_collection_hierarchy_is_open())->toBeTrue();

    $first = $page->page()->locator('.resource-card-image')->first();
    $first->click(['noWaitAfter' => true]);
    $page->assertVisible('.backtoresults .nextLink');
    $current = "new URL(document.querySelector('.backtoresults .upLink').href).searchParams.get('ref')";
    $first_ref = $page->script($current);
    $browser->click('.backtoresults .nextLink')->waitForAjax();
    expect($page->script($current))->toBe($first_ref === (string) $resource ? (string) $another : (string) $resource);
    $browser->click('.backtoresults .upLink')->waitForAjax();
    $page->assertVisible($panel . ' a[aria-current="page"]:has-text("Hierarchy leaf ' . $suffix . '")');

    $standard = $this->browserUrl('/pages/search.php?search=%21collection' . $leaf);
    $browser->openAndWaitFor($standard, '#ResourceShell' . $resource);
    $page->assertNotPresent('#fc-hierarchy-layout')->assertVisible('#SearchResultFound');
    $browser->openAndWaitFor($category_url, $leaf_link);
    $page->assertVisible($other_link);
    $page->page()->locator($toggle_all)->click();
    $page->assertNotPresent($other_link)->assertSeeIn($toggle_all, 'Expand all');
    $page->page()->locator($toggle_all)->press('Enter');
    $page->assertVisible($leaf_link)->assertVisible($other_link)->assertSeeIn($toggle_all, 'Collapse all');
    $page->page()->locator('[aria-controls="fc-hierarchy-branch-' . $parent . '"]')->click();
    $page->assertSeeIn($toggle_all, 'Collapse all');
    $page->page()->locator($other_branch)->click();
    $page->assertSeeIn($toggle_all, 'Expand all');
    $page->page()->locator('#fc-hierarchy-toggle')->click();
    $page->page()->locator($panel)->waitFor(['state' => 'hidden']);
    expect(featured_collection_hierarchy_is_open())->toBeFalse();

    if ($width > 768) {
        $page->page()->setViewportSize(1880, 900);
    }
    $featured_results = $this->browserUrl('/pages/search.php?featured_navigation=1&search=%21collection' . $leaf);
    $browser->openAndWaitFor($featured_results, '#ResourceShell' . $resource);
    $page->assertScript(sprintf(<<<'JS'
        (() => {
            const result = document.getElementById('ResourceShell%d').getBoundingClientRect();
            const header = document.querySelector('.config-banner-content').getBoundingClientRect();
            const grid = document.getElementById('CentralSpaceResources').getBoundingClientRect();
            const toolbar = document.querySelector('.fc-hierarchy-content .SearchSticky .TopInpageNavLeft');
            const upload = toolbar.querySelector('button:has(.icon-upload)').getBoundingClientRect();
            const count = toolbar.querySelector('#SearchResultFound').getBoundingClientRect();
            return Math.abs(result.left - header.left) < 2
                && Math.abs(grid.width - header.width) < 2
                && Math.abs(upload.right - toolbar.getBoundingClientRect().right) < 2
                && (window.innerWidth <= 768 || Math.abs(upload.top + upload.height / 2 - count.top - count.height / 2) < 2);
        })()
        JS, $resource));
})->with(['desktop light' => [1280, false], 'desktop dark' => [1600, true], 'mobile dark' => [390, true]]);

it('edits featured tiles and follows the description link', function (bool $dark, bool $leaf) use (&$fixtures): void {
    setTestConfiguration('$user_pref_appearance = "device";');
    $user = (int) $GLOBALS['userref'];
    $suffix = generateRandomTestID(10);
    $parent = $fixtures->collection($user, 'Parent ' . $suffix);
    $collection = $fixtures->collection($user, 'Folder ' . $suffix);
    $levels = [$parent => 0, $collection => $parent];
    if (!$leaf) {
        $levels[$fixtures->collection($user, 'Child ' . $suffix)] = $collection;
    }
    foreach ($levels as $ref => $category) {
        save_collection($ref, ['featured_collections_changes' => [
            'update_parent' => $category, 'force_featured_collection_type' => true,
        ]]);
    }

    if ($leaf) {
        $resource = $fixtures->resource(1, 0);
        expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    }
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($dark ? $login->inDarkMode() : $login);
    $page->page()->setViewportSize($dark ? 390 : 1440, 900);
    $tile = '#FeaturedSimpleTile_' . md5('fc_' . $collection);
    $url = $this->browserUrl('/pages/collections_featured.php?parent=' . $parent);
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor($url, $tile);
    $page->click($tile . ' .top-right-menu i')->click($tile . ' .icon-square-pen')
        ->assertVisible('#DashTileSize')->assertValue('#DashTileSize', '')->assertChecked('#tile_style_image');
    $page->assertScript(<<<'JS'
        (() => {
            const range = document.createRange();
            range.selectNodeContents(document.querySelector('label[for="tile_style_ftxt"]'));
            return range.getClientRects().length === 1;
        })()
        JS);
    $description = 'Read <b>this</b> & explore ' . $suffix;
    $page->page()->locator('#DashTileSize')->selectOption('double');
    $page->page()->locator('#tile_style_ftxt')->check();
    $page->page()->locator('#collectionform #description')->fill($description);
    $page->click('#collectionform input[name=save]')->assertVisible($tile . '.fc-double-width .tile-freetext');
    $page->assertSeeIn($tile, $description)->assertNotPresent($tile . ' b')
        ->assertNotPresent($tile . ' .featured-tile-image-container')->assertNotPresent($tile . ' h2')
        ->assertNotPresent($tile . ' .featured-collection-ajax-load');
    $page->assertScript("getComputedStyle(document.querySelector('$tile')).gridColumnStart === 'span 2'");
    $page->click($tile . ' .tile-freetext p');
    if ($leaf) {
        $page->assertVisible('#ResourceShell' . $resource);
    } else {
        $page->assertSee('Child ' . $suffix);
    }
    $browser->openAndWaitFor($url, $tile);
    $page->click($tile . ' .top-right-menu i')->click($tile . ' .icon-square-pen')
        ->assertValue('#DashTileSize', 'double')->assertChecked('#tile_style_ftxt');
    $page->page()->locator('#tile_style_image')->check();
    $page->click('#collectionform input[name=save]')->assertVisible($tile . '.fc-double-width h2');
    $cover = "document.querySelector('$tile .featured-tile-image-container').getBoundingClientRect().height";
    $height = $page->script($cover);
    $page->click($tile . ' .top-right-menu i')->click($tile . ' .icon-square-pen');
    $page->page()->locator('#DashTileSize')->selectOption('');
    $page->click('#collectionform input[name=save]')->assertVisible($tile . ':not(.fc-double-width) h2')
        ->assertNotPresent($tile . '.fc-double-width');
    expect($height)->toBeGreaterThan(0)->and($page->script($cover))->toBe($height);
})->with([
    'desktop folder' => [false, false],
    'mobile folder' => [true, false],
    'desktop collection' => [false, true],
    'mobile collection' => [true, true],
]);

test('keeps loaded featured collection tiles in complete rows after a responsive resize', function () use (
    &$fixtures,
): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $user = (int) $GLOBALS['userref'];
    $suffix = generateRandomTestID(12);
    $parent = $fixtures->collection($user, "Responsive FC parent {$suffix}");
    save_collection($parent, [
        'featured_collections_changes' => [
            'update_parent' => 0,
            'force_featured_collection_type' => true,
        ],
    ]);

    for ($index = 0; $index < 40; $index++) {
        $child = $fixtures->collection($user, "Responsive FC {$index} {$suffix}");
        save_collection($child, [
            'featured_collections_changes' => [
                'update_parent' => $parent,
                'force_featured_collection_type' => true,
            ],
        ]);
    }

    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $page->page()->setViewportSize(1000, 420);
    $browser = new BrowserPage($page);
    $url = generateURL($this->browserUrl('/pages/collections_featured.php'), ['parent' => $parent]);
    $browser->openAndWaitFor($url, '.BasicsBox.FeaturedSimpleLinks')->startAjaxTracking()->waitForAjax(20_000, 750);

    $row_state = static function () use ($page): array {
        return $page->script(<<<'JS'
            (() => {
                const container = document.querySelector('.BasicsBox.FeaturedSimpleLinks');
                const columns = getComputedStyle(container).gridTemplateColumns.split(' ').filter(Boolean).length;
                const tiles = container.querySelectorAll(
                    'a.FeaturedSimpleTile:not(.featured-collection-action-tile)'
                ).length;

                return {
                    columns,
                    tiles,
                    placeholders: container.querySelectorAll('.featured-collection-row-placeholder').length,
                    hasMore: document.getElementById('featured-collection-batch-loading') !== null,
                };
            })()
            JS);
    };

    $initial = $row_state();
    expect($initial['columns'])->toBe(3)
        ->and($initial['tiles'])->toBeGreaterThan(0)
        ->and($initial['tiles'] % $initial['columns'])->toBe(0)
        ->and($initial['placeholders'])->toBe(0)
        ->and($initial['hasMore'])->toBeTrue();

    $page->page()->setViewportSize(1200, 420);
    $browser->waitForAjax(20_000, 750);

    $resized = $row_state();
    expect($resized['columns'])->toBe(4)
        ->and($resized['tiles'])->toBeGreaterThanOrEqual($initial['tiles'])
        ->and($resized['tiles'] % $resized['columns'])->toBe(0)
        ->and($resized['placeholders'])->toBe(0)
        ->and($resized['hasMore'])->toBeTrue();
});

test('ignores an obsolete batch callback after CentralSpace navigation', function (
    string $navigationMethod,
) use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $user = (int) $GLOBALS['userref'];
    $suffix = generateRandomTestID(12);
    $parents = [];
    $childCounts = [2, 16];

    foreach ($childCounts as $parentIndex => $childCount) {
        $parent = $fixtures->collection($user, "Batch race parent {$parentIndex} {$suffix}");
        save_collection($parent, [
            'featured_collections_changes' => [
                'update_parent' => 0,
                'force_featured_collection_type' => true,
            ],
        ]);
        $parents[] = $parent;

        for ($index = 0; $index < $childCount; $index++) {
            $childName = "Batch race {$parentIndex} child {$index} {$suffix}";
            $child = $fixtures->collection($user, $childName);
            save_collection($child, [
                'featured_collections_changes' => [
                    'update_parent' => $parent,
                    'force_featured_collection_type' => true,
                ],
            ]);
        }
    }

    [$parentA, $parentB] = $parents;
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $page->page()->setViewportSize(1000, 420);
    $urlA = generateURL($this->browserUrl('/pages/collections_featured.php'), ['parent' => $parentA]);
    $urlB = generateURL($this->browserUrl('/pages/collections_featured.php'), ['parent' => $parentB]);

    $page->script(sprintf(<<<'JS'
        (() => {
            const originalAjax = window.jQuery.ajax.bind(window.jQuery);
            const gates = {
                pageA: {parent: %d, captured: false, ready: false, aborted: false},
                pageB: {parent: %d, captured: false, ready: false, aborted: false},
            };

            window.__featuredCollectionBatchRace = {
                gates,
                release(name) {
                    const gate = gates[name];
                    if (!gate.ready) {
                        throw new Error(`Featured Collection batch gate ${name} is not ready`);
                    }
                    gate.success?.();
                    gate.error?.();
                    gate.complete?.();
                    gate.released = true;
                },
            };

            window.jQuery.ajax = function(url, options) {
                const settings = typeof url === 'object' ? url : options;
                const requestUrl = typeof url === 'object' ? settings?.url : url;
                const parent = parseInt(settings?.data?.parent, 10);
                const gate = Object.values(gates).find(function(candidate) {
                    return candidate.parent === parent && !candidate.captured;
                });

                if (!requestUrl?.includes('featured_collection_tiles.php') || !gate) {
                    return originalAjax(...arguments);
                }

                gate.captured = true;
                const gatedSettings = {
                    ...settings,
                    success: function(...args) {
                        const callbackContext = this;
                        gate.success = function() {
                            settings.success?.apply(callbackContext, args);
                        };
                    },
                    error: function(...args) {
                        const callbackContext = this;
                        gate.error = function() {
                            settings.error?.apply(callbackContext, args);
                        };
                    },
                    complete: function(...args) {
                        const callbackContext = this;
                        gate.complete = function() {
                            settings.complete?.apply(callbackContext, args);
                        };
                        gate.ready = true;
                    },
                };

                const request = typeof url === 'object'
                    ? originalAjax(gatedSettings)
                    : originalAjax(url, gatedSettings);
                const originalAbort = request.abort.bind(request);
                request.abort = function(...args) {
                    gate.aborted = true;
                    return originalAbort(...args);
                };

                return request;
            };
        })()
        JS, $parentA, $parentB));

    $page->script('CentralSpaceLoad(' . encode_js_value($urlA) . ', true)');
    $page->script(<<<'JS'
        (() => new Promise((resolve, reject) => {
            const deadline = Date.now() + 15000;
            const check = () => {
                if (window.__featuredCollectionBatchRace.gates.pageA.ready) {
                    resolve(true);
                    return;
                }
                if (Date.now() >= deadline) {
                    reject(new Error('Timed out waiting for the delayed page A batch'));
                    return;
                }
                window.setTimeout(check, 25);
            };
            check();
        }))()
        JS);

    if ($navigationMethod === 'CentralSpaceLoad') {
        $page->script('CentralSpaceLoad(' . encode_js_value($urlB) . ', true)');
    } else {
        $searchTerm = encode_js_value("Batch race search {$suffix}");
        $page->script(<<<JS
            (() => {
                const form = document.getElementById('simple_search_form');
                window.__featuredCollectionBatchRace.originalContainer =
                    document.querySelector('.BasicsBox.FeaturedSimpleLinks');
                form.querySelector('[name="search"]').value = {$searchTerm};
                CentralSpacePost(form, true);
            })()
            JS);
        $page->script(<<<'JS'
            (() => new Promise((resolve, reject) => {
                const deadline = Date.now() + 15000;
                const check = () => {
                    const race = window.__featuredCollectionBatchRace;
                    if (
                        !document.documentElement.contains(race.originalContainer)
                        && race.gates.pageA.aborted
                    ) {
                        resolve(true);
                        return;
                    }
                    if (Date.now() >= deadline) {
                        reject(new Error('Timed out waiting for CentralSpacePost cleanup'));
                        return;
                    }
                    window.setTimeout(check, 25);
                };
                check();
            }))()
            JS);
        $page->script('CentralSpaceLoad(' . encode_js_value($urlB) . ', true)');
    }
    $page->script(sprintf(<<<'JS'
        (() => new Promise((resolve, reject) => {
            const deadline = Date.now() + 15000;
            const check = () => {
                const container = document.querySelector('.BasicsBox.FeaturedSimpleLinks');
                const loader = container?.querySelector('#featured-collection-batch-loading');
                if (
                    window.featuredCollectionConfig?.parent === %d
                    && window.__featuredCollectionBatchRace.gates.pageB.ready
                    && loader
                ) {
                    resolve(true);
                    return;
                }
                if (Date.now() >= deadline) {
                    reject(new Error('Timed out waiting for the delayed page B batch'));
                    return;
                }
                window.setTimeout(check, 25);
            };
            check();
        }))()
        JS, $parentB));

    $page->script("window.__featuredCollectionBatchRace.release('pageA')");
    $pageBState = $page->script(<<<'JS'
        (() => {
            const container = document.querySelector('.BasicsBox.FeaturedSimpleLinks');
            return {
                parent: window.featuredCollectionConfig?.parent,
                obsoleteRequestAborted: window.__featuredCollectionBatchRace.gates.pageA.aborted,
                hasLoader: Boolean(container?.querySelector('#featured-collection-batch-loading')),
                tiles: container?.querySelectorAll(
                    'a.FeaturedSimpleTile:not(.featured-collection-action-tile)'
                ).length,
            };
        })()
        JS);
    expect($pageBState['parent'])->toBe($parentB)
        ->and($pageBState['obsoleteRequestAborted'])->toBeTrue()
        ->and($pageBState['hasLoader'])->toBeTrue()
        ->and($pageBState['tiles'])->toBeGreaterThan(0)
        ->and($pageBState['tiles'])->toBeLessThan($childCounts[1]);

    $page->script("window.__featuredCollectionBatchRace.release('pageB')");
    $finalTileCount = $page->script(sprintf(<<<'JS'
        (() => new Promise((resolve, reject) => {
            const expectedTiles = %d;
            const deadline = Date.now() + 20000;
            const check = () => {
                const container = document.querySelector('.BasicsBox.FeaturedSimpleLinks');
                const loader = container?.querySelector('#featured-collection-batch-loading');
                const tiles = container?.querySelectorAll(
                    'a.FeaturedSimpleTile:not(.featured-collection-action-tile)'
                ).length ?? 0;

                if (tiles === expectedTiles && !loader) {
                    resolve(tiles);
                    return;
                }
                if (Date.now() >= deadline) {
                    reject(new Error(`Timed out with ${tiles} of ${expectedTiles} page B tiles loaded`));
                    return;
                }
                loader?.scrollIntoView({block: 'center'});
                window.setTimeout(check, 50);
            };
            check();
        }))()
        JS, $childCounts[1]));

    expect($finalTileCount)->toBe($childCounts[1]);
})->with(['CentralSpaceLoad', 'CentralSpacePost']);
