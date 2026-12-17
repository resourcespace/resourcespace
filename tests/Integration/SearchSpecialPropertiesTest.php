<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * Each property restricts by a resource or preview dimension column, properties combine with AND, unknown
 * properties and orientations are ignored, and a node restriction applies on top of the properties.
 */
it('restricts a !properties search by each property, combined with AND', function (
    string $search,
    array $expected_indexes,
) use (&$fixtures): void {
    $node = set_node(null, $GLOBALS['view_title_field'], 'properties ' . generateRandomTestID(8), '', 1000);
    expect($node)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_node($node));
    $contributor = 999711;

    // [width, height, file size in MB, extension, has_image, created_by]
    $rows = [
        [1000, 2000, 3, 'jpg', 1, $GLOBALS['userref']],
        [3000, 1500, 10, 'png', 0, $GLOBALS['userref']],
        [500, 500, 0.5, 'tif', 1, $contributor],
    ];
    $resources = [];
    foreach ($rows as [$width, $height, $megabytes, $extension, $has_image, $created_by]) {
        $resource = $fixtures->resource(1, 0);
        $fixtures->onCleanup(
            static fn () => ps_query('DELETE FROM resource_dimensions WHERE resource = ?', ['i', $resource])
        );
        ps_query(
            'INSERT INTO resource_dimensions (resource, width, height) VALUES (?, ?, ?)',
            ['i', $resource, 'i', $width, 'i', $height]
        );
        ps_query(
            'UPDATE resource SET file_size = ?, file_extension = ?, has_image = ?, created_by = ? WHERE ref = ?',
            ['i', (int) ($megabytes * 1024 * 1024), 's', $extension, 'i', $has_image, 'i', $created_by, 'i', $resource]
        );
        $resources[] = $resource;
    }
    [$portrait, $landscape, $square] = $resources;
    add_resource_nodes($portrait, [$node]);
    add_resource_nodes($square, [$node]);
    $node_token = NODE_TOKEN_PREFIX . $node;

    $search = strtr($search, ['{contributor}' => (string) $contributor, '{node}' => $node_token]);
    $expected = array_map(static fn (int $index): int => $resources[$index], $expected_indexes);
    $results = do_search($search, order_by: 'resourceid', sort: 'asc', stats_logging: false);
    // Only compare the fixtures: other resources may match a property too
    $found = is_array($results) ? array_intersect(array_column($results, 'ref'), $resources) : [];
    expect(array_values($found))->toEqualCanonicalizing($expected);
})->with([
    'hmin' => ['!propertieshmin:1000', [0, 1]],
    'hmax' => ['!propertieshmax:1500', [1, 2]],
    'wmin' => ['!propertieswmin:1000', [0, 1]],
    'wmax' => ['!propertieswmax:1000', [0, 2]],
    'fmin is in megabytes' => ['!propertiesfmin:2', [0, 1]],
    'fmax is in megabytes' => ['!propertiesfmax:5', [0, 2]],
    'fext' => ['!propertiesfext:jpg', [0]],
    'fext ignores a leading dot' => ['!propertiesfext:.png', [1]],
    'fext negated with a minus' => ['!propertiesfext:-jpg', [1, 2]],
    'fext wildcard' => ['!propertiesfext:t*', [2]],
    'pi with a preview' => ['!propertiespi:1', [0, 2]],
    'pi without a preview' => ['!propertiespi:0', [1]],
    'cu contributed by' => ["!propertiescu:{contributor}", [2]],
    'orientation portrait' => ['!propertiesorientation:portrait', [0]],
    'orientation landscape' => ['!propertiesorientation:landscape', [1]],
    'orientation square' => ['!propertiesorientation:square', [2]],
    'unknown orientation is ignored' => ['!propertiesorientation:round', [0, 1, 2]],
    'unknown property is ignored' => ['!propertiesbogus:1', [0, 1, 2]],
    'properties combine with AND' => ['!propertieshmin:1000;fext:jpg', [0]],
    'node restriction applies' => ["!propertiespi:1,{node}", [0, 2]],
    'node restriction can exclude' => ["!propertiesfext:png,{node}", []],
]);

it('applies resource creation and modification date bounds through the special-search pipeline', function (
    string $property,
    array $indexes,
) use (&$fixtures): void {
    $node = set_node(null, $GLOBALS['view_title_field'], 'propertydates' . generateRandomTestID(16), null, 10);
    expect($node)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_node($node));
    $resources = [];
    foreach (['2024-01-01 00:00:00', '2024-01-02 23:59:59', '2024-01-03 00:00:00'] as $date) {
        $resource = $fixtures->resource(1, 0);
        add_resource_nodes($resource, [$node]);
        // Metadata writes and their logs update "modified"; pin historical dates after fixture setup.
        ps_query(
            'UPDATE resource SET creation_date = ?, modified = ? WHERE ref = ?',
            ['s', $date, 's', $date, 'i', $resource]
        );
        $resources[] = $resource;
    }
    $result = do_search("!properties{$property} @@{$node}", order_by: 'resourceid', sort: 'asc', fetchrows: [0, 10]);
    expect(array_column($result['data'], 'ref'))
        ->toBe(array_map(static fn (int $index): int => $resources[$index], $indexes))
        ->and((int) $result['total'])->toBe(count($indexes));
})->with([
    'creation start' => ['created_start:2024-01-02', [1, 2]],
    'creation end includes the whole day' => ['created_end:2024-01-02', [0, 1]],
    'modification start' => ['modified_start:2024-01-02', [1, 2]],
    'modification end includes the whole day' => ['modified_end:2024-01-02', [0, 1]],
    'combined dates' => ['created_start:2024-01-02;modified_end:2024-01-02', [1]],
    'invalid date is ignored' => ['created_start:invalid', [0, 1, 2]],
]);
