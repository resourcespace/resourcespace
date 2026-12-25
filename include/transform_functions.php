<?php

function render_new_slide_form(array $slideshow_files)
{
    global $baseurl, $lang, $cropper_enable_replace_slideshow;

    if (!$cropper_enable_replace_slideshow) {
        echo '<p>' . escape($lang['slideshow_enable_image_tools']) . '</p>';
        return;
    }
    $return_to_url = $baseurl . '/pages/admin/admin_manage_slideshow.php';

    // Calculate the next slideshow image ID (ie. filename will be ID.jpg)
    $last_slideshow_file = end($slideshow_files);
    $new_slideshow_id = isset($last_slideshow_file["ref"]) ? ($last_slideshow_file["ref"] + 1) : 1;
    ?>
    <div id="add_new_slideshow" class="Question">
        <span class="stdwidth">
            <button type="submit" onclick="jQuery('#new_slideshow_form').fadeIn(); return false;"><?php echo escape($lang['action-add-new']); ?></button>
            <form
                id="new_slideshow_form"
                method="POST"
                action="<?php echo $baseurl; ?>/pages/transform/crop.php"
                onsubmit="return CentralSpacePost(this);"
            >
                <?php generateFormToken("add_new_slideshow"); ?>
                <input
                    name="ref"
                    type="text"
                    value="<?php echo escape($lang['resourceid']); ?>"
                    onfocus="if(this.value == '<?php echo escape($lang['resourceid']); ?>') { this.value = ''; }"
                    onblur="if(this.value == '') {this.value = '<?php echo escape($lang['resourceid']); ?>';}"
                >
                <input name="manage_slideshow_action" type="hidden" value="add_new">
                <input name="manage_slideshow_id" type="hidden" value="<?php echo $new_slideshow_id; ?>">
                <input name="return_to_url" type="hidden" value="<?php echo $return_to_url; ?>">
                <button type="submit"><?php echo escape($lang['action-submit-button-label']); ?></button>
            </form>
        </span>
        <div class="clearerleft"></div>
    </div>
    <?php
}


function render_replace_slide_button($slideshow_image, array $slideshow_file_info)
{
    global $lang, $baseurl, $cropper_enable_replace_slideshow;

    if ($cropper_enable_replace_slideshow != 1) {
            return; // if config option in image tools doesn't allow slideshow images to be edited, then do not show input field
    }

    ?>
    <button type="button" aria-controls="replace_slideshow_image_form_<?php echo (int) $slideshow_image; ?>"
        aria-expanded="false"
        onclick="const form = document.getElementById(this.getAttribute('aria-controls'));
            form.hidden = !form.hidden;
            this.setAttribute('aria-expanded', String(!form.hidden));
            if (!form.hidden) { form.elements.ref.focus(); }">
        <i aria-hidden="true" class="icon-replace"></i>
        <?php echo escape($lang['action-replace']); ?>
    </button>
    <?php if ($slideshow_file_info['resource_ref'] > 0) { ?>
    <button type="submit" form="RecropSlideshowImage_<?php echo (int) $slideshow_image; ?>">
        <i aria-hidden="true" class="icon-crop"></i>
        <?php echo escape($lang['transform-recrop']); ?>
    </button>
    <form hidden id="RecropSlideshowImage_<?php echo $slideshow_image; ?>"
          method="POST"
          action="<?php echo $baseurl; ?>/pages/transform/crop.php"
          onsubmit="return CentralSpacePost(this);">
        <?php generateFormToken("RecropSlideshowImage_{$slideshow_image}"); ?>
        <input name="ref" type="hidden" value="<?php echo $slideshow_file_info['resource_ref']; ?>">
        <input name="manage_slideshow_action" type="hidden" value="replace">
        <input name="manage_slideshow_id" type="hidden" value="<?php echo $slideshow_image; ?>">
        <input name="return_to_url" type="hidden" value="<?php echo $baseurl; ?>/pages/admin/admin_manage_slideshow.php">
    </form>
        <?php
    }
}


function render_replace_slide_form($replace_slideshow_id)
{
    global $baseurl, $lang, $cropper_enable_replace_slideshow;

    if ($cropper_enable_replace_slideshow != 1) {
        return;
    }

    $return_to_url = $baseurl . '/pages/admin/admin_manage_slideshow.php';
    ?>
    <form
        id="replace_slideshow_image_form_<?php echo $replace_slideshow_id; ?>"
        method="POST"
        action="<?php echo $baseurl; ?>/pages/transform/crop.php"
        onsubmit="return CentralSpacePost(this);"
        class="slideshow-replacement" hidden>
        <?php generateFormToken("replace_slideshow_image_form_{$replace_slideshow_id}"); ?>
        <input
            name="ref"
            type="text"
            placeholder="<?php echo escape($lang['resourceid']); ?>"
            aria-label="<?php echo escape($lang['resourceid']); ?>"
        >
        <input name="manage_slideshow_action" type="hidden" value="replace">
        <input name="manage_slideshow_id" type="hidden" value="<?php echo $replace_slideshow_id; ?>">
        <input name="return_to_url" type="hidden" value="<?php echo $return_to_url; ?>">
        <button type="submit"><?php echo escape($lang['action-submit-button-label']); ?></button>
    </form>
    <?php
}

function render_cropper_scripts()
{
    global $baseurl_short, $css_reload_key;?>
    <link rel="stylesheet" href="<?php echo $baseurl_short?>lib/transform/cropper/cropper.min.css?css_reload_key=<?php echo $css_reload_key; ?>" type="text/css" />
    <script type="text/javascript" src="<?php echo $baseurl_short ?>lib/transform/cropper/cropper.min.js?css_reload_key=<?php echo $css_reload_key; ?>" language="javascript"></script>
    <?php
}


function add_transform_action($top_actions, $options, $collection_data, array $urlparams)
{
    global $cropper_transform_original, $cropper_enable_batch,$count_result,$lang, $baseurl, $userref, $internal_share_access;



    $k = trim((isset($urlparams["k"]) ? $urlparams["k"] : ""));

    if ($k != "" && $internal_share_access === false) {
        return $options;
    }

    if (
        $cropper_enable_batch
        && $cropper_transform_original
        && $count_result > 0
        &&  (
            $userref == $collection_data['user']
            || $collection_data['allow_changes'] == 1
            || checkperm('h')
            )
    ) {
        $annotate_option = array(
            "value" => "transform",
            "label" => $lang["transform"],
            "category" => ACTIONGROUP_EDIT,
            "data_attr" => array(
                "url" => generateURL(
                    "{$baseurl}/pages/transform/collection_transform.php",
                    $urlparams,
                    array(
                        "collection" => $collection_data['ref'],
                    )
                ),
            ),
        );
        $options[] = $annotate_option;

        return $options;
    }
}

function render_transform_title()
{
    global $pagename,$lang,$applicationname;
    switch ($pagename) {
        case "crop":
            global $original;
            if ($original) {
                $pagetitle = $lang['transform_original'];
            } else {
                $pagetitle = $lang['transformimage'];
            }
            break;

        case "collection_transform":
            $pagetitle = $lang['batchtransform'];
            break;
    }
    if (isset($pagetitle)) {
        echo "<script language='javascript'>\n";
        echo 'document.title = ' . encode_js_value($applicationname . ' - ' . $pagetitle) . ';';
        echo "</script>";
    }
}

function remove_transform_backup($resource)
{
    // Delete the original_copy alternative when replacing the file via upload_batch
    if (getval('saveaction', '') === '') {
        $path = get_resource_path($resource['ref'], true, "original_copy", false, $resource['file_extension']);
        if (file_exists($path)) {
            unlink($path);
        }
    }
}

function render_collection_transform_link()
{
    global $ref;
    global $lang;
    global $cropper_enable_batch;
    global $baseurl_short;

    if ($cropper_enable_batch) {
        ?>
<div class="Question">
<label><?php echo escape($lang['batchtransform']); ?></label>
<div class="Fixed">
<a onClick="return CentralSpaceLoad(this,true);" href="<?php echo $baseurl_short?>pages/transform/collection_transform.php?collection=<?php echo $ref?>"><?php echo escape($lang["transform"]); ?> &gt;</a>
</div>
<div class="clearerleft"> </div>
</div>

        <?php
    }
}

/**
 * Check the original file against the toolbar, Transform inputs and the installed ImageMagick readers.
 *
 * @param array $resource Current resource with effective type configuration.
 * @param string $mime Detected original MIME type, or empty when unavailable.
 * @return bool Whether Transform can accept the original format.
 */
function transform_supports_image(array $resource, string $mime): bool
{
    global $cropper_allowed_extensions;

    $extension = strtolower($resource['file_extension'] ?? '');
    if (
        !in_array($extension, array_map('strtolower', $cropper_allowed_extensions), true)
        || !image_toolbar_supports_image($resource, $mime)
        || !image_toolbar_matches_file_type($resource, $mime, [$extension])
    ) {
        return false;
    }

    // ImageMagick lists the TIFF reader under TIFF for both extensions.
    $format = $extension === 'tif' ? 'tiff' : $extension;
    return isset(get_imagemagick_formats()['readable'][$format]);
}

function render_image_tools_link()
{
    global $ref, $access, $lang, $resource, $baseurl_short, $search, $offset, $order_by, $sort, $k;

    if (resource_file_readonly($ref)) {
        return false;
    }

    if (
        $access == 0
        && (int) $resource['has_image'] !== RESOURCE_PREVIEWS_NONE
        && transform_supports_image($resource, resource_image_toolbar_mime($resource))
    ) {
        $urlparams = array(
            "ref"       =>  $ref,
            "search"    =>  $search,
            "offset"    =>  $offset,
            "order_by"  =>  $order_by,
            "sort"      =>  $sort,
            "k"         =>  $k
        );
        $crop_url = generateURL($baseurl_short . 'pages/transform/crop.php', $urlparams);
        ?>
        <li><a onClick='return CentralSpaceLoad(this,true);' href='<?php echo escape($crop_url);?>'>
        <?php echo "<i class='icon-crop'></i>&nbsp;" . escape($lang['imagetools']); ?>
        </a></li>
        <?php
        return true;
    }
}

/**
 * Find a permitted, unmodified view preview suitable for selecting pixels on the original.
 *
 * @param array $resource Source resource.
 * @param string $source Path selected by Transform for the uncropped image.
 * @param string $backup Path of the preserved preview before a possible preview replacement.
 * @param int $width Original image width.
 * @param int $height Original image height.
 * @return array|false View preview or false when the editor needs its own rendering.
 */
function transform_view_preview(array $resource, string $source, string $backup, int $width, int $height): array|false
{
    if ((int) $resource['has_image'] === RESOURCE_PREVIEWS_NONE) {
        return false;
    }
    $preview = get_resource_view_preview_image($resource);
    if (
        !isset($preview['path']) || isset($preview['source'])
        || abs($preview['width'] * $height - $preview['height'] * $width) > max($width, $height)
    ) {
        return false;
    }

    // A saved preview may be cropped or flipped even when its aspect ratio is unchanged.
    if ($source === $backup) {
        $screen = get_resource_path($resource['ref'], true, 'scr', false, 'jpg');
        if (!is_file($screen) || filesize($screen) !== filesize($backup)
            || hash_file('sha256', $screen) !== hash_file('sha256', $backup)) {
            return false;
        }
    }
    return $preview;
}
