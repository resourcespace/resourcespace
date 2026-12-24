<?php

include_once __DIR__ . '/../../include/boot.php';
include_once __DIR__ . '/../../include/authenticate.php';
include_once __DIR__ . '/../../include/comment_functions.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$collection_mode = getval('collection_mode', '') !== '';
if ($collection_mode) {
    $can_read_comments = comment_target_readable($ref, true);
} else {
    $resource = get_resource_view_resource($ref);
    $can_read_comments = resource_comments_available($resource);
}
if (!$can_read_comments) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' || resource_comment_request_has_action()) {
    enforcePostRequest(true);
    if (empty($username) || (!$collection_mode && !resource_comment_request_is_valid($ref))) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    comments_submit($ref, $collection_mode);
}

comments_show($ref, $collection_mode);
