<?php

include "../../include/boot.php";
include "../../include/authenticate.php";

$order_by = getval("order_by", '');
$sort = getval("sort", "DESC");
$search = getval("search", "");
$restypes = getval('restypes', '');
$archive = getval('archive', '');
$daylimit = getval('daylimit', '');
$offset = getval('offset', '');
$collection = getval('collection', '');
$resources_count = getval('resources_count', '');

if ($collection !== '' && (!is_int_loose($collection) || !collection_readable($collection, true))) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
$collection_data = get_collection($collection);

render_actions($collection_data, true, false, $collection);
