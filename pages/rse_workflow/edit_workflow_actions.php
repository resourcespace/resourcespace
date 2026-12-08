<?php
#
# rse_workflow actions setup page, requires System Setup permission
#

include '../../include/boot.php';
include '../../include/authenticate.php'; if (!checkperm('a')) {exit ($lang['error-permissiondenied']);} 
require_core_feature('rse_workflow');
include_once '../../include/rse_workflow/rse_workflow_functions.php';
$actions_url = generateURL($baseurl_short . 'pages/rse_workflow/edit_workflow_actions.php');

# Retrieve list of existing defined actions 
$workflowactions = rse_workflow_get_actions();

$filterstate=getval("filterstate","all");
if ($filterstate!="all")
    {
    $a=count($workflowactions);
    for($n=0;$n<$a;$n++)
        {
        $fromactions=explode(",",$workflowactions[$n]["statusfrom"]);       
        if (!in_array($filterstate,$fromactions))
            {           
            unset($workflowactions[$n]);
            }
        }   
    }   
$delete=getval("delete","");
if ($delete!="")
    {
    if (!enforcePostRequest(getval('ajax', false))) {
        exit(escape($lang['error-405-method-not_allowed']));
    }
    # Delete action
    $deleted=rse_workflow_delete_action($delete);
    if ($deleted) {
        $noticetext = $lang['rse_workflow_action_deleted'];
        $workflowactions = array_filter($workflowactions, static fn ($action) => $action['ref'] != $delete);
    } else {
        $noticetext = $lang['error'];
    }
    }
    

    
include '../../include/header.php';

?>
<script>
        
function deleteaction(ref, event)
    {
    event.preventDefault();
    event.stopPropagation();

    if (confirm(<?php echo encode_js_value($lang['rse_workflow_confirm_action_delete']); ?>))
        {
        document.getElementById('delete-workflow-action-ref').value = ref;
        CentralSpacePost(document.getElementById('delete-workflow-action'), true);
        }
    return false;
    }
                
        
</script>


<?php
$links_trail = array(
    array(
        'title' => $lang["systemsetup"],
        'href'  => $baseurl_short . "pages/admin/admin_home.php"
    ),
    array(
        'title' => $lang["rse_workflow_manage_workflow"],
        'href'  => $baseurl_short . "pages/rse_workflow/edit_workflow.php"
    ),
    array(
        'title' => $lang["rse_workflow_manage_actions"]
    )
);

render_admin_page_header(
    $lang['rse_workflow_manage_actions'],
    $links_trail,
    static function () use ($actions_url, $filterstate, $lang): void {
        ?>
        <form id="form_filter_action" name="form_filter_action" class="admin-header-search" method="post"
            action="<?php echo escape($actions_url); ?>" onsubmit="return CentralSpacePost(this, false);">
            <?php generateFormToken('form_filter_action'); ?>
            <label for="filterstate"><?php echo escape($lang['rse_workflow_action_filter']); ?></label>
            <select id="filterstate" name="filterstate">
                <?php foreach (['all' => $lang['all']] + get_workflow_state_names() as $state => $label) { ?>
                    <option value="<?php echo escape((string) $state); ?>"
                        <?php echo (string) $state === $filterstate ? 'selected' : ''; ?>>
                        <?php echo escape((string) $label); ?>
                    </option>
                <?php } ?>
            </select>
            <input type="submit" name="filtersubmit" value="<?php echo escape($lang['filterbutton']); ?>">
        </form>
        <?php
    }
);
?>
<div class="main-content">
    <?php if (isset($noticetext)) { ?>
        <div class="PageInformal"><?php echo escape($noticetext); ?></div>
    <?php } ?>
<form
    id="delete-workflow-action"
    method="post"
    action="<?php echo escape($actions_url); ?>">
    <?php generateFormToken('delete-workflow-action'); ?>
    <input type="hidden" id="delete-workflow-action-ref" name="delete" value="">
    <input type="hidden" name="filterstate" value="<?php echo escape($filterstate); ?>">
</form>

<?php if ($workflowactions === []) { ?>
    <p><?php echo escape($lang['rse_workflow_action_none_defined']); ?></p>
<?php } else { ?>
<div class="Listview">
        <table class="ListviewStyle rse_workflow_table" id='rse_workflow_table'>
            <tr class="ListviewTitleStyle">
                <th>
                <?php echo escape($lang['rse_workflow_action_name']); ?>
                </th><th>
                <?php echo escape($lang['rse_workflow_action_text']); ?>
                </th><th>
                <?php echo escape($lang['rse_workflow_button_text']); ?>
                </th><th>               
                <?php echo escape($lang['rse_workflow_action_status_from']); ?>
                </th><th>
                <?php echo escape($lang['rse_workflow_action_status_to']); ?>
                </th><th>
                <?php echo escape($lang['rse_workflow_action_reference']); ?>
                </th><th>
                <?php echo escape($lang['tools']); ?>
                </th>
            </tr>

<?php

    foreach ($workflowactions as $workflowaction)
        {
        echo "<tr class=\"rse_workflow_link\" onclick=\"CentralSpaceLoad('" .  $baseurl . "/pages/rse_workflow/edit_action.php?ref=" . $workflowaction["ref"] . "',true);\">";
        ?>
            <td><div class="ListTitle"><?php echo escape($workflowaction["name"]); ?></div>
            </td>
            <td><?php echo escape($workflowaction["text"]); ?>
            </td>
            <td><?php echo escape($workflowaction["buttontext"]); ?>
            </td>
            <td><?php
                $fromstates=explode(",",$workflowaction["statusfrom"]);
                $fromstatetext="";
                foreach ($fromstates as $fromstate)
                    {
                    if(!isset($lang["status" . $fromstate])){continue;} //This state has been deleted
                    if($fromstatetext!=""){$fromstatetext.=", ";}
                    $fromstatetext.=$lang["status" . $fromstate]; 
                    }
                if($fromstatetext==""){$fromstatetext=$lang["rse_workflow_err_missing_wfstate"];}
                echo $fromstatetext; 
                ?>
            </td>
            <td><?php echo ( isset($lang["status".$workflowaction["statusto"]]) ) ? $lang["status".$workflowaction["statusto"]] : $workflowaction["statusto"]; ?>
            </td>
            <td>wf<?php echo $workflowaction["ref"]; ?>
            </td>
            <td class="ListTools">
            <a href="<?php echo $baseurl?>/pages/rse_workflow/edit_action.php?ref=<?php echo $workflowaction["ref"]; ?>" onclick="return CentralSpaceLoad(this,true);"><i class="icon-square-pen"></i>&nbsp;<?php echo escape($lang["action-edit"]); ?> </a>
            <a
                href="#"
                class="deleteaction"
                onclick="return deleteaction(<?php echo (int) $workflowaction['ref']; ?>, event);">
                <i class="icon-trash-2"></i>&nbsp;<?php echo escape($lang['action-delete']); ?>
            </a>
            </td>
        </tr>
        <?php	
        }
?>
</table>
</div>
<?php } ?>


<a href="<?php echo $baseurl_short?>pages/rse_workflow/edit_action.php?ref=new" onclick="event.preventDefault();CentralSpaceLoad(this,true);"><?php echo LINK_PLUS_CIRCLE . escape($lang["rse_workflow_action_new"]); ?></a>


</div>
<?php

include '../../include/footer.php';
