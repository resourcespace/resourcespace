<?php

include_once __DIR__ . "/../../include/boot.php";

// Featured collection node to load images for.
$node = (int) getval("node", 0, false, 'is_positive_int_loose');
$is_smart = (int) getval("smart", 0, true) === 1;
$k = trim(getval("k", ""));
$shared = $node > 0 && !$is_smart && $k !== "" && check_access_key_collection($node, $k);

if (!$shared) {
    $k = "";
    include_once __DIR__ . "/../../include/authenticate.php";
}

if ($node <= 0) {
    exit();
}

// Build the minimal featured collection data required by the shared rendering functions.
if ($is_smart) {
    $fc = [
        "ref" => $node,
        "parent" => 0,
        "thumbnail_selection_method" => $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["most_popular_image"],
    ];
} else {
    $fc = get_collection($node);

    if (
        $fc === false
        || ($shared && ($fc["type"] != COLLECTION_TYPE_FEATURED || !featured_collection_check_access_control($node)))
    ) {
        exit();
    }
    $fc["has_resources"] = (bool) ps_value(
        "SELECT EXISTS(
            SELECT 1
            FROM collection_resource
            WHERE collection = ?
        ) AS value",
        ["i", $node],
        0
    );
}

// Serve previews through download.php so resource permissions and watermarking apply.
$hide_real_filepath = true;
$images = get_featured_collection_tile_images($fc, $is_smart);

if ($shared) {
    foreach ($images as $index => $image) {
        if (!check_access_key($image["ref"], $k, false)) {
            unset($images[$index]);
        } else {    
            unset($images[$index]["blurhash"]);
        }
    }
    $images = array_values($images);
}

echo generate_featured_collection_image_html($images, $fc);
