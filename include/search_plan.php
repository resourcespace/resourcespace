<?php

/**
 * Shared search plan assembly and adapter contracts.
 *
 * search_conditions(ArrayObject $conditions, ParsedSearch $parsed, SearchContext $ctx): append condition trees.
 * Every appended condition is ANDed with core restrictions and the contributions of other plugins.
 * search_order_criteria(ArrayObject $criteria, string $search): edit resolved criteria in plugin priority order.
 * Both hooks return nothing. They modify shared lists, avoiding hook()'s array-return merging semantics.
 * search_provider_select(SearchProviderRequest $request): return a Closure executor or null to decline.
 * Selection inspects the complete plan without executing a search; only the chosen executor is called.
 * See search_provider.php for the result, fallback and paging contracts.
 */

use Montala\ResourceSpace\SearchPlan;

/**
 * Capture already resolved query decisions as a provider-independent search plan.
 *
 * No decision hooks are rerun. SQL fallback retains the same classified keywords and conditions.
 * Node conditions include explicit tokens and fixed-list terms with their configured AND/OR semantics.
 * The plan skips requeued keywords, ignored keywords and phrases with no searchable words.
 *
 * @param ParsedSearch  $parsed Parsed input
 * @param SearchContext $ctx    Resolved caller
 * @param SearchQuery   $query  Base query with its keywords classified
 *
 * @return SearchPlan
 */
function search_plan_create(ParsedSearch $parsed, SearchContext $ctx, SearchQuery $query): SearchPlan
{
    $words = search_plan_keyword_text($query->classified);
    // A stale relationship may refer to a keyword that has since been deleted.
    $spellings = static fn (array $refs): array => array_values(array_filter(
        array_map(static fn (int $ref): ?string => $words[$ref] ?? null, $refs),
        'is_string'
    ));
    $filters = [];
    $matches = [];
    $or_flags = [];
    foreach ($query->classified as $keyword) {
        if (in_array($keyword->kind, [KeywordKind::FixedList, KeywordKind::Requeue, KeywordKind::Ignored], true)) {
            continue;
        }
        $form = $keyword->form;
        if ($form instanceof PhraseKeyword && $form->words === []) {
            continue;
        }
        $leaf = ['keyword' => $keyword];
        if ($keyword->expansion !== null) {
            $leaf['indexed_terms'] = $spellings($keyword->expansion->refs);
            $leaf['related_terms'] = $spellings($keyword->expansion->related_refs);
        }
        // Keep terms that produce a native UNION in order. An !empty term separates adjacent OR groups.
        $separate = in_array($keyword->kind, [KeywordKind::Date, KeywordKind::NumRange], true)
            || ($form instanceof StandardKeyword && $form->omit)
            || ($form instanceof PhraseKeyword && $form->omit);
        if ($separate) {
            $filters[] = $leaf;
        } else {
            $matches[] = $leaf;
            $or_flags[] = search_keyword_or_group($keyword);
        }
    }
    $fields = ps_array('SELECT ref AS value FROM resource_type_field', [], 'schema');
    $fields = array_values(array_diff(
        array_map('intval', $fields),
        $ctx->hidden_indexed_fields,
        $ctx->excluded_indexed_fields
    ));
    $order = $query->order_criteria;
    if ($query->promoted_ref !== null) {
        array_unshift($order, ['field' => 'matching_ref', 'ref' => $query->promoted_ref, 'direction' => 'desc']);
    }
    $conditions = $query->conditions;
    if ($parsed->special?->condition !== null) {
        $conditions[] = $parsed->special->condition;
    }
    return new SearchPlan(
        $parsed,
        $ctx,
        search_condition_group('all', [
            ...$filters,
            ...$query->node_conditions,
            ...search_keyword_groups($matches, $or_flags),
        ]),
        search_condition_group('all', $conditions),
        $fields,
        $query->access_relations,
        $order,
        array_values(array_unique($query->sql_only_reasons)),
        $parsed->special === null && in_array($ctx->requested_order_by, ['', 'relevance'], true)
            && ($order[0]['field'] ?? null) === 'score'
    );
}

/**
 * Fetch indexed spellings in bulk only when an adapter needs the plan.
 *
 * @param Keyword[] $keywords Classified search terms
 * @return array<int, string> Indexed spellings keyed by keyword ref
 */
function search_plan_keyword_text(array $keywords): array
{
    $refs = [];
    foreach ($keywords as $keyword) {
        if ($keyword->expansion !== null) {
            foreach ([...$keyword->expansion->refs, ...$keyword->expansion->related_refs] as $ref) {
                $refs[$ref] = $ref;
            }
        }
    }
    $words = [];
    foreach (array_chunk($refs, 1000) as $batch) {
        $rows = ps_query(
            'SELECT ref, keyword FROM keyword WHERE ref IN (' . ps_param_insert(count($batch)) . ')',
            ps_param_fill($batch, 'i')
        );
        $words += array_column($rows, 'keyword', 'ref');
    }
    return $words;
}

/**
 * Whether a classified keyword participates in the contiguous OR group of keyword unions.
 *
 * @param Keyword $keyword Classified term
 *
 * @return bool
 */
function search_keyword_or_group(Keyword $keyword): bool
{
    return $keyword->kind === KeywordKind::Standard && $keyword->form->or
        && !$keyword->form->wildcards && !$keyword->form->omit && $keyword->form->empty_field === null;
}

/**
 * Group consecutive keyword matches with the same OR flag, shared by SQL union assembly and search plans.
 *
 * @param array  $items    Matches in keyword order
 * @param bool[] $or_flags Corresponding grouping flags
 *
 * @return array all/any groups; a flag change starts a new group, combined with AND by the caller
 */
function search_keyword_groups(array $items, array $or_flags): array
{
    $groups = [];
    $previous = null;
    foreach ($items as $i => $item) {
        $flag = $or_flags[$i];
        $operator = $flag ? 'any' : 'all';
        if ($previous !== $flag) {
            $groups[] = [$operator => []];
        }
        $groups[count($groups) - 1][$operator][] = $item;
        $previous = $flag;
    }
    return $groups;
}

/**
 * Resolve the contextual lookups behind user_access/user_grant and group_access/group_grant conditions.
 *
 * Each relation joins its resource key to the resource being searched, returns access (or resource for *_grant),
 * and is null when no row matches. The user relation excludes expired records. No access policy is left for an
 * adapter to infer from the identity: the complete row conditions are supplied here.
 *
 * @param int $user      User reference
 * @param int $usergroup Group reference
 *
 * @return array Relation descriptors
 */
function search_access_relations(int $user, int $usergroup): array
{
    return [
        'user_access' => [
            'source' => 'custom_access', 'resource_key' => 'resource',
            'where' => search_condition_group('all', [
                search_condition('user', 'equals', $user),
                search_condition_group('any', [
                    search_condition('user_expires', 'is_null'),
                    search_condition('user_expires', 'after_now'),
                ]),
                search_condition('access', 'not_equals', 2),
            ]),
        ],
        'group_access' => [
            'source' => 'custom_access', 'resource_key' => 'resource',
            'where' => search_condition_group('all', [
                search_condition('usergroup', 'equals', $usergroup),
                search_condition('access', 'not_equals', 2),
            ]),
        ],
    ];
}
