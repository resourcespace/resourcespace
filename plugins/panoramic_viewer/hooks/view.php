<?php

/**
 * Disable planar annotations for configured panoramic resources.
 *
 * @param int $ref Resource reference.
 * @param array|false $resource Resource data.
 * @return bool Whether the hook replaces the normal rendering.
 */
function HookPanoramic_viewerViewAftergetresourcedataview($ref, $resource)
{
    global $annotate_enabled;
    if (is_array($resource) && panoramic_viewer_enabled($resource)) {
        $annotate_enabled = false;
    }
    return false;
}

/**
 * Open panoramic previews through the ResourceSpace modal.
 *
 * @param string $preview_title Accessible preview link title.
 * @return bool Whether the hook replaces the normal rendering.
 */
function HookPanoramic_viewerViewReplacepreviewlink(string $preview_title)
{
    global $resource, $baseurl_short, $urlparams, $plugins;
    if (!panoramic_viewer_enabled($resource)) {
        return false;
    }
    // The full preview must open in ResourceSpace rather than the lightbox viewer.
    $plugins = array_values(array_diff($plugins, ['lightbox_preview']));
    $url = generateURL($baseurl_short . 'pages/preview.php', $urlparams, ['ext' => $resource['preview_extension']]);
    $extra = hook('previewextraurl');
    if ($extra !== '') {
        $url .= '&' . $extra;
    }
    ?>
    <div id="previewimagewrapper">
        <a id="previewimagelink" class="enterLink" href="<?php echo escape($url); ?>"
           title="<?php echo escape($preview_title); ?>" style="position:relative;"
           onclick="return ModalLoad(this,false,true,top);">
    <?php
    return true;
}

/**
 * Keep the resource view thumbnail static until the full preview opens.
 *
 * @return bool Whether the hook replaces the normal rendering.
 */
function HookPanoramic_viewerViewRenderinnerresourcepreview()
{
    global $resource;
    if (panoramic_viewer_enabled($resource)) {
        // Use a still thumbnail here; initialise the panorama only in the full preview.
        $resource['is_transcoding'] = 1;
    }
    return false;
}

/**
 * Add VR preview for supported media meeting the configured VR conditions.
 *
 * @param array $buttons Toolbar definitions, updated in place.
 * @param array $data Resource data for type and access checks.
 * @param array $params Resource and navigation context.
 * @param string $mime Detected original-file MIME type, if available.
 * @return void
 */
function HookPanoramic_viewerViewImage_toolbar_buttons(array &$buttons, array $data, array $params, string $mime): void
{
    global $baseurl_short, $lang, $ffmpeg_supported_extensions;

    if (
        (!image_toolbar_supports_image($data, $mime)
            && !image_toolbar_matches_file_type($data, $mime, $ffmpeg_supported_extensions, ['video/']))
        || get_resource_access($data) != RESOURCE_ACCESS_FULL
        || (int) $data['has_image'] === RESOURCE_PREVIEWS_NONE
        || !panoramic_viewer_enabled($data)
    ) {
        return;
    }

    $buttons[] = [
        'icon' => 'icon-rectangle-goggles',
        'label' => $lang['panoramic_viewer_title'],
        'href' => generateURL(
            $baseurl_short . 'pages/preview.php',
            $params,
            ['ext' => $data['preview_extension']]
        ),
        'onclick' => 'return ModalLoad(this, false, true, top);',
    ];
}
