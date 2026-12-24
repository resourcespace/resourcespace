<?php
# Collections functions
# Functions to manipulate collections

use Montala\ResourceSpace\CommandPlaceholderArg;

/**
 * Return all collections belonging to or shared with $user
 *
 * @param  integer $user
 * @param  string $find A search string
 * @param  string $order_by Column to sort by
 * @param  string $sort ASC or DESC sort order
 * @param  integer $fetchrows   How many rows to fetch
 * @param  boolean $auto_create Create a standard "Default Collection" if one doesn't exist
 * @return array
 */
function get_user_collections($user, $find = "", $order_by = "name", $sort = "ASC", $fetchrows = -1, $auto_create = true)
{
    global $usergroup, $themes_in_my_collections, $rs_session;
    global $anonymous_login,$username,$anonymous_user_session_collection;

    $condsql = "";
    $condparams = [];
    $keysql = "";
    $keyparams = [];
    $extrasql = "";
    $extraparams = [];
    $sort = strtoupper($sort) == "ASC" ? "ASC" : "DESC";

    if ($find == "!shared") {
        # only return shared collections
        $condsql = " WHERE (c.`type` = ? OR c.ref IN (SELECT DISTINCT collection FROM user_collection WHERE user<>? UNION SELECT DISTINCT collection FROM external_access_keys))";
        $condparams = array("i",COLLECTION_TYPE_PUBLIC,"i",$user);
    } elseif (strlen($find) == 1 && !is_numeric($find)) {
        # A-Z search
        $condsql = " WHERE c.name LIKE ?";
        $condparams = array("s",$find . "%");
    } elseif (strlen($find) > 1 || is_numeric($find)) {
        $keywords = split_keywords($find);
        $keysql = "";
        $keyparams = array();
        for ($n = 0; $n < count($keywords); $n++) {
            $keyref = resolve_keyword($keywords[$n], false);
            if ($keyref === false) {
                continue;
            }

            $keysql .= " JOIN collection_keyword k" . $n . " ON k" . $n . ".collection=ref AND (k" . $n . ".keyword=?)";
            $keyparams = array_merge($keyparams, ['i', $keyref]);
        }
    }

    $validtypes = [COLLECTION_TYPE_STANDARD, COLLECTION_TYPE_PUBLIC, COLLECTION_TYPE_REQUEST];
    if ($themes_in_my_collections) {
        $validtypes[] = COLLECTION_TYPE_FEATURED;
    }
    $condsql .= $condsql == "" ? "WHERE" : " AND";
    $condsql .= " c.`type` IN (" . ps_param_insert(count($validtypes)) . ")";
    $condparams =  array_merge($condparams, ps_param_fill($validtypes, "i"));

    if ($themes_in_my_collections) {
        // If we show featured collections, remove the categories
        $keysql .= " WHERE (clist.`type` IN (?,?,?) OR (clist.`type` = ? AND clist.`count` > 0))";
        $keyparams[] = "i";
        $keyparams[] = COLLECTION_TYPE_STANDARD;
        $keyparams[] = "i";
        $keyparams[] = COLLECTION_TYPE_PUBLIC;
        $keyparams[] = "i";
        $keyparams[] = COLLECTION_TYPE_REQUEST;
        $keyparams[] = "i";
        $keyparams[] = COLLECTION_TYPE_FEATURED;
    }

    if (isset($anonymous_login) && ($username == $anonymous_login) && $anonymous_user_session_collection) {
        // Anonymous user - only get the user's own collections that are for this session - although we can still join to
        // get collections that have been specifically shared with the anonymous user
        if ('' == $condsql) {
            $extrasql = " WHERE ";
        } else {
            $extrasql .= " AND ";
        }

        $extrasql .= " (c.session_id=?)";
        $extraparams = array("i",$rs_session);
    }

    $order_sort = "";
    $validsort =  array("name","ref","user","created","public","home_page_publish","type","parent");
    if ($order_by != "name" && in_array(strtolower($order_by), $validsort)) {
        $order_sort = " ORDER BY $order_by $sort";
    }

    // Control the selected columns. $query_select_columns is for the outer SQL and $collection_select_columns
    // is for the inner one. Both have some extra columns from the user & resource table.
    $collection_table_columns = [
        'ref',
        'name',
        'user',
        'created',
        'public',
        'allow_changes',
        'cant_delete',
        'keywords',
        'savedsearch',
        'home_page_publish',
        'home_page_text',
        'home_page_image',
        'session_id',
        'description',
        'type',
        'parent',
        'thumbnail_selection_method',
        'bg_img_resource_ref',
        'order_by',
    ];
    $query_select_columns = implode(', ', $collection_table_columns) . ', username, fullname, count';
    $collection_select_columns = [];
    foreach ($collection_table_columns as $column_name) {
        $collection_select_columns[] = "c.{$column_name}";
    }
    $collection_select_columns = implode(', ', $collection_select_columns) . ', u.username, u.fullname, count(r.resource) AS count';

    $query = "SELECT {$query_select_columns}
                FROM (
                         SELECT {$collection_select_columns}
                           FROM user AS u
                           JOIN collection AS c ON u.ref = c.user AND c.user = ?
                LEFT OUTER JOIN collection_resource AS r ON c.ref = r.collection
                       $condsql 
                       $extrasql
                       GROUP BY c.ref
        
                          UNION
                         SELECT {$collection_select_columns}
                           FROM user_collection AS uc
                           JOIN collection AS c ON uc.collection = c.ref AND uc.user = ? AND c.user <> ?
                LEFT OUTER JOIN collection_resource AS r ON c.ref = r.collection
                      LEFT JOIN user AS u ON c.user = u.ref
                       $condsql
                       GROUP BY c.ref
        
                          UNION
                         SELECT {$collection_select_columns}
                           FROM usergroup_collection AS gc
                           JOIN collection AS c ON gc.collection = c.ref AND gc.usergroup = ? AND c.user <> ?
                LEFT OUTER JOIN collection_resource AS r ON c.ref = r.collection
                      LEFT JOIN user AS u ON c.user = u.ref
                       $condsql
                        GROUP BY c.ref
        ) AS clist
        $keysql
        GROUP BY ref $order_sort";

    $queryparams = array_merge(
        array("i",$user),
        $condparams,
        $extraparams,
        array("i", $user,"i", $user),
        $condparams,
        array("i", $usergroup,"i",$user),
        $condparams,
        $keyparams
    );

    $return = ps_query($query, $queryparams, 'collection_access' . $user);

    if ($order_by == "name") {
        if ($sort == "ASC") {
            usort($return, 'collections_comparator');
        } elseif ($sort == "DESC") {
            usort($return, 'collections_comparator_desc');
        }
    }

    // To keep Default Collection creation consistent: Check that user has at least one collection of his/her own  (not if collection result is empty, which may include shares),
    $hasown = false;
    for ($n = 0; $n < count($return); $n++) {
        if ($return[$n]['user'] == $user) {
            $hasown = true;
        }
    }

    if (!$hasown && $auto_create && $find == "") { # User has no collections of their own, and this is not a search. Make a new 'Default Collection'
        # No collections of one's own? The user must have at least one Default Collection
        global $usercollection;
        $usercollection = create_collection($user, "Default Collection", 0, 1); // make not deletable
        set_user_collection($user, $usercollection);

        # Recurse to send the updated collection list.
        return get_user_collections($user, $find, $order_by, $sort, $fetchrows, false);
    }

    return $return;
}

$GLOBALS['get_collection_cache'] = array();
/**
 * Returns all data for collection $ref.
 *
 * @param  int  $ref        Collection ID
 * @param bool  $usecache   Optionally retrieve from cache
 *
 * @return array|boolean
 */
function get_collection($ref, $usecache = false)
{
    global $lang, $userref,$k;
    if (isset($GLOBALS['get_collection_cache'][$ref]) && $usecache) {
        return $GLOBALS['get_collection_cache'][$ref];
    }

    $columns = ", u.fullname, u.username";

    $return = ps_query("SELECT " . columns_in('collection', 'c') . $columns . " FROM collection c LEFT OUTER JOIN user u ON u.ref = c.user WHERE c.ref = ?", array("i",$ref));

    if (count($return) == 0) {
        return false;
    } else {
        $return = $return[0];
        $users = ps_array("SELECT u.username value FROM user u,user_collection c WHERE u.ref=c.user AND c.collection = ? ORDER BY u.username", array("i",$ref));
        $return["users"] = join(", ", $users);

        $groups = ps_array("SELECT concat('" . $lang["groupsmart"] . ": ',u.name) value FROM usergroup u,usergroup_collection c WHERE u.ref = c.usergroup AND c.collection = ? ORDER BY u.name", array("i",$ref));
        $return["groups"] = join(", ", $groups);


        $request_feedback = 0;
        if ($return["user"] != $userref) {
            # If this is not the user's own collection, fetch the user_collection row so that the 'request_feedback' property can be returned.
            $request_feedback = ps_value("SELECT request_feedback value FROM user_collection WHERE collection = ? AND user = ?", array("i",$ref,"i",$userref), 0);
            if (!$request_feedback && $k == "") {
                # try to set via usergroup_collection
                global $usergroup;
                $request_feedback = ps_value("SELECT request_feedback value FROM usergroup_collection WHERE collection = ? AND usergroup = ?", array("i",$ref,"i",$usergroup), 0);
            }
        }
        if ($k != "") {
            # If this is an external user (i.e. access key based) then fetch the 'request_feedback' value from the access keys table
            $request_feedback = ps_value(
                'SELECT request_feedback AS value FROM external_access_keys
                  WHERE access_key = ? AND collection = ? AND request_feedback = 1',
                ['s', $k, 'i', $ref],
                0
            );
        }

        $return["request_feedback"] = $request_feedback;

        // Legacy property which is now superseded by types. FCs need to be public before they can be put under a category by an admin (perm h)
        global $COLLECTION_PUBLIC_TYPES;
        $return["public"] = (int) in_array($return["type"], $COLLECTION_PUBLIC_TYPES);

        $GLOBALS['get_collection_cache'][$ref] = $return;
        return $return;
    }
}

/**
 * Return collection resources, optionally restricted to specified IDs, or their total count.
 * The default call still returns the complete ordered list. Replacement hooks receive
 * the original collection argument; filtering/counting is applied to their returned list.
 *
 * @param  int  $collection   ID of collection being requested
 * @param array|null $resources Resource IDs to check, or null for all members
 * @param bool $count_only Return the number of matching members instead of their IDs
 *
 * @return array|int|false Resource IDs, count, or false for an invalid collection ID
 */
function get_collection_resources($collection, ?array $resources = null, bool $count_only = false)
{
    global $userref;

    # For many cases (e.g. when displaying a collection for a user) a search is used instead so permissions etc. are honoured.
    if (!is_int_loose($collection)) {
        return false;
    }

    # Check if review collection if so delete any resources moved out of users archive status permissions by other users
    if ((string)$collection == "-" . $userref) {
        collection_cleanup_inaccessible_resources($collection);
    }

    $plugin_collection_resources = hook('replace_get_collection_resources', "", array($collection));
    if (is_array($plugin_collection_resources)) {
        if ($resources !== null) {
            $requested = array_fill_keys(array_map('intval', $resources), true);
            $plugin_collection_resources = array_values(array_filter(
                $plugin_collection_resources,
                static fn($ref): bool => isset($requested[(int) $ref])
            ));
        }
        return $count_only ? count($plugin_collection_resources) : $plugin_collection_resources;
    }

    $where = ' WHERE collection=?';
    $parameters = ['i', $collection];
    if ($resources !== null) {
        $resources = array_values(array_unique(array_filter($resources, 'is_int_loose')));
        if ($resources === []) {
            return $count_only ? 0 : [];
        }
        $where .= ' AND cr.resource IN (' . ps_param_insert(count($resources)) . ')';
        $parameters = array_merge($parameters, ps_param_fill($resources, 'i'));
    }
    $from = ' FROM collection_resource cr JOIN resource r ON r.ref=cr.resource';
    if ($count_only) {
        return (int) ps_value('SELECT COUNT(*) AS value' . $from . $where, $parameters, 0);
    }
    return ps_array(
        'SELECT cr.resource AS value' . $from . $where
        . ' ORDER BY sortorder ASC, date_added DESC, cr.resource ASC',
        $parameters
    );
}

/**
* Get all resources in a collection without checking permissions or filtering by workflow states.
* This is useful when you want to get all the resources for further subprocessing (@see render_selected_collection_actions()
* as an example)
*
* @param integer $ref Collection ID
*
* @return array
*/
function get_collection_resources_with_data($ref)
{
    if (!is_numeric($ref)) {
        return array();
    }

    $result = ps_query(
        "
            SELECT r.*
              FROM collection_resource AS cr
        RIGHT JOIN resource AS r ON cr.resource = r.ref
             WHERE cr.collection = ?
          ORDER BY cr.sortorder ASC , cr.date_added DESC , cr.resource DESC
    ",
        array("i",$ref)
    );

    if (!is_array($result)) {
        return array();
    }

    return $result;
}

/**
 * Add resource $resource to collection $collection
 *
 * @param  integer  $resource
 * @param  integer  $collection
 * @param  boolean  $smartadd
 * @param  string   $size
 * @param  string   $addtype
 * @param  boolean  $col_access_control     Collection access control. Is user allowed to add to it? You can leave it null
 *                                          to allow this function to determine it but it may have performance issues.
 * @param  array    $external_shares        List of external share keys. {@see get_external_shares()}. You can leave it null
 *                                          to allow this function to determine it but it will affect performance.
 * @param  string   $search                 Optionsl search string. Used to update resource_node hit count
 *
 * @param  integer  $sort_order             Sort order of resource in collection
 *
 * @return boolean | string
 */
function add_resource_to_collection(
    $resource,
    $collection,
    $smartadd = false,
    $size = "",
    $addtype = "",
    ?bool $col_access_control = null,
    ?array $external_shares = null,
    string $search = '',
    ?int $sort_order = null
) {
    global $lang;

    if (!is_int_loose($collection) || !is_int_loose($resource)) {
        return $lang["cantmodifycollection"];
    }

    $resource_data = ps_query('SELECT resource_type, archive FROM `resource` WHERE ref = ?;', array('i', $resource));
    if (count($resource_data) !== 1) {
        return $lang["cantmodifycollection"] . ' ' . $lang["resourcenotfound"];
    }

    global $collection_allow_not_approved_share, $collection_block_restypes;
    $addpermitted = $col_access_control ?? (
        (collection_writeable($collection) && !is_featured_collection_category_by_children($collection))
        || $smartadd
    );

    if ($addpermitted && !$smartadd && (count($collection_block_restypes) > 0)) { // Can't always block adding resource types since this may be a single resource managed request
        if ($addtype == "") {
            $addtype = $resource_data[0]['resource_type'];
        }
        if (in_array($addtype, $collection_block_restypes)) {
            $addpermitted = false;
        }
    }

    if ($addpermitted) {
        $collection_data = get_collection($collection, true);

        // If this is a featured collection apply all the external access keys from the categories which make up its
        // branch path to prevent breaking existing shares for any of those featured collection categories.
        $fc_branch_path_keys = [];
        if ($collection_data !== false && $collection_data['type'] === COLLECTION_TYPE_FEATURED) {
            $branch_category_ids = array_column(
                // determine the branch from the parent because the keys for the collection in question will be done below
                get_featured_collection_category_branch_by_leaf((int)$collection_data['parent'], []),
                'ref'
            );
            foreach ($branch_category_ids as $fc_category_id) {
                $fc_branch_path_keys = array_merge(
                    $fc_branch_path_keys,
                    get_external_shares([
                        'share_collection' => $fc_category_id,
                        'share_type' => 0,
                        'ignore_permissions' => true
                    ])
                );
            }
        }


        # Check if this collection has already been shared externally. If it has, we must fail if not permitted or add a further entry
        # for this specific resource, and warn the user that this has happened.
        $keys = array_merge(
            $external_shares ?? get_external_shares(array("share_collection" => $collection,"share_type" => 0,"ignore_permissions" => true)),
            $fc_branch_path_keys
        );
        if (count($keys) > 0) {
            $archivestatus = $resource_data[0]['archive'];
            if ($archivestatus < 0 && !$collection_allow_not_approved_share) {
                global $lang;
                $lang["cantmodifycollection"] = $lang["notapprovedresources"] . $resource;
                return false;
            }

            // Check if user can share externally and has open access. We shouldn't add this if they can't share externally, have restricted access or only been granted access
            if (!can_share_resource($resource)) {
                return false;
            }

            # Set the flag so a warning appears.
            global $collection_share_warning;
            # Check to see if all shares have expired
            $expiry_dates = ps_array("SELECT DISTINCT expires value FROM external_access_keys WHERE collection = ?", ["i",$collection]);
            $datetime = time();
            $collection_share_warning = true;
            foreach ($expiry_dates as $date) {
                if ($date != "" && $date < $datetime) {
                    $collection_share_warning = false;
                }
            }

            for ($n = 0; $n < count($keys); $n++) {
                # Insert a new access key entry for this resource/collection.
                global $userref;
                ps_query(
                    'INSERT INTO external_access_keys(resource, access_key, user, collection, `date`, expires, access, usergroup, password_hash) VALUES (?, ?, ?, ?, now(), ?, ?, ?, ?)',
                    [
                        'i', $resource,
                        's', $keys[$n]['access_key'],
                        'i', $userref,
                        'i', $collection ?: null,
                        's', $keys[$n]['expires'] ?: null,
                        'i', $keys[$n]['access'],
                        'i', $keys[$n]['usergroup'] ?: null,
                        's', $keys[$n]['password_hash'] ?: null,
                    ]
                );
                collection_log($collection, LOG_CODE_COLLECTION_SHARED_RESOURCE_WITH, $resource, $keys[$n]["access_key"]);
            }
        }

        hook("Addtocollectionsuccess", "", array("resourceId" => $resource, "collectionId" => $collection));

        ps_query('DELETE FROM collection_resource WHERE collection = ? AND resource = ?', ['i', $collection, 'i', $resource]);
        ps_query(
            'INSERT INTO collection_resource(collection, resource, sortorder) VALUES (?, ?, ?)',
            ['i', $collection, 'i', $resource, 'i', $sort_order ?: null]
        );

        # Update the hitcounts for the search nodes (if search specified)
        if (strpos($search, NODE_TOKEN_PREFIX) !== false) {
            update_node_hitcount_from_search($resource, $search);
        }

        if ($collection_data !== false && $collection_data['type'] != COLLECTION_TYPE_SELECTION) {
            collection_log($collection, LOG_CODE_COLLECTION_ADDED_RESOURCE, $resource);
        }

        if ($collection_data['type'] === COLLECTION_TYPE_FEATURED) {
            clear_featured_collection_cache();
        }

        // Clear theme image cache
        clear_query_cache("themeimage");
        clear_query_cache('col_total_ref_count_w_perm');

        return true;
    } else {
        return $lang["cantmodifycollection"];
    }
}

/**
 * Remove resource $resource from collection $collection
 *
 * @param  integer $resource
 * @param  integer $collection
 * @param  boolean $smartadd
 * @return boolean | string
 */
function remove_resource_from_collection($resource, $collection, $smartadd = false)
{
    global $lang;

    if ((string)(int)$collection != (string)$collection || (string)(int)$resource != (string)$resource) {
        return $lang["cantmodifycollection"];
    }

    if ($smartadd || collection_writeable($collection)) {
        hook("Removefromcollectionsuccess", "", array("resourceId" => $resource, "collectionId" => $collection));
        $delparams = ["i",$resource,"i",$collection];
        ps_query("DELETE FROM collection_resource WHERE resource = ? AND collection = ?", $delparams);
        ps_query("DELETE FROM external_access_keys WHERE resource = ? AND collection = ?", $delparams);

        // collection_writeable() has already loaded this collection for normal removals.
        if ($smartadd || get_collection($collection, true)['type'] === COLLECTION_TYPE_FEATURED) {
            clear_featured_collection_cache();
        }

        // log this
        collection_log($collection, LOG_CODE_COLLECTION_REMOVED_RESOURCE, $resource);

        // Clear theme image cache
        clear_query_cache("themeimage");
        clear_query_cache('col_total_ref_count_w_perm');

        return true;
    } else {
        return $lang["cantmodifycollection"];
    }
}

/**
 * Add resource(s) $resources to collection $collection
 *
 * @param  mixed $resources
 * @param  mixed $collection
 * @return boolean | string
 */
function collection_add_resources($collection, $resources = '', $search = '', $selected = false)
{
    global $USER_SELECTION_COLLECTION,$lang;
    if (
            !is_int_loose($collection)
        ||  ($resources == '' && $search == '')
        ||  !collection_writeable($collection)
        ||  is_featured_collection_category_by_children($collection)
    ) {
        return $lang["cantmodifycollection"];
    }
    $access_control = true;
    $external_share_keys = get_external_shares([
        'share_collection' => $collection,
        'share_type' => 0,
        'ignore_permissions' => true,
    ]);

    if ($selected) {
        $resources = get_collection_resources($USER_SELECTION_COLLECTION);
    } elseif ($resources == '') {
        $resources = do_search($search);
    }

    if ($resources === false) {
        return $lang["noresourcesfound"];
    }
    if (!is_array($resources)) {
        $resources = explode(",", $resources);
    }

    if (count($resources) == 0) {
        return $lang["noresourcesfound"];
    }
    $collection_resources       = get_collection_resources($collection);
    $refs_to_add = array_diff($resources, $collection_resources);

    $errors = 0;
    foreach ($refs_to_add as $ref) {
        if (!add_resource_to_collection($ref, $collection, false, '', '', $access_control, $external_share_keys)) {
            $errors++;
        }
    }

    if ($errors == 0) {
        return true;
    } else {
        return $lang["cantaddresourcestocolection"];
    }
}

/**
 * collection_remove_resources
 *
 * @param  mixed $collection
 * @param  mixed $resources
 * @param  mixed $removeall
 * @return boolean | string
 */
function collection_remove_resources($collection, $resources = '', $removeall = false, $selected = false)
{
    global $USER_SELECTION_COLLECTION,$lang;

    if (
        (string)(int)$collection != (string)$collection
        || ($resources == '' && !$removeall && !$selected)
        || (!collection_writeable($collection))
        || is_featured_collection_category_by_children($collection)
    ) {
        return $lang["cantmodifycollection"];
    }

    if ($removeall) {
        foreach (get_collection_resources($collection) as $ref) {
            remove_resource_from_collection($ref, $collection);
        }
        return true;
    }

    if ($selected) {
        $resources = get_collection_resources($USER_SELECTION_COLLECTION);
    }
    if ($resources === false) {
        return $lang["noresourcesfound"];
    }

    $collection_resources       = get_collection_resources($collection);

    if (!is_array($resources)) {
        $resources = explode(",", $resources);
    }
    $refs_to_remove = array_intersect($collection_resources, $resources);

    $errors = 0;
    foreach ($refs_to_remove as $ref) {
        if (!remove_resource_from_collection($ref, $collection)) {
            $errors++;
        }
    }

    if ($errors == 0) {
        return true;
    } else {
        return $lang["cantremoveresourcesfromcollection"];
    }
}

/**
 * Check whether a selection overlaps the current collection, for the remove-selected action.
 * The caller supplies the current user's collections. Membership does not grant resource access.
 *
 * @param int $selection Selection reference.
 * @param int $current Current collection reference.
 * @return bool Whether at least one existing resource belongs to both.
 */
function selection_overlaps_collection(int $selection, int $current): bool
{
    if ($current === -(int) $GLOBALS['userref'] || get_hook_functions('replace_get_collection_resources') !== []) {
        // Preserve review cleanup and plugin-defined membership.
        $members = get_collection_resources($current);
        $selected = array_column(get_collection_resources_with_data($selection), 'ref');
        return is_array($members) && array_intersect($members, $selected) !== [];
    }

    return (bool) ps_value(
        'SELECT 1 AS value FROM collection_resource selected
           JOIN collection_resource current_cr ON current_cr.resource = selected.resource
           JOIN resource r ON r.ref = selected.resource
          WHERE selected.collection = ? AND current_cr.collection = ? LIMIT 1',
        ['i', $selection, 'i', $current],
        0
    );
}

/**
 * Check edit-button visibility for the visible selection, including per-resource plugin grants.
 *
 * @param int $collection Selection collection.
 * @param string $restypes Resource type filter.
 * @param string $archive Workflow filter.
 * @return bool True when the selection has visible members and all are editable.
 */
function selection_allows_edit(int $collection, string $restypes, string $archive): bool
{
    $search = '!collection' . $collection;
    $check_grants = get_hook_functions('customediteaccess') !== []
        || get_hook_functions('alternativeresults') !== []
        || get_hook_functions('modifyfetchrows') !== [];
    $fetch = $check_grants ? -1 : [0, 0];
    $editable = do_search(
        $search,
        $restypes,
        'resourceid',
        $archive,
        $fetch,
        stats_logging: false,
        return_refs_only: true,
        editable_only: true
    );
    $all = do_search(
        $search,
        $restypes,
        'resourceid',
        $archive,
        $fetch,
        stats_logging: false,
        return_refs_only: true
    );
    if (!$check_grants) {
        return ($all['total'] ?? 0) > 0 && ($editable['total'] ?? 0) === $all['total'];
    }

    $refs = is_array($all) ? array_column($all, 'ref') : [];
    $editable_refs = is_array($editable) ? array_column($editable, 'ref') : [];
    foreach (array_diff($refs, $editable_refs) as $ref) {
        if (!hook('customediteaccess', '', [$ref])) {
            return false;
        }
    }
    return $refs !== [];
}

/**
 * Reconcile visible selection members with search matches and reuse them to determine emptiness.
 * Hidden members are retained, as with the collection search previously used by the search page.
 * Removal goes through the collection helpers to preserve authorisation, logging and hooks.
 *
 * @param int|null $collection Selection collection ID, or null if none exists
 * @param array|null $matches Matching search rows; null skips cleanup
 * @return array{removed: array, empty: bool} Requested removals and whether the visible selection is empty
 */
function reconcile_selection_collection(?int $collection, ?array $matches): array
{
    if ($collection === null) {
        return ['removed' => [], 'empty' => true];
    }

    $visible = do_search('!collection' . $collection);
    $refs = is_array($visible) ? array_column($visible, 'ref') : [];
    $removed = $matches === null ? [] : array_diff($refs, array_column($matches, 'ref'));
    if ($removed !== []) {
        if (collection_remove_resources($collection, $removed) === true) {
            $refs = array_diff($refs, $removed);
        } else {
            // Failed/partial removals must not incorrectly clear the selection controls.
            $remaining = do_search('!collection' . $collection);
            $refs = is_array($remaining) ? array_column($remaining, 'ref') : [];
        }
    }

    return ['removed' => $removed, 'empty' => $refs === []];
}

/**
 * Is the collection $collection writable by the current user?
 * Returns true if the current user has write access to the given collection.
 *
 * @param  integer $collection
 * @return boolean
 */
function collection_writeable($collection)
{
    $collectiondata = get_collection($collection, true);
    if ($collectiondata === false) {
        return false;
    }

    global $userref,$usergroup, $allow_smart_collections;
    if (
        $allow_smart_collections && !isset($userref)
        && isset($collectiondata['savedsearch']) && $collectiondata['savedsearch'] != null
    ) {
            return false; // so "you cannot modify this collection"
    }
    if ($collectiondata['type'] == COLLECTION_TYPE_REQUEST && !checkperm('R')) {
        return false;
    }

    # Load a list of attached users
    $attached = ps_array("SELECT user value FROM user_collection WHERE collection = ?", ["i",$collection]);
    $attached_groups = ps_array("SELECT usergroup value FROM usergroup_collection WHERE collection = ?", ["i",$collection]);

    // Can edit if
    // - The user owns the collection (if we are anonymous user and are using session collections then this must also have the same session id )
    // - The user has system setup access (needs to be able to sort out user issues)
    // - Collection changes are allowed and :-
    //    a) User is attached to the collection or
    //    b) Collection is public or a theme and the user either has the 'h' permission or the collection is editable

    global $usercollection,$username,$anonymous_login,$anonymous_user_session_collection, $rs_session;
    debug("collection session : " . $collectiondata["session_id"]);
    debug("collection user : " . $collectiondata["user"]);
    debug("anonymous_login : " . isset($anonymous_login) && is_string($anonymous_login) ? $anonymous_login : "(no)");
    debug("userref : " . $userref);
    debug("username : " . $username);
    debug("anonymous_user_session_collection : " . (($anonymous_user_session_collection) ? "TRUE" : "FALSE"));

    $writable =
        // User either owns collection AND is not the anonymous user, or is the anonymous user with a matching/no session
        ($userref == $collectiondata["user"] && (!isset($anonymous_login) || $username != $anonymous_login || !$anonymous_user_session_collection || $collectiondata["session_id"] == $rs_session))
        // Collection is public AND either they have the 'h' permission OR allow_changes has been set
        || ((checkperm("h") || $collectiondata["allow_changes"] == 1) && $collectiondata["public"] == 1)
        // Collection has been shared but is not public AND user is either attached or in attached group
        || ($collectiondata["allow_changes"] == 1 && $collectiondata["public"] == 0 && (in_array($userref, $attached) || in_array($usergroup, $attached_groups)))
        // System admin
        || checkperm("a")
        // Adding to active upload_share
        || upload_share_active() == $collection
        // This is a request collection and user is an admin user who can approve requests
        || (checkperm("R") && $collectiondata['type'] == COLLECTION_TYPE_REQUEST && checkperm("t"));

    // Check if user has permission to manage research requests. If they do and the collection is research request allow writable.
    if ($writable === false && checkperm("r")) {
        include_once 'research_functions.php';
        $research_requests = get_research_requests();
        $collections = array();
        foreach ($research_requests as $research_request) {
            $collections[] = $research_request["collection"];
        }
        if (in_array($collection, $collections)) {
            $writable = true;
        }
    }

    return $writable;
}

/**
 * Remove a rejected key from the request after normal authentication. Signed-in users
 * viewing a valid external share as internal users also follow that authentication path.
 *
 * @param mixed $collection Requested collection reference.
 * @return void Clears both global and request key values on failure.
 */
function discard_invalid_collection_key($collection): void
{
    global $k;

    if (
        $k !== ''
        && !(internal_share_access() && is_int_loose($collection) && collection_access_key_valid((int) $collection, $k))
    ) {
        $k = '';
        unset($_POST['k'], $_GET['k'], $_COOKIE['k']);
    }
}

/**
 * Returns true if the current user has read access to the given collection.
 *
 * @param  integer $collection
 * @param  boolean $persistent_access_only Ignore share keys, feedback access and access overrides when attaching a collection
 * @return boolean
 */
function collection_readable($collection, bool $persistent_access_only = false)
{
    global $userref, $usergroup, $ignore_collection_access;

    $k = $persistent_access_only ? '' : (string) getval('k', '');
    $valid_external_access_key = false;
    if ($k != '' && is_int_loose($collection)) {
        # Check that the access key was issued for this collection, without acting on it: the sharing user is not
        # emulated and lastused in external_access_keys is not updated
        #  *** This check should not replace access checking on load of the page ***
        $cache_key = $collection . ':' . $k;
        $valid_external_access_key = $GLOBALS['collection_readable_key_check_cache'][$cache_key]
            ??= collection_access_key_valid((int) $collection, $k);
    }

    # Fetch collection details.
    if (!is_numeric($collection)) {
        return false;
    }
    $collectiondata = get_collection($collection, true);
    if ($collectiondata === false) {
        return false;
    }

    # Load a list of attached users
    $attached = ps_array("SELECT user value FROM user_collection WHERE collection = ?", ["i",$collection]);
    $attached_groups = ps_array("SELECT usergroup value FROM usergroup_collection WHERE collection = ?", ["i",$collection]);

    // Feedback requests do not grant access independently of attachments or a valid share.
    if (
        $collectiondata['type'] == COLLECTION_TYPE_PUBLIC
        || ($collectiondata['type'] == COLLECTION_TYPE_FEATURED && featured_collection_check_access_control($collection))
        || $valid_external_access_key
        || (!$persistent_access_only && $k == "" && $ignore_collection_access)
    ) {
        return true;
    }

        # Perform these checks only if a user is logged in
        # Access if:
        #   - It's their collection
        #   - It's a public collection (or featured collection to which user has access to)
        #   - They have the 'access and edit all collections' admin permission
        #   - They are attached to this collection
        #   - Option to ignore collection access is enabled and k is empty
    if (
            is_numeric($userref)
            && ($userref == $collectiondata["user"]
            || $collectiondata['type'] == COLLECTION_TYPE_PUBLIC
            || ($collectiondata['type'] == COLLECTION_TYPE_FEATURED && featured_collection_check_access_control($collection))
            || checkperm("h")
            || in_array($userref, $attached)
            || in_array($usergroup, $attached_groups)
            || checkperm("R")
            || $valid_external_access_key
            || (!$persistent_access_only && $k == "" && $ignore_collection_access))
    ) {
        return true;
    }

    return false;
}

/**
 * Check the collection bar selection, including a saved selection after permissions change.
 * External keys never grant persistent access, and anonymous selections remain session-scoped.
 *
 * @param mixed $collection Requested or previously saved collection reference.
 * @return bool Whether this user can select it.
 */
function collection_selectable($collection): bool
{
    if (!is_int_loose($collection)) {
        return false;
    }
    if (is_anonymous_user() && $GLOBALS['anonymous_user_session_collection']) {
        return search_special_collection_listed((int) $collection);
    }
    return collection_readable($collection, true)
        || (checkperm('a') && get_collection($collection, true) !== false)
        || search_special_collection_researched((int) $collection);
}

/**
 * Sets the current collection of $user to be $collection
 *
 * @param  integer $user
 * @param  integer $collection
 * @return void
 */
function set_user_collection($user, $collection)
{
    global $usercollection,$username,$anonymous_login,$anonymous_user_session_collection;
    if (!(isset($anonymous_login) && $username == $anonymous_login) || !$anonymous_user_session_collection) {
        ps_query("UPDATE user SET current_collection = ? WHERE ref = ?", ["i",$collection,"i",$user]);
    }
    $usercollection = $collection;
}

/**
 * Creates a new collection for user $userid called $name
 *
 * @param  integer $userid
 * @param  string $name
 * @param  boolean $allowchanges
 * @param  boolean $cant_delete
 * @param  integer $ref
 * @param  boolean $public
 * @return integer
 */
function create_collection($userid, $name, $allowchanges = 0, $cant_delete = 0, $ref = 0, $public = false, $extraparams = array())
{
    debug_function_call("create_collection", func_get_args());

    global $username,$anonymous_login,$rs_session, $anonymous_user_session_collection;
    if (($username == $anonymous_login && $anonymous_user_session_collection) || upload_share_active()) {
        // We need to set a collection session_id for the anonymous user. Get session ID to create collection with this set
        $rs_session = get_rs_session_id(true);
    } else {
        $rs_session = "";
    }

    $setcolumns = array();
    $extracolopts = array("type",
                        "keywords",
                        "saved_search",
                        "session_id",
                        "description",
                        "savedsearch",
                        "parent",
                        "thumbnail_selection_method",
                    );
    foreach ($extracolopts as $coloption) {
        if (isset($extraparams[$coloption])) {
            $setcolumns[$coloption] = $extraparams[$coloption];
        }
    }

    $name = collection_name_valid($name, $cant_delete);

    $setcolumns["name"]             = mb_strcut($name, 0, 100);
    $setcolumns["user"]             = is_numeric($userid) ? $userid : 0;
    $setcolumns["allow_changes"]    = $allowchanges;
    $setcolumns["cant_delete"]      = $cant_delete;
    $setcolumns["public"]           = $public ? COLLECTION_TYPE_PUBLIC : COLLECTION_TYPE_STANDARD;
    if ($ref != 0) {
        $setcolumns["ref"] = (int)$ref;
    }
    if (is_int_loose(trim($rs_session))) {
        $setcolumns["session_id"]   = $rs_session;
    }
    if ($public) {
        $setcolumns["type"]         = COLLECTION_TYPE_PUBLIC;
    }

    $insert_columns = array_keys($setcolumns);
    $insert_values  = array_values($setcolumns);

    $sql = "INSERT INTO collection
            (" . implode(",", $insert_columns) . ", created)
            VALUES
            (" . ps_param_insert(count($insert_values)) . ",NOW())";

    ps_query($sql, ps_param_fill($insert_values, 's'));

    $ref = sql_insert_id();
    index_collection($ref);

    clear_query_cache('collection_access' . $userid);

    return $ref;
}

/**
 * Delete a collection, its membership and its external shares, leaving resources intact.
 *
 * @param int|string|array $collection Collection reference or details from get_collection().
 * @return false|void False if the collection is missing or deletion is not permitted.
 */
function delete_collection($collection)
{
    global $home_dash, $lang, $userref, $k;

    // Only use the reference from a supplied row. The page and API have just loaded it into the cache.
    $ref = is_array($collection) ? ($collection['ref'] ?? null) : $collection;
    if (!is_int_loose($ref)) {
        return false;
    }
    $collection = get_collection($ref, is_array($collection));
    if (!$collection || !can_delete_collection($collection, $userref, $k)) {
        return false;
    }
    $ref = $collection["ref"];
    $type = $collection["type"];

    if (!collection_writeable($ref) || is_featured_collection_category_by_children($ref)) {
        return false;
    }

    // Match the owner, direct shares and group shares used by get_user_collections().
    $affected_users = ps_array(
        'SELECT ? AS value
         UNION
         SELECT user FROM user_collection WHERE collection = ?
         UNION
         SELECT u.ref FROM usergroup_collection AS gc JOIN user AS u ON u.usergroup = gc.usergroup
         WHERE gc.collection = ?',
        ['i', $collection['user'], 'i', $ref, 'i', $ref]
    );

    ps_query("DELETE FROM collection WHERE ref=?", array("i",$ref));
    ps_query("DELETE FROM collection_resource WHERE collection=?", array("i",$ref));
    ps_query("DELETE FROM collection_keyword WHERE collection=?", array("i",$ref));
    ps_query("DELETE FROM external_access_keys WHERE collection=?", array("i",$ref));
    unset($GLOBALS['get_collection_cache'][$ref]);

    if ($home_dash) {
        // Delete any dash tiles pointing to this collection
        $collection_dash_tiles = ps_array("SELECT ref value FROM dash_tile WHERE link LIKE ?", array("s","%search.php?search=!collection" . $ref . "&%"));
        if (count($collection_dash_tiles) > 0) {
            ps_query("DELETE FROM dash_tile WHERE ref IN (" .  ps_param_insert(count($collection_dash_tiles)) . ")", ps_param_fill($collection_dash_tiles, "i"));
            ps_query("DELETE FROM user_dash_tile WHERE dash_tile IN (" .  ps_param_insert(count($collection_dash_tiles)) . ")", ps_param_fill($collection_dash_tiles, "i"));
        }
    }

    collection_log($ref, LOG_CODE_COLLECTION_DELETED_COLLECTION, 0, $collection["name"] . " (" . $lang["owner"] . ":" . $collection["username"] . ")");

    if ($type === COLLECTION_TYPE_FEATURED) {
        clear_featured_collection_cache();
    }
    foreach ($affected_users as $user) {
        clear_query_cache('collection_access' . $user);
    }
}

/**
 * Adds script to page that refreshes the Collection bar
 *
 * @param  integer $collection  Collection id
 * @return void
 */
function refresh_collection_frame($collection = "")
{
    # Refresh the CollectionDiv
    global $baseurl, $headerinsert;

    if (getval("ajax", false)) {
        echo "<script  type=\"text/javascript\">
        CollectionDivLoad(\"" . $baseurl . "/pages/collections.php" . ((getval("k", "") != "") ? "?collection=" . urlencode(getval("collection", $collection)) . "&k=" . urlencode(getval("k", "")) . "&" : "?") . "nc=" . time() . "\");	
        </script>";
    } else {
        $headerinsert .= "<script  type=\"text/javascript\">
        CollectionDivLoad(\"" . $baseurl . "/pages/collections.php" . ((getval("k", "") != "") ? "?collection=" . urlencode(getval("collection", $collection)) . "&k=" . urlencode(getval("k", "")) . "&" : "?") . "nc=" . time() . "\");
        </script>";
    }
}

/**
 * The user groups whose public collections the current user sees when $public_collections_confine_group is set:
 * the user's own group, its children, its parent and its siblings (the other groups with the same parent).
 *
 * @return array User group references. The parent comes as stored, so it can be 0 or null for a top level group
 */
function public_collections_confined_groups(): array
{
    global $usergroup;

    $groups = array($usergroup); # Start with user's own group
    $usergroupparams = ["i",$usergroup];
    $groups = array_merge($groups, ps_array("SELECT ref value FROM usergroup WHERE parent=?", $usergroupparams, 'usergroup')); # Children
    $groups = array_merge($groups, ps_array("SELECT parent value FROM usergroup WHERE ref=?", $usergroupparams, 'usergroup')); # Parent
    $groups = array_merge($groups, ps_array("SELECT ref value FROM usergroup WHERE parent<>0 AND parent=(SELECT parent FROM usergroup WHERE ref=?)", $usergroupparams, 'usergroup')); # Siblings (same parent)
    return $groups;
}

/**
 * Performs a search for featured collections / public collections.
 *
 * @param  string $search
 * @param  string $order_by
 * @param  string $sort
 * @param  boolean $exclude_themes
 * @param  boolean $exclude_public
 * @param  boolean $include_resources
 * @param  boolean $override_group_restrict
 * @param  integer $fetchrows
 * @return array
 */
function search_public_collections($search = "", $order_by = "name", $sort = "ASC", $exclude_themes = true, $exclude_public = false, $include_resources = false, $override_group_restrict = false, $fetchrows = -1)
{
    global $userref,$public_collections_confine_group,$userref,$usergroup;

    $keysql = "";
    $sql = "";
    $sql_params = [];
    $select_extra = "";
    debug_function_call("search_public_collections", func_get_args());
    // Validate sort & order_by
    $sort = validate_sort_value($sort) ? $sort : 'ASC';
    $valid_order_bys = array("fullname", "name", "ref", "count", "type", "created");
    $order_by = (in_array($order_by, $valid_order_bys) ? $order_by : "name");

    if (strpos($search, "collectiontitle:") !== false) {
        // This includes a specific title search from the advanced search page.
        $searchtitlelength  = 0;
        $searchtitleval     = "";
        $origsearch         = $search;

        // Force quotes around any collectiontitle: search to support old behaviour
        // i.e. to allow split_keywords() to work
        // collectiontitle:*ser * collection* simpleyear:2022
        //  - will be changed to -
        // "collectiontitle:*ser * collection*" simpleyear:2022
        $searchstart = mb_substr($search, 0, strpos($search, "collectiontitle:"));
        $titlepos = strpos($search, "collectiontitle:") + 16;
        $searchend = mb_substr($search, $titlepos);
        if (strpos($searchend, ":") !== false) {
            // Remove any other parts of the search with xxxxx: prefix that relate to other search aspects
            $searchtitleval = explode(":", $searchend)[0];
            $searchtitleparts = explode(" ", $searchtitleval);
            if (count($searchtitleparts) > 1) {
                // The last string relates to the next searched field name/attribute
                array_pop($searchtitleparts);
            }
            // Build new string for searched value
            $searchtitleval = implode(" ", $searchtitleparts);
            $searchtitlelength = strlen($searchtitleval);
            if (substr($searchtitleval, -1, 1) == ",") {
                $searchtitleval = substr($searchtitleval, 0, -1);
            }
            // Add quotes
            $search = $searchstart . ' "' . "collectiontitle:" . $searchtitleval . '"';
            // Append the other search strings
            $search .= substr($origsearch, $titlepos + $searchtitlelength);
        } else {
            // nothing to remove
            $search = $searchstart . ' "' . "collectiontitle:" . $searchend . '"';
        }
        debug("New search: " . $search);
    }

    $keywords = split_keywords($search, false, false, false, false, true);
    if (strlen($search) == 1 && !is_numeric($search)) {
        # A-Z search
        $sql = "AND c.name LIKE ?";
        $sql_params[] = "s";
        $sql_params[] = $search . "%";
    }
    if (strlen($search) > 1 || is_numeric($search)) {
        $keyrefs = array();
        $keyunions = array();
        $unionselect = "SELECT kunion.collection";
        for ($n = 0; $n < count($keywords); $n++) {
            if (substr($keywords[$n], 0, 1) == "\"" && substr($keywords[$n], -1, 1) == "\"") {
                $keywords[$n] = substr($keywords[$n], 1, -1);
            }

            if (substr($keywords[$n], 0, 16) == "collectiontitle:") {
                $newsearch = explode(":", $keywords[$n])[1];
                $newsearch = strpos($newsearch, '*') === false ? '%' . trim($newsearch) . '%' : str_replace('*', '%', trim($newsearch));
                $sql = "AND c.name LIKE ?";
                $sql_params[] = "s";
                $sql_params[] = $newsearch;
            } elseif (substr($keywords[$n], 0, 16) == "collectionowner:") {
                $keywords[$n] = substr($keywords[$n], 16);
                $keyref = $keywords[$n];
                $sql .= " AND (u.username RLIKE ? OR u.fullname RLIKE ?)";
                $sql_params[] = "s";
                $sql_params[] = $keyref;
                $sql_params[] = "s";
                $sql_params[] = $keyref;
            } elseif (substr($keywords[$n], 0, 19) == "collectionownerref:") {
                $keywords[$n] = substr($keywords[$n], 19);
                $keyref = $keywords[$n];
                $sql .= " AND (c.user=?)";
                $sql_params[] = "i";
                $sql_params[] = $keyref;
            } elseif (substr($keywords[$n], 0, 10) == "basicyear:" || substr($keywords[$n], 0, 11) == "basicmonth:") {
                $dateparts = explode(":", $keywords[$n]);
                $yearpart = $dateparts[0] == "basicyear" ? $dateparts[1] :  "____";
                $monthpart = $dateparts[0] == "basicmonth" ?  $dateparts[1] : "__";
                $sql .= " AND c.created LIKE ?";
                $sql_params[] = "s";
                $sql_params[] = $yearpart . "-" . $monthpart . "%";
            } else {
                if (substr($keywords[$n], 0, 19) == "collectionkeywords:") {
                    $keywords[$n] = substr($keywords[$n], 19);
                }
                # Support field specific matching - discard the field identifier as not appropriate for collection searches.
                if (strpos($keywords[$n], ":") !== false) {
                    $keywords[$n] = substr($keywords[$n], strpos($keywords[$n], ":") + 1);
                }
                $keyref = resolve_keyword($keywords[$n], false);
                if ($keyref !== false) {
                    $keyrefs[] = $keyref;
                }
            }
        }

        if ($sql == "" && count($keyrefs) == 0) {
            // Not a recognised collection search syntax and no matching keywords
            return [];
        }

        for ($n = 0; $n < count($keyrefs); $n++) {
            $select_extra .= ", k.key" . $n;
            $unionselect .= ", BIT_OR(key" . $n . "_found) AS key" . $n;
            $unionsql = "SELECT collection ";
            for ($l = 0; $l < count($keyrefs); $l++) {
                $unionsql .= $l == $n ? ",TRUE" : ",FALSE";
                $unionsql .= " AS key" . $l . "_found";
            }
            $unionsql .= " FROM collection_keyword WHERE keyword=" . $keyrefs[$n];
            $keyunions[] = $unionsql;
            $sql .= " AND key" .  $n;
        }
        if (count($keyunions) > 0) {
            $keysql .= " LEFT OUTER JOIN (" . $unionselect . " FROM (" . implode(" UNION ", $keyunions) . ") kunion GROUP BY collection) AS k ON c.ref = k.collection";
        }
    }

    # Restrict to parent, child and sibling groups?
    if ($public_collections_confine_group && !$override_group_restrict) {
        $groups = public_collections_confined_groups();

        $sql .= " AND u.usergroup IN (" . ps_param_insert(count($groups)) . ")";
        $sql_params = array_merge($sql_params, ps_param_fill($groups, "i"));
    }

    // Add extra elements to the SELECT statement if needed
    if ($include_resources) {
        $select_extra .= ", COUNT(DISTINCT cr.resource) AS count";
    }

    // Filter by type (public/featured collections)
    $public_type_filter_sql = "c.`type` = ?";
    $public_type_filter_sql_params = ["i",COLLECTION_TYPE_PUBLIC];


    if ($exclude_themes) {
        $featured_type_filter_sql = "";
        $featured_type_filter_sql_params = [];
    } else {
        $featured_type_filter_sql = "(c.`type` = ?)";
        $featured_type_filter_sql_params = ["i",COLLECTION_TYPE_FEATURED];
        $fcf_sql = featured_collections_permissions_filter_sql("AND", "c.ref");
        if (is_array($fcf_sql)) {
            // Update with the extra condition
            $featured_type_filter_sql = "(c.`type` = ? " . $fcf_sql[0] . ")";
            $featured_type_filter_sql_params = array_merge(["i",COLLECTION_TYPE_FEATURED], $fcf_sql[1]);
        }
        if ($exclude_public) {
            $public_type_filter_sql = "";
            $public_type_filter_sql_params = [];
        }
    }

    if ($public_type_filter_sql != "" && $featured_type_filter_sql != "") {
        $type_filter_sql = "(" . $public_type_filter_sql . " OR " . $featured_type_filter_sql . ")";
        $type_filter_sql_params = array_merge($public_type_filter_sql_params, $featured_type_filter_sql_params);
    } else {
        $type_filter_sql = $public_type_filter_sql . $featured_type_filter_sql;
        $type_filter_sql_params = array_merge($public_type_filter_sql_params, $featured_type_filter_sql_params);
    }

    $where_clause_osql = 'col.`type` = ' . COLLECTION_TYPE_PUBLIC;
    if ($featured_type_filter_sql !== '') {
        $where_clause_osql .= ' OR (col.`type` = ' . COLLECTION_TYPE_FEATURED . ' AND col.is_featured_collection_category = false)';
    }

    $main_sql = sprintf(
        "SELECT *
           FROM (
                         SELECT DISTINCT c.*,
                                u.username,
                                u.fullname,
                                IF(c.`type` = %s AND COUNT(DISTINCT cc.ref)>0, true, false) AS is_featured_collection_category
                                %s
                           FROM collection AS c
                LEFT OUTER JOIN collection AS cc ON c.ref = cc.parent
                LEFT OUTER JOIN collection_resource AS cr ON c.ref = cr.collection
                LEFT OUTER JOIN user AS u ON c.user = u.ref
                          %s # keysql
                          WHERE %s # type_filter_sql
                            %s
                       GROUP BY c.ref
                       ORDER BY %s
           ) AS col
          WHERE %s",
        COLLECTION_TYPE_FEATURED,
        $select_extra,
        $keysql,
        $type_filter_sql,
        $sql, # extra filters
        "{$order_by} {$sort}",
        $where_clause_osql
    );

    return ps_query($main_sql, array_merge($type_filter_sql_params, $sql_params), '', $fetchrows);
}

/**
 * Search within available collections
 *
 * @param  string $search
 * @param  string $restypes
 * @param  integer $archive
 * @param  string $order_by
 * @param  string $sort
 * @param  integer $fetchrows
 * @return array
 */
function do_collections_search($search, $restypes, $archive = 0, $order_by = '', $sort = "DESC", $fetchrows = -1)
{
    global $search_includes_themes, $default_collection_sort;
    if ($order_by == '') {
        $order_by = $default_collection_sort;
    }
    $result = array();

    # Recognise a quoted search, which is a search for an exact string
    if (substr($search, 0, 1) == "\"" && substr($search, -1, 1) == "\"") {
        $search = substr($search, 1, -1);
    }

    $search_includes_themes_now = $search_includes_themes;
    if ($restypes != "") {
        $restypes_x = explode(",", $restypes);
        $search_includes_themes_now = in_array("FeaturedCollections", $restypes_x);
    }

    if ($search_includes_themes_now) {
        # Same search as when searching within public collections.
        $result = search_public_collections($search, "name", "ASC", !$search_includes_themes_now, false, true, false, $fetchrows);
    }
    return $result;
}

/**
 * Add a collection to a user's 'My Collections'
 *
 * @param  integer  $user         ID of user
 * @param  integer  $collection   ID of collection
 *
 * @return boolean
 */
function add_collection($user, $collection)
{
    // Don't add if we are anonymous - we can only have one collection
    global $anonymous_login,$username,$anonymous_user_session_collection;
    if (isset($anonymous_login) && ($username == $anonymous_login) && $anonymous_user_session_collection) {
        return false;
    }

    remove_collection($user, $collection);
    ps_query("insert into user_collection(user,collection) values (?,?)", array("i",$user,"i",$collection));
    clear_query_cache('col_total_ref_count_w_perm');
    clear_query_cache('collection_access' . $user);
    collection_log($collection, LOG_CODE_COLLECTION_SHARED_COLLECTION, 0, ps_value("select username as value from user where ref = ?", array("i",$user), ""));

    return true;
}

/**
 * Remove someone else's collection from a user's My Collections
 *
 * @param  integer $user
 * @param  integer $collection
 */
function remove_collection($user, $collection)
{
    ps_query("delete from user_collection where user=? and collection=?", array("i",$user,"i",$collection));
    clear_query_cache('col_total_ref_count_w_perm');
    clear_query_cache('collection_access' . $user);
    collection_log($collection, LOG_CODE_COLLECTION_STOPPED_SHARING_COLLECTION, 0, ps_value("select username as value from user where ref = ?", array("i",$user), ""));
}

/**
 * Update the keywords index for this collection
 *
 * @param  integer $ref
 * @param  string $index_string
 * @return integer  How many keywords were indexed?
 */
function index_collection($ref, $index_string = '')
{
    # Remove existing indexed keywords
    ps_query("delete from collection_keyword where collection=?", array("i",$ref)); # Remove existing keywords
    # Define an indexable string from the name, themes and keywords.

    global $index_collection_titles;

    if ($index_collection_titles) {
            $indexfields = 'c.ref,c.name,c.keywords,c.description';
    } else {
        $indexfields = 'c.ref,c.keywords';
    }
    global $index_collection_creator;
    if ($index_collection_creator) {
            $indexfields .= ',u.fullname';
    }


    // if an index string wasn't supplied, generate one
    if (!strlen($index_string) > 0) {
        $indexarray = ps_query("select $indexfields from collection c left join user u on u.ref=c.user where c.ref = ?", array("i",$ref));
        for ($i = 0; $i < count($indexarray); $i++) {
            $index_string = "," . implode(',', $indexarray[$i]);
        }
    }

    $keywords = split_keywords($index_string, true);
    for ($n = 0; $n < count($keywords); $n++) {
        if (trim($keywords[$n]) == "") {
            continue;
        }
        $keyref = resolve_keyword($keywords[$n], true);
        ps_query("insert into collection_keyword values (?,?)", array("i",$ref,"i",$keyref));
    }
    // return the number of keywords indexed
    return $n;
}

/**
 * Check a collection's effective publication changes after applying the editor and API options.
 *
 * @param array $collection Existing collection.
 * @param array $changes Proposed database changes.
 * @return bool Whether the caller may make these changes.
 */
function collection_publication_allowed(array $collection, array $changes): bool
{
    global $enable_public_collections, $enable_themes;

    $old_type = (int) $collection['type'];
    $type = (int) ($changes['type'] ?? $old_type);
    $parent = (int) (array_key_exists('parent', $changes) ? $changes['parent'] : $collection['parent']);
    $moving = $parent !== (int) $collection['parent'];
    if ($old_type === COLLECTION_TYPE_FEATURED && !featured_collection_check_access_control((int) $collection['ref'])) {
        return false;
    }
    if ($type === $old_type && !$moving) {
        return true;
    }
    if (
        !in_array($old_type, [COLLECTION_TYPE_STANDARD, COLLECTION_TYPE_PUBLIC, COLLECTION_TYPE_FEATURED], true)
        || ($type !== COLLECTION_TYPE_STANDARD && $collection['cant_delete'])
        || ($type === COLLECTION_TYPE_PUBLIC && !$enable_public_collections && !checkperm('h'))
        || ($type !== COLLECTION_TYPE_FEATURED && $parent !== 0)
    ) {
        return false;
    }
    if ($type !== COLLECTION_TYPE_FEATURED && $old_type !== COLLECTION_TYPE_FEATURED) {
        return true;
    }
    if (!checkperm('h') || !$enable_themes) {
        return false;
    }
    if ($type !== COLLECTION_TYPE_FEATURED) {
        return !is_featured_collection_category_by_children($collection['ref']);
    }
    if ($parent === 0) {
        return true;
    }
    $branch = get_featured_collection_category_branch_by_leaf($parent, []);
    return $branch !== []
        && is_featured_collection_category(end($branch))
        && !in_array($collection['ref'], array_column($branch, 'ref'))
        && featured_collection_check_access_control($parent);
}

/**
 * Process the save action when saving a collection
 *
 * @param  integer $ref
 * @param  array $coldata
 *
 * @return false|void
 */
function save_collection($ref, $coldata = array())
{
    if (!is_numeric($ref) || !collection_writeable($ref)) {
        return false;
    }

    if (count($coldata) == 0) {
        // Old way
        $coldata["name"]                = getval("name", "");
        $coldata["allow_changes"]       = getval("allow_changes", "") != "" ? 1 : 0;
        $coldata["public"]              = getval('public', 0, true);
        $coldata["keywords"]            = getval("keywords", "");
        $coldata["result_limit"]        = getval("result_limit", 0, true);
        $coldata["relateall"]           = getval("relateall", "") != "";
        $coldata["removeall"]           = getval("removeall", "") != "";
        $coldata["users"]               = getval("users", "");

        if (checkperm("h")) {
            $coldata["home_page_publish"]   = (getval("home_page_publish", "") != "") ? "1" : "0";
            $coldata["home_page_text"]      = getval("home_page_text", "");
            $home_page_image = getval("home_page_image", 0, true);
            if ($home_page_image > 0) {
                $coldata["home_page_image"] = $home_page_image;
            }
        }
    }

    if (!$GLOBALS['propose_changes'] || $GLOBALS['propose_changes_always_allow']) {
        unset($coldata['propose_changes']);
    }
    $oldcoldata = get_collection($ref);
    if (
        !$oldcoldata
        || (isset($coldata['home_page_image']) && (
            !checkperm('h')
            || !is_positive_or_zero_int_loose($coldata['home_page_image'])
            || ($coldata['home_page_image'] > 0 && (
                !get_collection_resources($ref, [$coldata['home_page_image']], true)
                || get_resource_access($coldata['home_page_image']) >= RESOURCE_ACCESS_CONFIDENTIAL
            ))
        ))
        || (array_key_exists('public', $coldata) && !in_array($coldata['public'], [0, 1, '0', '1', true, false], true))
        || (isset($coldata['parent']) && !is_positive_or_zero_int_loose($coldata['parent']))
    ) {
        return false;
    }
    if (array_key_exists('type', $coldata)) {
        $editable_types = [COLLECTION_TYPE_STANDARD, COLLECTION_TYPE_PUBLIC, COLLECTION_TYPE_FEATURED];
        if (!is_int_loose($coldata['type']) || !in_array((int) $coldata['type'], $editable_types, true)) {
            return false;
        }
        $coldata['type'] = (int) $coldata['type'];
    }
    if (isset($coldata['name'])) {
        $coldata["name"] = collection_name_valid($coldata["name"], $oldcoldata['cant_delete']);
    }

    $sqlset = array();
    if (
        (isset($coldata['tile_double']) || isset($coldata['tile_text_only']))
        && !can_configure_featured_collection_tile($oldcoldata)
    ) {
        unset($coldata['tile_double'], $coldata['tile_text_only']);
    }

    foreach ($coldata as $colopt => $colset) {
        // skip data that is not a collection property (e.g result_limit) otherwise the $sqlset will have an
        // incorrect SQL query for the update statement.
        if (in_array($colopt, ['result_limit', 'relateall', 'removeall', 'users'])) {
            continue;
        }

        // Set type to public unless explicitly passed
        if ($colopt === 'public' && $colset == 1 && !$oldcoldata['public'] && !isset($coldata['type'])) {
            $sqlset["type"] = COLLECTION_TYPE_PUBLIC;
        }

        // "featured_collections_changes" is determined by collection_edit.php page
        // This is meant to override the type if collection has a parent. The order of $coldata elements matters!
        if ($colopt == "featured_collections_changes" && !empty($colset)) {
            $sqlset["type"] = COLLECTION_TYPE_FEATURED;
            $sqlset["parent"] = null;

            if (isset($colset["update_parent"])) {
                $force_featured_collection_type = isset($colset["force_featured_collection_type"]);

                // A FC root category is created directly from the collections_featured.php page so not having a parent, means it's just public
                if ($colset["update_parent"] == 0 && !$force_featured_collection_type) {
                    $sqlset["type"] = COLLECTION_TYPE_PUBLIC;
                } else {
                    $sqlset["parent"] = (int) $colset["update_parent"];
                }
            }

            if (isset($colset["thumbnail_selection_method"])) {
                $sqlset["thumbnail_selection_method"] = $colset["thumbnail_selection_method"];
            }

            if (isset($colset["thumbnail_selection_method"]) || isset($colset["name"])) {
                // Prevent the parent from being changed if user only modified the thumbnail_selection_method or name
                $sqlset["parent"] = (!isset($colset["update_parent"]) ? $oldcoldata["parent"] : $sqlset["parent"]);
            }

            // Prevent unnecessary changes
            foreach (array("type", "parent", "thumbnail_selection_method") as $puc_to_prop) {
                if (isset($sqlset[$puc_to_prop]) && $oldcoldata[$puc_to_prop] == $sqlset[$puc_to_prop]) {
                    unset($sqlset[$puc_to_prop]);
                }
            }

            continue;
        }
        if (!isset($oldcoldata[$colopt]) || $colset != $oldcoldata[$colopt]) {
            $sqlset[$colopt] = $colset;
        }
    }

    // If collection is set as private by caller code, disable incompatible properties used for COLLECTION_TYPE_FEATURED (set by the user or exsting)
    if (isset($sqlset["public"]) && $sqlset["public"] == 0) {
        $sqlset["type"] = COLLECTION_TYPE_STANDARD;
        $sqlset["parent"] = null;
        $sqlset["thumbnail_selection_method"] = null;
        $sqlset["bg_img_resource_ref"] = null;
    }

    if (!collection_publication_allowed($oldcoldata, $sqlset)) {
        return false;
    }

    /*
    Order by is applicable only to featured collections.
    Determine if we have to reset and, if required, re-order featured collections at the tree level

    ----------------------------------------------------------------------------------------------------------------
                                                    |     Old       |        Set        |
                                                    |---------------|-------------------|
    Use cases                                       | Type | Parent | Type    | Parent  | Reset order_by? | Re-order?
    ------------------------------------------------|------|--------|-----------------------------------------------
    Move FC to private                              | 3    | null   | 0       | null    | yes             | no
    Move FC to public                               | 3    | any    | 4       | null    | yes             | no
    Move FC to new parent                           | 3    | null   | not set | X       | yes             | yes
    Save FC but don’t change type or parent         | 3    | null   | not set | null    | no              | no
    Save a child FC but don’t change type or parent | 3    | X      | not set | not set | no              | no
    Move public to private                          | 4    | null   | 0       | null    | no              | no
    Move public to FC (root)                        | 4    | null   | 3       | not set | yes             | yes
    Move public to FC (others)                      | 4    | null   | 3       | X       | yes             | yes
    Save public but don’t change type or parent     | 4    | null   | 4       | not set | no              | no
    Create FC at root                               | 0    | null   | 3       | not set | yes             | yes
    Create FC at other level                        | 0    | null   | 3       | X       | yes             | yes
    ----------------------------------------------------------------------------------------------------------------
    */
    // Saving a featured collection without changing its type or parent
    $rob_cond_fc_no_change = (
        isset($oldcoldata['type']) && $oldcoldata['type'] === COLLECTION_TYPE_FEATURED
        && !isset($sqlset['type'])
        && (!isset($sqlset['parent']) || is_null($sqlset['parent']))
    );
    // Saving a public collection without changing it into a featured collection
    $rob_cond_public_col_no_change = (
        isset($oldcoldata['type'], $sqlset['type'])
        && $oldcoldata['type'] === COLLECTION_TYPE_PUBLIC
        && $sqlset["type"] !== COLLECTION_TYPE_FEATURED
    );
    if (!($rob_cond_fc_no_change || $rob_cond_public_col_no_change)) {
        $sqlset['order_by'] = 0;

        if (
            // Type changed to featured collection
            (isset($sqlset['type']) && $sqlset['type'] === COLLECTION_TYPE_FEATURED)

            // Featured collection moved in the tree (ie parent changed)
            || ($oldcoldata['type'] === COLLECTION_TYPE_FEATURED && !isset($sqlset['type']) && isset($sqlset['parent']))
        ) {
            $reorder_fcs = true;
        }
    }


    // Update collection record
    if (count($sqlset) > 0) {
        $sqlupdate = "";
        $clear_fc_query_cache = $oldcoldata['type'] === COLLECTION_TYPE_FEATURED
            && array_intersect(['name', 'order_by', 'savedsearch'], array_keys($sqlset)) !== [];
        $collection_columns = [
            'name',
            'user',
            'created',
            'public',
            'allow_changes',
            'cant_delete',
            'keywords',
            'savedsearch',
            'home_page_publish',
            'home_page_text',
            'home_page_image',
            'session_id',
            'description',
            'type',
            'parent',
            'thumbnail_selection_method',
            'bg_img_resource_ref',
            'tile_double',
            'tile_text_only',
            'propose_changes',
            'order_by',
        ];
        $params = [];
        foreach ($sqlset as $colopt => $colset) {
            // Only valid collection columns should be processed
            if (!in_array($colopt, $collection_columns)) {
                continue;
            }

            if ($sqlupdate != "") {
                $sqlupdate .= ", ";
            }

            if (
                in_array($colopt, [
                    'type', 'parent', 'thumbnail_selection_method', 'bg_img_resource_ref',
                    'tile_double', 'tile_text_only',
                ], true)
            ) {
                $clear_fc_query_cache = true;
            }

            if (in_array($colopt, array("parent", "thumbnail_selection_method", "bg_img_resource_ref"))) {
                $sqlupdate .= $colopt . " = ";
                if ($colset == 0) {
                    $sqlupdate .= 'NULL';
                } else {
                    $sqlupdate .= '?';
                    $params = array_merge($params, ['i', $colset]);
                }

                continue;
            }

            if ($colopt == 'allow_changes') {
                $colset = (int) $colset;
            }

            $sqlupdate .= $colopt . " = ? ";
            $params = array_merge($params, ['s', $colset]);
        }
        if ($sqlupdate !== '') {
            $sql = "UPDATE collection SET {$sqlupdate} WHERE ref = ?";
            ps_query($sql, array_merge($params, ['i', $ref]));

            if ($clear_fc_query_cache) {
                clear_featured_collection_cache();
            }

            // Log the changes
            foreach ($sqlset as $colopt => $colset) {
                switch ($colopt) {
                    case "public":
                        collection_log($ref, LOG_CODE_COLLECTION_ACCESS_CHANGED, 0, $colset ? 'public' : 'private');
                    break;
                    case "allow_changes":
                        collection_log($ref, LOG_CODE_UNSPECIFIED, 0, $colset ? 'true' : 'false');
                    break;
                    default:
                        collection_log($ref, LOG_CODE_EDITED, 0, $colopt  . " = " . $colset);
                    break;
                }
            }
        }
    }


    index_collection($ref);

    # If 'users' is specified (i.e. access is private) then rebuild users list
    if (isset($coldata["users"])) {
        $old_attached_users = ps_array("SELECT user value FROM user_collection WHERE collection=?", array("i",$ref));

        $new_attached_users = array();
        $removed_users = array();

        $collection_owner_ref = ps_value(
            "SELECT u.ref value FROM collection c LEFT JOIN user u ON c.user=u.ref WHERE c.ref=?",
            array("i",$ref),
            ""
        );
        global $userref;
        $collection_owner = get_user(($collection_owner_ref == '' ? $userref : $collection_owner_ref));

        if ($collection_owner_ref != "") {
            $old_attached_users[] = $collection_owner["ref"]; # Collection Owner is implied as attached already
        }

        ps_query("delete from user_collection where collection=?", array("i",$ref));

        $old_attached_groups = ps_array("SELECT usergroup value FROM usergroup_collection WHERE collection=?", array("i",$ref));
        ps_query("delete from usergroup_collection where collection=?", array("i",$ref));

        # Build a new list and insert
        $users = resolve_userlist_groups($coldata["users"]);
        $ulist = array_unique(trim_array(explode(",", $users)));
        $urefs = ps_array("select ref value from user where username in (" . ps_param_insert(count($ulist)) . ")", ps_param_fill($ulist, "s"));
        if (count($urefs) > 0) {
            $params = [];
            foreach ($urefs as $uref) {
                $params[] = $ref;
                $params[] = $uref;
            }
            ps_query("insert into user_collection(collection,user) values " . trim(str_repeat('(?, ?),', count($urefs)), ','), ps_param_fill($params, 'i'));
            $new_attached_users = array_diff($urefs, $old_attached_users);
            $removed_users = array_diff($old_attached_users, $urefs, $collection_owner_ref != "" ? array($collection_owner["ref"]) : array());
        }

        # log this only if a user is being added
        if ($coldata["users"] != "") {
            collection_log($ref, LOG_CODE_COLLECTION_SHARED_COLLECTION, 0, join(", ", $ulist));
        }

        # log the removal of users / smart groups
        $was_shared_with = array();
        if (count($old_attached_users) > 0) {
            $was_shared_with = ps_array("select username value from user where ref in (" . ps_param_insert(count($old_attached_users)) . ")", ps_param_fill($old_attached_users, "i"));
        }
        if (count($old_attached_groups) > 0) {
            foreach ($old_attached_groups as $old_group) {
                $was_shared_with[] = "Group (Smart): " . ps_value("SELECT name value FROM usergroup WHERE ref = ?", array("i", $old_group), "");
            }
        }
        if (count($urefs) == 0 && count($was_shared_with) > 0) {
            collection_log($ref, LOG_CODE_COLLECTION_STOPPED_SHARING_COLLECTION, 0, join(", ", $was_shared_with));
        }

        $groups = resolve_userlist_groups_smart($users);
        $groupnames = '';
        if ($groups != '') {
            $groups = explode(",", $groups);
            if (count($groups) > 0) {
                foreach ($groups as $group) {
                    ps_query("insert into usergroup_collection(collection,usergroup) values (?,?)", array("i",$ref,"i",$group));
                    // get the group name
                    if ($groupnames != '') {
                        $groupnames .= ", ";
                    }
                    $groupnames .= ps_value("select name value from usergroup where ref=?", array("i",$group), "");
                }

                $new_attached_groups = array_diff($groups, $old_attached_groups);
                if (!empty($new_attached_groups)) {
                    foreach ($new_attached_groups as $newg) {
                        $group_users = ps_array("SELECT ref value FROM user WHERE usergroup=?", array("i",$newg));
                        $new_attached_users = array_merge($new_attached_users, $group_users);
                    }
                }
            }
            #log this
            collection_log($ref, LOG_CODE_COLLECTION_SHARED_COLLECTION, 0, $groupnames);
        }

        # Clear user specific collection cache if user was added or removed.
        if (count($new_attached_users) >  0 || count($removed_users) > 0) {
            $user_caches = array_unique(array_merge($new_attached_users, $removed_users));
            foreach ($user_caches as $user_cache) {
                clear_query_cache('collection_access' . $user_cache);
            }
        }
    }

    # Send a message to any new attached user
    if (!empty($new_attached_users)) {
        global $baseurl, $lang;

        $new_attached_users = array_unique($new_attached_users);
        $message_text = str_replace(
            array('%user%', '%colname%'),
            array($collection_owner["fullname"] ?? $collection_owner["username"],getval("name", "")),
            $lang['collectionprivate_attachedusermessage']
        );
        $message_url = $baseurl . "/?c=" . $ref;
        message_add($new_attached_users, $message_text, $message_url);
    }

    # Relate all resources?
    if (
        isset($coldata["relateall"]) && $coldata["relateall"] != ""
        && allow_multi_edit($ref)
    ) {
            relate_all_collection($ref);
    }

    # Remove all resources?
    if (isset($coldata["removeall"]) && $coldata["removeall"] != "") {
        remove_all_resources_from_collection($ref);
    }

    # Update limit count for saved search
    if (isset($coldata["result_limit"]) && (int)$coldata["result_limit"] > 0) {
        ps_query("update collection_savedsearch set result_limit=? where collection=?", array("i",$coldata["result_limit"],"i",$ref));
    }

    // Re-order featured collections tree at the level of this collection (if applicable - only for featured collections)
    if (isset($reorder_fcs)) {
        $new_fcs_order = reorder_all_featured_collections_with_parent($sqlset['parent'] ?? null);
        log_activity("via save_collection({$ref})", LOG_CODE_REORDERED, implode(', ', $new_fcs_order), 'collection');
    }

    // When a collection is now saved as a Featured Collection (must have resources) under an existing branch, apply all
    // the external access keys from the categories which make up that path to prevent breaking existing shares.
    if (
        isset($sqlset['parent']) && $sqlset['parent'] > 0
        && !empty($fc_resources = array_filter((array) get_collection_resources($ref)))
    ) {
        // Delete old branch path external share associations as they are no longer relevant
        $old_branch_category_ids = array_column(get_featured_collection_category_branch_by_leaf((int) $oldcoldata['parent'], []), 'ref');
        foreach ($old_branch_category_ids as $fc_category_id) {
            $old_keys = get_external_shares([
                    'share_collection' => $fc_category_id,
                    'share_type' => 0,
                    'ignore_permissions' => true
                ]);
            foreach ($old_keys as $old_key_data) {
                // IMPORTANT: we delete the keys associated with the collection we've just saved. The key may still be valid for the rest of the branch categories.
                delete_collection_access_key($ref, $old_key_data['access_key']);
            }
        }


        // Copy associations of all branch parents and apply to this collection and its resources
        $all_branch_path_keys = [];
        $branch_category_ids = array_column(get_featured_collection_category_branch_by_leaf($sqlset['parent'], []), 'ref');
        foreach ($branch_category_ids as $fc_category_id) {
            $all_branch_path_keys = array_merge(
                $all_branch_path_keys,
                get_external_shares([
                    'share_collection' => $fc_category_id,
                    'share_type' => 0,
                    'ignore_permissions' => true
                ])
            );
        }

        foreach ($all_branch_path_keys as $external_key_data) {
            foreach ($fc_resources as $fc_resource_id) {
                if (!can_share_resource($fc_resource_id)) {
                    continue;
                }

                ps_query(
                    'INSERT INTO external_access_keys(resource, access_key, collection, `user`, usergroup, email, `date`, access, expires, password_hash) VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)',
                    [
                        'i', $fc_resource_id,
                        's', $external_key_data['access_key'],
                        'i', $ref,
                        'i', $GLOBALS['userref'],
                        'i', $external_key_data['usergroup'],
                        's', $external_key_data['email'],
                        'i', $external_key_data['access'],
                        's', $external_key_data['expires'] ?: null,
                        's', $external_key_data['password_hash'] ?: null
                    ]
                );
                collection_log($ref, LOG_CODE_COLLECTION_SHARED_RESOURCE_WITH, $fc_resource_id, $external_key_data['access_key']);
            }
        }
    }
    global $userref;
    clear_query_cache('collection_access' . $userref);
    refresh_collection_frame();
}

/**
* Case insensitive string comparisons using a "natural order" algorithm for collection names
*
* @param string $a
* @param string $b
*
* @return integer < 0 if $a is less than $b > 0 if $a is greater than $b, and 0 if they are equal.
*/
function collections_comparator($a, $b)
{
    return strnatcasecmp(i18n_get_collection_name($a), i18n_get_collection_name($b));
}

/**
* Case insensitive string comparisons using a "natural order" algorithm for collection names
*
* @param string $b
* @param string $a
*
* @return integer < 0 if $a is less than $b > 0 if $a is greater than $b, and 0 if they are equal.
*/
function collections_comparator_desc($a, $b)
{
    return strnatcasecmp(i18n_get_collection_name($b), i18n_get_collection_name($a));
}

/**
 * Returns a list of smart theme headers, which are basically fields with a 'smart theme name' set.
 *
 * @return array
 */
function get_smart_theme_headers()
{
    return ps_query("SELECT ref, name, smart_theme_name, type FROM resource_type_field WHERE length(smart_theme_name) > 0 ORDER BY smart_theme_name", array(), "featured_collections");
}

/**
 * get_smart_themes_nodes
 *
 * @param  integer $field
 * @param  boolean $is_category_tree
 * @param  integer $parent
 * @param  array   $field_meta - resource type field metadata
 * @return array
 */
function get_smart_themes_nodes($field, $is_category_tree, $parent = null, array $field_meta = array())
{
    $return = array();

    // Determine if this should cascade onto children for category tree type
    $recursive = false;
    if ($is_category_tree) {
        $recursive = true;
    }

    $nodes = get_nodes($field, ((0 == $parent) ? null : $parent), $recursive);

    if (isset($field_meta['automatic_nodes_ordering']) && (bool) $field_meta['automatic_nodes_ordering']) {
                $nodes = reorder_nodes($nodes);
                $nodes = array_values($nodes); // reindex nodes array
    }

    if (0 === count($nodes)) {
        return $return;
    }

    $parent_nodes = ps_array('SELECT DISTINCT parent `value` from node', [], 'schema');
    $parent_is_parent = !is_null($parent) && in_array($parent, $parent_nodes);

    // For each option, if it is in use, add it to the return list
    for ($n = 0; $n < count($nodes); $n++) {
        $tree_node_depth    = 0;
        $parent_node_to_use = 0;
        $is_parent          = false;
        if (in_array($nodes[$n]['ref'], $parent_nodes)) {
            $parent_node_to_use = $nodes[$n]['ref'];
            $is_parent          = true;
            $tree_node_depth = get_tree_node_level($nodes[$n]['ref']);
            if ($parent_is_parent) {
                $tree_node_depth--;
            }
        }

        $c                       = count($return);
        $return[$c]['name']      = trim(i18n_get_translated($nodes[$n]['name']));
        $return[$c]['indent']    = $tree_node_depth;
        $return[$c]['node']      = $parent_node_to_use;
        $return[$c]['is_parent'] = $is_parent;
        $return[$c]['ref'] = $nodes[$n]['ref'];
    }

    return $return;
}

/**
 * E-mail a collection to users
 *
 *  - Attempt to resolve all users in the string $userlist to user references.
 *  - Add $collection to these user's 'My Collections' page
 *  - Send them an e-mail linking to this collection
 *  - Handle multiple collections (comma separated list)
 *
 * @param  mixed $colrefs
 * @param  string $collectionname
 * @param  string $fromusername
 * @param  string $userlist
 * @param  string $message
 * @param  string $feedback
 * @param  integer $access
 * @param  string $expires
 * @param  string $useremail
 * @param  string $from_name
 * @param  string $cc
 * @param  boolean $themeshare
 * @param  string $themename
 * @param  string $themeurlsuffix
 * @param  boolean $list_recipients
 * @param  boolean $add_internal_access
 * @param  string $group
 * @param  string $sharepwd
 */
function email_collection($colrefs, $collectionname, $fromusername, $userlist, $message, $feedback, $access = -1, $expires = "", $useremail = "", $from_name = "", $cc = "", $themeshare = false, $themename = "", $themeurlsuffix = "", $list_recipients = false, $add_internal_access = false, $group = "", $sharepwd = ""): string
{
    global $baseurl,$email_from,$applicationname,$lang,$userref,$usergroup;
    if ($useremail == "") {
        $useremail = $email_from;
    }
    if ($group == "") {
        $group = $usergroup;
    }

    if (trim($userlist) == "") {
        return $lang["mustspecifyoneusername"];
    }
    $userlist = resolve_userlist_groups($userlist);

    if (strpos($userlist, $lang["groupsmart"] . ": ") !== false) {
        $groups_users = resolve_userlist_groups_smart($userlist, true);
        if ($groups_users != '') {
            if ($userlist != "") {
                $userlist = remove_groups_smart_from_userlist($userlist);
                if ($userlist != "") {
                    $userlist .= ",";
                }
            }
            $userlist .= $groups_users;
        }
    }

    $ulist = trim_array(explode(",", $userlist));
    $emails = array();
    $key_required = array();
    if ($feedback) {
        $feedback = 1;
    } else {
        $feedback = 0;
    }

    $reflist = trim_array(explode(",", $colrefs));
    // Take out the FC category from the list as this is more of a dummy record rather than a collection we'll be giving
    // access to users. See generate_collection_access_key() when collection is a featured collection category.
    $fc_category_ref = ($themeshare ? array_shift($reflist) : null);

    $emails_keys = resolve_user_emails($ulist);
    if (0 === count($emails_keys)) {
        return $lang['email_error_user_list_not_valid'];
    }

    # Make an array of all emails, whether internal or external
    $emails = $emails_keys['emails'];
    # Make a corresponding array stating whether keys are necessary for the links
    $key_required = $emails_keys['key_required'];

    $share_collections = $themeshare && $fc_category_ref !== null
        ? array_merge([$fc_category_ref], $reflist)
        : $reflist;
    if (array_filter($key_required) && !can_share_collection_access_level($share_collections, (int) $access)) {
        return $lang['error-permissiondenied'];
    }

    # Make an array of internal userids which are unexpired approved with valid emails
    $internal_user_ids = $emails_keys['refs'] ?? array();

    if (count($internal_user_ids) > 0) {
        # Delete any existing collection entries
        ps_query("DELETE FROM user_collection WHERE collection IN (" . ps_param_insert(count($reflist)) . ") 
                AND user IN (" . ps_param_insert(count($internal_user_ids)) . ")", array_merge(ps_param_fill($reflist, "i"), ps_param_fill($internal_user_ids, "i")));

        # Insert new user_collection row(s)
        #loop through the collections
        for ($nx1 = 0; $nx1 < count($reflist); $nx1++) {
            #loop through the users
            for ($nx2 = 0; $nx2 < count($internal_user_ids); $nx2++) {
                ps_query("INSERT INTO user_collection(collection,user,request_feedback) VALUES (?,?,?)", ["i",$reflist[$nx1],"i",$internal_user_ids[$nx2],"i",$feedback ]);
                if ($add_internal_access) {
                    foreach (get_collection_resources($reflist[$nx1]) as $resource) {
                        if (get_edit_access($resource)) {
                            open_access_to_user($internal_user_ids[$nx2], $resource, $expires);
                        }
                    }
                }

                #log this
                clear_query_cache('collection_access' . $internal_user_ids[$nx2]);
                collection_log($reflist[$nx1], LOG_CODE_COLLECTION_SHARED_COLLECTION, 0, ps_value("select username as value from user where ref = ?", array("i", $internal_user_ids[$nx2]), ""));
            }
        }
    }

    # Send an e-mail to each resolved email address

    # htmlbreak is for composing list
    $htmlbreak = "\r\n";
    global $use_phpmailer;
    if ($use_phpmailer) {
        $htmlbreak = "<br/><br/>";
        $htmlbreaksingle = "<br/>";
    }

    if ($fromusername == "") {
        $fromusername = $applicationname;
    } // fromusername is used for describing the sender's name inside the email
    if ($from_name == "") {
        $from_name = $applicationname;
    } // from_name is for the email headers, and needs to match the email address (app name or user name)

    // Remove links from the sharing message entered by the user to prevent inclusion in the email or system message.
    $message = strip_tags_and_attributes($message);

    $templatevars['message'] = str_replace(array("\\n","\\r","\\"), array("\n","\r",""), $message);
    if (trim($templatevars['message']) == "") {
        $templatevars['message'] = $lang['nomessage'];
        $message = "lang_nomessage";
    }

    $templatevars['fromusername'] = $fromusername;
    $templatevars['from_name'] = $from_name;

    // Create notification message
    $notifymessage     = new ResourceSpaceUserNotification();
    if (count($reflist) > 1) {
        $notifymessage->set_subject($applicationname . ": ");
        $notifymessage->append_subject("lang_mycollections");
    } else {
        $notifymessage->set_subject($applicationname . ": " . $collectionname);
    }

    if ($fromusername == "") {
        $fromusername = $applicationname;
    }

    $externalmessage = str_replace('[applicationname]', $applicationname, $lang["emailcollectionmessageexternal"]);
    $internalmessage = "lang_emailcollectionmessage";

    $viewlinktext = "lang_clicklinkviewcollection";
    if ($themeshare) { // Change the text if sharing a theme category
        $externalmessage    = str_replace('[applicationname]', $applicationname, $lang["emailthemecollectionmessageexternal"]);
        $internalmessage    = "lang_emailthememessage";
        $viewlinktext       = "lang_clicklinkviewcollections";
    }

    ##  loop through recipients
    for ($nx1 = 0; $nx1 < count($emails); $nx1++) {
        ## loop through collections
        debug('email_collection : Processing email for ' . $emails[$nx1]);
        $list = "";
        $list2 = "";
        $origviewlinktext = $viewlinktext; // Save this text as we may change it for internal theme shares for this user
        if ($themeshare && !$key_required[$nx1]) { # don't send a whole list of collections if internal, just send the theme category URL
            debug('email_collection : no key required to view theme internally');
            $notifymessage->set_subject($applicationname . ": " . $themename);
            $url = $baseurl . "/pages/collections_featured.php" . $themeurlsuffix;
            $viewlinktext = "lang_clicklinkviewthemes";
            $notifymessage->url = $url;
            $emailcollectionmessageexternal = false;
            if ($use_phpmailer) {
                $link = '<a href="' . $url . '">' . $themename . '</a>';
                $list .= $htmlbreak . $link;
                // alternate list style
                $list2 .= $htmlbreak . $themename . ' -' . $htmlbreaksingle . $url;
                $templatevars['list2'] = $list2;
            } else {
                $list .= $htmlbreak . $url;
            }
            for ($nx2 = 0; $nx2 < count($reflist); $nx2++) {
                #log this
                collection_log($reflist[$nx2], LOG_CODE_COLLECTION_EMAILED_COLLECTION, 0, $emails[$nx1]);
            }
        } else {
            $fc_key = "";
            // E-mail external share, generate the access key based on the FC category. Each sub-collection will have the same key.
            debug('email_collection : is a key needed for this theme share? $key_required : ' . $key_required[$nx1] ? 'true' : 'false');
            if ($key_required[$nx1] && $themeshare && !is_null($fc_category_ref)) {
                $k = generate_collection_access_key($fc_category_ref, $feedback, $emails[$nx1], $access, $expires, $group, $sharepwd, $reflist);
                if ($k !== false) {
                    $fc_key = "&k={$k}";
                }
            }

            for ($nx2 = 0; $nx2 < count($reflist); $nx2++) {
                debug('email_collection : generating access keys for collection ref : ' . $reflist[$nx2] . ' if needed');
                $key = "";
                $fc_key = "";
                $emailcollectionmessageexternal = false;

                # Do we need to add an external access key for this user (e-mail specified rather than username)?
                if ($key_required[$nx1] && !$themeshare) {
                    debug('email_collection : key required for ' . $emails[$nx1]);
                    $k = generate_collection_access_key($reflist[$nx2], $feedback, $emails[$nx1], $access, $expires, $group, $sharepwd);
                    if ($k !== false) {
                        $key = "&k={$k}";
                    }
                    $emailcollectionmessageexternal = true;
                }
                // If FC category, the key is valid across all sub-featured collections. See generate_collection_access_key()
                elseif ($key_required[$nx1] && $themeshare && !is_null($fc_category_ref)) {
                    $key = $fc_key;
                    $emailcollectionmessageexternal = true;
                }
                $url = $baseurl .   "/?c=" . $reflist[$nx2] . $key;
                $collection = array();
                $collection = ps_query("SELECT name,savedsearch FROM collection WHERE ref = ?", ["i",$reflist[$nx2]]);
                if ($collection[0]["name"] != "") {
                    $collection_name = i18n_get_collection_name($collection[0]);
                } else {
                    $collection_name = $reflist[$nx2];
                }
                if ($use_phpmailer) {
                    $link = '<a href="' . $url . '">' . escape($collection_name) . '</a>';
                    $list .= $htmlbreak . $link;
                    // alternate list style
                    $list2 .= $htmlbreak . $collection_name . ' -' . $htmlbreaksingle . $url;
                    $templatevars['list2'] = $list2;
                } else {
                    $list .= $htmlbreak . $collection_name . $htmlbreak . $url . $htmlbreak;
                }
                #log this
                collection_log($reflist[$nx2], LOG_CODE_COLLECTION_EMAILED_COLLECTION, 0, $emails[$nx1]);
            }
        }
        $templatevars['list'] = $list;
        $templatevars['from_name'] = $from_name;
        if (isset($k)) {
            if ($expires == "") {
                $templatevars['expires_date'] = $lang["email_link_expires_never"];
                $templatevars['expires_days'] = $lang["email_link_expires_never"];
            } else {
                $day_count = round((strtotime($expires) - strtotime('now')) / (60 * 60 * 24));
                $templatevars['expires_date'] = $lang['email_link_expires_date'] . nicedate($expires);
                $templatevars['expires_days'] = $lang['email_link_expires_days'] . $day_count;
                if ($day_count > 1) {
                    $templatevars['expires_days'] .= " " . $lang['expire_days'] . ".";
                } else {
                    $templatevars['expires_days'] .= " " . $lang['expire_day'] . ".";
                }
            }
        } else {
            # Set empty expiration templatevars
            $templatevars['expires_date'] = '';
            $templatevars['expires_days'] = '';
        }
        $body = "";
        if ($emailcollectionmessageexternal) {
            $template = ($themeshare) ? "emailthemeexternal" : "emailcollectionexternal";
            // External - send email
            if (is_array($emails) && (count($emails) > 1) && $list_recipients === true) {
                $body = $lang["list-recipients"] . "\n" . implode("\n", $emails) . "\n\n";
                $templatevars['list-recipients'] = $lang["list-recipients"] . "\n" . implode("\n", $emails) . "\n\n";
            }
            if (substr($viewlinktext, 0, 5) == "lang_") {
                $langkey = substr($viewlinktext, 5);
                if (isset($lang[$langkey])) {
                    $viewlinktext = $lang[$langkey];
                }
            }
            $body .= $templatevars['fromusername'] . " " . $externalmessage . "\n\n" . $templatevars['message'] . "\n\n" . $viewlinktext . "\n\n" . $templatevars['list'];

            $emailsubject = $notifymessage->get_subject();
            $send_result = send_mail($emails[$nx1], $emailsubject, $body, $fromusername, $useremail, $template, $templatevars, $from_name, $cc);
            if ($send_result !== true) {
                return $send_result;
            }
        } else {
            $template = ($themeshare) ? "emailtheme" : "emailcollection";
        }
        $viewlinktext = $origviewlinktext;
    }

    if (count($internal_user_ids) > 0) {
        // Internal share, send notifications
        $notifymessage->append_text($templatevars['fromusername'] . "&nbsp;");
        $notifymessage->append_text($internalmessage);
        $notifymessage->append_text("<br/><br/>" . $templatevars['message'] . "<br/><br/>");
        $notifymessage->append_text($viewlinktext);
        $notifymessage->url = $url;
        send_user_notification($internal_user_ids, $notifymessage);
    }

    if (
        $GLOBALS['propose_changes']
        && !$GLOBALS['propose_changes_always_allow']
        && ($GLOBALS['pagename'] ?? '') === 'collection_email'
        && isset($_POST['allow_proposals'])
    ) {
        $refs = array_filter(explode(',', $colrefs), 'is_int_loose');
        $writable = array_filter($refs, 'collection_writeable');
        if ($writable !== []) {
            ps_query(
                'UPDATE collection SET propose_changes = 1 WHERE ref IN (' . ps_param_insert(count($writable)) . ')',
                ps_param_fill($writable, 'i')
            );
            clear_query_cache('collection');
        }
    }
    hook("additional_email_collection", "", array($colrefs,$collectionname,$fromusername,$userlist,$message,$feedback,$access,$expires,$useremail,$from_name,$cc,$themeshare,$themename,$themeurlsuffix,$template,$templatevars));

    # Identify user accounts which have been skipped
    $candidate_users = ps_query("SELECT ref, username FROM user 
       WHERE username IN ("  . ps_param_insert(count($ulist)) . ")", ps_param_fill($ulist, "s"));
    $skipped_usernames = array();
    if (count($candidate_users) != count($internal_user_ids)) {
        foreach ($candidate_users as $candidate_user) {
            if (!in_array($candidate_user['ref'], $internal_user_ids)) {
                $skipped_usernames[] = $candidate_user['username'];
            }
        }
    }

    # Report skipped accounts
    if (count($skipped_usernames) > 0) {
        return $lang['email_error_user_list_some_skipped'] . ' ' . implode(', ', $skipped_usernames);
    }

    # Return an empty string (all OK).
    return "";
}

/**
 * Check that collection sharing does not exceed the current user's access to its members.
 *
 * @param array $collections Collection references included in the proposed share.
 * @param int $access Requested share access level; -1 creates no usable access.
 * @return bool Whether every shareable member can be shared at the requested level.
 */
function can_share_collection_access_level(array $collections, int $access): bool
{
    if (!in_array($access, [-1, RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true)) {
        return false;
    }

    foreach ($collections as $collection) {
        if (!collection_readable($collection)) {
            return false;
        }
        foreach (get_collection_resources($collection) as $resource) {
            if (can_share_resource($resource) && $access !== -1 && get_resource_access($resource) > $access) {
                return false;
            }
        }
    }

    return true;
}

/**
 * Generate an external access key to allow external people to view the resources in this collection.
 *
 * @param  integer  $collection  Collection ref -or- collection data structure
 * @param  integer  $feedback
 * @param  string   $email
 * @param  integer  $access
 * @param  string   $expires
 * @param  string   $group
 * @param  string   $sharepwd
 * @param  array    $sub_fcs     List of sub-featured collections IDs (collection_email.php page has logic to determine
 *                               this which is carried forward to email_collection())
 *
 * @return string   The generated key used for external sharing
 */
function generate_collection_access_key($collection, $feedback = 0, $email = "", $access = -1, $expires = "", $group = "", $sharepwd = "", array $sub_fcs = array())
{
    global $userref, $usergroup, $scramble_key, $username, $anonymous_login;

    if (is_anonymous_user() || checkperm('noex')) {
        // Block anon users from generating keys as they're unneeded.
        return false;
    }

    // Default to sharing with the permission of the current usergroup if not specified OR no access to alternative group selection.
    if ($group == "" || !checkperm("x")) {
        $group = $usergroup;
    }

    if (!is_array($collection)) {
        $collection = get_collection($collection);
    }

    if (!empty($collection) && $collection["type"] == COLLECTION_TYPE_FEATURED && !isset($collection["has_resources"])) {
        $collection_resources = get_collection_resources($collection["ref"]);
        $collection["has_resources"] = (is_array($collection_resources) && !empty($collection_resources) ? 1 : 0);
    }
    $is_featured_collection_category = is_featured_collection_category($collection);

    // We build a collection list to allow featured collections children that are externally shared as part of a parent,
    // to all be shared with the same parameters (e.g key, access, group). When the collection is not COLLECTION_TYPE_FEATURED
    // this will hold just that collection
    $collections = array($collection["ref"]);
    if ($is_featured_collection_category) {
        $collections = (!empty($sub_fcs) ? $sub_fcs : get_featured_collection_categ_sub_fcs($collection));
    }

    if (!can_share_collection_access_level($collections, (int) $access)) {
        return false;
    }

    // Generate the key based on the original collection. For featured collection category, all sub featured collections
    // will share the same key
    $k = generate_share_key($collection["ref"]);

    if ($expires != '') {
        $expires = date_format(date_create($expires), 'Y-m-d') . ' 23:59:59';
    }

    $main_collection = $collection; // keep record of this info as we need it at the end to record the successful generation of a key for a featured collection category
    $created_sub_fc_access_key = false;
    foreach ($collections as $collection) {
        $r = get_collection_resources($collection);
        $shareable_resources = array_filter($r, function ($resource_ref) {
            return can_share_resource($resource_ref);
        });
        foreach ($shareable_resources as $resource_ref) {
            $sql = '';
            $params = [];
            if ($expires == '') {
                $sql = 'NULL, ';
            } else {
                $sql = '?, ';
                $params[] = 's';
                $params[] = $expires;
            }
            if (!($sharepwd != "" && $sharepwd != "(unchanged)")) {
                $sql .= 'NULL';
            } else {
                $sql .= '?';
                $params[] = 's';
                $params[] = hash("sha256", $k . $sharepwd . $scramble_key);
            }
            ps_query(
                "INSERT INTO external_access_keys(resource, access_key, collection, `user`, usergroup, request_feedback, email, `date`, access, expires, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, {$sql})",
                array_merge(
                    [
                    'i', $resource_ref,
                    's', $k,
                    'i', $collection,
                    'i', $userref,
                    'i', $group,
                    's', $feedback,
                    's', $email,
                    'i', $access
                    ],
                    $params
                )
            );
            $created_sub_fc_access_key = true;
        }
    }

    if ($is_featured_collection_category && $created_sub_fc_access_key) {
        $sql = '';
        $params = [];
        if ($expires == '') {
            $sql = 'NULL, ';
        } else {
            $sql = '?, ';
            $params[] = 's';
            $params[] = $expires;
        }
        if (!($sharepwd != "" && $sharepwd != "(unchanged)")) {
            $sql .= 'NULL';
        } else {
            $sql .= '?';
            $params[] = 's';
            $params[] = hash("sha256", $k . $sharepwd . $scramble_key);
        }
        // add for FC category. No resource. This is a dummy record so we can have a way to edit the external share done
        // at the featured collection category level
        ps_query(
            "INSERT INTO external_access_keys(resource, access_key, collection, `user`, usergroup, request_feedback, email, `date`, access, expires, password_hash) VALUES (NULL, ?, ?, ?, ?, ?, ?, NOW(), ?, {$sql})",
            array_merge(
                [
                's', $k,
                'i', $main_collection["ref"],
                'i', $userref,
                'i', $group,
                's', $feedback,
                's', $email,
                'i', $access
                ],
                $params
            )
        );
    }

    return $k;
}

/**
 * Returns all saved searches in a collection
 *
 * @param  integer $collection
 */
function get_saved_searches($collection): array
{
    return ps_query("select " . columns_in("collection_savedsearch") . " from collection_savedsearch where collection= ? order by created", ['i', $collection]);
}

/**
 * Add a saved search to a collection
 *
 * @param  integer $collection
 * @return void
 */
function add_saved_search($collection)
{
    ps_query("insert into collection_savedsearch(collection,search,restypes,archive) values (?,?,?,?)", array("i",$collection,"s",getval("addsearch", ""),"s",getval("restypes", ""),"s",getval("archive", "")));
}

/**
 * Remove a saved search from a collection
 *
 * @param  integer $collection
 * @param  integer $search
 * @return void
 */
function remove_saved_search($collection, $search)
{
    ps_query("delete from collection_savedsearch where collection=? and ref=?", array("i",$collection,"i",$search));
}

/**
 * Greate a new smart collection using submitted values
 *
 * @return void
 */
function add_smart_collection()
{
    global $userref, $search_all_workflow_states, $lang;

    $search = getval("addsmartcollection", "");
    $restypes = getval("restypes", "");
    if ($restypes == "Global") {
        $restypes = "";
    }
    # archive can be a string of values
    $archive = getval('archive', 0, false);
    if ($search_all_workflow_states && $archive == "") {
        $archive = 'all';
    }

    if ($archive == "") {
        $archive = 0;
    }

    // more compact search strings should work with get_search_title
    $searchstring = array();
    if ($search != "") {
        $searchstring[] = "search=$search";
    }
    if ($restypes != "") {
        $searchstring[] = "restypes=$restypes";
    }
    if ($archive !== 0) {
        if ($archive === 'all') {
            $archive_label = $lang['all_workflow_states'];
        } else {
            $archive_label = $archive;
        }
        $searchstring[] = "archive=$archive_label";
    }
    $searchstring = implode("&", $searchstring);

    $newcollection = create_collection($userref, get_search_title($searchstring), 1);

    ps_query("insert into collection_savedsearch(collection,search,restypes,archive,starsearch) 
        values (?,?,?,?,?)", array("i",$newcollection,"s",$search,"s",$restypes,"s",$archive,"i",DEPRECATED_STARSEARCH));
    $savedsearch = sql_insert_id();
    ps_query("update collection set savedsearch=? where ref=?", array("i",$savedsearch,"i",$newcollection));
    set_user_collection($userref, $newcollection);
    refresh_collection_frame($newcollection);
}

/**
 * Get a display friendly name for the given search string
 * Takes a full searchstring of the form 'search=restypes=archive=' and
 * uses search_title_processing to autocreate a more informative title
 *
 * @param  string $searchstring     Search string
 *
 * @return string Friendly name for search
 */
function get_search_title($searchstring)
{
    $order_by = "";
    $sort = "";
    $offset = "";
    $k = getval("k", "");

    $search_titles = true;
    $search_titles_searchcrumbs = true;
    $use_refine_searchstring = true;

    global $lang,$userref,$baseurl,$collectiondata,$result,$display,$pagename,$collection,$userrequestmode;

    parse_str($searchstring, $searchvars);
    if (isset($searchvars["archive"])) {
        $archive = $searchvars["archive"];
    } else {
        $archive = 0;
    }
    if (isset($searchvars["search"])) {
        $search = $searchvars["search"];
    } else {
        $search = "";
    }
    if (isset($searchvars["restypes"])) {
        $restypes = $searchvars["restypes"];
    } else {
        $restypes = "";
    }

    include __DIR__ . "/search_title_processing.php";

    if ($restypes != "") {
        $resource_types = get_resource_types($restypes, true, false, true);
        foreach ($resource_types as $type) {
            $typenames[] = $type['name'];
        }
        $search_title .= " [" . implode(', ', $typenames) . "]";
    }

    return str_replace(">", "", strip_tags(htmlspecialchars_decode($search_title)));
}

/**
 * Adds all the resources in the provided search to $collection
 *
 * @param  integer $collection
 * @param  string  $search
 * @param  string  $restypes
 * @param  string  $archivesearch
 * @param  string  $order_by
 * @param  string  $sort
 * @param  string  $daylimit
 * @param  int     $res_access          The ID of the resource access level
 * @param  boolean $editable_only       If true then only editable resources will be added
 * @return boolean
 */
function add_saved_search_items(
    $collection,
    $search = "",
    $restypes = "",
    $archivesearch = "",
    $order_by = "relevance",
    $sort = "desc",
    $daylimit = "",
    $res_access = "",
    $editable_only = false
) {
    if ((string)(int)$collection != $collection) {
        // Not an integer
        return false;
    }

    if ($sub_fcs = get_featured_collections($collection, [])) {
        $titles['category'] = array_column($sub_fcs, 'ref');
        return $titles;
    }

    global $collection_share_warning, $collection_allow_not_approved_share, $userref, $collection_block_restypes, $search_all_workflow_states;

    # Adds resources from a search to the collection.
    if ($search_all_workflow_states && trim($archivesearch) !== "" && $archivesearch != 0) {
        $search_all_workflow_states = false;
    }

    $results = do_search($search, $restypes, $order_by, $archivesearch, [0,-1], $sort, false, DEPRECATED_STARSEARCH, false, false, $daylimit, false, true, false, $editable_only, false, $res_access);

    if (!is_array($results) || (isset($results["total"]) && $results["total"] == 0)) {
        return false;
    }

    // To maintain current collection order but add the search items in the correct order we must first move the existing collection resources out the way
    $searchcount = $results["total"];
    if ($searchcount > 0) {
        ps_query(
            "UPDATE collection_resource SET sortorder = if(isnull(sortorder), ?,sortorder + ?) WHERE collection= ?",
            [
            'i', $searchcount,
            'i', $searchcount,
            'i', $collection
            ]
        );
    }

    // If this is a featured collection apply all the external access keys from the categories which make up its
    // branch path to prevent breaking existing shares for any of those featured collection categories.
    $fc_branch_path_keys = [];
    $collection_data = get_collection($collection, true);
    if ($collection_data !== false && $collection_data['type'] === COLLECTION_TYPE_FEATURED) {
        $branch_category_ids = array_column(
            // determine the branch from the parent because the keys for the collection in question will be done below
            get_featured_collection_category_branch_by_leaf((int)$collection_data['parent'], []),
            'ref'
        );
        foreach ($branch_category_ids as $fc_category_id) {
            $fc_branch_path_keys = array_merge(
                $fc_branch_path_keys,
                get_external_shares([
                    'share_collection' => $fc_category_id,
                    'share_type' => 0,
                    'ignore_permissions' => true,
                ])
            );
        }
    }

    # Check if this collection has already been shared externally. If it has, we must add a further entry
    # for this specific resource, and warn the user that this has happened.
    $keys = array_merge(
        get_external_shares([
            'share_collection' => $collection,
            'share_type' => 0,
            'ignore_permissions' => true,
        ]),
        $fc_branch_path_keys
    );
    $resourcesnotadded = array(); # Record the resources that are not added due to archive state
    $blockedtypes = array();# Record the resource types that are not added
    $blockedshares = array(); # Record the resources that are not added due to share permissions

    foreach ($results["data"] as $result) {
        $resource = $result["ref"];
        $archivestatus = $result["archive"];

        if (in_array($result["resource_type"], $collection_block_restypes)) {
            $blockedtypes[] = $result["resource_type"];
            continue;
        }

        if (count($keys) > 0) {
            if ($archivestatus < 0 && !$collection_allow_not_approved_share) {
                $resourcesnotadded[$resource] = $result;
                continue;
            }

            if (!can_share_resource($resource)) { 
                $blockedshares[$resource] = $result;
                continue;
            }

            for ($n = 0; $n < count($keys); $n++) {
                $sql = '';
                $params = [];
                if ($keys[$n]["expires"] == '') {
                    $sql .= 'NULL, ';
                } else {
                    $sql .= '?, ';
                    $params[] = 's';
                    $params[] = $keys[$n]["expires"];
                }
                if ($keys[$n]["usergroup"] == '') {
                    $sql .= 'NULL';
                } else {
                    $sql .= '?';
                    $params[] = 'i';
                    $params[] = $keys[$n]["usergroup"];
                }
                # Insert a new access key entry for this resource/collection.
                ps_query(
                    "INSERT INTO external_access_keys(resource,access_key,user,collection,date,access,password_hash,expires,usergroup) VALUES (?, ?, ?, ?,NOW(), ?, ?, {$sql})",
                    array_merge([
                    'i', $resource,
                    's', $keys[$n]["access_key"],
                    'i', $userref,
                    'i', $collection,
                    's', $keys[$n]["access"],
                    's', $keys[$n]["password_hash"]
                    ], $params)
                );
                #log this
                collection_log($collection, LOG_CODE_COLLECTION_SHARED_RESOURCE_WITH, $resource, $keys[$n]["access_key"]);

                # Set the flag so a warning appears.
                $collection_share_warning = true;
            }
        }
    }

    // Finish all share checks before changing membership. Keep the snapshot order even
    // when the destination itself contributed to the search.
    $accepted = [];
    foreach ($results['data'] as $result) {
        $resource = $result['ref'];
        if (
            !isset($resourcesnotadded[$resource])
            && !in_array($result['resource_type'], $collection_block_restypes)
            && !isset($blockedshares[$resource])
        ) {
            $accepted[] = (int) $resource;
        }
    }
    unset($results);
    $position = 0;
    foreach (array_chunk($accepted, SYSTEM_DATABASE_IDS_CHUNK_SIZE) as $batch) {
        replace_collection_search_members((int) $collection, $batch, $position);
        $position += count($batch);
    }

    if ($accepted !== [] && ($collection_data['type'] ?? null) === COLLECTION_TYPE_FEATURED) {
        clear_featured_collection_cache();
    }
    // Clear theme image cache
    clear_query_cache('themeimage');
    clear_query_cache('col_total_ref_count_w_perm');

    if (!empty($resourcesnotadded) || count($blockedtypes) > 0 || !empty($blockedshares)) {
        # Translate to titles only for displaying them to the user
        global $view_title_field;
        $titles = array();
        foreach ($resourcesnotadded as $resource) {
            $titles[] = i18n_get_translated($resource['field' . $view_title_field]);
        }
        foreach ($blockedshares as $resource) {
            $titles['blockedshares'][] = i18n_get_translated($resource['field' . $view_title_field]);
        }
        if (count($blockedtypes) > 0) {
            $blocked_restypes = array_unique($blockedtypes);
            // Return a list of blocked resouce types
            $titles["blockedtypes"] = $blocked_restypes;
        }
        return $titles;
    }

    return array();
}

/**
 * Replace one batch of accepted search hits and log every addition in search order.
 * Repeated refs keep their last position, including across batch boundaries.
 *
 * @param int $collection Destination collection.
 * @param list<int> $batch Non-empty batch of accepted resource refs.
 * @param int $position Starting sort position.
 * @return void
 * @throws RuntimeException If the batch transaction cannot be started or committed.
 */
function replace_collection_search_members(int $collection, array $batch, int $position): void
{
    $positions = [];
    foreach ($batch as $ref) {
        $positions[$ref] = $position++;
    }
    $params = [];
    foreach ($positions as $ref => $sortorder) {
        array_push($params, 'i', $ref, 'i', $collection, 'i', $sortorder);
    }

    $own_transaction = !isset($GLOBALS['sql_transaction_in_progress']);
    if ($own_transaction && !db_begin_transaction(__FUNCTION__, true)) {
        throw new RuntimeException('Could not start collection membership update');
    }
    try {
        ps_query(
            'DELETE FROM collection_resource WHERE collection = ? AND resource IN ('
                . ps_param_insert(count($positions)) . ')',
            ['i', $collection, ...ps_param_fill(array_keys($positions), 'i')]
        );
        ps_query(
            'INSERT INTO collection_resource (resource, collection, sortorder) VALUES '
                . implode(',', array_fill(0, count($positions), '(?, ?, ?)')),
            $params
        );
        collection_log_batch($collection, LOG_CODE_COLLECTION_ADDED_RESOURCE, $batch);
        if ($own_transaction && !db_end_transaction(__FUNCTION__, true)) {
            throw new RuntimeException('Could not commit collection membership update');
        }
    } catch (Throwable $error) {
        if ($own_transaction) {
            db_rollback_transaction(__FUNCTION__, true);
        }
        throw $error;
    }
}

/**
 * Returns true or false, can all resources in this collection be edited by the user?
 *
 * @param  array|int  $collection     Collection IDs
 * @param  array      $collectionid
 *
 * @return boolean
 */
function allow_multi_edit($collection, $collectionid = 0)
{
    global $resource;

    if (!is_array($collection)) {
        return is_int_loose($collection) && (int) $collection !== 0
            && get_editable_collection_resources((int) $collection) !== false;
    }

    if (is_array($collection) && $collectionid == 0) {
        // Do this the hard way by checking every resource for edit access
        for ($n = 0; $n < count($collection); $n++) {
            $resource = $collection[$n];
            if (!get_edit_access($collection[$n]["ref"], $collection[$n]["archive"], $collection[$n])) {
                return false;
            }
        }
        # All have edit access
        return true;
    } else {
        // Instead of checking each resource we can do a comparison between a search for all resources in collection and a search for editable resources
        $resultcount = 0;
        $all_resource_refs = array();
        if (!is_array($collection)) {
            // Need the collection resources so need to run the search
            $collectionid = $collection;
            # Editable_only=false (so returns resources whether editable or not)
            $collection = do_search("!collection{$collectionid}", '', '', 0, -1, '', false, 0, false, false, '', false, false, true, false);
        }
        if (is_array($collection)) {
            $resultcount = count($collection);
        }
        $editcount = 0;
        # Editable_only=true (so returns editable resources only)
        $editresults =  do_search("!collection{$collectionid}", '', '', 0, -1, '', false, 0, false, false, '', false, false, true, true);
        if (is_array($editresults)) {
            $editcount = count($editresults);
        }

        if ($resultcount == $editcount) {
            return true;
        }

        # Counts differ meaning there are non-editable resources
        $all_resource_refs = array_column($collection, "ref");
        $editable_resource_refs = array_column($editresults, "ref");
        $non_editable_resource_refs = array_diff($all_resource_refs, $editable_resource_refs);

        # Is grant edit present for all non-editables?
        foreach ($non_editable_resource_refs as $non_editable_ref) {
            if (!hook('customediteaccess', '', array($non_editable_ref))) {
                return false;
            }
        }

        # All non_editables have grant edit
        return true;
    }
}

/**
 * Return the actual members of a readable collection only when every member is editable.
 *
 * @param int $collection Collection reference.
 * @return array<int>|false Member references, or false when access is denied.
 */
function get_editable_collection_resources(int $collection): array|false
{
    if (!collection_readable($collection)) {
        return false;
    }
    $members = get_collection_resources($collection);
    if (!is_array($members)) {
        return false;
    }
    foreach (array_chunk($members, SYSTEM_DATABASE_IDS_CHUNK_SIZE) as $chunk) {
        $data = get_resource_data_batch($chunk);
        foreach ($chunk as $ref) {
            if (!isset($data[$ref])) {
                return false;
            }
            $resource_data = $data[$ref];
            if (!get_edit_access($ref, (int) $resource_data['archive'], $resource_data)) {
                return false;
            }
        }
    }
    return $members;
}

/**
* Get featured collection resources (including from child nodes). For normal FCs this is using the collection_resource table.
* For FC categories, this will check within normal FCs contained by that category. Normally used in combination with
* generate_featured_collection_image_urls() but useful to determine if a FC category is full of empty FCs.
*
* @param array $c   Collection data structure similar to the one returned by {@see get_featured_collections()}
* @param array $ctx Extra context used to get FC resources (e.g smart FC?, limit on number of resources returned). Context
*                   information should take precedence over internal logic (e.g determining the result limit)
*
* @return array
*/
function get_featured_collection_resources(array $c, array $ctx)
{
    global $usergroup, $userref, $CACHE_FC_RESOURCES, $themes_simple_images,$collection_allow_not_approved_share;
    global $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS,$query_cache_expires_minutes;

    if (!isset($c["ref"]) || !is_int((int) $c["ref"])) {
        return array();
    }

    $CACHE_FC_RESOURCES = (!is_null($CACHE_FC_RESOURCES) && is_array($CACHE_FC_RESOURCES) ? $CACHE_FC_RESOURCES : array());
    // create a unique ID for this result set as the context for the same FC may differ
    $cache_id = $c["ref"] . md5(json_encode($ctx));
    if (isset($CACHE_FC_RESOURCES[$cache_id])) {
        return $CACHE_FC_RESOURCES[$cache_id];
    }

    $limit = (isset($ctx["limit"]) && (int) $ctx["limit"] > 0 ? (int) $ctx["limit"] : null);
    $use_thumbnail_selection_method = (isset($ctx["use_thumbnail_selection_method"]) ? (bool) $ctx["use_thumbnail_selection_method"] : false);

    // Smart FCs
    if (isset($ctx["smart"]) && $ctx["smart"] === true) {
        // Root smart FCs don't have an image (legacy reasons)
        if (is_null($c["parent"])) {
            return array();
        }

        $node_search = NODE_TOKEN_PREFIX . $c['ref'];
        $limit = (!is_null($limit) ? $limit : 1);

        // Access control is still in place (i.e. permissions are honoured)
        $smart_fc_resources = do_search($node_search, '', 'hit_count', 0, $limit, 'desc', false, 0, false, false, '', true, false, true, false, true);

        $query_cache_expires_minutes_cache = $query_cache_expires_minutes;
        $query_cache_expires_minutes = max(24 * 60, $query_cache_expires_minutes);
        $smart_fc_resources = ps_query(
            $smart_fc_resources->sql,
            $smart_fc_resources->parameters,
            "smart_fc_thumbs",
            THEME_IMAGES_NUMBER
        );
        $query_cache_expires_minutes = $query_cache_expires_minutes_cache;

        $smart_fc_resources = (is_array($smart_fc_resources) ? array_column($smart_fc_resources, "ref") : array());

        $CACHE_FC_RESOURCES[$cache_id] = $smart_fc_resources;
        return $smart_fc_resources;
    }

    // Access control
    $rca_where = '';
    $rca_where_params = array();
    $rca_joins = array();
    $rca_join_params = array();
    $fc_permissions_where = '';
    $fc_permissions_where_params = [];
    $union = "";
    $unionparams = [];
    if (!checkperm("v")) {
        // Add joins for user and group custom access
        $rca_joins[] = 'LEFT JOIN resource_custom_access AS rca_u ON r.ref = rca_u.resource AND rca_u.user = ? AND (rca_u.user_expires IS NULL OR rca_u.user_expires > now())';
        $rca_join_params [] = "i";
        $rca_join_params [] = $userref;

        $rca_joins[] = 'LEFT JOIN resource_custom_access AS rca_ug ON r.ref = rca_ug.resource AND rca_ug.usergroup = ?';
        $rca_join_params [] = "i";
        $rca_join_params [] = $usergroup;

        $rca_where = 'AND (r.access < ? OR (r.access IN (?, ?) AND ((rca_ug.access IS NOT NULL AND rca_ug.access < ?) OR (rca_u.access IS NOT NULL AND rca_u.access < ?))))';
        $rca_where_params = array("i", RESOURCE_ACCESS_CONFIDENTIAL, "i", RESOURCE_ACCESS_CONFIDENTIAL, "i", RESOURCE_ACCESS_CUSTOM_GROUP, "i", RESOURCE_ACCESS_CONFIDENTIAL, "i", RESOURCE_ACCESS_CONFIDENTIAL);

        $fcf_sql = featured_collections_permissions_filter_sql("AND", "c.ref");
        if (is_array($fcf_sql)) {
            $fc_permissions_where = "AND (c.`type` = ? " . $fcf_sql[0] . ")";
            $fc_permissions_where_params = array_merge(["i",COLLECTION_TYPE_FEATURED], $fcf_sql[1]);
        }
    }

    if ($use_thumbnail_selection_method && isset($c["thumbnail_selection_method"])) {
        if ($c["thumbnail_selection_method"] == $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["no_image"]) {
            return array();
        } elseif ($c["thumbnail_selection_method"] == $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["manual"] && isset($c["bg_img_resource_ref"])) {
            $limit = 1;
            $union = sprintf(
                "
                UNION SELECT ref, 1 AS use_as_theme_thumbnail, r.hit_count FROM resource AS r %s WHERE r.ref = ? %s",
                implode(" ", $rca_joins),
                $rca_where
            );

            $unionparams = array_merge($rca_join_params, ["i",$c["bg_img_resource_ref"]], $rca_where_params);
        }
        // For most_popular_image & most_popular_images we change the limit only if it hasn't been provided by the context.
        elseif (in_array($c["thumbnail_selection_method"], [$FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["most_popular_image"],$FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["most_recent_image"]]) && is_null($limit)) {
            $limit = 1;
        } elseif ($c["thumbnail_selection_method"] == $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["most_popular_images"] && is_null($limit)) {
            $limit = THEME_IMAGES_NUMBER;
        }
    }

    $resource_join = "JOIN resource AS r ON r.ref = cr.resource AND r.ref > 0";
    if (!$collection_allow_not_approved_share) {
        $resource_join .= " AND r.archive = 0";
    }
    // A SQL statement. Each array index represents a different SQL clause.
    $subquery = array(
        "select" => "SELECT r.ref, cr.use_as_theme_thumbnail, r.hit_count",
        "from" => "FROM collection AS c",
        "join" => array_merge(
            array(
                "JOIN collection_resource AS cr ON cr.collection = c.ref",
                $resource_join,
            ),
            $rca_joins
        ),
        "where" => "WHERE c.ref = ? AND c.`type` = ?",
    );
    $subquery_params = array_merge($rca_join_params, array("i", $c["ref"], "i", COLLECTION_TYPE_FEATURED), $rca_where_params);

    if (is_featured_collection_category($c)) {
        $all_fcs = ps_query("SELECT ref, parent FROM collection WHERE `type`=?", array("i",COLLECTION_TYPE_FEATURED), "featured_collections");
        $all_fcs_rp = array_column($all_fcs, 'parent', 'ref');

        // Array to hold resources
        $fcresources = array();

        // Create stack of collections to search
        // (not a queue as we want to get to the lowest child collections first where the resources are)
        $colstack = new SplStack(); //
        $children = array_keys($all_fcs_rp, $c["ref"]);
        foreach ($children as $child_fc) {
            $colstack->push($child_fc);
        }

        while ((is_null($limit) || count($fcresources) < $limit) && !$colstack->isEmpty()) {
            $checkfc = $colstack->pop();
            if (!in_array($checkfc, $all_fcs_rp)) {
                $subfcimages = get_collection_resources($checkfc);
                if (is_array($subfcimages) && count($subfcimages) > 0) {
                    // The join defined above specifically excludes any resources that are not in the active archive state,
                    // for the limiting via $ctx to function correctly we'll need to check for each resources state before adding it  to fcresources
                    $resources = get_resource_data_batch($subfcimages);
                    if (!$collection_allow_not_approved_share) {
                        $resources = array_filter($resources, function ($r) {
                            return $r['archive'] == "0";
                        });
                    }
                    $fcresources = array_merge($fcresources, array_column($resources, 'ref'));
                }
                continue;
            }

            // Either a parent FC or no results, add sub fcs to stack
            $children = array_keys($all_fcs_rp, $checkfc);
            foreach ($children as $child_fc) {
                $colstack->push($child_fc);
            }
        }
        $fcrescount = count($fcresources);
        if ($fcrescount > 0) {
            $chunks = [$fcresources];
            // Large numbers of query parameters can cause errors so chunking may be required for larger collections.
            if ($fcrescount > 20000) {
                $chunks = array_chunk($fcresources, 20000);
            }
            $fc_resources = [];
            $subquery["join"] = implode(" ", $subquery["join"]);
            foreach ($chunks as $fcresources) {
                $subquery["where"] = " WHERE r.ref IN (" . ps_param_insert(count($fcresources)) . ")";
                $subquery_params = array_merge($rca_join_params, ps_param_fill($fcresources, "i"), $rca_where_params);
                $subquery["where"] .= " {$rca_where} {$fc_permissions_where}";
                $subquery_params = array_merge($subquery_params, $fc_permissions_where_params);

                $sql = sprintf(
                    "SELECT DISTINCT ti.ref AS `value`, ti.use_as_theme_thumbnail, ti.hit_count FROM (%s %s) AS ti ORDER BY ti.use_as_theme_thumbnail DESC, ti.hit_count DESC, ti.ref DESC %s",
                    implode(" ", $subquery),
                    $union,
                    sql_limit(null, $limit)
                );
                $fc_resources = array_merge($fc_resources, ps_array($sql, array_merge($subquery_params, $unionparams), "themeimage"));
            }
                $CACHE_FC_RESOURCES[$cache_id] = $fc_resources;
                return $fc_resources;
        }
    }

    $subquery["join"] = implode(" ", $subquery["join"]);
    $subquery["where"] .= " {$rca_where} {$fc_permissions_where}";
    $subquery_params = array_merge($subquery_params, $fc_permissions_where_params);

    $order_by = "ti.use_as_theme_thumbnail DESC, ti.hit_count DESC, ti.ref DESC";
    if ($c["thumbnail_selection_method"] == $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["most_recent_image"]) {
        $order_by = "ti.ref DESC";
    }
    $sql = sprintf(
        "SELECT DISTINCT ti.ref AS `value`, ti.use_as_theme_thumbnail, ti.hit_count FROM (%s %s) AS ti ORDER BY %s %s",
        implode(" ", $subquery),
        $union,
        $order_by,
        sql_limit(null, $limit)
    );

    $fc_resources = ps_array($sql, array_merge($subquery_params, $unionparams), "themeimage");
    $CACHE_FC_RESOURCES[$cache_id] = $fc_resources;
    return $fc_resources;
}

/**
 *  Get a list of all resources that are in FCs
 * 
 *  @param int $limit The number of resources that should be returned, if unset return all resources
 */
function get_all_resources_in_fcs(int $limit = 0): array
{
    $top_level_collections = ps_array("SELECT ref `value` FROM collection WHERE type = ? AND parent IS NULL", ['i', COLLECTION_TYPE_FEATURED]);
    $all_resources = [];
    foreach ($top_level_collections as $collection) {
        $resources = get_collection_resources($collection);
        if (is_array($resources) && count($resources) > 0) {
            $all_resources = array_merge($all_resources, $resources);
        } else {
            $collection = get_collection($collection);
            $collection['has_resources'] = false;
            $resources = get_featured_collection_resources($collection, []);
            $all_resources = array_merge($all_resources, $resources);
        }
        if ($limit > 0 && count($all_resources) > $limit) {
            break;
        }
    }
    return $all_resources;
}

/**
* Get a list of featured collections based on a higher level featured collection category. This returns all direct/indirect
* collections under that category.
*
* @param array $c   Collection data structure
* @param array $ctx Contextual data (e.g disable access control). This param MUST NOT get exposed over the API
*
* @return array
*/
function get_featured_collection_categ_sub_fcs(array $c, array $ctx = array())
{
    global $CACHE_FC_CATEG_SUB_FCS;
    $CACHE_FC_CATEG_SUB_FCS = (!is_null($CACHE_FC_CATEG_SUB_FCS) && is_array($CACHE_FC_CATEG_SUB_FCS) ? $CACHE_FC_CATEG_SUB_FCS : array());
    if (isset($CACHE_FC_CATEG_SUB_FCS[$c["ref"]])) {
        return $CACHE_FC_CATEG_SUB_FCS[$c["ref"]];
    }

    $access_control = (isset($ctx["access_control"]) && is_bool($ctx["access_control"]) ? $ctx["access_control"] : true);
    $all_fcs = (isset($ctx["all_fcs"]) && is_array($ctx["all_fcs"]) && !empty($ctx["all_fcs"]) ? $ctx["all_fcs"] : get_all_featured_collections());

    $collections = array();

    $allowed_fcs = ($access_control ? compute_featured_collections_access_control() : true);
    if ($allowed_fcs === false) {
        $CACHE_FC_CATEG_SUB_FCS[$c["ref"]] = $collections;
        return $collections;
    } elseif (is_array($allowed_fcs)) {
        $allowed_fcs_flipped = array_flip($allowed_fcs);

        // Collection is not allowed
        if (!isset($allowed_fcs_flipped[$c['ref']])) {
            $CACHE_FC_CATEG_SUB_FCS[$c["ref"]] = $collections;
            return $collections;
        }
    }

    $all_fcs_rp = reshape_array_by_value_keys($all_fcs, 'ref', 'parent');
    $all_fcs = array_flip_by_value_key($all_fcs, 'ref');

    $queue = new SplQueue();
    $queue->setIteratorMode(SplQueue::IT_MODE_DELETE);
    $queue->enqueue($c['ref']);

    while (!$queue->isEmpty()) {
        $fc = $queue->dequeue();
        $fc_children = array();

        if (
            $all_fcs[$fc]['has_resources'] > 0
            && (
                $allowed_fcs === true
                || (is_array($allowed_fcs) && isset($allowed_fcs_flipped[$fc]))
            )
        ) {
            $collections[] = $fc;
        } elseif ($all_fcs[$fc]['has_children'] > 0) {
            $fc_children = array_keys($all_fcs_rp, $fc);
        }

        foreach ($fc_children as $fc_child_ref) {
            $queue->enqueue($fc_child_ref);
        }
    }

    $CACHE_FC_CATEG_SUB_FCS[$c["ref"]] = $collections;

    debug("get_featured_collection_categ_sub_fcs(ref = {$c["ref"]}): returned collections: " . implode(", ", $collections));
    return $collections;
}

/**
* Get preview URLs for a list of resource IDs
*
* @param array  $resource_refs  List of resources
*
* @return array Resource references, permitted preview URLs and thumbnail BlurHashes.
*/
function generate_featured_collection_image_urls(array $resource_refs)
{
    $images = array();
    $size = "pre";

    $refs_list = array_unique(array_map('intval', array_filter($resource_refs, 'is_numeric')));
    if (empty($refs_list)) {
        return $images;
    }

    $refs_rtype = array_column(ps_query(
        'SELECT ref, resource_type, blurhash FROM resource WHERE ref IN (' . ps_param_insert(count($refs_list)) . ')',
        ps_param_fill($refs_list, 'i')
    ), null, 'ref');

    // The first ranked resource supplies the large tile image. SQL IN does not preserve that order.
    foreach ($refs_list as $ref) {
        if (!isset($refs_rtype[$ref])) {
            continue;
        }
        $ref_rt = $refs_rtype[$ref];
        $resource_type = $ref_rt['resource_type'];

        if (file_exists(get_resource_path($ref, true, $size, false)) && resource_download_allowed($ref, $size, $resource_type, -1, true)) {
            $images[] = [
                'ref' => $ref,
                'path' => get_resource_path($ref, false, $size, false),
                'blurhash' => $ref_rt['blurhash'] ?? '',
            ];
        }
        // Use thm size for images after first to reduce loading times
        $size = "thm";
    }

    return $images;
}

/**
 * Resolve the permitted preview images for a Featured Collection tile.
 *
 * @param array $collection Featured Collection data, including whether it contains resources.
 * @param bool $smart Whether the tile represents a Smart Featured Collection node.
 * @return array Preview image data for the tile renderer.
 */
function get_featured_collection_tile_images(array $collection, bool $smart): array
{
    $context = ['smart' => $smart, 'use_thumbnail_selection_method' => !$smart, 'all_fcs' => []];
    if ($smart) {
        $context['limit'] = THEME_IMAGES_NUMBER;
    }

    return generate_featured_collection_image_urls(get_featured_collection_resources($collection, $context));
}

/**
 * Inserts $resource1 into the position currently occupied by $resource2
 *
 * @param  integer $resource1
 * @param  integer $resource2
 * @param  integer $collection
 * @return void
 */
function swap_collection_order($resource1, $resource2, $collection)
{

    // sanity check -- we should only be getting IDs here
    if (!is_numeric($resource1) || !is_numeric($resource2) || !is_numeric($collection)) {
        exit("Error: invalid input to swap collection function.");
    }

    $query = "select resource,date_added,sortorder  from collection_resource where collection=? and resource in (?,?)  order by sortorder asc, date_added desc";
    $existingorder = ps_query($query, array("i",$collection,"i",$resource1,"i",$resource2));

    $counter = 1;
    foreach ($existingorder as $record) {
        $rec[$counter]['resource'] = $record['resource'];
        $rec[$counter]['date_added'] = $record['date_added'];
        if (strlen($record['sortorder']) == 0) {
            $rec[$counter]['sortorder'] = "NULL";
        } else {
            $rec[$counter]['sortorder'] = "'" . $record['sortorder'] . "'";
        }

        $counter++;
    }

    ps_query(
        "update collection_resource set date_added = ?, sortorder = ? where collection = ? and resource = ?",
        [
        's', $rec[1]['date_added'],
        'i', $rec[1]['sortorder'],
        'i', $collection,
        'i', $rec[2]['resource']
        ]
    );
    ps_query(
        "update collection_resource set date_added = ?, sortorder = ? where collection = ? and resource = ?",
        [
        's', $rec[2]['date_added'],
        'i', $rec[2]['sortorder'],
        'i', $collection,
        'i', $rec[1]['resource']
        ]
    );
}

/**
 * Reorder the items in a collection using $neworder as the order by metric
 *
 * @param  array $neworder  Array of columns to order by
 * @param  integer $collection
 * @param  integer $offset
 * @return void
 */
function update_collection_order($neworder, $collection, $offset = 0)
{
    global $pagename, $username;

    if (!is_array($neworder)) {
        exit("Error: invalid input to update collection function.");
    }

    $neworder = array_filter($neworder, 'is_numeric');
    if (count($neworder) > 0) {
        $updatesql = "update collection_resource set sortorder=(case resource ";
        $counter = 1 + $offset;
        $params = [];
        foreach ($neworder as $colresource) {
            $updatesql .= "when ? then ? ";
            $params = array_merge($params, ['i', $colresource, 'i', $counter]);
            $counter++;
        }
        $updatesql .= "else sortorder END) WHERE collection= ?";
        ps_query($updatesql, array_merge($params, ['i', $collection]));
    }
    $updatesql = "update collection_resource set sortorder=99999 WHERE collection= ? and sortorder is NULL";
    ps_query($updatesql, ['i', $collection]);
    // Only log reordering if there is something new to log, i.e. different user, ordered from a different page
    $last_log = get_collection_log($collection, 1);
    if (
        (
            count($last_log['data']) > 0
            && (
                $last_log['data'][0]['type'] !== LOG_CODE_COLLECTION_REORDER 
                || date('Y-m-d', strtotime($last_log['data'][0]['date'])) !== date('Y-m-d')
                || strpos($last_log['data'][0]['notes'], $pagename) == 0
                || $last_log['data'][0]['username'] !== $username
            )
        )
        || count($last_log['data']) == 0
    ) {
        collection_log($collection, LOG_CODE_COLLECTION_REORDER, null, "Collection reordered via " . $pagename);
    }
}

/**
 * Return comments and other columns stored in the collection_resource join.
 *
 * @param  integer $resource
 * @param  integer $collection
 * @return array|bool Returns found record data, false otherwise
 */
function get_collection_resource_comment($resource, $collection)
{
    $data = ps_query("select " . columns_in("collection_resource") . " from collection_resource where collection=? and resource=?", array("i",$collection,"i",$resource), "");
    if (!isset($data[0])) {
        return false;
    }
    return $data[0];
}

/**
 * Check whether the current user can comment on this collection.
 * A feedback invitation permits comments without general write access.
 *
 * @param int $collection Collection reference.
 * @param int|null $resource Optional resource whose visibility must also be checked.
 * @return bool Whether the current user may contribute feedback.
 */
function collection_comment_allowed(int $collection, ?int $resource = null): bool
{
    global $collection_commenting, $k;

    if (
        !$collection_commenting
        || $collection <= 0
        || !collection_readable($collection)
        || ($resource !== null && ($resource <= 0 || get_resource_access($resource) >= RESOURCE_ACCESS_CONFIDENTIAL))
    ) {
        return false;
    }
    $data = get_collection($collection, true);
    if (($k ?? '') !== '') {
        return $data['request_feedback'] && collection_access_key_valid($collection, $k);
    }
    return $data['request_feedback'] || collection_writeable($collection);
}

/**
 * Check whether the collection comment form may change its featured thumbnail.
 *
 * @param int $collection Collection reference.
 * @return bool Whether the caller manages this featured branch outside a share.
 */
function collection_comment_thumbnail_allowed(int $collection): bool
{
    return ($GLOBALS['k'] ?? '') === ''
        && checkperm('h')
        && (get_collection($collection, true)['type'] ?? null) == COLLECTION_TYPE_FEATURED
        && featured_collection_check_access_control($collection);
}

/**
 * Save a comment and/or rating for the instance of a resource in a collection.
 *
 * @param  integer $resource
 * @param  integer $collection
 * @param  string $comment
 * @param  integer $rating
 * @return boolean
 */
function save_collection_resource_comment($resource, $collection, $comment, $rating)
{
    if (
        !is_positive_int_loose($resource)
        || !is_positive_int_loose($collection)
        || !collection_comment_allowed((int) $collection, (int) $resource)
        || ($rating !== '' && (!is_positive_int_loose($rating) || $rating > 5))
    ) {
        return false;
    }
    $data = get_collection_resource_comment($resource, $collection);
    if (!$data) {
        return false;
    }

    $params = ['i', $rating === '' ? null : $rating, 's', $comment];
    $thumbnail_sql = '';
    if (collection_comment_thumbnail_allowed((int) $collection)) {
        $thumbnail_sql = ', use_as_theme_thumbnail = ?';
        $params = array_merge($params, ['i', (int) (getval('use_as_theme_thumbnail', '') === 'yes')]);
        clear_query_cache('themeimage');
    }
    ps_query(
        "UPDATE collection_resource SET rating = ?, comment = ?{$thumbnail_sql} WHERE resource = ? AND collection = ?",
        array_merge($params, ['i', $resource, 'i', $collection])
    );

    # log changes
    if ($comment != $data['comment']) {
        collection_log($collection, LOG_CODE_COLLECTION_ADDED_RESOURCE_COMMENT, $resource);
    }
    if ($rating != $data['rating']) {
        collection_log($collection, LOG_CODE_COLLECTION_ADDED_RESOURCE_RATING, $resource);
    }
    return true;
}

/**
 * Relates every resource in $collection to $ref
 *
 * @param  integer $ref
 * @param  integer $collection
 * @return void
 */
function relate_to_collection($ref, $collection)
{
    $colresources = get_collection_resources($collection);
    ps_query("delete from resource_related where resource= ? and related in (" . ps_param_insert(count($colresources)) . ")", array_merge(['i', $ref], ps_param_fill($colresources, 'i')));
    $params = [];
    foreach ($colresources as $colresource) {
        $params = array_merge($params, ['i', $ref, 'i', $colresource]);
    }
    ps_query(
        "INSERT INTO resource_related (resource,related) 
            VALUES " . implode(', ', array_fill(0, count($colresources), '(?, ?)')),
        $params
    );
}

/**
 * Fetch all the comments for a given collection.
 *
 * @param  integer $collection
 * @return array
 */
function get_collection_comments($collection)
{
    return ps_query("select " . columns_in("collection_resource") . " from collection_resource where collection=? and length(comment)>0 order by date_added", array("i",$collection));
}

/**
 * Sends the feedback to the owner of the collection
 *
 * @param  integer $collection  Collection ID
 * @param  string  $comment     Comment text
 * @return array|void
 */
function send_collection_feedback($collection, $comment)
{
    global $applicationname,$lang,$userfullname,$userref,$k,$feedback_resource_select,$regex_email;
    global $userref;

    $cinfo = get_collection($collection);
    if ($cinfo === false) {
        error_alert($lang["error-collectionnotfound"]);
        exit();
    }
    $user = get_user($cinfo["user"]);
    $body = $lang["collectionfeedbackemail"] . "\n\n";

    if (isset($userfullname)) {
        $body .= $lang["user"] . ": " . $userfullname . "\n";
    } else {
        # External user.
        if (!preg_match("/{$regex_email}/", getval("email", ""))) {
            $errors[] = $lang["youremailaddress"] . ": " . $lang["requiredfield"];
            return $errors;
        }
        $body .= $lang["fullname"] . ": " . getval("name", "") . "\n";
        $body .= $lang["email"] . ": " . getval("email", "") . "\n";
    }
    $body .= $lang["message"] . ": " . stripslashes(str_replace("\\r\\n", "\n", trim($comment)));

    $f = get_collection_comments($collection);
    for ($n = 0; $n < count($f); $n++) {
        $body .= "\n\n" . $lang["resourceid"] . ": " . $f[$n]["resource"];
        $body .= "\n" . $lang["comment"] . ": " . trim($f[$n]["comment"]);
        if (is_numeric($f[$n]["rating"])) {
            $body .= "\n" . $lang["rating"] . ": " . substr("**********", 0, $f[$n]["rating"]);
        }
    }

    if ($feedback_resource_select) {
        $body .= "\n\n" . $lang["selectedresources"] . ": ";
        $file_list = "";
        $result = do_search("!collection" . $collection);
        for ($n = 0; $n < count($result); $n++) {
            $ref = $result[$n]["ref"];
            if (getval("select_" . $ref, "") != "") {
                global $filename_field;
                if (!resource_metadata_field_visible((int) $filename_field, get_resource_access($ref))) {
                    $body .= "\n" . $ref;
                    continue;
                }
                $filename = get_data_by_field($ref, $filename_field);
                $body .= "\n" . $ref . " : " . $filename;

                # Append to a file list that is compatible with Adobe Lightroom
                if ($file_list != "") {
                    $file_list .= ", ";
                }
                $s = explode(".", $filename);
                $file_list .= $s[0];
            }
        }
        # Append Lightroom compatible summary.
        $body .= "\n\n" . $lang["selectedresourceslightroom"] . "\n" . $file_list;
    }
    $cc = getval("email", "");
    get_config_option(['user' => $user['ref'], 'usergroup' => $user['usergroup']], 'email_user_notifications', $send_email);
    // Always send a mail for the feedback whatever the user preference, since the  feedback may be very long so can then refer to the CC'd email
    if (filter_var($cc, FILTER_VALIDATE_EMAIL)) {
        send_mail($user["email"], $applicationname . ": " . $lang["collectionfeedback"] . " - " . $cinfo["name"], $body, "", "", "", null, "", $cc);
    } else {
        send_mail($user["email"], $applicationname . ": " . $lang["collectionfeedback"] . " - " . $cinfo["name"], $body);
    }

    // Add a system notification message as well
    message_add($user["ref"], $lang["collectionfeedback"] . " - " . $cinfo["name"] . "<br />" . $body, "", $userref ?? 0, MESSAGE_ENUM_NOTIFICATION_TYPE_SCREEN, 60 * 60 * 24 * 30);
}

/**
 * Copy a collection contents
 *
 * @param  integer $copied    The collection to copy from
 * @param  integer $current   The collection to copy to
 * @param  boolean $remove_existing   Should existing items be removed?
 * @param  boolean $check_access Check the current user's collection and resource access. Set false only for trusted
 *                               internal copies whose destination is owned by a system account.
 * @return boolean Whether the copy was permitted
 */
function copy_collection($copied, $current, $remove_existing = false, bool $check_access = true): bool
{
    if ($check_access && (!collection_readable($copied) || !collection_writeable($current))) {
        return false;
    }

    # Get all data from the collection to copy.
    $copied_collection = ps_query("select cr.resource, r.resource_type, cr.sortorder from collection_resource cr join resource r on cr.resource=r.ref where collection=?", array("i",$copied), "");

    if ($remove_existing) {
        #delete all existing data in the current collection
        ps_query("delete from collection_resource where collection=?", array("i",$current));
        collection_log($current, LOG_CODE_COLLECTION_REMOVED_ALL_RESOURCES, 0);
    }

    #put all the copied collection records in
    foreach ($copied_collection as $col_resource) {
        if ($check_access && get_resource_access($col_resource['resource']) >= RESOURCE_ACCESS_CONFIDENTIAL) {
            continue;
        }
        # Use correct function so external sharing is honoured.
        add_resource_to_collection($col_resource['resource'], $current, true, "", $col_resource['resource_type'], null, null, '', $col_resource['sortorder']);
    }

    return true;
}

/**
 * Returns true if a collection is a research request
 *
 * @param  int  $collection   Collection ID
 *
 * @return boolean
 */
function collection_is_research_request($collection)
{
    return ps_value("SELECT count(*) value FROM research_request WHERE collection=?", array("i", $collection), 0) > 0;
}

/**
 * Generates a HTML link for adding a resource to a collection
 *
 * @param  integer  $resource   ID of resource
 * @param  string   $extracode  Additional code to be run when link is selected
 *                              IMPORTANT: never use untrusted data here!
 * @param  string   $size       Resource size if appropriate
 * @param  string   $class      Class to be applied to link
 * @param  string   $view_title The title of the field, taken from $view_title_field
 *
 * @return string
 */
function add_to_collection_link($resource, $extracode = "", $size = "", $class = "", $view_title = ""): string
{
    $resource = (int) $resource;
    $size = escape($size);
    $class = escape($class);
    $title = escape($GLOBALS['lang']["addtocurrentcollection"] . (($view_title != "") ? " - " . $view_title : ""));

    return "<a class=\"addToCollection {$class}\" href=\"#\" title=\"{$title}\""
        . " onClick=\"AddResourceToCollection(event, {draggable: jQuery('div#ResourceShell{$resource}')},'{$resource}','{$size}'); {$extracode} return false;\""
        . " data-resource-ref=\"{$resource}\""
        . generate_csrf_data_for_api_native_authmode('add_resource_to_collection')
        . ">";
}

/**
 * Render a "remove from collection" link wherever such a function is shown in the UI
 *
 * @param  integer  $resource
 * @param  string   $class
 * @param  string   $onclick    Additional onclick code to call before returning false.
 * @param  bool     $notused    No longer used
 * @param  string   $view_title The title of the field, taken from $view_title_field
 *
 */
function remove_from_collection_link($resource, $class = "", string $onclick = '', $notused = false, $view_title = ""): string
{
    # Generates a HTML link for removing a resource from a collection
    global $lang, $pagename;

    $resource = (int) $resource;
    $class = escape($class);
    $pagename = escape($pagename);
    $title = escape($lang["removefromcurrentcollection"] . (trim($view_title) != "" ? " - " . $view_title : ""));

    return "<a class=\"removeFromCollection {$class}\" href=\"#\" title=\"{$title}\" "
        . "onClick=\"RemoveResourceFromCollection(event,'{$resource}','{$pagename}'); {$onclick} return false;\""
        . "data-resource-ref=\"{$resource}\""
        . generate_csrf_data_for_api_native_authmode('remove_resource_from_collection')
        . ">";
}

/**
 * Generates a HTML link for adding a changing the current collection
 *
 * @param  integer $collection
 * @return string
 */
function change_collection_link($collection)
{
    global $lang;
    return '<a onClick="ChangeCollection(' . $collection . ',\'\');return false;" href="collections.php?collection=' . $collection . '">' . LINK_CARET . $lang["selectcollection"] . '</a>';
}

/**
 * Return all external access given to a collection.
 * Users, emails and dates could be multiple for a given access key, an in this case they are returned comma-separated.
 *
 * @param  integer $collection
 * @return array
 */
function get_collection_external_access($collection)
{
    global $userref;

    # Restrict to only their shares unless they have the elevated 'v' permission
    $condition = "AND upload=0 ";
    $params = array("i",$collection);
    if (!checkperm("v")) {
        $condition .= "AND user=?";
        $params[] = "i";
        $params[] = $userref;
    }
    return ps_query("SELECT access_key,GROUP_CONCAT(DISTINCT user ORDER BY user SEPARATOR ', ') users,GROUP_CONCAT(DISTINCT email ORDER BY email SEPARATOR ', ') emails,MAX(date) maxdate,MAX(lastused) lastused,access,expires,usergroup,password_hash,upload from external_access_keys WHERE collection=? $condition group by access_key order by date", $params);
}

/**
 * Delete a specific collection access key, withdrawing access via that key to the collection in question
 *
 * @param  integer $collection
 * @param  string $access_key
 * @return void
 */
function delete_collection_access_key($collection, $access_key)
{
    # Get details for log
    $users = ps_value("SELECT group_concat(DISTINCT email ORDER BY email SEPARATOR ', ') value FROM external_access_keys WHERE collection=? AND access_key = ? group by access_key ", array("i",$collection,"s",$access_key), "");
    # Deletes the given access key.
    $params = array("s",$access_key);
    $sql = "DELETE FROM external_access_keys WHERE access_key=?";
    if ($collection != 0) {
        $sql .= " AND collection=?";
        $params[] = "i";
        $params[] = $collection;
    }
    ps_query($sql, $params);
    # log changes
    collection_log($collection, LOG_CODE_COLLECTION_STOPPED_RESOURCE_ACCESS, "", $users . " (" . $access_key . ")");
}

/**
 * Add a new row to the collection log (e.g. after an action on that collection)
 *
 * @param  integer $collection
 * @param  string $type Action type
 * @param  integer $resource
 * @param  string $notes
 * @return void
 */
function collection_log($collection, $type, $resource, $notes = "")
{
    if (!is_numeric($collection)) {
        return false;
    }
    collection_log_batch((int) $collection, $type, [$resource], (string) $notes);
}

/**
 * Write one audit row per resource for the same collection event.
 *
 * @param int $collection Collection ref.
 * @param string $type Log code.
 * @param array $resources Resource references in event order, including null for collection events.
 * @param string $notes Shared audit notes.
 * @return void
 */
function collection_log_batch(int $collection, string $type, array $resources, string $notes = ''): void
{
    global $userref;

    $notes = mb_strcut($notes, 0, 255);
    $user = $userref ?: null;
    foreach (array_chunk($resources, SYSTEM_DATABASE_IDS_CHUNK_SIZE) as $batch) {
        $params = [];
        foreach ($batch as $resource) {
            array_push($params, 'i', $user, 'i', $collection, 's', $type, 'i', $resource ?: null, 's', $notes);
        }
        ps_query(
            'INSERT INTO collection_log (date, user, collection, type, resource, notes) VALUES '
                . implode(',', array_fill(0, count($batch), '(NOW(), ?, ?, ?, ?, ?)')),
            $params
        );
    }
}

/**
 * Return the log for $collection
 *
 * @param  integer $collection
 * @param  integer $fetchrows   How many rows to fetch
 * @param ?array $date_range Optional inclusive date bounds.
 * @param int $offset Number of matching events to skip.
 * @return array
 */
function get_collection_log($collection, $fetchrows = -1, ?array $date_range = null, int $offset = 0)
{
    debug_function_call("get_collection_log", func_get_args());

    $restriction = new PreparedStatementQuery('c.collection = ?', ['i', $collection]);
    if ($date_range !== null) {
        $restriction = $restriction->withStatement(
            new PreparedStatementQuery(' AND '),
            log_date_condition('c.date', $date_range)
        );
    }
    return sql_limit_with_total_count(
        collection_log_query($restriction),
        $fetchrows,
        $offset,
        false,
        new PreparedStatementQuery("SELECT c.ref FROM collection_log AS c WHERE {$restriction->sql}", $restriction->parameters)
    );
}

/**
 * Build the collection history query, including plugin-provided columns.
 *
 * @param PreparedStatementQuery $restriction Collection, date and cursor predicates.
 * @return PreparedStatementQuery Log rows ordered by descending reference.
 */
function collection_log_query(PreparedStatementQuery $restriction): PreparedStatementQuery
{
    global $view_title_field;

    $extra_fields = hook("collection_log_extra_fields");
    if (($GLOBALS['pagename'] ?? '') === 'collection_log') {
        $extra_fields = collection_version_fields() . $extra_fields;
    }
    if (!$extra_fields) {
        $extra_fields = "";
    }

    return new PreparedStatementQuery(
        "SELECT c.ref,
                        c.date,
                        u.username,
                        u.fullname,
                        c.type,
                        r.field{$view_title_field} AS title,
                        c.resource,
                        c.notes
                        {$extra_fields}
                   FROM collection_log AS c
        LEFT OUTER JOIN user AS u ON u.ref = c.user
        LEFT OUTER JOIN resource AS r ON r.ref = c.resource
                  WHERE {$restriction->sql}
               ORDER BY c.ref DESC",
        $restriction->parameters
    );
}

/**
 * Returns the maximum access (the most permissive) that the current user has to the resources in $collection.
 *
 * @param  integer $collection
 * @return integer
 */
function collection_max_access($collection)
{
    $maxaccess = 2;
    $result = do_search("!collection" . $collection);
    if (!is_array($result)) {
        $result = array();
    }
    for ($n = 0; $n < count($result); $n++) {
        # Load access level
        $access = get_resource_access($result[$n]);
        if ($access < $maxaccess) {
            $maxaccess = $access;
        }
    }
    return $maxaccess;
}

/**
 * Returns the minimum access (the least permissive) that the current user has to the resources in $collection.
 *
 *  Can be passed a collection ID or the results of a collection search, the result will be the most restrictive
 *  access that is found.
 *
 * @param  integer|array $collection    Collection ID as an integer or the result of a search as an array
 *
 * @return integer                      0 - Open, 1 - restricted, 2 - Confidential
 */

function collection_min_access($collection)
{
    global $k, $internal_share_access, $usersearchfilter;
    if (is_array($collection)) {
        $result = $collection;
    } else {
        $result = do_search("!collection{$collection}", '', 'relevance', 0, -1, 'desc', false, '', false, '', '', false, false, true);
    }
    if (!is_array($result) || empty($result)) {
        return 2;
    }

    if (checkperm("v")) {
        // Always has open access
        return 0;
    }

    if (isset($result[0]["resultant_access"])) {
        $minaccess = max(array_column($result, "resultant_access"));
    } else {
        # Reset minaccess and allow get_resource_access to determine the min access for the collection
        $minaccess = 0;
        $usersearchfilter_original = $usersearchfilter;
        # Performance improvement - Don't check search filters again in get_resource_access as $result contains only resources allowed by the search filter.
        $usersearchfilter = '';
        for ($n = 0; $n < count($result); $n++) {
            $access = get_resource_access($result[$n]); // Use the access already calculated if available
            if ($access > $minaccess) {
                $minaccess = $access;
            }
        }
        $usersearchfilter = $usersearchfilter_original;
    }

    if ($k != "") {
        # External access - check how this was shared. If internal share access and share is more open than the user's access return that
        $params[] = "s";
        $params[] = $k;

        // Don't check each resource as an access key only ever has one level of access
        $minextaccess = ps_value("SELECT access value FROM external_access_keys WHERE access_key = ? AND (expires IS NULL OR expires > NOW()) LIMIT 1", $params, -1);
        if ($minextaccess != -1 && (!$internal_share_access || ($internal_share_access && ($minextaccess < $minaccess)))) {
            return $minextaccess;
        }
    }
    return $minaccess;
}

/**
 * Set an existing collection to be public
 *
 * @param  integer  $collection   ID of collection
 *
 * @return boolean
 */
function collection_set_public($collection)
{
    if (is_numeric($collection)) {
        $sql = "UPDATE collection SET `type` = " . COLLECTION_TYPE_PUBLIC . " WHERE ref = ?";
        ps_query($sql, array("i",$collection));
        return true;
    } else {
        return false;
    }
}

/**
 * Remove all resources from a collection
 *
 * @param  integer $ref The collection in question
 * @return void
 */
function remove_all_resources_from_collection($ref)
{

    $collection_type = ps_value("select type value from collection where ref=?", array("i",$ref), "");

    if ($collection_type != COLLECTION_TYPE_SELECTION) {
        $removed_resources = ps_array("SELECT resource AS value FROM collection_resource WHERE collection = ?", array("i",$ref));
        collection_log($ref, LOG_CODE_COLLECTION_REMOVED_ALL_RESOURCES, 0);

        foreach ($removed_resources as $removed_resource_id) {
            collection_log($ref, LOG_CODE_COLLECTION_REMOVED_RESOURCE, $removed_resource_id, ' - Removed all resources from collection ID ' . $ref);
        }
    }

    ps_query("DELETE FROM collection_resource WHERE collection = ?", array("i",$ref));
    ps_query("DELETE FROM external_access_keys WHERE collection = ? AND upload!=1", array("i",$ref));
    if ($collection_type === COLLECTION_TYPE_FEATURED) {
        clear_featured_collection_cache();
    }
}

/**
 * Retrieve promoted collections to be displayed on the home page.
 *
 * This function fetches public collections that are marked for publishing to the home page.
 * It returns an array of collection data, including metadata and thumbnail information for the
 * home page image if one is assigned.
 *
 * @return array An array of associative arrays representing each promoted collection, with keys:
 *               - 'ref' (int): The unique identifier for the collection.
 *               - 'type' (int): The type identifier for the collection.
 *               - 'name' (string): The name of the collection.
 *               - 'home_page_publish' (int): Indicates if the collection is published on the home page.
 *               - 'home_page_text' (string): Display text for the collection for the home page.
 *               - 'home_page_image' (int): Resource ID for the image displayed on the home page.
 *               - 'thumb_height' (int): Thumbnail height of the associated image.
 *               - 'thumb_width' (int): Thumbnail width of the associated image.
 *               - 'resource_type' (int): The type of the associated resource.
 *               - 'file_extension' (string): File extension of the associated resource.
 */
function get_home_page_promoted_collections()
{
    global $COLLECTION_PUBLIC_TYPES;
    $public_types = ps_param_insert(count($COLLECTION_PUBLIC_TYPES));
    return ps_query(
        "SELECT c.ref, c.type, c.name, c.home_page_publish, c.home_page_text,
                r.ref AS home_page_image, r.thumb_height, r.thumb_width, r.resource_type, r.file_extension
           FROM collection c
      LEFT JOIN collection_resource cr ON cr.collection = c.ref AND cr.resource = c.home_page_image
      LEFT JOIN resource r ON r.ref = cr.resource
          WHERE c.type IN ({$public_types}) AND c.home_page_publish = 1
       ORDER BY c.ref DESC",
        ps_param_fill($COLLECTION_PUBLIC_TYPES, 'i')
    );
}

/**
 * Resolve the preview of a promoted collection member for the current home page viewer.
 *
 * @param array $collection Row returned by get_home_page_promoted_collections().
 * @return array|null Preview URL, title and placeholder data, or null if unavailable.
 */
function promoted_collection_preview(array $collection): ?array
{
    global $view_title_field;

    $ref = (int) $collection['home_page_image'];
    if ($ref <= 0) {
        return null;
    }
    $access = get_resource_access($ref);
    if (
        $access >= RESOURCE_ACCESS_CONFIDENTIAL
        || !resource_download_allowed($ref, 'pre', $collection['resource_type'])
    ) {
        return null;
    }
    $watermarked = resource_watermark_required($ref, 'home');
    if (!is_file(get_resource_path($ref, true, 'pre', false, 'jpg', true, 1, $watermarked))) {
        return null;
    }

    $resource = get_resource_data($ref);
    return [
        'url' => get_resource_path($ref, false, 'pre', false, 'jpg', true, 1, $watermarked),
        'title' => resource_metadata_field_visible((int) $view_title_field, $access)
            ? ($resource['field' . $view_title_field] ?? '')
            : '',
        'resource' => $resource,
    ];
}

/**
 * Return an array of distinct archive/workflow states for resources in $collection
 *
 * @param  integer $collection
 * @return array
 */
function is_collection_approved($collection)
{
    if (is_array($collection)) {
        $result = $collection;
    } else {
        $result = do_search("!collection" . $collection, "", "relevance", 0, -1, "desc", false, "", false, "");
    }
    if (!is_array($result) || count($result) == 0) {
        return true;
    }

        $collectionstates = array();
        global $collection_allow_not_approved_share;
    for ($n = 0; $n < count($result); $n++) {
        $archivestatus = $result[$n]["archive"];
        if ($archivestatus < 0 && !$collection_allow_not_approved_share) {
            return false;
        }
        $collectionstates[] = $archivestatus;
    }
        return array_unique($collectionstates);
}

/**
 * Update an existing external access share
 *
 * @param  string $key          External access key
 * @param  int $access          Share access level
 * @param  string $expires      Share expiration date
 * @param  int $group           ID of usergroup that share will emulate permissions for
 * @param  string $sharepwd     Share password
 * @param  array $shareopts     Array of additional share options
 *                              "collection"    - int   collection ID
 *                              "upload"        - bool  Set to true if share is an upload link (no visibility of existing resources)
 *
 * @return boolean
 */
function edit_collection_external_access($key, $access = -1, $expires = "", $group = "", $sharepwd = "", $shareopts = array())
{
    global $usergroup, $scramble_key, $lang;

    // Reuse the manager's owner, administrator and non-expiring share permission rules.
    $shares = $key === '' ? [] : get_external_shares([
        'access_key' => $key,
        'share_collection' => $shareopts['collection'] ?? null,
        'share_type' => !empty($shareopts['upload']) ? 1 : -1,
    ]);
    if (
        !$shares
        || !is_positive_int_loose($shares[0]['collection'])
        || (
            $GLOBALS['share_password_required']
            && (trim($sharepwd) === '' || ($sharepwd === '(unchanged)' && empty($shares[0]['password_hash'])))
        )
    ) {
        return false;
    }

    if (empty($shareopts['upload'])) {
        $shared_resources = ps_array(
            'SELECT DISTINCT resource AS value FROM external_access_keys WHERE access_key = ?',
            ['s', $key]
        );
        foreach ($shared_resources as $resource) {
            if ($resource !== null && !can_share_resource_access_level((int) $resource, (int) $access)) {
                return false;
            }
        }
    }

    if (
        (!isset($shareopts['upload']) || !$shareopts['upload'] )
        && ($group == "" || !checkperm("x"))
    ) {
            // Default to sharing with the permission of the current usergroup if not specified OR no access to alternative group selection.
            $group = $usergroup;
    }
    // Ensure these are escaped as required here
    $setvals = array(
        "access"    => (int)$access,
        "usergroup" => (int)$group,
        );
    if (isset($shareopts['upload']) && $shareopts['upload']) {
        $setvals['upload'] = 1;
    }
    if ($expires != "") {
        $expires = date_format(date_create($expires), 'Y-m-d') . ' 23:59:59';
        $setvals["expires"] = $expires;
    } else {
        $setvals["expires"] = null;
    }
    if ($sharepwd != "(unchanged)") {
        $setvals["password_hash"] = ($sharepwd == "") ? "" : hash('sha256', $key . $sharepwd . $scramble_key);
    }
    $setsql = "";
    $params = [];
    foreach ($setvals as $setkey => $setval) {
        $setsql .= $setsql == "" ? "" : ",";
        $setsql .= $setkey . "= ?";
        $params = array_merge($params, ['s', $setval]);
    }
    $setsql .= ', date = now()';
    $params = array_merge($params, ['s', $key]);
    $condition = '';
    if (isset($shareopts['collection'])) {
        $condition = ' AND collection = ?';
        $params = array_merge($params, ['i', $shareopts['collection']]);
    }

    ps_query(
        "UPDATE external_access_keys
                  SET " . $setsql . "
                WHERE access_key= ?" . $condition,
        $params
    );
    hook("edit_collection_external_access", "", array($key,$access,$expires,$group,$sharepwd, $shareopts));
    if (isset($shareopts['collection'])) {
        $lognotes = array("access_key" => $key);
        foreach ($setvals as $column => $value) {
            if ($column == "password_hash") {
                $lognotes[] = trim($value) != "" ? "password=TRUE" : "";
            } else {
                $lognotes[] = $column . "=" .  $value;
            }
        }
        collection_log($shareopts['collection'], LOG_CODE_COLLECTION_EDIT_UPLOAD_SHARE, null, "(" . implode(",", $lognotes) . ")");
    }

    return true;
}

/**
 * Hide or show a selectable collection in My Collections. Anonymous choices
 * last only for this browser session and never change the shared account.
 *
 * @param  integer $colref
 * @param  boolean $show    Show or hide?
 * @param  integer $user
 * @return bool
 */
function show_hide_collection($colref, $show = true, $user = "")
{
    global $userref, $hidden_collections, $anonymous_login;

    if (!is_positive_int_loose($colref) || checkperm('b') || !collection_selectable($colref)) {
        return false;
    }

    $colref = (int) $colref;
    $current = $user == '' || $user == $userref;
    if ($current) {
        $hidden = $hidden_collections;
    } else {
        if (is_anonymous_user() || !is_positive_int_loose($user) || !checkperm('u')) {
            return false;
        }
        $target = get_user($user);
        if (!$target || $target['username'] === $anonymous_login || !checkperm_user_edit($target)) {
            return false;
        }
        $hidden = parse_csv_to_list_of_type((string) $target['hidden_collections'], 'is_positive_int_loose');
    }

    if ($show) {
        $hidden = array_diff($hidden, [$colref]);
    } elseif (!in_array($colref, $hidden)) {
        $hidden[] = $colref;
    }

    $value = implode(',', $hidden);
    if (is_anonymous_user()) {
        // Keep the encoded session cookie below the browser's per-cookie size limit.
        if (strlen(urlencode($value)) > 3800) {
            return false;
        }
        rs_setcookie('rs_hidden_collections', $value);
    } else {
        $target_ref = $current ? $userref : (int) $user;
        ps_query('UPDATE user SET hidden_collections = ? WHERE ref = ?', ['s', $value, 'i', $target_ref]);
        unset($GLOBALS['udata_cache'][$target_ref]);
    }
    if ($current) {
        $hidden_collections = $hidden;
    }
    return true;
}

/**
 * Get an array of collection IDs for the specified ResourceSpace session and user
 *
 * @param  string  $rs_session  Session id - as obtained by get_rs_session_id()
 * @param  integer $userref     User ID
 * @param  boolean $create      Create new collection?
 *
 * @return array Array of collection IDs for the specified sesssion
 */
function get_session_collections($rs_session, $userref = "", $create = false)
{
    $extrasql = "";
    $params = array("s",$rs_session);
    if ($userref != "") {
        $extrasql = "AND user=?";
        $params[] = "i";
        $params[] = $userref;
    } else {
        $userref = 'NULL';
    }
    $collectionrefs = ps_array("SELECT ref value FROM collection WHERE session_id=? AND type IN ('" . COLLECTION_TYPE_STANDARD . "','" . COLLECTION_TYPE_UPLOAD . "','" . COLLECTION_TYPE_SHARE_UPLOAD . "') " . $extrasql, $params, "");
    if (count($collectionrefs) < 1 && $create) {
        if (upload_share_active()) {
            $collectionrefs[0] = create_collection($userref, "New uploads", 0, 1, 0, false, array("type" => 5)); # Do not translate this string!
        } else {
            $collectionrefs[0] = create_collection($userref, "Default Collection", 0, 1); # Do not translate this string!
        }
    }
    return $collectionrefs;
}

/**
 * Update collection to belong to a new user
 *
 * @param  integer $collection  Collection ID
 * @param  integer $newuser     User ID to assign collection to
 *
 * @return boolean success|failure
 */
function update_collection_user($collection, $newuser)
{
    if (!collection_writeable($collection)) {
        debug("FAILED TO CHANGE COLLECTION USER " . $collection);
        return false;
    }

    ps_query("UPDATE collection SET user=? WHERE ref=?", array("i",$newuser,"i",$collection));
    return true;
}

/**
* Helper function for render_actions(). Compiles actions that are normally valid for collections
*
* @param array   $collection_data  Collection data
* @param boolean $top_actions      Set to true if actions are to be rendered in the search filter bar (above results)
* @param array   $resource_data    Resource data
*
* @return array
*/
function compile_collection_actions(array $collection_data, $top_actions, $resource_data = array())
{
    global $baseurl_short, $lang, $k, $userrequestmode, $use_zip_extension, $collection_download, $archiver_path,
           $manage_collections_share_link, $allow_share, $enable_collection_copy,
           $manage_collections_remove_link, $userref, $collection_purge, $result,
           $order_by, $sort, $archive, $contact_sheet_link_on_collection_bar,
           $show_searchitemsdiskusage, $emptycollection, $count_result,
           $download_usage, $home_dash, $top_nav_upload_type, $pagename, $offset, $col_order_by, $find, $default_sort,
           $default_collection_sort, $restricted_share, $hidden_collections, $internal_share_access, $search,
           $usercollection, $disable_geocoding, $collection_download_settings, $contact_sheet, $pagename,$upload_then_edit, $enable_related_resources,$list, $enable_themes,
           $system_read_only, $USER_SELECTION_COLLECTION;

    $is_selection_collection = isset($collection_data['ref']) && $collection_data['ref'] == $USER_SELECTION_COLLECTION;

    #This is to properly render the actions drop down in the themes page
    if (isset($collection_data['ref']) && $pagename != "collections") {
        if (!is_array($result)) {
            $result = get_collection_resources_with_data($collection_data['ref']);
        }

        if (!$top_actions && ('' == $k || $internal_share_access) && is_null($list)) {
            $list = get_user_collections($userref);
        }

        $count_result = $is_selection_collection && $top_actions && isset($collection_data['c'])
            ? $collection_data['c']
            : count($result);
    }

    if (isset($search) && substr($search, 0, 11) == '!collection' && ($k == '' || $internal_share_access)) {
        # Extract the collection number - this bit of code might be useful as a function
        $search_collection = explode(' ', $search);
        $search_collection = str_replace('!collection', '', $search_collection[0]);
        $search_collection = explode(',', $search_collection); // just get the number
        $search_collection = $search_collection[0];
    }

    // Collection bar actions should always be a special search !collection[ID] (exceptions might arise but most of the
    // time it should be handled using the special search). If top actions then search may include additional refinement inside the collection

    if (isset($collection_data['ref']) && !$top_actions) {
        $search = "!collection{$collection_data['ref']}";
    }

    $urlparams = array(
        "search"      =>  $search,
        "collection"  =>  (isset($collection_data['ref']) ? $collection_data['ref'] : ""),
        "ref"         =>  (isset($collection_data['ref']) ? $collection_data['ref'] : ""),
        "restypes"    =>  isset($_COOKIE['restypes']) ? $_COOKIE['restypes'] : "",
        "order_by"    =>  $order_by,
        "col_order_by" =>  $col_order_by,
        "sort"        =>  $sort,
        "offset"      =>  $offset,
        "find"        =>  $find,
        "k"           =>  $k);

    $options = array();
    $o = 0;

    if (empty($collection_data)) {
        return $options;
    }

    if (empty($order_by)) {
        $order_by = $default_collection_sort;
    }

    // Check minimum access if we have all the data (i.e. not padded for search display), if not then render anyway and access will be checked on target page
    $lastresource = end($resource_data);
    if ($pagename == 'collection_manage') {
        $min_access = collection_min_access($collection_data['ref']);
    } elseif (isset($lastresource["ref"])) {
        $min_access = collection_min_access($resource_data);
    } else {
        $min_access = 0;
    }

    // View all resources
    if (
        !$top_actions // View all resources makes sense only from collection bar context
        && (
            ($k == "" || $internal_share_access)
            && (isset($collection_data["c"]) && $collection_data["c"] > 0)
            || (is_array($result) && count($result) > 0)
        )
    ) {
        $tempurlparams = array(
            'sort' => 'ASC',
            'search' => (isset($collection_data['ref']) ? "!collection{$collection_data['ref']}" : $search),
        );

        $data_attribute['url'] = generateURL($baseurl_short . "pages/search.php", $urlparams, $tempurlparams);
        $options[$o]['value'] = 'view_all_resources_in_collection';
        $options[$o]['label'] = $lang['view_all_resources'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_RESOURCE;
        $options[$o]['order_by'] = 10;
        $o++;
    }

    // Download option
    if (
        $min_access == 0
        && $collection_download
        && $count_result > 0
        && ($use_zip_extension || isset($archiver_path, $collection_download_settings))
    ) {
        $download_page = $download_usage ? 'pages/download_usage.php' : 'pages/collection_download.php';
        $download_url = generateURL($baseurl_short . $download_page, $urlparams);
        $data_attribute['url'] = generateURL($baseurl_short . 'pages/terms.php', $urlparams, ['url' => $download_url]);
        $options[$o]['value'] = 'download_collection';
        $options[$o]['label'] = $lang['action-download'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_RESOURCE;
        $options[$o]['order_by'] = 20;
        $o++;
    }

    // Upload to collection
    if (allow_upload_to_collection($collection_data)) {
        if ($upload_then_edit) {
            $data_attribute['url'] = generateURL(
                $baseurl_short . "pages/upload_batch.php", 
                [
                    "collection_add" => $collection_data['ref'], 
                    "entercolname"   => $collection_data['name']
                ]
            );
        } else {
            $data_attribute['url'] = generateURL(
                $baseurl_short . "pages/edit.php", 
                [
                    "uploader"       => $top_nav_upload_type,
                    "ref"            => -$userref,
                    "collection_add" => $collection_data['ref'],
                    "entercolname"   => $collection_data['name']
                ]
            );
        }

        $options[$o]['value'] = 'upload_collection';
        $options[$o]['label'] = $lang['action-upload-to-collection'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_RESOURCE;
        $options[$o]['order_by'] = 30;
        $o++;
    }

     // Remove all resources from collection
    if (!checkperm("b") && 0 < $count_result && ($k == "" || $internal_share_access) && isset($emptycollection) && !$system_read_only && collection_writeable($collection_data['ref'])) {
        $data_attribute['url'] = generateURL($baseurl_short . 'pages/collections.php', $urlparams);
        $options[$o]['value']     = 'empty_collection';
        $options[$o]['label']     = $lang['emptycollection'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category']  = ACTIONGROUP_RESOURCE;
        $options[$o]['order_by'] = 50;
        $o++;
    }

    if (!collection_is_research_request($collection_data['ref']) || !checkperm('r')) {
        if (
            checkperm('s')
            && isset($collection_data['request_feedback'])
            && $collection_data['request_feedback']
        ) {
            // Collection feedback
                $data_attribute['url'] = sprintf(
                    '%spages/collection_feedback.php?collection=%s&k=%s',
                    $baseurl_short,
                    urlencode($collection_data['ref']),
                    urlencode($k)
                );
                $options[$o]['value'] = 'collection_feedback';
                $options[$o]['label'] = $lang['sendfeedback'];
                $options[$o]['data_attr'] = $data_attribute;
                $options[$o]['category'] = ACTIONGROUP_RESOURCE;
                $options[$o]['order_by'] = 70;
                $o++;
        }
    } else {
        $research = ps_value('SELECT ref value FROM research_request WHERE collection=?', array("i",$collection_data['ref']), 0);

        // Manage research requests
        $data_attribute['url'] = generateURL($baseurl_short . "pages/team/team_research.php", $urlparams);
        $options[$o]['value'] = 'manage_research_requests';
        $options[$o]['label'] = $lang['manageresearchrequests'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_RESEARCH;
        $options[$o]['order_by'] = 80;
        $o++;

        // Edit research requests
        $data_attribute['url'] = generateURL($baseurl_short . "pages/team/team_research_edit.php", $urlparams, array("ref" => $research));
        $options[$o]['value'] = 'edit_research_requests';
        $options[$o]['label'] = $lang['editresearchrequests'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_RESEARCH;
        $options[$o]['order_by'] = 90;
        $o++;
    }

    // Select collection option - not for collection bar
    if (
        $pagename != 'collections' && ($k == '' || $internal_share_access) && !checkperm('b')
        && ($pagename == 'load_actions' || $pagename == 'themes' || $pagename === 'collection_manage' || $pagename === 'resource_collection_list' || $top_actions)
        && ((isset($search_collection) && isset($usercollection) && $search_collection != $usercollection) || !isset($search_collection))
        && collection_readable($collection_data['ref'])
    ) {
        $options[$o]['value'] = 'select_collection';
        $options[$o]['label'] = $lang['selectcollection'];
        $options[$o]['category'] = ACTIONGROUP_COLLECTION;
        $options[$o]['order_by'] = 100;
        $o++;
    }

    // Copy resources from another collection. Must be in top actions or have more than one collection available if on collections.php
    if (
        !checkperm('b')
        && ($k == '' || $internal_share_access)
        && collection_readable($collection_data['ref'])
        && ($top_actions || (is_array($list) && count($list) > 1))
        && $enable_collection_copy
    ) {
        $data_attribute['url'] = generateURL($baseurl_short . "pages/collection_copy_resources.php", array("ref" => $collection_data['ref']));
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['value'] = 'copy_collection';
        $options[$o]['label'] = $lang['copyfromcollection'];
        $options[$o]['category'] = ACTIONGROUP_RESOURCE;
        $options[$o]['order_by'] = 105;
        $o++;
    }

    // Edit Collection
    if ((($userref == $collection_data['user'] && !in_array($collection_data['type'], [COLLECTION_TYPE_REQUEST,COLLECTION_TYPE_SELECTION])) || (checkperm('h')))  && ($k == '' || $internal_share_access) && !$system_read_only) {
        $data_attribute['url'] = generateURL($baseurl_short . "pages/collection_edit.php", $urlparams);
        $options[$o]['value'] = 'edit_collection';
        $options[$o]['label'] = $lang['editcollection'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_EDIT;
        $options[$o]['order_by'] = 110;
        $o++;
    }

    if (isset($lastresource["ref"])) {
        // Work this out based on resource data
        $allow_multi_edit = allow_multi_edit($resource_data, $collection_data['ref']);
    } else {
        // Padded result set. It is too expensive to work this out every time for large result sets,
        // Show edit actions for logged in users and access will be checked once action has been selected.
        $allow_multi_edit = $k == "";
    }

    // Edit all
    # If this collection is (fully) editable, then display an edit all link
    if (
        ( $k == "" || $internal_share_access )
        && $count_result > 0
        && $allow_multi_edit
    ) {
            $extra_params = array(
                'editsearchresults' => 'true',
            );

            $data_attribute['url'] = generateURL($baseurl_short . "pages/edit.php", $urlparams, $extra_params);
            $options[$o]['value'] = 'edit_all_in_collection';
            $options[$o]['label'] = $lang['edit_all_resources'];
            $options[$o]['data_attr'] = $data_attribute;
            $options[$o]['category'] = ACTIONGROUP_EDIT;
            $options[$o]['order_by'] = 120;
            $o++;
    }

    if (
        ($k === '' || $internal_share_access)
        && !$system_read_only
        && $count_result > 0
        && ($is_selection_collection && $top_actions && isset($collection_data['c'])
            ? $count_result
            : get_collection_resources($collection_data['ref'], count_only: true)) <= collection_sheet_resource_limit()
    ) {
        $allow_sheet_edit = $allow_multi_edit || count($resource_data) !== $count_result
            || !isset($lastresource['ref']);
        foreach ($resource_data as $candidate) {
            if (
                $allow_sheet_edit
                || (isset($candidate['resource_type'], $candidate['ref'], $candidate['archive'])
                    && collection_sheet_resource_editable($candidate))
            ) {
                $allow_sheet_edit = true;
                break;
            }
        }
        if ($allow_sheet_edit) {
            $data_attribute['url'] = generateURL(
                $baseurl_short . 'pages/collection_sheet.php',
                ['ref' => $collection_data['ref']]
            );
            $options[$o]['value'] = 'edit_collection_as_sheet';
            $options[$o]['label'] = $lang['edit_as_sheet'];
            $options[$o]['data_attr'] = $data_attribute;
            $options[$o]['category'] = ACTIONGROUP_EDIT;
            $options[$o]['order_by'] = 125;
            $o++;
        }
    }

    // Edit Previews
    if (($k == "" || $internal_share_access) && $count_result > 0 && !(checkperm('F*')) && ($userref == $collection_data['user'] || $collection_data['allow_changes'] == 1 || checkperm('h')) && $allow_multi_edit) {
        $main_pages   = array('search', 'collection_manage', 'collection_public', 'themes');
        $back_to_page = (in_array($pagename, $main_pages) ? escape($pagename) : '');
        $data_attribute['url'] = generateURL($baseurl_short . "pages/collection_edit_previews.php", $urlparams, array("backto" => $back_to_page));
        $options[$o]['value']     = 'edit_previews';
        $options[$o]['label']     = $lang['editcollectionresources'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category']  = ACTIONGROUP_EDIT;
        $options[$o]['order_by']  = 130;
        $o++;
    }

    // Share
    if (allow_collection_share($collection_data)) {
        $data_attribute['url'] = generateURL($baseurl_short . "pages/collection_share.php", $urlparams);
        $options[$o]['value'] = 'share_collection';
        $options[$o]['label'] = $lang['share'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_SHARE;
        $options[$o]['order_by']  = 140;
        $o++;
    }

    // Share external link to upload to collection, not permitted if already externally shared for view access
    $eakeys = get_external_shares(array("share_collection" => $collection_data['ref'],"share_type" => 0));
    if (can_share_upload_link($collection_data) && count($eakeys) == 0) {
        $data_attribute['url'] = generateURL($baseurl_short . "pages/share_upload.php", array(), array("share_collection" => $collection_data['ref']));
        $options[$o]['value'] = 'share_upload';
        $options[$o]['label'] = $lang['action-share-upload-link'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_SHARE;
        $options[$o]['order_by'] = 30;
        $o++;
    }

    // Home_dash is on, AND NOT Anonymous use, AND (Dash tile user (NOT with a managed dash) || Dash Tile Admin)
    if (!$top_actions && $home_dash && ($k == '' || $internal_share_access) && checkPermission_dashcreate() && !$system_read_only && !in_array($collection_data['type'], [COLLECTION_TYPE_REQUEST,COLLECTION_TYPE_SELECTION])) {
        $is_smart_featured_collection = (isset($collection_data["smart"]) ? (bool) $collection_data["smart"] : false);
        $is_featured_collection_category = (is_featured_collection_category($collection_data) || is_featured_collection_category_by_children($collection_data["ref"]));
        $is_featured_collection = (!$is_featured_collection_category && !$is_smart_featured_collection);

        $tileparams = array(
                'create'            => 'true',
                'tltype'            => 'srch',
                'tlstyle'           => 'thmbs',
                'promoted_resource' => 'true',
                'freetext'          => 'true',
                'all_users'         => '1',
                'title'             => $collection_data["name"],
        );

        if ($is_featured_collection) {
            $tileparams['tltype'] = 'srch';
            $tileparams['link']   = generateURL($baseurl_short . 'pages/search.php', array('search' => '!collection' . $collection_data['ref']));
        } else {
            $tileparams['tltype'] = 'fcthm';
            $tileparams['link']   = generateURL($baseurl_short . 'pages/collections_featured.php', array('parent' => $collection_data['ref']));
        }

        $data_attribute['url'] = generateURL($baseurl_short . "pages/dash_tile.php", $urlparams, $tileparams);

        $options[$o]['value'] = 'save_collection_to_dash';
        $options[$o]['label'] = $lang['createnewdashtile'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_SHARE;
        $options[$o]['order_by']  = 150;
        $o++;
    }

    // Add option to publish as featured collection
    if ($enable_themes && ($k == '' || $internal_share_access) && checkperm("h") && !in_array($collection_data['type'], [COLLECTION_TYPE_REQUEST,COLLECTION_TYPE_SELECTION]) && $collection_data["cant_delete"] != 1) {
        $data_attribute['url'] = generateURL($baseurl_short . "pages/collection_set_category.php", $urlparams);
        $options[$o]['value'] = 'collection_set_category';
        $options[$o]['label'] = $lang['collection_set_theme_category'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_SHARE;
        $options[$o]['order_by'] = 160;
        $o++;
    }

    // Request all
    if ($count_result > 0 && checkperm("q")) {
        # Ability to request a whole collection

        # This option should only be rendered if at least one of the resources is not downloadable

        $data_attribute['url'] = generateURL($baseurl_short . "pages/collection_request.php", $urlparams);
        $options[$o]['value'] = 'request_all';
        $options[$o]['label'] = $lang['requestall'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_RESOURCE;
        $options[$o]['order_by']  = 170;
        $o++;
    }

    // Contact Sheet
    if (0 < $count_result && ($k == "" || $internal_share_access) && $contact_sheet && ($contact_sheet_link_on_collection_bar)) {
        $data_attribute['url'] = generateURL($baseurl_short . "pages/contactsheet_settings.php", $urlparams);
        $options[$o]['value'] = 'contact_sheet';
        $options[$o]['label'] = $lang['contactsheet'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_ADVANCED;
        $options[$o]['order_by']  = 190;
        $o++;
    }

    // Remove
    if (
        ($k == "" || $internal_share_access)
        && $manage_collections_remove_link
        && $userref != $collection_data['user']
        && !checkperm('b')
        && collection_readable($collection_data['ref'])
    ) {
        $options[$o]['value'] = 'remove_collection';
        $options[$o]['label'] = $lang['action-remove'];
        $options[$o]['category'] = ACTIONGROUP_COLLECTION;
        $options[$o]['order_by']  = 200;
        $o++;
    }

    // Delete
    if (($k == "" || $internal_share_access) && (($userref == $collection_data['user']) || checkperm('h')) && ($collection_data['cant_delete'] == 0) && $collection_data['type'] != COLLECTION_TYPE_REQUEST) {
        $options[$o]['value'] = 'delete_collection';
        $options[$o]['label'] = $lang['action-deletecollection'];
        $options[$o]['category'] = ACTIONGROUP_EDIT;
        $options[$o]['order_by']  = 210;
        $o++;
    }

    // Collection Purge
    if (isset($collections) && can_purge_collection($collection_data, $userref, $k)) {
        $options[$o]['value'] = 'purge_collection';
        $options[$o]['label'] = $lang['purgeanddelete'];
        $options[$o]['category'] = ACTIONGROUP_EDIT;
        $options[$o]['order_by']  = 220;
        $o++;
    }

    // Collection log
    if (can_view_collection_log($collection_data)) {
        $data_attribute['url'] = generateURL($baseurl_short . "pages/collection_log.php", $urlparams);
        $options[$o]['value'] = 'collection_log';
        $options[$o]['label'] = $lang['action-log'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category'] = ACTIONGROUP_ADVANCED;
        $options[$o]['order_by']  = 230;
        $o++;
    }

    // Delete all
    // Note: functionality moved from edit collection page
    if (
        ($k == "" || $internal_share_access)
        && (!$top_actions || $is_selection_collection)
        && ((is_array($result) && count($result) != 0) || $count_result != 0)
        && collection_writeable($collection_data['ref'])
        && $allow_multi_edit
        && !checkperm('D')
    ) {
        $options[$o]['value'] = 'delete_all_in_collection';
        $options[$o]['label'] = $lang['deleteallresourcesfromcollection'];
        $options[$o]['category'] = ACTIONGROUP_EDIT;
        $options[$o]['order_by']  = 240;
        $o++;
    }

    // Show disk usage
    if (($k == "" || $internal_share_access) && (checkperm('a') || checkperm('v')) && !$top_actions && $show_searchitemsdiskusage && 0 < $count_result) {
        $data_attribute['url'] = generateURL($baseurl_short . "pages/search_disk_usage.php", $urlparams);
        $options[$o]['value'] = 'search_items_disk_usage';
        $options[$o]['label'] = $lang['collection_disk_usage'];
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category']  = ACTIONGROUP_ADVANCED;
        $options[$o]['order_by']  = 250;
        $o++;
    }

    // CSV export of collection metadata
    if (
        0 < $count_result
        && !$top_actions
        && ($k == '' || $internal_share_access)
        && collection_readable($collection_data['ref'])
    ) {
        $options[$o]['value']            = 'csv_export_results_metadata';
        $options[$o]['label']            = $lang['csvExportResultsMetadata'];
        $data_attribute['url'] = generateURL($baseurl_short . "pages/csv_export_results_metadata.php", $urlparams, array('count' => $count_result));
        $options[$o]['data_attr'] = $data_attribute;
        $options[$o]['category']  = ACTIONGROUP_ADVANCED;
        $options[$o]['order_by']  = 260;
        $o++;

        if (!checkperm('b') && !$system_read_only) {
            // Hide Collection
            $user_mycollection = ps_value("select ref value from collection where user=? and name='Default Collection' order by ref limit 1", array("i",$userref), "");
            // check that this collection is not hidden. use first in alphabetical order otherwise
            if (in_array($user_mycollection, $hidden_collections)) {
                $sql = "select ref value from collection where user=?";
                $params = array("i",$userref);
                if (count($hidden_collections) > 0) {
                    $sql .= " and ref not in(" . ps_param_insert(count($hidden_collections)) . ")";
                    $params = array_merge($params, ps_param_fill($hidden_collections, "i"));
                }
                $user_mycollection = ps_value($sql . " order by ref limit 1", $params, "");
            }
            $extra_tag_attributes = sprintf(
                '
                    data-mycol="%s"
                ',
                urlencode($user_mycollection)
            );

            if ($pagename != "load_actions") {
                $options[$o]['value'] = 'hide_collection';
                $options[$o]['label'] = $lang['hide_collection'];
                $options[$o]['extra_tag_attributes'] = $extra_tag_attributes;
                $options[$o]['category']  = ACTIONGROUP_ADVANCED;
                $options[$o]['order_by']  = 270;
                $o++;
            }
        }
    }


    // Relate / Unrelate all resources
    if ($enable_related_resources && $allow_multi_edit && 0 < $count_result) {
        $options[$o]['value'] = 'relate_all';
        $options[$o]['label'] = $lang['relateallresources'];
        $options[$o]['category']  = ACTIONGROUP_ADVANCED;
        $options[$o]['order_by']  = 280;
        $o++;

        $options[$o]['value'] = 'unrelate_all';
        $options[$o]['label'] = $lang['unrelateallresources'];
        $options[$o]['category']  = ACTIONGROUP_ADVANCED;
        $options[$o]['order_by']  = 290;
        $o++;
    }

    // Annotations PDF
    if ($count_result > 0 && canSeeAnnotationsFields() !== []) {
        $options[$o]['value'] = 'annotations_pdf';
        $options[$o]['label'] = $lang['annotate_pdf_sheet_tool'];
        $options[$o]['data_attr'] = [
            'url' => generateURL("{$baseurl_short}pages/annotate_pdf_config.php", $urlparams)
        ];
        $options[$o]['category'] = ACTIONGROUP_ADVANCED;
        $options[$o]['order_by']  = 300;
        $o++;
    }

    // Add extra collection actions and manipulate existing actions through plugins
    if (!$top_actions) {
        $options = add_watch_search_action($options) ?: $options;
    }
    $options = add_workflow_collection_actions($top_actions, $options, $collection_data, $urlparams) ?: $options;
    $options = add_transform_action($top_actions, $options, $collection_data, $urlparams) ?? $options;
    $modified_options = hook('render_actions_add_collection_option', '', array($top_actions,$options,$collection_data, $urlparams));
    if (is_array($modified_options) && !empty($modified_options)) {
        $options = $modified_options;
    }

    return $options;
}

/**
* Make a filename unique by appending a dupe-string.
*
* @param array $base_values
* @param string $filename
* @param string $dupe_string
* @param string $extension
* @param int|null $dupe_increment First suffix to test
* @param array|null $index Optional filename to next suffix map for an append-only list.
*
* @return string Unique filename
*/
function makeFilenameUnique(
    $base_values,
    $filename,
    $dupe_string,
    $extension,
    $dupe_increment = null,
    ?array &$index = null
) {
    $base = $filename . '.' . $extension;
    $suffix = $dupe_increment ?? $index[$base] ?? 0;
    do {
        $candidate = $filename . ($suffix ? $dupe_string . $suffix : '') . '.' . $extension;
        $suffix++;
    } while ($index === null ? in_array($candidate, $base_values) : isset($index[$candidate]));

    if ($index !== null) {
        $index[$base] = $suffix;
    }
    return $candidate;
}

/**
* Render the new featured collection form
*
* @param int $parent Featured collection parent. Use zero for root featured collection category
*
* @return void
*/
function new_featured_collection_form(int $parent)
{
    global $baseurl_short, $lang;

    if (!checkperm('h') || !can_create_collections()) {
        http_response_code(401);
        exit($lang['error-permissiondenied']);
    }

    $form_action = "{$baseurl_short}pages/collection_manage.php";
    ?>
    <div class="BasicsBox">
        <h1><?php echo escape($lang["createnewcollection"]); ?></h1>
        <form name="new_collection_form" id="new_collection_form" class="modalform"
              method="POST" action="<?php echo $form_action; ?>" onsubmit="return CentralSpacePost(this, true);">
            <?php generateFormToken("new_collection_form"); ?>
            <input type="hidden" name="call_to_action_tile" value="true"></input>
            <input type="hidden" name="parent" value="<?php echo $parent; ?>"></input>
            <div class="Question">
                <label for="newcollection" ><?php echo escape($lang["collectionname"]); ?></label>
                <input type="text" name="name" id="newcollection" maxlength="100" required="true"></input>
                <div class="clearleft"></div>
            </div>
            <div class="QuestionSubmit" >
                <input type="submit" name="create" value="<?php echo escape($lang["create"]); ?>"></input>
                <div class="clearleft"></div>
            </div>
        </form>
    </div>
    <?php
}

/**
* Get a themes array
*
* @param int $levels    Number of levels to parse from request
*
* @return array         Array containing names of themes matching the syntax used in the collection table i.e. theme, theme2, theme3
*/
function GetThemesFromRequest($levels)
{
    $themes = array();
    for ($n = 0; $n <= $levels; $n++) {
        $themeindex = ($n == 0 ? "" : $n);
        $themename = getval("theme$themeindex", "");
        if ($themename != "") {
            $themes[] = $themename;
        }
        // Legacy inconsistency when naming themes params. Sometimes the root theme was also named theme1. We check if theme
        // is found, but if not, we just go to theme1 rather than break.
        elseif (!($themeindex == 0 && $themename == "")) {
            break;
        }
    }
    return $themes;
}

/**
 * @param array     $dl_data            Array of collection download data from process_collection_download()
 *                                      (passed by reference so can be added to)
 * @param string    $filename           Filename (passed by reference)
 * @param int       $ref                Resource ID
 * @param string    $pextension         File extension
 * @param string    $p                  Path to download file = passed by reference as may be replaced with a copy file
 * @param bool      $copy               Copy the file from filestore rather than renaming?
 * 
 */
function collection_download_use_original_filenames_when_downloading (
    array &$dl_data,
    string &$filename,
    int $ref,
    string $pextension,
    string &$p,
    bool $copy
): void {
    if (trim($filename) === '') {
        return;
    }

    # Only perform the copy if an original filename is set.

    # now you've got original filename, but it may have an extension in a different letter case.
    # The system needs to replace the extension to change it to jpg if necessary, but if the original file
    # is being downloaded, and it originally used a different case, then it should not come from the file_extension,
    # but rather from the original filename itself.

    # do an extra check to see if the original filename might have uppercase extension that can be preserved.
    # also, set extension to "" if the original filename didn't have an extension (exiftool identification of filetypes)
    $pathparts = pathinfo($filename);
    if (
        isset($pathparts['extension'])
        && strtolower($pathparts['extension']) == $pextension
    ) {
        $pextension = $pathparts['extension'];
    }

    $fs = explode("/", $filename);
    $filename = $fs[count($fs) - 1];
    set_unique_filename($filename, $dl_data['filenames'], $dl_data['filename_index']);

    # Copy to tmp (if exiftool failed) or rename this file
    # this is for extra efficiency to reduce copying and disk usage

    if (!($dl_data['collection_download_tar'] || $GLOBALS['use_zip_extension'])) {
        // The copy or rename to the filename is not necessary using the zip extension since the archived filename can be specified.
        $newpath = get_temp_dir(false, $dl_data['id']) . '/' . $filename;
        if (!$copy && $GLOBALS['exiftool_write_option']) {
            rename($p, $newpath);
        } else {
            copy($p, $newpath);
        }

        # Add the temporary file to the post-archiving deletion list.
         $dl_data['deletion_array'][] = $newpath;

        # Set p so now we are working with this new file
        $p = $newpath;
    }
}

/**
 * Provide resource data/collection_resource data to add to text file during a collection download.
 *
 * @param  array    $dl_data            Array of collection download data passed from process_collection_download() 
 * @param  integer  $ref                Resource ID
 * @param  string   $filename           
 * @param  bool     $subbed_original    Has original file been substituted for unavailable size?
 * 
 * @return string   Text to append to file
 */
function collection_download_process_text_file(array $dl_data, int $ref, string $filename, bool $subbed_original): string
{
    $sizetext = $dl_data['sizetext'];
    if ($subbed_original) {
        $sizetext .= ' (' . $GLOBALS['lang']['substituted_original'] . ')';
    }
    $text = "";
    if ($dl_data['includetext'] ?? false) {
        if ((string) $dl_data['k'] === '') {
            $fields = get_resource_field_data($ref);
        } else {
            // External shares should take into account fields that are not meant to show in that case
            $fields = get_resource_field_data($ref, false, true, null, true);
        }
        $commentdata = get_collection_resource_comment($ref, $dl_data['collection']);
        $fields_count = count($fields ?: []);
        if ($fields_count > 0) {
            $hook_replace_text = hook('replacecollectiontext', '', array($text, $sizetext, $filename, $ref, $fields, $fields_count, $commentdata));
            if (!$hook_replace_text) {
                $text .= ($sizetext == '' ? '' : $sizetext) . ' ' . $filename . "\r\n-----------------------------------------------------------------\r\n";
                $text .= $GLOBALS["lang"]['resourceid'] . ': ' . $ref . "\r\n";

                for ($i = 0; $i < $fields_count; $i++) {
                    $value = $fields[$i]["value"];
                    $title = str_replace('Keywords - ', '', $fields[$i]["title"]);
                    if ((trim((string) $value) != "") && (trim((string) $value) != ',')) {
                        $text .= wordwrap('* ' . $title . ': ' . i18n_get_translated($value) . "\r\n", 65);
                    }
                }
                if (trim((string) ($commentdata['comment'] ?? '')) != '') {
                    $text .= wordwrap($GLOBALS["lang"]['comment'] . ': ' . $commentdata['comment'] . "\r\n", 65);
                }
                if (trim((string) ($commentdata['rating'] ?? '')) != '') {
                    $text .= wordwrap($GLOBALS["lang"]['rating'] . ': ' . $commentdata['rating'] . "\r\n", 65);
                }
                $text .= "-----------------------------------------------------------------\r\n\r\n";
            } else {
                $text = $hook_replace_text;
            }
        }
    }
    return $text;
}

/**
 * Update the resource log to show the download during a collection download.
 *
 * @param  array    $dl_data                Array of collection download data passed from process_collection_download()
 *                                          (passed by reference so can be added to)
 * @param  string   $tmpfile                Temp download file path
 * @param  integer  $ref                    The resource ID
 * @param  string   $email                  Email address of downloader
 *
 * @return void
 */
function collection_download_log_resource_ready(array &$dl_data, $tmpfile, $ref, string $email = "")
{
    // Build an array of paths so we can clean up any exiftool-modified files.
    if ($tmpfile !== false && file_exists($tmpfile)) {
         $dl_data['deletion_array'][] = $tmpfile;
    }

    daily_stat("Resource download", $ref);
    $email_add_to_log = ($email != "") ? ' Downloaded by ' . $email : "";
    resource_log($ref, LOG_CODE_DOWNLOADED, 0, (string) $dl_data['usagecomment'] . $email_add_to_log, "", "", (int) $dl_data['usage']);

    // Udate hit count if tracking downloads only
    if ($GLOBALS["resource_hit_count_on_downloads"]) {
        # greatest() is used so the value is taken from the hit_count column in the event that new_hit_count is zero to support installations that did not previously have a new_hit_count column (i.e. upgrade compatability).
        ps_query("UPDATE resource SET new_hit_count=GREATEST(hit_count,new_hit_count)+1 WHERE ref=?", ["i", $ref]);
    }
}

/**
 * Add PDFs for "data only" types to a zip file during creation.
 *
 * @param  array   $dl_data                     Array of collection download data
 *                                              (passed by reference so can be added to)
 * @param  object  $zip                         Collection zip file
 * @return void
 */
function collection_download_process_data_only_types(array &$dl_data, &$zip)
{
    $result = $dl_data['collection_resources'] ?? [];

    for ($n = 0; $n < count($result); $n++) {
        // Data-only type of resources should be generated and added in the archive
        if (in_array($result[$n]['resource_type'], $GLOBALS["data_only_resource_types"])) {
            $template_path = get_pdf_template_path($result[$n]['resource_type']);
            if ($template_path === false) {
                continue;
            }
            $pdf_filename = 'RS_' . $result[$n]['ref'] . '_data_only.pdf';
            $pdf_file_path = get_temp_dir(false, $dl_data['id']) . '/' . $pdf_filename;

            // Go through fields and decide which ones we add to the template
            $placeholders = array(
                'resource_type_name' => get_resource_type_name($result[$n]['resource_type'])
            );

            $metadata = get_resource_field_data($result[$n]['ref'], false, true, null, '' != $GLOBALS["k"]);

            foreach ($metadata as $metadata_field) {
                $metadata_field_value = trim(tidylist(i18n_get_translated($metadata_field['value'])));

                // Skip if empty
                if ('' == $metadata_field_value) {
                    continue;
                }

                $placeholders['metadatafield-' . $metadata_field['ref'] . ':title'] = $metadata_field['title'];
                $placeholders['metadatafield-' . $metadata_field['ref'] . ':value'] = $metadata_field_value;
            }
            generate_pdf($template_path, $pdf_file_path, $placeholders, true);

            // Go and add file to archive
            if ($dl_data['collection_download_tar']) {
                // Add a link to the pdf
                $usertempdir = get_temp_dir(false, "rs_" . $GLOBALS["userref"] . "_" . $dl_data['id']);
                symlink($pdf_file_path, $usertempdir . DIRECTORY_SEPARATOR  . $pdf_filename);
            } elseif ($GLOBALS["use_zip_extension"]) {
                debug("Adding $pdf_file_path to " . $zip->filename);
                $zip->addFile($pdf_file_path, $pdf_filename);
            } else {
                $dl_data['includefiles'][] = $pdf_file_path . "\r\n";
            }
            $dl_data['deletion_array'][] = $pdf_file_path;
            
            daily_stat('Resource download', $result[$n]['ref']);
            resource_log($result[$n]['ref'], 'd', 0, $GLOBALS['lang']['pdffile'] . " - " . $dl_data['usagecomment'], '', '',(int) $dl_data['usage']);

            if ($GLOBALS["resource_hit_count_on_downloads"]) {
                $resource_ref_escaped = $result[$n]['ref'];
                ps_query("UPDATE resource SET new_hit_count = GREATEST(hit_count, new_hit_count) + 1 WHERE ref = ?", array("i",$resource_ref_escaped));
            }
        }
    }
}

/**
 * @param array     $dl_data                    Array of collection download data from process_collection_download()
 *                                              (passed by reference so can be added to)
 * @param string    $filename                   Resource filename
 * @param mixed     $zip                        Collection zip file, false if using TAR
 * 
 */
function collection_download_process_summary_notes(array &$dl_data, string $filename, mixed &$zip)
{
    global $p;
    $size = $dl_data['size'];
    $text = $dl_data['text'];
    $subbed_original_resources = $dl_data['subbed_original_resources'];
    $used_resources = $dl_data['used_resources'];
    $available_sizes = $dl_data['available_sizes'];

    if (
        !hook('zippedcollectiontextfile', '', array($text))
        && $dl_data['includetext']
    ) {
        $qty_sizes = isset($available_sizes[$size]) ? count($available_sizes[$size]) : 0;
        $qty_total = count($dl_data['collection_resources']);
        $text .= $GLOBALS["lang"]["status-note"] . ": " . $qty_sizes . " " . $GLOBALS["lang"]["of"] . " " . $qty_total . " ";
        switch ($qty_total) {
            case 0:
                $text .= $GLOBALS["lang"]["resource-0"] . " ";
                break;
            case 1:
                $text .= $GLOBALS["lang"]["resource-1"] . " ";
                break;
            default:
                $text .= $GLOBALS["lang"]["resource-2"] . " ";
                break;
        }

        switch ($qty_sizes) {
            case 0:
                $text .= $GLOBALS["lang"]["were_available-0"] . " ";
                break;
            case 1:
                $text .= $GLOBALS["lang"]["were_available-1"] . " ";
                break;
            default:
                $text .= $GLOBALS["lang"]["were_available-2"] . " ";
                break;
        }
        $text .= $GLOBALS["lang"]["forthispackage"] . ".\r\n\r\n";

        foreach ($dl_data['collection_resources'] as $resource) {
            if (in_array($resource['ref'], $subbed_original_resources)) {
                $text .= $GLOBALS["lang"]["didnotinclude"] . ": " . $resource['ref'];
                $text .= " (" . $GLOBALS["lang"]["substituted_original"] . ")";
                $text .= "\r\n";
            } elseif (!in_array($resource['ref'], $used_resources)) {
                $text .= $GLOBALS["lang"]["didnotinclude"] . ": " . $resource['ref'];
                $text .= "\r\n";
            }
        }

        $textfile = get_temp_dir(false, $dl_data['id']) . "/" . (int) $dl_data['collection'] . "-" . safe_file_name(i18n_get_collection_name($dl_data['collectiondata'])) . $dl_data['sizetext'] . ".txt";
        $fh = fopen($textfile, 'w') or die("can't open file");
        fwrite($fh, $text);
        fclose($fh);
        if ($dl_data['collection_download_tar']) {
            $usertempdir = get_temp_dir(false, "rs_" . $GLOBALS["userref"] . "_" . $dl_data['id']);
            debug("collection_download adding symlink: " . $p . " - " . $usertempdir . DIRECTORY_SEPARATOR . $filename);
            
            $GLOBALS["use_error_exception"] = true;
            try {
                symlink(
                    $textfile,
                    $usertempdir 
                        . DIRECTORY_SEPARATOR . $dl_data['collection']
                        . "-" . safe_file_name(i18n_get_collection_name($dl_data['collectiondata']))
                        . $dl_data['sizetext'] . '.txt'
                );
            } catch (Throwable $e) {
                debug("collection_download_process_archive_command: Unable to create symlink {$e->getMessage()}");
                return false;
            }
            unset($GLOBALS["use_error_exception"]);
        } elseif ($GLOBALS['use_zip_extension']) {
            debug("Adding $textfile to " . $zip->filename);
            $zip->addFile($textfile, $dl_data['collection'] . "-" . safe_file_name(i18n_get_collection_name($dl_data['collectiondata'])) . $dl_data['sizetext'] . ".txt");
        } else {
            $dl_data['includefiles'][] = $textfile;
        }
         $dl_data['deletion_array'][] = $textfile;
    }
}

/**
 * Add a CSV containing resource metadata to a downloaded zip file during creation of the zip.
 *
 * @param   array   $dl_data        Array of collection download data from process_collection_download()
 *                                  (passed by reference so can be added to)
 * @param   object  $zip            Collection zip file
 * 
 * @return  void
 */
function collection_download_process_csv_metadata_file(array &$dl_data, &$zip)
{
    // Include the CSV file with the metadata of the resources found in this collection
    $result = $dl_data['collection_resources'];
    $csv_file    = get_temp_dir(false, $dl_data['id']) . '/Col-' . $dl_data['collection'] . '-metadata-export.csv';
    if (isset($result[0]["ref"])) {
        $result = array_column($result, "ref");
    }
    generateResourcesMetadataCSV($result, false, false, $csv_file);
    // Add link to file for use by tar to prevent full paths being included.
    if ($dl_data['collection_download_tar']) {
        $usertempdir = get_temp_dir(false, "rs_" . $GLOBALS["userref"] . "_" . $dl_data['id']);
        debug("collection_download adding symlink: " . $csv_file . " - " . $usertempdir . DIRECTORY_SEPARATOR . 'Col-' . $dl_data['collection'] . '-metadata-export.csv');
        $GLOBALS["use_error_exception"] = true;
        try {
            symlink($csv_file, $usertempdir . DIRECTORY_SEPARATOR . 'Col-' . $dl_data['collection'] . '-metadata-export.csv');
        } catch (Throwable $e) {
            debug("collection_download_process_csv_metadata_file(): Unable to create symlink for CSV {$e->getMessage()}");
            return;
        }
        unset($GLOBALS["use_error_exception"]);
    } elseif ($GLOBALS['use_zip_extension']) {
        debug("Adding $csv_file to " . $zip->filename);
        $zip->addFile($csv_file, 'Col-' . $dl_data['collection'] . '-metadata-export.csv');
    } else {
        debug("collection_download_process_csv_metadata_file: ". $csv_file);
        $dl_data['includefiles'][] = $csv_file;
    }
    $dl_data['deletion_array'][] = $csv_file;
}

/**
 * Modifies the filename for downloading as part of the specified collection
 *
 * @param  string &$filename        Filename (passed by reference)
 * @param  integer $collection      Collection ID
 * @param  string $size             Size code e.g scr,pre
 * @param  string $suffix           String suffix to add (before file extension)
 * @param  array $collectiondata    Collection data obtained by get_collection()
 * 
 * @return void
 */
function collection_download_process_collection_download_name(&$filename, $collection, $size, $suffix, array $collectiondata)
{
    global $use_collection_name_in_zip_name;

    $filename = hook('changecollectiondownloadname', null, array($collection, $size, $suffix));
    if (empty($filename)) {
        if ($use_collection_name_in_zip_name) {
            # Use collection name (if configured)
            $filename = $GLOBALS["lang"]["collectionidprefix"] . $collection . "-"
                    . safe_file_name(i18n_get_collection_name($collectiondata)) . "-" . $size
                    . $suffix;
        } else {
            # Do not include the collection name in the filename (default)
            $filename = $GLOBALS["lang"]["collectionidprefix"] . $collection . "-" . $size . $suffix;
        }
    }
}

/**
 * Executes the archiver command when downloading a collection.
 *
 * @param   array   $dl_data        Array of collection download data from process_collection_download()
 *                                  (passed by reference so can be added to)
 * @param   object  $zip            Collection zip file
 * @param   string  $filename       Download filename
 * @param   integer $settings_id    The index of the selected $collection_download_settings element as defined in config.php
 *
 * @return   bool  Will return true if there is no further work to be done as will be the case for a tar file.
 *                 False when further processing needed e.g. when producing a zip file.
 */
function collection_download_process_archive_command(array &$dl_data, &$zip, $filename, &$zipfile)
{

    $archiver_settings = $GLOBALS['collection_download_settings'][$dl_data['settings_id']] ?? "";

    # Execute the archiver command.
    # If $collection_download is true the $collection_download_settings are used if defined
    if ($GLOBALS['use_zip_extension'] && !$dl_data['collection_download_tar']) {
        set_processing_message($GLOBALS["lang"]["zipping"]);
        $GLOBALS["use_error_exception"] = true;
        try {
            debug("closing " . $zip->filename);
            $zip->close();
        } catch (Throwable $e) {
            debug("collection_download_process_archive_command: Unable to close zip file. Reason {$e->getMessage()}");
        }
        unset($GLOBALS["use_error_exception"]);
        set_processing_message($GLOBALS["lang"]["zipcomplete"]);
    } elseif ($dl_data['collection_download_tar']) {
        $usertempdir = get_temp_dir(false, "rs_" . $GLOBALS["userref"] . "_" . $dl_data['id']);
        header("Content-type: application/tar");
        header("Content-disposition: attachment; filename=" . $filename);
        debug("collection_download tar command: tar -cv -C " . $usertempdir . " . ");
        $cmdtempdir = escapeshellarg($usertempdir);

        debug("Calling tar command for filename " . $filename);
        passthru("find " . $cmdtempdir . ' -printf "%P\n" | tar -cv --no-recursion --dereference -C ' . $cmdtempdir . " -T -");
        return true;
    } elseif ($dl_data['archiver']) {
        set_processing_message($GLOBALS["lang"]["zipping"]);

        // Create a list of files to include
        $listfile = get_temp_dir(false, $dl_data['id']) . "/zipcmd" . $dl_data['collection'] . "-" . $dl_data['size'] . ".txt";
        //  Remove Windows line endings - fixes an issue with using tar command - somehow the file has got Windows line breaks

        $filepaths = implode(
            ($GLOBALS["config_windows"] ? "\n" : "\r\n"),
            $dl_data['includefiles']
        );
        file_put_contents($listfile, $filepaths);
        $dl_data['deletion_array'][] = $listfile;

        // Set up command line 
        $command = get_utility_path("archiver") . " [ARGUMENTS] %ZIPFILE %LISTFILEARG%LISTFILE";
        $cmdparams = [];
        // Likely be more than one argument e.g. 'a -tzip' so will need to be quoted individually
        $arguments = explode(" ", $archiver_settings["arguments"]);
        $arr_arguments = [];
        for($n = 0; $n < count($arguments); $n++) {
            $argumentstring = "%ARGUMENT{$n}";
            $arr_arguments[] = $argumentstring;
            $cmdparams[$argumentstring] = new CommandPlaceholderArg(
                $arguments[$n],
                "permitted_archiver_arguments"
            );
        }
        $command = str_replace("[ARGUMENTS]", implode(" ", $arr_arguments), $command);

        $cmdparams["%ZIPFILE"] = new CommandPlaceholderArg($zipfile, 'is_valid_rs_path');

        $cmdparams["%LISTFILEARG"] = new CommandPlaceholderArg(
            $GLOBALS["archiver_listfile_argument"],
            "permitted_archiver_arguments"
        );
        $cmdparams["%LISTFILE"] = new CommandPlaceholderArg($listfile, 'is_valid_rs_path');
        
        run_command($command, false, $cmdparams);
        set_processing_message($GLOBALS["lang"]["zipcomplete"]);
    }
    return false;
}

/**
 * Remove temporary files created during download by exiftool for adding metadata.
 *
 * @param  array $deletion_array    An array of file paths
 * @return void
 */
function collection_download_clean_temp_files(array $deletion_array)
{
    // Remove temporary files.
    foreach ($deletion_array as $tmpfile) {
        delete_exif_tmpfile($tmpfile);
    }
}

/**
 * Delete any resources from collection moved out of users archive status permissions by other users
 *
 * @param  integer  $collection   ID of collection
 *
 * @return void
 */
function collection_cleanup_inaccessible_resources($collection)
{
    global $userref;

    $editable_states = array_column(get_editable_states($userref), 'id');
    $count_editable_states = count($editable_states);

    if ($count_editable_states === 0) {
        return;
    }

    ps_query("DELETE a 
                FROM   collection_resource AS a 
                INNER JOIN resource AS b 
                ON a.resource = b.ref 
                WHERE  a.collection = ? 
                AND b.archive NOT IN (" . ps_param_insert($count_editable_states) . ")", array_merge(['i', $collection], ps_param_fill($editable_states, 'i')));
}

/**
* Relate all resources in a collection
*
* @param integer $collection ID of collection
*
* @return boolean
*/
function relate_all_collection($collection, $checkperms = true)
{
    if (!is_int_loose($collection)) {
        return false;
    }
    $rlist = $checkperms
        ? get_editable_collection_resources((int) $collection)
        : get_collection_resources($collection);
    if ($rlist === false) {
        return false;
    }
    for ($n = 0; $n < count($rlist); $n++) {
        for ($m = 0; $m < count($rlist); $m++) {
            if (
                $rlist[$n] != $rlist[$m] # Don't relate a resource to itself
                && count(ps_query("SELECT 1 FROM resource_related WHERE resource= ? and related= ? LIMIT 1", ['i', $rlist[$n], 'i', $rlist[$m]])) != 1
            ) {
                    ps_query("insert into resource_related (resource,related) values (?, ?)", ['i', $rlist[$n], 'i', $rlist[$m]]);
            }
        }
    }
    return true;
}

/**
* Un-relate all resources in a collection
*
* @param integer  $collection   ID of collection
*
* @return boolean
*/
function unrelate_all_collection($collection, $checkperms = true)
{
    if (!is_int_loose($collection)) {
        return false;
    }
    $members = $checkperms
        ? get_editable_collection_resources((int) $collection)
        : get_collection_resources($collection);
    if ($members === false) {
        return false;
    }
    unrelate_resource_pairs($members);
    return true;
}

/**
 * Remove relationships whose endpoints both belong to the supplied selection.
 *
 * @param list<int> $members Resource references already authorised by the caller
 */
function unrelate_resource_pairs(array $members): void
{
    // Bind at most 16,384 IDs per statement. Both endpoints must be in the authorised snapshot.
    $chunks = array_chunk($members, 8192);
    foreach ($chunks as $sources) {
        $source_ids = ps_param_insert(count($sources));
        $source_params = ps_param_fill($sources, 'i');
        foreach ($chunks as $targets) {
            $target_ids = ps_param_insert(count($targets));
            ps_query(
                "DELETE FROM resource_related WHERE resource IN ({$source_ids}) AND related IN ({$target_ids})",
                array_merge($source_params, ps_param_fill($targets, 'i'))
            );
        }
    }
}

/**
* Update collection type for one collection or batch
*
* @param  integer|array  $cid   Collection ID -or- list of collection IDs
* @param  integer        $type  Collection type. @see include/definitions.php for available options
*
* @return boolean
*/
function update_collection_type($cid, $type, $log = true)
{
    debug_function_call("update_collection_type", func_get_args());

    if (!is_array($cid)) {
        $cid = array($cid);
    }

    $cid = array_filter($cid, "is_numeric");

    if (empty($cid)) {
        return false;
    }

    if (!in_array($type, definitions_get_by_prefix("COLLECTION_TYPE"))) {
        return false;
    }

    if ($log) {
        foreach ($cid as $ref) {
            collection_log($ref, LOG_CODE_EDITED, "", "Update collection type to '{$type}'");
        }
    }

    ps_query("UPDATE collection SET `type` = ? WHERE ref IN (" . ps_param_insert(count($cid)) . ")", array_merge(['i', $type], ps_param_fill($cid, 'i')));

    return true;
}

/**
* Update collection parent for this collection
*
* @param integer @cid    The collection ID
* @param integer @parent The featured collection ID that is the parent of this collection
*
* @return boolean
*/
function update_collection_parent(int $cid, int $parent)
{
    if ($cid <= 0 || $parent <= 0) {
        return false;
    }

    collection_log($cid, LOG_CODE_EDITED, "", "Update collection parent to '{$parent}'");
    ps_query("UPDATE collection SET `parent` = ? WHERE ref = ?", ['i', $parent, 'i', $cid]);

    return true;
}

/**
* Get a users' collection of type SELECTION.
*
* There can only be one collection of this type per user. If more, the first one found will be used instead.
*
* @param integer  $user  User ID
*
* @return null|integer  Returns NULL if none found or the collection ID
*/
function get_user_selection_collection($user)
{
    if (!is_numeric($user)) {
        return null;
    }

    global $username,$anonymous_login, $rs_session, $anonymous_user_session_collection;
    if (($username == $anonymous_login && $anonymous_user_session_collection) || upload_share_active()) {
        // We need to set a collection session_id for the anonymous user. Get session ID to create collection with this set
        $rs_session = get_rs_session_id(true);
        $cache = '';
    } else {
        $rs_session = "";
        $cache = 'user_selection_collection' . $user;
    }

    $params = [
        'i', $user,
        'i', COLLECTION_TYPE_SELECTION,
    ];

    $session_id_sql = '';
    if (isset($rs_session) && $rs_session !== '') {
        $session_id_sql = 'AND session_id = ?';
        $params[] = 'i';
        $params[] = $rs_session;
    }

    return ps_value("SELECT ref AS `value` FROM collection WHERE `user` = ? AND `type` = ? {$session_id_sql} ORDER BY ref ASC", $params, null, $cache);
}

/**
* Delete all collections that are not in use e.g. session collections for the anonymous user. Will not affect collections that are public.
*
* @param integer $userref - ID of user to delete collections for
* @param integer $days - minimum age of collections to delete in days
*
* @return integer - number of collections deleted
*/
function delete_old_collections($userref = 0, $days = 30)
{
    if ($userref == 0 || !is_numeric($userref)) {
        return 0;
    }

    $deletioncount = 0;
    $old_collections = ps_array("SELECT ref value FROM collection WHERE user = ? AND created < DATE_SUB(NOW(), INTERVAL ? DAY) AND `type` = " . COLLECTION_TYPE_STANDARD, array("i",$userref,"i",$days), 0);
    foreach ($old_collections as $old_collection) {
        if (delete_collection($old_collection) !== false) {
            $deletioncount++;
        }
    }
    return $deletioncount;
}

/**
 * Discard cached collection data and notify the initiating AJAX page of a changed hierarchy.
 *
 * @return void
 */
function clear_featured_collection_cache(): void
{
    clear_query_cache('featured_collections');
    if (!headers_sent()) {
        header('X-ResourceSpace-Featured-Collections-Changed: 1');
    }
}

/**
* Get all featured collections
*
* @return array
*/
function get_all_featured_collections()
{
    // Only boolean resource/child flags are required. Correlated existence checks avoid expanding and aggregating the
    // complete Featured Collection hierarchy and its resource memberships.
    return ps_query(
        "SELECT c.ref,
                      c.`name`,
                      c.`type`,
                      c.parent,
                      c.thumbnail_selection_method,
                      c.bg_img_resource_ref,
                      c.order_by,
                      c.created,
                      c.savedsearch,
                      EXISTS(
                          SELECT 1
                            FROM collection_resource AS cr
                           WHERE cr.collection = c.ref
                      ) AS has_resources,
                      EXISTS(
                          SELECT 1
                            FROM collection AS cc
                           WHERE cc.parent = c.ref
                      ) AS has_children
                 FROM collection AS c
                WHERE c.`type` = ?",
        array("i",COLLECTION_TYPE_FEATURED),
        "featured_collections"
    );
}

/**
* Get all featured collections by parent node
*
* @param integer $parent  The ref of the parent collection. When a featured collection contains another collection, it is
*                         then considered a featured collection category and won't have any resources associated with it.
* @param array   $ctx     Contextual data (e.g disable access control). This param MUST NOT get exposed over the API
*
* @return array List of featured collections (with data)
*/
function get_featured_collections(int $parent, array $ctx)
{
    if ($parent < 0) {
        return array();
    }
    $access_control = (isset($ctx["access_control"]) && is_bool($ctx["access_control"]) ? $ctx["access_control"] : true);


    $params = array("i",COLLECTION_TYPE_FEATURED);
    if ($parent == 0) {
        // When searching for parent '0' we're looking for a null value on the parent column denoting the top level of the featured collection tree.
        $parentquery = "IS NULL";
    } else {
        // Numeric parent value.
        $parentquery = "=?";
        $params[] = "i";
        $params[] = $parent;
    }

    // Limit resource/child checks to the direct children being displayed and stop each check after the first match.
    $tile_columns = !empty($ctx['tile_data']) ? 'c.tile_double, c.tile_text_only, c.description,' : '';
    $allfcs = ps_query("SELECT c.ref,
                      c.`name`,
                      c.`type`,
                      c.parent,
                      {$tile_columns}
                      c.thumbnail_selection_method,
                      c.bg_img_resource_ref,
                      c.order_by,
                      c.created,
                      c.savedsearch,
                      EXISTS(
                          SELECT 1
                            FROM collection_resource AS cr
                           WHERE cr.collection = c.ref
                      ) AS has_resources,
                      EXISTS(
                          SELECT 1
                            FROM collection AS cc
                           WHERE cc.parent = c.ref
                      ) AS has_children
                 FROM collection AS c
                WHERE c.`type` = ?
                  AND c.parent $parentquery
             ORDER BY c.order_by", $params);

    if (!$access_control) {
        return $allfcs;
    }

    $validcollections = [];
    $inherited_access = checkperm('j*') ? true : null;
    foreach ($allfcs as $fc) {
        $allowed = featured_collection_explicit_access($fc['ref']);
        if ($allowed === null) {
            // All siblings share the same ancestors. Resolve their grants once, from the root down.
            $inherited_access ??= $parent > 0 && featured_collection_branch_access($parent);
            $allowed = $inherited_access;
        }
        if ($allowed) {
            $validcollections[] = $fc;
        }
    }
    return $validcollections;
}

/**
 * Build the navigable Featured Collections tree from the existing collection data in one pass.
 * @param array $collections Featured Collection records, including tile ordering and category flags.
 * @return array Visible items grouped by parent reference, rooted at the configured Featured Collections root.
 */
function get_featured_collection_hierarchy(array $collections): array
{
    $root = (int) $GLOBALS['featured_collections_root_collection'];
    if ($root > 0 && !featured_collection_check_access_control($root)) {
        return [];
    }

    $children = [];
    foreach ($collections as $collection) {
        $children[(int) $collection['parent']][] = $collection;
    }

    // The tile access rules use the first explicit permission on the ancestor path for inheritance.
    $inherited = checkperm('j*') ? true : ($root > 0 ? featured_collection_branch_access($root) : null);
    $permissions = array_fill_keys($GLOBALS['userpermissions'] ?? [], true);
    $visible = [];
    $pending = [[$root, $inherited]];
    $visited = [$root => true];
    while ($pending !== []) {
        [$parent, $first_permission] = array_pop($pending);
        foreach ($children[$parent] ?? [] as $collection) {
            $ref = (int) $collection['ref'];
            $explicit = featured_collection_explicit_access($ref, $permissions);
            if (isset($visited[$ref]) || !($explicit ?? $first_permission ?? false)) {
                continue;
            }
            $visited[$ref] = true;
            $visible[$parent][] = $collection;
            if (is_featured_collection_category($collection)) {
                $pending[] = [$ref, $first_permission ?? $explicit];
            }
        }
        if (isset($visible[$parent])) {
            usort($visible[$parent], 'order_featured_collections');
        }
    }
    return $visible;
}

/**
 * Return the same destination for a Featured Collection tile and a hierarchy link.
 * @param array $collection Featured Collection record.
 * @param array $params Existing URL parameters such as a share key.
 * @return string Category page or collection resource search URL.
 */
function featured_collection_navigation_url(array $collection, array $params = []): string
{
    global $baseurl_short;
    if (is_featured_collection_category($collection)) {
        return generateURL($baseurl_short . 'pages/collections_featured.php', $params, ['parent' => $collection['ref']]);
    }
    if (($params['k'] ?? '') === '') {
        $params['featured_navigation'] = '1';
    }
    return generateURL($baseurl_short . 'pages/search.php', $params, ['search' => '!collection' . $collection['ref']]);
}

/** @return bool Whether the current account can store its own hierarchy preference. */
function featured_collection_hierarchy_has_user_preference(): bool
{
    return (int) ($GLOBALS['userref'] ?? 0) > 0 && !is_anonymous_user();
}

/** @return array Hierarchy link data, grouped by parent, using the shared cached collection records. */
function featured_collection_hierarchy_links(): array
{
    $hierarchy = get_featured_collection_hierarchy(get_all_featured_collections());
    foreach ($hierarchy as &$children) {
        $children = array_map(static function (array $collection): array {
            return [
                (int) $collection['ref'],
                html_entity_decode(strip_prefix_chars(i18n_get_collection_name($collection), '*'), ENT_QUOTES, 'UTF-8'),
                featured_collection_navigation_url($collection),
                is_featured_collection_category($collection),
            ];
        }, $children);
    }
    return $hierarchy;
}

/** @return bool Whether the current user has chosen to show the Featured Collections hierarchy. */
function featured_collection_hierarchy_is_open(): bool
{
    if (!featured_collection_hierarchy_has_user_preference()) {
        return false;
    }
    get_config_option(['user' => $GLOBALS['userref']], 'featured_collection_hierarchy_open', $open, false);
    return (bool) $open;
}

/**
 * Store the current user's Featured Collections hierarchy preference.
 * @param bool $open Whether the hierarchy should open by default for this user.
 * @return bool Whether the preference was stored.
 */
function set_featured_collection_hierarchy_open(bool $open): bool
{
    return featured_collection_hierarchy_has_user_preference()
        && set_config_option($GLOBALS['userref'], 'featured_collection_hierarchy_open', (int) $open);
}

/**
 * Get the normal and smart Featured Collection tile data for a page.
 *
 * @param int      $parent          Normal Featured Collection parent ref, or 0 for the root.
 * @param int      $smart_rtf       Smart Featured Collection metadata field ref, or 0 for normal FCs.
 * @param int|null $smart_fc_parent Smart Featured Collection parent node ref.
 *
 * @return array{featured: array, smart: array} Ordered tile data split by tile type.
 */
function get_featured_collection_tile_data(int $parent, int $smart_rtf, ?int $smart_fc_parent): array
{
    global $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS, $FIXED_LIST_FIELD_TYPES;

    // Normal Featured Collections are displayed only when browsing the normal hierarchy. Smart Featured Collection
    // pages use metadata nodes instead and must not mix normal collections into their result.
    $featured_collections = [];
    if ($smart_rtf === 0) {
        $featured_collections = get_featured_collections($parent, ['tile_data' => true]);
        usort($featured_collections, "order_featured_collections");
    }

    $smart_featured_collections = [];
    if ($parent === 0 && $smart_rtf === 0) {
        // On the main Featured Collections page, each accessible Smart Featured Collection field is represented by a
        // header tile. Selecting one of these tiles opens its top-level metadata nodes.
        $smart_theme_headers = array_filter(
            get_smart_theme_headers(),
            function (array $header): bool {
                return metadata_field_view_access($header["ref"]);
            }
        );

        $smart_featured_collections = array_map(
            function (array $header) use ($FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS): array {
                return [
                    "ref" => $header["ref"],
                    "name" => $header["smart_theme_name"],
                    "type" => COLLECTION_TYPE_FEATURED,
                    "parent" => null,
                    "thumbnail_selection_method" =>
                        $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["most_popular_image"],
                    "has_resources" => 0,
                    "resource_type_field" => $header["ref"],
                ];
            },
            $smart_theme_headers
        );
    } elseif ($parent === 0 && $smart_rtf > 0 && metadata_field_view_access($smart_rtf)) {
        // Inside a Smart Featured Collection, convert the current node level into the same tile-shaped data structure
        // used by normal collections. Parent nodes link to another tile level; leaf nodes link to search results.
        $resource_type_field = get_resource_type_field($smart_rtf);
        if (
            $resource_type_field !== false
            && in_array($resource_type_field["type"], $FIXED_LIST_FIELD_TYPES)
        ) {
            $smart_fc_nodes = get_smart_themes_nodes(
                $smart_rtf,
                false,
                $smart_fc_parent,
                $resource_type_field
            );
            $smart_featured_collections = array_map(
                function (array $node) use ($smart_rtf, $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS): array {
                    return [
                        "ref" => $node["ref"],
                        "name" => $node["name"],
                        "type" => COLLECTION_TYPE_FEATURED,
                        "parent" => $node["ref"],
                        "thumbnail_selection_method" =>
                            $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["most_popular_image"],
                        "has_resources" => 0,
                        "resource_type_field" => $smart_rtf,
                        "node_is_parent" => $node["is_parent"],
                    ];
                },
                $smart_fc_nodes
            );
        }
    }

    // Keep the two lists separate so batches can preserve the existing normal-before-smart display order.
    return [
        "featured" => $featured_collections,
        "smart" => $smart_featured_collections,
    ];
}

/**
 * Slice Featured Collection tile data while preserving normal-before-smart ordering.
 *
 * @param array{featured: array, smart: array} $tile_data Ordered tile data.
 * @param int                                  $offset    Zero-based tile offset.
 * @param int                                  $limit     Maximum tiles to return, or 0 for all remaining tiles.
 *
 * @return array{featured: array, smart: array, offset: int, has_more: bool, total: int}
 */
function get_featured_collection_tile_batch(array $tile_data, int $offset, int $limit): array
{
    $featured_count = count($tile_data["featured"]);
    $total = $featured_count + count($tile_data["smart"]);

    // Treat normal and smart tiles as one continuous ordered list without merging/copying both potentially large
    // arrays. The offset may begin in normal tiles, smart tiles, or cross the boundary between them.
    $offset = min(max(0, $offset), $total);
    $batch_end = $limit > 0 ? min($total, $offset + $limit) : $total;

    // Take the portion of the requested range that overlaps the normal Featured Collection list.
    $featured_start = min($offset, $featured_count);
    $featured_end = min($batch_end, $featured_count);
    $featured_batch = array_slice(
        $tile_data["featured"],
        $featured_start,
        $featured_end - $featured_start
    );

    // Translate the same range into smart-list offsets. Values below zero belong to the normal list and are clamped.
    $smart_start = max(0, $offset - $featured_count);
    $smart_end = max(0, $batch_end - $featured_count);
    $smart_batch = array_slice($tile_data["smart"], $smart_start, $smart_end - $smart_start);

    return [
        "featured" => $featured_batch,
        "smart" => $smart_batch,
        "offset" => $batch_end,
        "has_more" => $batch_end < $total,
        "total" => $total,
    ];
}

/**
 * Calculate a server-controlled batch limit that completes the current responsive grid row.
 *
 * The configured target remains the main batch-size control. The returned limit can exceed it only by the number of
 * tiles needed to reach the next row boundary. Row-fill requests, used after a resize, return only those missing tiles.
 *
 * @param int  $offset    Occupied grid cells before this batch.
 * @param int  $target    Configured target tiles per batch, or 0 when batching is disabled.
 * @param int  $columns   Current browser grid column count.
 * @param bool $fill_row  Return only enough tiles to complete an existing partial row.
 * @param array $upcoming Upcoming Featured Collections when the grid supports double widths.
 *
 * @return int Tile limit for the next request, or 0 when no row fill/batch is required.
 */
function get_featured_collection_row_aware_batch_limit(
    int $offset,
    int $target,
    int $columns,
    bool $fill_row = false,
    array $upcoming = []
): int {
    if ($target <= 0) {
        return 0;
    }

    $offset = max(0, $offset);
    $columns = max(1, $columns);
    $row_remainder = $offset % $columns;

    $minimum = $fill_row ? 0 : $target;
    // A wide tile that cannot fit starts a new row. Keep the data offset in tiles, not grid cells.
    for ($limit = 0; $limit < $minimum || $row_remainder !== 0; $limit++) {
        $span = $columns > 1 && !empty($upcoming[$limit]['tile_double']) ? 2 : 1;
        if ($row_remainder + $span > $columns) {
            if ($limit >= $minimum && $limit > 0) {
                break;
            }
            $row_remainder = 0;
        }
        $row_remainder = ($row_remainder + $span) % $columns;
    }
    return $limit;
}

/**
 * Build the SQL restriction for featured collections the current user may access.
 *
 * @param string $prefix       SQL keyword preceding the restriction, e.g. AND or WHERE.
 * @param string $column       Collection reference column supplied by the caller.
 * @param bool   $returnstring Use validated integer references in the SQL to avoid consuming statement
 *                             parameters. A malformed list denies access.
 *
 * @return array|string Empty string for unrestricted access, otherwise SQL and parameters or just the SQL
 *                      when $returnstring is true.
 */
function featured_collections_permissions_filter_sql(string $prefix, string $column, bool $returnstring = false)
{
    global $CACHE_FC_PERMS_FILTER_SQL;
    // Resolve access first so a permission change also invalidates the cached SQL.
    $computed_fcs = compute_featured_collections_access_control();
    $cache_id = serialize([$prefix, $column, $returnstring]);
    if (isset($CACHE_FC_PERMS_FILTER_SQL[$cache_id])) {
        return $CACHE_FC_PERMS_FILTER_SQL[$cache_id];
    }

    // $prefix & $column are used to generate the right SQL (e.g AND ref IN(list of IDs)). If developer/code, passes empty strings,
    // that's not this functions' responsibility. We could error here but the code will error anyway because of the bad SQL so
    // we might as well fix the problem at its root (ie. where we call this function with bad input arguments).
    $prefix = " " . trim($prefix);
    $column = trim($column);

    if ($computed_fcs === true) {
        $return = ""; # No access control needed! User should see all featured collections
    } elseif (
        is_array($computed_fcs)
        && $computed_fcs !== []
        && (!$returnstring || is_array_of_pos_or_zero_ints($computed_fcs))
    ) {
        if ($returnstring) {
            $fcs_list = "'" . implode("', '", array_map('intval', $computed_fcs)) . "'";
            $return = "{$prefix} {$column} IN ({$fcs_list})";
        } else {
            $return = array("{$prefix} {$column} IN (" . ps_param_insert(count($computed_fcs)) . ")",ps_param_fill($computed_fcs, "i"));
        }
    } else {
        $return = $returnstring ? "{$prefix} 1 = 0" : ["{$prefix} 1 = 0", []];
    }

    $CACHE_FC_PERMS_FILTER_SQL[$cache_id] = $return;
    return $return;
}

/**
* Access control function used to determine if a featured collection should be accessed by the user
*
* @param integer $c_ref Collection ref to be tested
*
* @return boolean Returns TRUE if user should have access to the featured collection (no parent category prevents this), FALSE otherwise
*/
function featured_collection_check_access_control(int $c_ref)
{
    return featured_collection_explicit_access($c_ref) ?? (checkperm('j*') || featured_collection_branch_access($c_ref));
}

/**
 * Check the current user's grant or denial for a specific Featured Collection.
 *
 * @param int $ref Collection reference.
 * @param array|null $permissions Optional lookup of the current user's permissions for bulk checks.
 * @return bool|null False for an explicit denial, true for an explicit grant, null to inherit.
 */
function featured_collection_explicit_access(int $ref, ?array $permissions = null): ?bool
{
    if ($permissions === null ? checkperm('-j' . $ref) : isset($permissions['-j' . $ref])) {
        return false;
    }
    $granted = $permissions === null ? checkperm('j' . $ref) : isset($permissions['j' . $ref]);
    return $granted ? true : null;
}

/**
 * Resolve the first explicit permission on the path from the root down to this collection.
 *
 * @param int $c_ref Last collection on the path.
 * @return bool Whether a descendant without an explicit permission inherits access.
 */
function featured_collection_branch_access(int $c_ref): bool
{
    // Get all parents. Query varies according to MySQL cte support
    $mysql_version = ps_query('SELECT LEFT(VERSION(), 3) AS ver');
    if (version_compare($mysql_version[0]['ver'], '8.0', '>=')) {
        $allparents = ps_query(
            "
            WITH RECURSIVE cte(ref,parent, level) AS
                    (
                    SELECT  ref,
                            parent,
                            1 AS level
                      FROM  collection
                     WHERE  ref= ?
                 UNION ALL
                    SELECT  c.ref,
                            c.parent,
                            level+1 AS LEVEL
                      FROM  collection c
                INNER JOIN  cte
                        ON  c.ref = cte.parent
                    )
            SELECT ref,
                   parent,
                   level
              FROM cte
          ORDER BY level DESC;",
            ['i', $c_ref],
            "featured_collections",
            -1,
            true,
            0
        );
    } else {
        $allparents = ps_query(
            "
                SELECT  C2.ref, C2.parent
                FROM  (SELECT @r AS p_ref,
                        (SELECT @r := parent FROM collection WHERE ref = p_ref) AS parent,
                        @l := @l + 1 AS lvl
                FROM  (SELECT @r := ?, @l := 0) vars,
                        collection c
                WHERE  @r <> 0) C1
                JOIN  collection C2
                    ON  C1.p_ref = C2.ref
            ORDER BY  C1.lvl DESC",
            ['i', $c_ref],
            "featured_collections",
            -1,
            true,
            0
        );
    }

    foreach ($allparents as $parent) {
        $allowed = featured_collection_explicit_access($parent['ref']);
        if ($allowed !== null) {
            return $allowed;
        }
    }
    return false;
}

/**
* Helper comparison function for ordering featured collections. It sorts using the order_by property, then based if the
* collection is a category (using the "has_resource" property), then by name (this takes into account the legacy
* use of '*' as a prefix to move to the start).
*
* @param array $a First featured collection data structure to compare
* @param array $b Second featured collection data structure to compare
*
* @return Return an integer less than, equal to, or greater than zero if the first argument is considered to be
*         respectively less than, equal to, or greater than the second.
*/
function order_featured_collections(array $a, array $b)
{
    global $descthemesorder;

    // Unpositioned siblings share position zero. Falling back to names only for mixed
    // pairs makes the comparison non-transitive and dependent on the query order.
    $position = (int) $a['order_by'] <=> (int) $b['order_by'];
    if ($position !== 0) {
        return $descthemesorder ? -$position : $position;
    }

    // Order by showing categories first
    if ($a['has_resources'] != $b['has_resources']) {
        return $a['has_resources'] < $b['has_resources'] ? -1 : 1;
    }

    $name = strnatcasecmp($a['name'], $b['name']);
    return ($descthemesorder ? -$name : $name) ?: (($a['ref'] ?? 0) <=> ($b['ref'] ?? 0));
}

/**
* Get featured collection categories
*
* @param integer $parent  The ref of the parent collection.
* @param array   $ctx     Extra context for get_featured_collections(). Mostly used for overriding access control (e.g
*                         on the admin_group_permissions.php where we want to see all available featured collection categories).
*
* @return array
*/
function get_featured_collection_categories(int $parent, array $ctx)
{
    return array_values(array_filter(get_featured_collections($parent, $ctx), "is_featured_collection_category"));
}

/**
* Check if a collection is a featured collection category
*
* @param array $fc A featured collection data structure as returned by {@see get_featured_collections()}
*
* @return boolean
*/
function is_featured_collection_category(array $fc)
{
    if (!isset($fc["type"]) || !isset($fc["has_resources"])) {
        return false;
    }

    return $fc["type"] == COLLECTION_TYPE_FEATURED && $fc["has_resources"] == 0 && is_null($fc["savedsearch"] ?? null);
}

/**
* Check if a collection is a featured collection category by checking if the collection has been used as a parent. This
* function will make a DB query to find this out, it does not use existing structures.
*
* Normally a featured collection is a category if it has no resources. In some circumstances, when it's impossible to
* determine whether it should be or not, relying on children is another approach.
*
* @param integer $c_ref Collection ID
*
* @return boolean
*/
function is_featured_collection_category_by_children(int $c_ref)
{
    $found_ref = ps_value(
        "SELECT DISTINCT c.ref AS `value`
             FROM collection AS c
        LEFT JOIN collection AS cc ON c.ref = cc.parent
            WHERE c.`type` = ?
              AND c.ref = ?
         GROUP BY c.ref
           HAVING count(DISTINCT cc.ref) > 0",
        array("s",COLLECTION_TYPE_FEATURED,"i",$c_ref),
        0
    );

    return $found_ref > 0;
}

/**
* Validate a collection parent value
*
* @param int|array $c  Collection ref -or- collection data as returned by {@see get_collection()}
*
* @return null|integer
*/
function validate_collection_parent($c)
{
    if (!is_array($c) && !is_int($c)) {
        return null;
    }

    $collection = $c;
    if (!is_array($c) && is_int($c)) {
        $collection = get_collection($c);
        if ($collection === false) {
            return null;
        }
    }

    return is_null($collection["parent"]) ? null : (int) $collection["parent"];
}

/**
* Get to the root of the branch starting from the leaf featured collection
*
* @param  integer  $ref  Collection ref which is considered a leaf of the tree
* @param  array    $fcs  List of all featured collections
*
* @return array Branch path structure starting from root to the leaf
*/
function get_featured_collection_category_branch_by_leaf(int $ref, array $fcs)
{
    if (empty($fcs)) {
        $fcs = get_all_featured_collections();
    }

    return compute_node_branch_path($fcs, $ref);
}

/**
* Process POSTed featured collections categories data for a collection
*
* @param integer $depth       The depth from which to start from. Usually zero.
* @param array   $branch_path A full branch path of the collection. {@see get_featured_collection_category_branch_by_leaf()}
*
* @return array Returns changes done regarding the collection featured collection category structure. This information
*               then can be provided to {@see save_collection()} as: $coldata["featured_collections_changes"]
*/
function process_posted_featured_collection_categories(int $depth, array $branch_path)
{
    global $enable_themes, $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS;

    if (!($enable_themes && checkperm("h"))) {
        return array();
    }

    if ($depth < 0) {
        return array();
    }

    debug("process_posted_featured_collection_categories: Processing at \$depth = {$depth}");

    // For public collections, the branch path doesn't exist (why would it?) in which case only root categories are valid
    $current_lvl_parent = (!empty($branch_path) ? (int) $branch_path[$depth]["parent"] : 0);
    debug("process_posted_featured_collection_categories: \$current_lvl_parent: " . gettype($current_lvl_parent) . " = " . json_encode($current_lvl_parent));

    $selected_fc_category = getval("selected_featured_collection_category_{$depth}", null, true);
    debug("process_posted_featured_collection_categories: \$selected_fc_category: " . gettype($selected_fc_category) . " = " . json_encode($selected_fc_category));

    $force_featured_collection_type = (getval("force_featured_collection_type", "") == "true");
    debug("process_posted_featured_collection_categories: \$force_featured_collection_type: " . gettype($force_featured_collection_type) . " = " . json_encode($force_featured_collection_type));

    // Validate the POSTed featured collection category for this depth level
    $valid_categories = array_merge(array(0), array_column(get_featured_collection_categories($current_lvl_parent, array()), "ref"));
    if (
        !is_null($selected_fc_category)
        && isset($branch_path[$depth])
        && !in_array($selected_fc_category, $valid_categories)
    ) {
        return array();
    }

    $fc_category_at_level = (empty($branch_path) ? null : $branch_path[$depth]["ref"]);
    debug("process_posted_featured_collection_categories: \$fc_category_at_level: " . gettype($fc_category_at_level) . " = " . json_encode($fc_category_at_level));

    if ($selected_fc_category != $fc_category_at_level || $force_featured_collection_type) {
        $new_parent = ($selected_fc_category == 0 ? $current_lvl_parent : $selected_fc_category);
        debug("process_posted_featured_collection_categories: \$new_parent: " . gettype($new_parent) . " = " . json_encode($new_parent));

        $fc_update = array("update_parent" => $new_parent);

        if ($force_featured_collection_type) {
            $fc_update["force_featured_collection_type"] = true;
        }

        // When moving a public collection to featured, default to most popular image
        if ($depth == 0 && is_null($fc_category_at_level) && (int) $new_parent > 0) {
            $fc_update["thumbnail_selection_method"] = $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["most_popular_image"];
        }

        return $fc_update;
    }

    if (is_null($selected_fc_category)) {
        return array();
    }

    return process_posted_featured_collection_categories(++$depth, $branch_path);
}

/**
* Find existing featured collection ref using its name and parent
*
* @param string $name Featured collection name to search by
* @param null|integer $parent The featured collection parent
*
* @return null|integer
*/
function get_featured_collection_ref_by_name(string $name, $parent)
{
    if (!is_null($parent) && !is_int($parent)) {
        return null;
    }

    $sql = "SELECT ref AS `value` FROM collection WHERE `name` = ? AND `type` = ? AND ";
    $params = array("s",trim($name),"s",COLLECTION_TYPE_FEATURED);

    if (is_null($parent)) {
        $sql .= "parent is null";
    } else {
        $sql .= "parent = ?";
        $params[] = "i";
        $params[] = $parent;
    }
    $ref = ps_value($sql, $params, null, "featured_collections");

    return is_null($ref) ? null : (int) $ref;
}

/**
 * Move a featured collection branch paths' root to the node determined by the global configuration option $featured_collections_root_collection.
 *
 * This temporarily moves the root of the featured collection branch, removing any nodes on the branch from the real root
 * up to the new root.
 *
 * @see $featured_collections_root_collection configuration option
 *
 * @param array $branch_path List of branch path nodes as returned by {@see compute_node_branch_path()}
 *
 * @return array
 */
function move_featured_collection_branch_path_root(array $branch_path)
{
    global $featured_collections_root_collection;

    if ($featured_collections_root_collection > 0) {
        $fc_root_col_position = array_search($featured_collections_root_collection, array_column($branch_path, 'ref'));
        if ($fc_root_col_position !== false) {
            $branch_path = array_slice($branch_path, ++$fc_root_col_position);
        }
    }

    return $branch_path;
}

/**
* Check if user is allowed to share collection
*
* @param array $c Collection data
*
* @return boolean Return TRUE if user is allowed to share the collection, FALSE otherwise
*/
function allow_collection_share(array $c)
{
    global $allow_share, $manage_collections_share_link, $k, $internal_share_access,
    $restricted_share, $system_read_only, $system_read_only, $collection_allow_empty_share;

    if (!isset($GLOBALS["count_result"])) {
        $collection_resources = get_collection_resources($c["ref"]);
        $collection_resources = (is_array($collection_resources) ? count($collection_resources) : 0);
    } else {
        $collection_resources = $GLOBALS["count_result"];
    }
    $internal_share_access = (!is_null($internal_share_access) && is_bool($internal_share_access) ? $internal_share_access : internal_share_access());

    if (!isset($c['type'])) {
        $c = get_collection($c['ref']);
    }

    if (
        $allow_share
        && !$system_read_only
        && $manage_collections_share_link
        && ($collection_resources > 0 || $collection_allow_empty_share)
        && ($k == "" || $internal_share_access)
        && !checkperm("b")
        && (checkperm("v")
            || checkperm("g")
            || collection_min_access($c["ref"]) <= RESOURCE_ACCESS_RESTRICTED
            || $restricted_share)
        && !in_array($c['type'], [COLLECTION_TYPE_REQUEST])
    ) {
        return true;
    }

    return false;
}

/**
* Check if user is allowed to share featured collection. If the featured collection provided is a category, then this
* function will return FALSE if at least one sub featured collection has no share access (this is kept consistent with
* the check for normal collections when checking resources).
*
* @param array $c Collection data. You can add "has_resources" and "sub_fcs" keys if you already have this information
*
* @return boolean Return TRUE if user is allowed to share the featured collection, FALSE otherwise
*/
function allow_featured_collection_share(array $c)
{
    if ($c["type"] != COLLECTION_TYPE_FEATURED) {
        return allow_collection_share($c);
    }

    if (!featured_collection_check_access_control($c["ref"])) {
        return false;
    }

    if (!isset($c["has_resources"])) {
        $collection_resources = get_collection_resources($c["ref"]);
        $c["has_resources"] = (is_array($collection_resources) && !empty($collection_resources) ? 1 : 0);
    }

    // Not a category, can be treated as a simple collection
    if (!is_featured_collection_category($c)) {
        return allow_collection_share($c);
    }

    $sub_fcs = (!isset($c["sub_fcs"]) ? get_featured_collection_categ_sub_fcs($c) : $c["sub_fcs"]);
    return array_reduce($sub_fcs, function ($carry, $item) {
        // Fake a collection data structure. allow_collection_share() only needs the ref
        $c = array("ref" => $item);
        $fc_allow_share = allow_collection_share($c);

        // FALSE if at least one collection has no share access (consistent with the check for normal collections when checking resources)
        return !is_bool($carry) ? $fc_allow_share : $carry && $fc_allow_share;
    }, null);
}

/**
* Filter out featured collections that have a different root path. The function builds internally the path to the root from
* the provided featured collection ref and then filters out any featured collections that have a different root path.
*
* @param array $fcs   List of featured collections refs to filter out
* @param int   $c_ref A root featured collection ref
* @param array $ctx   Contextual data
*
* @return array
*/
function filter_featured_collections_by_root(array $fcs, int $c_ref, array $ctx = array())
{
    if (empty($fcs)) {
        return array();
    }

    global $CACHE_FCS_BY_ROOT;
    $CACHE_FCS_BY_ROOT = (!is_null($CACHE_FCS_BY_ROOT) && is_array($CACHE_FCS_BY_ROOT) ? $CACHE_FCS_BY_ROOT : array());
    $cache_id = $c_ref . md5(json_encode($fcs));
    if (isset($CACHE_FCS_BY_ROOT[$cache_id][$c_ref])) {
        return $CACHE_FCS_BY_ROOT[$cache_id][$c_ref];
    }

    $all_fcs = (isset($ctx["all_fcs"]) && is_array($ctx["all_fcs"]) ? $ctx["all_fcs"] : array());
    $branch_path_fct = function ($carry, $item) {
        return "{$carry}/{$item["ref"]}";
    };

    $category_branch_path = get_featured_collection_category_branch_by_leaf($c_ref, $all_fcs);
    $category_branch_path_str = array_reduce($category_branch_path, $branch_path_fct, "");

    $collections = array_filter($fcs, function (int $ref) use ($branch_path_fct, $category_branch_path_str, $all_fcs) {
        $branch_path = get_featured_collection_category_branch_by_leaf($ref, $all_fcs);
        $branch_path_str = array_reduce($branch_path, $branch_path_fct, "");
        return substr($branch_path_str, 0, strlen($category_branch_path_str)) == $category_branch_path_str;
    });

    $CACHE_FCS_BY_ROOT[$cache_id][$c_ref] = $collections;

    return array_values($collections);
}

/**
* Get all featured collections branches where the specified resources can be found.
*
* @param array $r_refs List of resource IDs
*
* @return array Returns list of featured collections (categories included) that contain the specified resource(s).
*/
function get_featured_collections_by_resources(array $r_refs)
{
    $resources = array_filter($r_refs, "is_numeric");
    if (empty($resources)) {
        return array();
    }

    $featured_type_filter_sql = "";
    $featured_type_filter_sql_params = [];
    $fcf_sql = featured_collections_permissions_filter_sql("AND", "c.ref");
    if (is_array($fcf_sql)) {
        $featured_type_filter_sql = "(c.`type` = ? " . $fcf_sql[0] . ")";
        $featured_type_filter_sql_params = array_merge(["i",COLLECTION_TYPE_FEATURED], $fcf_sql[1]);
    }

    # Add chunking to avoid exceeding MySQL parameter limits
    $fcs = array();
    foreach (array_chunk($resources, 10000) as $resource_chunk) {
        $sql = sprintf(
            "SELECT c.ref, c.`name`, c.`parent`
            FROM collection_resource AS cr
            JOIN collection AS c ON cr.collection = c.ref AND c.`type` = %s
            WHERE cr.resource IN (%s)
                %s # access control filter (ok if empty - it means we don't want permission checks or there's nothing to filter out)",
            COLLECTION_TYPE_FEATURED,
            ps_param_insert(count($resource_chunk)),
            $featured_type_filter_sql
        );

        $fcs_chunk = ps_query($sql, array_merge(ps_param_fill($resource_chunk, 'i'), $featured_type_filter_sql_params));
        $fcs = array_merge($fcs, $fcs_chunk);
    }

    $fcs = array_unique($fcs, SORT_REGULAR);

    $results = array();
    foreach ($fcs as $fc) {
        $results[] = get_featured_collection_category_branch_by_leaf($fc["ref"], array());
    }

    return $results;
}

/**
* Verify if a featured collection can be deleted. To be deleted, it MUST not have any resources or children (if category).
*
* @param integer $ref Collection ID
*
* @return boolean Returns TRUE if the featured collection can be deleted, FALSE otherwise
*/
function can_delete_featured_collection(int $ref)
{
    $sql = "SELECT DISTINCT c.ref AS `value`
             FROM collection AS c
        LEFT JOIN collection AS cc ON c.ref = cc.parent
        LEFT JOIN collection_resource AS cr ON c.ref = cr.collection
            WHERE c.`type` = ?
              AND c.ref = ?
         GROUP BY c.ref
           HAVING count(DISTINCT cr.resource) = 0
              AND count(DISTINCT cc.ref) = 0";

    $params = array("s",COLLECTION_TYPE_FEATURED,"i",$ref);

    return ps_value($sql, $params, 0) > 0;
}

/**
 * Remove all instances of the specified character from start of string
 *
 * @param  string $string   String to update
 * @param  string $char     Character to remove
 * @return string
 */
function strip_prefix_chars($string, $char)
{
    while (strpos($string, $char) === 0) {
        $regmatch = preg_quote($char);
        $string = preg_replace("/" . $regmatch . '/', '', $string, 1);
    }
    return $string;
}

/**
* Check access control if user is allowed to upload to a collection.
*
* @param array $c Collection data structure
*
* @return boolean
*/
function allow_upload_to_collection(array $c)
{
    if (empty($c)) {
        return false;
    }

    if (
        in_array($c["type"], [COLLECTION_TYPE_SELECTION,COLLECTION_TYPE_REQUEST])
        // Featured Collection Categories can't contain resources, only other featured collections (categories or normal)
        || ($c["type"] == COLLECTION_TYPE_FEATURED && is_featured_collection_category_by_children($c["ref"]))
    ) {
        return false;
    }

    global $userref, $k, $internal_share_access;

    $internal_share_access = (!is_null($internal_share_access) && is_bool($internal_share_access) ? $internal_share_access : internal_share_access());

    if (
        ($k == "" || $internal_share_access)
        && ($c["savedsearch"] == "" || $c["savedsearch"] == 0)
        && ($userref == $c["user"] || $c["allow_changes"] == 1 || checkperm("h") || checkperm("a"))
        && (checkperm("c") || checkperm("d"))
    ) {
        return true;
    }

    return false;
}

/**
 * Resolve featured collection access for the current permissions. A worker may switch users between searches.
 *
 * @return bool|int[] True for all collections, false for none, or the allowed references.
 */
function compute_featured_collections_access_control()
{
    global $CACHE_FC_ACCESS_CONTROL, $CACHE_FC_PERMS_FILTER_SQL, $userpermissions;
    if (
        isset($CACHE_FC_ACCESS_CONTROL['permissions'])
        && $CACHE_FC_ACCESS_CONTROL['permissions'] === $userpermissions
    ) {
        return $CACHE_FC_ACCESS_CONTROL['allowed'];
    }

    // Only explicit exceptions to j* or specific grants without j* need the collection hierarchy.
    $all = checkperm('j*');
    $prefix = $all ? '-j' : 'j';
    $refs = [];
    foreach ($userpermissions ?? [] as $permission) {
        if (str_starts_with($permission, $prefix)) {
            $ref = substr($permission, strlen($prefix));
            if (is_int_loose($ref)) {
                $refs[] = (int) $ref;
            }
        }
    }

    $allowed = $refs === [] ? $all : resolve_featured_collection_access($refs, $all);
    $CACHE_FC_ACCESS_CONTROL = ['permissions' => $userpermissions, 'allowed' => $allowed];
    $CACHE_FC_PERMS_FILTER_SQL = [];
    return $allowed;
}

/**
 * Expand explicit featured collection permissions through the hierarchy.
 *
 * @param int[] $refs Collection references specified by the permissions.
 * @param bool $all Whether the references are exclusions from a wildcard grant.
 * @return int[] Allowed featured collection references in hierarchy order.
 */
function resolve_featured_collection_access(array $refs, bool $all): array
{
    $mysql_version = ps_query('SELECT LEFT(VERSION(), 3) AS ver');
    if (version_compare($mysql_version[0]['ver'], '8.0', '>=')) {
        $all_fcs = ps_query("
        WITH RECURSIVE cte(ref,parent, level) AS
        (
            SELECT  ref, parent, 1 AS level
            FROM  collection
                WHERE parent IS NULL AND type = ?
        UNION ALL
            SELECT  c.ref, c.parent, level + 1 AS LEVEL
            FROM  collection c
            INNER JOIN  cte
                ON  cte.ref = c.parent
        )
        SELECT cte.ref, cte.parent FROM cte ORDER BY level
        ", ['i', COLLECTION_TYPE_FEATURED], "featured_collections");
    } else {
        $all_fcs = ps_query("SELECT ref, parent FROM collection WHERE `type` = ?", ['i', COLLECTION_TYPE_FEATURED], "featured_collections");
    }

    $all_fcs_rp = reshape_array_by_value_keys($all_fcs, 'ref', 'parent');
    $selected = array_fill_keys($refs, true);
    if ($all) {
        // A wildcard exclusion also removes the immediate children of the excluded collection.
        $excluded = $selected;
        foreach ($all_fcs_rp as $ref => $parent) {
            if ($parent !== null && isset($excluded[$parent])) {
                $selected[$ref] = true;
            }
        }
        return array_keys(array_diff_key($all_fcs_rp, $selected));
    }

    // Explicit grants include descendants up to an explicit denial.
    $children = [];
    foreach ($all_fcs_rp as $ref => $parent) {
        if ($parent !== null) {
            $children[$parent][] = $ref;
        }
    }
    while ($refs !== []) {
        $parent = array_pop($refs);
        foreach ($children[$parent] ?? [] as $ref) {
            if (!isset($selected[$ref]) && !permission_negative_j($ref)) {
                $selected[$ref] = true;
                $refs[] = $ref;
            }
        }
    }
    return array_keys(array_intersect_key($all_fcs_rp, $selected));
}

/**
 * Check if user is allowed to re-order featured collections
 * @return boolean
 */
function can_reorder_featured_collections()
{
    return checkperm('h') && compute_featured_collections_access_control() === true;
}

/**
 * Check if user is authorised to edit a featured collection category
 */
function can_edit_featured_collection_category(): bool
{
    return $GLOBALS['enable_theme_category_edit'] && checkperm('h') || checkperm('t');
}

/**
 * Check whether a writable collection has editable Featured Collection tile settings.
 *
 * @param array $collection Collection returned by get_collection().
 * @return bool True for Featured Collections and folders managed by this user.
 */
function can_configure_featured_collection_tile(array $collection): bool
{
    return $GLOBALS['enable_themes'] && checkperm('h') && $collection['type'] == COLLECTION_TYPE_FEATURED;
}

/**
 * Remove all old anonymous collections
 *
 * @param  int $limit   Maximum number of collections to delete - if run from browser this is kept low to avoid delays
 * @return void
 */
function cleanup_anonymous_collections(int $limit = 100)
{
    global $anonymous_login;

    $sql_limit = "";
    $params = [];
    if ($limit != 0) {
        $sql_limit = 'LIMIT ?';
        $params = ['i', $limit];
    }

    if (!is_array($anonymous_login)) {
        $anonymous_login = array($anonymous_login);
    }
    foreach ($anonymous_login as $anonymous_user) {
        $user = get_user_by_username($anonymous_user);
        if (is_int_loose($user)) {
            ps_query("DELETE FROM collection WHERE user = ? AND created < (curdate() - interval '2' DAY) ORDER BY created ASC " . $sql_limit, array_merge(['i', $user], $params));
        }
    }
}

/**
 * Check if user is permitted to create an external upload link for the given collection
 *
 * @param  array $collection_data   Array of collection data
 * @return boolean
 */
function can_share_upload_link($collection_data)
{
    global $usergroup,$upload_link_usergroups;
    if (!is_array($collection_data) && is_numeric($collection_data)) {
        $collection_data = get_collection($collection_data);
    }
    return is_array($collection_data)
        && (checkperm('a') || checkperm('exup') || in_array($usergroup, $upload_link_usergroups))
        && allow_upload_to_collection($collection_data)
        && collection_writeable($collection_data['ref']);
}

/**
 * Check if user can edit an existing upload share
 *
 * @param  int $collection          Collection ID of share
 * @param  string $uploadkey        External upload key
 *
 * @return bool
 */
function can_edit_upload_share($collection, $uploadkey)
{
    global $userref;
    if (checkperm('a')) {
        return true;
    }
    $share_details = get_external_shares(array("share_collection" => $collection,"share_type" => 1, "access_key" => $uploadkey));
    $details = isset($share_details[0]) ? $share_details[0] : array();
    return
        (isset($details["user"]) && $details["user"] == $userref)
        || (checkperm("ex") && array_key_exists("expires", $details) && empty($details["expires"]));
}

/**
 * Creates an upload link for a collection that can be shared
 *
 * @param  int      $collection  Collection ID
 * @param  array    $shareoptions - values to set
 *                      'usergroup'     Usergroup id to share as (must be in $upload_link_usergroups array)
 *                      'expires'       Expiration date in 'YYYY-MM-DD' format
 *                      'password'      Optional password for share access
 *                      'emails'        Optional array of email addresses to generate keys for
 *
 * @return string   Share access key
 */
function create_upload_link($collection, $shareoptions)
{
    global $upload_link_usergroups, $lang, $scramble_key, $usergroup, $userref;
    global $baseurl, $applicationname;

    if (!is_positive_int_loose($collection) || !can_share_upload_link((int) $collection)) {
        return $lang['error-permissiondenied'];
    }

    $stdshareopts = array("user","usergroup","expires");

    if (!in_array($shareoptions["usergroup"], $upload_link_usergroups) && $shareoptions["usergroup"] != $usergroup) {
        return $lang["error_invalid_usergroup"];
    }

    if (strtotime($shareoptions["expires"]) < time()) {
        return $lang["error_invalid_date"];
    }
    // Generate as many new keys as required
    $newkeys = array();
    $numkeys = isset($shareoptions["emails"]) ? count($shareoptions["emails"]) : 1;
    for ($n = 0; $n < $numkeys; $n++) {
        $newkeys[$n] = generate_share_key($collection);
    }

    // Create array to store sql insert data
    $setcolumns = array(
        "collection"    => $collection,
        "user"          => $userref,
        "upload"        => '1',
        "date"          => date("Y-m-d H:i", time()),
        );
    foreach ($stdshareopts as $option) {
        if (isset($shareoptions[$option])) {
            $setcolumns[$option] = $shareoptions[$option];
        }
    }

    $newshares = array(); // Create array of new share details to return
    for ($n = 0; $n < $numkeys; $n++) {
        $setcolumns["access_key"] = $newkeys[$n];
        if (isset($shareoptions["password"]) && $shareoptions["password"] != "") {
            // Only set if it has actually been set to a string
            $setcolumns["password_hash"] = hash('sha256', $newkeys[$n] . $shareoptions["password"] . $scramble_key);
        }

        if (isset($shareoptions["emails"][$n])) {
            if (!filter_var($shareoptions["emails"][$n], FILTER_VALIDATE_EMAIL)) {
                $newshares[$n] = "";
                continue;
            }
            $setcolumns["email"] = $shareoptions["emails"][$n];
        }
        $insert_columns = array_keys($setcolumns);
        $insert_values  = array_values($setcolumns);


        $sql = "INSERT INTO external_access_keys
                (" . implode(",", $insert_columns) . ")
                VALUES  (" . ps_param_insert(count($insert_values)) . ")";
        ps_query($sql, ps_param_fill($insert_values, 's'));

        $newshares[$n] = $newkeys[$n];

        if (isset($shareoptions["emails"][$n])) {
            // Send email
            $url = $baseurl . "/?c=" . $collection . "&k=" . $newkeys[$n];
            $coldata = get_collection($collection, true);
            $userdetails = get_user($userref);
            $collection_name = i18n_get_collection_name($coldata);
            $link = "<a href='" . $url . "'>" . $collection_name . "</a>";
            $passwordtext = (isset($shareoptions["password"]) && $shareoptions["password"] != "") ? $lang["upload_share_email_password"] . " : '" . $shareoptions["password"] . "'" : "";
            $templatevars = array();
            $templatevars['link']           = $link;
            $templatevars['message']        = trim($shareoptions["message"]) != "" ? $shareoptions["message"] : "";
            $templatevars['from_name']      = $userdetails["fullname"] == "" ? $userdetails["username"] : $userdetails["fullname"];
            $templatevars['applicationname'] = $applicationname;
            $templatevars['passwordtext']   = $passwordtext;
            $expires = isset($shareoptions["expires"]) ? $shareoptions["expires"] : "";
            if ($expires == "") {
                $templatevars['expires_date'] = $lang["email_link_expires_never"];
                $templatevars['expires_days'] = $lang["email_link_expires_never"];
            } else {
                $day_count = round((strtotime($expires) - strtotime('now')) / (60 * 60 * 24));
                $templatevars['expires_date'] = $lang['email_link_expires_date'] . nicedate($expires);
                $templatevars['expires_days'] = $lang['email_link_expires_days'] . $day_count;
                if ($day_count > 1) {
                    $templatevars['expires_days'] .= " " . $lang['expire_days'] . ".";
                } else {
                    $templatevars['expires_days'] .= " " . $lang['expire_day'] . ".";
                }
            }
            $subject = $lang["upload_share_email_subject"] . $applicationname;

            $body = $templatevars['from_name'] . " " . $lang["upload_share_email_text"] . $applicationname;
            $body .= "<br/><br/>\n" . ($templatevars['message'] != "" ? $templatevars['message'] : "");
            $body .= "<br/><br/>\n" . $templatevars['link'];
            if ($passwordtext != "") {
                $body .= "<br/><br/>\n" . $passwordtext;
            }
            $send_result = send_mail($shareoptions["emails"][$n], $subject, $body, $templatevars['from_name'], "", "upload_share_email_template", $templatevars);
            if ($send_result !== true) {
                return $send_result;
            }
        }
        $lognotes = array();
        foreach ($setcolumns as $column => $value) {
            if ($column == "password_hash") {
                $lognotes[] = trim($value) != "" ? "password=TRUE" : "";
            } else {
                $lognotes[] = $column . "=" .  $value;
            }
        }
        collection_log($collection, LOG_CODE_COLLECTION_SHARED_UPLOAD, null, (isset($shareoptions["emails"][$n]) ? $shareoptions["emails"][$n] : "") . "(" . implode(",", $lognotes) . ")");
    }

    return $newshares;
}

/**
 * Generates an external share key based on provided string
 *
 * @param  string   $string
 * @return string   Generated key
 */
function generate_share_key($string)
{
    return substr(md5($string . "," . time() . rand()), 0, 10);
}

/**
 * Check upload share type, validity and issuer approval without changing session state.
 *
 * @param int $collection Collection reference.
 * @param string $key External share key.
 * @return bool True for a current upload share issued by an approved account.
 */
function collection_upload_key_current(int $collection, string $key): bool
{
    return validate_user(new PreparedStatementQuery(
        'EXISTS (SELECT 1 FROM external_access_keys e WHERE e.user = u.ref AND e.access_key = ?
            AND e.collection = ? AND e.upload = 1 AND (e.expires IS NULL OR e.expires > NOW()))',
        ['s', $key, 'i', $collection]
    ), false);
}

/**
 * Authenticate an upload-enabled collection share before issuing a TUS token.
 * A normal read-only collection share does not confer upload permission.
 *
 * @param int|string $collection Collection reference from the request.
 * @param string $key External collection share key.
 * @return bool True if this is a current upload share and its normal checks pass.
 */
function check_upload_share_access_key_collection(int|string $collection, string $key): bool
{
    if (!is_positive_int_loose($collection) || $key === '') {
        return false;
    }

    return collection_upload_key_current((int) $collection, $key) && check_access_key_collection($collection, $key);
}

/**
 * Check if an external upload link is being used
 *
 * @return mixed false|int  ID of upload collection, or false if not active
 */
function upload_share_active()
{
    global $upload_share_active;
    if (isset($upload_share_active)) {
        return $upload_share_active;
    } elseif (isset($_COOKIE["upload_share_active"]) && getval("k", "") != "") {
        $collection = $_COOKIE['upload_share_active'];
        if (is_positive_int_loose($collection)) {
            $upload_share_active = collection_upload_key_current((int) $collection, getval('k', ''))
                ? (int) $collection
                : false;
            return $upload_share_active;
        }
    }
    $upload_share_active = false;
    return $upload_share_active;
}

/**
 * Set up external upload share
 *
 * @param  string $key          access key
 * @param  array $shareopts     Array of share options
 *                              "collection"    - (int) collection ID
 *                              "user"          - (int) user ID of share creator
 *                              "usergroup"     - (int) usergroup ID used for share
 * @return void
 */
function upload_share_setup(string $key, $shareopts = array())
{
    debug_function_call("upload_share_setup", func_get_args());
    global $baseurl, $pagename, $upload_share_active, $upload_then_edit;
    global $upload_link_workflow_state, $override_status_default,$usergroup;

    $rqdopts = array("collection", "usergroup", "user");
    foreach ($rqdopts as $rqdopt) {
        if (!isset($shareopts[$rqdopt])) {
            return false;
        }
    }
    $collection = (int) $shareopts['collection'];
    $usergroup = (int) $shareopts['usergroup'];

    emulate_user((int) $shareopts['user'], $usergroup);
    $previous_upload_collection = upload_share_active();
    $upload_share_active = $collection;
    $upload_then_edit = true;

    if ($previous_upload_collection !== $collection) {
        // Create a new session even if one exists to ensure a new temporary collection is created for this share
        rs_setcookie("rs_session", '', 7, "", "", substr($baseurl, 0, 5) == "https", true, "Lax");
        rs_setcookie("upload_share_active", $collection, 1, "", "", substr($baseurl, 0, 5) == "https", true, "Lax");
    }

    // Set default archive state
    if (in_array($upload_link_workflow_state, get_workflow_states())) {
        $override_status_default = $upload_link_workflow_state;
    }

    // Upload link key can only work on these pages
    $validpages = array(
        "upload_batch",
        "edit",
        "category_tree_lazy_load",
        "suggest_keywords",
        "add_keyword",
        "download", // Required to see newly created thumbnails if $hide_real_filepath=true;
        "terms",
        "index",
        );

    if (!in_array($pagename, $validpages)) {
        $uploadurl = get_upload_url($collection, $key);
        redirect($uploadurl);
        exit();
    }
    return true;
}

/**
 * Discard the temporary review list for the current external upload session.
 * The shared destination and ordinary collections must never be removed here.
 *
 * @param int $ref Temporary collection reference.
 * @return bool Whether the session's review list was removed.
 */
function cleanup_upload_review_collection(int $ref): bool
{
    global $userref;

    $destination = upload_share_active();
    $session = get_rs_session_id();
    if (!$destination || $ref === (int) $destination || !is_positive_int_loose($session)) {
        return false;
    }

    ps_query(
        'DELETE c, cr, ck FROM collection AS c
         LEFT JOIN collection_resource AS cr ON cr.collection = c.ref
         LEFT JOIN collection_keyword AS ck ON ck.collection = c.ref
         WHERE c.ref = ? AND c.type = ? AND c.user = ? AND c.session_id = ?',
        ['i', $ref, 'i', COLLECTION_TYPE_SHARE_UPLOAD, 'i', $userref, 'i', $session]
    );
    if (sql_affected_rows() <= 0) {
        return false;
    }
    collection_log($ref, LOG_CODE_COLLECTION_DELETED_COLLECTION, 0);
    unset($GLOBALS['get_collection_cache'][$ref]);
    clear_query_cache('collection_access' . $userref);
    return true;
}

/**
 * Notify the creator of an external upload share that resources have been uploaded
 *
 * @param  int $collection      Ref of external shared collection
 * @param  string $k            External upload access key
 * @param  int $tempcollection  Ref of temporay upload collection
 * @return void
 */
function external_upload_notify($collection, $k, $tempcollection)
{
    global $applicationname,$baseurl,$lang;

    $upload_share = get_external_shares(array("share_collection" => $collection,"share_type" => 1, "access_key" => $k));
    if (!isset($upload_share[0]["user"])) {
        debug("external_upload_notify() - unable to find external share details: " . func_get_args());
    }
    $user               = $upload_share[0]["user"];
    $usergroup          = $upload_share[0]["usergroup"];
    $templatevars       = array();
    $url                = $baseurl . "/?c=" . (int)$collection;
    $templatevars['url'] = $url;

    $message = $lang["notify_upload_share_new"] . "\n\n" . $lang["clicklinkviewcollection"] . "\n\n" . $url;
    $notificationmessage = $lang["notify_upload_share_new"];

    // Does the user want an email or notification?
    get_config_option(['user' => $user, 'usergroup' => $usergroup], 'email_user_notifications', $send_email);
    if ($send_email) {
        $notify_email = ps_value("select email value from user where ref=?", array("i",$user), "");
        if ($notify_email != '') {
            send_mail($notify_email, $applicationname . ": " . $lang["notify_upload_share_new_subject"], $message, "", "", "emailnotifyuploadsharenew", $templatevars);
        }
    } else {
        global $userref;
        message_add($user, $notificationmessage, $url, 0);
    }
}

/**
 * Purge all expired shares/**
 * @param  array $filteropts    Array of options to filter shares purged
 *                              "share_group"       - (int) Usergroup ref 'shared as'
 *                              "share_user"        - (int) user ID of share creator
 *                              "share_type"        - (int) 0=view, 1=upload
 *                              "share_collection"  - (int) Collection ID
 * @return string|int
 */
function purge_expired_shares($filteropts)
{
    global $userref;

    $share_group = $filteropts['share_group'] ?? null;
    $share_user = $filteropts['share_user'] ?? null;
    $share_type = $filteropts['share_type'] ?? null;
    $share_collection = $filteropts['share_collection'] ?? null;

    $conditions = array();
    $params = [];
    if ((int)$share_user > 0 && ($share_user == $userref || checkperm_user_edit($share_user))) {
        $conditions[] = "user = ?";
        $params = array_merge($params, ['i', $share_user]);
    } elseif (!checkperm('a')) {
        $conditions[] = "user = ?";
        $params = array_merge($params, ['i', $userref]);
    }

    if (!is_null($share_group) && (int)$share_group > 0  && checkperm('a')) {
        $conditions[] = "usergroup = ?";
        $params = array_merge($params, ['i', $share_group]);
    }
    if ($share_type == 0) {
        $conditions[] = "(upload=0 OR upload IS NULL)";
    } elseif ($share_type == 1) {
        $conditions[] = "upload=1";
    }
    if ((int)$share_collection > 0) {
        $conditions[] = "collection = ?";
        $params = array_merge($params, ['i', $share_collection]);
    }

    $conditional_sql = " WHERE expires < now()";
    if (count($conditions) > 0) {
        $conditional_sql .= " AND " . implode(" AND ", $conditions);
    }

    $purge_query = "DELETE FROM external_access_keys " . $conditional_sql;
    ps_query($purge_query, $params);
    return sql_affected_rows();
}

/**
 * Check if user has the appropriate access to delete a collection.
 *
 * @param   array     $collection_data   Array of collection details, typically from get_collection()
 * @param   int       $userref           Id of user
 * @param   string    $k                 External access key value
 *
 * @return  boolean   Whether the user has permission to delete the collection.
 */
function can_delete_collection(array $collection_data, $userref, $k = ""): bool
{
    return ($k == ''
            && (($userref == $collection_data['user']) || checkperm('h'))
            && $collection_data['cant_delete'] == 0)
        && $collection_data['type'] != COLLECTION_TYPE_REQUEST;
}

/**
 * Check whether the current user may purge a collection and its resources.
 *
 * @param array $collection_data Collection details from get_collection().
 * @param int $userref Current user reference.
 * @param string $k External share key, when present.
 * @return bool Whether the purge action is available to this user.
 */
function can_purge_collection(array $collection_data, int $userref, string $k = ''): bool
{
    global $collection_purge;

    return $collection_purge
        && checkperm('e0')
        && !checkperm('D')
        && can_delete_collection($collection_data, $userref, $k)
        && collection_writeable($collection_data['ref']);
}

/**
 * Send collection to administrators - used if $send_collection_to_admin is enabled
 *
 * @param  int $collection  Collection ID
 * @return boolean
 */
function send_collection_to_admin(int $collection)
{
    if (!is_int_loose($collection)) {
        return false;
    }

    global $lang, $userref, $applicationname, $baseurl, $admin_resource_access_notifications;

    // Get details about the collection:
    $collectiondata = get_collection($collection);
    $collection_name = $collectiondata['name'];
    $resources_in_collection = count(get_collection_resources($collection));

    // Only do this if it is the user's own collection
    if ($collectiondata['user'] != $userref) {
        return false;
    }

    $collectionsent = false;
    // Create a copy of the collection for admin:
    $admin_copy = create_collection(-1, $lang['send_collection_to_admin_emailedcollectionname']);
    copy_collection($collection, $admin_copy, false, false);
    $collection_id = $admin_copy;

    // Get the user (or username) of the contributor:
    $user = get_user($userref);
    if (isset($user) && trim($user['fullname']) != '') {
        $user = $user['fullname'];
    } else {
        $user = $user['username'];
    }

    // Build mail and send it:
    $subject = $applicationname . ': ' . $lang['send_collection_to_admin_emailsubject'] . $user;

    $message = $user . $lang['send_collection_to_admin_usercontributedcollection'] . "\n\n";
    $message .= $baseurl . '/pages/search.php?search=!collection' . $collection_id . "\n\n";
    $message .= $lang['send_collection_to_admin_additionalinformation'] . "\n\n";
    $message .= $lang['send_collection_to_admin_collectionname'] . $collection_name . "\n\n";
    $message .= $lang['send_collection_to_admin_numberofresources'] . $resources_in_collection . "\n\n";

    $notification_message = $lang['send_collection_to_admin_emailsubject'] . " " . $user;
    $notification_url = $baseurl . '/?c=' . $collection_id;
    $admin_notify_emails = array();
    $admin_notify_users = array();
    $notify_users = get_notification_users(array("e-1","e0"));
    foreach ($notify_users as $notify_user) {
        get_config_option(['user' => $notify_user['ref'], 'usergroup' => $notify_user['usergroup']], 'user_pref_resource_notifications', $send_message, $admin_resource_access_notifications);
        if (!$send_message) {
            continue;
        }
        get_config_option(['user' => $notify_user['ref'], 'usergroup' => $notify_user['usergroup']], 'email_user_notifications', $send_email);
        if ($send_email && $notify_user["email"] != "") {
            $admin_notify_emails[] = $notify_user['email'];
        } else {
            $admin_notify_users[] = $notify_user["ref"];
        }
    }
    foreach ($admin_notify_emails as $admin_notify_email) {
        send_mail($admin_notify_email, $subject, $message, '', '');
        $collectionsent = true;
    }
    if (count($admin_notify_users) > 0) {
        debug("sending collection to user IDs: " . implode(",", $admin_notify_users));
        message_add($admin_notify_users, $notification_message, $notification_url, 0, MESSAGE_ENUM_NOTIFICATION_TYPE_SCREEN, MESSAGE_DEFAULT_TTL_SECONDS, SUBMITTED_COLLECTION, $collection_id);
        $collectionsent = true;
    }
    return $collectionsent;
}

/**
 * Get the user's default collection, creating one if necessary
 *
 * @param  bool $setactive  Set the collection as the user's active collection?
 * @return int  collection ID
 */
function get_default_user_collection($setactive = false)
{
    global $userref;
    $usercollection = ps_value("SELECT ref value FROM collection WHERE user=? AND name LIKE 'Default Collection%' ORDER BY created ASC LIMIT 1", array("i",$userref), 0);
    if ($usercollection == 0) {
        # Create a collection for this user
        # The collection name is translated when displayed!
        $usercollection = create_collection($userref, "Default Collection", 0, 1); # Do not translate this string!
    }
    if ($setactive) {
        # set this to be the user's current collection
        ps_query("UPDATE user SET current_collection=? where ref=?", array("i",$usercollection,"i",$userref));
        set_user_collection($userref, $usercollection);
    }
    return $usercollection;
}

/**
 * Bring a smart collection up to date with its saved search, as a collection search does before listing it.
 *
 * Does nothing unless $allow_smart_collections is on and the collection has a saved search. With
 * $smart_collections_async and a PHP binary at $php_path the update is started in the background, so the caller may
 * still read the previous members. A smart featured collection is then updated at most once every two hours.
 *
 * @param int $collection Collection ID
 *
 * @return void
 */
function refresh_smart_collection(int $collection): void
{
    global $allow_smart_collections, $smart_collections_async, $smartsearch_ref_cache, $php_path, $remote_config, $host;

    if (!$allow_smart_collections) {
        return;
    }

    if (isset($smartsearch_ref_cache[$collection])) {
        $smartsearch_ref = $smartsearch_ref_cache[$collection]; // this value is pretty much constant
    } else {
        $smartsearch_ref = ps_query('SELECT savedsearch, `type` FROM collection WHERE ref = ?', ['i', $collection], '');
        $smartsearch_ref_cache[$collection] = $smartsearch_ref;
    }
    if (!isset($smartsearch_ref[0]) || $smartsearch_ref[0]['savedsearch'] == '') {
        return;
    }
    $smartsearch_collection_type = $smartsearch_ref[0]['type'];
    $smartsearch_ref = $smartsearch_ref[0]['savedsearch'];

    if (!$smart_collections_async || !isset($php_path) || !file_exists($php_path . '/php')) {
        update_smart_collection($smartsearch_ref);
        return;
    }

    if (isset($remote_config, $host)) {
        putenv("RESOURCESPACE_URL=" . $host); // To keep context if remote config is used
    }
    $command = $php_path . '/php ' . dirname(__FILE__) . '/../pages/ajax/update_smart_collection.php '
        . escapeshellarg($smartsearch_ref) . ' ' . '> /dev/null 2>&1 &';

    if ($smartsearch_collection_type !== COLLECTION_TYPE_FEATURED) {
        exec($command);
        return;
    }

    # Limit rate of updating smart collections async to avoid CPU / db connections becoming overwhelmed.
    # This can occur if smart collections are used as featured collections or dash tiles.
    # Smart collections should not be used as featured collections - use smart featured collections instead.
    $last_updated = ps_value("SELECT last_updated `value` FROM collection_savedsearch WHERE ref = ?;", array('i', $smartsearch_ref), '') ?? '1970-01-01';
    if (time() - strtotime($last_updated) < 2 * 60 * 60) {
        debug("Async skipping update of smart search ref $smartsearch_ref - last updated at $last_updated. 2 hour update interval.");
        return;
    }
    debug("Async updating smart search ref $smartsearch_ref - last updated at $last_updated.");
    exec($command);
    ps_query('UPDATE collection_savedsearch SET last_updated = NOW() WHERE ref = ?;', array('i', $smartsearch_ref));
}

/**
 * Update a smart collection with or without the $smart_collections_async option.
 *
 * @param  int   $smartsearch_ref   Id of 'savedsearch'.
 *
 * @return void
 */
function update_smart_collection(int $smartsearch_ref)
{
    if ($smartsearch_ref == 0) {
        return;
    }
    $smartsearch = ps_query("select search, collection, restypes, starsearch, archive, created, result_limit from collection_savedsearch where ref = ?", ['i', $smartsearch_ref]);
    global $smart_collections_async;

    if (isset($smartsearch[0]['search'])) {
        $smartsearch = $smartsearch[0];
        $collection = $smartsearch['collection'];
        $smartsearch_archives = $smartsearch['archive'];
        $search_all_archives = $smartsearch_archives === 'all';

        # Option to limit results;
        $result_limit = $smartsearch["result_limit"];
        if ($result_limit == "" || $result_limit == 0) {
            $result_limit = -1;
        }

        $startTime = microtime(true);
        global $smartsearch_accessoverride;

        $search_all_workflow_states_original =  $GLOBALS['search_all_workflow_states'];
        if ($search_all_archives) {
            # Search saved for all states when $search_all_workflow_states was true so make sure we always apply it for the search.
            $GLOBALS['search_all_workflow_states'] = true;
        }

        $results = do_search($smartsearch['search'], $smartsearch['restypes'], "relevance", $smartsearch_archives, $result_limit, "desc", $smartsearch_accessoverride, $smartsearch['starsearch'], false, false, "", false, true, false, false, false, null, true);

        $GLOBALS['search_all_workflow_states'] = $search_all_workflow_states_original;

        # results is a list of the current search without any restrictions
        # we need to compare against the current collection contents to minimize inserts and deletions
        $current_contents = ps_array("select resource value from collection_resource where collection= ?", ['i', $collection]);

        $results_contents = array();
        $counter = 0;
        if (!empty($results) && is_array($results)) {
            foreach ($results as $results_item) {
                if (isset($results_item['ref'])) {
                    $results_contents[] = $results_item['ref'];
                    $counter++;
                    if ($counter >= $result_limit && $result_limit != -1) {
                        break;
                    }
                }
            }
        }

        $results_contents_add = array_values(array_diff($results_contents, $current_contents));
        $current_contents_remove = array_values(array_diff($current_contents, $results_contents));

        $count_results = count($results_contents_add);
        if ($count_results > 0) {
            # Add any new resources
            debug("smart_collections" . (($smart_collections_async) ? "_async:" : ":") . " Adding $count_results resources to collection...");

            if ($smartsearch_archives !== '') {
                $smartsearch_archives = explode(",", $smartsearch_archives);

                for ($n = 0; $n < $count_results; $n++) {
                    if ($search_all_archives) {
                        add_resource_to_collection($results_contents_add[$n], $collection, true);
                    } else {
                        # Check the resource archive state
                        $archivestatus = ps_value("SELECT archive AS value FROM resource WHERE ref = ?", ["i",$results_contents_add[$n]], "");

                        if (in_array($archivestatus, $smartsearch_archives)) {
                            add_resource_to_collection($results_contents_add[$n], $collection, true);
                        }
                    }
                }
            }
        }

            $count_contents = count($current_contents_remove);
        if ($count_contents > 0) {
            # Remove any resources no longer present.
            debug("smart_collections" . (($smart_collections_async) ? "_async:" : ":") . " Removing $count_contents resources...");
            for ($n = 0; $n < $count_contents; $n++) {
                remove_resource_from_collection($current_contents_remove[$n], $collection, true);
            }
        }
            $endTime = microtime(true);
            $elapsed = $endTime - $startTime;
            debug("smart_collections" . (($smart_collections_async) ? "_async:" : ":") . " $elapsed seconds for " . $smartsearch['search']);
    }
}

/**
 * Check if the terms have been accepted for the given upload
 * Terms only need to be accepted when uploading through an upload share link
 * If uploading through an upload share link then the accepted terms have been stored in $_COOKIE["acceptedterms"]
 *
 * @param  int $collection  Collection ref
 * @param  string $k        Share key
 *
 * @return boolean          True if external upload share and terms have also been accepted
 *                          OR if not an external upload
 *                          False if external upload share and terms have NOT been accepted
 */
function check_upload_terms(int $collection, string $k): bool
{
    $keyinfo = ps_query(
        "SELECT collection,upload
            FROM external_access_keys
        WHERE access_key = ?
            AND (expires IS NULL OR expires > now())",
        array("s", $k)
    );

    $collection = get_collection($collection);

    if (
        !is_array($collection)                                                  // not uploading to collection
        || !in_array($collection["ref"], array_column($keyinfo, "collection"))    // share is not for this collection
        || (bool) $keyinfo[0]["upload"] !== true
    ) {                                 // share type not upload
        return true;
    } else {
        return array_key_exists("acceptedterms", $_COOKIE) && $_COOKIE["acceptedterms"] == 1;
    }
}

/**
 * Determines whether the current user has permission to create collections.
 *
 * This function checks for specific conditions that would prevent the user from creating collections.
 * It returns `false` if any of these conditions are met:
 * - The user has the "b" permission, which restricts collection creation.
 * - The user is anonymous and does not have a session collection.
 *
 * @return bool Returns `true` if the user can create collections; otherwise, `false`.
 */
function can_create_collections()
{
    global $anonymous_user_session_collection;
    return  !( // Return FALSE if any of these conditions are true
        checkperm("b")
         || (is_anonymous_user() && !$anonymous_user_session_collection) // User is an anonymous user
        );
}

/**
 * Determines whether the current user has permission to view the collection log.
 *
 * @param   array   $collection_data   Array of collection data, typically from get_collection()
 * 
 * @return  bool    Returns true if the collection log can be viewed by the current user.
 */
function can_view_collection_log(array $collection_data): bool
{
    global $userref, $k, $internal_share_access;
    return ($k == "" || $internal_share_access) && ($userref == $collection_data['user'] || checkperm('h'));
}

/**
 * Re-order all featured collections at a particular tree depth.
 *
 * @param null|integer parent ID of the featured collections' parent to target
 * @return array Featured collection IDs list, in the new order
 */
function reorder_all_featured_collections_with_parent(?int $parent): array
{
    $sql_where_parent = is_null($parent)
        ? new PreparedStatementQuery('IS NULL')
        : new PreparedStatementQuery('= ?', ['i', $parent]);
    $fcs_at_depth = ps_query(
        "SELECT DISTINCT c.ref,
                  c.`name`,
                  c.`type`,
                  c.parent,
                  c.order_by,
                  count(DISTINCT cr.resource) > 0 AS has_resources
             FROM collection AS c
        LEFT JOIN collection_resource AS cr ON c.ref = cr.collection
            WHERE c.`type` = ?
              AND c.parent {$sql_where_parent->sql}
         GROUP BY c.ref",
        array_merge(['i', COLLECTION_TYPE_FEATURED], $sql_where_parent->parameters)
    );

    if (!$GLOBALS['allow_fc_reorder']) {
        $fcs_at_depth = array_map('set_order_by_to_zero', $fcs_at_depth);
    }
    usort($fcs_at_depth, 'order_featured_collections');
    $new_fcs_order = array_column($fcs_at_depth, 'ref');
    sql_reorder_records('collection', $new_fcs_order);
    clear_featured_collection_cache();

    return $new_fcs_order;
}

/**
 * Fetch current resource rows in batches for the download form or archive.
 * Preserve the search order and access columns. Skip refs deleted since the search.
 * Callers still check resource and size access before using a file.
 *
 * @param array $rows Search rows or ref-only job entries.
 * @param bool $archive Apply per-resource download configuration while archiving.
 * @return Generator<int, array> Original index to resource row.
 */
function collection_download_resources(array $rows, bool $archive): Generator
{
    $previous_type = $GLOBALS['resource_type_config_override_last'] ?? 0;
    try {
        for ($start = 0; $start < count($rows); $start += SYSTEM_DATABASE_IDS_CHUNK_SIZE) {
            $batch = array_slice($rows, $start, SYSTEM_DATABASE_IDS_CHUNK_SIZE, true);
            $current = get_resource_data_batch(array_column($batch, 'ref'));
            foreach ($batch as $index => $row) {
                $ref = $row['ref'];
                if (!isset($current[$ref])) {
                    debug("Collection download skipped missing resource #{$ref}");
                    continue;
                }

                // Path lookups can truncate both caches during a long download.
                truncate_cache_arrays();
                $GLOBALS['get_resource_data_cache'][$ref] = $current[$ref];
                $GLOBALS['get_resource_path_fpcache'][$ref] = $current[$ref]['file_path'] ?? '';
                if (!isset($row['resource_type'])) {
                    $row = $current[$ref];
                }
                if ($archive) {
                    resource_type_config_override($row['resource_type'], false);
                }
                yield $index => $row;
                unset($GLOBALS['get_resource_path_fpcache'][$ref]);
            }
        }
    } finally {
        if ($archive) {
            resource_type_config_override($previous_type, false);
        }
    }
}

/**
 * Find the available download sizes for one resource, preserving the size order and plugin checks.
 *
 * @param array $resource Search or job resource row.
 * @param int $access Resource access level for the requester.
 * @param array $sizes Candidate preview sizes for that access level.
 * @return array Available size IDs as keys.
 */
function collection_download_available_sizes(array $resource, int $access, array $sizes): array
{
    global $ffmpeg_supported_extensions, $ffmpeg_audio_extensions, $restricted_full_download;

    $available = [];
    $ref = $resource['ref'];
    $type = $resource['resource_type'];
    $extension = $resource['file_extension'];
    $path = get_resource_path($ref, true, '', false, $extension);
    if (
        file_exists($path)
        && ($access === RESOURCE_ACCESS_FULL || ($access === RESOURCE_ACCESS_RESTRICTED && $restricted_full_download))
        && resource_download_allowed($ref, '', $type, -1, true)
    ) {
        $available['original'] = true;
    }

    $video = in_array($extension, $ffmpeg_supported_extensions);
    $audio = $extension === 'mp3' || in_array($extension, $ffmpeg_audio_extensions);
    foreach ($sizes as $candidate) {
        // Video and audio use a single derivative for all candidate sizes.
        if ($video) {
            $size = 'pre';
            $file_extension = $extension;
        } elseif ($audio) {
            $size = '';
            $file_extension = 'mp3';
        } else {
            $size = $candidate['id'];
            $file_extension = get_extension($resource, $size);
        }
        $path = get_resource_path($ref, true, $size, false, $file_extension);
        if (
            resource_download_allowed($ref, $size, $type, -1, true)
            && (hook('size_is_available', '', [$resource, $path, $size]) || file_exists($path))
        ) {
            $available[$candidate['id']] = true;
        }
    }
    return $available;
}

/**
 * Collect the size choices and data-only count displayed on the download form.
 *
 * @param array $rows Collection search results
 * @param string $size Requested size or largest
 * @return array Resource lists by size, count of data-only resources and most permissive access
 */
function collection_download_options(array $rows, string $size): array
{
    $size_options = [];
    $available_sizes = [];
    $data_only = 0;
    $max_access = RESOURCE_ACCESS_CONFIDENTIAL;
    foreach (collection_download_resources($rows, false) as $resource) {
        $access = get_resource_access($resource);
        $max_access = min($max_access, $access);
        $restricted = (int) ($access >= RESOURCE_ACCESS_RESTRICTED);
        $size_options[$restricted] ??= get_all_image_sizes($size === 'largest', (bool) $restricted);
        $available = collection_download_available_sizes($resource, $access, $size_options[$restricted]);
        foreach ($available as $size_id => $present) {
            $available_sizes[$size_id][] = $resource['ref'];
        }
        if (in_array($resource['resource_type'], $GLOBALS['data_only_resource_types'])) {
            $data_only++;
        }
    }
    return [$available_sizes, $data_only, $max_access];
}

/**
 * Generate a collection download ZIP file and the download filename
 *
 * @param  array $dl_data   Array of collection download options passed from collection_download.php or from the offline job
 *                          This array will be updated and passed to subsidiary functions to keep track of processed file, generate text etc.
 *                          Could be moved to an object later
 *                          [
 *                              "filename" => [the name of download file],
 *                              "collection" => [Collection ID],
 *                              "collection_resources" => [Resources to include in download],
 *                              "collectiondata" => [Collection data - from get_collection()],
 *                              "exiftool_write_option" => [Write exif data?],
 *                              "useoriginal" => [Use original if requested size not available?],
 *                              "size" => [Requested Download size ID],
 *                              "settings_id" => [Index of selected option from $collection_download_settings],
 *                              "deletion_array" => [Array of paths to delete],
 *                              "include_csv_file" => [Include metadata CSV file?],
 *                              "include_alternatives" => [Include alternative files?],
 *                              "includetext" => Include text file?,
 *                              "collection_download_tar" => [Generate a TAR file?],
 *                              "count_data_only_types" => [Count of data only resources],
 *                              "id" => [Optional unique identifier - [used to create a download.php link that is specific to the user],
 *                              "k" => External access key from download request if set
 *                          ];
 * 
 * @return array            Array of data about the created file and the download file nam, or the TAR status i.e. 
 *                          [
 *                              "filename" => [the name of download file],
 *                              "path" => [path to the zip file],
 *                              "completed" => [Set to true if a tar has been sent],
 *                          ];
 */
function process_collection_download(array $dl_data): array
{
    // Set elements that may not have been set e.g. a job created in an earlier version
    foreach (['archiver', 'collection_download_tar', 'include_alternatives', 'k'] as $unset_var) {
        if (!isset($dl_data[$unset_var])) {
            $dl_data[$unset_var] = false;
        }
    }

    $collection                 = (int) ($dl_data['collection'] ?? 0);
    $collectiondata             = $dl_data['collectiondata'] ?? [];
    // Please note re: collection_resources - the current collection resources are not retrieved here as
    // these may have changed since the download was requested. Used to be stored as "result" element
    $collection_resources       = $dl_data['collection_resources'] ?? ($dl_data['result'] ?? []);
    $size                       = (string) ($dl_data['size'] ?? "");
    $useoriginal                = (bool) ($dl_data['useoriginal'] ?? false);
    $id                         = (string) ($dl_data['id'] ?? uniqid("Col" . $collection));
    $includetext                = (bool) ($dl_data['includetext'] ?? false);
    $count_data_only_types      = (int) ($dl_data['count_data_only_types'] ?? 0);
    $settings_id                = (string) ($dl_data['settings_id'] ?? "");
    $include_csv_file           = (bool) ($dl_data['include_csv_file'] ?? false);
    $include_alternatives       = (bool) ($dl_data['include_alternatives'] ?? false);
    $collection_download_tar    = (bool) ($dl_data['collection_download_tar'] ?? false);
    $archiver                   = (bool) ($dl_data["archiver"] ?? false);
    // Set this as global -  required by write_metadata() and hooks
    global $exiftool_write_option, $p, $pextension;
    $saved_exiftool_write_option = $exiftool_write_option;
    $exiftool_write_option = $dl_data['exiftool_write_option'];

    if (empty($collectiondata) && $collection > 0) {
        $collectiondata = get_collection($collection);
    }
    if (
        empty($collectiondata)
        || empty($collection_resources)
    ) {
        debug("Missing collection data, Unable to proceed with collection download");
        return [];
    }

    $zip = false;
    if (!$collection_download_tar) {    
        // Generate a randomised path for zip file
        $extension = $archiver ? $GLOBALS["collection_download_settings"][$settings_id]["extension"] : "zip";
        $zipfile = get_temp_dir(false, 'user_downloads') . DIRECTORY_SEPARATOR . $GLOBALS["userref"] . "_" . md5($GLOBALS["username"] . $id . $GLOBALS["scramble_key"]) . "." . $extension;
        debug('Collection download : $zipfile =' . $zipfile);
        if ($GLOBALS['use_zip_extension']) {
            $zip = new ZipArchive();
            $zip->open($zipfile, ZIPARCHIVE::CREATE);
        }
    }

    $dl_data['includefiles'] = []; // Store array of files to include in download
    $dl_data['deletion_array'] = [];
    $dl_data['filenames'] = [];
    $dl_data['filename_index'] = [];
    $dl_data['used_resources'] = [];
    $dl_data['subbed_original_resources'] = [];
    $dl_data['available_sizes'] = [];
    $allsizes = get_all_image_sizes(true);
    $rescount = count($collection_resources);

    if ($includetext) { 
        // Initiate text file
        $dl_data['text'] = i18n_get_collection_name($collectiondata) . "\r\n" .
        $GLOBALS["lang"]["downloaded"] . " " . nicedate(date("Y-m-d H:i:s"), true, true) . "\r\n\r\n" .
        $GLOBALS["lang"]["contents"] . ":\r\n\r\n";
        if ($size == "") {
            $dl_data['sizetext'] = "";
        } else {
            $dl_data['sizetext'] = "-" . $size;
        }
    }

    $resources_for_log_update = array();

    foreach (collection_download_resources($collection_resources, true) as $n => $resource_row) {
        $skipresource = false;
        $resource_added = false;
        if (!isset($collection_resources[$n]['resource_type'])) {
            $collection_resources[$n] = $resource_row;
            $dl_data['collection_resources'][$n] = $resource_row;
        }

        $copy = false;
        $ref = $collection_resources[$n]['ref'];
        $access = get_resource_access($collection_resources[$n]);
        $use_watermark = check_use_watermark();
        $subbed_original = false;

        // Do not download resources without proper access level
        if ($access > 1) {
            debug('Collection download : skipping resource ID ' . $ref . ' user ID ' . $GLOBALS["userref"] . ' does not have access to this resource');
            continue;
        }

        // Get all possible sizes for this resource. 
        // If largest available has been requested then include internal or user could end up with no file depite being able to see the preview
        $sizes = array_filter($allsizes, function ($availsize) use ($access, $size) {
            return 
                ($availsize["allow_restricted"] || $access === 0)
                && ((int) $availsize["internal"] === 0 || $size == "largest");
        });

        $available = collection_download_available_sizes($resource_row, $access, $sizes);
        foreach ($available as $size_id => $present) {
            $dl_data['available_sizes'][$size_id][] = $ref;
        }

        if (empty($dl_data['available_sizes'])) {
            debug('Collection download : skipping resource ID ' . $ref . ' no sizes available');
            continue;
        }

        // Check which size to use
        if ($size == "largest") {
            // Preserve the collection's size order without scanning every previous ref per size.
            $usesize = '';
            if (!isset($available['original'])) {
                foreach (array_keys($dl_data['available_sizes']) as $candidate) {
                    if (isset($available[$candidate])) {
                        $usesize = $candidate;
                    }
                }
            }
        } else {
            $usesize = ($size == 'original') ? "" : $size;
        }

        if (in_array($collection_resources[$n]['file_extension'], $GLOBALS["ffmpeg_supported_extensions"]) && $usesize !== '') {
            // Supported video formats will only have a pre sized derivative
            $pextension = $GLOBALS["ffmpeg_preview_extension"];
            $p = get_resource_path($ref, true, 'pre', false, $pextension, -1, 1);
            $usesize = 'pre';
        } elseif (in_array($collection_resources[$n]['file_extension'], array_merge($GLOBALS["ffmpeg_audio_extensions"], ['mp3'])) && $usesize !== '') {
            // Supported audio formats are ported to mp3
            $pextension = 'mp3';
            $p = get_resource_path($ref, true, '', false, 'mp3', -1, 1);
            $usesize = '';
        } else {
            $pextension = get_extension($collection_resources[$n], $usesize);
            $p = get_resource_path($ref, true, $usesize, false, $pextension, -1, 1, $use_watermark);
        }

        $target_exists = file_exists($p);
        $replaced_file = false;

        $new_file = hook('replacedownloadfile', '', array($collection_resources[$n], $usesize, $pextension, $target_exists));
        if (
            $new_file != ''
            && $p != $new_file
        ) {
            $p = $new_file;
            $dl_data['deletion_array'][] = $p;
            $replaced_file = true;
            $target_exists = file_exists($p);
        } elseif (
            !$target_exists
            && $useoriginal
            && resource_download_allowed($ref, '', $collection_resources[$n]['resource_type'], -1, true)
        ) {
            // This size doesn't exist, so we'll try using the original instead
            $p = get_resource_path($ref, true, '', false, $collection_resources[$n]['file_extension'], -1, 1, $use_watermark);
            $pextension = $collection_resources[$n]['file_extension'];
            $subbed_original = true;
            $dl_data['subbed_original_resources'][] = $ref;
            $target_exists = file_exists($p);
        }

        if (!isset($pextension) || trim($pextension) == "") {
            $pextension = parse_filename_extension($p);
        }

        // Move to next resource if file doesn't exist or restricted access and user doesn't have access to the requested size
        if (
            !(
                (
                    ($target_exists && $access == 0)
                    || (
                        $target_exists
                        && $access == 1
                        && (image_size_restricted_access($size) || ($usesize == '' && $GLOBALS["restricted_full_download"]))
                    )
                )
                && resource_download_allowed($ref, $usesize, $collection_resources[$n]['resource_type'], -1, true)
            )
        ) {
            debug('Collection download : Skipping resource ID ' . (int) $ref
                . ' file inaccessible to user - $target_exists = ' . $target_exists
                . ', $access = ' . $access
                . ', image_size_restricted_access(' . $size . ') = ' . image_size_restricted_access($size)
                . ', $usesize = ' . $usesize
                . ', $restricted_full_download = ' . $GLOBALS["restricted_full_download"]
                . ', resource_download_allowed() = ' . resource_download_allowed($ref, $usesize, $collection_resources[$n]['resource_type'], -1, true)
            );
            // Set to skip, although alternative files may still be available
            $skipresource = true;
        }        
        
        $tmpfile = false;
        if (!$skipresource) {
            $dl_data['used_resources'][] = $ref;
            if ($exiftool_write_option && !$collection_download_tar) {
                $tmpfile = write_metadata($p, $ref, $id);
                if ($tmpfile !== false && file_exists($tmpfile)) {
                    // File already in tmp, just rename it
                    $p = $tmpfile; 
                } elseif (!$replaced_file) {
                    // Copy the file from filestore rather than renaming
                    $copy = true; 
                }
            }

            // If using original filenames when downloading, copy the file to new location so the name is included.
            $filename = get_download_filename($ref, $usesize, 0, $pextension);
            collection_download_use_original_filenames_when_downloading(
                $dl_data,
                $filename,
                $ref,
                $pextension,
                $p,
                $copy,
            );

            if (hook("downloadfilenamealt")) {
                $filename = hook("downloadfilenamealt");
            }
            if ($includetext) {
                $addtext = collection_download_process_text_file($dl_data, $ref, $filename, $subbed_original);
                $dl_data['text'] .= $addtext;
            }

            hook('modifydownloadfile', "", [$collection_resources[$n]]);
            if ($collection_download_tar) {
                $usertempdir = get_temp_dir(false, "rs_" . $GLOBALS["userref"] . "_" . $id);
                debug("collection_download adding symlink: " . $p . " - " . $usertempdir . DIRECTORY_SEPARATOR . $filename);
                $GLOBALS["use_error_exception"] = true;
                try {
                    $resource_added = is_file($p)
                        && is_readable($p)
                        && symlink($p, $usertempdir . DIRECTORY_SEPARATOR . $filename);
                } catch (Throwable $e) {
                    debug("process_collection_download(): Unable to create symlink for resource $ref {$e->getMessage()}");
                    return [];
                }
                unset($GLOBALS["use_error_exception"]);
            } elseif ($GLOBALS['use_zip_extension']) {
                debug("Adding $p - ($filename) for ref " . $ref . " to " . $zip->filename);
                set_processing_message((string) ($n+1 . "/" . $rescount . " " . $GLOBALS["lang"]["filesaddedtozip"]));
                $success = $zip->addFile($p, $filename);
                $resource_added = $success;
                debug('Collection download : Added resource ' . $ref . ' to zip archive = ' . ($success ? 'true' : 'false'));
            } elseif (is_file($p) && is_readable($p)) {
                $dl_data['includefiles'][] = $p;
                $resource_added = true;
            }
        }

        if ($include_alternatives) {
            debug("Processing alternative files for resource $ref");
            // Process alternatives
            $alternatives = get_alternative_files($ref);
            foreach ($alternatives as $alternative) {
                $alternative_size = $usesize;
                $pextension = get_extension($alternative, $alternative_size);
                debug("Processing alternative file {$alternative['ref']} for resource $ref, extension: $pextension");
                $p = get_resource_path(
                    $ref,
                    true,
                    $alternative_size,
                    false,
                    $pextension,
                    true,
                    1,
                    $use_watermark,
                    '',
                    $alternative['ref']
                );
                $target_exists = file_exists($p);
                if (
                    !$target_exists
                    && ($useoriginal || in_array("format_chooser", $GLOBALS["plugins"]))
                    && resource_download_allowed($ref, '', $collection_resources[$n]['resource_type'], $alternative["ref"], true)
                ) {
                    debug("Using original alternative file for alternative file {$alternative['ref']}");
                    // This size doesn't exist, so we'll try using the original instead
                    // Always use original if using format chooser as the option is not then available and dynamically generating custom sizes is not supported for alternatives
                    $p = get_resource_path($ref, true, '', false, $alternative['file_extension'], -1, 1, $use_watermark, '', $alternative["ref"]);
                    $pextension = $alternative['file_extension'];
                    $target_exists = file_exists($p);
                    $alternative_size = "";
                }

                debug("Using filepath $p for alternative ref " . $alternative["ref"]);
                if (
                    $target_exists
                    && resource_download_allowed(
                        $ref,
                        $alternative_size,
                        $collection_resources[$n]['resource_type'],
                        $alternative['ref'],
                        true
                    )
                ) {
                    $download_filename_format_saved = $GLOBALS["download_filename_format"];
                    if (strpos($GLOBALS["download_filename_format"], "%alternative") === false) {
                        // To be safe, add in the alternative ID if not present in configured download filename format or
                        // it may conflict with the primary resource file
                        $GLOBALS["download_filename_format"] = str_replace(
                            ".%extension",
                            "%alternative.%extension",
                            $GLOBALS["download_filename_format"]
                        );
                    }
                    $filename = get_download_filename($ref, $alternative_size, $alternative["ref"], $pextension);
                    $GLOBALS["download_filename_format"] = $download_filename_format_saved;

                    collection_download_use_original_filenames_when_downloading(
                        $dl_data,
                        $filename,
                        $ref,
                        $pextension,
                        $p,
                        $copy,
                    );

                    debug("Adding $p ($filename) for alternative ref " . $alternative["ref"]);
                    set_processing_message((string) ($n+1 . "/" . $rescount . " " . $GLOBALS["lang"]["filesaddedtozip"]));
                    if ($collection_download_tar) {
                        debug("collection_download adding symlink: " . $p . " - " . $usertempdir . DIRECTORY_SEPARATOR . $filename);
                        $GLOBALS["use_error_exception"] = true;
                        try {
                            $success = is_file($p)
                                && is_readable($p)
                                && symlink($p, $usertempdir . DIRECTORY_SEPARATOR . $filename);
                            $resource_added = $success || $resource_added;
                        } catch (Throwable $e) {
                            debug("process_collection_download(): Unable to create symlink for ref {$ref},
                                alternative file {$alternative["ref"]}{$e->getMessage()}");
                            continue;
                        }
                        unset($GLOBALS["use_error_exception"]);
                    } elseif($archiver) {
                        if (is_file($p) && is_readable($p)) {
                            $dl_data["includefiles"][] = $p;
                            $resource_added = true;
                        }
                    } else {
                        $success = $zip->addFile($p, $filename);
                        $resource_added = $success || $resource_added;
                        debug('Collection download : Added resource ' . $ref . ' to zip archive = ' . ($success ? 'true' : 'false'));
                    }
                } else {
                    debug("No file found for alternative ref " . $alternative["ref"]);

                }
            }
        }
        if ($resource_added) {
            $resources_for_log_update[$ref] = $tmpfile;
        } elseif ($tmpfile !== false && file_exists($tmpfile)) {
            $dl_data['deletion_array'][] = $tmpfile;
        }
    }

    foreach ($resources_for_log_update as $resource_to_log_update => $tmpfile) {
       collection_download_log_resource_ready($dl_data, $tmpfile, $resource_to_log_update);
    }

    if (0 < $count_data_only_types) {
        collection_download_process_data_only_types($dl_data, $zip);
    }
    if (isset($filename) && "" != $filename) {
        collection_download_process_summary_notes($dl_data, $filename, $zip);
    }
    if ($include_csv_file == 'yes') {
        collection_download_process_csv_metadata_file($dl_data, $zip);
    }

    if ($collection_download_tar) {
        $suffix = '.tar';
    } elseif ($archiver) {
        $suffix = '.' . $GLOBALS["collection_download_settings"][$settings_id]['extension'];
    } else {
        $suffix = '.zip';
    }
    $filename = "";
    collection_download_process_collection_download_name($filename, $collection, $size, $suffix, $collectiondata);
    $completed = collection_download_process_archive_command($dl_data, $zip, $filename, $zipfile);
    collection_download_clean_temp_files($dl_data['deletion_array']);

    // Reset global 
    $exiftool_write_option = $saved_exiftool_write_option;

    return [
        "filename"  => $filename,
        "path"      => $zipfile,
        "completed" => $completed,
    ];
}


/**
 * Return metadata field types supported by inline collection sheet editing.
 *
 * @return int[] Metadata field type IDs supported by the sheet editor.
 */
function collection_sheet_field_types(): array
{
    return [
        FIELD_TYPE_TEXT_BOX_SINGLE_LINE,
        FIELD_TYPE_TEXT_BOX_MULTI_LINE,
        FIELD_TYPE_CHECK_BOX_LIST,
        FIELD_TYPE_DROP_DOWN_LIST,
        FIELD_TYPE_DATE_AND_OPTIONAL_TIME,
        FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE,
        FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE,
        FIELD_TYPE_CATEGORY_TREE,
        FIELD_TYPE_EXPIRY_DATE,
        FIELD_TYPE_DYNAMIC_KEYWORDS_LIST,
        FIELD_TYPE_DATE,
        FIELD_TYPE_RADIO_BUTTONS,
        FIELD_TYPE_WARNING_MESSAGE,
        FIELD_TYPE_DATE_RANGE,
    ];
}

/**
 * Check whether a resource is eligible for sheet editing. Locks are presented separately.
 *
 * @param array $resource Resource data from a permitted collection search.
 * @return bool True when the resource type and metadata can be edited.
 */
function collection_sheet_resource_editable(array $resource): bool
{
    return !checkperm('T' . $resource['resource_type'])
        && !resource_file_readonly($resource['ref'])
        && get_edit_access($resource['ref'], (int) $resource['archive'], $resource);
}

/**
 * Get the configured upper limit for opening a collection in Edit as sheet.
 *
 * @return int Maximum collection membership accepted by the sheet.
 */
function collection_sheet_resource_limit(): int
{
    return max(1, (int) $GLOBALS['collection_sheet_max_resources']);
}

/**
 * Check whether this is the signed-in user's private post-upload review collection.
 *
 * @param int $collection Collection reference.
 * @return bool Whether to use the upload review workflow.
 */
function collection_sheet_is_upload_review(int $collection): bool
{
    global $userref, $k;

    return (int) $userref > 0 && $collection === -(int) $userref && ($k ?? '') === '';
}

/**
 * Validate all members of the current user's upload review batch before removing any from review.
 *
 * @param int $collection Review collection reference.
 * @param string $collection_add Destination selected during upload (already populated by the uploader).
 * @param string $return_url Optional internal completion URL.
 * @return array HTTP status and response data containing either errors or the completion URL.
 */
function finish_collection_sheet_review(int $collection, string $collection_add, string $return_url): array
{
    global $lang;

    $denied = ['status' => 403, 'data' => ['errors' => [$lang['sheet_resource_unavailable']]]];
    if (!collection_sheet_is_upload_review($collection) || !collection_writeable($collection)) {
        return $denied;
    }
    if (!db_begin_transaction(__FUNCTION__, true)) {
        return ['status' => 500, 'data' => ['errors' => [$lang['sheet_failed']]]];
    }
    $committed = false;
    try {
        // Serialise completion requests and keep membership stable while validating this batch.
        $members = ps_array(
            'SELECT resource AS value FROM collection_resource WHERE collection = ? LIMIT ? FOR UPDATE',
            ['i', $collection, 'i', collection_sheet_resource_limit() + 1]
        );
        if ($members === [] || count($members) > collection_sheet_resource_limit()) {
            return $denied;
        }
        $resources = get_collection_sheet_resources($collection);
        if (!$resources || array_diff($members, array_keys($resources)) || count($members) !== count($resources)) {
            return $denied;
        }
        $current = get_resource_data_batch($members);
        if (count($current) !== count($members)) {
            return $denied;
        }
        $errors = [];
        foreach ($current as $ref => $resource) {
            $owner = collection_sheet_lock_owner($resource);
            $issues = $owner ? [get_resource_lock_message($owner)] : upload_review_field_errors($resource);
            if ($issues !== []) {
                $errors[] = $lang['resourceid'] . ' ' . $ref . ': ' . implode('; ', $issues);
            }
        }
        if ($errors !== []) {
            return ['status' => 422, 'data' => ['errors' => $errors]];
        }
        foreach (array_keys($resources) as $ref) {
            if (remove_resource_from_collection($ref, $collection) !== true) {
                return $denied;
            }
        }
        $committed = db_end_transaction(__FUNCTION__, true);
        if (!$committed) {
            return ['status' => 500, 'data' => ['errors' => [$lang['sheet_failed']]]];
        }
        $url = is_internal_url($return_url) && $return_url !== ''
            ? $return_url : get_upload_review_complete_url((int) reset($resources)['archive'], $collection_add);
        return ['status' => 200, 'data' => ['url' => $url]];
    } finally {
        if (!$committed) {
            db_rollback_transaction(__FUNCTION__, true);
        }
    }
}

/**
 * Build the standard destination after the signed-in user finishes upload review.
 *
 * @param int $archive Workflow state of the uploaded resources.
 * @param string $collection_add Destination selected during upload.
 * @return string Contributions URL, including the review prompt when applicable.
 */
function get_upload_review_complete_url(int $archive, string $collection_add): string
{
    global $baseurl, $userref;

    $params = [
        'search' => '!contributions' . $userref,
        'order_by' => 'resourceid',
        'sort' => 'DESC',
        'archive' => $archive,
        'refreshcollectionframe' => 'true',
        'resetlockedfields' => 'true',
        'collection_add' => $collection_add,
    ];
    if ($archive === -2 && checkperm('e-1')) {
        $params['promptsubmit'] = 'true';
    }
    return generateURL($baseurl . '/pages/search.php', $params);
}

/**
 * Return the editable, visible resources in a collection, including rows locked by other users.
 *
 * @param int      $collection   Collection reference.
 * @param int|null $member_count Actual collection membership count.
 * @return array|false Resource data keyed by reference, or false if the collection is inaccessible.
 */
function get_collection_sheet_resources(int $collection, ?int &$member_count = null): array|false
{
    global $system_read_only, $default_collection_sort, $k, $internal_share_access;
    global $search_all_workflow_states, $usersearchfilter;

    if ($system_read_only || (($k ?? '') !== '' && !$internal_share_access) || !collection_readable($collection)) {
        return false;
    }

    $maximum = collection_sheet_resource_limit();
    $member_count = (int) get_collection_resources($collection, count_only: true);
    if ($member_count === 0 || $member_count > $maximum) {
        return [];
    }

    // Match standard upload review when newly uploaded resources have no metadata for search filters yet.
    $review = collection_sheet_is_upload_review($collection);
    $previous = [$search_all_workflow_states, $usersearchfilter];
    if ($review) {
        $search_all_workflow_states = true;
        $usersearchfilter = '';
    }
    try {
        // Structured search results have no padded rows, and the SQL query only fetches a bounded number.
        $search = do_search(
            '!collection' . $collection,
            order_by: $default_collection_sort,
            fetchrows: [0, $maximum],
            sort: 'ASC',
            stats_logging: false
        );
    } finally {
        if ($review) {
            [$search_all_workflow_states, $usersearchfilter] = $previous;
        }
    }
    if (!is_array($search)) {
        return [];
    }
    $member_count = max($member_count, (int) ($search['total'] ?? 0));
    if ($member_count > $maximum) {
        return [];
    }
    $results = array_column(array_filter($search['data'] ?? $search, 'is_array'), null, 'ref');
    $members = get_collection_resources($collection, array_keys($results));
    $valid = array_intersect_key($results, array_fill_keys($members ?: [], true));
    return array_filter($valid, collection_sheet_resource_editable(...));
}

/**
 * Prepare sheet metadata using the same field visibility checks as the resource editor.
 *
 * @param int      $resource  Resource reference.
 * @param int|null $field_ref Restrict preparation to a single field when given.
 * @param bool     $preview   Keep only the compact cell data needed to display a row.
 * @return array Metadata keyed by field reference.
 */
function get_collection_sheet_fields(int $resource, ?int $field_ref = null, bool $preview = false): array
{
    global $use, $display_check_data, $FIXED_LIST_FIELD_TYPES;

    $previous = [$use, $display_check_data, $GLOBALS['ref'] ?? null, $GLOBALS['resource'] ?? null];
    $use = $GLOBALS['ref'] = $resource;
    $GLOBALS['resource'] = get_resource_data($resource);
    $display_check_data = null;
    try {
        $fields = get_resource_field_data($resource, false, true, null, false, false, false, false);
        $result = [];
        $inline_types = collection_sheet_field_types();

        foreach ($fields ?: [] as $index => $field) {
            $id = (int) $field['ref'];
            if (
                ($field_ref !== null && $id !== $field_ref)
                || !is_field_displayed($field)
                || !check_display_condition($index, $field, $fields, false, $resource, use_submitted_values: false)
            ) {
                continue;
            }

            $field['editable'] = in_array((int) $field['type'], $inline_types, true)
                && !hook('collection_sheet_requires_full_editor', '', [$id, (int) $GLOBALS['resource']['resource_type']]);
            if ($preview) {
                $field = [
                    'title' => $field['title'],
                    'editable' => $field['editable'],
                    'omit_when_copying' => $field['omit_when_copying'],
                    'preview' => collection_sheet_field_preview($field),
                    'tab' => $field['tab'] ?? 1,
                    'global' => $field['global'],
                    'resource_types' => $field['resource_types'],
                    'order_by' => $field['order_by'],
                ];
            } else {
                $nodes = (in_array($field['type'], $FIXED_LIST_FIELD_TYPES) || (int) $field['type'] === FIELD_TYPE_DATE_RANGE)
                    ? get_resource_nodes($resource, $id) : [];
                $field['checksum'] = get_resource_field_checksum($field, $nodes);
            }
            $result[$id] = $field;
        }
        return $result;
    } finally {
        [$use, $display_check_data, $GLOBALS['ref'], $GLOBALS['resource']] = $previous;
    }
}

/**
 * Render all selected options or a bounded text preview for a sheet cell.
 *
 * @param array $field Field data from get_resource_field_data().
 * @return string HTML for the sheet preview.
 */
function collection_sheet_field_preview(array $field): string
{
    global $FIXED_LIST_FIELD_TYPES;

    if (in_array((int) $field['type'], $FIXED_LIST_FIELD_TYPES, true) && !empty($field['nodes_values'])) {
        $nodes = array_map(
            static fn(string $name): array => [
                'name' => i18n_get_translated($name),
            ],
            $field['nodes_values']
        );
        return render_fixed_list_as_pills($nodes, false);
    }

    $value = i18n_get_translated((string) ($field['value'] ?? ''));
    if ((int) $field['type'] === FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE && $value !== strip_tags($value)) {
        if (strlen($value) > 4000) {
            // Bound the fragment before parsing. The sanitiser closes any open formatting tags.
            $value = preg_replace('/<[^>]*$/s', '', mb_strcut($value, 0, 4000, 'UTF-8')) . '…';
        }
        return strip_tags_and_attributes($value, ['a'], ['href', 'target', 'rel', 'title']);
    }
    return escape(mb_strimwidth($value, 0, 500, '…', 'UTF-8'));
}

/**
 * Return the lock owner when another user has locked the resource.
 *
 * @param array $resource Current resource data.
 * @return int Lock owner, or zero when the current user can edit.
 */
function collection_sheet_lock_owner(array $resource): int
{
    global $userref;

    $owner = (int) ($resource['lock_user'] ?? 0);
    return $owner > 0 && $owner !== (int) $userref ? $owner : 0;
}

/**
 * Authorise access to an inline editor using current permissions, membership and lock state.
 *
 * @param array $resources Visible collection resources keyed by reference.
 * @param int $resource Resource reference.
 * @param int $field Metadata field reference.
 * @return array HTTP status with the field and resource on success, or a message on denial.
 */
function get_collection_sheet_editor(array $resources, int $resource, int $field): array
{
    global $lang;

    $current = isset($resources[$resource]) ? get_resource_data($resource, false) : false;
    if (!$current || !collection_sheet_resource_editable($current)) {
        return ['status' => 403, 'message' => $lang['sheet_resource_unavailable']];
    }
    $owner = collection_sheet_lock_owner($current);
    if ($owner > 0) {
        return ['status' => 403, 'message' => get_resource_lock_message($owner)];
    }
    $metadata = get_collection_sheet_fields($resource, $field)[$field] ?? null;
    if (!$metadata || !$metadata['editable']) {
        return ['status' => 403, 'message' => $lang['sheet_cell_unavailable']];
    }
    return ['status' => 200, 'resource' => $current, 'field' => $metadata];
}

/**
 * Validate a sheet date draft before the standard save routine fills in missing parts.
 * An optional field can be cleared. A partial date must contain consecutive parts starting with the year.
 *
 * @param string $prefix Form input name without a date-part suffix.
 * @param bool $required Whether an empty date is forbidden.
 * @return bool Whether the submitted date and optional time are valid.
 */
function collection_sheet_valid_date_parts(string $prefix, bool $required): bool
{
    $parts = [];
    $missing = false;
    foreach (['y', 'm', 'd', 'h', 'i'] as $part) {
        $value = getval($prefix . '-' . $part, '', false, static fn($input) => true);
        if ($value === '') {
            $missing = true;
            continue;
        }
        $pattern = $part === 'y' ? '/^-?[0-9]{1,4}$/D' : '/^[0-9]{2}$/D';
        if ($missing || !is_string($value) || !preg_match($pattern, $value)) {
            return false;
        }
        $parts[$part] = (int) $value;
    }
    if ($parts === []) {
        return !$required;
    }
    // checkdate requires a positive year. The leap-year divisibility tests also apply to its magnitude.
    return $parts['y'] !== 0
        && checkdate($parts['m'] ?? 1, $parts['d'] ?? 1, abs($parts['y']))
        && ($parts['h'] ?? 0) < 24 && ($parts['i'] ?? 0) < 60;
}

/**
 * Save the submitted sheet cell through the standard metadata save pipeline.
 *
 * Reads the submitted resource, field, value and checksum from the request.
 * Returns response data without emitting output.
 *
 * @param array $resources Editable resource data arrays for the collection.
 *
 * @return array{status: int, data: array{errors: array, checksum?: string, preview?: string, multiple?: bool}} HTTP status and JSON response data.
 */
function save_collection_sheet_cell(array $resources): array
{
    global $lang;

    $resource = (int) getval('resource', 0, true);
    $field = (int) getval('field', 0, true);
    $editor = get_collection_sheet_editor($resources, $resource, $field);
    if ($editor['status'] !== 200) {
        return ['status' => $editor['status'], 'data' => ['errors' => [$editor['message']]]];
    }
    $metadata = $editor['field'];
    // Pass only this cell to the standard editor's save pipeline.
    $prefix = 'field_' . $field;
    $type = (int) $metadata['type'];
    $keys = [$prefix, $prefix . '_checksum', $prefix . '-y', $prefix . '-m', $prefix . '-d', $prefix . '-h', $prefix . '-i'];
    if ((int) $metadata['type'] === FIELD_TYPE_DATE_RANGE) {
        foreach (['_start-y', '_start-m', '_start-d', '_end-y', '_end-m', '_end-d', '_edtf'] as $suffix) {
            $keys[] = $prefix . $suffix;
        }
    }
    if (getval($prefix . '_checksum', '') === '') {
        return ['status' => 400, 'data' => ['errors' => [$lang['save-conflict-error']]]];
    }
    global $ref, $use, $display_check_data;
    $previous = [$_POST, $ref, $use, $GLOBALS['resource'] ?? null, $display_check_data];
    try {
        $nodes = getval('nodes', [], false, 'is_array');
        $_POST = array_intersect_key($_POST, array_flip($keys));
        $_POST['nodes'] = [$field => $nodes[$field] ?? ''];
        $_POST[$prefix . '_displayed'] = 'block';
        $ref = $use = $resource;
        $GLOBALS['resource'] = $editor['resource'];
        $display_check_data = null;
        resource_type_config_override($editor['resource']['resource_type']);
        if (
            in_array($type, [FIELD_TYPE_DATE, FIELD_TYPE_EXPIRY_DATE, FIELD_TYPE_DATE_AND_OPTIONAL_TIME], true)
            && !($type === FIELD_TYPE_DATE && $GLOBALS['use_native_input_for_date_field'])
            && !collection_sheet_valid_date_parts($prefix, (bool) $metadata['required'])
        ) {
            return ['status' => 400, 'data' => ['errors' => [$lang['invalid_date_generic']]]];
        }
        $errors = save_resource_data($resource, false, $field, persisted_conditions: true);
    } finally {
        [$_POST, $ref, $use, $GLOBALS['resource'], $display_check_data] = $previous;
    }
    $saved = get_collection_sheet_fields($resource, $field)[$field] ?? $metadata;
    return ['status' => 200, 'data' => [
        'errors' => is_array($errors) ? $errors : [],
        'checksum' => $saved['checksum'],
        'preview' => collection_sheet_field_preview($saved),
        'multiple' => collection_sheet_can_add_options($saved),
    ]];
}

/**
 * Identify the collection resources that match a field's configured resource types.
 *
 * @param array $resources Current resource records keyed by reference.
 * @param array $field Field metadata from get_collection_sheet_fields().
 * @return array Matching resource records with their original keys.
 */
function collection_sheet_field_resources(array $resources, array $field): array
{
    if ($field['global']) {
        return $resources;
    }
    $types = array_fill_keys(explode(',', $field['resource_types']), true);
    return array_filter($resources, static fn(array $resource): bool => isset($types[$resource['resource_type']]));
}

/**
 * @param array $field Metadata definition including the field type and selection constraint.
 * @return bool Whether a sheet bulk edit can merge this field's selected options.
 */
function collection_sheet_can_add_options(array $field): bool
{
    return empty($field['field_constraint']) && in_array((int) $field['type'], [
        FIELD_TYPE_CHECK_BOX_LIST, FIELD_TYPE_CATEGORY_TREE, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST,
    ], true);
}

/**
 * Copy a saved sheet field to the other collection resources of applicable types.
 * Preflight permissions and field availability before making changes.
 * Unlike save_resource_data_multi(), this copies one persisted cell and checks each target's
 * display conditions and checksum through save_resource_data() rather than applying batch edit modes.
 */
function set_collection_sheet_field_for_all(int $collection, array $resources): array
{
    global $lang, $FIXED_LIST_FIELD_TYPES, $DATE_FIELD_TYPES;

    $source = (int) getval('resource', 0, true);
    $field = (int) getval('field', 0, true);
    $prefix = 'field_' . $field;
    $source_checksum = getval($prefix . '_checksum', '');
    $member_count = get_collection_resources($collection, count_only: true);
    if ($member_count > COLLECTION_SHEET_MAX_BULK) {
        $message = str_replace('[count]', (string) COLLECTION_SHEET_MAX_BULK, $lang['sheet_bulk_limit']);
        return ['status' => 403, 'data' => ['errors' => [$message]]];
    }
    $resource_refs = array_column($resources, 'ref');
    if (
        !isset($resources[$source])
        || count($resource_refs) !== $member_count
        || get_collection_resources($collection, $resource_refs, count_only: true) !== $member_count
    ) {
        return ['status' => 403, 'data' => ['errors' => [$lang['sheet_bulk_unavailable']]]];
    }

    $editor = get_collection_sheet_editor($resources, $source, $field);
    if ($editor['status'] !== 200) {
        return ['status' => $editor['status'], 'data' => ['errors' => [$editor['message']]]];
    }
    $metadata = $editor['field'];
    $mode = $_POST['sheet_mode'] ?? 'replace';
    if (!empty($metadata['omit_when_copying'])) {
        return ['status' => 403, 'data' => ['errors' => [$lang['sheet_bulk_unavailable']]]];
    }
    if (!in_array($mode, ['add', 'replace'], true) || ($mode === 'add' && !collection_sheet_can_add_options($metadata))) {
        return ['status' => 400, 'data' => ['errors' => [$lang['sheet_bulk_unavailable']]]];
    }
    $current_resources = get_resource_data_batch($resource_refs);
    if (count($current_resources) !== $member_count) {
        return ['status' => 403, 'data' => ['errors' => [$lang['sheet_bulk_unavailable']]]];
    }
    $targets = collection_sheet_field_resources($current_resources, $metadata);
    unset($targets[$source]);
    if ($targets === []) {
        return ['status' => 400, 'data' => ['errors' => [$lang['sheet_bulk_no_targets']]]];
    }

    if (isset($_POST['sheet_target_count']) && (string) count($targets) !== getval('sheet_target_count', '')) {
        return ['status' => 409, 'data' => ['errors' => [$lang['sheet_bulk_count_changed']]]];
    }

    $locks = [];
    foreach ($targets as $ref => $resource) {
        if (!collection_sheet_resource_editable($resource)) {
            return ['status' => 403, 'data' => ['errors' => [$lang['sheet_bulk_unavailable']]]];
        }
        if (collection_sheet_lock_owner($resource)) {
            $locks[] = $ref;
        }
    }
    if ($locks !== []) {
        $message = strtr($lang['sheet_locked_resources'], [
            '[count]' => (string) count($locks),
            '[refs]' => implode(', ', array_slice($locks, 0, 20)),
        ]);
        if (count($locks) > 20) {
            $message .= ' ' . str_replace('[count]', (string) (count($locks) - 20), $lang['sheet_more_locked']);
        }
        return ['status' => 403, 'data' => ['errors' => [$message]]];
    }

    $checksums = [];
    foreach (array_keys($targets) as $ref) {
        $target = get_collection_sheet_fields($ref, $field)[$field] ?? null;
        if (!$target || !$target['editable'] || !empty($target['omit_when_copying'])) {
            $message = str_replace('[resource]', (string) $ref, $lang['sheet_bulk_field_unavailable']);
            return ['status' => 403, 'data' => ['errors' => [$message]]];
        }
        $checksums[$ref] = $target['checksum'];
    }
    if ($source_checksum === '' || $source_checksum !== $metadata['checksum']) {
        return ['status' => 409, 'data' => ['errors' => [$lang['save-conflict-error']]]];
    }

    // Read the persisted source value, rather than trusting a value supplied by the browser.
    $values = [$prefix => (string) ($metadata['value'] ?? '')];
    if (in_array($metadata['type'], $FIXED_LIST_FIELD_TYPES)) {
        $values['nodes'] = [$field => get_resource_nodes($source, $field)];
    } elseif ((int) $metadata['type'] === FIELD_TYPE_DATE_RANGE) {
        $dates = array_map('trim', explode(',', $values[$prefix]));
        sort($dates, SORT_STRING);
        foreach (['_start', '_end'] as $index => $bound) {
            $parts = explode('-', $dates[$index] ?? '');
            foreach (['y', 'm', 'd'] as $offset => $part) {
                $values[$prefix . $bound . '-' . $part] = $parts[$offset] ?? '';
            }
        }
    } elseif (in_array($metadata['type'], $DATE_FIELD_TYPES)) {
        $parts = preg_split('/[- :]/', ltrim($values[$prefix], '-'));
        if (str_starts_with($values[$prefix], '-')) {
            $parts[0] = '-' . $parts[0];
        }
        foreach (['y', 'm', 'd', 'h', 'i'] as $index => $part) {
            $value = $parts[$index] ?? '';
            // Stored partial dates use zero placeholders for missing months and days.
            $values[$prefix . '-' . $part] = in_array($part, ['m', 'd'], true) && $value === '00' ? '' : $value;
        }
    }

    $existing_nodes = $mode === 'add' ? get_resource_nodes_batch(array_keys($targets), [$field]) : [];
    $original_post = $_POST;
    $errors = [];
    try {
        foreach ($checksums as $resource => $checksum) {
            $_POST = $values + ['resource' => $resource, 'field' => $field, $prefix . '_checksum' => $checksum];
            if ($mode === 'add') {
                $_POST['nodes'][$field] = array_values(array_unique(array_merge(
                    $existing_nodes[$resource][$field] ?? [],
                    $values['nodes'][$field]
                )));
            }
            $response = save_collection_sheet_cell($resources);
            foreach ($response['data']['errors'] as $error) {
                $errors[] = $resource . ': ' . $error;
            }
        }
    } finally {
        $_POST = $original_post;
    }
    return ['status' => 200, 'data' => ['errors' => $errors]];
}

/**
 * Resolve a standard preview for the sheet's thumbnail hover, using view-page watermark rules.
 *
 * @param array $resource Resource data for a visible sheet row.
 * @return string The preview URL, or an empty string if unavailable to the viewer.
 */
function get_collection_sheet_hover_preview(array $resource): string
{
    global $access, $pagename;

    $previous_access = $access;
    $previous_pagename = $pagename;
    $access = get_resource_access($resource);
    $pagename = 'view';
    try {
        $preview = get_resource_preview($resource, ['pre'], $access, try_pulled_resource: false);
        return $preview['url'] ?? '';
    } finally {
        $access = $previous_access;
        $pagename = $previous_pagename;
    }
}

/**
 * Prepare sheet rows, ordered metadata columns and thumbnails for rendering.
 *
 * @param array $resources Editable resource data arrays for the collection.
 * @param int   $offset    Index of the first resource to display; negative values are treated as zero.
 * @param int|null $page_size Maximum number of resource rows to display; null uses the configured sheet page size.
 *
 * @return array Sheet rows, columns, bulk counts, thumbnail and preview URLs, locks and pagination settings.
 */
function get_collection_sheet_data(array $resources, int $offset, ?int $page_size = null): array
{
    global $view_title_field, $tabs_on_edit, $collection_sheet_page_size;

    $page_size = min(COLLECTION_SHEET_MAX_PAGE_SIZE, max(1, $page_size ?? (int) $collection_sheet_page_size));
    $totalpages = max(1, (int) ceil(count($resources) / $page_size));
    $offset = min((int) floor(max(0, $offset) / $page_size), $totalpages - 1) * $page_size;
    $pager = [
        'offset' => $offset,
        'per_page' => $page_size,
        'current' => (int) ($offset / $page_size) + 1,
        'total' => $totalpages,
        'previous' => $offset > 0 ? $offset - $page_size : null,
        'next' => $offset + $page_size < count($resources) ? $offset + $page_size : null,
    ];
    $rows = [];
    $columns = [];
    $column_fields = [];
    $thumbnails = [];
    $hover_previews = [];
    $locks = [];
    $lock_messages = [];
    $page_resources = array_slice($resources, $offset, $page_size);
    $current_resources = get_resource_data_batch(array_column($page_resources, 'ref'));
    foreach ($page_resources as $resource) {
        $ref = (int) $resource['ref'];
        if (!isset($current_resources[$ref])) {
            continue;
        }
        $preview = get_resource_preview($current_resources[$ref], ['thm']);
        $thumbnails[$ref] = $preview['url'] ?? '';
        if ($thumbnails[$ref] !== '') {
            $hover_previews[$ref] = get_collection_sheet_hover_preview($current_resources[$ref]);
        }
        $owner = collection_sheet_lock_owner($current_resources[$ref]);
        if ($owner > 0) {
            $lock_messages[$owner] ??= get_resource_lock_message($owner);
            $locks[$ref] = $lock_messages[$owner];
        }
        $cells = $owner === 0 ? get_collection_sheet_fields($ref, preview: true) : [];
        foreach ($cells as $id => $field) {
            $columns[$id] = $field['title'];
            $column_fields[$id] = $field;
        }
        $rows[$resource['ref']] = $cells;
    }
    // Match the editor's configured tab and field order across all resource types,
    // with the configured title field promoted to the first metadata column.
    $tab_order = array_flip(array_keys(get_tab_name_options()));
    uksort($columns, static function ($left, $right) use ($column_fields, $tab_order, $view_title_field, $tabs_on_edit) {
        $sort_key = static function ($id) use ($column_fields, $tab_order, $view_title_field, $tabs_on_edit) {
            $field = $column_fields[$id];
            $tab = (int) ($field['tab'] ?? 1) ?: 1;
            return [
                (int) $id === (int) $view_title_field ? 0 : 1,
                $tabs_on_edit ? ($tab_order[$tab] ?? $tab_order[1] ?? 0) : 0,
                $tabs_on_edit ? 0 : -(int) $field['global'],
                (int) $field['order_by'],
                (int) $id,
            ];
        };
        return $sort_key($left) <=> $sort_key($right);
    });
    $bulk_counts = [];
    if (count($resources) <= COLLECTION_SHEET_MAX_BULK) {
        foreach ($column_fields as $id => $field) {
            if ($field['editable'] && !$field['omit_when_copying']) {
                $bulk_counts[$id] = count(collection_sheet_field_resources($resources, $field));
            }
        }
    }
    return [
        'rows' => $rows,
        'columns' => $columns,
        'bulk_counts' => $bulk_counts,
        'thumbnails' => $thumbnails,
        'hover_previews' => $hover_previews,
        'locks' => $locks,
        'pager' => $pager,
    ];
}

/**
 * Check the collection name attempting to be saved is valid:
 * Blocks "Default Collection" being set for any collection besides the users actual default
 *
 * @param  string   $name Name of collection being saved
 * @param  int      $cant_delete value retrieved from existing collection data if available, defines if this is the real "Default Collection"
 * @return string   returned name, will use $lang["collection"] if the user attempts to create a duplicate Default Collection
 * 
 */
function collection_name_valid(string $name, int $cant_delete = 0): string 
{
    global $lang;

    return (($name == "Default Collection" || $name == $lang["mycollection"]) && $cant_delete != 1) ? $lang["collection"] : $name;
}
