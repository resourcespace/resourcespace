<?php

declare(strict_types=1);

use Montala\ResourceSpace\SearchProviderCandidateBatch;
use Montala\ResourceSpace\SearchProviderCandidateSource;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

/*
 * The search_provider hook.
 *
 * A provider is asked before any keyword is matched in MySQL, so it is asked about a word that is not in the
 * keyword table. It answers with resource refs in order and a total; core loads the rows through the base query,
 * so an inconsistent provider page falls back to MySQL, and shapes them as it shapes any result. The request
 * carries the keywords as they were read and the restrictions core applied. A provider is not asked about a
 * special search, a resource number search, a search with a term nothing can match, or a search for the SQL or
 * the disk usage total.
 * When it declines, the standard search runs and the external_search hook is still called.
 */

$fixtures = null;
$provider = null;
beforeEach(function () use (&$fixtures, &$provider): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'config_search_for_number', 'plugins', 'hook_cache', 'pest_search_provider',
        'restype_cache', 'hidden_fields_cache', 'usereditfilter', 'edit_access_for_contributor',
        'open_access_for_contributor',
    ]);

    $id = generateRandomTestID(8);
    $name = 'provider' . $id;
    $field = $fixtures->field('Provider test', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    $other_type = $fixtures->resource(2, 0);
    $archived = $fixtures->resource(1, 2);
    $errors = [];
    update_field($first, $field, "apple{$id}", $errors);
    update_field($second, $field, "banana{$id}", $errors);
    update_field($other_type, $field, "cherry{$id}", $errors);
    update_field($archived, $field, "apple{$id}", $errors);

    $GLOBALS['pest_search_provider'] = ['answer' => null, 'requests' => [], 'external' => 0];
    $GLOBALS['plugins'][] = 'pestsearchprovider';
    unset($GLOBALS['hook_cache']);

    $provider = (object) [
        'name' => $name,
        'field' => $field,
        'first' => $first,
        'second' => $second,
        'other_type' => $other_type,
        'archived' => $archived,
        'apple' => "apple{$id}",
        'banana' => "banana{$id}",
        // A word that is not in the keyword table
        'unknown' => "zzqxprovider{$id}",
        'both' => new SearchProviderResult([$second, $first], 2),
    ];
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/**
 * Synthetic test provider: records the request and answers as the test asked; null declines.
 *
 * @param SearchProviderRequest $request What the provider is asked
 */
function HookPestSearchProviderAllSearch_provider(SearchProviderRequest $request): ?SearchProviderResult
{
    $GLOBALS['pest_search_provider']['requests'][] = $request;
    return $GLOBALS['pest_search_provider']['answer'];
}

/**
 * Counts the calls of the external_search hook, and never answers.
 */
function HookPestSearchProviderAllExternal_search(): bool
{
    $GLOBALS['pest_search_provider']['external']++;
    return false;
}

/**
 * Run a search with the test provider answering as given.
 *
 * @param string                    $search  Search string
 * @param SearchProviderResult|null $answer  The provider's answer; null to decline
 * @param mixed                     $options Named do_search() arguments
 *
 * @return mixed do_search() result
 */
function pestSearchProviderSearch(string $search, ?SearchProviderResult $answer, mixed ...$options): mixed
{
    $GLOBALS['pest_search_provider'] = ['answer' => $answer, 'requests' => [], 'external' => 0];
    return do_search($search, ...$options);
}

/**
 * The refs of a result in order; 0 for a padding entry.
 *
 * @param mixed $found do_search() result
 */
function pestSearchProviderRefs(mixed $found): array
{
    $rows = is_array($found) ? ($found['data'] ?? $found) : [];
    return array_map(static fn ($row): int => is_array($row) ? (int) $row['ref'] : 0, $rows);
}

it(
    'runs the standard search and the external_search hook when the provider declines',
    function () use (&$provider): void {
        $found = pestSearchProviderSearch($provider->apple, null, fetchrows: [0, 10]);
        expect($GLOBALS['pest_search_provider']['requests'])->toHaveCount(1)
            ->and(pestSearchProviderRefs($found))->toBe([$provider->first])
            ->and($GLOBALS['pest_search_provider']['external'])->toBe(1);

        // An unknown word still gets the suggestion of the standard search
        $found = pestSearchProviderSearch($provider->unknown, null, fetchrows: [0, 10]);
        expect($GLOBALS['pest_search_provider']['requests'])->toHaveCount(1)
            ->and($found)->toBe('');
    },
);

it('checks bounded candidates natively before paging and counting', function () use (&$provider): void {
    $found = pestSearchProviderSearch(
        $provider->apple,
        $provider->both,
        fetchrows: [0, 1],
        candidate_refs: [$provider->first, $provider->second, $provider->archived]
    );
    expect(pestSearchProviderRefs($found))->toBe([$provider->first])
        ->and($found['total'])->toBe(1)
        ->and(search_resource_ids('', '', 0, candidate_refs: [$provider->second]))->toBe([$provider->second])
        ->and(do_search('', candidate_refs: []))->toBe([])
        ->and(do_search('', fetchrows: [0, 1], candidate_refs: []))->toBe(['total' => 0, 'data' => []])
        ->and($GLOBALS['pest_search_provider']['requests'])->toBe([])
        ->and($GLOBALS['pest_search_provider']['external'])->toBe(0);
});

it('retains candidates when a special search replaces the visibility filter', function () use (&$provider): void {
    $GLOBALS['open_access_for_contributor'] = true;
    $found = do_search(
        '!contributions' . $GLOBALS['userref'],
        fetchrows: [0, 2],
        candidate_refs: [$provider->first, $provider->archived]
    );
    expect(pestSearchProviderRefs($found))->toBe([$provider->first])
        ->and((int) $found['total'])->toBe(1);
});

it(
    'tells the provider the keywords as they were read and the restrictions core applied',
    function () use (&$provider): void {
        $search = "{$provider->apple} {$provider->name}:{$provider->banana}";
        pestSearchProviderSearch($search, null, fetchrows: [0, 10]);
        $request = $GLOBALS['pest_search_provider']['requests'][0] ?? null;
        expect($request)->toBeInstanceOf(SearchProviderRequest::class);

        $kinds = array_map(static fn (Keyword $keyword): KeywordKind => $keyword->kind, $request->keywords);
        $rules = array_map(static fn (SearchRestriction $rule): SearchRule => $rule->rule, $request->restrictions);
        $form = $request->keywords[0]->form;
        expect($request->parsed->search)->toBe($search)
            ->and($kinds)->toBe([KeywordKind::Standard, KeywordKind::Standard])
            ->and($request->keywords[0]->field)->toBeNull()
            ->and((int) $request->keywords[1]->field['ref'])->toBe($provider->field)
            ->and($request->keywords[1]->text)->toBe($provider->banana)
            ->and($request->ctx->fetchrows)->toBe([0, 10])
            ->and($request->order_by)->not->toBe('')
            ->and($form)->toBeInstanceOf(StandardKeyword::class)
            ->and($form->text)->toBe($provider->apple)
            ->and($form->omit)->toBeFalse()
            ->and($rules)->toBe([SearchRule::ArchiveStates, SearchRule::NotTemplate]);

        // The restrictions of a user who may not see everything, and the form of an omitted keyword
        $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0', 'T2'];
        pestSearchProviderSearch("{$provider->apple} -{$provider->banana}", null, fetchrows: [0, 10]);
        $request = $GLOBALS['pest_search_provider']['requests'][0];
        $hidden = null;
        foreach ($request->restrictions as $restriction) {
            if ($restriction->rule === SearchRule::HiddenTypes) {
                $hidden = $restriction->values['types'];
            }
        }
        expect($hidden)->toEqual([2])
            ->and($request->keywords[1]->form->omit)->toBeTrue();
    },
);

it(
    'loads the rows a provider answers with, in its order, in every result shape',
    function () use (&$provider): void {
        $first = $provider->first;
        $second = $provider->second;
        $keyword_count = static fn (): int => (int) ps_value('SELECT COUNT(*) value FROM keyword', [], 0);

        // Asked about a word MySQL has not indexed: rows in the provider's order, no keyword created
        $keywords_before = $keyword_count();
        $found = pestSearchProviderSearch($provider->unknown, $provider->both, fetchrows: [0, 10]);
        expect($GLOBALS['pest_search_provider']['requests'])->toHaveCount(1)
            ->and($found['total'])->toBe(2)
            ->and(pestSearchProviderRefs($found))->toBe([$second, $first])
            ->and($GLOBALS['pest_search_provider']['external'])->toBe(0)
            ->and($keyword_count())->toBe($keywords_before)
            ->and($found['data'][0])->toHaveKeys([
                'score', 'ref', 'resource_type', 'archive', 'resultant_access', 'total_hit_count',
            ]);

        // A row limit pads the rows up to the provider's total
        $found = pestSearchProviderSearch(
            $provider->unknown,
            new SearchProviderResult([$second, $first], 5),
            fetchrows: 2
        );
        expect(pestSearchProviderRefs($found))->toBe([$second, $first, 0, 0, 0]);

        $found = pestSearchProviderSearch($provider->unknown, $provider->both);
        expect(pestSearchProviderRefs($found))->toBe([$second, $first]);

        $found = pestSearchProviderSearch($provider->unknown, $provider->both, return_refs_only: true);
        expect(pestSearchProviderRefs($found))->toBe([$second, $first])
            ->and(array_keys($found[0]))->toBe(['ref']);

        $nothing = new SearchProviderResult([], 0);
        $found = pestSearchProviderSearch($provider->unknown, $nothing, fetchrows: [0, 10]);
        expect($found)->toBe(['total' => 0, 'data' => []])
            ->and(pestSearchProviderSearch($provider->unknown, $nothing))->toBe([]);
    },
);

it('keeps the first occurrence of each valid finished page ref', function () use (&$provider): void {
    $answer = new SearchProviderResult([
        '00' . $provider->second,
        (string) $provider->first,
        $provider->second,
        $provider->other_type . 'junk',
        (float) $provider->other_type,
        true,
        ['ref' => $provider->other_type],
        null,
        'x',
        0,
        -5,
        PHP_INT_MAX . '0',
    ], 2);
    $found = pestSearchProviderSearch($provider->unknown, $answer, fetchrows: [0, 10]);
    expect(pestSearchProviderRefs($found))->toBe([$provider->second, $provider->first])
        ->and($found['total'])->toBe(2)
        ->and($GLOBALS['pest_search_provider']['external'])->toBe(0);
});

it('falls back when core removes provider refs and returns exact totals', function () use (&$provider): void {
    // The archive state searched
    $states = new SearchProviderResult([$provider->archived, $provider->first], 2);
    $found = pestSearchProviderSearch($provider->apple, $states, fetchrows: [0, 10]);
    expect(pestSearchProviderRefs($found))->toBe([$provider->first])
        ->and((int) $found['total'])->toBe(1)
        ->and($GLOBALS['pest_search_provider']['external'])->toBe(1);
    $found = pestSearchProviderSearch($provider->apple, $states, fetchrows: [0, 10], archive: '2');
    expect(pestSearchProviderRefs($found))->toBe([$provider->archived])
        ->and((int) $found['total'])->toBe(1)
        ->and($GLOBALS['pest_search_provider']['external'])->toBe(1);

    // The resource types the user may not see: an allowed user, then a denied one
    $types = new SearchProviderResult([$provider->other_type, $provider->first], 2);
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0'];
    $found = pestSearchProviderSearch($provider->unknown, $types, fetchrows: [0, 10]);
    expect(pestSearchProviderRefs($found))->toBe([$provider->other_type, $provider->first]);
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0', 'T2'];
    $found = pestSearchProviderSearch($provider->apple, $types, fetchrows: [0, 10]);
    expect(pestSearchProviderRefs($found))->toBe([$provider->first])
        ->and((int) $found['total'])->toBe(1)
        ->and($GLOBALS['pest_search_provider']['external'])->toBe(1);
});

it(
    'falls back to the standard search when a provider returns more refs than one statement can bind',
    function () use (&$provider): void {
        $too_many = new SearchProviderResult(range(1, SEARCH_PROVIDER_MAX_REFS + 1), SEARCH_PROVIDER_MAX_REFS + 1);
        $found = pestSearchProviderSearch($provider->apple, $too_many, fetchrows: [0, 10]);
        expect(pestSearchProviderRefs($found))->toBe([$provider->first])
            ->and($GLOBALS['pest_search_provider']['external'])->toBe(1);
    },
);

/**
 * Give one resource two distinct access levels in the native result.
 *
 * @param IntegrationFixtures $fixtures Test fixtures responsible for removing the grants.
 * @param int $resource Resource reference.
 * @return void
 */
function pestSearchProviderAccessVariants(IntegrationFixtures $fixtures, int $resource): void
{
    $fixtures->onCleanup(static fn () => delete_resource_custom_access_usergroups($resource));
    foreach ([RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED] as $access) {
        ps_query(
            'INSERT INTO resource_custom_access (resource, usergroup, access) VALUES (?, ?, ?)',
            ['i', $resource, 'i', $GLOBALS['usergroup'], 'i', $access]
        );
    }
}

it('falls back when access variants mask a denied provider reference', function () use (&$provider, &$fixtures): void {
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'T2'];
    $resource = $provider->second;
    pestSearchProviderAccessVariants($fixtures, $resource);
    $answer = new SearchProviderResult([$resource, $provider->other_type], 2);
    $found = pestSearchProviderSearch($provider->apple, $answer, fetchrows: [0, 10]);
    expect($GLOBALS['pest_search_provider']['requests'])->toHaveCount(1)
        ->and(pestSearchProviderRefs($found))->toBe([$provider->first])
        ->and((int) $found['total'])->toBe(1)
        ->and($GLOBALS['pest_search_provider']['external'])->toBe(1);
});

it('falls back for an inconsistent provider page or total', function (
    string $kind,
    array $window,
) use (&$provider): void {
    $answer = match ($kind) {
        'short' => new SearchProviderResult([$provider->first], 5),
        'malformed' => new SearchProviderResult([$provider->second . 'junk'], 1),
        'negative' => new SearchProviderResult([], -1),
        'too many' => $provider->both,
        default => new SearchProviderResult([$provider->first], 0),
    };
    $result = pestSearchProviderSearch($provider->apple, $answer, fetchrows: $window);
    expect((int) $result['total'])->toBe(1)
        ->and(pestSearchProviderRefs($result))->toBe($window[0] === 0 ? [$provider->first] : [])
        ->and($GLOBALS['pest_search_provider']['external'])->toBe(1);
})->with([
    'short page' => ['short', [0, 10]],
    'malformed ref with a visible numeric prefix' => ['malformed', [0, 10]],
    'negative total' => ['negative', [0, 10]],
    'too many rows' => ['too many', [0, 1]],
    'total below page size' => ['small total', [0, 10]],
    'rows beyond the total' => ['small total', [5, 10]],
]);

it('does not ask the provider about searches only core can answer', function (
    string $kind,
    array $options,
) use (&$provider): void {
    $GLOBALS['config_search_for_number'] = true;
    $search = match ($kind) {
        'special' => '!last10',
        'number' => (string) $provider->first,
        'no match' => "{$provider->apple} and;the",
        default => $provider->apple,
    };
    $found = pestSearchProviderSearch($search, $provider->both, ...$options);
    expect($GLOBALS['pest_search_provider']['requests'])->toBeEmpty()
        ->and($GLOBALS['pest_search_provider'])->not->toHaveKey('special_plan');
    if ($kind === 'disk') {
        expect($found)->toBeArray()->not->toBeEmpty()->not->toHaveKey('data');
    }
})->with([
    'special search' => ['special', ['fetchrows' => [0, 10]]],
    'resource number' => ['number', ['fetchrows' => [0, 10]]],
    'nothing can match' => ['no match', ['fetchrows' => [0, 10]]],
    'search for the SQL' => ['sql', ['returnsql' => true]],
    'search for disk usage' => ['disk', ['return_disk_usage' => true]],
]);

it(
    'offers ordinary number and empty-field searches to the provider',
    function (string $kind) use (&$provider): void {
        $GLOBALS['config_search_for_number'] = false;
        $search = $kind === 'number' ? (string) $provider->first : "!empty{$provider->field}";
        pestSearchProviderSearch($search, $provider->both, fetchrows: [0, 10]);
        expect($GLOBALS['pest_search_provider']['requests'])->toHaveCount(1);
        if ($kind === 'empty') {
            expect($GLOBALS['pest_search_provider']['requests'][0]->keywords[0]->form->empty_field)
                ->toBe($provider->field);
        }
    },
)->with([
    'resource number' => ['number'],
    'empty field' => ['empty'],
]);

/**
 * Select the synthetic cursor only for cases which configured one.
 *
 * @return Closure|null Executor for the current fixture source
 */
function HookPestSearchProviderAllSearch_provider_select(SearchProviderRequest $request): ?Closure
{
    $source = $GLOBALS['pest_search_provider']['source'] ?? null;
    $field = $GLOBALS['pest_search_provider']['match_field'] ?? null;
    if ($source === null || !in_array($field, $request->plan->searchable_fields, true)) {
        return null;
    }
    return static fn () => $source;
}

/**
 * Supply successive batches to the selected executor.
 *
 * @param int $field Field that must be searchable for this synthetic match
 * @param array $batches Ordered batches, or null to simulate an unavailable provider
 * @return void
 */
function pestSearchCandidateBatches(int $field, array $batches): void
{
    $GLOBALS['pest_search_provider']['match_field'] = $field;
    $GLOBALS['pest_search_provider']['source'] = new class ($batches) implements SearchProviderCandidateSource {
        /** @param array $batches Scripted responses in request order */
        public function __construct(private array $batches)
        {
        }

        /** @inheritDoc */
        public function nextBatch(int $limit): ?SearchProviderCandidateBatch
        {
            if ($this->batches === []) {
                throw new LogicException('Unexpected candidate fetch');
            }
            $GLOBALS['pest_search_provider']['fetched'] = true;
            return array_shift($this->batches);
        }
    };
}

it('counts visible candidates before paging in provider order', function (
    array $window,
    array $expected,
) use (&$provider): void {
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0', 'T2'];
    pestSearchCandidateBatches($provider->field, [
        new SearchProviderCandidateBatch([$provider->archived, $provider->other_type], false),
        new SearchProviderCandidateBatch(['00' . $provider->second, $provider->second], false),
        new SearchProviderCandidateBatch([(string) $provider->second, (string) $provider->first], true),
    ]);
    $found = do_search($provider->unknown, fetchrows: $window);
    expect($found)->toBeArray()
        ->and($found['total'])->toBe(2)
        ->and(pestSearchProviderRefs($found))->toBe(array_map(static fn ($key) => $provider->$key, $expected))
        ->and($GLOBALS['pest_search_provider']['external'])->toBe(0);
})->with([
    'first page after denied batch' => [[0, 1], ['second']],
    'later page' => [[1, 1], ['first']],
    'past end' => [[2, 1], []],
    'count only' => [[0, 0], []],
]);

it('preserves native access variants on pages and counts', function () use (&$provider, &$fixtures): void {
    $errors = [];
    expect(update_field($provider->second, $provider->field, $provider->apple, $errors))->toBeTrue();
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    pestSearchProviderAccessVariants($fixtures, $provider->second);
    $search = static fn (array $window) => do_search(
        $provider->apple,
        order_by: 'resourceid',
        fetchrows: $window,
        sort: 'asc',
        stats_logging: false
    );
    $native = $search([0, 10]);
    expect(pestSearchProviderRefs($native))->toBe([$provider->first, $provider->second, $provider->second]);

    foreach ([[0, 0], [0, 1], [1, 1], [2, 1], [3, 1]] as [$offset, $limit]) {
        pestSearchCandidateBatches($provider->field, [
            new SearchProviderCandidateBatch([$provider->first], false),
            new SearchProviderCandidateBatch([$provider->second], true),
        ]);
        $GLOBALS['pest_search_provider']['external'] = 0;
        $GLOBALS['pest_search_provider']['fetched'] = false;
        $found = $search([$offset, $limit]);
        expect($GLOBALS['pest_search_provider']['fetched'])->toBeTrue()
            ->and($found['total'])->toBe($native['total'])
            ->and(pestSearchProviderRefs($found))->toBe(array_slice(pestSearchProviderRefs($native), $offset, $limit))
            ->and($GLOBALS['pest_search_provider']['external'])->toBe(1);
    }
});

it('restarts the native search after an incomplete candidate scan', function (string $mode) use (&$provider): void {
    $batches = [new SearchProviderCandidateBatch([$provider->second], false)];
    if ($mode === 'budget') {
        foreach (range(1, SEARCH_CANDIDATE_MAX_BATCHES) as $i) {
            $batches[] = new SearchProviderCandidateBatch([1000000 + $i], false);
        }
    } else {
        $batches[] = match ($mode) {
            'duplicate' => new SearchProviderCandidateBatch([$provider->second], false),
            'malformed' => new SearchProviderCandidateBatch([$provider->first . 'junk'], true),
            'empty' => new SearchProviderCandidateBatch([], false),
            default => null,
        };
    }
    pestSearchCandidateBatches($provider->field, $batches);
    $found = do_search($provider->apple, fetchrows: [0, 1]);
    expect(pestSearchProviderRefs($found))->toBe([$provider->first])
        ->and((int) $found['total'])->toBe(1)
        ->and($GLOBALS['pest_search_provider']['external'])->toBe(1);
})->with(['failure', 'duplicate', 'malformed', 'empty', 'budget']);

it('accepts an exhausted empty candidate stream', function () use (&$provider): void {
    pestSearchCandidateBatches($provider->field, [new SearchProviderCandidateBatch([], true)]);
    expect(do_search($provider->apple, fetchrows: [0, 1]))->toBe(['total' => 0, 'data' => []]);
});

it('declines candidate matching on a hidden field', function () use (&$provider): void {
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'f-' . $provider->field];
    $GLOBALS['hidden_fields_cache'] = null;
    pestSearchCandidateBatches($provider->field, [new SearchProviderCandidateBatch([$provider->first], true)]);
    $result = do_search($provider->apple, fetchrows: [0, 10]);
    expect(pestSearchProviderRefs($result))->toBe([])
        ->and($GLOBALS['pest_search_provider']['requests'])->toHaveCount(1);
});

it('applies saved edit filters and contributor exceptions to candidates', function (bool $contributor) use (
    &$fixtures,
    &$provider,
): void {
    $filter = save_filter(0, 'Candidates ' . generateRandomTestID(12), (string) RS_FILTER_ALL);
    expect($filter)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_filter($filter));
    $option = $fixtures->field('Candidate access', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $option, 'Allowed', null, 10);
    expect($node)->toBeInt();
    add_resource_nodes($provider->second, [$node]);
    expect(save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]))->toBeInt();
    $word = 'candidatefilter' . generateRandomTestID(12);
    foreach ([$provider->first, $provider->second] as $ref) {
        expect(update_field($ref, $provider->field, $word))->toBeTrue();
    }
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0'];
    $GLOBALS['edit_access_for_contributor'] = $contributor;
    $GLOBALS['usereditfilter'] = $filter;
    $search = static fn () => do_search(
        $word,
        order_by: 'resourceid',
        sort: 'asc',
        fetchrows: [0, 10],
        editable_only: true
    );
    $expected = $contributor ? [$provider->first, $provider->second] : [$provider->second];
    expect(pestSearchProviderRefs($search()))->toBe($expected);
    pestSearchCandidateBatches($provider->field, [
        new SearchProviderCandidateBatch([$provider->first, $provider->second], true),
    ]);
    $found = $search();
    expect(pestSearchProviderRefs($found))->toBe($expected)
        ->and($found['total'])->toBe(count($expected));
})->with(['filter only' => [false], 'own contributions' => [true]]);

/**
 * Accept the list command through the shared special search selector.
 *
 * @param SearchProviderRequest $request Resolved special search
 * @return Closure|null Selected executor or decline
 */
function HookPestSearchProviderAllSearch_provider_select_special(SearchProviderRequest $request): ?Closure
{
    $GLOBALS['pest_search_provider']['special_plan'] = $request->plan;
    return $request->plan->parsed->special->name === 'list'
        ? HookPestSearchProviderAllSearch_provider_select($request)
        : null;
}

it('applies list membership before paging candidate results', function (
    int $offset,
) use (&$provider): void {
    $GLOBALS['plugins'] = ['pestsearchprovider'];
    unset($GLOBALS['hook_cache']);
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0', 'T2'];
    $refs = [$provider->first, $provider->second, $provider->other_type];
    $search = '!list' . implode(':', $refs);
    $find = static fn () => do_search($search, order_by: 'resourceid', sort: 'desc', fetchrows: [$offset, 1]);
    $native = $find();
    $matches = [$provider->second, $provider->first];
    pestSearchCandidateBatches($provider->field, [
        new SearchProviderCandidateBatch([$provider->other_type, $provider->archived, ...$matches], true),
    ]);
    $result = $find();
    $plan = $GLOBALS['pest_search_provider']['special_plan'];
    expect($GLOBALS['pest_search_provider']['fetched'] ?? false)->toBeTrue()
        ->and($result)->toEqual($native)
        ->and(pestSearchProviderRefs($result))->toBe([$matches[$offset]])
        ->and($result['total'])->toBe(count($matches))
        ->and($plan->filter['all'])->toContainEqual(search_condition('ref', 'in', array_map('strval', $refs)))
        ->and($plan->provider_relevance)->toBeFalse();
})->with(['first page' => [0], 'second page' => [1]]);

it('preserves a registered special search hook when a list provider is available', function () use (&$provider): void {
    $GLOBALS['plugins'] = ['pestsearchprovider'];
    $page = $GLOBALS['pagename'] ?? '';
    $called = false;
    $GLOBALS['hook_cache'] = ['addspecialsearch|' . $page => [static function () use (&$called): void {
        $called = true;
    }]];
    pestSearchCandidateBatches($provider->field, []);
    $result = do_search('!list' . $provider->first, fetchrows: [0, 1]);
    expect($called)->toBeTrue()
        ->and(pestSearchProviderRefs($result))->toBe([$provider->first])
        ->and($GLOBALS['pest_search_provider'])->not->toHaveKey('special_plan');
});

it('offers provider text ranking only for relevance ordering', function (
    string $order,
    bool $permitted,
) use (&$provider): void {
    $answer = pestSearchProviderSearch($provider->apple, $provider->both, order_by: $order, fetchrows: [0, 2]);
    $plan = $GLOBALS['pest_search_provider']['requests'][0]->plan;
    expect($plan->provider_relevance)->toBe($permitted)
        ->and($plan->order[array_key_last($plan->order)]['field'])->toBe('resourceid')
        ->and(pestSearchProviderRefs($answer))->toBe([$provider->second, $provider->first]);
})->with(['relevance' => ['relevance', true], 'explicit ID' => ['resourceid', false], 'rating' => ['rating', false]]);
