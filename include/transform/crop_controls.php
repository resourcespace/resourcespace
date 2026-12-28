<?php

/** Shared transform controls, rendered inside the entry page's chosen layout. */

$manage_slideshow = trim($manage_slideshow_action) !== '';
$slideshow_editor = !$resource_image_panel && $manage_slideshow && $allowed_save_actions['slideshow'];
?>
<div class="<?php echo $slideshow_editor ? 'transform-page' : 'BasicsBox'; ?>">
<?php
if (!$resource_image_panel) {
    $title = $slideshow_editor
        ? $lang['transform-slideshow-title']
        : ($saveaction === 'original' ? $lang['imagetoolstransformoriginal'] : $lang['imagetoolstransform']);
    if ($slideshow_editor || str_contains($return_to_url, 'pages/admin/admin_manage_slideshow.php')) {
        $links_trail = [
            ['title' => $lang['systemsetup'], 'href' => $baseurl_short . 'pages/admin/admin_home.php', 'menu' => true],
            ['title' => $lang['manage_slideshow'], 'href' => $baseurl_short . 'pages/admin/admin_manage_slideshow.php'],
        ];
    } else {
        $links_trail = [['title' => $lang['backtoview'] . ' #' . $ref, 'href' => $view_url]];
    }
    $links_trail[] = ['title' => $title, 'help' => 'plugins/transform'];

    if ($slideshow_editor) {
        render_admin_page_header($title, $links_trail, description: $lang['transformcrophelp']);
        ?>
        <div class="main-content transform-editor">
        <?php
    } else {
        $blurb = $saveaction === 'original' ? $lang['transformblurb-original'] : $lang['transformblurb'];
        ?>
        <h1><?php echo escape($title); ?></h1>
        <?php renderBreadcrumbs($links_trail); ?>
        <p><?php echo strip_tags_and_attributes($cropperestricted ? $lang['transformblurbrestricted'] : $blurb); ?></p>
        <?php
    }
}
?>
<div id="cropdiv">
    <div id="cropimgdiv"
        <?php echo $resource_image_panel ? 'data-resource-image-preview' : 'onmouseover="unfocus_widths();"'; ?>>
        
        <div id='crop_imgholder'>
            <img alt="" src="<?php echo escape($crop_pre_url); ?>" id='cropimage' />
        </div>
    </div>
    <script>
        var cropper = null;
        var restoreCrop = false;
        var selection = null;
        var tfactions = [];

        function writeCrop(data) {
            const form = document.imagetools_form;
            const image = document.getElementById('cropimage');
            const originalPixels = <?php echo encode_js_value($resource_image_panel); ?>
                || (!slideshow_edit && (form.new_width.value || form.new_height.value));
            const scaleX = originalPixels ? form.origwidth.value / image.naturalWidth : 1;
            const scaleY = originalPixels ? form.origheight.value / image.naturalHeight : 1;
            form.crop_units.value = originalPixels ? 'original' : 'preview';
            form.xcoord.value = Math.round(data.x * scaleX);
            form.ycoord.value = Math.round(data.y * scaleY);
            form.width.value = Math.round(data.width * scaleX);
            form.height.value = Math.round(data.height * scaleY);
        }

        function fitCropToSize() {
            const form = document.imagetools_form;
            const width = Math.max(0, Number(form.new_width.value));
            const height = Math.max(0, Number(form.new_height.value));
            // Output dimensions constrain the shape, not the number of source pixels selected.
            const ratio = width && height ? width / height : NaN;
            // Cropper re-centres the box even if the ratio is unchanged (e.g. switching save action).
            if (!Object.is(cropper.options.aspectRatio, ratio)) {
                cropper.setAspectRatio(ratio);
            }
            if (!slideshow_edit && (width || height) && !cropper.cropped) {
                cropper.crop();
            }
            writeCrop(cropper.getData());
        }

        function attachCropper(data = null) {
            const form = document.imagetools_form;
            if (<?php echo encode_js_value($cropperestricted); ?>) return;
            form.lastWidthSetting.value = form.new_width.value;
            form.lastHeightSetting.value = form.new_height.value;
            if (cropper) {
                if (cropper.ready) fitCropToSize();
                return;
            }
            cropper = new Cropper(document.getElementById('cropimage'), {
                viewMode: 1,
                autoCrop: false,
                movable: false,
                rotatable: false,
                scalable: false,
                zoomable: false,
                toggleDragModeOnDblclick: false,
                checkOrientation: false,
                minContainerWidth: 0,
                minContainerHeight: 0,
                ready() {
                    if (form.new_width.value || form.new_height.value) fitCropToSize();
                    if (data && data.width && data.height) {
                        this.cropper.crop().setData(data);
                    }
                },
                crop() {
                    writeCrop(this.cropper.getData());
                }
            });
        }

        function removeCropper() {
            cropper.destroy();
            cropper = null;
            writeCrop({x: 0, y: 0, width: 0, height: 0});
        }

            function unfocus_widths()
                {
                document.getElementById('new_width').blur();
                document.getElementById('new_height').blur();
                }

            function evaluate_values()
                {
                <?php if ($resource_image_panel) { ?>
                    if (document.getElementById('imagetools_form').classList.contains('resource-image-crop-page')) {
                        attachCropper();
                    }
                    return true;
                <?php } else { ?>
                // do we need to redraw the cropper?
                if (
                    document.getElementById('new_width').value == document.getElementById('lastWidthSetting').value
                    && document.getElementById('new_height').value == document.getElementById('lastHeightSetting').value
                    )
                    {
                    return true;
                    }
                else
                    {
                    attachCropper();
                    return true;
                    }
                <?php } ?>
                }
            
            function validate_transform(theform)
                {
                <?php if ($resource_image_panel) { ?>
                    if (!theform.reportValidity()) {
                        return false;
                    }
                <?php } ?>
                <?php
                if (!$cropper_allow_scale_up) 
                    { ?>
                    if (Number(theform.new_width.value) > Number(theform.origwidth.value) || Number(theform.new_height.value) > Number(theform.origheight.value))
                        {
                        alert('<?php echo addslashes($lang['errorspecifiedbiggerthanoriginal']); ?>');
                        return false;
                        }
                    <?php
                    }?>
                return true;
                }

        function check_cropper_selection()
            {
            <?php if ($resource_image_panel) { ?>
                const form = document.getElementById('imagetools_form');
                if (jQuery('#cropimage').queue().length) return false;
                if (form.classList.contains('resource-image-crop-page')
                    && !form.classList.contains('resource-image-adjustments-page')
                    && (Number(form.width.value) <= 0 || Number(form.height.value) <= 0)) {
                    styledalert(<?php echo encode_js_value($lang['error']); ?>,
                        <?php echo encode_js_value($lang['error_crop_invalid']); ?>);
                    return false;
                }
            <?php } else { ?>
            if (cropper)
                {
                const data = cropper.getData(true);
                if (!data.width || !data.height)
                    {
                    styledalert(<?php echo encode_js_value($lang['error']); ?>, <?php echo encode_js_value($lang['error_crop_invalid']); ?>);
                    return false;
                    }
                }


            <?php } ?>
            return true;
            }

        function postCrop(expectedAction, download = false) {
            const form = document.getElementById('imagetools_form');
            const selectedAction = form.querySelector(
                'input[name="saveaction"]:checked, select[name="saveaction"], input[name="saveaction"][type="hidden"]'
            );
            if (selectedAction?.value !== expectedAction || !check_cropper_selection() || !validate_transform(form)) {
                return false;
            }
            if (!download && form.closest('[data-resource-image-panel]')) {
                return LoadResourceImagePanel(form);
            }
            if (expectedAction === 'slideshow') {
                return CentralSpacePost(form, false);
            }
            // Standalone saves redirect to the landing page that opens the resource overlay.
            form.submit();
        }

        function cropReload(action)
            {
            <?php if ($resource_image_panel) { ?>
                const form = document.imagetools_form;
                if (action === 'reset'
                    && (form.tfactions.value || form.gamma.value !== '50' || Number(form.width.value) > 0
                        || form.new_width.value || form.new_height.value)
                    && !window.confirm(form.closest('[data-resource-image-workspace]').dataset.discardToolChanges)) {
                    return;
                }
                // Remap the current crop before the next rotation or flip reads its coordinates.
                const image = jQuery('#cropimage');
                const saveButtons = form.querySelectorAll('.imagetools_save_action input[type="submit"]');
                saveButtons.forEach(button => { button.disabled = true; });
                image.queue(next => reloadTransformPreview(action, next)).promise().done(() => {
                    saveButtons.forEach(button => { button.disabled = false; });
                });
            <?php } else { ?>
                reloadTransformPreview(action);
            <?php } ?>
            }

        function reloadTransformPreview(action, next)
            {
            console.log('cropReload');

            const image = document.getElementById('cropimage');
            restoreCrop = Boolean(cropper);
            selection = cropper ? cropper.getData() : null;
            if (cropper) {
                removeCropper();
            }
            if (action === 'reset') {
                tfactions = [];
                selection = null;
                restoreCrop = cropper_always;
                document.imagetools_form.lastWidthSetting.value = '';
                document.imagetools_form.lastHeightSetting.value = '';
                document.imagetools_form.gamma.value = '50';
                <?php if ($resource_image_panel) { ?>
                    setImageAdjustmentsPage(false);
                    document.imagetools_form.gamma.style.removeProperty('--gamma-position');
                    jQuery('#new_width, #new_height, #size_preset_select').val('');
                <?php } else { ?>
                    jQuery('#croptools').hide();
                <?php } ?>
            } else if (action === 'rotate') {
                // If last action was also rotation just change the value
                const lastaction = tfactions[tfactions.length - 1] || '';
                if(lastaction.substring(0,1) == "r")
                    {
                    const newrotation = Number(lastaction.substring(1)) + 90;
                    if (newrotation == 360)
                        {
                        tfactions.pop();
                        }
                    else
                        {
                        tfactions[tfactions.length - 1] = "r" + newrotation;
                        }
                    }
                else
                    {
                    tfactions.push("r90");
                    console.log("standard rotate");  
                    }
                if (selection && slideshow_edit) {
                    selection.x = 0;
                    selection.y = 0;
                } else if (selection) {
                    selection = {
                        x: image.naturalHeight - selection.y - selection.height,
                        y: selection.x,
                        width: selection.height,
                        height: selection.width
                    };
                    const width = jQuery('#new_width').val();
                    jQuery('#new_width').val(jQuery('#new_height').val());
                    jQuery('#new_height').val(width);
                }
            } else if (action === 'flipx') {
                tfactions.push('x');
                if (selection) {
                    selection.x = image.naturalWidth - selection.x - selection.width;
                }
            } else if (action === 'flipy') {
                tfactions.push('y');
                if (selection) {
                    selection.y = image.naturalHeight - selection.y - selection.height;
                }
            }

            // Update form input
            jQuery("#tfactions").val(tfactions.join());
            var crop_data = {
                ref: '<?php echo (int) $ref; ?>',
                reload_image: 'true',
                crop_units: document.imagetools_form.crop_units.value,
                gamma: jQuery('#gamma').val(),
                tfactions: tfactions.join(),
                k: <?php echo encode_js_value($k); ?>,
                dl_key: <?php echo encode_js_value($dl_key); ?>,
                ajax: true,
                <?php echo generateAjaxToken('crop_reload'); ?>
                };
            CentralSpaceShowProcessing();
            jQuery.ajax({
                type: 'POST',
                url: baseurl_short + <?php echo encode_js_value(
                    $resource_image_panel ? 'pages/transform/image_edit.php' : 'pages/transform/crop.php'
                ); ?>,
                data: crop_data,
                dataType: "json",
                success: function(data) {
                    if (!image.isConnected) return;
                    if (data.message.trim() == "SUCCESS")
                        {
                        console.log('Replacing image');
                        if (Number(document.imagetools_form.origwidth.value) !== data.sourceWidth) {
                            for (const option of document.getElementById('size_preset_select').options) {
                                const [width, height = 0] = option.value.split('x').map(Number);
                                option.disabled = width > data.sourceWidth || height > data.sourceHeight;
                            }
                            <?php if ($resource_image_panel) { ?>
                            const widthHint = document.getElementById('original-width');
                            const heightHint = document.getElementById('original-height');
                            [widthHint.textContent, heightHint.textContent] = [heightHint.textContent, widthHint.textContent];
                            <?php } ?>
                        }
                        document.imagetools_form.origwidth.value = data.sourceWidth;
                        document.imagetools_form.origheight.value = data.sourceHeight;
                        if (next) {
                            jQuery(image).on('load.transformPreview error.transformPreview', () => {
                                jQuery(image).off('.transformPreview');
                                next();
                            });
                        }
                        image.src = data.previewUrl;
                        }
                    else if (next)
                        {
                        next();
                        }
                    },
                error: function (err) {
                    console.log("AJAX error : " + JSON.stringify(err, null, 2));
                    if (!image.isConnected) return;
                    styledalert("Unable to modify image");
                    if (next) next();
                    }
                }); 
            }
        
        // jQuery UI fires remove before CentralSpace or the modal replaces this image.
        jQuery('#cropimage').on('remove', function () {
            if (cropper === this.cropper) {
                cropper = null;
            }
            this.cropper?.destroy();
        }).on('load', function () {
            <?php if (!$resource_image_panel) { ?>
                const holder = document.getElementById('crop_imgholder');
                holder.style.width = this.naturalWidth + 'px';
                holder.style.aspectRatio = this.naturalWidth + ' / ' + this.naturalHeight;
            <?php } ?>
            CentralSpaceHideProcessing();
            if (restoreCrop) {
                restoreCrop = false;
                attachCropper(selection);
            }
        });

        <?php if ($resource_image_panel) { ?>
            function setImageCropPage(open) {
                const form = document.getElementById('imagetools_form');
                if (form.classList.contains('resource-image-adjustments-page')) {
                    setImageAdjustmentsPage(false);
                    if (open && form.classList.contains('resource-image-crop-page')) return;
                }
                const settings = document.getElementById('imagetools_crop_actions');
                const button = document.querySelector('[data-image-crop-tool]');
                form.classList.toggle('resource-image-crop-page', open);
                form.action = open ? form.dataset.cropUrl : form.dataset.editUrl;
                settings.hidden = !open;
                form.closest('.resource-image-edit').querySelector('[data-image-edit-heading]').hidden = open;
                button.setAttribute('aria-pressed', String(open));
                if (open) {
                    settings.querySelectorAll('input').forEach(input => { input.disabled = false; });
                    attachCropper();
                } else if (Number(form.width.value) === 0) {
                    if (cropper) removeCropper();
                    restoreCrop = false;
                }
            }
        <?php } ?>

        function toggleCropper()
            {
            if (cropper)
                {
                removeCropper();
                }
            else
                {
                attachCropper();
                }
            }

        function setCropperSize(sizestring)
            {
            const [width, height = ''] = sizestring.split('x');
            jQuery('#new_width').val(width);
            jQuery('#new_height').val(height);
            attachCropper();
            }

        var slideshow_edit = false;
        var cropper_always = false;
        jQuery(function () {
            const form = jQuery('#imagetools_form');
            const actions = form.find('[name="saveaction"]');
            form.find('#keep_original_question').toggle(
                <?php echo encode_js_value((bool) $replace_resource_preserve_option); ?>
            );
            actions.on('change', function () {
                form.find('.imagetools_save_action').hide();
                jQuery(document.getElementById('imagetools_' + this.value + '_actions')).show();
                slideshow_edit = this.value === 'slideshow';
                cropper_always = slideshow_edit;
                if (slideshow_edit) {
                    form.find('#new_width').val(<?php echo (int) $sswidth; ?>);
                    form.find('#new_height').val(<?php echo (int) $ssheight; ?>);
                    form.find('#size_preset_select').val('');
                    if (!cropper) attachCropper();
                }
                evaluate_values();
            });
            actions.filter('select, :checked, [type="hidden"]').trigger('change');
            <?php if ($resource_image_panel && $start_image_crop) { ?>
                setImageCropPage(true);
            <?php } ?>
        });
    </script>

    <?php
    // Set up available actions 
    $saveactions = array_intersect_key([
        'download' => $lang['download'],
        'slideshow' => $lang['replaceslideshowimage'],
        'alternative' => $lang['savealternative'],
        'original' => $lang['transform_original'],
        'preview' => $lang['useaspreviewimage'],
    ], array_filter($allowed_save_actions));
    if ($manage_slideshow) {
        $saveactions = array_intersect_key($saveactions, ['slideshow' => true]);
    }
    $default_action = $resource_image_panel && !isset($saveactions['download']) && isset($saveactions['alternative'])
        ? 'alternative'
        : (array_key_first($saveactions) ?? '');

    $imagetools = array();
    if (!$manage_slideshow) {
        $imagetools[] = array(
            "name"      => $resource_image_panel ? $lang['transform-crop'] : "Crop",
            "action"    => "toggleCropper();jQuery('.imagetools_actions').hide();jQuery('#croptools').show();jQuery('#imagetools_crop_actions').show();return false;",
            "icon"      => "icon-crop",
            "crop_page" => $resource_image_panel,
            );
    }
    $reset_tool = array(
        "name"      => $slideshow_editor ? $lang['job_reset'] : "Reset",
        "action"    => "cropReload('reset');return false;",
        "icon"      => $resource_image_panel ? "icon-undo-2" : "icon-history",
        );
    if (!$resource_image_panel) {
        $imagetools[] = $reset_tool;
    }
    if($cropper_rotation)
        {
        $imagetools[] = array(
            "name"      => $slideshow_editor ? $lang['transform_tool_rotate'] : "Rotate",
            "action"    => "cropReload('rotate');return false;",
            "icon"      => "icon-rotate-cw",
            );
        }
    $imagetools[] = array(
        "name"      => $slideshow_editor ? $lang['transform_tool_flip_horizontal'] : "Flip horizontally",
        "action"    => "cropReload('flipx');return false;",
        "icon"      => "icon-flip-horizontal",
        );
    $imagetools[] = array(
        "name"      => $slideshow_editor ? $lang['transform_tool_flip_vertical'] : "Flip vertically",
        "action"    => "cropReload('flipy');return false;",
        "icon"      => "icon-flip-vertical",
        );
    $imagetools[] = array(
        "name"      => $lang['transform-adjustments'],
        "action"    => "jQuery('.imagetools_actions').hide();jQuery('#croptools').show();jQuery('#imagetools_corrections_actions').show();return false;",
        "icon"      => $resource_image_panel ? "icon-git-commit-horizontal" : "icon-sliders-horizontal",
        "adjustments_page" => $resource_image_panel,
        );
    if ($cropperestricted) {
        // Rescale-only groups still need the save controls, without the transform tools.
        $imagetools = [];
    }
    if ($resource_image_panel) {
        $imagetools = array_merge($imagetools, resource_image_edit_tools($resource, $urlparams, $resource_image_mime));
        if (!$cropperestricted) {
            $imagetools[] = $reset_tool;
        }
    }

    hook("imagetools_extra");
    
    ?>
    <?php if ($resource_image_panel) { ?>
        <script>
        function setImageAdjustmentsPage(open) {
            const form = document.getElementById('imagetools_form');
            const crop = form.classList.contains('resource-image-crop-page');
            if (open) {
                // Keep keyboard and visual order together in the overlay.
                form.querySelector('#imagetools_save_actions').before(form.querySelector('#croptools'));
            }
            form.classList.toggle('resource-image-adjustments-page', open);
            form.closest('.resource-image-edit').querySelector('[data-image-edit-heading]').hidden = open || crop;
            document.querySelector('[data-image-adjustments-tool]').setAttribute('aria-pressed', String(open));
            document.querySelector('[data-image-crop-tool]')?.setAttribute('aria-pressed', String(!open && crop));
        }
        </script>
    <?php } ?>
    <?php if ($slideshow_editor) { ?>
        <div id="imagetool-toolbar" role="group" aria-label="<?php echo escape($lang['imagetools']); ?>">
            <?php foreach ($imagetools as $imagetool) { ?>
                <button type="button" onclick="<?php echo escape($imagetool['action']); ?>"
                    title="<?php echo escape($imagetool['name']); ?>"
                    aria-label="<?php echo escape($imagetool['name']); ?>">
                    <span class="<?php echo escape($imagetool['icon']); ?>" aria-hidden="true"></span>
                </button>
            <?php } ?>
        </div>
    <?php } else { ?>
    <div id="imagetool-toolbar" <?php echo $resource_image_panel ? 'data-resource-image-tools' : ''; ?>>
        <table style="margin:auto;">
        <?php
        foreach($imagetools as $imagetool)
            {
            ?>
            <tr class="toolbar-icon">
                <td>
                    <?php if (isset($imagetool['page'])) {
                        render_resource_image_edit_tool($imagetool);
                    } elseif (!empty($imagetool['crop_page'])) { ?>
                        <button type="button" class="icon-crop" data-image-crop-tool
                            onclick="setImageCropPage(this.getAttribute('aria-pressed') !== 'true');"
                            aria-pressed="false" aria-controls="imagetools_crop_actions"
                            aria-label="<?php echo escape($imagetool['name']); ?>"
                            title="<?php echo escape($imagetool['name']); ?>"
                        ></button>
                    <?php } elseif (!empty($imagetool['adjustments_page'])) { ?>
                        <button type="button" class="icon-git-commit-horizontal" data-image-adjustments-tool
                            onclick="setImageAdjustmentsPage(this.getAttribute('aria-pressed') !== 'true');"
                            aria-pressed="false" aria-controls="imagetools_corrections_actions"
                            aria-label="<?php echo escape($imagetool['name']); ?>"
                            title="<?php echo escape($imagetool['name']); ?>"
                        ></button>
                    <?php } else { ?>
                        <a
                            href="#"
                            onclick="<?php echo escape($imagetool["action"]); ?>"
                            <?php if ($resource_image_panel) { ?>
                                aria-label="<?php echo escape($imagetool["name"]); ?>"
                            <?php } ?>
                            title="<?php echo escape($imagetool["name"]); ?>">
                            <span class="<?php echo escape($imagetool["icon"]); ?>"></span>
                        </a>
                    <?php } ?>
                </td>
            </tr>
            <?php
            }
            ?>            
        </table>
    </div>
    <?php } ?>
    <div>
    <p<?php echo $slideshow_editor ? ' class="transform-image-size"' : ''; ?>>
        <?php
        # MP calculation
        $mp=round(($origwidth*$origheight)/1000000,1);
        if ($mp > 0){
                $orig_mptext = "($mp  " . $lang["megapixel-short"] . ")";
        } else {
                $orig_mptext = '';
        }
        
        echo escape($lang['originalsize']) . ": ";
        echo escape($origwidth) . "x" . escape($origheight);
        echo "&nbsp;" . escape($lang['pixels']) . " $orig_mptext";
        ?>
    </p>
    </div>
</div>


<?php
$image_edit_url = $baseurl_short . 'pages/transform/image_edit.php';
$image_crop_url = $baseurl_short . 'pages/transform/image_crop.php';
?>
<form name="imagetools_form" id="imagetools_form" method="POST"
    action="<?php echo escape($resource_image_panel ? ($start_image_crop ? $image_crop_url : $image_edit_url)
        : $baseurl_short . 'pages/transform/crop.php'); ?>"
    <?php if ($resource_image_panel) { ?>
        data-edit-url="<?php echo escape($image_edit_url); ?>" data-crop-url="<?php echo escape($image_crop_url); ?>"
        onsubmit="return check_cropper_selection() &amp;&amp; validate_transform(this);"
    <?php } else { ?>
        onsubmit="return validate_transform(this);"
    <?php } ?>
>
        <!-- Standard form inputs -->
        <input type='hidden' name='xcoord' id='xcoord' value='0' />
        <input type='hidden' name='ycoord' id='ycoord' value='0' />
        <input type='hidden' name='width' id='width' value='<?php echo $resource_image_panel ? '0' : ''; ?>' />
        <input type='hidden' name='height' id='height' value='<?php echo $resource_image_panel ? '0' : ''; ?>' />
        <input type='hidden' name='ref' id='ref' value='<?php echo (int) $ref; ?>' />
        <input type="hidden" name="k" value="<?php echo escape($k); ?>">
        <input type="hidden" name="dl_key" value="<?php echo escape($dl_key); ?>">
        <input type='hidden' name='cropsize' id='cropsize' value='<?php echo $cropper_cropsize; ?>' />
        <input type='hidden' name='lastWidthSetting' id='lastWidthSetting' value='' />
        <input type='hidden' name='lastHeightSetting' id='lastHeightSetting' value='' />
        <input type="hidden" name="crop_units" value="<?php echo $resource_image_panel ? 'original' : 'preview'; ?>">
        <input type="hidden" name="origwidth" id="origwidth" value="<?php echo (int) $source_width; ?>">
        <input type="hidden" name="origheight" id="origheight" value="<?php echo (int) $source_height; ?>">
        <input type='hidden' name='tfactions' id='tfactions'  value='<?php echo $tfactions ?>' />
        <?php generateFormToken("imagetools_form"); ?>
        <?php if ($resource_image_panel) { ?>
            <input type="hidden" name="resource_image_panel" value="edit">
        <?php } ?>

    <div class="FloatingOptions">
        <?php
        hook("cropafterhiddeninputs");
        ?>

        <?php if ($resource_image_panel) {
            include __DIR__ . '/crop_size_controls.php';
        } ?>

        <!-- Save actions -->
        <div id="imagetools_save_actions">
            <?php
            if (!$saveactions) {
                echo escape($lang['error-permissiondenied']);
            } elseif (!$manage_slideshow) {
                if ($resource_image_panel) {
                    render_dropdown_question(
                        $lang['action'],
                        'saveaction',
                        $saveactions,
                        $default_action,
                        'aria-describedby="image-edit-action-hint"',
                        [
                            'div_class' => ['resource-image-action'],
                            'div_content' => '<p class="resource-image-panel-hint" id="image-edit-action-hint">'
                                . escape($lang['transform-edit-image-action-hint']) . '</p>',
                        ]
                    );
                } else {
                    render_radio_buttons_question(
                        $lang['action'],
                        'saveaction',
                        $saveactions,
                        $default_action,
                        '',
                        true
                    );
                }
            } else { ?>
                <input type='hidden' name='saveaction' id='saveaction_slideshow' value='slideshow' />
                <input type="hidden" name="manage_slideshow_action"
                    value="<?php echo escape($manage_slideshow_action); ?>">
                <?php
            }

            if ($allowed_save_actions['alternative'])
                {
                ?>
                <div class="imagetools_save_action"  id='imagetools_alternative_actions' style="display:none;">
                    <?php
                    render_text_question(
                        $resource_image_panel ? escape($lang['transform-alternative-name']) : $lang['name'],
                        'filename'
                    );
                    render_text_question(
                        $resource_image_panel
                            ? escape($lang['transform-alternative-description'])
                            : $lang['description_for_alternative_file'],
                        'description'
                    );
                    // if the system is configured to support a type selector for alt files, show it
                    if (isset($alt_types) && count($alt_types) > 1)
                        {
                        echo "<tr><td style='text-align:right'>\n<label for='alt_type'>". escape($lang["alternatetype"]).":</label></td><td colspan='3'><select name='alt_type' id='alt_type'>";
                        foreach($alt_types as $thealttype)
                            {
                            $thealttype = escape($thealttype);
                            echo "\n   <option value='$thealttype' >$thealttype</option>";
                            }
                        echo "</select>\n</td></tr>";
                        }
                    else
                        {
                        echo "<input type='hidden' name='alt_type' value='' />\n";
                        }
                    ?>
                    <div class="QuestionSubmit">
                        <input type="submit" name="savealternative"
                            value="<?php echo escape($lang['savealternative']); ?>"
                            onclick="postCrop('alternative');return false;">
                        <div class="clearerleft"></div>
                    </div>
                </div>
                <?php
                }
                ?>

            <div class="imagetools_save_action" id="imagetools_download_actions" style="display: none;">
                <?php
                render_dropdown_question($lang["format"],"new_ext",array_combine($cropper_formatarray , $cropper_formatarray),strtoupper($orig_ext));
                ?>
                <div class="QuestionSubmit">
                    <input type="submit" name="download"
                        value="<?php echo escape($lang["action-download"]); ?>"
                        onclick="postCrop('download', true);return false;">
                
                    <div class="clearerleft"></div>
                </div>
               
            </div>
            <?php
            if ($allowed_save_actions['original'])
                {?>
                <div class="imagetools_save_action" id="imagetools_original_actions" style="display:none;">
                    <div class="Question" id="keep_original_question">
                        <label for="keep_original"><?php echo escape($lang["replace_resource_preserve_original"]); ?></label>
            <?php
            if($replace_resource_preserve_option && $replace_resource_preserve_default)
            {?>
                        <input type='checkbox' name='keep_original' value="1" checked />
            <?php
            } else {
            ?>
                        <input type='checkbox' name='keep_original' value="0" />
            <?php    
            }
            ?>
                        <div class="clearerleft"></div>
                    </div>
                    <div class="Question">
                        <input type="submit" name="replace"
                            value="<?php echo escape($lang['transform_original']); ?>"
                            onclick="postCrop('original');return false;">
                        <div class="clearerleft"></div>
                    </div>
                </div>
                <?php
                }?>

            <div class="imagetools_save_action" id="imagetools_preview_actions" style="display:none;">
                <div class="QuestionSubmit">
                    <input type="submit" name="preview"
                        value="<?php echo escape($lang['useaspreviewimage']); ?>"
                        onclick="postCrop('preview');return false;">
                    <div class="clearerleft"></div>
                </div>
            </div>

            <div class="imagetools_save_action" id="imagetools_slideshow_actions" style="display: none;">

                <?php if ($slideshow_editor) { ?>
                    <h2><?php echo escape($lang['transform-slide-settings']); ?></h2>
                    <p class="transform-slide-size">
                        <?php echo escape($lang['transform-slide-size']); ?>
                        <strong>
                            <?php echo (int) $sswidth; ?> &times; <?php echo (int) $ssheight; ?>
                            <?php echo escape($lang['px']); ?>
                        </strong>
                    </p>
                <?php } else { ?>
                    <div class="Question textcenter">
                        <strong><?php echo escape($lang['transformcrophelp']); ?></strong>
                    </div>
                <?php }
                render_text_question(
                    escape($slideshow_editor ? $lang['transform-slide-position'] : $lang['slideshowsequencenumber']),
                    'sequence',
                    '',
                    true,
                    '',
                    $manage_slideshow_id
                );
                ?>
                <div class="QuestionSubmit">

                    <input type="submit"
                        name="submitTransformAction"
                        value="<?php echo escape($lang['replaceslideshowimage']); ?>"
                        onclick="postCrop('slideshow');return false;">
                    <div class="clearerleft"></div>
                </div>
            </div>

        </div>

        <div id="croptools" <?php if (!$resource_image_panel) { ?>class="toolbox" style="display:none;"<?php } ?>>
        <?php if (!$resource_image_panel) {
            include __DIR__ . '/crop_size_controls.php';
        } ?>

        <!-- Correction actions -->
        <div class="imagetools_actions" id="imagetools_corrections_actions"
            <?php if (!$resource_image_panel) { ?>style="display:none;"<?php } ?>>
            <div class="Question">
                <label for="gamma"><?php echo escape($lang['transform-gamma']); ?></label>
                <input type="range" class="stdwidth" id="gamma" name="gamma" min="0" max="100"
                    <?php if ($resource_image_panel) { ?>
                        oninput="this.style.setProperty('--gamma-position', this.value + '%');"
                    <?php } ?>>
                <div class="clearerleft"></div>
            </div>

            <?php
            if($cropper_quality_select && count($image_quality_presets) > 0)
                {?>
                <div class="Question">
                    <label for="quality"><?php echo escape($lang['property-quality']); ?></label>
                    <select name="quality" id="quality" class="stdwidth">
                    <?php 
                    foreach ($image_quality_presets as $image_quality_preset) 
                        {
                        echo "<option value='" . escape($image_quality_preset) . "'>" . escape(isset($lang["image_quality_" . $image_quality_preset]) ? $lang["image_quality_" . $image_quality_preset] : $image_quality_preset) . "&nbsp;</option>\n";
                        }
                        ?>
                    </select>
                    <div class="clearerleft"></div>
                </div>
                <?php
                }        
            if (!$cropper_jpeg_rgb && $cropper_srgb_option)
                {?>
                <div class="Question">
                    <label for="use_srgb"><?php echo escape($lang["cropper_use_srgb"]); ?>:</label>
                    <input type="checkbox" id="use_srgb" name="use_srgb" val="1" checked>
                    <div class="clearerleft"></div>
                </div>        
                <?php
                }
                
            if (count($cropper_resolutions)>0)
                {?>
                <div class="Question">
                    <label for="resolution"><?php echo strip_tags_and_attributes($lang['cropper_resolution_select']); ?></label>
                    <select name="resolution" id="resolution" class="stdwidth">
                    <option value='' selected></option>
                    <?php 
                    foreach ($cropper_resolutions as $cropper_resolution)
                        {
                        echo "<option value='" . escape($cropper_resolution) . "'>" . escape($cropper_resolution) . "&nbsp;</option>\n";
                        }
                        ?>
                    </select>
                    <div class="clearerleft"></div>
                </div>
                <?php
                }
            ?>
            <div class="QuestionSubmit">
                <input type='submit' name='updatepreview' onclick="cropReload();return false;" value="<?php echo escape($lang['transform_update_preview']); ?>" />
                <div class="clearerleft"></div>
            </div>
        </div>
    </div>
    </div>
</form>
<?php if ($slideshow_editor) { ?>
    </div>
<?php } ?>
</div>
