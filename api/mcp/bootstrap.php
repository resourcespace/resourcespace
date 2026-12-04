<?php

// The API authenticates bearer tokens. Only the separate consent page uses browser cookies.
$suppress_headers = true;
$disable_browser_check = true;
require_once dirname(__DIR__, 2) . '/include/boot.php';
require_once dirname(__DIR__, 2) . '/include/api_functions.php';
require_once dirname(__DIR__, 2) . '/include/user_api_session_functions.php';
require_once dirname(__DIR__, 2) . '/include/mcp_functions.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
if (!$enable_remote_apis || !mcp_secure_url($baseurl)) {
    http_response_code(404);
    exit;
}
