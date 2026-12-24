<?php

include_once __DIR__ . '/../../include/boot.php';
$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
include_once __DIR__ . '/../../include/authenticate.php';
include_once __DIR__ . '/../../include/image_processing.php';

$resource = get_resource_data($ref);
if ($resource === false) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
resource_type_config_override($resource['resource_type']);
if (
    (getval('k', '') !== '' && !internal_share_access())
    || get_resource_access($resource) == RESOURCE_ACCESS_CONFIDENTIAL
    || !get_edit_access($ref, $resource['archive'], $resource)
    || !can_upload_preview_image($ref)
    || resource_file_readonly($ref)
) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
if ($resource['lock_user'] > 0 && $resource['lock_user'] != $userref) {
    http_response_code(403);
    exit(escape(get_resource_lock_message($resource['lock_user'])));
}

if (overquota()) {
    http_response_code(403);
    exit(escape($lang['overquota']));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    enforcePostRequest(true);
    if (getval('processupload', '') === 'true') {
        $success = upload_staged_preview(
            $ref,
            getval('file_name', ''),
            getval('upload_temp_id', ''),
            getval('file_size', '')
        );
        header('Content-Type: application/json');
        exit(json_encode(['status' => $success, 'message' => $success ? '' : $lang['upload_error_unknown']]));
    }
    if (
        isset($_FILES['userfile']) && $_FILES['userfile']['error'] === UPLOAD_ERR_OK
        && upload_preview($ref)
    ) {
        header('Content-Type: application/json');
        exit(json_encode(['resourceImagePanelComplete' => true]));
    }
    $error = $lang['upload_error_unknown'];
}
$config = get_resource_preview_uploader_config($ref);
?>
<div class="resource-image-upload">
    <h2 class="single-resource-section-heading"><?php echo escape($lang['uploadpreview']); ?></h2>
    <?php if ($error !== '') { ?>
        <p role="alert"><?php echo escape($error); ?></p>
    <?php } ?>
    <?php if ($config !== []) { ?>
        <div data-resource-content-uploader="<?php echo escape(json_encode($config)); ?>">
            <div data-resource-upload-dashboard></div>
        </div>
    <?php } else {
        render_resource_preview_upload_form(generateURL(
            $baseurl_short . 'pages/view/upload_preview.php',
            resource_view_context(),
            ['ref' => $ref]
        ));
    } ?>
</div>
