<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['stemming', 'wildcard_always_applied', 'config_search_for_number']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * Regression: the keyword lookup bound the keyword text as an integer, so the least used keyword of the whole
 * keyword table was chosen and the suggestion usually equalled the original search.
 */
it(
    'suggests dropping the least used keyword when the keywords never occur together',
    function () use (&$fixtures): void {
        $GLOBALS['stemming'] = false;
        $GLOBALS['wildcard_always_applied'] = false;
        $GLOBALS['config_search_for_number'] = false;

        $id = generateRandomTestID(8);
        $common = 'common' . $id;
        $rare = 'rare' . $id;
        $field = $fixtures->field('Suggestion text', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'suggest' . $id, true);
        $errors = [];
        expect(update_field($fixtures->resource(1, 0), $field, $common, $errors))->toBeTrue()
            ->and(update_field($fixtures->resource(1, 0), $field, $rare, $errors))->toBeTrue();

        // Make the second word the least used keyword
        ps_query('UPDATE keyword SET hit_count = 5 WHERE keyword = ?', ['s', $common]);
        ps_query('UPDATE keyword SET hit_count = 0 WHERE keyword = ?', ['s', $rare]);

        expect(do_search("{$common} {$rare}", stats_logging: false))->toBe($common);
    },
);
