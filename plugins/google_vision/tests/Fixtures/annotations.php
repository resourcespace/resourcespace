<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || getenv('RS_TEST_MODE') !== '1' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(404);
    return;
}

$data = json_decode(file_get_contents('php://input'), true, flags: JSON_THROW_ON_ERROR);
$request = $data['requests'][0] ?? [];
$image = base64_decode($request['image']['content'] ?? '', true);
$features = array_unique(array_column($request['features'] ?? [], 'type'));
sort($features);
header('Content-Type: application/json');
if (
    $features !== ['FACE_DETECTION', 'LABEL_DETECTION']
    || !is_string($image)
    || !str_starts_with($image, "\xFF\xD8")
    || (getimagesizefromstring($image)[2] ?? null) !== IMAGETYPE_JPEG
) {
    http_response_code(422);
    echo json_encode(['error' => ['code' => 422, 'message' => 'Expected a JPEG, label detection and face detection.']]);
    return;
}

echo json_encode(['responses' => [[
    'labelAnnotations' => [['description' => 'catalogue'], ['description' => 'shelf']],
    'faceAnnotations' => [['fdBoundingPoly' => ['vertices' => [['x' => 11, 'y' => 22], ['x' => 33, 'y' => 44]]]]],
]]]);
