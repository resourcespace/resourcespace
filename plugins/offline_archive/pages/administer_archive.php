<?php
#
# offline_archive setup page
#

include '../../../include/boot.php';
include '../../../include/authenticate.php';
if (!checkperm('i'))
    {
    exit (escape($lang['error-permissiondenied']));
    }
include '../../../include/header.php';
render_admin_page_header($lang['offline_archive_administer_archive'], [
    ['title' => $lang['teamcentre'], 'href' => $baseurl_short . 'pages/team/team_home.php'],
    ['title' => $lang['offline_archive_administer_archive']],
]);
?>
<div class="main-content">
    <ul class="admin-page-link-grid">
        <?php
        render_admin_page_link(
            $baseurl_short . 'plugins/offline_archive/pages/view_pending.php',
            'icon-file-clock',
            $lang['offline_archive_view_pending']
        );
        render_admin_page_link(
            $baseurl_short . 'plugins/offline_archive/pages/pending_restore.php',
            'icon-clock',
            $lang['offline_archive_view_pending_restore']
        );
        render_admin_page_link(
            $baseurl_short . 'plugins/offline_archive/pages/view_archives.php',
            'icon-archive',
            $lang['offline_archive_view_completed']
        );
        render_admin_page_link(
            $baseurl_short . 'plugins/offline_archive/pages/restore.php',
            'icon-archive-restore',
            $lang['offline_archive_restore_resources']
        );
        ?>
    </ul>
</div>

<?php
include '../../../include/footer.php';
