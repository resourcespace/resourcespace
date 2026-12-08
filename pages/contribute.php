<?php
require_once "../include/boot.php";
require_once "../include/authenticate.php";

if (!checkperm("d") && !(checkperm('c') && checkperm('e0'))) {
    exit("Permission denied.");
}

include "../include/header.php";

render_user_page_header(
    $lang['mycontributions'],
    description: text('introtext'),
    help: 'user/uploading',
    formatted_description: true
);
?>
<div class="main-content">
    <ul class="admin-page-link-grid">
        <?php
        $upload_url = $upload_then_edit == 1
            ? $baseurl_short . 'pages/upload_batch.php'
            : generateURL($baseurl_short . 'pages/edit.php', ['ref' => -$userref, 'uploader' => 'batch']);
        render_admin_page_link(
            $upload_url,
            'icon-upload',
            $lang['addresourcebatchbrowser'],
            $lang['addresourcebatchbrowser-tooltip']
        );

        foreach (get_workflow_state_names() as $state => $name) {
            if ($state != 0 && checkperm("z{$state}")) {
                continue;
            }

            $url = generateURL(
                $baseurl_short . 'pages/search.php',
                ['search' => "!contributions{$userref}", 'archive' => $state]
            );
            $icon = $workflowicons[$state] ?? WORKFLOW_DEFAULT_ICONS[$state] ?? WORKFLOW_DEFAULT_ICON;
            $description = $lang["contribution_status{$state}_description"] ?? $lang['contribution_status_description'];
            render_admin_page_link(
                $url,
                'icon-' . $icon,
                str_replace('%workflow_state_name', (string) $name, $lang['view_my_contributions_ws']),
                str_replace('%workflow_state_name', (string) $name, $description)
            );
        }
        ?>
    </ul>
</div>

<?php
include "../include/footer.php";
