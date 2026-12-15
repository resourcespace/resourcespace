<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['userpermissions', 'resource_deletion_state']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('rejects invalid creation input without inserting a resource', function (bool $invalid_type): void {
    $type = $invalid_type ? (int) ps_value('SELECT MAX(ref) + 1 AS value FROM resource_type', [], 1) : 1;
    $archive = $invalid_type ? 0 : 'invalid-state';
    $before = ps_value('SELECT COUNT(*) AS value FROM resource', [], 0);

    expect(create_resource($type, $archive))->toBeFalse()
        ->and(ps_value('SELECT COUNT(*) AS value FROM resource', [], 0))->toBe($before);
})->with(['unknown resource type' => true, 'invalid workflow state' => false]);

it('uses the editable workflow state as the initial state', function (int $state) use (&$fixtures): void {
    $GLOBALS['userpermissions'] = ['e' . $state];
    $resource = $fixtures->resource(1, 999, -1, '', 'txt', false);

    $data = get_resource_data($resource, false);
    expect($data)->toBeArray()
        ->and((int) $data['archive'])->toBe($state)
        ->and((int) $data['created_by'])->toBe((int) $GLOBALS['userref'])
        ->and((int) $data['resource_type'])->toBe(1)
        ->and($data['file_extension'])->toBe('txt')
        ->and((int) $data['no_file'])->toBe(1);
})->with(['pending submission' => -2, 'pending review' => -1, 'active' => 0]);

it('archives a deleted resource and logs its later permanent removal', function () use (&$fixtures): void {
    $GLOBALS['resource_deletion_state'] = 3;
    $resource = $fixtures->resource(1, 0);

    delete_resource($resource);
    expect((int) get_resource_data($resource, false)['archive'])->toBe(3)
        ->and(ps_query("SELECT ref FROM resource_log WHERE resource = ? AND type = 'x'", ['i', $resource]))
        ->not->toBeEmpty();

    delete_resource($resource);
    expect(get_resource_data($resource, false))->toBeFalse()
        ->and(ps_query("SELECT ref FROM resource_log WHERE resource = ? AND type = 'xx'", ['i', $resource]))
        ->not->toBeEmpty();
});

it('applies staged hits to the resource hit count', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    update_hitcount($resource);
    update_hitcount($resource);
    copy_hitcount_to_live();

    expect((int) get_resource_data($resource, false)['hit_count'])->toBe(2);
});

it('creates a fileless record from the resource administration menu', function () use (&$fixtures): void {
    $user = $fixtures->user('recordcreator' . generateRandomTestID(10), 3);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'edit_autosave' => false]);
    $headers = $server->signInFixtureUser($user);
    $menu = $server->request('/pages/team/team_resource.php', headers: $headers);
    $document = new DOMDocument();
    $document->loadHTML($menu['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $link = (new DOMXPath($document))->evaluate('string(//a[contains(@href,"recordonly=true")]/@href)');
    expect($menu['status'])->toBe(200)->and($link)->toContain('noupload=true');
    $page = $server->request($link, headers: $headers);
    $fixtures->trackResource(-$user);
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $form = '//form[@id="mainform"]';
    $action = (new DOMXPath($document))->evaluate('string(' . $form . '/@action)');
    $fields = LocalTestServer::hiddenFields($page['body'], $form);
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier'])->and($action)->toContain('recordonly=true');
    $xpath = new DOMXPath($document);
    foreach ($xpath->query($form . '//select[@name and not(@disabled)]') as $select) {
        $option = $xpath->query('option[@selected] | optgroup/option[@selected]', $select)->item(0)
            ?? $xpath->query('option | optgroup/option', $select)->item(0);
        if ($option instanceof DOMElement && !$select->hasAttribute('multiple')) {
            $fields[$select->getAttribute('name')] = $option->getAttribute('value');
        }
    }
    $title = 'Fileless record ' . generateRandomTestID(10);
    $saved = $server->request($action, array_replace($fields, [
        'field_' . $GLOBALS['view_title_field'] => $title, 'save' => $GLOBALS['lang']['save'],
    ]), $headers);
    $refs = ps_array('SELECT ref AS value FROM resource WHERE created_by = ? AND ref > 0', ['i', $user]);
    foreach ($refs as $ref) {
        $fixtures->trackResource((int) $ref);
    }
    $result = json_decode($saved['body'], true);
    if (!isset($result['redirecturl'])) {
        $document->loadHTML($saved['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $errors = (new DOMXPath($document))->evaluate('string(//*[contains(@class,"FieldSaveError")])');
        expect(isset($result['redirecturl']))->toBeTrue('Record save returned HTTP ' . $saved['status'] . '. ' . trim($errors));
    }
    expect($refs)->toHaveCount(1);
    $ref = (int) $refs[0];
    expect($saved['status'])->toBe(200)->and((int) get_resource_data($ref)['no_file'])->toBe(1);
    $route = parse_url($result['redirecturl']);
    parse_str($route['query'], $parameters);
    expect($route['path'])->toEndWith('/pages/view.php')->and((int) $parameters['ref'])->toBe($ref);
    $view = $server->request($route['path'] . '?' . $route['query'], headers: $headers);
    $record = get_resource_data($ref, false);
    expect($view['status'])->toBe(200)->and($view['body'])->toContain($title)
        ->and((int) $record['has_image'])->toBe(RESOURCE_PREVIEWS_NONE)
        ->and(get_resource_path($ref, true, '', false, (string) $record['file_extension']))->not->toBeFile();
});

it('copies node scores and preserves higher resource scores', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    $field = $fixtures->field('Hit count options', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $field, 'Score', null, 10);
    add_resource_nodes($resource, [$node]);
    ps_query('UPDATE resource SET hit_count = 7, new_hit_count = 3 WHERE ref = ?', ['i', $resource]);
    ps_query(
        'UPDATE resource_node SET hit_count = 6, new_hit_count = 2 WHERE resource = ? AND node = ?',
        ['i', $resource, 'i', $node]
    );
    foreach ([2, 3] as $expected) {
        copy_hitcount_to_live();
        expect((int) get_resource_data($resource, false)['hit_count'])->toBe(7)
            ->and((int) ps_value(
                'SELECT hit_count AS value FROM resource_node WHERE resource = ? AND node = ?',
                ['i', $resource, 'i', $node],
                -1
            ))->toBe($expected);
        update_resource_node_hitcount($resource, [$node]);
    }
});

it('advances disk scans past missing directories and wraps without repeating a resource', function () use (
    &$fixtures,
): void {
    $older = $fixtures->resource(1, 0, file_extension: 'txt');
    $recent = $fixtures->resource(1, 0, file_extension: 'txt');
    $newer = $fixtures->resource(1, 0, file_extension: 'txt');
    ps_query(
        'UPDATE resource SET disk_usage_last_updated = NULL WHERE ref IN (?, ?)',
        ['i', $older, 'i', $newer]
    );
    ps_query('UPDATE resource SET disk_usage_last_updated = NOW() WHERE ref = ?', ['i', $recent]);

    $next = iterator_to_array(disk_usage_resources($newer, 1));
    expect(array_column($next, 'ref'))->toBe([$older])
        ->and($next[0]['file_extension'])->toBe('txt')
        ->and(iterator_to_array(disk_usage_resources(0, 0)))->toBeEmpty();
    $due = array_column(iterator_to_array(disk_usage_resources($newer, 10000)), 'ref');
    expect($due)->toContain($older, $newer)->not->toContain($recent)
        ->and(array_unique($due))->toBe($due);
});
