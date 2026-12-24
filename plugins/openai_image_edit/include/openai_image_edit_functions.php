<?php

declare(strict_types=1);

namespace Montala\ResourceSpace\Plugins\OpenAiImageEdit;

use finfo;
use Throwable;

/**
 * Select a JPEG the current user may use for AI editing, or null when the editor is unavailable.
 *
 * @param array $resource Resource record with type configuration applied.
 * @param string $key External share key from the current view.
 * @param string|null $mime Original MIME type if already detected by the toolbar.
 * @return string|null Permitted original or screen preview path.
 */
function editable_source(array $resource, string $key, ?string $mime = null): ?string
{
    global $userref;
    $ref = (int) $resource['ref'];
    // The screen JPEG is a format fallback and still requires original processing permission.
    if (
        ($key !== '' && !internal_share_access())
        || (int) $resource['has_image'] === RESOURCE_PREVIEWS_NONE
        || ((int) $resource['lock_user'] > 0 && (int) $resource['lock_user'] !== (int) $userref)
        || !can_edit_source($ref)
        || !resource_original_processing_allowed($ref)
    ) {
        return null;
    }
    $mime ??= resource_image_toolbar_mime($resource);
    if (!image_toolbar_supports_image($resource, $mime)) {
        return null;
    }

    $extension = strtolower((string) $resource['file_extension']);
    if (in_array($extension, ['jpg', 'jpeg'], true)) {
        $original = get_resource_path($ref, true, '', false, $extension);
        if (is_readable($original) && (try_getimagesize($original)[2] ?? null) === IMAGETYPE_JPEG) {
            return $original;
        }
    }
    $screen = get_resource_path($ref, true, 'scr', false, 'jpg');
    return resource_download_allowed($ref, 'scr', $resource['resource_type'])
        && is_readable($screen) && (try_getimagesize($screen)[2] ?? null) === IMAGETYPE_JPEG
        ? $screen : null;
}

/**
 * Check whether the current user may use the image editor on this source.
 *
 * @param int $ref Source resource reference.
 * @return bool Whether both plugins and source editing are available.
 */
function can_edit_source(int $ref): bool
{
    return $ref > 0
        && in_array('openai_gpt', $GLOBALS['plugins'], true)
        && in_array('openai_image_edit', $GLOBALS['plugins'], true)
        && \get_resource_access($ref) === RESOURCE_ACCESS_FULL
        && \get_edit_access($ref)
        && !\resource_file_readonly($ref);
}

/**
 * Check whether the current user may save an edited image as an alternative.
 *
 * @param int $ref Source resource reference.
 * @return bool Whether alternative-file writes are permitted.
 */
function can_save_alternative(int $ref): bool
{
    return can_edit_source($ref) && \resource_alternative_write_allowed($ref);
}

/**
 * Check whether the current user may create a new image resource.
 *
 * @param int $ref Source resource reference.
 * @param int $target_type Resource type to create.
 * @param int $target_status Archive state for the new resource.
 * @return bool Whether creation is permitted for this type and state.
 */
function can_save_new(int $ref, int $target_type, int $target_status): bool
{
    return can_edit_source($ref)
        && \checkperm('c')
        && !\checkperm("XU{$target_type}")
        && \acl_can_edit_resource_of_type($target_type)
        && ($target_status < 0 || \checkperm("e{$target_status}"));
}

/**
 * Decode the PNG canvas sent by the editor. The source canvas is at most 1024 by 1024.
 *
 * @param string $input PNG data URL with at most 6 MiB of base64 text.
 * @return \GdImage|false Decoded mask, or false for invalid or oversized input.
 */
function decode_edit_mask(string $input): \GdImage|false
{
    $prefix = 'data:image/png;base64,';
    if (strlen($input) > strlen($prefix) + 6 * 1024 * 1024 || !str_starts_with($input, $prefix)) {
        return false;
    }

    $png = base64_decode(substr($input, strlen($prefix)), true);
    if ($png === false || !str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
        return false;
    }

    $previous = $GLOBALS['use_error_exception'] ?? false;
    $GLOBALS['use_error_exception'] = true;
    try {
        $info = getimagesizefromstring($png);
        if (!$info || $info[2] !== IMAGETYPE_PNG || min($info[0], $info[1]) < 1 || max($info[0], $info[1]) > 1024) {
            return false;
        }
        return imagecreatefromstring($png);
    } catch (Throwable $error) {
        debug('Unable to decode the image editing mask.');
        return false;
    } finally {
        $GLOBALS['use_error_exception'] = $previous;
    }
}

/**
 * Build both multipart PNGs in memory so even an aborted request leaves no public file.
 *
 * @param string $input Bounded PNG canvas submitted by the image editor.
 * @return array{image: \CURLStringFile, mask: \CURLStringFile}|false Upload parts or false on invalid input.
 */
function prepare_edit_images(string $input): array|false
{
    $mask = decode_edit_mask($input);
    if (!$mask || !imagepalettetotruecolor($mask)) {
        return false;
    }

    imagesavealpha($mask, true);
    $image = cast_echo_to_string(imagepng(...), [$mask]);
    // Black pixels compress well and retain the selection in the alpha channel.
    imagealphablending($mask, false);
    $width = imagesx($mask);
    $height = imagesy($mask);
    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            imagesetpixel($mask, $x, $y, imagecolorat($mask, $x, $y) & 0x7f000000);
        }
    }
    $selection = cast_echo_to_string(imagepng(...), [$mask]);
    if ($image === '' || $selection === '') {
        return false;
    }
    return [
        'image' => new \CURLStringFile($image, 'image.png', 'image/png'),
        'mask' => new \CURLStringFile($selection, 'mask.png', 'image/png'),
    ];
}

/**
 * Process an untrusted submitted file that has been base64 encoded.
 *
 * @param string $image_data File data as submitted
 * @param string $output_image_type The desired file type of the final image
 *
 * @return array{status: string, data: array, code?: int} Returns a JSend data structure with an optional code that the
 * caller can use in combination with the {@see ajax_send_response()} (by dropping the code in the final payload).
 */
function process_encoded_file(string $image_data, string $output_image_type): array
{
    $with_code = static fn(int $code, array $result) => array_merge($result, ['code' => $code]);

    // Try extracting the image data from the payload. This is what we expect so any mismatch is invalidated!
    if (!preg_match('/^data:[^;]+;base64,(.*)$/s', $image_data, $matches)) {
        return $with_code(
            400,
            ajax_response_fail(ajax_build_message(text('openai_image_edit_error_invalid_image_data'))),
        );
    }

    $image_decoded = base64_decode(str_replace(' ', '+', $matches[1]), true);
    if ($image_decoded === false || $image_decoded === '') {
        return $with_code(
            400,
            ajax_response_fail(ajax_build_message(text('openai_image_edit_error_invalid_image_data'))),
        );
    }

    // Try and detect the MIME type from the actual image data/contents
    $allowed_types = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime_type = $finfo->buffer($image_decoded);

    if (!isset($allowed_types[$mime_type])) {
        return $with_code(
            415,
            ajax_response_fail(ajax_build_message(
                str_replace('[filetype]', $mime_type, text('error_upload_invalid_file')),
            )),
        );
    }

    // Check PHP can actually parse it as an image
    $GLOBALS['use_error_exception'] = true;
    try {
        $image = imagecreatefromstring($image_decoded);
    } catch (Throwable $t) {
        $image = false;
    } finally {
        unset($GLOBALS['use_error_exception']);
    }

    if ($image === false) {
        return $with_code(
            400,
            ajax_response_fail(ajax_build_message(text('openai_image_edit_error_invalid_image'))),
        );
    }

    $extension = isset($allowed_types[$output_image_type])
        ? $allowed_types[$output_image_type]
        : $allowed_types[$mime_type];
    $tmp_file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . generateSecureKey(24) . ".{$extension}";

    $img_output = match ($output_image_type) {
        'image/jpeg' => imagejpeg($image, $tmp_file, 95),
        'image/png' => imagepng($image, $tmp_file),
        'image/webp' => function_exists('imagewebp')
            ? imagewebp($image, $tmp_file, 95)
            : file_put_contents($tmp_file, $image_decoded),
        default => false,
    };

    if (!$img_output) {
        return $with_code(
            400,
            ajax_response_fail(ajax_build_message(text('openai_image_edit_error_fail_write_tmp_file'))),
        );
    }

    return ajax_response_ok(['file_path' => $tmp_file]);
}
