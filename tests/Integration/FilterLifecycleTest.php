<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'usereditfilter', 'usersearchfilter', 'userderestrictfilter', 'userpermissions', 'resource_access_cache',
        'get_resource_data_cache', 'userdata', 'search_page_filter_lookup', 'search_all_workflow_states',
        'open_access_for_contributor', 'custom_access_overrides_search_filter', 'hook_cache',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('edits a filter and its rule, warns about inactive fields and protects filters in use', function () use (&$fixtures): void {
    $suffix = generateRandomTestID(10);
    $admin = $fixtures->user('filteradmin' . $suffix, 3);
    $session = generateSecureKey(32);
    ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', ['s', $session, 'i', $admin]);
    $field_name = 'Access category ' . $suffix;
    $field = $fixtures->field($field_name, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $former = set_node(null, $field, 'Former option', null, 10);
    $replacement = set_node(null, $field, 'Replacement option', null, 20);
    $filter = save_filter(0, 'Editable filter ' . $suffix, (string) RS_FILTER_ALL);
    $rule = save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$former]]]);
    $group = $fixtures->group('Filtered group ' . $suffix, 's,g,f*');
    expect(save_usergroup($group, ['search_filter_id' => $filter]))->toBeTrue();
    $fixtures->onCleanup(static function () use ($filter, $group): void {
        save_usergroup($group, ['search_filter_id' => 0]);
        delete_filter($filter);
    });

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->sessionHeaders($session);
    $edit = '/pages/admin/admin_filter_edit.php?filter=' . $filter;
    $form = $server->request($edit, headers: $headers);
    expect($form['status'])->toBe(200)->and($form['body'])->toContain('Former option');
    $save = LocalTestServer::hiddenFields($form['body'], '//form[@id="filter_edit_form"]');
    expect($save)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $new_name = 'Renamed filter ' . $suffix;
    $saved = $server->request($edit, $save + ['filter_name' => $new_name, 'filter_condition' => RS_FILTER_ANY], $headers);
    expect($saved['status'])->toBe(302);
    expect(get_filter($filter))->toMatchArray(['name' => $new_name, 'filter_condition' => RS_FILTER_ANY]);

    $rule_form = '/pages/admin/ajax/admin_filter_rule_edit.php?' . http_build_query(['filter' => $filter, 'ref' => $rule]);
    $rendered = $server->request($rule_form, headers: $headers);
    expect($rendered['status'])->toBe(200);
    $rule_fields = LocalTestServer::hiddenFields($rendered['body'], '//form[@id="filter_edit_form"]');
    expect($rule_fields)->toHaveKeys([$GLOBALS['CSRF_token_identifier'], 'filter_rule']);
    $rule_fields['filter_rule_data'] = json_encode([[RS_FILTER_NODE_NOT_IN, [$replacement]]], JSON_THROW_ON_ERROR);
    $edited = $server->request($edit, $rule_fields, $headers);
    expect($edited['status'])->toBe(200)->and($edited['body'])->toContain('Replacement option');
    expect(get_filter_rules($filter)[$rule])->toMatchArray(['nodes_on' => [], 'nodes_off' => [$replacement]]);

    $delete = $save + ['delete_filter' => $filter, 'filter_manage_page' => 'true'];
    $result = $server->request($edit, $delete, $headers);
    expect($result['status'])->toBe(200);
    $warning = json_decode($result['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($warning['deleted'])->toBeFalse();
    expect(implode(' ', $warning['errors']))->toContain($GLOBALS['lang']['filter_delete_error'], '?ref=' . $group);
    expect(get_filter($filter)['name'])->toBe($new_name);

    $columns = array_intersect_key(get_resource_type_field_columns(), ['active' => true]);
    expect(save_resource_type_field($field, $columns, ['active' => 0]))->toBeTrue();
    $disabled_field = $server->request($edit, headers: $headers);
    $inactive = str_replace('%NAME', get_resource_type_field($field)['name'], $GLOBALS['lang']['filter_err_field_disabled']);
    expect($disabled_field['status'])->toBe(200)
        ->and(html_entity_decode($disabled_field['body'], ENT_QUOTES))->toContain($inactive);
});

it('copies filter rules independently and removes their dependent rows', function () use (&$fixtures): void {
    $field = $fixtures->field('Lifecycle filter', 0, FIELD_TYPE_CHECK_BOX_LIST, 'lifecyclefilter');
    $node = set_node(null, $field, 'Unique option', '', 10);
    $original = save_filter(0, 'Lifecycle filter', (string) RS_FILTER_ALL);
    $fixtures->onCleanup(static fn () => get_filter($original) && delete_filter($original));
    save_filter_rule(0, $original, [[RS_FILTER_NODE_IN, [$node]]]);
    $copy = copy_filter($original);
    $fixtures->onCleanup(static fn () => get_filter($copy) && delete_filter($copy));
    $original_rules = get_filter_rules($original);
    $copy_rules = get_filter_rules($copy);
    expect($copy != $original && count($original_rules) === 1 && count($copy_rules) === 1)->toBeTrue('Filter copy missing rules');
    expect(filter_check($original, [$node]) && filter_check($copy, [$node]))->toBeTrue('Copied filter does not match original');
    expect(!filter_check($copy, []))->toBeTrue('Copied filter accepts missing required node');
    $rule = ps_value('SELECT ref value FROM filter_rule WHERE filter = ?', ['i', $original], 0);
    expect(delete_filter_rule($rule))->toBeTrue('Rule deletion failed');
    expect(ps_value('SELECT COUNT(*) value FROM filter_rule_node WHERE filter_rule = ?', ['i', $rule], -1) == 0)->toBeTrue('Rule deletion left node mappings');
    expect(filter_check($copy, [$node]) && count(get_filter_rules($copy)) === 1)->toBeTrue('Deleting original rule changed copy');
    $copy_rule = ps_value('SELECT ref value FROM filter_rule WHERE filter = ?', ['i', $copy], 0);
    expect(delete_filter($copy))->toBeTrue('Filter deletion failed');
    expect(ps_value('SELECT COUNT(*) value FROM filter_rule WHERE filter = ?', ['i', $copy], -1) == 0
        && ps_value('SELECT COUNT(*) value FROM filter_rule_node WHERE filter_rule = ?', ['i', $copy_rule], -1) == 0)->toBeTrue('Filter deletion left dependent records');
});

it('matches all, any or none of the configured search filter rules', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $classification = $fixtures->field('Filter classification', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $department = $fixtures->field('Filter department', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $public = set_node(null, $classification, 'Public', null, 10);
    $sensitive = set_node(null, $classification, 'Sensitive', null, 20);
    $first_dept = set_node(null, $department, 'Communications', null, 10);
    $second_dept = set_node(null, $department, 'Outreach', null, 20);
    $term = 'searchrule' . $id;
    $resources = [];
    $errors = [];
    foreach ([
        [$first_dept, $public], [$second_dept], [$public], [$public, $sensitive], [], [$first_dept, $sensitive],
    ] as $nodes) {
        $resource = $fixtures->resource(1, 0);
        expect(update_field($resource, $GLOBALS['view_title_field'], $term, $errors))->toBeTrue();
        add_resource_nodes($resource, $nodes);
        $resources[] = $resource;
    }

    $group_name = 'Search filter group ' . $id;
    $group = $fixtures->group($group_name, 's,g,f*');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'default_display' => 'thumbs']);
    $admin = $server->signInFixtureUser($fixtures->user('filtercreator' . $id, 3));
    $reader = $server->signInFixtureUser($fixtures->user('filtered' . $id, $group));
    $manage = '/pages/admin/admin_filter_manage.php';
    $form = $server->request($manage, headers: $admin);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="admin_filter_form"]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $name = 'Search rules ' . $id;
    $created = $server->request($manage, $fields + ['filter_name' => $name], $admin);
    $filter = (int) ps_value('SELECT ref AS value FROM filter WHERE name = ?', ['s', $name], 0);
    expect($filter)->toBeGreaterThan(0);
    $fixtures->onCleanup(static function () use ($filter, $group): void {
        save_usergroup($group, ['search_filter_id' => 0]);
        delete_filter($filter);
    });
    $edit = '/pages/admin/admin_filter_edit.php?filter=' . $filter;
    expect($created['status'])->toBe(302)->and($created['headers']['location'])->toEndWith($edit);

    $rule_url = '/pages/admin/ajax/admin_filter_rule_edit.php?filter=' . $filter . '&ref=';
    $form = $server->request($rule_url . 'new', headers: $admin);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="filter_edit_form"]');
    expect($fields)->toHaveKeys([$GLOBALS['CSRF_token_identifier'], 'filter_rule', 'filter_rule_data']);
    foreach ([[$first_dept, $second_dept], [$public]] as $nodes) {
        $fields['filter_rule_data'] = json_encode([[RS_FILTER_NODE_IN, $nodes]], JSON_THROW_ON_ERROR);
        expect($server->request($edit, $fields, $admin)['status'])->toBe(200);
    }
    $rules = get_filter_rules($filter);
    expect($rules)->toHaveCount(2);
    $filter_list = $server->request($manage, headers: $admin);
    $list_document = new DOMDocument();
    $list_document->loadHTML($filter_list['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($list_document))->evaluate("normalize-space(//tr[@id='field_sort_{$filter}']/td[3])"))
        ->toBe('1');
    $classification_rules = array_keys(array_filter($rules, static fn (array $rule): bool => $rule['nodes_on'] == [$public]));
    expect($classification_rules)->toHaveCount(1);
    $group_edit = '/pages/admin/admin_group_management_edit.php?ref=' . $group;
    $form = $server->request($group_edit, headers: $admin);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="mainform"]');
    $document = new DOMDocument();
    $document->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->evaluate("string(//select[@name='search_filter_id']/option[@value='{$filter}'])"))
        ->toBe($name);
    $assign = array_replace($fields, ['name' => $group_name, 'permissions' => 's,g,f*', 'search_filter_id' => $filter]);
    expect($server->request($group_edit, $assign, $admin)['status'])->toBe(302)
        ->and((int) get_usergroup($group)['search_filter_id'])->toBe($filter);

    foreach (
        [
        [RS_FILTER_ALL, [0], false],
        [RS_FILTER_ANY, [0, 1, 2, 3, 5], false],
        [RS_FILTER_NONE, [4], false],
        [RS_FILTER_ALL, [0, 1], true],
        ] as [$condition, $visible_indexes, $exclude_sensitive]
    ) {
        if ($exclude_sensitive) {
            $form = $server->request($rule_url . $classification_rules[0], headers: $admin);
            $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="filter_edit_form"]');
            $fields['filter_rule_data'] = json_encode([[RS_FILTER_NODE_NOT_IN, [$sensitive]]], JSON_THROW_ON_ERROR);
            expect($server->request($edit, $fields, $admin)['status'])->toBe(200);
        }
        $form = $server->request($edit, headers: $admin);
        $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="filter_edit_form"]');
        $document->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $option = "//select[@name='filter_condition']/option[@value='{$condition}']";
        expect((new DOMXPath($document))->query($option)->length)->toBe(1);
        $criteria = $server->request($edit, $fields + ['filter_name' => $name, 'filter_condition' => $condition], $admin);
        expect($criteria['status'])->toBe(302)->and((int) get_filter($filter)['filter_condition'])->toBe($condition);

        $page = $server->request('/pages/search.php?' . http_build_query(['search' => $term, 'display' => 'thumbs']), headers: $reader);
        expect($page['status'])->toBe(200);
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $cards = (new DOMXPath($document))->query('//*[@id="CentralSpace"]//*[starts-with(@id, "ResourceShell")]');
        $visible = [];
        foreach ($cards as $card) {
            $visible[] = $card->getAttribute('id');
        }
        $expected = array_map(static fn (int $index): string => 'ResourceShell' . $resources[$index], $visible_indexes);
        expect($visible)->toEqualCanonicalizing($expected);
    }
});

it('requires both the required and forbidden node conditions of a mixed filter rule', function (
    int $condition,
    bool $second_rule,
    array $expected_masks,
    bool $editable,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $field = $fixtures->field('Mixed filter options ' . $id, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $nodes = [];
    foreach (['Required', 'Forbidden', 'Second rule'] as $label) {
        $node = set_node(null, $field, $label . ' ' . $id, null, 10);
        expect($node)->toBeInt();
        $nodes[] = $node;
    }
    $filter = save_filter(0, 'Mixed filter ' . $id, (string) $condition);
    expect($filter)->toBeInt();
    $group = $fixtures->group('Mixed filter group ' . $id, 's,g,f*,e0');
    $column = $editable ? 'edit_filter_id' : 'search_filter_id';
    $fixtures->onCleanup(static function () use ($filter, $group, $column): void {
        save_usergroup($group, [$column => 0]);
        delete_filter($filter);
    });
    expect(save_filter_rule(0, $filter, [
        [RS_FILTER_NODE_IN, [$nodes[0]]],
        [RS_FILTER_NODE_NOT_IN, [$nodes[1]]],
    ]))->toBeInt();
    if ($second_rule) {
        expect(save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$nodes[2]]]]))->toBeInt();
    }
    expect(save_usergroup($group, [$column => $filter]))->toBeTrue();
    $user = $fixtures->user('mixed_filter_' . $id, $group);
    $GLOBALS['open_access_for_contributor'] = false;
    $GLOBALS['custom_access_overrides_search_filter'] = false;

    // Every combination of required, forbidden and second-rule nodes, including no metadata at all.
    $resources = [];
    $term = 'mixedfilter' . $id;
    $errors = [];
    foreach (range(0, 7) as $mask) {
        $selected = [];
        foreach ($nodes as $index => $node) {
            if (($mask & (1 << $index)) !== 0) {
                $selected[] = $node;
            }
        }
        $resource = $fixtures->resource(1, 0);
        expect(update_field($resource, $GLOBALS['view_title_field'], $term, $errors))->toBeTrue();
        if ($selected !== []) {
            add_resource_nodes($resource, $selected);
        }
        $resources[$mask] = $resource;
        expect(filter_check($filter, $selected))->toBe(in_array($mask, $expected_masks, true));
    }

    $userdata = get_user($user);
    expect($userdata)->toBeArray();
    setup_user($userdata);
    $result = do_search(
        $term,
        order_by: 'resourceid',
        sort: 'asc',
        fetchrows: [0, 10],
        stats_logging: false,
        editable_only: $editable
    );
    $expected = array_map(static fn (int $mask): int => $resources[$mask], $expected_masks);
    expect($result)->toBeArray()
        ->and(array_column($result['data'], 'ref'))->toBe($expected)
        ->and((int) $result['total'])->toBe(count($expected));
})->with([
    'ALL, one mixed rule' => [RS_FILTER_ALL, false, [1, 5]],
    'ANY, one mixed rule' => [RS_FILTER_ANY, false, [1, 5]],
    'NONE, one mixed rule' => [RS_FILTER_NONE, false, [0, 2, 3, 4, 6, 7]],
    'ALL, mixed rule and second rule' => [RS_FILTER_ALL, true, [5]],
    'ANY, mixed rule and second rule' => [RS_FILTER_ANY, true, [1, 4, 5, 6, 7]],
    'NONE, mixed rule and second rule' => [RS_FILTER_NONE, true, [0, 2, 3]],
])->with([
    'search filter' => [false],
    'edit filter' => [true],
]);

it('migrates legacy edit filters and enforces the criteria and resource type permissions', function () use (&$fixtures): void {
    $suffix = generateRandomTestID(10);
    $group = $fixtures->group('Legacy edit filter ' . $suffix, 's,g,v,e0,f*');
    $editor = $fixtures->user('filtereditor_' . $suffix, $group);
    $filters = [];
    $fixtures->onCleanup(static function () use ($group, &$filters): void {
        save_usergroup($group, ['edit_filter' => '', 'edit_filter_id' => 0]);
        foreach ($filters as $filter) {
            delete_filter($filter);
        }
    });
    $dept_name = 'editdepartment' . $suffix;
    $colour_name = 'editcolour' . $suffix;
    $department = $fixtures->field('Edit department', 0, FIELD_TYPE_CHECK_BOX_LIST, $dept_name);
    $colour = $fixtures->field('Edit colour', 0, FIELD_TYPE_DROP_DOWN_LIST, $colour_name);
    $sales = set_node(null, $department, 'Sales', null, 10);
    $it = set_node(null, $department, 'IT', null, 20);
    $red = set_node(null, $colour, 'Red', null, 10);
    $blue = set_node(null, $colour, 'Blue', null, 20);
    $references = [];
    $term = 'editquery' . $suffix;
    $errors = [];
    foreach ([[1, [$sales, $red]], [1, [$sales, $it, $red]], [2, [$it, $red]], [2, [$it, $blue]]] as [$type, $nodes]) {
        $ref = $fixtures->resource($type, 0);
        expect(update_field($ref, $GLOBALS['view_title_field'], $term, $errors))->toBeTrue();
        add_resource_nodes($ref, $nodes);
        $references[] = $ref;
    }
    [$first, $second] = $references;

    $apply = static function (string $legacy) use ($group, $editor, &$filters): void {
        expect(save_usergroup($group, ['edit_filter' => $legacy, 'edit_filter_id' => 0]))->not->toBeFalse();
        unset($GLOBALS['udata_cache'][$editor]);
        setup_user(get_user($editor));
        $criteria = edit_filter_to_restype_permission($legacy, $group, $GLOBALS['userpermissions']);
        $filter = migrate_filter($criteria);
        expect($filter)->toBeInt()->toBeGreaterThan(0);
        $filters[] = $filter;
        expect(save_usergroup($group, ['edit_filter_id' => $filter]))->not->toBeFalse();
        unset($GLOBALS['udata_cache'][$editor]);
        setup_user(get_user($editor));
    };
    foreach ([
        "{$dept_name}=Sales;{$colour_name}=Red" => [$first, $second],
        "{$dept_name}=IT;resource_type=1" => [$second],
    ] as $legacy => $editable) {
        $apply($legacy);
        expect(array_column((array) do_search($term, editable_only: true), 'ref'))->toEqualCanonicalizing($editable)
            ->and(array_values(array_filter($references, static fn (int $ref): bool => get_edit_access($ref))))
            ->toBe($editable);
    }
});

it('migrates a legacy derestrict filter and grants open access only to matching resources', function () use (&$fixtures): void {
    $suffix = generateRandomTestID(10);
    $group = $fixtures->group('Legacy derestrict filter ' . $suffix, 's,e0,f*');
    $region_name = 'region' . $suffix;
    $class_name = 'classification' . $suffix;
    $region = $fixtures->field('Filter region', 0, FIELD_TYPE_CHECK_BOX_LIST, $region_name);
    $classification = $fixtures->field('Filter classification', 0, FIELD_TYPE_DROP_DOWN_LIST, $class_name);
    $emea = set_node(null, $region, 'EMEA', null, 10);
    $apac = set_node(null, $region, 'APAC', null, 20);
    $open = set_node(null, $classification, 'Open', null, 10);
    $closed = set_node(null, $classification, 'Sensitive', null, 20);
    $matching = $fixtures->resource(1, 0);
    $wrong_region = $fixtures->resource(1, 0);
    $wrong_classification = $fixtures->resource(2, 0);
    add_resource_nodes($matching, [$emea, $open]);
    add_resource_nodes($wrong_region, [$apac, $open]);
    add_resource_nodes($wrong_classification, [$emea, $closed]);

    $legacy = "{$class_name}=Open;{$region_name}=EMEA";
    $filter = migrate_filter($legacy);
    expect($filter)->toBeInt()->toBeGreaterThan(0);
    $fixtures->onCleanup(static function () use ($filter, $group): void {
        save_usergroup($group, ['derestrict_filter' => '', 'derestrict_filter_id' => 0]);
        delete_filter($filter);
    });
    expect(save_usergroup($group, ['derestrict_filter' => $legacy, 'derestrict_filter_id' => $filter]))->not->toBeFalse();
    $reader = $fixtures->user('derestrict_reader_' . $suffix, $group);
    setup_user(get_user($reader));
    $GLOBALS['resource_access_cache'] = [];

    expect(get_resource_access($matching))->toBe(RESOURCE_ACCESS_FULL)
        ->and(get_resource_access($wrong_region))->toBe(RESOURCE_ACCESS_RESTRICTED)
        ->and(get_resource_access($wrong_classification))->toBe(RESOURCE_ACCESS_RESTRICTED);
});

it('matches individual access checks when filtering a page of results', function () use (&$fixtures): void {
    $field = $fixtures->field('Visible tag', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $field, 'Visible', null, 10);
    $filter = save_filter(0, 'Result visibility', (string) RS_FILTER_ALL);
    $fixtures->onCleanup(static fn () => delete_filter($filter));
    save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]);
    $allowed = $fixtures->resource(1, 0);
    $granted = $fixtures->resource(1, 0);
    $denied = $fixtures->resource(1, 0);
    $archived = $fixtures->resource(1, 1);
    add_resource_nodes($allowed, [$node]);
    add_resource_nodes($archived, [$node]);
    expect(put_resource_data($granted, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    get_resource_data($granted, false);
    ps_query(
        'INSERT INTO resource_custom_access (resource, user, access) VALUES (?, ?, ?)',
        ['i', $granted, 'i', $GLOBALS['userref'], 'i', RESOURCE_ACCESS_FULL]
    );
    $fixtures->onCleanup(static function () use ($granted): void {
        ps_query('DELETE FROM resource_custom_access WHERE resource = ?', ['i', $granted]);
    });
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $GLOBALS['usersearchfilter'] = $filter;
    $refs = [$allowed, $granted, $denied, $archived];
    $rows = array_map('get_resource_data', $refs);
    $GLOBALS['resource_access_cache'] = [];
    $expected = array_map('get_resource_access', $refs);
    $full = RESOURCE_ACCESS_FULL;
    expect($expected)->toBe([$full, $full, RESOURCE_ACCESS_CONFIDENTIAL, $full]);
    $GLOBALS['resource_access_cache'] = [];
    $before = $GLOBALS['search_all_workflow_states'];
    $GLOBALS['search_page_filter_lookup'] = search_page_filter_lookup($rows);
    expect($GLOBALS['search_page_filter_lookup'])->toBeInstanceOf(Closure::class);
    expect(array_map('get_resource_access', $refs))->toBe($expected)
        ->and($GLOBALS['search_all_workflow_states'])->toBe($before);
    $page = $GLOBALS['pagename'] ?? '';
    $GLOBALS['hook_cache']["search_conditions|{$page}"] = [static fn () => null];
    expect(search_page_filter_lookup($rows))->toBeNull();
    $GLOBALS['usersearchfilter'] = '';
    expect(($GLOBALS['search_page_filter_lookup'])($allowed, 1))->toBeNull();
});
