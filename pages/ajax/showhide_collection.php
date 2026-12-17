<?php

include "../../include/boot.php";
include "../../include/authenticate.php";

enforcePostRequest(true);
$action = getval('action', '');
if (!in_array($action, ['showcollection', 'hidecollection'], true)) {
    http_response_code(400);
    exit(escape($lang['error_invalid_input']));
}

$show = $action === 'showcollection';
if (!show_hide_collection(getval('collection', ''), $show)) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

exit($show ? 'UNHIDDEN' : 'HIDDEN');
