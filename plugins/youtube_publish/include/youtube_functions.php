<?php

use Google\Service\YouTube;
use Google\Service\YouTube\Video;
use Google\Service\YouTube\VideoSnippet;
use Google\Service\YouTube\VideoStatus;

/**
 * Store the authenticated account's OAuth credentials without recording their values in SQL diagnostics.
 *
 * @param int $user ResourceSpace account.
 * @param string $access_token YouTube access token.
 * @param string $refresh_token YouTube refresh token.
 * @return void
 */
function youtube_store_tokens(int $user, string $access_token, string $refresh_token): void
{
    ps_query(
        'UPDATE user SET youtube_access_token = ?, youtube_refresh_token = ? WHERE ref = ?',
        ['s', $access_token, 's', $refresh_token, 'i', $user],
        redact_parameters: true
    );
}

function youtube_publish_initialize()
{
    global $ref, $userref, $baseurl, $youtube_publish_client_id, $youtube_publish_client_secret,$language, $client,$youtube;

    $client = new Google_Client();
    $client->setClientId($youtube_publish_client_id);
    $client->setClientSecret($youtube_publish_client_secret);

    // Scope description: "See, edit, and permanently delete your YouTube videos, ratings, comments and captions"
    $client->setScopes(Google_Service_YouTube::YOUTUBE_FORCE_SSL);
    $client->setRedirectUri("{$baseurl}/plugins/youtube_publish/pages/youtube_upload.php");

    // Offline access will give you both an access and refresh token so that your app can refresh the access token
    // without user interaction.
    $client->setAccessType('offline');
    $client->setPrompt('select_account consent');

    $access_tokens = ps_query("SELECT youtube_access_token,youtube_refresh_token FROM user WHERE ref = ?", array("i", $userref));
    $access_token = (string) $access_tokens[0]["youtube_access_token"];
    $refresh_token = (string) $access_tokens[0]["youtube_refresh_token"];
    $GLOBALS["use_error_exception"] = true;

    if (trim($access_token) == "" ||  trim($refresh_token) == "") {
        if (getval("code", "") == "") {
            get_youtube_authorization_code();
            exit();
        } else {
            global $youtube_publish_client_id, $youtube_publish_client_secret;

            $authresponse = $client->fetchAccessTokenWithAuthCode(getval("code", ""));

            if (isset($authresponse['access_token'], $authresponse['refresh_token'])) {
                $access_token = $authresponse['access_token'];
                $refresh_token = $authresponse['refresh_token'];
            } else {
                delete_youtube_tokens();
                get_youtube_authorization_code();
                exit();
            }
            youtube_store_tokens($userref, $access_token, $refresh_token);
        }
    }

    try {
        $client->setAccessToken(json_encode(array("access_token" => $access_token)));
    } catch (Google_Service_Exception $e) {
        $errortext = sprintf(
            '<p>A service error occurred: <code>%s</code></p>',
            escape($e->getMessage())
        );
    } catch (Google_Exception $e) {
        $errortext = sprintf(
            '<p>A client error occurred: <code>%s</code></p>',
            escape($e->getMessage())
        );
    }

    if ($client->isAccessTokenExpired()) {
        try {
            $client->refreshToken($refresh_token);
        } catch (Google_Service_Exception $e) {
            delete_youtube_tokens();
            get_youtube_authorization_code();
            exit();
        } catch (Google_Exception $e) {
            delete_youtube_tokens();
            get_youtube_authorization_code();
            exit();
        }
    }

    // Define an object that will be used to make all API requests.
    try {
        $youtube = new YouTube($client);
        # Get user account details and store these so we can tell which account they will be uploading to

        // Call the API's channels.list method with mine parameter to fetch authorized user's channel.
        $listResponse = $youtube->channels->listChannels('snippet', array(
                 'mine' => 'true',
              ));
        if (isset($listResponse[0]['snippet']['title'])) {
            $youtube_username = $listResponse[0]['snippet']['title'];
            ps_query("UPDATE user SET youtube_username = ? WHERE ref = ?", array("s", $youtube_username, "i", $userref));
        } else {
            throw new Exception('No Youtube user found for account.');
        }
    } catch (Google_Service_Exception $e) {
        $errortext = sprintf(
            '<p>A service error occurred: <code>%s</code></p>',
            escape($e->getMessage())
        );
    } catch (Google_Exception $e) {
        $errortext = sprintf(
            '<p>A client error occurred: <code>%s</code></p>',
            escape($e->getMessage())
        );
    } catch (Exception $e) {
        $errortext = sprintf(
            '<p>An error occurred: <code>%s</code></p>',
            escape($e->getMessage())
        );
    }

    unset($GLOBALS["use_error_exception"]);

    if (isset($errortext)) {
        return array(false,$errortext);
    }
    return array(true,"");
}

function get_youtube_authorization_code()
{
    global $ref, $baseurl, $baseurl_short, $session_hash, $client;

    // If the user hasn't authorized the app, initiate the OAuth flow
    $state = $ref;
    $client->setState($state);
    $_SESSION['state'] = $state;
    $authUrl = $client->createAuthUrl();

    // Set a lax user cookie that can be used for auth after the redirect
    rs_setcookie("user", $session_hash, 1, $baseurl_short . "plugins/youtube_publish/pages/youtube_upload.php", "", substr($baseurl, 0, 5) == "https", true, "Lax");

    header("Location: " . $authUrl);
}

/**
 * Disconnect the current user's YouTube account.
 *
 * @param bool $forget_username Also clear the displayed account name on an explicit disconnect.
 * @return void
 */
function delete_youtube_tokens(bool $forget_username = false): void
{
    ps_query(
        "UPDATE user SET youtube_access_token = '', youtube_refresh_token = ''"
        . ($forget_username ? ", youtube_username = ''" : '') . ' WHERE ref = ?',
        ['i', $GLOBALS['userref']]
    );
}

/**
 * Publish the authorised resource original to the linked YouTube account.
 *
 * @param int $resource_ref Resource to publish.
 * @return array Upload success flag and published URL or error message.
 */
function upload_video(int $resource_ref)
{
    global $lang, $video_title, $video_description, $video_keywords, $video_category, $filename, $video_status, $youtube_video_url, $youtube_publish_developer_key,$youtube_chunk_size, $client,$youtube, $youtube_publish_restypes;
    $resource = get_resource_data($resource_ref);
    if (
        !is_array($resource)
        || !resource_original_processing_allowed($resource_ref)
        || !in_array($resource['resource_type'], $youtube_publish_restypes)
    ) {
        return [false, $lang['error-permissiondenied']];
    }
    debug("youtube_publish: uploading video resource ID:" . $resource_ref);
    $errortext = "";
    try {
        # Get file info for upload
        $alternative = -1;
        $ext = $resource["file_extension"];

        $videoPath = get_resource_path($resource_ref, true, "", false, $ext, -1, 1, false, "", $alternative);

        // Create a snippet with title, description, tags and category ID
        // Create an asset resource and set its snippet metadata and type.
        // This example sets the video's title, description, keyword tags, and
        // video category.
        $snippet = new VideoSnippet();
        $snippet->setTitle($video_title);
        $snippet->setDescription($video_description);
        $snippet->setTags(array($video_keywords));

        // Numeric video category. See
        // https://developers.google.com/youtube/v3/docs/videoCategories/list
        $snippet->setCategoryId($video_category);

        // Set the video's status to "public". Valid statuses are "public",
        // "private" and "unlisted".
        $status = new VideoStatus();
        $status->privacyStatus = $video_status;

        // Associate the snippet and status objects with a new video resource.
        $video = new Video();
        $video->setSnippet($snippet);
        $video->setStatus($status);

        // Specify the size of each chunk of data, in bytes. Set a higher value for
        // reliable connection as fewer chunks lead to faster uploads. Set a lower
        // value for better recovery on less reliable connections.
        if (!is_numeric($youtube_chunk_size)) {
            $youtube_chunk_size = 10;
        }

        $chunkSizeBytes = intval($youtube_chunk_size) * 1024 * 1024;

        // Setting the defer flag to true tells the client to return a request which can be called
        // with ->execute(); instead of making the API call immediately.
        $client->setDefer(true);

        // Create a request for the API's videos.insert method to create and upload the video.
        $insertRequest = $youtube->videos->insert("status,snippet", $video);

        // Create a MediaFileUpload object for resumable uploads.
        $media = new Google_Http_MediaFileUpload(
            $client,
            $insertRequest,
            'video/*',
            null,
            true,
            $chunkSizeBytes
        );
        $media->setFileSize(filesize($videoPath));

        // Read the media file and upload it chunk by chunk.
        $status = false;
        $handle = fopen($videoPath, "rb");
        while (!$status && !feof($handle)) {
            $chunk = fread($handle, $chunkSizeBytes);
            $status = $media->nextChunk($chunk);
        }

        fclose($handle);

        // If you want to make other calls after the file upload, set setDefer back to false
        $client->setDefer(true);

        $youtube_new_url = "https://www.youtube.com/watch?v=" . $status['id'];

        return array(true,$youtube_new_url);
    } catch (Google_Service_Exception $e) {
        $htmlBody = sprintf(
            '<p>A service error occurred: <code>%s</code></p>',
            escape($e->getMessage())
        );
        exit($htmlBody);
    } catch (Google_Exception $e) {
        $htmlBody = sprintf(
            '<p>A client error occurred: <code>%s</code></p>',
            escape($e->getMessage())
        );
        exit($htmlBody);
    }

    if (isset($errortext)) {
        return array(false,$errortext);
    }
}

function youtube_upload_get_categories()
{
    global $client,$youtube;

    try {
        $listResponse = $youtube->videoCategories->listVideoCategories('snippet', array(
                'regionCode' => 'GB',
            ));
    } catch (Google_Service_Exception $e) {
        $errortext = sprintf(
            '<p>A service error occurred: <code>%s</code></p>',
            escape($e->getMessage())
        );
    } catch (Google_Exception $e) {
        $errortext = sprintf(
            '<p>A client error occurred: <code>%s</code></p>',
            escape($e->getMessage())
        );
    }

    if (isset($errortext)) {
        return $errortext;
    }

    $categories = $listResponse['items'];
    $availablecategories = array();
    foreach ($categories as $category) {
        $availablecategories[$category["id"]] = $category["snippet"]["title"];
    }
    return $availablecategories;
}

/**
 * Record a successful publication even when the metadata field cannot be updated.
 *
 * @param int $ref Published resource.
 * @param string $previous Previous URL field value.
 * @param string $url Published video URL.
 * @return string URL to display in the confirmation.
 */
function youtube_record_publication(int $ref, string $previous, string $url): string
{
    global $lang, $youtube_publish_url_field, $youtube_publish_allow_multiple, $youtube_publish_add_anchor;

    $field = (int) $youtube_publish_url_field;
    if ($field > 0 && get_edit_access($ref) && metadata_field_edit_access($field)) {
        $value = $youtube_publish_add_anchor
            ? '<a href="' . escape($url) . '" target="_blank">' . escape($url) . '</a>'
            : $url;
        if ($youtube_publish_allow_multiple && $previous !== '') {
            $value = $previous . ($youtube_publish_add_anchor ? '<br>' : ',') . $value;
        }
        update_field($ref, $field, $value);
    }
    resource_log($ref, 'e', $field, $lang['youtube_publish_log_share'], $previous, $url);
    return $url;
}
