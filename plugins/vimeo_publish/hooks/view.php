<?php

/**
 * Offer Vimeo publishing in the preview toolbar for eligible originals.
 *
 * @param array $buttons Preview toolbar actions.
 * @param array $resource Authorised resource row.
 * @return void
 */
function HookVimeo_publishViewImage_toolbar_buttons(array &$buttons, array $resource): void
{
    global $baseurl_short, $lang, $vimeo_publish_restypes;
    global $vimeo_publish_allow_user_accounts, $vimeo_publish_system_token;

    $ref = (int) $resource['ref'];
    if (
        !resource_view_is_external_share()
        && in_array($resource['resource_type'], $vimeo_publish_restypes)
        && ($vimeo_publish_allow_user_accounts || trim($vimeo_publish_system_token) !== '')
        && resource_original_processing_allowed($ref)
    ) {
        $buttons[] = [
            'icon' => 'icon-share-2',
            'label' => $lang['vimeo_publish_resource_tool_link'],
            'href' => generateURL($baseurl_short . 'plugins/vimeo_publish/pages/vimeo_api.php', ['resource' => $ref]),
        ];
    }
}
