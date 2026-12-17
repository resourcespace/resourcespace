<?php

/**
 * Search providers for do_search().
 *
 * A search provider is a plugin that answers a search from an index of its own, in place of the keyword matching
 * in MySQL. do_search() asks providers through the search_provider hook once the base query is built and the
 * keywords are classified, and before any keyword is matched. It is told what the search asks for as data: the
 * keywords as they were read, and the restrictions that were written into the base query. A provider answers with
 * the resources that match and their order. Core loads the rows through the base query, so the permissions and
 * filters of the user apply to the results of a provider exactly as they do to a standard search, and shapes them
 * as it shapes any result.
 *
 * New adapters can implement search_provider_select: return a Closure accepting SearchProviderRequest and
 * returning SearchProviderResult|SearchProviderCandidateSource|null, or null when the plan is unsupported.
 * Selection does no external search. Core offers eligible special searches to search_provider_select_special.
 * Inspect $request->plan->parsed->special->name and return null for unsupported commands. The selected executor
 * returns a candidate source or null. Currently only plain !list is eligible, with membership in the plan filter.
 * SearchPlan::$provider_relevance allows provider text ranking for the leading score criterion only.
 * Plugin priority determines which closure executes. For ordinary searches without a selected closure,
 * core calls the original search_provider hook with its existing arguments and return semantics.
 * Both paths return null/no result to decline to MySQL; an empty SearchProviderResult is a final answer.
 */

use Montala\ResourceSpace\SearchPlan;
use Montala\ResourceSpace\SearchProviderCandidateSource;

/**
 * The most resources a provider may return in one answer. Each ref is bound twice in the statement that loads
 * the rows, and a prepared statement holds 65,535 parameters.
 */
define('SEARCH_PROVIDER_MAX_REFS', 30000);
const SEARCH_CANDIDATE_BATCH_SIZE = 250;
const SEARCH_CANDIDATE_MAX_BATCHES = 16;

/**
 * What a search provider is asked.
 */
final class SearchProviderRequest
{
    /**
     * @param ParsedSearch        $parsed       The search string, its keywords as typed and its node restrictions
     * @param Keyword[]           $keywords     The keywords as search_keyword_classify() reads them: each with its
     *                                          kind (standard, phrase, date, numeric range, fixed list, full
     *                                          text), the field it names, its nodes for a fixed list term and, in
     *                                          Keyword::$form, what its text asks for (omitted, wildcard,
     *                                          alternatives, empty field, dates, bounds, the words of a phrase). A
     *                                          Requeue keyword is followed later in the list by the terms it was
     *                                          split into; an Ignored one matches nothing
     * @param SearchRestriction[] $restrictions What limits the results whatever the keywords, in the order core
     *                                          applied it: one rule (SearchRule) and its values each. Two rules
     *                                          hand their SQL to a plugin hook, which may change it in ways the
     *                                          restriction does not show: AllWorkflowStates and Editable
     * @param SearchContext       $ctx          Who is searching and how: the rows wanted ($fetchrows, see
     *                                          setup_search_chunks()), the sort order, and the fields hidden from
     *                                          the user ($hidden_indexed_fields), in which no keyword may match
     * @param string              $order_by     Legacy SQL ORDER BY, retained for compatibility
     * @param SearchPlan|null     $plan         Complete resolved search. New adapters must translate this plan,
     *                                          including field scope and ordering,
     *                                          or decline. Candidate sources may defer base restrictions to Core.
     */
    public function __construct(
        public readonly ParsedSearch $parsed,
        public readonly array $keywords,
        public readonly array $restrictions,
        public readonly SearchContext $ctx,
        public readonly string $order_by,
        public readonly ?SearchPlan $plan = null,
    ) {
    }
}

/**
 * The answer of a search provider.
 */
final class SearchProviderResult
{
    /**
     * @param (int|string)[] $refs  Positive resource refs as integers or decimal digit strings in result order.
     *                              Supply the rows SearchContext::$fetchrows asks for, up to SEARCH_PROVIDER_MAX_REFS.
     *                              Use every match for -1, the first N for a limit of N and the requested chunk
     *                              for an [offset, count] pair.
     * @param int            $total The number of resources that match in all
     */
    public function __construct(
        public readonly array $refs,
        public readonly int $total,
    ) {
    }
}

/**
 * Normalise a provider reference before deduplication and visibility checks.
 *
 * @param mixed $ref Value supplied in a finished page or candidate batch
 * @return int|null Positive integer, or null for invalid or out-of-range values
 */
function search_provider_normalise_ref(mixed $ref): ?int
{
    if (is_int($ref)) {
        return $ref > 0 ? $ref : null;
    }
    return is_string($ref) && is_positive_int_loose($ref) ? (int) $ref : null;
}

/**
 * Build a plan only when an eligible provider hook is present, then load the rows of an answer.
 *
 * The ordinary selection hook skips special searches (a leading "!" except "!empty"), a
 * search for a resource number, a search a plugin has turned keyword matching off for, a search with a term that
 * nothing can match, nor a search for the SQL or for the disk usage total: those are answered as before. Keyword
 * usage is not logged for a search a provider answers, as no keyword of the keyword table was matched.
 *
 * Legacy SQL changes not represented in the plan prevent provider execution. Core rechecks returned refs with
 * the base query. If that check removes any ref, the provider page and total are discarded and MySQL answers;
 * silently trimming a provider page would give an incorrect page size and total. An empty provider answer is
 * final, whereas declining (null/no return from the hook) runs the MySQL fallback.
 *
 * @param ParsedSearch  $parsed Parsed search
 * @param SearchQuery   $query  Base query from search_query_base(), with its keywords classified
 * @param SearchContext $ctx    Search context
 *
 * @return array|false The result in the shape do_search() returns; false when no provider answered
 */
function search_run_provider(ParsedSearch $parsed, SearchQuery $query, SearchContext $ctx): array|false
{
    // The same test search_parse() uses to set a special search apart
    $special = str_starts_with($parsed->search, "!") && !str_starts_with($parsed->search, "!empty");
    if (!$query->match_keywords || $ctx->returnsql || $ctx->return_disk_usage) {
        return false;
    }
    $page = (string) ($GLOBALS['pagename'] ?? '');
    // Opt in per command. Preserve native special result shapes and existing plugin overrides.
    if (
        $special && (
            $parsed->special?->name !== 'list' || $parsed->special->values['all']
            || count($parsed->special->values['resources']) > SEARCH_PROVIDER_MAX_REFS
            || $parsed->keywords !== [] || $ctx->return_refs_only
            || $parsed->node_bucket !== [] || $parsed->node_bucket_not !== []
            || get_hook_functions('addspecialsearch', $page) !== []
        )
    ) {
        debug('do_search(): native special search');
        return false;
    }
    if ($query->sql_only_reasons !== []) {
        debug('do_search(): native SQL-only plan');
        return false;
    }
    $selection_hook = $special ? 'search_provider_select_special' : 'search_provider_select';
    if (
        get_hook_functions($selection_hook, $page) === []
        && ($special || get_hook_functions('search_provider', $page) === [])
    ) {
        return false;
    }
    foreach ($query->classified as $keyword) {
        if ($keyword->kind === KeywordKind::NoMatch) {
            // The standard query answers with no results; a provider must not turn this into an open search
            return false;
        }
    }

    $query->plan ??= search_plan_create($parsed, $ctx, $query);
    $request = new SearchProviderRequest(
        $parsed,
        array_values($query->classified),
        $query->restrictions,
        $ctx,
        $query->order_by,
        $query->plan
    );
    $provider = hook($selection_hook, '', [$request]);
    if ($special) {
        if (!($provider instanceof Closure)) {
            debug('do_search(): special search provider declined');
            return false;
        }
        $query = clone $query;
        $membership = search_condition_sql($parsed->special->condition);
        $query->restrictFilter($membership->sql, $membership->parameters);
    }
    $answer = $provider instanceof Closure ? $provider($request) : hook('search_provider', '', [$request]);
    if ($provider instanceof Closure && $answer instanceof SearchProviderCandidateSource) {
        return search_provider_candidates($answer, $query, $ctx, $special);
    }
    if ($special || !($answer instanceof SearchProviderResult)) {
        debug('do_search(): provider declined, continuing native search');
        return false;
    }

    $refs = [];
    foreach ($answer->refs as $value) {
        $ref = search_provider_normalise_ref($value);
        if ($ref !== null) {
            $refs[$ref] = $ref;
        }
    }
    $refs = array_values($refs);
    if (count($refs) > SEARCH_PROVIDER_MAX_REFS) {
        debug("do_search(): a search provider returned " . count($refs) . " resources, more than "
            . SEARCH_PROVIDER_MAX_REFS . "; using the standard query");
        return false;
    }
    setup_search_chunks($ctx->fetchrows, $offset, $limit);
    $expected = max(0, $answer->total - $offset);
    if ($limit >= 0) {
        $expected = min($expected, $limit);
    }
    if ($answer->total < 0 || count($refs) !== $expected) {
        debug('do_search(): provider returned an inconsistent page or total; using the standard query');
        return false;
    }

    $rows = [];
    if ($refs !== []) {
        $statement = search_provider_statement($query, $refs);
        $rows = ps_query($statement->sql, $statement->parameters);
    }
    if (array_map('intval', array_column($rows, 'ref')) !== $refs) {
        debug('do_search(): provider page failed core validation; using the standard query');
        return false;
    }
    debug('do_search(): finished provider result');
    return search_shape_result(["total" => $answer->total, "data" => $rows], $ctx);
}

/**
 * Count authorised candidates and keep the requested window in provider order.
 *
 * @param SearchProviderCandidateSource $source Selected provider's cursor
 * @param SearchQuery $query Resolved base query
 * @param SearchContext $ctx Search options and visibility context
 * @param bool $special Use special result shaping and hook arguments
 * @return array|false Shaped result, or false to restart through native search
 */
function search_provider_candidates(
    SearchProviderCandidateSource $source,
    SearchQuery $query,
    SearchContext $ctx,
    bool $special = false
): array|false {
    setup_search_chunks($ctx->fetchrows, $offset, $limit);
    $seen = $page = [];
    $total = 0;
    $examined = 0;
    $fallback = static function (string $reason, int $batches) use (&$examined): bool {
        debug("do_search(): candidate fallback reason={$reason} batches={$batches} refs={$examined}");
        return false;
    };
    // Bound both database and remote calls, even for providers returning short batches.
    for ($i = 0; $i < SEARCH_CANDIDATE_MAX_BATCHES; $i++) {
        try {
            $batch = $source->nextBatch(SEARCH_CANDIDATE_BATCH_SIZE);
        } catch (Exception $exception) {
            return $fallback('fetch_exception', $i + 1);
        }
        $examined += count($batch?->refs ?? []);
        if ($batch === null || count($batch->refs) > SEARCH_CANDIDATE_BATCH_SIZE) {
            return $fallback($batch === null ? 'fetch_failed' : 'oversized_batch', $i + 1);
        }
        $refs = [];
        foreach ($batch->refs as $value) {
            $ref = search_provider_normalise_ref($value);
            if ($ref === null) {
                return $fallback('invalid_ref', $i + 1);
            }
            if (!isset($seen[$ref])) {
                $refs[] = $ref;
                $seen[$ref] = true;
            }
        }
        if ($refs !== []) {
            $statement = search_provider_statement($query, $refs, true);
            $matches = ps_query($statement->sql, $statement->parameters);
            $allowed = array_flip(array_column($matches, 'ref'));
            // A provider ref cannot identify separate native access variants. Fall back even when
            // the affected resource is outside this page, so all pages and counts agree.
            if (count($allowed) !== count($matches)) {
                return $fallback('access_variants', $i + 1);
            }
            foreach ($refs as $ref) {
                if (isset($allowed[$ref])) {
                    if ($total >= $offset && ($limit < 0 || count($page) < $limit)) {
                        $page[] = $ref;
                    }
                    $total++;
                }
            }
        }
        if ($batch->exhausted) {
            $rows = [];
            foreach (array_chunk($page, SEARCH_CANDIDATE_BATCH_SIZE) as $chunk) {
                $statement = search_provider_statement($query, $chunk);
                $loaded = ps_query($statement->sql, $statement->parameters);
                if (array_map('intval', array_column($loaded, 'ref')) !== $chunk) {
                    return $fallback('page_changed', $i + 1);
                }
                array_push($rows, ...$loaded);
            }
            debug('do_search(): candidate result batches=' . ($i + 1) . ' refs=' . $examined);
            $result = ['total' => $total, 'data' => $rows];
            return $special
                ? search_special_shape_result($result, $ctx->fetchrows, $ctx->archive)
                : search_shape_result($result, $ctx);
        }
        if ($refs === []) {
            return $fallback('stalled', $i + 1);
        }
    }
    return $fallback('batch_limit', SEARCH_CANDIDATE_MAX_BATCHES);
}

/**
 * The statement that loads the rows of a provider's results: the base query restricted to the refs, in their
 * order.
 *
 * @param SearchQuery $query Base query from search_query_base(); it is not changed
 * @param int[]       $refs  Resource refs in result order; at least one
 * @param bool $identity_only Select only grouping columns, without ordering or display fields
 *
 * @return PreparedStatementQuery
 */
function search_provider_statement(SearchQuery $query, array $refs, bool $identity_only = false): PreparedStatementQuery
{
    $rows = clone $query;
    $rows->restrictConditions([search_condition('ref', 'in', $refs)]);
    if ($identity_only) {
        return search_query_compile_count($rows);
    }
    search_query_score($rows);

    // The ORDER BY follows the WHERE clause, so its parameters follow those of the filter
    $statement = search_query_compile_statement(
        $rows,
        " ORDER BY FIELD(r.ref, " . ps_param_insert(count($refs)) . ")"
    );
    $statement->parameters = array_merge($statement->parameters, ps_param_fill($refs, "i"));
    return $statement;
}
