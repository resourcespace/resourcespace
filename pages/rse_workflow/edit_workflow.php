<?php
#
# rse_workflow setup page, requires System Setup permission
#

include '../../include/boot.php';
include '../../include/authenticate.php'; if (!checkperm('a')) {exit ($lang['error-permissiondenied']);}
require_core_feature('rse_workflow');
include '../../include/header.php';

$links_trail = array(
    array(
        'title' => $lang["systemsetup"],
        'href'  => $baseurl_short . "pages/admin/admin_home.php"
    ),
    array(
        'title' => $lang["rse_workflow_manage_workflow"]
    )
);

render_admin_page_header($lang["rse_workflow_manage_workflow"], $links_trail);
?>
<div class="main-content">
    <ul class="admin-page-link-grid">
        <?php
        render_admin_page_link(
            $baseurl_short . 'pages/rse_workflow/edit_workflow_states.php',
            'icon-list-tree',
            $lang['rse_workflow_manage_states']
        );
        render_admin_page_link(
            $baseurl_short . 'pages/rse_workflow/edit_workflow_actions.php',
            'icon-workflow',
            $lang['rse_workflow_manage_actions']
        );
        ?>
    </ul>
</div>

<?php
include "../../include/footer.php";
?>
