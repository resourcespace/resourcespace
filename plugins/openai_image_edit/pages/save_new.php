<?php

use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\can_save_new;
use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\editable_source;
use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\process_encoded_file;

include "../../../include/boot.php";
include "../../../include/authenticate.php";
include_once "../../../include/image_processing.php";
include_once '../../../include/ajax_functions.php';
include_once '../include/openai_image_edit_functions.php';

header('Content-Type: application/json');

if (!enforcePostRequest(false)) {
    ajax_send_response(405, ajax_response_fail(ajax_build_message(text('error-method-not_allowed'))));
}

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = $ref > 0 ? get_resource_data($ref) : false;
if ($resource === false) {
    ajax_send_response(404, ajax_response_fail(ajax_build_message(text('resourcenotfound'))));
}
resource_type_config_override($resource['resource_type']);
if (editable_source($resource, getval('k', '')) === null) {
    ajax_send_response(403, ajax_response_fail(ajax_build_message(text('error-permissiondenied'))));
}

$target_type = 1;
resource_type_config_override($target_type);
$target_status = get_default_archive_state();
if (!can_save_new($ref, $target_type, $target_status)) {
    ajax_send_response(403, ajax_response_fail(ajax_build_message(text('error-permissiondenied'))));
}

$process_encoded_file = process_encoded_file(getval('imageData', ''), getval('imageType', ''));
if ($process_encoded_file['status'] !== 'success') {
    ajax_send_response($process_encoded_file['code'], array_diff_key($process_encoded_file, ['code' => null]));
}

$processed_tmp_file = new SplFileInfo($process_encoded_file['data']['file_path']);
$extension = $processed_tmp_file->getExtension();

$resource = create_resource($target_type, $target_status, -1, "OpenAI", $extension);
if ($resource === false) {
    ajax_send_response(200, ajax_response_fail(ajax_build_message(text('error_fail_save'))));
}

$process_file_upload = process_file_upload(
    $processed_tmp_file,
    new SplFileInfo(get_resource_path($resource, true, '', true, $extension)),
    ['allow_extensions' => ['jpg', 'png', 'webp']]
);
if (!$process_file_upload['success']) {
    ajax_send_response(
        403,
        ajax_response_fail(ajax_build_message($process_file_upload['error']->i18n($GLOBALS['lang'])))
    );
}

create_previews($resource,false,$extension);

ajax_send_response(200, ajax_response_ok(['resource' => $resource]));
