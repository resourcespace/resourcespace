<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'data_joins', 'sort_fields', 'userpermissions', 'hidden_fields_cache',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('orders metadata by its comparison method and breaks ties before paging', function (
    bool $numeric,
    string $direction,
    array $indexes,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $word = 'metadatasort' . $id;
    $field = $fixtures->field('Sort comparison', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'sort' . $id);
    $columns = array_intersect_key(get_resource_type_field_columns(), ['sort_method' => true]);
    expect(save_resource_type_field(
        $field,
        $columns,
        ['sort_method' => 0, 'field_constraint' => $numeric ? 1 : 0]
    ))->toBeTrue();
    $GLOBALS['data_joins'][] = $field;
    $GLOBALS['sort_fields'][] = $field;
    $resources = [];
    $errors = [];
    foreach (['10', '2', '2', '30'] as $value) {
        $resource = $fixtures->resource(1, 0);
        expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue()
            ->and(update_field($resource, $field, $value, $errors))->toBeTrue();
        $resources[] = $resource;
    }
    update_fieldx($field);
    $expected = array_map(static fn (int $index): int => $resources[$index], $indexes);
    $found = [];
    foreach ([0, 2, 4] as $offset) {
        $page = do_search(
            $word,
            order_by: 'field' . $field,
            sort: $direction,
            fetchrows: [$offset, 2]
        );
        expect((int) $page['total'])->toBe(4)
            ->and(array_column($page['data'], 'ref'))->toBe(array_slice($expected, $offset, 2));
        array_push($found, ...array_column($page['data'], 'ref'));
    }
    expect($found)->toBe($expected)->and(array_unique($found))->toBe($found);
})->with([
    'numeric ascending' => [true, 'asc', [1, 2, 0, 3]],
    'numeric descending' => [true, 'desc', [3, 0, 2, 1]],
    'text ascending' => [false, 'asc', [0, 1, 2, 3]],
    'text descending' => [false, 'desc', [3, 2, 1, 0]],
]);

it('uses the resource reference when the user cannot view the date sort field', function (
    string $direction,
    array $date_indexes,
    array $hidden_indexes,
) use (&$fixtures): void {
    $word = 'datesort' . generateRandomTestID(16);
    $field = (int) $GLOBALS['date_field'];
    $GLOBALS['data_joins'][] = $field;
    $GLOBALS['sort_fields'][] = $field;
    $resources = [];
    $errors = [];
    foreach (['2022-01-01', '2020-01-01', '2021-01-01'] as $value) {
        $resource = $fixtures->resource(1, 0);
        expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue()
            ->and(update_field($resource, $field, $value, $errors))->toBeTrue();
        $resources[] = $resource;
    }
    update_fieldx($field);
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $GLOBALS['hidden_fields_cache'] = null;
    $find = static fn (): array => do_search($word, order_by: 'date', sort: $direction);
    expect(array_column($find(), 'ref'))->toBe(array_map(
        static fn (int $index): int => $resources[$index],
        $date_indexes
    ));
    $GLOBALS['userpermissions'][] = 'f-' . $field;
    $GLOBALS['hidden_fields_cache'] = null;
    expect(array_column($find(), 'ref'))->toBe(array_map(
        static fn (int $index): int => $resources[$index],
        $hidden_indexes
    ));
})->with([
    'ascending' => ['asc', [1, 2, 0], [0, 1, 2]],
    'descending' => ['desc', [0, 2, 1], [2, 1, 0]],
]);

/*
 * Four resources share a title node so a node search isolates them. The columns each ordering reads are written
 * directly so every ordering is decided by a different column.
 */
it('orders results by each named ordering of resolve_search_order_by()', function (
    string $order_by,
    string $sort,
    array $expected_indexes,
    bool $any_order,
) use (&$fixtures): void {
    $id = generateRandomTestID(8);
    $type_a = create_resource_type("Order type A {$id}");
    $type_b = create_resource_type("Order type B {$id}");
    expect($type_a)->toBeInt()->and($type_b)->toBeInt();
    $fixtures->onCleanup(static function () use ($type_a, $type_b): void {
        ps_query('DELETE FROM resource_type WHERE ref IN (?, ?)', ['i', $type_a, 'i', $type_b]);
        clear_restype_cache();
    });
    ps_query('UPDATE resource_type SET order_by = 2 WHERE ref = ?', ['i', $type_a]);
    ps_query('UPDATE resource_type SET order_by = 1 WHERE ref = ?', ['i', $type_b]);
    clear_restype_cache();

    $title_node = set_node(null, $GLOBALS['view_title_field'], "order by {$id}", '', 1000);
    expect($title_node)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_node($title_node));
    $country_joined = in_array(3, get_resource_table_joins());

    // [type, archive state, rating, user_rating, extension, path, has_image, red, green, blue, modified, date, country]
    $rows = [
        [$type_a, 0, 2, 30, 'png', 'c.png', 1, 10, 0, 0, '2021-03-03 00:00:00', '2022-01-03', 'Chile'],
        [$type_b, 1, 4, 10, 'gif', 'a.gif', 1, 0, 10, 0, '2021-01-01 00:00:00', '2022-01-01', 'Albania'],
        [$type_a, 2, 1, 20, 'tif', 'd.tif', 0, 0, 0, 0, '2021-04-04 00:00:00', '2022-01-04', 'Denmark'],
        [$type_b, -1, 3, 40, 'jpg', 'b.jpg', 1, 0, 0, 10, '2021-02-02 00:00:00', '2022-01-02', 'Brazil'],
    ];
    $resources = [];
    $errors = [];
    foreach ($rows as $row) {
        $resource = $fixtures->resource($row[0], $row[1]);
        add_resource_nodes($resource, [$title_node]);
        update_field($resource, $GLOBALS['date_field'], $row[11], $errors);
        if ($country_joined) {
            update_field($resource, 3, $row[12], $errors);
        }
        // Last so that the modified timestamp is not touched again
        ps_query(
            'UPDATE resource SET rating = ?, user_rating = ?, file_extension = ?, file_path = ?, has_image = ?,'
                . ' image_red = ?, image_green = ?, image_blue = ?, modified = ? WHERE ref = ?',
            [
                'i', $row[2], 'i', $row[3], 's', $row[4], 's', $row[5], 'i', $row[6],
                'i', $row[7], 'i', $row[8], 'i', $row[9], 's', $row[10], 'i', $resource,
            ]
        );
        $resources[] = $resource;
    }

    if (in_array($order_by, ['country', 'titleandcountry']) && !$country_joined) {
        $this->markTestSkipped('The country field is not joined to the resource table.');
    }
    $expected = array_map(static fn (int $index): int => $resources[$index], $expected_indexes);
    $results = do_search(
        NODE_TOKEN_PREFIX . $title_node,
        order_by: $order_by,
        archive: '-1,0,1,2',
        sort: $sort,
        stats_logging: false
    );
    $found = is_array($results) ? array_intersect(array_column($results, 'ref'), $resources) : [];
    if ($any_order) {
        expect(array_values($found))->toEqualCanonicalizing($expected);
    } else {
        expect(array_values($found))->toBe($expected);
    }
})->with([
    'resourceid asc' => ['resourceid', 'asc', [0, 1, 2, 3], false],
    'resourceid desc' => ['resourceid', 'desc', [3, 2, 1, 0], false],
    'rating asc' => ['rating', 'asc', [2, 0, 3, 1], false],
    'popularity desc' => ['popularity', 'desc', [3, 0, 2, 1], false],
    'status asc' => ['status', 'asc', [3, 0, 1, 2], false],
    'extension asc' => ['extension', 'asc', [1, 3, 0, 2], false],
    'file_path asc' => ['file_path', 'asc', [1, 3, 0, 2], false],
    'modified asc' => ['modified', 'asc', [1, 3, 0, 2], false],
    // has_image first, then blue, green and red
    'colour asc' => ['colour', 'asc', [2, 0, 1, 3], false],
    // resource_type.order_by first, then the resource type reference
    'resourcetype asc' => ['resourcetype', 'asc', [1, 3, 0, 2], false],
    'date asc' => ['date', 'asc', [1, 3, 0, 2], false],
    'random' => ['random', 'asc', [0, 1, 2, 3], true],
    'unknown value' => ['sideways', 'asc', [0, 1, 2, 3], true],
    // A field that is not among the resource table joins has no column to order by: the resource ID is used
    'field not joined' => ['field99999999', 'desc', [3, 2, 1, 0], false],
    'country asc' => ['country', 'asc', [1, 3, 0, 2], false],
    'titleandcountry asc' => ['titleandcountry', 'asc', [1, 3, 0, 2], false],
]);
