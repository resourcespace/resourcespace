<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\Browser\EditPage;
use Montala\ResourceSpace\Tests\Support\Browser\SimpleSearchPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$metadata_fixtures = null;
beforeEach(function () use (&$metadata_fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $metadata_fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$metadata_fixtures): void {
    setTestConfiguration('');
    $metadata_fixtures?->cleanUp();
});

test('tabbing out of TinyMCE saves the edited formatted metadata', function () use (&$metadata_fixtures): void {
    setTestConfiguration('$edit_autosave = true;');
    $field = $metadata_fixtures->field('Formatted copy', 0, FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE);
    $resource = $metadata_fixtures->resource(1, 0);
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $editor = "CentralSpace_field_{$field}";
    $browser->openAndWaitFor($this->browserUrl("/pages/edit.php?ref={$resource}"), "#{$editor}_ifr")
        ->assertScript("window.tinymce?.get('{$editor}')?.initialized === true");
    $frame_body = $page->page()->locator("#{$editor}_ifr >> internal:control=enter-frame >> body");
    $frame_body->fill('Formatted regression copy');
    $frame_body->press('Control+a');
    $frame_body->press('Control+b');
    $frame_body->press('Control+i');
    $page->script("tinymce.get('{$editor}').execCommand('FontSize', false, '18pt')");
    $frame_body->press('Tab');
    $page->assertScript("document.getElementById('AutoSaveStatus{$field}').textContent", $GLOBALS['lang']['saved']);
    expect(get_data_by_field($resource, $field))->toContain('Formatted regression copy', '<strong>', '<em>', '18pt');
    $browser->openAndWaitFor($this->browserUrl("/pages/edit.php?ref={$resource}"), "#{$editor}_ifr");
    expect($page->page()->locator("#{$editor}_ifr >> internal:control=enter-frame >> body")->textContent())
        ->toContain('Formatted regression copy');

    $browser->openAndWaitFor($this->browserUrl("/pages/view.php?ref={$resource}"), '#CentralSpace .RecordHeader');
    $page->assertScript(<<<'JS'
        (() => {
            const field = Array.from(document.querySelectorAll('#CentralSpace h3'))
                .find(heading => heading.textContent === 'Formatted copy')?.parentElement;
            if (!field) return false;
            const text = Array.from(field.querySelectorAll('strong, em, span')).find(
                element => element.children.length === 0 && element.textContent === 'Formatted regression copy'
            );
            if (!text) return false;
            const style = getComputedStyle(text);
            return Number(style.fontWeight) >= 600 && style.fontStyle === 'italic' && style.fontSize === '24px';
        })()
        JS);
});

test('creating a dynamic keyword on Edit shows the saved value on View and Manage options', function () use (&$metadata_fixtures): void {
    setTestConfiguration('$edit_autosave = true;');
    $field = $metadata_fixtures->field('New keyword', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST, '', true);
    $resource = $metadata_fixtures->resource(1, 0);
    $value = 'Keyword' . generateRandomTestID(12);
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $input = "#mainform input[name='field_{$field}_selector']";
    $browser->openAndWaitFor($this->browserUrl("/pages/edit.php?ref={$resource}"), $input)
        ->fill($input, $value);
    $page->page()->locator(".ui-menu-item:has-text('Create new entry for {$value}')")->click(['timeout' => 10_000]);
    $browser->waitForAjax();
    $nodes = get_nodes($field);
    expect(array_column($nodes, 'name'))->toBe([$value]);
    $node = (int) $nodes[0]['ref'];
    $browser->openAndWaitFor($this->browserUrl("/pages/view.php?ref={$resource}"), '#CentralSpace')
        ->assertSeeIn('#CentralSpace', $value);
    $option = "#node_{$node} input[name=option_name]";
    $manage = "a[href$='admin_manage_field_options.php?field={$field}']";
    $browser->openAndWaitFor($this->browserUrl("/pages/admin/admin_resource_type_field_edit.php?ref={$field}"), $manage)
        ->click($manage);
    $page->assertValue($option, $value);
    $managed = 'Managed' . generateRandomTestID(10);
    $browser->fill('input[name=new_option_name]', $managed)->click('#new_option button')->waitForAjax();
    $nodes = array_column(get_nodes($field), 'ref', 'name');
    expect($nodes)->toHaveKeys([$value, $managed]);
    $managed_node = (int) $nodes[$managed];

    $suffix = generateRandomTestID(10);
    $group = $metadata_fixtures->group('Keyword editor ' . $suffix, "s,g,e0,f*,bdk{$field}");
    $username = 'cataloguer' . $suffix;
    $user = $metadata_fixtures->user($username, $group);
    $password = 'Cataloguer1!' . $suffix;
    expect(save_user($user, ['fullname' => 'Catalogue editor', 'password' => $password, 'approved' => 1]))->toBeTrue();
    $reader = $this->loginAs($username, $password, visit($this->browserUrl('/login.php')));
    $edit = new BrowserPage($reader);
    $edit_url = $this->browserUrl("/pages/edit.php?ref={$resource}");
    $view_url = $this->browserUrl("/pages/view.php?ref={$resource}");
    $edit->openAndWaitFor($edit_url, $input)->fill($input, $managed);
    $reader->page()->locator(".ui-menu-item:has-text('{$managed}')")->click();
    $checksum = get_resource_field_checksum(['type' => FIELD_TYPE_DYNAMIC_KEYWORDS_LIST], [$node, $managed_node]);
    $reader->assertScript("document.getElementById('field_{$field}_checksum').value", $checksum);
    $unknown = 'Unlisted' . $suffix;
    $edit->fill($input, $unknown);
    $reader->assertSeeIn('.ui-autocomplete:visible', $GLOBALS['lang']['noentryexists'])
        ->assertDontSeeIn('.ui-autocomplete:visible', $GLOBALS['lang']['createnewentryfor']);
    expect(array_column(get_nodes($field), 'name'))->not->toContain($unknown);
    $edit->openAndWaitFor($view_url, '#CentralSpace .RecordHeader')->assertSeeIn('#CentralSpace', $managed);

    $page->script('window.confirm = () => true');
    $browser->click("#node_{$managed_node} button[onclick*='DeleteNode']")->waitForAjax();
    expect(get_resource_nodes($resource, $field))->toBe([$node]);
    $edit->openAndWaitFor($edit_url, $input)->fill($input, $managed);
    $reader->assertSeeIn('.ui-autocomplete:visible', $GLOBALS['lang']['noentryexists'])
        ->assertNotPresent("#nodeselected{$managed_node}")->assertPresent("#nodeselected{$node}");
    $edit->openAndWaitFor($view_url, '#CentralSpace .RecordHeader')->assertSeeIn('#CentralSpace', $value);
    $reader->assertDontSeeIn('#CentralSpace', $managed);
});

test('preselected dynamic keywords display literal names on Edit', function () use (&$metadata_fixtures): void {
    $field = $metadata_fixtures->field('Literal keywords', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $resource = $metadata_fixtures->resource(1, 0);
    $values = ['Arts & Culture', 'Artist\'s "work"', 'Café', '<b>Literal</b>'];
    $nodes = [];
    foreach ($values as $value) {
        $nodes[] = set_node(null, $field, $value, null, count($nodes));
    }
    add_resource_nodes($resource, $nodes);
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor($this->browserUrl("/pages/edit.php?ref={$resource}"), "#nodeselected{$nodes[0]}");
    foreach ($nodes as $index => $node) {
        $page->assertScript("document.getElementById('nodeselected{$node}').firstChild.textContent", $values[$index]);
    }
    $page->assertScript("document.querySelector('#nodeselected{$nodes[3]} b') === null");
});

test('creating an empty related resource returns to the original resource with the new relationship', function () use (&$metadata_fixtures): void {
    setTestConfiguration('$enable_related_resources = true; $view_panels = false;');
    $original = $metadata_fixtures->resource(1, 0);
    $title = 'Related ' . generateRandomTestID(6);
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new EditPage($page);
    $link = "#RelatedResources a[href*='relateto={$original}']";
    $browser->openAndWaitFor($this->browserUrl("/pages/view.php?ref={$original}"), $link)
        ->click($link)->waitForAjax()->fillTitle($title)->click('#edit_save_button')->waitForAjax();
    $related = get_related_resources($original);
    foreach ($related as $ref) {
        $metadata_fixtures->trackResource((int) $ref);
    }
    expect($related)->toHaveCount(1);
    $ref = (int) $related[0];
    expect(get_data_by_field($ref, $GLOBALS['view_title_field']))->toBe($title)
        ->and((int) get_resource_data($ref, false)['no_file'])->toBe(1);
    $page->assertPathIs('/pages/view.php')->assertQueryStringHas('ref', (string) $original)
        ->assertSeeIn('#RelatedResources', $title);

    $additional = $metadata_fixtures->resource(1, 0);
    $additional_title = 'Second ' . generateRandomTestID(8);
    $errors = [];
    expect(update_field($additional, $GLOBALS['view_title_field'], $additional_title, $errors))->toBeTrue();
    setTestConfiguration('$edit_autosave = true;');
    $browser->openAndWaitFor($this->browserUrl("/pages/edit.php?ref={$original}"), '#related');
    $page->assertValue('#related', (string) $ref);
    $related_input = $page->page()->locator('#related');
    $related_input->fill("{$ref}, {$additional}");
    $related_input->press('Tab');
    $page->assertScript("document.getElementById('AutoSaveStatusRelated').textContent", $GLOBALS['lang']['saved']);
    expect(get_related_resources($original))->toEqualCanonicalizing([$ref, $additional]);
    $browser->openAndWaitFor($this->browserUrl("/pages/view.php?ref={$original}"), '#RelatedResources');
    $page->assertSeeIn('#RelatedResources', $title)->assertSeeIn('#RelatedResources', $additional_title);

    $outside = $metadata_fixtures->resource(1, 0);
    expect(update_related_resource($original, $outside))->toBeTrue();
    $collection = $metadata_fixtures->collection((int) $GLOBALS['userref'], 'Related records ' . generateRandomTestID(8));
    foreach ([$original, $ref, $additional] as $member) {
        expect(add_resource_to_collection($member, $collection))->toBeTrue();
    }
    $collection_url = generateURL($this->browserUrl('/pages/search.php'), [
        'collection' => $collection, 'search' => '!collection' . $collection, 'display' => 'thumbs',
    ]);
    $menu = '#CentralSpace select:has(option[value=relate_all])';
    $browser->openAndWaitFor($collection_url, $menu)->select($menu, 'relate_all');
    $page->assertSeeIn('#modal_dialog', $GLOBALS['lang']['relateallresources_confirmation']);
    expect(get_related_resources($ref))->toEqualCanonicalizing([$original, $additional])
        ->and(get_related_resources($additional))->toEqualCanonicalizing([$original, $ref])
        ->and(get_related_resources($original))->toEqualCanonicalizing([$ref, $additional, $outside]);
    $page->click('.ui-dialog:visible .ui-dialog-buttonpane button');
    $browser->select($menu, 'unrelate_all');
    $page->assertSeeIn('#modal_dialog', $GLOBALS['lang']['unrelateallresources_confirmation']);
    expect(get_related_resources($ref))->toBe([])->and(get_related_resources($additional))->toBe([])
        ->and(get_related_resources($original))->toBe([$outside]);
});

test('changing the governing search option shows and hides the conditional metadata field', function (bool $simple) use (&$metadata_fixtures): void {
    $parent = $metadata_fixtures->field('Visibility choice', 0, FIELD_TYPE_DROP_DOWN_LIST, 'visibilitychoice', true);
    $child = $metadata_fixtures->field('Conditional result', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, '', true);
    $show = set_node(null, $parent, 'Visible', null, 10);
    $hide = set_node(null, $parent, 'Hidden', null, 20);
    $term = 'conditional' . generateRandomTestID(10);
    $tooltip = 'Find ' . $term;
    foreach ([$parent, $child] as $field) {
        $properties = ['simple_search' => 1, 'advanced_search' => 1];
        if ($field === $child) {
            $properties['display_condition'] = 'visibilitychoice=Visible';
            $properties['tooltip_text'] = $tooltip;
        } else {
            $properties['display_as_dropdown'] = 1;
        }
        expect(save_resource_type_field(
            $field,
            array_intersect_key(get_resource_type_field_columns(), $properties),
            $properties
        ))->toBeTrue();
    }
    $match = $metadata_fixtures->resource(1, 0);
    $other_choice = $metadata_fixtures->resource(1, 0);
    $other_field = $metadata_fixtures->resource(1, 0);
    add_resource_nodes($match, [$show]);
    add_resource_nodes($other_choice, [$hide]);
    add_resource_nodes($other_field, [$show]);
    expect(update_field($match, $child, $term))->toBeTrue()
        ->and(update_field($other_choice, $child, $term))->toBeTrue()
        ->and(update_field($other_field, $GLOBALS['view_title_field'], $term))->toBeTrue();
    if ($simple) {
        setTestConfiguration('$simple_search_display_condition = [' . $child . '];');
    }
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new SimpleSearchPage($page);
    if ($simple) {
        $browser->toggleSearchFilterPanel();
        $parent_question = "#simplesearch_{$parent}";
        $child_question = "#simplesearch_{$child}";
    } else {
        $browser->openAndWaitFor($this->browserUrl('/pages/search_advanced.php'), '#AdvancedSearchGlobalSectionHead');
        $parent_question = "#CentralSpace [data-question_field_ref='{$parent}']";
        $child_question = "#CentralSpace [data-question_field_ref='{$child}']";
        if (!$page->page()->locator($parent_question)->isVisible()) {
            $browser->click('#AdvancedSearchGlobalSectionHead');
        }
    }
    $page->assertPresent($child_question)->assertMissing($child_question);
    $browser->select($parent_question . ' select', (string) $show);
    $page->assertVisible($child_question);
    $browser->select($parent_question . ' select', (string) $hide);
    $page->assertMissing($child_question);

    $browser->select($parent_question . ' select', (string) $show);
    $input = $child_question . ' input[type=text]';
    $page->hover($input);
    $selector = encode_js_value($child_question . ':hover');
    expect($page->script("document.querySelector({$selector})?.title"))->toBe($tooltip);
    $page->fill($input, $term);
    $submit = $simple ? '#searchbutton' : '#advancedform > .QuestionSubmit:last-of-type input[name=dosearch]';
    $browser->click($submit)->waitForAjax();
    $page->page()->locator("#CentralSpace #ResourceShell{$match}")->waitFor(['state' => 'visible']);
    $page->assertNotPresent("#CentralSpace #ResourceShell{$other_choice}")
        ->assertNotPresent("#CentralSpace #ResourceShell{$other_field}");
})->with(['Simple Search' => true, 'Advanced Search' => false]);

/**
 * Clear the current user's selection for a browser interaction, restoring it on cleanup.
 *
 * @param IntegrationFixtures $fixtures Test fixtures owning the cleanup.
 * @return int The selection collection reference.
 */
function emptyMetadataTestSelection(IntegrationFixtures $fixtures): int
{
    $selection = get_user_selection_collection((int) $GLOBALS['userref']);
    $previous = get_collection_resources($selection);
    $fixtures->onCleanup(static function () use ($selection, $previous): void {
        remove_all_resources_from_collection($selection);
        collection_add_resources($selection, $previous);
    });
    remove_all_resources_from_collection($selection);
    return $selection;
}

test('a bulk edit removes former matches from the search selection before another resource is checked', function () use (&$metadata_fixtures): void {
    $selection = emptyMetadataTestSelection($metadata_fixtures);
    $word = 'selectmatch' . generateRandomTestID(12);
    $title = (int) $GLOBALS['view_title_field'];
    $refs = [];
    for ($i = 0; $i < 3; $i++) {
        $ref = $metadata_fixtures->resource(1, 0);
        expect(update_field($ref, $title, $word))->toBeTrue();
        $refs[] = $ref;
    }
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $url = generateURL($this->browserUrl('/pages/search.php'), ['search' => $word, 'display' => 'thumbs']);
    $browser->openAndWaitFor($url, '#CentralSpace #ResourceShell' . $refs[0]);
    foreach (array_slice($refs, 0, 2) as $ref) {
        $browser->click("label:has(input#check{$ref})")->waitForAjax();
    }
    $browser->click('#EditSelectedResourcesBtn')->waitForAjax();
    $page->check("[name=editthis_field_{$title}]")->fill("#field_{$title}", 'Edited selection');
    $page->script('window.confirm = () => true');
    $browser->click('#edit_save_button')->waitForAjax();
    $page->page()->locator('#CentralSpace #ResourceShell' . $refs[2])->waitFor(['state' => 'visible']);
    foreach (array_slice($refs, 0, 2) as $ref) {
        $page->assertNotPresent('#CentralSpace #ResourceShell' . $ref);
        expect(get_data_by_field($ref, $title))->toBe('Edited selection');
    }
    $browser->click("label:has(input#check{$refs[2]})")->waitForAjax();
    $page->assertSeeIn('#SearchResultFound .SelectionCollectionLink .Selected', '1');
    expect(array_map('intval', get_collection_resources($selection)))
        ->toBe([$refs[2]]);
});

test('delete selected resources archives and logs the selected records and can then permanently delete them', function () use (&$metadata_fixtures): void {
    setTestConfiguration('$resource_deletion_state = 3;');
    emptyMetadataTestSelection($metadata_fixtures);
    $refs = [];
    for ($i = 0; $i < 3; $i++) {
        $refs[] = $metadata_fixtures->resource(1, 0);
    }
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    foreach ([0 => LOG_CODE_DELETED, 3 => LOG_CODE_DELETED_PERMANENTLY] as $state => $log_code) {
        $url = generateURL($this->browserUrl('/pages/search.php'), [
            'search' => '!list' . implode(':', $refs), 'display' => 'thumbs', 'archive' => $state,
        ]);
        $browser->openAndWaitFor($url, '#CentralSpace #ResourceShell' . $refs[0]);
        foreach (array_slice($refs, 0, 2) as $ref) {
            $browser->click("label:has(input#check{$ref})")->waitForAjax();
        }
        $page->script('window.confirm = () => true');
        $browser->select('#CentralSpace select:has(option[value=delete_all_in_collection])', 'delete_all_in_collection')
            ->waitForAjax();
        foreach (array_slice($refs, 0, 2) as $ref) {
            $data = get_resource_data($ref, false);
            if ($state === 0) {
                expect((int) $data['archive'])->toBe(3);
            } else {
                expect($data)->toBeFalse();
            }
            expect(ps_query('SELECT ref FROM resource_log WHERE resource = ? AND type = ?', ['i', $ref, 's', $log_code]))
                ->not->toBeEmpty();
        }
        expect((int) get_resource_data($refs[2], false)['archive'])->toBe(0);
    }
});

test('saving locked upload values requires each editable mandatory field while ignoring a protected one', function () use (&$metadata_fixtures): void {
    setTestConfiguration(<<<'CONFIG'
        $upload_then_edit = true;
        $upload_review_in_sheet = false;
        $enable_thumbnail_creation_on_upload = false;
        CONFIG);
    $id = generateRandomTestID(12);
    $fields = [];
    foreach (['First credit', 'Second credit', 'Protected credit'] as $name) {
        $field = $metadata_fixtures->field($name . ' ' . $id);
        expect(save_resource_type_field(
            $field,
            array_intersect_key(get_resource_type_field_columns(), ['required' => true]),
            ['required' => 1]
        ))->toBeTrue();
        $fields[] = $field;
    }
    [$first, $second, $protected] = $fields;
    $admin_group = get_usergroup((int) $GLOBALS['usergroup']);
    $group = $metadata_fixtures->group('Review upload ' . $id, $admin_group['permissions'] . ',F' . $protected);
    $username = 'reviewupload' . $id;
    $password = 'Review1!' . $id;
    $user = $metadata_fixtures->user($username, $group);
    expect(save_user($user, ['fullname' => 'Review uploader', 'password' => $password, 'approved' => 1]))->toBeTrue();
    $metadata_fixtures->onCleanup(static function () use ($user, $metadata_fixtures): void {
        foreach (ps_array('SELECT ref AS value FROM resource WHERE created_by = ? AND ref > 0', ['i', $user]) as $ref) {
            $metadata_fixtures->trackResource((int) $ref);
        }
    });
    $page = $this->loginAs($username, $password, visit($this->browserUrl('/login.php')));
    $browser = new EditPage($page);
    $browser->click('#header-container .actions .UploadButton')->waitForAjax()
        ->addFileToUppy(testFixture('Images/image_1.jpg'))
        ->addFileToUppy(testFixture('Images/simple_with_embedded_metadata.jpg'))
        ->uploadAndWaitFor("#mainform #field_{$first}", 120_000);
    $refs = get_collection_resources(-$user);
    expect($refs)->toHaveCount(2);
    $browser->fillTitle('Review ' . $id)->refineMetadataLockField($GLOBALS['view_title_field'])
        ->refineMetadataSaveAllWithLockedValues()->waitForAjax();
    foreach ([$first, $second] as $field) {
        $page->assertPresent("#mainform .Question.FieldSaveError:has(#field_{$field})");
    }
    $page->assertCount('.toastify-Error:has-text("This is a required field")', 2);
    $page->assertNotPresent("#mainform .FieldSaveError:has(#field_{$protected})");
    foreach ([$first, $second] as $field) {
        $browser->fill("#field_{$field}", 'Credit ' . $field)->refineMetadataLockField($field);
    }
    $browser->refineMetadataSaveAllWithLockedValues()->waitForAjax();
    $page->assertNotPresent('#mainform .FieldSaveError');
    foreach ($refs as $ref) {
        expect(get_data_by_field($ref, $first))->toBe('Credit ' . $first)
            ->and(get_data_by_field($ref, $second))->toBe('Credit ' . $second)
            ->and((string) get_data_by_field($ref, $protected))->toBe('');
    }
});

test('saving a pin placed on the map displays its coordinates on the resource view', function (bool $bulk) use (&$metadata_fixtures): void {
    setTestConfiguration(<<<'CONFIG'
        $disable_geocoding = false;
        $geo_tile_caching = false;
        $geo_leaflet_sources[0]['url'] = $baseurl . '/tests/Fixtures/Files/Images/image_1.jpg';
        $geo_leaflet_sources[0]['maxZoom'] = 12;
        $hide_geolocation_panel = false;
        $view_panels = false;
        $edit_autosave = false;
        $collapsible_sections = false;
        CONFIG);
    $first = $metadata_fixtures->resource(1, 0);
    $other = $metadata_fixtures->resource(1, 0);
    $view = $this->browserUrl("/pages/view.php?ref={$first}");
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    if ($bulk) {
        // Centre near the date line so the click lands in the adjacent copy of the world map.
        setTestConfiguration('$geolocation_default_bounds = "-19900000,0,2";');
        $url = generateURL($this->browserUrl('/pages/edit.php'), [
            'editsearchresults' => 'true', 'search' => "!list{$first}:{$other}",
        ]);
        $browser->openAndWaitFor($url, '#editmaplocation')->check('#editmaplocation');
        $map = '#editmaplocation_map';
        $input = '#location';
        $save = '#edit_save_button';
    } else {
        $link = "#GeolocationData a[href*='geo_edit.php?ref={$first}']";
        expect(put_resource_data($first, ['geo_lat' => 51.5, 'geo_long' => -0.12]))->toBeTrue();
        $browser->openAndWaitFor($view, $link)->assertSeeIn($link, $GLOBALS['lang']['location-edit'])
            ->click($link);
        $map = '#map_edit';
        $page->page()->locator($map . '.leaflet-container')->waitFor(['state' => 'visible', 'timeout' => 30_000]);
        $input = '#map-input';
        $save = '#map-form input[type=submit]';
    }
    $page->page()->locator($map)->click(['position' => ['x' => 180, 'y' => 110]]);
    $page->assertVisible($map . ' .leaflet-marker-icon');
    $coordinates = $page->script('document.querySelector(' . encode_js_value($input) . ').value');
    expect($coordinates)->toMatch('/^-?\d+(?:\.\d+)?, -?\d+(?:\.\d+)?$/');
    [$lat, $lng] = array_map('floatval', explode(',', $coordinates));
    expect(abs($lng))->toBeLessThanOrEqual(180);
    $page->script('window.confirm = () => true');
    $browser->startAjaxTracking()->click($save)->waitForAjax(30_000);
    foreach ($bulk ? [$first, $other] : [$first] as $ref) {
        $resource = get_resource_data($ref, false);
        expect((float) $resource['geo_lat'])->toEqualWithDelta($lat, 0.000001)
            ->and((float) $resource['geo_long'])->toEqualWithDelta($lng, 0.000001);
    }
    $browser->openAndWaitFor($view, '#resource_coordinate')->assertSeeIn('#resource_coordinate', $coordinates);
    $browser->assertVisible('#map_id .leaflet-marker-icon');

    if ($bulk) {
        $manual = '51.752, -1.258';
        $browser->openAndWaitFor($url, '#editlocation')->check('#editlocation')->fill('#location', $manual)
            ->check('#editmapzoom')->select('#mapzoom', '12');
        $page->script('window.confirm = () => true');
        $browser->click($save)->waitForAjax();
        foreach ([$first, $other] as $ref) {
            $stored = get_resource_data($ref, false);
            expect((float) $stored['geo_lat'])->toEqualWithDelta(51.752, 0.000001)
                ->and((float) $stored['geo_long'])->toEqualWithDelta(-1.258, 0.000001)
                ->and((int) $stored['mapzoom'])->toBe(12);
        }
        $browser->openAndWaitFor($view, '#resource_coordinate')->assertSeeIn('#resource_coordinate', $manual);
        $page->assertScript('window.map_obj?.getZoom()', 12)
            ->assertScript("document.querySelector('#map_id .leaflet-marker-icon')?.title", $manual . ' (WGS84)');
    }
})->with(['bulk edit Map checkbox' => true, 'resource Location Data panel' => false]);
