<?php

function getPreviewURLForType($resource, $type, $alternative = -1, $page = 1)
{
    global $baseurl, $use_watermark, $ffmpeg_preview_extension, $ffmpeg_supported_extensions;

    if (!isset($use_watermark)) {
        $use_watermark = check_use_watermark();
    }

    if ($alternative !== -1) {
        // Don't use lightbox_preview for video alternative files. Link should use preview.php to play video.
        $alt_file_info = get_alternative_file($resource['ref'], $alternative);
        if (in_array($alt_file_info['file_extension'], $ffmpeg_supported_extensions)) {
            return false;
        }
    }

    if ($alternative === -1 && $resource['file_extension'] == $ffmpeg_preview_extension) {
        return false;
    } elseif (resource_has_access_denied_by_RT_size($resource['resource_type'], $type)) {
        return $baseurl . '/gfx/no_preview/default.png';
    }

    $path = get_resource_path(
        $resource['ref'],
        true,
        $type,
        false,
        $resource['preview_extension'],
        -1,
        $page,
        $use_watermark,
        '',
        $alternative
    );

    if (!file_exists($path)) {
        return false;
    }

    return get_resource_path(
        $resource['ref'],
        false,
        $type,
        false,
        $resource['preview_extension'],
        -1,
        $page,
        $use_watermark,
        '',
        $alternative
    );
}

function getPreviewURL($resource, $alternative = -1, $page = 1)
{
    // We are looking for the resource image preview
    if ($alternative === -1 && (int) $resource['has_image'] === RESOURCE_PREVIEWS_NONE) {
        return false;
    } // Otherwise we're looking for the alternative image preview, so we don't care about whether or not the resource has an image

    foreach (['scr', 'pre'] as $size) {
        if (!resource_download_allowed($resource['ref'], $size, $resource['resource_type'], $alternative, true)) {
            continue;
        }
        $url = getPreviewURLForType($resource, $size, $alternative, $page);
        if ($url) {
            return $url;
        }
    }
    return false;
}

function addLightBox($selector, $url = "", $title = "", $set = "")
{
    ?>
    <script>
    jQuery(document).ready(function() {
        jQuery('<?php echo $selector ?>')
                <?php if ($url != "") { ?>
                    .attr('href', '<?php echo $url ?>')
                <?php }
                ?>
                .attr('data-title', "<?php echo escape(str_replace(array("\r","\n","\\"), " ", strip_tags(i18n_get_translated($title)))); ?>")
                .attr('data-lightbox', 'lightbox<?php if ($set != "") {
                    echo $set;
                                                } ?>');
    });
    </script>
    <?php
}

function render_lightbox_scripts()
{
    global $baseurl_short, $css_reload_key;
    echo '<script src="' . $baseurl_short . 'lib/lightbox/js/lightbox.min.js" type="text/javascript" ></script>';
    echo '<link type="text/css" href="' . $baseurl_short . 'lib/lightbox/css/lightbox.min.css?css_reload_key=' . $css_reload_key . '" rel="stylesheet" />';

    ?>
    <script>
    function closeModalOnLightBoxEnable()
        {
        setTimeout(function() {
            if(jQuery('#lightbox').is(':visible'))
                {
                ModalClose();
                }
        }, 10);
        }

    jQuery(document).ready(function()
        {
        lightbox.option({
            'resizeDuration': 300,
            'imageFadeDuration': 300,
            'fadeDuration': 300,
            'alwaysShowNavOnTouchDevices': true})
        });
    </script>
    <?php
}

function render_lightbox_icon()
{
    global $baseurl_short, $ref, $result, $n, $k, $search, $offset, $sort, $order_by, $archive,
        $lang, $showkeypreview, $value, $view_title_field, $resource_view_title;

    global $usersearchfilter;
    $usersearchfilter_original = $usersearchfilter;
    # Performance improvement - Don't check search filters again in get_resource_access as $result contains only resources allowed by the search filter.
    $usersearchfilter = '';
    try {
        $url = getPreviewURL($result[$n]);
    } finally {
        $usersearchfilter = $usersearchfilter_original;
    }

    if ($url === false) {
        return false;
    }

    $showkeypreview = true;

    $preview_url = generateURL($baseurl_short . 'pages/preview.php', [
        'from' => 'search',
        'ref' => $ref,
        'ext' => $result[$n]['preview_extension'],
        'search' => $search,
        'offset' => $offset,
        'order_by' => $order_by,
        'sort' => $sort,
        'archive' => $archive,
        'k' => $k,
    ]);
    ?>
    <span class="IconPreview">
        <a class="icon-maximize-2"
            id="previewlink<?php echo escape($order_by) . (int) $ref; ?>"
            href="<?php echo escape($preview_url); ?>"
            aria-label="<?php echo escape($lang['preview']); ?>"
            title="<?php echo escape((($resource_view_title != "") ? " - " . $resource_view_title : "")); ?>">
        </a>
    </span>

    <?php
    addLightBox('#previewlink' . escape($order_by) . $ref, $url, $result[$n]["field" . $view_title_field], escape($order_by));
    return true;
}

function render_lightbox_preview($disable_flag)
{
    if (isset($_SERVER['HTTP_USER_AGENT']) && (strpos(strtoupper($_SERVER['HTTP_USER_AGENT']), "TRIDENT") !== false || strpos(strtoupper($_SERVER['HTTP_USER_AGENT']), "MSIE") !== false || $disable_flag === true)) {
        return false;
    }

    ?>
    <script type="text/javascript">

    // Ensure each preview "View" button causes a link to its correct image size
    jQuery(document).on('click', '.previewsizelink', function(event) {
        var data_viewsize= event.target.getAttribute('data-viewsize');
        var data_viewsizeurl= event.target.getAttribute('data-viewsizeurl');
        event.preventDefault();
        var default_viewsizeurl = document.getElementById("previewimagelink").getAttribute("href");
        document.getElementById("previewimagelink").setAttribute("href", data_viewsizeurl);
        jQuery('#previewimage').click();
        document.getElementById("previewimagelink").setAttribute("href", default_viewsizeurl);
        });

    </script>
    <?php

    global $resource, $title_field;

    // Establish the default preview url for this resource
    $url = getPreviewURL($resource);
    if (false === $url) {
        return;
    }

    $title             = get_data_by_field($resource['ref'], $title_field);
    $page_count        = can_preview_document_pages(get_resource_access($resource)) ? get_page_count($resource) : 1;

    for ($i = 1; $i < $page_count + 1; $i++) {
        // Handle first preview (regardless if it is multi page or just one preview)
        if (1 == $i) {
            addLightBox('#previewimagelink', $url, $title, $resource['ref']);

            continue;
        }

        // This applies only to resources that have multi page previews
        $preview_url = getPreviewURL($resource, -1, $i);

        if (false === $preview_url) {
            continue;
        }
        ?>
            <a href="<?php echo $preview_url; ?>"
                data-lightbox='lightbox<?php echo $resource['ref']; ?>'
                data-title="<?php echo str_replace(array("\r","\n"), " ", escape(strip_tags(i18n_get_translated($title)))); ?>">
            </a>
        <?php
    }
}

function get_lightbox_size_url()
{
    global $resource, $data_viewsize;

    // Establish the default preview url for this resource
    return getPreviewURLForType($resource, $data_viewsize);
}


/**
 * render_lightbox_alternative
 *
 * @param  integer $n index value for alternative file
 * @param  array   $altfile parameters of alternative file to be rendered
 * @return boolean
 */
function render_lightbox_alternative(int $n, array $altfile)
{
    if (isset($_SERVER['HTTP_USER_AGENT']) && (strpos($_SERVER['HTTP_USER_AGENT'], "TRIDENT") !== false || strpos($_SERVER['HTTP_USER_AGENT'], "MSIE") !== false)) {
        return false;
    }
    global $baseurl_short, $ref, $resource, $alt_thm, $k, $search,
            $offset, $sort, $order_by, $archive;

    $url = getPreviewURL($resource, $altfile['ref']);
    if ($url === false) {
        return false;
    }

    # Replace the link to add the 'altlink' ID
    ?>
    <a id="altlink_<?php echo $n; ?>" class="AltThumbLink" href="<?php echo $baseurl_short?>pages/preview.php?ref=<?php
            echo urlencode($ref)?>&alternative=<?php echo $altfile['ref']; ?>&k=<?php
            echo urlencode($k)?>&search=<?php echo urlencode($search)?>&offset=<?php echo
            urlencode($offset)?>&order_by=<?php echo urlencode($order_by)?>&sort=<?php echo
            urlencode($sort)?>&archive=<?php echo urlencode($archive)?>&<?php
            echo hook("previewextraurl") ?>">
        <img alt="<?php echo escape(i18n_get_translated($altfile['name'] ?? ""));?>"
        src="<?php echo $alt_thm; ?>" class="AltThumb">
    </a>
    <?php
    addLightBox('#altlink_' . $n, $url, $altfile['name'], "alt");

    return true;
}

function render_lightbox_image()
{
    if (isset($_SERVER['HTTP_USER_AGENT']) && (strpos(strtoupper($_SERVER['HTTP_USER_AGENT']), "TRIDENT") !== false || strpos(strtoupper($_SERVER['HTTP_USER_AGENT']), "MSIE") !== false)) {
        return false;
    }
    // Prevent loading of Central Space when clicking preview image
    ?>

    <script type="text/javascript">
        jQuery(document).ready(function() {
            jQuery('#previewimagelink').removeAttr('onclick');
        });
    </script>

    <?php
}
