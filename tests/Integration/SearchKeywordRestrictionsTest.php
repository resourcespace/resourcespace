<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'hidden_fields_cache', 'plugins', 'hook_cache', 'wildcard_always_applied',
        'pest_search_restrictions_excluded_field',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('matches only visible active fields that a plugin has not excluded', function (
    string $form,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $word = 'fieldvisibility' . $id;
    $tail = 'phrasetail' . $id;
    $fields = [];
    $resources = [];
    $errors = [];
    foreach (['visible', 'hidden', 'excluded', 'inactive'] as $name) {
        $field = $fixtures->field($name, 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name . $id, true);
        $resource = $fixtures->resource(1, 0);
        expect(update_field($resource, $field, "{$word} {$tail}", $errors))->toBeTrue();
        $fields[$name] = $field;
        $resources[] = $resource;
    }
    $search = match ($form) {
        'wildcard' => $word . '*',
        'phrase' => '"' . $word . ' ' . $tail . '"',
        'fulltext' => '"' . FULLTEXT_SEARCH_PREFIX . ':' . $word . '"',
        default => $word,
    };
    $GLOBALS['wildcard_always_applied'] = false;
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $GLOBALS['hidden_fields_cache'] = null;
    $find = static fn (): array => do_search($search, order_by: 'resourceid', sort: 'asc', fetchrows: [0, 10]);
    expect(array_column($find()['data'], 'ref'))->toBe($resources);

    $GLOBALS['userpermissions'][] = 'f-' . $fields['hidden'];
    $GLOBALS['pest_search_restrictions_excluded_field'] = $fields['excluded'];
    $GLOBALS['plugins'][] = 'pestsearchrestrictions';
    unset($GLOBALS['hook_cache']);
    $columns = array_intersect_key(get_resource_type_field_columns(), ['active' => true]);
    expect(save_resource_type_field($fields['inactive'], $columns, ['active' => 0]))
        ->toBeTrue();
    $GLOBALS['hidden_fields_cache'] = null;

    $result = $find();
    expect(array_column($result['data'], 'ref'))->toBe([$resources[0]])
        ->and((int) $result['total'])->toBe(1);
    // An explicit field search must also enforce the hidden field permission.
    expect(do_search('hidden' . $id . ':' . $word))->toBeFalse();
})->with([
    'standard' => ['standard'],
    'wildcard' => ['wildcard'],
    'phrase' => ['phrase'],
    'fulltext' => ['fulltext'],
]);

it('does not exclude resources because an omitted word exists only in an unsearchable field', function (
    string $restriction,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $anchor = 'omitanchor' . $id;
    $word = 'omitsecret' . $id;
    $field = $fixtures->field('Omit scope', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'omitscope' . $id, true);
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($first, $GLOBALS['view_title_field'], $anchor, $errors))->toBeTrue()
        ->and(update_field($first, $field, $word, $errors))->toBeTrue()
        ->and(update_field($second, $GLOBALS['view_title_field'], "$anchor $word", $errors))->toBeTrue();
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    if ($restriction === 'hidden') {
        $GLOBALS['userpermissions'][] = 'f-' . $field;
    } elseif ($restriction === 'inactive') {
        $columns = array_intersect_key(get_resource_type_field_columns(), ['active' => true]);
        expect(save_resource_type_field($field, $columns, ['active' => 0]))->toBeTrue();
    } elseif ($restriction === 'excluded') {
        $GLOBALS['pest_search_restrictions_excluded_field'] = $field;
        $GLOBALS['plugins'][] = 'pestsearchrestrictions';
        unset($GLOBALS['hook_cache']);
    }
    $GLOBALS['hidden_fields_cache'] = null;
    $title = get_resource_type_field($GLOBALS['view_title_field']);
    $search = $restriction === 'field' ? "$anchor {$title['name']}:-$word;zzqx$id" : "$anchor -$word";
    $result = do_search($search, fetchrows: [0, 10]);
    expect(array_column($result['data'], 'ref'))->toBe([$first])->and((int) $result['total'])->toBe(1);
})->with([
    'hidden' => ['hidden'],
    'inactive' => ['inactive'],
    'hook excluded' => ['excluded'],
    'explicit field alternatives' => ['field'],
]);

/**
 * Synthetic test plugin hook: exclude one field from keyword searches.
 *
 * @return array|null The excluded field, or null when the test that sets it is not running
 */
function HookPestSearchRestrictionsAllExcludefieldsfromkeywordsearch(): ?array
{
    $field = $GLOBALS['pest_search_restrictions_excluded_field'] ?? null;
    return $field === null ? null : [$field];
}

/*
 * Regression: the wildcard union previously overwrote the exclusion clause instead of appending to it while
 * still merging both sets of parameters, producing a statement that could not be prepared.
 */
it(
    'binds excluded and hidden fields in every keyword union',
    function (string $search) use (&$fixtures): void {
        $GLOBALS['wildcard_always_applied'] = false;
        $id = generateRandomTestID(8);
        $field = $fixtures->field('Restriction text', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'restrict' . $id, true);
        $hidden = $fixtures->field('Restriction hidden', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'hidden' . $id, true);
        $excluded = $fixtures->field(
            'Restriction excluded',
            0,
            FIELD_TYPE_TEXT_BOX_SINGLE_LINE,
            'excluded' . $id,
            true
        );
        $errors = [];
        expect(update_field($fixtures->resource(1, 0), $field, 'alpha beta', $errors))->toBeTrue();

        $GLOBALS['pest_search_restrictions_excluded_field'] = $excluded;
        $GLOBALS['plugins'][] = 'pestsearchrestrictions';
        unset($GLOBALS['hook_cache']);
        $GLOBALS['userpermissions'] = ['s', 'f*', 'f-' . $hidden];
        $GLOBALS['hidden_fields_cache'] = null;

        $sql = do_search($search, stats_logging: false, returnsql: true);
        expect($sql)->toBeInstanceOf(PreparedStatementQuery::class)
            ->and(count($sql->parameters))->toBe(substr_count($sql->sql, '?') * 2, "placeholders")
            ->and($sql->parameters)->toContainEqual($excluded, $hidden);
    },
)->with([
    'wildcard keyword' => 'alp*',
    // Too short for the stop word pattern: no stop word lookup must run
    'short wildcard keyword' => 'a*',
    'standard keyword' => 'alpha',
    'quoted phrase' => '"alpha beta"',
]);
