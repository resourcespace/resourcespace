<?php

/**
 * Check the enablement and resource type setting for a resource embed.
 *
 * @param string $viewer_type Document or media viewer name.
 * @param array $resource Resource metadata.
 * @return bool Whether this viewer applies to the resource.
 */
function resource_embed_enabled(string $viewer_type, array $resource): bool
{
    $type = (int) ($GLOBALS[$viewer_type . '_resourcetype'] ?? 0);
    return !empty($GLOBALS[$viewer_type]) && ($type === 0 || $type === (int) $resource['resource_type']);
}

/**
 * Find a playable, downloadable representation in the current access context.
 *
 * @param array $resource Resource metadata with the resource type configuration applied.
 * @param string $page_context Watermark context when selecting media for another page.
 * @return array|null Size, extension and media player element, or null if no file is available.
 */
function get_embed_media_source(array $resource, string $page_context = ''): ?array
{
    global $video_preview_original, $ffmpeg_preview_extension, $ffmpeg_audio_extensions, $mp3_player;

    if (!empty($resource['is_transcoding']) || check_use_watermark(page_context: $page_context)) {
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
 * @return string|null The eligible viewer name, or null when neither can display the resource.
 */
function get_resource_embed_viewer(array $resource): ?string
{
    if (!$GLOBALS['embedvideo'] && !$GLOBALS['embeddocument']) {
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
    global $baseurl, $lang;

    $resource = get_resource_data($ref);
    if (!$resource || $key === '') {
        return;
    }
    $viewer_type = get_resource_embed_viewer($resource);
    if ($viewer_type === null) {
        return;
    }

    $viewer = $baseurl . "/pages/{$viewer_type}/viewer.php";
    $width = 480;
    $height = $resource['thumb_width'] > 0 && $resource['thumb_height'] > 0
        ? (int) round($width * $resource['thumb_height'] / $resource['thumb_width']) : 270;
    $title = $lang['resource_embed_code'];
    if ($viewer_type === 'embeddocument') {
        $height += 48;
        $title = embeddocument_labels($resource)['title'];
    }
    $params = ['ref' => $ref, 'k' => $key, 'width' => $width];
    $variants = ['resource_embed_code' => $params];
    if (
        $viewer_type === 'embeddocument' && $share_access === RESOURCE_ACCESS_FULL
        && embeddocument_has_pdf($resource)
    ) {
        $variants['embeddocument_embed_with_download'] = $params + get_embed_document_download_params($ref, $key);
    }
    foreach ($variants as $label => $parameters) {
        $html = '<iframe src="' . escape(generateURL($viewer, $parameters)) . '" title="' . escape($title) . '" '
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
 * @param string $viewer_type Requested viewer.
 * @param int $ref Resource reference in the external share.
 * @param string $key External share key.
 * @return array|false Visible resource or false when the key, access or viewer is unavailable.
 */
function get_shared_embed_resource(string $viewer_type, int $ref, string $key): array|false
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
        || !resource_embed_enabled($viewer_type, $resource)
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

/**
 * Check whether this viewer can create a permanent, passwordless, full-access embed share.
 *
 * @param array $resource Current resource with its resource type configuration applied.
 * @return bool Whether the dedicated embed forms may create this share.
 */
function can_generate_embed_share(array $resource): bool
{
    global $usergroup, $user_dl_limit, $share_password_required;

    return getval('k', '') === '' && !is_anonymous_user() && !checkperm('noex')
        && ($user_dl_limit ?? 0) <= 0 && !$share_password_required
        && resource_view_can_share($resource) && get_resource_access($resource) == RESOURCE_ACCESS_FULL
        && resource_share_options_allowed(RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_FULL, '', (int) $usergroup);
}

/**
 * Select a playable video for the dedicated embed form and toolbar.
 *
 * @param array $resource Resource with its type configuration applied.
 * @param string|null $mime Original MIME type when already detected for the toolbar.
 * @return array|null Download size and extension, or null when embedding is unavailable.
 */
function embedvideo_source(array $resource, ?string $mime = null): ?array
{
    global $ffmpeg_supported_extensions;

    if (
        !resource_embed_enabled('embedvideo', $resource)
        || !can_generate_embed_share($resource)
        || !image_toolbar_matches_file_type(
            $resource,
            $mime ?? resource_image_toolbar_mime($resource),
            $ffmpeg_supported_extensions,
            ['video/', 'application/mxf']
        )
    ) {
        return null;
    }

    $source = get_embed_media_source($resource, 'preview');
    return ($source['element'] ?? '') === 'video' ? ['size' => $source['size'], 'ext' => $source['ext']] : null;
}

/**
 * Render portable Video.js markup for an authorised external share, including available subtitle tracks.
 *
 * @param array $resource Authorised video resource.
 * @param array $source Download parameters selected by embedvideo_source().
 * @param string $key External access key generated for this resource.
 * @return string HTML to copy into the external site.
 */
function embedvideo_html(array $resource, array $source, string $key): string
{
    global $baseurl, $ffmpeg_preview_max_width, $ffmpeg_preview_max_height;

    $ref = (int) $resource['ref'];
    $download = $baseurl . '/pages/download.php';
    $params = ['ref' => $ref, 'k' => $key, 'noattach' => 'true'];
    $width = max(1, (int) $ffmpeg_preview_max_width);
    $height = max(1, (int) $ffmpeg_preview_max_height);
    $has_poster = is_file(get_resource_path($ref, true, 'pre', false, 'jpg'))
        && resource_download_allowed($ref, 'pre', $resource['resource_type']);
    ob_start();
    ?>
<link rel="stylesheet" href="<?php echo escape($baseurl . '/lib/videojs/video-js.css'); ?>">
<video class="video-js vjs-default-skin vjs-big-play-centered" controls playsinline preload="metadata"
    data-setup='{"html5":{"nativeTextTracks":false}}'
    style="width:100%;max-width:<?php echo $width; ?>px;height:auto;aspect-ratio:<?php echo $width . '/' . $height; ?>"
    <?php if ($has_poster) { ?>
    poster="<?php echo escape(generateURL($download, $params + ['size' => 'pre', 'ext' => 'jpg'])); ?>"
    <?php } ?>
>
    <source src="<?php echo escape(generateURL($download, $params + $source + ['embed_media' => 1])); ?>"
        type="<?php echo escape(get_mime_types_by_extension($source['ext'])[0] ?? 'video/' . $source['ext']); ?>">
    <?php foreach (get_alternative_files($ref) as $track) {
        if (
            strtolower($track['file_extension']) !== 'vtt'
            || !resource_download_allowed($ref, '', $resource['resource_type'], $track['ref'])
        ) {
            continue;
        }
        $track_url = generateURL($download, $params + ['alternative' => $track['ref'], 'ext' => 'vtt']);
        ?>
    <track kind="subtitles" src="<?php echo escape($track_url); ?>"
        label="<?php echo escape(i18n_get_translated($track['description'])); ?>">
    <?php } ?>
</video>
<script src="<?php echo escape($baseurl . '/lib/videojs/video.min.js'); ?>"></script>
    <?php
    return trim(ob_get_clean());
}

/**
 * Select the image or document wording for the shared preview viewer.
 * The toolbar's list of editable formats does not restrict embedding.
 *
 * @param array $resource Resource with its original file extension.
 * @param string|null $mime Original MIME type if already detected by the toolbar.
 * @return array{title: string, generate_help: string, help: string} Localised title and instructions.
 */
function embeddocument_labels(array $resource, ?string $mime = null): array
{
    global $lang;

    $mime = strtolower(trim(explode(';', $mime ?? resource_image_toolbar_mime($resource), 2)[0]));
    $image = $mime === '' || $mime === 'application/octet-stream'
        ? image_toolbar_is_image_extension($resource['file_extension'] ?? '')
        : str_starts_with($mime, 'image/');

    return [
        'title' => $lang[$image ? 'embedimage_share' : 'embeddocument_embed_share'],
        'generate_help' => $lang[$image ? 'embedimage_generate_help' : 'embeddocument_generate_help'],
        'help' => $lang[$image ? 'embedimage_help' : 'embeddocument_help'],
    ];
}

/**
 * Check whether this viewer can create a persistent external share of the resource's previews.
 *
 * @param array $resource Current resource with its resource type configuration applied.
 * @return bool Whether to offer and accept embed generation.
 */
function embeddocument_can_embed(array $resource): bool
{
    return resource_embed_enabled('embeddocument', $resource)
        && $resource['thumb_width'] > 0 && $resource['thumb_height'] > 0
        && can_generate_embed_share($resource)
        && resource_download_allowed($resource['ref'], 'scr', $resource['resource_type'])
        && is_file(get_resource_path(
            (int) $resource['ref'],
            true,
            'scr',
            false,
            $resource['preview_extension'],
            watermarked: resource_watermark_required((int) $resource['ref'], 'preview')
        ));
}

/**
 * Check whether the document has a PDF variant this user may download.
 *
 * @param array $resource Authorised document.
 * @return bool Whether to offer the PDF download control.
 */
function embeddocument_has_pdf(array $resource): bool
{
    return resource_download_allowed($resource['ref'], '', $resource['resource_type'])
        && is_file(get_resource_path((int) $resource['ref'], true, '', false, 'pdf'));
}

/**
 * Sign the PDF download option for an authorised document share.
 *
 * @param int $ref Shared resource reference.
 * @param string $key External key for this resource.
 * @return array Nonce and signed download parameters for the document viewer.
 */
function get_embed_document_download_params(int $ref, string $key): array
{
    global $scramble_key;

    $nonce = generateSecureKey(64);
    return [
        'ak' => $nonce,
        'dk' => rsEncrypt("{$nonce}:{$key}:{$ref}", $nonce . $scramble_key),
    ];
}

/**
 * Generate a responsive iframe for the existing keyed, multi-page viewer.
 *
 * @param array $resource Authorised image or document with positive preview dimensions.
 * @param string $key External share key for this resource.
 * @param bool $download Include the viewer's signed PDF download control.
 * @param string|null $title Localised title if the form has already selected it.
 * @return string HTML ready to copy to another site.
 */
function embeddocument_html(array $resource, string $key, bool $download, ?string $title = null): string
{
    global $baseurl;

    $ref = (int) $resource['ref'];
    $width = $resource['thumb_width'] > $resource['thumb_height'] ? 478 : 358;
    $height = (int) floor($width * $resource['thumb_height'] / $resource['thumb_width']) + 40;
    $params = ['ref' => $ref, 'k' => $key, 'width' => $width];
    if ($download) {
        $params += get_embed_document_download_params($ref, $key);
    }

    return '<iframe title="' . escape($title ?? embeddocument_labels($resource)['title']) . '" src="'
        . escape(generateURL($baseurl . '/pages/embeddocument/viewer.php', $params))
        . '" width="' . ($width + 2) . '" height="' . $height
        . '" style="max-width:100%;border:0" allowfullscreen></iframe>';
}

function is_document_viewer_request()
{
    global $baseurl;

    $baseurl_path = parse_url($baseurl, PHP_URL_PATH);
    $request_URI  = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';

    if (!is_null($baseurl_path)) {
        $request_URI = str_replace($baseurl_path, '', $request_URI);
    }

    $viewer_position = strpos($request_URI, "/pages/embeddocument/");

    if ($viewer_position !== false && $viewer_position == 0) {
        return true;
    }

    return false;
}

function use_external_slideshow_access()
{
    global $external_share_view_as_internal, $pagename;

    if ($pagename === "viewer") {
        $external_share_view_as_internal = false;
    }
}

function render_slideshow_share_options()
{
    global $ref,$lang,$baseurl,$embedslideshow_min_size,$embedslideshow_max_size, $embedslideshow_dynamic_size, $anonymous_login, $username;

    global $internal_share_only, $minaccess, $allowed_external_share_groups, $usergroup;

    if ($internal_share_only || is_anonymous_user()) {
        return false;
    }
    ?>
    <li>
        <i aria-hidden="true" class="icon-presentation"></i>&nbsp;
        <a onClick="return CentralSpaceLoad(this,true);" href="collection_share.php?ref=<?php echo $ref?>&embedslideshow=true">
            <?php echo escape($lang["embedslideshow"]); ?>
        </a>
    </li>
    <?php

    if (!is_int_loose($ref)) {
        return false;
    }

    if (getval("embedslideshow", "") != "") {
        ?>
        <p><?php echo escape($lang["embedslideshow_action_description"]); ?></p>

        <div class="Question">
            <label><?php echo escape($lang["embedslideshow_size"]); ?></label>
            <select name="size" class="stdwidth">
                <?php
                $sizes = get_all_image_sizes(true);
                foreach ($sizes as $size) {
                    if ($size["width"] <= $embedslideshow_max_size && $size["width"] >= $embedslideshow_min_size) { # Include only sensible sizes
                        # Slideshow size is max of height/width so that all images will fit within the slideshow area (for default installs height/width is the same anyway though)
                        ?>
                        <option value="<?php echo $size["id"]; ?>" <?php echo ($size["id"] == getval("size", "pre")) ? "selected" : ''; ?>>
                            <?php echo str_replace(array("%name", "%pixels"), array($size["name"], max($size["width"], $size["height"])), $lang["sizename_pixels"]) ?>
                        </option>
                        <?php
                    }
                }
                ?>
            </select>
            <div class="clearerleft"></div>
        </div>

        <div class="Question">
            <label><?php echo escape($lang["embedslideshow_transitiontime"]); ?></label>
            <select name="transition" class="stdwidth">
                <option value="0"><?php echo escape($lang["embedslideshow_notransition"]); ?></option>
                <?php for ($n = 1; $n < 20; $n++) { ?>
                    <option value="<?php echo $n ?>" <?php echo ($n == getval("transition", "4")) ? "selected" : ''; ?>>
                        <?php echo str_replace("?", $n, $lang["embedslideshow_seconds"]) ?>
                    </option>
                <?php } ?>
            </select>
            <div class="clearerleft"></div>
        </div>

        <div class="Question">
            <label><?php echo escape($lang["embedslideshow_maximise_option"]); ?></label>
            <input type="checkbox" value="1" name="maximise" <?php echo (isset($_POST["maximise"]) && $_POST["maximise"] == "1") ? "checked" : ''; ?>>
            <div class="clearerleft"></div>
        </div>

        <?php
        global $embedslideshow_textfield;
        if ($embedslideshow_textfield) { ?>
            <div class="Question">
                <label><?php echo escape($lang['embedslideshow_textfield']); ?></label>
                <input type="checkbox" value="1" name="showtext" <?php echo (isset($_POST["showtext"]) && $_POST["showtext"] == "1") ? "checked" : ''; ?>>
                <div class="clearerleft"></div>
            </div>
            <?php
        } ?>

        <?php
        $minimum_share_access = $minaccess;
        $minaccess = RESOURCE_ACCESS_RESTRICTED;
        render_share_options(['editaccesslevel' => RESOURCE_ACCESS_RESTRICTED, 'editexpiration' => '']);
        $minaccess = $minimum_share_access;
        ?>
        <div class="QuestionSubmit" style="padding-top:0;margin-top:0;">
            <input name="generateslideshow" type="submit" value="<?php echo escape($lang["generateslideshowhtml"]); ?>" />
        </div>
        <?php
    }

    if (getval('generateslideshow', '') !== '' && enforcePostRequest(false)) {
        $sizes = array_column(get_all_image_sizes(true), null, 'id');
        $size = $sizes[getval('size', 'pre')] ?? null;
        $expires = getval('expires', '');
        $group = checkperm('x') ? (int) getval('usergroup', $usergroup, true) : (int) $usergroup;
        if (
            !$size || $size['width'] < $embedslideshow_min_size || $size['width'] > $embedslideshow_max_size
            || ($expires !== '' && !validateDatetime($expires, 'Y-m-d'))
            || ($expires === '' && !$GLOBALS['resource_share_expire_never'])
            || ($allowed_external_share_groups && !in_array($group, $allowed_external_share_groups))
        ) {
            http_response_code(400);
            return false;
        }
        $password = getval('sharepassword', '');
        enforceSharePassword($password);
        $key = generate_collection_access_key($ref, 0, $lang['slideshow'], RESOURCE_ACCESS_RESTRICTED, $expires, $group, $password);
        if (!$key) {
            return false;
        }

        # Slideshow size is max of height/width so that all images will fit within the slideshow area (for default installs height/width is the same anyway though)
        $width = max($size["width"], $size["height"]);
        $height = $width;

        $width_w_border = $width + 8; //expands width to display border
        $height += 48; // Enough space for controls

        # Create embed code
        $embed = "";

        if ($width < 850 && getval("maximise", "") == 1) {
            # Maxmimise function only necessary for < screen size slideshows
            $minimise_src_url = generateURL(
                $baseurl . "/pages/embedslideshow/viewer.php",
                ["ref"          => $ref,
                "k"             => $key,
                "size"          => getval("size", ""),
                "transition"    => getval("transition", ""),
                "width"         => $width,
                "height"        => $height,
                "showtext"      => getval("showtext", "0")]
            );

            $maximise_src_url = generateURL(
                $baseurl . "/pages/embedslideshow/viewer.php",
                ["ref"          => $ref,
                "k"             => $key,
                "size"          => "scr",
                "transition"    => getval("transition", ""),
                "showtext"      => getval("showtext", "0")]
            );

            $embed .= "
            <div id=\"embedslideshow_back_$ref\" style=\"display:none;position:absolute;top:0;left:0;width:100%;height:100%;min-height: 100%;background-color:#000;opacity: .5;filter: alpha(opacity=50); z-index: 100\"></div>
            <div id=\"embedslideshow_minimise_$ref\" style=\"position:absolute;top:5px;left:20px;background-color:white;border:1px solid black;display:none;color:black;z-index:1000;\"><a style=\"color:#000\" href=\"#\" onClick=\"
            var ed=document.getElementById('embedslideshow_$ref');
            ed.width='$width_w_border';
            ed.height='$height';
            ed.style.position='relative';
            ed.style.top='0';
            ed.style.left='0';
            ed.src='$minimise_src_url';
            document.getElementById('embedslideshow_minimise_$ref').style.display='none';
            document.getElementById('embedslideshow_maximise_$ref').style.display='block';
            document.getElementById('embedslideshow_back_$ref').style.display='none';
            \">" . $lang["embedslideshow_minimise"] . "</a></div>
            <div id=\"embedslideshow_maximise_$ref\" class=\"embedslideshow_maximise\"><a href=\"#\" onClick=\"
            var ed=document.getElementById('embedslideshow_$ref');
            ed.width='100%';
            ed.height='100%';
            ed.style.position='absolute';
            ed.style.top='20px';
            ed.style.left='20px';
            ed.src='$maximise_src_url&height=' + ((window.innerHeight)-40) + '&width=' + ((window.innerWidth)-40);
            ed.style.zIndex=999;
            document.getElementById('embedslideshow_minimise_$ref').style.display='block';
            document.getElementById('embedslideshow_maximise_$ref').style.display='none';
            document.getElementById('embedslideshow_back_$ref').style.display='block';
            \">" . $lang["embedslideshow_maximise"] . "</a></div>";
        }

        $iframe_src_url = generateURL(
            $baseurl . "/pages/embedslideshow/viewer.php",
            ["ref"          => $ref,
            "k"             => $key,
            "size"          => getval("size", ""),
            "transition"    => getval("transition", ""),
            "width"         => $width,
            "height"        => $height,
            "showtext"      => getval("showtext", "0")]
        );

        $embed .= "<iframe id=\"embedslideshow_$ref\" allowtransparency=\"true\" cursor: pointer;\" width=\"$width_w_border\" height=\"$height\" src=\"$iframe_src_url\" frameborder=0 scrolling=no>Your browser does not support frames.</iframe>";

        # Compress embed HTML.
        $embed = str_replace("\n", " ", $embed);
        $embed = str_replace("\t", " ", $embed);

        while (strpos($embed, "  ") !== false) {
            $embed = str_replace("  ", " ", $embed);
        }

        global $embedslideshow_dynamic_size;

        if ($embedslideshow_dynamic_size) {
            $embed .= sprintf(
                "
                <script>
                jQuery(document).ready(function() {
                    function change_src_size()
                        {
                        var embedded_iframe = document.getElementById('embedslideshow_%s');
                        var embedded_src    = embedded_iframe.src;

                        // Set resource preview size to iFrame source size
                        embedded_src = ReplaceUrlParameter(embedded_src, 'width', embedded_iframe.width);
                        embedded_src = ReplaceUrlParameter(embedded_src, 'height', embedded_iframe.height);
                        // Let ResourceSpace know this should be dynamic
                        embedded_src += '&dynamic=true';
                        embedded_iframe.setAttribute('src', embedded_src);

                        return true;
                        }
                    change_src_size();
                });
                </script>
                ",
                $ref
            );
        }
        ?>

        <div class="Question">
            <label><?php echo escape($lang["slideshowhtml"]); ?></label>
            <textarea style="width:535px;height:120px;"><?php echo escape($embed); ?></textarea>
            <div class="clearerleft"></div>
        </div>

        <div class="Question">
            <label><?php echo escape($lang["embedslideshow_directlink"]); ?></label>
            <?php
            $embedslideshow_src_url = generateURL(
                "$baseurl/pages/embedslideshow/viewer.php",
                ["ref"          => $ref,
                "k"             => $key,
                "size"          => escape(getval("size", "")),
                "transition"    => escape(getval("transition", "")),
                "width"         => $width,
                "height"        => $height,
                "showtext"      => escape(getval("showtext", "0"))
                ]
            );?>
            <div class="Fixed">
                <a href="<?php echo $embedslideshow_src_url?>" target="_blank"><?php echo escape($lang["embedslideshow_directlinkopen"]); ?></a>
            </div>
            <div class="clearerleft"></div>
        </div>

        <div class="Question">
            <label><?php echo escape($lang["slideshowpreview"]); ?></label>
            <div class="Fixed"><?php echo $embed ?></div>
            <div class="clearerleft"></div>
        </div>
        <?php
    }
    return true;
}

function is_subtitle_download()
{
    return getval('ext', '') === 'vtt';
}

function is_media_subtitle_request()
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
function get_embed_browser_types(array $permitted): ?array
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
