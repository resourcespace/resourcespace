<?php

include_once __DIR__ . '/../../include/boot.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
require_resource_view($ref, getval('tab', 'info'), true);

include_once __DIR__ . '/../../include/authenticate.php';
$resource = get_resource_view_resource($ref);
if (!resource_view_can_share($resource)) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
$share_drawer = true;
$email_available = $email_sharing && !is_anonymous_user();
if (getval('save', '') !== '') {
    if (!$email_available) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    foreach (['generateurl', 'editexternalurl', 'deleteaccess', 'remove_user', 'deleteusercustomaccess'] as $action) {
        if (getval($action, '') !== '') {
            http_response_code(400);
            exit(escape($lang['error_invalid_input']));
        }
    }
    enforcePostRequest(true);
}

// Render each form in its standalone plugin context before composing the drawer.
if ($email_available) {
    $pagename = 'resource_email';
    foreach ($plugins as $plugin) {
        register_plugin($plugin);
    }
    ob_start();
    require __DIR__ . '/../resource_email.php';
    $share_email_html = ob_get_clean();
}
$pagename = 'resource_share';
foreach ($plugins as $plugin) {
    register_plugin($plugin);
}
require __DIR__ . '/../resource_share.php';
