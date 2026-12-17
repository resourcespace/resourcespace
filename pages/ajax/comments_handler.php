<?php

include "../../include/boot.php";

include "../../include/authenticate.php";
include "../../include/comment_functions.php";

$ref = (int) getval('ref', 0, true);
$collection_mode = getval('collection_mode', '') !== '';
if (!comment_target_readable($ref, $collection_mode)) {
    http_response_code(403);
    exit;
}

if (!empty($username) && $_SERVER['REQUEST_METHOD'] === 'POST' && enforcePostRequest(false)) {
    comments_submit($ref, $collection_mode);
}

comments_show($ref, $collection_mode);
