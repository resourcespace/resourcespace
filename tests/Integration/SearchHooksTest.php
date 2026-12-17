<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'plugins', 'hook_cache', 'pest_search_hooks', 'userpermissions', 'restype_cache', 'hidden_fields_cache',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * The hooks of a synthetic test plugin. Each acts only while its mode is selected in $GLOBALS['pest_search_hooks'],
 * so the functions are inert outside the test below.
 */

/**
 * Whether the test has selected the given hook.
 *
 * @param string $mode Hook mode
 */
function pestSearchHooksMode(string $mode): bool
{
    return ($GLOBALS['pest_search_hooks']['mode'] ?? '') === $mode;
}

/**
 * Replace a placeholder keyword with an indexed one.
 *
 * @param array  $keywords Keywords of the search
 * @param string $search   Search string
 */
function HookPestSearchHooksAllDosearchmodifykeywords(array $keywords, string $search): ?array
{
    if (!pestSearchHooksMode('keywords')) {
        return null;
    }
    $state = $GLOBALS['pest_search_hooks'];
    return str_replace($state['placeholder'], $state['word'], $keywords);
}

/**
 * Supply the search result instead of running a query.
 *
 * @param mixed $go Paging direction
 */
function HookPestSearchHooksAllAlternativeresults($go): ?array
{
    return pestSearchHooksMode('alternative') ? [['ref' => -709]] : null;
}

/**
 * Limit every search to one row.
 *
 * @param mixed $fetchrows Rows asked for
 */
function HookPestSearchHooksAllModifyfetchrows($fetchrows): ?int
{
    return pestSearchHooksMode('fetchrows') ? 1 : null;
}

/**
 * Add a column to the select list.
 */
function HookPestSearchHooksAllModifyselect(): ?string
{
    return pestSearchHooksMode('select') ? ', 709 AS pest_hook_column' : null;
}

/**
 * A "!pesthooks<ref>" special search returning that one resource.
 *
 * @param string                 $search     Search string
 * @param PreparedStatementQuery $select     Select list
 * @param PreparedStatementQuery $sql_join   Joins
 * @param PreparedStatementQuery $sql_filter Filter
 * @param PreparedStatementQuery $sql        Statement
 */
function HookPestSearchHooksAllAddspecialsearch($search, $select, $sql_join, $sql_filter, $sql): ?PreparedStatementQuery
{
    if (!pestSearchHooksMode('special') || !str_starts_with($search, '!pesthooks')) {
        return null;
    }
    $select->sql = 'DISTINCT r.hit_count score, ' . $select->sql;
    return new PreparedStatementQuery(
        'SELECT [SELECT_SQL] FROM resource r ' . $sql_join->sql . ' WHERE r.ref = ? AND ' . $sql_filter->sql
            . ' [GROUP_BY_SQL] [ORDER_BY_SQL]',
        array_merge(
            $select->parameters,
            $sql_join->parameters,
            ['i', (int) substr($search, strlen('!pesthooks'))],
            $sql_filter->parameters
        )
    );
}

/**
 * Restrict editable-only searches to one resource.
 *
 * @param PreparedStatementQuery $editable_filter Filter built by core
 * @param int                    $userref         Current user
 */
function HookPestSearchHooksAllModifysearcheditable($editable_filter, $userref): ?PreparedStatementQuery
{
    if (!pestSearchHooksMode('editable')) {
        return null;
    }
    return new PreparedStatementQuery('r.ref = ?', ['i', $GLOBALS['pest_search_hooks']['editable_resource']]);
}

/**
 * Record what is about to be returned: the rows, or the structured total/data result.
 *
 * @param array $result  Result about to be returned
 * @param mixed $archive Archive states searched
 */
function HookPestSearchHooksAllBeforereturnresults($result, $archive): void
{
    if (pestSearchHooksMode('before')) {
        $GLOBALS['pest_search_hooks']['before_return'] = isset($result['data'])
            ? 'structured:' . count($result['data'])
            : 'rows:' . count($result);
    }
}

/**
 * Record that a search found nothing.
 */
function HookPestSearchHooksAllZero_search_results(): void
{
    if (pestSearchHooksMode('zero')) {
        $GLOBALS['pest_search_hooks']['zero_results'] = true;
    }
}

it('adjusts the requested page once during custom access checks', function (array $permissions) use (&$fixtures): void {
    $refs = [$fixtures->resource(1, 0), $fixtures->resource(1, 0), $fixtures->resource(1, 0)];
    $GLOBALS['userpermissions'] = ['s', 'f*', ...$permissions];
    $windows = [];
    $page = $GLOBALS['pagename'] ?? '';
    $GLOBALS['hook_cache']["modifyfetchrows|{$page}"] = [
        static function (array $window) use (&$windows): array {
            $windows[] = $window;
            return [$window[0] + 1, $window[1]];
        },
    ];

    $result = do_search(
        '!list' . implode(':', $refs),
        order_by: 'resourceid',
        fetchrows: [0, 1],
        sort: 'asc',
        stats_logging: false,
        exclude_confidential_overrides: true
    );
    expect(array_column($result['data'], 'ref'))->toBe([$refs[1]])
        ->and($result['total'])->toBe(3)
        ->and($windows)->toBe([[0, 1]]);
})->with(['confirmed only' => [[]], 'with candidate probe' => [['g']]]);

it(
    'lets a plugin change the keywords, the query and the results of a search',
    function () use (&$fixtures): void {
        $id = generateRandomTestID(8);
        $word = 'alphahooks' . $id;
        $placeholder = 'zzzhooks' . $id;
        $first = $fixtures->resource(1, 0);
        $second = $fixtures->resource(1, 0);
        $errors = [];
        expect(update_field($first, $GLOBALS['view_title_field'], "{$word} first", $errors))->toBeTrue()
            ->and(update_field($second, $GLOBALS['view_title_field'], "{$word} second", $errors))->toBeTrue();

        $GLOBALS['pest_search_hooks'] = [
            'mode' => '',
            'before_return' => null,
            'zero_results' => false,
            'word' => $word,
            'placeholder' => $placeholder,
            'editable_resource' => $first,
        ];
        $GLOBALS['plugins'][] = 'pestsearchhooks';
        unset($GLOBALS['hook_cache']);

        $mode = static function (string $mode): void {
            $GLOBALS['pest_search_hooks']['mode'] = $mode;
        };
        // An ordinary search, with rows ordered by reference
        $search = static fn (string $search, mixed ...$options): mixed => do_search(
            $search,
            ...['order_by' => 'resourceid', 'sort' => 'asc', 'stats_logging' => false, ...$options]
        );

        // dosearchmodifykeywords: the placeholder keyword finds nothing until the hook replaces it
        $results = $search($placeholder);
        expect(is_array($results) ? $results : [])->toBeEmpty();
        $mode('keywords');
        expect(array_column($search($placeholder), 'ref'))->toEqual([$first, $second]);

        // alternativeresults: the hook's result is returned as it is
        $mode('alternative');
        expect($search($word))->toBe([['ref' => -709]]);

        // modifyfetchrows: the hook's limit applies, with legacy padding to the total
        $mode('fetchrows');
        $results = $search($word);
        expect($results)->toHaveCount(2)->and(array_filter($results, 'is_array'))->toHaveCount(1);

        // modifyselect: the added column is present on every row
        $mode('select');
        $results = $search($word);
        expect($results)->toHaveCount(2)
            ->and(array_map('intval', array_column($results, 'pest_hook_column')))->toBe([709, 709]);

        // addspecialsearch: the plugin's special search runs through the standard result handling
        $mode('special');
        expect(array_column($search("!pesthooks{$second}"), 'ref'))->toEqual([$second]);

        // modifysearcheditable: the hook's filter replaces the editable-only filter
        $mode('editable');
        expect(array_column($search($word, editable_only: true), 'ref'))->toEqual([$first]);

        // beforereturnresults: called with the rows about to be returned
        $mode('before');
        $search($word);
        expect($GLOBALS['pest_search_hooks']['before_return'])->toBe('rows:2');

        // A special search calls the hook with the total/data structure instead of the rows
        $GLOBALS['pest_search_hooks']['before_return'] = null;
        $search("!list{$first}:{$second}");
        expect($GLOBALS['pest_search_hooks']['before_return'])->toBe('structured:2');

        // zero_search_results: called when the query ran and matched nothing
        // (an unknown keyword stops before the query)
        $mode('zero');
        $search($word, archive: '2');
        expect($GLOBALS['pest_search_hooks']['zero_results'])->toBeTrue();
    },
);
