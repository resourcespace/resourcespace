<?php

/**
 * Check the enablement and resource type setting for a resource embed.
 *
 * @param string $feature Document or media embedding feature name.
 * @param array $resource Resource metadata.
 * @return bool Whether this feature applies to the resource.
 */
function resource_embed_enabled(string $feature, array $resource): bool
{
    $type = (int) ($GLOBALS[$feature . '_resourcetype'] ?? 0);
    return core_feature_enabled($feature) && ($type === 0 || $type === (int) $resource['resource_type']);
}

/**
 * Find a playable, downloadable representation in the current access context.
 *
 * @param array $resource Resource metadata with the resource type configuration applied.
 * @return array|null Size, extension and media player element, or null if no file is available.
 */
function get_embed_media_source(array $resource): ?array
{
    global $video_preview_original, $ffmpeg_preview_extension, $ffmpeg_audio_extensions, $mp3_player;

    if (!empty($resource['is_transcoding']) || check_use_watermark()) {
        return null;
    }

    $original = strtolower($resource['file_extension']);
    $audio = ['mp3', 'ogg', 'oga', 'opus', 'aac', 'm4a', 'wav', 'flac'];
    $video = ['mp4', 'm4v', 'webm', 'ogv'];
    $candidates = [];
    if ($video_preview_original && in_array($original, $video, true)) {
        $candidates[] = ['', $original, 'video'];
    }
    $preview = strtolower($ffmpeg_preview_extension);
    if (in_array($preview, $video, true)) {
        $candidates[] = ['pre', $preview, 'video'];
    }
    if ($mp3_player && in_array($original, $ffmpeg_audio_extensions, true)) {
        $candidates[] = ['', 'mp3', 'audio'];
    }
    if ($mp3_player && in_array($original, $audio, true)) {
        $candidates[] = ['', $original, 'audio'];
    } elseif (!$video_preview_original && in_array($original, $video, true)) {
        $candidates[] = ['', $original, 'video'];
    }

    foreach ($candidates as [$size, $extension, $element]) {
        if (
            resource_download_allowed($resource['ref'], $size, $resource['resource_type'])
            && is_file(get_resource_path($resource['ref'], true, $size, false, $extension))
        ) {
            return ['size' => $size, 'ext' => $extension, 'element' => $element];
        }
    }
    return null;
}

/**
 * Choose a media player or image/document viewer for a shareable resource.
 *
 * @param array $resource Resource metadata.
 * @return string|null The eligible feature name, or null when neither can display the resource.
 */
function get_resource_embed_feature(array $resource): ?string
{
    if (!core_feature_enabled('embedvideo') && !core_feature_enabled('embeddocument')) {
        return null;
    }
    resource_type_config_override($resource['resource_type']);
    if (
        is_anonymous_user() || !empty($GLOBALS['k']) || checkperm('noex') || ($GLOBALS['user_dl_limit'] ?? 0) > 0
        || (int) get_resource_access($resource) !== RESOURCE_ACCESS_FULL || !can_share_resource($resource['ref'])
    ) {
        return null;
    }
    if (resource_embed_enabled('embedvideo', $resource) && get_embed_media_source($resource) !== null) {
        return 'embedvideo';
    }
    if (
        resource_embed_enabled('embeddocument', $resource)
        && get_embed_document_size($resource, 1) !== null
    ) {
        return 'embeddocument';
    }
    return null;
}

/**
 * Render copyable embed markup for the newly created external share.
 *
 * @param int $ref Shared resource reference.
 * @param string $key Key returned by the authorised share form.
 * @param int $share_access Access level chosen for the external share.
 * @return void Outputs embed code when a viewer is available.
 */
function render_resource_embed_code(int $ref, string $key, int $share_access): void
{
    global $baseurl, $lang, $scramble_key;

    $resource = get_resource_data($ref);
    if (!$resource || $key === '') {
        return;
    }
    $feature = get_resource_embed_feature($resource);
    if ($feature === null) {
        return;
    }

    $viewer = $baseurl . "/pages/{$feature}/viewer.php";
    $width = 480;
    $height = $resource['thumb_width'] > 0 && $resource['thumb_height'] > 0
        ? (int) round($width * $resource['thumb_height'] / $resource['thumb_width']) : 270;
    if ($feature === 'embeddocument') {
        $height += 48;
    }
    $params = ['ref' => $ref, 'k' => $key, 'width' => $width];
    $variants = ['resource_embed_code' => $params];
    if (
        $feature === 'embeddocument' && $share_access === RESOURCE_ACCESS_FULL
        && resource_download_allowed($ref, '', $resource['resource_type'])
        && is_file(get_resource_path($ref, true, '', false, 'pdf'))
    ) {
        $nonce = generateSecureKey(64);
        $variants['embeddocument_embed_with_download'] = $params + [
            'ak' => $nonce,
            'dk' => rsEncrypt("{$nonce}:{$key}:{$ref}", $nonce . $scramble_key),
        ];
    }
    foreach ($variants as $label => $parameters) {
        $url = escape(generateURL($viewer, $parameters));
        $title = escape($lang['resource_embed_code']);
        $html = "<iframe src=\"{$url}\" title=\"{$title}\" "
            . "width=\"{$width}\" height=\"{$height}\" allowfullscreen></iframe>";
        ?>
        <p><label for="<?php echo escape($label); ?>"><?php echo escape($lang[$label]); ?></label></p>
        <p>
            <textarea id="<?php echo escape($label); ?>" class="URLDisplay" rows="4"
                readonly><?php echo escape($html); ?></textarea>
        </p>
        <?php
    }
}

/**
 * Authorise a keyed viewer, applying the share's group and the resource's preview policy.
 *
 * @param string $feature Requested viewer feature.
 * @param int $ref Resource reference in the external share.
 * @param string $key External share key.
 * @return array|false Visible resource or false when the key, access or viewer is unavailable.
 */
function get_shared_embed_resource(string $feature, int $ref, string $key): array|false
{
    global $external_share_view_as_internal, $access, $pagename;

    $external_share_view_as_internal = false;
    if ($ref <= 0 || !check_access_key([$ref], $key, false)) {
        return false;
    }
    $resource = get_resource_data($ref);
    if (!$resource) {
        return false;
    }
    resource_type_config_override($resource['resource_type']);
    $access = (int) get_resource_access($resource);
    if (
        $access > RESOURCE_ACCESS_RESTRICTED || $access < RESOURCE_ACCESS_FULL
        || !resource_embed_enabled($feature, $resource)
    ) {
        return false;
    }
    // The embedded player is a preview and must follow the view page's watermark rules.
    $pagename = 'preview';
    return $resource;
}

/**
 * Resolve an available image size for one page of an embedded resource.
 *
 * @param array $resource Visible resource in the current share context.
 * @param int $page Page number starting at one.
 * @return string|null Existing downloadable preview size, or null when unavailable.
 */
function get_embed_document_size(array $resource, int $page): ?string
{
    $access = (int) get_resource_access($resource);
    if ($access === RESOURCE_ACCESS_RESTRICTED && $page > 1) {
        return null;
    }
    foreach (['scr', 'pre', 'thm'] as $size) {
        if (get_resource_preview($resource, [$size], $access, page: $page, try_pulled_resource: false)) {
            return $size;
        }
    }
    return null;
}
