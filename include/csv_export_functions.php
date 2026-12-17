<?php

/**
 * Functions used (mostly) to generate the content needed for CSV files
 */

/**
 * Fetch the ordered resource references for an immediate or queued metadata export.
 *
 * @param string $search Search terms or special search.
 * @param string $restypes Resource type filter.
 * @param string $order_by Requested sort field.
 * @param string $archive Workflow filter.
 * @param string $sort Sort direction.
 * @param mixed $access Optional access filter.
 * @return array Visible resource references in export order.
 */
function csv_export_resource_refs($search, $restypes, $order_by, $archive, $sort, $access): array
{
    // A native result can be read as a flat column without repeating a large sort for
    // each offset. Other providers can require paging and their own result handling.
    if (
        !str_contains($search, '!')
        && get_hook_functions('external_search') === []
        && get_hook_functions('search_provider_select') === []
        && get_hook_functions('search_provider') === []
        && get_hook_functions('alternativeresults') === []
        && get_hook_functions('modifyfetchrows') === []
    ) {
        return search_resource_ids($search, $restypes, $archive, $sort, access: $access, order_by: $order_by);
    }

    $refs = [];
    $offset = 0;
    do {
        $page = do_search(
            $search,
            $restypes,
            $order_by,
            $archive,
            [$offset, SYSTEM_CSV_SEARCH_CHUNK_SIZE],
            $sort,
            stats_logging: false,
            return_refs_only: true,
            access: $access
        );
        if (empty($page['data'])) {
            break;
        }
        foreach (array_column($page['data'], 'ref') as $ref) {
            $refs[] = $ref;
        }
        $offset += SYSTEM_CSV_SEARCH_CHUNK_SIZE;
    } while ($offset < $page['total']);
    return $refs;
}

/**
* Generates the CSV content of the metadata for resources passed in the array
* The CSV is echoed to output for direct download or saved to a file
*
* @param array  $resources  array of resource ids to create a CSV for
* @param bool   $personal   flag to include only fields expected to include personal data
* @param bool   $alldata    flag to include extra data from the resource table
* @param string $outputfile optional file path to output CSV to
*
* @return bool|void TRUE if the file has been created, void if the data has been sent as a direct download
*/
function generateResourcesMetadataCSV(array $resources, $personal = false, $alldata = false, $outputfile = "")
{
    global $lang, $csv_export_add_original_size_url_column, $file_checksums, $k,
        $csv_export_add_data_fields;

    // Direct downloads use the request output stream. Jobs and ZIPs retain their named file.
    $download = trim((string) $outputfile) === '';
    $tempcsv = $download ? 'php://output' : $outputfile;

    $csv_field_headers      = array();
    $csvoptions = ['csvexport' => true, 'personal' => $personal, 'alldata' => $alldata, 'values_only' => true];
    $allfields = get_resource_type_fields("", "order_by", "asc");
    $cache_location = get_temp_dir();
    $cache_data = array();
    $resource_type_names = array_column(get_resource_types(), 'name', 'ref');
    $field_restypes = get_resource_type_field_resource_types();

    $batch_size = 2000;

    $csv_field_headers["resource_type"] = $lang["resourcetype"];
    $csv_field_headers["status"] = $lang['status'];
    $csv_field_headers["created_by"] = $lang["contributedby"];
    if ($alldata) {
        $csv_field_headers["access"] = $lang['access'];
    }
    if ($file_checksums && $alldata) {
        $csv_field_headers["file_checksum"] = $lang["filechecksum"];
    }
    // Add original size URL column
    if ($csv_export_add_original_size_url_column) {
        $csv_field_headers['original_link'] = $lang['collection_download_original'];
    }

    for ($offset = 0; $offset < count($resources); $offset += $batch_size) {
        $batch = array_slice($resources, $offset, $batch_size);
        $resources_fields_data = array();
        $resource_data_array = get_resource_data_batch($batch);
        $fullresdata = get_resource_field_data_batch($resource_data_array, true, $k != '', true, $csvoptions);
        foreach ($batch as $resource) {
            $resdata = isset($resource_data_array[$resource]) ? $resource_data_array[$resource] : false;
            if (!$resdata || checkperm("T" . $resdata["resource_type"])) {
                continue;
            }
            $access = get_resource_access($resdata);
            if (!in_array($access, [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true)) {
                continue;
            }

            // Add resource type
            $type = $resdata['resource_type'];
            $resources_fields_data[$resource]['resource_type'] = $type == 999
                ? get_resource_type_name($type)
                : ($resource_type_names[$type] ?? get_resource_type_name($type));

            // Add resource status
            $resources_fields_data[$resource]['status'] = $lang["status{$resource_data_array[$resource]['archive']}"] ?? $lang['unknown'];

            if ($alldata) {
            // Add resource access
                $resources_fields_data[$resource]['access'] = $lang["access{$resource_data_array[$resource]['access']}"] ?? $lang['unknown'];
            }

            // Add contributor
            $udata = get_user($resdata["created_by"]);
            if ($udata !== false) {
                $resources_fields_data[$resource]["created_by"] = (trim($udata["fullname"] ?? "") != "" ? $udata["fullname"] :  $udata["username"]);
            }

            if ($alldata) {
                if (isset($csv_export_add_data_fields)) {
                    foreach ($csv_export_add_data_fields as $addfield) {
                        $resources_fields_data[$resource][$addfield["column"]] = $resdata[$addfield["column"]];
                        $csv_field_headers[$addfield["column"]] = $addfield["title"];
                    }
                }
                if ($file_checksums) {
                    $resources_fields_data[$resource]["file_checksum"] = $resdata["file_checksum"];
                }
            }

            foreach ($allfields as $restypefield) {
                if (
                    metadata_field_view_access($restypefield["ref"])
                    && !($access === RESOURCE_ACCESS_RESTRICTED && $restypefield['hide_when_restricted'])
                    &&
                        (!$personal || $restypefield["personal_data"])
                    &&
                        ($alldata || $restypefield["include_in_csv_export"])
                    &&
                        (
                        isset($field_restypes[$restypefield["ref"]]) && in_array($resdata["resource_type"], $field_restypes[$restypefield["ref"]])
                        )
                ) {
                    if (!isset($csv_field_headers[$restypefield["ref"]])) {
                        $csv_field_headers[$restypefield["ref"]] = $restypefield['title'];
                    }
                    $field = $restypefield['ref'];
                    if (isset($fullresdata[$resource][$field])) {
                        $resources_fields_data[$resource][$field] = $fullresdata[$resource][$field];
                    }
                }
            }

            // Original links must follow the same permission decision as a direct download.
            if (
                $csv_export_add_original_size_url_column
                && $access === RESOURCE_ACCESS_FULL
                && resource_download_allowed($resource, '', (int) $resdata['resource_type'])
            ) {
                $filepath      = get_resource_path($resource, true, '', false, $resdata['file_extension'], -1, 1, false, '', -1, false);
                $original_link = get_resource_path($resource, false, '', false, $resdata['file_extension'], -1, 1, false, '', -1, false);
                if (file_exists($filepath)) {
                    $resources_fields_data[$resource]['original_link'] = $original_link;
                }
            }
        }

        if (count($resources_fields_data) > 0) {
            // Headers depend on all batches. Keep each batch private to this export.
            $cache_file = $cache_location . '/csv_export_' . generateSecureKey(32) . '.json';
            file_put_contents($cache_file, json_encode($resources_fields_data));
            $cache_data[] = $cache_file;
        }
    }

    unset($batch, $resource_data_array, $fullresdata, $resources_fields_data);
    $csv_field_headers = array_unique($csv_field_headers);

    // Header
    $header = "\"" . $lang['resourceids'] . "\",\"" . implode('","', $csv_field_headers) . "\"\n";
    file_put_contents($tempcsv, $header);

    // Results
    foreach ($cache_data as $cache_file) {
        $filedata = "";
        $resources_fields_data = array();
        if (file_exists($cache_file)) {
            $resources_fields_data = json_decode(file_get_contents($cache_file), true);
        }
        if (is_null($resources_fields_data)) {
            $resources_fields_data = array();
        }

        foreach ($resources_fields_data as $resource_id => $resource_fields) {
            // First column will always be Resource ID
            $csv_row = $resource_id . ',';

            // Field values
            foreach ($csv_field_headers as $column_header => $column_header_title) {
                if (!array_key_exists($column_header, $resource_fields)) {
                    $csv_row .= '"",';
                    continue;
                }

                $value = i18n_get_translated($resource_fields[$column_header]);
                $csv_row .= '"' . str_replace('"', '""', $value) . '",';
            }

            $csv_row = rtrim($csv_row, ',');
            $csv_row .= "\n";
            $filedata .= $csv_row;
        }

        // Add this data to the file and delete disk copy of array
        file_put_contents($tempcsv, $filedata, FILE_APPEND);
        if (file_exists($cache_file)) {
            unlink($cache_file);
        }
    }

    if (!$download) {
        // Data has been saved to file, just return
        return true;
    }
}

/**
* Generates the file content when exporting nodes
*
* @param array   $field        Array containing field information (as retrieved by get_field)
* @param boolean $send_headers If true, function sends headers used for downloading content. Default is set to false
*
* @return mixed
*/
function generateNodesExport(array $field, $parent = null, $send_headers = false)
{
    global $lang, $FIXED_LIST_FIELD_TYPES;

    if (0 === count($field) || !isset($field['ref']) || !isset($field['type'])) {
        trigger_error('Field array cannot be empty. generateNodesExport() requires at least "ref" and "type" indexes!');
    }

    if (!in_array($field['type'], $FIXED_LIST_FIELD_TYPES)) {
        return false;
    }

    $return = '';
    $nodes  = get_nodes($field['ref'], $parent);

    foreach ($nodes as $node) {
        $return .= "{$node['name']}\r\n";
    }

    log_activity("{$lang['export']} metadata field options - field {$field['ref']}", LOG_CODE_DOWNLOADED);

    if ($send_headers) {
        header('Content-type: application/octet-stream');
        header("Content-disposition: attachment; filename=field{$field['ref']}_nodes_export.txt");

        echo $return;

        ob_flush();
        exit();
    }

    return $return;
}
