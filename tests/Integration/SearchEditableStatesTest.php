<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'additional_archive_states', 'usereditfilter', 'hidden_fields_cache',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * Regression: the loop over $additional_archive_states in search_filter() tested and blocked the counter left over
 * from the preceding loop (always 4) instead of the configured state.
 */
it(
    'excludes each additional archive state the user cannot edit from an editable-only search',
    function () use (&$fixtures): void {
        $first = $fixtures->resource(1, 5);
        $second = $fixtures->resource(1, 6);
        $resources = [$first, $second];
        $GLOBALS['usereditfilter'] = '';
        $GLOBALS['additional_archive_states'] = [5, 6];
        $GLOBALS['userpermissions'] = ['s', 'e-2', 'e-1', 'e0', 'e1', 'e2', 'e3'];
        $find = static function () use ($resources): array {
            $rows = do_search('', archive: '5,6', editable_only: true, order_by: 'resourceid', sort: 'asc');
            return array_values(array_intersect(array_column($rows, 'ref'), $resources));
        };
        expect($find())->toBe([]);

        $GLOBALS['userpermissions'][] = 'e5';
        expect($find())->toBe([$first]);

        $GLOBALS['userpermissions'][] = 'e6';
        expect($find())->toBe($resources);
    },
);
