<?php

declare(strict_types=1);

require '../../../include/boot.php';
require '../../../include/authenticate.php';
require_once __DIR__ . '/../include/bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
enforcePostRequest(true);
if (!resourcebot_allowed()) {
    http_response_code(403);
    exit('{}');
}
try {
    $turn = $_POST['turn'] ?? null;
    echo json_encode(resourcebot_request(is_string($turn) ? $turn : ''), JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    echo '{}';
} catch (Throwable $error) {
    $reason = $error instanceof RuntimeException && in_array($error->getMessage(), [
        'authentication', 'model_access', 'forbidden', 'quota', 'rate', 'request', 'response_limit',
        'provider', 'timeout', 'connection', 'limit',
    ], true) ? $error->getMessage() : 'failure';
    debug(sprintf('ResourceBot turn failed (%s, %d, %s).', get_class($error), $error->getCode(), $reason));
    http_response_code($error->getCode() === 429 ? 429 : 502);
    echo json_encode(['error' => $reason]);
}
