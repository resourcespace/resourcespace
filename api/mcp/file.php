<?php

$params = $_GET;
$_GET = $_POST = $_COOKIE = $_REQUEST = [];
require __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/include/api_bindings.php';
mcp_check_origin();
mcp_authenticate();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    mcp_json(['error' => 'Method not allowed.'], 405);
}
$ref = filter_var($params['ref'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$alt = filter_var($params['alternative'] ?? -1, FILTER_VALIDATE_INT);
if (!$ref || $alt === false || ($alt !== -1 && $alt < 1)) {
    mcp_json(['error' => 'Invalid file reference.'], 400);
}
try {
    if (isset($params['preview'])) {
        $page = filter_var($params['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2500]]);
        if (!in_array($params['preview'], ['thumbnail', 'screen', 'large'], true) || !$page || $alt !== -1) {
            mcp_json(['error' => 'Invalid preview.'], 400);
        }
        $image = mcp_preview_image(mcp_visible_resource($ref), $params['preview'] !== 'thumbnail', $page, $params['preview'] === 'large');
        if (!$image) {
            mcp_json(['error' => 'Preview unavailable.'], 404);
        }
        header('Content-Type: ' . $image['mimeType']);
        header('X-Content-Type-Options: nosniff');
        echo base64_decode($image['data']);
        exit;
    }
    if (isset($params['rendition'])) {
        if ($params['rendition'] !== 'media' || $alt !== -1) {
            mcp_json(['error' => 'Invalid rendition.'], 400);
        }
        $GLOBALS['pagename'] = 'download';
        foreach ($GLOBALS['plugins'] as $plugin) {
            register_plugin($plugin);
        }
        $media = mcp_downloadable_media_preview(mcp_visible_resource($ref));
        if ($media === null) {
            mcp_json(['error' => 'Preview unavailable.'], 404);
        }
        $_GET = $_REQUEST = ['ref' => (string) $ref, 'alternative' => '-1'] + $media;
        define('RS_MCP_DOWNLOAD', true);
    } else {
        mcp_prepare_download($ref, $alt);
    }
} catch (DomainException $error) {
    mcp_json(['error' => $error->getMessage()], 403);
}
require dirname(__DIR__, 2) . '/pages/download.php';
