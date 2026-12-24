<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

test('dragging a geographic area selects its resources and its map marker opens the matching record', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    try {
        setTestConfiguration(<<<'CONFIG'
            $disable_geocoding = false;
            $geo_leaflet_maps_sources = false;
            $geo_tile_caching = false;
            $geo_search_heatmap = false;
            $map_default_cache = false;
            $map_default = 'Local.Background';
            $geo_leaflet_sources = [[
                'code' => 'Local', 'name' => 'Local basemap', 'maxZoom' => 18, 'attribution' => '',
                'url' => '/gfx/no_preview/default.png', 'variants' => ['Background' => ['name' => 'Background']],
            ]];
            $geolocation_default_bounds = '1113194.908,1118889.975,8';
            $marker_resource_preview = false;
            $default_display = 'thumbs';
            CONFIG);
        $inside = $fixtures->resource(1, 0);
        $outside = $fixtures->resource(1, 0);
        $unlocated = $fixtures->resource(1, 0);
        $title = 'Geographic result ' . generateRandomTestID(10);
        expect(put_resource_data($inside, ['geo_lat' => 10, 'geo_long' => 10]))->toBeTrue()
            ->and(put_resource_data($outside, ['geo_lat' => 10, 'geo_long' => 11]))->toBeTrue()
            ->and(update_field($inside, $GLOBALS['view_title_field'], $title))->toBeTrue();
        $page = $this->loginAsAdmin();
        $browser = new BrowserPage($page);
        $browser->openAndWaitFor($this->browserUrl('/pages/geo_search.php'), '#search_map.leaflet-container');
        $page->check('#dragmodepan')->check('#dragmodearea');
        $corners = $page->script(<<<'JS'
            () => [[10.25, 9.75], [9.75, 10.25]].map(point => {
                const { x, y } = map1.latLngToContainerPoint(point);
                return { x, y };
            })
            JS);
        $map = $page->page()->locator('#search_map');
        $map->dragTo($map, ['sourcePosition' => $corners[0], 'targetPosition' => $corners[1], 'steps' => 12]);
        $page->page()->locator("#CentralSpace #ResourceShell{$inside}")->waitFor(['state' => 'visible']);
        $page->assertNotPresent("#CentralSpace #ResourceShell{$outside}")
            ->assertNotPresent("#CentralSpace #ResourceShell{$unlocated}");
        $browser->click('#map_view_link')->waitForAjax();
        $marker = "#map_results .leaflet-marker-icon[title='ID# {$inside}']";
        $page->assertVisible($marker)
            ->assertNotPresent("#map_results .leaflet-marker-icon[title='ID# {$outside}']");
        $browser->click($marker)->waitForAjax();
        $page->assertSeeIn('#viewoverlay .single-resource-header-text', $title);
        $page->assertScript(
            "Boolean(document.elementFromPoint(innerWidth / 2, innerHeight / 2).closest('#viewoverlay'))",
            true
        );
    } finally {
        setTestConfiguration('');
        $fixtures->cleanUp();
    }
});
