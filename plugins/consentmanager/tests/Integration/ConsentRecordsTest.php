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
    $fixtures = new IntegrationFixtures(['lang', 'userpermissions', 'consent_expiry_notification_days', 'consent_attach_upload', 'upload_review_mode', 'multiple', 'hook_return_value']);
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
    $link = (new DOMXPath($document))->query('//*[@id="file"]//a')->item(0);
    expect($link)->toBeInstanceOf(DOMElement::class)
        ->and(trim($link->textContent))->toBe('Consent evidence.pdf');
    $download = $server->request($base . $link->getAttribute('href'), headers: $headers);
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
    $headers = $server->signInFixtureUser($user);
    $view = $server->request('/pages/view.php?ref=' . $first, headers: $headers);
    $document = new DOMDocument();
    $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $link = (new DOMXPath($document))->evaluate('string(//a[contains(@href,"/consentmanager/pages/edit.php?ref=new")]/@href)');
    expect($link)->not->toBeEmpty();
    $parsed = parse_url($link);
    $form = $server->request($parsed['path'] . '?' . $parsed['query'], headers: $headers);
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
