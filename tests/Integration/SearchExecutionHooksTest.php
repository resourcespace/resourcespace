<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'plugins', 'hook_cache', 'pest_search_execution', 'search_all_workflow_states',
        'userpermissions', 'usereditfilter', 'stemming', 'disable_daily_stat',
    ]);
    $GLOBALS['stemming'] = false;
    $GLOBALS['disable_daily_stat'] = false;
    $GLOBALS['pest_search_execution'] = [
        'calls' => [],
        'answer' => null,
        'restriction' => null,
        'target' => 0,
        'alias' => '',
        'word' => '',
    ];
    $GLOBALS['plugins'][] = 'pestsearchexecution';
    unset($GLOBALS['hook_cache']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/**
 * Record a hook call while the synthetic plugin is active.
 *
 * @param string $name Hook name
 *
 * @return void
 */
function pestSearchExecutionCall(string $name): void
{
    $calls = &$GLOBALS['pest_search_execution']['calls'];
    $calls[$name] = ($calls[$name] ?? 0) + 1;
}

/**
 * Replace the test alias with a searchable keyword.
 *
 * @param array  $keywords Parsed keywords
 * @param string $search   Search string
 *
 * @return array Modified keywords
 */
function HookPestSearchExecutionAllDosearchmodifykeywords(array $keywords, string $search): array
{
    pestSearchExecutionCall('keywords');
    $state = $GLOBALS['pest_search_execution'];
    return $state['alias'] === '' ? $keywords : str_replace($state['alias'], $state['word'], $keywords);
}

/**
 * Observe ordering resolution without changing its criteria.
 *
 * @return void
 */
function HookPestSearchExecutionAllModifyorderarray(): void
{
    pestSearchExecutionCall('order');
}

/**
 * Add a column so result loading can be checked on both execution paths.
 *
 * @return string Select fragment
 */
function HookPestSearchExecutionAllModifyselect(): string
{
    pestSearchExecutionCall('select');
    return ', 811 AS execution_hook_column';
}

/**
 * Record the final result hook.
 *
 * @param array $result  Result rows
 * @param mixed $archive Archive states
 *
 * @return void
 */
function HookPestSearchExecutionAllBeforereturnresults(array $result, $archive): void
{
    pestSearchExecutionCall('result');
}

/**
 * Offer the configured answer, or decline to the normal search.
 *
 * @param SearchProviderRequest $request Resolved provider request
 *
 * @return SearchProviderResult|null Configured result, or null to decline
 */
function HookPestSearchExecutionAllSearch_provider(SearchProviderRequest $request): ?SearchProviderResult
{
    pestSearchExecutionCall('provider');
    $GLOBALS['pest_search_execution']['request'] = $request;
    return $GLOBALS['pest_search_execution']['answer'];
}

/**
 * Record the legacy hook reached on fallback, without supplying a result.
 *
 * @return void
 */
function HookPestSearchExecutionAllExternal_search(): void
{
    pestSearchExecutionCall('external');
}

/**
 * Add a restriction through the legacy pipeline hook.
 *
 * @param string                 $search Search string
 * @param PreparedStatementQuery $select Selected columns
 * @param PreparedStatementQuery $join   Joins
 * @param PreparedStatementQuery $filter Filter to modify
 * @param string                 $sql    Legacy SQL argument
 *
 * @return void
 */
function HookPestSearchExecutionAllSearch_pipeline_setup($search, $select, $join, $filter, $sql): void
{
    pestSearchExecutionCall('pipeline');
    if ($GLOBALS['pest_search_execution']['restriction'] === 'pipeline') {
        $filter->sql .= ' AND r.ref = ?';
        array_push($filter->parameters, 'i', $GLOBALS['pest_search_execution']['target']);
    }
}

/**
 * Narrow all-workflow-state searches using the legacy SQL hook.
 *
 * @param PreparedStatementQuery $filter Filter to modify
 *
 * @return void
 */
function HookPestSearchExecutionAllSearch_all_workflow_states_filter(PreparedStatementQuery $filter): void
{
    pestSearchExecutionCall('workflow');
    if ($GLOBALS['pest_search_execution']['restriction'] === 'workflow') {
        $filter->sql .= ($filter->sql === '' ? '' : ' AND ') . 'r.ref = ?';
        array_push($filter->parameters, 'i', $GLOBALS['pest_search_execution']['target']);
    }
}

/**
 * Replace the editable filter with the test's narrower SQL condition.
 *
 * @param PreparedStatementQuery $filter Core editable filter
 * @param int                    $user   Current user
 *
 * @return PreparedStatementQuery|null Replacement filter, or null to keep the original
 */
function HookPestSearchExecutionAllModifysearcheditable($filter, $user): ?PreparedStatementQuery
{
    pestSearchExecutionCall('editable');
    return $GLOBALS['pest_search_execution']['restriction'] === 'editable'
        ? new PreparedStatementQuery('r.ref = ?', ['i', $GLOBALS['pest_search_execution']['target']])
        : null;
}

it('runs shared hooks once and logs keyword usage only on MySQL fallback', function (
    string $answer,
    int|array $window,
    int $result_hooks,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $word = 'executionword' . $id;
    $resource = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue();
    $keyref = resolve_keyword($word, false, true, false);
    expect($keyref)->not->toBeFalse();
    $usage = static fn (): int => (int) ps_value(
        'SELECT SUM(`count`) AS value FROM daily_stat WHERE activity_type = ? AND object_ref = ?',
        ['s', 'Keyword usage', 'i', $keyref],
        0
    );
    $before = $usage();
    $state = &$GLOBALS['pest_search_execution'];
    $state['word'] = $word;
    $state['alias'] = 'zzqxalias' . $id;
    $state['answer'] = match ($answer) {
        'matches' => new SearchProviderResult([$resource], 1),
        'empty' => new SearchProviderResult([], 0),
        default => null,
    };
    $result = do_search($state['alias'], fetchrows: $window);
    $rows = is_array($window) ? $result['data'] : $result;
    expect(array_column($rows, 'ref'))->toBe($answer === 'empty' ? [] : [$resource]);
    if ($rows !== []) {
        expect((int) $rows[0]['execution_hook_column'])->toBe(811);
    }
    if (is_array($window)) {
        expect((int) $result['total'])->toBe($answer === 'empty' ? 0 : 1);
    }
    $calls = $state['calls'];
    foreach (['keywords', 'order', 'select', 'pipeline', 'provider'] as $name) {
        expect($calls[$name] ?? 0)->toBe(1, $name);
    }
    expect($calls['external'] ?? 0)->toBe($answer === 'decline' ? 1 : 0)
        ->and($calls['result'] ?? 0)->toBe($result_hooks)
        ->and($state['request']->keywords[0]->text)->toBe($word)
        ->and($usage() - $before)->toBe($answer === 'decline' ? 1 : 0);
})->with([
    'provider rows' => ['matches', -1, 1],
    'fallback rows' => ['decline', -1, 1],
    'provider empty answer is final' => ['empty', -1, 0],
    'provider page' => ['matches', [0, 10], 0],
    'fallback page' => ['decline', [0, 10], 0],
]);

it('enforces SQL hook restrictions on standard and provider rows', function (
    string $restriction,
    bool $provider_answers,
) use (&$fixtures): void {
    $word = 'sqlhook' . generateRandomTestID(16);
    $target = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    $errors = [];
    foreach ([$target, $other] as $resource) {
        expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue();
    }
    $state = &$GLOBALS['pest_search_execution'];
    $state['restriction'] = $restriction;
    $state['target'] = $target;
    $state['answer'] = $provider_answers ? new SearchProviderResult([$other, $target], 2) : null;
    $GLOBALS['search_all_workflow_states'] = $restriction === 'workflow';
    $GLOBALS['usereditfilter'] = '';
    // A non-administrator exercises the editable hook, which is not called for an administrator.
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0'];
    $result = do_search($word, fetchrows: [0, 10], editable_only: $restriction === 'editable');
    expect(array_column($result['data'], 'ref'))->toBe([$target])
        ->and($state['calls'][$restriction])->toBe(1)
        ->and($state['calls']['provider'] ?? 0)->toBe(0)
        ->and((int) $result['total'])->toBe(1);
    // SQL-only hook effects force MySQL execution before a provider can report a page or total.
})->with([
    'pipeline on MySQL' => ['pipeline', false],
    'pipeline on provider' => ['pipeline', true],
    'workflow on MySQL' => ['workflow', false],
    'workflow on provider' => ['workflow', true],
    'editable on MySQL' => ['editable', false],
    'editable on provider' => ['editable', true],
]);
