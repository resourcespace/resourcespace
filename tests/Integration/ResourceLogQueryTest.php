<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['userpermissions', 'lang']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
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
