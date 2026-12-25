<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
    setTestConfiguration('');
});

it('switches tabs on the first click even if a map control fails during removal', function () use (&$fixtures): void {
    setTestConfiguration('$disable_geocoding = false; $hide_geolocation_panel = false;');
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    expect(put_resource_data($ref, ['geo_lat' => 51.5, 'geo_long' => -0.12]))->toBeTrue();
    $page = $this->loginAsAdmin();
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref"))
        ->assertVisible('#viewoverlay .resource-location-map .leaflet-marker-icon');
    $page->script(<<<'JS'
        (() => {
            const remove = L.Map.prototype.remove;
            L.Map.prototype.remove = function () {
                L.Map.prototype.remove = remove;
                remove.call(this);
                window.removedMap = true;
                throw new Error('Map control failed to unload');
            };
        })()
        JS);
    $page->click('#viewoverlay #files')->assertVisible('#viewoverlay #files.active')
        ->assertScript('window.removedMap', true)
        ->click('#viewoverlay #info')->assertVisible('#viewoverlay .resource-location-map .leaflet-marker-icon')
        ->click('#viewoverlay #files')->assertVisible('#viewoverlay #files.active');
});

it('loads the metadata report once below Location when expanded', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    if (!get_utility_path('exiftool')) {
        $this->markTestSkipped('The metadata report requires ExifTool.');
    }
    setTestConfiguration('$metadata_report = true; $disable_geocoding = false; $exiftool_write = false;');
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue();

    $page = $this->loginAsAdmin();
    $report = '#viewoverlay .resource-metadata-report';
    $summary = $report . ' > summary';
    $requests = <<<'JS'
        performance.getEntriesByType('resource').filter(
            entry => new URL(entry.name).pathname.endsWith('/pages/ajax/metadata_report.php')
        ).length
        JS;
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref"))
        ->assertVisible('#viewoverlay .resource-view-location + .resource-metadata-report > summary')
        ->assertNotPresent($report . ' table');
    expect($page->script($requests))->toBe(0);
    $page->page()->locator($summary)->press('Enter');
    $page->assertSeeIn($report . ' table', 'imagewidth')
        ->assertCount($report . ' tr.ListviewTitleStyle th', 5)
        ->assertSeeIn($report . ' tr.ListviewTitleStyle th:first-child', $GLOBALS['lang']['admin_resource_type_field'])
        ->click($summary)->assertMissing($report . ' table')
        ->click($summary)->assertVisible($report . ' table');
    expect($page->script($requests))->toBe(1);

    $field = $fixtures->field('Qualified title');
    $columns = array_intersect_key(get_resource_type_field_columns(), ['exiftool_field' => true]);
    expect(save_resource_type_field($field, $columns, ['exiftool_field' => 'XMP-dc:Title']))->toBeTrue();
    clear_query_cache('schema');
    $mapped = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($mapped, true, '', true, 'jpg');
    expect(copy(testFixture('Images/simple_with_embedded_metadata.jpg'), $original))->toBeTrue();
    $page->navigate($this->browserUrl("/pages/view.php?ref=$mapped"))
        ->click($summary)
        ->assertSeeIn($report . ' table', 'Example image')
        ->assertSeeIn($report . ' table', 'Qualified title')
        ->assertCount($report . ' tr.ListviewTitleStyle th', 5)
        ->assertSeeIn($report . ' th:first-child', $GLOBALS['lang']['admin_resource_type_field']);
});

it('reveals the permitted image after loading the overlay and related thumbnail', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $parent = $fixtures->resource(1, 0, file_extension: 'jpg');
    $other = $fixtures->resource(1, 0, file_extension: 'jpg');
    foreach ([$parent, $other] as $ref) {
        $original = get_resource_path($ref, true, '', true, 'jpg');
        expect(copy(testFixture('Images/image_1.jpg'), $original))->toBeTrue();
        expect(create_previews($ref, extension: 'jpg', onlysizes: ['thm', 'pre']))->toBeTrue();
    }
    expect(update_related_resource($parent, $other))->toBeTrue();
    $page = $this->loginAsAdmin();
    $page->navigate($this->browserUrl("/pages/view.php?ref=$parent&tab=relations"));
    $main = '#viewoverlay .preview-image-container > img';
    $related = '#viewoverlay .resource-related-grid img';
    foreach ([$main, $related] as $selector) {
        $js_selector = encode_js_value($selector);
        $page->assertVisible($selector)->assertScript(<<<JS
            () => {
                const image = document.querySelector($js_selector);
                return image.naturalWidth > 0 && !image.hasAttribute('data-preview-placeholder')
                    && image.style.content === '' && getComputedStyle(image).filter === 'none';
            }
            JS);
    }
    // Inspect the actual fragments before the observer can clear a cached image's placeholder.
    $fragments = [
        "/pages/view.php?ref=$parent" => '.preview-image-container > img',
        "/pages/view/relations.php?ref=$parent" => '.resource-related-grid img',
        "/pages/view.php?ref=$parent&preview_only=true" => 'img',
    ];
    foreach ($fragments as $path => $selector) {
        $url = encode_js_value($this->browserUrl($path));
        $js_selector = encode_js_value($selector);
        expect($page->script(<<<JS
            async () => {
                const response = await fetch($url, {headers: {'X-Modal-Request': '1'}});
                const template = document.createElement('template');
                template.innerHTML = await response.text();
                const image = template.content.querySelector($js_selector);
                return response.ok && image?.dataset.previewPlaceholder?.startsWith('data:image/');
            }
            JS))->toBeTrue();
    }
});

it('opens one authorised Lightbox from the photo and toolbar across refreshes', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $fixtures->preserveSystemOptions(['image_toolbar_allowed_extensions']);
    expect($fixtures->systemOptions(['image_toolbar_allowed_extensions' => ['JPG']]))->toBeTrue();
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    expect(copy(testFixture('Images/simple_with_embedded_metadata.jpg'), $original))->toBeTrue();
    expect(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
    $view = $this->browserUrl("/pages/view.php?ref=$ref");
    $image = '#viewoverlay .preview-image-container > img';
    $toolbar = '#viewoverlay .preview-image-toolbar .image-toolbar-button[data-lightbox]';
    $page = $this->loginAsAdmin();
    $page->navigate($view)->assertVisible($toolbar);

    // Compare the first animation frame with the actual preview, including cached reopens.
    $page->script(<<<'JS'
        () => {
            window.lightboxStarts = [];
            jQuery(document).on('lightbox:change', () => queueMicrotask(() => {
                const box = document.querySelector('#lightbox .lb-outerContainer');
                const animation = box.getAnimations()[0];
                if (!animation) return;
                animation.currentTime = 0;
                const preview = document.querySelector('#viewoverlay .preview-image-container > img');
                const from = preview.getBoundingClientRect();
                const start = box.getBoundingClientRect();
                window.lightboxStarts.push(['left', 'top', 'width', 'height'].every(
                    key => Math.abs(start[key] - from[key]) < 1
                ));
            }));
        }
        JS);
    $check_preview = static function (string $trigger) use ($page, $toolbar): void {
        $page->assertVisible('#lightbox .lb-image')->assertMissing('#lightbox .lb-next')
            ->assertScript(<<<JS
                document.querySelector('#lightbox .lb-image').src === document.querySelector('$toolbar').href
                JS)
            ->click('#lightbox .lb-close')->assertMissing('#lightbox')->assertVisible($trigger . ':focus');
    };
    $page->click($image);
    $check_preview($image);
    $page->page()->locator($toolbar)->press('Enter');
    $check_preview($toolbar);
    expect($page->script('window.lightboxStarts'))->toBe([true, true]);

    // Refresh the media without replacing the toolbar.
    $original_src = $page->attribute($image, 'src');
    $page->script('ViewOverlayLoad(' . encode_js_value($view . '&refresh_preview=true') . ')');
    $page->assertVisible('#viewoverlay [data-refresh-upload-preview] .preview-image-container > img')
        ->assertScript("document.querySelector('$image').getAttribute('src') !== " . encode_js_value($original_src))
        ->assertVisible($image . ':not([data-preview-placeholder])')
        ->assertAttribute($image, 'aria-label', $page->attribute($toolbar, 'aria-label'));
    $page->page()->locator($image)->press('Space');
    $check_preview($image);
    $page->click($toolbar);
    $check_preview($toolbar);

    expect($fixtures->systemOptions(['image_toolbar_allowed_extensions' => []]))->toBeTrue();
    $page->navigate($view)->assertVisible($image)->assertNotPresent($toolbar)
        ->assertAttributeMissing($image, 'tabindex')->click($image)->assertMissing('#lightbox');
});

it('keeps the resource address and expanded preview in sync with search navigation', function (
    int $width,
    bool $dark
) use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $refs = [];
    foreach (['simple_with_embedded_metadata.jpg', 'image_1.jpg'] as $file) {
        $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
        $refs[] = $ref;
        expect(copy(testFixture('Images/' . $file), get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue();
        expect(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
    }
    $search = generateURL($this->browserUrl('/pages/search.php'), [
        'search' => '!list' . implode(':', $refs),
        'display' => 'thumbs',
    ]);
    setTestConfiguration('$user_pref_appearance = "device";');
    $page = $this->loginAsAdmin(dark: $dark);
    $card = '#CentralSpaceResources a.resource-card-image';
    $page->resize($width, 844)->navigate($search)->assertVisible('#ResourceShell' . $refs[0]);
    $first = (int) $page->script("new URL(document.querySelector('$card').href).searchParams.get('ref')");
    $second = $first === $refs[0] ? $refs[1] : $refs[0];
    $image = '#viewoverlay .preview-image-container > img';
    $centred = <<<'JS'
        () => {
            const image = document.querySelector('#lightbox .lb-image').getBoundingClientRect();
            return image.height > 0 && Math.abs(image.top - (innerHeight - image.bottom)) <= 1;
        }
        JS;
    $page->page()->locator($card)->first()->click(['position' => ['x' => 10, 'y' => 10]]);
    $page->assertVisible($image)->assertQueryStringHas('open_resource', (string) $first);
    $page->back()->assertMissing('#viewoverlay')->assertVisible('#ResourceShell' . $first);
    $page->forward()->assertVisible($image)->assertQueryStringHas('open_resource', (string) $first)
        ->click($image)->assertVisible('#lightbox .lb-image')
        ->assertScript($centred)
        ->assertScript(<<<'JS'
            () => {
                const close = document.querySelector('#lightbox .lb-close').getBoundingClientRect();
                const caption = document.querySelector('#lightbox .lb-caption').getBoundingClientRect();
                return close.right <= innerWidth && close.left > innerWidth - 80 && close.bottom <= 50
                    && caption.right <= close.left && caption.bottom <= 50;
            }
            JS);
    $page->keys('#lightboxOverlay', 'Escape')->assertMissing('#lightbox')
        ->keys('#viewoverlay', 'Space')->assertVisible('#lightbox .lb-image');
    foreach ([['ArrowRight', $second], ['ArrowLeft', $first]] as [$key, $target]) {
        $page->keys('#lightboxOverlay', $key)
            ->assertVisible("#viewoverlay [data-lightbox='resource-toolbar-$target']")
            ->assertQueryStringHas('open_resource', (string) $target)
            ->assertVisible('#lightbox .lb-image')
            ->assertScript(<<<'JS'
                document.querySelector('#lightbox .lb-image').src ===
                    document.querySelector('#viewoverlay .preview-image-toolbar [data-lightbox]').href
                JS)
            ->assertScript($centred);
    }
    $page->click('#lightbox .lb-close')->assertMissing('#lightbox')->assertVisible($image);
    $page->refresh()->assertVisible("#viewoverlay [data-lightbox='resource-toolbar-$first']")
        ->click('#viewoverlay [data-resource-close]')->assertMissing('#viewoverlay')
        ->assertVisible('#ResourceShell' . $first)
        ->assertScript("!new URL(location.href).searchParams.has('open_resource')");
})->with(['desktop' => [1366, false], 'phone' => [390, true]]);

it('shows notes only for the selected workflow destination', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $id = generateRandomTestID(16);
    $state = rse_workflow_create_state(['name' => 'Review ' . $id, 'more_notes_flag' => 1]);
    expect($state)->toBeArray();
    $code = (int) $state['code'];
    $fixtures->onCleanup(static fn () => rse_workflow_delete_state($code, 1));
    expect(rse_workflow_save_action('new', [
        'name' => 'Review ' . $id, 'text' => '', 'buttontext' => 'Review', 'statusfrom' => '1', 'statusto' => $code,
    ]))->toBeTrue();
    $action = sql_insert_id();
    $fixtures->onCleanup(static fn () => rse_workflow_delete_action($action));
    $group = $fixtures->group('Reviewers ' . $id, 's,g,f*,e1,e2,e' . $code);
    $username = 'reviewer' . $id;
    $user = $fixtures->user($username, $group);
    expect(save_user($user, ['fullname' => 'Reviewer', 'password' => $id, 'approved' => 1]))->toBeTrue();
    $ref = $fixtures->resource(1, 1, $user);
    $errors = [];
    expect(update_field($ref, $GLOBALS['view_title_field'], 'Workflow ' . $id, $errors))->toBeTrue();
    $shortcut = '#viewoverlay .tab-info-container > [data-resource-workflow-open]';
    $review = '.resource-workflow [data-workflow-label="Review"]';
    $archive = '.resource-workflow [data-workflow-label="Archive"]';
    $note = '.resource-workflow textarea[data-workflow-note]';
    $submit = '.resource-workflow [data-workflow-submit]';
    $page = $this->loginAs($username, $id);
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref"))
        ->assertVisible($shortcut)->assertNotPresent($shortcut . ' .icon-chevron-down')
        ->hover($shortcut)
        ->assertScript("getComputedStyle(document.querySelector('$shortcut')).textDecorationLine === 'none'")
        ->click($shortcut)->assertVisible($review)
        ->resize(320, 844)
        ->assertScript(<<<'JS'
            () => {
                const row = document.querySelector('#viewoverlay .tab-info-container');
                const chip = row.querySelector('[data-resource-workflow-open]');
                return row.scrollWidth <= row.clientWidth
                    && [...row.querySelectorAll('.tab-info')].every(item => item.offsetHeight <= chip.offsetHeight);
            }
            JS)
        ->resize(390, 844)
        ->assertScript(<<<'JS'
            () => {
                const badge = document.querySelector('#viewoverlay [data-resource-workflow-open]');
                const label = badge.querySelector('span');
                const icons = badge.querySelectorAll('i');
                const centre = element => {
                    const box = element.getBoundingClientRect();
                    return box.top + box.height / 2;
                };
                return label.scrollWidth <= label.clientWidth && icons.length === 1
                    && centre(icons[0]) === centre(label);
            }
            JS)
        ->assertMissing($note)->assertDisabled($submit)
        ->click($review)->assertVisible($note)
        ->assertScript("document.querySelector('$note').offsetHeight === 46")
        ->resize(1920, 1080)->assertVisible($shortcut)
        ->assertScript(<<<'JS'
            () => {
                const note = document.querySelector('.resource-workflow textarea[data-workflow-note]');
                return note.offsetHeight === 86 && note.offsetWidth === 734;
            }
            JS)
        ->resize(390, 844)->fill($note, $id)
        ->click($archive)->assertMissing($note)->assertEnabled($submit)
        ->click($review)->assertValue($note, $id)
        ->click($submit)->assertVisible('.resource-workflow [data-workflow-feedback][role="status"]')
        ->assertSeeIn($shortcut, 'Review ' . $id);
    $log = get_resource_log($ref, 1, ['r.type' => LOG_CODE_STATUS_CHANGED]);
    expect($log['data'][0]['notes'])->toBe($id);
});

it('retains the external collection return links without loading the collection bar', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$save_as = true;');
    $resource = $fixtures->resource(1, 0);
    $collection = $fixtures->collection($GLOBALS['userref'], 'Download ' . generateRandomTestID(12));
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $key = generate_collection_access_key($collection, access: RESOURCE_ACCESS_FULL);
    $fixtures->onCleanup(static fn () => delete_collection_access_key($collection, $key));

    $params = ['ref' => $resource, 'k' => $key, 'search' => '!collection' . $collection];
    $page = visit(generateURL($this->browserUrl('/pages/download_progress.php'), $params));
    $page->assertPresent('#CentralSpace a[href*="/pages/download.php"]')->assertNotPresent('#CollectionDiv');
    foreach (['view', 'search'] as $destination) {
        $selector = '#CentralSpace a[href*="/pages/' . $destination . '.php?"]';
        $page->assertAttributeContains($selector, 'href', 'search=' . urlencode($params['search']))
            ->assertAttributeContains($selector, 'href', 'k=' . $key);
    }
});

it('requests the collection bar only when viewing a shared collection internally', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $resource = $fixtures->resource(1, 0);
    $collection = $fixtures->collection($GLOBALS['userref'], 'Shared ' . generateRandomTestID(12));
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $key = generate_collection_access_key($collection, access: RESOURCE_ACCESS_FULL);
    $fixtures->onCleanup(static fn () => delete_collection_access_key($collection, $key));
    $url = generateURL($this->browserUrl('/pages/view.php'), [
        'ref' => $resource, 'k' => $key, 'search' => '!collection' . $collection,
    ]);
    $requested = <<<'JS'
        performance.getEntriesByType('resource').some(
            entry => new URL(entry.name).pathname.endsWith('/pages/collections.php')
        )
        JS;

    $page = $this->loginAsAdmin();
    setTestConfiguration('$external_share_view_as_internal = false;');
    $page->navigate($url)->assertVisible('#viewoverlay #info.active')
        ->click('#viewoverlay [data-resource-close]')->assertMissing('#viewoverlay')
        ->assertVisible('#CentralSpace #ResourceShell' . $resource);
    expect($page->script($requested))->toBeFalse();
    $page->assertNotPresent('#CollectionDiv')->assertNoJavaScriptErrors();

    setTestConfiguration('$external_share_view_as_internal = true;');
    $page->navigate($url)->assertVisible('#viewoverlay #info.active')
        ->click('#viewoverlay [data-resource-close]')->assertMissing('#viewoverlay')
        ->assertVisible('#CollectionDiv .collection-bar-holder')
        ->assertNotPresent('#CollectionDiv [role="status"]');
    expect($page->script($requested))->toBeTrue();
});

it('opens the Resource Usage create form from the linked icon', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $fixtures->plugin('resource_usage');
    $resource = $fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    $page->navigate($this->browserUrl("/pages/view.php?tab=rights&rights_panel=usage&ref=$resource"));
    $link = '[data-resource-rights-create="usage"]';
    $page->click($link . ' .icon-plus')->assertVisible('.resource-rights-editor input[name="usage_location"]');
});
