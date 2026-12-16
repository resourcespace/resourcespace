<?php
include '../../include/boot.php';
include '../../include/authenticate.php';

if (!checkperm('ex')) {
    http_response_code(403);
    exit('Permission denied!');
}

// The legacy page used an unfiltered share query and direct delete helpers.
redirect('pages/manage_external_shares.php');
