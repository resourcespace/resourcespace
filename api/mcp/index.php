<?php

// No query parameters, cookies or form fields participate in bearer-authenticated calls.
$_GET = $_POST = $_REQUEST = $_COOKIE = [];
require __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/include/api_bindings.php';

mcp_check_origin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    mcp_authenticate();
    header('Allow: POST');
    http_response_code(405);
    exit;
}
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    mcp_rpc_error(null, -32600, 'Expected application/json.', 415);
}
$wire = file_get_contents('php://input', false, null, 0, 65537);
if ($wire === false || strlen($wire) > 65536) {
    mcp_rpc_error(null, -32600, 'Request too large.', 413);
}
$request = json_decode($wire, false, 32);
if (json_last_error() !== JSON_ERROR_NONE) {
    mcp_rpc_error(null, -32700, 'Invalid JSON.', 400);
}
if (!is_object($request) || ($request->jsonrpc ?? null) !== '2.0' || !is_string($request->method ?? null)) {
    mcp_rpc_error(null, -32600, 'Invalid request.', 400);
}
$versions = ['2025-11-25', '2025-06-18', '2025-03-26'];
if (isset($_SERVER['HTTP_MCP_PROTOCOL_VERSION']) && !in_array($_SERVER['HTTP_MCP_PROTOCOL_VERSION'], $versions, true)) {
    mcp_rpc_error(null, -32600, 'Unsupported protocol version.', 400);
}
if (!property_exists($request, 'id')) {
    if (!str_starts_with($request->method, 'notifications/')) {
        mcp_rpc_error(null, -32600, 'Expected a request ID.', 400);
    }
    http_response_code(202);
    exit;
}
$id = $request->id;
if (!is_string($id) && !is_int($id)) {
    mcp_rpc_error(null, -32600, 'Invalid request ID.', 400);
}
switch ($request->method) {
    case 'initialize':
        if (!is_string($request->params->protocolVersion ?? null)) {
            mcp_rpc_error($id, -32602, 'Expected protocolVersion.');
        }
        $result = [
            'protocolVersion' => in_array($request->params->protocolVersion, $versions, true)
                ? $request->params->protocolVersion : $versions[0],
            'capabilities' => ['tools' => (object) [], 'resources' => (object) []],
            'serverInfo' => ['name' => 'ResourceSpace', 'version' => $productversion],
        ];
        if ($result['protocolVersion'] === '2025-11-25') {
            $result['serverInfo']['icons'] = [['src' => get_favicon_url()]];
        }
        break;
    case 'ping':
        $result = (object) [];
        break;
    case 'resources/templates/list':
        $result = ['resourceTemplates' => []];
        break;
    case 'resources/list':
        $result = ['resources' => [[
            'uri' => MCP_GALLERY_URI, 'name' => 'ResourceSpace gallery', 'mimeType' => 'text/html;profile=mcp-app',
        ]]];
        break;
    case 'resources/read':
        if (($request->params->uri ?? null) !== MCP_GALLERY_URI) {
            mcp_rpc_error($id, -32002, 'Unknown resource.');
        }
        $result = ['contents' => [[
            'uri' => MCP_GALLERY_URI, 'mimeType' => 'text/html;profile=mcp-app',
            'text' => file_get_contents(__DIR__ . '/gallery.html'),
        ]]];
        break;
    case 'tools/list':
        $result = ['tools' => array_values(mcp_tools())];
        break;
    case 'tools/call':
        mcp_authenticate($id);
        $name = $request->params->name ?? null;
        $tool = is_string($name) ? (mcp_tools()[$name] ?? null) : null;
        if (!$tool) {
            mcp_rpc_error($id, -32602, 'Unknown tool.');
        }
        $arguments = $request->params->arguments ?? null;
        if (!is_object($arguments) || !mcp_valid_arguments($tool['inputSchema'], (array) $arguments)) {
            mcp_tool_error($id, 'Check argument names, types and limits in tools/list.', 'invalid_arguments');
        }
        log_api_request($username, $name);
        try {
            if ($name === 'download_resource') {
                mcp_prepare_download($arguments->ref, $arguments->alternative ?? -1);
                define('RS_MCP_RPC_ID', $id);
                define('RS_MCP_ATTACHMENT', isset($arguments->delivery));
                require dirname(__DIR__, 2) . '/pages/download.php';
                exit;
            }
            if ($name === 'search_resources') {
                $result = mcp_search((array) $arguments);
            } elseif ($name === 'get_resource') {
                $result = mcp_result(mcp_get_resource($arguments->ref, $arguments->offset ?? 0, $arguments->limit ?? null, $arguments->metadata_fields ?? null));
                if (isset($arguments->preview)) {
                    $image = mcp_preview_image(mcp_visible_resource($arguments->ref), true);
                    $result['content'][] = $image ?? ['type' => 'text', 'text' => 'Preview unavailable.'];
                }
            } else {
                $result = mcp_read_tool($name, (array) $arguments);
            }
        } catch (DomainException $error) {
            mcp_tool_error($id, $error->getMessage());
        }
        break;
    default:
        mcp_rpc_error($id, -32601, 'Unknown method.');
}
mcp_json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
