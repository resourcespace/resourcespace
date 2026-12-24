<?php

/**
 * Resolve the permitted Bookend input, including the watermark required for downloads.
 *
 * @param array $resource Source resource record.
 * @param int|null $status HTTP status for the form, including 404 for a missing or invalid original.
 * @param string|null $mime Original MIME type already detected by the toolbar, or null to detect it here.
 * @return string|false Local video path or false when no authorised preview exists.
 */
function video_bookend_preview(array $resource, ?int &$status = null, ?string $mime = null): string|false
{
    global $k, $userref, $ffmpeg_supported_extensions;

    $status = 403;
    $ref = (int) $resource['ref'];
    if (
        $ref <= 0
        || (($k ?? '') !== '' && !internal_share_access())
        || (int) $resource['has_image'] === RESOURCE_PREVIEWS_NONE
        || (!empty($resource['lock_user']) && $resource['lock_user'] != $userref)
        || resource_file_readonly($ref)
        || get_resource_access($resource) !== RESOURCE_ACCESS_FULL
        || !resource_download_allowed($ref, 'pre', $resource['resource_type'])
    ) {
        return false;
    }

    $source = get_resource_path($ref, true, '', false, $resource['file_extension']);
    if (!is_file($source) || !is_readable($source)) {
        $status = 404;
        return false;
    }
    $mime ??= function_exists('mime_content_type')
        ? (mime_content_type($source) ?: '')
        : (get_mime_type($source, null, true)[0] ?? '');
    if (!image_toolbar_matches_file_type($resource, $mime, $ffmpeg_supported_extensions, ['video/'])) {
        $status = 404;
        return false;
    }

    $marked = resource_watermark_required($ref, 'download');
    $path = get_resource_path($ref, true, 'pre', false, $GLOBALS['ffmpeg_preview_extension'], true, 1, $marked);
    if (!is_file($path)) {
        return false;
    }

    $status = 200;
    return $path;
}
