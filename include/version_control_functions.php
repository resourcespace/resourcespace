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

function render_version_log_entry($column, $value, $logentry)
{
    global $lang, $baseurl;
    if ($logentry["type"] == LOG_CODE_UPLOADED && $column == "diff") {
        // For images, display the uploaded image in the "Difference" section of the log.
        $name = $lang["difference"];
        $resource = $logentry["resource"];
        $image = "";

        # Attempt to find the image. For the latest upload, this is the current file.
        $parameters = array("i",$resource, "i",$logentry["ref"]);
        $latest = ps_query("SELECT previous_file_alt_ref from resource_log
                where resource=? and type='u' and ref>?
                order by ref limit 1", $parameters);

        if (count($latest) == 0 || !isset($latest[0]["previous_file_alt_ref"])) {
            # There are no subsequent uploads. The current file is the latest one.
            $image_path = get_resource_path($resource, true, "thm");
            if (file_exists($image_path)) {
                $image = get_resource_path($resource, false, "thm");
            } else {
                $image = $baseurl . '/gfx/no_preview/default.png';
            }
        } else {
            # We've found a more recent upload; the upload therefore is represented in the alternative file for this.
            $alt_file = $latest[0]["previous_file_alt_ref"];

            if ($alt_file) {
                $alter_data = get_alternative_file($resource, $alt_file);
            }

            $image_path = get_resource_path($resource, true, 'thm', true, "", -1, 1, false, "", $alt_file);
            if (file_exists($image_path)) {
                $image = get_resource_path($resource, false, 'thm', true, "", -1, 1, false, "", $alt_file);
            } else {
                // If an image does not exist, get a nopreview image by looking at the extension of the alternative file
                $image = $baseurl . '/gfx/no_preview/default.png';
            }
        }

        echo "<tr><td>" . $name . "</td><td>";
        echo "<img src='" . $image . "' />";
        if (isset($alt_file)) {
            //Only add the download link if this is an alternative file
            $altdlparams = array(
                "ref" => $resource,
                "url" =>  generateURL($baseurl . "/pages/download_progress.php", array("ref" => $resource,
                        "alternative" => $alt_file,
                        "ext" => $alter_data['file_extension']
                        ))
                );

            $altdl_link = generateURL($baseurl . "/pages/terms.php", $altdlparams);
            echo "<br/><a href='" . $altdl_link . "'  onClick='return CentralSpaceLoad(this,true);'>" . LINK_CARET . $lang['logdownloadearlierversion'] . "</a>";
        }
        echo "</td></tr>";
        return true;
    } elseif ($column == "revert_enabled" && $value > 0) {
        $show_revert_link = false;
        if ($logentry["type"] == LOG_CODE_UPLOADED) { // Show revert link for Replace file.
            $show_revert_link = true;
        } elseif (isset($logentry["field"])) {
            $field_info = get_resource_type_field($logentry["field"]);
            if ((bool)$field_info["required"] === false || trim($logentry["previous_value"]) != "") {
                $show_revert_link = true;
            }
        }
        if ($show_revert_link) {
            ?>
            <td><?php echo escape($lang["actions"]); ?></td>
            <td><a href="<?php echo $baseurl; ?>/pages/rse_version/revert.php?ref=<?php echo $logentry["ref"]; ?>" onClick="CentralSpaceLoad(this,true);return false;"><?php echo LINK_CARET . $lang["revert"]; ?></a></td>
            <?php
            return true;
        }
    }
    return false;
}
