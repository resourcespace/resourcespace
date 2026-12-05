<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    setTestConfiguration('');
    $fixtures?->cleanUp();
});

test('uses the inline widgets, closes saved editors and reports locks on every bulk target', function () use (
    &$fixtures
): void {
    $source = $fixtures->resource(1, 0);
    $upload_paths = $GLOBALS['valid_upload_paths'];
    $image = testFixture('Images/image_1.jpg');
    $GLOBALS['valid_upload_paths'][] = dirname($image);
    try {
        expect(upload_file($source, no_exif: true, file_path: $image, deletesource: false))->toBeTrue();
    } finally {
        $GLOBALS['valid_upload_paths'] = $upload_paths;
    }
    $locked = [$fixtures->resource(1, 0), $fixtures->resource(1, 0)];
    $user = $fixtures->user('sheetlock' . generateRandomTestID(12));
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Sheet ' . generateRandomTestID(16));
    foreach ([$source, ...$locked] as $ref) {
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
    }
    foreach ($locked as $ref) {
        expect(update_resource_lock($ref, true, $user))->toBeTrue();
    }

    $options = [];
    $types = [
        FIELD_TYPE_CHECK_BOX_LIST => 'Checkboxes',
        FIELD_TYPE_DROP_DOWN_LIST => 'Dropdown',
        FIELD_TYPE_RADIO_BUTTONS => 'Radio',
        FIELD_TYPE_DYNAMIC_KEYWORDS_LIST => 'Keywords',
    ];
    foreach ($types as $type => $label) {
        $field = $fixtures->field('Sheet ' . $label, 0, $type);
        $selected = set_node(null, $field, $label . ' selected', null, 1);
        expect($selected)->toBeInt();
        add_resource_nodes($source, [$selected]);
        $options[$type] = $field;
    }
    $checkbox = $options[FIELD_TYPE_CHECK_BOX_LIST];
    foreach (['Woman', 'Boy', 'Elderly', 'Group', 'Vehicle', 'Child', 'Family', 'Customer'] as $index => $choice) {
        expect(set_node(null, $checkbox, $choice, null, $index + 2))->toBeInt();
    }
    $keywords = $options[FIELD_TYPE_DYNAMIC_KEYWORDS_LIST];
    $additional_keywords = [];
    for ($i = 1; $i <= 21; $i++) {
        $additional_keywords[] = set_node(null, $keywords, 'Keyword ' . $i, null, $i + 1);
    }
    add_resource_nodes($source, $additional_keywords);
    $rich = $fixtures->field('Sheet rich text', 0, FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE);
    $long = $fixtures->field('Sheet extracted text', 0, FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE);
    $rich_value = '<p>Edit <strong>Rich preview</strong></p><p>Second paragraph</p><p>'
        . str_repeat('text ', 1100) . '</p>';
    expect(update_field($source, $rich, $rich_value))->toBeTrue()
        ->and(update_field($source, $long, str_repeat('Unbroken', 1500)))->toBeTrue();
    clear_query_cache('schema');

    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = new BrowserPage($this->loginAsAdmin($login));
    $url = generateURL($this->browserUrl('/pages/collection_sheet.php'), ['ref' => $collection]);
    $cell = static fn (int $field): string => ".sheet-cell[data-resource='{$source}'][data-field='{$field}']";
    $page->openAndWaitFor($url, $cell($checkbox));
    $page->assertSeeIn('.sheet-context', '3 resources')
        ->assertScript("document.querySelector('.sheet-context a').href.includes('collection{$collection}')");
    $first = $page->getPage()->page()->locator('#CollectionSheet [tabindex="0"]')->first();
    $first->press('ArrowRight');
    $page->assertScript(<<<'JS'
        document.activeElement.matches('.sheet-edit')
            && document.querySelectorAll('#CollectionSheet [tabindex="0"]').length === 1
        JS);
    $thumb = '#CollectionSheet tbody tr:has(' . $cell($checkbox) . ') .sheet-thumbnail';
    $preview = '.sheet-hover-preview';
    $browser = $page->getPage()->page();
    $thumb_selector = encode_js_value($thumb);
    $browser->waitForFunction("document.querySelector({$thumb_selector}).naturalWidth > 0");
    $page->assertScript(<<<JS
        (() => {
            const thumb = document.querySelector({$thumb_selector});
            const thumbnailUrl = new URL(thumb.currentSrc);
            const previewUrl = new URL(thumb.dataset.sheetPreviewSrc, location.href);
            const imageSize = url => url.searchParams.get('size')
                ?? url.pathname.match(/\/{$source}(thm|pre)[_.]/)?.[1];
            return imageSize(thumbnailUrl) === 'thm' && imageSize(previewUrl) === 'pre'
                && !document.querySelector('.sheet-hover-preview').hasAttribute('src')
                && performance.getEntriesByName(previewUrl.href).length === 0;
        })()
        JS);
    $page->script(<<<JS
        document.querySelector({$thumb_selector}).addEventListener('pointerenter', event => {
            window.sheetThumbnailHoverStarted = event.timeStamp;
        }, { once: true });
        JS);
    $browser->locator($thumb)->hover();
    $page->assertNotPresent($preview . ':popover-open');
    $browser->waitForFunction(<<<'JS'
        (() => {
            const preview = document.querySelector('.sheet-hover-preview:popover-open');
            const thumb = document.querySelector('.sheet-thumbnail:hover');
            return preview && thumb && preview.getAttribute('src') === thumb.dataset.sheetPreviewSrc
                && preview.getBoundingClientRect().width > thumb.getBoundingClientRect().width
                && performance.getEntriesByName(preview.src)
                    .some(entry => entry.startTime >= window.sheetThumbnailHoverStarted + 990);
        })()
        JS);
    $browser->locator('#CollectionSheet thead th:first-child')->hover();
    $page->assertNotPresent($preview . ':popover-open');
    foreach ($options as $field) {
        $page->assertVisible($cell($field) . ' .fixedlistnodepill:first-child');
    }
    $page->assertSeeIn($cell($rich) . ' strong', 'Rich preview')
        ->assertScript("document.querySelector(" . encode_js_value($cell($long) . ' .sheet-preview')
            . ").textContent.length < 600")
        ->assertNotPresent(".sheet-cell[data-resource='{$locked[0]}']");
    $long_cell = encode_js_value($cell($long));
    $page->assertScript(<<<JS
        (() => {
            const cell = document.querySelector({$long_cell});
            const text = cell.querySelector('.sheet-preview').getBoundingClientRect();
            const edit = cell.querySelector('.sheet-edit').getBoundingClientRect();
            return edit.left - text.right >= 12;
        })()
        JS);

    $page->click($cell($rich) . ' .sheet-edit')
        ->assertVisible("#CentralSpace_field_{$rich}_ifr")
        ->assertNotPresent($cell($rich) . ' .sheet-save');
    $browser->waitForFunction("window.tinymce?.get('CentralSpace_field_{$rich}')?.initialized === true");
    $page->script(<<<JS
        (() => {
            const editor = tinymce.get('CentralSpace_field_{$rich}');
            const firstWord = editor.getBody().querySelector('p').firstChild;
            const range = editor.dom.createRng();
            range.setStart(firstWord, 0);
            range.setEnd(firstWord, 4);
            editor.selection.setRng(range);
            editor.execCommand('Bold');
        })()
        JS);
    $page->click('#CollectionSheet thead th:first-child')
        ->assertSeeIn($cell($rich) . ' .sheet-preview strong:first-child', 'Edit');
    $page->openAndWaitFor($url, $cell($rich))
        ->assertSeeIn($cell($rich) . ' .sheet-preview strong:first-child', 'Edit');
    $rich_preview = encode_js_value($cell($rich) . ' .sheet-preview');
    $page->assertScript(<<<JS
        (() => {
            const preview = document.querySelector({$rich_preview});
            const second = preview.querySelector('p:nth-child(2)');
            return second.textContent === 'Second paragraph'
                && second.getBoundingClientRect().bottom <= preview.getBoundingClientRect().bottom;
        })()
        JS);
    expect(get_data_by_field($source, $rich))->toContain('<p>Second paragraph</p>');
    $keyword_input = $cell($keywords) . ' .sheet-editor input[name$="_selector"]';
    $page->click($cell($keywords) . ' .sheet-edit')->assertVisible($keyword_input);
    $selector = encode_js_value($keyword_input);
    $page->assertScript(<<<JS
        (() => {
            const input = document.querySelector({$selector});
            return input.getBoundingClientRect().right <= input.closest('td').getBoundingClientRect().right;
        })()
        JS);
    $page->getPage()->page()->locator($cell($keywords) . ' .sheet-editor .RemoveKeyword')->first()->click();
    expect(get_resource_nodes($source, $keywords))->toHaveCount(22);
    $page->assertVisible($keyword_input)->click($cell($keywords) . ' .sheet-save')
        ->assertSeeIn($cell($keywords) . ' .sheet-saved', 'Saved')
        ->assertNotPresent($keyword_input)
        ->assertNotPresent($cell($keywords) . ' .sheet-save');
    expect(get_resource_nodes($source, $keywords))->toHaveCount(21);
    $keyword_cell = encode_js_value($cell($keywords));
    $page->assertScript(<<<JS
        (() => {
            const cell = document.querySelector({$keyword_cell});
            const preview = cell.querySelector('.sheet-preview').getBoundingClientRect();
            const tags = [...cell.querySelectorAll('.fixedlistnodepill')];
            return tags.length === 21 && tags.every(tag => {
                const bounds = tag.getBoundingClientRect();
                return bounds.height > 0 && bounds.top >= preview.top && bounds.bottom <= preview.bottom;
            }) && preview.bottom <= cell.querySelector('.sheet-status').getBoundingClientRect().top;
        })()
        JS);
    $page->click($cell($checkbox) . ' .sheet-edit')
        ->assertNotPresent($cell($keywords) . ' .sheet-set-all')
        ->assertNotPresent($cell($keywords) . ' .sheet-saved');
    $second_choice = $cell($checkbox) . ' .sheet-editor input[type=checkbox]';
    $selector = encode_js_value($second_choice);
    $page->assertScript(<<<JS
        (() => {
            const inputs = [...document.querySelectorAll({$selector})];
            const aligned = inputs.every(input => {
                const control = input.getBoundingClientRect();
                const label = input.labels[0].getBoundingClientRect();
                const centre = (control.top + control.bottom) / 2;
                return control.right <= label.left && centre >= label.top && centre <= label.bottom;
            });
            const boxes = inputs.map(input => input.getBoundingClientRect());
            const firstRow = boxes.filter(box => Math.abs(box.top - boxes[0].top) <= 1);
            const nextRow = boxes[firstRow.length];
            return aligned && firstRow.length > 1 && nextRow
                && Math.abs(nextRow.left - firstRow[0].left) <= 1;
        })()
        JS);
    $checks = $browser->locator($second_choice);
    $checks->first()->press('Space');
    $checks->nth(1)->press('Space');
    $checks->last()->press('Space');
    expect(get_resource_nodes($source, $checkbox))->toHaveCount(1);
    $page->click($cell($checkbox) . ' .sheet-save')
        ->assertSeeIn($cell($checkbox) . ' .sheet-saved', 'Saved')
        ->assertVisible($cell($checkbox) . ' .sheet-saved .icon-check')
        ->assertNotPresent($cell($checkbox) . ' .sheet-editor');
    expect(get_resource_nodes($source, $checkbox))->toHaveCount(2);
    $page->click($cell($checkbox) . ' .sheet-set-all')
        ->assertSeeIn('.sheet-bulk-dialog', '2 other resources')
        ->assertScript("document.activeElement.matches('.sheet-cancel')")
        ->click('.sheet-add')
        ->assertSeeIn('.sheet-progress', 'Resources locked by other users (2)')
        ->assertScript("parseFloat(getComputedStyle(document.querySelector('.sheet-progress')).paddingLeft) >= 12");
    foreach ($locked as $ref) {
        $page->assertSeeIn('.sheet-progress', (string) $ref);
        expect(get_resource_nodes($ref, $checkbox))->toBe([]);
        expect(update_resource_lock($ref, false))->toBeTrue();
    }
    $page->click($cell($checkbox) . ' .sheet-set-all')->startAjaxTracking()->click('.sheet-replace')->waitForAjax();
    foreach ($locked as $ref) {
        expect(get_resource_nodes($ref, $checkbox))->toEqualCanonicalizing(get_resource_nodes($source, $checkbox));
    }
});

test('keeps paging outside the horizontal grid and hides the action above the configured maximum', function () use (
    &$fixtures
): void {
    setTestConfiguration('$collection_sheet_page_size = 1;');
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Sheet ' . generateRandomTestID(16));
    $tall_field = $fixtures->field('Tall sheet column', 0, FIELD_TYPE_TEXT_BOX_MULTI_LINE);
    for ($i = 0; $i < 2; $i++) {
        $resource = $fixtures->resource(1, 0);
        expect(add_resource_to_collection($resource, $collection))->toBeTrue()
            ->and(update_field($resource, $tall_field, str_repeat("Sheet text\n", 12)))->toBeTrue();
    }
    for ($i = 0; $i < 16; $i++) {
        $fixtures->field('Wide sheet column ' . $i);
    }
    clear_query_cache('schema');

    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = new BrowserPage($this->loginAsAdmin($login));
    $search = generateURL($this->browserUrl('/pages/search.php'), ['search' => '!collection' . $collection]);
    $sheet_option = 'option[value=edit_collection_as_sheet]';
    $page->openAndWaitFor($search, '#CentralSpaceResources');
    $page->assertPresent($sheet_option);
    $sheet_url = $page->script(
        'new URL(document.querySelector(' . encode_js_value($sheet_option) . ').dataset.url, location.href).href'
    );
    $page->script('CentralSpaceLoad(' . encode_js_value($sheet_url) . ', true)');
    $page->assertVisible('#CollectionSheet')
        ->assertNotPresent('#collection-sheet-panel h1, .sheet-page-size')
        ->assertScript(<<<'JS'
            (() => {
                const grid = document.querySelector('.sheet-scroll').getBoundingClientRect();
                const content = document.querySelector('#UICenter').getBoundingClientRect();
                const toolbar = document.querySelector('.sheet-toolbar').getBoundingClientRect();
                const pager = document.querySelector('.sheet-toolbar .TopInpageNavRight').getBoundingClientRect();
                const inset = parseFloat(getComputedStyle(document.querySelector('.sheet-toolbar')).paddingRight);
                const context = document.querySelector('.sheet-context').getBoundingClientRect();
                return inset >= 12 && Math.abs(context.top - content.top) <= 1
                    && Math.abs(grid.top - context.bottom) <= 1 && toolbar.top >= grid.bottom
                    && pager.height > 0 && pager.bottom <= toolbar.bottom && toolbar.bottom <= content.bottom;
            })()
            JS)
        ->assertSeeIn('.sheet-toolbar', 'Page 1 of 2');
    $page->click('.sheet-toolbar .nextPageLink')->assertSeeIn('.sheet-toolbar', 'Page 2 of 2');
    $page->resize(1440, 260);
    $page->script("document.querySelector('.sheet-scroll').scrollLeft = 5000");
    $page->assertScript("document.querySelector('.sheet-scroll').scrollLeft > 0")
        ->assertScript("!document.querySelector('.sheet-scroll').contains(document.querySelector('.sheet-toolbar'))")
        ->assertScript(<<<'JS'
            (() => {
                const grid = document.querySelector('.sheet-scroll');
                const content = document.querySelector('#UICenter');
                return getComputedStyle(content).overflowY === 'hidden'
                    && getComputedStyle(grid).overflowY === 'auto'
                    && grid.getBoundingClientRect().bottom <= content.getBoundingClientRect().bottom;
            })()
            JS)
        ->assertVisible('.sheet-toolbar .prevPageLink');
    $page->resize(1440, 340);
    $page->script("SetCookie('thumbs_shown', 'false', 1000)");
    $toggle = '.collection-bar-toggle-button';
    if ($page->script("document.querySelector('.collection-bar-holder.state-closed') !== null")) {
        $page->click($toggle);
    }
    if ($page->script("document.querySelector('.collection-bar-holder.state-thumbs') !== null")) {
        $page->click('.show-thumbs-button');
    }
    $page->assertVisible('.collection-bar-holder.state-actions');
    $page->getPage()->page()->waitForFunction(<<<'JS'
        (() => {
            const panel = document.querySelector('#collection-sheet-panel').getBoundingClientRect();
            const grid = document.querySelector('.sheet-scroll');
            const tray = document.querySelector('.collection-bar-actions-section').getBoundingClientRect();
            const toggle = document.querySelector('.collection-bar-toggle-button').getBoundingClientRect();
            const hasStyledScrollbar = CSS.supports('selector(::-webkit-scrollbar)')
                ? getComputedStyle(grid, '::-webkit-scrollbar').height === '12px'
                : getComputedStyle(grid).scrollbarColor !== 'auto';
            return grid.scrollWidth > grid.clientWidth && grid.scrollHeight > grid.clientHeight
                && hasStyledScrollbar && Math.abs(panel.bottom - tray.top) <= 1
                && toggle.top >= tray.top && toggle.bottom <= tray.bottom;
        })()
        JS);
    $page->resize(1440, 640);
    $page->click('.show-thumbs-button')->assertVisible('.collection-bar-holder.state-thumbs');
    $page->script(<<<'JS'
        document.querySelector('.collection-bar-thumbs-section').style.height = 'calc(var(--thumbs-height) + 50px)'
        JS);
    $page->getPage()->page()->waitForFunction(<<<'JS'
        (() => {
            const grid = document.querySelector('.sheet-scroll');
            const tray = document.querySelector('.collection-bar-actions-section').getBoundingClientRect();
            const panel = document.querySelector('#collection-sheet-panel').getBoundingClientRect();
            const pager = document.querySelector('.sheet-toolbar .prevPageLink').getBoundingClientRect();
            const link = document.elementFromPoint(pager.x + pager.width / 2, pager.y + pager.height / 2);
            return grid.clientHeight > 0 && grid.scrollWidth > grid.clientWidth
                && grid.getBoundingClientRect().bottom <= tray.top
                && pager.bottom <= tray.top && Boolean(link?.closest('.prevPageLink'))
                && Math.abs(panel.bottom - tray.top) <= 1;
        })()
        JS);
    $open_height = (int) $page->script("document.querySelector('.sheet-scroll').clientHeight");
    $page->click($toggle)->assertVisible('.collection-bar-holder.state-closed');
    $page->getPage()->page()->waitForFunction("document.querySelector('.sheet-scroll').clientHeight > {$open_height}");
    $page->resize(1440, 900);
    $page->assertScript(<<<'JS'
        (() => {
            const panel = document.querySelector('#collection-sheet-panel');
            const grid = document.querySelector('.sheet-scroll');
            const content = document.querySelector('#UICenter');
            const clearance = parseFloat(getComputedStyle(panel).getPropertyValue('--toggle-height'));
            const difference = content.getBoundingClientRect().bottom - panel.getBoundingClientRect().bottom;
            return grid.scrollHeight === grid.clientHeight && Math.abs(difference - clearance) <= 1;
        })()
        JS);

    $page->script('CentralSpaceLoad(' . encode_js_value($sheet_url) . ', true)');
    $page->assertSeeIn('.sheet-toolbar', 'Page 1 of 2')
        ->assertScript("document.querySelector('.sheet-scroll').scrollLeft === 0");

    setTestConfiguration('$collection_sheet_max_resources = 1;');
    $page->openAndWaitFor($search, '#CentralSpaceResources')->assertNotPresent($sheet_option);
    $page->openAndWaitFor($sheet_url, '#CentralSpace')
        ->assertSee('This collection exceeds the Edit as sheet limit of 1.');
    $page->assertNotPresent('#CollectionSheet');
});

test('allows sheet edits in mixed collections while hiding and protecting denied fields', function () use (
    &$fixtures
): void {
    $allowed = $fixtures->field('Allowed sheet title', 0, FIELD_TYPE_TEXT_BOX_MULTI_LINE);
    $denied = $fixtures->field('Restricted sheet title');
    $suffix = generateRandomTestID(16);
    $group = $fixtures->group('Sheet editor ' . $suffix, "s,g,f*,e0,T2,F*,F-{$allowed}");
    $username = 'sheeteditor' . $suffix;
    $password = 'Sheet!' . $suffix;
    $user = $fixtures->user($username, $group);
    expect(save_user($user, ['fullname' => 'Sheet editor', 'password' => $password, 'approved' => 1]))->toBeTrue();
    $source = $fixtures->resource(1, 0);
    $document = $fixtures->resource(2, 0);
    $collection = $fixtures->collection($user, 'Mixed sheet ' . $suffix);
    expect(add_resource_to_collection($source, $collection))->toBeTrue()
        ->and(add_resource_to_collection($document, $collection))->toBeTrue()
        ->and(update_field($source, $denied, 'Keep restricted value'))->toBeTrue();
    clear_query_cache('schema');

    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = new BrowserPage($this->loginAs($username, $password, $login));
    $search = generateURL($this->browserUrl('/pages/search.php'), ['search' => '!collection' . $collection]);
    $page->openAndWaitFor($search, '#CentralSpaceResources');
    $sheet_option = 'option[value=edit_collection_as_sheet]';
    $page->assertPresent($sheet_option);
    $sheet_url = $page->script(
        'new URL(document.querySelector(' . encode_js_value($sheet_option) . ').dataset.url, location.href).href'
    );
    $page->script('CentralSpaceLoad(' . encode_js_value($sheet_url) . ', true)');
    $cell = ".sheet-cell[data-resource='{$source}'][data-field='{$allowed}']";
    $page->getPage()->page()->locator($cell)->waitFor(['state' => 'visible', 'timeout' => 15_000]);
    $page->assertSeeIn('#collection-sheet-panel', 'Resources omitted because they cannot be edited or displayed: 1.')
        ->assertDontSee('Restricted sheet title')
        ->assertNotPresent(".sheet-cell[data-resource='{$document}']")
        ->click($cell . ' .sheet-edit');
    $input = $page->getPage()->page()->locator($cell . ' .sheet-editor textarea[name="field_' . $allowed . '"]');
    $input->fill('Discard this draft', ['timeout' => 12000]);
    $input->press('Escape');
    $page->assertNotPresent($cell . ' .sheet-editor')
        ->assertDontSee('Discard this draft')
        ->assertScript("document.activeElement.matches('.sheet-edit')")
        ->click($cell . ' .sheet-edit');
    $input->fill("Allowed edit\nSecond line");
    $input->press('Control+Enter');
    $page->assertSeeIn($cell . ' .sheet-status', 'Saved')
        ->assertSeeIn($cell . ' .sheet-preview', 'Allowed edit')
        ->assertNotPresent($cell . ' .sheet-editor')
        ->assertNotPresent('.sheet-set-all');
    $page->assertScript("document.activeElement.matches('.sheet-edit')");
    expect(get_data_by_field($source, $allowed))->toBe("Allowed edit\r\nSecond line");

    $page->click($cell . ' .sheet-edit')->assertVisible($cell . ' .sheet-editor');
    $input->fill('Saved by leaving');
    $input->press('Shift+Tab');
    $page->assertSeeIn($cell . ' .sheet-preview', 'Saved by leaving')
        ->assertNotPresent($cell . ' .sheet-editor')
        ->assertScript("document.activeElement.matches('.sheet-context a')")
        ->click($cell . ' .sheet-edit')->assertVisible($cell . ' .sheet-editor');
    $request_url = encode_js_value($sheet_url);
    $status = $page->script(<<<JS
        (async () => {
            const url = {$request_url};
            const values = new FormData(document.querySelector('.sheet-editor'));
            values.set('ajax', 'true');
            values.set('resource', '{$source}');
            values.set('field', '{$denied}');
            values.set('field_{$denied}', 'Denied value');
            values.set('field_{$denied}_checksum', 'invalid');
            values.set('sheet_set_all', '1');
            const bulk = await fetch(url, {method: 'POST', body: values});
            values.delete('sheet_set_all');
            values.set('sheet_save', '1');
            const single = await fetch(url, {method: 'POST', body: values});
            return [bulk.status, (await bulk.json()).errors, single.status, (await single.json()).errors];
        })()
        JS);
    expect($status)->toBe([
        403, [$GLOBALS['lang']['sheet_bulk_unavailable']],
        403, [$GLOBALS['lang']['sheet_cell_unavailable']],
    ])
        ->and(get_data_by_field($source, $denied))->toBe('Keep restricted value');
});

test('edits standard fields and sets a document field for matching resources only', function () use (&$fixtures): void {
    $field = $fixtures->field('Sheet document field', 2);
    $category = $fixtures->field('Sheet category', 2, FIELD_TYPE_CATEGORY_TREE);
    $category_node = set_node(null, $category, 'Sheet category option', null, 1);
    $other_node = set_node(null, $category, 'Family, friends', null, 2);
    expect($category_node)->toBeInt()->and($other_node)->toBeInt();
    $warning = $fixtures->field('Sheet warning', 2, FIELD_TYPE_WARNING_MESSAGE);
    $date_range = $fixtures->field('Sheet date range', 2, FIELD_TYPE_DATE_RANGE);
    $source = $fixtures->resource(2, 0);
    $target = $fixtures->resource(2, 0);
    $photo = $fixtures->resource(1, 0);
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Sheet ' . generateRandomTestID(16));
    foreach ([$source, $target, $photo] as $resource) {
        expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    }
    $extracted = (int) $GLOBALS['extracted_text_field'];
    $title = (int) $GLOBALS['view_title_field'];
    $sample = str_repeat('Extracted document text with wrapping. ', 80);
    expect(update_field($source, $extracted, $sample))->toBeTrue();
    clear_query_cache('schema');

    /** @var ResourceSpaceBrowserTestCase $this */
    $page = new BrowserPage($this->loginAsAdmin(visit($this->browserUrl('/login.php'))));
    $url = generateURL($this->browserUrl('/pages/collection_sheet.php'), ['ref' => $collection]);
    $cell = static fn(int $id): string => ".sheet-cell[data-resource='{$source}'][data-field='{$id}']";
    $page->openAndWaitFor($url, $cell($field));
    $page->assertVisible($cell($title) . ' .sheet-edit');
    $preview_selector = encode_js_value($cell($extracted) . ' .sheet-preview');
    $page->assertScript(<<<JS
        (() => {
            const preview = document.querySelector({$preview_selector});
            return preview.textContent.length < 600 && getComputedStyle(preview).whiteSpace === 'pre-wrap';
        })()
        JS);
    $page->click($cell($extracted) . ' .sheet-edit')
        ->assertVisible($cell($extracted) . ' .sheet-editor textarea');
    $page->click($cell($field) . ' .sheet-edit');
    $input = $page->getPage()->page()->locator($cell($field) . ' .sheet-editor input[name="field_' . $field . '"]');
    $input->fill('Documents only');
    $page->click('#CollectionSheet thead th:first-child')
        ->assertSeeIn($cell($field) . ' .sheet-status', 'Saved');
    $page->click($cell($field) . ' .sheet-set-all');
    $page->assertSeeIn('.sheet-bulk-dialog .ui-dialog-title', '1 other resource')
        ->assertSeeIn('.sheet-bulk-value', 'Documents only')->click('.sheet-replace');
    $page->assertSeeIn(".sheet-cell[data-resource='{$target}'][data-field='{$field}']", 'Documents only')
        ->assertNotPresent(".sheet-cell[data-resource='{$photo}'][data-field='{$field}']");
    expect(get_data_by_field($photo, $field))->toBe('');

    $page->click($cell($field) . ' .sheet-edit');
    $input->fill('');
    $input->press('Enter');
    $page->assertSeeIn($cell($field) . ' .sheet-status', 'Saved')
        ->click($cell($field) . ' .sheet-set-all')
        ->assertSeeIn('.sheet-bulk-dialog', 'Clear Sheet document field on 1 other resource?')
        ->assertVisible('.sheet-clear')
        ->click('.sheet-cancel');
    expect(get_data_by_field($target, $field))->toBe('Documents only');
    $page->click($cell($field) . ' .sheet-set-all')->startAjaxTracking()->click('.sheet-clear')->waitForAjax();
    $page->getPage()->page()->waitForFunction(
        'document.querySelector(' . encode_js_value(".sheet-cell[data-resource='{$target}'][data-field='{$field}'] .sheet-preview")
        . ')?.textContent === ""'
    );
    expect(get_data_by_field($target, $field))->toBe('');

    $page->click($cell($warning) . ' .sheet-edit');
    $page->getPage()->page()->locator($cell($warning) . ' textarea')->fill('Check before use');
    $page->click($cell($category) . ' .sheet-edit')
        ->assertSeeIn($cell($warning) . ' .sheet-preview', 'Check before use');

    $page->assertVisible($cell($category) . ' .sheet-editor');
    $page->click($cell($category) . ' .CategoryBox + div a:first-child')
        ->assertVisible("#tree_{$category} [id='{$category_node}_anchor']");
    $page->assertScript(<<<JS
        (() => {
            const tree = document.getElementById('tree_{$category}');
            const box = tree.closest('.Fixed').querySelector('.CategoryBox');
            const cell = tree.closest('td').getBoundingClientRect();
            return [tree, box].every(element => {
                const bounds = element.getBoundingClientRect();
                return bounds.width > 0 && bounds.left >= cell.left && bounds.right <= cell.right;
            });
        })()
        JS);
    $page->click("#tree_{$category} [id='{$category_node}_anchor']")
        ->assertSeeIn($cell($category) . ' .CategoryBox', 'Sheet category option');
    $page->click("#tree_{$category} [id='{$other_node}_anchor']");
    $pills = encode_js_value($cell($category) . ' .sheet-preview .fixedlistnodepill');
    $pill_text = "Array.from(document.querySelectorAll({$pills}), pill => pill.textContent.replaceAll('\u{200B}', ''))";
    $page->click($cell($category) . ' .sheet-save')
        ->assertNotPresent($cell($category) . ' .sheet-editor')
        ->assertScript($pill_text, ['Sheet category option', 'Family, friends']);

    $page->click($cell($date_range) . ' .sheet-edit');
    $browser = $page->getPage()->page();
    $browser->locator("#field_{$date_range}_start-y")->fill('2020');
    $browser->locator("#field_{$date_range}_end-y")->fill('2022');
    $page->click($cell($date_range) . ' .sheet-save')
        ->assertSeeIn($cell($date_range) . ' .sheet-preview', '2020')
        ->assertSeeIn($cell($date_range) . ' .sheet-preview', '2022');
    $page->click($cell($date_range) . ' .sheet-set-all')->click('.sheet-replace')
        ->assertSeeIn(".sheet-cell[data-resource='{$target}'][data-field='{$date_range}']", '2022');
    $page->openAndWaitFor($url, $cell($date_range))
        ->assertSeeIn($cell($warning), 'Check before use')
        ->assertScript($pill_text, ['Sheet category option', 'Family, friends'])
        ->click($cell($date_range) . ' .sheet-edit');
    expect($browser->locator("#field_{$date_range}_start-y")->inputValue())->toBe('2020')
        ->and($browser->locator("#field_{$date_range}_end-y")->inputValue())->toBe('2022');
});

test('keeps sheet date parts open and rejects invalid drafts on departure', function () use (&$fixtures): void {
    setTestConfiguration('$use_native_input_for_date_field = false;');
    $field = $fixtures->field('Sheet timestamp', 0, FIELD_TYPE_DATE_AND_OPTIONAL_TIME);
    $resource = $fixtures->resource(1, 0);
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Sheet dates');
    expect(add_resource_to_collection($resource, $collection))->toBeTrue()
        ->and(update_field($resource, $field, '2026-01-31 08:15'))->toBeTrue();

    /** @var ResourceSpaceBrowserTestCase $this */
    $page = new BrowserPage($this->loginAsAdmin(visit($this->browserUrl('/login.php'))));
    $cell = ".sheet-cell[data-field='{$field}']";
    $page->openAndWaitFor(generateURL($this->browserUrl('/pages/collection_sheet.php'), ['ref' => $collection]), $cell)
        ->click($cell . ' .sheet-edit')->assertVisible($cell . ' .sheet-save');
    $browser = $page->getPage()->page();
    $part = static fn(string $suffix) => $browser->locator("#field_{$field}-{$suffix}");
    $part('m')->selectOption('02');
    $page->click('#CollectionSheet thead th:first-child')
        ->assertSeeIn($cell . ' .sheet-status', 'You have entered an invalid date');
    expect(get_data_by_field($resource, $field))->toBe('2026-01-31 08:15');
    $part('d')->selectOption('28');
    $part('y')->fill('');
    $page->click('#CollectionSheet thead th:first-child')
        ->assertSeeIn($cell . ' .sheet-status', 'You have entered an invalid date');
    expect(get_data_by_field($resource, $field))->toBe('2026-01-31 08:15');
    $part('y')->fill('2026');
    $part('h')->selectOption('12');
    $part('i')->selectOption('45');
    $page->click($cell . ' .sheet-save')->assertSeeIn($cell . ' .sheet-status', 'Saved')
        ->assertNotPresent($cell . ' .sheet-editor');
    expect(get_data_by_field($resource, $field))->toBe('2026-02-28 12:45');

    $page->click($cell . ' .sheet-edit')->assertVisible($cell . ' .sheet-save');
    $part('y')->fill('2028');
    $part('d')->selectOption('29');
    $page->click('#CollectionSheet thead th:first-child')->assertSeeIn($cell . ' .sheet-status', 'Saved')
        ->assertNotPresent($cell . ' .sheet-editor');
    expect(get_data_by_field($resource, $field))->toBe('2028-02-29 12:45');
});

test('keeps the active sheet cell and its resource reference readable in dark mode', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$user_pref_appearance = "device";');
    $source = $fixtures->resource(1, 0);
    $field = $fixtures->field('Sheet contrast');
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Sheet contrast');
    expect(add_resource_to_collection($source, $collection))->toBeTrue();
    clear_query_cache('schema');

    $login = visit($this->browserUrl('/login.php'))->inDarkMode();
    $page = new BrowserPage($this->loginAsAdmin($login));
    $cell = ".sheet-cell[data-field='{$field}']";
    $page->openAndWaitFor(generateURL($this->browserUrl('/pages/collection_sheet.php'), ['ref' => $collection]), $cell)
        ->click($cell . ' .sheet-edit')
        ->assertVisible($cell . ' .sheet-editor input[type=text]');

    $ratios = $page->script(<<<'JS'
        (() => {
            const cell = document.querySelector('.sheet-editor').closest('td');
            const header = cell.parentElement.querySelector('th');
            function luminance(colour) {
                const [r, g, b] = colour.match(/[\d.]+/g).slice(0, 3).map(channel => {
                    const value = Number(channel) / 255;
                    return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
                });
                return 0.2126 * r + 0.7152 * g + 0.0722 * b;
            }
            function darkModeContrast(label, surface) {
                return (luminance(getComputedStyle(label).color) + 0.05)
                    / (luminance(getComputedStyle(surface).backgroundColor) + 0.05);
            }
            return [
                darkModeContrast(cell.querySelector('label'), cell),
                darkModeContrast(header.querySelector('.sheet-resource-link'), header)
            ];
        })()
        JS);
    expect($ratios[0])->toBeGreaterThanOrEqual(4.5)
        ->and($ratios[1])->toBeGreaterThanOrEqual(4.5);
});
