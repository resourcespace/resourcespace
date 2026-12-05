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
    $frame_body->press('Tab');
    $browser->waitForAjax();
    expect(get_data_by_field($resource, $field))->toContain('Formatted regression copy');
    $browser->openAndWaitFor($this->browserUrl("/pages/edit.php?ref={$resource}"), "#{$editor}_ifr");
    expect($page->page()->locator("#{$editor}_ifr >> internal:control=enter-frame >> body")->textContent())
        ->toContain('Formatted regression copy');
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
    $browser->openAndWaitFor($this->browserUrl("/pages/admin/admin_manage_field_options.php?field={$field}"), $option)
        ->assertValue($option, $value);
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
});

test('changing the governing search option shows and hides the conditional metadata field', function (bool $simple) use (&$metadata_fixtures): void {
    $parent = $metadata_fixtures->field('Visibility choice', 0, FIELD_TYPE_DROP_DOWN_LIST, 'visibilitychoice', true);
    $child = $metadata_fixtures->field('Conditional result', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, '', true);
    $show = set_node(null, $parent, 'Visible', null, 10);
    $hide = set_node(null, $parent, 'Hidden', null, 20);
    foreach ([$parent, $child] as $field) {
        $properties = ['simple_search' => 1, 'advanced_search' => 1];
        if ($field === $child) {
            $properties['display_condition'] = 'visibilitychoice=Visible';
        } else {
            $properties['display_as_dropdown'] = 1;
        }
        expect(save_resource_type_field(
            $field,
            array_intersect_key(get_resource_type_field_columns(), $properties),
            $properties
        ))->toBeTrue();
    }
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
})->with(['bulk edit Map checkbox' => true, 'resource Location Data panel' => false]);
