<?php

function HookEmbedvideoAllDirectdownloadaccess()
{
    return getval('ext', '') === 'vtt';
}

function HookEmbedvideoAllModified_cors_process()
{
    return getval('ext', '') === 'vtt'
        && getval('alternative', 0, true) !== 0
        && getval('ref', 0, true) !== 0
        && (
            file_exists(get_resource_path(getval('ref', 0, true), true, '', false, 'mp4'))
            || file_exists(get_resource_path(getval('ref', 0, true), true, 'pre', false, 'mp4'))
        );
}

/**
 * Allow the keyed player to stream browser-supported audio and video inline.
 *
 * @param array $permitted Existing MIME types allowed to display in the browser.
 * @return array|null Extended MIME list for a media embed, otherwise no override.
 */
function HookEmbedvideoDownloadAllow_in_browser(array $permitted): ?array
{
    if (getval('embed_media', 0, true) != 1 || getval('k', '') === '') {
        return null;
    }
    foreach (get_mime_types_by_extension(getval('ext', '')) as $mime) {
        if (str_starts_with($mime, 'audio/') || str_starts_with($mime, 'video/')) {
            $permitted[] = $mime;
        }
    }
    return $permitted;
}
