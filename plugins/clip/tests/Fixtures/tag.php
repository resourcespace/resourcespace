<?php

declare(strict_types=1);

$status = (int) ($_GET['status'] ?? 0);
if (
    PHP_SAPI !== 'cli-server' || getenv('RS_TEST_MODE') !== '1' || $_SERVER['REQUEST_METHOD'] !== 'POST'
    || !in_array($status, [403, 502, 200], true)
) {
    http_response_code(404);
    exit;
}
http_response_code($status);
header('Content-Type: application/json');
echo json_encode(['detail' => 'No suggestions available']);
