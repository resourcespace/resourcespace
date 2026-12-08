<?php

function HookNewsTeam_homeCustomteamfunction()
{
    global $baseurl_short, $lang;

    if (!checkperm('o')) {
        return false;
    }

    render_admin_page_link(
        $baseurl_short . 'plugins/news/pages/news_edit.php',
        'icon-newspaper',
        $lang['news_manage'],
        $lang['news_manage-tooltip']
    );
}
