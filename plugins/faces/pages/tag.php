<?php

include_once __DIR__ . '/../../../include/boot.php';
include_once __DIR__ . '/../../../include/authenticate.php';
require_once __DIR__ . '/../include/faces_functions.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = get_resource_view_resource($ref);
if (!faces_edit_tool_available($resource, $k)) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
if (getval('resource_image_panel', '') === 'faces') {
    $params = ['ref' => $ref, 'embedded' => 'true'];
    ?>
    <div class="resource-annotation-preview" data-resource-image-preview>
        <iframe title="<?php echo escape($lang['annotate_annotations_label']); ?>"
            src="<?php echo escape(generateURL($baseurl_short . 'pages/view/annotations.php', $params)); ?>"></iframe>
    </div>
    <iframe title="<?php echo escape($lang['faces-detected-faces']); ?>"
        src="<?php echo escape(generateURL($baseurl_short . 'plugins/faces/pages/tag.php', $params)); ?>"></iframe>
    <?php
    exit();
}

$edit_autosave = true;
include __DIR__ . '/../../../include/header.php';
require_once __DIR__ . '/../hooks/view.php';
?>
<div class="resource-face-controls"
    <?php echo getval('embedded', '') === 'true' ? 'data-resource-tool-embedded' : ''; ?>>
    <?php HookFacesViewCustompanels(); ?>
</div>
<?php include __DIR__ . '/../../../include/footer.php';
