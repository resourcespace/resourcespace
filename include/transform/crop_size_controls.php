<?php

// The same fields supply the target size in both the standalone and resource-view forms.
if (isset($custom_cropper_preset_sizes)) {
    $cropper_preset_sizes = array_merge($cropper_preset_sizes, $custom_cropper_preset_sizes);
}
ksort($cropper_preset_sizes, SORT_NATURAL | SORT_FLAG_CASE);
?>
<div id="imagetools_crop_actions"
    <?php if ($resource_image_panel) { ?>
        class="resource-crop-settings" role="group" aria-label="<?php echo escape($lang['transform-crop']); ?>" hidden
    <?php } else { ?>
        class="imagetools_actions" style="display:none;"
    <?php } ?>
>
    <?php if ($resource_image_panel) { ?>
        <div class="resource-crop-dimensions">
    <?php } ?>
        <?php foreach (['width' => $source_width, 'height' => $source_height] as $dimension => $original) { ?>
            <div class="<?php echo $dimension === 'width' ? 'Question' : 'QuestionSubmit'; ?>">
                <label for="new_<?php echo escape($dimension); ?>">
                    <?php echo escape($lang[$dimension]); ?>
                    <?php if ($resource_image_panel) { ?>
                        (<?php echo escape($lang['px']); ?>)
                    <?php } ?>
                </label>
                <?php if ($resource_image_panel) { ?>
                    <p class="resource-image-panel-hint" id="original-<?php echo escape($dimension); ?>">
                        <?php echo escape(sprintf($lang['transform-crop-original-dimension'], $original, $lang['px'])); ?>
                    </p>
                <?php } ?>
                <input type="number" class="stdwidth"
                    id="new_<?php echo escape($dimension); ?>" name="new_<?php echo escape($dimension); ?>"
                    oninput="document.getElementById('size_preset_select').value = ''; evaluate_values();"
                    <?php if ($resource_image_panel) { ?>
                        min="1" step="1" aria-describedby="original-<?php echo escape($dimension); ?>" disabled
                    <?php } ?>
                >
                <?php if (!$resource_image_panel) { ?>
                    <?php echo escape($lang['px']); ?>
                <?php } ?>
                <div class="clearerleft"></div>
            </div>
        <?php } ?>
    <?php if ($resource_image_panel) { ?>
        </div>
    <?php } ?>
    <div class="Question">
        <label for="size_preset_select"><?php echo escape($lang['transform_preset_sizes']); ?></label>
        <select class="stdwidth" onchange="setCropperSize(this.value);" id="size_preset_select">
            <option value=""><?php echo escape($lang['select']); ?></option>
            <?php foreach ($cropper_preset_sizes as $category => $sizes) { ?>
                <optgroup label="<?php echo escape($category); ?>">
                    <?php foreach ($sizes as $description => $size) {
                        [$preset_width, $preset_height] = array_pad(explode('x', (string) $size, 2), 2, 0);
                        $too_large = (int) $preset_width > $source_width || (int) $preset_height > $source_height;
                        ?>
                        <option value="<?php echo escape($size); ?>" <?php echo $too_large ? 'disabled' : ''; ?>>
                            <?php echo escape($description); ?>
                        </option>
                    <?php } ?>
                </optgroup>
            <?php } ?>
        </select>
        <div class="clearerleft"></div>
    </div>
</div>
