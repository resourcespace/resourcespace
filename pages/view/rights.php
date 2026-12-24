<?php

include_once __DIR__ . '/../../include/boot.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
require_resource_view($ref, 'rights', getval('share', '') === '1');

$k = getval('k', '');
if ($k === '' || !check_access_key($ref, $k)) {
    include_once __DIR__ . '/../../include/authenticate.php';
}
$resource = get_resource_view_resource($ref, 'rights');
if (!in_array('rights', get_resource_view_tabs(), true)) {
    http_response_code(404);
    exit(escape($lang['error-pageload']));
}
render_resource_view_rights($resource);
