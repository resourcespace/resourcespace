<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

it('searches category parents and saves the selected parent', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $field = $fixtures->field('Browser category parents', 0, FIELD_TYPE_CATEGORY_TREE);
        $parent = set_node(null, $field, 'Parent choice', null, 10);
        $child = set_node(null, $field, 'Child choice', null, 20);
        $page = $this->loginAsAdmin();
        $browser = new BrowserPage($page);
        $selector = "#node_option_{$child}_parent_select";
        $browser->openAndWaitFor($this->browserUrl("/pages/admin/admin_manage_field_options.php?field={$field}"), "$selector + .select2");
        $new = '#new_node_0_children';
        $browser->startAjaxTracking()->fill("$new input[name=new_option_name]", 'Added choice')
            ->click("$new .select2-selection")
            ->click('.select2-results__option:has-text("Parent choice")')
            ->click("$new button[type=submit]")->waitForAjax();
        expect(array_column(get_nodes($field, $parent), 'name'))->toContain('Added choice');
        $page->click("$selector + .select2 .select2-selection")
            ->assertSeeIn('.select2-results', 'Added choice')
            ->assertNotPresent("$selector option[value='$child']");
        $page->fill('.select2-search--dropdown input', 'Parent choice')
            ->click('.select2-results__option:has-text("Parent choice")')
            ->assertValue($selector, (string) $parent);
        $browser->startAjaxTracking()->click("#node_{$child} button[onclick^=SaveNode]")->waitForAjax();
        $node = [];
        expect(get_node($child, $node, false))->toBeTrue()->and((int) $node['parent'])->toBe($parent);
    } finally {
        $fixtures->cleanUp();
    }
});

it('preserves selected filter nodes when adding and editing another condition', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $field = $fixtures->field('Browser filter choices', 0, FIELD_TYPE_CHECK_BOX_LIST);
        $node = set_node(null, $field, 'Filter choice', null, 10);
        $filter = save_filter(0, 'Browser selector filter', (string) RS_FILTER_ALL);
        $fixtures->onCleanup(static fn () => delete_filter($filter));
        $browser = new BrowserPage($this->loginAsAdmin());
        $browser->openAndWaitFor($this->browserUrl("/pages/admin/admin_filter_edit.php?filter={$filter}"), 'input[name=ruleadd]')
            ->click('input[name=ruleadd]')
            ->select('#modal [name=filter_rule_field]', (string) $field)
            ->waitForAjax();

        $page = $browser->getPage();
        foreach ([1280, 390] as $width) {
            $page->page()->setViewportSize($width, 900);
            $page->assertScript(<<<'JS'
                () => {
                    const row = document.querySelector('#modal .filter_rule_question');
                    const selection = row.querySelector('.select2-selection').getBoundingClientRect();
                    return selection.height === row.querySelector('select').offsetHeight
                        && selection.left >= 0 && selection.right <= window.innerWidth;
                }
                JS);
        }

        $browser->click('#modal .select2-selection')
            ->click('.select2-results__option:has-text("Filter choice")');
        $page->assertScript(
            "document.querySelector('#modal .select2-selection').getBoundingClientRect().right <= window.innerWidth"
        );
        $page->page()->setViewportSize(1280, 900);
        $browser->click('#modal a[onclick*=addFilterRuleItem]')
            ->select('.filter_rule_question + .filter_rule_question [name=filter_rule_field]', (string) $field);
        $browser->waitForAjax()->click('#modal input[name=ruleadd]')->waitForAjax();
        $rules = array_values(get_filter_rules($filter));
        expect($rules)->toHaveCount(1)
            ->and(array_map('intval', $rules[0]['nodes_off']))->toBe([$node])
            ->and($rules[0]['nodes_on'])->toBe([]);
    } finally {
        $fixtures->cleanUp();
    }
});

it('adds and removes consent template tags independently in each selector', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('consentmanager');
        expect(set_plugin_config('consentmanager', ['consentmanager_external_enabled' => true]))->toBeTrue();
        $page = $this->loginAsAdmin();
        $options = '#cm-template-options + .select2';
        $fields = '#cm-template-fields + .select2';
        (new BrowserPage($page))->openAndWaitFor(
            $this->browserUrl('/plugins/consentmanager/pages/template_edit.php'),
            $options
        );
        foreach ([$options => 'Web use', $fields => 'Contact'] as $selector => $tag) {
            $input = $page->page()->locator($selector . ' .select2-search__field');
            $input->fill($tag);
            $page->assertSeeIn('.select2-results', $tag);
            $input->press('Enter');
        }
        $page->click($options . ' .select2-selection__choice__remove')
            ->assertScript("jQuery('#cm-template-options').val().length", 0)
            ->assertScript("jQuery('#cm-template-fields').val().join()", 'Contact');
    } finally {
        $fixtures->cleanUp();
    }
});

test('field administration saves dot notation ordering and exports only the marked personal metadata', function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures(['data_joins', 'sort_fields']);
    try {
        $suffix = generateRandomTestID(10);
        $field = $fixtures->field('dotnotation', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'dotnotation');
        $ordinary_label = 'Ordinary note ' . $suffix;
        $ordinary = $fixtures->field($ordinary_label);
        $columns = array_intersect_key(get_resource_type_field_columns(), ['include_in_csv_export' => true]);
        expect(save_resource_type_field($ordinary, $columns, ['include_in_csv_export' => 1]))->toBeTrue();
        $GLOBALS['data_joins'][] = $field;
        $GLOBALS['sort_fields'][] = $field;
        check_db_structs();
        setTestConfiguration(<<<CONFIG
            \$data_joins[] = {$field};
            \$sort_fields[] = {$field};
            \$offline_job_queue = false;
            CONFIG);
        $page = $this->loginAsAdmin();
        $browser = new BrowserPage($page);
        $editor = $this->browserUrl('/pages/admin/admin_resource_type_field_edit.php?ref=' . $field);
        $advanced = '#admin_hidden_field_properties';
        $sort = $advanced . ' select[name=sort_method]';
        $browser->openAndWaitFor($editor, '#showhiddenfields');
        if (!$page->page()->locator($sort)->isVisible()) {
            $browser->click('#showhiddenfields');
        }
        $method = (string) FIELD_SORT_METHODS['dot-notation'];
        $page->select($sort, $method)->check('#field_edit_personal_data')->check('#field_edit_include_in_csv_export');
        $browser->click('.FormWide input[type=submit][name=save]')->waitForAjax();
        $browser->openAndWaitFor($editor, '#showhiddenfields');
        $page->assertValue($sort, $method)->assertChecked('#field_edit_personal_data');

        $term = 'dotted' . $suffix;
        $values = [];
        foreach (['1.10', '1.2'] as $identifier) {
            $ref = $fixtures->resource(1, 0);
            expect(update_field($ref, $GLOBALS['view_title_field'], $term))->toBeTrue()
                ->and(update_field($ref, $field, $identifier))->toBeTrue()
                ->and(update_field($ref, $ordinary, 'Omit this column'))->toBeTrue();
            $values[$ref] = $identifier;
        }
        update_fieldx($field);
        $refs = array_keys($values);
        foreach (['ASC' => array_reverse($refs), 'DESC' => $refs] as $direction => $expected) {
            $search = generateURL($this->browserUrl('/pages/search.php'), [
                'search' => $term, 'order_by' => 'field' . $field, 'sort' => $direction, 'display' => 'thumbs',
            ]);
            $browser->openAndWaitFor($search, '#CentralSpace #ResourceShell' . $expected[0]);
            $visible = $page->script(<<<'JS'
                Array.from(document.querySelectorAll('#CentralSpace [id^=ResourceShell]'),
                    card => Number(card.id.slice('ResourceShell'.length)))
                JS);
            expect($visible)->toBe($expected);
        }
        $export = $page->page()->locator('#CentralSpace option[value=csv_export_results_metadata]')->getAttribute('data-url');
        expect($export)->toStartWith('/pages/csv_export_results_metadata.php?');
        $browser->openAndWaitFor($this->browserUrl($export), '#personaldata');
        $page->check('#personaldata')->uncheck('#allavailable');
        $download = $page->script(<<<'JS'
            async () => {
                const form = document.querySelector('#personaldata').form;
                const response = await fetch(form.action, { method: 'POST', body: new FormData(form) });
                return [response.status, response.headers.get('content-disposition'), await response.text()];
            }
            JS);
        expect($download[0])->toBe(200)->and($download[1])->toContain('.csv');
        $csv = fopen('php://temp', 'w+b');
        try {
            fwrite($csv, $download[2]);
            rewind($csv);
            $headers = fgetcsv($csv, escape: '');
            expect($headers)->toContain('dotnotation')->not->toContain($ordinary_label);
            $column = array_search('dotnotation', $headers, true);
            $exported = [];
            while (($row = fgetcsv($csv, escape: '')) !== false) {
                $exported[(int) $row[0]] = $row[$column];
            }
        } finally {
            fclose($csv);
        }
        ksort($exported);
        expect($exported)->toBe($values);
    } finally {
        setTestConfiguration('');
        $fixtures->cleanUp();
    }
});
