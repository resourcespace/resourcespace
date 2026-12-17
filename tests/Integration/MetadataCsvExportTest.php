<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/csv_export_functions.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'usergroup', 'userref', 'userdata',
        'resource_access_cache', 'get_resource_data_cache', 'download_access_cache', 'udata_cache',
        'csv_export_add_original_size_url_column', 'hide_real_filepath',
        'config_show_performance_footer', 'querylog', 'querytime', 'querycount', 'plugins', 'hook_cache',
    ]);
});

it('includes original links only when the user may download the original', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $resource = $fixtures->resource(1, 0, file_extension: 'txt');
    $original = get_resource_path($resource, true, '', true, 'txt');
    expect(file_put_contents($original, 'Original CSV link ' . $id))->toBeGreaterThan(0);
    $denied_group = $fixtures->group('CSV preview only ' . $id, 's,g,f*,X1_');
    $allowed_group = $fixtures->group('CSV downloaders ' . $id, 's,g,f*');
    $denied_user = $fixtures->user('csvpreview' . $id, $denied_group);
    $allowed_user = $fixtures->user('csvdownload' . $id, $allowed_group);
    $GLOBALS['csv_export_add_original_size_url_column'] = true;
    $GLOBALS['hide_real_filepath'] = false;
    $output = get_temp_dir() . '/csv_original_link_' . $id . '.csv';
    $fixtures->onCleanup(static function () use ($output): void {
        if (is_file($output)) {
            unlink($output);
        }
    });
    $export_link = static function (int $user) use ($resource, $output): string {
        setup_user(get_user($user));
        $GLOBALS['download_access_cache'] = [];
        expect(generateResourcesMetadataCSV([$resource], outputfile: $output))->toBeTrue();
        $stream = fopen($output, 'rb');
        expect($stream)->not->toBeFalse();
        try {
            $columns = fgetcsv($stream, escape: '');
            $row = fgetcsv($stream, escape: '');
            expect($columns)->toBeArray()->and($row)->toBeArray();
            return (string) array_combine($columns, $row)[$GLOBALS['lang']['collection_download_original']];
        } finally {
            fclose($stream);
        }
    };

    expect($export_link($denied_user))->toBe('');
    $link = $export_link($allowed_user);
    expect($link)->not->toBeEmpty()
        ->and($link)->toContain('txt');

    ps_query('UPDATE usergroup SET download_limit = 1 WHERE ref = ?', ['i', $allowed_group]);
    unset($GLOBALS['udata_cache'][$allowed_user]);
    setup_user(get_user($allowed_user));
    resource_log($resource, LOG_CODE_DOWNLOADED, '');
    expect(get_user_downloads($allowed_user, $GLOBALS['user_dl_days']))->toBe(1)
        ->and($export_link($allowed_user))->toBe('');
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('exports the selected resources with the correct metadata and field visibility for each mode', function (
    bool $personal_only,
    bool $all_fields,
    bool $has_shape,
    bool $has_technical,
    bool $from_collection = false,
) use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $person_label = 'Contributors ' . $id;
    $shape_label = 'Shape ' . $id;
    $technical_label = 'Technical ' . $id;
    $hidden_label = 'Restricted ' . $id;
    $people = $fixtures->field($person_label, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $shape = $fixtures->field($shape_label);
    $technical = $fixtures->field($technical_label);
    $hidden = $fixtures->field($hidden_label);
    foreach ([
        [$people, 1, 1], [$shape, 0, 1], [$technical, 0, 0], [$hidden, 0, 1],
    ] as [$field, $personal, $include]) {
        $columns = array_intersect_key(get_resource_type_field_columns(), ['personal_data' => true, 'include_in_csv_export' => true]);
        expect(save_resource_type_field($field, $columns, ['personal_data' => $personal, 'include_in_csv_export' => $include]))
            ->toBeTrue();
    }
    $first = set_node(null, $people, 'Contributor A', null, 10);
    $second = set_node(null, $people, 'Contributor B', null, 20);
    $rows = [];
    foreach ([[1, [$first, $second], 'Circle'], [1, [$first], 'Triangle'], [2, [$second], 'Square']] as [$type, $nodes, $name]) {
        $ref = $fixtures->resource($type, 0);
        $errors = [];
        add_resource_nodes($ref, $nodes);
        $value = "Technical note for {$name}";
        expect(update_field($ref, $shape, $name, $errors))->toBeTrue()
            ->and(update_field($ref, $technical, $value, $errors))->toBeTrue()
            ->and(update_field($ref, $hidden, 'Hidden fixture', $errors))->toBeTrue();
        $type_names[$ref] = get_resource_type_name($type);
        $rows[$ref] = [$name, $value, implode(', ', array_map(
            static fn (int $node): string => $node === $first ? 'Contributor A' : 'Contributor B',
            $nodes
        ))];
    }
    $group = $fixtures->group('CSV readers ' . $id, "s,g,f*,f-{$hidden}");
    $user = $fixtures->user('csv_' . $id, $group);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'offline_job_queue' => false]);
    $session = $server->signInFixtureUser($user);
    $expected_refs = array_keys($rows);
    $path = '/pages/search.php?' . http_build_query(['search' => '!list' . implode(':', $expected_refs)]);
    $menu = '';
    if ($from_collection) {
        $collection = $fixtures->collection($user, 'Metadata export ' . $id);
        array_pop($expected_refs);
        foreach ($expected_refs as $member) {
            expect(add_resource_to_collection($member, $collection))->toBeTrue();
        }
        $path = '/pages/collections.php?collection=' . $collection;
        $menu = '//select[@id="collections_action_selection_bottom_' . $collection . '"]';
    }
    $results = $server->request($path, headers: $session);
    expect($results['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($results['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $url = (new DOMXPath($document))->evaluate('string(' . $menu . '//option[@value="csv_export_results_metadata"]/@data-url)');
    expect($url)->toStartWith('/pages/csv_export_results_metadata.php?');
    $form = $server->request($url, headers: $session);
    expect($form['status'])->toBe(200);
    $selector = '//form[contains(@action,"csv_export_results_metadata.php")]';
    $fields = LocalTestServer::hiddenFields($form['body'], $selector);
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $download = $server->request('/pages/csv_export_results_metadata.php', [
        'submit' => 'true', 'personaldata' => $personal_only ? 'true' : '', 'allavailable' => $all_fields ? 'true' : '',
    ] + $fields, $session);
    expect($download['status'])->toBe(200)->and($download['headers']['content-disposition'])->toContain('.csv');
    $handle = fopen('php://temp', 'w+b');
    fwrite($handle, $download['body']);
    rewind($handle);
    expect($handle)->toBeResource();
    try {
        $headers = fgetcsv($handle, escape: '');
        expect($headers)->toContain($person_label)->not->toContain($hidden_label);
        expect(in_array($shape_label, $headers, true))->toBe($has_shape);
        expect(in_array($technical_label, $headers, true))->toBe($has_technical);
        $refs = [];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $ref = (int) $row[0];
            $refs[] = $ref;
            $values = array_combine($headers, $row);
            expect($values[$person_label])->toBe($rows[$ref][2])
                ->and($values[$GLOBALS['lang']['resourcetype']])->toBe($type_names[$ref])
                ->and($values[$GLOBALS['lang']['status']])->toBe($GLOBALS['lang']['status0']);
            if ($has_shape) {
                expect($values[$shape_label])->toBe($rows[$ref][0]);
            }
            if ($has_technical) {
                expect($values[$technical_label])->toBe($rows[$ref][1]);
            }
        }
        expect($refs)->toEqualCanonicalizing($expected_refs);
    } finally {
        fclose($handle);
    }
})->with([
    'personal fields' => [true, false, false, false],
    'ordinary collection export' => [false, false, true, false, true],
    'ordinary export' => [false, false, true, false],
    'all visible data' => [false, true, true, true],
]);

it('omits hidden metadata only for resources with restricted access', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $visible = $fixtures->field('Visible CSV ' . $id);
    $hidden = $fixtures->field('Restricted CSV ' . $id);
    ps_query(
        'UPDATE resource_type_field SET include_in_csv_export = 1 WHERE ref IN (?, ?)',
        ['i', $visible, 'i', $hidden]
    );
    ps_query('UPDATE resource_type_field SET hide_when_restricted = 1 WHERE ref = ?', ['i', $hidden]);
    clear_query_cache('schema');
    $full = $fixtures->resource(1, 0);
    $restricted = $fixtures->resource(1, 0);
    foreach ([$full, $restricted] as $ref) {
        $errors = [];
        expect(update_field($ref, $visible, 'Visible ' . $ref, $errors))->toBeTrue()
            ->and(update_field($ref, $hidden, 'Secret ' . $ref, $errors))->toBeTrue();
    }
    expect(put_resource_data($restricted, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();

    $group = $fixtures->group('CSV restricted readers ' . $id, 's,g,f*');
    setup_user(get_user($fixtures->user('csvreader' . $id, $group)));
    unset($GLOBALS['resource_access_cache'][$full], $GLOBALS['resource_access_cache'][$restricted]);
    unset($GLOBALS['get_resource_data_cache'][$full], $GLOBALS['get_resource_data_cache'][$restricted]);
    expect(get_resource_access($full))->toBe(RESOURCE_ACCESS_FULL)
        ->and(get_resource_access($restricted))->toBe(RESOURCE_ACCESS_RESTRICTED);

    $file = get_temp_dir() . '/csv_restricted_' . $id . '.csv';
    $fixtures->onCleanup(static function () use ($file): void {
        if (file_exists($file)) {
            unlink($file);
        }
    });
    expect(generateResourcesMetadataCSV([$full, $restricted], outputfile: $file))->toBeTrue();
    $handle = fopen($file, 'rb');
    expect($handle)->not->toBeFalse();
    try {
        $columns = fgetcsv($handle, escape: '');
        $rows = [];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $rows[(int) $row[0]] = array_combine($columns, $row);
        }
    } finally {
        fclose($handle);
    }
    expect($rows[$full]['Restricted CSV ' . $id])->toBe('Secret ' . $full)
        ->and($rows[$restricted]['Restricted CSV ' . $id])->toBe('')
        ->and($rows[$restricted]['Visible CSV ' . $id])->toBe('Visible ' . $restricted);
});

it('writes a header-only CSV when every selected resource is inaccessible', function () use (&$fixtures): void {
    $denied = $fixtures->resource(1, 0);
    expect(put_resource_data($denied, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $group = $fixtures->group('CSV denied ' . generateRandomTestID(10), 's,g,f*');
    setup_user(get_user($fixtures->user('csv_denied_' . generateRandomTestID(10), $group)));
    unset($GLOBALS['resource_access_cache'][$denied], $GLOBALS['get_resource_data_cache'][$denied]);
    expect(get_resource_access($denied))->toBe(RESOURCE_ACCESS_CONFIDENTIAL);

    $file = get_temp_dir() . '/csv_denied_' . generateRandomTestID(10) . '.csv';
    $fixtures->onCleanup(static function () use ($file): void {
        if (is_file($file)) {
            unlink($file);
        }
    });
    expect(generateResourcesMetadataCSV([$denied], outputfile: $file))->toBeTrue();
    $handle = fopen($file, 'rb');
    expect($handle)->not->toBeFalse();
    try {
        expect(fgetcsv($handle, escape: ''))->toContain($GLOBALS['lang']['resourceids'])
            ->and(fgetcsv($handle, escape: ''))->toBeFalse();
    } finally {
        fclose($handle);
    }
});

it('keeps accessible CSV rows after a fully denied batch', function () use (&$fixtures): void {
    $denied = $fixtures->resource(1, 0);
    $allowed = $fixtures->resource(1, 0);
    expect(put_resource_data($denied, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $group = $fixtures->group('CSV mixed ' . generateRandomTestID(10), 's,g,f*');
    setup_user(get_user($fixtures->user('csv_mixed_' . generateRandomTestID(10), $group)));
    unset(
        $GLOBALS['resource_access_cache'][$denied],
        $GLOBALS['resource_access_cache'][$allowed],
        $GLOBALS['get_resource_data_cache'][$denied],
        $GLOBALS['get_resource_data_cache'][$allowed]
    );
    expect(get_resource_access($denied))->toBe(RESOURCE_ACCESS_CONFIDENTIAL)
        ->and(get_resource_access($allowed))->toBe(RESOURCE_ACCESS_FULL);

    $file = get_temp_dir() . '/csv_mixed_' . generateRandomTestID(10) . '.csv';
    $fixtures->onCleanup(static function () use ($file): void {
        if (is_file($file)) {
            unlink($file);
        }
    });
    $selection = array_merge(array_fill(0, 2000, $denied), [$allowed]);
    expect(generateResourcesMetadataCSV($selection, outputfile: $file))->toBeTrue();
    $handle = fopen($file, 'rb');
    expect($handle)->not->toBeFalse();
    try {
        expect(fgetcsv($handle, escape: ''))->toContain($GLOBALS['lang']['resourceids']);
        $row = fgetcsv($handle, escape: '');
        expect($row)->toBeArray()
            ->and((int) $row[0])->toBe($allowed)
            ->and(fgetcsv($handle, escape: ''))->toBeFalse();
    } finally {
        fclose($handle);
    }
});

it('selects ordered CSV IDs once and respects workflow and access filters', function () use (&$fixtures): void {
    $field = $fixtures->field('CSV order', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $field, 'Export order', null, 10);
    $refs = [];
    foreach ([2, 3, 1, 0] as $hits) {
        $ref = $fixtures->resource(1, 0);
        $refs[] = $ref;
        add_resource_nodes($ref, [$node]);
        ps_query('UPDATE resource_node SET hit_count = ? WHERE resource = ? AND node = ?', [
            'i', $hits, 'i', $ref, 'i', $node,
        ]);
    }
    add_resource_nodes($fixtures->resource(1, 2), [$node]);
    expect(put_resource_data($refs[3], ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $term = "@@{$node}";
    $GLOBALS['config_show_performance_footer'] = true;
    foreach ([['s', 'g', 'f*', 'v'], ['s', 'g', 'f*']] as $permissions) {
        $GLOBALS['userpermissions'] = $permissions;
        foreach (['relevance', 'resourceid', 'date'] as $order) {
            foreach (['asc', 'desc'] as $sort) {
                $page = do_search($term, '1', $order, '0', [0, 10], $sort, return_refs_only: true);
                $GLOBALS['querylog'] = [];
                $ids = csv_export_resource_refs($term, '1', $order, '0', $sort, null);
                expect($ids)->toBe(array_column($page['data'], 'ref'))
                    ->and($ids)->toHaveCount(in_array('v', $permissions) ? 4 : 3);
                $searches = array_filter(
                    array_keys($GLOBALS['querylog']),
                    static fn(string $sql): bool => str_contains($sql, ' FROM resource r JOIN resource_type')
                        || str_contains($sql, ' FROM resource r LEFT OUTER JOIN resource_custom_access')
                );
                expect($searches)->toHaveCount(1)
                    ->and($GLOBALS['querylog'][reset($searches)]['dupe'])->toBe(1);
            }
        }
    }
});

it('requests a page in provider order when exporting search results', function () use (&$fixtures): void {
    $refs = [$fixtures->resource(1, 0), $fixtures->resource(1, 0)];
    $windows = [];
    $GLOBALS['plugins'] = [];
    $GLOBALS['hook_cache'] = [
        'search_provider_select|' . ($GLOBALS['pagename'] ?? '') => [
            static function (SearchProviderRequest $request) use (&$windows, $refs): Closure {
                $windows[] = $request->ctx->fetchrows;
                return static fn (): SearchProviderResult => new SearchProviderResult($refs, count($refs));
            },
        ],
    ];

    $ids = csv_export_resource_refs('export' . generateRandomTestID(16), '', 'resourceid', '0', 'desc', null);
    expect($windows)->toBe([[0, SYSTEM_CSV_SEARCH_CHUNK_SIZE]])
        ->and($ids)->toBe($refs);
});
