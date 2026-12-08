<?php

function HookLicensemanagerTeam_homeCustomteamfunction()
{
    global $baseurl_short, $lang;

    if (!checkperm('a') && !checkperm('lm')) {
        return false;
    }

    render_admin_page_link(
        $baseurl_short . 'plugins/licensemanager/pages/list.php',
        'icon-scroll',
        $lang['managelicenses'],
        $lang['managelicenses-tooltip']
    );
}
