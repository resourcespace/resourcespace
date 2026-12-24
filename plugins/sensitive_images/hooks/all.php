<?php

function HookSensitive_imagesAllAdditionaljoins()
    {
    global $sensitive_images_field;
    if ($sensitive_images_field>0)
        {
        // If plugin is configured, add the sensitive images field to the array of join fields so it's returned in the results.
        return array($sensitive_images_field);
        }
    }

function HookSensitive_imagesAllStopblurbleed()
{
global $sensitive_images_field;
if ($sensitive_images_field>0)
    {
    // If plugin is configured, prevent bleed of blur outside of the blurred image container
    return " overflow:hidden;";
    }
}


function SensitiveImageResultsReplace($collection)
    {
    // Blur image in search results and collections bar
    global $sensitive_images_field, $sensitive_images_blur_level, $result, $n, $display;
    if ($sensitive_images_field>0 && isset($result[$n]["field" . $sensitive_images_field]))
        {
        $sensitive=$result[$n]["field" . $sensitive_images_field];
        if (strlen($sensitive)>0)
            {
            ?>
            <style>
            <?php echo $collection ? "#CollectionDiv" : "#CentralSpaceResources"; ?> #ResourceShell<?php echo $result[$n]["ref"]; ?> 
             img {filter: blur(<?php echo (int)$sensitive_images_blur_level; ?>px);}


            <?php if (!$collection) { ?>#CentralSpaceResources #ResourceShell<?php echo $result[$n]["ref"]; ?>::before 
                {
                content: '!';
                z-index: 5;
                position: absolute;
                color: white;
                font-size: <?php echo $display == "xlthumbs" ? "80px" : "50px"; ?> !important;
                margin-left: <?php echo $display == "xlthumbs" ? "153px" : "94px"; ?>;
                margin-top: <?php echo $display == "xlthumbs" ? "145px" : "110px"; ?>;
                }
            <?php } ?>
            </style>
            <?php
            }
        }
    }

function HookSensitive_imagesSearchResourcethumbtop()
    {
    // Blur image in search results
    SensitiveImageResultsReplace(false);
    }

function HookSensitive_imagesCollectionsRendercollectionthumb()
    {
    // Blue image in collections bar
    SensitiveImageResultsReplace(true);
    }

/**
 * Keep Zoom unavailable for sensitive images, as in the standalone viewer.
 *
 * @param array $panels Registered image panels.
 * @param array $buttons Toolbar actions.
 * @param array $resource Current resource with the configured join field.
 * @return void
 */
function HookSensitive_imagesAllImage_toolbar_panels(array &$panels, array &$buttons, array $resource): void
{
    global $sensitive_images_field;

    if ($sensitive_images_field > 0 && (string) ($resource['field' . $sensitive_images_field] ?? '') !== '') {
        unset($panels['zoom']);
        $buttons = array_filter($buttons, static fn(array $button): bool => ($button['panel'] ?? '') !== 'zoom');
    }
}

/**
 * Mask a flagged image in the resource overlay and its related cards.
 *
 * @param array $resource Authorised resource including the configured join field.
 * @param bool $thumbnail Whether this is a related card that links to its own overlay.
 * @param array $source Authorised resource supplying the image, possibly a related resource.
 * @return string Image style. A main preview also gets an explicit reveal control.
 */
function HookSensitive_imagesAllResource_view_preview_image(array $resource, bool $thumbnail, array $source): string
{
    global $sensitive_images_field, $sensitive_images_blur_level, $lang;

    $field = (int) $sensitive_images_field;
    $flag = 'field' . $field;
    if ($field <= 0 || ((string) ($resource[$flag] ?? '') === '' && (string) ($source[$flag] ?? '') === '')) {
        return '';
    }

    $blur = (int) $sensitive_images_blur_level;
    if ($thumbnail) {
        return "filter: blur({$blur}px);";
    }

    // Keep the mask even when the viewer cannot read the reason.
    $ref = (int) $resource['ref'];
    [$fields, $dependencies] = get_resource_view_metadata($ref, getval('k', '') !== '' && !internal_share_access());
    $reason = '';
    foreach ($fields as $index => $data) {
        if (
            $data['ref'] == $field && $data['display_field']
            && (get_resource_access($resource) === RESOURCE_ACCESS_FULL || !$data['hide_when_restricted'])
            && check_display_condition($index, $data, $dependencies, false, $ref, use_submitted_values: false)
        ) {
            $reason = trim((string) $data['value']);
            break;
        }
    }
    ?>
    <button type="button" class="sensitive-image-reveal" onclick="
        const preview = this.parentElement;
        const link = preview.querySelector('.resource-document-preview, .preview-image-toolbar [data-lightbox]');
        if (link) {
            link.click();
        } else {
            preview.querySelector(':scope > img').style.removeProperty('filter');
            this.remove();
        }
    ">
        <span><?php echo escape(trim($reason . ' ' . $lang['sensitive_images_show'])); ?></span>
    </button>
    <?php
    $blur += 16;
    return "filter: blur({$blur}px);";
}
