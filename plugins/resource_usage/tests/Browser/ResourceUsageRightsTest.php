<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    foreach (['consentmanager', 'licensemanager', 'resource_usage'] as $plugin) {
        $fixtures->plugin($plugin);
        CheckDBStruct(RESOURCESPACE_BASE_PATH . "/plugins/$plugin/dbstruct");
    }
    setTestConfiguration('$user_pref_appearance = "device";');
});

afterEach(function () use (&$fixtures): void {
    setTestConfiguration('');
    $fixtures?->cleanUp();
});

it('manages usage alongside consents and licences in Rights', function (int $width, bool $dark) use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $ref = $fixtures->resource(1, 0);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM resource_usage WHERE resource = ?', ['i', $ref]));
    expect(set_plugin_config('resource_usage', ['resource_usage_mediums' => ['Print', 'Websites']]))->toBeTrue();
    $name = 'Exhibition ' . generateRandomTestID(16);
    $login = visit($this->browserUrl('/login.php'));
    $page = new BrowserPage($this->loginAsAdmin($dark ? $login->inDarkMode() : $login->inLightMode()));
    $panel = "#resource-rights-$ref-usage";
    $tab = "$panel-tab";
    $create = "$panel [data-resource-rights-create=usage]";
    $table = "$panel .rights-table";
    $editor = '#viewoverlay .resource-rights-editor';
    $form = "$editor form[data-resource-content-form]";
    $medium = "$form [name='usage_medium[]'][value=Print]";

    $page->resize($width, 844)
        ->openAndWaitFor(
            $this->browserUrl("/pages/view.php?ref=$ref&tab=rights&rights_panel=consents"),
            "#resource-rights-$ref-consents"
        )
        ->assertVisible("#resource-rights-$ref-consents-tab + #resource-rights-$ref-licenses-tab + $tab")
        ->assertSeeIn($tab, 'Resource usage')->assertAttribute($tab, 'aria-selected', 'false')
        ->keys("#resource-rights-$ref-licenses-tab", 'ArrowRight')
        ->assertVisible("$tab:focus-visible")->assertAttribute($tab, 'aria-selected', 'true')
        ->assertScript(<<<'JS'
            () => {
                const tab = getComputedStyle(document.activeElement);
                return tab.outlineStyle === 'solid' && tab.outlineColor === tab.color;
            }
            JS)
        ->assertVisible($create)->click($create)->waitForAjax()
        ->assertVisible("$form [name=usage_location]")
        ->fill("$form [name=usage_location]", $name)->check($medium)
        ->fill("$form [name=description]", 'Entrance banner')
        ->fill("$form #usage_date-d", '19')->fill("$form #usage_date-m", '04')->fill("$form #usage_date-y", '2024')
        ->click("$form [type=submit]")->waitForAjax()
        ->assertAttribute($tab, 'aria-selected', 'true')
        ->assertSeeIn($table, $name)->assertSeeIn($table, 'Print')
        ->assertVisible("$panel [data-rights-size='15'][aria-pressed=true]")
        ->click("$panel .resource-log-columns summary")
        ->click("$panel .resource-log-columns-menu label:nth-child(2)")
        ->assertPresent("$table th:nth-child(2)[hidden]")
        ->click("$panel [data-rights-display-all]")->assertVisible("$table th:nth-child(2)")
        ->assertScript(<<<'JS'
            () => {
                const panel = document.querySelector('.resource-rights [data-segmented-panel]:not([hidden])');
                const table = panel.querySelector('.Listview');
                return panel.scrollWidth <= panel.clientWidth
                    && (innerWidth < 1366 || table.scrollWidth <= table.clientWidth);
            }
            JS);

    $edit = "$table .ListTools a[href*='edit.php']";
    $page->click($edit)->waitForAjax()->assertValue("$form [name=usage_location]", $name)
        ->assertChecked($medium)->assertValue("$form [name=usage_date]", '2024-04-19')
        ->assertValue("$form [name=description]", 'Entrance banner')
        ->fill("$form [name=usage_location]", "$name edited")->click("$form [type=submit]")->waitForAjax()
        ->assertSeeIn($table, "$name edited")
        ->click($edit)->waitForAjax()->click("$editor a[data-resource-content-link]")->waitForAjax()
        ->assertSeeIn($table, "$name edited")
        ->click("$table .ListTools a[href*='delete.php']")->waitForAjax()
        ->assertVisible('#viewoverlay .resource-plugin-form [name=delete]')
        ->click('#viewoverlay .resource-plugin-form [name=delete]')->waitForAjax()
        ->assertVisible($create)->assertNotPresent($table);
    expect(ps_query('SELECT ref FROM resource_usage WHERE resource = ?', ['i', $ref]))->toBeEmpty();
})->with(['light desktop' => [1366, false], 'dark phone' => [390, true]]);
