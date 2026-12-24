<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;

it('opens a plugin category, searches for plugins and clears the search', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $page = $this->loginAsAdmin();
    $page->resize(1600, 800);
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor($this->browserUrl('/pages/team/team_plugins.php'), '.page-title #pluginsearch');
    $page->assertVisible('.page-title .SearchBreadcrumbs');
    $page->page()->locator('.plugin-category-container:has(.PluginDisplay:nth-child(3)) .CollapsiblePluginListHead')
        ->first()->click();
    $category_grid = '.CollapsiblePluginListHead.expanded + .CollapsiblePluginList .plugins-container';
    $page->assertVisible($category_grid);

    $page->fill('#pluginsearch', 'YouTube')->click('#SearchSystemPages [name=searching]')
        ->assertVisible('#SearchSystemPages [name=clear_search]');
    $results_grid = '.plugin-directory > .plugins-container';
    $page->assertSeeIn($results_grid, 'YouTube Publish')->assertSeeIn($results_grid, 'YouTube to ResourceSpace');
    $page->resize(390, 800)->assertVisible($results_grid);
    $page->click('#SearchSystemPages [name=clear_search]');
    $page->page()->locator('.plugin-category-container .CollapsiblePluginListHead')->first()
        ->waitFor(['state' => 'visible']);
    $page->assertNotPresent('#SearchSystemPages [name=clear_search]');
});
