<?php

declare(strict_types=1);

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('renders video previews and plugin panels according to the resource access', function () use (&$cleanup): void {
    $names = [
        'plugins', 'hook_cache', 'userpermissions', 'access', 'resource', 'alternative',
        'display', 'context', 'ffmpeg_supported_extensions', 'ffmpeg_preview_extension',
        'ffmpeg_preview_gif', 'video_preview_original', 'open_access_for_contributor',
        'videojs_resolution_selection',
        'resource_access_cache', 'get_resource_data_cache',
    ];
    $saved = [];
    foreach ($names as $name) {
        $saved[$name] = $GLOBALS[$name] ?? null;
    }
    $paths = [];
    $render = static function (array $resource): string {
        ps_query(
            'UPDATE resource SET access = ?, file_extension = ? WHERE ref = ?',
            ['i', $resource['access'], 's', $resource['file_extension'], 'i', $resource['ref']]
        );
        $GLOBALS['get_resource_data_cache'] = [];
        $GLOBALS['resource_access_cache'] = [];
        ob_start();
        try {
            render_preview_container($resource);
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    };
    $check = static function (bool $condition, string $message): void {
        expect((bool) $condition)->toBeTrue($message);
    };
    $ref = null;
    $placeholder_ref = null;
    $cleanup = static function () use (&$paths, &$saved, &$placeholder_ref, &$ref): void {
        foreach ($paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        foreach ($saved as $name => $value) {
            if ($value === null) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = $value;
            }
        }
        if ($ref !== null) {
            delete_resource($ref);
        }
        if ($placeholder_ref !== null) {
            delete_resource($placeholder_ref);
        }
    };

    $GLOBALS['plugins'] = [];
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $GLOBALS['ffmpeg_supported_extensions'] = ['mp4', 'mov'];
    $GLOBALS['ffmpeg_preview_extension'] = 'mp4';
    $GLOBALS['ffmpeg_preview_gif'] = false;
    $GLOBALS['video_preview_original'] = false;
    $GLOBALS['open_access_for_contributor'] = false;
    unset($GLOBALS['videojs_resolution_selection']);

    $ref = create_resource(3, 0);
    $resource = get_resource_data($ref);
    $resource['file_extension'] = 'mov';
    $resource['is_transcoding'] = 0;
    $resource['preview_extension'] = 'jpg';
    $image_path = get_resource_path($ref, true, 'pre', true, 'jpg');
    $paths[] = $image_path;
    $image = imagecreatetruecolor(2, 1);
    imagejpeg($image, $image_path);
    imagedestroy($image);

    $html = $render($resource);
    $check(!str_contains($html, '<video'), 'Player shown without a video file');
    $check(str_contains($html, '<img src='), 'Image fallback missing');
    $check(!str_contains($html, 'height: 620px'), 'Fixed placeholder height still applied');
    $check(get_resource_view_preview_type($resource) === 'image', 'Missing video did not select image fallback');
    $preview = get_resource_path($ref, true, 'pre', true, 'mp4');
    $paths[] = $preview;
    file_put_contents($preview, 'test video preview');
    ob_start();
    $preview_type = get_resource_view_preview_type($resource);
    $selection_output = ob_get_clean();
    $check($preview_type === 'video', 'Available video preview was not selected');
    $check($selection_output === '', 'Selecting a preview type rendered output');
    $html = $render($resource);
    $check(str_contains($html, 'class="video-js'), 'Shared Video.js player missing');
    $check(
        str_contains($html, get_resource_path($ref, false, 'pre', false, 'mp4', true, 1, false, '', -1, true)),
        'Generated preview source missing'
    );

    $transcoding = $resource;
    $transcoding['is_transcoding'] = 1;
    $check(!str_contains($render($transcoding), '<video'), 'Player shown while transcoding');
    $GLOBALS['userpermissions'][] = 'T3_pre';
    $check(!str_contains($render($resource), '<video'), 'Denied video preview shown');
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];

    $restricted = $resource;
    $restricted['access'] = RESOURCE_ACCESS_RESTRICTED;
    $check(str_contains($render($restricted), '<video'), 'Permitted restricted preview missing');
    $confidential = $resource;
    $confidential['access'] = RESOURCE_ACCESS_CONFIDENTIAL;
    $check($render($confidential) === '', 'Confidential preview shown');

    $GLOBALS['video_preview_original'] = true;
    $check(!str_contains($render($resource), '<video'), 'Missing original treated as available');
    $resource['file_extension'] = 'mp4';
    $original = get_resource_path($ref, true, '', true, 'mp4');
    $paths[] = $original;
    file_put_contents($original, 'test original video');
    $check(str_contains($render($resource), '<video'), 'Original MP4 player missing');

    $GLOBALS['video_preview_original'] = false;
    $resource['file_extension'] = 'jpg';
    $check(!str_contains($render($resource), '<video'), 'Image rendered with video player');
    $resource['file_extension'] = 'gif';
    $GLOBALS['ffmpeg_preview_gif'] = true;
    $check(str_contains($render($resource), 'vjs-gif-transparent'), 'Animated GIF player missing');

    unlink($image_path);
    $resource['has_image'] = RESOURCE_PREVIEWS_NONE;
    foreach (['pdf', 'xyz', ''] as $extension) {
        $resource['file_extension'] = $extension;
        $html = $render($resource);
        $check(str_contains($html, 'resource-preview-placeholder'), 'Missing preview has no placeholder');
        $check(
            str_contains($html, get_nopreview_html($extension, $resource['resource_type'])),
            'Placeholder does not use the standard extension/resource type icon'
        );
        $check(
            !str_contains($html, '<video') && !str_contains($html, '<img src='),
            'Missing file rendered as media'
        );
    }
    $GLOBALS['userpermissions'][] = 'a';
    $type = create_resource_type('Preview placeholder');
    $check($type !== false && save_resource_type($type, ['icon' => 'camera']), 'Cannot create placeholder type');
    $placeholder_ref = create_resource($type, 0);
    $placeholder_resource = get_resource_data($placeholder_ref);
    $placeholder_resource['file_extension'] = 'xyz';
    $check(str_contains($render($placeholder_resource), 'icon-camera'), 'Resource type icon fallback missing');
    save_resource_type($type, ['icon' => '']);
    $check(
        str_contains($render($placeholder_resource), 'icon-' . LUCIDE_EXTENSIONS['default']),
        'Generic icon fallback missing'
    );
});
