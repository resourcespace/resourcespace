<?php

declare(strict_types=1);

$settings = [
    'language' => 'fr',
    'language_normalize_mapping' => [],
    'keywords_remove_diacritics' => false,
    'auto_order_checkbox' => true,
    'auto_order_checkbox_case_insensitive' => false,
];
$previous = [];

beforeEach(function () use ($settings, &$previous): void {
    $previous = array_intersect_key($GLOBALS, $settings);
    foreach ($settings as $key => $value) {
        $GLOBALS[$key] = $value;
    }
});

afterEach(function () use ($settings, &$previous): void {
    foreach (array_keys($settings) as $key) {
        unset($GLOBALS[$key]);
    }
    foreach ($previous as $key => $value) {
        $GLOBALS[$key] = $value;
    }
});

it('orders translated options naturally and retains whole rows and stable ties', function (bool $ignore_case): void {
    $GLOBALS['auto_order_checkbox_case_insensitive'] = $ignore_case;
    $ten = ['ref' => '91', 'name' => '~en:A~fr:Option 10', 'active' => 0];
    $two = ['ref' => 77, 'name' => '~en:B~fr:Option 2', 'active' => 1];
    $tie = ['ref' => 40, 'name' => 'Option 2', 'active' => 1];
    $first = ['ref' => 52, 'name' => 'abc', 'active' => 1];
    $nodes = [$ten, $two, $tie, $first];
    $options = [77 => $two, 40 => $tie, 91 => $ten];
    $expected = $ignore_case ? [52 => $first] + $options : $options + [52 => $first];

    expect(reorder_nodes($nodes))->toBe($expected)
        ->and(reorder_nodes(array_column($nodes, null, 'ref')))->toBe($expected)
        ->and(reorder_nodes([]))->toBe([]);
})->with([true, false]);

it('keeps the correct rows after inactive options are filtered out', function (): void {
    $nodes = [
        ['ref' => 10, 'name' => 'A', 'active' => 1],
        ['ref' => 20, 'name' => 'B', 'active' => 0],
        ['ref' => 30, 'name' => 'C', 'active' => 1],
    ];
    expect(reorder_nodes(array_filter($nodes, 'node_is_active')))->toBe([10 => $nodes[0], 30 => $nodes[2]]);
});
