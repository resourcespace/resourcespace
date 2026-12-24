<?php
// Shared by the full preview and Edit Image annotation canvas.
$anno_assets = $baseurl . '/lib/annotorious_0.6.4/';
$asset_params = ['v' => $css_reload_key];
?>
<link rel="stylesheet" href="<?php
    echo escape(generateURL($anno_assets . 'css/theme-dark/annotorious-dark.css', $asset_params)); ?>">
<script src="<?php
    echo escape(generateURL($anno_assets . 'annotorious.min.js', $asset_params)); ?>"></script>
<link rel="stylesheet" href="<?php
    echo escape(generateURL($anno_assets . 'plugins/RSTagging/rs_tagging.css', $asset_params)); ?>">
<script src="<?php
    echo escape(generateURL($anno_assets . 'plugins/RSTagging/rs_tagging.js', $asset_params)); ?>"></script>
<?php if ($facial_recognition_active) { ?>
    <script src="<?php echo escape($anno_assets . 'plugins/RSFaceRecognition/rs_facial_recognition.js'); ?>"></script>
<?php } ?>


<script>
var rs_tagging_plugin_added = false;

function toggleAnnotationsOption(element, onReady)
    {
    var option             = jQuery(element);
    var preview_image      = jQuery('#PreviewImageLarge');
    var preview_image_link = preview_image.parent();
    var img_copy_id        = 'previewimagecopy';
    var img_src            = preview_image.attr('src');

    // Setup Annotorious (has to be done only once)
    if(!rs_tagging_plugin_added)
        {
        anno.addPlugin('RSTagging',
            {
            annotations_endpoint: <?php echo encode_js_value($baseurl . '/pages/ajax/annotations.php'); ?>,
            nodes_endpoint      : <?php echo encode_js_value($baseurl . '/pages/ajax/get_nodes.php'); ?>,
            resource            : <?php echo (int) $ref; ?>,
            read_only           : false,
            lang: <?php echo encode_js_value(get_annotorious_lang($lang)); ?>,
            rs_config: <?php echo encode_js_value(get_annotorious_resourcespace_config()); ?>,
            // First page of a document is exactly the same as the preview
            page                : <?php echo 1 >= $page ? 0 : (int) $page; ?>,
            // We pass CSRF token identifier separately in order to know what to get in the Annotorious plugin file
            csrf_identifier: <?php echo encode_js_value($CSRF_token_identifier); ?>,
            <?php echo generateAjaxToken('RSTagging'); ?>
            });

<?php
if ($facial_recognition_active) {
    ?>
        anno.addPlugin('RSFaceRecognition',
            {
            facial_recognition_endpoint: <?php
                echo encode_js_value($baseurl . '/pages/ajax/facial_recognition.php'); ?>,
            resource                   : <?php echo (int) $ref; ?>,
            // We pass CSRF token identifier separately in order to know what to get in the Annotorious plugin file
            fr_csrf_identifier: <?php echo encode_js_value($CSRF_token_identifier); ?>,
            <?php echo generateAjaxToken('RSFaceRecognition'); ?>
            });
<?php } ?>

        rs_tagging_plugin_added = true;

        // We have to wait for initialisation process to finish as this does ajax calls
        // in order to set itself up
        setTimeout(function ()
            {
            toggleAnnotationsOption(element, onReady);
            }, 
            1000);

        return false;
        }

    // Feature enabled? Then disable it.
    if(option.hasClass('Enabled'))
        {
        anno.destroy(img_src);

        // Remove the copy and show the linked image again
        jQuery('#' + img_copy_id).remove();
        preview_image_link.show();

        toggleMode(element);

        return false;
        }

    // Enable feature
    // Hide the linked image for now and use a copy of it to annotate
    var preview_image_copy = preview_image.clone(true);
    preview_image_copy.prop('id', img_copy_id);
    preview_image_copy.prop('src', img_src);

    // Set the width and height of the image otherwise if the source of the file
    // is fetched from download.php, Annotorious will not be able to determine its
    // size
    preview_image_copy.width(preview_image.width());
    preview_image_copy.height(preview_image.height());

    preview_image_copy.prependTo(preview_image_link.parent());
    preview_image_link.hide();

    anno.makeAnnotatable(document.getElementById(img_copy_id));
    if (onReady) onReady();

    toggleMode(element);

    return false;
    }


function toggleMode(element)
    {
    jQuery(element).toggleClass('Enabled');
    }
</script>
<?php
