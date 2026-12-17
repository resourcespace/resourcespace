<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

/*
 * Follow a search from parsing to the plan a provider receives. The hooks record each request
 * and decline it so we can also check the results returned by core. SearchSqlSnapshotTest
 * covers the generated SQL separately.
 */

$fixtures = null;
$requests = [];
beforeEach(function () use (&$fixtures, &$requests): void {
    $fixtures = new IntegrationFixtures([
        'plugins', 'hook_cache', 'keysearch', 'userpermissions', 'hidden_fields_cache', 'restype_cache',
        'usersearchfilter', 'usereditfilter', 'userderestrictfilter', 'search_all_workflow_states',
        'archive_standard', 'stemming', 'wildcard_always_applied', 'category_tree_search_use_and_logic',
        'config_search_for_number', 'index_contributed_by', 'related_keywords_cache', 'resolve_keyword_cache',
        'config_show_performance_footer', 'query_cache_enabled', 'querylog', 'querycount', 'querytime',
    ]);
    $GLOBALS['usersearchfilter'] = '';
    $GLOBALS['usereditfilter'] = '';
    $GLOBALS['userderestrictfilter'] = '';
    $GLOBALS['search_all_workflow_states'] = false;
    $GLOBALS['archive_standard'] = false;
    $GLOBALS['stemming'] = false;
    $GLOBALS['wildcard_always_applied'] = false;
    $GLOBALS['config_search_for_number'] = true;
    $GLOBALS['index_contributed_by'] = false;

    $GLOBALS['plugins'] = [];
    $GLOBALS['hook_cache'] = [];
    $requests = [];
    $page = $GLOBALS['pagename'] ?? '';
    foreach (['search_provider_select', 'search_provider_select_special'] as $hook) {
        $GLOBALS['hook_cache']["{$hook}|{$page}"] = [
            static function (SearchProviderRequest $request) use (&$requests, $hook): void {
                $requests[$hook][] = $request;
            },
        ];
    }
});

afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('selects a provider hook only for eligible searches', function (
    string $search,
    array $keywords,
    ?string $special,
    array $kinds,
    ?string $expected_hook,
) use (&$requests): void {
    $ctx = search_context_create([]);
    $parsed = search_parse($search);
    expect($parsed->keywords)->toBe($keywords)
        ->and($parsed->special?->name)->toBe($special);

    $query = search_query_base($parsed, $ctx);
    expect(search_query_classify($parsed, $ctx, $query))->toBeNull()
        ->and(array_column($query->classified, 'kind'))->toBe($kinds)
        ->and($query->plan)->toBeNull();

    // A plan is only built if a provider gets a chance to answer.
    expect(search_run_provider($parsed, $query, $ctx))->toBeFalse();
    if ($expected_hook === null) {
        expect($requests)->toBeEmpty()
            ->and($query->plan)->toBeNull();
        return;
    }

    expect(array_keys($requests))->toBe([$expected_hook])
        ->and($requests[$expected_hook])->toHaveCount(1);

    $request = $requests[$expected_hook][0];
    expect($request->plan)->not->toBeNull()
        ->and($request->plan->parsed)->toBe($parsed)
        ->and($request->plan->ctx)->toBe($ctx)
        ->and($request->keywords)->toBe($query->classified)
        ->and($request->plan->provider_relevance)->toBe($special === null);

    if ($special === 'list') {
        expect($request->plan->filter)->toBe(['all' => [
            search_condition('ref', 'greater', 0),
            search_condition('ref', 'in', ['31', '47']),
        ]]);
    }
})->with([
    'wildcard only' => ['*', [], null, [], 'search_provider_select'],
    'duplicate and wildcard removed' => [
        'pine pine * "snow fall"', ['pine', '"snow fall"'], null,
        [KeywordKind::Standard, KeywordKind::Phrase], 'search_provider_select',
    ],
    'unindexed term can be offered' => [
        'zzqxpipeline', ['zzqxpipeline'], null, [KeywordKind::Standard], 'search_provider_select',
    ],
    'explicit list' => ['!list31:47', [], 'list', [], 'search_provider_select_special'],

    // These searches stay in core.
    'impossible alternatives' => ['and;the', ['and;the'], null, [KeywordKind::NoMatch], null],
    'numeric resource mode' => ['314159', ['314159'], 'resource', [], null],
    'all states list' => ['!listall31:47', [], 'list', [], null],
    'list with keyword' => ['!list31:47 pine', ['pine'], 'list', [KeywordKind::Standard], null],
    'collection with phrase' => [
        '!collection12 "snow fall"', ['"snow fall"'], 'collection', [KeywordKind::Phrase], null,
    ],
    'unknown command' => ['!pipelineunknown pine', ['pine'], null, [KeywordKind::Standard], null],
]);

it('preserves explicit and named node groups in the plan and results', function (
    bool $require_all,
) use (
    &$fixtures,
    &$requests,
): void {
    $GLOBALS['category_tree_search_use_and_logic'] = $require_all;
    $id = generateRandomTestID(16);
    $name = 'options' . $id;
    $field = $fixtures->field('Pipeline options', 0, FIELD_TYPE_CHECK_BOX_LIST, $name, true);
    $nodes = [];
    foreach (['east', 'west', 'north', 'south', 'blocked'] as $position => $label) {
        $node = set_node(null, $field, $label . $id, null, $position + 1);
        expect($node)->toBeInt();
        $nodes[] = $node;
    }
    [$east, $west, $north, $south, $blocked] = $nodes;

    $word = 'coast' . $id;
    $all_nodes = [$east, $west, $north, $south];
    $resource_nodes = [
        'all nodes' => $all_nodes,
        'one from each group' => [$west, $north],
        'explicit group only' => [$east],
        'named group only' => [$south],
        'excluded' => [...$all_nodes, $blocked],
    ];
    $resources = [];
    foreach ($resource_nodes as $case => $values) {
        $ref = $fixtures->resource(1, 0);
        expect(update_field($ref, $GLOBALS['view_title_field'], $word))->toBeTrue();
        add_resource_nodes($ref, $values);
        $resources[$case] = $ref;
    }

    $named = "$name:north$id;south$id";
    $search = "$word $named @@{$east}@@{$west} @@!{$blocked}";
    $options = [
        'restypes' => '1,2',
        'archive' => '0,2',
        'order_by' => 'modified',
        'sort' => 'invalid',
        'fetchrows' => [0, 10],
        'stats_logging' => false,
    ];
    $ctx = search_context_create($options);
    expect($ctx->archive)->toBe(['0', '2'])
        ->and($ctx->sort)->toBe('asc')
        ->and($ctx->fetchrows)->toBe([0, 10])
        ->and($ctx->category_tree_and_logic)->toBe($require_all);

    // Parsing extracts explicit node IDs. The named options are still a keyword.
    $parsed = search_parse($search);
    expect($parsed->search)->toBe("$word $named")
        ->and($parsed->keywords)->toBe([$word, $named])
        ->and($parsed->node_bucket)->toBe([[(string) $east, (string) $west]])
        ->and($parsed->node_bucket_not)->toBe([(string) $blocked]);

    $query = search_query_base($parsed, $ctx);
    $conditions = [
        search_condition('resource_type', 'in', ['1', '2']),
        search_condition('archive', 'in', ['0', '2']),
        search_condition('ref', 'greater', 0),
    ];
    $order = [
        ['field' => 'modified', 'direction' => 'asc'],
        ['field' => 'resourceid', 'direction' => 'asc'],
    ];
    expect($query->conditions)->toBe($conditions)
        ->and($query->order_criteria)->toBe($order)
        ->and($query->node_bucket)->toBe($parsed->node_bucket)
        ->and($query->classified)->toBeEmpty();

    // Classification resolves the named options and combines both groups.
    $required = $require_all
        ? [[$east], [$west], [$north], [$south]]
        : [[$east, $west], [$north, $south]];
    $node_conditions = array_map(static fn (array $refs): array => search_condition('nodes', 'in', $refs), $required);
    $node_conditions[] = search_condition('nodes', 'not_in', [$blocked]);

    expect(search_query_classify($parsed, $ctx, $query))->toBeNull()
        ->and(array_column($query->classified, 'kind'))->toBe([KeywordKind::Standard, KeywordKind::FixedList])
        ->and($query->classified[1]->nodes)->toBe([$north, $south])
        ->and($query->node_conditions)->toBe($node_conditions)
        ->and($query->unions)->toBeEmpty();

    $result = do_search($search, ...$options);
    $request = $requests['search_provider_select'][0];
    $plan = $request->plan;
    $term = $request->keywords[0];
    $text_match = ['keyword' => $term, 'indexed_terms' => [$word], 'related_terms' => []];

    expect($plan->filter)->toBe(['all' => $conditions])
        ->and($plan->order)->toBe($order)
        ->and($term->text)->toBe($word)
        ->and($plan->terms)->toBe(['all' => [...$node_conditions, ['all' => [$text_match]]]]);

    $expected = [$resources['all nodes']];
    if (!$require_all) {
        $expected[] = $resources['one from each group'];
    }

    expect(array_column($result['data'], 'ref'))->toEqualCanonicalizing($expected)
        ->and((int) $result['total'])->toBe(count($expected));
})->with([
    'OR within each group' => [false],
    'AND within each group' => [true],
]);

it('looks up a repeated field once while matching every value in that field', function () use (&$fixtures): void {
    $id = generateRandomTestID(8);
    $name = 'scope' . $id;
    $field = $fixtures->field('Repeated field', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $words = array_map(static fn (int $n): string => "pine{$id}{$n}", range(1, 20));
    $match = $fixtures->resource(1, 0);
    $partial = $fixtures->resource(1, 0);
    expect(update_field($match, $field, implode(' ', $words)))->toBeTrue()
        ->and(update_field($partial, $field, implode(' ', array_slice($words, 0, -1))))->toBeTrue()
        ->and(update_field($partial, $GLOBALS['view_title_field'], $words[19]))->toBeTrue();

    $GLOBALS['config_show_performance_footer'] = true;
    $GLOBALS['query_cache_enabled'] = false;
    $GLOBALS['querylog'] = [];
    $search = implode(' ', array_map(static fn (string $word): string => "$name:$word", $words));
    $result = do_search($search, fetchrows: [0, 10], stats_logging: false);
    $lookup = 'SELECT ref, `type` FROM resource_type_field WHERE name = ?';
    expect(array_column($result['data'], 'ref'))->toBe([$match])
        ->and((int) $result['total'])->toBe(1)
        ->and($GLOBALS['querylog'][$lookup]['dupe'])->toBe(1);
});

it('looks up a missing field once and finds it in the next search after creation', function () use (&$fixtures): void {
    $name = 'missing' . generateRandomTestID(8);
    $parsed = search_parse("$name:pine $name:cedar");
    $ctx = search_context_create([]);
    $query = search_query_base($parsed, $ctx);
    $GLOBALS['config_show_performance_footer'] = true;
    $GLOBALS['query_cache_enabled'] = false;
    $GLOBALS['querylog'] = [];
    $lookup = 'SELECT ref, `type` FROM resource_type_field WHERE name = ?';
    expect(search_query_classify($parsed, $ctx, $query))->toBeNull()
        ->and($query->classified[0]->kind)->toBe(KeywordKind::Requeue)
        ->and($query->classified[1]->kind)->toBe(KeywordKind::Requeue)
        ->and($GLOBALS['querylog'][$lookup]['dupe'])->toBe(1);

    $field = $fixtures->field('New field', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $query = search_query_base($parsed, $ctx);
    expect(search_query_classify($parsed, $ctx, $query))->toBeNull()
        ->and(array_column(array_column($query->classified, 'field'), 'ref'))->toBe([$field, $field]);
});

it('looks up the configured date field once across simple search date parts', function (): void {
    $parsed = search_parse('basicyear:2024 basicmonth:05 basicday:17');
    $ctx = search_context_create([]);
    $query = search_query_base($parsed, $ctx);
    $GLOBALS['config_show_performance_footer'] = true;
    $GLOBALS['query_cache_enabled'] = false;
    $GLOBALS['querylog'] = [];
    $lookup = 'SELECT ref, `type` FROM resource_type_field WHERE ref = ?';
    expect(search_query_classify($parsed, $ctx, $query))->toBeNull()
        ->and(array_column(array_column($query->classified, 'form'), 'part'))->toBe(['year', 'month', 'day'])
        ->and($GLOBALS['querylog'][$lookup]['dupe'])->toBe(1);
});

it('rechecks permission when a second keyword names the same field', function () use (&$fixtures, &$requests): void {
    $name = 'private' . generateRandomTestID(8);
    $field = $fixtures->field('Restricted field', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $GLOBALS['hook_cache']['customsearchkeywordfilter|' . ($GLOBALS['pagename'] ?? '')] = [
        static function () use ($field): void {
            $GLOBALS['userpermissions'][] = 'f-' . $field;
        },
    ];
    expect(do_search("$name:pine $name:cedar"))->toBeFalse()
        ->and($requests)->toBeEmpty();
});

it('keeps field scope and related terms when splitting a keyword', function () use (&$fixtures, &$requests): void {
    $id = generateRandomTestID(16);
    $name = 'scope' . $id;
    $field = $fixtures->field('Pipeline scope', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $left = 'left' . $id;
    $right = 'right' . $id;
    $related = 'linked' . $id;

    $direct = $fixtures->resource(1, 0);
    $indirect = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    expect(update_field($direct, $field, "$left $right"))->toBeTrue()
        ->and(update_field($indirect, $field, "$related $right"))->toBeTrue()
        ->and(update_field($outside, $field, $left))->toBeTrue()
        ->and(update_field($outside, $GLOBALS['view_title_field'], $right))->toBeTrue()
        ->and(save_related_keywords($left, $related))->toBeTrue();
    $fixtures->onCleanup(static fn () => save_related_keywords($left, ''));
    $GLOBALS['related_keywords_cache'] = [];

    $left_ref = resolve_keyword($left, false, true, false);
    $right_ref = resolve_keyword($right, false, true, false);
    $related_ref = resolve_keyword($related, false, true, false);
    expect($left_ref)->toBeInt()
        ->and($right_ref)->toBeInt()
        ->and($related_ref)->toBeInt();

    // The curly apostrophe splits one keyword into two, both scoped to the original field.
    $search = "$name:$left\u{2019}$right";
    $ctx = search_context_create(['fetchrows' => [0, 10]]);
    $parsed = search_parse($search);
    $query = search_query_base($parsed, $ctx);
    $parts = ["$name:$left", "$name:$right"];
    expect(search_query_classify($parsed, $ctx, $query))->toBeNull()
        ->and($parsed->keywords)->toBe([$search])
        ->and($query->keywords)->toBe([$search, ...$parts])
        ->and(array_column($query->classified, 'kind'))->toBe([
            KeywordKind::Requeue, KeywordKind::Standard, KeywordKind::Standard,
        ]);

    [$original, $first, $second] = $query->classified;
    expect($original->requeue)->toBe($parts)
        ->and($first->field['ref'])->toBe($field)
        ->and($second->field['ref'])->toBe($field)
        ->and($first->expansion->refs)->toBe([$left_ref])
        ->and($first->expansion->related_refs)->toBe([$related_ref])
        ->and($first->expansion->usage_refs)->toBe([$left_ref])
        ->and($second->expansion->refs)->toBe([$right_ref])
        ->and($second->expansion->related_refs)->toBe([]);

    expect(search_run_provider($parsed, $query, $ctx))->toBeFalse();
    $plan = $requests['search_provider_select'][0]->plan;
    $required_terms = [
        ['keyword' => $first, 'indexed_terms' => [$left], 'related_terms' => [$related]],
        ['keyword' => $second, 'indexed_terms' => [$right], 'related_terms' => []],
    ];
    expect($plan->terms)->toBe(['all' => [['all' => $required_terms]]])
        ->and($query->keywords_used)->toBeEmpty();

    // Core records usage for the two search terms only, even when a related term matches.
    expect(search_query_match($parsed, $ctx, $query))->toBeNull()
        ->and($query->keywords_used)->toBe([$left_ref, $right_ref])
        ->and(array_column($query->unions, 'or_group'))->toBe([false, false]);

    $result = do_search($search, fetchrows: [0, 10], stats_logging: false);
    expect(array_column($result['data'], 'ref'))->toEqualCanonicalizing([$direct, $indirect])
        ->and((int) $result['total'])->toBe(2);
});

it('keeps OR groups intact across filters until a required term', function () use (&$fixtures, &$requests): void {
    $name = 'depth' . generateRandomTestID(16);
    $field = $fixtures->field('Pipeline depth', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $expected_kinds = [
        'pine;cedar' => KeywordKind::Standard,
        'basicyear:2024' => KeywordKind::Date,
        "$name:numrangeneg5|10" => KeywordKind::NumRange,
        '-"deep snow"' => KeywordKind::Phrase,
        'oak;ash' => KeywordKind::Standard,
        '"north wind"' => KeywordKind::Phrase,
        'coast*' => KeywordKind::Standard,
        'hill;valley' => KeywordKind::Standard,
    ];

    $words = array_keys($expected_kinds);
    $ctx = search_context_create([]);
    $parsed = search_parse(implode(' ', $words));
    $query = search_query_base($parsed, $ctx);
    expect($parsed->keywords)->toBe($words);
    expect(search_query_classify($parsed, $ctx, $query))->toBeNull()
        ->and(array_column($query->classified, 'kind'))->toBe(array_values($expected_kinds));

    expect(search_run_provider($parsed, $query, $ctx))->toBeFalse();
    $groups = $requests['search_provider_select'][0]->plan->terms['all'];
    expect($groups)->toHaveCount(6);

    [$year, $range, $omit, $first_or, $required, $last_or] = $groups;
    expect($year['keyword']->form->part)->toBe('year')
        ->and($year['keyword']->form->value)->toBe('2024');

    expect($range['keyword']->field['ref'])->toBe($field)
        ->and($range['keyword']->form->min)->toBe('-5')
        ->and($range['keyword']->form->max)->toBe('10');

    expect($omit['keyword']->form->omit)->toBeTrue()
        ->and($omit['keyword']->form->words)->toBe(['deep', 'snow']);

    $terms = array_combine($words, $query->classified);
    expect(array_column($first_or['any'], 'keyword'))->toBe([$terms['pine;cedar'], $terms['oak;ash']])
        ->and(array_column($required['all'], 'keyword'))->toBe([$terms['"north wind"'], $terms['coast*']])
        ->and(array_column($last_or['any'], 'keyword'))->toBe([$terms['hill;valley']]);

    // Date, range and omission are filters. The phrase and wildcard separate the OR groups.
    expect(search_query_match($parsed, $ctx, $query))->toBeNull()
        ->and($query->basic_date_parts)->toBe(['year' => '2024'])
        ->and(array_column($query->unions, 'or_group'))->toBe([true, true, false, false, true]);
});

it('applies pending resource permissions before paging', function () use (&$fixtures, &$requests): void {
    $id = generateRandomTestID(16);
    $other = $fixtures->user('pipeline' . $id, $GLOBALS['usergroup']);
    $active = $fixtures->resource(1, 0, $other);
    $denied = $fixtures->resource(1, -1, $other);
    $own = $fixtures->resource(1, -1);
    $permitted_type = $fixtures->resource(2, -1, $other);
    $word = 'pending' . $id;
    foreach ([$active, $denied, $own, $permitted_type] as $ref) {
        expect(update_field($ref, $GLOBALS['view_title_field'], $word))->toBeTrue();
    }

    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0', 'e-1', 'ert2'];
    $GLOBALS['hidden_fields_cache'] = null;

    $options = [
        'archive' => '0,-1',
        'order_by' => 'resourceid',
        'sort' => 'asc',
        'stats_logging' => false,
    ];
    $ctx = search_context_create($options);
    $query = search_query_base(search_parse($word), $ctx);

    // Pending resources are visible to their creator or through the type 2 permission.
    $pending = ['any' => [
        search_condition('archive', 'not_in', [-2, -1]),
        search_condition('created_by', 'equals', $GLOBALS['userref']),
        search_condition('resource_type', 'in', ['2']),
    ]];
    expect($ctx->sees_all_access)->toBeFalse()
        ->and($ctx->sees_restricted)->toBeTrue()
        ->and($query->conditions)->toContainEqual($pending);

    expect($query->access_relations['user_access']['where']['all'][0])
        ->toBe(search_condition('user', 'equals', $GLOBALS['userref']));
    expect($query->access_relations['group_access']['where']['all'][0])
        ->toBe(search_condition('usergroup', 'equals', $GLOBALS['usergroup']));

    foreach ([$active, $own, $permitted_type] as $offset => $expected) {
        $page = do_search($word, ...($options + ['fetchrows' => [$offset, 1]]));
        $plan = $requests['search_provider_select'][$offset]->plan;
        expect($plan->filter)->toBe(['all' => $query->conditions])
            ->and($plan->relations)->toBe($query->access_relations)
            ->and($plan->ctx->fetchrows)->toBe([$offset, 1]);

        expect(array_column($page['data'], 'ref'))->toBe([$expected])
            ->and((int) $page['total'])->toBe(3);
    }
});

it('stops forbidden or invalid field searches before provider selection', function (
    string $pattern,
    string $reason,
) use (
    &$fixtures,
    &$requests,
): void {
    $name = 'private' . generateRandomTestID(16);
    $field = $fixtures->field('Pipeline private', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'f-' . $field];
    $GLOBALS['hidden_fields_cache'] = null;

    $search = sprintf($pattern, $name);
    $ctx = search_context_create([]);
    $parsed = search_parse($search);
    $query = search_query_base($parsed, $ctx);
    $stop = search_query_classify($parsed, $ctx, $query);
    expect(array_map('intval', $ctx->hidden_indexed_fields))->toContain($field)
        ->and($stop)->toBeInstanceOf(SearchStop::class)
        ->and($stop->reason)->toBe($reason)
        ->and($stop->result)->toBeFalse();

    expect(do_search($search))->toBeFalse()
        ->and($requests)->toBeEmpty();
})->with([
    'hidden named field' => ['%s:pine', 'no_field_access'],
    'hidden empty field' => ['!empty%s', 'no_field_access'],
    'unknown empty field' => ['!emptymissing%s', 'invalid_empty_search'],
]);

it('runs searches with custom SQL restrictions in core', function () use (&$fixtures, &$requests): void {
    $word = 'native' . generateRandomTestID(16);
    $allowed = $fixtures->resource(1, 0);
    $blocked = $fixtures->resource(1, 0);
    foreach ([$allowed, $blocked] as $ref) {
        expect(update_field($ref, $GLOBALS['view_title_field'], $word))->toBeTrue();
    }

    $GLOBALS['hook_cache']['search_pipeline_setup|' . ($GLOBALS['pagename'] ?? '')] = [
        static function (string $search, $select, $join, PreparedStatementQuery $filter) use ($blocked): void {
            $filter->sql .= ' AND r.ref <> ?';
            array_push($filter->parameters, 'i', $blocked);
        },
    ];

    $ctx = search_context_create([]);
    $query = search_query_base(search_parse($word), $ctx);
    expect($query->sql_only_reasons)->toBe(['search_pipeline_setup']);

    $page = do_search($word, fetchrows: [0, 10], stats_logging: false);
    expect($requests)->toBeEmpty()
        ->and(array_column($page['data'], 'ref'))->toBe([$allowed])
        ->and((int) $page['total'])->toBe(1);
});
