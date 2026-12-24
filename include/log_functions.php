<?php

/**
 * Record an application error in the database with the current user, if available.
 *
 * @param string $page Page or component reporting the error.
 * @param string $note Error message.
 * @param string|null $details Additional diagnostic context.
 * @return bool Whether the error was recorded. Failures are reported to the PHP error log.
 */
function log_error(string $page, string $note, ?string $details = null): bool
{
    global $db, $userref, $use_error_exception;

    if (!isset($db['read_write'])) {
        error_log('Unable to record an application error in the database.');
        return false;
    }

    $previous_error_exception = $use_error_exception ?? null;
    $previous_connection_mode = db_get_connection_mode();
    $use_error_exception = true;
    db_clear_connection_mode();
    try {
        ps_query(
            'INSERT INTO `error_log` (`date`, `user`, page, message, details) VALUES (NOW(), ?, ?, ?, ?)',
            ['i', $userref ?? null, 's', $page, 's', $note, 's', $details],
            reconnect: false
        );
        return true;
    } catch (Throwable) {
        error_log('Unable to record an application error in the database.');
        return false;
    } finally {
        $use_error_exception = $previous_error_exception;
        db_set_connection_mode($previous_connection_mode);
    }
}

/**
* Log activity in the system (e.g user deleted a user)
*
* @param string  $note                  Notes/comments regarding this activity
* @param string  $log_code
* @param string  $value_new
* @param string  $remote_table
* @param string  $remote_column
* @param string  $remote_ref
* @param string  $ref_column_override
* @param string  $value_old
* @param string  $user                  User that ran the activity
* @param boolean $generate_diff
*
* @return void
*/
function log_activity($note = null, $log_code = LOG_CODE_UNSPECIFIED, $value_new = null, $remote_table = null, $remote_column = null, $remote_ref = null, $ref_column_override = null, $value_old = null, $user = null, $generate_diff = false)
{

    if (is_null($log_code)) {
        $log_code = LOG_CODE_UNSPECIFIED;
    }

    if (!function_exists('log_diff')) {
        include_once __DIR__ . '/resource_functions.php';
    }

    if (is_null($user)) {
        global $userref;
        $user = isset($userref) && !is_null($userref) ? (int) $userref : 0;
    }

    if (is_null($value_old) && !is_null($remote_table) && !is_null($remote_column) && !is_null($remote_ref)) {    // only try and get the old value if not explicitly set and we have table details
        $row = ps_query("SELECT " . columns_in($remote_table) . " FROM `{$remote_table}` WHERE `" . (is_null($ref_column_override) ? 'ref' : $ref_column_override) . "` = ?", array("i",$remote_ref));
        if (isset($row[0][$remote_column])) {
            $value_old = $row[0][$remote_column];
            $log_code = $log_code == LOG_CODE_UNSPECIFIED ? LOG_CODE_EDITED : $log_code;
        } else {
            $log_code = $log_code == LOG_CODE_UNSPECIFIED ? LOG_CODE_CREATED : $log_code;
        }
    }

    if ($value_old == $value_new && ($log_code == LOG_CODE_EDITED || $log_code == LOG_CODE_COPIED)) { // return if the value has not changed
        return;
    }

    if ($value_old === []) {
        $value_old = null;
    }

    $parameters = array("i",$user,"s",(!LOG_CODE_validate($log_code) ? LOG_CODE_UNSPECIFIED : $log_code));
    $parameters[] = "s";
    $parameters[] = (is_null($note) ? null : $note);
    $parameters[] = "s";
    $parameters[] = (is_null($value_old) ? null : $value_old);
    $parameters[] = "s";
    $parameters[] = (is_null($value_new) ? null : $value_new);
    $parameters[] = "s";
    $parameters[] = (!is_null($value_old) && !is_null($value_new) && $generate_diff ? log_diff($value_old, $value_new) : '');
    $parameters[] = "s";
    $parameters[] = (is_null($remote_table) ? null : $remote_table);
    $parameters[] = "s";
    $parameters[] = (is_null($remote_column) ? null : $remote_column);
    $parameters[] = "s";
    $parameters[] = (is_null($remote_ref) ? null : mb_strcut($remote_ref, 0, 100));

    ps_query("INSERT INTO `activity_log` (`logged`,`user`,`log_code`,`note`,`value_old`,`value_new`,`value_diff`,`remote_table`,`remote_column`,`remote_ref`) 
              VALUES (NOW()," . ps_param_insert(count($parameters) / 2) . ")", $parameters);
}

/**
* Log script messages on screen and optionally in a file. If debug_log is enabled, it will also write the message in the
* debug log file.
*
* @uses debug()
*
* @param string   $message
* @param resource $file
*
* @return void
*/
function logScript($message, $file = null)
{
    $date_time = date('Y-m-d H:i:s');

    if (PHP_SAPI == 'cli') {
        echo "{$date_time} {$message}" . PHP_EOL;
    }

    // Log in debug as well, with extended information to show the backtrace
    global $debug_extended_info;
    $orig_debug_extended_info = $debug_extended_info;
    $debug_extended_info = true;
    debug($message);
    $debug_extended_info = $orig_debug_extended_info;

    // If a file resource has been passed, then write to that file as well
    if (!is_null($file) && (is_resource($file) && 'file' == get_resource_type($file) || 'stream' == get_resource_type($file))) {
        fwrite($file, "{$date_time} {$message}" . PHP_EOL);
    }
}

/**
* Retrieve entries from resource log based on date or references
*
* @param integer   $minref      (Optional) Minimum ref of resource log entry to return (default 0)
* @param integer   $days       (Optional) Number of days to return. e.g 3 = all results for today, yesterday and the day before. Default = 7 (ignored if minref supplied)
* @param integer   $maxrecords  (Optional) Maximum number of records to return. Default = all rows (0)
* @param array     $fields      (Optional) Limit results to particular metadata field(s)
* @param array     $log_codes    (Optional) Limit results to particular log code(s)
*
* @return array
*/
function resource_log_last_rows($minref = 0, $days = 7, $maxrecords = 0, array $fields = [], array $log_codes = [])
{
    global $usersearchfilter;
    if (!checkperm('v')) {
        return array();
    }

    $parameters = array();
    $sql = "SELECT date, ref, resource, type, resource_type_field AS field, user, notes, diff, usageoption FROM resource_log WHERE type != 'l'";
    if ($minref > 0) {
        $sql .= " AND ref >= ?";
        $parameters[] = "i";
        $parameters[] = (int)$minref;
    } else {
        $sql .= " AND date > (NOW() - INTERVAL ? DAY)";
        $parameters[] = "i";
        $parameters[] = (int)$days;
    }

    $fields = array_filter($fields, 'is_positive_int_loose');
    if ($fields !== []) {
        $sql .= sprintf(' AND resource_type_field IN (%s)', ps_param_insert(count($fields)));
        $parameters = array_merge($parameters, ps_param_fill($fields, 'i'));
    }

    $log_codes = array_filter($log_codes, 'LOG_CODE_validate');
    if ($log_codes !== []) {
        $sql .= sprintf(' AND BINARY `type` IN (%s)', ps_param_insert(count($log_codes)));
        $parameters = array_merge($parameters, ps_param_fill($log_codes, 's'));
    }

    if (trim((string) $usersearchfilter) === '') {
        if ($maxrecords > 0) {
            $sql .= " LIMIT " . (int)$maxrecords;
        }
        return ps_query($sql, $parameters);
    }

    $visible = [];
    $last_ref = 0;
    $batch_size = 200;
    $previous_lookup = $GLOBALS['search_page_filter_lookup'] ?? null;
    try {
        do {
            $rows = ps_query(
                $sql . ' AND ref > ? ORDER BY ref LIMIT ' . $batch_size,
                array_merge($parameters, ['i', $last_ref])
            );
            $resources = get_resource_data_batch(array_column($rows, 'resource'));
            $GLOBALS['search_page_filter_lookup'] = search_page_filter_lookup(array_values($resources));
            foreach ($rows as $row) {
                $last_ref = (int) $row['ref'];
                $ref = (int) $row['resource'];
                if ($ref > 0 && get_resource_access($ref) < RESOURCE_ACCESS_CONFIDENTIAL) {
                    $visible[] = $row;
                    if ($maxrecords > 0 && count($visible) >= $maxrecords) {
                        return $visible;
                    }
                }
            }
        } while (count($rows) === $batch_size);
    } finally {
        $GLOBALS['search_page_filter_lookup'] = $previous_lookup;
    }

    return $visible;
}

/**
* Get activity log entries from log tables (e.g activity_log, resource_log and collection_log)
*
* @uses ps_query()
*
* @param  string  $search  Search text to filter down results using fuzzy searching
* @param  integer $offset  Specifies the offset of the first row to return
* @param  integer $rows  Specifies the maximum number of rows to return
* @param  array   $where_statements  Where statements for log tables
*                                    Example of where statements:
*                                    $where_statements = array(
*                                        'activity_log' => "`activity_log`.`user`='{$actasuser}' AND ",
*                                        'resource_log' => "`resource_log`.`user`='{$actasuser}' AND ",
*                                        'collection_log' => "`collection_log`.`user`='{$actasuser}' AND ",
*                                    );
* @param  string $table  Table name (e.g resource_type_field, user, resource)
* @param  integer $table_reference  ID of the record in the referred table
* @param  boolean $count  Switch for if the result should be a single count or the result set
*
* @return array|integer
*/
function get_activity_log($search, $offset, $rows, array $where_statements, $table, $table_reference, $count = false)
{
    if ($count && $search === '' && trim($table) === '') {
        // Only the source tables are needed for an exact date/user count.
        $counts = [];
        $parameters = [];
        foreach (['activity_log', 'resource_log', 'collection_log'] as $name) {
            $condition = $where_statements[$name];
            if (!$condition instanceof PreparedStatementQuery) {
                break;
            }
            $counts[] = "SELECT COUNT(*) AS matches FROM {$name} WHERE {$condition->sql} TRUE";
            $parameters = array_merge($parameters, $condition->parameters);
        }
        if (count($counts) === 3) {
            $counts_sql = implode(' UNION ALL ', $counts);
            return (int) ps_value("SELECT SUM(matches) AS value FROM ({$counts_sql}) AS counts", $parameters, 0);
        }
    }
    $candidate_limit = !$count && $search === '' && trim($table) === '' && $rows !== null && $rows >= 0
        ? (int) $offset + (int) $rows : null;
    $queries = activity_log_source_queries($search, $where_statements, $candidate_limit);
    $parts = [];
    $parameters = [];
    foreach ($queries as $query) {
        $query = activity_log_table_filter($query, $table, $table_reference);
        if ($count) {
            $parts[] = "SELECT COUNT(*) AS matches FROM ({$query->sql}) AS events";
        } else {
            // A source cannot contribute rows beyond offset + page size to the combined page.
            $source_limit = $rows === null || $rows < 0 ? '' : sql_limit(0, (int) $offset + (int) $rows);
            $parts[] = "({$query->sql} ORDER BY datetime DESC, event_ref DESC {$source_limit})";
        }
        $parameters = array_merge($parameters, $query->parameters);
    }
    $union = implode(' UNION ALL ', $parts);
    if ($count) {
        return (int) ps_value("SELECT SUM(matches) AS value FROM ({$union}) AS counts", $parameters, 0);
    }
    $limit = sql_limit($offset, $rows);
    return ps_query("SELECT * FROM ({$union}) AS page_rows ORDER BY datetime DESC, source, event_ref DESC {$limit}", $parameters);
}

/**
 * Apply the selected entity filter before sorting or counting an activity log source.
 *
 * @param PreparedStatementQuery $query One source of activity records.
 * @param string $table Selected entity type, or empty for all.
 * @param mixed $ref Optional entity reference.
 * @return PreparedStatementQuery Restricted source query.
 */
function activity_log_table_filter(PreparedStatementQuery $query, string $table, $ref): PreparedStatementQuery
{
    if (trim($table) === '') {
        return $query;
    }
    $query = new PreparedStatementQuery(
        "SELECT * FROM ({$query->sql}) AS events WHERE events.`table` = ?",
        array_merge($query->parameters, ['s', $table])
    );
    if (is_numeric($ref) && $ref > 0) {
        $query = $query->withStatement(new PreparedStatementQuery(' AND events.table_reference = ?', ['i', $ref]));
    }
    return $query;
}

/**
 * Build the individual SELECTs used by the combined activity screen and CSV export.
 *
 * @param string $search Search term from the activity screen.
 * @param array $where_statements Trusted predicates by log table, ending in AND.
 * @param ?int $candidate_limit Maximum candidates per source when all filters apply to the base table.
 * @return array<string,PreparedStatementQuery> One statement per log source.
 */
function activity_log_source_queries(string $search, array $where_statements, ?int $candidate_limit = null): array
{
    $sources = [];
    $conditions = [];
    foreach (['activity_log' => 'logged', 'resource_log' => 'date', 'collection_log' => 'date'] as $name => $date) {
        $condition = $where_statements[$name];
        $sources[$name] = $name;
        if ($candidate_limit !== null && $condition instanceof PreparedStatementQuery) {
            // Resolve the page from the indexed log table before joining users, fields or collections.
            $sources[$name] = "(SELECT * FROM {$name} WHERE {$condition->sql} TRUE
                ORDER BY {$date} DESC, ref DESC LIMIT ?) AS {$name}";
            $conditions[$name] = new PreparedStatementQuery('', array_merge($condition->parameters, ['i', $candidate_limit]));
        } else {
            $conditions[$name] = $condition instanceof PreparedStatementQuery ? $condition : new PreparedStatementQuery($condition);
        }
    }

    $log_codes = array_values(LOG_CODE_get_all());
    $col_when_statements = $res_when_statements = "";
    $col_when_parameters = $res_when_parameters = [];
    $res_log_codes_processed = [];

    foreach ($log_codes as $log_code) {
        $log_code_description = "";

        if (!isset($GLOBALS['lang']["log_code_{$log_code}"]) || in_array($log_code, $res_log_codes_processed)) {
            if (!isset($GLOBALS['lang']["collectionlog-{$log_code}"])) {
                continue;
            }

            $log_code_description = $GLOBALS['lang']["collectionlog-{$log_code}"];
            $col_when_statements .= " WHEN BINARY(?) THEN ?";
            $col_when_parameters  = array_merge($col_when_parameters, ['s', $log_code, 's', $log_code_description]);

            continue;
        }

        $log_code_description = $GLOBALS['lang']["log_code_{$log_code}"];

        $res_when_statements .= " WHEN BINARY(?) THEN ?";
        $res_when_parameters  = array_merge($res_when_parameters, ['s', $log_code, 's', $log_code_description]);

        $res_log_codes_processed[] = $log_code;
    }

    $queries = [];

    $sql_query = new PreparedStatementQuery();

    $sql_query->sql  = "
                    SELECT
                        `activity_log`.`logged` AS 'datetime',
                        'activity' AS source,
                        `activity_log`.ref AS event_ref,
                        `activity_log`.`log_code` AS event_code,
                        NULL AS field_ref,
                        NULL AS collection_ref,
                        NULL AS usageoption,
                        `user`.`username` AS 'user',
                        CASE BINARY(`activity_log`.`log_code`) " . $res_when_statements . $col_when_statements . " ELSE `activity_log`.`log_code` END AS 'operation',
                        `activity_log`.`note` AS 'notes',
                        NULL AS 'resource_field',
                        `activity_log`.`value_old` AS 'old_value',
                        `activity_log`.`value_new` AS 'new_value',
                        if(`activity_log`.`value_diff`='','',concat('<pre>',`activity_log`.`value_diff`,'</pre>')) AS 'difference',
                        '' AS 'access_key',
                        `activity_log`.`remote_table`AS 'table',
                        `activity_log`.`remote_column` AS 'column',
                        `activity_log`.`remote_ref` AS 'table_reference'
                   FROM {$sources['activity_log']}
        LEFT OUTER JOIN `user` ON `activity_log`.`user`=`user`.`ref`
                  WHERE
                    {$conditions['activity_log']->sql}";
    $sql_query->parameters = array_merge($sql_query->parameters, array_merge($res_when_parameters, $col_when_parameters), $conditions['activity_log']->parameters);

    $search_block =
                       "`activity_log`.`ref` LIKE ?
                        OR `activity_log`.`logged` LIKE ?
                        OR `user`.`username` LIKE ?
                        OR `activity_log`.`note` LIKE ?
                        OR `activity_log`.`value_old` LIKE ?
                        OR `activity_log`.`value_new` LIKE ?
                        OR `activity_log`.`value_diff` LIKE ?
                        OR `activity_log`.`remote_table` LIKE ?
                        OR `activity_log`.`remote_column` LIKE ?
                        OR `activity_log`.`remote_ref` LIKE ?
                        OR ? LIKE (CASE BINARY(`activity_log`.`log_code`)";


    if ($search === '') {
        $sql_query->sql .= 'TRUE';
    } else {
        $sql_query->sql .=  "(" . $search_block . " " . $res_when_statements . $col_when_statements . " ELSE `activity_log`.`log_code` END) )";
        $sql_query->parameters = array_merge($sql_query->parameters, ps_fill_param_array($search_block, "%{$search}%", 's'), array_merge($res_when_parameters, $col_when_parameters));
    }

    $queries['activity'] = $sql_query;
    $sql_query = new PreparedStatementQuery();
    $sql_query->sql = "SELECT
                        `resource_log`.`date` AS 'datetime',
                        'resource' AS source,
                        `resource_log`.ref AS event_ref,
                        `resource_log`.`type` AS event_code,
                        resource_log.resource_type_field AS field_ref,
                        NULL AS collection_ref,
                        resource_log.usageoption AS usageoption,
                        `user`.`username` AS 'user',
                        CASE BINARY(`resource_log`.`type`) {$res_when_statements} ELSE `resource_log`.`type` END AS 'operation',
                        `resource_log`.`notes` AS 'notes',
                        `resource_type_field`.`title` AS 'resource_field',
                        `resource_log`.`previous_value` AS 'old_value',
                        '' AS 'new_value',
                        if(`resource_log`.`diff`='','',concat('<pre>',`resource_log`.`diff`,'</pre>')) AS 'difference',
                        `resource_log`.`access_key` AS 'access_key',
                        'resource' AS 'table',
                        'ref' AS 'column',
                        `resource_log`.`resource` AS 'table_reference'
                   FROM {$sources['resource_log']}
        LEFT OUTER JOIN `user` ON `resource_log`.`user`=`user`.`ref`
        LEFT OUTER JOIN `resource_type_field` ON `resource_log`.`resource_type_field`=`resource_type_field`.`ref`
                  WHERE
                        {$conditions['resource_log']->sql}";
    $sql_query->parameters = array_merge($sql_query->parameters, $res_when_parameters, $conditions['resource_log']->parameters);

    $search_block =
                          "`resource_log`.`ref` LIKE ?
                            OR `resource_log`.`date` LIKE ?
                            OR `user`.`username` LIKE ?
                            OR `resource_log`.`notes` LIKE ?
                            OR `resource_log`.`previous_value` LIKE ?
                            OR 'resource' LIKE ?
                            OR 'ref' LIKE ?
                            OR `resource_log`.`resource` LIKE ?
                            OR ? LIKE (CASE BINARY(`resource_log`.`type`)";

    if ($search === '') {
        $sql_query->sql .= 'TRUE';
    } else {
        $sql_query->sql .= "(" . $search_block . " {$res_when_statements} ELSE `resource_log`.`type` END) )";
        $sql_query->parameters = array_merge($sql_query->parameters, ps_fill_param_array($search_block, "%{$search}%", 's'), $res_when_parameters);
    }


    $queries['resource'] = $sql_query;
    $sql_query = new PreparedStatementQuery();
    $sql_query->sql = "SELECT
                        `collection_log`.`date` AS 'datetime',
                        'collection' AS source,
                        `collection_log`.ref AS event_ref,
                        `collection_log`.`type` AS event_code,
                        NULL AS field_ref,
                        collection_log.collection AS collection_ref,
                        NULL AS usageoption,
                        `user`.`username` AS 'user',
                        CASE BINARY(`collection_log`.`type`) {$col_when_statements} ELSE `collection_log`.`type` END AS 'operation',
                        `collection_log`.`notes` AS 'notes',
                        NULL AS 'resource_field',
                        '' AS 'old_value',
                        '' AS 'new_value',
                        '' AS 'difference',
                        '' AS 'access_key',
                        if(`collection_log`.`resource` IS NULL,'collection','resource') AS 'table',
                        'ref' AS 'column',
                        if(`collection_log`.`resource` IS NULL,`collection_log`.`collection`,`collection_log`.`resource`) AS 'table_reference'
                   FROM {$sources['collection_log']}
        LEFT OUTER JOIN `user` ON `collection_log`.`user`=`user`.`ref`
        LEFT OUTER JOIN `collection` ON `collection_log`.`collection`=`collection`.`ref`
                  WHERE
                        {$conditions['collection_log']->sql}";
    $sql_query->parameters = array_merge($sql_query->parameters, $col_when_parameters, $conditions['collection_log']->parameters);

    $search_block =
                           "`collection_log`.`collection` LIKE ?
                            OR `collection_log`.`date` LIKE ?
                            OR `collection_log`.`notes` LIKE ?
                            OR `collection_log`.`resource` LIKE ?
                            OR `collection`.`name` LIKE ?
                            OR `user`.`username` LIKE ?
                            OR ? LIKE (CASE BINARY(`collection_log`.`type`)";

    if ($search === '') {
        $sql_query->sql .= 'TRUE';
    } else {
        $sql_query->sql .= "(" . $search_block . " {$col_when_statements} ELSE `collection_log`.`type` END) )";
        $sql_query->parameters = array_merge($sql_query->parameters, ps_fill_param_array($search_block, "%{$search}%", 's'), $col_when_parameters);
    }

    $queries['collection'] = $sql_query;
    return $queries;
}

/**
* Use resource log to obtain a count of resources downloaded by the specified user in the last X days
*
* @param integer  $userref                        User reference
* @param integer  $user_dl_days                   The number of days to check the resource log for
*
* @return integer  download count
*/
function get_user_downloads($userref, $user_dl_days)
{
    $daylimit = (int)$user_dl_days != 0 ? (int)$user_dl_days : 99999;
    $parameters = array("i",(int)$userref, "i",$daylimit * 60 * 60 * 24);

    return ps_value("SELECT COUNT(DISTINCT resource) value 
        FROM resource_log rl
        WHERE rl.type = 'd'
        AND rl.user = ?
        AND TIMESTAMPDIFF(SECOND, date, now()) <= ?", $parameters, 0);
}

/**
* Add detail of node changes to resource log
*
* Note that this function originally required only the added and removed nodes to be passed.
* This was prior to node reversion changes, which requires the logging of all the existing resource nodes
*
* @param integer $resource          Resource ID
* @param array   $nodes_new         Array of new node IDs
* @param array   $nodes_current     Array of old node IDs
* @param string  $lognote           Optional note to add to log entry
* @param array   $nodes_renamed     Optional array of old node names with node id as key e.g. [345 => 'oldname',678 => "pastname"]
*
* @return boolean                   Success/failure
*/
function log_node_changes($resource, $nodes_new, $nodes_current, $lognote = "", $nodes_renamed = [])
{
    if ((string)(int)$resource !== (string)$resource) {
        return false;
    }
    // Find treefields - required so that old value will be logged with full path
    $treefields = array_column(get_resource_type_fields("", "ref", "asc", "", [FIELD_TYPE_CATEGORY_TREE]), "ref");
    $nodefieldchanges = array();
    if (count($nodes_current) != count($nodes_new) || array_diff($nodes_new, $nodes_current) != array_diff($nodes_current, $nodes_new)) {
        foreach ($nodes_current as $node) {
            $nodedata = array();
            if (get_node($node, $nodedata, false)) {
                if (in_array($nodedata["resource_type_field"], $treefields) && $nodedata["parent"] > 0) {
                    $parents = get_node_strings(get_parent_nodes($nodedata["ref"], true, true), false, false);
                    $nodefieldchanges[$nodedata["resource_type_field"]][0][] = reset($parents);
                } else {
                    $nodefieldchanges[$nodedata["resource_type_field"]][0][] = $nodedata["name"];
                }
            }
        }
        foreach ($nodes_new as $node) {
            $nodedata = array();
            if (get_node($node, $nodedata, false)) {
                if (in_array($nodedata["resource_type_field"], $treefields) && $nodedata["parent"] > 0) {
                    $parentnodes = get_parent_nodes($nodedata["ref"], true, true);
                    $parents = get_node_strings($parentnodes, false, false);
                    $nodefieldchanges[$nodedata["resource_type_field"]][1][] = reset($parents);
                } else {
                    $nodefieldchanges[$nodedata["resource_type_field"]][1][] = $nodedata["name"];
                }
            }
        }
    }
    foreach ($nodes_renamed as $nodeid => $oldname) {
        if (!in_array($nodeid, $nodes_new)) {
            // $nodes_renamed contains a node that's not being used.
            // This could be after changing from unique node to one used elsewhere.
            continue;
        }
        $nodedata = array();
        if (get_node($nodeid, $nodedata, false)) { // Don't use cache - always get the latest node name when writing to the log
            $nodefieldchanges[$nodedata["resource_type_field"]][0][] = $oldname;
            $nodefieldchanges[$nodedata["resource_type_field"]][1][] = $nodedata["name"];
        }
    }

    db_begin_transaction("log_node_changes_$resource");
    foreach ($nodefieldchanges as $key => $value) {
        if (isset($value[0]) && isset($value[1]) && array_diff($value[0], $value[1]) == array_diff($value[1], $value[0])) {
            // No difference
            continue;
        }
        // Log changes to each field separately
        $fromvalue  = isset($value[0]) ? implode(NODE_NAME_STRING_SEPARATOR, $value[0]) : "";
        $tovalue    = isset($value[1]) ? implode(NODE_NAME_STRING_SEPARATOR, $value[1]) : "";
        resource_log($resource, LOG_CODE_EDITED, $key, $lognote, $fromvalue, $tovalue);
    }
    db_end_transaction("log_node_changes_$resource");

    return true;
}

/**
* Log search events
*
* @param string  $search         Actual search string {@see do_search()}
* @param array   $resource_types Resource types filter
* @param array   $archive_states Archive states filter
* @param integer $result_count   Search result count
*
* @return void
*/
function log_search_event(string $search, array $resource_types, array $archive_states, int $result_count)
{
    global $userref;

    $resource_types = array_filter($resource_types, 'is_int_loose');
    $archive_states = array_filter($archive_states, 'is_int_loose');

    $parameters = array();
    $parameters[] = "s";
    $parameters[] = ($search === '' || !is_string_loose($search) ? null : $search);
    $parameters[] = "s";
    $parameters[] = (empty($resource_types) ? null : implode(', ', $resource_types));
    $parameters[] = "s";
    $parameters[] = (empty($archive_states) ? null : implode(', ', $archive_states));
    $parameters[] = "i";
    $parameters[] = (is_null($userref) ? null : (int)$userref);
    $parameters[] = "i";
    $parameters[] = (is_int_loose($result_count) ? (int)$result_count : 0);

    $q = "INSERT INTO search_log (search_string, resource_types, archive_states, `user`, result_count) VALUES (?,?,?,?,?)";
    return ps_query($q, $parameters);
}

/**
 * Generate a fingerprint which could then be used as a trace ID for event correlation purposes.
 *
 * @param array $components Data making up our fingerprint.
 */
function generate_trace_id(array $components): string
{
    return md5(implode('--', $components));
}

/**
 * Sum daily activity for the 30 calendar days ending today.
 *
 * @param string $activity_type Activity recorded in the daily_stat table.
 *
 * @return int Sum of activity for the requested type.
 */
function daily_stat_past_month_by_activity(string $activity_type): int
{
    $today = new DateTimeImmutable('today');
    $start = $today->modify('-29 days');
    $ranges = [];
    $parameters = ['s', $activity_type];

    // Each month forms an index range on activity_type, year, month and day.
    while ($start <= $today) {
        $end = min($start->modify('last day of this month'), $today);
        $ranges[] = '(year = ? AND month = ? AND day BETWEEN ? AND ?)';
        $bounds = [$start->format('Y'), $start->format('n'), $start->format('j'), $end->format('j')];
        $parameters = array_merge($parameters, ps_param_fill($bounds, 'i'));
        $start = $end->modify('+1 day');
    }

    return (int) ps_value(
        'SELECT SUM(`count`) AS value FROM daily_stat
         WHERE activity_type = ? AND (' . implode(' OR ', $ranges) . ')',
        $parameters,
        0
    );
}

/**
 * Check access to a resource log for both the log page and CSV exports.
 *
 * @param int $ref Target resource.
 * @param string $type Requested event filter, or an empty string for all events.
 * @return bool Whether the current user may view the requested history.
 */
function can_view_resource_log(int $ref, string $type): bool
{
    global $usersearchfilter;

    if (!checkperm('v')) {
        return can_view_download_log($ref, $type);
    }

    return trim((string) $usersearchfilter) === ''
        || get_resource_access($ref) < RESOURCE_ACCESS_CONFIDENTIAL;
}

/**
 * Determine whether the download-only resource history is available.
 *
 * @param int $ref Target resource.
 * @param string $type Requested event filter.
 * @return bool Whether the limited download view may bypass log administration permission.
 */
function can_view_download_log(int $ref, string $type): bool
{
    return $ref > 0 && $type === LOG_CODE_DOWNLOADED && in_array(get_resource_access($ref), [0, 1]);
}

/**
 * Read the inclusive range shared by log screens and CSV downloads.
 * An explicitly empty bound is open-ended.
 *
 * @return array|null Selected dates or null if the input is invalid.
 */
function log_date_range(): ?array
{
    $today = new DateTimeImmutable('today');
    $from = getval('from', $today->modify('-30 days')->format('Y-m-d'));
    $to = getval('to', $today->format('Y-m-d'));
    if (($from !== '' && !validateDatetime($from, 'Y-m-d'))
        || ($to !== '' && (!validateDatetime($to, 'Y-m-d') || $from > $to))) {
        return null;
    }
    return ['from' => $from, 'to' => $to];
}

/**
 * Build indexable date conditions for a trusted log date column.
 *
 * @param string $column Internal SQL column, never a request parameter.
 * @param array $range Validated inclusive date bounds.
 * @return PreparedStatementQuery Bound date predicates.
 */
function log_date_condition(string $column, array $range): PreparedStatementQuery
{
    $query = new PreparedStatementQuery('1 = 1');
    if ($range['from'] !== '') {
        $query = $query->withStatement(new PreparedStatementQuery(" AND {$column} >= ?", ['s', $range['from']]));
    }
    if ($range['to'] !== '') {
        $query = $query->withStatement(new PreparedStatementQuery(
            " AND {$column} <= ?",
            ['s', $range['to'] . ' 23:59:59']
        ));
    }
    return $query;
}

/**
 * Build shared system log restrictions for both the screen and exports.
 *
 * @param array $filters Selected user and date range from the system log.
 * @return array<string,PreparedStatementQuery> Prefix predicates keyed by log table.
 */
function system_log_conditions(array $filters): array
{
    $conditions = [];
    foreach (['activity_log' => 'logged', 'resource_log' => 'date', 'collection_log' => 'date'] as $table => $column) {
        $query = new PreparedStatementQuery();
        if (!checkperm('a') || $filters['actasuser'] > 0) {
            $query = new PreparedStatementQuery("{$table}.user = ? AND ", ['i', $filters['actasuser']]);
        }
        $conditions[$table] = $query->withStatement(
            log_date_condition("{$table}.{$column}", $filters),
            new PreparedStatementQuery(' AND ')
        );
    }
    return $conditions;
}

/**
 * Check whether the current user may see an object name in a system log heading.
 *
 * @param string $table Logged table name.
 * @param int $reference Referenced object ID.
 * @return bool Whether the object's name may be displayed.
 */
function system_log_target_title_allowed(string $table, int $reference): bool
{
    global $view_title_field;

    if ($reference <= 0) {
        return false;
    }
    if (checkperm('a')) {
        return true;
    }

    switch ($table) {
        case 'user':
            $user = get_user($reference);
            return $user !== false && checkperm_user_edit($user);
        case 'resource':
            return get_resource_access($reference) < RESOURCE_ACCESS_CONFIDENTIAL
                && metadata_field_view_access($view_title_field);
        case 'collection':
            return collection_readable($reference);
        case 'resource_type_field':
            return metadata_field_view_access($reference);
    }
    return false;
}

/**
 * Check whether an administrator can review a tracked field in the current session.
 *
 * @param int $field Metadata field reference.
 * @return bool Whether field history is available for this field.
 */
function can_view_field_history(int $field): bool
{
    global $track_field_history, $track_fields, $k;

    return $track_field_history && empty($k) && checkperm('a')
        && in_array($field, $track_fields) && metadata_field_view_access($field);
}

/**
 * Read changes for one tracked field, most recent first.
 *
 * @param int $resource Resource reference.
 * @param int $field Metadata field reference.
 * @return array|null Log entries, or null when the request is denied.
 */
function get_field_history(int $resource, int $field): ?array
{
    if (!can_view_field_history($field) || $resource <= 0 || get_resource_access($resource) >= RESOURCE_ACCESS_CONFIDENTIAL) {
        return null;
    }
    return ps_query(
        "SELECT l.date, IFNULL(u.fullname, u.username) AS user, l.diff
           FROM resource_log l
      LEFT JOIN user u ON u.ref = l.user
          WHERE l.type IN ('e', 'm') AND l.resource = ? AND l.resource_type_field = ?
       ORDER BY l.date DESC, l.ref DESC",
        ['i', $resource, 'i', $field]
    );
}

/**
 * Apply Log's user display hook outside the table, discarding any replacement markup.
 *
 * @param array $entry Log entry being displayed.
 * @return bool Whether a plugin masks the actor.
 */
function resource_log_user_hidden(array $entry): bool
{
    global $pagename, $plugins;

    $page = $pagename;
    ob_start();
    try {
        $pagename = 'log';
        foreach ($plugins as $plugin) {
            register_plugin($plugin);
        }
        return (bool) hook('userdisplay', 'log', [$entry]);
    } finally {
        $pagename = $page;
        ob_end_clean();
    }
}

/**
 * Check access to an individual event. Download-only lists never grant access to detail.
 *
 * @param int $log_ref Log reference.
 * @param array|null $resource Already authorised resource in the overlay, or null on the standalone page.
 * @return array Log entry and proposed revert. Exits for missing or inaccessible entries.
 */
function get_resource_log_entry(int $log_ref, ?array $resource = null): array
{
    global $lang;

    if (!checkperm('v') || !is_authenticated() || getval('k', '') !== '') {
        http_response_code(403);
        exit(escape($lang['log-adminpermissionsrequired']));
    }
    $entry = get_resource_log($resource['ref'] ?? null, 1, ['r.ref' => $log_ref])['data'][0] ?? null;
    if (!$entry) {
        http_response_code(404);
        exit(escape($lang['rse_version_log_not_found']));
    }
    $resource ??= get_resource_view_resource((int) $entry['resource'], 'log');
    if (!resource_log_entry_visible($entry, get_resource_access($resource))) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    return [$entry, resource_log_revert($resource, $entry)];
}

/**
 * Keep hidden field history out of the available detail links and the corresponding response.
 *
 * @param array $entry Resource log row with field ID and event type.
 * @param int $access Effective resource access.
 * @return bool Whether the field (if any) permits opening this event.
 */
function resource_log_entry_visible(array $entry, int $access): bool
{
    if ($entry['field'] > 0) {
        return resource_metadata_field_visible((int) $entry['field'], $access);
    }
    // A deleted field cannot be checked against the viewer's field permissions.
    return !in_array($entry['type'], [LOG_CODE_EDITED, LOG_CODE_MULTI_EDITED, LOG_CODE_NODE_REVERT], true);
}

/**
 * Show a log entry's data with the same translations and plugin handling in both views.
 *
 * @param array $entry Authorised log entry.
 * @param bool $show_revert Include the link to the standalone confirmation page.
 * @return void
 */
function render_resource_log_entry_rows(array $entry, bool $show_revert): void
{
    global $lang, $download_usage_options, $download_usage_options_retired, $FIXED_LIST_FIELD_TYPES;

    $external = $entry['access_key'] !== '';
    $download = $entry['type'] === LOG_CODE_DOWNLOADED;
    $masked = resource_log_user_hidden($entry);
    $labels = [
        'date' => $lang['date'],
        'type' => $lang['action'],
        'resource' => $lang['resourceid'],
        'resource_type_field' => $lang['field'],
        'username' => $lang['username'],
        'fullname' => $lang['fullname'],
        'shared_by' => $lang['sharedby'],
        'usageoption' => $lang['indicateusagemedium'],
        'notes' => $download ? $lang['usage'] : $lang['fieldtitle-notes'],
        'diff' => $lang['difference'],
        'alt_ref' => $lang['alternativefiles'],
    ];
    foreach ($entry as $column => $value) {
        if ($column === 'revert_enabled') {
            if ($show_revert) {
                render_version_log_entry($column, true, $entry);
            }
            continue;
        }
        if ($masked && in_array($column, ['username', 'fullname', 'shared_by'], true)) {
            continue;
        }
        if (
            render_version_log_entry($column, $value, $entry)
            || hook('log_entry_processing', '', [$column, $value, $entry])
        ) {
            continue;
        }
        switch ($column) {
            case 'ref':
            case 'title':
            case 'field':
            case 'access_key':
            case 'previous_value':
            case 'previous_file_alt_ref':
                continue 2;
            case 'type':
                $value = $lang['log-' . $value] ?? $lang['log_code_' . $value] ?? $value;
                break;
            case 'date':
                $value = nicedate($value, true, true, true);
                break;
            case 'username':
                $value = $external
                    ? $lang['externalusersharing']
                    : (trim((string) $value) ?: $lang['system_user_default']);
                break;
            case 'fullname':
                if ($external) {
                    continue 2;
                }
                break;
            case 'resource_type_field':
                $value = $entry['title'];
                break;
            case 'usageoption':
                if ($value < 0) {
                    continue 2;
                }
                $label = $download_usage_options[$value] ?? $download_usage_options_retired[$value] ?? null;
                if ($label !== null) {
                    $value = i18n_get_translated($label);
                }
                break;
            case 'diff':
                if ($download) {
                    continue 2;
                }
                if (in_array($entry['resource_type_field'], $FIXED_LIST_FIELD_TYPES)) {
                    $lines = explode("\n", (string) $value);
                    foreach ($lines as $key => $line) {
                        $text = substr($line, 2);
                        $lines[$key] = substr($line, 0, 2) . ($entry['resource_type_field'] == FIELD_TYPE_CATEGORY_TREE
                            ? implode('/', array_map('i18n_get_translated', explode('/', $text)))
                            : i18n_get_translated($text));
                    }
                    $value = implode("\n", $lines);
                }
                break;
        }
        if ($value === null || $value === '') {
            continue;
        }
        ?>
        <tr>
            <td><?php echo escape($labels[$column] ?? $column); ?></td>
            <td><?php echo nl2br(escape((string) $value)); ?></td>
        </tr>
        <?php
    }
}
