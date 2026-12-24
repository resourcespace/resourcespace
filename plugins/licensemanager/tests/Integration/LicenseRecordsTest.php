<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once dirname(__DIR__, 2) . '/include/file_functions.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'lang', 'license_attach_upload', 'multiple', 'upload_review_mode', 'hook_return_value', 'resource',
        'locked_fields', 'plugins', 'hook_cache', 'userpermissions', 'archive_standard',
        'hidden_fields_cache', 'restype_cache',
    ]);
    if (!is_plugin_activated('licensemanager')) {
        expect(activate_plugin('licensemanager'))->toBeTrue();
        $fixtures->onCleanup(static fn () => deactivate_plugin('licensemanager'));
    }
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('rejects unconfigured licence usage and renders legacy usage as text', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Licence editors ' . $id, 's,g,f*,e0');
    $editor = $fixtures->user('licenceeditor' . $id, $group);
    $resource = $fixtures->resource(1, 0);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $editor_headers = $server->signInFixtureUser($editor);
    $path = '/plugins/licensemanager/pages/edit.php?ref=new&resource=' . $resource;
    $form = $server->request($path, headers: $editor_headers);
    $fields = LocalTestServer::hiddenFields(
        $form['body'],
        '//form[contains(@action, "plugins/licensemanager/pages/edit.php")]'
    );
    expect($form['status'])->toBe(200)->and($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);

    $description = 'Usage validation ' . $id;
    $marker = '<span id="rs-licence-usage-breakout">marker</span>';
    $payload = array_replace($fields, [
        'submitted' => 'yes',
        'holder' => 'Example rights holder',
        'outbound' => '0',
        'description' => $description,
        'resources' => (string) $resource,
        'license_usage[0]' => $marker,
    ]);
    $rejected = $server->request('/plugins/licensemanager/pages/edit.php', $payload, $editor_headers);
    expect(ps_value('SELECT COUNT(*) AS value FROM license WHERE description = ?', ['s', $description], 0))
        ->toBe(0)
        ->and($rejected['status'])->toBe(400);

    $payload['license_usage[0]'] = 'Book';
    $accepted = $server->request('/plugins/licensemanager/pages/edit.php', $payload, $editor_headers);
    expect($accepted['status'])->toBeIn([302, 303]);
    $licence = (int) ps_value('SELECT ref AS value FROM license WHERE description = ?', ['s', $description], 0);
    expect($licence)->toBeGreaterThan(0);
    $fixtures->onCleanup(static function () use ($licence): void {
        ps_query('DELETE FROM resource_license WHERE license = ?', ['i', $licence]);
        ps_query('DELETE FROM license WHERE ref = ?', ['i', $licence]);
    });

    // An old or imported record can still contain text saved before input validation.
    ps_query('UPDATE license SET license_usage = ? WHERE ref = ?', ['s', $marker, 'i', $licence]);
    $manager = $fixtures->user('licencemanager' . $id, 3);
    $manager_headers = $server->signInFixtureUser($manager);
    $rights = $server->request(
        '/pages/view/rights.php?ref=' . $resource,
        headers: [...$manager_headers, 'X-Modal-Request: 1', 'X-Resource-Content: 1']
    );
    $list = $server->request(
        generateURL('/plugins/licensemanager/pages/list.php', ['findtext' => $description]),
        headers: $manager_headers
    );
    foreach ([$rights, $list] as $response) {
        expect($response['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->query('//*[@id="rs-licence-usage-breakout"]'))->toHaveCount(0)
            ->and($response['body'])->toContain(escape($marker), escape($description));
    }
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
    $form_submission = static function (string $name, array $params, array $headers) use ($server, $base): array {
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
    $panel_headers = [...$headers, 'X-Modal-Request: 1', 'X-Resource-Content: 1'];
    $view = $server->request('/pages/view/rights.php?ref=' . $outside, headers: $panel_headers);
    expect($view['status'])->toBe(200);
    $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $href = (new DOMXPath($document))->evaluate('string(//a[@data-resource-rights-create="licenses"]/@href)');
    expect(parse_url($href, PHP_URL_PATH))->toBe($base . 'edit.php');
    parse_str(parse_url($href, PHP_URL_QUERY), $params);
    expect($params)->toMatchArray([
        'ref' => 'new',
        'resource' => (string) $outside,
        'rights_panel' => 'licenses',
        'rights_create' => '1',
    ]);
    [$create_page, $fields] = $form_submission('edit', $params, $panel_headers);
    expect($fields['resource'])->toBe((string) $outside);
    $document->loadHTML($create_page, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->evaluate('string(//form[@data-resource-content-form]//textarea[@name="resources"])'))
        ->toBe((string) $outside);

    $description = '<b>Release reference</b> ' . $id;
    $payload = [
        'holder' => 'Example <em>rights</em> holder',
        'outbound' => '1',
        'description' => $description,
        'license_usage[0]' => 'Book',
        'expires' => '2001-01-01',
        'resources' => (string) $outside,
    ];
    $source = testFixture('Documents/basic.pdf');
    $uploaded = $server->request($base . 'edit.php', $payload + $fields + [
        'file' => new CURLFile($source, 'application/pdf', 'fixture-licence.pdf'),
    ], $panel_headers);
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
    $return_url = parse_url($uploaded['headers']['location']);
    expect($return_url['path'])->toBe('/pages/view/rights.php');
    parse_str($return_url['query'], $return_params);
    expect($return_params)->toMatchArray(['ref' => (string) $outside, 'tab' => 'rights', 'rights_panel' => 'licenses']);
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
        [$batch_page, $batch] = $form_submission('batch', $params, $headers);
        expect($batch_page)->toContain(escape($description), escape($payload['holder']))
            ->not->toContain($description, $payload['holder']);
        $result = $server->request($base . 'batch.php', ['ref' => $ref] + $batch, $headers);
        expect($result['status'])->toBeIn([302, 303]);
        expect($linked())->toEqualCanonicalizing($unlink ? [$outside] : [$resource, $other, $outside]);
    }

    [, $edit] = $form_submission('edit', ['ref' => $ref], $headers);
    $edited = $server->request($base . 'edit.php', [
        'description' => $description . ' updated',
        'resources' => (string) $outside,
        'no_expiry_date' => 'yes',
    ] + $payload + $edit, $headers);
    expect($edited['status'])->toBeIn([302, 303])
        ->and(ps_query('SELECT description, expires FROM license WHERE ref = ?', ['i', $ref]))
        ->toBe([['description' => $description . ' updated', 'expires' => null]]);
    [, $delete] = $form_submission('delete', ['ref' => $ref], $headers);
    $deleted = $server->request($base . 'delete.php', $delete, $headers);
    expect($deleted['status'])->toBeIn([302, 303])
        ->and(ps_query('SELECT ref FROM license WHERE ref = ?', ['i', $ref]))->toBeEmpty()
        ->and($linked())->toBeEmpty();
});

it('downloads SVG licence evidence as an attachment', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><text>fixture</text></svg>';
    ps_query(
        'INSERT INTO license (holder, description, file) VALUES (?, ?, ?)',
        ['s', 'Fixture holder', 's', 'SVG fixture', 's', 'licence-evidence.svg']
    );
    $ref = sql_insert_id();
    expect($ref)->toBeGreaterThan(0);
    ps_query('INSERT INTO resource_license (resource, license) VALUES (?, ?)', ['i', $resource, 'i', $ref]);
    expect(file_put_contents(get_license_file_path($ref), $svg))->toBe(strlen($svg));
    $fixtures->onCleanup(static function () use ($ref): void {
        ps_query('DELETE FROM resource_license WHERE license = ?', ['i', $ref]);
        ps_query('DELETE FROM license WHERE ref = ?', ['i', $ref]);
        $path = get_license_file_path($ref);
        if (is_file($path)) {
            unlink($path);
        }
    });
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $headers = $server->signInFixtureUser($fixtures->user('licence_svg_' . generateRandomTestID(10), 3));
    $download = $server->request('/plugins/licensemanager/pages/download.php?ref=' . $ref, headers: $headers);
    expect($download['status'])->toBe(200)
        ->and($download['headers']['content-type'])->toBe('application/octet-stream')
        ->and($download['headers']['content-disposition'])->toStartWith('attachment;')
        ->and($download['headers']['x-content-type-options'] ?? '')->toBe('nosniff')
        ->and($download['body'])->toBe($svg);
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

it('refuses to link an inaccessible licence through an editable upload', function () use (&$fixtures): void {
    require_once dirname(__DIR__, 2) . '/hooks/edit.php';
    require_once dirname(__DIR__, 2) . '/include/license_functions.php';
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Licence link editors ' . $id, 's,g,f*,e0,z-2,t');
    $editor = $fixtures->user('licencelink' . $id, $group);
    $protected = $fixtures->resource(1, -2);
    $editable = $fixtures->resource(1, 0, $editor);
    ps_query(
        'INSERT INTO license (holder, description, file, created_by) VALUES (?, ?, ?, ?)',
        ['s', 'Private holder ' . $id, 's', 'Private evidence ' . $id,
            's', 'evidence.txt', 'i', (int) $GLOBALS['userref']]
    );
    $licence = (int) sql_insert_id();
    ps_query('INSERT INTO resource_license (resource, license) VALUES (?, ?)', ['i', $protected, 'i', $licence]);
    $path = get_license_file_path($licence);
    expect(file_put_contents($path, 'Private evidence ' . $id))->toBeGreaterThan(0);
    $fixtures->onCleanup(static function () use ($licence, $path): void {
        ps_query('DELETE FROM resource_license WHERE license = ?', ['i', $licence]);
        ps_query('DELETE FROM license WHERE ref = ?', ['i', $licence]);
        if (is_file($path)) {
            unlink($path);
        }
    });

    $original_user = (int) $GLOBALS['userref'];
    $fixtures->onCleanup(static function () use ($original_user): void {
        setup_user(get_user($original_user));
    });
    setup_user(get_user($editor));
    expect(get_edit_access($editable))->toBeTrue()
        ->and(get_edit_access($protected))->toBeFalse()
        ->and(licensemanager_can_access_license($licence, $editable, false))->toBeFalse();

    $GLOBALS['license_attach_upload'] = true;
    $GLOBALS['upload_review_mode'] = true;
    $GLOBALS['multiple'] = false;
    $_POST['resource_license'] = (string) $licence;
    expect(HookLicensemanagerEditAftersaveresourcedata($editable))->toBe(['Error adding license record'])
        ->and(ps_value('SELECT COUNT(*) AS value FROM resource_license WHERE license = ? AND resource = ?',
            ['i', $licence, 'i', $editable], 0))->toBe(0)
        ->and(licensemanager_can_access_license($licence, $editable, false))->toBeFalse();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($editor);
    $download = $server->request(
        '/plugins/licensemanager/pages/download.php?ref=' . $licence . '&resource=' . $editable,
        headers: $headers
    );
    expect($download['status'])->toBe(403);

    $another_editable = $fixtures->resource(1, 0, $editor);
    ps_query(
        'INSERT INTO license (holder, created_by) VALUES (?, ?)',
        ['s', 'Shared holder ' . $id, 'i', $original_user]
    );
    $shared_licence = (int) sql_insert_id();
    $fixtures->onCleanup(static function () use ($shared_licence): void {
        ps_query('DELETE FROM resource_license WHERE license = ?', ['i', $shared_licence]);
        ps_query('DELETE FROM license WHERE ref = ?', ['i', $shared_licence]);
    });
    ps_query(
        'INSERT INTO resource_license (resource, license) VALUES (?, ?)',
        ['i', $editable, 'i', $shared_licence]
    );
    $_POST['resource_license'] = (string) $shared_licence;
    expect(HookLicensemanagerEditAftersaveresourcedata($another_editable))->toBeTrue()
        ->and(ps_value('SELECT COUNT(*) AS value FROM resource_license WHERE license = ? AND resource = ?',
            ['i', $shared_licence, 'i', $another_editable], 0))->toBe(1);
});

it('keeps a crafted batch collection parameter inside its form value', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $manager_group = $fixtures->group('Licence batch managers ' . $id, 's,g,f*,lm');
    $reader_group = $fixtures->group('Licence batch readers ' . $id, 's,g,f*');
    $manager = $fixtures->user('licencebatchmanager' . $id, $manager_group);
    $reader = $fixtures->user('licencebatchreader' . $id, $reader_group);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $collection = '1"><b data-batch-marker="unsafe">';
    $path = '/plugins/licensemanager/pages/batch.php?' . http_build_query(['collection' => $collection]);

    foreach ([(int) $GLOBALS['userref'], $manager] as $user) {
        $response = $server->request($path, headers: $server->signInFixtureUser($user));
        expect($response['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $input = $xpath->query('//input[@name="collection"]')->item(0);
        expect($input)->toBeInstanceOf(DOMElement::class)
            ->and($input->getAttribute('value'))->toBe($collection)
            ->and($xpath->query('//*[@data-batch-marker="unsafe"]'))->toHaveCount(0);
    }

    $denied = $server->request($path, headers: $server->signInFixtureUser($reader));
    expect($denied['body'])->not->toContain('name="collection"');
});

it('applies licence search restrictions to references and totals', function () use (&$fixtures): void {
    require_once dirname(__DIR__, 2) . '/hooks/all.php';
    register_plugin_language('licensemanager');
    $first = $fixtures->resource(1, 0);
    $excluded = $fixtures->resource(1, 0);
    $hidden = $fixtures->resource(2, 0);
    $archived = $fixtures->resource(1, 2);
    $fixtures->onCleanup(static function () use ($first): void {
        foreach (licensemanager_get_licenses($first) ?: [] as $licence) {
            licensemanager_delete_license((int) $licence['ref']);
        }
    });
    expect(licensemanager_record_imported_licenses($first, [['holder' => 'Example rights holder']]))->toBeTrue();
    $ref = (int) licensemanager_get_licenses($first)[0]['ref'];
    foreach ([$excluded, $hidden, $archived] as $resource) {
        expect(licensemanager_link_license($ref, $resource))->toBeTrue();
    }

    $GLOBALS['plugins'] = ['licensemanager'];
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'lm', 'T2'];
    $GLOBALS['archive_standard'] = false;
    $page = $GLOBALS['pagename'] ?? '';
    $GLOBALS['hook_cache'] = ["search_conditions|{$page}" => [
        static function (ArrayObject $conditions) use ($excluded): void {
            $conditions[] = search_condition('ref', 'not_equals', $excluded);
        },
    ]];

    $search = '!license' . $ref;
    $states = implode(',', get_workflow_states());
    $refs = do_search($search, archive: $states, stats_logging: false, return_refs_only: true);
    $count = do_search($search, archive: $states, fetchrows: [0, 0], stats_logging: false);
    expect(array_column($refs, 'ref'))->toBe([$first, $archived])
        ->and((int) $count['total'])->toBe(2);
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    expect(do_search($search, archive: $states, stats_logging: false))->toBe([]);
});
