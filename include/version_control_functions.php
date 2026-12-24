<?php

function is_valid_revert_state_request()
{
    $collection = (int) getval("collection", 0, true);
    $ref        = (int) getval("ref", 0, true);

    // Reverting state is done for collections only
    if ($collection > 0 && $ref > 0) {
        return true;
    }

    return false;
}


function render_revert_state_form()
{
    global $lang, $baseurl_short;

    $collection = (int) getval("collection", 0, true);
    $ref        = (int) getval("ref", 0, true);

    $change_summary = str_replace("%COLLECTION", $collection, $lang['rse_version_rstate_changes']);
    ?>
    <div class="BasicsBox">
        <p>
            <a href="<?php echo $baseurl_short ?>pages/collection_log.php?ref=<?php echo $collection; ?>"
               onclick="CentralSpaceLoad(this, true); return false;"><?php echo LINK_CARET_BACK ?><?php echo escape($lang["back"]); ?></a>
       </p>
        <h1><?php echo escape($lang["rse_version_revert_state"]); ?></h1>
        <p><?php echo $change_summary; ?></p>
        <form method="post"
              name="rse_version_revert_state_form" 
              id="rse_version_revert_state_form"
              action="<?php echo $baseurl_short ?>pages/rse_version/revert.php" onsubmit="CentralSpacePost(this, true); return false;">
            <input type="hidden" name="collection" value="<?php echo $collection; ?>">
            <input type="hidden" name="ref" value="<?php echo $ref; ?>">
            <input type="hidden" name="action" value="revert_state">
            <?php generateFormToken("rse_version_revert_state_form"); ?>
            <div class="QuestionSubmit">
                <input name="revert" type="submit" value="<?php echo escape($lang["revert"]); ?>">
            </div>
        </form>
    </div>
    <?php
}


function process_revert_state_form()
{
    $revert_state = getval("action", "") == "revert_state" ? true : false;
    if (!$revert_state) {
        return;
    }

    $collection = (int) getval("collection", 0, true);
    $ref        = (int) getval("ref", 0, true);

    revert_collection_state($collection, $ref);
}


function revert_collection_state($collection, $ref)
{
    global $baseurl;

    $parameters = array("i",$collection,
                      "s",LOG_CODE_COLLECTION_ADDED_RESOURCE,
                      "s",LOG_CODE_COLLECTION_REMOVED_RESOURCE,
                      "s",LOG_CODE_COLLECTION_DELETED_ALL_RESOURCES,
                      "i",$ref);

    # The binary operators ensure that only "a", "r" and "D" entries are selected
    # Ignore LOG_CODE_COLLECTION_ACCESS_CHANGED (A) because it is irrelevant
    # Ignore LOG_CODE_COLLECTION_REMOVED_ALL_RESOURCES (R) because individual logs will be available as LOG_CODE_COLLECTION_REMOVED_RESOURCE (r)
    # Ignore LOG_CODE_COLLECTION_DELETED_RESOURCE (d) - Why?
    $logs = ps_query("SELECT `ref`, `type`, resource
            FROM collection_log
           WHERE collection = ?
             AND (
                   `type` = ? AND BINARY `type` <> BINARY UPPER(`type`)
                OR `type` = ? AND BINARY `type` <> BINARY UPPER(`type`)
                OR `type` = ? AND BINARY `type` =  BINARY UPPER(`type`)
             )
             AND `ref` < ?
        ORDER BY `ref` ASC;", $parameters);

    if (count($logs) == 0) {
        return;
    }

    remove_all_resources_from_collection($collection);

    foreach ($logs as $log) {
        if ($log["ref"] == $ref) {
            break;
        }

        switch ($log["type"]) {
            case LOG_CODE_COLLECTION_ADDED_RESOURCE:
                add_resource_to_collection($log['resource'], $collection);
                break;

            case LOG_CODE_COLLECTION_REMOVED_RESOURCE:
                remove_resource_from_collection($log['resource'], $collection);
                break;

            case LOG_CODE_COLLECTION_DELETED_ALL_RESOURCES:
                /*We remove all resources rather than delete all again because the user is just replaying events and
                if we are deleting all at this point it will have undesired side effects such as deleting permanently
                the resources or moving to Deleted state when the resources were meant to be in a different state*/
                remove_all_resources_from_collection($collection);
                break;

            default:
                // Always move on to the next log if we didn't explictly handled it
                continue 2;
                break;
        }
    }

    redirect("{$baseurl}/pages/collection_log.php?ref={$collection}");
}

function preserve_resource_version($ref)
{
    # Preserve out the existing file when uploading a new one.
    global $rse_version_override_groups, $rse_version_block, $usergroup;
    if (isset($rse_version_override_groups) && in_array($usergroup, $rse_version_override_groups) && isset($rse_version_block) && $rse_version_block) {
        // Versioning has been disabled, no action required.
        return false;
    }

    $old_extension = ps_value("SELECT file_extension value from resource where ref=?", array("i",$ref), "");

    if ($old_extension != "") {
        $old_path = get_resource_path($ref, true, "", true, $old_extension);
        if (file_exists($old_path)) {
            $alt_file = add_alternative_file($ref, '', '', '', $old_extension, 0, '');
            $new_path = get_resource_path($ref, true, '', true, $old_extension, -1, 1, false, "", $alt_file);

            copy($old_path, $new_path);

            # Also copy thumbnail
            $old_thumb = get_resource_path($ref, true, 'thm', true, "");
            if (file_exists($old_thumb)) {
                $new_thumb = get_resource_path($ref, true, 'thm', true, "", -1, 1, false, "", $alt_file);
                copy($old_thumb, $new_thumb);
            }

            # Store this value so it is written to the log later.
            global $previous_file_alt_ref;
            $previous_file_alt_ref = $alt_file;
        }
    }
}


function log_resource_version($ref, $log_ref)
{
    global $rse_version_override_groups, $rse_version_block, $usergroup;
    if (isset($rse_version_override_groups) && in_array($usergroup, $rse_version_override_groups) && isset($rse_version_block) && $rse_version_block) {
        // Versioning has been disabled, no action required.
        return false;
    }
    # After uploading an image and writing to the resource log, update the resource log so it stores the ref of the alternative file.
    global $previous_file_alt_ref;
    if (isset($previous_file_alt_ref)) {
        $parameters = array("i",$previous_file_alt_ref, "i",$log_ref);
        ps_query("UPDATE resource_log set previous_file_alt_ref=? where ref=?", $parameters);
    }
}

function exclude_prior_versions($resource)
{
    $extra_query = new PreparedStatementQuery();
    # Filter the alternative files view to exclude alternative files that have been created to store earlier revisions.
    # This removes them from both the resource view page and also the 'manage alternative files' area.
    $extra_query->sql = "AND ref not in (select previous_file_alt_ref
            from resource_log where previous_file_alt_ref is not null and type='u' and resource=?)";
    $extra_query->parameters = array("i",$resource);
    return $extra_query;
}


function revert_bulk_metadata($ref, $field, $existing, $postvals, &$errors)
{
    # Process the batch revert action - hooks in to the save operation (save_resource_data_multi())
    global $FIXED_LIST_FIELD_TYPES, $lang, $user_local_timezone;

    if (($postvals["modeselect_" . $field["ref"]] ?? "") == "Revert") {
        $revert_date = $postvals["revert_" . $field["ref"]] ?? "";

        if (in_array($field["type"], $FIXED_LIST_FIELD_TYPES)) {
            // Check if nodes can be reverted - only supported from date moved to system upgrade level 23 (v10.1)
            $revert_min_time = get_sysvar("fixed_list_revert_enabled");
            if ($revert_min_time  > $revert_date) {
                $errors[$field["ref"]] = str_replace("[date]", $revert_min_time, $lang["rse_version_invalid_time"]);
                return false;
            }
        }

        # The incoming revert date is in local timezone; convert it to UTC for the fetch
        $dateTime_from = $revert_date;
        $newDateTime = new DateTime($dateTime_from, new DateTimeZone($user_local_timezone));
        $newDateTime->setTimezone(new DateTimeZone("UTC"));
        $revert_date = $newDateTime->format("Y-m-d H:i:s");

        # Find the value of this field as of this date and time in the resource log.
        $parameters = array("i",$ref, "i",$field["ref"], "s",$revert_date);
        $value = ps_value("SELECT previous_value value from resource_log
            where resource=? and resource_type_field=?
            and (type='e' or type='m') and date>? and previous_value is not null order by date limit 1", $parameters, -1);
        if ($value != -1) {
            return $value;
        }
        // No log entries for this field, don't change
        return $existing;
    }
    return false;
}

function version_log_fields()
{
    # Extend get_resource_log so that the state of the previous value is fetched also.
    return new PreparedStatementQuery(
        ",previous_file_alt_ref, ((r.previous_value IS NOT NULL AND (r.type='e' OR r.type='m' OR r.type='N'))
            OR (r.previous_file_alt_ref IS NOT NULL AND r.type='u')) revert_enabled"
    );
}

function render_version_column_heading()
{
    global $lang;
    ?>
    <td width="5%">
        <div class="ListTools"><?php echo escape($lang["tools"]); ?></div>
    </td>
    <?php
}


function render_version_column($log, array $collection_info)
{
    global $lang, $baseurl;

    if (!$log['revert_state_enabled']) {
        ?>
        <td></td>
        <?php
        return;
    }


    if (!isset($GLOBALS['cache_rse_version_collection_edit'][$collection_info["ref"]])) {
        $GLOBALS['cache_rse_version_collection_edit'][$collection_info["ref"]] = collection_writeable($collection_info["ref"]);
    }

    if ($GLOBALS['cache_rse_version_collection_edit'][$collection_info["ref"]]) {
        $url = generateURL(
            "{$baseurl}/pages/rse_version/revert.php",
            array(
            "collection" => $collection_info["ref"],
            "ref"       => $log["ref"],
            )
        );

        ?>
        <td>
        <div class="ListTools">
        <a href="<?php echo $url; ?>"
           onclick="CentralSpaceLoad(this, true); return false;"><?php echo LINK_CARET . $lang["rse_version_revert_state"]; ?></a>
        </div>
        </td>
        <?php
    } else {
        # Don't offer revert option if user doesn't have permission to update the collection.
        ?>
        <td>
        <div class="ListTools">
        </div>
        </td>
        <?php
    }
}


function collection_version_fields()
{
    return sprintf(
        ",
            IF(
                   (`type` = '%s' AND BINARY `type` <> BINARY UPPER(`type`))
                OR `type` = '%s'
                OR (`type` = '%s' AND BINARY `type` = BINARY UPPER(`type`)), true, false
            ) AS revert_state_enabled",
        LOG_CODE_COLLECTION_ADDED_RESOURCE,
        LOG_CODE_COLLECTION_REMOVED_RESOURCE,
        LOG_CODE_COLLECTION_DELETED_ALL_RESOURCES
    );
}

function render_revert_mode($field)
{
    global $lang;
    ?>
    <option value="Revert"><?php echo escape($lang["revertmetadatatodatetime"]); ?></option>
    <?php
}

    #edit_all_mode_js
    #edit_all_after_findreplace


function render_revert_mode_js()
{
    # Add to the JS executed when a mode selector is changed on 'edit all', but not immediately after the preceding closing brace
    global $n;
    ?>
    var r=document.getElementById('revert_<?php echo (int) $n?>');
    if (this.value=='Revert')
        {
         /*
        hide default input field(s) - q var
        show revert to state as of datetime - r var
        hide findreplace fr var
        */

        q.style.display='none';
        r.style.display='block';
        fr.style.display='none';

        /* cf refers to copy from field - not always present, e.g. date field */
        if (typeof cf !== 'undefined')
            {
            // the variable is defined
            cf.style.display='none';
            }

        let existingoptions = document.getElementById('displayexisting_<?php echo (int) $n?>');
        if (existingoptions !== null)
            {
            existingoptions.style.display='none';
            }

        }
    else
        {
        r.style.display='none';
        }
    <?php
}

function render_revert_date($field, $n)
{
    # Add a revert date/time box after 'edit all' mode selector when reversion mode selected.
    global $lang;
    $initial_revert_to_date = offset_user_local_timezone(date('YmdHis'), 'Y-m-d H:i');
    ?>
    <div class="Question" id="revert_<?php echo (int) $n?>" style="display:none;border-top:none;">
    <label>&nbsp;</label>
    <input type="text" name="revert_<?php echo (int) $field["ref"]; ?>" class="stdwidth" value="<?php echo escape($initial_revert_to_date); ?>" />
    </div>
    <?php
}

function render_revert_status()
{
    global $lang;
    ?>
    <script>
    jQuery(document).ready(function()
        {
        jQuery("#editthis_status").click(function()
            {
            var edit_mode_status          = jQuery("#edit_mode_status");
            var question_status           = jQuery("#question_status");
            var modeselect_status         = jQuery("#modeselect_status");
            var revert_status_to_date  = jQuery("#revert_status_to_date");

            if(jQuery(this).is(":checked") && question_status.is(":visible") !== false)
                {
                question_status.show();
                edit_mode_status.show();

                modeselect_status_onchange(modeselect_status);

                return true;
                }

            question_status.hide();
            edit_mode_status.hide();
            revert_status_to_date.hide();

            return true;
            });
        });
    </script>
    <div class="Question" id="edit_mode_status" style="display: none; padding-bottom: 0px; margin-bottom: 0px;">
        <label for="modeselect_status"><?php echo escape($lang["editmode"]); ?></label>
        <select id="modeselect_status" class="stdwidth" name="modeselect_status" onchange="modeselect_status_onchange(this);">
            <option value=""></option>
            <option value="revert"><?php echo escape($lang["revertmetadatatodatetime"]); ?></option>
        </select>
        <script>
        function modeselect_status_onchange(el)
            {
            var modeselect_status = jQuery(el);
            var question_status  = jQuery("#question_status");
            var revert_status_to_date  = jQuery("#revert_status_to_date");

            if(modeselect_status.val() == "revert")
                {
                question_status.hide();
                revert_status_to_date.show();

                return true;
                }

            question_status.show();
            revert_status_to_date.hide();

            return true;
            }
        </script>
        <div class="clearerleft"></div>
    </div>
    <div class="Question" id="revert_status_to_date" style="display: none; border-top: none;">
        <input type="text" name="revert_status_to_date" class="stdwidth" value="<?php echo date("Y-m-d H:i"); ?>" />
        <div class="clearerleft"></div>
    </div>
    <?php
}


function get_prior_archive_state($resource_ref, $old_archive)
{
    if (getval("modeselect_status", "") !== "revert") {
        return false;
    }

    $revert_status_to_date = trim(getval("revert_status_to_date", ""));
    if ($revert_status_to_date === "") {
        return $old_archive;
    }

    $parameters = array("i",$resource_ref, "s",$revert_status_to_date);
    $archive_status_at_date = ps_value("SELECT previous_value as `value`
                FROM resource_log
               WHERE resource = ? AND `type` = 's' AND previous_value IS NOT NULL AND `date` >= ?
            ORDER BY ref ASC
            LIMIT 1;", $parameters, null);

    if (!is_null($archive_status_at_date) && trim($archive_status_at_date) !== "" && is_numeric($archive_status_at_date)) {
        return $archive_status_at_date;
    }

    return $old_archive;
}

/**
 * Resolve the inverse of the logged node changes without dropping subsequent choices.
 *
 * @param array $field Current field definition.
 * @param array $entry Authorised metadata log entry.
 * @return array|null Proposed changes, an empty array for no change, or null for an unsafe change.
 */
function resource_log_node_revert(array $field, array $entry): ?array
{
    $tree = $field['type'] == FIELD_TYPE_CATEGORY_TREE;
    $keys = $tree ? ['path', 'translated_path', 'name', 'translated_name'] : ['name', 'translated_name'];
    preg_match_all('/^([+-]) (.+)$/m', $entry['diff'], $matches, PREG_SET_ORDER);
    $wanted = [];
    foreach ($matches as $match) {
        $wanted[mb_strtolower(trim($match[2]))] = true;
    }
    $options = $parents = $labels = [];
    foreach (get_nodes($field['ref'], null, $tree) as $node) {
        if ($tree) {
            $parents[$node['ref']] = $node['parent'];
        }
        foreach ($keys as $priority => $key) {
            $name = mb_strtolower(trim($node[$key]));
            if (isset($wanted[$name])) {
                $options[$priority][$name][$node['ref']] = $node['active'];
                $labels[$node['ref']] = $node[$tree ? 'translated_path' : 'translated_name'];
            }
        }
    }
    // A bare name can refer to more than one branch. Prefer the full logged path.
    ksort($options);
    $current = get_resource_nodes($entry['resource'], $field['ref']);
    $add = $remove = [];
    foreach ($matches as $match) {
        $name = mb_strtolower(trim($match[2]));
        foreach ($options as $index) {
            if (isset($index[$name])) {
                if (count($index[$name]) !== 1) {
                    return null;
                }
                $id = array_key_first($index[$name]);
                if ($match[1] === '-' && !in_array($id, $current)) {
                    if (!$index[$name][$id]) {
                        return null;
                    }
                    $add[$id] = $labels[$id];
                } elseif ($match[1] === '+' && in_array($id, $current)) {
                    $remove[$id] = $labels[$id];
                }
                continue 2;
            }
        }
        // Never apply just half a change if a logged option has since disappeared.
        return null;
    }
    if ($tree && $GLOBALS['category_tree_add_parents']) {
        // A later choice may still need a parent added by this event.
        foreach (array_merge(array_diff($current, array_keys($remove)), array_keys($add)) as $id) {
            while (!empty($parents[$id])) {
                $parent = $parents[$id];
                unset($remove[$parent], $parents[$id]);
                $id = $parent;
            }
        }
    }
    $count = count($current) + count($add) - count($remove);
    if (
        ($field['required'] && !$count)
        || ($count > 1 && in_array($field['type'], [FIELD_TYPE_RADIO_BUTTONS, FIELD_TYPE_DROP_DOWN_LIST]))
        || ($count > 2 && $field['type'] == FIELD_TYPE_DATE_RANGE)
    ) {
        return null;
    }
    return ($add || $remove) ? compact('current', 'add', 'remove') : [];
}

/**
 * Prepare the same preview for the standalone and resource panel confirmation forms.
 *
 * @param array $resource Current authorised resource.
 * @param array $entry Its authorised log entry.
 * @return array|null Proposed change, an empty array for no change, or null when not permitted.
 */
function resource_log_revert(array $resource, array $entry): ?array
{
    global $system_read_only, $userref, $FIXED_LIST_FIELD_TYPES;

    $ref = (int) $resource['ref'];
    if (
        !$entry['revert_enabled'] || $entry['resource'] != $ref || !checkperm('v')
        || $system_read_only || resource_file_readonly($ref) || is_anonymous_user()
        || getval('k', '') !== '' || upload_share_active() !== false
        || ($resource['lock_user'] > 0 && $resource['lock_user'] != $userref)
    ) {
        return null;
    }

    if ($entry['type'] === LOG_CODE_UPLOADED) {
        $alt = (int) $entry['previous_file_alt_ref'];
        if ($alt <= 0 || !resource_file_replace_allowed($ref, $resource)) {
            return null;
        }
        $file = get_alternative_file($ref, $alt);
        if (!$file) {
            return null;
        }
        $previous = get_resource_path($ref, true, '', false, $file['file_extension'], alternative: $alt);
        $current = get_resource_path($ref, true, '', false, $resource['file_extension']);
        if (!is_file($previous) || !is_readable($previous) || !is_file($current) || !is_readable($current)) {
            return null;
        }
        // Include the latest upload even for same-size files replaced within the same second.
        $latest = ps_value(
            'SELECT MAX(ref) AS value FROM resource_log WHERE resource = ? AND BINARY type = ?',
            ['i', $ref, 's', LOG_CODE_UPLOADED],
            0
        );
        return ['alternative' => $alt, 'current' => [$latest, filemtime($current), filemtime($previous)]];
    }

    $id = (int) $entry['field'];
    if (
        !in_array($entry['type'], [LOG_CODE_EDITED, LOG_CODE_MULTI_EDITED, LOG_CODE_NODE_REVERT], true)
        || $id <= 0 || $entry['previous_value'] === null || !metadata_field_edit_access($id)
        || !get_edit_access($ref, $resource['archive'], $resource)
    ) {
        return null;
    }
    $field = get_resource_type_field($id);
    if (
        !$field || !$field['active']
        || (!$field['global'] && !in_array($resource['resource_type'], explode(',', (string) $field['resource_types'])))
    ) {
        return null;
    }
    if (in_array($field['type'], $FIXED_LIST_FIELD_TYPES) || $field['type'] == FIELD_TYPE_DATE_RANGE) {
        return resource_log_node_revert($field, $entry);
    }

    $previous = (string) $entry['previous_value'];
    if ($field['required'] && trim($previous) === '') {
        return null;
    }
    $current = get_data_by_field($ref, $id);
    return $current === $previous ? [] : compact('current', 'previous');
}

/**
 * Identify the displayed proposal to detect stale confirmations. Permissions are checked separately.
 *
 * @param array $entry Selected log entry.
 * @param array $change Proposed change calculated from current data.
 * @return string Fingerprint for the confirmation form.
 */
function resource_log_revert_state(array $entry, array $change): string
{
    return hash('sha256', serialize([$entry['ref'], $entry['resource'], $entry['field'], $change]));
}

/**
 * Confirm a single log change using a fresh server-side preview. Never accept values from the form.
 *
 * @param array $entry Authorised log entry.
 * @param array|null $change Fresh result of resource_log_revert().
 * @param string $return_url Internal destination to refresh on success.
 * @return void Exits with an error or redirects after writing the new version.
 */
function submit_resource_log_revert(array $entry, ?array $change, string $return_url): void
{
    global $lang;

    if (!enforcePostRequest(false)) {
        exit(escape($lang['error-405-method-not_allowed']));
    }
    if ($change === null || getval('revert_action', '') !== 'revert') {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    if (!$change || getval('revert_state', '') !== resource_log_revert_state($entry, $change)) {
        http_response_code(409);
        exit(escape($lang['log-revert-stale']));
    }

    $ref = (int) $entry['resource'];
    $field = (int) $entry['field'];
    $errors = [];
    if (isset($change['alternative'])) {
        include_once __DIR__ . '/image_processing.php';
        $saved = revert_resource_file($ref, $entry);
    } elseif (isset($change['add'])) {
        $add = array_keys($change['add']);
        $remove = array_keys($change['remove']);
        $saved = !$add || add_resource_nodes($ref, $add, false, false);
        if ($saved) {
            delete_resource_nodes($ref, $remove, false);
            if (in_array($field, get_resource_table_joins(true))) {
                refresh_resource_search_field_columns($ref, [get_resource_type_field($field)]);
            }
            log_node_changes($ref, $add, $remove, $lang['revert_log_note']);
        }
    } else {
        $saved = update_field($ref, $field, $change['previous'], $errors, false);
        if ($saved) {
            resource_log(
                $ref,
                LOG_CODE_EDITED,
                $field,
                $lang['revert_log_note'],
                $change['current'],
                $change['previous']
            );
        }
    }
    if (!$saved) {
        http_response_code(422);
        exit(escape($errors ? implode("\n", $errors) : $lang['log-revert-failed']));
    }
    redirect($return_url);
}

/**
 * Render the preview and POST confirmation in the resource panel or standalone version page.
 *
 * @param array $entry Authorised entry to restore.
 * @param array $change Proposed change calculated by resource_log_revert().
 * @param string $url Form action including the resource and log context.
 * @param bool $panel Whether the form submits in the resource overlay.
 * @return void
 */
function render_resource_log_revert(array $entry, array $change, string $url, bool $panel): void
{
    global $lang;

    ?>
    <form method="post" id="rse_revert_form" action="<?php echo escape($url); ?>"
        <?php if ($panel) { ?>
            data-resource-content-form data-log-revert
        <?php } else { ?>
            onsubmit="return CentralSpacePost(this, true);"
        <?php } ?>
    >
        <?php generateFormToken('rse_revert_form'); ?>
        <input type="hidden" name="revert_action" value="revert">
        <input type="hidden" name="revert_state"
            value="<?php echo escape(resource_log_revert_state($entry, $change)); ?>">
        <?php if (isset($change['alternative'])) { ?>
            <p><?php echo escape($lang['revertingwillreplace']); ?></p>
            <?php render_log_version_preview((int) $entry['resource'], $change['alternative']); ?>
        <?php } elseif (isset($change['add'])) { ?>
            <?php foreach (['add' => 'revertingwilladd', 'remove' => 'revertingwillremove'] as $action => $label) {
                if ($change[$action]) { ?>
                    <p><?php echo escape($lang[$label]); ?></p>
                    <ul>
                        <?php foreach ($change[$action] as $option) { ?>
                            <li><?php echo escape($option); ?></li>
                        <?php } ?>
                    </ul>
                <?php }
            } ?>
        <?php } else { ?>
            <p><?php echo escape($lang['revertingwillapply']); ?></p>
            <div class="resource-log-diff">
                <?php if ($change['current'] !== '') { ?>
                    <div><?php echo nl2br(escape('- ' . $change['current'])); ?></div>
                <?php } ?>
                <?php if ($change['previous'] !== '') { ?>
                    <div><?php echo nl2br(escape('+ ' . $change['previous'])); ?></div>
                <?php } ?>
            </div>
        <?php } ?>
        <div class="resource-form-actions">
            <button type="submit"><?php echo escape($lang['log-confirm-revert']); ?></button>
        </div>
    </form>
    <?php
}

/**
 * Render a thumbnail for the original or for an authorised previous version.
 *
 * @param int $ref Resource reference.
 * @param int $alternative Backup file reference, or -1 for the current original.
 * @return void
 */
function render_log_version_preview(int $ref, int $alternative): void
{
    global $baseurl_short, $lang;

    $image = $baseurl_short . 'gfx/no_preview/default.png';
    $resource = get_resource_data($ref);
    $watermark = resource_watermark_required($ref, 'view');
    if (
        resource_download_allowed($resource, 'thm', $resource['resource_type'], $alternative)
        && is_file(get_resource_path($ref, true, 'thm', false, watermarked: $watermark, alternative: $alternative))
    ) {
        $image = get_resource_path($ref, false, 'thm', false, watermarked: $watermark, alternative: $alternative);
    }
    ?>
    <img src="<?php echo escape($image); ?>" alt="<?php echo escape($lang['preview']); ?>">
    <?php
}

/**
 * Render the uploaded version represented by this event or the standalone revert link.
 *
 * @param string $column Log column.
 * @param mixed $value Column value.
 * @param array $logentry Authorised entry with its effective revert permission.
 * @return bool Whether the version column was handled.
 */
function render_version_log_entry($column, $value, $logentry)
{
    global $lang, $baseurl_short;

    if ($column === 'revert_enabled' && $value) {
        $url = generateURL($baseurl_short . 'pages/rse_version/revert.php', ['ref' => $logentry['ref']]);
        ?>
        <tr>
            <td><?php echo escape($lang['actions']); ?></td>
            <td>
                <a href="<?php echo escape($url); ?>" onclick="return CentralSpaceLoad(this, true);">
                    <?php echo LINK_CARET . escape($lang['revert']); ?>
                </a>
            </td>
        </tr>
        <?php
        return true;
    }
    if ($logentry['type'] !== LOG_CODE_UPLOADED || $column !== 'diff') {
        return false;
    }

    // The next replacement backed up the file uploaded by this entry.
    $ref = (int) $logentry['resource'];
    $next = ps_query(
        'SELECT previous_file_alt_ref
           FROM resource_log
          WHERE resource = ? AND BINARY type = ? AND ref > ?
          ORDER BY ref
          LIMIT 1',
        ['i', $ref, 's', LOG_CODE_UPLOADED, 'i', $logentry['ref']]
    );
    $alternative = -1;
    if ($next) {
        $alternative = (int) $next[0]['previous_file_alt_ref'];
        $file = $alternative > 0 ? get_alternative_file($ref, $alternative) : false;
        if (
            !$file
            || !is_file(get_resource_path($ref, true, '', false, $file['file_extension'], alternative: $alternative))
        ) {
            return true;
        }
        $resource = get_resource_data($ref);
        if (resource_download_allowed($resource, '', $resource['resource_type'], $alternative)) {
            $download = generateURL($baseurl_short . 'pages/download_progress.php', [
                'ref' => $ref,
                'alternative' => $alternative,
                'ext' => $file['file_extension'],
            ]);
            $url = generateURL($baseurl_short . 'pages/terms.php', ['ref' => $ref, 'url' => $download]);
        }
    }
    ?>
    <tr>
        <td><?php echo escape($lang['difference']); ?></td>
        <td>
            <?php render_log_version_preview($ref, $alternative); ?>
            <?php if (isset($url)) { ?>
                <a href="<?php echo escape($url); ?>" onclick="return CentralSpaceLoad(this, true);">
                    <?php echo escape($lang['logdownloadearlierversion']); ?>
                </a>
            <?php } ?>
        </td>
    </tr>
    <?php
    return true;
}
