<?php
#
# rse_workflow setup page, requires System Setup permission
#

include '../../include/boot.php';
include '../../include/authenticate.php'; if (!checkperm('a')) {exit ($lang['error-permissiondenied']);}
if (!$rse_workflow) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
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
    <?php render_workflow_admin_links(); ?>
</div>

<?php
include "../../include/footer.php";
?>
