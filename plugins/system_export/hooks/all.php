<?php

/**
 * Add the export page to the System menu for administrators.
 * @return void
 */
function HookSystem_exportAllMegamenu_system_link(): void
{
    global $baseurl_short, $lang;

    if (checkperm('a')) {
        render_admin_page_link(
            $baseurl_short . 'plugins/system_export/pages/system_export.php',
            'icon-download',
            $lang['system_export_title'],
            $lang['system_export_intro'],
            ['compact' => true]
        );
    }
}

/** @return array ResourceBot guides available to the current user from the admin menu. */
function HookSystem_exportAllResourcebot_sequences(): array
{
    require_once __DIR__ . '/../include/system_export_functions.php';

    if (!system_export_allowed()) {
        return [];
    }
    return [
        'export_system' => [
            'page' => 'system_export.php',
            'label' => 'system_export_title',
            'finish' => 'system_export_intro',
        ],
    ];
}
