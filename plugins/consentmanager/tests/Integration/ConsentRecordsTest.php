<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once dirname(__DIR__, 2) . '/hooks/all.php';

beforeAll(function (): void {
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
});

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'lang', 'userpermissions', 'usergroup', 'get_resource_data_cache', 'querycount',
        'consent_expiry_notification_days', 'consent_attach_upload', 'upload_review_mode',
        'multiple', 'hook_return_value', 'plugins', 'hook_cache', 'archive_standard',
        'hidden_fields_cache', 'restype_cache', 'resource', 'locked_fields', 'config_show_performance_footer',
    ]);
    register_plugin_language('consentmanager');
    $GLOBALS['consent_expiry_notification_days'] = 30;
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

$create = static function (IntegrationFixtures $fixtures, string $name, ?string $expiry): int {
    $ref = consentmanager_create_consent(
        $name,
        '1980-02-03',
        'Example address',
        'Example guardian',
        'consent@example.invalid',
        '01234 567890',
        'Internal communications',
        'Example notes',
        '2020-05-20',
        $expiry,
        (string) $GLOBALS['userref']
    );
    expect($ref)->toBeInt()->toBeGreaterThan(0);
    $fixtures->onCleanup(static function () use ($ref): void {
        if (consentmanager_get_consent($ref)) {
            consentmanager_delete_consent($ref);
        }
        $path = get_consent_file_path($ref);
        if (is_file($path)) {
            unlink($path);
        }
    });
    return $ref;
};

it('saves consent details and attachment bytes and filters by expiry', function () use (&$fixtures, $create): void {
    $name = 'Consent ' . generateRandomTestID(14);
    $fixtures->plugin('consentmanager');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($fixtures->user('consentadmin' . generateRandomTestID(12), 3));
    $base = '/plugins/consentmanager/pages/';
    $document = new DOMDocument();
    $home = $server->request('/pages/team/team_home.php', headers: $headers);
    $document->loadHTML($home['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $href = (new DOMXPath($document))->evaluate('string(//a[contains(@href,"consentmanager/pages/list.php")]/@href)');
    expect($href)->toEndWith($base . 'list.php');
    $list = $server->request(parse_url($href, PHP_URL_PATH), headers: $headers);
    $document->loadHTML($list['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $href = (new DOMXPath($document))->evaluate('string(//a[contains(@href,"consentmanager/pages/edit.php?ref=new")]/@href)');
    expect($href)->toBe($base . 'edit.php?ref=new');
    $new = $server->request($href, headers: $headers);
    $form_xpath = '//form[contains(@action,"consentmanager/pages/edit.php")]';
    $fields = LocalTestServer::hiddenFields($new['body'], $form_xpath);
    $input = [
        'name' => $name, 'date_of_birth' => '1980-02-03', 'address' => 'Example address',
        'parent_guardian_name' => 'Example guardian', 'email' => 'consent@example.invalid', 'telephone' => '01234 567890',
        'date_of_consent' => '2020-05-20', 'expires' => date('Y-m-d', strtotime('+1 year')), 'notes' => 'Example notes',
    ];
    $source = testFixture('Documents/basic.pdf');
    $save = $server->request($base . 'edit.php', $fields + $input + [
        'consent_usage[0]' => 'Print', 'consent_usage[1]' => 'Websites',
        'file' => new CURLFile($source, 'application/pdf', 'Consent evidence.pdf'),
    ], $headers);
    expect($save['status'])->toBe(302);
    $active = (int) ps_value('SELECT ref AS value FROM consent WHERE name = ?', ['s', $name], 0);
    expect($active)->toBeGreaterThan(0);
    $fixtures->onCleanup(static function () use ($active): void {
        if (consentmanager_get_consent($active)) {
            consentmanager_delete_consent($active);
        }
        $file = get_consent_file_path($active);
        if (is_file($file)) {
            unlink($file);
        }
    });
    $expired = $create($fixtures, $name . ' expired', '2001-01-01');
    $stored = consentmanager_get_consent($active);
    expect($stored)->toMatchArray($input + ['consent_usage' => 'Print, Websites']);
    expect(array_column(consentmanager_get_all_consents($name, 'active'), 'ref'))->toBe([$active])
        ->and(array_column(consentmanager_get_all_consents($name, 'expired'), 'ref'))->toBe([$expired]);

    $attachment = file_get_contents($source);
    expect($stored['file'])->toBe('Consent evidence.pdf')
        ->and(file_get_contents(get_consent_file_path($active)))->toBe($attachment);
    $page = $server->request($base . 'edit.php?ref=' . $active, headers: $headers);
    expect($page['status'])->toBe(200);
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $link = (new DOMXPath($document))->query(
        $form_xpath . '//a[starts-with(@href,"' . $base . 'download.php?")]'
    )->item(0);
    expect($link)->toBeInstanceOf(DOMElement::class)
        ->and(trim($link->textContent))->toBe('Consent evidence.pdf');
    $href = $link->getAttribute('href');
    parse_str((string) parse_url($href, PHP_URL_QUERY), $params);
    expect($params)->toMatchArray(['ref' => (string) $active, 'resource' => '']);
    $download = $server->request($href, headers: $headers);
    expect($download['status'])->toBe(200)
        ->and($download['headers']['content-type'])->toBe('application/pdf')
        ->and($download['body'])->toBe($attachment);

    foreach (['active' => $active, 'expired' => $expired] as $status => $expected) {
        $list = $server->request(generateURL($base . 'list.php', [
            'findtext' => $name, 'consent_status' => $status,
        ]), headers: $headers);
        expect($list['status'])->toBe(200);
        $document->loadHTML($list['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $rows = $xpath->query('//div[contains(@class,"consent-table")]//tr/td[1]');
        expect($xpath->evaluate('string(//select[@id="consent_status"]/option[@selected]/@value)'))->toBe($status)
            ->and($rows->length)->toBe(1)
            ->and(trim($rows->item(0)->textContent))->toBe((string) $expected);
    }

    $fields = LocalTestServer::hiddenFields($page['body'], $form_xpath);
    $edit = $server->request($base . 'edit.php', $fields + [
        'consent_usage' => ['Print'], 'notes' => 'Updated scope', 'no_expiry_date' => 'yes',
    ] + $input, $headers);
    expect($edit['status'])->toBe(302)->and(consentmanager_get_consent($active))->toMatchArray([
        'consent_usage' => 'Print', 'notes' => 'Updated scope', 'expires' => null, 'file' => 'Consent evidence.pdf',
    ]);
    $href = (new DOMXPath($document))->evaluate('string(//a[contains(@href,"consentmanager/pages/delete.php?")]/@href)');
    expect($href)->toStartWith($base . 'delete.php?');
    $delete = $server->request($href, headers: $headers);
    $fields = LocalTestServer::hiddenFields($delete['body'], '//form[contains(@action,"consentmanager/pages/delete.php")]');
    expect((int) $fields['ref'])->toBe($expired);
    $deleted = $server->request($base . 'delete.php', $fields, $headers);
    expect($deleted['status'])->toBe(302)->and(consentmanager_get_consent($expired))->toBeFalse()
        ->and(array_column(consentmanager_get_all_consents($name), 'ref'))->toBe([$active]);
});

it('renders another manager’s consent name and filename as text', function () use (&$fixtures): void {
    $fixtures->plugin('consentmanager');
    $id = generateRandomTestID(12);
    $manager = $fixtures->user('consent_manager_' . $id, $fixtures->group('Consent managers ' . $id, 's,g,f*,cm'));
    $admin = $fixtures->user('consent_admin_' . $id, 3);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $manager_headers = $server->signInFixtureUser($manager);
    $base = '/plugins/consentmanager/pages/';
    $new = $server->request($base . 'edit.php?ref=new', headers: $manager_headers);
    expect($new['status'])->toBe(200);
    $fields = LocalTestServer::hiddenFields(
        $new['body'],
        '//form[contains(@action,"consentmanager/pages/edit.php")]'
    );
    $name = 'Consent </option><b data-injected="name">' . $id;
    $filename = 'Evidence <img data-injected="file">.pdf';
    $source = testFixture('Documents/basic.pdf');
    $saved = $server->request($base . 'edit.php', $fields + [
        'name' => $name,
        'date_of_birth' => '1980-02-03',
        'date_of_consent' => '2020-05-20',
        'file' => new CURLFile($source, 'application/pdf', $filename),
    ], $manager_headers);
    expect($saved['status'])->toBe(302);
    $ref = (int) ps_value('SELECT ref AS value FROM consent WHERE name = ?', ['s', $name], 0);
    expect($ref)->toBeGreaterThan(0);
    $fixtures->onCleanup(static function () use ($ref): void {
        consentmanager_delete_consent($ref);
        $path = get_consent_file_path($ref);
        if (is_file($path)) {
            unlink($path);
        }
    });
    $stored_filename = consentmanager_get_consent($ref)['file'];
    expect($stored_filename)->toContain('<img data-injected=');

    $admin_headers = $server->signInFixtureUser($admin);
    $batch = $server->request($base . 'batch.php', headers: $admin_headers);
    expect($batch['status'])->toBe(200)
        ->and($batch['body'])->not->toContain($name)
        ->and($batch['body'])->toContain(escape($name));
    $edit = $server->request($base . 'edit.php?ref=' . $ref, headers: $admin_headers);
    expect($edit['status'])->toBe(200)
        ->and($edit['body'])->not->toContain($stored_filename)
        ->and($edit['body'])->toContain(escape($stored_filename));
});

it('downloads SVG consent evidence as an attachment', function () use (&$fixtures, $create): void {
    $fixtures->plugin('consentmanager');
    $name = 'SVG consent ' . generateRandomTestID(12);
    $ref = $create($fixtures, $name, null);
    $source = tempnam(sys_get_temp_dir(), 'consent_svg_');
    expect($source)->toBeString();
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><text>fixture</text></svg>';
    expect(file_put_contents($source, $svg))->toBe(strlen($svg));
    $fixtures->onCleanup(static function () use ($source): void {
        if (is_file($source)) {
            unlink($source);
        }
    });
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $headers = $server->signInFixtureUser($fixtures->user('consent_svg_' . generateRandomTestID(10), 3));
    $base = '/plugins/consentmanager/pages/';
    $page = $server->request($base . 'edit.php?ref=' . $ref, headers: $headers);
    $fields = LocalTestServer::hiddenFields(
        $page['body'],
        '//form[contains(@action,"consentmanager/pages/edit.php")]'
    );
    $uploaded = $server->request($base . 'edit.php', $fields + [
        'name' => $name,
        'file' => new CURLFile($source, 'image/svg+xml', 'consent-evidence.svg'),
    ], $headers);
    expect($uploaded['status'])->toBe(302)
        ->and(consentmanager_get_consent($ref)['file'])->toBe('consent-evidence.svg');

    $download = $server->request($base . 'download.php?ref=' . $ref, headers: $headers);
    expect($download['status'])->toBe(200)
        ->and($download['headers']['content-type'])->toBe('application/octet-stream')
        ->and($download['headers']['content-disposition'])->toStartWith('attachment;')
        ->and($download['headers']['x-content-type-options'] ?? '')->toBe('nosniff')
        ->and($download['body'])->toBe($svg);
});

it('links and unlinks consent on collection members and respects edit permissions', function () use (&$fixtures, $create): void {
    $consent = $create($fixtures, 'Consent ' . generateRandomTestID(14), null);
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Consent scope ' . generateRandomTestID(14));
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    $unrelated = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($first, $collection))->toBeTrue()
        ->and(add_resource_to_collection($second, $collection))->toBeTrue()
        ->and(consentmanager_link_consent($consent, $unrelated))->toBeTrue();

    $fixtures->plugin('consentmanager');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($fixtures->user('consentbatch' . generateRandomTestID(12), 3));
    foreach (['link_consent_batch', 'unlink_consent_batch'] as $action) {
        $menu = $server->request('/pages/ajax/load_actions.php?' . http_build_query([
            'actiontype' => 'collection', 'ref' => $collection, 'page' => 'collections',
        ]), headers: $headers);
        $document = new DOMDocument();
        $document->loadHTML($menu['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $href = (new DOMXPath($document))->evaluate('string(//option[@value="' . $action . '"]/@data-url)');
        expect($href)->toStartWith('/plugins/consentmanager/pages/batch.php?');
        $page = $server->request($href, headers: $headers);
        $fields = LocalTestServer::hiddenFields($page['body'], '//form[contains(@action,"consentmanager/pages/batch.php")]');
        expect((int) $fields['collection'])->toBe($collection)->and($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        expect((new DOMXPath($document))->query('//select[@name="ref"]/option[@value="' . $consent . '"]')->length)->toBe(1);
        $result = $server->request('/plugins/consentmanager/pages/batch.php', ['ref' => $consent] + $fields, $headers);
        expect($result['status'])->toBe(302);
        if ($action === 'link_consent_batch') {
            expect(consentmanager_get_consent($consent)['resources'])->toEqualCanonicalizing([$first, $second, $unrelated]);
            $admin = $GLOBALS['userpermissions'];
            $GLOBALS['userpermissions'] = ['s', 'f*'];
            expect(consentmanager_unlink_consent($consent, $first))->toBeFalse();
            $GLOBALS['userpermissions'] = $admin;
        } else {
            expect(consentmanager_get_consent($consent)['resources'])->toBe([$unrelated]);
        }
    }

    expect(consentmanager_delete_consent($consent))->toBeTrue()
        ->and(consentmanager_get_consents($unrelated))->toBeEmpty();
});

it('prefills the resource on a new consent and carries a locked consent into the next upload', function () use (&$fixtures, $create): void {
    require_once dirname(__DIR__, 2) . '/hooks/edit.php';
    $fixtures->plugin('consentmanager');
    $id = generateRandomTestID(12);
    $user = $fixtures->user('consenteditor' . $id, 3);
    $first = $fixtures->resource(1, 0, $user);
    $next = $fixtures->resource(1, 0, $user);
    $consent = $create($fixtures, 'Publication approval ' . $id, null);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = [...$server->signInFixtureUser($user), 'X-Modal-Request: 1', 'X-Resource-Content: 1'];
    $view = $server->request('/pages/view/rights.php?ref=' . $first, headers: $headers);
    expect($view['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $link = (new DOMXPath($document))->evaluate('string(//a[@data-resource-rights-create="consents"]/@href)');
    expect($link)->not->toBeEmpty();
    $parsed = parse_url($link);
    $form = $server->request($parsed['path'] . '?' . $parsed['query'], headers: $headers);
    expect($form['status'])->toBe(200);
    $document->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->evaluate('string(//textarea[@name="resources"])'))->toBe((string) $first);

    $GLOBALS['consent_attach_upload'] = true;
    $GLOBALS['upload_review_mode'] = true;
    $GLOBALS['multiple'] = false;
    unset($GLOBALS['hook_return_value']);
    $_POST['resource_consent'] = (string) $consent;
    expect(HookConsentmanagerEditAftersaveresourcedata($first))->toBeTrue();
    $resource = get_resource_data($next);
    HookConsentmanagerEditCopy_locked_data_extra($resource, [], $first, true);
    expect(consentmanager_get_consents($next))->toBeEmpty();
    $copied = HookConsentmanagerEditCopy_locked_data_extra($resource, ['resource_consent'], $first, true);
    expect((int) $copied['resource_consent'])->toBe($consent)
        ->and(array_map('intval', array_column(consentmanager_get_consents($next), 'ref')))->toBe([$consent]);
});

it('keeps consent links and attachments intact on denied requests', function () use (&$fixtures, $create): void {
    $fixtures->plugin('consentmanager');
    $id = generateRandomTestID(12);
    $ref = $create($fixtures, 'Protected ' . $id, null);
    $protected = $fixtures->resource(1, -2);
    $editable = $fixtures->resource(1, 0);
    expect(consentmanager_link_consent($ref, $protected))->toBeTrue();
    $file = get_consent_file_path($ref);
    file_put_contents($file, 'Evidence ' . $id);
    ps_query('UPDATE consent SET file = ? WHERE ref = ?', ['s', 'evidence.pdf', 'i', $ref]);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $path = '/plugins/consentmanager/pages/edit.php?ref=' . $ref;
    $admin = $server->signInFixtureUser($fixtures->user('consent_admin_' . $id, 3));
    $get = $server->request($path . '&submitted=true&clear_file=yes', headers: $admin);
    expect($get['status'])->toBe(405);
    foreach (['s,g,e0,f*,z-2', 's,g,e0,f*,z-2,t'] as $index => $permissions) {
        $group = $fixtures->group("Consent {$index} {$id}", $permissions);
        $user = $fixtures->user("consent{$index}{$id}", $group);
        $session = generateSecureKey(32);
        ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
            's', $session, 'i', $user,
        ]);
        $headers = $server->sessionHeaders($session);
        $payload = [
            'submitted' => 'true', 'resources' => (string) $editable, 'clear_file' => 'yes', 'name' => 'Changed',
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'consentmanager_edit'),
        ];
        expect($server->request($path, $payload, $headers)['status'])->toBe(403);
        $payload['file'] = new CURLFile(testFixture('Documents/basic.pdf'), 'application/pdf', 'other.pdf');
        expect($server->request($path . '&resource=' . $editable, $payload, $headers)['status'])->toBe(403);
    }
    expect(consentmanager_get_consent($ref))->toMatchArray([
        'resources' => [$protected], 'name' => 'Protected ' . $id, 'file' => 'evidence.pdf',
    ])->and(file_get_contents($file))->toBe('Evidence ' . $id);
    $page = $server->request($path, headers: $admin);
    $fields = LocalTestServer::hiddenFields($page['body'], '//form[input[@name="submitted"]]');
    $saved = $server->request($path, ['resources' => (string) $editable, 'name' => 'Approved'] + $fields, $admin);
    expect($saved['status'])->toBe(302)
        ->and(consentmanager_get_consent($ref))->toMatchArray(['resources' => [$editable], 'name' => 'Approved']);
});

it('confines consent API links and writes to records the caller may manage', function () use (
    &$fixtures,
    $create
): void {
    $fixtures->plugin('consentmanager');
    $id = generateRandomTestID(10);
    $victim = $create($fixtures, 'Victim consent ' . $id, null);
    $protected = $fixtures->resource(1, 2);
    $own = $fixtures->resource(1, 0);
    expect(consentmanager_link_consent($victim, $protected))->toBeTrue();
    $file = get_consent_file_path($victim);
    expect(file_put_contents($file, 'Original evidence'))->toBe(17);
    ps_query('UPDATE consent SET file = ? WHERE ref = ?', ['s', 'evidence.pdf', 'i', $victim]);

    $viewer_name = 'consentviewer' . $id;
    $fixtures->user($viewer_name, $fixtures->group('Consent viewer ' . $id, 's,g,f*'));
    $basic_name = 'consentbasic' . $id;
    $team_name = 'consentteam' . $id;
    $manager_name = 'consentmanager' . $id;
    $basic = $fixtures->user($basic_name, $fixtures->group('Consent basic ' . $id, 's,g,e0,f*'));
    $team = $fixtures->user($team_name, $fixtures->group('Consent team ' . $id, 's,g,e0,f*,t'));
    $fixtures->user($manager_name, $fixtures->group('Consent global ' . $id, 's,g,f*,cm'));
    $collection = $fixtures->collection($team, 'Team collection ' . $id);
    expect(add_resource_to_collection($own, $collection))->toBeTrue();
    $fixtures->onCleanup(static function () use ($viewer_name, $basic_name, $team_name, $manager_name): void {
        ps_query('DELETE FROM api_log WHERE user IN (?, ?, ?, ?)', [
            's', $viewer_name, 's', $basic_name, 's', $team_name, 's', $manager_name,
        ]);
    });
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'enable_remote_apis' => true]);
    $call = static function (string $user, string $function, array $arguments, ?array $post = null) use ($server): mixed {
        $query = http_build_query(['user' => $user, 'function' => $function] + $arguments);
        $sign = hash('sha256', get_api_key($user) . $query);
        $response = $post === null
            ? $server->request('/api/index.php?' . $query . '&sign=' . $sign)
            : $server->request('/api/index.php', [
                'user' => $user, 'sign' => $sign, 'query' => $query . '&sign=' . $sign,
            ] + $post);
        expect($response['status'])->toBe(200);
        return json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    };

    expect($call($basic_name, 'consentmanager_link_consent', [
        'consent' => $victim, 'resource' => $own,
    ]))->toBeFalse();
    expect($call($basic_name, 'consentmanager_get_consents', ['ref' => $own]))->toBe([]);
    $open = $fixtures->resource(1, 0);
    $linked = $create($fixtures, 'Visible consent ' . $id, '2001-01-01');
    expect(consentmanager_link_consent($linked, $open))->toBeTrue();
    $summary = $call($viewer_name, 'consentmanager_get_consents', ['ref' => $open]);
    expect($summary)->toHaveCount(1)
        ->and(array_keys($summary[0]))->toEqualCanonicalizing([
            'ref', 'name', 'display_status', 'consent_usage', 'expires', 'date_of_consent', 'created_by',
        ])
        ->and($summary[0]['display_status'])->toBe('expired');
    foreach ([$manager_name, $team_name] as $reader) {
        $full = $call($reader, 'consentmanager_get_consents', ['ref' => $open]);
        expect($full[0]['email'])->toBe('consent@example.invalid');
    }

    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $open]);
    expect($call($viewer_name, 'consentmanager_get_consents', ['ref' => $open]))->toBeFalse();

    $basic_headers = $server->signInFixtureUser($basic);
    expect($server->request(
        '/plugins/consentmanager/pages/download.php?ref=' . $victim . '&resource=' . $own,
        headers: $basic_headers
    )['status'])->toBe(403);

    $update = [
        'consent' => $victim, 'name' => 'Changed by another team', 'email' => 'changed@example.invalid',
        'telephone' => '', 'consent_usage' => 'Changed',
    ];
    expect($call($team_name, 'consentmanager_update_consent', $update))->toBeFalse()
        ->and($call($team_name, 'consentmanager_save_file', [
            'consent' => $victim, 'filename' => 'changed.pdf',
        ], ['filedata' => 'Changed evidence']))->toBeFalse()
        ->and($call($team_name, 'consentmanager_link_consent', [
            'consent' => $victim, 'resource' => $own,
        ]))->toBeFalse()
        ->and($call($team_name, 'consentmanager_batch_link_unlink', [
            'consent' => $victim, 'collection' => $collection, 'unlink' => 0,
        ]))->toBeFalse();
    expect(consentmanager_get_consent($victim))->toMatchArray([
        'name' => 'Victim consent ' . $id, 'file' => 'evidence.pdf', 'resources' => [$protected],
    ])->and(file_get_contents($file))->toBe('Original evidence');

    setup_user(get_user($team));
    $local = $create($fixtures, 'Team consent ' . $id, null);
    expect($call($team_name, 'consentmanager_link_consent', [
        'consent' => $local, 'resource' => $own,
    ]))->toBeTrue();
    $update['consent'] = $local;
    expect($call($team_name, 'consentmanager_update_consent', $update))->toBeTrue()
        ->and($call($team_name, 'consentmanager_save_file', [
            'consent' => $local, 'filename' => 'team.pdf',
        ], ['filedata' => 'Team evidence']))->toBeTrue();
    expect(consentmanager_get_consent($local))->toMatchArray([
        'name' => 'Changed by another team', 'file' => 'team.pdf', 'resources' => [$own],
    ]);
    expect($call($manager_name, 'consentmanager_update_consent', array_replace(
        $update,
        ['consent' => $victim]
    )))->toBeTrue();
});

it('shows consent actions only when the editor permits them', function () use (&$fixtures, $create): void {
    $fixtures->plugin('consentmanager');
    $ref = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, -2);
    $local = $create($fixtures, 'Editable record', null);
    $shared = $create($fixtures, 'Shared record', null);
    expect(consentmanager_link_consent($local, $ref))->toBeTrue()
        ->and(consentmanager_link_consent($shared, $ref))->toBeTrue()
        ->and(consentmanager_link_consent($shared, $other))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $cases = [
        's,g,f*,e0' => [],
        's,g,f*,e0,t' => ['new', (string) $local],
        's,g,f*,cm' => ['new', (string) $local, (string) $shared],
    ];
    foreach ($cases as $permissions => $expected_edits) {
        $group = $fixtures->group('Consent tools ' . generateRandomTestID(10), $permissions);
        $headers = $server->signInFixtureUser($fixtures->user('tools_' . generateRandomTestID(10), $group));
        $page = $server->request(
            '/pages/view/rights.php?ref=' . $ref,
            headers: [...$headers, 'X-Modal-Request: 1', 'X-Resource-Content: 1']
        );
        expect($page['status'])->toBe(200)
            ->and($page['body'])->toContain('Editable record', 'Shared record');

        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $links = (new DOMXPath($document))->query('//a[contains(@href,"/plugins/consentmanager/pages/")]');
        $actions = ['edit' => [], 'unlink' => []];
        foreach ($links as $link) {
            $url = parse_url($link->getAttribute('href'));
            parse_str($url['query'], $params);
            expect($params['resource'])->toBe((string) $ref);
            $actions[basename($url['path'], '.php')][] = $params['ref'];
        }
        expect($actions['edit'])->toEqualCanonicalizing($expected_edits)
            ->and($actions['unlink'])->toEqualCanonicalizing([(string) $local, (string) $shared]);
    }
});

it('checks shared consent associations with a bounded number of resource queries', function () use (
    &$fixtures,
    $create
): void {
    $fixtures->plugin('consentmanager');
    $first = $create($fixtures, 'First shared consent', null);
    $second = $create($fixtures, 'Second shared consent', null);
    $resources = [];
    for ($index = 0; $index < 12; $index++) {
        $resource = $fixtures->resource(1, 0);
        $resources[] = $resource;
        expect(consentmanager_link_consent($first, $resource))->toBeTrue()
            ->and(consentmanager_link_consent($second, $resource))->toBeTrue();
    }

    $group = $fixtures->group('Consent editor ' . generateRandomTestID(10), 's,g,e0,t');
    setup_user(get_user($fixtures->user('consent_editor_' . generateRandomTestID(10), $group)));
    foreach ($resources as $resource) {
        unset($GLOBALS['get_resource_data_cache'][$resource]);
    }
    get_resource_table_joins();
    columns_in('resource');
    $GLOBALS['querycount'] = 0;
    expect(consentmanager_edit_permissions([$first, $second]))->toBe([
        $first => true,
        $second => true,
    ]);
    expect($GLOBALS['querycount'])->toBeLessThan(12);
});

it('filters linked consent resources before paging across states', function () use (&$fixtures, $create): void {
    $ref = $create($fixtures, 'Consent ' . generateRandomTestID(14), null);
    $first = $fixtures->resource(1, 0);
    $excluded = $fixtures->resource(1, 0);
    $confidential = $fixtures->resource(1, 0);
    $archived = $fixtures->resource(1, 2);
    foreach ([$first, $excluded, $confidential, $archived] as $resource) {
        expect(consentmanager_link_consent($ref, $resource))->toBeTrue();
    }
    expect(put_resource_data($confidential, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();

    $GLOBALS['plugins'] = ['consentmanager'];
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'cm'];
    $GLOBALS['archive_standard'] = false;
    $page = $GLOBALS['pagename'] ?? '';
    $GLOBALS['hook_cache'] = ["search_conditions|{$page}" => [
        static function (ArrayObject $conditions) use ($excluded): void {
            $conditions[] = search_condition('ref', 'not_equals', $excluded);
        },
    ]];

    $search = '!consent' . $ref;
    $states = implode(',', get_workflow_states());
    foreach ([$first, $archived] as $offset => $expected) {
        $result = do_search($search, archive: $states, fetchrows: [$offset, 1], stats_logging: false);
        expect(array_column($result['data'], 'ref'))->toBe([$expected])
            ->and((int) $result['total'])->toBe(2);
    }
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    expect(do_search($search, archive: $states, stats_logging: false))->toBe([]);
});

it('offers only consent records the upload reviewer may link', function () use (&$fixtures, $create): void {
    require_once dirname(__DIR__, 2) . '/hooks/edit.php';
    $fixtures->plugin('consentmanager');
    $id = generateRandomTestID(10);
    $original_user = (int) $GLOBALS['userref'];
    $fixtures->onCleanup(static fn () => setup_user(get_user($original_user)));
    $group = $fixtures->group('Consent upload editor ' . $id, 's,g,e0,f*,t');
    $editor = $fixtures->user('consentupload' . $id, $group);
    $target = $fixtures->resource(1, 0, $editor);
    $restricted = $fixtures->resource(1, 2);
    $foreign = $create($fixtures, 'Another user unlinked ' . $id, null);
    $inaccessible = $create($fixtures, 'Inaccessible association ' . $id, null);
    expect(consentmanager_link_consent($inaccessible, $restricted))->toBeTrue();

    setup_user(get_user($editor));
    $owned = $create($fixtures, 'Owned unlinked ' . $id, null);
    expect((int) ps_value('SELECT created_by AS value FROM consent WHERE ref = ?', ['i', $owned], 0))
        ->toBe($editor);
    expect(checkperm('t'))->toBeTrue();
    expect(array_map('intval', array_column(consentmanager_get_all_consents_grouped(), 'ref')))->toContain($owned);
    expect(array_map('intval', array_column(consentmanager_get_linkable_consents_grouped(), 'ref')))->toContain($owned);
    $GLOBALS['consent_attach_upload'] = true;
    $GLOBALS['upload_review_mode'] = true;
    $GLOBALS['multiple'] = false;
    $GLOBALS['locked_fields'] = [];
    $GLOBALS['resource'] = get_resource_data($target) + ['resource_consent' => 0];
    ob_start();
    try {
        HookConsentmanagerEditEndofmetadataaddcustomfield();
        $html = (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
    expect($html)->toContain('value="' . $owned . '"');
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $options = (new DOMXPath($document))->query('//select[@name="resource_consent"]//option/@value');
    $available = [];
    foreach ($options as $option) {
        $available[] = (int) $option->nodeValue;
    }
    expect($available)->toContain($owned)
        ->not->toContain($foreign, $inaccessible)
        ->and(consentmanager_link_consent($owned, $target))->toBeTrue()
        ->and(consentmanager_link_consent($foreign, $target))->toBeFalse()
        ->and(consentmanager_link_consent($inaccessible, $target))->toBeFalse();
    expect(array_map('intval', array_column(consentmanager_get_consents($target), 'ref')))->toBe([$owned]);
});

it('copies locked consent links with linear work and reports denied targets', function () use (
    &$fixtures,
    $create
): void {
    require_once dirname(__DIR__, 2) . '/hooks/edit.php';
    $fixtures->plugin('consentmanager');
    $id = generateRandomTestID(10);
    $original_user = (int) $GLOBALS['userref'];
    $fixtures->onCleanup(static fn () => setup_user(get_user($original_user)));
    $group = $fixtures->group('Consent batch editor ' . $id, 's,g,e0,f*,t');
    $editor = $fixtures->user('consentbatch' . $id, $group);
    setup_user(get_user($editor));
    $GLOBALS['consent_attach_upload'] = true;
    $GLOBALS['config_show_performance_footer'] = true;
    $query_counts = [];
    foreach ([8, 24] as $size) {
        $source = $fixtures->resource(1, 0, $editor);
        $consent = $create($fixtures, 'Batch consent ' . $size . $id, null);
        expect(consentmanager_link_consent($consent, $source))->toBeTrue();
        $targets = [];
        for ($index = 0; $index < $size; $index++) {
            $targets[] = $fixtures->resource(1, 0, $editor);
        }

        $GLOBALS['querycount'] = 0;
        $batch = HookConsentmanagerEditCopy_locked_data_extra_batch(
            $source,
            ['resource_consent'],
            $targets
        );
        expect($batch['consentmanager'])->toBe(['consent' => $consent, 'authorised' => true]);
        foreach ($targets as $target) {
            $resource = get_resource_data($target);
            expect(HookConsentmanagerEditCopy_locked_data_extra(
                $resource,
                ['resource_consent'],
                $source,
                true,
                $batch
            ))->toBe($resource);
            expect(HookConsentmanagerEditCopy_locked_data_extra_batch_item(
                $resource,
                ['resource_consent'],
                $batch
            ))->toBe([]);
        }
        $query_counts[$size] = $GLOBALS['querycount'];
        foreach ($targets as $target) {
            expect(array_map('intval', array_column(consentmanager_get_consents($target), 'ref')))->toBe([$consent]);
        }
    }
    expect($query_counts[8])->toBeGreaterThan(0)
        ->and($query_counts[24])->toBeLessThan($query_counts[8] * 4);

    $denied = $fixtures->resource(1, 2);
    $allowed = $fixtures->resource(1, 0, $editor);
    $late_denied = $fixtures->resource(1, 0, $editor);
    $batch = HookConsentmanagerEditCopy_locked_data_extra_batch(
        $source,
        ['resource_consent'],
        [$allowed, $denied, $late_denied]
    );
    ps_query('UPDATE resource SET archive = ? WHERE ref = ?', ['i', 2, 'i', $late_denied]);
    clear_resource_data($late_denied);
    expect(HookConsentmanagerEditCopy_locked_data_extra_batch_item(
        get_resource_data($allowed),
        ['resource_consent'],
        $batch
    ))->toBe([]);
    expect(HookConsentmanagerEditCopy_locked_data_extra_batch_item(
        get_resource_data($denied),
        ['resource_consent'],
        $batch
    ))->toHaveKey('resource_consent');
    expect(HookConsentmanagerEditCopy_locked_data_extra_batch_item(
        get_resource_data($late_denied),
        ['resource_consent'],
        $batch
    ))->toHaveKey('resource_consent');
    expect(HookConsentmanagerEditCopy_locked_data_extra(
        get_resource_data($denied),
        ['resource_consent'],
        $source,
        true
    ))->toBeFalse();
    expect(consentmanager_get_consent($consent)['resources'])->toContain($allowed)
        ->not->toContain($denied, $late_denied);
});
