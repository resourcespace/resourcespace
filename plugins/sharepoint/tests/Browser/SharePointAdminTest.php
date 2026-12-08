<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$case = new class () {
    public IntegrationFixtures $fixtures;
};

beforeEach(function () use ($case): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $case->fixtures = new IntegrationFixtures();
    $case->fixtures->plugin('sharepoint');
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
    $previous = getTestConfiguration();
    $case->fixtures->onCleanup(static fn() => setTestConfiguration($previous, false));
    setTestConfiguration('$CSRF_enabled = true; $user_pref_appearance = "device";');
});

afterEach(function () use ($case): void {
    if (isset($case->fixtures)) {
        $case->fixtures->cleanUp();
    }
});

it('manages rules from plugin setup', function (string $direction, int $width) use ($case): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $name = 'SharePoint ' . generateRandomTestID(10);
    $drive = 'drive-' . generateRandomTestID(10);
    $collection = 0;
    $filter = 0;
    if ($direction === 'publish') {
        $collection = $case->fixtures->collection((int) $GLOBALS['userref'], $name);
        $filter = save_filter(0, $name . ' filter', (string) RS_FILTER_ALL);
        $case->fixtures->onCleanup(static fn () => delete_filter($filter));
    }
    $case->fixtures->onCleanup(static function () use ($drive): void {
        $params = ['s', $drive];
        ps_query(
            'DELETE FROM sharepoint_activity WHERE rule_id IN (SELECT ref FROM sharepoint_rule WHERE drive_id = ?)',
            $params
        );
        ps_query('DELETE FROM sharepoint_rule WHERE drive_id = ?', $params);
    });
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($width < 600 ? $login->inDarkMode() : $login);
    $page->page()->setViewportSize($width, 800);
    $browser = new BrowserPage($page);
    $selector = '.admin-page-link-grid a[href*="section=' . $direction . '"]';
    $browser->openAndWaitFor($this->browserUrl('/plugins/sharepoint/pages/setup.php'), $selector)
        ->assertVisible('#sharepoint_client_secret[type=password]');
    $page->assertScript("document.querySelectorAll('.admin-page-link-grid .admin-page-link-icon i').length === 4");
    $page->assertScript("[...document.querySelectorAll('.admin-page-link-grid a')]"
        . ".every(card => card.getBoundingClientRect().right <= innerWidth + 1)");
    $page->assertScript("document.querySelector('.plugin-setup-section').getBoundingClientRect().top"
        . " - document.querySelector('.admin-page-link-grid').getBoundingClientRect().bottom >= 16");
    $browser->click('.admin-page-link-grid a[href*="section=connection"]')->assertVisible('#site');
    $page->assertScript("document.querySelector('#site').getBoundingClientRect().right <= innerWidth + 1");
    if ($width >= 600) {
        $page->assertScript("document.querySelector('#site').getBoundingClientRect().width >= 600");
    }
    $browser->openAndWaitFor($this->browserUrl('/plugins/sharepoint/pages/setup.php'), $selector);
    $browser
        ->click($selector)
        ->click('a[href*="edit=1"]')
        ->assertVisible('input[name=name]')
        ->assertVisible('p > a[href*="section=connection"] > .icon-globe');
    expect($page->script("matchMedia('(prefers-color-scheme: dark)').matches"))->toBe($width < 600);
    $page->assertScript("document.querySelector('[name=site_id]').getBoundingClientRect().right <= innerWidth + 1");
    $page->page()->locator('[name=name]')->press('Tab');
    $page->assertScript("document.activeElement === document.querySelector('[name=enabled]')");
    $page->fill('[name=name]', $name)
        ->fill('[name=site_id]', 'test-site')
        ->fill('[name=drive_id]', $drive)
        ->assertNotChecked('[name=enabled]');
    if ($direction === 'publish') {
        $page->select('[name=collection]', (string) $collection)->assertVisible('[name=rendition]');
        $page->select('#source', 'filter')->assertVisible('#filter')
            ->assertVisible('[data-sharepoint-source=filter] a[href*="admin_filter_manage.php"]');
        $page->select('#source', 'all')
            ->assertScript("document.querySelector('[data-sharepoint-source=filter]').hidden");
        $page->select('#source', 'collection')->assertValue('#collection', (string) $collection);
    } else {
        $page->assertVisible('[name=resource_type]')->check('[name=include_subfolders]')
            ->fill('[name=columns]', 'invalid JSON')
            ->click('button[value=save]')
            ->assertSee('Enter a JSON object')
            ->assertValue('[name=name]', $name)
            ->fill('[name=columns]', '{}');
    }
    $page->click('button[value=save]')->assertSee($name)->assertVisible('button[value=enable]');
    $ref = (int) ps_value('SELECT ref AS value FROM sharepoint_rule WHERE drive_id = ?', ['s', $drive], 0);
    expect($ref)->toBeGreaterThan(0);
    $case->fixtures->onCleanup(
        static fn() => ps_query('DELETE FROM sharepoint_activity WHERE rule_id = ?', ['i', $ref])
    );
    $row = "tr:has(form input[name=ref][value='{$ref}'])";
    $page->assertScript("document.documentElement.scrollWidth <= innerWidth + 1");
    $page->click($row . ' a')->assertValue('[name=name]', $name)
        ->fill('[name=name]', $name . ' revised');
    if ($direction === 'publish') {
        $page->select('#source', 'filter')->select('#filter', (string) $filter);
    }
    $page->click('button[value=save]')->assertSeeIn($row, $name . ' revised');
    if ($direction === 'publish') {
        $stored = json_decode((string) ps_value(
            'SELECT config AS value FROM sharepoint_rule WHERE ref = ?',
            ['i', $ref],
            ''
        ), true);
        expect($stored['source'])->toBe('filter')->and((int) $stored['filter'])->toBe($filter);
    }
    $page->click($row . ' button[value=enable]')->assertVisible($row . ' button[value=disable]')
        ->click($row . ' button[value=disable]')->assertVisible($row . ' button[value=enable]');

    $endpoint = $this->browserUrl('/plugins/sharepoint/pages/manage.php?section=' . $direction);
    $encoded = encode_js_value($endpoint);
    $get = encode_js_value($endpoint . '&action=delete&ref=' . $ref);
    expect($page->script("fetch({$get}).then(response => response.status)"))->toBe(200);
    foreach (['', '&CSRFToken=invalid'] as $token) {
        $body = encode_js_value('action=delete&ref=' . $ref . $token);
        $post = "fetch({$encoded}, {method:'POST', body:new URLSearchParams({$body})})";
        expect($page->script($post . '.then(response => response.status)'))->toBe(400);
    }
    expect((int) ps_value('SELECT COUNT(*) AS value FROM sharepoint_rule WHERE ref = ?', ['i', $ref], 0))->toBe(1);
    $page->script('window.confirm = () => false');
    $page->click($row . ' button[value=delete]')->assertSeeIn($row, $name . ' revised');
    $page->script('window.confirm = () => true');
    $page->click($row . ' button[value=delete]')->assertNotPresent($row);
    expect((int) ps_value('SELECT COUNT(*) AS value FROM sharepoint_rule WHERE ref = ?', ['i', $ref], 0))->toBe(0);
})->with(['desktop import' => ['import', 1280], 'phone publication' => ['publish', 390]]);

it('saves, preserves, replaces and clears the client secret without rendering it', function () use ($case): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $previous = get_sysvar('sharepoint_client_credential');
    $case->fixtures->onCleanup(static fn() => set_sysvar('sharepoint_client_credential', $previous ?: null));
    set_sysvar('sharepoint_client_credential', null);
    $suffix = generateRandomTestID(12);
    $username = 'spsync' . $suffix;
    $group = $case->fixtures->group('SharePoint sync ' . $suffix, 's,g,f*');
    $user = $case->fixtures->user($username, $group);
    expect(save_user($user, ['fullname' => 'SharePoint sync account', 'approved' => 1]))->toBeTrue();
    $admin_group = $case->fixtures->group('SharePoint admin ' . $suffix, 'a,v,s,g');
    $admin = $case->fixtures->user('spadmin' . $suffix, $admin_group);
    expect(save_user($admin, ['fullname' => 'SharePoint administrator', 'approved' => 1]))->toBeTrue();
    $url = $this->browserUrl('/plugins/sharepoint/pages/setup.php');
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $page = (new BrowserPage($page))->openAndWaitFor($url, 'input[name=sharepoint_client_secret]');
    $selector = '#sharepoint_client_secret';
    $secret = 'test-secret-' . $suffix;
    $encoded_username = encode_js_value($username);
    $page->select('#sharepoint_service_user', (string) $admin)
        ->assertVisible('#sharepoint-admin-advisory')
        ->click('#save')
        ->assertValue('#sharepoint_service_user', (string) $admin)
        ->assertVisible('#sharepoint-admin-advisory');
    $page->assertSee('No client secret is saved.')
        ->select('#sharepoint_service_user', (string) $user)
        ->assertScript("document.querySelector('#sharepoint-admin-advisory').hidden")
        ->assertScript("document.querySelector('#sharepoint_service_user').selectedOptions[0].text.trim()"
            . " === {$encoded_username}")
        ->fill($selector, $secret)
        ->click('#save')
        ->assertSee('A client secret is saved.')
        ->assertValue($selector, '')
        ->assertValue('#sharepoint_service_user', (string) $user);
    $encoded = encode_js_value($secret);
    $page->assertScript("!document.documentElement.outerHTML.includes({$encoded})");
    $stored = static fn() => ps_value(
        'SELECT value FROM sysvars WHERE name = ?',
        ['s', 'sharepoint_client_credential'],
        ''
    );
    expect(rsDecrypt($stored(), 'sharepoint_client_credential'))->toBe($secret);

    $page->click('#save')->assertSee('A client secret is saved.')->assertValue($selector, '');
    expect(rsDecrypt($stored(), 'sharepoint_client_credential'))->toBe($secret);
    $page->fill($selector, $secret . '-replacement')->click('#save')
        ->assertSee('A client secret is saved.')->assertValue($selector, '')
        ->assertScript("!document.documentElement.outerHTML.includes({$encoded})");
    expect(rsDecrypt($stored(), 'sharepoint_client_credential'))->toBe($secret . '-replacement');
    $page->check('#sharepoint_clear_saved_secret')->click('#save')
        ->assertSee('No client secret is saved.')->assertValue($selector, '');
    expect($stored())->toBe('');
});

it('denies ordinary users direct access to both administration pages', function () use ($case): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $suffix = generateRandomTestID(12);
    $name = 'spreader' . $suffix;
    $group = $case->fixtures->group('SharePoint reader ' . $suffix, 's,g,f*');
    $user = $case->fixtures->user($name, $group);
    $password = 'Reader!' . $suffix;
    expect(save_user($user, ['fullname' => 'SharePoint reader', 'password' => $password, 'approved' => 1]))->toBeTrue();
    $page = $this->loginAs($name, $password, visit($this->browserUrl('/login.php')));
    foreach (['setup.php', 'manage.php?section=import&edit=1'] as $path) {
        $url = encode_js_value($this->browserUrl('/plugins/sharepoint/pages/' . $path));
        expect($page->script("fetch({$url}).then(response => response.status)"))->toBe(403);
    }
});
