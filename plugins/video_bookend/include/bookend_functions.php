<?php

/**
 * Resolve the permitted Bookend input, including the watermark required for downloads.
 *
 * @param array $resource Source resource record.
 * @return string|false Local video path or false when no authorised preview exists.
 */
function video_bookend_preview(array $resource): string|false
{
    $ref = (int) $resource['ref'];
    if (
        resource_file_readonly($ref)
        || get_resource_access($resource) !== RESOURCE_ACCESS_FULL
        || !resource_download_allowed($ref, 'pre', $resource['resource_type'])
    ) {
        return false;
    }

    $marked = resource_watermark_required($ref, 'download');
    $path = get_resource_path($ref, true, 'pre', false, $GLOBALS['ffmpeg_preview_extension'], true, 1, $marked);
    return is_file($path) ? $path : false;
}
