<?php

function HookCsv_uploadTeam_resourceMenuitem()
{
    global $baseurl,$lang;

    if (checkperm("c")) {
        render_admin_page_link(
            $baseurl . '/pages/csv_upload/csv_upload.php',
            'icon-upload',
            $lang['csv_upload_nav_link'],
            $lang['csv_upload_intro']
        );
    }
}
