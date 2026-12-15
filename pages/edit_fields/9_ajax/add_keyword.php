<?php

include __DIR__ . '/../../../include/boot.php';

$k = getval('k', '');
$upload_collection = upload_share_active();
if ($k == "" || !check_access_key_collection($upload_collection, $k)) {
    include __DIR__ . '/../../../include/authenticate.php';
}

$field = (int) getval('field', 0, false, 'is_positive_int_loose');
$resource = (int) getval('resource', 0, false, 'is_int_loose');
$keyword = getval('keyword', '', false, 'is_string');
$result  = array();

if (!enforcePostRequest(getval('ajax', false))) {
    exit;
}
if (!isValidCSRFToken(getval($CSRF_token_identifier, ''), $usersession ?? null)) {
    http_response_code(403);
    exit($lang['error-permissiondenied']);
}

$field_data = get_resource_type_field($field);
$resource_data = get_resource_data($resource);
if (
    !can_create_dynamic_keyword_node($field)
    || !$resource_data
    || ($resource <= 0 && $resource !== -(int) $userref)
    || !get_edit_access($resource, $resource_data['archive'], $resource_data)
    || (
        !$field_data['global']
        && !in_array(
            (int) $resource_data['resource_type'],
            array_map('intval', explode(',', $field_data['resource_types'] ?? '')),
            true
        )
    )
) {
    http_response_code(403);
    exit($lang['error-permissiondenied']);
}

// Add node and return to jQuery autocomplete the new node ID
$new_node_id = set_node(null, $field, $keyword, null, null);

if (false !== $new_node_id && is_numeric($new_node_id)) {
    $result['new_node_id'] = $new_node_id;
    clear_query_cache("schema");
}

header('Content-Type: application/json');
echo json_encode($result);
exit();
