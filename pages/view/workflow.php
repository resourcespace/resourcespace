<?php

include_once __DIR__ . '/../../include/boot.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
require_resource_view($ref, 'workflow', getval('share', '') === '1');

$k = getval('k', '');
if ($k === '' || !check_access_key($ref, $k)) {
    include_once __DIR__ . '/../../include/authenticate.php';
}

$resource = get_resource_view_resource($ref, 'workflow');

// The original action forms ran under pages/view.php, including page-specific plugin hooks.
$pagename = 'view';
foreach ($plugins as $plugin) {
    register_plugin($plugin);
}
render_resource_workflow_tab($resource, rse_workflow_get_actions());
