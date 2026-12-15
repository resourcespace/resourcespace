<?php

include "../../include/boot.php";

// Legacy polls send a numeric user ID. Authentication treats the same query key as a session token.
$job_user = $_GET['user'] ?? null;
unset($_GET['user']);
include "../../include/authenticate.php";

$uniqid = getval('id', '');
if (
    $uniqid === ''
    || ($job_user !== null && (!is_positive_int_loose($job_user) || (int) $job_user !== (int) $userref))
) {
    http_response_code(403);
    exit;
}

// Match get_temp_dir() naming without creating a job directory for a poll.
$usertempdir = get_temp_dir() . '/' . md5("rs_{$userref}_{$uniqid}");
$progress_file = $usertempdir . '/progress_file.txt';
$content = is_file($progress_file) ? file_get_contents($progress_file) : '';

if ($content == "") {
    echo escape($lang['preparingzip']);
} elseif ($content == "zipping") {
    $files = scandir($usertempdir);
    echo "Zipping ";
    foreach ($files as $file) {
        if (strpos($file, ".zip") !== false) {
            echo formatfilesize(filesize($usertempdir . "/" . $file));
        }
    }
} elseif ($content == "nothing_to_download") {
    echo 'nothing_to_download';
} else {
    ob_start();
    echo $content;
    ob_flush();
    exit();
} // echo whatever the script has placed here.
