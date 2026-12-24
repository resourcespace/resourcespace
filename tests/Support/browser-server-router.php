<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || getenv('RS_TEST_MODE') !== '1') {
    return false;
}

// Skip the browser challenge before boot.php loads the test configuration.
$disable_browser_check = true;
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
// Mount the slideshow at a subdirectory as well as the server root for URL resolution tests.
if (in_array($path, ['/rs/pages/embedslideshow/viewer.php', '/rs/plugins/embedslideshow/pages/viewer.php'], true)) {
    chdir(dirname(__DIR__, 2) . dirname(substr($path, 3)));
    require 'viewer.php';
    return true;
}
if (is_string($path) && preg_match('~^/rs/((?:lib|css|js)/[a-zA-Z0-9_./-]+|pages/download\.php)$~D', $path, $matches)) {
    header('Location: /' . $matches[1] . '?' . ($_SERVER['QUERY_STRING'] ?? ''), true, 307);
    exit;
}

if ($path === '/__rs_test_dynamic.html') {
    header('Content-Disposition: attachment; filename="asset.jpg"');
    readfile(__DIR__ . '/../Fixtures/Files/Images/image_1.jpg');
    exit;
}

// Simulate a service failure only after both parts of an image edit have arrived.
if ($path === '/__rs_test_image_edit') {
    $received = ($_FILES['image']['error'] ?? null) === UPLOAD_ERR_OK
        && ($_FILES['mask']['error'] ?? null) === UPLOAD_ERR_OK;
    http_response_code($received ? 503 : 400);
    exit;
}

if (is_string($path) && str_starts_with($path, '/iiif/')) {
    chdir(dirname(__DIR__, 2) . '/api/iiif');
    require 'handler.php';
    return true;
}

// Deterministic local redirect for HTTP client tests, with no caller-controlled destination.
if ($path === '/__rs_test_redirect') {
    header('Location: /gfx/ajax-loader.gif', true, 302);
    exit;
}

// Other application and asset requests retain the built-in server's normal handling.
if ($path !== '/__rs_browser_ready') {
    return false;
}

$token = getenv('RS_BROWSER_SERVER_TOKEN');
if ($token === false || $token === '') {
    http_response_code(503);
    return;
}

error_log('Browser server readiness probe accessed');

header('Content-Type: text/plain');
header('Cache-Control: no-store');
echo $token;
