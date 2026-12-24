<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\Browser\EditPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        '_SERVER', // TCPDF sets DOCUMENT_ROOT to '/' under CLI, making later TUS paths look web-accessible.
        'valid_upload_paths', 'offline_job_queue', 'upload_then_process', 'enable_thumbnail_creation_on_upload',
        '_GET', '_POST', '_REQUEST', '_FILES', 'image_alternatives', 'get_required_fields', 'pdf_pages',
    ]);
    $_GET = $_POST = $_REQUEST = $_FILES = [];
    $GLOBALS['image_alternatives'] = [];
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $GLOBALS['valid_upload_paths'][] = RESOURCESPACE_BASE_PATH . '/tests/Fixtures/Files';
    $GLOBALS['offline_job_queue'] = false;
    $GLOBALS['upload_then_process'] = false;
    $GLOBALS['enable_thumbnail_creation_on_upload'] = true;
    setTestConfiguration(<<<'PHP'
        $edit_autosave = false;
        $offline_job_queue = false;
        $upload_then_process = false;
        $resource_deletion_state = 3;
        $resource_view_use_pre = true;
        PHP);
});
afterEach(function () use (&$fixtures): void {
    setTestConfiguration('');
    $fixtures?->cleanUp();
});

test('an edit to an existing resource is still present after reopening it', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $resource = $fixtures->resource(1, 0);
    $title = 'Edited ' . generateRandomTestID(12);
    $url = generateURL($this->browserUrl('/pages/edit.php'), ['ref' => $resource]);
    $title_field = (int) $GLOBALS['view_title_field'];
    $selector = "[name=field_{$title_field}]";
    $page = $this->loginAsAdmin();
    (new BrowserPage($page))->openAndWaitFor($url, $selector);

    $edit = new EditPage($page);
    $edit->fillTitle($title)->refineMetadataSaveAndNext()->waitForAjax();
    expect(get_data_by_field($resource, $title_field, true))->toBe($title);

    (new BrowserPage($page))->openAndWaitFor($url, $selector);
    $page->assertValue($selector, $title);
});

test('tabbing out of single and multiline metadata saves both changes and displays them on View', function () use (
    &$fixtures,
): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$edit_autosave = true; $edit_contributed_by = true;');
    $resource = $fixtures->resource(1, 0);
    $field = $fixtures->field('Edit notes', 1, FIELD_TYPE_TEXT_BOX_MULTI_LINE);
    $number = $fixtures->field('Catalogue number', 1);
    $username = 'contributor' . generateRandomTestID(10);
    $contributor = $fixtures->user($username);
    expect(save_user($contributor, ['fullname' => 'Catalogue contributor', 'approved' => 1]))->toBeTrue();
    $title_field = (int) $GLOBALS['view_title_field'];
    $title = 'Auto-saved ' . generateRandomTestID(10);
    $notes = "Catalogue first line\nCatalogue second line";
    $inputs = [$title_field => ['input', $title], $field => ['textarea', $notes]];
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $manage = $this->browserUrl('/pages/admin/admin_resource_type_field_edit.php?ref=' . $number);
    $browser->openAndWaitFor($manage, '#field_constraint')->select('#field_constraint', '1')->waitForAjax();
    expect((int) get_resource_type_field($number)['field_constraint'])->toBe(1);
    $edit = generateURL($this->browserUrl('/pages/edit.php'), ['ref' => $resource]);
    $browser->openAndWaitFor($edit, "input[name=field_{$title_field}]");

    foreach ($inputs as $ref => [$tag, $value]) {
        $control = $page->page()->locator("{$tag}[name=field_{$ref}]");
        $control->fill($value);
        $control->press('Tab');
        $page->assertScript("document.getElementById('AutoSaveStatus{$ref}')?.textContent", $GLOBALS['lang']['saved']);
        $stored = get_data_by_field($resource, $ref, true);
        expect(str_replace("\r\n", "\n", $stored))->toBe($value);
    }

    $numeric = $page->page()->locator("input[type=number][name=field_{$number}]");
    $numeric->press('q');
    $page->assertValue("input[name=field_{$number}]", '');
    $numeric->press('1');
    $numeric->press('q');
    $numeric->press('2');
    $numeric->press('Tab');
    $page->assertScript("document.getElementById('AutoSaveStatus{$number}').textContent", $GLOBALS['lang']['saved']);
    expect(get_data_by_field($resource, $number))->toBe('12');

    $page->fill('#created_byautocomplete', $username);
    $browser->click(".userselect .ui-menu-item:has-text('Catalogue contributor')")->waitForAjax();
    $page->assertValue('#created_byusers', $username);
    expect((int) get_resource_data($resource, false)['created_by'])->toBe($contributor);
    $view = generateURL($this->browserUrl('/pages/view.php'), ['ref' => $resource]);
    $browser->openAndWaitFor($view, '#CentralSpace .RecordHeader');
    $page->assertSee($title)->assertSee('Catalogue first line')->assertSee('Catalogue second line');
    $log = get_resource_log($resource, 50, ['r.type' => LOG_CODE_EDITED]);
    expect(array_column($log['data'], 'diff'))->toContain('+ ' . $title);
    $notes_log = array_values(array_filter($log['data'], static fn (array $row): bool => $row['title'] === 'Edit notes'));
    expect($notes_log)->toHaveCount(1);
    expect($notes_log[0]['diff'])->toContain('Catalogue first line', 'Catalogue second line');
});

test('autosaves date parts and rejects an impossible date before switching to the native date input', function () use (
    &$fixtures,
): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration(<<<'CONFIG'
        $edit_autosave = true;
        $use_native_input_for_date_field = false;
        CONFIG);
    $resource = $fixtures->resource(1, 0);
    $date = $fixtures->field('Catalogue date', 1, FIELD_TYPE_DATE);
    $date_time = $fixtures->field('Catalogue time', 1, FIELD_TYPE_DATE_AND_OPTIONAL_TIME);
    $url = generateURL($this->browserUrl('/pages/edit.php'), ['ref' => $resource]);
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor($url, "#field_{$date}-y");

    $save_parts = static function (int $field, array $parts) use ($page, $browser, $resource): void {
        foreach ($parts as $part => [$value, $stored]) {
            $input = $page->page()->locator("#field_{$field}-{$part}");
            if ($part === 'y') {
                $input->fill($value);
                $input->press('Tab');
            } else {
                $input->selectOption($value);
            }
            $browser->waitForAjax();
            expect(get_data_by_field($resource, $field))->toBe($stored);
        }
    };
    $save_parts($date, [
        'y' => ['2024', '2024-00-00'], 'm' => ['06', '2024-06-00'], 'd' => ['15', '2024-06-15'],
    ]);
    $save_parts($date_time, [
        'y' => ['2024', '2024-00-00'], 'm' => ['02', '2024-02-00'], 'd' => ['29', '2024-02-29'],
        'h' => ['14', '2024-02-29 14:00'], 'i' => ['05', '2024-02-29 14:05'],
    ]);

    foreach (
        [
        [$date, '31', '15', '2024-06-15'],
        [$date_time, '30', '29', '2024-02-29 14:05'],
        ] as [$field, $impossible, $previous_day, $stored]
    ) {
        $day = "#field_{$field}-d";
        $page->page()->locator($day)->selectOption($impossible);
        $alert = '.ui-dialog:visible';
        $page->assertSeeIn($alert, $GLOBALS['lang']['invalid_date_generic'])
            ->assertMissing($alert . ' .ui-dialog-titlebar-close');
        $page->click($alert . ' .ui-dialog-buttonpane button');
        $page->assertSelected($day, $previous_day);
        expect(get_data_by_field($resource, $field))->toBe($stored);
    }

    setTestConfiguration('$use_native_input_for_date_field = true;');
    $native = "input#field_{$date}[type=date]";
    $browser->openAndWaitFor($url, $native);
    $page->assertValue($native, '2024-06-15')->assertValue("#field_{$date_time}-d", '29');
    $page->page()->locator($native)->fill('2024-06-17');
    $browser->waitForAjax();
    expect(get_data_by_field($resource, $date))->toBe('2024-06-17');
});

test('bulk editing changes the selected resources and leaves a control resource intact', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $user = (int) $GLOBALS['userref'];
    $collection = $fixtures->collection($user, 'Bulk edit ' . generateRandomTestID(12));
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    $control = $fixtures->resource(1, 0);
    $title_field = (int) $GLOBALS['view_title_field'];
    $medium = $fixtures->field('Batch media ' . generateRandomTestID(12), 0, FIELD_TYPE_CHECK_BOX_LIST);
    $nodes = [];
    for ($index = 1; $index <= 6; $index++) {
        $nodes[] = set_node(null, $medium, 'Medium ' . $index, null, $index);
    }
    add_resource_nodes($first, $nodes);
    add_resource_nodes($second, [$nodes[0]]);
    $title = 'Bulk title ' . generateRandomTestID(12);
    $control_title = get_data_by_field($control, $title_field, true);
    expect(add_resource_to_collection($first, $collection))->toBeTrue()
        ->and(add_resource_to_collection($second, $collection))->toBeTrue();

    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $search_url = $this->browserUrl('/pages/search.php');
    $open_bulk_edit = static function (array $parameters, string $action) use ($browser, $page, $search_url, $first): void {
        $browser->openAndWaitFor(generateURL($search_url, $parameters), "#CentralSpace #ResourceShell{$first}")
            ->waitForAjax();
        $page->page()->locator("#CentralSpace select:has(option[value={$action}])")->selectOption($action);
        $page->page()->locator('#editmultipleresources')->waitFor(['state' => 'visible', 'timeout' => 15_000]);
    };
    $open_bulk_edit(['search' => "!list{$first}:{$second}"], 'editsearchresults');
    $page->assertSeeIn('#mainform .BasicsBoxLeft', str_replace('%number', '2', $GLOBALS['lang']['resources_selected-2']));
    $open_bulk_edit(['collection' => $collection, 'search' => '!collection' . $collection], 'edit_all_in_collection');

    $medium_checkbox = "input[name=editthis_field_{$medium}]";
    $existing = "#mainform [data-rtfid='$medium'][id^=displayexisting_]";
    $page->assertNotPresent("#mainform [data-rtfid='$title_field'][id^=displayexisting_]");
    $page->check($medium_checkbox);
    $more = $existing . ' input[id^=displayexisting_options_more_]';
    $page->page()->locator($more)->waitFor(['state' => 'visible']);
    $visible_values = $existing . ' .currenteditmulti:visible';
    expect($page->page()->locator($visible_values)->count())->toBe(5);
    $page->assertSeeIn($existing, 'Medium 1 (2)');
    $page->page()->locator($more)->click();
    expect($page->page()->locator($visible_values)->count())->toBe(6);
    $page->assertMissing($more);
    $mode = "select[name=modeselect_{$medium}]";
    $logs = static fn (int $resource): array => array_column(
        get_resource_log($resource, -1, ['r.type' => LOG_CODE_EDITED, 'r.resource_type_field' => $medium])['data'],
        'diff'
    );
    $first_log = $logs($first);
    $second_log = $logs($second);
    $page->select($mode, 'AP')->click("label[for=nodes_{$nodes[1]}]");
    $page->check("[name=editthis_field_{$title_field}]")->script('window.confirm = () => true');
    (new EditPage($page))->fillTitle($title)->refineMetadataSaveAndNext()->waitForAjax();

    expect(get_data_by_field($first, $title_field, true))->toBe($title)
        ->and(get_data_by_field($second, $title_field, true))->toBe($title)
        ->and(get_data_by_field($control, $title_field, true))->toBe($control_title)
        ->and(get_resource_nodes($second, $medium))->toEqualCanonicalizing([$nodes[0], $nodes[1]])
        ->and($logs($first))->toBe($first_log)
        ->and($logs($second))->toBe(array_merge(['+ Medium 2'], $second_log));

    $open_bulk_edit(['collection' => $collection, 'search' => '!collection' . $collection], 'edit_all_in_collection');
    $page->check($medium_checkbox)->select($mode, 'RM')->click("label[for=nodes_{$nodes[2]}]");
    $page->script('window.alert = () => {}; window.confirm = () => true;');
    $page->check('#editresourcetype')->select('#resourcetype', '2');
    (new EditPage($page))->refineMetadataSaveAndNext()->waitForAjax();
    expect(get_resource_nodes($first, $medium))->toEqualCanonicalizing(array_values(array_diff($nodes, [$nodes[2]])))
        ->and(get_resource_nodes($second, $medium))->toEqualCanonicalizing([$nodes[0], $nodes[1]])
        ->and($logs($first))->toBe(array_merge(['- Medium 3'], $first_log))
        ->and($logs($second))->toBe(array_merge(['+ Medium 2'], $second_log))
        ->and((int) get_resource_data($first, false)['resource_type'])->toBe(2)
        ->and((int) get_resource_data($second, false)['resource_type'])->toBe(2)
        ->and((int) get_resource_data($control, false)['resource_type'])->toBe(1);
});

test('publishing checks missing metadata on the collection and individual edit forms', function () use (&$fixtures): void {
    $field_name = 'Publication clearance';
    $field = $fixtures->field($field_name, 1);
    $columns = array_intersect_key(get_resource_type_field_columns(), ['required' => true]);
    expect(save_resource_type_field($field, $columns, ['required' => 1]))->toBeTrue();
    unset($GLOBALS['get_required_fields'][1]);
    $missing = $fixtures->resource(1, -2);
    $complete = $fixtures->resource(1, -2);
    $discard = $fixtures->resource(1, -2);
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Awaiting publication ' . generateRandomTestID(8));
    $errors = [];
    foreach (get_required_fields(1) as $required) {
        $required_ref = (int) $required['ref'];
        expect(update_field($complete, $required_ref, 'Recorded', $errors))->toBeTrue();
        if ($required_ref !== $field) {
            expect(update_field($missing, $required_ref, 'Recorded', $errors))->toBeTrue();
        }
    }
    expect(add_resource_to_collection($missing, $collection))->toBeTrue()
        ->and(add_resource_to_collection($complete, $collection))->toBeTrue();

    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $url = generateURL($this->browserUrl('/pages/search.php'), [
        'collection' => $collection, 'search' => '!collection' . $collection, 'archive' => -2, 'display' => 'thumbs',
    ]);
    $menu = '#CentralSpace select:has(option[value=edit_all_in_collection])';
    $browser->openAndWaitFor($url, "#ResourceShell{$missing}")->select($menu, 'edit_all_in_collection');
    $browser->check('#editthis_status')->select('#status', '0');
    $page->script('window.confirm = () => true');
    $browser->click('#edit_save_button');
    $toast = '.toastify-Error';
    $page->assertSeeIn($toast, $GLOBALS['lang']['error-edit_status_change_missing_required_fields'])
        ->assertSeeIn($toast, (string) $missing);
    expect((int) get_resource_data($missing, false)['archive'])->toBe(-2)
        ->and((int) get_resource_data($complete, false)['archive'])->toBe(0);

    setTestConfiguration('$edit_autosave = true;');
    $browser->openAndWaitFor($this->browserUrl("/pages/edit.php?ref={$missing}"), '#status')->select('#status', '0');
    $message = str_replace(
        ['%%STATUS%%', '%%FIELDS%%'],
        [$GLOBALS['lang']['status0'], $field_name],
        $GLOBALS['lang']['requiredfields-status-required_fields']
    );
    $page->assertSeeIn('#modal_dialog', $message)->assertSelected('#status', '-2');
    expect((int) get_resource_data($missing, false)['archive'])->toBe(-2);
    $page->click('.ui-dialog:visible .ui-dialog-buttonpane button');
    $input = $page->page()->locator("input[name=field_{$field}]");
    $input->fill('Approved');
    $input->press('Tab');
    $page->assertScript("document.getElementById('AutoSaveStatus{$field}').textContent", $GLOBALS['lang']['saved']);
    $page->select('#status', '0')->assertScript("document.getElementById('status_checksum').value", '0');
    expect((int) get_resource_data($missing, false)['archive'])->toBe(0);

    $browser->openAndWaitFor($this->browserUrl("/pages/edit.php?ref={$discard}"), '#status')->select('#status', '3');
    $page->assertScript("document.getElementById('status_checksum').value", '3');
    expect((int) get_resource_data($discard, false)['archive'])->toBe(3)
        ->and(get_resource_nodes($discard, $field))->toBe([]);
});

test('shows expiry and metadata warnings before revealing the download tools', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$show_expiry_warning = true;');
    $expiry = $fixtures->field('Review expiry', 2, FIELD_TYPE_EXPIRY_DATE);
    $warning = $fixtures->field('Review warning', 2, FIELD_TYPE_WARNING_MESSAGE);
    $warning_text = 'Confirm the catalogue clearance before reuse';
    $resources = [];
    $errors = [];
    foreach ([$expiry => '2000-01-01', $warning => $warning_text] as $field => $value) {
        $ref = $fixtures->resource(2, 0, file_extension: 'txt');
        expect(file_put_contents(get_resource_path($ref, true, '', true, 'txt'), 'Catalogue note'))->toBe(14);
        expect(update_field($ref, $field, $value, $errors))->toBeTrue();
        $resources[$field] = $ref;
    }

    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    foreach ([$expiry => ['#WarningOK', $GLOBALS['lang']['warningexpiredtext']],
        $warning => ['#WarningOK_' . $warning, $warning_text]] as $field => [$control, $text]) {
        $view = generateURL($this->browserUrl('/pages/view.php'), ['ref' => $resources[$field]]);
        $browser->openAndWaitFor($view, $control . ' a');
        $page->assertSeeIn('.RecordStory', $text)->assertMissing('#RecordDownloadTabContainer');
        $page->page()->locator($control . ' a')->click(['noWaitAfter' => true]);
        $page->assertMissing($control)->assertVisible('#RecordDownloadTabContainer');
        $page->assertVisible('#ResourceDownloadOptions #downloadlink');
    }
});

test('offers Upload file until an original is saved', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $resource = $fixtures->resource(1, 0);
    $file = testFixture('Images/image_1.jpg');
    $button = '#viewoverlay #view_replace_link';
    $panel = '#resource-image-panel-replace';
    $picker = $panel . ' input.uppy-Dashboard-input[type=file]';
    $tooltip = '.resource-view-tooltip[role="tooltip"]';
    $browser = new BrowserPage($this->loginAsAdmin());
    $browser->openAndWaitFor($this->browserUrl("/pages/view.php?ref=$resource"), $button)
        ->assertAttribute($button, 'aria-label', 'Upload file')
        ->assertVisible($button . ' i.icon-upload')
        ->hover($button)->assertSeeIn($tooltip, 'Upload file')
        ->click($button)->waitForAjax()
        ->assertAttribute($panel, 'aria-label', 'Upload file')
        ->assertSeeIn($panel . ' h2', 'Upload file');

    // A lock taken after the panel opened prevents the first file from being saved.
    $locker = $fixtures->user(generateRandomTestID(16));
    expect(update_resource_lock($resource, true, $locker))->toBeTrue();
    $fixtures->onCleanup(static fn () => update_resource_lock($resource, false));
    $browser->addFileToUppy($file, $picker)->uploadAndWaitFor('#modal_dialog')
        ->assertSeeIn('#modal_dialog', get_resource_lock_message($locker))
        ->click('.ui-dialog:visible .ui-dialog-buttonpane button')
        ->assertAttribute($button, 'aria-label', 'Upload file')
        ->assertVisible($button . ' i.icon-upload')
        ->assertSeeIn($panel . ' h2', 'Upload file')
        ->click($panel . ' [data-resource-image-panel-close]')->assertMissing($panel);
    expect(get_resource_data($resource, false)['file_extension'])->toBeEmpty();

    expect(update_resource_lock($resource, false))->toBeTrue();
    $browser->click($button)->waitForAjax()->assertVisible($panel . ' .uppy-Dashboard');
    $browser->addFileToUppy($file, $picker)
        ->uploadAndWaitFor('#viewoverlay [data-refresh-upload-preview] #view_replace_link')
        ->assertAttribute($button, 'aria-label', 'Replace file')
        ->assertVisible($button . ' i.icon-replace')
        ->hover($button)->assertSeeIn($tooltip, 'Replace file')
        ->click($button)->waitForAjax()
        ->assertAttribute($panel, 'aria-label', 'Replace file')
        ->assertSeeIn($panel . ' h2', 'Replace file');
    expect(hash_file('sha256', get_resource_path($resource, true, '', false, 'jpg')))->toBe(hash_file('sha256', $file));
});

test('replacing an original regenerates its preview', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $resource = $fixtures->resource(1, 0);
    expect(upload_file($resource, no_exif: true, file_path: testFixture('Images/image_1.jpg'), deletesource: false))
        ->toBeTrue();
    $original = get_resource_path($resource, true, '', false, 'jpg');
    $preview = get_resource_path($resource, true, 'pre', false, 'jpg');
    expect($preview)->toBeFile();
    $previous_preview = hash_file('sha256', $preview);
    $replacement = testFixture('Images/simple_with_embedded_metadata.jpg');

    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $url = generateURL($this->browserUrl('/pages/view.php'), ['ref' => $resource]);
    $browser->openAndWaitFor($url, '#view_replace_link')
        ->assertAttribute('#view_replace_link', 'aria-label', 'Replace file')
        ->click('#view_replace_link')->waitForAjax()->assertVisible('.resource-image-replace .uppy-Dashboard');
    $browser->addFileToUppy($replacement, '.resource-image-replace input.uppy-Dashboard-input[type=file]')
        ->uploadAndWaitFor('#viewoverlay [data-refresh-upload-preview] #view_replace_link')
        ->assertMissing('.resource-image-replace .uppy-Dashboard')
        ->assertAttributeContains('[data-resource-view-url]', 'data-resource-view-url', "pages/view.php?ref=$resource");

    clearstatcache();
    expect(hash_file('sha256', $original))->toBe(hash_file('sha256', $replacement))
        ->and($preview)->toBeFile()
        ->and(hash_file('sha256', $preview))->not->toBe($previous_preview);
});

test('a deleted resource can be restored through its workflow status', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$advanced_search_archive_select = true; $resource_view_modal = false; $default_display = "thumbs";');
    $resource = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    expect(upload_file($resource, no_exif: true, file_path: testFixture('Images/image_1.jpg'), deletesource: false))
        ->toBeTrue();
    $search_term = 'workflow' . generateRandomTestID(10);
    foreach ([$resource, $other] as $ref) {
        update_field($ref, $GLOBALS['view_title_field'], $search_term);
    }
    $original = get_resource_path($resource, true, '', false, 'jpg');
    expect($original)->toBeFile();
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $view = generateURL($this->browserUrl('/pages/view.php'), ['ref' => $resource]);
    $delete = 'a[onclick*="delete_resource"]';
    (new BrowserPage($page))->openAndWaitFor($view, $delete);
    $page->script('window.confirm = () => true');
    (new BrowserPage($page))->click($delete)->waitForAjax();
    expect((int) get_resource_data($resource, false)['archive'])->toBe(3);

    $browser->openAndWaitFor($this->browserUrl('/pages/search_advanced.php'), '#allfields');
    $page->fill('#allfields', $search_term);
    $states = $page->script("Array.from(document.querySelectorAll('#question_archive input:checked'), el => el.value)");
    foreach ($states as $state) {
        $page->uncheck(sprintf('#question_archive input[value="%d"]', (int) $state));
    }
    $page->check('#question_archive input[value="3"]');
    $browser->click('#advancedform > .QuestionSubmit:last-of-type input[name=dosearch]')->waitForAjax();
    $page->assertVisible("#CentralSpace #ResourceShell{$resource}")->assertNotPresent("#CentralSpace #ResourceShell{$other}");

    $edit = generateURL($this->browserUrl('/pages/edit.php'), ['ref' => $resource, 'archive' => 3]);
    (new BrowserPage($page))->openAndWaitFor($edit, '#status');
    $page->select('#status', '0');
    (new EditPage($page))->fillTitle('Restored ' . generateRandomTestID(16))
        ->refineMetadataSaveAndNext()
        ->waitForAjax();
    expect((int) get_resource_data($resource, false)['archive'])->toBe(0);

    (new BrowserPage($page))->openAndWaitFor($view, '#ResourceDownloadOptions');
    $page->assertPathIs('/pages/view.php');
    $page->script('window.confirm = () => true');
    $browser->click($delete)->waitForAjax();
    $browser->openAndWaitFor($view, $delete);
    $page->assertSeeIn($delete, $GLOBALS['lang']['action-delete_permanently']);
    $page->script('window.confirm = () => false');
    $browser->click($delete)->waitForAjax();
    expect((int) get_resource_data($resource, false)['archive'])->toBe(3)->and($original)->toBeFile();
    $page->script('window.confirm = () => true');
    $browser->click($delete)->waitForAjax();
    clearstatcache(true, $original);
    expect(get_resource_data($resource, false))->toBeFalse()->and(is_file($original))->toBeFalse()
        ->and((int) get_resource_data($other, false)['archive'])->toBe(0);
});

test('conditional metadata controls follow checkbox changes on the resource edit page', function () use (
    &$fixtures,
): void {
    setTestConfiguration('$edit_autosave = false; $category_tree_open = true;');
    $ref = $fixtures->resource(1, 0);
    $parent = $fixtures->field('Season', 0, FIELD_TYPE_CHECK_BOX_LIST, 'testseason');
    $qualifier = $fixtures->field('Audience', 1, FIELD_TYPE_CHECK_BOX_LIST, 'testaudience');
    $winter = set_node(null, $parent, 'Winter', null, 10);
    $summer = set_node(null, $parent, 'Summer', null, 20);
    $staff = set_node(null, $qualifier, 'Staff', null, 10);
    $conditions = [
        'testseason=Winter',
        'testseason=Winter|Summer',
        'testseason=Winter;testaudience=Staff',
    ];
    $selectors = [];
    foreach ($conditions as $index => $condition) {
        $field = $fixtures->field("Conditional option {$index}", 1, FIELD_TYPE_CHECK_BOX_LIST);
        $node = set_node(null, $field, 'Available', null, 10);
        $columns = array_intersect_key(get_resource_type_field_columns(), ['display_condition' => true]);
        expect(save_resource_type_field($field, $columns, ['display_condition' => $condition]))->toBeTrue();
        $selectors[] = '#nodes_' . $node;
    }

    $cases = [];
    foreach (
        [
        FIELD_TYPE_DROP_DOWN_LIST => 0, FIELD_TYPE_RADIO_BUTTONS => 1,
        FIELD_TYPE_DYNAMIC_KEYWORDS_LIST => 0, FIELD_TYPE_CATEGORY_TREE => 1,
        ] as $type => $resource_type
    ) {
        $shortname = 'condition' . $type;
        $dependency = $fixtures->field('Condition source ' . $type, $resource_type, $type, $shortname);
        $shown = set_node(null, $dependency, 'Displayed', null, 10);
        $other = set_node(null, $dependency, 'Other', null, 20);
        $subject = $fixtures->field('Conditional notes ' . $type, $resource_type);
        $condition = $shortname . '=Displayed|Alternate;testseason=Winter|Summer';
        expect(save_resource_type_field($subject, $columns, ['display_condition' => $condition]))->toBeTrue();
        $cases[$type] = [
            'dependency' => $dependency, 'shown' => $shown, 'other' => $other, 'subject' => $subject, 'scope' => $resource_type,
        ];
    }
    $page = $this->loginAsAdmin();
    (new BrowserPage($page))->openAndWaitFor($this->browserUrl('/pages/edit.php?ref=' . $ref), "#nodes_{$winter}");
    $check = static function (array $visible) use ($page, $selectors): void {
        foreach ($selectors as $index => $selector) {
            $option = $page->page()->locator($selector);
            expect($option->count())->toBe(1);
            $option->waitFor(['state' => $visible[$index] ? 'visible' : 'hidden']);
        }
    };
    $check([false, false, false]);
    $page->check("#nodes_{$summer}");
    $check([false, true, false]);
    $page->check("#nodes_{$winter}");
    $check([true, true, false]);
    $page->check("#nodes_{$staff}");
    $check([true, true, true]);
    $page->uncheck("#nodes_{$winter}");
    $check([false, true, false]);
    $page->uncheck("#nodes_{$summer}");
    $check([false, false, false]);

    $set_dependency = static function (int $type, array $case, bool $matches) use ($page): void {
        $field = $case['dependency'];
        $node = $matches ? $case['shown'] : $case['other'];
        switch ($type) {
            case FIELD_TYPE_DROP_DOWN_LIST:
                $page->select("select[name='nodes[{$field}]']", (string) $node);
                break;
            case FIELD_TYPE_RADIO_BUTTONS:
                $page->check("input[name='nodes[{$field}]'][value='{$node}']");
                break;
            case FIELD_TYPE_DYNAMIC_KEYWORDS_LIST:
                if ($matches) {
                    $page->fill("#field_{$field}_selector", 'Displayed');
                    $page->page()->locator(".ui-menu-item:visible:has-text('Displayed')")->click();
                } else {
                    $page->click("#nodeselected{$case['shown']} a.RemoveKeyword");
                }
                break;
            case FIELD_TYPE_CATEGORY_TREE:
                $page->click("#tree_{$field} a[id='{$case['shown']}_anchor']");
                break;
        }
    };
    foreach ($cases as $type => $case) {
        $candidate = "input[name=field_{$case['subject']}]";
        $page->assertMissing($candidate);
        $set_dependency($type, $case, true);
        $page->assertMissing($candidate);
        $page->check("#nodes_{$summer}")->assertVisible($candidate);
        $set_dependency($type, $case, false);
        $page->assertMissing($candidate)->uncheck("#nodes_{$summer}");
    }

    $document = $fixtures->resource(2, 0);
    $global_cases = array_filter($cases, static fn (array $case): bool => $case['scope'] === 0);
    add_resource_nodes($document, [$winter, ...array_column($global_cases, 'shown')]);
    (new BrowserPage($page))->openAndWaitFor($this->browserUrl('/pages/edit.php?ref=' . $document), "#nodes_{$winter}");
    foreach ($cases as $case) {
        $input = "input[name=field_{$case['subject']}]";
        if ($case['scope'] === 0) {
            $page->assertVisible($input);
        } else {
            $page->assertNotPresent($input);
        }
    }

    $suffix = generateRandomTestID(12);
    $denied = array_map(static fn (array $case): string => 'f-' . $case['dependency'] . ',F' . $case['dependency'], $cases);
    $group = $fixtures->group('Conditional reader ' . $suffix, "s,g,e0,f*,f-{$parent},F{$parent}," . implode(',', $denied));
    $name = 'conditional' . $suffix;
    $user = $fixtures->user($name, $group);
    $password = 'Editor!' . $suffix;
    $account = ['fullname' => 'Conditional editor', 'password' => $password, 'approved' => 1];
    expect(save_user($user, $account))->toBeTrue();
    expect(add_resource_nodes($ref, [$winter, ...array_column($cases, 'shown')]))->toBeTrue();
    $reader = $this->loginAs($name, $password);
    $view = new BrowserPage($reader);
    $edit = $this->browserUrl('/pages/edit.php?ref=' . $ref);
    $view->openAndWaitFor($edit, $selectors[0]);
    $reader->assertVisible($selectors[1])->assertNotPresent("#nodes_{$winter}");
    foreach ($cases as $case) {
        $reader->assertVisible("input[name=field_{$case['subject']}]")
            ->assertNotPresent("input[name=field_{$case['dependency']}_displayed]");
    }
    delete_resource_nodes($ref, [$winter]);
    $view->openAndWaitFor($edit, "#nodes_{$staff}");
    $reader->assertNotPresent("#nodes_{$winter}");
    $reader->page()->locator($selectors[0])->waitFor(['state' => 'hidden']);
    $reader->page()->locator($selectors[1])->waitFor(['state' => 'hidden']);
    foreach ($cases as $case) {
        $reader->assertMissing("input[name=field_{$case['subject']}]");
    }
});

test('opens and clears a category tree and honours parent and child selection settings', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration(<<<'CONFIG'
        $edit_autosave = true;
        $category_tree_open = false;
        $category_tree_add_parents = true;
        $category_tree_remove_children = false;
        CONFIG);
    $resource = $fixtures->resource(1, 0);
    $field = $fixtures->field('Catalogue categories ' . generateRandomTestID(8), 1, FIELD_TYPE_CATEGORY_TREE);
    $parent = set_node(null, $field, 'Transport', null, 1);
    $child = set_node(null, $field, 'Bicycle', $parent, 1);
    $train = set_node(null, $field, 'Train', $parent, 2);
    $checkbox = $fixtures->field('Catalogue formats', 1, FIELD_TYPE_CHECK_BOX_LIST);
    $paper = set_node(null, $checkbox, 'Paper', null, 1);
    $digital = set_node(null, $checkbox, 'Digital', null, 2);
    add_resource_nodes($resource, [$paper]);
    $page = $this->loginAsAdmin();
    $await_selection = static function (int $field_ref, int $type, array $nodes) use ($page): void {
        $checksum = get_resource_field_checksum(['type' => $type], $nodes);
        $page->assertScript("document.getElementById('field_{$field_ref}_checksum').value", $checksum);
    };
    $browser = new BrowserPage($page);
    $box = ".Question:has(#tree_{$field})";
    $tree = "#tree_" . $field;
    $toggle = $box . ' a[onclick*="style.display"]';
    $browser->openAndWaitFor($this->browserUrl('/pages/edit.php?ref=' . $resource), $toggle);
    $page->page()->locator($tree)->waitFor(['state' => 'hidden']);
    $page->click($toggle)->assertVisible($tree);
    $page->click($tree . ' li[id="' . $parent . '"] > i.jstree-ocl');
    $page->click($tree . ' a[id="' . $child . '_anchor"]');
    $page->assertPresent("#nodes_" . $parent)->assertPresent("#nodes_" . $child);
    $await_selection($field, FIELD_TYPE_CATEGORY_TREE, [$parent, $child]);
    $page->click($tree . ' a[id="' . $parent . '_anchor"]');
    $page->assertNotPresent("#nodes_" . $parent)->assertPresent("#nodes_" . $child);
    $await_selection($field, FIELD_TYPE_CATEGORY_TREE, [$child]);
    $page->click($toggle);
    $page->page()->locator($tree)->waitFor(['state' => 'hidden']);
    $page->click($toggle)->assertVisible($tree);
    $page->script('window.confirm = () => true');
    $page->click($box . ' a[onclick*="clearCategoryTree"]');
    $page->assertNotPresent("#nodes_" . $parent)->assertNotPresent("#nodes_" . $child);
    $await_selection($field, FIELD_TYPE_CATEGORY_TREE, []);
    $page->click($tree . ' a[id="' . $train . '_anchor"]');
    $await_selection($field, FIELD_TYPE_CATEGORY_TREE, [$parent, $train]);

    $page->assertChecked("#nodes_{$paper}")->click("label[for=nodes_{$digital}]");
    $await_selection($checkbox, FIELD_TYPE_CHECK_BOX_LIST, [$paper, $digital]);
    $page->click("label[for=nodes_{$paper}]");
    $await_selection($checkbox, FIELD_TYPE_CHECK_BOX_LIST, [$digital]);
    expect(get_resource_nodes($resource, $checkbox))->toBe([$digital])
        ->and(get_resource_nodes($resource, $field))->toEqualCanonicalizing([$parent, $train]);

    $view = $this->browserUrl('/pages/view.php?ref=' . $resource);
    $browser->openAndWaitFor($view, '#viewoverlay .resource-metadata-section');
    $pill = static fn (int $node): string =>
        '#viewoverlay a[href$="' . rawurlencode(NODE_TOKEN_PREFIX . $node) . '"] .fixedlistnodepill';
    $page->assertSeeIn($pill($parent), 'Transport')->assertSeeIn($pill($train), 'Train')
        ->assertSeeIn($pill($digital), 'Digital')->assertNotPresent($pill($child))->assertNotPresent($pill($paper));
});

test('copies metadata from the supplied resource ID and saves it on the edited resource', function () use (&$fixtures): void {
    $title = 'Copied title ' . generateRandomTestID(8);
    $field = (int) $GLOBALS['view_title_field'];
    $source = $fixtures->resource(1, 0);
    $target = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($source, $field, $title, $errors))->toBeTrue();
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor($this->browserUrl('/pages/edit.php?ref=' . $target), '#copyfrom');
    $page->fill('#copyfrom', (string) $source);
    $browser->click('#copyfromsubmit')->waitForAjax();
    $page->assertValue("input[name=field_{$field}]", $title);
    (new EditPage($page))->refineMetadataSaveAndNext()->waitForAjax();
    expect(get_data_by_field($target, $field))->toBe($title)
        ->and(get_data_by_field($source, $field))->toBe($title);
});

test('a restricted reader can turn document pages in both preview viewers', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    if (!get_utility_path('im-convert') || !get_utility_path('ghostscript')) {
        $this->markTestSkipped('Document previews require ImageMagick and Ghostscript.');
    }
    $directory = $fixtures->temporaryFilestore();
    setTestConfiguration('$storagedir = ' . var_export($directory, true) . '; $hide_real_filepath = true;');
    $GLOBALS['pdf_pages'] = 2;
    $id = generateRandomTestID(12);
    $group = $fixtures->group("Document readers $id", 's,g,q,f*');
    $name = "reader$id";
    $password = "Reader!$id";
    $user = $fixtures->user($name, $group);
    expect(save_user($user, ['fullname' => 'Document reader', 'password' => $password, 'approved' => 1]))->toBeTrue();

    $ref = $fixtures->resource(2, 0);
    $source = $directory . '/document.pdf';
    $pdf = new TCPDF();
    foreach (['First', 'Second'] as $text) {
        $pdf->AddPage();
        $pdf->Write(10, $text);
    }
    $pdf->Output($source, 'F');
    expect(upload_file($ref, no_exif: true, file_path: $source, deletesource: false))->toBeTrue()
        ->and(put_resource_data($ref, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();

    expect(get_resource_path($ref, true, 'pre', false, page: 2))->toBeFile();
    $page = $this->loginAs($name, $password, visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $view = $this->browserUrl("/pages/view.php?ref=$ref");
    $preview = $this->browserUrl("/pages/preview.php?ref=$ref");
    $lightbox = '#viewoverlay .preview-image-toolbar .image-toolbar-button[data-lightbox]';
    $browser->openAndWaitFor($view, $lightbox);
    $page->click($lightbox)->assertVisible('.lb-image')->assertMissing('.lb-next');
    $browser->openAndWaitFor($preview, '#PreviewImageLarge');
    $page->assertNotPresent('.pageNext');

    expect(set_usergroup_config_option($group, 'restricted_document_page_previews', '1'))->toBeTrue();
    $browser->openAndWaitFor($view, $lightbox);
    $page->click($lightbox)->assertVisible('.lb-next')->click('.lb-next')
        ->assertVisible('.lb-image[src*="page=2"]');
    $browser->openAndWaitFor($preview, '#PreviewImageLarge');
    $page->click('.pageNext')->assertVisible('#PreviewImageLarge[src*="page=2"]')
        ->click('.pagePrev')->assertVisible('#PreviewImageLarge[src*="page=1"]');
    $page->page()->locator('select.ListDropdown[data-url]')->selectOption('2');
    $page->assertVisible('#PreviewImageLarge[src*="page=2"]');
});
