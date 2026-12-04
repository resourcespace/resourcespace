<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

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
            ->waitForAjax()
            ->click('#modal .select2-selection')
            ->click('.select2-results__option:has-text("Filter choice")')
            ->click('#modal a[onclick*=addFilterRuleItem]')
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
