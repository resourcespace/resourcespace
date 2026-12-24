<?php

// Use the shared transform operations with the single resource editor layout.
$resource_image_panel = true;
include __DIR__ . '/../../include/transform/crop_processing.php';
$start_image_crop = ($start_image_crop ?? false) && !$cropperestricted && trim($manage_slideshow_action) === '';
?>
<div class="resource-image-edit">
    <h2 class="single-resource-section-heading" data-image-edit-heading><?php
        echo escape(resource_image_edit_label($resource, $resource_image_mime));
    ?></h2>
    <?php include __DIR__ . '/../../include/transform/crop_controls.php'; ?>
</div>
