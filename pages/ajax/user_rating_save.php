<?php

include_once __DIR__ . '/../../include/boot.php';
include_once __DIR__ . '/../../include/authenticate.php';
require_once __DIR__ . '/../../include/ajax_functions.php';

enforcePostRequest(true);

$ref = (int) getval('ref', 0, false, is_positive_int_loose(...));
$resource = get_resource_view_resource($ref, 'info');
$rating = getval('rating', '');
if (!resource_view_can_rate() || !save_current_user_rating($ref, $rating)) {
    ajax_send_response(403, ajax_response_fail(ajax_build_message($lang['error-permissiondenied'])));
}

$resource = get_resource_data($ref, false);
ajax_send_response(200, ajax_response_ok(resource_view_rating_summary($resource) + [
    'message' => $lang[$rating === '0' ? 'ratingremoved' : 'ratingthankyou'],
]));
