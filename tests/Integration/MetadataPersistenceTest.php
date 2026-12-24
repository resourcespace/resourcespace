<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'field_column_string_separator', 'data_joins', 'view_title_field', 'use_native_input_for_date_field',
        'userpermissions', 'language', 'defaultlanguage', 'edit_contributed_by', 'use_error_exception',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('does not let a web request drop a configured joined metadata column', function () use (&$fixtures): void {
    $field = $fixtures->field('Protected join ' . generateRandomTestID(12), 1);
    $resource = $fixtures->resource(1, 0);
    $GLOBALS['data_joins'] = [$field];
    check_db_structs();
    expect(update_field($resource, $field, 'preserve joined data'))->toBeTrue();
    $column = 'field' . $field;
    $column_exists = static fn (): int => (int) ps_value(
        'SELECT COUNT(*) AS value FROM INFORMATION_SCHEMA.COLUMNS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        ['s', 'resource', 's', $column],
        0
    );
    expect($column_exists())->toBe(1);

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url,
        'session_autologout' => false,
        'data_joins' => [$field],
    ]);
    $headers = $server->signInFixtureUser((int) $GLOBALS['userref']);
    $response = $server->request('/pages/tools/update_data_joins.php?remove=' . $field, headers: $headers);
    expect($column_exists())->toBe(1)
        ->and($response['status'])->toBe(403)
        ->and(ps_value('SELECT ' . $column . ' AS value FROM resource WHERE ref = ?', ['i', $resource], ''))
        ->toBe('preserve joined data');
});

it('stores text, category paths and translated keywords and logs their changes', function () use (&$fixtures): void {
    $title = $fixtures->field('Editable title', 1);
    $tree = $fixtures->field('Editable category tree', 1, FIELD_TYPE_CATEGORY_TREE);
    $keywords = $fixtures->field('Translated dynamic keywords', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $resource = $fixtures->resource(1, 0);
    $GLOBALS['view_title_field'] = $title;
    check_db_structs();
    $errors = [];
    expect(update_field($resource, $title, 'Cheddar', $errors))->toBeTrue()
        ->and(get_data_by_field($resource, $title))->toBe('Cheddar')
        ->and(get_resource_data($resource, false)['field' . $title])->toBe('Cheddar');
    $log = get_resource_log($resource, 1, ['r.type' => LOG_CODE_EDITED])['data'][0];
    expect($log['title'])->toBe('Editable title')->and($log['diff'])->toBe('+ Cheddar');

    $fruit = set_node(null, $tree, 'Fruit', null, 10);
    $apple = set_node(null, $tree, 'Apple', $fruit, 10);
    set_node(null, $tree, 'Pear', $fruit, 20);
    expect(update_field($resource, $tree, 'Apple' . NODE_NAME_STRING_SEPARATOR . 'Fruit', $errors))->toBeTrue()
        ->and(get_resource_nodes($resource, $tree))->toEqualCanonicalizing([$fruit, $apple])
        ->and(get_data_by_field($resource, $tree))->toBe('Fruit/Apple');
    $log = get_resource_log($resource, 1, ['r.type' => LOG_CODE_EDITED])['data'][0];
    expect($log['title'])->toBe('Editable category tree')
        ->and(explode("\n", $log['diff']))->toEqualCanonicalizing(['+ Fruit/Apple', '+ Fruit']);

    $GLOBALS['language'] = 'en';
    $GLOBALS['defaultlanguage'] = 'en';
    $option = set_node(null, $keywords, '~en:Edit properties~fr:Modifier les proprietes', null, null);
    $GLOBALS['userpermissions'][] = 'bdk' . $keywords;
    expect(update_field($resource, $keywords, 'Edit properties', $errors))->toBeTrue()
        ->and(get_resource_nodes($resource, $keywords))->toBe([$option]);
});

it('preserves the stored date when an invalid edit is rejected', function (string $entry_point) use (&$fixtures): void {
    $GLOBALS['use_native_input_for_date_field'] = true;
    $field = $fixtures->field('Validated date', 1, FIELD_TYPE_DATE);
    $first = $fixtures->resource(1, 0);
    $resources = [$first];
    $collection = null;
    if ($entry_point === 'batch') {
        $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Date edit ' . generateRandomTestID(10));
        $resources[] = $fixtures->resource(1, 0);
        foreach ($resources as $ref) {
            expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        }
    }
    $save_date = static function (string $value) use ($entry_point, $first, $field, $collection): array|bool {
        if ($entry_point === 'batch') {
            return save_resource_data_multi($collection, [], [
                'field_' . $field => $value, 'editthis_field_' . $field => 'yes', 'modeselect_' . $field => 'RT',
            ]);
        }
        if ($entry_point === 'autosave') {
            $_POST = ['field_' . $field => $value];
            return save_resource_data($first, false, $field);
        }
        $errors = [];
        return update_field($first, $field, $value, $errors, false) ? true : $errors;
    };

    expect($save_date('2023-04-18'))->toBeTrue();
    $invalid = $save_date('01-04-2022');
    expect($invalid)->toBeArray()->toHaveCount(1);
    foreach ($resources as $ref) {
        expect(get_data_by_field($ref, $field))->toBe('2023-04-18');
    }
})->with(['direct update', 'autosave', 'batch']);

it('honours disabled options and stores joined field values in configured order', function (bool $bulk) use (&$fixtures): void {
    $checkbox = $fixtures->field('Checkbox data', 1, FIELD_TYPE_CHECK_BOX_LIST, '', true);
    $tree = $fixtures->field('Tree data', 1, FIELD_TYPE_CATEGORY_TREE, '', true);
    $dropdown = $fixtures->field('Dropdown data', 1, FIELD_TYPE_DROP_DOWN_LIST);
    $scanned = set_node(null, $checkbox, '~en:Scanned negative~fr:Negatif scanne', null, 20);
    $digital = set_node(null, $checkbox, '~en:Digital camera~fr:Appareil photo', null, 10);
    $inactive = set_node(null, $checkbox, 'Inactive checkbox', null, 30);
    $replacement = set_node(null, $dropdown, 'Replacement', null, 10);
    $retired = set_node(null, $dropdown, 'Retired', null, 20);
    $colours = set_node(null, $tree, 'Colours', null, 10);
    $red = set_node(null, $tree, 'Red', $colours, 20);
    $black = set_node(null, $tree, 'Black', $colours, 10);
    $numbers = set_node(null, $tree, 'Numbers', null, 20);
    expect(toggle_active_state_for_nodes([$inactive, $retired]))->toEqual([$inactive => 0, $retired => 0]);
    $resources = [$fixtures->resource(1, 0)];
    $collection = null;
    if ($bulk) {
        $resources[] = $fixtures->resource(1, 0);
        $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Joined metadata ' . generateRandomTestID(10));
        foreach ($resources as $ref) {
            expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        }
    }
    $GLOBALS['field_column_string_separator'] = '|:|';
    $GLOBALS['data_joins'] = array_merge($GLOBALS['data_joins'], [$checkbox, $tree]);
    check_db_structs();
    $save_nodes = static function (int $field, array $nodes, string $mode = 'RT') use ($bulk, $collection, $resources): void {
        if ($bulk) {
            expect(save_resource_data_multi($collection, [], [
                'nodes' => [$field => $nodes], 'editthis_field_' . $field => 'yes', 'modeselect_' . $field => $mode,
            ]))->toBeTrue();
        } else {
            $_POST = ['nodes' => [$field => $nodes]];
            expect(save_resource_data($resources[0], false, $field))->toBeTrue();
        }
    };

    $save_nodes($checkbox, [$scanned, $digital]);
    $save_nodes($tree, [$colours, $red, $black]);
    foreach ($resources as $ref) {
        expect(get_resource_nodes($ref, $checkbox))->toEqualCanonicalizing([$scanned, $digital]);
        $data = get_resource_data($ref, false);
        expect($data['field' . $checkbox])->toBe('~en:Digital camera~fr:Appareil photo|:|~en:Scanned negative~fr:Negatif scanne')
            ->and($data['field' . $tree])->toBe('Colours|:|Colours/Black|:|Colours/Red');
    }

    $save_nodes($checkbox, [$scanned, $inactive, $digital]);
    foreach ($resources as $ref) {
        expect(get_resource_nodes($ref, $checkbox))->toEqualCanonicalizing([$scanned, $digital]);
        add_resource_nodes($ref, [$inactive, $retired], false, false);
    }

    $save_nodes($checkbox, [$digital]);
    $save_nodes($dropdown, [$replacement]);
    foreach ($resources as $ref) {
        expect(get_resource_nodes($ref, $checkbox))->toEqualCanonicalizing([$digital, $inactive])
            ->and(get_resource_nodes($ref, $dropdown))->toBe([$replacement]);
    }
    if ($bulk) {
        $save_nodes($tree, [$numbers, $colours, $red, $black], 'AP');
        foreach ($resources as $ref) {
            expect(get_resource_data($ref, false)['field' . $tree])->toBe('Colours|:|Colours/Black|:|Colours/Red|:|Numbers');
        }
    }
})->with(['autosave' => false, 'batch' => true]);

it('autosaves only accepted fixed list options to the joined value, checksum and log', function (
    int $type,
) use (&$fixtures): void {
    $field = $fixtures->field('Autosave selection', 1, $type, '', true);
    $GLOBALS['field_column_string_separator'] = '|';
    $GLOBALS['data_joins'][] = $field;
    check_db_structs();
    $resource = $fixtures->resource(1, 0);
    $retained = set_node(null, $field, 'Retired', null, 10);
    $accepted = set_node(null, $field, 'Current', null, 20);
    $unassigned = set_node(null, $field, 'Unavailable', null, 30);
    add_resource_nodes($resource, [$retained], false, false);
    expect(toggle_active_state_for_nodes([$retained, $unassigned]))->toEqual([$retained => 0, $unassigned => 0]);

    $checksum = get_resource_field_checksum(['type' => $type], [$retained, $accepted]);
    $_POST = ['nodes' => [$field => [$unassigned, $accepted]]];
    expect(save_resource_data($resource, false, $field))->toBeTrue()
        ->and(get_resource_nodes($resource, $field))->toEqualCanonicalizing([$retained, $accepted])
        ->and(get_resource_data($resource, false)['field' . $field])->toBe('Retired|Current')
        ->and($GLOBALS['new_checksums'][$field])->toBe($checksum);
    $log = get_resource_log($resource, 1, ['r.type' => LOG_CODE_EDITED])['data'];
    expect($log[0])->toMatchArray(['title' => 'Autosave selection', 'diff' => '+ Current']);

    // A conflict on another field must leave both representations of this field unchanged.
    $other = $fixtures->field('Conflicting selection', 1, FIELD_TYPE_CHECK_BOX_LIST);
    $_POST = ['field_' . $field . '_checksum' => $checksum, 'field_' . $other . '_checksum' => 'stale'];
    $errors = save_resource_data($resource, false, [$field, $other]);
    expect($errors)->toBeArray()->toHaveKey($other)
        ->and(get_resource_nodes($resource, $field))->toEqualCanonicalizing([$retained, $accepted])
        ->and(get_resource_data($resource, false)['field' . $field])->toBe('Retired|Current');

    // The edit widget omits inactive choices, even when the resource still holds them.
    $_POST = ['field_' . $field . '_checksum' => $checksum];
    expect(save_resource_data($resource, false, $field))->toBeTrue()
        ->and(get_resource_nodes($resource, $field))->toBe([$retained])
        ->and(get_resource_data($resource, false)['field' . $field])->toBe('Retired');
})->with(['checkboxes' => FIELD_TYPE_CHECK_BOX_LIST, 'category tree' => FIELD_TYPE_CATEGORY_TREE]);

it('preserves formatting in valid rich text and rejects disallowed markup', function (
    string $html,
    bool $valid,
) use (&$fixtures): void {
    $field = $fixtures->field('Formatted metadata', 1, FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE);
    $resource = $fixtures->resource(1, 0);
    $_POST = ['field_' . $field => $html];

    $result = save_resource_data($resource, false, $field);
    if ($valid) {
        expect($result)->toBeTrue()->and(get_data_by_field($resource, $field))->toBe($html);
    } else {
        expect($result)->toBe([$field => 'Formatted metadata: ' . $GLOBALS['lang']['save-error-invalid']])
            ->and(get_data_by_field($resource, $field))->toBe('');
    }
})->with([
    'formatted content' => ['<p><span style="text-decoration: underline;">A</span> <strong>bold</strong> <em>example</em></p>', true],
    'script element' => ['<p>Invalid content</p><script>console.log("fixture");</script>', false],
    'event handler' => ['<p><a href="#" onclick="console.log(1)">Link</a></p>', false],
    'script link' => ['<p><a href="javascript:console.log(1)">Link</a></p>', false],
]);

it('saves both date range endpoints and replaces them on the next form save', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    $range = $fixtures->field('Collection date range', 1, FIELD_TYPE_DATE_RANGE);
    $_POST = [
        "field_{$range}_start-y" => '2021',
        "field_{$range}_start-m" => '01',
        "field_{$range}_start-d" => '15',
        "field_{$range}_end-y" => '2021',
        "field_{$range}_end-m" => '07',
        "field_{$range}_end-d" => '09',
    ];
    expect(save_resource_data($resource, false, $range))->toBeTrue()
        ->and(array_column(get_data_by_field($resource, $range, false), 'name'))
        ->toEqualCanonicalizing(['2021-01-15', '2021-07-09']);

    $_POST = ["field_{$range}_edtf" => '2023-01-09/2024-02-20'];
    expect(save_resource_data($resource, false, $range))->toBeTrue()
        ->and(array_column(get_data_by_field($resource, $range, false), 'name'))
        ->toEqualCanonicalizing(['2023-01-09', '2024-02-20']);

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($fixtures->user('rangeviewer' . generateRandomTestID(10), 3));
    $response = $server->request('/pages/view/info.php?ajax=true&modal=true&ref=' . $resource, headers: $headers);
    expect($response['status'])->toBe(200);
    $doc = new DOMDocument();
    $doc->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $value = (new DOMXPath($doc))->evaluate(
        'normalize-space(//h3[normalize-space(.)="Collection date range"]/following-sibling::p[1])'
    );
    expect($value)->toBe('2023-01-09' . DATE_RANGE_SEPARATOR . '2024-02-20');
});

it('omits disabled fields and excludes private metadata from the external view', function () use (&$fixtures): void {
    $ref = $fixtures->resource(1, 0);
    $visible = $fixtures->field('Public summary', 1);
    $private = $fixtures->field('Internal summary', 1);
    $disabled = $fixtures->field('Disabled summary', 1);
    $errors = [];
    foreach ([$visible, $private, $disabled] as $field) {
        expect(update_field($ref, $field, 'Stored description ' . $field, $errors))->toBeTrue();
    }
    $columns = array_intersect_key(get_resource_type_field_columns(), ['active' => true, 'external_user_access' => true]);
    expect(save_resource_type_field($visible, $columns, ['active' => 1, 'external_user_access' => 1]))->toBeTrue()
        ->and(save_resource_type_field($private, $columns, ['active' => 1, 'external_user_access' => 0]))->toBeTrue()
        ->and(save_resource_type_field($disabled, $columns, ['active' => 0]))->toBeTrue();

    $internal = array_column(get_resource_field_data($ref), 'value', 'ref');
    $external = array_column(get_resource_field_data($ref, external_access: true), 'value', 'ref');
    expect($internal[$private])->toBe('Stored description ' . $private)
        ->and($external[$visible])->toBe('Stored description ' . $visible);
    expect($internal)->not->toHaveKey($disabled);
    expect($external)->not->toHaveKey($disabled)->not->toHaveKey($private);

    $owner = (int) $GLOBALS['userref'];
    $key = generate_resource_access_key($ref, $owner, RESOURCE_ACCESS_FULL, '', '');
    expect($key)->toBeString()->not->toBeEmpty();
    $fixtures->onCleanup(static fn () => delete_resource_access_key($ref, $key));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $reader = $fixtures->user('metadataaudience' . generateRandomTestID(10), 3);
    $member = $server->request(
        '/pages/view/info.php?ajax=true&modal=true&ref=' . $ref,
        headers: $server->signInFixtureUser($reader)
    );
    $guest = $server->request(
        generateURL('/pages/view/info.php', ['ref' => $ref, 'k' => $key, 'ajax' => 'true', 'modal' => 'true']),
        headers: $server->sessionHeaders('')
    );
    expect($member['status'])->toBe(200)->and($member['body'])->toContain($internal[$private], $internal[$visible])
        ->and($guest['status'])->toBe(200)->and($guest['body'])->toContain($internal[$visible])
        ->not->toContain($internal[$private], 'Stored description ' . $disabled);
});

it('links each displayed metadata pill to the matching resource search', function (int $type, bool $multiple) use (
    &$fixtures,
): void {
    $id = generateRandomTestID(12);
    $user = $fixtures->user('pillreader' . $id, 3);
    $session = generateSecureKey(32);
    ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
        's', $session, 'i', $user,
    ]);
    $field = $fixtures->field('Catalogue medium ' . $id, 1, $type);
    $labels = ['Glass plate', 'Paper print', 'Film negative'];
    $nodes = [];
    foreach ($labels as $index => $label) {
        $nodes[] = set_node(null, $field, $label, null, ($index + 1) * 10);
    }
    [$glass, $paper, $film] = $nodes;
    $both = $fixtures->resource(1, 0);
    $paper_only = $fixtures->resource(1, 0);
    $film_only = $fixtures->resource(1, 0);
    add_resource_nodes($both, $multiple ? [$glass, $paper] : [$glass]);
    add_resource_nodes($paper_only, $multiple ? [$paper] : [$glass]);
    add_resource_nodes($film_only, [$film]);

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->sessionHeaders($session);
    $view = $server->request('/pages/view/info.php?ajax=true&modal=true&ref=' . $both, headers: $headers);
    expect($view['status'])->toBe(200);
    $document = new DOMDocument();
    // The info panel is an HTML fragment without the page's UTF-8 declaration.
    $document->loadHTML('<meta charset="UTF-8">' . $view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $links = $xpath->query('//a[div[@class="fixedlistnodepill"]]');
    $pills = [];
    foreach ($links as $link) {
        $label = str_replace("\u{200B}", '', trim($link->textContent));
        if (in_array($label, $labels, true)) {
            $pills[$label] = $link->getAttribute('href');
        }
    }
    $expected = $multiple
        ? [$labels[0] => [$glass, [$both]], $labels[1] => [$paper, [$both, $paper_only]]]
        : [$labels[0] => [$glass, [$both, $paper_only]]];
    expect(array_keys($pills))->toEqualCanonicalizing(array_keys($expected));
    foreach ($expected as $label => [$node, $refs]) {
        $url = parse_url($pills[$label]);
        expect($url['path'])->toBe('/pages/search.php');
        parse_str($url['query'], $query);
        expect($query['search'])->toBe(NODE_TOKEN_PREFIX . $node);
        $results = $server->request($url['path'] . '?' . $url['query'], headers: $headers);
        expect($results['status'])->toBe(200);
        $document->loadHTML($results['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $cards = (new DOMXPath($document))->query('//*[@id="CentralSpace"]//*[starts-with(@id, "ResourceShell")]');
        $actual = [];
        foreach ($cards as $card) {
            $actual[] = (int) substr($card->getAttribute('id'), strlen('ResourceShell'));
        }
        expect($actual)->toEqualCanonicalizing($refs);
    }
})->with([
    'checkbox list' => [FIELD_TYPE_CHECK_BOX_LIST, true],
    'dropdown' => [FIELD_TYPE_DROP_DOWN_LIST, false],
    'category tree' => [FIELD_TYPE_CATEGORY_TREE, true],
    'dynamic keywords' => [FIELD_TYPE_DYNAMIC_KEYWORDS_LIST, true],
    'radio buttons' => [FIELD_TYPE_RADIO_BUTTONS, false],
]);

it('lets an editor save only the individually permitted metadata fields', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $editable = $fixtures->field('Editable caption ' . $id, 1);
    $locked = $fixtures->field('Read-only caption ' . $id, 1);
    $resource = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($resource, $editable, 'Old caption', $errors))->toBeTrue()
        ->and(update_field($resource, $locked, 'Protected caption', $errors))->toBeTrue();

    $group = $fixtures->group('Field editors ' . $id, 's,g,e0,f*,F*,F-' . $editable);
    $user = $fixtures->user('fieldeditor' . $id, $group);
    setup_user(get_user($user));
    expect(get_edit_access($resource))->toBeTrue()
        ->and(metadata_field_edit_access($editable))->toBeTrue()
        ->and(metadata_field_edit_access($locked))->toBeFalse();
    $_POST = [
        'field_' . $editable => 'New caption',
        'field_' . $locked => 'Disallowed change',
    ];
    expect(save_resource_data($resource, false, [$editable, $locked]))->toBeTrue();
    expect(get_data_by_field($resource, $editable))->toBe('New caption')
        ->and(get_data_by_field($resource, $locked))->toBe('Protected caption');
});

it('renders the metadata edit control with its required marker, number input and help for the assigned resource type', function () use (
    &$fixtures,
): void {
    $id = generateRandomTestID(10);
    $admin = $fixtures->user('metadata_controls_' . $id, 3);
    $session = generateSecureKey(32);
    ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
        's', $session, 'i', $admin,
    ]);
    $photo = $fixtures->resource(1, 0);
    $document = $fixtures->resource(2, 0);
    $fixtures->field('Catalogue keywords ' . $id, 1, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $field = $fixtures->field('Catalogue number ' . $id, 1);
    $help = 'Enter the numeric catalogue reference.';
    $columns = array_intersect_key(get_resource_type_field_columns(), array_fill_keys([
        'active', 'required', 'field_constraint', 'help_text',
    ], true));
    expect(save_resource_type_field($field, $columns, [
        'active' => 1, 'required' => 1, 'field_constraint' => 1, 'help_text' => $help,
    ]))->toBeTrue();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->sessionHeaders($session);
    $edit = static function (int $resource, bool $expect_number = false) use (
        $server,
        $headers,
        $field,
    ): Dom\XPath | DOMXPath {
        $response = $server->request('/pages/edit.php?ref=' . $resource, headers: $headers);
        expect($response['status'])->toBe(200);
        if ($expect_number) {
            expect(preg_match('/<input\b[^>]*\sname="field_' . $field . '"[^>]*>/i', $response['body'], $input_markup))
                ->toBe(1, "The edit page did not return an input for metadata field {$field}.");
            expect(preg_match_all('/\stype\s*=/i', $input_markup[0]))
                ->toBe(1, "Metadata field {$field} must have exactly one type attribute.");
        }
        if (class_exists(Dom\HTMLDocument::class)) {
            $page = Dom\HTMLDocument::createFromString($response['body'], LIBXML_NOERROR | Dom\HTML_NO_DEFAULT_NS);
            $xpath = new Dom\XPath($page);
        } else {
            // The legacy parser can treat closing tags in JavaScript strings as HTML.
            $html = preg_replace('~(<script\b[^>]*>).*?(</script\s*>)~is', '$1$2', $response['body']);
            $page = new DOMDocument();
            $page->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($page);
        }
        expect($xpath->evaluate('count(//form[@id="mainform"])'))
            ->toBe(1.0, 'The response did not contain a parsed edit form.');
        return $xpath;
    };
    $input = '//form[@id="mainform"]//input[@name="field_' . $field . '"]';
    $xpath = $edit($photo, expect_number: true);
    expect($xpath->evaluate('count(' . $input . ')'))
        ->toBe(1.0, "Metadata field {$field} was in the response but was not found in the parsed edit form.");
    expect($xpath->evaluate('string(' . $input . '/@type)'))->toBe('number');
    expect($xpath->evaluate('normalize-space(//label[@for="field_' . $field . '"]/sup)'))->toBe('*');
    expect($xpath->evaluate('normalize-space(//div[@id="help_' . $field . '"])'))->toBe($help);
    expect($edit($document)->evaluate('count(' . $input . ')'))->toBe(0.0);

    update_resource_type_field_resource_types($field, [2]);
    expect($edit($photo)->evaluate('count(' . $input . ')'))->toBe(0.0)
        ->and($edit($document)->evaluate('count(' . $input . ')'))->toBe(1.0);

    expect(save_resource_type_field($field, $columns, ['active' => 0]))->toBeTrue();
    expect($edit($document)->evaluate('count(' . $input . ')'))->toBe(0.0);
});

it('changes a contributor only when the setting and editor permission allow it', function (
    bool $enabled,
    bool $admin,
) use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $contributor = $fixtures->user('original_contributor_' . $id);
    $new_name = 'new_contributor_' . $id;
    $new_contributor = $fixtures->user($new_name);
    $ref = $fixtures->resource(1, 0, $contributor);
    $GLOBALS['use_error_exception'] = true;
    $GLOBALS['edit_contributed_by'] = $enabled;
    $GLOBALS['userpermissions'] = $admin ? ['e0', 'v'] : ['e0'];
    $new_value_applied = $enabled && $admin;
    $existing_post = $_POST;

    try {
        $_POST = ['created_by' => (string) $new_contributor];
        expect(save_resource_data($ref, false))->toBeTrue();
    } finally {
        $_POST = $existing_post;
    }
    expect((int) get_resource_data($ref, false)['created_by'])
        ->toBe($new_value_applied ? $new_contributor : $contributor);
    $log = bypass_permissions(['v'], get_resource_log(...), [
        $ref, 1, ['r.type' => LOG_CODE_CREATED_BY_CHANGED],
    ])['data'];
    expect($log)->toHaveCount($new_value_applied ? 1 : 0);
    if ($new_value_applied) {
        expect($log[0]['diff'])->toContain($new_name);
    }
})->with([
    'admin with the setting' => [true, true],
    'admin without the setting' => [false, true],
    'editor without administrative permission' => [true, false],
]);

it('applies field order and full-width text to the assigned tab in edit and view', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/tab_functions.php';
    $id = generateRandomTestID(12);
    $admin = $fixtures->user('fieldlayout' . $id, 3);
    $ref = $fixtures->resource(1, 0);
    $name = 'Catalogue details ' . $id;
    $tab = create_tab(['name' => $name]);
    expect($tab)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_tabs([$tab]));
    $heading = 'Short title ' . $id;
    $caption = 'Long description ' . $id;
    // The view offers a tab selector only when at least two panels have content.
    $summary = $fixtures->field('Summary ' . $id, 1, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
    expect(update_field($ref, $summary, 'Summary on the default tab'))->toBeTrue();
    $first = $fixtures->field($heading, 1, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
    $second = $fixtures->field($caption, 1, FIELD_TYPE_TEXT_BOX_MULTI_LINE);
    $long = str_repeat('An illustrated catalogue description. ', 30) . 'End of description.';
    expect(update_field($ref, $first, 'Catalogue record'))->toBeTrue()
        ->and(update_field($ref, $second, $long))->toBeTrue();
    $columns = array_intersect_key(get_resource_type_field_columns(), array_flip(['order_by', 'full_width', 'tab']));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'tabs_on_edit' => true]);
    $headers = $server->signInFixtureUser($admin);
    foreach ([false, true] as $swap) {
        foreach ([$first, $second] as $idx => $field) {
            expect(save_resource_type_field($field, $columns, [
                'tab' => $tab, 'order_by' => ($swap ? 2 - $idx : $idx + 1) * 10, 'full_width' => $field === $second,
            ]))->toBeTrue();
        }
        $expected = $swap ? [$caption, $heading] : [$heading, $caption];
        foreach (['edit', 'view'] as $page_name) {
            $path = $page_name === 'edit' ? '/pages/edit.php?ref=' : '/pages/view/info.php?ajax=true&modal=true&ref=';
            $page = $server->request($path . $ref, headers: $headers);
            expect($page['status'])->toBe(200);
            $document = new DOMDocument();
            $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            if ($page_name === 'edit') {
                $tab_id = $xpath->evaluate("string(//div[a[normalize-space(.)='{$name}']]/@id)");
                expect($tab_id)->toStartWith('tabswitch');
                $panel_id = str_replace('tabswitch', 'tab', $tab_id);
            } else {
                $panel_id = $xpath->evaluate(
                    "string(//a[@role='tab' and normalize-space(.)='{$name}']/@aria-controls)"
                );
                expect($panel_id)->toBe("resource-metadata-{$ref}-{$tab}");
            }
            $panel = "//*[@id='{$panel_id}']";
            $titles = $page_name === 'edit'
                ? $xpath->query($panel . "//label[@for='field_{$first}' or @for='field_{$second}']")
                : $xpath->query($panel . "//h3[normalize-space(.)='{$heading}' or normalize-space(.)='{$caption}']");
            expect(array_map(static fn ($node) => trim($node->textContent), iterator_to_array($titles)))->toBe($expected);
            if ($page_name === 'view') {
                $body = $xpath->evaluate("string({$panel}//div[contains(@class,'clearerleft item ')][h3='{$caption}']/p)");
                expect(trim($body))->toBe($long);
            }
        }
    }
});

it('switches the edit dropdown from configured node order to alphabetical order', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $resource = $fixtures->resource(1, 0);
    $field = $fixtures->field('Cataloguing status ' . $id, 1, FIELD_TYPE_DROP_DOWN_LIST);
    $ordered = [];
    foreach (['Queued', 'Approved', 'Pending'] as $index => $value) {
        $ordered[] = set_node(null, $field, $value, null, 10 * ($index + 1));
    }
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($fixtures->user('optionorder' . $id, 3));
    foreach ([false, true] as $automatic) {
        expect(save_resource_type_field($field, ['active' => get_resource_type_field_columns()['active']], [
            'active' => 1, 'automatic_nodes_ordering' => (int) $automatic,
        ]))->toBeTrue();
        $page = $server->request('/pages/edit.php?ref=' . $resource, headers: $headers);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $options = (new DOMXPath($document))->query("//select[@name='nodes[{$field}]']/option");
        $visible = array_map(static fn ($option) => (int) $option->getAttribute('value'), iterator_to_array($options));
        expect(array_values(array_intersect($visible, $ordered)))->toBe($automatic ? [$ordered[1], $ordered[2], $ordered[0]] : $ordered);
    }
});

it('offers newly managed fixed list options on Edit and removes deleted options from Edit and View', function (
    int $type,
) use (&$fixtures): void {
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'edit_autosave' => true]);
    $headers = $server->signInFixtureUser($fixtures->user('optioneditor' . generateRandomTestID(10), 3));
    $resource = $fixtures->resource(1, 0);
    $field = $fixtures->field('Catalogue material', 1, $type, '', true);
    $other = set_node(null, $field, 'Paper', null, 10);
    $csrf = $GLOBALS['CSRF_token_identifier'];
    $get = static function (string $path) use ($server, $headers): string {
        $response = $server->request($path, headers: $headers);
        expect($response['status'])->toBe(200);
        return $response['body'];
    };
    $xpath = static function (string $html): DOMXPath {
        $document = new DOMDocument();
        // Exclude JavaScript strings containing closing form tags from the legacy HTML parser.
        $markup = preg_replace('~<script\b[^>]*>.*?</script\s*>~is', '', $html);
        $document->loadHTML($markup, LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($document);
    };

    $definition = $xpath($get('/pages/admin/admin_resource_type_field_edit.php?ref=' . $field));
    $link = $definition->evaluate('string(//a[contains(@href, "admin_manage_field_options.php?field=")]/@href)');
    $manage = parse_url($link);
    expect($manage['path'] ?? null)->toBe('/pages/admin/admin_manage_field_options.php')
        ->and($manage['query'] ?? null)->toBe('field=' . $field);
    $manage_path = $manage['path'] . '?' . $manage['query'];
    $admin = $get($manage_path);
    $token_for = static function (string $function) use ($admin, $csrf): string {
        $pattern = '~function ' . $function . '\([^)]*\).*?\b' . preg_quote($csrf, '~') . ':\s*"([^"]+)"~s';
        expect(preg_match($pattern, $admin, $match))->toBe(1);
        return $match[1];
    };
    $add = $server->request($manage_path, [
        'ajax' => 'true', 'submit_new_option' => 'add_new', 'new_option_name' => 'Metal',
        $csrf => $token_for('AddNode'),
    ], $headers);
    expect($add['status'])->toBe(200);
    $options = array_column(get_nodes($field), 'ref', 'name');
    expect($options)->toHaveKeys(['Paper', 'Metal']);
    $added = (int) $options['Metal'];
    $edit_path = '/pages/edit.php?ref=' . $resource;
    $edit = $xpath($get($edit_path));
    $control = match ($type) {
        FIELD_TYPE_DROP_DOWN_LIST => '//select[@name="nodes[' . $field . ']"]/option',
        FIELD_TYPE_CHECK_BOX_LIST => '//input[@type="checkbox" and @name="nodes[' . $field . '][]"]',
        FIELD_TYPE_RADIO_BUTTONS => '//input[@type="radio" and @name="nodes[' . $field . ']"]',
    };
    $old_option = $control . '[@value="' . $other . '"]';
    $new_option = $control . '[@value="' . $added . '"]';
    expect($edit->evaluate('count(' . $new_option . ')'))->toBe(1.0)
        ->and($edit->evaluate('count(' . $old_option . ')'))->toBe(1.0);
    $save = $server->request($edit_path, [
        $csrf => $edit->evaluate('string(//form[@id="mainform"]//input[@name="' . $csrf . '"]/@value)'),
        'autosave' => 'true', 'autosave_field' => $field,
        'field_' . $field . '_checksum' => $edit->evaluate('string(//*[@id="field_' . $field . '_checksum"]/@value)'),
        'nodes' => [$field => $type === FIELD_TYPE_CHECK_BOX_LIST ? [$added] : $added],
    ], $headers);
    expect($save['status'])->toBe(200)
        ->and(json_decode($save['body'], true, flags: JSON_THROW_ON_ERROR)['result'])->toBe('SAVED')
        ->and(get_resource_nodes($resource, $field))->toBe([$added]);

    $view_path = '/pages/view/info.php?ajax=true&modal=true&ref=' . $resource;
    $pill = '//a[div[@class="fixedlistnodepill" and normalize-space(.)="Metal"]]';
    expect($xpath($get($view_path))->evaluate('count(' . $pill . ')'))->toBe(1.0);
    $remove = $server->request($manage_path, [
        'ajax' => 'true', 'node_action' => 'delete', 'node_ref' => $added, $csrf => $token_for('DeleteNode'),
    ], $headers);
    expect($remove['status'])->toBe(200)->and(get_resource_nodes($resource, $field))->toBe([]);
    $edit = $xpath($get($edit_path));
    expect($edit->evaluate('count(' . $new_option . ')'))->toBe(0.0)
        ->and($edit->evaluate('count(' . $old_option . ')'))->toBe(1.0)
        ->and($xpath($get($view_path))->evaluate('count(' . $pill . ')'))->toBe(0.0);
})->with([
    'checkbox list' => FIELD_TYPE_CHECK_BOX_LIST,
    'dropdown list' => FIELD_TYPE_DROP_DOWN_LIST,
    'radio buttons' => FIELD_TYPE_RADIO_BUTTONS,
]);

it('saves every metadata field type from Edit and shows the field values on View and in the resource log', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, -2);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'edit_autosave' => true,
        'use_native_input_for_date_field' => false, 'check_edit_checksums' => true,
    ]);
    $editor = 'cataloguer' . generateRandomTestID(10);
    $headers = $server->signInFixtureUser($fixtures->user($editor, 3));
    $fields = [];
    $input = ['field_' . $GLOBALS['view_title_field'] => 'Illustrated works catalogue'];
    $display = [];
    $log_values = [];
    foreach (
        [
        FIELD_TYPE_TEXT_BOX_SINGLE_LINE => 'Catalogue caption',
        FIELD_TYPE_TEXT_BOX_MULTI_LINE => "First paragraph\nSecond paragraph",
        FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE => "Opening account\nClosing account",
        FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE => '<strong>Illustrated incunabula</strong>',
        FIELD_TYPE_WARNING_MESSAGE => 'Review publication consent',
        FIELD_TYPE_CHECK_BOX_LIST => 'Woodcut',
        FIELD_TYPE_DROP_DOWN_LIST => 'Engraving',
        FIELD_TYPE_RADIO_BUTTONS => 'Lithograph',
        FIELD_TYPE_CATEGORY_TREE => 'Relief',
        FIELD_TYPE_DYNAMIC_KEYWORDS_LIST => 'Etching',
        FIELD_TYPE_DATE => '2032-04-12',
        FIELD_TYPE_DATE_AND_OPTIONAL_TIME => '2033-05-13 14:25',
        FIELD_TYPE_EXPIRY_DATE => '2094-06-14',
        FIELD_TYPE_DATE_RANGE => '2035-07-15/2036-08-16',
        ] as $type => $value
    ) {
        $title = 'Catalogue field ' . $type;
        $field = $fixtures->field($title, 1, $type);
        $fields[$field] = $title;
        $name = 'field_' . $field;
        $display[$field] = strip_tags($value);
        $log_values[$field] = [$value];

        if (in_array($type, $GLOBALS['FIXED_LIST_FIELD_TYPES'], true)) {
            $node = set_node(null, $field, $value, null, 10);
            $single = in_array($type, [FIELD_TYPE_DROP_DOWN_LIST, FIELD_TYPE_RADIO_BUTTONS], true);
            $input['nodes'][$field] = $single ? $node : [$node];
        } elseif ($type === FIELD_TYPE_DATE_RANGE) {
            $log_values[$field] = explode('/', $value);
            foreach (array_combine(['_start', '_end'], $log_values[$field]) as $endpoint => $date) {
                [$input[$name . $endpoint . '-y'], $input[$name . $endpoint . '-m'], $input[$name . $endpoint . '-d']]
                    = explode('-', $date);
            }
            $display[$field] = implode(DATE_RANGE_SEPARATOR, $log_values[$field]);
        } elseif (in_array($type, $GLOBALS['DATE_FIELD_TYPES'], true)) {
            $input[$name . '-y'] = substr($value, 0, 4);
            $input[$name . '-m'] = substr($value, 5, 2);
            $input[$name . '-d'] = substr($value, 8, 2);
            $with_time = $type === FIELD_TYPE_DATE_AND_OPTIONAL_TIME;
            if ($with_time) {
                $input[$name . '-h'] = '14';
                $input[$name . '-i'] = '25';
            }
            $display[$field] = nicedate($value, $with_time);
        } else {
            $input[$name] = $value;
        }
    }

    $edit_path = '/pages/edit.php?ref=' . $resource;
    $edit = $server->request($edit_path, headers: $headers);
    expect($edit['status'])->toBe(200);
    $markup = preg_replace('~<script\b[^>]*>.*?</script\s*>~is', '', $edit['body']);
    $hidden = LocalTestServer::hiddenFields($markup, '//form[@id="mainform"]');
    expect($hidden)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    foreach (array_keys($fields) as $field) {
        expect($hidden)->toHaveKey('field_' . $field . '_checksum');
    }
    $saved = $server->request($edit_path . '&autosave=true', array_replace($hidden, $input), $headers);
    expect($saved['status'])->toBe(200);
    $result = json_decode($saved['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($result['errors'] ?? [])->toBeEmpty()->and($result['result'])->toBe('SAVED');

    $view = $server->request('/pages/view/info.php?ajax=true&modal=true&ref=' . $resource, headers: $headers);
    expect($view['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $log = array_column(get_resource_log($resource, -1, ['r.type' => LOG_CODE_EDITED])['data'], null, 'field');
    foreach ($fields as $field => $title) {
        $on_view = $xpath->evaluate('normalize-space(//h3[normalize-space(.)="' . $title . '"]/..)');
        expect($on_view)->toContain(preg_replace('/\s+/', ' ', $display[$field]))
            ->and($log)->toHaveKey($field)
            ->and($log[$field])->toMatchArray(['username' => $editor, 'title' => $title]);
        foreach ($log_values[$field] as $expected) {
            expect($log[$field]['diff'])->toContain($expected);
        }
    }
});

it('rejects a blank required field on edit and restores an available group default', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $ref = $fixtures->resource(1, 0);
    $short = 'publication' . $id;
    $field = $fixtures->field('Publication ' . $id, 1, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $short);
    $columns = array_intersect_key(get_resource_type_field_columns(), ['required' => true]);
    expect(save_resource_type_field($field, $columns, ['required' => 1]))->toBeTrue();
    $errors = [];
    $original = 'Original value ' . $id;
    $default = 'Editorial archive';
    expect(update_field($ref, $field, $original, $errors))->toBeTrue();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'edit_autosave' => true]);
    $group = $fixtures->group('Field editors ' . $id, 's,g,e0,f*');
    $editor = $fixtures->user('fieldeditor' . $id, $group);
    $headers = $server->signInFixtureUser($editor);
    $path = '/pages/edit.php?ref=' . $ref;
    foreach ([false, true] as $has_default) {
        if ($has_default) {
            expect(save_usergroup($group, ['resource_defaults' => $short . '=' . $default]))->toBeTrue();
        }
        $page = $server->request($path, headers: $headers);
        $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="mainform"]');
        expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $name = 'field_' . $field;
        $response = $server->request($path . '&autosave=true&autosave_field=' . $field, array_replace($form, [
            $name => '', $name . '_checksum' => md5($original), $name . '_displayed' => 'block',
        ]), $headers);
        expect($response['status'])->toBe(200);
        if (!$has_default) {
            expect($response['body'])->toContain($GLOBALS['lang']['requiredfield'])
                ->and(get_data_by_field($ref, $field))->toBe($original);
        } else {
            expect(get_data_by_field($ref, $field))->toBe($default);
        }
    }
});

it('loads selected dynamic keywords and keeps category paths with missing parents', function () use (&$fixtures): void {
    $field = $fixtures->field('Autocomplete', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $tree = $fixtures->field('Paths', 0, FIELD_TYPE_CATEGORY_TREE);
    $parent = set_node(null, $tree, 'Parent', null, 10);
    $child = set_node(null, $tree, 'Child', $parent, 20);
    $root = set_node(null, $tree, 'Root', null, 30);
    $first = set_node(null, $field, 'First', null, 10);
    $other = set_node(null, $field, 'Other', null, 20);
    $last = set_node(null, $field, 'Last', null, 30);
    $resource = $fixtures->resource(1, 0);
    add_resource_nodes($resource, [$first, $child, $root]);
    $selected = [];
    $fields = array_column(get_resource_field_data($resource, selected_nodes: $selected), null, 'ref');
    expect($selected)->toBe(get_resource_nodes($resource))
        ->and($fields[$tree]['nodes_values'])
        ->toBe(array_column(get_cattree_nodes_ordered($tree, $resource), 'name', 'ref'));
    $options = $fields[$field];
    node_field_options_override($options, selected_nodes: array_merge([$last], $selected));
    expect(array_keys($options['node_options']))->toBe([$first, $last]);
    node_field_options_override($options, selected_nodes: []);
    expect($options['node_options'])->toBeEmpty();
    node_field_options_override($options);
    expect(array_keys($options['node_options']))->toBe([$first, $other, $last]);
});
