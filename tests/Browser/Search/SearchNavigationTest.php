<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\Browser\SimpleSearchPage;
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

test('a metadata phrase search preserves results and sorting as the user browses pages and opens a resource', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration(<<<'CONFIG'
        $results_display_array = [1, 20, 50];
        $default_perpage = 20;
        $date_column = true;
        $popularity_sort = true;
        $orderbyrating = true;
        $colour_sort = true;
        $random_sort = true;
        $order_by_resource_id = true;
        $sort_fields = [$view_title_field];
        $default_sort = 'relevance';
        $default_display = 'thumbs';
        $resource_view_modal = false;
        $advanced_search_archive_select = true;
        CONFIG);
    $suffix = generateRandomTestID(16);
    $shortname = 'phrase' . generateRandomTestID(8);
    $field = $fixtures->field('Phrase search field', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $shortname, true);
    $tooltip = 'Find an exact phrase ' . $suffix;
    $columns = array_intersect_key(get_resource_type_field_columns(), ['tooltip_text' => true]);
    expect(save_resource_type_field($field, $columns, ['tooltip_text' => $tooltip]))->toBeTrue();
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(2, 1);
    $wrong_type = $fixtures->resource(3, 0);
    $wrong_state = $fixtures->resource(1, 2);
    $wrong_phrase = $fixtures->resource(1, 0);
    $errors = [];
    foreach ([$first, $second, $wrong_type, $wrong_state] as $ref) {
        expect(update_field($ref, $field, "winter {$suffix} sky", $errors))->toBeTrue();
    }
    expect(update_field($wrong_phrase, $field, "{$suffix} winter sky", $errors))->toBeTrue()
        ->and(update_field($first, $GLOBALS['date_field'], '2020-05-01', $errors))->toBeTrue()
        ->and(update_field($second, $GLOBALS['date_field'], '2015-05-01', $errors))->toBeTrue();

    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor($this->browserUrl('/pages/search_advanced.php'), '#SearchGlobal');
    $input = "#advancedform input[name=field_{$field}]";
    $page->hover($input);
    expect($page->script('document.querySelector("#advancedform [title]:hover")?.title'))->toBe($tooltip);
    $page->check('#SearchGlobal')->uncheck('#SearchGlobal')
        ->check('input[name="resourcetype1"]')->check('input[name="resourcetype2"]');
    $states = $page->script("Array.from(document.querySelectorAll('#question_archive input:checked'), el => el.value)");
    foreach ($states as $state) {
        $page->uncheck(sprintf('#question_archive input[value="%d"]', (int) $state));
    }
    $page->check('#question_archive input[value="0"]')->check('#question_archive input[value="1"]')
        ->fill($input, '"winter ' . $suffix . '"');
    $browser->click('#advancedform > .QuestionSubmit:last-of-type input[name="dosearch"]')->waitForAjax();
    $first_result = "#CentralSpace #ResourceShell{$first}";
    $second_result = "#CentralSpace #ResourceShell{$second}";
    $page->assertVisible($first_result)->assertVisible($second_result);
    foreach ([$wrong_type, $wrong_state, $wrong_phrase] as $ref) {
        $page->assertNotPresent("#CentralSpace #ResourceShell{$ref}");
    }

    $sort_options = $page->script(
        "Array.from(document.getElementById('sort_order_selection').options, el => el.value)"
    );
    expect($sort_options)->toEqualCanonicalizing([
        'relevance', 'popularity', 'rating', 'date', 'colour', 'resourceid', 'random',
        'resourcetype', 'modified', 'field' . $GLOBALS['view_title_field'],
    ]);
    $page->page()->locator('#sort_order_selection')->selectOption('date');
    $browser->waitForAjax();
    $browser->click('.update_result_order_button')->waitForAjax();
    $per_page = $page->page()->locator('#resultsdisplay option[value*="per_page=1&"]')->getAttribute('value');
    expect($per_page)->toBeString();
    $page->page()->locator('#resultsdisplay')->selectOption($per_page);
    $browser->waitForAjax();
    $page->assertVisible($second_result)->assertNotPresent($first_result);
    $browser->click('#CentralSpace .nextPageLink')->waitForAjax();
    $page->assertVisible($first_result)->assertNotPresent($second_result);

    parse_str((string) parse_url($page->page()->url(), PHP_URL_QUERY), $before);
    expect($before['search'])->toBe('"' . $shortname . ':winter ' . $suffix . '"')
        ->and($before['archive'])->toBe('0,1')
        ->and($before['restypes'])->toBe('1,2')
        ->and($before['order_by'])->toBe('date')
        ->and($before['sort'])->toBe('ASC')
        ->and($before['per_page'])->toBe('1')
        ->and($before['offset'])->toBe('1');
    $page->page()->locator("{$first_result} a.resource-card-image")->click(['noWaitAfter' => true]);
    $page->page()->locator('.backtoresults .upLink')->waitFor(['state' => 'visible']);
    $page->assertPathIs('/pages/view.php')->assertQueryStringHas('ref', (string) $first);
    $browser->click('.backtoresults .upLink')->waitForAjax();
    $page->assertVisible($first_result)->assertNotPresent($second_result)->assertValue('#sort_order_selection', 'date');
    parse_str((string) parse_url($page->page()->url(), PHP_URL_QUERY), $after);
    foreach (['search', 'archive', 'restypes', 'order_by', 'sort', 'per_page', 'offset'] as $key) {
        expect($after[$key] ?? null)->toBe($before[$key], $key);
    }

    $browser->openAndWaitFor($this->browserUrl('/pages/search_advanced.php'), $input);
    expect($page->script("getCookie('search') || ''"))->toContain($shortname);
    $page->page()->locator('#search_advanced_access')->selectOption((string) RESOURCE_ACCESS_RESTRICTED);
    $page->fill($input, $suffix);
    $browser->click('#advancedform > .QuestionSubmit:last-of-type input[name=resetform]')->waitForAjax();
    $page->assertValue($input, '')->assertChecked('#SearchGlobal')->assertChecked('#question_archive input[value="0"]');
    expect($page->script("document.querySelectorAll('#question_archive input:checked').length"))->toBe(1)
        ->and($page->script("document.querySelector('#search_advanced_access').selectedIndex"))->toBe(0)
        ->and($page->script("document.querySelectorAll('.SearchTypeItemCheckbox:not(:checked)').length"))->toBe(0)
        ->and($page->script("getCookie('search') || ''"))->toBe('');
});

test('saves all matching results from the Actions menu across visible workflow states', function () use (
    &$fixtures,
): void {
    $user = (int) $GLOBALS['userref'];
    $original_collection = (int) get_user($user)['current_collection'];
    $fixtures->onCleanup(static fn () => set_user_collection($user, $original_collection));
    $term = 'allstates' . generateRandomTestID(12);
    $target = $fixtures->collection($user, $term);

    $active = $fixtures->resource(1, 0);
    $pending = $fixtures->resource(1, -1);
    $archived = $fixtures->resource(1, 2);
    $existing_member = $fixtures->resource(1, 0);
    $non_match = $fixtures->resource(1, 0);
    $errors = [];
    foreach ([$active, $pending, $archived] as $ref) {
        expect(update_field($ref, $GLOBALS['view_title_field'], $term, $errors))->toBeTrue();
    }
    expect(update_field($non_match, $GLOBALS['view_title_field'], 'Unrelated fixture', $errors))->toBeTrue()
        ->and(add_resource_to_collection($existing_member, $target))->toBeTrue();
    setTestConfiguration(<<<'CONFIG'
        $results_display_array = [1, 10];
        $default_perpage = 1;
        $search_all_workflow_states = false;
        CONFIG);
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $url = generateURL($this->browserUrl('/pages/search.php'), [
        'search' => $term, 'order_by' => 'resourceid', 'sort' => 'ASC', 'display' => 'thumbs', 'per_page' => 1,
    ]);
    $action = '#CentralSpace select:has(option[value="save_search_items_to_collection"])';
    $browser->openAndWaitFor($url, "#ResourceShell{$active}");
    $current = '#CollectionDiv select[name=collection]';
    $page->page()->locator($current)->selectOption($target);
    $browser->waitForAjax();
    $page->assertValue($current, (string) $target);
    $page->page()->locator($action)->selectOption('save_search_items_to_collection');
    $browser->waitForAjax();
    expect(get_collection_resources($target))->toEqualCanonicalizing([$active, $existing_member]);

    setTestConfiguration('$search_all_workflow_states = true;');
    $browser->openAndWaitFor($url, "#ResourceShell{$active}");
    $page->assertVisible('#CentralSpace .nextPageLink')
        ->assertNotPresent("#ResourceShell{$pending}")->assertNotPresent("#ResourceShell{$archived}");
    $page->page()->locator($action)->selectOption('save_search_items_to_collection');
    $browser->waitForAjax();
    expect(get_collection_resources($target))->toEqualCanonicalizing([$active, $pending, $archived, $existing_member]);
});

test('keeps shift and page selections when switching search layouts and can clear them', function () use (
    &$fixtures,
): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration(<<<'CONFIG'
        $results_display_array = [3, 10];
        $default_perpage = 3;
        $use_selection_collection = true;
        $thumbs_default = 'actions';
        CONFIG);
    $selection = get_user_selection_collection((int) $GLOBALS['userref']);
    expect($selection)->toBeInt();
    $user = (int) $GLOBALS['userref'];
    $original_collection = (int) get_user($user)['current_collection'];
    $target = $fixtures->collection($user, 'Selected results ' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => set_user_collection($user, $original_collection));
    $previous = get_collection_resources($selection);
    $fixtures->onCleanup(static function () use ($selection, $previous): void {
        remove_all_resources_from_collection($selection);
        collection_add_resources($selection, $previous);
    });
    remove_all_resources_from_collection($selection);

    $refs = [];
    for ($index = 0; $index < 5; $index++) {
        $refs[] = $fixtures->resource(1, 0);
    }
    [$first, $second, $third, $fourth, $control] = $refs;
    $search_url = $this->browserUrl('/pages/search.php');
    $search_parameters = [
        'search' => '!list' . implode(':', $refs), 'order_by' => 'resourceid', 'sort' => 'ASC',
        'display' => 'thumbs', 'archive' => 0,
    ];
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $selection_link = '#CentralSpace #SearchResultFound .SelectionCollectionLink';
    $count = $selection_link . ' .Selected';
    $browser->openAndWaitFor(
        generateURL($search_url, $search_parameters),
        "#ResourceShell{$first} .resource-card-action-bar label"
    );
    $page->page()->locator("label:has(input#check{$first})")->click(['noWaitAfter' => true]);
    $browser->waitForAjax(15_000, 500);
    expect(get_collection_resources($selection))->toBe([$first]);
    $page->page()->locator("label:has(input#check{$third})")->click(['modifiers' => ['Shift'], 'noWaitAfter' => true]);
    $browser->waitForAjax(15_000, 500);
    $page->assertChecked("#check{$second}");
    expect(get_collection_resources($selection))->toEqualCanonicalizing([$first, $second, $third]);

    $browser->click('#CentralSpace .nextPageLink')->waitForAjax();
    $page->page()->locator("label:has(input#check{$fourth})")->click(['noWaitAfter' => true]);
    $browser->waitForAjax(15_000, 500);
    $page->assertNotChecked("#check{$control}");
    expect(get_collection_resources($selection))->toEqualCanonicalizing([$first, $second, $third, $fourth]);

    $browser->click('#CentralSpace .prevPageLink')->waitForAjax();
    $page->assertChecked("#check{$first}")->assertChecked("#check{$third}");
    $list = generateURL($search_url, $search_parameters, ['display' => 'list']);
    $browser->openAndWaitFor($list, "#CentralSpace tr#ResourceShell{$first}");
    $page->assertVisible("tr#ResourceShell{$first}")->assertChecked("#check{$first}")->assertSeeIn($count, '4');
    $page->page()->locator("tr#ResourceShell{$first} input#check{$first}")->click(['noWaitAfter' => true]);
    $browser->waitForAjax(15_000, 500);
    expect(get_collection_resources($selection))->toEqualCanonicalizing([$second, $third, $fourth]);

    $page->assertSeeIn($count, '3');
    $page->page()->locator($selection_link)->click(['noWaitAfter' => true]);
    $browser->waitForAjax();
    foreach ([$second, $third, $fourth] as $ref) {
        $page->assertVisible("#CentralSpace #ResourceShell{$ref}");
    }
    $page->assertNotPresent("#CentralSpace #ResourceShell{$first}")
        ->assertNotPresent("#CentralSpace #ResourceShell{$control}")
        ->assertVisible('#EditSelectedResourcesBtn');

    $current_collection = '#CollectionDiv select[name=collection]';
    $page->page()->locator($current_collection)->selectOption($target);
    $browser->waitForAjax();
    $page->assertValue($current_collection, (string) $target);
    $actions = '#CentralSpace select:has(option[value=save_search_items_to_collection])';
    $add_selected = $page->page()->locator($actions);
    expect(trim((string) $add_selected->locator('option[value=save_search_items_to_collection]')->textContent()))
        ->toBe($GLOBALS['lang']['add_selected_to_collection']);
    expect($add_selected->locator('option[value=editsearchresults]')->count())->toBe(0);
    $add_selected->selectOption('save_search_items_to_collection');
    $browser->waitForAjax();
    expect(get_collection_resources($target))->toEqualCanonicalizing([$second, $third, $fourth]);

    $browser->click('#ClearSelectedResourcesBtn')->waitForAjax();
    $page->assertNotPresent('#EditSelectedResourcesBtn')->assertNotPresent('#ClearSelectedResourcesBtn');
    expect(get_collection_resources($selection))->toBeEmpty();

    $browser->openAndWaitFor(generateURL($search_url, $search_parameters), "#ResourceShell{$first}");
    foreach ([$first, $second] as $ref) {
        $page->page()->locator("label:has(input#check{$ref})")->click(['noWaitAfter' => true]);
        $browser->waitForAjax();
    }
    $page->assertSeeIn($count, '2');
    $browser->click('#EditSelectedResourcesBtn');
    $page->page()->locator('#editmultipleresources')->waitFor(['state' => 'visible']);
    $page->assertSeeIn('#mainform .BasicsBoxLeft', str_replace('%number', '2', $GLOBALS['lang']['resources_selected-2']));
    $title_field = (int) $GLOBALS['view_title_field'];
    $old_title = get_data_by_field($third, $title_field);
    $title = 'Edited selection ' . generateRandomTestID(12);
    $page->check("[name=editthis_field_{$title_field}]")->fill("#field_{$title_field}", $title);
    $page->script('window.confirm = () => true');
    $browser->click('#edit_save_button')->waitForAjax();
    expect(get_data_by_field($first, $title_field))->toBe($title)
        ->and(get_data_by_field($second, $title_field))->toBe($title)
        ->and(get_data_by_field($third, $title_field))->toBe($old_title);
});

test('switches between resource metadata and featured collection criteria on Advanced Search', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$search_includes_themes = true; $default_display = "thumbs";');
    $term = 'gallery' . generateRandomTestID(10);
    $owner = (int) $GLOBALS['userref'];
    $category = $fixtures->collection($owner, 'Collection categories');
    $featured = $fixtures->collection($owner, 'Gallery ' . $term);
    $elsewhere = $fixtures->collection($owner, 'Other gallery');
    foreach ([$category => 0, $featured => $category, $elsewhere => $category] as $ref => $parent) {
        save_collection($ref, ['featured_collections_changes' => [
            'update_parent' => $parent, 'force_featured_collection_type' => true,
        ]]);
    }
    $member = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($member, $featured))->toBeTrue()
        ->and(add_resource_to_collection($other, $elsewhere))->toBeTrue();
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $checkbox = '#SearchFeaturedCollectionsCheckbox';
    $resources = '#AdvancedSearchGlobalSectionHead';
    $collections = '#AdvancedSearchFeaturedCollectionsSectionHead';
    $browser->openAndWaitFor($this->browserUrl('/pages/search_advanced.php'), $checkbox);
    expect($page->script(<<<'JS'
        (() => {
            const featured = document.getElementById('SearchFeaturedCollectionsCheckbox');
            const types = [...document.querySelectorAll('.SearchTypeItemCheckbox')];
            return types.length > 0 && types.every(
                checkbox => (checkbox.compareDocumentPosition(featured) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0
            );
        })()
        JS))->toBeTrue();

    $page->assertVisible($resources);
    $page->page()->locator($collections)->waitFor(['state' => 'hidden']);
    $page->page()->locator($checkbox)->check();
    $page->assertVisible($collections);
    $page->page()->locator($resources)->waitFor(['state' => 'hidden']);

    $page->page()->locator($checkbox)->uncheck();
    $page->assertVisible($resources);
    $page->page()->locator($collections)->waitFor(['state' => 'hidden']);
    $page->page()->locator($checkbox)->check();
    $page->fill('#advancedform input[name=field_collection_title]', $term);
    $browser->click('#advancedform > .QuestionSubmit:last-of-type input[name=dosearch]')->waitForAjax();
    $link = "#CentralSpace .ImageWrapper a[href$='collection{$featured}'] img";
    $page->assertVisible($link)
        ->assertNotPresent("#CentralSpace a[href$='collection{$elsewhere}']")
        ->assertNotPresent("#CentralSpace #ResourceShell{$member}");
    $page->page()->locator($link)->click(['timeout' => 15_000]);
    $page->page()->locator("#CentralSpace #ResourceShell{$member}")->waitFor(['state' => 'visible', 'timeout' => 15_000]);
    $page->assertNotPresent("#CentralSpace #ResourceShell{$other}");
});

test('search card deletion requires confirmation for both archive and permanent deletion', function () use (
    &$fixtures,
): void {
    setTestConfiguration('$resource_deletion_state = 3; $thumbs_default = "actions";');
    $ref = $fixtures->resource(1, 0, file_extension: 'txt');
    $untouched = $fixtures->resource(1, 0);
    $file = get_resource_path($ref, true, '', true, 'txt');
    expect(file_put_contents($file, 'Search deletion'))->toBe(15);
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $card = "#ResourceShell{$ref}";
    foreach ([0, 3] as $archive) {
        $search = generateURL($this->browserUrl('/pages/search.php'), [
            'search' => '!list' . $ref, 'archive' => $archive, 'display' => 'thumbs',
        ]);
        $browser->openAndWaitFor($search, $card)->click($card . ' .resource-card-action-menu');
        $delete = $card . ' [data-action="delete"]';
        $confirm = $card . ' [data-action="confirm-delete"]';
        $page->assertSeeIn($delete, $GLOBALS['lang'][$archive === 0 ? 'action-delete' : 'action-delete_permanently']);
        $browser->click($delete);
        $page->assertVisible($confirm);
        expect((int) get_resource_data($ref, false)['archive'])->toBe($archive)->and(is_file($file))->toBeTrue();
        $browser->click($confirm)->waitForAjax();
        if ($archive === 0) {
            expect((int) get_resource_data($ref, false)['archive'])->toBe(3)->and(is_file($file))->toBeTrue();
        } else {
            expect(get_resource_data($ref, false))->toBeFalse()->and(is_file($file))->toBeFalse();
        }
    }
    expect((int) get_resource_data($untouched, false)['archive'])->toBe(0);
});

test('an editor whose group prohibits deletion can edit the search result but cannot delete it', function () use (&$fixtures): void {
    setTestConfiguration('$thumbs_default = "actions";');
    $suffix = generateRandomTestID(16);
    $group = $fixtures->group('Editor ' . $suffix, 's,g,f*,e0,D');
    $username = 'editor' . $suffix;
    $password = 'Editor!' . $suffix;
    $user = $fixtures->user($username, $group);
    expect(save_user($user, ['fullname' => 'Search editor', 'password' => $password, 'approved' => 1]))->toBeTrue();
    $ref = $fixtures->resource(1, 0);
    $page = $this->loginAs($username, $password, visit($this->browserUrl('/login.php')));
    $card = "#ResourceShell{$ref}";
    $browser = new BrowserPage($page);
    $url = generateURL($this->browserUrl('/pages/search.php'), ['search' => '!list' . $ref, 'display' => 'thumbs']);
    $browser->openAndWaitFor($url, $card)->click($card . ' .resource-card-action-menu');
    $page->assertVisible($card . ' [data-action="edit"]')
        ->assertNotPresent($card . ' [data-action="delete"]')
        ->assertNotPresent($card . ' [data-action="confirm-delete"]');
});

test('normal and XL thumbnail titles honour the configured line limit', function () use (&$fixtures): void {
    $ref = $fixtures->resource(1, 0);
    $field = (int) $GLOBALS['view_title_field'];
    $title = trim(str_repeat('Detailed catalogue description of an illustrated manuscript ', 12));
    $caption = $fixtures->field('Card caption', 1, FIELD_TYPE_TEXT_BOX_MULTI_LINE);
    $keywords = $fixtures->field('Card subjects', 1, FIELD_TYPE_CHECK_BOX_LIST);
    $original_joins = $GLOBALS['data_joins'];
    $fixtures->onCleanup(static function () use ($original_joins): void {
        $GLOBALS['data_joins'] = $original_joins;
    });
    $GLOBALS['data_joins'] = array_merge($original_joins, [$caption, $keywords]);
    check_db_structs();
    $description = trim(str_repeat('Illustrated catalogue of historical buildings ', 4));
    $subjects = [
        'Architectural drawings and illustrated designs',
        'Conservation and restoration of historic buildings',
        'Landscape design and local heritage',
    ];
    foreach ($subjects as $order => $name) {
        set_node(null, $keywords, $name, null, $order + 1);
    }
    $errors = [];
    expect(update_field($ref, $field, $title, $errors))->toBeTrue()
        ->and(update_field($ref, $caption, $description, $errors))->toBeTrue()
        ->and(update_field($ref, $keywords, implode(NODE_NAME_STRING_SEPARATOR, $subjects), $errors))->toBeTrue();
    setTestConfiguration(<<<CONFIG
        \$xlthumbs = true;
        \$data_joins[] = {$caption};
        \$data_joins[] = {$keywords};
        \$thumbs_display_fields = [{$field}, {$caption}, {$keywords}];
        \$thumbs_display_extended_field_lines = 2;
        CONFIG);
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    foreach (['thumbs' => 'normal', 'xlthumbs' => 'xl'] as $display => $class) {
        $extended = $display === 'thumbs' ? $caption : $keywords;
        $single_line = $display === 'thumbs' ? $keywords : $caption;
        setTestConfiguration("\$thumbs_display_extended_fields = [{$field}, {$extended}];");
        $shell = "#ResourceShell{$ref}.{$class}";
        $card = $shell . ' .resource-card-title';
        $browser->openAndWaitFor(generateURL($this->browserUrl('/pages/search.php'), [
            'search' => '!list' . $ref, 'display' => $display,
        ]), $card);
        $page->assertSeeIn($shell . ' .ResourceTypeField' . $caption, $description);
        foreach ($subjects as $name) {
            $page->assertSeeIn($shell . ' .ResourceTypeField' . $keywords, $name);
        }
        $line_counts = [
            $card => 2,
            $shell . ' .ResourceTypeField' . $extended => 2,
            $shell . ' .ResourceTypeField' . $single_line => 1,
        ];
        foreach ($line_counts as $selector => $lines) {
            $metrics = $page->script('() => {
                const element = document.querySelector(' . encode_js_value($selector) . ');
                const style = getComputedStyle(element);
                return {
                    height: element.clientHeight,
                    width: element.clientWidth, scrollWidth: element.scrollWidth,
                    scrollHeight: element.scrollHeight, clamp: style.webkitLineClamp
                };
            }');
            if ($lines === 1) {
                expect($metrics['scrollWidth'])->toBeGreaterThan($metrics['width'], $selector);
            } else {
                expect($metrics['clamp'])->toBe('2')
                    ->and($metrics['scrollHeight'])->toBeGreaterThan($metrics['height'], $selector);
            }
        }
    }
});

test('selecting a category tree leaf returns its resources from either search form', function (bool $simple) use (
    &$fixtures,
): void {
    setTestConfiguration('$category_tree_open = false; $category_tree_add_parents = false;');
    $shortname = 'searchbranch' . generateRandomTestID(8);
    $field = $fixtures->field('Transport categories', 0, FIELD_TYPE_CATEGORY_TREE, $shortname, true);
    $settings = ['simple_search' => 1, 'advanced_search' => 1];
    expect(save_resource_type_field($field, array_intersect_key(get_resource_type_field_columns(), $settings), $settings))
        ->toBeTrue();
    $parent = set_node(null, $field, 'Transport', null, 10);
    $boat = set_node(null, $field, 'Boat', $parent, 10);
    $car = set_node(null, $field, 'Car', $parent, 20);
    $match = $fixtures->resource(1, 0);
    $sibling = $fixtures->resource(1, 0);
    $parent_only = $fixtures->resource(1, 0);
    add_resource_nodes($match, [$parent, $boat]);
    add_resource_nodes($sibling, [$parent, $car]);
    add_resource_nodes($parent_only, [$parent]);

    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    if ($simple) {
        (new SimpleSearchPage($page))->toggleSearchFilterPanel();
        $tree = "#searchbar_search_tree_{$field}";
        $toggle = "#simplesearch_{$field} #field_{$shortname} > a";
        $submit = '#searchbutton';
    } else {
        $browser->openAndWaitFor($this->browserUrl('/pages/search_advanced.php'), '#AdvancedSearchGlobalSectionHead');
        $question = "#advancedform [data-question_field_ref='{$field}']";
        if (!$page->page()->locator($question)->isVisible()) {
            $browser->click('#AdvancedSearchGlobalSectionHead');
        }
        $tree = "#search_tree_{$field}";
        $toggle = $question . ' a[onclick*="style.display"]';
        $submit = '#advancedform > .QuestionSubmit:last-of-type input[name=dosearch]';
    }
    $browser->click($toggle);
    $browser->click($tree . ' li[id="' . $parent . '"] > i.jstree-ocl');
    $browser->click($tree . ' a[id="' . $boat . '_anchor"]');
    $page->assertPresent('input.' . substr($tree, 1) . "_nodes[value='{$boat}']");
    $browser->click($toggle)->click($submit)->waitForAjax();
    $page->page()->locator("#CentralSpace #ResourceShell{$match}")->waitFor(['state' => 'visible']);
    $page->assertNotPresent("#CentralSpace #ResourceShell{$sibling}")
        ->assertNotPresent("#CentralSpace #ResourceShell{$parent_only}");
})->with(['simple search' => true, 'advanced search' => false]);

test('a saved query in the collection bar opens the current matching resources', function () use (&$fixtures): void {
    setTestConfiguration('$thumbs_default = "show";');
    $user = (int) $GLOBALS['userref'];
    $original_collection = (int) get_user($user)['current_collection'];
    $fixtures->onCleanup(static fn () => set_user_collection($user, $original_collection));
    $term = 'savedquery' . generateRandomTestID(10);
    $target = $fixtures->collection($user, 'Saved searches ' . $term);
    $old = $fixtures->resource(1, 0);
    $new = $fixtures->resource(1, 0);
    $wrong_type = $fixtures->resource(2, 0);
    $title = (int) $GLOBALS['view_title_field'];
    expect(update_field($old, $title, $term))->toBeTrue()
        ->and(update_field($wrong_type, $title, $term))->toBeTrue();

    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor(generateURL($this->browserUrl('/pages/search.php'), [
        'search' => $term, 'restypes' => '1', 'archive' => '0', 'display' => 'thumbs',
    ]), "#CentralSpace #ResourceShell{$old}");
    $current = '#CollectionDiv select[name=collection]';
    $page->page()->locator($current)->selectOption($target);
    $browser->waitForAjax();
    $page->assertValue($current, (string) $target);
    $action = '#CentralSpace select:has(option[value=save_search_to_collection])';
    $page->page()->locator($action)->selectOption('save_search_to_collection');
    $browser->waitForAjax();
    $link = '#CollectionDiv [data-saved-search=yes] a.collection-bar-resource-card-link';
    $page->assertPresent($link);
    expect(array_column(get_saved_searches($target), 'search'))->toBe([$term])
        ->and(get_collection_resources($target))->toBeEmpty();
    expect(update_field($old, $title, 'Previous match'))->toBeTrue()
        ->and(update_field($new, $title, $term))->toBeTrue();

    if ($page->page()->locator('#CollectionDiv .collection-bar-holder.state-closed')->count()) {
        $browser->click('#CollectionDiv .collection-bar-toggle-button');
    }
    if (!$page->page()->locator('#CollectionDiv .collection-bar-holder.state-thumbs')->count()) {
        $browser->click('#CollectionDiv .show-thumbs-button');
    }
    $browser->click($link)->waitForAjax();
    $page->page()->locator("#CentralSpace #ResourceShell{$new}")->waitFor(['state' => 'visible']);
    $page->assertNotPresent("#CentralSpace #ResourceShell{$old}")
        ->assertNotPresent("#CentralSpace #ResourceShell{$wrong_type}");
});

test('quick search autocomplete submits once and keeps the caret after the completion', function (bool $keyboard) use (
    &$fixtures,
): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$autocomplete_search = true;');
    $prefix = 'thi' . strtr(generateRandomTestID(8), '0123456789', 'abcdefghij');
    $errors = [];
    $match = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    $title = "town {$prefix}hill";
    expect(update_field($match, $GLOBALS['view_title_field'], $title, $errors))->toBeTrue()
        ->and(update_field($other, $GLOBALS['view_title_field'], "village {$prefix}road", $errors))->toBeTrue();
    $page = $this->loginAsAdmin();
    $menu = '.ui-autocomplete:visible';
    $page->script(<<<'JS'
        (() => {
            window.searchSubmits = 0;
            document.querySelector('#simple_search_form').addEventListener('submit', () => window.searchSubmits++);
        })()
        JS);
    $page->fill('#ssearchbox', 'town th')
        ->assertSeeIn($menu, $title)
        ->assertDontSeeIn($menu, "{$prefix}road");
    $height = $page->script(<<<'JS'
        (() => {
            const list = document.querySelector('.quick-search-suggestions');
            return list.clientHeight - list.querySelector('.ui-menu-item-wrapper').offsetHeight;
        })()
        JS);
    expect($height)->toBe(0);
    $input = $page->page()->locator('#ssearchbox');
    if ($keyboard) {
        $input->press('ArrowDown');
        $input->press('Enter');
    } else {
        $page->click($menu . ' .ui-menu-item');
    }
    (new BrowserPage($page))->waitForAjax();
    $page->assertVisible("#CentralSpace #ResourceShell{$match}")->assertValue('#ssearchbox', $title);
    expect($page->script('window.searchSubmits'))->toBe(1)
        ->and($page->script('document.activeElement.id'))->toBe('ssearchbox')
        ->and($page->script('document.activeElement.selectionStart'))->toBe(strlen($title));
    $input->press('Space');
    $input->press('a');
    $page->assertValue('#ssearchbox', $title . ' a');
})->with(['keyboard' => true, 'mouse' => false]);

test('quick search keeps the caret in the middle of the query', function (bool $keyboard) use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$autocomplete_search = false;');
    $title = 'park' . generateRandomTestID(8);
    $match = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($match, $GLOBALS['view_title_field'], $title, $errors))->toBeTrue();
    $page = $this->loginAsAdmin();
    $page->fill('#ssearchbox', $title);
    $page->script('document.querySelector("#ssearchbox").setSelectionRange(3, 3)');
    if ($keyboard) {
        $page->page()->locator('#ssearchbox')->press('Enter');
    } else {
        $page->click('#simple_search_form .input-wrapper button[type="submit"]');
    }
    (new BrowserPage($page))->waitForAjax();
    $page->assertVisible("#CentralSpace #ResourceShell{$match}");
    expect($page->script('document.activeElement.id'))->toBe('ssearchbox')
        ->and($page->script('document.activeElement.selectionStart'))->toBe(3)
        ->and($page->script('document.activeElement.selectionEnd'))->toBe(3);
})->with(['keyboard' => true, 'mouse' => false]);

$contrast_js = <<<'JS'
    const context = document.createElement('canvas').getContext('2d');
    const luminance = colour => {
        context.fillStyle = colour;
        context.fillRect(0, 0, 1, 1);
        const [r, g, b] = Array.from(context.getImageData(0, 0, 1, 1).data).map(value => {
            const c = value / 255;
            return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
        });
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const contrast = (label, surface) => {
        const a = luminance(getComputedStyle(label).color);
        const b = luminance(getComputedStyle(surface).backgroundColor);
        return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    };
    JS;

test('following a spelling correction updates the quick search and its results together', function (
    string $theme,
    bool $dark,
) use (
    &$fixtures,
    $contrast_js,
): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$user_pref_appearance = "device"; $colour_theme = ' . var_export($theme, true) . ';');
    $ref = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($ref, $GLOBALS['view_title_field'], 'Apple banana', $errors))->toBeTrue();
    $page = $this->loginAsAdmin(dark: $dark);
    $page->assertPresent("html.mode-{$theme}");
    $browser = new BrowserPage($page);
    $page->fill('#ssearchbox', 'appel banana');
    $page->page()->locator('#ssearchbox')->press('Enter');
    $browser->waitForAjax();
    $link = '#CentralSpace .NoFind a[href*="search.php"]';
    $page->assertSeeIn($link, 'apple banana');
    $contrast = <<<JS
        (() => {
            {$contrast_js}
            const link = document.querySelector('.NoFind a[data-search]');
            return contrast(link, link.closest('.NoFind'));
        })()
        JS;
    foreach ([1440, 390] as $width) {
        $page->resize($width, 800);
        $page->hover('.NoFind p:first-child')->assertVisible($link);
        expect($page->script($contrast))->toBeGreaterThanOrEqual(4.5);
        $page->page()->locator($link)->press('Tab');
        $page->page()->locator(':focus')->press('Shift+Tab');
        $page->assertScript("document.activeElement.matches('.NoFind a:focus-visible')")
            ->assertScript("getComputedStyle(document.activeElement).outlineStyle === 'solid'");
        expect($page->script($contrast))->toBeGreaterThanOrEqual(4.5);
        $page->hover($link);
        expect($page->script($contrast))->toBeGreaterThanOrEqual(4.5);
        $page->assertScript("document.querySelector('.NoFind').scrollWidth <= window.innerWidth");
    }
    $page->resize(1440, 800);
    $page->script(<<<JS
        document.querySelector('.NoFind a[data-search]').addEventListener('mousedown', event => {
            const link = event.currentTarget;
            window.correctionPressed = link.matches(':active') && getComputedStyle(link).opacity === '1';
            window.correctionContrast = {$contrast};
        }, {once: true})
        JS);
    $browser->click($link)->waitForAjax();
    $page->assertScript('window.correctionPressed');
    expect($page->script('window.correctionContrast'))->toBeGreaterThanOrEqual(4.5);
    $page->assertVisible("#CentralSpace #ResourceShell{$ref}")->assertValue('#ssearchbox', 'apple banana');
    expect($page->script('document.activeElement.id'))->toBe('ssearchbox')
        ->and($page->script('document.activeElement.selectionStart'))->toBe(strlen('apple banana'));
})->with(['orange', 'navy'])->with(['dark' => true, 'light' => false]);

test('quick search highlights a rounded suggestion below the input and accepts Tab', function (
    bool $dark,
    int $width,
) use (
    &$fixtures,
    $contrast_js,
): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration(<<<'CONFIG'
        $autocomplete_search = true;
        $user_pref_appearance = 'device';
        $colour_theme = 'green';
        CONFIG);
    $errors = [];
    foreach (['land', 'landmass', 'landscape', 'landscape'] as $word) {
        $ref = $fixtures->resource(1, 0);
        expect(update_field($ref, $GLOBALS['view_title_field'], "coastal $word", $errors))->toBeTrue();
    }
    $page = $this->loginAsAdmin(dark: $dark);
    $page->resize($width, 800);
    $input = $page->page()->locator('#ssearchbox');
    $menu = '.quick-search-suggestions';
    $page->fill('#ssearchbox', 'la')
        ->assertSeeIn("$menu:visible li:first-child", 'landscape')
        ->assertSeeIn("$menu:visible", 'landmass');
    $page->fill('#ssearchbox', 'coastal land')
        ->assertSeeIn("$menu li:first-child", 'coastal landscape')
        ->assertVisible("$menu li:first-child kbd")
        ->assertValue('#ssearchbox', 'coastal land');
    $layout = $page->script(<<<JS
        (() => {
            const menu = document.querySelector('.quick-search-suggestions');
            const box = document.querySelector('#ssearchbox').parentElement.getBoundingClientRect();
            const bounds = menu.getBoundingClientRect();
            const first = menu.querySelector('.ui-menu-item-wrapper');
            const key = first.querySelector('kbd');
            const style = getComputedStyle(menu);
            {$contrast_js}
            return {
                belowInput: bounds.left >= 0 && bounds.top >= box.bottom && bounds.right <= innerWidth,
                clipped: parseFloat(style.borderRadius) > 0 && style.overflowX === 'hidden',
                fits: menu.scrollWidth <= menu.clientWidth,
                highlight: getComputedStyle(first).backgroundColor,
                iconLarger: parseFloat(getComputedStyle(key.firstElementChild).fontSize)
                    > parseFloat(getComputedStyle(key).fontSize),
                contrast: Math.min(contrast(first, first), contrast(key, key),
                    contrast(menu.lastElementChild.firstElementChild, menu))
            };
        })()
        JS);
    expect($layout['belowInput'])->toBeTrue()
        ->and($layout['clipped'])->toBeTrue()
        ->and($layout['fits'])->toBeTrue()
        ->and($layout['iconLarger'])->toBeTrue()
        ->and($layout['contrast'])->toBeGreaterThanOrEqual(4.5);
    $input->press('Tab');
    (new BrowserPage($page))->waitForAjax();
    $page->assertValue('#ssearchbox', 'coastal landscape')->assertVisible("#CentralSpace #ResourceShell{$ref}");
    expect($page->script('document.activeElement.id'))->toBe('ssearchbox');
    $page->fill('#ssearchbox', 'coastal land')->assertVisible("$menu li:first-child kbd");
    $page->hover("$menu li:first-child .ui-menu-item-wrapper")
        ->hover("$menu li:last-child .ui-menu-item-wrapper")
        ->assertVisible("$menu li:last-child kbd");
    $active = "getComputedStyle(document.querySelector('.quick-search-suggestions .ui-state-active')).backgroundColor";
    expect($page->script($active))->toBe($layout['highlight']);
    $input->press('Escape');
    $page->assertMissing($menu);
    $page->fill('#ssearchbox', 'coastal lan')->assertVisible("$menu li:first-child kbd");
    $input->press('ArrowDown');
    $page->assertVisible("$menu li:nth-child(2) kbd");
    $second = $page->script("document.querySelector('#ssearchbox').value");
    expect($second)->toBeIn(['coastal land', 'coastal landmass']);
    $input->press('Tab');
    (new BrowserPage($page))->waitForAjax();
    $page->assertValue('#ssearchbox', $second)->assertMissing($menu);
    $input->press('Tab');
    $button = 'document.querySelector("#simple_search_form button")';
    expect($page->script("document.activeElement === $button"))->toBeTrue();
})->with(['desktop light' => [false, 1440], 'phone dark' => [true, 360]]);

test('quick search preserves the query when the asset version requires a full reload', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $title = 'version' . generateRandomTestID(10);
    $match = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($match, $GLOBALS['view_title_field'], $title, $errors))->toBeTrue();
    $page = $this->loginAsAdmin();
    $page->script(<<<'JS'
        () => {
            jQuery.ajaxPrefilter(options => {
                if (options.type.toUpperCase() === 'POST' && options.url.includes('/pages/search.php?')) {
                    options.data += '&css_reload_key=999999';
                }
            });
        }
        JS);
    $page->fill('#ssearchbox', $title)->click('#simple_search_form .input-wrapper button[type=submit]');
    $page->page()->locator("#CentralSpace #ResourceShell{$match}")->waitFor(['state' => 'visible', 'timeout' => 6000]);
    $page->assertValue('#ssearchbox', $title);
});
