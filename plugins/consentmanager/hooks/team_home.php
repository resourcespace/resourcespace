<?php

function HookConsentmanagerTeam_homeCustomteamfunction()
{
    global $baseurl_short, $lang;

    if (!checkperm('a') && !checkperm('cm')) {
        return false;
    }

    render_admin_page_link(
        $baseurl_short . 'plugins/consentmanager/pages/list.php',
        'icon-user-check',
        $lang['manageconsent'],
        $lang['manageconsent-tooltip']
    );
}
