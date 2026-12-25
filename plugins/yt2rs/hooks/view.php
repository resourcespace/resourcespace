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
 * Render a provider preview when the URL field is visible in the resource overlay.
 *
 * @param int $ref Resource reference.
 * @param int $access Effective resource access.
 * @return bool Whether the player replaced the standard preview.
 */
function Hookyt2rsViewResource_view_media(int $ref, int $access): bool
{
    // Replace preview if it's a valid Youtube URL
    global $yt2rs_field_id, $ytid;

    if (!resource_view_field_visible((int) $yt2rs_field_id, $access)) {
        return false;
    }

    $youtube_url = get_data_by_field($ref, $yt2rs_field_id);

    if ($youtube_url == "" || !isValidURL($youtube_url)) {
        return false;
    }

    render_resource_view_video_embed(
        "https://www.youtube.com/embed/$ytid",
        'YouTube video player',
        'youtube-player'
    );
    return true;
}

function Hookyt2rsViewreplacedownloadoptions()
    {
    // Replace download options
    global $ref, $yt2rs_field_id, $baseurl_short, $lang;

    $youtube_url = get_data_by_field($ref, $yt2rs_field_id);

    if ($youtube_url !== "" && isValidURL($youtube_url))
        { ?>
        <table cellpadding="0" cellspacing="0" id="ResourceDownloadOptions">
            <tr>
                <td><?php echo escape($lang["fileinformation"]) ?></td>
                <td><?php echo escape($lang["filesize"]) ?></td>
                <td><?php echo escape($lang["options"]) ?></td>
            </tr>
            <tr class="DownloadDBlend">
                <td>
                    <h2><?php echo escape($lang["yt2rs_online_preview"]) ?></h2>
                    <p><?php echo escape($lang["yt2rs_youtube_video"]) ?></p>
                </td>
                <td>N/A</td>
                <td class="DownloadButton HorizontalWhiteNav">
                    <a href="<?php echo $baseurl_short ?>pages/resource_request.php?ref=<?php echo urlencode($ref) ?>&k=<?php echo escape(getval("k", "")) ?>"
                        onClick="return CentralSpaceLoad(this,true);">
                    <?php echo escape($lang["action-request"]) ?>
                </td>
            </tr>
        </table>
        <?php
        return true;
        }
    else
        {
        return false;
        }
    }

