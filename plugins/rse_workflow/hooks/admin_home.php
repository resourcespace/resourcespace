<?php

function HookRse_workflowAdmin_homeCustomadminfunction()
    {
    global $baseurl,$lang;
    
    if (!checkperm("a")){return false;}
    ?>
    <li>
        <a href="<?php echo $baseurl ?>/plugins/rse_workflow/pages/edit_workflow.php" onclick="return CentralSpaceLoad(this,true);">
            <span class="admin-page-link-icon">
                <i aria-hidden="true" class="icon-workflow"></i>
            </span>
            <span class="admin-page-link-title">
                <?php echo escape($lang["rse_workflow_manage_workflow"]); ?>
            </span>
            <span class="admin-page-link-description">
                <?php echo escape($lang["rse_workflow_manage_workflow-tooltip"]); ?>
            </span>
        </a>
    </li>
    <?php
}
