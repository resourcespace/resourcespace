<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $this->fixtures = new IntegrationFixtures();
});

afterEach(function (): void {
    setTestConfiguration('');
    $this->fixtures->cleanUp();
});

it('pages licences without exposing hidden rows when changing columns', function (): void {
    /** @var ResourceSpaceBrowserTestCase&object{fixtures: IntegrationFixtures} $this */
    $this->fixtures->plugin('licensemanager');
    CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/licensemanager/dbstruct');
    require_once RESOURCESPACE_BASE_PATH . '/plugins/licensemanager/include/license_functions.php';
    $ref = $this->fixtures->resource(1, 0);
    $this->fixtures->onCleanup(static function () use ($ref): void {
        foreach (licensemanager_get_licenses($ref) as $record) {
            licensemanager_delete_license((int) $record['ref']);
        }
    });
    $records = array_map(static fn ($n) => ['holder' => "Holder $n"], range(1, 16));
    expect(licensemanager_record_imported_licenses($ref, $records))->toBeTrue();
    setTestConfiguration('$user_pref_appearance = "dark";');
    $page = $this->loginAsAdmin();
    $page->resize(390, 844)->navigate($this->browserUrl("/pages/view.php?ref=$ref&tab=rights&rights_panel=licenses"))
        ->assertVisible('[data-rights-size="15"][aria-pressed=true]')
        ->assertPresent('.rights-table tr:nth-child(17)[hidden]')
        ->click('[data-rights-pager] [data-step="1"]')
        ->assertVisible('.rights-table tr:nth-child(17)')
        ->assertPresent('.rights-table tr:nth-child(2)[hidden]')
        ->click('[data-rights-display-all]')
        ->assertPresent('.rights-table tr:nth-child(2)[hidden]')
        ->click('[data-rights-size="30"]')
        ->assertVisible('.rights-table tr:nth-child(2)')
        ->assertNotPresent('.rights-table tr[hidden]');
    expect($page->script(<<<'JS'
        (() => {
            const list = document.querySelector('[data-segmented-panel]:not([hidden]) .resource-rights-list');
            return list.scrollWidth <= list.clientWidth
                && getComputedStyle(list.querySelector('.Listview')).borderRadius === '4px'
                && getComputedStyle(list).backgroundColor === 'rgba(0, 0, 0, 0)';
        })()
        JS))->toBeTrue();
});

it('creates, edits and unlinks a record from the right pane', function (string $plugin, string $table, string $field): void {
    $this->fixtures->plugin($plugin);
    CheckDBStruct(RESOURCESPACE_BASE_PATH . "/plugins/$plugin/dbstruct");
    $ref = $this->fixtures->resource(1, 0);
    $name = 'Rights ' . generateRandomTestID(12);
    $page = $this->loginAsAdmin();
    $page->navigate($this->browserUrl("/plugins/$plugin/pages/edit.php?ref=new"))
        ->assertVisible(".main-content.resource-plugin-form #$field")
        ->assertVisible('.main-content.resource-plugin-form input[type=date][name=expires]');
    $page->resize(1366, 768)->navigate($this->browserUrl("/pages/view.php?ref=$ref&tab=rights&rights_panel={$table}s"));
    $panel = "#resource-rights-$ref-{$table}s";
    $form = '.single-resource-content .resource-plugin-form';
    $page->assertVisible("$panel a[data-resource-rights-create]");
    $direct = $page->script("document.querySelector('$panel a[data-resource-rights-create]').href");
    // Older content loaders request the anchor href with just the modal header.
    $response = $page->script(<<<'JS'
        (async () => {
            const link = document.querySelector('[data-segmented-panel]:not([hidden]) a[data-resource-rights-create]');
            const response = await fetch(link.href, {headers: {'X-Modal-Request': '1'}});
            const fragment = new DOMParser().parseFromString(await response.text(), 'text/html');
            return [response.status, fragment.querySelectorAll('.single-resource').length,
                fragment.querySelectorAll('.resource-rights-editor form[data-resource-content-form]').length];
        })()
        JS);
    expect($response)->toBe([200, 0, 1]);
    $page->navigate($direct)->assertSeeIn("$form h1:focus", "Create new $table")
        ->assertVisible('#viewoverlay .single-resource-preview')
        ->click("$form a[data-resource-content-link]")->assertVisible("$panel a[data-resource-rights-create]");
    $page->script("window.originalPreview = document.querySelector('#viewoverlay .single-resource-preview')");
    $page->click("$panel a[data-resource-rights-create]")->assertVisible("$form #$field")
        ->assertVisible('#viewoverlay .single-resource-preview');
    $page->page()->locator('.single-resource-content:not([aria-busy])')->waitFor(['state' => 'visible']);
    expect($page->script("document.querySelectorAll('#viewoverlay .single-resource').length"))->toBe(1);
    expect($page->script("document.querySelector('#viewoverlay .single-resource-preview') === window.originalPreview"))->toBeTrue();
    expect($page->script("document.querySelector('$form').getBoundingClientRect().left >= document.querySelector('.single-resource-preview').getBoundingClientRect().right - 1"))->toBeTrue();
    expect($page->script("document.querySelector('$form #$field').getBoundingClientRect().height"))->toEqual(48);
    expect($page->script("document.querySelector('$form [name=save]').getBoundingClientRect().height"))->toEqual(48);
    expect($page->script("document.querySelector('$form #expires-d').matches(':disabled')"))->toBeTrue();
    if ($table === 'consent') {
        expect($page->script("document.querySelector('$form .field-input input').id"))->toBe('name');
    }
    $page->click("$form [name=no_expiry_date]")->fill("$form #expires-d", '31')
        ->fill("$form #expires-m", '2')->fill("$form #expires-y", '2030');
    expect($page->script("document.querySelector('$form form').checkValidity()"))->toBeFalse();
    $page->fill("$form #expires-d", '28');
    expect($page->script("document.querySelector('$form #expires').value"))->toBe('2030-02-28');
    $page->resize(390, 844);
    expect($page->script("document.querySelector('$form').scrollWidth <= document.querySelector('$form').clientWidth"))->toBeTrue();
    $page->resize(1366, 768);
    $page->fill("$form #$field", $name);
    $page->script(<<<'JS'
        (() => {
            const files = new DataTransfer();
            files.items.add(new File([], 'empty.txt', {type: 'text/plain'}));
            document.querySelector('.resource-plugin-form input[type=file]').files = files.files;
        })()
        JS);
    $page->click("$form [name=upload_file]")->assertVisible("$form [role=alert]");
    $page->script(<<<'JS'
        (() => {
            const files = new DataTransfer();
            files.items.add(new File(['Rights attachment'], 'rights-fixture.txt', {type: 'text/plain'}));
            document.querySelector('.resource-plugin-form input[type=file]').files = files.files;
        })()
        JS);
    $page->click("$form [name=upload_file]")->assertSeeIn($panel, $name);
    $record = (int) ps_value("SELECT ref AS value FROM $table WHERE $field = ?", ['s', $name], 0);
    expect(ps_value("SELECT expires AS value FROM $table WHERE ref = ?", ['i', $record], ''))->toBe('2030-02-28');
    expect($record)->toBeGreaterThan(0);
    expect((int) ps_value("SELECT COUNT(*) AS value FROM $table WHERE $field = ?", ['s', $name], 0))->toBe(1);
    $this->fixtures->onCleanup(static fn() => ps_query("DELETE FROM $table WHERE ref = ?", ['i', $record]));
    $edit = "$panel .ListTools a[href*='edit.php']";
    $unlink = "$panel .ListTools a[href*='unlink.php']";
    $page->assertNotPresent('.resource-rights > h5')
        ->assertVisible("$panel a.HelpLink[href*='$table-manager']")
        ->assertVisible("$edit .icon-square-pen")
        ->assertVisible("$unlink .icon-unlink")
        ->assertVisible("$panel [data-rights-size='15'][aria-pressed=true]")
        ->click("$panel [data-rights-size='0']")
        ->assertVisible("$panel [data-rights-size='0'][aria-pressed=true]")
        ->click("$panel details summary")
        ->click("$panel .resource-log-columns-menu label:nth-child(2)")
        ->assertPresent("$panel th:nth-child(2)[hidden]")
        ->click("$panel [data-rights-display-all]")
        ->assertVisible("$panel th:nth-child(2)")
        ->click($edit)->assertVisible("$form a[href*='/plugins/$plugin/pages/download.php']")
        ->assertSeeIn($form, 'rights-fixture.txt');
    expect($page->script("document.querySelector('$form').dataset.resourceSlideSide"))->toBe('right');
    expect($page->script("fetch(document.querySelector('$form a[href*=download]').href).then(r => r.text())"))
        ->toBe('Rights attachment');
    $page->script('window.confirm = () => true');
    $page->click("$form [name=no_expiry_date]")->click("$form [name=save]")
        ->assertSeeIn($panel, $name)->click($edit)->assertVisible("$form #$field");
    expect($page->script("document.querySelector('$form #expires-d').matches(':disabled')"))->toBeTrue();
    expect($page->script("document.querySelector('$form #expires').value"))->toBe('');
    $page->fill("$form #$field", "$name edited")->click("$form [name=clear_file]")
        ->assertSeeIn($panel, "$name edited")->click($edit)->assertVisible("$form [name=file]")
        ->click("$form a[data-resource-content-link]")->assertSeeIn($panel, "$name edited")
        ->resize(390, 844)->click($unlink)->assertVisible("$form [name=unlink]")
        ->click("$form [name=unlink]")->assertVisible("$panel a[data-resource-rights-create]")
        ->assertDontSeeIn($panel, "$name edited");
})->with([['consentmanager', 'consent', 'name'], ['licensemanager', 'license', 'holder']]);

it('opens and downloads Bookend next to the video preview', function (): void {
    $this->fixtures->plugin('video_bookend');
    $ref = $this->fixtures->resource(3, 0);
    ps_query("UPDATE resource SET file_extension = 'mp4', has_image = 1, no_file = 0 WHERE ref = ?", ['i', $ref]);
    $original = get_resource_path($ref, true, '', true, 'mp4');
    $preview = get_resource_path($ref, true, 'pre', true, $GLOBALS['ffmpeg_preview_extension']);
    (new Process(['ffmpeg', '-y', '-f', 'lavfi', '-i', 'color=blue:s=64x64:d=0.2', '-pix_fmt', 'yuv420p', $original]))->mustRun();
    copy($original, $preview);
    $image = add_alternative_file($ref, 'Title card', '', 'card.jpg', 'jpg');
    imagejpeg(imagecreatetruecolor(64, 64), get_resource_path($ref, true, '', true, 'jpg', true, 1, false, '', $image));
    $page = $this->loginAsAdmin();
    $panel = '#resource-image-panel-edit';
    $page->resize(1366, 768)->navigate($this->browserUrl("/pages/view.php?ref=$ref"))
        ->click('[data-resource-image-panel-target=edit]')
        ->assertVisible("$panel:not([aria-busy]) iframe[src*='video_bookend/pages/bookend.php']")
        ->assertVisible('.single-resource-preview');
    $bookend = '#imagetool-toolbar a:has(.icon-file-video-camera)';
    $style = "getComputedStyle(document.querySelector('$bookend'))";
    $background = $page->script("$style.backgroundColor");
    $page->hover($bookend)->assertVisible('.resource-view-tooltip');
    expect($page->script("$style.textDecorationLine"))->toBe('none')
        ->and($page->script("$style.backgroundColor"))->not->toBe($background);
    expect($page->script(<<<'JS'
        (async () => {
            const panel = document.getElementById('resource-image-panel-edit');
            const preview = document.querySelector('.single-resource-preview');
            const group = panel.closest('.resource-image-panel-group');
            await Promise.all(group.getAnimations().map(animation => animation.finished));
            return panel.getBoundingClientRect().left >= preview.getBoundingClientRect().right - 1;
        })()
        JS))->toBeTrue();
    expect($page->script(<<<'JS'
        (async () => {
            const frame = document.querySelector('#resource-image-panel-edit iframe');
            const form = frame.contentDocument.querySelector('.resource-plugin-form form');
            const data = new FormData(form);
            data.set('submit', '1');
            const results = [];
            for (const card of form.elements.image1.options) {
                data.set('image1', card.value);
                data.set('image2', card.value);
                const response = await fetch(form.action, {method: 'POST', body: data});
                const bytes = new Uint8Array(await response.arrayBuffer());
                results.push([response.headers.get('Content-Type'), String.fromCharCode(...bytes.slice(4, 8))]);
            }
            return [form.querySelectorAll('.select2 [role=combobox][aria-labelledby^=bookend-label]').length, results];
        })()
        JS))->toBe([2, [['video/mp4', 'ftyp'], ['video/mp4', 'ftyp']]]);
    $page->click("$panel [data-resource-image-panel-close]")->assertVisible('#viewoverlay .tab.active')
        ->assertVisible('[data-resource-image-panel-target=edit]:focus')->assertNotPresent('.resource-view-tooltip');
});
