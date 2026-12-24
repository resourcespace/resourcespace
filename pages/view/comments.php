<?php

include_once __DIR__ . '/../../include/boot.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
require_resource_view($ref, getval('tab', 'info'), false, true);

$k = getval('k', '');
if ($k === '' || !check_access_key($ref, $k)) {
    include_once __DIR__ . '/../../include/authenticate.php';
}
include_once __DIR__ . '/../../include/comment_functions.php';

$resource = get_resource_view_resource($ref);
if (!resource_comments_available($resource)) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
render_resource_comments($resource);
