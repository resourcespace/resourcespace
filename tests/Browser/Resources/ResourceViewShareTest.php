<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

beforeEach(function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $this->fixtures = new IntegrationFixtures(['always_make_previews']);
});

afterEach(function (): void {
    setTestConfiguration('');
    $this->fixtures->cleanUp();
});

it('labels the embed action and generated iframe by file type', function (
    string $extension,
    string $fixture,
    string $kind,
    int $width
): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $this->fixtures->systemSwitch('embeddocument');
    expect($this->fixtures->systemOptions(['embeddocument_resourcetype' => 0]))->toBeTrue();
    $GLOBALS['always_make_previews'][] = 'scr';
    // Keep the resource type the same so the original file decides the label.
    $ref = $this->fixtures->resource(1, 0, file_extension: $extension);
    $path = get_resource_path($ref, true, '', true, $extension);
    expect(copy(testFixture($fixture), $path))->toBeTrue();
    expect(create_previews($ref, extension: $extension, ingested: true, checksum_required: false))->toBeTrue();

    expect(is_file(get_resource_path($ref, true, 'scr', false, 'jpg')))->toBeTrue();
    $label = "Embed $kind";
    $action = '#viewoverlay [data-resource-image-panel-target="embed-document"]';
    $panel = '#resource-image-panel-embed-document';
    $page = $this->loginAsAdmin();
    $page->resize($width, 844);
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor($this->browserUrl("/pages/view.php?ref=$ref"), '#viewoverlay .preview-image-toolbar');
    $button = $page->page()->locator($action);
    expect($button->getAttribute('title'))->toBe($label)
        ->and($button->getAttribute('aria-label'))->toBe($label);
    $page->click($action)
        ->assertVisible("$panel h1")
        ->assertAttribute($panel, 'aria-label', $label)
        ->assertSeeIn("$panel h1", $label)
        ->assertSeeIn('#embed-document-hint', "external share to embed this $kind");
    expect(get_resource_external_access($ref))->toBeEmpty();

    $page->click("$panel input[type=submit]")->assertVisible("$panel textarea")
        ->assertSeeIn('#embed-document-hint', "HTML below to embed this $kind");
    $shares = get_resource_external_access($ref);
    expect($shares)->toHaveCount(1);
    $this->fixtures->onCleanup(static fn() => delete_resource_access_key($ref, $shares[0]['access_key']));
    expect($shares[0]['emails'])->toBe($label);
    $html = $page->script('document.querySelector(".embed-document-form textarea").value');
    expect($html)->toContain('title="' . $label . '"', '/pages/embeddocument/viewer.php');

    $browser->openAndWaitFor($this->browserUrl("/pages/embeddocument/embed.php?ref=$ref"), '.embed-document-form h1');
    $page->assertTitleContains($label)->assertSeeIn('.embed-document-form h1', $label);
})->with([
    'photograph' => ['jpg', 'Images/image_1.jpg', 'image', 390],
    'PDF' => ['pdf', 'Documents/basic.pdf', 'document', 1366],
]);

it('opens a single resource share without a login and refuses a different resource', function (): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    $ref = $this->fixtures->resource(1, 0, file_extension: 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue();
    expect(update_field($ref, $GLOBALS['view_title_field'], 'Shared photograph'))->toBeTrue();
    $other = $this->fixtures->resource(1, 0);
    $key = generate_resource_access_key($ref, $GLOBALS['userref'], RESOURCE_ACCESS_FULL, '', 'URL');
    expect($key)->toBeString()->not->toBeEmpty();
    $this->fixtures->onCleanup(static fn () => delete_resource_access_key($ref, $key));
    setTestConfiguration('unset($anonymous_login); $external_share_view_as_internal = true;');

    $page = visit($this->browserUrl("/?r=$ref&k=$key"));
    $page->assertVisible('#viewoverlay .resource-metadata-section')
        ->assertSeeIn('.single-resource-header h5', 'Shared photograph')
        ->assertVisible('.single-resource-header [data-resource-download]')
        ->assertNotPresent('.single-resource-header-controls > :not(.resource-header-download)')
        ->assertCount('.tab-info-container .tab-info', 1)
        ->assertSeeIn('.tab-info-value', "#$ref")
        ->assertNotPresent('.single-resource-header-card-status')
        ->assertCount('#viewoverlay .tabs-container .tab', 2)
        ->assertVisible('#viewoverlay #info.active')
        ->assertVisible('#viewoverlay #files')
        ->assertNotPresent('.resource-metadata-edit')
        ->keys('#viewoverlay', 'Escape')
        ->assertVisible('#viewoverlay #info.active')
        ->click('[data-resource-download-toggle]')
        ->click('[data-resource-download-files]')
        ->assertVisible('#viewoverlay #files.active')
        ->assertAttributeContains('#viewoverlay #files', 'href', 'k=' . $key)
        ->navigate($this->browserUrl("/pages/view.php?ref=$other&k=$key"))
        ->assertVisible('input[name="username"]')
        ->assertNotPresent('.resource-metadata-section');
});

it('opens the configured metadata download and aligns drawer actions', function (int $width): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    $ref = $this->fixtures->resource(1, 0);
    $mode = $width === 390 ? 'dark' : 'light';
    setTestConfiguration('$metadata_download = true; $email_sharing = true; $user_pref_appearance = "' . $mode . '";');
    $page = $this->loginAsAdmin();
    $page->resize($width, 850)->navigate($this->browserUrl("/pages/view.php?ref=$ref"))
        ->assertVisible('.resource-metadata-edit')
        ->click('.resource-metadata-download')->assertVisible('#modal #metadataDownloadForm')
        ->assertValue('#metadataDownloadForm [name=ref]', (string) $ref);
    $page->script('ModalClose()');
    $page->click('#single-resource-share-button')
        ->assertVisible('#share-links-tab[aria-selected="true"]')
        ->assertVisible('#share-links');
    expect($page->script(<<<'JS'
        (() => {
            const header = document.querySelector('.single-resource-share .single-resource-drawer-header');
            return getComputedStyle(header).boxShadow;
        })()
        JS))->toContain('rgba(0, 0, 0, 0.1) 0px 4px 8px 8px');
    foreach (['email' => 'save', 'links' => 'generateurl'] as $tab => $action) {
        $page->click("#share-$tab-tab")->assertVisible("#share-$tab [name=$action]");
        expect($page->script(<<<JS
            (() => {
                const panel = document.querySelector('#share-$tab');
                const button = panel.querySelector('[name=$action]');
                const style = getComputedStyle(button);
                return [style.padding, style.marginLeft,
                    Math.round(button.getBoundingClientRect().left - panel.getBoundingClientRect().left)];
            })()
            JS))->toBe(['12px 16px', '0px', 0]);
    }
})->with([1366, 390]);

it('manages external links and custom access in the open Share drawer', function (): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    $ref = $this->fixtures->resource(1, 0);
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $image = create_random_image(['text' => 'Share browser test']);
    expect(upload_file($ref, true, false, false, $image['path']))->toBeTrue();
    get_resource_data($ref, false);
    expect(get_resource_all_image_sizes($ref))->not->toBeEmpty();
    $user = $this->fixtures->user(generateRandomTestID(16));
    open_access_to_user($user, $ref, '');
    $this->fixtures->plugin('direct_link');
    setTestConfiguration('$share_password_required = true; $email_sharing = true;');
    $page = $this->loginAsAdmin();
    $form = '#single-resource-share #resource-view-share-form';
    $page->navigate($this->browserUrl('/pages/view.php?ref=' . $ref . '&share=1'))
        ->assertVisible('#share-links-tab[aria-selected="true"]')
        ->assertVisible("$form [name=generateurl]")
        ->assertSeeIn($form, 'Direct link URLs')
        ->assertVisible("$form tr:first-child .copy-url")
        ->click("$form [name=usergroup] + .select2 [role=combobox]")
        ->click("#single-resource-share [role=option][id$='-2']")
        ->click("$form [name=expires] + .select2 [role=combobox]")
        ->click("#single-resource-share [role=option][id$='-" . date('Y-m-d', strtotime('+2 days')) . "']")
        ->fill("$form [name=sharepassword]", 'FixturePassword1!')
        ->click("$form [name=generateurl]")
        ->assertVisible("$form a[data-share-edit] .icon-square-pen")
        ->assertVisible("$form [name=deleteaccess][aria-label] .icon-trash-2");
    expect($page->script("getComputedStyle(document.querySelector('.share-links-table')).borderRadius"))
        ->toBe('4px');
    $keys = get_resource_external_access($ref);
    expect($keys)->toHaveCount(1);
    $password = $keys[0]['password_hash'];
    expect($password)->not->toBeEmpty()
        ->and((int) $keys[0]['usergroup'])->toBe(2)
        ->and(substr($keys[0]['expires'], 0, 10))->toBe(date('Y-m-d', strtotime('+2 days')));
    $page->script('() => { window.copyCount = 0; navigator.clipboard.writeText = async () => { window.copyCount++; }; }');
    expect($page->script('window.copyCount'))->toBe(0);
    $page->click("$form tr:first-child .copy-url")->assertSeeIn("$form tr:first-child .copy-url", 'Copied!');
    expect($page->script('window.copyCount'))->toBe(1);
    $page->keys('#share-links-tab', 'ArrowRight')
        ->assertVisible('#share-email-tab[aria-selected="true"]:focus')
        ->assertVisible('#shareEmailautocomplete')
        ->assertVisible('#resource-view-email-form [name=save]')
        ->keys(':focus', 'ArrowRight')
        ->assertVisible('#share-external-tab[aria-selected="true"]:focus')
        ->assertSeeIn('#share-external', $GLOBALS['lang']['share-no-external-recipients'])
        ->keys(':focus', 'ArrowRight')
        ->assertVisible('#share-custom-tab[aria-selected="true"]:focus')
        ->assertVisible('#share-custom')
        ->keys(':focus', 'ArrowRight')
        ->assertVisible('#share-links-tab[aria-selected="true"]:focus')
        ->assertVisible("$form .URLDisplay[value*='k=']")
        ->click("$form a[data-share-edit]")
        ->assertVisible("$form [name=editexternalurl]")
        ->click("$form [name=access] + .select2 [role=combobox]")
        ->click("#single-resource-share [role=option][id$='-1']")
        ->click("$form [name=editexternalurl]")
        ->assertVisible("$form [name=generateurl]");
    $key = get_resource_external_access($ref)[0];
    expect((int) $key['access'])->toBe(1)->and($key['password_hash'])->toBe($password);
    $page->script('window.confirm = () => true');
    $page->click("$form [name=deleteaccess]")->assertNotPresent("$form [name=deleteaccess]")
        ->click('#share-custom-tab')
        ->assertNotPresent('[data-share-custom-access]');
    expect($page->script("getComputedStyle(document.querySelector('#share-custom .Listview')).borderRadius"))
        ->toBe('4px');
    $page->click("$form [name=remove_user]")->assertNotPresent("$form [name=remove_user]")
        ->assertVisible('#share-custom-tab[aria-selected="true"]')
        ->assertVisible('#viewoverlay #single-resource-share');
    expect(get_resource_external_access($ref))->toBeEmpty()
        ->and(get_resource_custom_access_users_usergroups($ref))->toBeEmpty();
    $page->navigate($this->browserUrl('/pages/resource_share.php?ref=' . $ref))
        ->assertVisible('#resourceshareform [name=generateurl]')
        ->fill('#resourceshareform [name=sharepassword]', 'StandalonePassword1!')
        ->click('#resourceshareform [name=generateurl]')
        ->assertVisible('#resourceshareform [name=deleteaccess]');
    expect(get_resource_external_access($ref))->toHaveCount(1);
});

it('keeps collection shares in their own workflow and rejects invalid resource share requests', function (): void {
    $ref = $this->fixtures->resource(1, 0);
    $collection = $this->fixtures->collection($GLOBALS['userref'], generateRandomTestID(16));
    add_resource_to_collection($ref, $collection);
    $collection_key = generate_collection_access_key($collection, 0, 'URL', 0);
    expect($collection_key)->toBeString()->not->toBeEmpty();
    setTestConfiguration('$social_media_links = ["facebook"]; $CSRF_enabled = true;');
    $page = $this->loginAsAdmin();
    $form = '#single-resource-share #resource-view-share-form';
    $page->navigate($this->browserUrl("/pages/view/share.php?ref=$ref"))
        ->click('#share-links-tab')
        ->assertVisible("$form a[href*='collection_share.php']")
        ->assertPresent("$form a[href*='facebook.com']")
        ->assertNotPresent("$form [name=deleteaccess]");
    $route = encode_js_value("/pages/view/share.php?ref=$ref");
    $key = encode_js_value($collection_key);
    $token = encode_js_value($GLOBALS['CSRF_token_identifier']);
    $statuses = $page->script(<<<JS
        (async () => {
            const form = document.querySelector('#resource-view-share-form');
            const headers = {'X-Modal-Request':'1'};
            const statuses = [];
            for (const [action, value, csrf] of [
                ['deleteaccess', $key, true], ['generateurl', '1', false], ['generateurl', '1', 'invalid']
            ]) {
                const data = new URLSearchParams(new FormData(form));
                data.set(action, value);
                if (csrf === false) data.delete($token);
                if (csrf === 'invalid') data.set($token, 'invalid');
                statuses.push((await fetch($route, {method: 'POST', headers, body: data})).status);
            }
            statuses.push((await fetch($route + '&generateurl=1', {headers})).status);
            return statuses;
        })()
        JS);
    expect($statuses)->toBe([403, 400, 400, 405])
        ->and(array_column(get_resource_external_access($ref), 'access_key'))->toBe([$collection_key]);
});

it('limits internal-only viewers to their permitted share actions', function (bool $view_custom): void {
    $ref = $this->fixtures->resource(1, 0);
    $group = $this->fixtures->group(generateRandomTestID(16), $view_custom ? 's,g,f*,noex,v' : 's,g,f*,noex');
    $name = 'viewer' . generateRandomTestID(12);
    $user = $this->fixtures->user($name, $group);
    $password = 'ShareFixture123!';
    ps_query('UPDATE user SET password = ?, approved = 1, last_active = NOW() WHERE ref = ?', [
        's', rs_password_hash('RS' . $name . $password), 'i', $user,
    ]);
    $page = $this->loginAs($name, $password);
    $form = '#single-resource-share #resource-view-share-form';
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref&share=1"))
        ->assertNotPresent('#share-external-tab')
        ->assertNotPresent('#share-external');
    if ($view_custom) {
        $page->click('#share-custom-tab')->assertVisible('#share-custom')
            ->assertNotPresent('[data-share-custom-access]');
    } else {
        $page->assertNotPresent('#share-custom-tab')->assertNotPresent('#share-custom');
    }
    $page->click('#share-links-tab')
        ->assertVisible("$form .URLDisplay")
        ->assertNotPresent("$form [name=generateurl]")
        ->assertNotPresent("$form [name=remove_user]");
    expect($page->script(<<<'JS'
        (async () => {
            const form = document.querySelector('#resource-view-share-form');
            const data = new URLSearchParams(new FormData(form));
            data.set('generateurl', '1');
            data.set('access', '0');
            return (await fetch(form.action, {method: 'POST', headers: {'X-Modal-Request': '1'}, body: data})).status;
        })()
        JS))->toBe(403);
    $page->click('#share-email-tab')
        ->fill('#shareEmailusers', 'denied@example.invalid')
        ->click('#resource-view-email-form [name=save]')
        ->assertSeeIn('#resource-view-email-form .FormError', $GLOBALS['lang']['email_error_user_list_not_valid']);
    expect(get_resource_external_access($ref))->toBeEmpty();
})->with(['can inspect custom grants' => [true], 'cannot inspect custom grants' => [false]]);

it('selects recipients by name and email and lists only current identifiable external recipients', function (): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    $ref = $this->fixtures->resource(1, 0);
    $name = 'reader' . generateRandomTestID(10);
    $user = $this->fixtures->user($name);
    $email = $name . '@example.invalid';
    $fullname = 'Drawer "QA" ' . $name;
    ps_query('UPDATE user SET fullname = ?, email = ?, approved = 1 WHERE ref = ?', ['s', $fullname, 's', $email, 'i', $user]);
    $owner = $GLOBALS['userref'];
    generate_resource_access_key($ref, $owner, 0, '', 'current@example.invalid');
    generate_resource_access_key($ref, $owner, 1, '', 'current@example.invalid');
    generate_resource_access_key($ref, $owner, 1, date('Y-m-d', strtotime('-1 day')), 'expired@example.invalid');
    generate_resource_access_key($ref, $owner, 0, '', 'URL');
    setTestConfiguration('$email_sharing = true; $share_password_required = false;');
    $page = $this->loginAsAdmin();
    $page->resize(1366, 768)->navigate($this->browserUrl("/pages/view.php?ref=$ref&share=1"))
        ->assertVisible('.single-resource-share-backdrop')
        ->assertVisible('#share-links-tab[aria-selected="true"]')
        ->assertNotPresent('#share-links .share-recipient')
        ->click('#share-email-tab')->assertVisible('#share-email');
    expect($page->script(<<<'JS'
        (() => {
            const size = selector => Math.round(document.querySelector(selector).getBoundingClientRect().height);
            return [size('#single-resource-share .segmented-control'), size('#share-email-message'), size('#shareEmailadduserbutton')];
        })()
        JS))->toBe([54, 62, 48]);
    foreach ([$fullname, $email] as $term) {
        $page->fill('#shareEmailautocomplete', $term)
            ->assertSeeIn('#resource-view-email-form .ui-autocomplete', $fullname)
            ->click('#resource-view-email-form .ui-menu-item')
            ->assertValue('#shareEmailusers', $name);
        $page->fill('#shareEmailusers', '');
    }
    $page->fill('#shareEmailautocomplete', 'outside@example.invalid')
        ->click('#shareEmailadduserbutton')->assertValue('#shareEmailusers', 'outside@example.invalid')
        ->click('#share-external-tab')
        ->assertSeeIn('#share-external', 'current@example.invalid')
        ->assertDontSeeIn('#share-external', 'expired@example.invalid')->assertDontSeeIn('#share-external', 'URL')
        ->assertCount('#share-external .share-recipient', 1)
        ->assertCount('#share-external .share-recipient dl', 2)
        ->resize(390, 844)->click('#share-email-tab')->assertValue('#shareEmailusers', 'outside@example.invalid')
        ->click('#resource-view-email-form [name=save]')
        ->assertSeeIn('#resource-view-email-form .FormError', $GLOBALS['lang']['share-email-failed'])
        ->assertVisible('#share-email-tab[aria-selected="true"]')
        ->assertValue('#shareEmailusers', 'outside@example.invalid');
    // The test transport rejects mail and the pending key must be revoked.
    expect(array_column(get_resource_external_access($ref), 'emails'))->not->toContain('outside@example.invalid');
});

it('opens Links when email sharing is disabled and enforces the setting on both email entry points', function (): void {
    $ref = $this->fixtures->resource(1, 0);
    setTestConfiguration('$email_sharing = false;');
    $page = $this->loginAsAdmin();
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref&share=1"))
        ->assertVisible('#share-links-tab[aria-selected="true"]')
        ->assertNotPresent('#share-email-tab')
        ->assertNotPresent('#resource-view-email-form');
    $statuses = $page->script(<<<JS
        (async () => {
            const form = document.querySelector('#resource-view-share-form');
            const data = new URLSearchParams(new FormData(form));
            data.set('save', '1');
            const standalone = await fetch('/pages/resource_email.php?ref=$ref');
            const drawer = await fetch(form.action, {
                method: 'POST', headers: {'X-Modal-Request':'1'}, body: data
            });
            return [standalone.status, drawer.status];
        })()
        JS);
    expect($statuses)->toBe([403, 403])->and(get_resource_external_access($ref))->toBeEmpty();
});

it('renders the open access checkbox at the design size and toggles by label or keyboard', function (int $width): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    $ref = $this->fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    $checkbox = '#share-email-grant_internal_access';
    $page->resize($width, 800)->navigate($this->browserUrl("/pages/view.php?ref=$ref&share=1"))
        ->click('#share-email-tab')
        ->assertSeeIn('.share-grant-access strong', $GLOBALS['lang']['share-open-access'])
        ->assertVisible($checkbox);
    expect($page->script(<<<'JS'
        (() => {
            const input = document.querySelector('#share-email-grant_internal_access');
            const box = input.getBoundingClientRect();
            const label = input.labels[0];
            const style = getComputedStyle(input);
            return [box.width, box.height, label.getBoundingClientRect().left - box.right,
                style.borderRadius, style.borderTopWidth, getComputedStyle(label).paddingTop,
                getComputedStyle(label).fontWeight, getComputedStyle(label).lineHeight, input.checked];
        })()
        JS))->toBe([36, 36, 12, '4px', '1px', '8px', '400', '20px', false]);
    $page->click('label[for="share-email-grant_internal_access"]')->assertVisible($checkbox . ':checked');
    expect($page->script(<<<'JS'
        (() => {
            const input = document.querySelector('#share-email-grant_internal_access');
            const tick = getComputedStyle(input, '::before');
            return [tick.content.codePointAt(1), tick.fontSize, new FormData(input.form).get(input.name)];
        })()
        JS))->toBe([0xe06c, '24px', 'on']);
    $page->keys($checkbox, 'Space')->assertVisible($checkbox . ':focus-visible:not(:checked)');
})->with([1366, 390]);

it('centres the password visibility icon on the share input in both states', function (int $width): void {
    $ref = $this->fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    $page->resize($width, 800)->navigate($this->browserUrl("/pages/view.php?ref=$ref&share=1"));
    foreach (['share-email', 'share-links'] as $section) {
        $input = "#$section input[name=sharepassword]";
        $icon = "$input + .infield-icon";
        $selector = encode_js_value($icon);
        $page->click("#$section-tab")->fill($input, 'Preview123!');
        foreach (['password', 'text'] as $type) {
            $page->assertVisible("{$input}[type=$type]");
            expect($page->script(<<<JS
                (() => {
                    const icon = document.querySelector($selector);
                    const field = icon.previousElementSibling.getBoundingClientRect();
                    const eye = icon.getBoundingClientRect();
                    return Math.abs((eye.top + eye.bottom - field.top - field.bottom) / 2);
                })()
                JS))->toBeLessThanOrEqual(0.5);
            $page->click($icon);
        }
        $page->assertValue("{$input}[type=password]", 'Preview123!');
    }
})->with([1366, 390]);

it('opens the permitted destinations from empty share sections', function (): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    $ref = $this->fixtures->resource(1, 0);
    setTestConfiguration('$user_pref_appearance = "device";');
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php'))->inDarkMode());
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref&tab=files&share=1"))
        ->assertVisible('#share-links [name=generateurl]')
        ->keys('#share-links-tab', 'ArrowRight')
        ->keys('#share-email-tab', 'ArrowRight')
        ->assertVisible('#share-external-tab:focus-visible')
        ->assertScript(<<<'JS'
            () => {
                const tab = getComputedStyle(document.getElementById('share-external-tab'));
                return tab.outlineStyle === 'solid' && tab.outlineColor === tab.color;
            }
            JS)
        ->assertSeeIn('#share-external', $GLOBALS['lang']['share-no-external-recipients'])
        ->assertNotPresent('#share-external .share-recipient')
        ->click('#share-custom-tab')
        ->assertVisible('#share-custom [data-share-custom-access] .icon-share-2[aria-hidden="true"]');
    $page->page()->getByRole('link', ['name' => $GLOBALS['lang']['share-add-custom-permissions'], 'exact' => true])
        ->locator('.icon-share-2')->click();
    $page->assertVisible('#resource-edit-access:focus')
        ->assertVisible('#info.active')
        ->assertVisible('#single-resource-share-button[aria-expanded="false"]')
        ->select('#resource-edit-access', (string) RESOURCE_ACCESS_CUSTOM_GROUP)
        ->assertVisible('[data-resource-custom-access]:enabled')
        ->assertPresent('[data-resource-custom-access] select:enabled')
        ->click('#single-resource-share-button')
        ->click('#share-custom-tab')
        ->click('[data-share-custom-access]')
        ->assertVisible('#resource-edit-access:focus')
        ->assertValue('#resource-edit-access', (string) RESOURCE_ACCESS_CUSTOM_GROUP);
});

it('styles and labels the select controls and their option menus in both share forms', function (int $width): void {
    $ref = $this->fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    $page->resize($width, 800)->navigate($this->browserUrl("/pages/view.php?ref=$ref&share=1"))
        ->assertVisible('#share-email-tab');
    foreach (['share-email', 'share-links'] as $section) {
        $page->click("#$section-tab");
        foreach (['access', 'expires', 'usergroup'] as $name) {
            $select = "#$section select[name=$name]";
            $control = "$select + .select2 [role=combobox]";
            $selector = encode_js_value($control);
            expect($page->script("getComputedStyle(document.querySelector($selector)).borderRadius"))->toBe('4px');
            $page->click($control)->assertVisible('#single-resource-share .select2-dropdown [role=listbox]');
            expect($page->script(<<<JS
                (() => {
                    const button = document.querySelector($selector);
                    const field = button.closest('.select2').previousElementSibling;
                    const popup = document.querySelector('#single-resource-share .select2-dropdown');
                    const rect = popup.getBoundingClientRect();
                    const style = getComputedStyle(button);
                    return [button.getBoundingClientRect().height, style.borderTopWidth,
                        getComputedStyle(button.querySelector('.select2-selection__arrow')).width,
                        document.getElementById(button.getAttribute('aria-labelledby')) === field.labels[0],
                        rect.left >= 0 && rect.right <= innerWidth + 1, getComputedStyle(popup).fontSize];
                })()
                JS))->toBe([48, '1px', '24px', true, true, '16px']);
            $page->keys(':focus', 'Escape')
                ->assertNotPresent('#single-resource-share .select2-dropdown')
                ->assertVisible("#$section");
            if ($name === 'access') {
                $page->keys($control, 'Enter')->keys(':focus', 'ArrowDown')->keys(':focus', 'Enter')
                    ->assertValue($select, (string) RESOURCE_ACCESS_RESTRICTED);
            }
        }
    }
})->with([1366, 390]);

it('keeps the custom grants visible without offering unavailable edit actions', function (): void {
    $ref = $this->fixtures->resource(1, 0);
    setTestConfiguration('$custom_access = false;');
    $page = $this->loginAsAdmin();
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref&share=1"))
        ->click('#share-custom-tab')
        ->assertVisible('#share-custom')
        ->assertNotPresent('[data-share-custom-access]');
    setTestConfiguration('$allow_share = false;');
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref&share=1"))
        ->assertVisible('#single-resource-content')
        ->assertNotPresent('#single-resource-share-button')
        ->assertNotPresent('#share-links');
    expect($page->script("fetch('/pages/view/share.php?ref=$ref', {headers: {'X-Modal-Request':'1'}}).then(r => r.status)"))
        ->toBe(403);
});

it('dismisses Share and Comments on a backdrop or header click and keeps clicks inside the drawer', function (): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    $ref = $this->fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    $page->resize(1600, 900)->navigate($this->browserUrl("/pages/view.php?ref=$ref&share=1"))
        ->click('#share-email-tab')->assertVisible('#share-email')
        ->assertVisible('#single-resource-share-button[aria-expanded="true"]');
    $page->page()->locator('.single-resource-share-backdrop')->click(['position' => ['x' => 16, 'y' => 16]]);
    $page->assertVisible('#single-resource-share-button[aria-expanded="false"]')
        ->assertVisible('#single-resource-share-button:focus')
        ->assertMissing('.resource-view-tooltip[role="tooltip"]')
        ->click('#single-resource-comments-button')
        ->click('#single-resource-comments-title')
        ->assertVisible('#single-resource-comments-button[aria-expanded="true"]');
    $page->page()->locator('.single-resource-comments-backdrop')->click(['position' => ['x' => 16, 'y' => 16]]);
    $page->assertVisible('#single-resource-comments-button[aria-expanded="false"]')
        ->assertVisible('#single-resource-comments-button:focus')->assertNotPresent('.resource-view-tooltip')
        ->click('#single-resource-share-button')
        ->assertVisible('#share-links-tab[aria-selected="true"]')
        ->assertVisible('#share-links')
        ->click('#single-resource-comments-button')
        ->assertVisible('#single-resource-share-button[aria-expanded="false"]')
        ->assertVisible('#single-resource-comments-button[aria-expanded="true"]')
        ->click('.single-resource-header-text')
        ->assertVisible('#single-resource-comments-button[aria-expanded="false"]')
        ->click('#single-resource-share-button')
        ->click('.single-resource-header-text')
        ->assertVisible('#single-resource-share-button[aria-expanded="false"]')
        ->assertVisible('#single-resource-share-button:focus')
        ->assertMissing('.resource-view-tooltip[role="tooltip"]');

    foreach (['share', 'comments'] as $drawer) {
        $trigger = "#single-resource-$drawer-button";
        $page->hover($trigger)->assertVisible('.resource-view-tooltip')
            ->click($trigger)->assertNotPresent('.resource-view-tooltip')
            ->click(".resource-$drawer-close")->assertVisible("$trigger:focus")
            ->assertNotPresent('.resource-view-tooltip')->assertNotPresent($trigger . '[aria-describedby]')
            ->keys($trigger, 'Tab')->keys(':focus', 'Shift+Tab')
            ->assertVisible("$trigger:focus-visible")->assertVisible('.resource-view-tooltip')
            ->keys($trigger, 'Enter')->assertVisible(".resource-$drawer-close:focus")
            ->keys(".resource-$drawer-close", 'Escape')->assertVisible("$trigger:focus-visible")
            ->assertNotPresent('.resource-view-tooltip')->assertNotPresent($trigger . '[aria-describedby]');
    }
});

it('resizes the open Share and Comments drawers with the resource view', function (): void {
    $ref = $this->fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    $page->navigate($this->browserUrl("/pages/view.php?ref=$ref"));
    foreach (['share', 'comments'] as $name) {
        $page->click("#single-resource-$name-button")->assertVisible("#single-resource-$name");
        foreach ([1920 => 960, 1366 => 683, 901 => 450.5, 900 => 900, 768 => 768, 390 => 390] as $width => $expected) {
            $page->resize($width, 800);
            expect($page->script("document.querySelector('#single-resource-$name').getBoundingClientRect().width"))
                ->toBe($expected);
        }
        $page->click(".resource-$name-close");
    }
});
