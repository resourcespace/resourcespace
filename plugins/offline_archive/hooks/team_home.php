<?php

function HookOffline_archiveTeam_homeCustomteamfunction()
{
    global $baseurl_short, $lang;

    if (!checkperm('i')) {
        return false;
    }

    render_admin_page_link(
        $baseurl_short . 'plugins/offline_archive/pages/administer_archive.php',
        'icon-archive',
        $lang['offline_archive_administer_archive'],
        $lang['offline_archive_administer_archive-tooltip']
    );
}
