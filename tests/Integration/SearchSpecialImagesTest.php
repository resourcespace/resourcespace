<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['userpermissions']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * Special searches driven by preview data held on the resource row: !images, !colourkey, !colour, !rgb and !geo.
 * No files are processed. The preview columns are written directly.
 */
it('selects resources by the preview columns in special searches', function (
    string $search,
    array $expected_indexes,
    ?array $permissions,
    bool $ordered,
) use (&$fixtures): void {
    $red = $fixtures->resource(1, 0);
    $blue = $fixtures->resource(1, 0);
    $noimage = $fixtures->resource(1, 0);
    // Three resources sharing a colour key prefix that only the base filter tells apart: one active and open, one
    // archived and one confidential. Each matches the first of the two !colour patterns.
    $open = $fixtures->resource(1, 0);
    $archived = $fixtures->resource(1, 2);
    $confidential = $fixtures->resource(1, 0);
    // Archived, and matching the second !colour pattern (the value at the second character)
    $archived_second = $fixtures->resource(1, 2);
    $resources = [$red, $blue, $noimage, $open, $archived, $confidential, $archived_second];

    ps_query("UPDATE resource SET colour_key = 'QRAB3' WHERE ref = ?", ['i', $open]);
    ps_query("UPDATE resource SET colour_key = 'QRCD4' WHERE ref = ?", ['i', $archived]);
    ps_query("UPDATE resource SET colour_key = 'QREF5', access = 2 WHERE ref = ?", ['i', $confidential]);
    ps_query("UPDATE resource SET colour_key = 'XQRG6' WHERE ref = ?", ['i', $archived_second]);
    ps_query(
        "UPDATE resource SET has_image = 1, colour_key = 'KLMN1', image_red = 255, image_green = 0,"
            . ' image_blue = 0, geo_lat = 51.5, geo_long = -0.5 WHERE ref = ?',
        ['i', $red]
    );
    ps_query(
        "UPDATE resource SET has_image = 1, colour_key = 'KLOP2', image_red = 0, image_green = 0,"
            . ' image_blue = 255, geo_lat = 48.8, geo_long = 2.3 WHERE ref = ?',
        ['i', $blue]
    );
    // Inside the geographic box searched below, but without a preview
    ps_query(
        "UPDATE resource SET has_image = 0, colour_key = 'ZZZZ9', geo_lat = 51.6, geo_long = -0.4 WHERE ref = ?",
        ['i', $noimage]
    );

    $administrator = $GLOBALS['userpermissions'];
    $expected = array_map(static fn (int $index): int => $resources[$index], $expected_indexes);
    $GLOBALS['userpermissions'] = $permissions ?? $administrator;
    $results = do_search($search, order_by: 'resourceid', sort: 'asc', stats_logging: false);
    $GLOBALS['userpermissions'] = $administrator;
    // Only compare the fixtures: other tests may leave resources with previews
    $found = is_array($results) ? array_intersect(array_column($results, 'ref'), $resources) : [];
    if ($ordered) {
        expect(array_values($found))->toBe($expected);
    } else {
        expect(array_values($found))->toEqualCanonicalizing($expected);
    }
})->with([
    '!images returns resources with a preview' => ['!images', [0, 1], null, false],
    '!colourkey matches the first four characters of the colour key' => [
        '!colourkeyKLMN', [0], null, false,
    ],
    '!colour matches colour keys starting with the value' => ['!colourKL', [0, 1], null, false],
    '!colour also matches colour keys with the value at the second character' => [
        '!colourLM', [0], null, false,
    ],
    '!colour leaves out an archived resource, whichever pattern its colour key matches' => [
        '!colourQR', [3, 5], null, false,
    ],
    '!colour leaves out a confidential resource for a user without the v permission' => [
        '!colourQR', [3], ['s', 'g', 'f*'], false,
    ],
    '!rgb orders resources with a preview by colour distance' => [
        '!rgb:250,10,10', [0, 1], null, true,
    ],
    // Bottom-left 51,-1 to top-right 52,0: "m" encodes a minus sign and "p" a decimal point
    '!geo returns resources inside the bounding box' => ['!geo51bm1t52b0', [0, 2], null, false],
]);
