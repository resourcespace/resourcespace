<?php

declare(strict_types=1);

it('preserves sibling ties and translated root order when building paths', function (): void {
    $nodes = [
        ['ref' => 1, 'parent' => null, 'name' => 'Z', 'translated_name' => 'A', 'order_by' => 2],
        ['ref' => 2, 'parent' => 0, 'name' => 'B', 'translated_name' => 'B', 'order_by' => 1],
        ['ref' => 3, 'parent' => '1', 'name' => 'C', 'translated_name' => 'Y', 'order_by' => 3, 'active' => 0],
        ['ref' => 4, 'parent' => 3, 'name' => '~en:D', 'translated_name' => '~en:D', 'order_by' => 4],
        ['ref' => 5, 'parent' => 1, 'name' => 'E', 'translated_name' => 'X', 'order_by' => 3],
        ['ref' => 6, 'parent' => 99, 'name' => 'F', 'translated_name' => 'F', 'order_by' => 1],
    ];
    $previous = $GLOBALS['language'] ?? null;
    $GLOBALS['language'] = 'fr';
    try {
        $ordered = order_tree_nodes($nodes);
        $translated = order_tree_nodes($nodes, true);
        expect(array_column($ordered, 'path'))->toBe(['B', 'Z', 'Z/C', 'Z/C/~en:D', 'Z/E'])
            ->and($ordered[2]['active'])->toBe(0)
            ->and(array_column($translated, 'translated_path'))->toBe(['A', 'A/X', 'A/Y', 'A/Y/D', 'B'])
            ->and(order_tree_nodes([]))->toBe([]);
    } finally {
        if ($previous === null) {
            unset($GLOBALS['language']);
        } else {
            $GLOBALS['language'] = $previous;
        }
    }
});

it('keeps the original top level candidates for a partial vocabulary without roots', function (): void {
    $nodes = [
        ['ref' => 2, 'parent' => 1, 'name' => 'A', 'order_by' => 1],
        ['ref' => 3, 'parent' => 2, 'name' => 'B', 'order_by' => 2],
    ];
    expect(array_column(order_tree_nodes($nodes), 'path'))->toBe(['A', 'A/B', 'B']);
});
