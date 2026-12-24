<?php

use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\editable_source;

include __DIR__ . '/../../../include/boot.php';
include __DIR__ . '/../../../include/authenticate.php';
require_once __DIR__ . '/../include/openai_image_edit_functions.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = get_resource_view_resource($ref);
$jpg = editable_source($resource, getval('k', ''));
if ($jpg === null) {
    http_response_code(403);
    exit;
}

$image = imagecreatefromstring(file_get_contents($jpg));
if ($image === false) {
    http_response_code(422);
    exit(escape($lang['openai_image_edit_error_invalid_image']));
}
$source_width = imagesx($image);
$source_height = imagesy($image);
$scale = 1024 / max($source_width, $source_height);
$png = imagecreatetruecolor(max(1, (int) ($source_width * $scale)), max(1, (int) ($source_height * $scale)));
imagecopyresampled($png, $image, 0, 0, 0, 0, imagesx($png), imagesy($png), $source_width, $source_height);

header('Content-Type: image/png');
imagepng($png);
