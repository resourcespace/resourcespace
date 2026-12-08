<?php

function HookRse_workflowAdmin_homeCustomadminfunction()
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
