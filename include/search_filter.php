<?php

/**
 * The restrictions of do_search(): what the caller asked for and what the user may see.
 *
 * A restriction is decided first and written second. The functions named search_restriction_...() look at the
 * caller and the user and return a SearchRestriction: one rule (SearchRule) with the values it applies to, and no
 * SQL. search_query_restrict() is the one place that writes a restriction into the query, and it keeps every
 * restriction in SearchQuery::$restrictions, so that a search provider can be told the same rules.
 *
 * search_query_filter() applies the base filter, the restrictions search_restrictions() lists: the requested
 * resource types and date limit, the contributor restriction, resource type permissions, confidential resources,
 * archive states and pending resources, blocked states, media limits, the batch upload template, a requested access
 * level and, for an editable-only search, what the user may edit. They appear in the generated SQL in that order,
 * and apply to the standard query and to every special search. The restrictions that are not part of the base
 * filter (a collection, custom access, the user's search and edit filters, featured collections) are applied by
 * the steps in search_query.php.
 *
 * The base filter does not know the special searches by name, with one exception. Which archive states a special
 * search covers is declared beside the special search dispatch, in search_special_archive_states(). The exception
 * is a collection search, which has rules of its own that are driven by configuration.
 *
 * Configuration comes from the SearchContext. The modifyuserpermissions hook runs once before that context
 * is captured, so permission flags and the restrictions below use the same permissions.
 * search_filter() in search_functions.php keeps the previous signature and wraps search_query_filter().
 */

/**
 * The archive states a search covers, see search_restriction_archive().
 */
enum SearchArchiveStates
{
    /** The states the caller asked for, or the default search states when none were requested */
    case Requested;
    /** Every state: the members of a collection or list, and pending resources, are found whatever their state */
    case Any;
    /** Every workflow state, with the search_all_workflow_states_filter hook able to narrow them */
    case AllWorkflow;
}

/**
 * The rules that can restrict a search. Each case lists the keys of SearchRestriction::$values it comes with.
 * Resources are described by the columns of the resource table: resource_type, archive (the workflow state),
 * access (0 open, 1 restricted, 2 confidential, 3 custom) and created_by (the contributor).
 */
enum SearchRule
{
    /** Only these resource types, as the caller asked. Values: types */
    case ResourceTypes;
    /** Only resources created within a number of days. Values: days */
    case RecentDays;
    /** Only resources contributed by one of these users ($resource_created_by_filter). Values: users */
    case Contributors;
    /** No resource of these types ('T' permissions). Values: types */
    case HiddenTypes;
    /** No confidential resource, unless custom access for the user or their group opens it */
    case Confidential;
    /** Only resources in these archive states. Values: states */
    case ArchiveStates;
    /**
     * Every workflow state. Core adds no condition; a plugin may add one to the SQL filter through the
     * search_all_workflow_states_filter hook
     */
    case AllWorkflowStates;
    /** No archived resource (state 2): the members of a collection, with $collections_omit_archived */
    case OmitArchived;
    /**
     * No resource pending submission or review (states -2 and -1), unless the user contributed it or it is of one
     * of the types an 'ert' permission covers. Values: user, types
     */
    case Pending;
    /**
     * No resource in these archive states ('z' permissions). With $uploader_view_override the user still sees
     * their own. Values: states, user (null when there is no such exception)
     */
    case BlockedStates;
    /** Only resources whose original file is at least this many pixels high ($heightmin). Values: height */
    case MinHeight;
    /** Never the batch upload templates, which have a negative ref */
    case NotTemplate;
    /** Only resources with this access level, which a user with the 'v' permission may ask for. Values: access */
    case AccessLevel;
    /**
     * Only what the user may edit: every one of the parts must hold. The modifysearcheditable hook is given the
     * SQL of the parts and may replace it. Values: parts (SearchRestriction[]), user
     */
    case Editable;
    /** Editable part: no restricted resource, unless custom access opens it or it has no custom access at all */
    case EditableRestricted;
    /**
     * Editable part: no pending resource (states -2 and -1), unless the user contributed it or it is of one of
     * the types an 'ert' permission covers. Values: user, types
     */
    case EditablePending;
    /**
     * Editable part: no resource in these archive states (no 'e' permission), unless the user contributed it
     * (with $edit_access_for_contributor) or it is of one of the 'ert' types. Either exception is enough, as it is
     * for get_edit_access(). Values: states, user (null when there is no contributor exception), types
     */
    case EditableStates;
    /**
     * Editable part: only resources of these types ('XE' with 'XE-' or forced 'ert' access). A contributor may
     * still edit their own with $edit_access_for_contributor, including when the allowed list is empty.
     * Values: types, user (null when there is no contributor exception)
     */
    case EditableAllowedTypes;
    /**
     * Editable part: no resource of these types ('XE' permissions without forced access). A contributor may still
     * edit their own with $edit_access_for_contributor. Values: types, user (null when there is no contributor
     * exception)
     */
    case EditableBlockedTypes;
    /** Editable part: only the user's own contributions ($edit_only_own_contributions). Values: user */
    case EditableOwn;
    /** Only the members of a collection, whatever the search. Values: collection */
    case CollectionMembers;
    /**
     * No resource with custom access unless there is a custom access record for the user or their group. The
     * records are joined to the query. Values: user, usergroup
     */
    case CustomAccess;
    /** The search filter of the user, see get_filter(). Values: filter */
    case SearchFilter;
    /**
     * The edit filter of the user, for an editable-only search. Values: filter, exceptions (resolved alternatives
     * which bypass this filter, after the other search restrictions have been applied)
     */
    case EditFilter;
    /**
     * Only resources in a featured collection ('J' permission). Values: collections (null for any featured
     * collection, otherwise the featured collections the user may see)
     */
    case FeaturedOnly;
}

/**
 * One restriction on the results of a search: a rule and the values it applies to.
 */
final class SearchRestriction
{
    /**
     * @param SearchRule $rule
     * @param array      $values The values of the rule, keyed by the names its SearchRule case lists
     */
    public function __construct(
        public readonly SearchRule $rule,
        public readonly array $values = [],
    ) {
    }
}

/**
 * Pipeline step: apply the base filter to the query, see search_restrictions().
 *
 * @param string        $search Search string; special search identifiers change the archive handling
 * @param SearchContext $ctx    Search context
 * @param SearchQuery   $query  Query being built; its filter must be empty
 *
 * @return void
 */
function search_query_filter(string $search, SearchContext $ctx, SearchQuery $query): void
{
    foreach (search_restrictions($search, $ctx) as $restriction) {
        search_query_restrict($restriction, $query);
    }

    debug("do_search(): \$sql_filter = '" . $query->filter->sql . "', parameters = ['" . implode("','", $query->filter->parameters) . "']");
}

/**
 * Decide the restrictions of the base filter, in the order they are written to the query.
 *
 * @param string        $search Search string; special search identifiers change the archive handling
 * @param SearchContext $ctx    Search context
 *
 * @return SearchRestriction[]
 */
function search_restrictions(string $search, SearchContext $ctx): array
{
    global $userpermissions;

    $userpermissions = (isset($userpermissions)) ? $userpermissions : array();
    $blocked_states = search_restriction_blocked_states($ctx);

    return array_values(array_filter([
        search_restriction_types($search, $ctx),
        search_restriction_recent($ctx),
        search_restriction_contributors($ctx),
        search_restriction_hidden_types($ctx),
        search_restriction_confidential($ctx),
        search_restriction_archive($search, $ctx),
        search_restriction_pending($search, $ctx),
        $blocked_states,
        search_restriction_media($ctx),
        // Never return the batch upload template (negative refs)
        new SearchRestriction(SearchRule::NotTemplate),
        search_restriction_access_level($ctx),
        search_restriction_editable($ctx, $blocked_states),
    ]));
}

/**
 * Write a restriction into the query, and keep it in SearchQuery::$restrictions.
 *
 * Rules resolve to condition trees, retained in SearchQuery::$conditions and rendered by search_condition_sql().
 * This step also compiles contextual access joins and applies legacy SQL hooks, recording any unrepresented
 * SQL changes so external execution can decline before paging. Saved filter rules are expanded only once.
 *
 * A search filter that cannot be loaded is a configuration fault that must not go unnoticed, so this is the one
 * place the pipeline still exits with a message instead of returning a SearchStop: an empty result would hide
 * the fault from administrators while silently showing users nothing.
 *
 * @param SearchRestriction $restriction Restriction to apply
 * @param SearchQuery       $query       Query being built; filter, join and restrictions are updated
 *
 * @return void
 */
function search_query_restrict(SearchRestriction $restriction, SearchQuery $query): void
{
    $query->restrictions[] = $restriction;
    $values = $restriction->values;
    if (in_array($restriction->rule, [SearchRule::SearchFilter, SearchRule::EditFilter], true)) {
        $condition = search_query_saved_filter($query, (int) $values['filter']);
        if ($condition === false) {
            if ($restriction->rule === SearchRule::SearchFilter) {
                global $lang;
                exit($lang['error_search_filter_invalid']);
            }
            return;
        }
        if ($restriction->rule === SearchRule::EditFilter && !empty($values['exceptions'])) {
            $condition = search_condition_group('any', [$condition, ...$values['exceptions']]);
        }
    } else {
        $condition = search_restriction_condition($restriction);
    }
    $query->conditions[] = $condition;

    switch ($restriction->rule) {
        case SearchRule::AllWorkflowStates:
            $before = [$query->filter->sql, $query->filter->parameters];
            hook('search_all_workflow_states_filter', '', [$query->filter]);
            if ($before !== [$query->filter->sql, $query->filter->parameters]) {
                $query->sql_only_reasons[] = 'search_all_workflow_states_filter';
            }
            return;

        case SearchRule::CollectionMembers:
            $sql = search_condition_sql($condition);
            $query->restrictFilter($sql->sql, $sql->parameters);
            return;

        case SearchRule::CustomAccess:
            $query->access_relations = search_access_relations((int) $values['user'], (int) $values['usergroup']);
            foreach ($query->access_relations as $name => $relation) {
                $join = search_access_join($name, $relation);
                $query->addJoin($join->sql, $join->parameters);
            }
            break;

        case SearchRule::FeaturedOnly:
            // Related searches repeat this join, so binding each collection can exceed the statement limit.
            $query->prependJoin(
                ' JOIN collection_resource AS jcr ON jcr.resource = r.ref'
                . ' JOIN collection AS jc ON jcr.collection = jc.ref'
                . featured_collections_permissions_filter_sql('AND', 'jc.ref', true)
            );
            return;
    }

    $sql = search_condition_sql($condition);
    if ($restriction->rule === SearchRule::Editable) {
        if ($restriction->values['parts'] === []) {
            $sql = new PreparedStatementQuery();
        }
        $before = [$sql->sql, $sql->parameters];
        $sql = search_restriction_editable_sql($restriction, $sql);
        if ($before !== [$sql->sql, $sql->parameters]) {
            $query->sql_only_reasons[] = 'modifysearcheditable';
        }
    }
    $query->andFilter($sql->sql, $sql->parameters);
}

/**
 * The WHERE condition of a restriction.
 *
 * @param SearchRestriction $restriction A restriction whose rule is one condition; not one of the rules that
 *                                       search_query_restrict() writes itself
 *
 * @return PreparedStatementQuery The condition; empty for an Editable restriction with no parts
 */
function search_restriction_sql(SearchRestriction $restriction): PreparedStatementQuery
{
    if ($restriction->rule === SearchRule::Editable) {
        return search_restriction_editable_sql($restriction);
    }
    return search_condition_sql(search_restriction_condition($restriction));
}

/**
 * Resolve a saved filter once for search, edit and access-level uses within one query.
 *
 * @param SearchQuery $query Query owning the resolution cache
 * @param int         $ref   Saved filter reference
 *
 * @return array|false Resolved condition, or false for a missing filter
 */
function search_query_saved_filter(SearchQuery $query, int $ref): array|false
{
    if (!array_key_exists($ref, $query->saved_filters)) {
        $query->saved_filters[$ref] = search_saved_filter_condition($ref);
    }
    return $query->saved_filters[$ref];
}

/**
 * Resolve the saved edit-filter exceptions used by get_edit_access(). Other search restrictions remain in force.
 * The effective archive restriction determines whether the own-pending exception can apply; a search without
 * that restriction may include any state. Contributor access already includes the own-pending case.
 *
 * @param SearchContext       $ctx          Resolved caller and configuration
 * @param SearchRestriction[] $restrictions Restrictions already applied to this query
 * @return array Resolved alternatives to matching the saved edit filter
 */
function search_edit_filter_exceptions(SearchContext $ctx, array $restrictions): array
{
    $exceptions = [];
    if ($ctx->edit_access_for_contributor) {
        $exceptions[] = search_condition('created_by', 'equals', $ctx->userref);
    }
    $types = search_filter_ert_types();
    if ($types !== []) {
        $exceptions[] = search_condition('resource_type', 'in', array_map('intval', $types));
    }
    if (!$ctx->edit_access_for_contributor) {
        $pending = true;
        foreach ($restrictions as $restriction) {
            if ($restriction->rule === SearchRule::ArchiveStates) {
                $pending = array_filter(
                    $restriction->values['states'],
                    static fn($state): bool => (int) $state < 0
                ) !== [];
                break;
            }
        }
        if ($pending) {
            $exceptions[] = search_condition_group('all', [
                search_condition('archive', 'less', 0),
                search_condition('created_by', 'equals', $ctx->userref),
            ]);
        }
    }
    return $exceptions;
}

/**
 * Resolve a resource restriction to comparisons and Boolean groups, without SQL or permission lookups.
 *
 * @param SearchRestriction $restriction Rule with the values already decided for this caller
 *
 * @return array Resolved condition; contextual access fields refer to SearchPlan::$relations
 * @throws LogicException When the rule is not a resource condition
 */
function search_restriction_condition(SearchRestriction $restriction): array
{
    $v = $restriction->values;
    switch ($restriction->rule) {
        case SearchRule::ResourceTypes:
            return search_condition('resource_type', 'in', $v['types']);
        case SearchRule::RecentDays:
            return search_condition('creation_date', 'after_days', $v['days']);
        case SearchRule::Contributors:
            return search_condition('created_by', 'in', $v['users']);
        case SearchRule::HiddenTypes:
            return search_condition('resource_type', 'not_in', $v['types']);
        case SearchRule::Confidential:
            return search_condition_group('any', [
                search_condition('access', 'not_equals', 2),
                search_condition_group('all', [
                    search_condition('access', 'equals', 2),
                    search_condition_group('any', [
                        search_condition_group('all', [
                            search_condition('group_access', 'not_null'),
                            search_condition('group_access', 'not_equals', 2),
                        ]),
                        search_condition_group('all', [
                            search_condition('user_access', 'not_null'),
                            search_condition('user_access', 'not_equals', 2),
                        ]),
                    ]),
                ]),
            ]);
        case SearchRule::ArchiveStates:
            return search_condition('archive', 'in', $v['states']);
        case SearchRule::OmitArchived:
            return search_condition('archive', 'not_equals', 2);
        case SearchRule::Pending:
        case SearchRule::EditablePending:
            return search_condition_group('any', [
                search_condition('archive', 'not_in', [-2, -1]),
                search_condition('created_by', 'equals', $v['user']),
                search_condition('resource_type', 'in', $v['types']),
            ]);
        case SearchRule::BlockedStates:
        case SearchRule::EditableStates:
            $parts = [search_condition('archive', 'not_in', $v['states'])];
            if ($v['user'] !== null) {
                $parts[] = search_condition('created_by', 'equals', $v['user']);
            }
            if (!empty($v['types'])) {
                $parts[] = search_condition('resource_type', 'in', $v['types']);
            }
            return search_condition_group('any', $parts);
        case SearchRule::MinHeight:
            return search_condition('height', 'at_least', $v['height']);
        case SearchRule::NotTemplate:
            return search_condition('ref', 'greater', 0);
        case SearchRule::AccessLevel:
            return search_condition('access', 'equals', $v['access']);
        case SearchRule::Editable:
            return search_condition_group('all', array_map('search_restriction_condition', $v['parts']));
        case SearchRule::EditableRestricted:
            return search_condition_group('any', [
                search_condition('access', 'not_equals', 1),
                search_condition_group('all', [
                    search_condition('access', 'equals', 1),
                    search_condition_group('any', [
                        search_condition_group('all', [
                            search_condition('group_access', 'not_null'),
                            search_condition('group_access', 'not_equals', 1),
                        ]),
                        search_condition_group('all', [
                            search_condition('user_access', 'not_null'),
                            search_condition('user_access', 'not_equals', 1),
                        ]),
                        search_condition_group('all', [
                            search_condition('group_access', 'is_null'),
                            search_condition('user_access', 'is_null'),
                        ]),
                    ]),
                ]),
            ]);
        case SearchRule::EditableAllowedTypes:
        case SearchRule::EditableBlockedTypes:
            $allowed = $restriction->rule === SearchRule::EditableAllowedTypes;
            $types = search_condition('resource_type', $allowed ? 'in' : 'not_in', $v['types']);
            if ($v['user'] === null) {
                return $types;
            }
            return search_condition_group('any', [$types, search_condition('created_by', 'equals', $v['user'])]);
        case SearchRule::EditableOwn:
            return search_condition('created_by', 'equals', $v['user']);
        case SearchRule::CollectionMembers:
            return search_condition('collections', 'in', [$v['collection']]);
        case SearchRule::CustomAccess:
            return search_condition_group('any', [
                search_condition('group_grant', 'not_null'),
                search_condition('access', 'not_equals', 3),
            ]);
        case SearchRule::FeaturedOnly:
            return search_condition('collections', 'in', $v['collections']);
        case SearchRule::AllWorkflowStates:
            return search_condition_group('all', []);
    }
    throw new LogicException('No condition is defined for ' . $restriction->rule->name);
}

/**
 * A condition on a list of values: "column IN (?, ?)".
 *
 * @param string $condition Column and operator, e.g. "archive NOT IN"
 * @param array  $values    Integer values; not empty
 *
 * @return PreparedStatementQuery
 */
function search_restriction_in(string $condition, array $values): PreparedStatementQuery
{
    return new PreparedStatementQuery(
        $condition . " (" . ps_param_insert(count($values)) . ")",
        ps_param_fill($values, "i")
    );
}

/**
 * The condition of an Editable restriction: its parts joined with AND, in their order. The modifysearcheditable
 * hook is given the finished clause and may replace it.
 *
 * @param SearchRestriction           $restriction     An Editable restriction
 * @param PreparedStatementQuery|null $editable_filter Already compiled condition, to avoid resolving it twice
 *
 * @return PreparedStatementQuery The condition; empty when there are no parts and no plugin supplied one
 */
function search_restriction_editable_sql(
    SearchRestriction $restriction,
    ?PreparedStatementQuery $editable_filter = null
): PreparedStatementQuery {
    $editable_filter ??= $restriction->values['parts'] === []
        ? new PreparedStatementQuery() : search_condition_sql(search_restriction_condition($restriction));

    $updated_editable_filter = hook("modifysearcheditable", "", array($editable_filter, $restriction->values['user']));
    if ($updated_editable_filter !== false) {
        $editable_filter = $updated_editable_filter;
    }
    return $editable_filter;
}

/**
 * A resource type condition of the editable-only filter, with the contributor exception.
 *
 * @param string $condition "resource_type IN" or "resource_type NOT IN"
 * @param array  $values    Values of the restriction: types (not empty) and user (null for no exception)
 *
 * @return PreparedStatementQuery
 */
function search_restriction_editable_types(string $condition, array $values): PreparedStatementQuery
{
    $part = search_restriction_in("(" . $condition, $values['types']);
    if ($values['user'] !== null) {
        $part->sql .= " OR  created_by = ?";
        array_push($part->parameters, "i", $values['user']);
    }
    $part->sql .= ")";
    return $part;
}

/**
 * The resource types the caller asked for.
 *
 * Resource types are ignored for a "Global" selection and for a collection search, whose members may be of any
 * type.
 *
 * @param string        $search Search string
 * @param SearchContext $ctx    Search context
 *
 * @return SearchRestriction|null ResourceTypes, or null when every type is searched
 */
function search_restriction_types(string $search, SearchContext $ctx): ?SearchRestriction
{
    $restypes = $ctx->restypes;
    if ($restypes == "" || substr($restypes, 0, 6) == "Global" || str_starts_with($search, "!collection")) {
        return null;
    }
    return new SearchRestriction(SearchRule::ResourceTypes, ['types' => explode(",", $restypes)]);
}

/**
 * The recent-days limit the caller asked for.
 *
 * @param SearchContext $ctx Search context
 *
 * @return SearchRestriction|null RecentDays, or null when there is no limit
 */
function search_restriction_recent(SearchContext $ctx): ?SearchRestriction
{
    $recent_search_daylimit = $ctx->recent_search_daylimit;
    if ('' == $recent_search_daylimit || !is_numeric($recent_search_daylimit)) {
        return null;
    }
    return new SearchRestriction(SearchRule::RecentDays, ['days' => $recent_search_daylimit]);
}

/**
 * The $resource_created_by_filter configuration: only resources contributed by the listed users, where -1 is the
 * current user.
 *
 * @param SearchContext $ctx Search context
 *
 * @return SearchRestriction|null Contributors, or null when the option is not set
 */
function search_restriction_contributors(SearchContext $ctx): ?SearchRestriction
{
    if (count($ctx->created_by_filter) == 0) {
        return null;
    }
    $users = [];
    foreach ($ctx->created_by_filter as $filter_user) {
        // '-1' can be used as an alias to the current user. I.e. they can only see their own resources in search
        // results.
        $users[] = $filter_user == -1 ? $ctx->userref : $filter_user;
    }
    return new SearchRestriction(SearchRule::Contributors, ['users' => $users]);
}

/**
 * Resource types the user may not see, from the 'T' permissions. Not applied with access override.
 *
 * @param SearchContext $ctx Search context
 *
 * @return SearchRestriction|null HiddenTypes, or null when no type is hidden
 */
function search_restriction_hidden_types(SearchContext $ctx): ?SearchRestriction
{
    global $userpermissions;

    # look for all 'T' permissions
    $rtfilter = array();
    for ($n = 0; $n < count($userpermissions); $n++) {
        if (substr($userpermissions[$n], 0, 1) == "T") {
            $rt = substr($userpermissions[$n], 1);
            if (is_numeric($rt) && !$ctx->access_override) {
                $rtfilter[] = $rt;
            }
        }
    }
    if (count($rtfilter) == 0) {
        return null;
    }
    return new SearchRestriction(SearchRule::HiddenTypes, ['types' => $rtfilter]);
}

/**
 * Hide confidential resources from a user without the 'v' permission, unless custom access on the resource opens
 * them to the user or their group. Not applied with access override.
 *
 * @param SearchContext $ctx Search context
 *
 * @return SearchRestriction|null Confidential, or null when the user sees confidential resources
 */
function search_restriction_confidential(SearchContext $ctx): ?SearchRestriction
{
    if (checkperm("v") || $ctx->access_override) {
        return null;
    }
    return new SearchRestriction(SearchRule::Confidential);
}

/**
 * Archive states. Not applied with access override.
 *
 * search_special_archive_states() says which states the search covers; the $search_all_workflow_states
 * configuration widens an ordinary search to every workflow state.
 *
 * - Any: no restriction, apart from OmitArchived for the members of a collection when $collections_omit_archived
 *   applies to the user.
 * - AllWorkflow: AllWorkflowStates, which adds no condition itself but lets the
 *   search_all_workflow_states_filter hook add one.
 * - Requested: ArchiveStates with the states the caller asked for, or the default search states when none were
 *   requested or $archive_standard is set. A smart search always uses the states it asked for.
 *
 * @param string        $search Search string
 * @param SearchContext $ctx    Search context
 *
 * @return SearchRestriction|null
 */
function search_restriction_archive(string $search, SearchContext $ctx): ?SearchRestriction
{
    if ($ctx->access_override) {
        return null;
    }

    $states = search_special_archive_states($search);
    if ($states === SearchArchiveStates::Requested && $ctx->search_all_workflow_states) {
        $states = SearchArchiveStates::AllWorkflow;
    }

    if ($states === SearchArchiveStates::Any) {
        if (str_starts_with($search, "!collection") && $ctx->collections_omit_archived && !checkperm("e2")) {
            return new SearchRestriction(SearchRule::OmitArchived);
        }
        return null;
    }
    if ($states === SearchArchiveStates::AllWorkflow) {
        return new SearchRestriction(SearchRule::AllWorkflowStates);
    }

    $archive = array_filter($ctx->archive, is_int_loose(...));
    if (count($archive) == 0 || $ctx->archive_standard && !$ctx->smartsearch) {
        # If no archive specified add in default archive states (set by config options or by Advanced workflow)
        # Defaults are not used if searching smartsearch collection, actual values will be used instead
        $archive = get_default_search_states();
        if (count($archive) == 0) {
            // Make sure we have at least one state - system has been misconfigured
            $archive[] = 0;
        }
    }
    return new SearchRestriction(SearchRule::ArchiveStates, ['states' => $archive]);
}

/**
 * Pending resources. Not applied with access override.
 *
 * Whatever the search, a user without the 'v' permission does not see resources pending submission or review
 * (archive states -2 and -1) unless they contributed them or the resource type is covered by an 'ert'
 * permission. The exception is a collection shared with a key when $collection_allow_not_approved_share is set:
 * the key must be one issued for that collection, because a signed in user can put any value in the URL.
 *
 * @param string        $search Search string
 * @param SearchContext $ctx    Search context
 *
 * @return SearchRestriction|null Pending, or null when the user sees pending resources
 */
function search_restriction_pending(string $search, SearchContext $ctx): ?SearchRestriction
{
    if ($ctx->access_override || checkperm("v")) {
        return null;
    }
    $shared_collection = str_starts_with($search, "!collection")
        && $ctx->external_share
        && $ctx->collection_allow_not_approved_share
        && collection_access_key_valid(search_special_collection_ref($search), $ctx->share_key);
    if ($shared_collection) {
        return null;
    }
    return new SearchRestriction(
        SearchRule::Pending,
        ['user' => $ctx->userref, 'types' => search_filter_ert_types()]
    );
}

/**
 * Archive states hidden from the user by 'z' permissions, including $additional_archive_states. With
 * $uploader_view_override the user still sees their own resources in those states. Not applied with access
 * override.
 *
 * @param SearchContext $ctx Search context
 *
 * @return SearchRestriction|null BlockedStates, or null when no state is blocked
 */
function search_restriction_blocked_states(SearchContext $ctx): ?SearchRestriction
{
    $filterblockstates = [];
    for ($n = -2; $n <= 3; $n++) {
        if (checkperm("z" . $n) && !$ctx->access_override) {
            $filterblockstates[] = $n;
        }
    }
    foreach ($ctx->additional_archive_states as $additional_archive_state) {
        if (checkperm("z" . $additional_archive_state)) {
            $filterblockstates[] = $additional_archive_state;
        }
    }
    if (count($filterblockstates) == 0 || $ctx->access_override) {
        return null;
    }
    return new SearchRestriction(
        SearchRule::BlockedStates,
        ['states' => $filterblockstates, 'user' => $ctx->uploader_view_override ? $ctx->userref : null]
    );
}

/**
 * The $heightmin configuration: a minimum image height.
 *
 * @param SearchContext $ctx Search context
 *
 * @return SearchRestriction|null MinHeight, or null when the option is not set
 */
function search_restriction_media(SearchContext $ctx): ?SearchRestriction
{
    if ($ctx->heightmin == '') {
        return null;
    }
    return new SearchRestriction(SearchRule::MinHeight, ['height' => $ctx->heightmin]);
}

/**
 * Render a custom access lookup without applying the core visibility restriction.
 *
 * @param string $name     User or group access relation name.
 * @param array  $relation Relation from search_access_relations().
 * @param bool   $grouped Return each resource and access level once for a broad browse.
 *
 * @return PreparedStatementQuery Join with its bound parameters.
 */
function search_access_join(string $name, array $relation, bool $grouped = false): PreparedStatementQuery
{
    $alias = match ($name) {
        'user_access' => 'rca2',
        'group_access' => 'rca',
    };
    $where = search_condition_sql($relation['where'], $alias);
    if ($grouped) {
        return new PreparedStatementQuery(
            " LEFT JOIN (SELECT DISTINCT resource, access FROM resource_custom_access {$alias} WHERE {$where->sql})"
            . " {$alias} ON r.ref = {$alias}.resource",
            $where->parameters
        );
    }
    return new PreparedStatementQuery(
        " LEFT OUTER JOIN resource_custom_access {$alias} ON r.ref={$alias}.resource AND " . $where->sql,
        $where->parameters
    );
}

/**
 * Supply missing joins for structured plugin conditions, including nested groups.
 * Keep just their dependencies for searches that replace the base joins.
 *
 * @param SearchContext $ctx        Resolved caller.
 * @param SearchQuery   $query      Query whose joins and access relations are updated.
 * @param array         $conditions Validated conditions from search_conditions.
 *
 * @return void
 */
function search_query_plugin_joins(SearchContext $ctx, SearchQuery $query, array $conditions): void
{
    $fields = [];
    // Visit group children only. A membership condition may contain thousands of values.
    while ($conditions !== []) {
        $condition = array_pop($conditions);
        if (isset($condition['field'])) {
            $fields[$condition['field']] = true;
        } else {
            foreach ($condition['all'] ?? $condition['any'] as $child) {
                $conditions[] = $child;
            }
        }
    }

    if (isset($fields['height'])) {
        // Another branch of an "any" condition can match a resource with no dimensions.
        $join = new PreparedStatementQuery(' LEFT' . SearchQuery::DIMENSIONS_JOIN);
        $query->plugin_joins[] = $join;
        if (!search_query_has_dimensions_join($query)) {
            $query->addJoin($join->sql);
        }
    }

    foreach (['user', 'group'] as $scope) {
        $name = $scope . '_access';
        if (!isset($fields[$name]) && !isset($fields[$scope . '_grant'])) {
            continue;
        }
        $existing = isset($query->access_relations[$name]);
        if (!$existing) {
            $relations ??= search_access_relations($ctx->userref, $ctx->usergroup);
            $query->access_relations[$name] = $relations[$name];
        }
        $join = search_access_join($name, $query->access_relations[$name]);
        $query->plugin_joins[] = $join;
        if (!$existing) {
            $query->addJoin($join->sql, $join->parameters);
        }
    }
}

/**
 * Check for an existing dimensions join, including one added by search_pipeline_setup.
 *
 * @param SearchQuery $query Query under construction.
 *
 * @return bool Whether the dim alias is available.
 */
function search_query_has_dimensions_join(SearchQuery $query): bool
{
    return preg_match('/\s(AS\s+)?dim\s+ON\s/i', $query->join->sql) === 1;
}

/**
 * The join the $heightmin filter needs: the dimensions of the original file, as "dim".
 *
 * Called after the search_pipeline_setup hook and not with the filter, because the search used to leave this join
 * to a plugin. A plugin that has joined a table as "dim" keeps its own join.
 *
 * @param SearchContext $ctx   Search context
 * @param SearchQuery   $query Query being built
 *
 * @return void
 */
function search_query_media_join(SearchContext $ctx, SearchQuery $query): void
{
    if ($ctx->heightmin == '' || search_query_has_dimensions_join($query)) {
        return;
    }
    $query->addJoin(SearchQuery::DIMENSIONS_JOIN);
}

/**
 * A specific access level, which only a user with the 'v' permission may ask for.
 *
 * @param SearchContext $ctx Search context
 *
 * @return SearchRestriction|null AccessLevel, or null when none applies
 */
function search_restriction_access_level(SearchContext $ctx): ?SearchRestriction
{
    if (!checkperm("v") || is_null($ctx->access)) {
        return null;
    }
    return new SearchRestriction(SearchRule::AccessLevel, ['access' => $ctx->access]);
}

/**
 * For an editable-only search: what the user may edit.
 *
 * The restriction is made of one part per rule, in the order below. A part that does not apply to the user is
 * left out.
 *
 * - search_editable_restricted(): restricted resources
 * - search_editable_pending(): pending resources
 * - search_editable_states(): archive states the user has no 'e' permission for
 * - search_editable_allowed_types(): resource types allowed by 'XE-' permissions
 * - search_editable_blocked_types(): resource types blocked by 'XE' permissions
 * - search_editable_own_contributions(): only the user's own resources, with $edit_only_own_contributions
 * - BlockedStates: states the uploader may view but cannot edit
 *
 * @param SearchContext          $ctx            Search context
 * @param SearchRestriction|null $blocked_states Workflow visibility restriction, if any
 *
 * @return SearchRestriction|null Editable, or null when the search is not an editable-only one
 */
function search_restriction_editable(SearchContext $ctx, ?SearchRestriction $blocked_states = null): ?SearchRestriction
{
    if (!$ctx->editable_only) {
        return null;
    }
    $ert_types = search_filter_ert_types();
    $resource_types = get_resource_types("", false, false, true);
    $parts = array_values(array_filter([
        search_editable_restricted($ctx),
        search_editable_pending($ctx, $ert_types),
        search_editable_states($ctx, $ert_types),
        search_editable_allowed_types($ctx, $resource_types),
        search_editable_blocked_types($ctx, $resource_types),
        search_editable_own_contributions($ctx),
    ]));

    // Only contributor edit access bypasses 'z' in get_edit_access(), even for 'ert' types.
    // Keep this inside the editable filter so modifysearcheditable can grant individual exceptions.
    if ($blocked_states?->values['user'] !== null && !$ctx->edit_access_for_contributor) {
        $parts[] = new SearchRestriction(
            SearchRule::BlockedStates,
            ['states' => $blocked_states->values['states'], 'user' => null]
        );
    }

    return new SearchRestriction(SearchRule::Editable, ['parts' => $parts, 'user' => $ctx->userref]);
}

/**
 * Resource types named by the user's 'ert' permissions. An 'ert' permission gives edit access to resources of
 * that type whatever their archive state, so these types are exceptions to the pending and state rules.
 *
 * @return array Resource type references
 */
function search_filter_ert_types(): array
{
    global $userpermissions;

    $types = [];
    foreach ($userpermissions as $permission) {
        $type = substr($permission, 3);
        if (substr($permission, 0, 3) == "ert" && is_int_loose($type)) {
            $types[] = $type;
        }
    }
    return $types;
}

/**
 * Editable-only part: a user without the 'v' permission cannot edit restricted resources, unless custom access
 * opens them or they have no custom access record at all. Not applied with access override.
 *
 * @param SearchContext $ctx Search context
 *
 * @return SearchRestriction|null EditableRestricted, or null when it does not apply
 */
function search_editable_restricted(SearchContext $ctx): ?SearchRestriction
{
    if (checkperm("v") || $ctx->access_override) {
        return null;
    }
    return new SearchRestriction(SearchRule::EditableRestricted);
}

/**
 * Editable-only part: without the 't' permission, a pending resource (archive state -2 or -1) must have been
 * contributed by the user or be of a type covered by an 'ert' permission.
 *
 * @param SearchContext $ctx       Search context
 * @param array         $ert_types Resource types from search_filter_ert_types()
 *
 * @return SearchRestriction|null EditablePending, or null when it does not apply
 */
function search_editable_pending(SearchContext $ctx, array $ert_types): ?SearchRestriction
{
    if (checkperm("t")) {
        return null;
    }
    return new SearchRestriction(SearchRule::EditablePending, ['user' => $ctx->userref, 'types' => $ert_types]);
}

/**
 * Editable-only part: archive states the user has no 'e' permission for are excluded, including any of
 * $additional_archive_states.
 *
 * The exception is a resource the user contributed when $edit_access_for_contributor is set, or a resource of a
 * type covered by an 'ert' permission. Either is enough, as it is for get_edit_access().
 *
 * @param SearchContext $ctx       Search context
 * @param array         $ert_types Resource types from search_filter_ert_types()
 *
 * @return SearchRestriction|null EditableStates, or null when the user may edit in every state
 */
function search_editable_states(SearchContext $ctx, array $ert_types): ?SearchRestriction
{
    $blocked_states = [];
    foreach (array_merge(range(-2, 3), $ctx->additional_archive_states) as $state) {
        if (!checkperm("e" . $state)) {
            $blocked_states[] = $state;
        }
    }
    if (count($blocked_states) == 0) {
        return null;
    }
    return new SearchRestriction(SearchRule::EditableStates, [
        'states' => $blocked_states,
        'user'   => $ctx->edit_access_for_contributor ? $ctx->userref : null,
        'types'  => $ert_types,
    ]);
}

/**
 * Editable-only part: with 'XE', allow types named by 'XE-' or permitted by the shared type-access helper.
 * This includes forced 'ert' access. A contributor may still edit their own resources when
 * $edit_access_for_contributor is set, including when the allowed list is empty.
 *
 * @param SearchContext $ctx            Search context
 * @param array         $resource_types Every resource type, as returned by get_resource_types()
 *
 * @return SearchRestriction|null EditableAllowedTypes, or null when the user does not have the 'XE' permission
 */
function search_editable_allowed_types(SearchContext $ctx, array $resource_types): ?SearchRestriction
{
    if (!checkperm("XE")) {
        return null;
    }
    $allowed = [];
    foreach ($resource_types as $resource_type) {
        $ref = (int) $resource_type['ref'];
        // Keep explicit allowlist entries; the separate blocked-type rule applies explicit denials.
        if (checkperm("XE-{$ref}") || acl_can_edit_resource_of_type($ref)) {
            $allowed[] = $resource_type['ref'];
        }
    }
    return new SearchRestriction(SearchRule::EditableAllowedTypes, [
        'types' => $allowed,
        'user'  => $ctx->edit_access_for_contributor ? $ctx->userref : null,
    ]);
}

/**
 * Editable-only part: block types named by 'XE' only when the shared type-access helper also denies editing.
 * Forced 'ert' access therefore overrides these blocks, as it does in get_edit_access(). A contributor may
 * still edit their own resources when $edit_access_for_contributor is set.
 *
 * @param SearchContext $ctx            Search context
 * @param array         $resource_types Every resource type, as returned by get_resource_types()
 *
 * @return SearchRestriction|null EditableBlockedTypes, or null when no resource type is blocked
 */
function search_editable_blocked_types(SearchContext $ctx, array $resource_types): ?SearchRestriction
{
    $blocked = [];
    foreach ($resource_types as $resource_type) {
        $ref = (int) $resource_type['ref'];
        if (checkperm("XE{$ref}") && !acl_can_edit_resource_of_type($ref)) {
            $blocked[] = $resource_type['ref'];
        }
    }
    if (count($blocked) == 0) {
        return null;
    }
    return new SearchRestriction(SearchRule::EditableBlockedTypes, [
        'types' => $blocked,
        'user'  => $ctx->edit_access_for_contributor ? $ctx->userref : null,
    ]);
}

/**
 * Editable-only part: with $edit_only_own_contributions nobody can edit a resource they did not contribute,
 * whatever their permissions. get_edit_access() applies the same rule before it looks at any permission.
 *
 * @param SearchContext $ctx Search context
 *
 * @return SearchRestriction|null EditableOwn, or null when the option is off
 */
function search_editable_own_contributions(SearchContext $ctx): ?SearchRestriction
{
    if (!$ctx->edit_only_own_contributions) {
        return null;
    }
    return new SearchRestriction(SearchRule::EditableOwn, ['user' => $ctx->userref]);
}
