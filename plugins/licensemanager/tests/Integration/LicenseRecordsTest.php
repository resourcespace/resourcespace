<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once dirname(__DIR__, 2) . '/include/file_functions.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['lang', 'license_attach_upload', 'multiple', 'upload_review_mode', 'hook_return_value', 'resource', 'locked_fields']);
    if (!is_plugin_activated('licensemanager')) {
        expect(activate_plugin('licensemanager'))->toBeTrue();
        $fixtures->onCleanup(static fn () => deactivate_plugin('licensemanager'));
    }
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('manages a licence and delivers its attachment through the plugin pages', function () use (&$fixtures): void {
    register_plugin_language('licensemanager');
    $id = generateRandomTestID(12);
    $user = $fixtures->user('licenceoperator' . $id, 3);
    $session = generateSecureKey(32);
    ps_query(
        'UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?',
        ['s', $session, 'i', $user]
    );

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->sessionHeaders($session);
    $base = '/plugins/licensemanager/pages/';
    $form_submission = static function (string $name, array $params) use ($server, $headers, $base): array {
        $page = $server->request($base . $name . '.php?' . http_build_query($params), headers: $headers);
        expect($page['status'])->toBe(200);
        $fields = LocalTestServer::hiddenFields(
            $page['body'],
            '//form[contains(@action, "plugins/licensemanager/pages/' . $name . '.php")]'
        );
        expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        return [$page['body'], $fields];
    };

    $resource = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    $collection = $fixtures->collection($user, 'Licence assets ' . $id);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue()
        ->and(add_resource_to_collection($other, $collection))->toBeTrue();
    $document = new DOMDocument();
    $navigation = $server->request('/pages/team/team_home.php', headers: $headers);
    $document->loadHTML($navigation['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $href = (new DOMXPath($document))->evaluate('string(//a[contains(@href,"licensemanager/pages/list.php")]/@href)');
    expect($href)->toEndWith($base . 'list.php');
    $list = $server->request(parse_url($href, PHP_URL_PATH), headers: $headers);
    expect($list['status'])->toBe(200)->and($list['body'])->toContain('edit.php?ref=new');
    $view = $server->request('/pages/view.php?ref=' . $outside, headers: $headers);
    $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $href = (new DOMXPath($document))->evaluate('string(//a[contains(@href,"licensemanager/pages/edit.php?ref=new")]/@href)');
    expect(parse_url($href, PHP_URL_PATH))->toBe($base . 'edit.php');
    parse_str(parse_url($href, PHP_URL_QUERY), $params);
    [$create_page, $fields] = $form_submission('edit', $params);
    expect($fields['resource'])->toBe((string) $outside);
    expect($create_page)->toContain('id="resources">' . $outside . '</textarea>');

    $description = '<b>Release reference</b> ' . $id;
    $payload = [
        'holder' => 'Example <em>rights</em> holder',
        'outbound' => '1',
        'description' => $description,
        'license_usage[0]' => 'Publication',
        'expires' => '2001-01-01',
        'resources' => (string) $outside,
    ];
    $source = testFixture('Documents/basic.pdf');
    $uploaded = $server->request($base . 'edit.php', $payload + $fields + [
        'file' => new CURLFile($source, 'application/pdf', 'fixture-licence.pdf'),
    ], $headers);
    expect($uploaded['status'])->toBeIn([302, 303]);
    $ref = (int) ps_value('SELECT ref AS value FROM license WHERE description = ?', ['s', $description], 0);
    expect($ref)->toBeGreaterThan(0);
    $fixtures->onCleanup(static function () use ($ref): void {
        ps_query('DELETE FROM resource_license WHERE license = ?', ['i', $ref]);
        ps_query('DELETE FROM license WHERE ref = ?', ['i', $ref]);
        $attachment = get_license_file_path($ref);
        if (is_file($attachment)) {
            unlink($attachment);
        }
    });
    $record = ps_query('SELECT holder, description, expires, file FROM license WHERE ref = ?', ['i', $ref]);
    expect($record)->toHaveCount(1)->and($record[0])->toMatchArray([
        'holder' => $payload['holder'], 'description' => $description, 'expires' => '2001-01-01',
        'file' => 'fixture-licence.pdf',
    ]);
    $linked = static fn (): array =>
        ps_array('SELECT resource AS value FROM resource_license WHERE license = ?', ['i', $ref]);
    expect($linked())->toBe([$outside]);
    require_once dirname(__DIR__, 2) . '/hooks/edit.php';
    require_once dirname(__DIR__, 2) . '/include/license_functions.php';
    $GLOBALS['license_attach_upload'] = true;
    $GLOBALS['upload_review_mode'] = true;
    $GLOBALS['multiple'] = false;
    $GLOBALS['locked_fields'] = ['resource_license'];
    $GLOBALS['resource'] = get_resource_data($outside);
    $rendered = cast_echo_to_string(HookLicensemanagerEditEndofmetadataaddcustomfield(...), []);
    $document = new DOMDocument();
    $document->loadHTML($rendered, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->evaluate("string(//optgroup[option[@value='{$ref}']]/@label)"))->toBe($GLOBALS['lang']['license_status_expired']);
    $extra = $fixtures->resource(1, 0);
    $_POST['resource_license'] = (string) $ref;
    expect(HookLicensemanagerEditAftersaveresourcedata($extra))->toBeTrue();
    $copied = $fixtures->resource(1, 0);
    unset($GLOBALS['hook_return_value']);
    HookLicensemanagerEditCopy_locked_data_extra(get_resource_data($copied), ['resource_license'], $extra, true);
    expect($linked())->toEqualCanonicalizing([$outside, $extra, $copied]);
    ps_query('DELETE FROM resource_license WHERE license = ? AND resource IN (?, ?)', ['i', $ref, 'i', $extra, 'i', $copied]);

    $download = $server->request($base . 'download.php?ref=' . $ref, headers: $headers);
    expect($download['status'])->toBe(200)
        ->and($download['headers']['content-disposition'])->toContain('fixture-licence.pdf')
        ->and(hash('sha256', $download['body']))->toBe(hash_file('sha256', $source));

    foreach ([false, true] as $unlink) {
        $menu = $server->request('/pages/ajax/load_actions.php?' . http_build_query([
            'actiontype' => 'collection', 'ref' => $collection, 'page' => 'collections',
        ]), headers: $headers);
        $document->loadHTML($menu['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $label = $GLOBALS['lang'][$unlink ? 'unlinklicense' : 'linklicense'];
        $href = (new DOMXPath($document))->evaluate('string(//option[normalize-space(.)="' . $label . '"]/@data-url)');
        expect(parse_url($href, PHP_URL_PATH))->toBe($base . 'batch.php');
        parse_str(parse_url($href, PHP_URL_QUERY), $params);
        expect((int) $params['collection'])->toBe($collection)->and(!empty($params['unlink']))->toBe($unlink);
        [$batch_page, $batch] = $form_submission('batch', $params);
        expect($batch_page)->toContain(escape($description), escape($payload['holder']))
            ->not->toContain($description, $payload['holder']);
        $result = $server->request($base . 'batch.php', ['ref' => $ref] + $batch, $headers);
        expect($result['status'])->toBeIn([302, 303]);
        expect($linked())->toEqualCanonicalizing($unlink ? [$outside] : [$resource, $other, $outside]);
    }

    [, $edit] = $form_submission('edit', ['ref' => $ref]);
    $edited = $server->request($base . 'edit.php', [
        'description' => $description . ' updated',
        'resources' => (string) $outside,
        'no_expiry_date' => 'yes',
    ] + $payload + $edit, $headers);
    expect($edited['status'])->toBeIn([302, 303])
        ->and(ps_query('SELECT description, expires FROM license WHERE ref = ?', ['i', $ref]))
        ->toBe([['description' => $description . ' updated', 'expires' => null]]);
    [, $delete] = $form_submission('delete', ['ref' => $ref]);
    $deleted = $server->request($base . 'delete.php', $delete, $headers);
    expect($deleted['status'])->toBeIn([302, 303])
        ->and(ps_query('SELECT ref FROM license WHERE ref = ?', ['i', $ref]))->toBeEmpty()
        ->and($linked())->toBeEmpty();
});

it('creates and links provider licence details through the resource edit permission', function () use (&$fixtures): void {
    require_once dirname(__DIR__, 2) . '/include/license_functions.php';
    register_plugin_language('licensemanager');
    $resource = $fixtures->resource(1, 0);
    $fixtures->onCleanup(static function () use ($resource): void {
        foreach (licensemanager_get_licenses($resource) ?: [] as $license) {
            licensemanager_delete_license((int) $license['ref']);
        }
    });
    $details = [
        'holder' => 'Example photographer',
        'description' => 'CC BY 4.0 https://creativecommons.org/licenses/by/4.0/',
    ];
    expect(licensemanager_record_imported_licenses($resource, [$details]))->toBeTrue();
    expect(licensemanager_get_licenses($resource))->toHaveCount(1)
        ->and(licensemanager_get_licenses($resource)[0])->toMatchArray($details + ['outbound' => 0]);

    $previous = $GLOBALS['userpermissions'];
    $GLOBALS['userpermissions'] = ['s', 'f*'];
    try {
        expect(licensemanager_record_imported_licenses($resource, [$details]))->toBeFalse();
    } finally {
        $GLOBALS['userpermissions'] = $previous;
    }
    expect(licensemanager_get_licenses($resource))->toHaveCount(1);
});

it('binds licence access to existing and proposed resource associations', function () use (&$fixtures): void {
    require_once dirname(__DIR__, 2) . '/include/license_functions.php';
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Licence editors ' . $id, 's,g,f*,e0,z-2');
    $editor = $fixtures->user('licence_editor_' . $id, $group);
    $editable = $fixtures->resource(1, 0);
    $protected = $fixtures->resource(1, -2);
    ps_query('INSERT INTO license (holder, description, outbound) VALUES (?, ?, ?)', ['s', $id, 's', $id, 'i', 1]);
    $license = sql_insert_id();
    $path = get_license_file_path($license);
    $fixtures->onCleanup(static function () use ($license, $path): void {
        ps_query('DELETE FROM resource_license WHERE license = ?', ['i', $license]);
        ps_query('DELETE FROM license WHERE ref = ?', ['i', $license]);
        try_unlink($path);
    });
    file_put_contents($path, 'Fixture ' . $id);
    ps_query('UPDATE license SET file = ? WHERE ref = ?', ['s', 'licence.txt', 'i', $license]);
    $link = static fn (int $ref) => ps_query(
        'INSERT INTO resource_license (resource, license) VALUES (?, ?)',
        ['i', $ref, 'i', $license]
    );
    $link($protected);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($editor);
    $base = '/plugins/licensemanager/pages/';
    $query = "?ref={$license}&resource={$editable}";
    $download = $base . 'download.php' . $query;
    $edit = $base . 'edit.php' . $query;
    expect($server->request($download, headers: $headers)['status'])->toBe(403)
        ->and($server->request($edit, headers: $headers)['status'])->toBe(403);
    $link($editable);
    expect($server->request($download, headers: $headers)['body'])->toBe('Fixture ' . $id)
        ->and($server->request($edit, headers: $headers)['status'])->toBe(403);

    ps_query('DELETE FROM resource_license WHERE license = ? AND resource = ?', ['i', $license, 'i', $protected]);
    $get = $server->request($edit . '&submitted=true&clear_file=yes', headers: $headers);
    expect($get['status'])->toBe(405)->and(file_get_contents($path))->toBe('Fixture ' . $id);
    $form = $server->request($edit, headers: $headers);
    expect($form['status'])->toBe(200);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[input[@name="submitted"]]');
    $payload = ['description' => 'Updated', 'outbound' => 1, 'holder' => $id] + $fields;
    $bad = $server->request($edit, ['resources' => "{$editable}, {$protected}"] + $payload, $headers);
    expect($bad['status'])->toBe(403)
        ->and(ps_value('SELECT description AS value FROM license WHERE ref = ?', ['i', $license], ''))->toBe($id)
        ->and(ps_array('SELECT resource AS value FROM resource_license WHERE license = ?', ['i', $license]))
        ->toBe([$editable]);
    $saved = $server->request($edit, ['resources' => (string) $editable] + $payload, $headers);
    expect($saved['status'])->toBeIn([302, 303])
        ->and(ps_value('SELECT description AS value FROM license WHERE ref = ?', ['i', $license], ''))->toBe('Updated');
    setup_user(get_user($editor));
    expect(licensemanager_delete_license($license))->toBeFalse();
});
