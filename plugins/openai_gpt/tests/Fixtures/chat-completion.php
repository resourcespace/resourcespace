<?php

declare(strict_types=1);

// Validate the application request before returning a deterministic provider result.
if (PHP_SAPI !== 'cli-server' || getenv('RS_TEST_MODE') !== '1' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(404);
    return;
}

$data = json_decode(file_get_contents('php://input'), true, flags: JSON_THROW_ON_ERROR);
$message = end($data['messages']);
$content = $message['content'] ?? null;
header('Content-Type: application/json');
if ($message['role'] !== 'user' || $data['model'] !== 'test-catalogue') {
    http_response_code(400);
    return;
}
if ($content === 'Suggest index terms: Brass printing plates from the archive.') {
    $result = 'brass, printing, archive';
    $tokens = 11;
} elseif (is_array($content) && $content[0]['text'] === 'Describe the preview in twenty words.') {
    $image = $content[1]['image_url']['url'] ?? '';
    $parts = explode(',', $image, 2);
    $jpeg = ($parts[0] ?? '') === 'data:image/jpeg;base64' ? base64_decode(trim($parts[1] ?? ''), true) : false;
    if (!$jpeg || !str_starts_with($jpeg, "\xFF\xD8") || getimagesizefromstring($jpeg)[2] !== IMAGETYPE_JPEG) {
        http_response_code(400);
        return;
    }
    $result = 'A photograph in the archive.';
    $tokens = 17;
} else {
    http_response_code(422);
    return;
}
echo json_encode(['choices' => [['message' => ['content' => $result]]], 'usage' => ['total_tokens' => $tokens]]);
