<?php

/*
Job handler to fetch files from a local path  for batch replacement of resources

Requires the following job data:-
$job_data['import_path'] - Folder to scan for files to import
*/

global $lang, $baseurl_short, $offline_job_delete_completed, $fstemplate_alt_threshold;
global $notify_on_resource_change_days, $replace_batch_existing;

$local_path     = $job_data['import_path'];
$minref         = $job_data['batch_replace_min'];
$maxref         = $job_data['batch_replace_max'];
$collectionid   = $job_data['batch_replace_col'];
$filename_field = $job_data['filename_field'];
$no_exif         = ($job_data['no_exif'] == "yes") ? true : false ;

$allowed = local_batch_replace_allowed($collectionid, false);
if (!$allowed || !is_dir($local_path)) {
    job_queue_update($jobref, $job_data, STATUS_ERROR);
    $reason = $allowed ? $lang['error_file_upload_cond-InvalidUploadPath'] : $lang['error-permissiondenied'];
    message_add($job['user'], $lang['replaceresourcebatch'] . ': ' . $reason);
    return;
}

$logtext = array();

include_once __DIR__ . '/../image_processing.php';

if (!isset($collectionid) || $collectionid == 0) {
    $conditions = array();
    $minref = max((int)($minref), $fstemplate_alt_threshold);
    $firstref = max($fstemplate_alt_threshold, $minref);

    $sql_params = array("i", $minref);
    $sql_condition = "";

    if ($maxref > 0) {
        $sql_condition = " AND ref <= ?";
        $sql_params = array_merge($sql_params, array("i", (int)$maxref));
    }

    $replace_resources = ps_array("SELECT ref value FROM resource WHERE ref >= ? " . $sql_condition . " ORDER BY ref ASC", $sql_params, 0);
    $logtext[] = "Replacing files for resource IDs. Min ID: " . $minref  . (($maxref > 0) ? " Max ID: " . $maxref : "");
} else {
    $replace_resources = get_collection_resources($collectionid);
    $logtext[] = "Replacing resources within collection " . $collectionid . " only";
}


$logtext[] = "Embedded (EXIF) data extraction: " . ($no_exif ? "OFF" : "ON");
$replaced = array();
$errors = array();

$foldercontents = new DirectoryIterator($local_path);
foreach ($foldercontents as $objectindex => $object) {
    if ($object->isDot() || $object->isDir() || !($object->isReadable())) {
        continue;
    }

    $filename   = $object->getFilename();
    $extension  = $object->getExtension();
    $full_path = $local_path . DIRECTORY_SEPARATOR . $filename;

    // get resource by $filename_field
    if ($filename_field != 0) {
        $target_resources = ps_array("SELECT resource value FROM resource_node rn LEFT JOIN node n ON n.ref = rn.node WHERE n.resource_type_field = ? AND n.name = ?", ["i", $filename_field, "s", $filename], "");

        $valid_resources = array_values(array_intersect($target_resources, $replace_resources));

        if ($valid_resources === []) {
            $errors[] = "Failed to find matching file for: " . $filename;
            continue;
        }
        if (count($valid_resources) > 1 && !$replace_batch_existing) {
            $errors[] = "ERROR - multiple resources found with filename '{$filename}'. Resource IDs : "
                . implode(",", $valid_resources);
            continue;
        }
    } else {
        $targetresource = $object->getBasename("." . $extension);
        $ref = (int) $targetresource;
        if ($ref <= 0 || (string) $ref !== $targetresource || !in_array($ref, $replace_resources)) {
            $errors[] = "ERROR - no ref matching filename: '" . $filename . "', id: " . $targetresource;
            continue;
        }
        $valid_resources = [$ref];
    }

    $copy_error = false;
    foreach (local_batch_replace_targets($valid_resources, $errors, $copy_error) as $valid_resource) {
        $rsfile = get_resource_path($valid_resource, true, '', true, $extension, for_write: true);
        try {
            $filesize = filesize_unlimited($full_path);
            $success = $filesize !== false && store_resource_file($full_path, $rsfile, expected_size: $filesize);
        } catch (Exception $e) {
            $success = false;
            $errors[] = "ERROR - Copy operation failed for {$full_path} : " . $e->getMessage();
        }
        if (!$success) {
            $errors[] = "Failed to copy file from : " . $full_path;
            $copy_error = true;
            continue;
        }

        retire_legacy_svg($rsfile, $extension);
        ps_query(
            "UPDATE resource SET file_extension = LOWER(?) WHERE ref = ?",
            ["s", $extension, "i", $valid_resource]
        );
        resource_log($valid_resource, "u", 0);
        if (!$no_exif) {
            extract_exif_comment($valid_resource, $extension);
        }
        create_previews($valid_resource, false, $extension);
        if ($notify_on_resource_change_days != 0) {
            notify_resource_change($valid_resource);
        }
        $replaced[] = $valid_resource;
    }
    if (!$copy_error) {
        try_unlink($full_path);
    }
}

$logtext[] = "Replaced " . count($replaced) . " resource files: -";

if (count($replaced) > 0) {
    $logtext[] = "Replaced resource files for IDs:";
    $logtext[] = implode(",", $replaced);
}

if (count($errors) > 0) {
    $logtext[] = "ERRORS: -";
    $logtext = array_merge($logtext, $errors);
    job_queue_update($jobref, $job_data, STATUS_ERROR);
} else {
    if ($offline_job_delete_completed) {
        job_queue_delete($jobref);
    } else {
        job_queue_update($jobref, $job_data, STATUS_COMPLETE);
    }
    $jobsuccess = true;
}

echo " --> " . implode("\n --> ", $logtext) . "\n";
message_add($job["user"], implode("<br />", $logtext), (count($replaced) > 0) ? $baseurl_short . "pages/search.php?search=!list" . implode(":", $replaced) : "");
