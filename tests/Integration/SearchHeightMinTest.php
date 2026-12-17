<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['heightmin', 'plugins', 'hook_cache', 'pest_search_height_plugin_join']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/**
 * Synthetic test plugin hook: join the dimensions for the height filter, as a plugin used to have to.
 *
 * @param string                 $search     Search string
 * @param PreparedStatementQuery $select     Select list
 * @param PreparedStatementQuery $sql_join   Joins, added to here
 * @param PreparedStatementQuery $sql_filter Filter
 * @param PreparedStatementQuery $sql        Statement
 *
 * @return bool Always false, so that the search carries on
 */
function HookPestSearchHeightAllSearch_pipeline_setup($search, $select, $sql_join, $sql_filter, $sql): bool
{
    if (!empty($GLOBALS['pest_search_height_plugin_join'])) {
        $sql_join->sql .= ' JOIN resource_dimensions AS dim ON dim.resource = r.ref AND dim.preview_size IS NULL ';
        $GLOBALS['pest_search_height_plugin_join']++;
    }
    return false;
}

/*
 * The filter compares "dim.height", so the search must join the dimensions of the original file as "dim". It used
 * to leave that to a plugin, and without one every search failed with an unknown column. A plugin that still joins
 * "dim" itself through the search_pipeline_setup hook must keep working, without the join being added twice.
 */
it('finds only resources whose original file is at least $heightmin pixels high', function (
    string $heightmin,
    bool $plugin_joins,
    array $expected_names,
    string $search_name,
) use (&$fixtures): void {
    $id = generateRandomTestID(8);
    $name = 'height' . $id;
    $word = 'heightword' . $id;
    $field = $fixtures->field('Height test', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);

    // All share one keyword. [height of the original file or null for no dimensions, height of a preview]
    $rows = [
        'tall' => [2000, null],
        'short' => [500, null],
        'short, tall preview' => [500, 2000],
        'no dimensions' => [null, null],
    ];
    $by_name = [];
    $errors = [];
    foreach ($rows as $row => [$height, $preview_height]) {
        $resource = $fixtures->resource(1, 0);
        $fixtures->onCleanup(
            static fn () => ps_query('DELETE FROM resource_dimensions WHERE resource = ?', ['i', $resource])
        );
        expect(update_field($resource, $field, $word, $errors))->toBeTrue();
        if ($height !== null) {
            ps_query(
                'INSERT INTO resource_dimensions (resource, width, height) VALUES (?, 1000, ?)',
                ['i', $resource, 'i', $height]
            );
        }
        if ($preview_height !== null) {
            ps_query(
                "INSERT INTO resource_dimensions (resource, width, height, preview_size) VALUES (?, 1000, ?, 'scr')",
                ['i', $resource, 'i', $preview_height]
            );
        }
        $by_name[$row] = $resource;
    }
    $resources = array_values($by_name);
    $plugins = $GLOBALS['plugins'];

    $searches = [
        'every resource' => '',
        'keyword' => $word,
        'field keyword' => "{$name}:{$word}",
        'special list' => '!list' . implode(':', $resources),
        'special last' => '!last1000',
    ];
    $GLOBALS['heightmin'] = $heightmin;
    $GLOBALS['plugins'] = $plugin_joins ? [...$plugins, 'pestsearchheight'] : $plugins;
    $GLOBALS['pest_search_height_plugin_join'] = $plugin_joins ? 1 : 0;
    unset($GLOBALS['hook_cache']);
    $expected = array_map(static fn (string $name): int => $by_name[$name], $expected_names);
    $results = do_search($searches[$search_name]);
    $found = is_array($results) ? array_map('intval', array_column($results, 'ref')) : [];
    expect(array_values(array_intersect($resources, $found)))->toBe($expected);
    if ($plugin_joins) {
        expect($GLOBALS['pest_search_height_plugin_join'])->toBe(2);
    }
})->with([
    'no minimum height' => ['', false, ['tall', 'short', 'short, tall preview', 'no dimensions']],
    'minimum height' => ['1000', false, ['tall']],
    'plugin joins the dimensions' => ['1000', true, ['tall']],
])->with([
    'every resource' => ['every resource'],
    'keyword' => ['keyword'],
    'field keyword' => ['field keyword'],
    'special list' => ['special list'],
    'special last' => ['special last'],
]);
