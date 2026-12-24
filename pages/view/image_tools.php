<?php

include_once __DIR__ . '/../../include/boot.php';
include_once __DIR__ . '/../../include/authenticate.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = get_resource_view_resource($ref);
$mime = resource_image_toolbar_mime($resource);
$tools = resource_image_edit_tools($resource, ['ref' => $ref] + resource_view_context(), $mime);
if ($tools === []) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

if (getval('resource_image_panel', '') !== 'edit') {
    redirect(reset($tools)['page']);
}
?>
<div class="resource-image-edit">
    <h2 class="single-resource-section-heading"><?php
        echo escape(resource_image_edit_label($resource, $mime));
    ?></h2>
    <div id="imagetool-toolbar" data-resource-image-tools data-open-first-tool>
        <table role="presentation">
            <?php foreach ($tools as $tool) { ?>
                <tr class="toolbar-icon"><td><?php render_resource_image_edit_tool($tool); ?></td></tr>
            <?php } ?>
        </table>
    </div>
</div>
