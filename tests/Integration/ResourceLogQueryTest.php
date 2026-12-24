<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['userpermissions', 'lang', 'previous_file_alt_ref']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

$log_viewer = static function (IntegrationFixtures $fixtures, string $permissions): array {
    $id = generateRandomTestID(16);
    $group = $fixtures->group('Log viewer ' . $id, $permissions);
    $user = $fixtures->user('logviewer' . $id, $group);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'CSRF_enabled' => true]);
    $session = $server->signInFixtureUser($user);
    $headers = [...$session, 'X-Modal-Request: 1', 'X-Resource-Content: 1'];
    return [$server, $headers, $group, $session];
};

$revert_form = static function (array $page, int $resource, int $entry): array {
    expect($page['status'])->toBe(200);
    $selector = '//*[@data-resource-log-entry]//form[@data-resource-content-form and .//input[@name="revert_action"]]';
    $post = LocalTestServer::hiddenFields($page['body'], $selector);
    expect($post)->toHaveKey('revert_action', 'revert')
        ->and($post[$GLOBALS['CSRF_token_identifier']] ?? '')->not->toBeEmpty();
    $dom = new DOMDocument();
    $dom->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $route = parse_url((new DOMXPath($dom))->evaluate('string(' . $selector . '/@action)'));
    parse_str($route['query'] ?? '', $params);
    expect($route['path'])->toBe('/pages/view/log.php')
        ->and($params['ref'])->toBe((string) $resource)
        ->and($params['log_ref'])->toBe((string) $entry);
    return [$route['path'] . '?' . $route['query'], $post];
};

it('opens an overlay log entry and restores metadata only after a valid confirmation', function () use (
    &$fixtures,
    $log_viewer,
    $revert_form
): void {
    $id = generateRandomTestID(16);
    $resource = $fixtures->resource(1, 0);
    $field = $fixtures->field('Caption ' . $id);
    $old = 'Previous ' . $id;
    $current = 'Current ' . $id;
    expect(update_field($resource, $field, $old))->toBeTrue()
        ->and(update_field($resource, $field, $current))->toBeTrue();
    $edits = static fn (): array => get_resource_log($resource, 1, ['r.type' => LOG_CODE_EDITED]);
    $original = $edits();
    $entry = (int) $original['data'][0]['ref'];
    [$server, $headers, , $session] = $log_viewer($fixtures, 's,g,f*,v,e0');

    $context = [
        'ref' => $resource, 'search' => 'log ' . $id,
        'filter_by_type' => LOG_CODE_EDITED, 'log_columns' => ['field', 'user'],
    ];
    $list = $server->request('/pages/view/log.php?' . http_build_query($context), headers: $headers);
    expect($list['status'])->toBe(200);
    $dom = new DOMDocument();
    $dom->loadHTML($list['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $href = (new DOMXPath($dom))->evaluate('string(//tbody/tr[td][1]//a[contains(@href,"log_ref=")]/@href)');
    expect($href)->not->toBeEmpty();
    $route = parse_url($href);
    parse_str($route['query'] ?? '', $params);
    expect($route['path'])->toBe('/pages/view/log.php')
        ->and($params['log_ref'])->toBe((string) $entry)
        ->and($params['search'])->toBe($context['search'])
        ->and($params['filter_by_type'])->toBe(LOG_CODE_EDITED)
        ->and($params['log_columns'])->toBe($context['log_columns']);
    $detail = $server->request($route['path'] . '?' . $route['query'], headers: $headers);
    expect($detail['body'])->toContain($old, $current);
    [$path, $post] = $revert_form($detail, $resource, $entry);

    $legacy = $server->request('/pages/log_entry.php?ref=' . $entry, headers: $session);
    expect($legacy['status'])->toBe(200)->and($legacy['body'])->toContain($old, $current);
    $confirm = $server->request('/pages/rse_version/revert.php?ref=' . $entry, headers: $session);
    expect($confirm['status'])->toBe(200)->and($confirm['body'])->toContain('revert_action', $old);

    $csrf = $GLOBALS['CSRF_token_identifier'];
    $without_token = array_diff_key($post, [$csrf => true]);
    $get = $server->request($path . '&' . http_build_query($without_token), headers: $headers);
    expect($get['status'])->toBe(405);
    foreach ([$without_token, [$csrf => 'invalid'] + $post] as $invalid) {
        expect($server->request($path, $invalid, $headers)['status'])->toBe(400);
    }
    expect(get_data_by_field($resource, $field))->toBe($current)->and($edits())->toBe($original);

    $saved = $server->request($path, $post, $headers);
    expect($saved['status'])->toBe(302);
    $location = parse_url($saved['headers']['location']);
    parse_str($location['query'] ?? '', $params);
    $restored = $edits();
    expect($location['path'])->toBe('/pages/view.php')
        ->and($params['tab'])->toBe('log')->and($params['ref'])->toBe((string) $resource)
        ->and(get_data_by_field($resource, $field))->toBe($old)
        ->and($restored['total'])->toBe($original['total'] + 1)
        ->and($restored['data'][0]['notes'])->toBe($GLOBALS['lang']['revert_log_note']);
    expect($server->request($path, headers: $headers)['body'])->not->toContain('revert_action');
    expect($server->request($path, $post, $headers)['status'])->toBe(409)
        ->and(get_data_by_field($resource, $field))->toBe($old)
        ->and($edits())->toBe($restored);
});

it('checks resource, field and edit permissions again on log entry requests', function () use (
    &$fixtures,
    $log_viewer,
    $revert_form
): void {
    $id = generateRandomTestID(16);
    $resource = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    $field = $fixtures->field('Private ' . $id);
    $old = 'Sensitive ' . $id;
    $current = 'Updated ' . $id;
    expect(update_field($resource, $field, $old))->toBeTrue()
        ->and(update_field($resource, $field, $current))->toBeTrue();
    $entry = (int) get_resource_log($resource, 1, ['r.type' => LOG_CODE_EDITED])['data'][0]['ref'];
    $permissions = 's,g,f*,v,e0';
    [$server, $headers, $group] = $log_viewer($fixtures, $permissions);
    $url = "/pages/view/log.php?ref=$resource&log_ref=$entry";
    [$path, $post] = $revert_form($server->request($url, headers: $headers), $resource, $entry);
    $wrong = "/pages/view/log.php?ref=$other&log_ref=$entry";
    foreach ([null, $post] as $request) {
        $mismatch = $server->request($wrong, $request, $headers);
        expect($mismatch['status'])->toBe(404)->and($mismatch['body'])->not->toContain($old);
    }

    expect(update_resource_lock($resource, 1))->toBeTrue()
        ->and($server->request($path, $post, $headers)['status'])->toBe(403)
        ->and(update_resource_lock($resource, 0))->toBeTrue();
    $server->configure(['fstemplate_alt_threshold' => $resource + 1]);
    expect($server->request($path, $post, $headers)['status'])->toBe(403);
    $server->configure(['fstemplate_alt_threshold' => 0]);
    foreach (['s,g,f*,v', "$permissions,F$field"] as $read_only) {
        expect(save_usergroup($group, ['permissions' => $read_only]))->toBeTrue();
        $detail = $server->request($url, headers: $headers);
        expect($detail['status'])->toBe(200)->and($detail['body'])->toContain($old)->not->toContain('revert_action')
            ->and($server->request($path, $post, $headers)['status'])->toBe(403);
    }
    expect(save_usergroup($group, ['permissions' => "$permissions,f-$field"]))->toBeTrue();
    foreach ([null, $post] as $request) {
        $denied = $server->request($path, $request, $headers);
        expect($denied['status'])->toBe(403)->and($denied['body'])->not->toContain($old, $current);
    }

    $download = resource_log($resource, LOG_CODE_DOWNLOADED, 0, 'Usage ' . $id . ' <script>example</script>');
    $read = $server->request("/pages/view/log.php?ref=$resource&log_ref=$download", headers: $headers);
    expect($read['status'])->toBe(200)
        ->and($read['body'])->toContain('&lt;script&gt;example&lt;/script&gt;')
        ->not->toContain('<script>example</script>', 'revert_action');
    expect(save_usergroup($group, ['permissions' => 's,g,f*,e0']))->toBeTrue();
    $downloads = "/pages/view/log.php?ref=$resource&filter_by_type=" . LOG_CODE_DOWNLOADED;
    $list = $server->request($downloads, headers: $headers);
    expect($list['status'])->toBe(200)->and($list['body'])->toContain('Usage ' . $id)->not->toContain('log_ref=');
    foreach ([$download, $entry] as $row) {
        $denied = $server->request($downloads . '&log_ref=' . $row, headers: $headers);
        expect($denied['status'])->toBe(403)->and($denied['body'])->not->toContain($old, 'Usage ' . $id);
    }
    expect($server->request($path, $post, $headers)['status'])->toBe(403)
        ->and(get_data_by_field($resource, $field))->toBe($current)
        ->and(get_data_by_field($other, $field))->toBe('');
});

it('reverts the logged fixed-list change without discarding later choices', function () use (
    &$fixtures,
    $log_viewer,
    $revert_form
): void {
    $resource = $fixtures->resource(1, 0);
    $field = $fixtures->field('Options ' . generateRandomTestID(16), 1, FIELD_TYPE_CHECK_BOX_LIST);
    $first = set_node(null, $field, 'First', null, 1);
    $second = set_node(null, $field, 'Second', null, 2);
    $later = set_node(null, $field, 'Later', null, 3);
    expect(add_resource_nodes($resource, [$first]))->toBeTrue()
        ->and(update_field($resource, $field, 'Second'))->toBeTrue()
        ->and(get_resource_nodes($resource, $field))->toBe([$second]);
    $entry = (int) get_resource_log($resource, 1, ['r.type' => LOG_CODE_EDITED])['data'][0]['ref'];
    expect(add_resource_nodes($resource, [$later]))->toBeTrue();

    [$server, $headers] = $log_viewer($fixtures, 's,g,f*,v,e0');
    $url = "/pages/view/log.php?ref=$resource&log_ref=$entry";
    [$path, $post] = $revert_form($server->request($url, headers: $headers), $resource, $entry);
    expect($server->request($path, $post, $headers)['status'])->toBe(302)
        ->and(get_resource_nodes($resource, $field))->toBe([$first, $later]);
    $revert = get_resource_log($resource, 1, ['r.type' => LOG_CODE_EDITED])['data'][0];
    expect($revert['notes'])->toBe($GLOBALS['lang']['revert_log_note'])
        ->and($revert['diff'])->toContain('+ First', '- Second')->not->toContain('Later');
});

it('keeps a shared category parent when reverting one branch of a tree', function () use (
    &$fixtures,
    $log_viewer,
    $revert_form
): void {
    $resource = $fixtures->resource(1, 0);
    $field = $fixtures->field('Tree ' . generateRandomTestID(16), 1, FIELD_TYPE_CATEGORY_TREE);
    $root = set_node(null, $field, 'Places', null, 1);
    $first = set_node(null, $field, 'First', $root, 1);
    $later = set_node(null, $field, 'Later', $root, 2);
    expect(add_resource_nodes($resource, [$root, $first], true, false))->toBeTrue();
    log_node_changes($resource, [$root, $first], []);
    $entry = (int) get_resource_log($resource, 1, ['r.type' => LOG_CODE_EDITED])['data'][0]['ref'];
    expect(add_resource_nodes($resource, [$later]))->toBeTrue();

    [$server, $headers] = $log_viewer($fixtures, 's,g,f*,v,e0');
    $server->configure(['category_tree_add_parents' => true]);
    $url = "/pages/view/log.php?ref=$resource&log_ref=$entry";
    [$path, $post] = $revert_form($server->request($url, headers: $headers), $resource, $entry);
    expect($server->request($path, $post, $headers)['status'])->toBe(302)
        ->and(get_resource_nodes($resource, $field))->toEqualCanonicalizing([$root, $later]);
});

it('checks replacement rights before restoring an upload and backing up the current file', function () use (
    &$fixtures,
    $log_viewer,
    $revert_form
): void {
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $file = get_resource_path($resource, true);
    $old = testFixture('Images/image_1.jpg');
    $current = testFixture('Images/simple_with_embedded_metadata.jpg');
    expect(copy($old, $file))->toBeTrue()
        ->and(put_resource_data($resource, ['no_file' => 0]))->toBeTrue();
    preserve_resource_version($resource);
    expect(copy($current, $file))->toBeTrue();
    $entry = resource_log($resource, LOG_CODE_UPLOADED, 0);
    log_resource_version($resource, $entry);
    $uploads = static fn (): array => get_resource_log($resource, 1, ['r.type' => LOG_CODE_UPLOADED]);
    $original = $uploads();
    expect($original['data'][0]['previous_file_alt_ref'])->toBeGreaterThan(0);

    $permissions = 's,g,f*,v,e0';
    [$server, $headers, $group] = $log_viewer($fixtures, $permissions . ',c');
    $url = "/pages/view/log.php?ref=$resource&log_ref=$entry";
    [$path, $post] = $revert_form($server->request($url, headers: $headers), $resource, $entry);
    expect(save_usergroup($group, ['permissions' => $permissions]))->toBeTrue()
        ->and($server->request($path, $post, $headers)['status'])->toBe(403)
        ->and(hash_file('sha256', $file))->toBe(hash_file('sha256', $current))
        ->and($uploads())->toBe($original);
    expect(save_usergroup($group, ['permissions' => $permissions . ',c']))->toBeTrue();
    $saved = $server->request($path, $post, $headers);
    expect($saved['status'])->toBe(302)
        ->and($saved['headers']['location'])->toContain('refresh_preview=true')
        ->and(hash_file('sha256', $file))->toBe(hash_file('sha256', $old))
        ->and((int) get_resource_data($resource, false)['file_size'])->toBe(filesize($old));
    $revert = $uploads()['data'][0];
    expect($revert['notes'])->toBe($GLOBALS['lang']['revert_log_note'])
        ->and($revert['previous_file_alt_ref'])->toBeGreaterThan(0);
    $backup = get_resource_path($resource, true, generate: false, alternative: $revert['previous_file_alt_ref']);
    expect(hash_file('sha256', $backup))->toBe(hash_file('sha256', $current))
        ->and($server->request($path, $post, $headers)['status'])->toBe(409)
        ->and($uploads()['data'][0]['ref'])->toBe($revert['ref']);

    // The new upload event must itself restore the replacement.
    $undo = "/pages/view/log.php?ref=$resource&log_ref={$revert['ref']}";
    [$url, $fields] = $revert_form($server->request($undo, headers: $headers), $resource, (int) $revert['ref']);
    expect($server->request($url, $fields, $headers)['status'])->toBe(302)
        ->and(hash_file('sha256', $file))->toBe(hash_file('sha256', $current));
});

it('filters recent resource log entries by reference, time, field and event with access checks', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    $first_field = $fixtures->field('Resource log text');
    $second_field = $fixtures->field('Resource log options', 1, FIELD_TYPE_CHECK_BOX_LIST);
    $insert = static function (int $hours_ago, int $field, string $code) use ($resource): int {
        ps_query(
            'INSERT INTO resource_log (date, resource, resource_type_field, type)
             VALUES (DATE_SUB(NOW(), INTERVAL ? HOUR), ?, ?, ?)',
            ['i', $hours_ago, 'i', $resource, 'i', $field, 's', $code]
        );
        return sql_insert_id();
    };
    $fixtures->onCleanup(static function () use ($resource): void {
        ps_query('DELETE FROM resource_log WHERE resource = ?', ['i', $resource]);
    });

    $old = $insert(73, $first_field, LOG_CODE_EDITED);
    $recent_edit = $insert(47, $first_field, LOG_CODE_EDITED);
    $recent_copy = $insert(2, $second_field, LOG_CODE_COPIED);
    $recent_delete = $insert(1, $second_field, LOG_CODE_DELETED);
    $recent = static fn (array $fields, array $codes = []): array =>
        array_column(resource_log_last_rows(0, 3, 0, $fields, $codes), 'ref');

    expect(array_column(resource_log_last_rows($old, 1, 0, [$first_field]), 'ref'))
        ->toEqualCanonicalizing([$old, $recent_edit])
        ->and($recent([$first_field]))->toBe([$recent_edit])
        ->and($recent([$first_field, $second_field]))->toEqualCanonicalizing([$recent_edit, $recent_copy, $recent_delete])
        ->and($recent([23.34, 'invalid field', $second_field], ['invalid event', LOG_CODE_DELETED]))->toBe([$recent_delete])
        ->and($recent([$first_field, $second_field], [LOG_CODE_EDITED, LOG_CODE_COPIED]))
        ->toEqualCanonicalizing([$recent_edit, $recent_copy]);
    expect(resource_log_last_rows($old, 0, 2, [$first_field, $second_field]))->toHaveCount(2);

    $GLOBALS['userpermissions'] = array_values(array_diff($GLOBALS['userpermissions'], ['v']));
    expect(resource_log_last_rows($old, 3))->toBeEmpty();
});

it('keeps resource logs outside a filtered log viewer’s scope', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $field = $fixtures->field('Log audience ' . $id, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $field, 'Visible to log viewer ' . $id, null, 1);
    $visible = $fixtures->resource(1, 0);
    $hidden = $fixtures->resource(1, 0);
    add_resource_nodes($visible, [$node]);
    $filter = save_filter(0, 'Log filter ' . $id, (string) RS_FILTER_ALL);
    save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]);
    $group = $fixtures->group('Filtered log viewers ' . $id, 's,g,f*,v');
    expect(save_usergroup($group, ['search_filter_id' => $filter]))->toBeTrue();
    $fixtures->onCleanup(static function () use ($group, $filter): void {
        save_usergroup($group, ['search_filter_id' => 0]);
        delete_filter($filter);
    });
    $viewer = $fixtures->user('filteredlog' . $id, $group);
    foreach ([$visible, $hidden] as $ref) {
        resource_log($ref, LOG_CODE_EDITED, 0, 'Log scope ' . $id);
    }
    $secret = 'share-key-' . $id;
    ps_query('UPDATE resource_log SET access_key = ? WHERE resource = ? AND notes = ?', [
        's', $secret, 'i', $visible, 's', 'Log scope ' . $id,
    ]);
    $original_user = (int) $GLOBALS['userref'];
    $fixtures->onCleanup(static fn () => setup_user(get_user($original_user)));
    expect(get_resource_log($hidden)['data'])->not->toBe([]);
    setup_user(get_user($viewer));
    expect(get_resource_log($hidden)['data'])->toBe([])
        ->and(get_resource_log($visible)['data'])->not->toBe([]);
    expect(array_column(get_resource_log($visible)['data'], 'access_key'))
        ->toContain('[redacted]')->not->toContain($secret);
    $recent = resource_log_last_rows(0, 1, 0, [], [LOG_CODE_EDITED]);
    expect(array_column($recent, 'resource'))->toContain($visible)->not->toContain($hidden);
});

it('queries the combined activity log by user, table, notes and record reference', function () use (&$fixtures): void {
    $suffix = generateRandomTestID(12);
    $user = $fixtures->user('activity_' . $suffix, 3);
    $resource = $fixtures->resource(1, 0);
    $collection = $fixtures->collection($user, 'Activity fixture ' . $suffix);
    $fixtures->onCleanup(static function () use ($user): void {
        ps_query('DELETE FROM activity_log WHERE user = ?', ['i', $user]);
        ps_query('DELETE FROM resource_log WHERE user = ?', ['i', $user]);
        ps_query('DELETE FROM collection_log WHERE user = ?', ['i', $user]);
    });
    setup_user(get_user($user));
    $where = [
        'activity_log' => "activity_log.user = {$user} AND ",
        'resource_log' => "resource_log.user = {$user} AND ",
        'collection_log' => "collection_log.user = {$user} AND ",
    ];
    // Capture any login or fixture setup entries before exercising the log query.
    $baseline = get_activity_log('', 0, 0, $where, '', null, true);
    foreach (['uploaded', 'edited', 'viewed', 'updated'] as $action) {
        log_activity("Fixture activity {$action}", LOG_CODE_EDITED, "Local entry {$action}", 'activity');
    }
    foreach ([LOG_CODE_CREATED, LOG_CODE_DOWNLOADED, LOG_CODE_EMAILED, LOG_CODE_EDITED] as $action) {
        resource_log($resource, $action, null, 'Fixture resource event ' . $action);
    }
    collection_log($collection, LOG_CODE_COLLECTION_ADDED_RESOURCE, $resource, 'Fixture collection addition');
    collection_log($collection, LOG_CODE_COLLECTION_REMOVED_RESOURCE, $resource, 'Fixture collection removal');
    collection_log($collection, LOG_CODE_COLLECTION_SHARED_COLLECTION, null, 'Fixture collection share');
    collection_log($collection, LOG_CODE_COLLECTION_DELETED_COLLECTION, null, 'Fixture collection deletion');

    $get = static fn (string $query = '', string $table = '', ?int $ref = null): array =>
        get_activity_log($query, 0, -1, $where, $table, $ref);
    $same = array_values(array_filter($get(), static fn (array $row): bool => str_starts_with($row['notes'] ?? '', 'Fixture ')));
    expect($same)->toHaveCount(12)
        ->and($get('Fixture activity', 'activity'))->toHaveCount(4)
        ->and($get('Fixture resource', 'resource', $resource))->toHaveCount(4)
        ->and($get('Fixture collection', 'resource', $resource))->toHaveCount(2)
        ->and($get('Fixture collection', 'collection', $collection))->toHaveCount(2)
        ->and($get('Fixture collection'))->toHaveCount(4)
        ->and(get_activity_log('', 0, 0, $where, '', null, true))->toBe($baseline + 12)
        ->and(get_activity_log('Fixture ', 0, 3, $where, '', null))->toHaveCount(3);

    $GLOBALS['lang']['collectionlog-' . LOG_CODE_COLLECTION_ADDED_RESOURCE] = 'Quote " and apostrophe \' and &';
    expect($get('Fixture collection'))->toHaveCount(4)
        ->and(array_column($get('Fixture collection'), 'operation'))->toContain('Quote " and apostrophe \' and &');
});

it('shows only matching system log notes across inclusive calendar boundaries', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $admin = $fixtures->user('log_calendar_' . generateRandomTestID(12), 3);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM activity_log WHERE user = ?', ['i', $admin]));
    $events = [
        '2024-02-28 23:59:59' => $id . ' before',
        '2024-02-29 00:00:00' => $id . ' first',
        '2024-02-29 12:00:00' => 'Unrelated note',
        '2024-03-01 23:59:59' => $id . ' last',
        '2024-03-02 00:00:00' => $id . ' after',
    ];
    foreach ($events as $date => $note) {
        log_activity($note, LOG_CODE_CREATED, null, 'user', 'ref', $admin, user: $admin);
        ps_query('UPDATE activity_log SET logged = ? WHERE user = ? AND note = ?', [
            's', $date, 'i', $admin, 's', $note,
        ]);
    }

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $headers = $server->signInFixtureUser($admin);
    $base = '/pages/admin/admin_system_log.php?';
    $filters = ['from' => '2024-02-29', 'to' => '2024-03-01', 'table' => 'user',
        'table_reference' => $admin, 'log_search' => $id];
    $response = $server->request($base . http_build_query($filters), headers: $headers);
    expect($response['status'])->toBe(200);
    $dom = new DOMDocument();
    $dom->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    $notes = $xpath->query('//table[contains(@class,"ListviewStyle")]//tr/td[4]');
    expect(array_map(static fn (DOMNode $cell) => trim($cell->textContent), iterator_to_array($notes)))
        ->toBe([$id . ' last', $id . ' first']);
    foreach (['from', 'to', 'log_search'] as $key) {
        expect($xpath->evaluate('string(//form[descendant::button]//input[@name="' . $key . '"]/@value)'))
            ->toBe($filters[$key]);
    }
    foreach (['2023-02-29', '2024-03-02'] as $invalid_start) {
        $bad = $server->request($base . http_build_query(['from' => $invalid_start] + $filters), headers: $headers);
        expect($bad['status'])->toBe(400);
    }
});

it('keeps scoped user managers out of foreign system logs and object titles', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Scoped log managers ' . $id, 's,g,f*,u,U');
    $manager = $fixtures->user('logmanager' . $id, $group);
    $subordinate = $fixtures->user('logsubordinate' . $id, $group);
    $administrator = $fixtures->user('logadministrator' . $id, 3);
    $allowed_note = 'Allowed log ' . $id;
    $secret_note = 'Secret log ' . $id;
    $fixtures->onCleanup(static function () use ($subordinate, $administrator): void {
        ps_query('DELETE FROM activity_log WHERE user IN (?, ?)', ['i', $subordinate, 'i', $administrator]);
    });
    log_activity($allowed_note, LOG_CODE_CREATED, null, 'user', 'ref', $subordinate, user: $subordinate);
    log_activity($secret_note, LOG_CODE_CREATED, null, 'user', 'ref', $administrator, user: $administrator);

    $resource = $fixtures->resource(1, 0);
    $secret_title = 'Private title ' . $id;
    expect(update_field($resource, (int) $GLOBALS['view_title_field'], $secret_title))->toBeTrue()
        ->and(put_resource_data($resource, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $private_collection = $fixtures->collection($administrator, 'Private collection ' . $id);

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($manager);
    $base = '/pages/admin/admin_system_log.php?';
    $allowed = $server->request($base . http_build_query([
        'actasuser' => $subordinate, 'log_search' => $allowed_note,
    ]), headers: $headers);
    expect($allowed['body'])->toContain($allowed_note);

    $denied = $server->request($base . http_build_query([
        'actasuser' => $administrator, 'log_search' => $secret_note,
    ]), headers: $headers);
    expect($denied['body'])->not->toContain($secret_note);

    foreach ([
        ['resource', $resource, $secret_title],
        ['collection', $private_collection, 'Private collection ' . $id],
        ['user', $administrator, 'logadministrator' . $id],
    ] as [$table, $reference, $secret]) {
        $response = $server->request($base . http_build_query([
            'actasuser' => $subordinate,
            'table' => $table,
            'table_reference' => $reference,
        ]), headers: $headers);
        expect($response['body'])->not->toContain($secret);
    }
});
