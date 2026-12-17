<?php

/**
 * Query assembly for do_search().
 *
 * A SearchQuery accumulates the SELECT, JOIN and WHERE fragments of the main search query while the pipeline
 * steps in do_search() run. Each step is a plain function taking the SearchContext (caller, permissions and
 * configuration, see search_context.php) and the SearchQuery being built. A step that must end the search
 * early, for example to return a suggested search instead of results, returns a SearchStop.
 */

use Montala\ResourceSpace\SearchPlan;

/**
 * Typed early return from a search pipeline step: do_search() returns $result to its caller.
 */
final class SearchStop
{
    /**
     * @param string|array|false $result What do_search() returns to its caller
     * @param string             $reason Short machine readable reason, for debugging
     */
    public function __construct(
        public readonly string|array|false $result,
        public readonly string $reason,
    ) {
    }
}

/**
 * One member of the keyword matching UNION. Each union returns the resources matching a single keyword (or a
 * fixed list of keyword alternatives) together with a score. search_query_assemble_unions() combines the members
 * into one derived table and a condition stating which members must have matched.
 */
final class KeywordUnion
{
    /**
     * @param PreparedStatementQuery $sql      SELECT returning resource, [bit_or_condition] and score. The
     *                                         [union_index], [union_index_minus_one] and [bit_or_condition]
     *                                         placeholders are replaced during assembly.
     * @param bool                   $or_group True when a match on this member is an alternative to its
     *                                         neighbours: consecutive members with the same flag are grouped,
     *                                         OR'd together when the flag is true and AND'd when it is false, and
     *                                         a change of flag starts a new AND group.
     */
    public function __construct(
        public readonly PreparedStatementQuery $sql,
        public readonly bool $or_group,
    ) {
    }
}

/**
 * The main search query under construction.
 *
 * The final statement is assembled as
 *   {prefix} SELECT DISTINCT {score} score, {select} FROM resource r {join} WHERE {filter} GROUP BY ... ORDER BY {order_by} {suffix}
 * with the parameters of select, join and filter in that order.
 */
final class SearchQuery
{
    public const TYPE_JOIN = ' JOIN resource_type AS rty ON r.resource_type = rty.ref ';
    public const DIMENSIONS_JOIN =
        ' JOIN resource_dimensions dim ON dim.resource = r.ref AND dim.preview_size IS NULL ';

    /** Base joins plus exact nodes and grouped keyword matches, without extra joins that could multiply rows. */
    public string $ranking_joins = '';
    /** Whether an unrestricted browse can group grants before joining the resource table. */
    public bool $broad_browse = false;
    /** Sum of the selected node hit columns before aggregation. */
    public string $node_hits = '';
    /** Standard display columns before hooks and the final hit count, empty for custom projections. */
    public string $display_columns = '';
    /** Access columns including resultant_access, evaluated before limiting a ranked page. */
    public string $access_projection = '';
    /** Columns selected for each resource (without the leading score column) */
    public PreparedStatementQuery $select;
    /** The group_access and user_access columns within $select, needed by the GROUP BY; used by the count statement */
    public string $access_columns = '';
    /** JOIN clauses appended after "FROM resource r" */
    public PreparedStatementQuery $join;
    /** WHERE conditions, AND'd together */
    public PreparedStatementQuery $filter;
    /** Expression giving the hit count of a resource; selected as total_hit_count */
    public string $hitcount_select = 'r.hit_count';
    /** Relevance expression selected as score and available to ORDER BY */
    public string $score = 'r.hit_count';
    /** ORDER BY clause body */
    public string $order_by = '';
    /** True when the ORDER BY refers to metadata field columns, which must then be selected even for refs-only searches */
    public bool $order_needs_fields = false;
    /** Outer query wrapper used when summing disk usage */
    public string $prefix = '';
    public string $suffix = '';
    /** @var KeywordUnion[] Keyword matching unions, in keyword order */
    public array $unions = [];
    /** @var int[] Keyword refs matched, for log_keyword_usage() */
    public array $keywords_used = [];
    /**
     * @var string[] Parsed keywords followed by any terms split during classification
     */
    public array $keywords = [];
    /**
     * @var string[] Keywords that could not be matched, keyed by their index in $keywords: "" to suggest dropping
     *               the word, or a sound-alike keyword wrapped in <i></i>
     */
    public array $unresolved = [];
    /**
     * @var array Node restrictions as [AND group] => [node refs to OR]: the node tokens from the search string plus
     *            the nodes resolved from legacy "fixedlistfield:value" keywords
     */
    public array $node_bucket = [];
    /** @var array[] Node membership conditions shared by SQL and the provider plan */
    public array $node_conditions = [];
    /** Number of keywords that added a join or union; used to make join aliases unique */
    public int $join_count = 0;
    /** Alias number of the join to the configured date field shared by basicyear/basicmonth/basicday keywords, once added */
    public ?int $basic_date_join = null;
    /** @var string[] Values of basicyear/basicmonth/basicday keywords keyed by 'year', 'month' and 'day' */
    public array $basic_date_parts = [];
    /**
     * @var Keyword[] The classification of each entry of $keywords, by the same index; filled by
     *                search_query_classify()
     */
    public array $classified = [];
    /**
     * False when the keywords are not to be matched: a search for a resource number, or a plugin has turned
     * keyword matching off through the $keysearch global in the search_pipeline_setup hook
     */
    public bool $match_keywords = true;
    /**
     * @var SearchRestriction[] The restrictions written into the query so far, in the order they were applied;
     *                          filled by search_query_restrict()
     */
    public array $restrictions = [];
    /** @var array[] Resolved conditions, shared with external search adapters */
    public array $conditions = [];
    /** Plugin and candidate constraints retained when a special search replaces the core filter. */
    public ?PreparedStatementQuery $plugin_filter = null;
    /** @var PreparedStatementQuery[] Joins needed by the predicate if a builder replaces the core joins. */
    public array $plugin_joins = [];
    /** @var array Contextual custom-access lookups used by the resolved conditions */
    public array $access_relations = [];
    /** @var array<int, array|false> Saved filters resolved once for all uses in this query */
    public array $saved_filters = [];
    /** @var string[] SQL hook changes which are not represented by the resolved conditions */
    public array $sql_only_reasons = [];
    /** @var array[] Resolved ordering criteria */
    public array $order_criteria = [];
    /** Resource reference promoted ahead of ordinary ordering when a number is searched as a keyword */
    public ?int $promoted_ref = null;
    /** Resolved search, built only for an eligible provider hook */
    public ?SearchPlan $plan = null;

    public function __construct()
    {
        $this->select = new PreparedStatementQuery();
        $this->join = new PreparedStatementQuery();
        $this->filter = new PreparedStatementQuery();
    }

    /**
     * A copy has its own SELECT, JOIN and WHERE fragments, so adding to them leaves the original as it was.
     */
    public function __clone()
    {
        $this->select = clone $this->select;
        $this->join = clone $this->join;
        $this->filter = clone $this->filter;
    }

    /**
     * Append columns to the SELECT list. Fragments carry their own leading comma, matching the plugin hooks that
     * append to the select.
     *
     * @param string $sql        Column expressions, with placeholders
     * @param array  $parameters Bound parameters for the expressions (type/value pairs)
     */
    public function addSelect(string $sql, array $parameters = []): void
    {
        $this->select->sql .= $sql;
        $this->select->parameters = array_merge($this->select->parameters, $parameters);
    }

    /**
     * Append a condition to the WHERE clause, adding AND when a condition is already present. Empty SQL is ignored.
     *
     * @param string $sql        Condition, with placeholders
     * @param array  $parameters Bound parameters for the condition (type/value pairs)
     */
    public function andFilter(string $sql, array $parameters = []): void
    {
        if ($sql === '') {
            return;
        }
        if ($this->filter->sql != '') {
            $this->filter->sql .= ' AND ';
        }
        $this->filter->sql .= $sql;
        $this->filter->parameters = array_merge($this->filter->parameters, $parameters);
    }

    /**
     * Bracket the conditions so far and AND a condition to them, so that it limits the results whatever those
     * conditions contain.
     *
     * @param string $sql        Condition, with placeholders
     * @param array  $parameters Bound parameters for the condition (type/value pairs)
     */
    public function restrictFilter(string $sql, array $parameters = []): void
    {
        $this->filter->sql = ($this->filter->sql === '' ? '' : '(' . $this->filter->sql . ') AND ') . $sql;
        $this->filter->parameters = array_merge($this->filter->parameters, $parameters);
    }

    /**
     * Apply resolved conditions together before paging and counting.
     *
     * @param array[] $conditions Predicates to AND with the existing filter
     * @return PreparedStatementQuery The added predicate for searches that replace the core filter
     */
    public function restrictConditions(array $conditions): PreparedStatementQuery
    {
        $sql = search_condition_sql(search_condition_group('all', $conditions));
        array_push($this->conditions, ...$conditions);
        $this->restrictFilter($sql->sql, $sql->parameters);
        return $sql;
    }

    /**
     * Place a condition at the start of the WHERE clause, AND'd with the existing conditions. Empty SQL is ignored.
     *
     * @param string $sql        Condition, with placeholders
     * @param array  $parameters Bound parameters for the condition (type/value pairs)
     */
    public function prependFilter(string $sql, array $parameters = []): void
    {
        if ($sql === '') {
            return;
        }
        if ($this->filter->sql != '') {
            $sql .= ' AND ';
        }
        $this->filter->sql = $sql . $this->filter->sql;
        $this->filter->parameters = array_merge($parameters, $this->filter->parameters);
    }

    /**
     * Append a JOIN clause.
     *
     * @param string $sql        JOIN clause including a leading space
     * @param array  $parameters Bound parameters for the clause (type/value pairs)
     */
    public function addJoin(string $sql, array $parameters = []): void
    {
        $this->join->sql .= $sql;
        $this->join->parameters = array_merge($this->join->parameters, $parameters);
    }

    /**
     * Place a JOIN clause before the existing ones.
     *
     * @param string $sql        JOIN clause including a leading space
     * @param array  $parameters Bound parameters for the clause (type/value pairs)
     */
    public function prependJoin(string $sql, array $parameters = []): void
    {
        $this->join->sql = $sql . $this->join->sql;
        $this->join->parameters = array_merge($parameters, $this->join->parameters);
    }

    /**
     * Queue further keywords for matching, after those already listed. search_query_classify() iterates by index,
     * so keywords queued while it runs are processed in the same pass.
     *
     * @param string[] $keywords Keyword texts
     */
    public function addKeywords(array $keywords): void
    {
        $this->keywords = array_merge($this->keywords, $keywords);
    }

    /**
     * Add a keyword union member. Members are assembled by search_query_assemble_unions().
     */
    public function addUnion(KeywordUnion $union): void
    {
        $this->unions[] = $union;
    }
}

/**
 * Build the part of the search query that does not depend on the search terms: what was asked for, what the user
 * may see and which columns are returned.
 *
 * Runs these steps in order: ORDER BY validation, the base filter (search_query_filter()), the collection
 * restriction, the disk usage wrapper, custom access joins, the selected columns, the resource type order, the
 * search_pipeline_setup hook, the $heightmin join, the user's search and edit filters and the featured collections
 * restriction. Plugins see the query through the hook after the selected columns are set.
 *
 * The result is a complete query for every resource the user may be shown. search_query_match() narrows it to the
 * search terms; a search provider's results are loaded through it as it is (search_run_provider()).
 *
 * @param ParsedSearch  $parsed Parsed search
 * @param SearchContext $ctx    Search context
 *
 * @return SearchQuery
 */
function search_query_base(ParsedSearch $parsed, SearchContext $ctx): SearchQuery
{
    // Plugin-facing flag: the 'search_pipeline_setup' hook may set this to false to disable keyword matching
    global $keysearch;

    $query = new SearchQuery();
    $query->keywords = $parsed->keywords;
    $query->node_bucket = $parsed->node_bucket;

    // The select step needs order_needs_fields from here
    search_query_order($parsed, $ctx, $query);

    // The base filter: what was asked for and what the user may see; the same clauses apply to special searches
    search_query_filter($parsed->search, $ctx, $query);
    search_query_collection_members($ctx, $query);
    search_query_disk_usage($ctx, $query);
    search_query_access($ctx, $query);
    if ($ctx->exclude_confidential_overrides && !$ctx->sees_all_access && !$ctx->access_override) {
        $query->filter = $query->filter->withStatement(search_custom_access_visibility(
            $ctx->resource_types,
            $ctx->custom_access_mode,
            $ctx->custom_access_edit_refs
        ));
        // Native edit checks cannot be represented by an external provider's condition tree.
        $query->sql_only_reasons[] = 'effective_custom_access';
    }
    search_query_select($ctx, $query);
    $query->ranking_joins = $query->join->sql;
    $query->broad_browse = $parsed->search === '' && $parsed->node_bucket === [] && $parsed->node_bucket_not === []
        && $parsed->keywords === [] && $ctx->resource_collection === null && $ctx->candidate_refs === null
        && !$ctx->recent_search_daylimit && !$ctx->editable_only && $ctx->search_filter_id === null;

    # Do not process keywords if a numeric search is provided (resource ID)
    $keysearch = !($ctx->search_for_number && is_numeric($parsed->search));
    $before = [$query->join->sql, $query->join->parameters, $query->filter->sql, $query->filter->parameters];
    hook("search_pipeline_setup", "", array($parsed->search, $query->select, $query->join, $query->filter, ""));
    if ($before !== [$query->join->sql, $query->join->parameters, $query->filter->sql, $query->filter->parameters]) {
        $query->sql_only_reasons[] = 'search_pipeline_setup';
    }
    $query->match_keywords = (bool) $keysearch;
    // After the hook: a plugin may have joined the dimensions for the $heightmin filter itself
    search_query_media_join($ctx, $query);

    search_query_user_filters($ctx, $query);
    search_query_featured_only($parsed, $ctx, $query);
    // Hooks append resolved conditions to this shared list; every plugin's constraints are retained.
    $conditions = new ArrayObject();
    hook('search_conditions', '', [$conditions, $parsed, $ctx]);
    // A special search may replace the core visibility rules, but must still respect the candidate set.
    if ($ctx->candidate_refs !== null) {
        $conditions[] = search_condition('ref', 'in', $ctx->candidate_refs);
    }
    if (count($conditions) > 0) {
        $parts = array_values($conditions->getArrayCopy());
        $query->plugin_filter = $query->restrictConditions($parts);
        search_query_plugin_joins($ctx, $query, $parts);
    }
    return $query;
}

/**
 * Narrow the base query to the search terms: keyword matching, node restrictions, keyword union assembly, the
 * score columns and the resource number order.
 *
 * The steps depend on each other and are called in the only order that works; the dependencies are noted inline.
 *
 * @param ParsedSearch  $parsed Parsed search
 * @param SearchContext $ctx    Search context
 * @param SearchQuery   $query  Base query from search_query_base(), with its keywords classified
 *
 * @return SearchStop|null A suggested search when a keyword could not be matched, otherwise null
 */
function search_query_match(ParsedSearch $parsed, SearchContext $ctx, SearchQuery $query): ?SearchStop
{
    if ($query->match_keywords) {
        search_query_keywords($ctx, $query);
    }
    search_query_nodes($query);
    $stop = search_query_unresolved($parsed, $query);
    if ($stop !== null) {
        return $stop;
    }
    search_query_assemble_unions($query);
    // After nodes (hit count expression) and unions (summed keyword score)
    search_query_score($query);
    search_query_number_first($parsed, $ctx, $query);
    return null;
}

/**
 * Pipeline step: restrict the results to the members of a collection, whatever the search
 * (the $resource_collection parameter of do_search()).
 *
 * @param SearchContext $ctx   Search context
 * @param SearchQuery   $query Query under construction; filter is updated
 */
function search_query_collection_members(SearchContext $ctx, SearchQuery $query): void
{
    if ($ctx->resource_collection === null) {
        return;
    }
    search_query_restrict(
        new SearchRestriction(SearchRule::CollectionMembers, ['collection' => $ctx->resource_collection]),
        $query
    );
}

/**
 * Pipeline step: when the disk used by the results is asked for, wrap the query in an outer query that sums it.
 *
 * @param SearchContext $ctx   Search context
 * @param SearchQuery   $query Query under construction; prefix and suffix are set
 */
function search_query_disk_usage(SearchContext $ctx, SearchQuery $query): void
{
    if (!$ctx->return_disk_usage) {
        return;
    }
    $query->prefix = "SELECT sum(disk_usage) total_disk_usage, count(*) total_resources, resourcelist.ref,"
        . " resourcelist.score, resourcelist.user_rating, resourcelist.total_hit_count FROM (";
    $query->suffix = ") resourcelist";
}

/**
 * Pipeline step: join the resource type of each resource and select its position, for ordering by resource type.
 *
 * @param SearchQuery $query Query under construction; join and select are updated
 */
function search_query_type_order(SearchQuery $query): void
{
    $query->addJoin(SearchQuery::TYPE_JOIN);
    $query->addSelect(", rty.order_by ");
}

/**
 * Pipeline step: a search for a number when $config_search_for_number is off is a normal search that shows the
 * resource with that ref first.
 *
 * @param ParsedSearch  $parsed Parsed search
 * @param SearchContext $ctx    Search context
 * @param SearchQuery   $query  Query under construction; order_by is updated
 */
function search_query_number_first(ParsedSearch $parsed, SearchContext $ctx, SearchQuery $query): void
{
    if ($query->promoted_ref !== null) {
        $query->order_by = "(r.ref='" . $parsed->search . "') desc," . $query->order_by;
    }
}

/**
 * Pipeline step: join the custom access records of the user and their group so that custom access can be
 * evaluated in the query, and exclude custom access resources without a matching record.
 *
 * Not needed when the user sees all resources ("v" permission) or access is overridden.
 *
 * @param SearchContext $ctx   Search context
 * @param SearchQuery   $query Query under construction; join and filter are updated
 */
function search_query_access(SearchContext $ctx, SearchQuery $query): void
{
    if ($ctx->sees_all_access || $ctx->access_override) {
        return;
    }
    search_query_restrict(
        new SearchRestriction(SearchRule::CustomAccess, ['user' => $ctx->userref, 'usergroup' => $ctx->usergroup]),
        $query
    );
}

/**
 * Pipeline step: the columns selected for each resource: the resource table columns, plugin additions
 * (modifyselect and modifyselect2 hooks), disk usage when requested, the custom access columns and resultant
 * access for this user, and the metadata field columns the user may view.
 *
 * @param SearchContext $ctx   Search context
 * @param SearchQuery   $query Query under construction; select is set
 */
function search_query_select(SearchContext $ctx, SearchQuery $query): void
{
    $query->addSelect(
        "r.ref, r.resource_type, r.has_image, r.is_transcoding, r.creation_date, r.rating, r.user_rating,"
        . " r.user_rating_count, r.user_rating_total, r.file_extension, r.preview_extension, r.image_red, r.image_green,"
        . " r.image_blue, r.blurhash, r.thumb_width, r.thumb_height, r.archive, r.access, r.colour_key, r.created_by,"
        . " r.file_modified,"
        . " r.file_checksum, r.request_count, r.new_hit_count, r.expiry_notification_sent, r.preview_tweaks, r.file_path,"
        . " r.modified, r.file_size "
    );

    $modified_select = hook('modifyselect');
    $query->addSelect($modified_select ? $modified_select : '');      // modify select hook 1

    $modified_select2 = hook('modifyselect2');
    $query->addSelect($modified_select2 ? $modified_select2 : '');    // modify select hook 2

    $query->addSelect($ctx->return_disk_usage ? ',r.disk_usage' : '');      // disk usage

    $resource_columns = strlen($query->select->sql);
    // Get custom group and user access rights if available to generate resultant_access,
    // otherwise select null values so columns can still be used regardless
    // This can then be passed through  to access checking functions in order to eliminate many single queries.
    if (!$ctx->sees_all_access && !$ctx->access_override) {
        // Get custom access
        $query->access_columns = ",rca.access group_access,rca2.access user_access ";
        $query->addSelect($query->access_columns);
        if (!$ctx->sees_restricted && !$ctx->internal_share) {
            // Restrict all resources by default
            if ($ctx->derestrict_filter_id !== null) {
                // Add exemption for custom access
                $condition = search_query_saved_filter($query, $ctx->derestrict_filter_id);
                $derestrict_filter_sql = $condition === false ? false : search_condition_sql($condition);
                if ($derestrict_filter_sql instanceof PreparedStatementQuery) {
                    $access_sql = "CASE WHEN " . $derestrict_filter_sql->sql . " THEN 0 ELSE 1 END";
                    $query->addSelect(
                        ", LEAST(IFNULL(rca.access, $access_sql), IFNULL(rca2.access, $access_sql)) resultant_access ",
                        array_merge($derestrict_filter_sql->parameters, $derestrict_filter_sql->parameters)
                    );
                }
            } else {
                // Set access to restricted unless custom access is set
                $query->addSelect(", LEAST(IFNULL(rca.access, 1), IFNULL(rca2.access, 1)) resultant_access ");
            }
        } elseif (count($ctx->x_restricted_types) > 0) {
            // Consider X permission else apply standard resultant_access for this user based on resource access and custom access
            // Custom access can override X permission. Note: rows not returned for custom access "Confidential" so X can't increase access here.
            $case_sql = ", CASE ";
            $case_parameters = [];
            foreach ($ctx->x_restricted_types as $sql_restricted_type) {
                $case_sql .= "WHEN resource_type = ? THEN LEAST(IFNULL(rca.access, 1), IFNULL(rca2.access, 1)) ";
                $case_parameters[] = 'i';
                $case_parameters[] = $sql_restricted_type;
            }
            $case_sql .= "ELSE LEAST(IFNULL(rca.access, r.access), IFNULL(rca2.access, r.access)) END resultant_access ";
            $query->addSelect($case_sql, $case_parameters);
        } else {
            $query->addSelect(", LEAST(IFNULL(rca.access, r.access), IFNULL(rca2.access, r.access)) resultant_access ");
        }
    } else {
        $query->access_columns = ", null group_access, null user_access ";
        $query->addSelect($query->access_columns);
        $query->addSelect(", r.access resultant_access ");
    }

    $query->access_projection = substr($query->select->sql, $resource_columns);

    # Add the metadata field columns (not when returning refs only, unless the ORDER BY needs them)
    $joins = (!$ctx->return_refs_only || $query->order_needs_fields) ? get_resource_table_joins() : array();
    foreach ($joins as $datajoin) {
        if (metadata_field_view_access($datajoin) || $datajoin == $ctx->view_title_field) {
            $query->addSelect(", r.field{$datajoin} ");
        }
    }

    search_query_type_order($query);
    if (!$modified_select && !$modified_select2 && !$ctx->return_disk_usage) {
        $query->display_columns = $query->select->sql;
    }
}

/**
 * Pipeline step: the relevance score and the total_hit_count column.
 *
 * Must follow search_query_nodes(), which folds node hit counts into the hit count expression, and
 * search_query_assemble_unions(), whose summed keyword score takes precedence as the relevance score.
 *
 * @param SearchQuery $query Query under construction; score is set and select is updated
 */
function search_query_score(SearchQuery $query): void
{
    # Use amalgamated resource_keyword hitcounts for scoring (relevance matching based on previous user activity)
    $query->score = $query->unions !== [] ? "h.score" : $query->hitcount_select;
    $query->addSelect(", " . $query->hitcount_select . " total_hit_count");
}

/**
 * Pipeline step: users with the "J" permission can only search resources that belong to featured collections.
 * Doesn't apply to the user's special upload collection, to allow for upload then edit mode.
 *
 * @param ParsedSearch  $parsed Parsed search
 * @param SearchContext $ctx    Search context
 * @param SearchQuery   $query  Query under construction; join is updated
 */
function search_query_featured_only(ParsedSearch $parsed, SearchContext $ctx, SearchQuery $query): void
{
    $upload_collection = '!collection' . (0 - $ctx->userref);
    if (!$ctx->featured_only || $parsed->search == $upload_collection) {
        return;
    }
    // True when every featured collection is open to the user, false when none is, otherwise those that are
    $allowed = compute_featured_collections_access_control();
    search_query_restrict(
        new SearchRestriction(
            SearchRule::FeaturedOnly,
            ['collections' => $allowed === true ? null : (is_array($allowed) ? $allowed : [])]
        ),
        $query
    );
}

/**
 * Compile the query into the statement that returns the ordered results.
 *
 * @param SearchQuery $query Built query
 *
 * @return PreparedStatementQuery
 */
function search_query_compile(SearchQuery $query): PreparedStatementQuery
{
    return search_query_compile_statement($query, " ORDER BY " . $query->order_by);
}

/**
 * Compile the native results after providers and special searches have declined. Keep the full
 * statement for SQL callers, custom projections and extra joins that can multiply rows.
 *
 * @param SearchQuery $query Built query
 * @param SearchContext $ctx Resolved options
 * @return array{PreparedStatementQuery, bool, ?PreparedStatementQuery} Results, whether the page is already
 *     limited, and the matching count when the ranked query uses different joins.
 */
function search_query_compile_native(SearchQuery $query, SearchContext $ctx): array
{
    if (
        $ctx->returnsql || $query->display_columns === ''
        || $query->select->sql !== $query->display_columns . ', ' . $query->hitcount_select . ' total_hit_count'
    ) {
        return [search_query_compile($query), false, null];
    }

    // The count keys already identify each result, including separate access variants of the same ref.
    $all_refs = $ctx->return_refs_only && $ctx->fetchrows === -1;
    $order = ' ORDER BY ' . $query->order_by;
    if ($all_refs && $query->order_by === 'r.ref ' . $ctx->sort) {
        return [search_query_compile_count($query)->withStatement(new PreparedStatementQuery($order)), false, null];
    }

    if ($query->join->sql !== $query->ranking_joins) {
        return [search_query_compile($query), false, null];
    }

    $unique = $query->access_relations === [];
    setup_search_chunks($ctx->fetchrows, $offset, $limit);
    $rank_refs = $all_refs && $ctx->native_ref_list && $unique;
    $native_order = in_array($ctx->requested_order_by, ['', 'relevance'], true)
        && get_hook_functions('modifyorderarray') === []
        && get_hook_functions('search_order_criteria') === []
        && get_hook_functions('search_pipeline_setup') === [];
    if ($native_order && !$unique) {
        // Break ties between access variants identically on paged and unpaged searches.
        $order .= ', user_access ASC, group_access ASC';
    }
    if (
        $native_order && ($rank_refs || (!$ctx->return_refs_only && $limit > 0))
        && str_contains($query->access_projection, ' resultant_access')
    ) {
        $count = null;
        $hits = $query->hitcount_select;
        if ($unique) {
            // Exact node joins match once. Preserve SUM's decimal type and NULL propagation.
            if ($query->node_hits !== '') {
                $hits = "(CAST(r.hit_count AS DECIMAL(32, 0)) + ({$query->node_hits}))";
            }
            $from = search_query_source($query);
        } elseif ($query->broad_browse) {
            // For a broad browse, materialise each grant once. Narrow searches use indexed lookups instead.
            $query = clone $query;
            $query->join = new PreparedStatementQuery();
            foreach ($query->access_relations as $name => $relation) {
                $join = search_access_join($name, $relation, grouped: true);
                $query->addJoin($join->sql, $join->parameters);
            }
            $query->addJoin(SearchQuery::TYPE_JOIN);
            $from = search_query_source($query);
            $count = search_query_compile_count($query, grouped_grants: true);
        } else {
            $from = search_query_compile_from($query);
        }
        // Resolve grants and aggregate scores before LIMIT. Joining grants again for the display
        // columns would multiply rows and change the scores of resources with several grants.
        $access = $unique ? '' : $query->access_projection;
        $score = $query->unions === [] ? $hits : $query->score;
        $ranked = "SELECT r.ref, {$score} score, {$hits} total_hit_count{$access}" . $from . $order;
        if (!$rank_refs) {
            $display = $unique ? $query->display_columns : str_replace(
                $access,
                ', ranked.group_access, ranked.user_access, ranked.resultant_access',
                $query->display_columns
            );
            $page = sql_limit($offset, $limit);
            $ranked = "SELECT ranked.score, {$display}, ranked.total_hit_count"
                . " FROM ({$ranked} {$page}) ranked JOIN resource r ON r.ref = ranked.ref"
                . SearchQuery::TYPE_JOIN . $order;
        }
        return [new PreparedStatementQuery($ranked, search_query_parameters($query)), !$rank_refs, $count];
    }

    return [search_query_compile_statement($query, $order, $unique), false, null];
}

/**
 * Count or list one row per result without fetching metadata or evaluating scores.
 * The type join, exact nodes and grouped keyword matches preserve unique refs without custom grants.
 *
 * @param SearchQuery $query Built query
 * @param bool $grouped_grants Whether the joins already yield distinct access variants
 * @return PreparedStatementQuery
 */
function search_query_compile_count(SearchQuery $query, bool $grouped_grants = false): PreparedStatementQuery
{
    if ($query->prefix !== '') {
        return search_query_compile_statement($query, ' ');
    }
    $access = $query->access_relations === [] ? '' : $query->access_columns;
    $distinct = $grouped_grants || ($access === '' && $query->join->sql === $query->ranking_joins) ? '' : 'DISTINCT ';
    return new PreparedStatementQuery(
        "SELECT {$distinct}r.ref{$access}" . search_query_source($query),
        array_merge($query->join->parameters, $query->filter->parameters)
    );
}

/**
 * Collect parameters in statement order, including access expressions in the select list.
 *
 * @param SearchQuery $query Built query
 * @return array Alternating parameter types and values
 */
function search_query_parameters(SearchQuery $query): array
{
    return array_merge($query->select->parameters, $query->join->parameters, $query->filter->parameters);
}

/**
 * The full statement selecting every column, wrapped in the disk usage prefix and suffix when set.
 *
 * @param SearchQuery $query Built query
 * @param string $tail Text between the GROUP BY and the suffix
 * @param bool $unique Whether the joins already guarantee one row per resource
 * @return PreparedStatementQuery
 */
function search_query_compile_statement(SearchQuery $query, string $tail, bool $unique = false): PreparedStatementQuery
{
    $distinct = $unique ? '' : 'DISTINCT ';
    return new PreparedStatementQuery(
        $query->prefix
            . "SELECT {$distinct}{$query->score} score, " . $query->select->sql
            . search_query_compile_from($query, $unique)
            . $tail
            . $query->suffix,
        search_query_parameters($query)
    );
}

/**
 * The FROM and WHERE clauses shared by results and counts.
 *
 * @param SearchQuery $query Built query
 * @return string
 */
function search_query_source(SearchQuery $query): string
{
    return " FROM resource r" . $query->join->sql . " WHERE " . $query->filter->sql;
}

/**
 * Group access variants separately. Even a single node needs SUM for the original score type and NULLs.
 *
 * @param SearchQuery $query Built query
 * @param bool $unique Whether joins guarantee one row per resource
 * @return string FROM, WHERE and any required GROUP BY clause
 */
function search_query_compile_from(SearchQuery $query, bool $unique = false): string
{
    $from = search_query_source($query);
    if (!$unique) {
        return $from . ' GROUP BY r.ref, user_access, group_access';
    }
    return $query->hitcount_select === 'r.hit_count' ? $from : $from . ' GROUP BY r.ref';
}

/**
 * Resolve explicit and fixed-list nodes into required groups and exclusions. Keep the original groups on
 * SearchQuery for external_search, including repeated nodes which contribute separately to native scoring.
 *
 * @param array $groups Positive node buckets
 * @param array $excluded Nodes excluded from the whole search
 * @param bool $require_all Whether each node within a bucket must match
 * @return array[] Ordered node conditions
 */
function search_node_conditions(array $groups, array $excluded, bool $require_all): array
{
    $conditions = [];
    foreach ($groups as $group) {
        if ($require_all) {
            foreach ($group as $node) {
                $conditions[] = search_condition('nodes', 'in', [(int) $node]);
            }
        } else {
            $conditions[] = search_condition('nodes', 'in', array_map('intval', $group));
        }
    }
    if ($excluded !== []) {
        $conditions[] = search_condition('nodes', 'not_in', array_map('intval', $excluded));
    }
    return $conditions;
}

/**
 * Join each required group once for scoring. Exclusions contribute no hit count.
 *
 * @param SearchQuery $query Query receiving the node joins, hit count and exclusions
 * @return void
 */
function search_query_nodes(SearchQuery $query): void
{
    $hits = [];
    foreach ($query->node_conditions as $condition) {
        $nodes = $condition['value'];
        $placeholders = ps_param_insert(count($nodes));
        $parameters = ps_param_fill($nodes, 'i');
        if ($condition['operator'] === 'not_in') {
            $query->prependFilter(
                'NOT EXISTS (SELECT `resource`, node FROM `resource_node` WHERE r.ref=`resource` AND `node` IN ('
                    . $placeholders . '))',
                $parameters
            );
            continue;
        }
        // A single (resource, node) pair is unique. An OR group can add several rows per resource.
        $single_match = count($nodes) === 1 && $query->join->sql === $query->ranking_joins;
        $alias = 'rn' . count($hits);
        $query->addJoin(
            " JOIN `resource_node` $alias ON r.`ref`=$alias.`resource` AND $alias.`node` IN ($placeholders)",
            $parameters
        );
        if ($single_match) {
            $query->ranking_joins = $query->join->sql;
        }
        $hits[] = "$alias.hit_count";
    }

    if ($hits !== []) {
        $query->node_hits = implode(' +', $hits);
        $query->hitcount_select = '(SUM(' . $query->hitcount_select . ') + SUM(' . $query->node_hits . ')) ';
    }
}

/**
 * Pipeline step: when a keyword could not be matched, stop and suggest an alternative search.
 *
 * The suggestion is the parsed keywords with each unmatched keyword (SearchQuery::$unresolved) replaced by its
 * sound-alike, or dropped.
 *
 * @param ParsedSearch $parsed Parsed search; the keywords and the separator used in the search string are read
 * @param SearchQuery  $query  Query under construction; unresolved and keywords are read
 *
 * @return SearchStop|null Null when every keyword matched; otherwise the suggested search ("" when there is
 *                         nothing to suggest)
 */
function search_query_unresolved(ParsedSearch $parsed, SearchQuery $query): ?SearchStop
{
    if ($query->unresolved === []) {
        return null;
    }
    $suggested = $parsed->keywords;
    foreach ($query->unresolved as $index => $suggestion) {
        $suggested[$index] = $suggestion;
    }
    if ($suggested == $query->keywords) {
        debug("No alternative keywords to suggest.");
        return new SearchStop("", 'nothing_to_suggest');
    }

    $suggestjoin = (strpos($parsed->search, ",") === false) ? " " : ", ";
    $suggest = "";
    foreach ($suggested as $suggestion) {
        if ($suggestion != "") {
            if ($suggest != "") {
                $suggest .= $suggestjoin;
            }
            $suggest .= $suggestion;
        }
    }
    debug("Suggesting $suggest");
    return new SearchStop($suggest, 'suggest');
}

/**
 * Pipeline step: apply the user's search filter and, for editable-only searches, the edit filter.
 *
 * Legacy text filters were migrated to filter IDs when the SearchContext was created, see
 * resolve_user_search_filter().
 *
 * A search filter that cannot be loaded ends the request with a message, see search_query_restrict().
 *
 * @param SearchContext $ctx   Search context
 * @param SearchQuery   $query Query under construction; filter is updated
 */
function search_query_user_filters(SearchContext $ctx, SearchQuery $query): void
{
    if ($ctx->search_filter_id !== null) {
        search_query_restrict(
            new SearchRestriction(SearchRule::SearchFilter, ['filter' => $ctx->search_filter_id]),
            $query
        );
    }

    if ($ctx->editable_only && $ctx->edit_filter_id !== null) {
        search_query_restrict(
            new SearchRestriction(SearchRule::EditFilter, [
                'filter' => $ctx->edit_filter_id,
                'exceptions' => search_edit_filter_exceptions($ctx, $query->restrictions),
            ]),
            $query
        );
    }
}

/**
 * Pipeline step: combine the keyword unions into one derived table joined to the resource table.
 *
 * Each union member selects its matching resources with a keyword_N_found flag; the derived table "h" groups them
 * by resource, summing the score and OR'ing the flags. A condition on the flags, following the members'
 * KeywordUnion::$or_group grouping, is added to the WHERE clause. search_query_score() then selects the summed
 * score as the relevance score. Does nothing when there are no unions.
 *
 * @param SearchQuery $query Query under construction; join and filter are updated
 */
function search_query_assemble_unions(SearchQuery $query): void
{
    $count = count($query->unions);
    if ($count === 0) {
        return;
    }

    $union_sql = [];
    $union_params = [];
    $aggregation = [];
    $criteria = [];
    foreach ($query->unions as $i => $union) {
        $index = $i + 1;
        $bit_or_condition = "";
        for ($y = 1; $y <= $count; $y++) {
            if ($index == $y) {
                $bit_or_condition .= " TRUE AS `keyword_{$y}_found`, ";
            } else {
                $bit_or_condition .= " FALSE AS `keyword_{$y}_found`,";
            }
        }
        $union_sql[] = str_replace(
            ['[bit_or_condition]', '[union_index]', '[union_index_minus_one]'],
            [$bit_or_condition, $index, $i],
            $union->sql->sql
        );
        $union_params = array_merge($union_params, $union->sql->parameters);
        $aggregation[] = "BIT_OR(`keyword_{$index}_found`) AS `keyword_{$index}_found`";
        $criteria[] = "`h`.`keyword_{$index}_found`";
    }

    // The subquery groups all keyword hits by resource, including multi-term searches.
    $single_match = $query->join->sql === $query->ranking_joins;
    $query->addJoin(
        " JOIN (
            SELECT resource,sum(score) AS score,
            " . join(", ", $aggregation) . " from
            (" . join(" union ", $union_sql) . ") AS hits GROUP BY resource) AS h ON h.resource=r.ref ",
        $union_params
    );
    if ($single_match) {
        $query->ranking_joins = $query->join->sql;
    }

    $groups = search_keyword_groups($criteria, array_column($query->unions, 'or_group'));
    $conditions = [];
    foreach ($groups as $group) {
        $operator = array_key_first($group);
        $conditions[] = '(' . implode($operator === 'any' ? ' OR ' : ' AND ', $group[$operator]) . ')';
    }
    $condition = implode(' AND ', $conditions);
    $query->andFilter($condition);
}
