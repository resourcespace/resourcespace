<?php

declare(strict_types=1);

use Montala\ResourceSpace\SearchPlan;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'plugins', 'hook_cache', 'pest_search_plan', 'userpermissions', 'hidden_fields_cache',
        'usersearchfilter', 'usereditfilter', 'userderestrictfilter', 'data_joins', 'sort_fields',
        'stemming', 'open_access_for_contributor', 'custom_access_overrides_search_filter', 'heightmin',
        'edit_access_for_contributor', 'edit_only_own_contributions', 'additional_archive_states',
        'category_tree_search_use_and_logic', 'related_keywords_cache', 'resolve_keyword_cache',
        'config_show_performance_footer', 'query_cache_enabled', 'querylog', 'config_search_for_number',
    ]);
    $GLOBALS['usersearchfilter'] = '';
    $GLOBALS['usereditfilter'] = '';
    $GLOBALS['userderestrictfilter'] = '';
    $GLOBALS['stemming'] = false;
    $GLOBALS['pest_search_plan'] = [
        'request' => null,
        'answer' => null,
        'excluded' => [],
        'condition' => null,
        'order' => null,
        'permissions' => null,
        'calls' => [],
        'select' => false,
        'other condition' => null,
        'other order' => null,
    ];
    $GLOBALS['plugins'][] = 'pestsearchplan';
    unset($GLOBALS['hook_cache']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/**
 * Record a decision hook without altering its arguments.
 *
 * @param string $name Hook name
 *
 * @return void
 */
function pestSearchPlanCall(string $name): void
{
    $calls = &$GLOBALS['pest_search_plan']['calls'];
    $calls[$name] = ($calls[$name] ?? 0) + 1;
}

/**
 * Supply field exclusions to both execution paths.
 *
 * @return array Excluded field references
 */
function HookPestSearchPlanAllExcludefieldsfromkeywordsearch(): array
{
    pestSearchPlanCall('fields');
    return $GLOBALS['pest_search_plan']['excluded'];
}

/**
 * Modify permissions before the context is captured.
 *
 * @return array|null Replacement permissions, or no change
 */
function HookPestSearchPlanAllModifyuserpermissions(): ?array
{
    pestSearchPlanCall('permissions');
    return $GLOBALS['pest_search_plan']['permissions'];
}

/**
 * Observe saved filter resolution without changing its rules.
 *
 * @return void
 */
function HookPestSearchPlanAllModifysearchfilterrules(): void
{
    pestSearchPlanCall('saved filter');
}

/**
 * Supply a structured resource constraint.
 *
 * @param ArrayObject $conditions Conditions to append to
 *
 * @return void
 */
function HookPestSearchPlanAllSearch_conditions(ArrayObject $conditions): void
{
    pestSearchPlanCall('condition');
    $condition = $GLOBALS['pest_search_plan']['condition'];
    if ($condition !== null) {
        $conditions[] = $condition;
    }
}

/**
 * Supply structured ordering criteria.
 *
 * @param ArrayObject $criteria Resolved order to modify
 *
 * @return void
 */
function HookPestSearchPlanAllSearch_order_criteria(ArrayObject $criteria): void
{
    pestSearchPlanCall('order');
    $order = $GLOBALS['pest_search_plan']['order'];
    if ($order !== null) {
        $criteria->exchangeArray($order);
    }
}

/**
 * Capture the resolved request and optionally answer it.
 *
 * @param SearchProviderRequest $request Provider request
 *
 * @return SearchProviderResult|null Configured answer, or decline to MySQL
 */
function HookPestSearchPlanAllSearch_provider(SearchProviderRequest $request): ?SearchProviderResult
{
    pestSearchPlanCall('provider');
    $GLOBALS['pest_search_plan']['request'] = $request;
    return $GLOBALS['pest_search_plan']['answer'];
}

/**
 * Register an executor without executing it during provider selection.
 *
 * @return Closure|null Executor, or no selection
 */
function HookPestSearchPlanAllSearch_provider_select(): ?Closure
{
    if (!$GLOBALS['pest_search_plan']['select']) {
        return null;
    }
    pestSearchPlanCall('select');
    return static function (SearchProviderRequest $request): SearchProviderResult {
        pestSearchPlanCall('first executor');
        return $GLOBALS['pest_search_plan']['answer'];
    };
}

/**
 * Register a second executor to verify that selection does not execute discarded searches.
 *
 * @return Closure|null Executor, or no selection
 */
function HookPestSearchPlanOtherAllSearch_provider_select(): ?Closure
{
    if (!$GLOBALS['pest_search_plan']['select']) {
        return null;
    }
    pestSearchPlanCall('select');
    return static function (SearchProviderRequest $request): SearchProviderResult {
        pestSearchPlanCall('second executor');
        return $GLOBALS['pest_search_plan']['answer'];
    };
}

/**
 * Append a second plugin's constraint without replacing another plugin's condition.
 *
 * @param ArrayObject $conditions Resolved conditions to append to
 *
 * @return void
 */
function HookPestSearchPlanOtherAllSearch_conditions(ArrayObject $conditions): void
{
    $condition = $GLOBALS['pest_search_plan']['other condition'];
    if ($condition !== null) {
        $conditions[] = $condition;
    }
}

/**
 * Extend the ordering established by the preceding plugin.
 *
 * @param ArrayObject $criteria Resolved criteria
 *
 * @return void
 */
function HookPestSearchPlanOtherAllSearch_order_criteria(ArrayObject $criteria): void
{
    $order = $GLOBALS['pest_search_plan']['other order'];
    if ($order !== null) {
        $criteria[] = $order;
    }
}

it('shares field exclusions and permission decisions across provider and fallback', function (
    bool $provider,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $fields = [];
    foreach (['visible', 'hidden', 'excluded', 'inactive'] as $name) {
        $fields[$name] = $fixtures->field($name, 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name . $id, true);
    }
    $columns = array_intersect_key(get_resource_type_field_columns(), ['active' => true]);
    expect(save_resource_type_field($fields['inactive'], $columns, ['active' => 0]))->toBeTrue();
    $resource = $fixtures->resource(1, 0);
    $word = 'planword' . $id;
    $tail = 'plantail' . $id;
    $errors = [];
    expect(update_field($resource, $fields['visible'], "$word $tail", $errors))->toBeTrue();
    $state = &$GLOBALS['pest_search_plan'];
    $state['excluded'] = [$fields['excluded']];
    $state['permissions'] = ['s', 'g', 'f*', 'f-' . $fields['hidden']];
    $state['answer'] = $provider ? new SearchProviderResult([$resource], 1) : null;
    $GLOBALS['hidden_fields_cache'] = null;
    $result = do_search("$word $tail", fetchrows: [0, 10]);
    $plan = $state['request']->plan;
    expect($plan)->toBeInstanceOf(SearchPlan::class)
        ->and($plan->searchable_fields)->toContain($fields['visible'])
        ->not->toContain($fields['hidden'], $fields['excluded'], $fields['inactive'])
        ->and($plan->ctx->sees_all_access)->toBeFalse()
        ->and(array_column($result['data'], 'ref'))->toBe([$resource]);
    foreach (['fields', 'permissions', 'condition', 'order', 'provider'] as $name) {
        expect($state['calls'][$name])->toBe(1, $name);
    }
    expect($plan->relations['user_access']['where']['all'][1])->toBe(search_condition_group('any', [
        search_condition('user_expires', 'is_null'),
        search_condition('user_expires', 'after_now'),
    ]));
})->with([
    'provider' => [true],
    'MySQL fallback' => [false],
]);

it('enforces structured hook conditions and ordering before counting and paging', function (
    bool $provider,
) use (&$fixtures): void {
    $word = 'planhook' . generateRandomTestID(16);
    $resources = [$fixtures->resource(1, 0), $fixtures->resource(1, 0), $fixtures->resource(1, 0)];
    $errors = [];
    foreach ($resources as $resource) {
        expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue();
    }
    $condition = search_condition('ref', 'in', [$resources[0], $resources[2]]);
    $order = [['field' => 'resourceid', 'direction' => 'desc']];
    $state = &$GLOBALS['pest_search_plan'];
    $state['condition'] = $condition;
    $state['order'] = $order;
    $state['answer'] = $provider ? new SearchProviderResult([$resources[2]], 2) : null;
    $result = do_search($word, fetchrows: [0, 1]);
    expect(array_column($result['data'], 'ref'))->toBe([$resources[2]])
        ->and((int) $result['total'])->toBe(2)
        ->and($state['request']->plan->filter['all'])->toContainEqual($condition)
        ->and($state['request']->plan->order)->toBe($order);
})->with([
    'provider' => [true],
    'MySQL fallback' => [false],
]);

it('supplies resolved metadata comparison and reference tie-breaking', function (
    bool $numeric,
    string $comparison,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $field = $fixtures->field('Plan sort', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'plansort' . $id);
    $columns = array_intersect_key(get_resource_type_field_columns(), ['sort_method' => true]);
    expect(save_resource_type_field(
        $field,
        $columns,
        ['sort_method' => 0, 'field_constraint' => $numeric ? 1 : 0]
    ))->toBeTrue();
    $GLOBALS['data_joins'][] = $field;
    $GLOBALS['sort_fields'][] = $field;
    do_search('zzqx' . $id, order_by: 'field' . $field, sort: 'asc', fetchrows: [0, 10]);
    $plan = $GLOBALS['pest_search_plan']['request']->plan;
    expect($plan->order)->toBe([
        ['field' => 'metadata', 'ref' => $field, 'direction' => 'asc', 'comparison' => $comparison],
        ['field' => 'resourceid', 'direction' => 'asc'],
    ]);
})->with([
    'numeric' => [true, 'numeric'],
    'text' => [false, 'text'],
]);

it('expands saved filter rules and contributor exceptions into the plan', function () use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $field = $fixtures->field('Plan options', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $field, 'Plan allowed ' . $id, null, 10);
    expect($node)->toBeInt();
    $filter = save_filter(0, 'Plan filter ' . $id, (string) RS_FILTER_ALL);
    expect($filter)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_filter($filter));
    expect(save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]))->toBeInt();
    $GLOBALS['usersearchfilter'] = $filter;
    $GLOBALS['open_access_for_contributor'] = true;
    $GLOBALS['custom_access_overrides_search_filter'] = false;
    do_search('zzqx' . $id, fetchrows: [0, 10]);
    $plan = $GLOBALS['pest_search_plan']['request']->plan;
    expect($plan->filter['all'])->toContainEqual(search_condition_group('any', [
        search_condition_group('all', [search_condition_group('all', [search_condition('nodes', 'in', [$node])])]),
        search_condition('created_by', 'equals', $GLOBALS['userref']),
    ]));
});

it('exposes both conditions of a mixed saved filter rule to search providers', function (
    int $condition,
    string $rules_operator,
    string $rule_operator,
    string $required_operator,
    string $forbidden_operator,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $field = $fixtures->field('Mixed plan options ' . $id, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $required = set_node(null, $field, 'Required ' . $id, null, 10);
    $forbidden = set_node(null, $field, 'Forbidden ' . $id, null, 20);
    expect($required)->toBeInt()->and($forbidden)->toBeInt();
    $filter = save_filter(0, 'Mixed plan filter ' . $id, (string) $condition);
    expect($filter)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_filter($filter));
    expect(save_filter_rule(0, $filter, [
        [RS_FILTER_NODE_IN, [$required]],
        [RS_FILTER_NODE_NOT_IN, [$forbidden]],
    ]))->toBeInt();
    $GLOBALS['usersearchfilter'] = $filter;
    $GLOBALS['open_access_for_contributor'] = false;
    $GLOBALS['custom_access_overrides_search_filter'] = false;

    do_search('zzqx' . $id, fetchrows: [0, 10], stats_logging: false);
    $request = $GLOBALS['pest_search_plan']['request'];
    expect($request)->toBeInstanceOf(SearchProviderRequest::class)
        ->and($request->plan->filter['all'])->toContainEqual(search_condition_group($rules_operator, [
            search_condition_group($rule_operator, [
                search_condition('nodes', $required_operator, [$required]),
                search_condition('nodes', $forbidden_operator, [$forbidden]),
            ]),
        ]));
})->with([
    'ALL requires both conditions' => [RS_FILTER_ALL, 'all', 'all', 'in', 'not_in'],
    'ANY still requires both conditions within a rule' => [RS_FILTER_ANY, 'any', 'all', 'in', 'not_in'],
    'NONE negates the complete rule' => [RS_FILTER_NONE, 'all', 'any', 'not_in', 'in'],
]);

it('shares fixed-list grouping and explicit exclusions with the native fallback', function (
    bool $require_all,
) use (&$fixtures): void {
    $GLOBALS['category_tree_search_use_and_logic'] = $require_all;
    $name = 'planoptions' . generateRandomTestID(8);
    $field = $fixtures->field('Plan options', 0, FIELD_TYPE_CHECK_BOX_LIST, $name, true);
    $red = set_node(null, $field, 'Red', null, 10);
    $blue = set_node(null, $field, 'Blue', null, 20);
    $excluded = set_node(null, $field, 'Excluded', null, 30);
    $one = $fixtures->resource(1, 0);
    $both = $fixtures->resource(1, 0);
    $blocked = $fixtures->resource(1, 0);
    add_resource_nodes($one, [$red]);
    add_resource_nodes($both, [$red, $blue]);
    add_resource_nodes($blocked, [$red, $blue, $excluded]);

    $result = do_search("$name:Red;Blue @@!{$excluded}", fetchrows: [0, 10], stats_logging: false);
    $groups = $require_all
        ? [search_condition('nodes', 'in', [$red]), search_condition('nodes', 'in', [$blue])]
        : [search_condition('nodes', 'in', [$red, $blue])];
    $groups[] = search_condition('nodes', 'not_in', [$excluded]);
    expect($GLOBALS['pest_search_plan']['request']->plan->terms)->toBe(search_condition_group('all', $groups))
        ->and(array_column($result['data'], 'ref'))->toEqualCanonicalizing($require_all ? [$both] : [$one, $both]);
})->with([
    'either option' => [false],
    'both options' => [true],
]);

it('shares related stems without expanding individual alternatives', function () use (&$fixtures): void {
    $GLOBALS['stemming'] = true;
    $name = 'planwords' . generateRandomTestID(8);
    $field = $fixtures->field('Plan words', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $direct = $fixtures->resource(1, 0);
    $related = $fixtures->resource(1, 0);
    expect(update_field($direct, $field, 'glimberings'))->toBeTrue()
        ->and(update_field($related, $field, 'snorflings'))->toBeTrue();
    save_related_keywords('glimberings', 'snorflings');
    $fixtures->onCleanup(static fn () => save_related_keywords('glimberings', ''));
    $GLOBALS['related_keywords_cache'] = [];

    $result = do_search("$name:glimberings", fetchrows: [0, 10], stats_logging: false);
    $leaf = $GLOBALS['pest_search_plan']['request']->plan->terms['all'][0]['all'][0];
    expect($leaf['keyword']->field['ref'])->toBe($field)
        ->and($leaf['indexed_terms'])->toBe(['glimber', 'glimberings'])
        ->and($leaf['related_terms'])->toBe(['snorfl'])
        ->and(array_column($result['data'], 'ref'))->toEqualCanonicalizing([$direct, $related]);

    $result = do_search("$name:glimberings;zzqxmissing", fetchrows: [0, 10], stats_logging: false);
    $leaf = $GLOBALS['pest_search_plan']['request']->plan->terms['all'][0]['any'][0];
    expect($leaf['keyword']->form->alternatives)->toBe(['glimberings', 'zzqxmissing'])
        ->and($leaf['indexed_terms'])->toBe(['glimber', 'glimberings'])
        ->and($leaf['related_terms'])->toBe([])
        ->and(array_column($result['data'], 'ref'))->toBe([$direct]);

    $result = do_search("$name:snorflings -glimberings", fetchrows: [0, 10], stats_logging: false);
    $omitted = $GLOBALS['pest_search_plan']['request']->plan->terms['all'][0];
    expect($omitted['keyword']->form->omit)->toBeTrue()
        ->and($omitted['indexed_terms'])->toBe(['glimber', 'glimberings'])
        ->and($omitted['related_terms'])->toBe([])
        ->and(array_column($result['data'], 'ref'))->toBe([$related]);
});

it('keeps field scope on each part of a split keyword', function () use (&$fixtures): void {
    $name = 'planparts' . generateRandomTestID(8);
    $field = $fixtures->field('Plan parts', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $resource = $fixtures->resource(1, 0);
    expect(update_field($resource, $field, 'planleft planright'))->toBeTrue();

    $result = do_search("$name:planleft\u{2019}planright", fetchrows: [0, 10], stats_logging: false);
    $leaves = $GLOBALS['pest_search_plan']['request']->plan->terms['all'][0]['all'];
    expect(array_column($leaves, 'indexed_terms'))->toBe([['planleft'], ['planright']])
        ->and($leaves[0]['keyword']->field['ref'])->toBe($field)
        ->and($leaves[1]['keyword']->field['ref'])->toBe($field)
        ->and(array_column($result['data'], 'ref'))->toBe([$resource]);
});

it('loads the searchable field list only for an eligible provider', function (
    bool $provider,
    string $search,
    array $options,
    bool $expected,
): void {
    if (!$provider) {
        $GLOBALS['plugins'] = [];
        unset($GLOBALS['hook_cache']);
    }
    $GLOBALS['config_search_for_number'] = true;
    $GLOBALS['config_show_performance_footer'] = true;
    $GLOBALS['query_cache_enabled'] = false;
    $GLOBALS['querylog'] = [];
    do_search($search, ...($options + ['fetchrows' => [0, 10], 'stats_logging' => false]));
    expect(isset($GLOBALS['querylog']['SELECT ref AS value FROM resource_type_field']))->toBe($expected)
        ->and($GLOBALS['pest_search_plan']['request'] !== null)->toBe($expected);
})->with([
    'eligible provider' => [true, 'zzqxplan', [], true],
    'no provider' => [false, 'zzqxplan', [], false],
    'SQL requested' => [true, 'zzqxplan', ['returnsql' => true], false],
    'disk usage' => [true, 'zzqxplan', ['return_disk_usage' => true], false],
    'resource number' => [true, '1234567', [], false],
    'nothing can match' => [true, 'and;the', [], false],
    'native special search' => [true, '!last10', [], false],
    'no special provider' => [true, '!list1:2', [], false],
]);

it('groups alternatives once for external adapters and MySQL', function (): void {
    $id = generateRandomTestID(16);
    do_search("first$id;second$id third$id;fourth$id fifth$id", fetchrows: [0, 10]);
    $plan = $GLOBALS['pest_search_plan']['request']->plan;
    $groups = $plan->terms['all'];
    expect(array_keys($groups[0]))->toBe(['any'])
        ->and($groups[0]['any'])->toHaveCount(2)
        ->and(array_keys($groups[1]))->toBe(['all'])
        ->and($groups[1]['all'])->toHaveCount(1);
});

it('preserves native grouping around alternative keywords in the provider plan', function (
    string $search,
    array $expected_groups,
    array $indexes,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $collection = $fixtures->collection($GLOBALS['userref'], 'Plan grouping ' . $id);
    $field_name = 'optional' . $id;
    $field = $fixtures->field('Optional value', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $field_name, true);
    $words = ['red' => "red$id", 'blue' => "blue$id", 'cat' => "cat$id", 'dog' => "dog$id", 'green' => "green$id"];
    $resources = [];
    foreach (['red cat', 'blue', 'dog', 'blue dog green'] as $title) {
        $resource = $fixtures->resource(1, 0);
        expect(update_field($resource, $GLOBALS['view_title_field'], strtr($title, $words)))->toBeTrue()
            ->and(add_resource_to_collection($resource, $collection))->toBeTrue();
        $resources[] = $resource;
    }
    expect(update_field($resources[3], $field, 'filled' . $id))->toBeTrue();

    // The provider records the plan and declines, so the same call also exercises native matching.
    $result = do_search(
        strtr($search, $words + ['!empty' => '!empty' . $field, '{field}' => $field_name]),
        fetchrows: [0, 10],
        stats_logging: false,
        resource_collection: $collection
    );
    $expected = array_map(static fn (int $index): int => $resources[$index], $indexes);
    expect(array_column($result['data'], 'ref'))->toEqualCanonicalizing($expected)
        ->and((int) $result['total'])->toBe(count($expected));

    // Compare the grouping of input positions independently of the indexed spellings.
    $terms = $GLOBALS['pest_search_plan']['request']->plan->terms;
    expect(array_keys($terms))->toBe(['all']);
    $groups = [];
    foreach ($terms['all'] as $group) {
        if (isset($group['keyword'])) {
            $groups[] = $group['keyword']->index;
            continue;
        }
        $operator = array_key_first($group);
        $groups[] = [$operator => array_column(array_column($group[$operator], 'keyword'), 'index')];
    }
    expect($groups)->toBe($expected_groups);
})->with([
    'empty field separates alternatives' => [
        'red;blue !empty cat;dog', [['any' => [0]], ['all' => [1]], ['any' => [2]]], [0],
    ],
    'consecutive alternatives share a group' => [
        'red;blue cat;dog', [['any' => [0, 1]]], [0, 1, 2, 3],
    ],
    'ignored phrase between alternatives' => [
        'red;blue "the" cat;dog', [['any' => [0, 2]]], [0, 1, 2, 3],
    ],
    'ignored negated phrase between alternatives' => [
        'red;blue -"and the" cat;dog', [['any' => [0, 2]]], [0, 1, 2, 3],
    ],
    'ignored field phrase between alternatives' => [
        'red;blue "{field}:the" cat;dog', [['any' => [0, 2]]], [0, 1, 2, 3],
    ],
    'partly indexed phrase between alternatives' => [
        'red;blue "green and" cat;dog', [['any' => [0]], ['all' => [1]], ['any' => [2]]], [3],
    ],
    'omission filters the combined alternatives' => [
        'red;blue -green cat;dog', [1, ['any' => [0, 2]]], [0, 1, 2],
    ],
    'empty field follows alternatives' => [
        'red;blue !empty', [['any' => [0]], ['all' => [1]]], [0, 1],
    ],
    'empty field alone' => [
        '!empty', [['all' => [0]]], [0, 1, 2],
    ],
]);

it('exposes forced type access over XE restrictions to search providers', function (
    array $permissions,
    array $type_conditions,
): void {
    $GLOBALS['userpermissions'] = [
        's', 'f*', 'v', 't', 'e-2', 'e-1', 'e0', 'e1', 'e2', 'e3', ...$permissions,
    ];
    $GLOBALS['hidden_fields_cache'] = null;
    $GLOBALS['edit_access_for_contributor'] = false;
    $GLOBALS['edit_only_own_contributions'] = false;
    $GLOBALS['additional_archive_states'] = [];

    do_search('zzqx' . generateRandomTestID(16), editable_only: true, fetchrows: [0, 10], stats_logging: false);
    $request = $GLOBALS['pest_search_plan']['request'];
    $expected = array_map(
        static fn (array $condition): array => search_condition('resource_type', $condition[0], $condition[1]),
        $type_conditions
    );
    expect($request)->toBeInstanceOf(SearchProviderRequest::class)
        ->and($request->plan->filter['all'])->toContainEqual(search_condition_group('all', $expected));
})->with([
    'force removes only its explicit type block' => [['ert1', 'XE1', 'XE2'], [['not_in', [2]]]],
    'force populates an empty allowlist' => [['ert1', 'XE'], [['in', [1]]]],
    'explicit block still wins without force' => [['XE', 'XE-1', 'XE1'], [['in', [1]], ['not_in', [1]]]],
    'ordinary allowlist remains available' => [['XE', 'XE-1'], [['in', [1]]]],
]);

it('keeps database-specific fulltext quoting out of provider terms', function (): void {
    do_search('"' . FULLTEXT_SEARCH_PREFIX . ':alpha@beta"', fetchrows: [0, 10]);
    $plan = $GLOBALS['pest_search_plan']['request']->plan;
    $keyword = $plan->terms['all'][0]['all'][0]['keyword'];
    expect($keyword->kind)->toBe(KeywordKind::Fulltext)->and($keyword->text)->toBe('alpha@beta');
});

it('exposes the contributor exception for an empty type allowlist to search providers', function (
    bool $contributor,
): void {
    $GLOBALS['userpermissions'] = ['s', 'f*', 'v', 't', 'e-2', 'e-1', 'e0', 'e1', 'e2', 'e3', 'XE'];
    $GLOBALS['hidden_fields_cache'] = null;
    $GLOBALS['edit_access_for_contributor'] = $contributor;
    $GLOBALS['edit_only_own_contributions'] = false;
    $GLOBALS['additional_archive_states'] = [];

    do_search('zzqx' . generateRandomTestID(16), editable_only: true, fetchrows: [0, 10], stats_logging: false);
    $request = $GLOBALS['pest_search_plan']['request'];
    $types = search_condition('resource_type', 'in', []);
    $condition = $contributor
        ? search_condition_group('any', [$types, search_condition('created_by', 'equals', $GLOBALS['userref'])])
        : $types;
    expect($request)->toBeInstanceOf(SearchProviderRequest::class)
        ->and($request->plan->filter['all'])->toContainEqual(search_condition_group('all', [$condition]));
})->with([
    'enabled permits own resources' => [true],
    'disabled retains the empty allowlist restriction' => [false],
]);

it('exposes saved edit filter exceptions without changing the shared search filter', function (
    bool $contributor,
    array $permissions,
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $field = $fixtures->field('Edit exception plan ' . $id, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $field, 'Allowed ' . $id, null, 10);
    expect($node)->toBeInt();
    $filter = save_filter(0, 'Edit exception plan ' . $id, (string) RS_FILTER_ALL);
    expect($filter)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_filter($filter));
    expect(save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]))->toBeInt();
    $GLOBALS['userpermissions'] = [
        's', 'f*', 'v', 't', 'e-2', 'e-1', 'e0', 'e1', 'e2', 'e3', ...$permissions,
    ];
    $GLOBALS['hidden_fields_cache'] = null;
    $GLOBALS['usersearchfilter'] = $filter;
    $GLOBALS['usereditfilter'] = $filter;
    $GLOBALS['open_access_for_contributor'] = false;
    $GLOBALS['custom_access_overrides_search_filter'] = false;
    $GLOBALS['edit_access_for_contributor'] = $contributor;
    do_search('zzqx' . $id, archive: '-1,0', editable_only: true, fetchrows: [0, 10], stats_logging: false);

    $request = $GLOBALS['pest_search_plan']['request'];
    expect($request)->toBeInstanceOf(SearchProviderRequest::class);
    $filter_condition = search_condition_group('all', [
        search_condition_group('all', [search_condition('nodes', 'in', [$node])]),
    ]);
    $exceptions = [$filter_condition];
    if ($contributor) {
        $exceptions[] = search_condition('created_by', 'equals', $GLOBALS['userref']);
    } else {
        if ($permissions !== []) {
            $exceptions[] = search_condition('resource_type', 'in', [1]);
        }
        $exceptions[] = search_condition_group('all', [
            search_condition('archive', 'less', 0),
            search_condition('created_by', 'equals', $GLOBALS['userref']),
        ]);
    }
    expect($request->plan->filter['all'])->toContainEqual(
        $filter_condition,
        search_condition_group('any', $exceptions)
    )->and($GLOBALS['pest_search_plan']['calls']['saved filter'])->toBe(1);
})->with([
    'contributor' => [true, []],
    'forced type and own pending' => [false, ['ert1']],
    'own pending' => [false, []],
]);

it('resolves a shared search and edit filter only once per query', function () use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $field = $fixtures->field('Shared plan filter', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $field, 'Shared plan option ' . $id, null, 10);
    expect($node)->toBeInt();
    $filter = save_filter(0, 'Shared plan filter ' . $id, (string) RS_FILTER_ALL);
    expect($filter)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_filter($filter));
    expect(save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]))->toBeInt();
    $GLOBALS['usersearchfilter'] = $filter;
    $GLOBALS['usereditfilter'] = $filter;
    $GLOBALS['pest_search_plan']['calls'] = [];
    do_search('zzqx' . $id, editable_only: true, fetchrows: [0, 10]);
    expect($GLOBALS['pest_search_plan']['calls']['saved filter'])->toBe(1);
});

it('keeps native effective-access searches out of external executors', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    $word = 'nativeaccess' . generateRandomTestID(16);
    $errors = [];
    expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue();
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $GLOBALS['hidden_fields_cache'] = null;
    $state = &$GLOBALS['pest_search_plan'];
    $state['select'] = true;
    $state['answer'] = new SearchProviderResult([$resource], 1);

    $result = do_search($word, fetchrows: [0, 10], stats_logging: false, exclude_confidential_overrides: true);
    expect(array_column($result['data'], 'ref'))->toBe([$resource])
        ->and((int) $result['total'])->toBe(1)
        ->and($state['calls']['select'] ?? 0)->toBe(0)
        ->and($state['request'])->toBeNull();
});

it('selects one external executor before running any provider search', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    $state = &$GLOBALS['pest_search_plan'];
    $state['select'] = true;
    $state['answer'] = new SearchProviderResult([$resource], 1);
    $GLOBALS['plugins'][] = 'pestsearchplanother';
    unset($GLOBALS['hook_cache']);
    $result = do_search('zzqx' . generateRandomTestID(16), fetchrows: [0, 10]);
    expect(array_column($result['data'], 'ref'))->toBe([$resource])
        ->and($state['calls']['select'])->toBe(2)
        ->and($state['calls']['first executor'] ?? 0)->toBe(0)
        ->and($state['calls']['second executor'])->toBe(1)
        ->and($state['calls']['provider'] ?? 0)->toBe(0);
});

it('retains conditions and ordering contributed by more than one plugin', function () use (&$fixtures): void {
    $word = 'planplugins' . generateRandomTestID(16);
    $resources = [$fixtures->resource(1, 0), $fixtures->resource(1, 0), $fixtures->resource(2, 0)];
    $errors = [];
    foreach ($resources as $resource) {
        expect(update_field($resource, $GLOBALS['view_title_field'], $word, $errors))->toBeTrue();
    }
    $state = &$GLOBALS['pest_search_plan'];
    $state['condition'] = search_condition('ref', 'not_in', [$resources[1]]);
    $state['other condition'] = search_condition('resource_type', 'equals', 1);
    $state['order'] = [['field' => 'rating', 'direction' => 'desc']];
    $state['other order'] = ['field' => 'resourceid', 'direction' => 'asc'];
    $GLOBALS['plugins'][] = 'pestsearchplanother';
    unset($GLOBALS['hook_cache']);
    $result = do_search($word, fetchrows: [0, 10]);
    expect(array_column($result['data'], 'ref'))->toBe([$resources[0]])
        ->and((int) $result['total'])->toBe(1)
        ->and($state['request']->plan->filter['all'])->toContainEqual(
            $state['condition'],
            $state['other condition']
        )
        ->and($state['request']->plan->order)->toBe([...$state['order'], $state['other order']]);
});

/**
 * Mark test resources as having a file outside the filestore.
 *
 * @param int[] $resources Resource references owned by the test fixture.
 *
 * @return void
 */
function pestSearchPlanExternalFiles(array $resources): void
{
    foreach ($resources as $ref) {
        ps_query('UPDATE resource SET file_path = ? WHERE ref = ?', ['s', "pest-external-{$ref}.jpg", 'i', $ref]);
    }
}

it('retains plugin conditions when special searches replace core filters', function (
    bool $noningested,
) use (&$fixtures): void {
    $allowed = $fixtures->resource(1, 0);
    $excluded = $fixtures->resource(1, 0);
    $other_type = $fixtures->resource(2, 0);
    $outside = $fixtures->resource(1, 2);
    $resources = [$allowed, $excluded, $other_type, $outside];
    if ($noningested) {
        pestSearchPlanExternalFiles([$allowed, $excluded, $other_type]);
        $search = '!noningested';
    } else {
        // The contributor exception still allows the user's own type 1 resources in the requested state.
        $GLOBALS['open_access_for_contributor'] = true;
        $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'T1'];
        $search = '!contributions' . $GLOBALS['userref'];
    }

    $GLOBALS['plugins'][] = 'pestsearchplanother';
    unset($GLOBALS['hook_cache']);
    $state = &$GLOBALS['pest_search_plan'];
    $state['condition'] = search_condition_group('all', [
        search_condition('ref', 'in', $resources),
        search_condition('ref', 'not_equals', $excluded),
    ]);
    $state['other condition'] = search_condition('resource_type', 'equals', 1);
    $page = do_search($search, fetchrows: [0, 1], stats_logging: false);
    expect($state['calls']['condition'])->toBe(1)
        ->and(array_column($page['data'], 'ref'))->toBe([$allowed])
        ->and((int) $page['total'])->toBe(1);
    $refs = do_search($search, stats_logging: false, return_refs_only: true);
    expect(array_column($refs, 'ref'))->toBe([$allowed])
        ->and($state['calls']['condition'])->toBe(2);
})->with(['own contributions' => [false], 'non-ingested files' => [true]]);

it('resolves joins for nested plugin conditions across search modes', function (
    string $mode,
) use (&$fixtures): void {
    $tall = $fixtures->resource(1, 0);
    $granted = $fixtures->resource(1, 0);
    $excluded = $fixtures->resource(1, 0);
    $resources = [$tall, $granted, $excluded];
    $GLOBALS['heightmin'] = '';
    $expected = [$tall, $granted];
    ps_query('INSERT INTO resource_dimensions (resource, height) VALUES (?, ?)', ['i', $tall, 'i', 1200]);
    ps_query(
        'INSERT INTO resource_dimensions (resource, height, preview_size) VALUES (?, ?, ?)',
        ['i', $excluded, 'i', 1200, 's', 'scr']
    );
    expect(open_access_to_user($GLOBALS['userref'], $granted, ''))->toBeTrue()
        ->and(open_access_to_group($GLOBALS['usergroup'], $granted, ''))->toBeTrue();
    if ($mode === 'contributions') {
        $GLOBALS['open_access_for_contributor'] = true;
        $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
        $search = '!contributions' . $GLOBALS['userref'];
    } elseif ($mode === 'noningested') {
        pestSearchPlanExternalFiles($resources);
        $search = '!noningested';
    } else {
        $search = '';
        if ($mode === 'existing joins') {
            $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
            $GLOBALS['heightmin'] = '500';
            $expected = [$tall];
        }
    }

    $state = &$GLOBALS['pest_search_plan'];
    $state['condition'] = search_condition_group('all', [
        search_condition('ref', 'in', $resources),
        search_condition_group('any', [
            search_condition('height', 'at_least', 1000),
            search_condition_group('all', [
                search_condition('user_grant', 'not_null'),
                search_condition('group_access', 'equals', RESOURCE_ACCESS_FULL),
            ]),
        ]),
    ]);
    $page = do_search($search, order_by: 'resourceid', fetchrows: [0, 10], sort: 'asc', stats_logging: false);
    expect(array_column($page['data'], 'ref'))->toBe($expected)
        ->and((int) $page['total'])->toBe(count($expected))
        ->and($state['calls']['condition'])->toBe(1);
    $count = do_search($search, fetchrows: [0, 0], stats_logging: false);
    expect((int) $count['total'])->toBe(count($expected));
})->with(['contributions', 'noningested', 'standard', 'existing joins']);
