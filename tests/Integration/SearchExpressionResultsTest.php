<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['category_tree_search_use_and_logic', 'wildcard_always_applied']);
    $GLOBALS['category_tree_search_use_and_logic'] = false;
    $GLOBALS['wildcard_always_applied'] = false;
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('preserves mixed keyword and node grouping with field scopes and exclusions', function (
    bool $phrase,
    array $indexes,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $name = 'expression' . $id;
    $text = $fixtures->field('Expression text', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $list = $fixtures->field('Expression options', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $nodes = [];
    foreach (['first', 'second', 'excluded'] as $label) {
        $nodes[] = set_node(null, $list, $label . $id, null, 10);
    }
    [$first, $second, $excluded] = $nodes;
    $scope = 'expressionscope' . $id;
    $apple = 'apple' . $id;
    $banana = 'banana' . $id;
    $gamma = 'gamma' . $id;
    $omit = 'omit' . $id;
    $one = 'one' . $id;
    $two = 'two' . $id;
    $resources = [];
    $errors = [];
    $records = [
        ["$apple $gamma $one $two", [$first], $scope],
        ["$banana $gamma $one gap $two", [$second], $scope],
        ["$apple $gamma $one $two", [$excluded], $scope],
        ["$banana $one $two", [$first], $scope],
        ["$apple $gamma $omit $one $two", [$first], $scope],
        [$banana, [$second], "$scope $apple $gamma $one $two"],
        ["$apple $gamma $one $two", [$first, $excluded], $scope],
    ];
    foreach ($records as [$value, $options, $title]) {
        $resource = $fixtures->resource(1, 0);
        expect(update_field($resource, $GLOBALS['view_title_field'], $title, $errors))->toBeTrue()
            ->and(update_field($resource, $text, $value, $errors))->toBeTrue();
        add_resource_nodes($resource, $options);
        $resources[] = $resource;
    }
    // Require the field-scoped alternative AND gamma, either of two nodes, and neither excluded node nor word.
    $search = "$scope $name:$apple;$banana $name:$gamma @@$first@@$second @@!$excluded -$omit";
    if ($phrase) {
        $search .= ' "' . $name . ':' . $one . ' ' . $two . '"';
    }
    $expected = array_map(static fn (int $index): int => $resources[$index], $indexes);
    foreach ([0, 1, 2] as $offset) {
        $page = do_search($search, order_by: 'resourceid', sort: 'asc', fetchrows: [$offset, 1]);
        expect((int) $page['total'])->toBe(count($expected))
            ->and(array_column($page['data'], 'ref'))->toBe(array_slice($expected, $offset, 1));
    }
})->with([
    'AND OR and NOT across keyword and node conditions' => [false, [0, 1]],
    'a phrase must be adjacent in the specified field' => [true, [0]],
]);

it('applies mixed text, node, date and resource filters before paging', function () use (&$fixtures): void {
    $id = generateRandomTestID(8);
    $name = 'topic' . $id;
    $field = $fixtures->field('Catalogue topic', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $date_name = 'when' . $id;
    $date = $fixtures->field('Catalogue date', 0, FIELD_TYPE_DATE, $date_name);
    $options = $fixtures->field('Catalogue options', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $options, 'Selected', null, 10);
    $word = 'bronze' . $id;
    $phrase = 'public sculpture';
    $expected = [];
    foreach (['match', 'word', 'phrase', 'field', 'node', 'date', 'type', 'state', 'excluded', 'match'] as $omit) {
        $ref = $fixtures->resource($omit === 'type' ? 2 : 1, $omit === 'state' ? 2 : 0);
        $title = ($omit === 'phrase' ? 'sculpture public' : $phrase)
            . ($omit === 'word' ? '' : ' ' . $word)
            . ($omit === 'excluded' ? ' private collection' : '')
            . ($omit === 'field' ? ' plinth' : '');
        expect(update_field($ref, $GLOBALS['view_title_field'], $title))->toBeTrue()
            ->and(update_field($ref, $field, $omit === 'field' ? 'other' : 'plinth'))->toBeTrue()
            ->and(update_field($ref, $date, $omit === 'date' ? '2023-05-17' : '2024-05-17'))->toBeTrue();
        if ($omit !== 'node') {
            add_resource_nodes($ref, [$node]);
        }
        if ($omit === 'match') {
            $expected[] = $ref;
        }
    }
    $query = "$word \"$phrase\" @@$node $name:plinth $date_name:2024 -\"private collection\"";
    foreach ([0, 1, 2] as $offset) {
        $page = do_search($query, restypes: '1', order_by: 'resourceid', sort: 'asc', fetchrows: [$offset, 1]);
        expect((int) $page['total'])->toBe(2)
            ->and(array_column($page['data'], 'ref'))->toBe(array_slice($expected, $offset, 1));
    }
});
