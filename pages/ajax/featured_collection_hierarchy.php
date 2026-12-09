<?php

include_once '../../include/boot.php';
include '../../include/authenticate.php';
include_once '../../include/ajax_functions.php';

if (!$enable_themes || getval('k', '') !== '') {
    ajax_send_response(403, ajax_response_fail(ajax_build_message($lang['error-permissiondenied'])));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    enforcePostRequest(true);
    $open = getval('open', '');
    if (!in_array($open, ['0', '1'], true) || !featured_collection_hierarchy_has_user_preference()) {
        ajax_send_response(400, ajax_response_fail(ajax_build_message($lang['featured-hierarchy-error'])));
    }
    if (!set_featured_collection_hierarchy_open($open === '1')) {
        ajax_send_response(500, ajax_response_fail(ajax_build_message($lang['featured-hierarchy-error'])));
    }
    ajax_send_response(200, ajax_response_ok_no_data());
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    ajax_send_response(405, ajax_response_fail(ajax_build_message($lang['error-method-not_allowed'])));
}

ajax_send_response(200, ajax_response_ok(featured_collection_hierarchy_links()));
