<?php

function isValidVimeoURL($url)
    {
    // Check if the video exists
    global $vm2rs_videoId;
    // Vimeo url?
    if (preg_match("/vimeo.com\/[a-z1-9.-_]+/", $url))
        {
        preg_match("/vimeo.com\/([a-z1-9.-_]+)/", $url, $matches);
        }
    elseif (preg_match("/vimeo.com(.+)v=([^&]+)/", $url))
        {
        preg_match("/v=([^&]+)/", $url, $matches);
        }

    if (!empty($matches))
        {
        $vm2rs_videoId = $matches[1];

        if (!curl_init($url))
            {
            return false;
            }

        return true;
        }
    }

/**
 * Resolve a valid Vimeo video for both the preview and Files tab.
 *
 * @param int $ref Resource reference.
 * @param int $access Effective resource access.
 * @return string|null Video ID, or null when the field is hidden or the URL is invalid.
 */
function vm2rs_view_video_id(int $ref, int $access): ?string
{
    global $vm2rs_field_id, $vm2rs_videoId;

    if (!resource_view_field_visible((int) $vm2rs_field_id, $access)) {
        return null;
    }
    $url = get_data_by_field($ref, $vm2rs_field_id);
    return $url !== '' && isValidVimeoURL($url) ? $vm2rs_videoId : null;
}

/**
 * Render a provider preview when the URL field is visible in the resource overlay.
 *
 * @param int $ref Resource reference.
 * @param int $access Effective resource access.
 * @return bool Whether the player replaced the standard preview.
 */
function Hookvm2rsViewResource_view_media(int $ref, int $access): bool
{
    $video = vm2rs_view_video_id($ref, $access);
    if ($video === null) {
        return false;
    }

    render_resource_view_video_embed(
        "https://player.vimeo.com/video/$video",
        'Vimeo video player',
        'vimeo-player'
    );
    return true;
}

/**
 * @return bool Whether the hosted video replaces local downloads.
 */
function Hookvm2rsViewreplacedownloadoptions(): bool
{
    global $ref, $access, $lang;

    if (vm2rs_view_video_id((int) $ref, (int) $access) === null) {
        return false;
    }
    render_resource_view_online_preview($lang['vm2rs_online_preview'], 'Vimeo');
    return true;
}
