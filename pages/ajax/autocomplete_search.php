<?php

include "../../include/boot.php";
include "../../include/authenticate.php";

header('Content-Type: application/json; charset=UTF-8');
$term = getval('term', '');
$ref = getval('fieldref', '');
$types = getval('restypes', '');
$words = explode(' ', $term);
$last = array_pop($words);
$previous = implode(' ', $words);
$keywords = get_suggested_keywords($last, $ref, $previous, $types);
echo json_encode(array_map(
    static fn(string $word): string => $previous === '' ? $word : $previous . ' ' . $word,
    $keywords
));
