<?php

/**
 * Fetch a list of actions for the workflow
 * Action text, name, and button text support i18n translation strings
 *
 * @param  string|int   $status Filter based on statusfrom, only a single workflow state reference can be passed
 * @param  string|int   $ref    Reference ID of action to return a single specific action
 *
 * @return array            SQL results from workflow_actions table.
 *                          name, text, and buttontext values are translated using i18n translation
 */
function rse_workflow_get_actions($status = "", $ref = ""): array
{
    # Check if we are searching for actions specific to a status
    $condition = new PreparedStatementQuery();
    if ($status != "" && is_int($status)) {
        $condition = new PreparedStatementQuery('WHERE wa.statusfrom = ? ', ['i', $status]);
    }
    if ($ref != "") {
        $condition = new PreparedStatementQuery(
            sprintf(
                '%s%s wa.ref = ? ',
                $condition->sql,
                $condition->sql === '' ? 'WHERE' : 'AND'
            ),
            array_merge($condition->parameters, ['i', $ref])
        );
    }

    $results = ps_query(
        "SELECT
            wa.ref,
            wa.text,
            wa.name,
            wa.buttontext,
            wa.statusfrom,
            wa.statusto,
            a.notify_group,
            a.name AS statusto_name,
            a.more_notes_flag,
            a.notify_user_flag,
            a.email_from,
            a.bcc_admin
        FROM workflow_actions AS wa
        LEFT OUTER JOIN archive_states AS a ON wa.statusto = a.code {$condition->sql}
        GROUP BY wa.ref
        ORDER BY wa.ref, wa.statusfrom, wa.statusto ASC",
        $condition->parameters
    );

    foreach ($results as &$row) {
        $row["text"]        = i18n_get_translated($row["text"]);
        $row["name"]        = i18n_get_translated($row["name"]);
        $row["buttontext"]  = i18n_get_translated($row["buttontext"], "workflow-actions");
    }

    return $results;
}

/**
 * Save an action from the workflow editor.
 *
 * @param string|int $ref Existing action reference or "new".
 * @param array|null $action Submitted values, or null for the single-state form.
 * @return bool Whether the supplied action could be saved.
 */
function rse_workflow_save_action($ref = "", ?array $action = null): bool
{
    if (!$GLOBALS['rse_workflow'] || !checkperm('a')) {
        return false;
    }
    if ($ref === '') {
        $ref = getval('ref', '');
    }
    $action ??= [
        'name' => getval('actionname', ''),
        'text' => getval('actiontext', ''),
        'buttontext' => getval('buttontext', ''),
        'statusfrom' => getval('actionfrom', ''),
        'statusto' => getval('actionto', ''),
    ];
    if (in_array((string) $action['statusto'], explode(',', $action['statusfrom']), true)) {
        return false;
    }
    $params = [
        's', $action['name'],
        's', $action['text'],
        's', $action['buttontext'],
        's', $action['statusfrom'],
        'i', $action['statusto'],
    ];
    if ($ref === 'new') {
        ps_query(
            'INSERT INTO workflow_actions (name, text, buttontext, statusfrom, statusto) VALUES (?, ?, ?, ?, ?)',
            $params
        );
    } elseif (is_int_loose($ref)) {
        ps_query(
            'UPDATE workflow_actions SET name = ?, text = ?, buttontext = ?, statusfrom = ?, statusto = ? WHERE ref = ?',
            [...$params, 'i', $ref]
        );
    } else {
        return false;
    }
    return true;
}

function rse_workflow_delete_action($action)
{
    ps_query("DELETE FROM workflow_actions WHERE ref = ?", array("i",$action));
    return true;
}

function rse_workflow_get_archive_states()
{
        $rawstates = ps_query('SELECT ' . columns_in('archive_states') . ' FROM archive_states ORDER BY code ASC;', array(), "workflow");

        global $additional_archive_states, $lang;
        $states = array();

    foreach ($rawstates as $rawstate) {
        // Reformat into new array
        $states[$rawstate['code']]['name'] = $rawstate['name'];
        $states[$rawstate['code']]['notify_group'] = $rawstate['notify_group'];
        $states[$rawstate['code']]['more_notes_flag'] = $rawstate['more_notes_flag'];
        $states[$rawstate['code']]['notify_user_flag'] = $rawstate['notify_user_flag'];
        $states[$rawstate['code']]['rse_workflow_email_from'] = $rawstate['email_from'];
        $states[$rawstate['code']]['rse_workflow_bcc_admin'] = $rawstate['bcc_admin'];
        $states[$rawstate['code']]['simple_search_flag'] = $rawstate['simple_search_flag'];
        $states[$rawstate['code']]['icon'] = $rawstate['icon'] != "" ? $rawstate['icon'] : (WORKFLOW_DEFAULT_ICONS[$rawstate['code']] ?? WORKFLOW_DEFAULT_ICON);
        $states[$rawstate['code']]['skip_required_fields'] = $rawstate['skip_required_fields'];
        // Identify states that are set in config.php and cannot be deleted here
        if (in_array($rawstate['code'], $additional_archive_states)) {
            $states[$rawstate['code']]['fixed'] = true;
        } else {
            $states[$rawstate['code']]['fixed'] = false;
        }
    }

        //Add $additional_archive_states from config.php to table so can be managed here if deleted from config
    foreach ($additional_archive_states as $additional_archive_state) {
        if (!isset($states[$additional_archive_state])) {
            // Set name of archive state (will just be the ref if not set in lang file)
            $statename = $additional_archive_state;
            if (isset($lang['status' . $additional_archive_state])) {
                $statename = $lang['status' . $additional_archive_state];
            }
            rse_workflow_create_state([
                'code' => $additional_archive_state,
                'name' => $statename,
            ]);
            clear_query_cache("workflow");
            $states[$additional_archive_state]['name'] = $lang['status' . $additional_archive_state];
            $states[$additional_archive_state]['fixed'] = true;
        }
    }

        // Add default system states
    for ($workflow_state = -2; $workflow_state <= 3; $workflow_state++) {
        $workflow_state_name = $lang["status{$workflow_state}"];

        if (!isset($states[$workflow_state])) {
            $simple_search_flag = ($workflow_state == 0 ? 1 : 0);

            $icon = WORKFLOW_DEFAULT_ICONS[$workflow_state] ?? 'cog';
            rse_workflow_create_state([
                'code' => $workflow_state,
                'name' => $workflow_state_name,
                'simple_search_flag' => $simple_search_flag,
                'icon' => $icon,
            ]);
            clear_query_cache("workflow");
        }

        $states[$workflow_state]['name'] = $workflow_state_name;
        $states[$workflow_state]['fixed'] = true;
    }

        return $states;
}

function rse_workflow_delete_state($state, $newstate)
{
    ps_query("UPDATE resource SET archive = ? WHERE archive = ?", array("i",$newstate,"i",$state));
    ps_query("DELETE FROM archive_states WHERE code = ?", array("s",$state));
    clear_query_cache("workflow");
    return true;
}

/**
* Validate list of actions for a resource or a batch of resources. For a batch of
* resources, an action is valid only if using the 'wf' permission is set for that action.
*
* @param array $actions         List of workflow actions (@see rse_workflow_get_actions())
* @param bool  $use_perms_only  Validate actions using edit access (e perm) on the destination state -OR- 'wf' permissions
*
* @return array
*/
function rse_workflow_get_valid_actions(array $actions, $use_perms_only)
{
    /** $resource, $edit_access are used on the view page to determine valid actions for a resource where we run a
    * proper action validation (@see rse_workflow_validate_action())
    */
    global $resource, $edit_access;

    if ($use_perms_only) {
        return array_filter($actions, function ($action) {
            return checkperm("e{$action['statusto']}") || checkperm("wf{$action['ref']}");
        });
    }

    return array_filter($actions, function ($action) use ($resource, $edit_access) {
        $resource["edit_access"] = $edit_access;
        return rse_workflow_validate_action($action, $resource);
    });
}

/**
* Validate a workflow action for a particular resource
*
* @param array $action   Workflow action structure (@see rse_workflow_get_actions())
* @param array $resource Resource structure (@see get_resource_data() or do_search())
*
* @return bool
*/
function rse_workflow_validate_action(array $action, array $resource)
{
    if (empty($action) || empty($resource)) {
        return false;
    }

    $resource_in_valid_state = in_array($resource['archive'], explode(',', $action['statusfrom']));

    // resource[edit_access] can be added by outside context if this information is already available to increase performance
    // if action is validated for a list of resources (3k+) that we had to iterate over
    if (!isset($resource["edit_access"])) {
        $edit_access = (get_edit_access($resource["ref"], $resource["archive"], $resource));
    } else {
        $edit_access = (is_bool($resource["edit_access"]) ? $resource["edit_access"] : false);
    }

    $check_edit_access = ($edit_access && checkperm("e{$action['statusto']}"));

    // Provide workflow action option if user has access to it without having edit access to resource
    // Use case: a particular user group doesn't have access to the archive state but still needs to be
    // able to move the resource to a different state.
    $checkperm_wf = checkperm("wf{$action['ref']}");

    return $resource_in_valid_state && ($check_edit_access || $checkperm_wf);
}


/**
* Compile workflow actions for the unified dropdown actions. This will validate actions using only 'wf' permissions (@see rse_workflow_get_valid_actions)
*
* @param array $url_params Inject any url params if needed. Useful to pass along search params.
*
* @return array
*/
function rse_workflow_compile_actions(array $url_params): array
{
    // Validate actions without going through all resources to not impact performance on huge sets
    $valid_actions = rse_workflow_get_valid_actions(rse_workflow_get_actions(), true);
    if (empty($valid_actions)) {
        return array();
    }

    global $baseurl;

    $wf_actions = array();
    foreach ($valid_actions as $action) {
        $option = array(
            "value" => "rse_workflow_move_to_workflow~" . $action["ref"],
            "label" => i18n_get_translated($action["buttontext"], "workflow-actions"),
            "data_attr" => array(
                "url" => generateURL(
                    "{$baseurl}/pages/rse_workflow/batch_action.php",
                    $url_params,
                    array(
                        "action" => $action["ref"],
                    )
                ),
            ),
            "category" => ACTIONGROUP_EDIT
        );

        $wf_actions[] = $option;
    }

    return $wf_actions;
}


/**
 * Create new workflow state
 *
 * @param array $data New workflow state data. Requires at least a 'name' property!
 *
 * @return boolean|array Returns false if it fails or the new state data.
 */
function rse_workflow_create_state(array $data)
{
    $defaults = [
        'notify_group'       => 0,
        'more_notes_flag'    => 0,
        'notify_user_flag'   => 0,
        'email_from'         => '',
        'bcc_admin'          => 0,
        'simple_search_flag' => 0,
        'icon'               => 'cog',
    ];
    $new_state_data = array_map('trim', $data + $defaults);

    if (!(isset($new_state_data['name']) && $new_state_data['name'] !== '')) {
        return false;
    }

    if (!isset($new_state_data['code'])) {
        // Get the current maximum code reference
        $code = ps_value('SELECT MAX(code) AS `value` FROM archive_states', [], 0);
        $new_state_data['code'] = ++$code;
    }

    ps_query(
        "INSERT INTO archive_states (code, name, notify_group, more_notes_flag, notify_user_flag, email_from, bcc_admin, simple_search_flag, icon)
              VALUES (" . ps_param_insert(9) . ")",
        array(
        "s",$new_state_data['code'],
        "s",$new_state_data['name'],
        "i",$new_state_data['notify_group'],
        "i",$new_state_data['more_notes_flag'],
        "i",$new_state_data['notify_user_flag'],
        "s",$new_state_data['email_from'],
        "i",$new_state_data['bcc_admin'],
        "i",$new_state_data['simple_search_flag'],
        "s",$new_state_data['icon']
        )
    );
    $new_state_data['ref'] = sql_insert_id();

    return $new_state_data;
}

function render_workflow_permissions()
{

    global $lang;
    # ------------ Edit access to workflow actions
    $workflowactions = rse_workflow_get_actions();
    ?>
    <tr class="ListviewTitleStyle">
      <th colspan=3 class="permheader"><?php echo escape($lang["rse_workflow_actions_heading"]); ?></th>
    </tr>
    <?php
    foreach ($workflowactions as $workflowaction) {
         DrawOption(
             "wf" . $workflowaction["ref"],
             $lang["rse_workflow_access"] . " " . $workflowaction["name"]
         );
    }
}

function render_workflow_admin_link()
{
    global $baseurl_short, $lang;

    if (!checkperm('a')) {
        return false;
    }

    render_admin_page_link(
        $baseurl_short . 'pages/rse_workflow/edit_workflow.php',
        'icon-workflow',
        $lang['rse_workflow_manage_workflow'],
        $lang['rse_workflow_manage_workflow-tooltip']
    );
}

function initialise_workflow()
{


      global $lang, $additional_archive_states, $fixed_archive_states, $wfstates, $searchstates, $workflowicons;

    # Update $archive_states and associated $lang variables with entries from database
    $searchstates = array();
    $wfstates = rse_workflow_get_archive_states();

    foreach ($wfstates as $wfstateref => $wfstate) {
        if (!$wfstate['fixed']) {
            $additional_archive_states[] = $wfstateref;
        } else {
            // Save for later so we know which are editable
            $fixed_archive_states[] = $wfstateref;
        }
        if ((isset($wfstate['simple_search_flag']) && $wfstate['simple_search_flag'] != 0) || $wfstateref == 0) { // Always include active state
            $searchstates[] = $wfstateref;
        }
        $lang["status" . $wfstateref] =  i18n_get_translated($wfstate["name"]);
        if (isset($wfstate['icon']) && trim($wfstate['icon']) != "") {
            $workflowicons[$wfstateref] = trim($wfstate['icon']);
        }
    }
    natsort($additional_archive_states);
}

function notify_workflow_contributors($resource, $archive, $existingstates)
{
    global  $baseurl, $lang, $userref, $wfstates, $applicationname, $use_phpmailer;

    $workflowaction = getval('workflowaction', '');

    // Set message text and URL to link to resources
    // The field 'more_workflow_action' is a hidden field which carries input text on the action specific form
    // A textarea named 'more_for_workflow_action' is effectively bound to and copies any keyboard input to 'more_workflow_action'
    $message = $lang["rse_workflow_state_notify_message"] . $lang["status" . $archive];

    if (getval('more_workflow_action_' . $workflowaction, '') != '') {
        $message .= "\n\n" . $lang["rse_workflow_more_notes_title"];
        $message .= "\n\n" . getval('more_workflow_action_' . $workflowaction, '');
    }

    if (count($resource) > 200) {
        // Too many resources to link to directly
        $linkurl = $baseurl . "/pages/search.php?search=archive" . $archive;
    } else {
        $linkurl = $baseurl . "/pages/search.php?search=!list" . implode(":", $resource);
    }

    /***** NOTIFY GROUP SUPPORT IS NOW HANDLED BY ACTIONS *****/

    /*****NOTIFY CONTRIBUTOR*****/
    if (isset($wfstates[$archive]['notify_user_flag']) && $wfstates[$archive]['notify_user_flag'] == 1) {
        $cntrb_arr = array();
        foreach ($resource as $resourceref) {
            $resdata = get_resource_data($resourceref);
            if (isset($resdata['created_by']) && is_numeric($resdata['created_by'])) {
                $contuser = get_user($resdata['created_by']);
                if (!$contuser) {
                    // No contributor listed
                    debug("No valid contributor listed for resource " . $resourceref);
                    continue;
                }

                if (!isset($cntrb_arr[$contuser["ref"]])) {
                    // This contributor needs to be added to the array of users to notify
                    $cntrb_arr[$contuser["ref"]] = array();
                    $cntrb_arr[$contuser["ref"]]["resources"] = array();
                    $cntrb_arr[$contuser["ref"]]["email"] = $contuser["email"];
                    $cntrb_arr[$contuser["ref"]]["username"] = $contuser["username"];
                }
                $cntrb_arr[$contuser["ref"]]["resources"][] = $resourceref;
            }
        }
        // Construct messages for each user
        foreach ($cntrb_arr as $cntrb_user => $cntrb_detail) {
            debug("processing notification for contributing user " . $cntrb_user);
            $message = new ResourceSpaceUserNotification();
            $message->set_subject($applicationname . ": ");
            $message->append_subject("lang_status" . $archive);
            $message->set_text("lang_userresources_status_change");
            $message->append_text("lang_status" . $archive);
            if (getval('more_workflow_action_' . $workflowaction, '') != '') {
                $message->append_text("<br/><br/>");
                $message->append_text("lang_rse_workflow_more_notes_title");
                $message->append_text("<br/>" . getval('more_workflow_action_' . $workflowaction, ''));
            }
            if (count($cntrb_detail["resources"]) > 200) {
                // Too many resources to link to directly
                $linkurl = $baseurl . "/pages/search.php?search=archive" . $archive;
            } else {
                $linkurl = $baseurl . "/pages/search.php?search=!list" . implode(":", $cntrb_detail["resources"]);
            }
            $message->url = $linkurl;
            send_user_notification([$cntrb_user], $message);

            if ($wfstates[$archive]["rse_workflow_bcc_admin"] == 1) {
                debug("processing bcc notifications");
                $bccmessage = clone $message;
                $bccmessage->set_text("lang_user");
                $bccmessage->append_text(": " . $cntrb_detail["username"] . " (#" . $cntrb_user . ")<br/>");
                $bccmessage->append_text_multi($message->get_text(true));
                $bccadmin_users = get_notification_users("SYSTEM_ADMIN");
                send_user_notification($bccadmin_users, $bccmessage);
            }
        }
    }
    /*****END OF NOTIFY CONTRIBUTOR*****/
}


function add_workflow_collection_actions($top_actions, array $options, $collection_data, $urlparams)
{
    global $baseurl_short, $lang, $pagename, $count_result;



    // On special search !collection the actions will be added from add_workflow_search_actions
    if ($pagename != "collections" || $count_result == 0) {
        return false;
    }

    $wf_actions_options = rse_workflow_compile_actions($urlparams);

    return array_merge($options, $wf_actions_options);
}

function add_workflow_search_actions(array $options, array $urlparams)
{
    global $internal_share_access;



    $k = trim((isset($urlparams["k"]) ? $urlparams["k"] : ""));

    if ($k != "" && $internal_share_access === false) {
        return false;
    }

    $wf_actions_options = rse_workflow_compile_actions($urlparams);

    // Append to the current allow list of render_actions_filter (for the selection collection)
    $current_render_actions_filter = $GLOBALS['render_actions_filter'] ?? fn($action) => true;
    $GLOBALS['render_actions_filter'] = function ($action) use ($current_render_actions_filter, $wf_actions_options) {
        return $current_render_actions_filter($action)
            || in_array($action['value'], array_column($wf_actions_options, 'value'));
    };

    return array_merge($options, $wf_actions_options);
}

function render_workflow_action_js($action_selection_id)
{
    ?>
    case 'rse_workflow_move_to_workflow':
        var option_url = jQuery('#<?php echo $action_selection_id; ?> option:selected').data('url');
        ModalLoad(option_url, true, true);
        break;
    <?php
}


function setup_workflow_user()
{
    // Replaces notify group messaging - now replaced by actions
    global $userref, $usergroup;

    get_config_option(['user' => $userref, 'usergroup' => $usergroup], 'user_pref_resource_notifications', $addwfactions);
    if (!$addwfactions) {
        // No notifications were sent so actions shouldn't appear either
        return false;
    }

    $extra_notify_states = [];
    $wfstates = rse_workflow_get_archive_states();
    foreach ($wfstates as $wfstateref => $wfstate) {
        if (isset($wfstate['notify_group']) &&  (int)$wfstate['notify_group'] == $usergroup && !checkperm("z" . $wfstateref)) {
            $extra_notify_states[] = $wfstateref;
        }
    }
    if (count($extra_notify_states) > 0) {
        $GLOBALS['actions_notify_states'] .= "," . implode(",", $extra_notify_states);
    }
}

/**
 * Check if supplied archive state code (e.g. 0 = Active) allows required field checking to be skipped when a resource is
 * moved to this archive state.
 *
 * @param  int  $archive_state   Integer of destination archive state i.e. the state the resource will be moved to.

 */
function workflow_skips_required_fields($archive_state)
{
    return ps_value('SELECT skip_required_fields AS `value` FROM archive_states WHERE code = ?;', array('i', $archive_state), 0, 'workflow') == 1;
}

function render_workflow_menu_link()
{
    global $baseurl;
    global $lang;

    if (checkperm("a")) {
        ?>
        <li title="<?php echo escape($lang["rse_workflow_manage_workflow-tooltip"]); ?>">
            <a href="<?php echo $baseurl ?>/pages/rse_workflow/edit_workflow.php" onclick="return CentralSpaceLoad(this,true);">
                <i class="icon-workflow"></i>
                <span><?php echo escape($lang["rse_workflow_manage_workflow"]); ?></span>
            </a>
        </li>
        <?php
    }
}

function process_workflow_action()
{

    global $lang;
    global $ref;
    global $resource;
    global $baseurl;
    global $search;
    global $offset;
    global $order_by;
    global $archive;
    global $sort;
    global $k;
    global $userref;
    # Retrieve list of existing defined actions
    $workflowactions = rse_workflow_get_actions();

    foreach ($workflowactions as $workflowaction) {
        if (getval("rse_workflow_action_" . $workflowaction["ref"], "") != "" && enforcePostRequest(false)) {
            // Check if resource status has already been changed between form being loaded and submitted
            $resource_status_check_name = "resource_status_check_" . $workflowaction["ref"];
            $resource_status_check = getval($resource_status_check_name, "");
            if ($resource_status_check != "" && $resource_status_check != $resource["archive"]) {
                $errors["status"] = $lang["status"] . ': ' . $lang["save-conflict-error"];
                echo "<div class=\"PageInformal\">" . $lang["error"] . ": " . $lang["status"] . " - " . $lang["save-conflict-error"] . "</div>";
            } else {
                $validstates = explode(',', $workflowaction['statusfrom']);
                $edit_access = get_edit_access($ref, $resource['archive'], $resource);

                if ('' != $k || ($resource["lock_user"] > 0 && $resource["lock_user"] != $userref)) {
                    $edit_access = 0;
                }

                if (
                    in_array($resource['archive'], $validstates)
                    && (
                            (
                                $edit_access
                                && checkperm("e{$workflowaction['statusto']}")
                            )
                            || checkperm("wf{$workflowaction['ref']}")
                       )
                ) {
                    // Check whether More notes are present
                    $more_notes_text = getval("more_workflow_action_" . $workflowaction["ref"], "");

                    // Prevent workflow state change if required metadata fields are empty.
                    $result = update_archive_required_fields_check($ref, $workflowaction["statusto"]);
                    if (is_array($result) && count($result) > 0) {
                        foreach ($result as $field) {
                            if (!metadata_field_view_access($field['ref'])) {
                                echo "<div class=\"PageInformal\">" . escape(str_replace('%%ARCHIVE%%', $lang["status" . $workflowaction["statusto"]], $lang["rse_workflow_state_change_failed_permissions"])) . "</div>";
                                return;
                            }
                        }
                        echo "<div class=\"PageInformal\">" . escape(str_replace(array('%%ARCHIVE%%', '%%FIELDS%%'), array($lang["status" . $workflowaction["statusto"]], implode(', ', array_column($result, 'title'))), $lang['rse_workflow_state_change_failed_required_fields'])) . "</div>";
                        return;
                    }

                    update_archive_status($ref, $workflowaction["statusto"], $resource["archive"], 0, $more_notes_text);

                    hook("rse_wf_archivechange", "", array($ref,$resource["archive"],$workflowaction["statusto"]));

                    if (checkperm("z" . $workflowaction["statusto"])) {
                        ?>
                        <script type="text/javascript">
                        styledalert('<?php echo escape($lang["success"]); ?>','<?php echo escape($lang["rse_workflow_saved"]) . "&nbsp;" . escape($lang["status" . $workflowaction["statusto"]]);?>');
                        if(jQuery("#modal").is(":visible"))
                            {
                            ModalClose();
                            }
                        else
                            {
                            window.setTimeout(function(){CentralSpaceLoad(baseurl_short);},1000);
                            }
                        </script>
                        <?php
                        exit();
                    } else {
                        echo "<div class=\"PageInformal\">" . $lang["rse_workflow_saved"] . " " . $lang["status" . $workflowaction["statusto"]] . "</div>";
                        $resource["archive"] = $workflowaction["statusto"];
                    }
                }
            }
        }
    }
}

function render_workflow_tabs()
{


    global $lang, $ref, $resource, $baseurl_short, $search, $offset, $order_by, $archive, $sort, $edit_access, $curpos,
           $userref, $k, $internal_share_access,$modal;

    if (!empty($resource["lock_user"]) && $resource["lock_user"] != 0 && $resource["lock_user"] != $userref) {
        return false;
    }

    if ($k != "" && $internal_share_access === false) {
        return false;
    }

    $validactions = rse_workflow_get_valid_actions(rse_workflow_get_actions(), false);

    if (count($validactions) > 0) {?>
        <div class="RecordDownloadSpace" id="ResourceWorkflowActions" style="display:none;">
        <p><?php echo escape($lang['rse_workflow_user_info']); ?></p>
        <script type="text/javascript">
        function open_notes(action_ref) {
            var workflow_action = jQuery('#rse_workflow_action_' + action_ref);
            var more_link = jQuery('#more_link_' + action_ref);

            // Populate textarea with any text there may already be present
            var more_text_hidden = jQuery('#more_workflow_action_' + action_ref).val();

            more_link.after('<textarea id="more_for_workflow_action_' + action_ref
                + '" name="more_for_workflow_action_' + action_ref
                + '" style="width: 100%; resize: none;" rows="6">' + more_text_hidden + '</textarea>');
            more_link.after('<p id="notes_for_workflow_action_' + action_ref + '"><?php echo escape($lang["rse_workflow_more_notes_title"]); ?></p>');

            more_link.text('<?php echo escape($lang["rse_workflow_link_close"]); ?>');
            more_link.attr('onClick', 'close_notes(' + action_ref + ');');

            // Bind the input textarea 'more_for_workflow_action' value to the hidden 'more_workflow_action' field
            jQuery('#more_for_workflow_action_' + action_ref).keyup(function (event) {
                var notes = this.value;
                jQuery('#more_workflow_action_' + action_ref).val(notes);
            });
        }

        function close_notes(action_ref) {

            var more_link = jQuery('#more_link_' + action_ref);
            var notes_title = jQuery('#notes_for_workflow_action_' + action_ref);
            var notes_textarea = jQuery('#more_for_workflow_action_' + action_ref);

            // Remove Notes title and textarea from DOM:
            notes_title.remove();
            notes_textarea.remove();

            more_link.text('<?php echo escape($lang["rse_workflow_link_open"]); ?>');
            more_link.attr('onClick', 'open_notes(' + action_ref + ');');

        }
        </script>
        <table cellpadding="0" cellspacing="0" id="ResourceWorkflowTable">
            <tbody>
            <?php

            foreach ($validactions as $validaction) {
                $show_more_link = false;
                if (!empty($validaction['more_notes_flag']) && $validaction['more_notes_flag'] == 1) {
                    $show_more_link = true;
                }
                ?>
             <tr class="DownloadDBlend">
                <td><?php echo escape(i18n_get_translated($validaction["text"], "workflow-actions")); if ($show_more_link) {
                    ?><a href="#" id="more_link_<?php echo $validaction["ref"]; ?>" onClick="open_notes(<?php echo $validaction["ref"]; ?>);" style="float: right;"><?php echo escape($lang['rse_workflow_link_open']); ?></a><?php
                    } ?></td>
                <td>
                    <form action="<?php echo $baseurl_short?>pages/view.php?ref=<?php echo urlencode($ref)?>&search=<?php echo urlencode($search)?>&offset=<?php echo urlencode($offset)?>&order_by=<?php echo urlencode($order_by)?>&sort=<?php echo urlencode($sort)?>&archive=<?php echo urlencode($archive)?>&curpos=<?php echo urlencode($curpos)?>&workflowaction=<?php echo urlencode($validaction["ref"])?>"
                          id="resource_<?php echo $ref; ?>_workflowaction<?php echo $validaction['ref']; ?>">
                    <input id='resource_status_checksum_<?php echo $validaction["ref"]; ?>' name='resource_status_check_<?php echo $validaction["ref"]; ?>' type='hidden' value='<?php echo $resource["archive"]; ?>'>
                    <?php
                    if (isset($modal) && $modal == "true") {
                        ?>
                    <input type="hidden" name="modal" id="rse_workflow_modal_<?php echo $validaction["ref"]; ?>" value="true" >
                        <?php
                    }
                    ?>
                    <input type="hidden" name="rse_workflow_action_<?php echo $validaction["ref"]; ?>" id="rse_workflow_action_<?php echo $validaction["ref"]; ?>" value="true" >
                    <input type="hidden" name="more_workflow_action_<?php echo $validaction["ref"]; ?>" id="more_workflow_action_<?php echo $validaction["ref"]; ?>" value="" >
                    <input type="submit" name="rse_workflow_action_submit_<?php echo $validaction["ref"]; ?>" id="rse_workflow_action_submit_<?php echo $validaction["ref"]; ?>" value="&nbsp;<?php echo escape(i18n_get_translated($validaction["buttontext"], "workflow-actions")); ?>&nbsp;" onClick="return <?php echo $modal ? "Modal" : "CentralSpace"; ?>Post(document.getElementById('resource_<?php echo $ref; ?>_workflowaction<?php echo $validaction['ref']; ?>'), true);" >
                    <?php
                    generateFormToken("resource_{$ref}_workflowaction{$validaction['ref']}");
                    hook("rse_wf_formend", "", array($resource["archive"],$validaction["statusto"]));
                    ?>
                </form>
                </td>
            </tr>



                <?php
            }?>
        </tbody></table>
        </div><!-- End of RecordDownloadSpace-->
        <?php
    }
}

function render_workflow_buttons()
{
    global $lang, $modal;

    $validactions = rse_workflow_get_valid_actions(rse_workflow_get_actions(), false);

    if (count($validactions) > 0) {
        ?>
        <div class="Tab" id="ResourceWorkflowActionsButton">
            <a href="#" onclick="selectDownloadTab('ResourceWorkflowActions',<?php echo $modal ? 'true' : 'false'; ?>);">
                <?php echo escape($lang["rse_workflow_actions_heading"]) ?>
            </a>
        </div>
        <?php
    }
}

function render_workflow_state_prefix($state)
{
    global $lang,$additional_archive_states;

    if ($state <= 3) {
        return false;
    } # For custom states only.

    $name = ps_value("SELECT name value FROM archive_states WHERE code = ?", ["i",$state], "");

    ?><span class="ResourceTitleWorkflow<?php echo $state ?>"><?php echo i18n_get_translated($name) ?>:</span>&nbsp;<?php
    return true;
}
