<?php

include_once __DIR__ . "/../../../include/boot.php";
include_once __DIR__ . "/../../../include/authenticate.php";

if (!in_array('consentmanager', $plugins, true)) {
    http_response_code(404);
    exit;
}

$ref = filter_var(getval('ref', ''), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$resource = getval('resource', '');
$resource = $resource === '' ? null : filter_var($resource, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$filename = $ref === false || $resource === false ? null : consentmanager_download_filename($ref, $resource);
if ($filename === null || $filename === '') {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
$file_path = get_consent_file_path($ref);

// Get the file extension (convert to lowercase for case-insensitive comparison)
$file_extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

header('X-Content-Type-Options: nosniff');

if (array_key_exists($file_extension, INLINE_VIEWABLE_TYPES)) {
    // Set the Content-Type header for inline viewing
    header('Content-Type: ' . INLINE_VIEWABLE_TYPES[$file_extension]);
    // Set the Content-Disposition header to inline
    header('Content-Disposition: inline; filename="' . $filename  . '"');
    // Set Content-Length for better browser handling
    header('Content-Length: ' . filesize($file_path));
    // Prevent caching
    header('Cache-Control: public, must-revalidate, max-age=0');
    header('Pragma: public');
    header('Expires: Sat, 26 Jul 1997 05:00:00 GMT'); // A date in the past
    readfile($file_path);
    exit;
} else {
    // For other file types, force download (your original behavior)
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($file_path));
    readfile($file_path);
    exit; // Important to stop further script execution
}
