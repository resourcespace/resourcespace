<?php

/**
 * Add bookends for videos with an available original and a downloadable preview.
 *
 * @param array $tools Toolbar definitions, updated in place.
 * @param array $data Resource data for type and access checks.
 * @param array $params Resource and navigation context.
 * @param string $mime Detected original-file MIME type, if available.
 * @return void
 */
function HookVideo_bookendAllImage_edit_tools(array &$tools, array $data, array $params, string $mime): void
{
    global $baseurl_short, $lang, $ffmpeg_supported_extensions;

    if (
        !image_toolbar_matches_file_type($data, $mime, $ffmpeg_supported_extensions, ['video/'])
        || (($params['k'] ?? '') !== '' && !internal_share_access())
    ) {
        return;
    }

    require_once __DIR__ . '/../include/bookend_functions.php';
    if (video_bookend_preview($data, mime: $mime) === false) {
        return;
    }

    $tools[] = [
        'icon' => 'icon-file-video-camera',
        'name' => $lang['bookend'],
        'mode' => 'frame',
        'page' => generateURL($baseurl_short . 'plugins/video_bookend/pages/bookend.php', $params),
    ];
}

/** @return array ResourceBot guides resolved against controls available to the current user. */
function HookVideo_bookendAllResourcebot_sequences(): array
{
    return [
        'bookend_video' => [
            'start' => 'image_tools',
            'label' => 'bookend',
            'finish' => 'bookend-intro',
        ],
    ];
}
