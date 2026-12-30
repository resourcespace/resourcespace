<?php

/**
 * Offer the appropriate restore action for an offline resource.
 *
 * @param array $buttons Preview toolbar actions.
 * @param array $resource Authorised resource row.
 * @param array $params Resource and search context.
 * @return void
 */
function HookOffline_archiveViewImage_toolbar_buttons(array &$buttons, array $resource, array $params): void
{
    global $baseurl_short, $lang;

    if ((int) $resource['archive'] !== 2 || !empty($resource['pending_restore']) || resource_view_is_external_share()) {
        return;
    }
    $path = $baseurl_short . 'plugins/offline_archive/pages/';
    if (checkperm('i')) {
        $buttons[] = [
            'icon' => 'icon-archive-restore',
            'label' => $lang['offline_archive_restore_resource'],
            'href' => generateURL($path . 'restore.php', ['resources' => (int) $resource['ref']]),
        ];
    } elseif (offline_archive_can_request_restore($resource)) {
        $buttons[] = [
            'icon' => 'icon-archive-restore',
            'label' => $lang['offline_archive_request_restore'],
            'href' => generateURL($path . 'restore_request.php', $params),
        ];
    }
}
