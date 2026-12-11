<?php

/**
 * Add the export page to the System landing page.
 * @return void
 */
function HookSystem_exportAdmin_homeCustomadminfunction(): void
{
    global $baseurl_short, $lang;

    if (checkperm('a')) {
        render_admin_page_link(
            $baseurl_short . 'plugins/system_export/pages/system_export.php',
            'icon-download',
            $lang['system_export_title'],
            $lang['system_export_intro']
        );
    }
}
