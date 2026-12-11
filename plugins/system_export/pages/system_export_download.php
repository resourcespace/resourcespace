<?php

require_once dirname(__DIR__, 3) . '/include/boot.php';
require_once dirname(__DIR__, 3) . '/include/authenticate.php';
require_once dirname(__DIR__) . '/include/system_export_functions.php';

if (!system_export_allowed()) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
if (!enforcePostRequest(false)) {
    exit;
}

$folder = $_POST['export_folder'] ?? null;
$mode = $_POST['export_mode'] ?? ($folder !== null ? 'folder' : '');
if (!in_array($mode, ['whole', 'root', 'folder', 'database'], true)
    || ($mode === 'folder' && (!is_string($folder) || $folder === ''))
) {
    http_response_code(400);
    exit(escape($lang['error_invalid_input']));
}

system_export_download($mode, $folder ?? '');
