<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'use_native_input_for_date_field', 'get_resource_data_cache',
        'resource_type_config_override_last', 'configs_overwritten', 'execution_lockout',
        'resource_access_cache', 'k', 'internal_share_access', 'collection_sheet_max_resources',
        'plugins', 'hook_cache', 'emu_irn_field', 'emu_resource_types', 'tms_link_modules_saved_mappings',
    ]);
    $GLOBALS['k'] = '';
    $GLOBALS['internal_share_access'] = false;
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('saves standard widget values and copies the persisted value to collection members only', function (
    int $type,
    bool $native_date
) use (&$fixtures): void {
    $GLOBALS['use_native_input_for_date_field'] = $native_date;
    $field = $fixtures->field('Sheet widget', 0, $type);
    $prefix = 'field_' . $field;
    $source = $fixtures->resource(1, 0);
    $target = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Sheet ' . generateRandomTestID(16));
    expect(add_resource_to_collection($source, $collection))->toBeTrue()
        ->and(add_resource_to_collection($target, $collection))->toBeTrue();

    $values = [$prefix => "First\nvalue"];
    if (in_array($type, $GLOBALS['FIXED_LIST_FIELD_TYPES'], true)) {
        $node = set_node(null, $field, 'Sheet option', null, 1);
        expect($node)->toBeInt();
        $values = ['nodes' => [$field => [$node]]];
    } elseif ($type === FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE) {
        $values = [$prefix => "<p><strong>Rich value</strong></p>\r\n<p>Second paragraph</p>"];
    } elseif ($type === FIELD_TYPE_DATE_RANGE) {
        $values = [$prefix . '_start-y' => '2020', $prefix . '_end-y' => '2022'];
    } elseif (in_array($type, $GLOBALS['DATE_FIELD_TYPES'], true)) {
        $values = [$prefix => '2026-10-30', $prefix . '-y' => '2026', $prefix . '-m' => '10', $prefix . '-d' => '30'];
    }
    $resources = get_collection_sheet_resources($collection);
    expect(array_keys($resources))->toEqualCanonicalizing([$source, $target]);

    $checksum = get_collection_sheet_fields($source, $field)[$field]['checksum'];
    $_POST = $values + [$prefix . '_checksum' => $checksum];
    expect(save_resource_data($source, false, $field))->toBeTrue();

    $checksum = get_collection_sheet_fields($source, $field)[$field]['checksum'];
    $_POST = $values + ['resource' => $source, 'field' => $field, $prefix . '_checksum' => $checksum];
    $saved = save_collection_sheet_cell($resources);
    expect($saved['status'])->toBe(200)
        ->and($saved['data']['errors'])->toBe([])
        ->and($saved['data']['checksum'])->toBe(get_collection_sheet_fields($source, $field)[$field]['checksum']);

    $_POST = ['resource' => $source, 'field' => $field, $prefix . '_checksum' => $saved['data']['checksum']];
    $copied = set_collection_sheet_field_for_all($collection, $resources);
    expect($copied['status'])->toBe(200)
        ->and($copied['data']['errors'])->toBe([])
        ->and(get_data_by_field($source, $field))->not->toBe('')
        ->and(get_data_by_field($target, $field))->toBe(get_data_by_field($source, $field))
        ->and(get_data_by_field($outside, $field))->toBe('');

    if ($type === FIELD_TYPE_CHECK_BOX_LIST) {
        $other = set_node(null, $field, 'Existing target option', null, 2);
        add_resource_nodes($target, [$other]);
        $_POST['sheet_mode'] = 'add';
        expect(set_collection_sheet_field_for_all($collection, $resources)['data']['errors'])->toBe([])
            ->and(get_resource_nodes($target, $field))->toEqualCanonicalizing([$node, $other]);
        expect(save_resource_type_field(
            $field,
            array_intersect_key(get_resource_type_field_columns(), ['omit_when_copying' => true]),
            ['omit_when_copying' => 1]
        ))->toBeTrue();
        expect(set_collection_sheet_field_for_all($collection, $resources)['status'])->toBe(403)
            ->and(get_collection_sheet_data($resources, 0)['bulk_counts'])->not->toHaveKey($field);
    }

    if ($type === FIELD_TYPE_DATE_AND_OPTIONAL_TIME) {
        $request = ['resource' => $source, 'field' => $field, $prefix . '_checksum' => $saved['data']['checksum']];
        foreach ([
            ['y' => '2026', 'm' => '02', 'd' => '31'],
            ['y' => '2026', 'd' => '12'],
            ['m' => '02'],
            ['y' => '2026', 'm' => '02', 'd' => '28', 'i' => '05'],
        ] as $parts) {
            $_POST = $request;
            foreach ($parts as $part => $value) {
                $_POST[$prefix . '-' . $part] = $value;
            }
            expect(save_collection_sheet_cell($resources)['status'])->toBe(400)
                ->and(get_data_by_field($source, $field))->toBe('2026-10-30');
        }
        $_POST = [
            'resource' => $source, 'field' => $field, $prefix . '_checksum' => $saved['data']['checksum'],
            $prefix . '-y' => '-0044', $prefix . '-m' => '03', $prefix . '-d' => '15',
        ];
        $saved = save_collection_sheet_cell($resources);
        expect($saved['data']['errors'])->toBe([]);
        $_POST = ['resource' => $source, 'field' => $field, $prefix . '_checksum' => $saved['data']['checksum']];
        expect(set_collection_sheet_field_for_all($collection, $resources)['data']['errors'])->toBe([])
            ->and(get_data_by_field($target, $field))->toBe('-0044-03-15');

        $_POST[$prefix . '-y'] = '2026';
        $partial = save_collection_sheet_cell($resources);
        expect($partial['data']['errors'])->toBe([]);
        $_POST = ['resource' => $source, 'field' => $field, $prefix . '_checksum' => $partial['data']['checksum']];
        expect(set_collection_sheet_field_for_all($collection, $resources)['data']['errors'])->toBe([])
            ->and(get_data_by_field($target, $field))->toBe('2026-00-00');
    }
})->with([
    'single-line text' => [FIELD_TYPE_TEXT_BOX_SINGLE_LINE, false],
    'multiline text' => [FIELD_TYPE_TEXT_BOX_MULTI_LINE, false],
    'large multiline text' => [FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE, false],
    'formatted text' => [FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE, false],
    'category tree' => [FIELD_TYPE_CATEGORY_TREE, false],
    'warning message' => [FIELD_TYPE_WARNING_MESSAGE, false],
    'date range' => [FIELD_TYPE_DATE_RANGE, false],
    'checkbox' => [FIELD_TYPE_CHECK_BOX_LIST, false],
    'dropdown' => [FIELD_TYPE_DROP_DOWN_LIST, false],
    'radio' => [FIELD_TYPE_RADIO_BUTTONS, false],
    'keywords' => [FIELD_TYPE_DYNAMIC_KEYWORDS_LIST, false],
    'date and time' => [FIELD_TYPE_DATE_AND_OPTIONAL_TIME, false],
    'expiry date' => [FIELD_TYPE_EXPIRY_DATE, false],
    'date supplied by selects' => [FIELD_TYPE_DATE, false],
    'date supplied by native control' => [FIELD_TYPE_DATE, true],
]);

it('uses the target resource type to validate and copy required sheet dates', function () use (&$fixtures): void {
    $native = $fixtures->resource(1, 0);
    $parts = $fixtures->resource(2, 0);
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Mixed sheet dates');
    expect(add_resource_to_collection($native, $collection))->toBeTrue()
        ->and(add_resource_to_collection($parts, $collection))->toBeTrue();
    $field = $fixtures->field('Required sheet date', 0, FIELD_TYPE_DATE);
    expect(save_resource_type_field(
        $field,
        array_intersect_key(get_resource_type_field_columns(), ['required' => true]),
        ['required' => 1]
    ))->toBeTrue();

    $GLOBALS['execution_lockout'] = false;
    $code = '$use_native_input_for_date_field = true;';
    foreach ([1 => '//SIG' . sign_code($code) . "\n" . $code, 2 => ''] as $type => $config) {
        $previous = ps_value('SELECT config_options AS value FROM resource_type WHERE ref = ?', ['i', $type], '');
        $fixtures->onCleanup(static fn () => save_resource_type($type, ['config_options' => $previous]));
        save_resource_type($type, ['config_options' => $config]);
    }
    $resources = get_collection_sheet_resources($collection);
    $prefix = 'field_' . $field;
    $request = static fn(int $ref): array => [
        'resource' => $ref,
        'field' => $field,
        $prefix . '_checksum' => get_collection_sheet_fields($ref, $field)[$field]['checksum'],
    ];
    unset($GLOBALS['resource_type_config_override_last'], $GLOBALS['configs_overwritten']['resource_type']);
    $GLOBALS['use_native_input_for_date_field'] = false;

    $_POST = $request($native) + [$prefix => '2024-02-29'];
    $saved = save_collection_sheet_cell($resources);
    expect($saved['status'])->toBe(200)
        ->and($saved['data']['errors'])->toBe([])
        ->and(get_data_by_field($native, $field))->toBe('2024-02-29');

    $_POST = $request($native);
    expect(set_collection_sheet_field_for_all($collection, $resources)['data']['errors'])->toBe([])
        ->and(get_data_by_field($parts, $field))->toBe('2024-02-29');
    $_POST = $request($parts) + [$prefix => '2025-03-01'];
    expect(save_collection_sheet_cell($resources)['status'])->toBe(400)
        ->and(get_data_by_field($parts, $field))->toBe('2024-02-29');

    $_POST = $request($parts) + [$prefix . '-y' => '2025', $prefix . '-m' => '03', $prefix . '-d' => '01'];
    expect(save_collection_sheet_cell($resources)['data']['errors'])->toBe([]);
    $_POST = $request($parts);
    expect(set_collection_sheet_field_for_all($collection, $resources)['data']['errors'])->toBe([])
        ->and(get_data_by_field($native, $field))->toBe('2025-03-01');
});

it('omits fields the user cannot edit and rejects direct single and bulk edits', function () use (&$fixtures): void {
    $field = $fixtures->field('Edit permitted');
    $denied = $fixtures->field('Edit denied');
    $readonly = $fixtures->field('Field excluded from download write-back');
    $source = $fixtures->resource(1, 0);
    $target = $fixtures->resource(1, 0);
    $document = $fixtures->resource(2, 0);
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Sheet ' . generateRandomTestID(16));
    foreach ([$source, $target, $document] as $ref) {
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
    }
    expect(save_resource_type_field(
        $readonly,
        array_intersect_key(get_resource_type_field_columns(), ['read_only' => true]),
        ['read_only' => 1]
    ))->toBeTrue();
    expect(update_field($source, $denied, 'Keep source'))->toBeTrue()
        ->and(update_field($target, $denied, 'Keep target'))->toBeTrue();

    $GLOBALS['userpermissions'][] = 'F*';
    $GLOBALS['userpermissions'][] = 'F-' . $field;
    $GLOBALS['userpermissions'][] = 'F-' . $readonly;
    $GLOBALS['userpermissions'][] = 'F-' . $denied;
    $resources = get_collection_sheet_resources($collection);
    expect(get_collection_sheet_editor($resources, $source, $denied)['status'])->toBe(200);
    $GLOBALS['userpermissions'] = array_diff($GLOBALS['userpermissions'], ['F-' . $denied]);
    $sheet = get_collection_sheet_data($resources, 0, 1000);
    expect($sheet['pager']['per_page'])->toBe(COLLECTION_SHEET_MAX_PAGE_SIZE)
        ->and($sheet['columns'])->toHaveKeys([$field, $readonly])
        ->not->toHaveKey($denied);
    expect(get_collection_sheet_editor($resources, $source, $denied))->toBe([
        'status' => 403, 'message' => $GLOBALS['lang']['sheet_cell_unavailable'],
    ]);
    $prefix = 'field_' . $denied;
    $_POST = [
        'resource' => $source, 'field' => $denied, $prefix => 'Replacement',
        $prefix . '_checksum' => md5('Keep source'),
    ];
    $field_denied = ['status' => 403, 'data' => ['errors' => [$GLOBALS['lang']['sheet_cell_unavailable']]]];
    expect(save_collection_sheet_cell($resources))->toBe($field_denied);
    expect(set_collection_sheet_field_for_all($collection, $resources))->toBe($field_denied)
        ->and(get_data_by_field($source, $denied))->toBe('Keep source')
        ->and(get_data_by_field($target, $denied))->toBe('Keep target');

    $GLOBALS['userpermissions'][] = 'T2';
    $resources = get_collection_sheet_resources($collection, $member_count);
    expect($member_count)->toBe(3)
        ->and(array_keys($resources))->toEqualCanonicalizing([$source, $target]);
    $_POST = [
        'resource' => $source, 'field' => $field,
        "field_{$field}_checksum" => get_collection_sheet_fields($source, $field)[$field]['checksum'],
    ];
    expect(set_collection_sheet_field_for_all($collection, $resources))->toBe([
        'status' => 403, 'data' => ['errors' => [$GLOBALS['lang']['sheet_bulk_unavailable']]],
    ])
        ->and(get_data_by_field($target, $field))->toBe('');
});

it('copies a type-specific field across pages and skips unrelated resource types', function () use (&$fixtures): void {
    $field = $fixtures->field('Sheet document field', [2, 3]);
    $source = $fixtures->resource(2, 0);
    $document = $fixtures->resource(2, 0);
    $video = $fixtures->resource(3, 0);
    $photo = $fixtures->resource(1, 0);
    $owner = $fixtures->user('sheetlock' . generateRandomTestID(12));
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Sheet ' . generateRandomTestID(16));
    foreach ([$source, $document, $video, $photo] as $resource) {
        expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    }
    expect(update_resource_lock($photo, true, $owner))->toBeTrue()
        ->and(update_field($source, $field, 'Matching types only'))->toBeTrue();

    $resources = get_collection_sheet_resources($collection);
    $source_page = array_search($source, array_keys($resources), true);
    expect($source_page)->toBeInt();
    $sheet = get_collection_sheet_data($resources, $source_page, 1);
    expect(array_keys($sheet['rows']))->toBe([$source])
        ->and($sheet['bulk_counts'][$field])->toBe(3);
    $_POST = [
        'resource' => $source, 'field' => $field,
        "field_{$field}_checksum" => get_collection_sheet_fields($source, $field)[$field]['checksum'],
    ];
    expect(set_collection_sheet_field_for_all($collection, $resources))->toBe([
        'status' => 200, 'data' => ['errors' => []],
    ])->and(get_data_by_field($document, $field))->toBe('Matching types only')
        ->and(get_data_by_field($video, $field))->toBe('Matching types only')
        ->and(get_data_by_field($photo, $field))->toBe('');
});

it('reports all target locks before writing and rejects attempts to open or save a locked cell', function () use (
    &$fixtures
): void {
    $field = $fixtures->field('Sheet locks');
    $source = $fixtures->resource(1, 0);
    $target = $fixtures->resource(1, 0);
    $locked = [$fixtures->resource(1, 0), $fixtures->resource(1, 0)];
    $owner = $fixtures->user('sheetlock' . generateRandomTestID(12));
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Sheet ' . generateRandomTestID(16));
    foreach ([$source, $target, ...$locked] as $ref) {
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
    }
    foreach ($locked as $ref) {
        expect(update_resource_lock($ref, true, $owner))->toBeTrue();
    }
    expect(update_field($source, $field, 'Source value'))->toBeTrue();

    $resources = get_collection_sheet_resources($collection);
    $first = get_collection_sheet_data($resources, 0, 1);
    $last = get_collection_sheet_data($resources, 9999, 1);
    expect($first['rows'])->toHaveCount(1)->and($first['pager']['next'])->toBe(1)
        ->and($last['pager']['current'])->toBe(4)
        ->and($last['pager']['next'])->toBeNull();
    expect(get_collection_sheet_data($resources, 0)['locks'])->toHaveCount(2);
    expect(get_collection_sheet_editor($resources, $locked[0], $field)['status'])->toBe(403);
    $prefix = 'field_' . $field;
    $_POST = ['resource' => $source, 'field' => $field, $prefix . '_checksum' => md5('Source value')];
    $result = set_collection_sheet_field_for_all($collection, $resources);
    expect($result['status'])->toBe(403)
        ->and($result['data']['errors'][0])->toContain('(2)', (string) $locked[0], (string) $locked[1]);
    $_POST = [
        'resource' => $locked[0], 'field' => $field, $prefix => 'No change',
        $prefix . '_checksum' => md5(''),
    ];
    expect(save_collection_sheet_cell($resources)['status'])->toBe(403);
    foreach ([$target, ...$locked] as $ref) {
        expect(get_data_by_field($ref, $field))->toBe('');
    }
});

it('preserves required fields, checksum conflicts and collection membership', function () use (&$fixtures): void {
    $field = $fixtures->field('Sheet required field');
    $prefix = 'field_' . $field;
    $source = $fixtures->resource(1, 0);
    $target = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Sheet ' . generateRandomTestID(16));
    expect(add_resource_to_collection($source, $collection))->toBeTrue()
        ->and(add_resource_to_collection($target, $collection))->toBeTrue();
    expect(update_field($source, $field, 'Concurrent edit'))->toBeTrue();
    $resources = get_collection_sheet_resources($collection);
    $submit = ['resource' => $source, 'field' => $field, $prefix => 'Replacement', $prefix . '_checksum' => md5('')];

    $_POST = $submit;
    expect(save_collection_sheet_cell($resources)['data']['errors'])->not->toBeEmpty();
    $_POST = $submit;
    expect(set_collection_sheet_field_for_all($collection, $resources)['status'])->toBe(409)
        ->and(get_data_by_field($target, $field))->toBe('');
    $_POST = array_replace($submit, [$prefix . '_checksum' => '']);
    expect(save_collection_sheet_cell($resources)['status'])->toBe(400);
    $_POST = array_replace($submit, ['resource' => $outside]);
    expect(save_collection_sheet_cell($resources)['status'])->toBe(403)
        ->and(get_data_by_field($outside, $field))->toBe('');

    expect(save_resource_type_field(
        $field,
        array_intersect_key(get_resource_type_field_columns(), ['required' => true]),
        ['required' => 1]
    ))->toBeTrue();
    $_POST = array_replace($submit, [
        $prefix => '',
        $prefix . '_checksum' => md5('Concurrent edit'),
    ]);
    expect(save_collection_sheet_cell($resources)['data']['errors'])->not->toBeEmpty()
        ->and(get_data_by_field($source, $field))->toBe('Concurrent edit');
});

it('bounds large-text pages and bulk edits to 200 resources', function () use (&$fixtures): void {
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Large sheet ' . generateRandomTestID(16));
    $fields = [
        $fixtures->field('Extracted text A', 0, FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE),
        $fixtures->field('Extracted text B', 0, FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE),
        $fixtures->field('Extracted text C', 0, FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE),
    ];
    $text = str_repeat('Long extracted paragraph with several words. ', 240);
    $refs = [];
    for ($i = 0; $i <= COLLECTION_SHEET_MAX_PAGE_SIZE; $i++) {
        $ref = $fixtures->resource(1, 0);
        $refs[] = $ref;
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        // Reuse a handful of distinct field values while still storing full text on every row.
        foreach ($fields as $field) {
            expect(update_field($ref, $field, $text . ($i % 11)))->toBeTrue();
        }
    }
    expect(strlen(get_data_by_field($refs[0], $fields[0])))->toBeGreaterThan(10000);

    $resources = get_collection_sheet_resources($collection, $count);
    expect($count)->toBe(COLLECTION_SHEET_MAX_PAGE_SIZE + 1);
    $first_page = get_collection_sheet_data($resources, 0, 1000);
    expect($first_page['rows'])->toHaveCount(COLLECTION_SHEET_MAX_PAGE_SIZE)
        ->and($first_page['pager']['total'])->toBe(2);
    foreach ($first_page['rows'] as $cells) {
        foreach ($fields as $field) {
            expect(strlen($cells[$field]['preview']))->toBeLessThan(520);
        }
    }

    $_POST = ['resource' => $refs[0], 'field' => $fields[0]];
    $response = set_collection_sheet_field_for_all($collection, $resources);
    expect($response['status'])->toBe(403)
        ->and($response['data']['errors'][0])->toContain((string) COLLECTION_SHEET_MAX_BULK);

    $outside = array_pop($refs);
    expect(remove_resource_from_collection($outside, $collection))->toBeTrue();
    $resources = get_collection_sheet_resources($collection);
    $source = $refs[0];
    $field = $fields[0];
    $checksum = get_collection_sheet_fields($source, $field)[$field]['checksum'];
    $_POST = ['resource' => $source, 'field' => $field, "field_{$field}_checksum" => $checksum];
    $response = set_collection_sheet_field_for_all($collection, $resources);
    expect($response['status'])->toBe(200)->and($response['data']['errors'])->toBe([]);
    expect(get_data_by_field($refs[199], $field))->toBe($text . '0')
        ->and(get_data_by_field($outside, $field))->toBe($text . '2');

    $GLOBALS['collection_sheet_max_resources'] = 199;
    expect(get_collection_sheet_resources($collection, $count))->toBe([])
        ->and($count)->toBe(200);
});

it('checks saved parent nodes for conditional cell submissions', function () use (&$fixtures): void {
    $parent = $fixtures->field('Sheet parent', 0, FIELD_TYPE_CHECK_BOX_LIST, 'sheetparent');
    $child = $fixtures->field('Sheet conditional value');
    $settings = ['required' => 1, 'display_condition' => 'sheetparent=Yes'];
    $columns = array_intersect_key(get_resource_type_field_columns(), $settings);
    expect(save_resource_type_field($child, $columns, $settings))->toBeTrue();
    $yes = set_node(null, $parent, 'Yes', null, 1);
    $ref = $fixtures->resource(1, 0);
    $resources = [$ref => get_resource_data($ref)];
    $_POST = [
        'resource' => $ref, 'field' => $child, "field_{$child}_displayed" => 'block',
        "field_{$child}_checksum" => md5(''), "field_{$child}" => 'Accepted',
        'nodes' => [$parent => [$yes]],
    ];
    expect(save_collection_sheet_cell($resources)['status'])->toBe(403);
    add_resource_nodes($ref, [$yes]);
    unset($_POST['nodes']);
    expect(save_collection_sheet_cell($resources)['data']['errors'])->toBe([])
        ->and(get_data_by_field($ref, $child))->toBe('Accepted');
    $_POST["field_{$child}"] = '';
    $_POST["field_{$child}_checksum"] = md5('Accepted');
    expect(save_collection_sheet_cell($resources)['data']['errors'])->toHaveKey($child)
        ->and(get_data_by_field($ref, $child))->toBe('Accepted')
        ->and(get_resource_nodes($ref, $parent))->toBe([$yes]);
});

it('routes configured collection identifiers to the full editor and rejects direct sheet writes', function () use (
    &$fixtures
): void {
    $id = $fixtures->field('Sheet identifier');
    $normal = $fixtures->field('Sheet ordinary field');
    $ref = $fixtures->resource(1, 0);
    $resources = [$ref => get_resource_data($ref)];
    $plugins = $GLOBALS['plugins'];
    try {
        foreach (['emu', 'tms_link'] as $plugin) {
            $GLOBALS['plugins'] = [$plugin];
            $GLOBALS['hook_cache'] = [];
            require_once get_plugin_path($plugin) . '/hooks/all.php';
            $GLOBALS['emu_irn_field'] = $id;
            $GLOBALS['emu_resource_types'] = [1];
            $GLOBALS['tms_link_modules_saved_mappings'] = plugin_encode_complex_configs([
                ['rs_uid_field' => $id, 'applicable_resource_types' => [1]],
            ]);
            $_POST = ['field' => $id, 'resource' => $ref, "field_{$id}" => '123', "field_{$id}_checksum" => md5('')];
            expect(get_collection_sheet_fields($ref, $id, true)[$id]['editable'])->toBeFalse()
                ->and(get_collection_sheet_editor($resources, $ref, $normal)['status'])->toBe(200)
                ->and(save_collection_sheet_cell($resources)['status'])->toBe(403)
                ->and(get_data_by_field($ref, $id))->toBe('');
        }
    } finally {
        $GLOBALS['plugins'] = $plugins;
        $GLOBALS['hook_cache'] = [];
    }
});
