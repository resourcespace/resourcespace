<?php

include_once __DIR__ . '/../search_notifications_functions.php';

function HookRse_search_notificationsUser_homeUser_home_additional_links()
{
    global $lang, $watched_searches_url;

    render_admin_page_link(
        $watched_searches_url,
        'icon-eye',
        $lang['search_notifications_watched_searches'],
        $lang['search_notifications_watched_searches-tooltip'],
        ['compact' => getval('menu_only', '') === 'true']
    );
}
