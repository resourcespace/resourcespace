<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;

it('aligns plugin cards across categories and search results', function (): void {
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

    $check_layout = static function (string $grid, int $columns) use ($page): void {
        $selector = encode_js_value($grid);
        $layout = $page->script(<<<JS
            (() => {
                const cards = Array.from(document.querySelector({$selector}).children);
                const first = cards[0].getBoundingClientRect();
                return {
                    columns: cards.filter(card => card.getBoundingClientRect().top === first.top).length,
                    fits: cards.every(card => card.scrollWidth <= card.clientWidth + 1
                        && Math.abs(card.getBoundingClientRect().width - first.width) <= 1)
                };
            })()
            JS);
        expect($layout['columns'])->toBe($columns)->and($layout['fits'])->toBeTrue();
    };
    $check_layout($category_grid, 3);

    $page->fill('#pluginsearch', 'YouTube')->click('#SearchSystemPages [name=searching]')
        ->assertVisible('#SearchSystemPages [name=clear_search]');
    $results_grid = '.plugin-directory > .plugins-container';
    $page->assertSeeIn($results_grid, 'YouTube Publish')->assertSeeIn($results_grid, 'YouTube to ResourceSpace');
    $page->resize(760, 800);
    $check_layout($results_grid, 2);
    $page->resize(390, 800);
    $check_layout($results_grid, 1);
    $page->click('#SearchSystemPages [name=clear_search]');
    $page->page()->locator('.plugin-category-container .CollapsiblePluginListHead')->first()
        ->waitFor(['state' => 'visible']);
    $page->assertNotPresent('#SearchSystemPages [name=clear_search]');
});
