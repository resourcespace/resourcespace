<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['userpermissions', 'field_column_string_separator', 'data_joins']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('keeps upload templates private and attributes their copies to the uploader', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Template editors ' . $id, 's,g,c,e0,f*');
    $attacker = $fixtures->user('templateattacker' . $id, $group);
    $victim = $fixtures->user('templatevictim' . $id, $group);
    $template = -$victim;
    $original_user = (int) $GLOBALS['userref'];
    $fixtures->onCleanup(static fn () => setup_user(get_user($original_user)));
    $fixtures->onCleanup(static fn () => ps_query(
        'DELETE FROM resource WHERE ref = ?', ['i', $template]
    ));
    expect((int) ps_value('SELECT COUNT(*) AS value FROM resource WHERE ref = ?', ['i', $template], 0))
        ->toBe(0);

    setup_user(get_user($attacker));
    expect(get_resource_data($template))->toBeFalse()
        ->and(get_edit_access($template))->toBeFalse()
        ->and((int) ps_value('SELECT COUNT(*) AS value FROM resource WHERE ref = ?', ['i', $template], 0))
        ->toBe(0);

    setup_user(get_user($victim));
    expect(get_resource_data($template))->toBeArray();
    setup_user(get_user($attacker));
    expect(get_resource_data($template))->toBeFalse()
        ->and(get_edit_access($template))->toBeFalse();

    // A legacy misattributed template must not pass its creator into a new upload.
    ps_query('UPDATE resource SET created_by = ? WHERE ref = ?', ['i', $attacker, 'i', $template]);
    clear_resource_data($template);
    setup_user(get_user($victim));
    $copy = copy_resource($template);
    expect($copy)->toBeInt();
    $fixtures->trackResource($copy);
    expect((int) get_resource_data($copy)['created_by'])->toBe($victim);
});

it('copies metadata independently and rejects invalid or unavailable sources', function () use (&$fixtures): void {
    global $userpermissions;

    $id = generateRandomTestID(8);
    $field = $fixtures->field('Copy isolation ' . $id, 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'copy' . $id, true);
    $source = $fixtures->resource(1, 0, -1, '', 'txt', false);
    $errors = [];
    expect(!update_field($source, $field, 'Original value', $errors))->toBeFalse('Copy isolation setup - ');

    $count = ps_value('SELECT COUNT(*) AS value FROM resource', [], 0);
    $missing = ps_value('SELECT MAX(ref) + 1 AS value FROM resource', [], 1);
    expect(copy_resource($missing) !== false || ps_value('SELECT COUNT(*) AS value FROM resource', [], 0) != $count)->toBeFalse('Copying a missing resource created a record - ');

    $copy = copy_resource($source);
    expect($copy)->toBeInt();
    $fixtures->trackResource($copy);
    $data = get_resource_data($copy, false);
    expect($copy == $source || $data === false || (int) $data['no_file'] !== 1
        || get_data_by_field($copy, $field) !== 'Original value')->toBeFalse('Resource copy did not initialise independently - ');
    expect(!update_field($copy, $field, 'Copy value', $errors)
        || get_data_by_field($source, $field) !== 'Original value')->toBeFalse('Editing copied metadata changed the source - ');
    expect(!update_field($source, $field, '', $errors) || get_data_by_field($copy, $field) !== 'Copy value')->toBeFalse('Clearing source metadata changed the copy - ');

    // Copying must respect metadata exclusions and field permissions.
    $omitted = $fixtures->field('Omitted copy field ' . $id, 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'omit' . $id);
    $hidden = $fixtures->field('Hidden copy field ' . $id, 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'hidden' . $id);
    $readonly = $fixtures->field('Uneditable copy field ' . $id, 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'uneditable' . $id);
    foreach ([$omitted, $hidden, $readonly] as $ref) {
        expect(!update_field($source, $ref, 'Do not copy', $errors))->toBeFalse('Excluded copy fields setup - ');
    }
    ps_query('UPDATE resource_type_field SET omit_when_copying = 1 WHERE ref = ?', ['i', $omitted]);
    clear_query_cache('schema');
    $userpermissions[] = 'f-' . $hidden;
    $userpermissions[] = 'F' . $readonly;
    $filtered_copy = copy_resource($source);
    expect($filtered_copy)->toBeInt();
    $fixtures->trackResource($filtered_copy);
    expect(get_resource_data($filtered_copy, false) === false)->toBeFalse('Filtered resource copy failed - ');
    foreach ([$omitted, $hidden, $readonly] as $ref) {
        expect(get_data_by_field($filtered_copy, $ref) !== '' || get_data_by_field($source, $ref) !== 'Do not copy')->toBeFalse('Copy retained excluded metadata or changed its source - ');
    }
});

it('records the copied title in the new resource log', function () use (&$fixtures): void {
    $source = $fixtures->resource(1, 0);
    $title = 'Copied title ' . generateRandomTestID(8);
    $field = (int) $GLOBALS['view_title_field'];
    $errors = [];
    expect(update_field($source, $field, $title, $errors))->toBeTrue();
    $copy = copy_resource($source);
    expect($copy)->toBeInt();
    $fixtures->trackResource($copy);

    expect(get_data_by_field($copy, $field))->toBe($title);
    $edits = get_resource_log($copy, -1, ['r.type' => LOG_CODE_EDITED])['data'];
    expect(array_column($edits, 'diff', 'title'))->toHaveKey(get_resource_type_field($field)['title'], '+ ' . $title);
});

it('stores copied locked options with the configured joined-field separator', function () use (&$fixtures): void {
    $field = $fixtures->field('Locked checklist', 1, FIELD_TYPE_CHECK_BOX_LIST, '', true);
    $a = set_node(null, $field, '~en:Scanned negative~fr:Négatif scanné', null, 10);
    $b = set_node(null, $field, '~en:Digital camera~fr:Appareil photo numérique', null, 20);
    $source = $fixtures->resource(1, 0);
    $destination = $fixtures->resource(1, 0);
    add_resource_nodes($source, [$a, $b]);
    $GLOBALS['field_column_string_separator'] = '|:|';
    $GLOBALS['data_joins'][] = $field;
    $fields = get_resource_field_data($destination, false, false);
    $selected = [];
    copy_locked_fields($destination, $fields, $selected, [$field], $source, true);

    expect(get_resource_nodes($destination, $field))->toEqualCanonicalizing([$a, $b]);
    expect(get_resource_data($destination, false)["field{$field}"])->toContain('|:|');
});

it('keeps Team Centre resource copies within source visibility', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $hidden_field = $fixtures->field('Hidden copied field ' . $id, 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
    $group = $fixtures->group('Copy contributors ' . $id, 's,g,f*,f-' . $hidden_field . ',c,e0,z-1');
    $contributor = $fixtures->user('copycontributor' . $id, $group);
    $hidden = $fixtures->resource(1, -1);
    $visible = $fixtures->resource(1, 0);
    $title_field = (int) $GLOBALS['view_title_field'];
    expect(update_field($hidden, $title_field, 'Hidden copy ' . $id))->toBeTrue()
        ->and(update_field($visible, $title_field, 'Visible copy ' . $id))->toBeTrue()
        ->and(update_field($visible, $hidden_field, 'Secret field ' . $id))->toBeTrue();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($contributor);
    $path = '/pages/team/team_copy.php';
    $page = $server->request($path, headers: $headers);
    expect($page['status'])->toBe(200);
    $fields = LocalTestServer::hiddenFields($page['body'], '//form[contains(@action, "team_copy.php")]');
    $copy = static fn (int $source): array => $server->request($path, ['from' => $source] + $fields, $headers);
    $before = (int) ps_value('SELECT COUNT(*) AS value FROM resource', [], 0);
    $denied = $copy($hidden);
    expect($denied['status'])->toBe(200)
        ->and((int) ps_value('SELECT COUNT(*) AS value FROM resource', [], 0))->toBe($before);

    $allowed = $copy($visible);
    expect($allowed['status'])->toBe(302);
    parse_str((string) parse_url($allowed['headers']['location'] ?? '', PHP_URL_QUERY), $params);
    $created = (int) ($params['ref'] ?? 0);
    if ($created > 0) {
        $fixtures->trackResource($created);
    }
    expect($created)->toBeGreaterThan(0)
        ->and(get_data_by_field($created, $title_field))->toBe('Visible copy ' . $id)
        ->and(get_data_by_field($created, $hidden_field))->toBe('');
});
