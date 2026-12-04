<?php

require __DIR__ . '/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    mcp_json(['error' => 'invalid_request'], 405);
}
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/x-www-form-urlencoded') {
    mcp_json(['error' => 'invalid_request'], 415);
}
mcp_exchange_token($_POST);
