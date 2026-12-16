<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'get_required_fields', 'update_archive_required_fields_check', 'update_archive_required_fields_check_hook',
        'plugins', 'hook_cache', 'user_local_timezone', 'disable_daily_stat',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('targets a matching resource for dynamic keywords in either bulk edit order', function () use (&$fixtures): void {
    $term = 'mixedbulk' . strtolower(generateRandomTestID(10));
    $field = $fixtures->field('Type two keywords', 2, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(2, 0);
    $errors = [];
    foreach ([$first, $second] as $ref) {
        expect(update_field($ref, $GLOBALS['view_title_field'], $term, $errors))->toBeTrue();
    }
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $user = $fixtures->user('mixed' . generateRandomTestID(10), 3);
    $headers = $server->signInFixtureUser($user);
    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], '');
    foreach (['asc', 'desc'] as $sort) {
        $url = "/pages/edit.php?ref={$first}&editsearchresults=true&search={$term}&sort={$sort}";
        $page = $server->request($url, headers: $headers);
        expect($page['status'])->toBe(200);
        expect(preg_match("/field: '{$field}',\\s*resource: (\\d+),/", $page['body'], $matches))->toBe(1);
        expect((int) $matches[1])->toBe($second);
        $created = $server->request('/pages/edit_fields/9_ajax/add_keyword.php', [
            'resource' => $matches[1],
            'field' => $field,
            'keyword' => $term . $sort,
            'ajax' => 'true',
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'selectKeyword_test'),
        ], $headers);
        expect($created['status'])->toBe(200)
            ->and((int) (json_decode($created['body'], true)['new_node_id'] ?? 0))->toBeGreaterThan(0);
    }
});

it('counts keyword searches only once across bulk edit opening and saving', function () use (&$fixtures): void {
    $GLOBALS['disable_daily_stat'] = false;
    $term = 'bulkstats' . strtolower(generateRandomTestID(10));
    $ref = $fixtures->resource(1, 0);
    $field = $fixtures->field('Bulk stats target');
    $errors = [];
    expect(update_field($ref, $GLOBALS['view_title_field'], $term, $errors))->toBeTrue();
    $keyword = resolve_keyword($term);
    $params = ['s', 'Keyword usage', 'i', $keyword];
    $fixtures->onCleanup(static fn() => ps_query(
        'DELETE FROM daily_stat WHERE activity_type = ? AND object_ref = ?',
        $params
    ));
    $usage = static fn(): int => (int) ps_value(
        'SELECT SUM(count) AS value FROM daily_stat WHERE activity_type = ? AND object_ref = ?',
        $params,
        0
    );
    expect(array_column(do_search($term), 'ref'))->toBe([$ref])->and($usage())->toBe(1);

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'disable_daily_stat' => false]);
    $headers = $server->signInFixtureUser($fixtures->user('bulk' . generateRandomTestID(10), 3));
    $page = $server->request("/pages/edit.php?ref={$ref}&editsearchresults=true&search={$term}", headers: $headers);
    expect($page['status'])->toBe(200)->and($page['body'])->toContain('id="mainform"');
    $after_open = $usage();
    $search = ['search' => $term, 'restypes' => '', 'archive' => '0', 'search_access' => null];
    expect(save_resource_data_multi(0, $search, [
        "editthis_field_{$field}" => 'yes',
        "modeselect_{$field}" => 'RT',
        "field_{$field}" => 'Updated',
    ]))->toBeTrue();
    expect(get_data_by_field($ref, $field, true))->toBe('Updated');
    expect([$after_open, $usage()])->toBe([1, 1]);
    expect(search_resource_ids($term, '', '0'))->toBe([$ref])->and($usage())->toBe(2);
});

it('applies a bulk text edit to each collection member using its original value', function (
    string $mode,
    string $input,
    string $first_expected,
    string $second_expected,
) use (&$fixtures): void {
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Bulk metadata ' . generateRandomTestID(16));
    $target = $fixtures->field('Bulk test target');
    $source = $fixtures->field('Bulk test source');
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    $control = $fixtures->resource(1, 0);
    $errors = [];
    foreach ([$first => 'red apple', $second => 'red plum', $control => 'red pear'] as $resource => $value) {
        expect(update_field($resource, $target, $value, $errors))->toBeTrue()
            ->and(update_field($resource, $source, $value . ' source', $errors))->toBeTrue();
    }
    expect(add_resource_to_collection($first, $collection))->toBeTrue()
        ->and(add_resource_to_collection($second, $collection))->toBeTrue();

    expect(save_resource_data_multi($collection, [], [
        "editthis_field_{$target}" => 'yes',
        "modeselect_{$target}" => $mode,
        "field_{$target}" => $input,
        "find_{$target}" => 'red',
        "replace_{$target}" => 'ripe',
        "copy_from_field_{$target}" => $source,
    ]))->toBeTrue();

    expect(get_data_by_field($first, $target, true))->toBe($first_expected)
        ->and(get_data_by_field($second, $target, true))->toBe($second_expected)
        ->and(get_data_by_field($control, $target, true))->toBe('red pear');
})->with([
    'find and replace' => ['FR', '', 'ripe apple', 'ripe plum'],
    'replace' => ['RT', 'ripe', 'ripe', 'ripe'],
    'copy from a field' => ['CF', '', 'red apple source', 'red plum source'],
    'prepend' => ['PP', 'ripe', 'ripe red apple', 'ripe red plum'],
    'append' => ['AP', 'ripe', 'red apple ripe', 'red plum ripe'],
    'remove' => ['RM', 'red ', 'apple', 'plum'],
]);

it('logs only changed option selections when bulk appending and removing', function () use (&$fixtures): void {
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Bulk options ' . generateRandomTestID(16));
    $field = $fixtures->field('Bulk options test', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $apple = set_node(null, $field, 'Apple', null, 10);
    $plum = set_node(null, $field, 'Plum', null, 20);
    expect($apple)->toBeInt()->and($plum)->toBeInt();

    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    add_resource_nodes($first, [$apple]);
    add_resource_nodes($second, [$plum]);
    expect(add_resource_to_collection($first, $collection))->toBeTrue()
        ->and(add_resource_to_collection($second, $collection))->toBeTrue();
    $edit = static function (string $mode, int $node) use ($collection, $field): void {
        expect(save_resource_data_multi($collection, [], [
            "editthis_field_{$field}" => 'yes',
            "modeselect_{$field}" => $mode,
            'nodes' => [$field => [$node]],
        ]))->toBeTrue();
    };
    $log_count = static fn (int $ref): int => (int) ps_value(
        'SELECT COUNT(*) AS value FROM resource_log WHERE resource = ? AND resource_type_field = ?',
        ['i', $ref, 'i', $field],
        0
    );

    $first_before = $log_count($first);
    $second_before = $log_count($second);
    $edit('AP', $apple);
    expect(get_resource_nodes($first, $field))->toBe([$apple])
        ->and(get_resource_nodes($second, $field))->toEqualCanonicalizing([$apple, $plum])
        ->and($log_count($first))->toBe($first_before)
        ->and($log_count($second))->toBe($second_before + 1);

    $edit('RM', $plum);
    expect(get_resource_nodes($first, $field))->toBe([$apple])
        ->and(get_resource_nodes($second, $field))->toBe([$apple])
        ->and($log_count($first))->toBe($first_before)
        ->and($log_count($second))->toBe($second_before + 2);

});

it('restores the prior bulk metadata value and preserves required fields when the prior value was blank', function (
    bool $fixed_list,
) use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/rse_version/hooks/all.php';
    if (!in_array('rse_version', $GLOBALS['plugins'], true)) {
        $GLOBALS['plugins'][] = 'rse_version';
    }
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['user_local_timezone'] = 'UTC';

    $previous = get_sysvar('fixed_list_revert_enabled', null);
    $fixtures->onCleanup(static fn () => set_sysvar('fixed_list_revert_enabled', $previous));
    set_sysvar('fixed_list_revert_enabled', '2024-01-01 00:00:00');

    $type = $fixed_list ? FIELD_TYPE_CHECK_BOX_LIST : FIELD_TYPE_TEXT_BOX_SINGLE_LINE;
    $field = $fixtures->field('Required historical value ' . generateRandomTestID(10), 1, $type);
    $columns = array_intersect_key(get_resource_type_field_columns(), ['required' => true]);
    expect(save_resource_type_field($field, $columns, ['required' => 1]))->toBeTrue();
    if ($fixed_list) {
        expect(set_node(null, $field, 'First value', null, 10))->toBeInt();
        expect(set_node(null, $field, 'Second value', null, 20))->toBeInt();
    }
    $resource = $fixtures->resource(1, 0);
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Revert metadata ' . generateRandomTestID(10));
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $errors = [];
    expect(update_field($resource, $field, 'First value', $errors))->toBeTrue();
    ps_query('UPDATE resource_log SET date = ? WHERE resource = ? AND resource_type_field = ?', [
        's', '2024-03-01 09:00:00', 'i', $resource, 'i', $field,
    ]);
    expect(update_field($resource, $field, 'Second value', $errors))->toBeTrue();
    expect(get_data_by_field($resource, $field, true))->toBe('Second value');

    $batch_edit = static fn (string $mode, string $date = '') => save_resource_data_multi($collection, [], [
        'editthis_field_' . $field => 'yes', 'modeselect_' . $field => $mode,
        'field_' . $field => '', 'revert_' . $field => $date,
    ]);
    foreach ([['RT', ''], ['Revert', '2024-03-01 08:00']] as [$mode, $date]) {
        $failure = $batch_edit($mode, $date);
        expect($failure)->toBeArray();
        $warning = $fixed_list && $mode === 'Revert' ? 'batch_edit_save_warning_alert' : 'requiredfield';
        expect(implode(' ', $failure))->toContain($GLOBALS['lang'][$warning]);
        expect(get_data_by_field($resource, $field, true))->toBe('Second value');
    }

    expect($batch_edit('Revert', '2024-03-01 10:00'))->toBeTrue();
    expect(get_data_by_field($resource, $field, true))->toBe('First value');
})->with(['text' => [false], 'fixed list' => [true]]);

it('publishes only collection members whose required metadata is complete', function () use (&$fixtures): void {
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Workflow batch ' . generateRandomTestID(12));
    $field = $fixtures->field('Required workflow field', 1);
    $columns = array_intersect_key(get_resource_type_field_columns(), ['required' => true]);
    expect(save_resource_type_field($field, $columns, ['required' => 1]))->toBeTrue();
    unset($GLOBALS['get_required_fields'][1]);
    $missing = $fixtures->resource(1, -2);
    $complete = $fixtures->resource(1, -2);
    $errors = [];
    foreach (get_required_fields(1) as $required) {
        expect(update_field($complete, $required['ref'], 'Complete metadata', $errors))->toBeTrue();
    }
    expect(add_resource_to_collection($missing, $collection))->toBeTrue()
        ->and(add_resource_to_collection($complete, $collection))->toBeTrue();

    $result = save_resource_data_multi($collection, [], ['editthis_status' => 'yes', 'status' => 0]);
    expect($result)->toBeArray();
    expect(implode(' ', $result))->toContain($GLOBALS['lang']['error-edit_status_change_missing_required_fields'])
        ->toContain((string) $missing);
    expect((int) get_resource_data($missing, false)['archive'])->toBe(-2)
        ->and((int) get_resource_data($complete, false)['archive'])->toBe(0);
});

it('allows incomplete metadata in the submission or deletion state but validates on publication', function () use (&$fixtures): void {
    $field = $fixtures->field('Review requirement', 1);
    $columns = array_intersect_key(get_resource_type_field_columns(), ['required' => true]);
    expect(save_resource_type_field($field, $columns, ['required' => 1]))->toBeTrue();
    unset($GLOBALS['get_required_fields'][1]);
    $resource = $fixtures->resource(1, -2);

    expect(update_archive_required_fields_check($resource, $GLOBALS['resource_deletion_state']))->toBeEmpty()
        ->and(update_archive_required_fields_check($resource, -2))->toBeEmpty()
        ->and(array_column(update_archive_required_fields_check($resource, 0), 'ref'))->toContain($field);

    $errors = [];
    foreach (get_required_fields(1) as $required) {
        expect(update_field($resource, $required['ref'], 'Complete metadata', $errors))->toBeTrue();
    }
    unset($GLOBALS['update_archive_required_fields_check'][$resource]);
    expect(update_archive_required_fields_check($resource, 0))->toBeEmpty();
});

it('honours the workflow destination’s required-field exemption', function () use (&$fixtures): void {
    require_once dirname(__DIR__, 2) . '/include/rse_workflow/hooks/all.php';
    if (!in_array('rse_workflow', $GLOBALS['plugins'], true)) {
        $GLOBALS['plugins'][] = 'rse_workflow';
    }
    $GLOBALS['hook_cache'] = [];

    $state = (int) ps_value('SELECT COALESCE(MAX(code), 3) + 1 AS value FROM archive_states', [], 4);
    ps_query(
        'INSERT INTO archive_states (code, name, skip_required_fields) VALUES (?, ?, 0)',
        ['i', $state, 's', 'Required metadata test destination']
    );
    $state_ref = sql_insert_id();
    $fixtures->onCleanup(static function () use ($state_ref): void {
        ps_query('DELETE FROM archive_states WHERE ref = ?', ['i', $state_ref]);
        clear_query_cache('workflow');
    });
    clear_query_cache('workflow');

    $field = $fixtures->field('Workflow exemption requirement', 1);
    $columns = array_intersect_key(get_resource_type_field_columns(), ['required' => true]);
    expect(save_resource_type_field($field, $columns, ['required' => 1]))->toBeTrue();
    unset($GLOBALS['get_required_fields'][1]);
    $resource = $fixtures->resource(1, -2);
    expect(array_column(update_archive_required_fields_check($resource, $state), 'ref'))->toContain($field);

    ps_query('UPDATE archive_states SET skip_required_fields = 1 WHERE ref = ?', ['i', $state_ref]);
    clear_query_cache('workflow');
    unset(
        $GLOBALS['update_archive_required_fields_check'][$resource],
        $GLOBALS['update_archive_required_fields_check_hook'][$state]
    );
    expect(update_archive_required_fields_check($resource, $state))->toBeEmpty();
});

it('updates location and zoom for selected collection resources and logs the coordinate change', function () use (
    &$fixtures,
): void {
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Located ' . generateRandomTestID(12));
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    foreach ([$first, $second] as $ref) {
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
    }

    expect(save_resource_data_multi($collection, [], [
        'editlocation' => 'yes', 'location' => '51.500, -0.125', 'editmapzoom' => 'yes', 'mapzoom' => '12',
    ]))->toBeTrue();
    foreach ([$first, $second] as $ref) {
        $resource = get_resource_data($ref, false);
        expect((float) $resource['geo_lat'])->toBe(51.5)
            ->and((float) $resource['geo_long'])->toBe(-0.125)
            ->and((int) $resource['mapzoom'])->toBe(12)
            ->and(array_column(get_resource_log($ref)['data'], 'notes'))->toContain('Edited Location');
    }
    expect(get_resource_data($outside, false))->toMatchArray(['geo_lat' => null, 'geo_long' => null, 'mapzoom' => null]);
    expect(save_resource_data_multi($collection, [], ['editlocation' => 'yes', 'location' => 'invalid']))
        ->toContain($GLOBALS['lang']['location-validation-error']);
    expect((float) get_resource_data($first, false)['geo_lat'])->toBe(51.5);
});

it('rechecks cached members for a later lock before writing any bulk changes', function () use (&$fixtures): void {
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Bulk lock ' . generateRandomTestID(8));
    $owner = $fixtures->user('lock' . generateRandomTestID(8), 2);
    $field = $fixtures->field('Bulk lock test');
    foreach ([$fixtures->resource(1, 0), $fixtures->resource(1, 0)] as $ref) {
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        update_field($ref, $field, 'Original');
    }
    [$first, $last] = get_collection_resources($collection);
    $cached = get_resource_data($last, false);
    expect(update_resource_lock($last, true, $owner))->toBeTrue();
    $GLOBALS['get_resource_data_cache'][$last] = $cached;

    $result = save_resource_data_multi($collection, [], [
        "editthis_field_{$field}" => 'yes',
        "modeselect_{$field}" => 'RT',
        "field_{$field}" => 'Changed',
    ]);
    expect($result)->toBe([$GLOBALS['lang']['error-edit_locked_resources'] . $last])
        ->and(get_data_by_field($first, $field, true))->toBe('Original')
        ->and(get_data_by_field($last, $field, true))->toBe('Original');
});

it('finds the latest edit across batches with missing rows and ties', function () use (&$fixtures): void {
    $first = $fixtures->resource(1, 0);
    $last = $fixtures->resource(1, 0);
    foreach ([$first, $last] as $ref) {
        resource_log($ref, LOG_CODE_EDITED, $GLOBALS['view_title_field'], '', 'before', 'after');
    }
    $time = '2030-01-01 00:00:00';
    ps_query('UPDATE resource SET modified = ? WHERE ref = ?', ['s', $time, 'i', $last]);
    $batch = array_fill(0, SYSTEM_DATABASE_IDS_CHUNK_SIZE, $first);
    $missing = array_fill(0, SYSTEM_DATABASE_IDS_CHUNK_SIZE, 0);
    $result = get_last_resource_edit_array([...$missing, ...$batch, $last]);
    expect((int) $result['ref'])->toBe($last)
        ->and($result['time'])->toBe($time)
        ->and(get_last_resource_edit_array($missing))->toBeFalse();

    ps_query('UPDATE resource SET modified = ? WHERE ref = ?', ['s', $time, 'i', $first]);
    expect((int) get_last_resource_edit_array([$last, $first])['ref'])->toBe($first)
        ->and((int) get_last_resource_edit_array([...$batch, $last])['ref'])->toBe($first);
});
