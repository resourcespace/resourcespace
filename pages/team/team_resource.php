<?php

/**
 * Resource management team center page (part of Team Center)
 */

include "../../include/boot.php";
include "../../include/authenticate.php";

if (!checkperm("t")) {
    exit("Permission denied.");
}

include "../../include/header.php";

render_admin_page_header($lang['manageresources'], [
    ['title' => $lang['teamcentre'], 'href' => $baseurl_short . 'pages/team/team_home.php'],
    ['title' => $lang['manageresources']],
], description: $lang['manageresources-tooltip']);
?>
<div class="main-content">
    <ul class="admin-page-link-grid">
        <?php
        if (checkperm('c')) {
            $pages = $baseurl_short . 'pages/';
            if ($upload_methods['single_upload']) {
                render_admin_page_link(
                    generateURL($pages . 'edit.php', ['ref' => -$userref, 'noupload' => 'true', 'recordonly' => 'true']),
                    'icon-file',
                    $lang['addresource'],
                    $lang['addresource-tooltip']
                );
            }
            if ($upload_methods['in_browser_upload']) {
                $upload_url = $upload_then_edit
                    ? $pages . 'upload_batch.php'
                    : generateURL($pages . 'edit.php', ['ref' => -$userref, 'uploader' => 'batch']);
                render_admin_page_link(
                    $upload_url, 'icon-upload',
                    $lang['addresourcebatchbrowser'],
                    $lang['addresourcebatchbrowser-tooltip']
                );
            }
            render_admin_page_link(
                $pages . 'upload_replace_batch.php', 'icon-files',
                $lang['replaceresourcebatch'],
                $lang['replaceresourcebatch-tooltip']
            );
            render_admin_page_link(
                $pages . 'team/team_copy.php', 'icon-copy',
                $lang['copyresource'],
                $lang['copyresource-tooltip']
            );

            $search = $pages . 'search.php';
            $pending = ['search' => '', 'archive' => -2, 'resetrestypes' => 'true'];
            if (checkperm('e-2')) {
                render_admin_page_link(
                    generateURL($search, $pending), 'icon-user-round-plus',
                    $lang['viewuserpendingsubmission'],
                    $lang['viewuserpendingsubmission-tooltip']
                );
            }
            if (checkperm('e-1')) {
                render_admin_page_link(
                    generateURL($search, $pending, ['archive' => -1]), 'icon-user-round-plus',
                    $lang['viewuserpending'],
                    $lang['viewuserpending-tooltip']
                );
            }
            if (checkperm('e-2')) {
                render_admin_page_link(
                    generateURL($search, $pending, ['search' => '!contributions' . $userref]), 'icon-user-round-plus',
                    $lang['viewcontributedps'],
                    $lang['viewcontributedps-tooltip']
                );
            }
            if (isset($resource_deletion_state) && $resource_deletion_state == 3 && checkperm('e3')) {
                render_admin_page_link(
                    generateURL($search, $pending, ['archive' => 3]), 'icon-trash-2',
                    $lang['viewdeletedresources'],
                    $lang['viewdeletedresources-tooltip']
                );
            }
            if ($file_checksums) {
                render_admin_page_link(
                    generateURL($search, ['search' => '!duplicates']), 'icon-files',
                    $lang['viewduplicates'],
                    $lang['viewduplicates-tooltip']
                );
            }
            render_admin_page_link(
                generateURL($search, ['search' => '!unused']), 'icon-funnel',
                $lang['viewuncollectedresources'],
                $lang['viewuncollectedresources-tooltip']
            );
            if (checkperm('a')) {
                render_admin_page_link(
                    generateURL($search, ['search' => '!noningested']), 'icon-file-question-mark',
                    $lang['team_resource_non_ingested_search'],
                    $lang['team_resource_non_ingested_search-tooltip']
                );
            }
            render_admin_page_link(
                generateURL($search, ['search' => '!integrityfail']),
                'icon-triangle-alert',
                $lang['team_resource_integrity_fail'],
                $lang['team_resource_integrity_fail_info']
            );
            if (checkperm('i')) {
                render_admin_page_link(
                    $pages . 'team/team_archive.php', 'icon-archive',
                    $lang['managearchiveresources'],
                    $lang['managearchiveresources-tooltip']
                );
            }
            if (checkperm('k')) {
                render_admin_page_link(
                    $pages . 'team/team_related_keywords.php', 'icon-link',
                    $lang['managerelatedkeywords'],
                    $lang['managerelatedkeywords-tooltip']
                );
            }
        }
        if ($GLOBALS['csv_upload']) {
            render_csv_upload_link();
        }
        hook('menuitem');
        ?>
    </ul>
</div>

<?php
include "../../include/footer.php";
