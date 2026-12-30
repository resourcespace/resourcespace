<?php

function isValidURL($url)
    {
    // check if the video exists
    global $ytid;
    // YouTube url?
    if (preg_match("/youtu.be\/[a-z1-9.-_]+/", $url))
        {
        preg_match("/youtu.be\/([a-z1-9.-_]+)/", $url, $matches);
        }
      elseif (preg_match("/youtube.com(.+)v=([^&]+)/", $url))
        {
        preg_match("/v=([^&]+)/", $url, $matches);
        }
    if (!empty($matches))
        {
        $ytid = $matches[1];
        if (!curl_init($url)) {
            return false;
        }
        return true;
        }
    }

/**
 * Resolve a valid YouTube video for both the preview and Files tab.
 *
 * @param int $ref Resource reference.
 * @param int $access Effective resource access.
 * @return string|null Video ID, or null when the field is hidden or the URL is invalid.
 */
function yt2rs_view_video_id(int $ref, int $access): ?string
{
    global $yt2rs_field_id, $ytid;

    if (!resource_view_field_visible((int) $yt2rs_field_id, $access)) {
        return null;
    }
    $url = get_data_by_field($ref, $yt2rs_field_id);
    return $url !== '' && isValidURL($url) ? $ytid : null;
}

/**
 * Render a provider preview when the URL field is visible in the resource overlay.
 *
 * @param int $ref Resource reference.
 * @param int $access Effective resource access.
 * @return bool Whether the player replaced the standard preview.
 */
function Hookyt2rsViewResource_view_media(int $ref, int $access): bool
{
    $video = yt2rs_view_video_id($ref, $access);
    if ($video === null) {
        return false;
    }

    render_resource_view_video_embed(
        "https://www.youtube.com/embed/$video",
        'YouTube video player',
        'youtube-player'
    );
    return true;
}

/**
 * @return bool Whether the hosted video replaces local downloads.
 */
function Hookyt2rsViewreplacedownloadoptions(): bool
{
    global $ref, $access, $lang;

    if (yt2rs_view_video_id((int) $ref, (int) $access) === null) {
        return false;
    }
    render_resource_view_online_preview($lang['yt2rs_online_preview'], 'YouTube');
    return true;
}
