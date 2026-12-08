<?php

function HookSystem_resetAdmin_homeCustomadminfunction()
{
    global $baseurl_short, $lang;

    render_admin_page_link(
        $baseurl_short . 'plugins/system_reset/pages/reset.php',
        'icon-eraser',
        $lang['system_reset'],
        $lang['system_reset-tooltip']
    );
}
