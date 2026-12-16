<?php

/**
* Takes a search string $search, as provided by the user, and returns a results set of matching resources. If there are
* no matches, instead returns an array of suggested searches
*
* @uses debug()
* @uses hook()
* @uses ps_value()
* @uses ps_query()
* @uses split_keywords()
* @uses add_verbatim_keywords()
* @uses search_filter()
* @uses search_special()
*
* @param string      $search                  Search string
* @param string      $restypes                Optionally used to specify which resource types to search for
* @param string      $order_by
* @param string      $archive                 Allows searching in more than one archive state
* @param int|array   $fetchrows               - If passing an integer, retrieve the specified number of rows (a limit with no offset).
*                                             The returned array of resources will be padded with '0' elements up to the total without the limit.
*                                             - If passing an array, the first element must be the offset (int) and the second the limit (int)
*                                             (the number of rows to return). See setup_search_chunks() for more detail.
*                                             IMPORTANT: When passing an array, the returned array will be in structured form - as returned by
*                                             sql_limit_with_total_count() i.e. the array will have 'total' (the count) and 'data' (the resources)
*                                             named array elements, and the data will not be padded.
* @param string      $sort
* @param boolean     $access_override         Used by smart collections, so that all all applicable resources can be judged
*                                             regardless of the final access-based results
* @param integer     $starsearch              DEPRECATED_STARSEARCH passed in for backwards compatibility
* @param boolean     $ignore_filters
* @param boolean     $return_disk_usage
* @param string      $recent_search_daylimit
* @param string|bool $go                      Paging direction (prev|next)
* @param boolean     $stats_logging           Log keyword usage
* @param boolean     $return_refs_only
* @param boolean     $editable_only
* @param boolean     $returnsql               Returns the query as a PreparedStatementQuery instance
* @param integer     $access                  Search for resources with this access
* @param boolean     $smartsearch
* @param int|null    $resource_collection Restrict results to members of this collection, when an integer is supplied.
* @param bool        $exclude_confidential_overrides Exclude effective confidentiality before pagination.
* @param string      $custom_access_mode Internal native query for candidates, possible or confirmed matches.
* @param int[]       $custom_access_edit_refs Bounded edit exceptions for a confirmed search.
* @param bool        $native_ref_list Internal to search_resource_ids(). Fetch an unpaged native ref column directly.
* @param list<int>|null $candidate_refs Limit the native search to a bounded set of resource IDs.
*
* @return null|string|array|PreparedStatementQuery
*/
function do_search(
    $search,
    $restypes = '',
    $order_by = 'relevance',
    $archive = '0',
    $fetchrows = -1,
    $sort = 'desc',
    $access_override = false,
    $starsearch = DEPRECATED_STARSEARCH,     # Parameter retained for backwards compatibility
    $ignore_filters = false,
    $return_disk_usage = false,
    $recent_search_daylimit = '',
    $go = false,
    $stats_logging = true,
    $return_refs_only = false,
    $editable_only = false,
    $returnsql = false,
    $access = null,
    $smartsearch = false,
    $resource_collection = null,
    bool $exclude_confidential_overrides = false,
    string $custom_access_mode = '',
    array $custom_access_edit_refs = [],
    bool $native_ref_list = false,
    ?array $candidate_refs = null
) {
    debug_function_call("do_search", func_get_args());

    global $sql, $order, $select, $sql_join, $sql_filter, $orig_order, $usergroup,
        $userref,$k, $DATE_FIELD_TYPES,$stemming, $usersearchfilter, $userpermissions, $usereditfilter, $userdata,
        $lang, $baseurl, $internal_share_access, $config_separators, $date_field, $noadd, $wildcard_always_applied,
        $index_contributed_by, $config_search_for_number,
        $category_tree_search_use_and_logic, $date_field, $FIXED_LIST_FIELD_TYPES, $userderestrictfilter;

    if ($exclude_confidential_overrides && $custom_access_mode === '' && !checkperm('v') && !$access_override) {
        return search_page_with_custom_access(func_get_args(), $fetchrows);
    }

    if (!is_a($select, "PreparedStatementQuery")) {
            $select = new PreparedStatementQuery($select ?? '', array());
        }

    if ($editable_only && !$returnsql && trim((string) $k) != "" && !$internal_share_access) {
        return array();
    }

    $alternativeresults = hook("alternativeresults", "", array($go));
    if ($alternativeresults) {
        return $alternativeresults;
    }

    if (!is_not_wildcard_only($search)) {
        $search = '';
        debug('do_search(): User searched only for "*". Converting this into an empty search instead.');
    }

    $modifyfetchrows = hook("modifyfetchrows", "", array($fetchrows));
    if ($modifyfetchrows) {
        $fetchrows = $modifyfetchrows;
    }

    if (!validate_sort_value($sort)) {
        $sort = 'asc';
    }

   // Check the requested order_by is valid for this search. Function also allows plugin hooks to change this
    $relevance_order = in_array($order_by, ['', 'relevance'], true);
    $orig_order = $order_by;
    $order_by = set_search_order_by($search, $order_by, $sort);

    $archive = explode(",", $archive); // Allows for searching in more than one archive state

    // IMPORTANT!
    // add to this array in the format [AND group]=array(<list of nodes> to OR)
    $node_bucket = array();
    // add to this normal array to exclude nodes from entire search
    $node_bucket_not = array();
    // Take the current search URL and extract any nodes (putting into buckets) removing terms from $search
    resolve_given_nodes($search, $node_bucket, $node_bucket_not);

    $searchidmatch = false;
    // Used to check if ok to skip keyword due to a match with resource type/resource ID
    if (is_int_loose($search)) {
        // Resource ID is no longer indexed, if search is just for a single integer then include this
        $searchidmatch = ps_value("SELECT COUNT(*) AS value FROM resource WHERE ref = ?", ["i",$search], 0) != 0;
    }

    // Resource type is no longer indexed
    $restypenames = get_resource_types();

    # Extract search parameters and split to keywords.
    $search_params = $search;
    if (substr($search, 0, 1) == "!" && substr($search, 0, 6) != "!empty") {
        # Special search, discard the special search identifier when splitting keywords and extract the search parameters
        $s = strpos($search, " ");
        if ($s === false) {
            $search_params = ""; # No search specified
        } else {
            $search_params = substr($search, $s + 1); # Extract search params
        }
    }

    if ($search_params != "") {
        if (preg_match('/^[^\\s]+$/',$search)) {
            $keywords = [$search_params];
        } else {
            $keywords = split_keywords($search_params, false, false, false, false, true);
        }
    } else {
        $keywords = array();
    }

    $search = trim($search);
    $keywords = array_values(array_filter(array_unique($keywords), 'is_not_wildcard_only'));

    $modified_keywords = hook('dosearchmodifykeywords', '', array($keywords, $search));
    if ($modified_keywords) {
        $keywords = $modified_keywords;
    }

    # -- Build up filter SQL that will be used for all queries
    $sql_filter = new PreparedStatementQuery();
    $sql_filter = search_filter($search, $archive, $restypes, $recent_search_daylimit, $access_override, $return_disk_usage, $editable_only, $access, $smartsearch);
    // Ignore legacy extra boolean arguments; only an explicit collection ID restricts the search.
    if (is_int($resource_collection)) {
        $sql_filter->sql = '(' . $sql_filter->sql . ') AND r.ref IN
            (SELECT resource FROM collection_resource WHERE collection = ?)';
        $sql_filter->parameters = array_merge($sql_filter->parameters, ['i', $resource_collection]);
    }
    if ($candidate_refs !== null) {
        if ($candidate_refs === []) {
            return is_array($fetchrows) ? ['total' => 0, 'data' => []] : [];
        }
        if ($sql_filter->sql !== '') {
            $sql_filter->sql = '(' . $sql_filter->sql . ') AND ';
        }
        $sql_filter->sql .= 'r.ref IN (' . ps_param_insert(count($candidate_refs)) . ')';
        $sql_filter->parameters = array_merge($sql_filter->parameters, ps_param_fill($candidate_refs, 'i'));
    }
    debug("do_search(): \$sql_filter = '" . $sql_filter->sql . "', parameters = ['" . implode("','", $sql_filter->parameters) . "']");

    # Initialise variables.
    $sql = "";
    $sql_keyword_union              = array(); // An array of all the unions - at least one for each keyword
    //$sql_keyword_union_params       = array();
    $sql_keyword_union_aggregation  = array(); // This is added to the SELECT statement. Normally 'BIT_OR(`keyword_[union_index]_found`) AS `keyword_[union_index]_found`', where '[union_index]' will be replaced
    $sql_keyword_union_criteria     = array(); // Criteria for the union to be true - normally '`h`.`keyword_[union_index]_found`', where '[union_index]' will be replaced

    // For each union sql_keyword_union_or must be set
    // This will normally will be false to ensure that all keywords are found
    // Needs to be set to false when keywords are expanded and an extra $sql_keyword_union element is added (e.g. for wildcards) so that a match on any is ok
    $sql_keyword_union_or           = array();

    $sql_join = new PreparedStatementQuery();
    $sql_join->sql                  =   "";
    $sql_join->parameters           = [];

    # If returning disk used by the resources in the search results ($return_disk_usage=true) then wrap the returned SQL in an outer query that sums disk usage.
    $sql_prefix = "";
    $sql_suffix = "";
    if ($return_disk_usage) {
        $sql_prefix = "SELECT sum(disk_usage) total_disk_usage, count(*) total_resources, resourcelist.ref, resourcelist.score, resourcelist.user_rating, resourcelist.total_hit_count FROM (";
        $sql_suffix = ") resourcelist";
    }

    # ------ Advanced 'custom' permissions, need to join to access table.
    if ((!checkperm("v")) && !$access_override) {
        # one extra join (rca2) is required for user specific permissions (enabling more intelligent watermarks in search view)
        # the original join is used to gather group access into the search query as well.
        $user_grant = 'rca2.user = ? AND (rca2.user_expires IS NULL OR rca2.user_expires > NOW())'
            . ' AND rca2.access <> 2';
        $group_grant = 'rca.usergroup = ? AND rca.access <> 2';
        $sql_join->sql = " LEFT OUTER JOIN resource_custom_access rca2 ON r.ref=rca2.resource AND {$user_grant}  "
            . " LEFT OUTER JOIN resource_custom_access rca ON r.ref=rca.resource AND {$group_grant} ";
        $sql_join->parameters = ['i', $userref, 'i', $usergroup];

        if ($sql_filter->sql != "") {
            $sql_filter->sql .= " AND ";
        }
        # If rca.resource is null, then no matching custom access record was found
        # If r.access is also 3 (custom) then the user is not allowed access to this resource.
        # Note that it's normal for null to be returned if this is a resource with non custom permissions (r.access<>3).
        $sql_filter->sql .= " NOT (rca.resource IS null AND r.access=3)";
        if ($exclude_confidential_overrides) {
            $sql_filter = $sql_filter->withStatement(search_custom_access_visibility($restypenames, $custom_access_mode, $custom_access_edit_refs));
        }
    }

    # Join thumbs_display_fields to resource table
    $select->sql = "r.ref, r.resource_type, r.has_image, r.is_transcoding, r.creation_date, r.rating, r.user_rating, r.user_rating_count, r.user_rating_total, r.file_extension, r.preview_extension, r.image_red, r.image_green, r.image_blue, r.blurhash, r.thumb_width, r.thumb_height, r.archive, r.access, r.colour_key, r.created_by, r.file_modified, r.file_checksum, r.request_count, r.new_hit_count, r.expiry_notification_sent, r.preview_tweaks, r.file_path, r.modified, r.file_size ";
    $select->parameters = array();
    $sql_hitcount_select = "r.hit_count";

    $modified_select = hook('modifyselect');
    $select->sql .= $modified_select ? $modified_select : '';      // modify select hook 1

    $modified_select2 = hook('modifyselect2');
    $select->sql .= $modified_select2 ? $modified_select2 : '';    // modify select hook 2

    $select->sql .= $return_disk_usage ? ',r.disk_usage' : '';      // disk usage

    // Get custom group and user access rights if available to generate resultant_access,
    // otherwise select null values so columns can still be used regardless
    // This can then be passed through  to access checking functions in order to eliminate many single queries.
    $resource_columns = $select->sql;
    $count_select = 'r.ref';
    if (!checkperm("v") && !$access_override) {
        // Get custom access
        $access_columns = ",rca.access group_access,rca2.access user_access ";
        $select->sql .= $access_columns;
        $count_select .= $access_columns;
        if (!checkperm("g") && !$internal_share_access) {
            // Restrict all resources by default
            if (is_int_loose($userderestrictfilter) && $userderestrictfilter > 0) {
                // Add exemption for custom access
                $derestrict_filter_sql = get_filter_sql($userderestrictfilter);
                if (is_a($derestrict_filter_sql, "PreparedStatementQuery")) {
                    $access_sql = "CASE WHEN " . $derestrict_filter_sql->sql . " THEN 0 ELSE 1 END";
                    $select->sql .= ", LEAST(IFNULL(rca.access, $access_sql), IFNULL(rca2.access, $access_sql)) resultant_access ";
                    // Add node parameters to the start
                    $select->parameters = array_merge(
                        $select->parameters,
                        $derestrict_filter_sql->parameters,
                        $derestrict_filter_sql->parameters,
                    );
                }
            } else {
                // Set access to restricted unless custom access is set
                $select->sql .= ", LEAST(IFNULL(rca.access, 1), IFNULL(rca2.access, 1)) resultant_access ";
            }
        } else {
            // Consider X permission else apply standard resultant_access for this user based on resource access and custom access
            $sql_restricted_types = array();
            foreach ($restypenames as $res_check_type) {
                if (checkperm('X' . $res_check_type['ref'])) {
                    $sql_restricted_types[] = $res_check_type['ref'];
                }
            }
            // Custom access can override X permission. Note: rows not returned for custom access "Confidential" so X can't increase access here.
            if (count($sql_restricted_types) > 0) {
                $select->sql .= ", CASE ";
                foreach ($sql_restricted_types as $sql_restricted_type) {
                    $select->sql .= "WHEN resource_type = ? THEN LEAST(IFNULL(rca.access, 1), IFNULL(rca2.access, 1)) ";
                    $select->parameters[] = 'i';
                    $select->parameters[] = $sql_restricted_type;
                }
                $select->sql .= "ELSE LEAST(IFNULL(rca.access, r.access), IFNULL(rca2.access, r.access)) END resultant_access ";
            } else {
            $select->sql .= ", LEAST(IFNULL(rca.access, r.access), IFNULL(rca2.access, r.access)) resultant_access ";
            }
        }
    } else {
        $select->sql .= ", null group_access, null user_access ";
        $select->sql .= ", r.access resultant_access ";
    }

    $access_projection = substr($select->sql, strlen($resource_columns));

    # add 'joins' to select (only add fields if not returning the refs only)
    $joins = $return_refs_only === false || $GLOBALS["include_fieldx"] === true ? get_resource_table_joins() : array();
    foreach ($joins as $datajoin) {
        if (metadata_field_view_access($datajoin) || $datajoin == $GLOBALS["view_title_field"]) {
            $select->sql .= ", r.field{$datajoin} ";
        }
    }

    # Prepare SQL to add join table for all provided keywords

    $suggested = $keywords; # a suggested search
    $fullmatch = true;
    $c = 0;
    $t = new PreparedStatementQuery();
    $t2 = new PreparedStatementQuery();
    $score = "";

    # Do not process if a numeric search is provided (resource ID)
    global $keysearch;
    $keysearch = !($config_search_for_number && is_numeric($search));

    # Fetch a list of fields that are not available to the user - these must be omitted from the search.
    $hidden_indexed_fields = get_hidden_indexed_fields();

    // *******************************************************************************
    //                                                      order by RESOURCE TYPE
    // *******************************************************************************
    $type_join = " JOIN resource_type AS rty ON r.resource_type = rty.ref ";
    $sql_join->sql .= $type_join;
    $select->sql .= ", rty.order_by ";

    $count_source_select = $select->sql;
    $standard_joins = $sql_join->sql;
    hook("search_pipeline_setup", "", array($search, $select, $sql_join , $sql_filter, $sql));

    // Search pipeline - each step handles an aspect of search and adds to the assembled SQL.
    $return = include "do_search_keywords.php";
    if ($return !== 1) {
        return $return;
    } // Forward any return from this include.
    // The type primary key and an exact (resource, node) lookup each match at most once.
    // Compare against the original joins, which may include multiple access grants.
    // Only searches without those grants can assume one row per resource.
    $unique_join = $sql_join->sql === $standard_joins;
    $return = include "do_search_nodes.php";
    if ($return !== 1) {
        return $return;
    } // Handle returns from this include.
    $unique_join_sql = $unique_join ? $sql_join->sql : null;
    $return = include "do_search_suggest.php";
    if ($return !== 1) {
        return $return;
    } // Handle returns from this include.
    $return = include "do_search_filtering.php";
    if ($return !== 1) {
        return $return;
    } // Handle returns from this include.
    // The keyword subquery groups by resource before joining, even for multiple terms.
    $keyword_rank = $sql_keyword_union !== [] && $sql_join->sql === $unique_join_sql;
    $return = include "do_search_union_assembly.php";
    if ($return !== 1) {
        return $return;
    } // Handle returns from this include.

    if ($keyword_rank) {
        $unique_join_sql = $sql_join->sql;
    }

    # Handle numeric searches when $config_search_for_number=false, i.e. perform a normal search but include matches for resource ID first
    global $config_search_for_number;
    if (!$config_search_for_number && is_int_loose($search)) {
        # Always show exact resource matches first.
        $order_by = "(r.ref='" . $search . "') desc," . $order_by;
    }

    # Can only search for resources that belong to featured collections. Doesn't apply to user's special upload collection to allow for upload then edit mode.
    $upload_collection = '!collection' . (0 - $userref);
    if (checkperm("J") && $search != $upload_collection) {
        $collection_join = " JOIN collection_resource AS jcr ON jcr.resource = r.ref JOIN collection AS jc ON jcr.collection = jc.ref";
        $collection_join .= featured_collections_permissions_filter_sql("AND", "jc.ref", true);

        $sql_join->sql = $collection_join . $sql_join->sql;
    }

    # --------------------------------------------------------------------------------
    # Special Searches (start with an exclamation mark)
    # --------------------------------------------------------------------------------
    $sql_select = clone $select;
    $special_results = search_special($search, $sql_join, $fetchrows, $sql_prefix, $sql_suffix, $order_by, $orig_order, $sql_select, $sql_filter, $archive, $return_disk_usage, $return_refs_only, $returnsql);
    if ($special_results !== false) {
        if ($custom_access_mode !== 'candidates') {
            log_keyword_usage($keywords_used, $special_results);
        }
        return $special_results;
    }

    # -------------------------------------------------------------------------------------
    # Standard Searches
    # -------------------------------------------------------------------------------------
 
    # We've reached this far without returning.
    # This must be a standard (non-special) search.

    // External providers can ignore the SQL filter. Keep all custom access partitions
    // native so candidate and confirmed totals cannot count the same resource twice.
    $external_search_results = $custom_access_mode !== '' ? false : hook(
        'external_search',
        '',
        [
            $search,
            $keywords,
            $node_bucket,
            $node_bucket_not,
            $restypes,
            $order_by,
            $archive,
            $fetchrows,
            $sort,
            $access_override,
            $ignore_filters,
            $return_disk_usage,
            $recent_search_daylimit,
            $return_refs_only,
            $editable_only,
            $returnsql,
            $access,
            $smartsearch,
            $sql_filter,
            $sql_join,
            $select,
        ]
    );

    if ($external_search_results !== false) {
        log_keyword_usage($keywords_used, $external_search_results);
        return $external_search_results;
    }

    # Construct and perform the standard search query.
    $sql = new PreparedStatementQuery();
    if ($sql_filter->sql != "") {
        if ($sql->sql != "") {
            $sql->sql .= " AND ";
        }
        $sql->sql .= $sql_filter->sql;
        $sql->parameters = array_merge($sql->parameters, $sql_filter->parameters);
    }

    # Append custom permissions
    $t->sql .= $sql_join->sql;
    $t->parameters = array_merge($t->parameters, $sql_join->parameters);

    if ($score == "") {
        $score = $sql_hitcount_select;
    } # In case score hasn't been set (i.e. empty search)

    if (($t2->sql != "") && ($sql->sql != "")) {
        $sql->sql = " AND " . $sql->sql;
    }

    $standard_projection = !$return_disk_usage
        && str_starts_with($count_source_select, 'r.ref, ')
        && $select->sql === $count_source_select . ", " . $sql_hitcount_select . " total_hit_count";
    $unique_ref = $count_select === 'r.ref' && $t->sql === $unique_join_sql;
    $distinct = 'DISTINCT ';
    $group_by = ' GROUP BY r.ref, user_access, group_access';
    $standard_ranking = $standard_projection && $t->sql === $unique_join_sql && !$returnsql
        && !$modified_select && !$modified_select2
        && ($score === $sql_hitcount_select || ($keyword_rank && $score === 'h.score'));
    if ($standard_ranking && $unique_ref) {
        // Each result already has a unique ref. Keep the node aggregates for identical
        // score types and NULL handling. With no positive node joins there is no sum.
        $distinct = '';
        $group_by = $sql_hitcount_select === 'r.hit_count' ? '' : ' GROUP BY r.ref';
    }

    setup_search_chunks($fetchrows, $chunk_offset, $search_chunk_size);
    $flat_refs = $native_ref_list && $return_refs_only && $fetchrows === -1;
    $native_order = $standard_ranking && $relevance_order
        && get_hook_functions('modifyorderarray') === []
        && get_hook_functions('search_pipeline_setup') === [];
    $rank_first = $native_order
        && (($flat_refs && $unique_ref) || (!$return_refs_only && $search_chunk_size > 0))
        && str_contains($access_projection, ' resultant_access');

    // Materialising a reader's grants pays off on a broad browse, but can be much
    // more expensive than indexed lookups when a node or collection narrows the search.
    $grouped_grants = $rank_first && isset($user_grant, $group_grant) && $search === '' && $t->sql === $standard_joins
        && !is_int($resource_collection) && !$recent_search_daylimit && !$editable_only && !$usersearchfilter;
    if ($grouped_grants) {
        // One row per (resource, user access, group access), including missing grants.
        // Keep both permission predicates and their parameter order unchanged.
        $t->sql = " LEFT JOIN (
                SELECT DISTINCT resource, access FROM resource_custom_access rca2 WHERE {$user_grant}
            ) rca2 ON r.ref = rca2.resource
            LEFT JOIN (
                SELECT DISTINCT resource, access FROM resource_custom_access rca WHERE {$group_grant}
            ) rca ON r.ref = rca.resource "
            . $type_join;
        $group_by = '';
    }
    if ($native_order && !$unique_ref) {
        // Keep tied access variants in the same order across page boundaries.
        $order_by .= ', user_access ASC, group_access ASC';
    }

    $from = " FROM resource r" . $t->sql . " WHERE " . $t2->sql . $sql->sql;
    $results_sql = new PreparedStatementQuery();
    $results_sql->sql = $sql_prefix . "SELECT {$distinct}{$score} score, {$select->sql}"
        . $from . $group_by . " ORDER BY " . $order_by . $sql_suffix;
    $results_sql->parameters = array_merge($select->parameters, $t->parameters, $t2->parameters, $sql->parameters);

    $rank_page = false;
    if ($rank_first) {
        // Without grant joins each exact node matches once. Preserve SUM's
        // decimal type and NULL propagation without grouping the matching resources.
        $rank_hits = $sql_hitcount_select;
        if ($unique_ref && $node_hitcount !== '') {
            $rank_hits = "(CAST(r.hit_count AS DECIMAL(32, 0)) + ({$node_hitcount}))";
            $group_by = '';
        }
        // Keyword relevance is independent of the resource and selected node hit counts.
        $rank_score = $keyword_rank ? $score : $rank_hits;
        $rank_access = $unique_ref ? '' : $access_projection;
        $ranked = "SELECT r.ref, {$rank_score} score, {$rank_hits} total_hit_count{$rank_access}"
            . $from . $group_by . " ORDER BY {$order_by}";
        if ($flat_refs) {
            $results_sql->sql = $ranked;
        } else {
            // LIMIT keeps the ranking inside the derived table. Fetch the display
            // columns for the page by primary key and restore its order in the same statement.
            $limit = sql_limit($chunk_offset, $search_chunk_size);
            $display = $unique_ref ? $count_source_select : str_replace(
                $access_projection,
                ', ranked.group_access, ranked.user_access, ranked.resultant_access',
                $count_source_select
            );
            $results_sql->sql = "SELECT ranked.score, {$display}, ranked.total_hit_count
                FROM ({$ranked} {$limit}) ranked
                JOIN resource r ON r.ref = ranked.ref"
                . $type_join . " ORDER BY {$order_by}";
            $rank_page = true;
        }
    }

    debug('$results_sql=' . $results_sql->sql . ", parameters: " . implode(",", $results_sql->parameters));

    if ($returnsql) {
        return $results_sql;
    }

    $count_sql = clone $results_sql;
    $count_sql->sql = str_replace("ORDER BY " . $order_by, "", $count_sql->sql);
    if ($standard_projection) {
        // These are the GROUP BY identity columns. Retain access variants and duplicate-join
        // elimination without fetching display columns or evaluating relevance aggregates.
        $count_distinct = $unique_ref || $grouped_grants ? '' : 'DISTINCT ';
        $count_sql = new PreparedStatementQuery(
            "SELECT {$count_distinct}{$count_select}" . $from,
            array_merge($t->parameters, $t2->parameters, $sql->parameters)
        );

        // For unpaged, ID-ordered ref lists the count projection already contains every
        // grouping key. Preserve duplicates for different access variants of the same ref.
        if (
            $return_refs_only && $fetchrows === -1 && $order_by === "r.ref {$sort}"
            && !$modified_select && !$modified_select2
        ) {
            $results_sql = $count_sql->withStatement(new PreparedStatementQuery(" ORDER BY {$order_by}"));
        }
    }
    if ($flat_refs) {
        $ids = ps_query($results_sql->sql, $results_sql->parameters, fetch_specific_columns: 'ref');
        log_keyword_usage($keywords_used, ['total' => count($ids)]);
        return ['refs' => $ids];
    }
    if ($rank_page) {
        $data = ps_query($results_sql->sql, $results_sql->parameters);
        $result = sql_page_with_total_count($data, $search_chunk_size, $chunk_offset, true, $count_sql);
    } else {
        $result = sql_limit_with_total_count($results_sql, $search_chunk_size, $chunk_offset, true, $count_sql);
    }

    if ($return_refs_only) {
        // Preserve the structured page response or return ref-only rows for legacy callers.
        if (is_array($fetchrows)) {
            // Return without converting into the legacy padded array
            log_keyword_usage($keywords_used, $result);
            return $result;
        }

        $resultcount = $result["total"]  ?? 0;
        if ($resultcount > 0 && count($result["data"]) > 0) {
            $result = $result['data'];
            for ($index = 0; $index < count($result); ++$index) {
                if (count($result[$index]) > 1) {
                    $result[$index] = ['ref' => $result[$index]['ref']];
                }
            }
        } elseif (!is_array($fetchrows)) {
            $result = [];
        }
        log_keyword_usage($keywords_used, $result);
        return $result;
    }

    if (is_array($fetchrows)) {
        // Return without converting into the legacy padded array
        log_keyword_usage($keywords_used, $result);
        return $result;
    }
    $resultcount = $result["total"]  ?? 0;
    if ($resultcount > 0 & count($result["data"]) > 0) {
        $result = $result['data'];
        if ($search_chunk_size !== -1) {
            // Only perform legacy padding of results if not all rows have been requested or total may be incorrect
            $diff = $resultcount - count($result);
            while ($diff > 0) {
                $result = array_merge($result, array_fill(0, ($diff < 1000000 ? $diff : 1000000), 0));
                $diff -= 1000000;
            }
        }
        hook("beforereturnresults", "", array($result, $archive));
        log_keyword_usage($keywords_used, $result);
        return $result;
    } else {
        $result = [];
    }

    hook('zero_search_results');

    // No suggestions for field-specific searching or if just one keyword
    if (strpos($search, ":") !== false || count($keywords) === 1) {
        return "";
    }

    # All keywords resolved OK, but there were no matches
    # Remove keywords, least used first, until we get results.
    $lsql = new PreparedStatementQuery();
    $omitmatch = false;

    for ($n = 0; $n < count($keywords); $n++) {
        if (substr($keywords[$n], 0, 1) == "-") {
            $omitmatch = true;
            $omit = $keywords[$n];
        }
        if ($lsql->sql != "") {
            $lsql->sql .= " OR ";
        }
        $lsql->sql .= "keyword = ?";
        $lsql->parameters = array_merge($lsql->parameters, ["i", $keywords[$n]]);
    }

    if ($omitmatch) {
        return trim_spaces(str_replace(" " . $omit . " ", " ", " " . join(" ", $keywords) . " "));
    }
    if ($lsql->sql != "") {
        $least = ps_value("SELECT keyword value FROM keyword WHERE " . $lsql->sql . " ORDER BY hit_count ASC LIMIT 1", $lsql->parameters, "");
        return trim_spaces(str_replace(" " . $least . " ", " ", " " . join(" ", $keywords) . " "));
    } else {
        return array();
    }
}

// Take the current search URL and extract any nodes (putting into buckets) removing terms from $search
//
// Currently supports:
// @@!<node id> (NOT)
// @@<node id>@@<node id> (OR)
function resolve_given_nodes(&$search, &$node_bucket, &$node_bucket_not)
{

    // extract all of the words, a word being a bunch of tokens with optional NOTs
    if (preg_match_all('/(' . NODE_TOKEN_PREFIX . NODE_TOKEN_NOT . '*\d+)+/', $search, $words) === false || count($words[0]) == 0) {
        return;
    }

    // spin through each of the words and process tokens
    foreach ($words[0] as $word) {
        $search = preg_replace('/(, )?' . preg_quote($word, '/') . '\b/', '', $search); // remove the entire word and comma separator if found from the search string
        $search = trim(trim($search), ',');

        preg_match_all('/' . NODE_TOKEN_PREFIX . '(' . NODE_TOKEN_NOT . '*)(\d+)/', $word, $tokens);

        if (!metadata_field_view_access(ps_value("SELECT resource_type_field value FROM node WHERE ref = ?", ['i', (int)$tokens[2][0]], 0))) {
            continue;
        }

        if (count($tokens[1]) == 1 && $tokens[1][0] == NODE_TOKEN_NOT) {      // you are currently only allowed NOT condition for a single token within a single word
            $node_bucket_not[] = $tokens[2][0];       // add the node number to the node_bucket_not
            continue;
        }

        $node_bucket[] = $tokens[2];
    }
}
