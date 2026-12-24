<?php

/*
 * API v2 : Bindings to built in functions
 *
 * Montala Limited, July 2016
 *
 * This allows us to exclude certain parameters for security reasons (such as $use_permissions) and also to
 * map to more API-appropriate parameters and output if necessary.
 *
 * For documentation please see: http://www.resourcespace.com/knowledge-base/api/
 *
 */

function api_do_search(
    $search,
    $restypes = "",
    $order_by = "relevance",
    $archive = 0,
    $fetchrows = -1,
    $sort = "desc",
    $offset = 0,
    bool $exclude_confidential_overrides = false
) {
    $offset = (int) $offset;

    // Parse fetchrows
    $fetchrows = array_map('intval', explode(',', trim($fetchrows, ' []')));
    $structured_fetchrows = count($fetchrows) === 2;
    if (!$structured_fetchrows) {
        $fetch = array_pop($fetchrows);
        $fetchrows = $fetch > 0 ? $fetch : -1;
        if ($offset > 0 && $fetchrows != -1) {
            $fetchrows = $fetchrows + $offset;
        }
    }

    $no_results = $structured_fetchrows ? ['total' => 0, 'data' => []] : [];

    if (!checkperm('s')) {
        return $no_results;
    }

    # Note the subset of the available parameters. We definitely don't want to allow override of permissions or filters.
    $results = do_search(
        $search,
        $restypes,
        $order_by,
        $archive,
        $fetchrows,
        $sort,
        exclude_confidential_overrides: $exclude_confidential_overrides
    );
    if (!is_array($results)) {
        return $no_results;
    }

    $resultcount = count($structured_fetchrows ? $results['data'] : $results);
    if ($resultcount < $offset) {
        return $no_results;
    }

    $rows = $structured_fetchrows ? $results['data'] : $results;
    $resultset = prepare_api_resource_rows(array_values(array_filter(array_slice($rows, $offset), 'is_array')));

    if ($structured_fetchrows) {
        $results['data'] = $resultset;
        return $results;
    }
    return $resultset;
}

function api_search_get_previews($search, $restypes = "", $order_by = "relevance", $archive = 0, $fetchrows = -1, $sort = "desc", $recent_search_daylimit = "", $getsizes = "", $previewext = "jpg")
{
    # Extension to search capability that also returns the URLs of preview file sizes requested using the $getsizes parameter that match the requested extension.
    if (!checkperm('s')) {
        return array();
    }
    $getsizes = explode(",", $getsizes);

    $structured = false;
    if (strpos((string)$fetchrows, ",") !== false) {
        // Convert string into array, removing square brackets if passed as array syntax in string form
        $fetchrows = explode(",", trim($fetchrows, " []"));
    }
    if (is_array($fetchrows)) {
        $structured = true;
    }
    $results = search_get_previews($search, $restypes, $order_by, $archive, $fetchrows, $sort, false, false, false, $recent_search_daylimit, false, false, false, false, false, $getsizes, $previewext);

    if (is_array($results) && isset($results["total"])) {
        $totalcount = $results["total"];
        $results = $results["data"];
        $resultcount = count($results);
    } elseif (is_array($results)) {
        $totalcount = $resultcount = count($results);
    } else {
        return $structured ? ["total" => 0, "data" => []] : [];
    }

    $results = prepare_api_resource_rows($results);
    for ($n = 0; $n < $resultcount; $n++) {
        if (is_array($results[$n])) {
            if (resource_path_requires_guard($previewext)) {
                // Add a temporary key so the file can be accessed unauthenticated
                foreach ($getsizes as $getsize) {
                    if (isset($results[$n]["url_" . $getsize])) {
                        $accesskey = generate_temp_download_key($GLOBALS["userref"], $results[$n]["ref"], $getsize);
                        if ($accesskey !== '') {
                            $results[$n]["url_" . $getsize] .= "&access_key={$accesskey}";
                        }
                    }
                }
            }
        }
    }
    return $structured ? ["total" => $totalcount, "data" => $results] : $results;
}

function api_get_resource_field_data($resource)
{
    if (!is_valid_api_resource_ref($resource)) {
        return false;
    }

    $resource = (int) $resource;
    $access = get_resource_access($resource);
    if (!in_array($access, [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true)) {
        return false;
    }

    $results = get_resource_field_data($resource);
    if (!is_array($results)) {
        return false;
    }

    $fields = [];
    foreach ($results as $field) {
        if ($access === RESOURCE_ACCESS_RESTRICTED && $field['hide_when_restricted']) {
            continue;
        }
        unset($field['nodes_values']);
        $fields[] = array_map('i18n_get_translated', $field);
    }
    return $fields;
}

function api_create_resource($resource_type, $archive = 999, $url = "", $no_exif = false, $revert = false, $autorotate = false, $metadata = "")
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $lang;
    if (!(checkperm("c") || checkperm("d")) || checkperm("XU" . $resource_type)) {
        return false;
    }

    if ($archive !== 999 && get_default_archive_state($archive) != $archive) {
        // User supplied archive state which they don't have permission to use.
        return false;
    }

    $no_exif    = filter_var($no_exif, FILTER_VALIDATE_BOOLEAN);
    $revert     = filter_var($revert, FILTER_VALIDATE_BOOLEAN);
    $autorotate = filter_var($autorotate, FILTER_VALIDATE_BOOLEAN);

    if ($url != "" && !api_validate_upload_url($url)) {
        // URL failed validation
        return false;
    }

    // Resolve IDs and short names before creating a resource or downloading a file.
    $updates = [];
    if ($metadata !== '') {
        $values = is_string($metadata) ? json_decode($metadata, true) : null;
        if (!is_array($values)) {
            return false;
        }
        $fields = get_resource_type_fields($resource_type);
        $by_ref = array_column($fields, null, 'ref');
        $by_name = array_column($fields, 'ref', 'name');
        foreach ($values as $field => $value) {
            $id = is_positive_int_loose($field) ? (int) $field : ($by_name[$field] ?? 0);
            if (
                $field === '' || !isset($by_ref[$id]) || !metadata_field_edit_access($id)
                || is_array($value) || ($by_ref[$id]['required'] && trim((string) $value) === '')
            ) {
                return false;
            }
            $updates[$id] = $value;
        }
    }

    $create = static fn () => create_resource($resource_type, $archive, -1, $lang["createdfromapi"], '', false);

    // File transfers cannot be rolled back with database writes. Keep them outside the metadata transaction.
    $ref = null;
    if ($url != "") {
        $ref = $create();
        if (!is_int($ref)) {
            return false;
        }
        // Generate unique hash to use so that other uploads with the same name won't conflict
        $upload_key = uniqid($ref . "_");
        $tmp_dld_fpath = api_download_remote_file($url, $upload_key);
        if ($tmp_dld_fpath === false) {
            return "FAILED: Resource #{$ref} was created, but the file was not uploaded. Enable debug log and try again to identify why uploading it failed.";
        }

        #Check for duplicates if required
        $duplicates = check_duplicate_checksum($tmp_dld_fpath, false);
        if (count($duplicates) > 0) {
            return "FAILED: Resource {$ref} was created, but the file was not uploaded. "
                . duplicate_upload_message($duplicates, true);
        } else {
            $return = upload_file_by_url($ref, $no_exif, $revert, $autorotate, $tmp_dld_fpath, $upload_key);
            if ($return === false) {
                return false;
            }
        }
    }

    $transaction = $updates !== [] && empty($GLOBALS['sql_transaction_in_progress']);
    if ($transaction && !db_begin_transaction(__FUNCTION__, true)) {
        return false;
    }
    try {
        $ref ??= $create();
        if (!is_int($ref)) {
            return false;
        }
        foreach ($updates as $field => $value) {
            if (!update_field($ref, $field, $value)) {
                return $url == ''
                    ? false
                    : "FAILED: File uploaded to resource #{$ref}, metadata rejected at field #{$field}.";
            }
        }
        if ($transaction) {
            if (!db_end_transaction(__FUNCTION__, true)) {
                return false;
            }
            $transaction = false;
        }
    } finally {
        if ($transaction) {
            db_rollback_transaction(__FUNCTION__, true);
            unset($GLOBALS['get_resource_data_cache'][$ref]);
        }
    }

    # Run autocomplete macros as we tell create_resource not to run them earlier
    autocomplete_blank_fields($ref, false);

    return $ref;
}


/**
 *
 * Provides simple way to update field by passing in simple string values for text fields,
 * comma separated values for fixed list (node) fields, using double quotes
 * to enclose strings and backslash as escape character
 * Uses update_field and add_resource_nodes/delete_resource_nodes
 *
 */

function api_update_field($resource, $field, $value, $nodevalues = false)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $FIXED_LIST_FIELD_TYPES, $category_tree_add_parents, $resource_field_column_limit, $userref;

    // This user's template or real resources only
    if ($resource < 1 && $resource != 0 - $userref) {
        return false;
    }

    $resourcedata = get_resource_data($resource, true);
    if (!$resourcedata) {
        return false;
    }

    $editaccess = get_edit_access($resource, $resourcedata['archive'], $resourcedata);

    if (!is_numeric($field)) {
        // Name may have been passed
        $field = ps_value("SELECT ref value FROM resource_type_field WHERE name = ?", ['s',$field], "", "schema");
    }

    if (!$editaccess || !metadata_field_edit_access($field)) {
        return false;
    }
    $fieldinfo = get_resource_type_field($field);

    if (!$fieldinfo) {
        return false;
    }
    $errors = [];
    return update_field($resource, (int) $field, $value, $errors, true, $nodevalues);
}

function api_delete_resource($resource)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    return delete_resource($resource);
}

function api_copy_resource($from, $resource_type = -1)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $lang;
    if (
        !is_valid_api_resource_ref($from)
        || (!is_int($resource_type) && !is_string($resource_type))
        || !is_int_loose($resource_type)
    ) {
        return false;
    }

    return copy_resource_for_user((int) $from, (int) $resource_type, $lang['createdfromapi']);
}

function api_get_resource_log($resource, $fetchrows = -1)
{
    return get_resource_log($resource, $fetchrows)["data"] ?? [];
}

function api_update_resource_type($resource, $type)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (
        !is_valid_api_resource_ref($resource)
        || (!is_int($type) && !is_string($type))
        || !is_positive_int_loose($type)
    ) {
        return false;
    }

    $resource = (int) $resource;
    $type = (int) $type;
    if (!get_edit_access($resource) || !acl_can_edit_resource_of_type($type) || !get_resource_types($type, false)) {
        return false;
    }

    return update_resource_type($resource, $type);
}

/**
 * {@see get_resource_path()}
 *
 * @param bool $write_metadata Specify if embedded metadata should be written to the requested file (if applicable).
 */
function api_get_resource_path(
    $ref,
    $not_used = null,
    $size = "",
    $generate = true,
    $extension = "jpg",
    $page = 1,
    $watermarked = false,
    $alternative = -1,
    bool $write_metadata = false
) {
    if ($write_metadata) {
        $GLOBALS['get_resource_path_extra_download_query_string_params'] = ['noattach' => ''];
    }

    if (!is_bool($generate)) {
    $generate = $generate !== 'false' && $generate !== '0';
    }

    # Set defaults
    if ($alternative == "") {
        $alternative = -1;
    }
    if ($page == "") {
        $page = 1;
    }
    if (
        !is_positive_int_loose($page)
        || !is_string($size)
        || $size !== safe_file_name($size)
        || !is_int_loose($alternative)
    ) {
        return '';
    }
    $alternative = (int) $alternative;
    if ($alternative <= 0) {
        $alternative = -1;
    }

    $refs = json_decode($ref, true);
    if (!is_array($refs)) {
        $refs = [$refs];
    }

    $return = array();
    foreach ($refs as $ref) {
        $resource = get_resource_data($ref);
        if (!$resource || !is_numeric($ref) || !resource_download_allowed($ref, $size, $resource["resource_type"], $alternative)) {
            $return[$ref] = "";
            continue;
        }

        $access = get_resource_access($ref);
        if (
            $page > 1
            && !can_preview_document_pages($access, $alternative, $size, $extension, $resource['preview_extension'])
        ) {
            $return[$ref] = '';
            continue;
        }

        $use_watermark = $watermarked || resource_watermark_required((int) $ref, 'download');
        $return[$ref] = get_resource_path(
            $ref,
            false,
            $size,
            $generate,
            $extension,
            true,
            (int) $page,
            $use_watermark,
            '',
            $alternative,
            false
        );
        if (resource_path_requires_guard((string) $extension)) {
            // Add a temporary key so the file can be accessed unauthenticated
            $accesskey = generate_temp_download_key($GLOBALS["userref"], $ref, $size, (int) $alternative);
            if ($accesskey !== "") {
                $return[$ref] .= "&access_key={$accesskey}";
            }
        }
    }
    return count($return) > 1 ? $return : reset($return);
}

function api_get_resource_data($resource)
{
    $resdata = get_resource_data($resource);

    // Check access
    $access = get_resource_access($resource);
    if ($access == 2) {
        return false;
    }


    if ($access == RESOURCE_ACCESS_INVALID_REQUEST) {
        return false;
    }

    return prepare_api_resource_rows([$resdata])[0];
}

function api_put_resource_data($resource, array $data)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (is_null($data)) {
        return false;
    }
    return put_resource_data($resource, $data);
}

function api_get_alternative_files($resource, $order_by = "", $sort = "", $type = "")
{
    global $alt_files_visible_when_restricted;
    $access = get_resource_access($resource);

    if ($access == RESOURCE_ACCESS_INVALID_REQUEST) {
        return false;
    }

    if ($access != 0 && !($access == 1 && $alt_files_visible_when_restricted)) {
        return false;
    }

    return get_alternative_files($resource, $order_by, $sort, $type);
}

function api_get_resource_types()
{
    return get_resource_types("", true);
}

function api_add_alternative_file($resource, $name, $description = '', $file_name = '', $file_extension = '', $file_size = 0, $alt_type = '', $file = '')
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (!is_valid_api_resource_ref($resource) || !resource_alternative_write_allowed((int) $resource)) {
        return false;
    }

    if ($file_extension != '' && is_banned_extension($file_extension)) {
        return false;
    }

    if (!is_string($file_name) || ($file_name !== '' && !is_safe_original_filename($file_name))) {
        return false;
    }

    // Just insert record in the database
    if ('' == trim($file)) {
        return add_alternative_file($resource, $name, $description, $file_name, $file_extension, $file_size, $alt_type);
    }

    // A file has been specified so add it as alternative
    global $valid_upload_paths;
    $deletesourcefile = false;
    if (api_validate_upload_url($file)) {
        // Path is a url
        $upload_key = uniqid($resource . "_");
        $file = api_download_remote_file($file, $upload_key);
        $deletesourcefile = true;
    } elseif (is_valid_upload_path($file, $valid_upload_paths)) {
        // Path is a file
        if (is_banned_extension(pathinfo($file, PATHINFO_EXTENSION))) {
            return false;
        }
    } elseif ($file != "") {
        // Couldn't validate path supplied
        return false;
    }

    if (trim($file_extension) == "") {
        $path_parts = pathinfo($file);
        $file_extension = $path_parts['extension'] ?? '';
    }

    $alternative_ref     = add_alternative_file($resource, $name, $description, $file_name, $file_extension, $file_size, $alt_type);
    $rs_alternative_path = get_resource_path(
        $resource,
        true,
        extension: $file_extension,
        alternative: $alternative_ref,
        for_write: true
    );

    if (!store_resource_file($file, $rs_alternative_path)) {
        return false;
    }

    retire_legacy_svg($rs_alternative_path, $file_extension);
    chmod($rs_alternative_path, 0777);
    if ($deletesourcefile) {
        unlink($file);
    }
    $file_size = @filesize_unlimited($rs_alternative_path);

    ps_query("UPDATE resource_alt_files SET file_size= ?, creation_date = NOW() WHERE resource = ? AND ref = ?", ['s', $file_size, 's', $resource, 's', $alternative_ref]);

    global $alternative_file_previews_batch;
    if ($alternative_file_previews_batch) {
        create_previews($resource, false, $file_extension, false, false, $alternative_ref);
    }

    return $alternative_ref;
}

function api_delete_access_keys($access_keys, $resources, $collections)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (!is_string($access_keys) || !is_scalar($resources) || !is_scalar($collections)) {
        return false;
    }
    return revoke_external_shares(
        explode(',', $access_keys),
        explode(',', (string) $resources),
        explode(',', (string) $collections)
    );
}

function api_delete_alternative_file($resource, $ref)
{
    global $userref;

    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (
        !is_valid_api_resource_ref($resource)
        || (!is_int($ref) && !is_string($ref))
        || !is_positive_int_loose($ref)
    ) {
        return false;
    }
    $resource = (int) $resource;
    $ref = (int) $ref;
    // Loading a missing upload template can create it.
    if ($resource < 0 && !can_edit_upload_template($resource)) {
        return false;
    }
    $data = get_resource_data($resource, false);
    if (
        $data === false
        || !resource_alternative_write_allowed($resource)
        || ($data['lock_user'] > 0 && $data['lock_user'] != $userref)
        || ($resource > 0 && get_resource_access($data) == RESOURCE_ACCESS_CONFIDENTIAL)
    ) {
        return false;
    }
    return delete_alternative_file($resource, $ref);
}

function api_upload_file($ref, $no_exif = false, $revert = false, $autorotate = false, $file_path = "")
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (!api_can_replace_original($ref)) {
        return false;
    }

    $no_exif    = filter_var($no_exif, FILTER_VALIDATE_BOOLEAN);
    $revert     = filter_var($revert, FILTER_VALIDATE_BOOLEAN);
    $autorotate = filter_var($autorotate, FILTER_VALIDATE_BOOLEAN);

    // Check not over quota
    if (overquota()) {
        return ajax_response_fail(ajax_build_message($GLOBALS['lang']['disk_size_no_upload_explain']));
    }

    // Check for duplicates
    $duplicates = check_duplicate_checksum($file_path, false);
    if (count($duplicates) > 0) {
        return "FAILED: The file for resource {$ref} was not uploaded. " . duplicate_upload_message($duplicates, true);
    } else {
        $return = upload_file($ref, $no_exif, $revert, $autorotate, $file_path);
        if ($return === false) {
            return false;
        }
    }

    return $ref;
}

function api_upload_file_by_url($ref, $no_exif = false, $revert = false, $autorotate = false, $url = "")
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (!api_can_replace_original($ref)) {
        return false;
    }

    $no_exif    = filter_var($no_exif, FILTER_VALIDATE_BOOLEAN);
    $revert     = filter_var($revert, FILTER_VALIDATE_BOOLEAN);
    $autorotate = filter_var($autorotate, FILTER_VALIDATE_BOOLEAN);

    if (!api_validate_upload_url($url)) {
        // URL failed validation
        return false;
    }

    // Check not over quota
    if (overquota()) {
        return ajax_response_fail(ajax_build_message($GLOBALS['lang']['disk_size_no_upload_explain']));
    }

    // Generate unique hash to use so that other uploads with the same name won't conflict
    $upload_key = uniqid((int)$ref . "_");
    $tmp_dld_fpath = api_download_remote_file($url, $upload_key);

    if ($tmp_dld_fpath === false) {
        return "FAILED: The file for resource #{$ref} was not uploaded. Enable debug log and try again to identify why uploading it failed.";
    }

    $duplicates = check_duplicate_checksum($tmp_dld_fpath, false);
    if (count($duplicates) > 0) {
        return "FAILED: The file for resource {$ref} was not uploaded. " . duplicate_upload_message($duplicates, true);
    } else {
        $return = upload_file_by_url($ref, $no_exif, $revert, $autorotate, $tmp_dld_fpath, $upload_key);
        if ($return === false) {
            return false;
        }
    }

    return $ref;
}

function api_get_related_resources($ref)
{
    global $enable_related_resources;
    if (
        !$enable_related_resources || !is_valid_api_resource_ref($ref) || $ref <= 0
        || !in_array(get_resource_access((int) $ref), [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true)
    ) {
        return [];
    }

    // Use the same search as the resource view to apply filters and access overrides to each target.
    $related = do_search('!related' . (int) $ref, stats_logging: false, return_refs_only: true);
    return is_array($related) ? array_column($related, 'ref') : [];
}

function api_get_field_options($ref, $nodeinfo = false)
{
    if (!is_numeric($ref)) {
        // Name may have been passed
        $ref = ps_value("select ref value from resource_type_field where name= ?", ['s',$ref], "", "schema");
    }

    if (!metadata_field_view_access($ref)) {
        return false;
    }

    return get_field_options($ref, $nodeinfo);
}

function api_get_nodes($ref, $parent = null, $recursive = false, $offset = null, $rows = null, $name = "", $use_count = false, $order_by_translated_name = false)
{
    // Check access to field.
    if (!metadata_field_view_access($ref)) {
        return false;
    }

    return get_nodes($ref, $parent, $recursive, $offset, $rows, $name, $use_count, $order_by_translated_name);
}

/**
 * Expose {@see update_resource_lock} with access checking always enabled.
 *
 * @param int $ref Resource ID
 * @param int $lockaction Lock (1) or unlock (0)
 * @param int|null $newlockuser Lock owner; defaults to the API user
 * @return bool|array Success/failure, or the POST request assertion response
 */
function api_update_resource_lock($ref, $lockaction, $newlockuser = null)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    foreach ([$ref, $lockaction, ...($newlockuser === null ? [] : [$newlockuser])] as $value) {
        if ((!is_int($value) && !is_string($value)) || !is_int_loose($value)) {
            return false;
        }
    }

    return update_resource_lock((int) $ref, (int) $lockaction, $newlockuser === null ? null : (int) $newlockuser);
}

function api_get_user_collections()
{
    global $userref;
    if (checkperm("b")) {
        return array();
    }
    return get_user_collections($userref);
}

function api_add_resource_to_collection($resource, $collection = '', $search = '')
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $usercollection;
    if ($collection == '') {
        $collection = $usercollection;
    }
    return add_resource_to_collection($resource, $collection, false, '', '', null, null, $search);
}

function api_collection_add_resources($collection = '', $resources = '', $search = '', $selected = false)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $usercollection;
    if ($collection == '') {
        $collection = $usercollection;
    }
    return collection_add_resources($collection, $resources, $search, $selected);
}

function api_remove_resource_from_collection($resource, $collection = '')
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $usercollection;
    if ($collection == '') {
        $collection = $usercollection;
    }
    return remove_resource_from_collection($resource, $collection);
}

function api_collection_remove_resources($collection = '', $resources = '', $removeall = false, $selected = false)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $usercollection;
    if ($collection == '') {
        $collection = $usercollection;
    }
    return collection_remove_resources($collection, $resources, $removeall, $selected);
}

function api_create_collection($name, $forupload = false)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $userref, $collection_allow_creation;
    if (!can_create_collections()) {
        return false;
    }
    if ($forupload && trim($name) == "") {
        # Do not translate this string, the collection name is translated when displayed!
        $name = "Upload " . offset_user_local_timezone(date('YmdHis'), 'YmdHis');
    }

    return create_collection($userref, $name);
}

function api_delete_collection($ref)
{
    global $userref, $k;

    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (checkperm('b') || !is_positive_int_loose($ref)) {
        return false;
    }

    $collection = get_collection($ref);
    if (!$collection || !can_delete_collection($collection, $userref, $k)) {
        return false;
    }

    return delete_collection($collection);
}

function api_search_public_collections($search = "", $order_by = "name", $sort = "ASC", $exclude_themes = true, $exclude_public = false)
{
    $exclude_themes = filter_var($exclude_themes, FILTER_VALIDATE_BOOLEAN);
    $exclude_public = filter_var($exclude_public, FILTER_VALIDATE_BOOLEAN);
    $results = search_public_collections($search, $order_by, $sort, $exclude_themes, $exclude_public);
    $resultcount = count($results);
        {
    for ($n = 0; $n < $resultcount; $n++) {
        if (is_array($results[$n])) {
            $results[$n] = array_map("i18n_get_translated", $results[$n]);
        }
    }
        }
    return $results;
}

function api_set_node($ref, $resource_type_field, $name, $parent = '', $order_by = 0, $returnexisting = false)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $FIXED_LIST_FIELD_TYPES;

    if (!is_positive_int_loose($resource_type_field)) {
        return false;
    }
    $fieldinfo = get_resource_type_field((int) $resource_type_field);
    if (!$fieldinfo) {
        return false;
    }
    $can_manage_options = checkperm('a') || checkperm('k');
    if (
        !in_array($fieldinfo['type'], $FIXED_LIST_FIELD_TYPES)
        || (!$can_manage_options && !can_create_dynamic_keyword_node($resource_type_field))
    ) {
        return false;
    }
    if (is_string($ref) && (trim($ref) === '' || strtoupper($ref) === 'NULL')) {
        $ref = null;
    }
    if ($ref !== null) {
        if (!$can_manage_options || !is_positive_int_loose($ref)) {
            return false;
        }
        $current_node = [];
        if (
            !get_node((int) $ref, $current_node)
            || (!$can_manage_options && (int) $current_node['resource_type_field'] !== (int) $resource_type_field)
        ) {
            return false;
        }
    }
    if (is_string($parent) && strtoupper($parent) === 'NULL') {
        $parent = null;
    }
    return set_node($ref, $resource_type_field, $name, $parent, $order_by);
}

function api_add_resource_nodes($resource, $nodestring)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    // This is only for super admins
    if (!checkperm('a')) {
        return false;
    }
    $nodes = explode(",", $nodestring);
    if (!add_resource_nodes($resource, $nodes)) {
        return false;
    }

    # If this is a 'joined' field we need to add it to the resource column
    $joins = get_resource_table_joins();
    $joined_fields_to_update = array();
    foreach ($nodes as $newnode) {
        $returned_node = array();
        if (!get_node($newnode, $returned_node)) {
            return false;
        }
        if (in_array($returned_node['resource_type_field'], $joins) && !in_array($returned_node['resource_type_field'], $joined_fields_to_update)) {
            $joined_fields_to_update[] = $returned_node['resource_type_field'];
        }
    }
    foreach ($joined_fields_to_update as $field_update) {
        // get_data_by_field() always returns the value separated by ", " when flattening so we have to ensure it's stored
        // using the field_column_string_separator in the data_joins (ie fieldX) columns
        $resource_node_data = str_replace(', ', $GLOBALS['field_column_string_separator'], get_data_by_field($resource, $field_update));
        update_resource_field_column($resource, $field_update, $resource_node_data);
    }

    return true;
}

function api_add_resource_nodes_multi($resources, $nodestring)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    // This is only for super admins
    if (!checkperm('a')) {
        return false;
    }
    $resourcearr = explode(",", $resources);
    $nodes = explode(",", $nodestring);
    return add_resource_nodes_multi($resourcearr, $nodes, false, true);
}

function api_resource_log_last_rows($minref = 0, $days = 7, $maxrecords = 0, string $field = '', string $log_code = '')
{
    $fields = explode(',', $field);
    $log_codes = explode(',', $log_code);
    return resource_log_last_rows($minref, $days, $maxrecords, $fields, $log_codes);
}

function api_get_resource_all_image_sizes($resource)
{
    $sizes = get_resource_all_image_sizes($resource);
    foreach ($sizes as $index => $size) {
        $size_id = $size['size_code'] === 'original' ? '' : $size['size_code'];
        $access_key = generate_temp_download_key($GLOBALS['userref'], $resource, $size_id);
        if ($access_key !== '') {
            $sizes[$index]['url'] .= '&access_key=' . rawurlencode($access_key);
        }
        unset($sizes[$index]['path']);
    }
    return $sizes;
}

function api_get_node_id($value, $resource_type_field)
{
    if (!metadata_field_view_access($resource_type_field)) {
        return false;
    } # Need at least view access to the field.

    return get_node_id($value, $resource_type_field);
}
function api_replace_resource_file($ref, $file_location, $no_exif = false, $autorotate = false, $keep_original = true)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $rse_version_block, $usergroup,$rse_version_override_groups, $replace_resource_preserve_option,
            $valid_upload_paths;
    $no_exif    = filter_var($no_exif, FILTER_VALIDATE_BOOLEAN);
    $autorotate = filter_var($autorotate, FILTER_VALIDATE_BOOLEAN);
    $keep_original = filter_var($keep_original, FILTER_VALIDATE_BOOLEAN);
    $generic_err_msg = [
        "Status" => "FAILED",
        "Message" => $GLOBALS['lang']['error_upload_replace_file_fail'],
    ];

    if (!api_can_replace_original($ref)) {
        return $generic_err_msg;
    }
    $ref = (int) $ref;
    $resource = get_resource_data($ref, false);
    if ($resource === false) {
        return $generic_err_msg;
    }
    resource_type_config_override($resource['resource_type']);

    $file_location_parts = pathinfo($file_location);

    if (is_valid_upload_path($file_location, $valid_upload_paths)) {
        if (is_banned_extension(pathinfo($file_location_parts["basename"], PATHINFO_EXTENSION))) {
            return array("Status" => "FAILED","Message" => "The file for resource {$ref} was not replaced. File {$file_location} is invalid.");
        }
    } elseif (api_validate_upload_url($file_location)) {
        if (overquota()) {
            return ajax_response_fail(ajax_build_message($GLOBALS['lang']['disk_size_no_upload_explain']));
        }
        $upload_key = uniqid((int) $ref . "_");
        $tmp_file_location = api_download_remote_file($file_location, $upload_key);
        if ($tmp_file_location === false) {
            return ["Status" => "FAILED", "Message" => "The file for resource {$ref} was not replaced. The file could not be retrieved from {$file_location}"];
        }
        $file_location = $tmp_file_location;
    } else {
        return array("Status" => "FAILED","Message" => "The file for resource {$ref} was not replaced. File location {$file_location} is invalid.");
    }

    $duplicates = check_duplicate_checksum($file_location, false);
    if (count($duplicates) > 0) {
        return [
            'Status' => 'FAILED',
            'Message' => "The file for resource {$ref} was not replaced. "
                . duplicate_upload_message($duplicates, true),
        ];
    } else {
        if (!$keep_original) {
            if (!isset($rse_version_override_groups) || !in_array($usergroup, $rse_version_override_groups)) {
                return array("Status" => "FAILED","Message" => "Invalid option 'keep_original=false'. Original file must be preserved because versioning is enabled.");
            }
            // Set flag that we want to override version control for this upload
            $rse_version_block = true;
        } else {
            // Set global otion so that this is not dependent on config
            $replace_resource_preserve_option = true;
        }

        $GLOBALS["use_error_exception"] = true;
        try {
            $success = replace_resource_file($ref, $file_location, $no_exif, $autorotate, $keep_original);
        } catch (Throwable $t) {
            debug(
                sprintf(
                    '[api_replace_resource_file] Failed to replace resource %s file with %s. Reason: %s',
                    $ref,
                    $file_location,
                    $t->getMessage()
                )
            );
            unset($GLOBALS["use_error_exception"]);
            return $generic_err_msg;
        }
        unset($GLOBALS["use_error_exception"]);

        if (!$success) {
            return $generic_err_msg;
        }
    }

    return array("Status" => "SUCCESS","Message" => "Resource ID #$ref replaced");
}


/**
* API binding to get_data_by_field function.
*
* @param integer $ref   Resource ref
* @param integer $field Resource type field ref
*
* @return boolean|array
*/
function api_get_data_by_field($ref, $field)
{
    if (!is_valid_api_resource_ref($ref) || !is_positive_int_loose($field)) {
        return false;
    }

    $access = get_resource_access($ref);
    if (!in_array($access, [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true)) {
        return false;
    }

    $field_data = get_resource_type_field((int) $field);
    if (
        $field_data === false
        || ($access === RESOURCE_ACCESS_RESTRICTED && $field_data['hide_when_restricted'])
        || !metadata_field_view_access((int) $field)
    ) {
        return false;
    }

    // Get the data for a specific field for a specific resource.
    $results = get_data_by_field($ref, $field);

    if (is_array($results)) {
        $results_count = count($results);
        for ($n = 0; $n < $results_count; $n++) {
            $results[$n] = array_map("i18n_get_translated", $results[$n]);
        }
    }

    return $results;
}


/**
* API binding to modified get_resource_collections function, as we only want to pass collection ID, name, and
* description for security purposes.
*
* @param integer $ref Resource ref
*
* @return boolean|array
*/
function api_get_resource_collections($ref)
{
    // Security: Check for numeric input value; otherwise, return FALSE.
    if (!is_numeric($ref)) {
        return false;
    }

    // Get all the collections a resource is part of.
    $results = get_resource_collections($ref);

    // Create a new array containing only the collection ID, name, and description fields.
    if (is_array($results)) {
        $ref_collections = [];
        $results_count = count($results);

        for ($n = 0; $n < $results_count; $n++) {
            $ref_collections[$n]["ref"] = $results[$n]["ref"];
            $ref_collections[$n]["name"] = $results[$n]["name"];
            $ref_collections[$n]["description"] = $results[$n]["description"];
        }

        for ($n = 0; $n < $results_count; $n++) {
            $ref_collections[$n] = array_map("i18n_get_translated", $ref_collections[$n]);
        }
    } else // Resource is not part of a collection or other error.
        {
        return false;
    }

    return $ref_collections;
}

function api_update_related_resource($ref, $related, $add = 1)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $enable_related_resources;
    if (!$enable_related_resources) {
        return false;
    }

    $related = explode(",", $related);

    if (!is_numeric($add)) {
        return false;
    }

    $addboolean = null;
    if ((int) $add === 1) {
        $addboolean = true;
    } elseif ((int) $add === 0) {
        $addboolean = false;
    } else {
        return false;
    }

    return update_related_resource($ref, $related, $addboolean);
}

function api_get_collections_resource_count(string $refs)
{
    if (checkperm('b')) {
        return [];
    }

    $cols = array_filter(explode(',', $refs), 'collection_readable');

    return get_collections_resource_count($cols);
}

function api_get_users($find = "", $exact_username_match = false)
{
    if (is_anonymous_user()) {
        return [];
    }
    // Forward to the internal function - with "usepermissions" locked to TRUE.
    // Return specific columns only as there's sensitive information in the others such as password/session key.
    $columns = ['ref', 'username', 'email', 'fullname', 'usergroup'];
    $users = get_users(
        find: $find,
        usepermissions: true,
        selectcolumns: 'u.' . implode(',u.', $columns),
        exact_username_match: $exact_username_match
    );
    $allowed = array_flip($columns);
    return array_map(static fn (array $user): array => array_intersect_key($user, $allowed), $users);
}

function api_save_collection(int $ref, array $coldata)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (checkperm("b")) {
        return false;
    }

     // Security control - only limited data is allowed to be set
     $coldata = array_intersect_key(
         $coldata,
         [
                'keywords' => 0,
                'allow_changes' => 0,
                'users' => 0,
                'name' => 0,
                'public' => 0,
                'type' => 0,
                'parent' => 0,
                'thumbnail_selection_method' => 0,
                'bg_img_resource_ref' => 0,
            ]
     );
    // An empty array would make save_collection() read unfiltered request fields.
    if (!$coldata) {
        return false;
    }
    // Only certain collection types can be edited via the API
    if (
        isset($coldata["type"])
        && !in_array(
            $coldata["type"],
            array(
                    COLLECTION_TYPE_STANDARD,
                    COLLECTION_TYPE_FEATURED,
                    COLLECTION_TYPE_PUBLIC)
        )
    ) {
        return false;
    }

    $fct_return = save_collection($ref, $coldata);
    return is_null($fct_return) ? true : $fct_return;
}

function api_get_collection(int $ref)
{
    // Only work for admin access for now - TO DO: incorporate permissions check within get_collections() internal function and remove the basic admin-only check here.
    if (!checkperm("a")) {
        return false;
    }
    return get_collection($ref);
}

function api_send_user_message($users, $text)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    return send_user_message($users, $text);
}

function api_get_profile_image($user)
{
    return get_profile_image($user);
}

function api_get_system_status($basic = false)
{
    return get_system_status($basic);
}

function api_relate_all_resources($related)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    global $enable_related_resources;
    if (!$enable_related_resources) {
        return false;
    }
    if (!is_array($related)) {
        $related = explode(",", $related);
    }
    return relate_all_resources($related);
}

function api_show_hide_collection($collection, $show, $user)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    return show_hide_collection($collection, $show, $user);
}

function api_send_collection_to_admin($collection)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    return send_collection_to_admin($collection);
}

function api_reorder_featured_collections($refs)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (can_reorder_featured_collections()) {
        sql_reorder_records('collection', $refs);
        clear_featured_collection_cache();
        log_activity('via API - reorder_featured_collections', LOG_CODE_REORDERED, implode(', ', $refs), 'collection');
        return true;
    }

    http_response_code(403);
    return false;
}

function api_get_dash_search_data($link, $promimg)
{
    return get_dash_search_data($link, $promimg);
}

function api_reorder_tabs($refs)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (acl_can_manage_tabs()) {
        sql_reorder_records('tab', $refs);
        return true;
    }

    http_response_code(403);
    return false;
}

function api_delete_tabs($refs)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (acl_can_manage_tabs()) {
        return delete_tabs($refs);
    }

    http_response_code(403);
    return false;
}

function api_save_tab($tab)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (acl_can_manage_tabs()) {
        if (save_tab($tab)) {
            $tab = get_tabs_by_refs([$tab['ref']])[0];
            $tab['name_translated'] = i18n_get_translated($tab['name']);
            return ajax_response_ok($tab);
        }

        return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error_fail_save']));
    }

    http_response_code(403);
    return false;
}

function api_mark_email_as_invalid($email)
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return $assert_post;
    }

    if (!checkperm('a')) {
        return false;
    }

    return mark_email_as_invalid($email);
}

function api_get_user_message($ref)
{
    return get_user_message($ref);
}

function api_get_users_by_permission($permissions)
{
    if (!is_array($permissions)) {
        $permissions = explode(",", $permissions);
    }
    return get_users_by_permission($permissions);
}

/**
 * Upload files using HTTP multipart.
 *
 * @param int $ref Resource ID
 * @param bool $no_exif Do not extract embedded metadata
 * @param bool $revert Delete all data and re-extract embedded data
 * @param bool $previewonly Will use the uploaded file to replace preview image only
 * @param int $alternative Use the uploaded file to replace the alternative file with the given ID
 *            Note that api_add_alternative_file() must be called first if creating a new alternative file
 *            If an $alternative identifier is specified then $previewonly is ignored and set to false
 * @param bool $autorotate Automatically rotate (correct) images
 *
 * @return array Returns JSend data back {@see ajax_functions.php} if upload failed, otherwise 204 HTTP status
 */
function api_upload_multipart(int $ref, bool $no_exif, bool $revert, bool $previewonly = false, int $alternative = 0, bool $autorotate = false): array
{
    global $camera_autorotation, $camera_autorotation_ext;

    $autorotate = filter_var($autorotate, FILTER_VALIDATE_BOOLEAN);

    $request_checks = [
        fn(): array => assert_post_request(true),
        fn(): array => assert_content_type('multipart/form-data', $_SERVER['CONTENT_TYPE'] ?? ''),
        // Ensure a "file" has been POSTd
        function (): array {
            http_response_code(400);
            return isset($_FILES['file'])
                ? []
                : ajax_response_fail(ajax_build_message(
                    str_replace('%key', 'file', $GLOBALS['lang']['error-request-missing-key'])
                ));
        },
        // Check file has been received
        function (): array {
            if ($_FILES['file']['error'] === UPLOAD_ERR_INI_SIZE) {
                http_response_code(413);
                return ajax_response_fail(ajax_build_message(
                    sprintf($GLOBALS['lang']['plupload-maxfilesize'], ini_get('upload_max_filesize'))
                ));
            } elseif ($_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                http_response_code(500);
                return ajax_response_fail(ajax_build_message(
                    sprintf(
                        '(%s #%s) %s',
                        $GLOBALS['lang']['error'],
                        $_FILES['file']['error'],
                        $GLOBALS['lang']['upload_error_unknown']
                    )
                ));
            } else {
                return [];
            }
        },
    ];
    foreach ($request_checks as $check) {
        $check_result = $check();
        if (!empty($check_result)) {
            return $check_result;
        }
    }

    // Check not over quota
    if (overquota()) {
        return ajax_response_fail(ajax_build_message($GLOBALS['lang']['disk_size_no_upload_explain']));
    }

    if ($alternative > 0) {
        $previewonly = false;
    }
    // Set the userfile so upload_file can carry out the rest of the work as usual
    $_FILES['userfile'] = $_FILES['file'];

    if (
        ($previewonly || $alternative > 0)
            ? !get_edit_access($ref)
            : !api_can_replace_original($ref)
    ) {
        return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error-permissiondenied']));
    }

    if ($previewonly) {
        if (!can_upload_preview_image($ref)) {
            return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error-permissiondenied']));
        }
        $success = upload_preview($ref);
        if ($success) {
            http_response_code(204);
            return ajax_response_ok_no_data();
        } else {
            http_response_code(500);
            return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error_upload_failed']));
        }
    } elseif ($alternative > 0) {
        if (checkperm('A')) {
            // This is a negative permission. If you have it you can't manage alternative files
            return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error-permissiondenied']));
        }
        // Check this alternative is for the correct resource
        $alternatives = get_alternative_files($ref);

        if (!in_array($alternative, array_column($alternatives, "ref"))) {
            return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error_invalid_input']));
        }
        if (!can_upload_preview_image($ref)) {
            return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error-permissiondenied']));
        }
        $processfile = $_FILES['userfile'];
        $extension = pathinfo($processfile['name'])["extension"] ?? "";
        if (is_banned_extension($extension)) {
            http_response_code(403);
            return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error_upload_invalid_file']));
        }

        $altpath = get_resource_path($ref, true, '', true, $extension, alternative: $alternative, for_write: true);
        if (store_resource_file($processfile['tmp_name'], $altpath, 'move_uploaded_file')) {
            retire_legacy_svg($altpath, $extension);
            chmod($altpath, 0777);
            $file_size = filesize_unlimited($altpath);
            // Update alternative file data.
            $altdata = [
                "name" => (string) $processfile["name"],
                "file_name" => (string) $processfile["name"],
                "file_extension" => (string) $extension,
                "file_size" => (int) $file_size,
            ];

            if (
                $camera_autorotation
                && $autorotate
                && (in_array($extension, $camera_autorotation_ext))
            ) {
                    AutoRotateImage($altpath);
            }

            save_alternative_file($ref, $alternative, $altdata);
            create_previews($ref, false, $extension, false, false, $alternative);
            http_response_code(204);
            return ajax_response_ok_no_data();
        }

        http_response_code(500);
        return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error_upload_failed']));
    } else {
        // Main resource file upload
        if ($GLOBALS['file_upload_block_duplicates']) {
            $duplicates = check_duplicate_checksum($_FILES['file']['tmp_name'], false);
            if (count($duplicates) > 0) {
                return ajax_response_fail(ajax_build_message(duplicate_upload_message($duplicates)));
            }
        }
        if (upload_file($ref, $no_exif, $revert, $autorotate)) {
            http_response_code(204);
            return ajax_response_ok_no_data();
        }
    }

    http_response_code(500);
    return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error_upload_failed']));
}

/**
 * Get metadata field information for all (matching) fields.
 *
 * @param string $by_resource_types Filter result by resource type. If multiple, use a CSV of resource types.
 * @param string $find Filter result by fuzzy searching in different properties (e.g name, title, ref, help text etc)
 * @param string $by_types Filter result by field type ({@see FIELD_TYPE_* constants}). If multiple, use a CSV of field types.
 *
 * @return array Returns the matching fields' information or 403 HTTP status if not authorised
 */
function api_get_resource_type_fields(string $by_resource_types = '', string $find = '', string $by_types = ''): array
{
    if (!checkperm('a')) {
        http_response_code(403);
        return [];
    }

    return array_map(
        'execution_lockout_remove_resource_type_field_props',
        get_resource_type_fields(
            parse_csv_to_list_of_type($by_resource_types, 'is_int_loose'),
            'ref',
            'asc',
            trim($find),
            parse_csv_to_list_of_type($by_types, 'is_int_loose'),
            true
        )
    );
}

/**
 * Create metadata field
 *
 * @param string $name Field name
 * @param string $resource_types CSV of applicable resource types for this field. Use 0 (zero) for global, for others
 *                               {@see API get_resource_types()}
 * @param int $type Metadata field type. For values, {@see FIELD_TYPE_* constants}
 * @return array Returns JSend data back {@see ajax_functions.php} and 200 HTTP status or 403 HTTP status if not authorised
 */
function api_create_resource_type_field(string $name, string $resource_types, int $type): array
{
    $assert_post = assert_post_request(true);
    if ($assert_post !== []) {
        return $assert_post;
    }

    if (!checkperm('a')) {
        http_response_code(403);
        return [];
    }

    /** @var int|array $parse_rt_csv */
    $parse_rt_csv = function (string $RT) {
        // Parse CSV to ordered list of integers
        $parse_input = parse_csv_to_list_of_type($RT, 'is_int_loose');
        $parse_input = array_map('intval', $parse_input);
        asort($parse_input, SORT_NUMERIC);
        $parse_input = array_values($parse_input);

        // Global field? (ie resource type = 0)
        $rev = array_reverse($parse_input);
        return array_pop($rev) === 0 ? 0 : $parse_input;
    };

    $ref = create_resource_type_field($name, $parse_rt_csv($resource_types), $type, '', true);
    return $ref !== false
        ? ajax_response_ok(['ref' => $ref])
        : ajax_response_fail(ajax_build_message($GLOBALS['lang']['error_fail_save']));
}

/**
 * Expose {@see get_featured_collections} to the API
 * @param int $parent The feature collection parent's ref. Use 0 for obtaining the root ones.
 */
function api_get_featured_collections($parent): array
{
    return is_int_loose($parent) ? get_featured_collections($parent, []) : [];
}

function api_get_edit_access(int $resource): bool
{
    return get_edit_access($resource);
}

/**
 * Toggle active state for nodes
 * @see https://www.resourcespace.com/knowledge-base/developers/fixed-list-fields
 * @param array $refs List of node IDs
 * @return array Returns the affected nodes' active state (including empty list) and 403 HTTP status if not authorised.
 */
function api_toggle_active_state_for_nodes(array $refs): array
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if ($assert_post !== []) {
        return $assert_post;
    }

    if (checkperm('k')) {
        return toggle_active_state_for_nodes($refs);
    }

    http_response_code(403);
    return [];
}

/**
 * Expose {@see get_processing_message} to the API
 *
 * @return false|array
 */
function api_get_processing_message()
{
    return get_processing_message();
}

/**
 * Expose {@see checkperm} to the API
 *
 * @param string $perm  The permissions string to check for.
 * @return bool
 */
function api_checkperm($perm)
{
    return checkperm($perm);
}

/**
 * Expose {@see get_resource_access} to the API
 *
* @param int $resource The reference ID of the resource.
* @return false|int The access level for the resource, or false if a number was not supplied.
*/
function api_get_resource_access($resource)
{
    if (!is_int_loose($resource)) {
        return false;
    }
    return get_resource_access($resource);
}

/**
 * Exposing {@see resource_file_readonly} to the API
 * @param int|numeric-string $ref Resource ID
 * @return array{status:"success","data":{"readonly":bool}}|array{status:"fail","data":{"message":string}}
 */
function api_resource_file_readonly($ref): array
{
    if (is_positive_int_loose($ref)) {
        return ajax_response_ok(['readonly' => resource_file_readonly($ref)]);
    } else {
        http_response_code(400);
        return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error_resource_id_non_numeric']));
    }
}

/**
 * Exposing {@see delete_resources_in_collection} to the API
 *
 * @param  int  $collection   ID of collection containing resources to be deleted.
 */
function api_delete_resources_in_collection($collection): bool
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if (!empty($assert_post)) {
        return false;
    }

    return delete_resources_in_collection($collection);
}


/**
 * Exposing {@see new_user} to the API
 *
 * @param string $username  - username to create
 * @param integer $usergroup  - optional usergroup to assign
 *
 * @return array Returns JSend data back {@see ajax_functions.php} with the ref value (id of new user or false if user
 * already exists / permission denied, or -2 if user limit reached) and 200 HTTP status or 409 HTTP status if an issue
 * is detected. 
 */
function api_new_user($username, $usergroup = 0): array
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if ($assert_post !== []) {
        return $assert_post;
    }

    if (
        !checkPermission_manage_users()
        || (!in_array($usergroup, [0, '0'], true) && !can_assign_usergroup($usergroup))
    ) {
        http_response_code(403);
        return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error-permissiondenied']));
    }

    $ref = new_user($username, $usergroup);
    $payload = ['ref' => $ref];

    if ($ref > 0) {
        return ajax_response_ok($payload);
    }

    http_response_code(409);
    return ajax_response_fail($payload);
}

/**
 * Exposing {@see save_user} to the API
 * 
 * @param string $ref ID of the user
 * @param string  $data Data to save in JSON format (optional, will use posted data otherwise)
 *
 * @return array Returns JSend data back {@see ajax_functions.php} and 200 HTTP status or 409 HTTP status with reason in
 * the response
 */
function api_save_user(int $ref, #[\SensitiveParameter] string $data): array
{
    $assert_post = assert_post_request(defined('API_AUTHMODE_NATIVE'));
    if ($assert_post !== []) {
        return $assert_post;
    }

    if (!checkPermission_manage_users()) {
        http_response_code(403);
        return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error-permissiondenied']));
    }

    $save_status = save_user($ref, json_decode($data, true));

    if ($save_status === true) {
        return ajax_response_ok_no_data();
    }

    http_response_code(409);
    return ajax_response_fail(ajax_build_message($save_status));
}

/**
 * Make resource comments available to the API.
 *
 * @param  int    $resource_ref   ID of resource to get comments for.
 * @param  bool   $flat_view      Provide comments as nested tree view (this is the default mode) or a flat list most recent first.
 *                                See config: $comments_flat_view
 * 
 * @return array   Array of resource comment data. Array will be empty if comments are not enabled on the system or user
 *                 has insufficient permissions to view comments.
 */
function api_get_resource_comments(int $resource_ref, bool $flat_view = false): array
{
    if (!$GLOBALS['comments_resource_enable']) {
        return array();
    }

    $comments_flat_view_cache = $GLOBALS['comments_flat_view'];
    $GLOBALS['comments_flat_view'] = $flat_view;

    include_once __DIR__ . '/comment_functions.php';
    try {
        $comments = get_comments_by_ref($resource_ref, omit_hidden: true);
    } finally {
        $GLOBALS['comments_flat_view'] = $comments_flat_view_cache;
    }

    $allowed = array_flip([
        'ref', 'ref_parent', 'annotation', 'hide', 'created', 'body', 'username', 'user_ref', 'profile_image',
        'responseToDateTime', 'name', 'responseToName', 'level', 'website_url',
    ]);
    if ($GLOBALS['comments_show_anonymous_email_address']) {
        $allowed['email'] = true;
    }
    return array_map(static fn (array $comment): array => array_intersect_key($comment, $allowed), $comments);
}

/**
 * Allow comment to be deleted via the API.
 * Not for comments linked to annotations.
 *
 * @param  int   $comment_ref   ID of the comment to be deleted.
 * 
 * @return bool|array False for disabled comments, missing permission or an annotation comment.
 *                    Non-POST requests receive a JSend failure.
 */
function api_delete_comment(int $comment_ref): bool|array
{
    $assert_post = assert_post_request(true);
    if ($assert_post !== []) {
        return $assert_post;
    }

    if (!$GLOBALS['comments_resource_enable']) {
        return false;
    }

    include_once "../include/comment_functions.php";
    
    return hide_delete_comment($comment_ref, false);
}

/**
 * Return a list of reports using the API.
 *
 * @return array   Reports (name and ID) ordered by name asc. The array will be empty if user has insufficient permissions.
 */
function api_get_reports(): array
{
    if (!checkperm("t")) {
        return array();
    }
    
    include_once "../include/reporting_functions.php";
    $reports = get_reports();
    $reports_list = array();

    foreach ($reports as $report) {
        if ((int) $report['support_non_correlated_sql'] === 1) {
            # Report runs against search results - internal only so skip.
            continue;
        }
        $reports_list[] = array('name' => $report['name'], 'ref' => $report['ref']);
    }

    return $reports_list;
}

/**
 * Run report via the API.
 * Where report includes a "thumbnail" column which would normally display an image on the report, the thumbnail key will contain
 * a base64 encoded thumbnail image in jpg format. A "thumbnail_view_link" key will also be added containing a link to the resource.
 *
 * @param  int     $report_ref   ID of the report to run.
 * @param  string  $from_date    Start date for the report period in format YYYY-MM-DD.
 *                               * Optional here - not all reports use a date range but some may need it. Check report SQL.
 *                               If not set $from_date will default to 7 days ago as when running a report in RS.
 * @param  string  $to_date      End date for the report period in format YYYY-MM-DD.
 *                               * Optional here - not all reports use a date range but some may need it. Check report SQL.
 *                               If not set $to_date will default to today as when running a report in RS.
 * 
 * @return array|bool   Array of report data on success or false if user has insufficient permissions or there was an input error.
 */
function api_do_report(int $report_ref, string $from_date = '', string $to_date = ''): array|bool
{
    if (!checkperm("t")) {
        return false;
    }

    # Basic check on date format to prevent later errors. Accepts only "YYYY-MM-DD".
    $date_input_format_regex = '/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/';
    if (($from_date != '' && !preg_match($date_input_format_regex, $from_date)) || ($to_date != '' && !preg_match($date_input_format_regex, $to_date))) {
        return false;
    }

    if ($from_date == '') {
        $from_date = date('Y-m-d', strtotime('-7 days'));
    }

    if ($to_date == '') {
        $to_date = date('Y-m-d');
    }

    $from_date = new DateTime($from_date);
    $from_year  = $from_date->format('Y');
    $from_month = $from_date->format('m');
    $from_day   = $from_date->format('d');

    $to_date = new DateTime($to_date);
    $to_year  = $to_date->format('Y');
    $to_month = $to_date->format('m');
    $to_day   = $to_date->format('d');

    include_once RESOURCESPACE_BASE_PATH . "/include/reporting_functions.php";

    return do_report(
        ref: $report_ref,
        from_y: $from_year,
        from_m: $from_month,
        from_d: $from_day,
        to_y: $to_year,
        to_m: $to_month,
        to_d: $to_day,
        download: true,
        add_border: false,
        foremail: false,
        search_params: [],
        results_as_array: true
    );
}
