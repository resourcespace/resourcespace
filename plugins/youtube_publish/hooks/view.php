<?php

/**
 * Offer YouTube publishing in the preview toolbar for eligible originals.
 *
 * @param array $buttons Preview toolbar actions.
 * @param array $resource Authorised resource row.
 * @return void
 */
function HookYoutube_publishViewImage_toolbar_buttons(array &$buttons, array $resource): void
{
    global $baseurl_short, $lang, $youtube_publish_restypes;

    $ref = (int) $resource['ref'];
    if (
        !resource_view_is_external_share()
        && in_array($resource['resource_type'], $youtube_publish_restypes)
        && resource_original_processing_allowed($ref)
    ) {
        $buttons[] = [
            'icon' => 'icon-youtube',
            'label' => $lang['youtube_publish_linktext'],
            'href' => generateURL(
                $baseurl_short . 'plugins/youtube_publish/pages/youtube_upload.php',
                ['resource' => $ref]
            ),
        ];
    }
}
