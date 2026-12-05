<?php

include_once __DIR__ . '/../search_notifications_functions.php';

function HookRse_search_notificationsSearchafterResulthints()
    {
    global $lang, $search, $restypes, $archive, $watched_searches_url, $k;

    if ($k === '' && !is_anonymous_user() && !$GLOBALS['system_read_only']) {
        render_watched_search_action(
            $watched_searches_url,
            ['callback' => 'add', 'search' => $search, 'restypes' => $restypes, 'archive' => $archive],
            $lang['search_notifications_notify_me']
        );
    }
}
