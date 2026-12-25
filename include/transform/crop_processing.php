<?php

/** Shared resource validation, preview generation and save operations for both transform pages. */

use Montala\ResourceSpace\CommandPlaceholderArg;

include_once __DIR__ . '/../boot.php';
$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
include_once __DIR__ . '/../authenticate.php';
include_once __DIR__ . '/../image_processing.php';
include_once __DIR__ . '/../slideshow_functions.php';

global $custom_cropper_preset_sizes, $cropper_use_filename_as_title;
global $replace_resource_preserve_option, $replace_resource_preserve_default;

$search     = getval("search","");
$offset     = getval("offset",0,true);
$order_by   = getval("order_by","");
$sort       = getval("sort","");
$k          = getval("k","");
$dl_key     = getval('dl_key', '');
// The entry page selects its layout; request parameters cannot switch the standalone page's layout.
$resource_image_panel = $resource_image_panel ?? false;

$reload_image   = getval('reload_image','') != '';
$reset          = getval('reset','') != '';
$saveaction     = getval("saveaction","");
$manage_slideshow_action = getval('manage_slideshow_action', '');

// Build view url for redirect
$urlparams = array(
    "ref"       =>  $ref,
    "search"    =>  $search,
    "offset"    =>  $offset,
    "order_by"  =>  $order_by,
    "sort"      =>  $sort,
    "k"         =>  $k
    );
$view_url = generateURL($baseurl_short . 'pages/view.php',$urlparams);

$resource=get_resource_data($ref);
if ($resource === false) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
resource_type_config_override($resource['resource_type']);

if ($resource_image_panel) {
    if (
        ($k !== '' && !internal_share_access())
        || get_resource_access($resource) != RESOURCE_ACCESS_FULL
        || resource_file_readonly($ref)
    ) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    if ($resource['lock_user'] > 0 && $resource['lock_user'] != $userref) {
        http_response_code(403);
        exit(escape(get_resource_lock_message($resource['lock_user'])));
    }
}

$processing_request = $saveaction !== '' || $reload_image;
if ($processing_request && !enforcePostRequest(getval('ajax', false))) {
    exit();
}

$access = get_resource_access($ref);
$edit_access = get_edit_access($ref, $resource['archive'], $resource);
$can_process_original = resource_original_processing_allowed($ref);
$can_download_transform = $can_process_original && !check_use_watermark($dl_key, $ref, 'download');

// An editor can still save permitted changes when a watermark prevents downloading the result.
if (!$can_process_original || (!$can_download_transform && !$edit_access && !checkperm('a'))) {
    $error = $lang['error-permissiondenied'];
    if (
        $access === RESOURCE_ACCESS_FULL && (int) $user_dl_limit > 0
        && get_user_downloads($userref, $user_dl_days) >= $user_dl_limit
    ) {
        $error = $lang['download_limit_error'];
    }
    if ($resource_image_panel || $processing_request) {
        http_response_code(403);
        exit(escape($error));
    }
    if (getval('ajax', '') !== '') {
        error_alert($error, true, 200); // Preserve standalone AJAX history.
        exit();
    }
    http_response_code(403);
    include __DIR__ . '/../header.php';
    $onload_message = ['title' => $lang['error'], 'text' => $error];
    include __DIR__ . '/../footer.php';
    exit();
}

$resource_image_mime = resource_image_toolbar_mime($resource);
if (!transform_supports_image($resource, $resource_image_mime)) {
    http_response_code(415);
    exit(escape($lang['error_resource_not_image_extension']));
}

$cropperestricted = in_array($usergroup, $cropper_restricteduse_groups);
$share_allows_changes = $k === '' || internal_share_access();
$may_change_resource = $share_allows_changes && $edit_access
    && (empty($resource['lock_user']) || $resource['lock_user'] == $userref);
$allowed_save_actions = [
    'download' => $can_download_transform,
    'alternative' => $may_change_resource && !$cropperestricted && $cropper_enable_alternative_files
        && resource_alternative_write_allowed($ref),
    'original' => $share_allows_changes && !$cropperestricted && $cropper_transform_original
        && resource_file_replace_allowed($ref, $resource),
    'preview' => $may_change_resource && can_upload_preview_image($ref),
    'slideshow' => $cropper_enable_replace_slideshow && !$cropperestricted && checkperm('a')
        && (in_array($manage_slideshow_action, ['add_new', 'replace'], true) || checkperm('t'))
        && $share_allows_changes
        && is_writable(__DIR__ . '/../../' . $homeanim_folder),
];

if ($saveaction !== '' && empty($allowed_save_actions[$saveaction])) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$sswidth = 1920;
$ssheight = 640;

$imversion = get_imagemagick_version();

// retrieve image paths for preview image and original file
$orig_ext = $resource["file_extension"];
hook('transformcropbeforegetsize');
$originalpath = get_resource_path($ref,true,'',false,$orig_ext);
debug(sprintf('[transform][pages/crop][line@%d] $originalpath = %s ', __LINE__, $originalpath));

$usesize    = "scr";
$useext     = "jpg";

if(file_exists($originalpath))
    {
    // For SVGs it is hard to determine the size (at the moment (PHP7 - 29/12/2017) getimagesize does not support it)
    // Note: if getSvgSize() can extract the width and height then the crop will work as expected, otherwise the output will
    // be the full size (ie. not cropped)
    if(strtoupper($orig_ext) == 'SVG')
        {
        list($origwidth, $origheight) = getSvgSize($originalpath);
        $usesize    = "";
        $useext     = $orig_ext;
        }
    else
        {
        $origsizes  = try_getimagesize($originalpath);
        if ($origsizes === false)
            {
            $identify_path = get_utility_path('im-identify');
            $identify_results = run_command(
                "{$identify_path} -format '%w,%h' originalpath",
                false,
                [
                    'originalpath' => new CommandPlaceholderArg($originalpath, 'is_valid_rs_path'),
                ]
            );
            if(preg_match("~\d+,\d+~",$identify_results))
                {
                $origsizes = explode(',',$identify_results);
                }
            else
                {
                error_alert($lang['error-resolution-zero'], false); 
                exit();
                }
            }
        $origwidth  = $origsizes[0];
        $origheight = $origsizes[1];
        }
    }
else
    {
    error_alert($lang["missing_file"]);
    exit();
    }

// Check if an uncropped preview exists
$previewsourcepath = $org = get_resource_path($ref,true,"original_copy",false,$useext);
debug(sprintf('[transform][pages/crop][line@%d] $org = %s ', __LINE__, $org));

if(!file_exists($org))
    {
    $previewsourcepath = get_resource_path($ref,true,$usesize,false,$useext);
    debug(sprintf('[transform][pages/crop][line@%d] $previewsourcepath = %s ', __LINE__, $previewsourcepath));
    if(!file_exists($previewsourcepath))
        {
        $previewsourcepath=get_preview_source_file($ref, $orig_ext, false, true,-1,!is_null($resource["file_path"]));
        debug(sprintf('[transform][pages/crop][line@%d] $previewsourcepath = %s ', __LINE__, $previewsourcepath));
        }
    }

// Check if preview is same aspect ratio as original
$predims = try_getimagesize($previewsourcepath);
$preratio = round($predims[0]/$predims[1],1);
$origratio = round($origwidth/$origheight,1);
if($preratio !== $origratio)
    {
    // The preview source file has been altered relative to the original. Use the original
    // instead because the final transform will use the original and any transformations will otherwise be incorrect
    $org = $previewsourcepath = $originalpath;
    }

// Get the actions that have been requested
$imgactions = array();
// Transformations must be carried out in the order the user performed them
$tfactions = getval("tfactions","");
debug(sprintf('[transform][pages/crop] $tfactions = %s ', $tfactions));
$imgactions["tfactions"] = explode(",",$tfactions);
$quarter_turns = array_intersect($imgactions['tfactions'], ['r90', 'r270']);
[$source_width, $source_height] = count($quarter_turns) % 2 === 0
    ? [$origwidth, $origheight]
    : [$origheight, $origwidth];

$imgactions["quality"] = getval("quality",100,true);
$imgactions["resolution"] = getval("resolution",0,true);
$imgactions["gamma"] = getval("gamma",50,true);
$imgactions["srgb"] = ($cropper_jpeg_rgb || ($cropper_srgb_option && getval("use_srgb","") != "")) && $saveaction != "original";

// The resource panel submits coordinates in original pixels. Older forms still need the 600px preview.
$original_pixels = getval('crop_units', '') === 'original';
$panel_save = $resource_image_panel && $saveaction !== '' && !$reload_image && $original_pixels;
$crop_pre_file = get_temp_dir(false, '') . '/transform_' . $ref . '_'
    . md5($username . date('Ymd') . $scramble_key) . '.jpg';

if (!$panel_save) {
    $preview = false;
    // Older open panels ignore previewUrl and reload the fixed 600px temporary file.
    if (
        $resource_image_panel && (!$reload_image || $original_pixels)
        && $saveaction === '' && $org !== $originalpath && $usesize === 'scr'
    ) {
        $preview = transform_view_preview($resource, $previewsourcepath, $org, $origwidth, $origheight);
    }
    if ($preview && $tfactions === '' && (int) $imgactions['gamma'] === 50) {
        $crop_pre_url = $preview['url'];
        $cropsizes = [$preview['width'], $preview['height']];
    } else {
        // Keep the same coordinate space when switching to a rotated, flipped or adjusted preview.
        $limit = $preview ? max($preview['width'], $preview['height']) : 600;
        $preview_actions = $imgactions;
        $preview_actions['new_width'] = $limit;
        $preview_actions['new_height'] = $limit;
        $preview_actions['preview'] = true;
        $generated = transform_file($preview['path'] ?? $previewsourcepath, $crop_pre_file, $preview_actions);
        if (!$generated) {
            if ($reload_image) {
                exit(json_encode(['message' => $lang['transform_preview_gen_error']]));
            }
            error_alert($lang['transform_preview_gen_error']);
            exit();
        }
        $crop_pre_url = generateURL($baseurl . '/pages/download.php', [
            'tempfile' => 'transform_' . $ref . '_' . date('Ymd') . '.jpg',
            'v' => hrtime(true),
        ]);
        $cropsizes = try_getimagesize($crop_pre_file);
    }

    if (!$cropsizes || !$cropsizes[0] || !$cropsizes[1]) {
        error_alert($lang['error-dimension-zero'], false);
        exit();
    }
    [$cropwidth, $cropheight] = $cropsizes;
    if ($reload_image) {
        exit(json_encode([
            'message' => 'SUCCESS',
            'sourceWidth' => (int) $source_width,
            'sourceHeight' => (int) $source_height,
            'previewUrl' => $crop_pre_url,
        ]));
    }
}

// Get parameters from Manage slideshow page
$manage_slideshow_id = getval('manage_slideshow_id', '');

$return_to_url = getval('return_to_url', '');

$terms_url = $baseurl_short."pages/terms.php?ref=".$ref;

if ($saveaction != '')
    {
    debug("[transform][pages/crop] save action triggered - $saveaction");

    $imgactions["repage"] = $cropper_use_repage;

    // Read the selection and its coordinate system together.
    $width       = getval('width',0,true);
    $height      = getval('height',0,true);
    $xcoord      = getval('xcoord',0,true);
    $ycoord      = getval('ycoord',0,true);
    // Get required size
    $new_width   = getval('new_width',0,true);
    $new_height  = getval('new_height',0,true);

    if ($width == 0 && $height == 0)
        {
        if (($new_width > 0 || $new_height > 0) || $cropperestricted)
            {
            // the user did not indicate a crop. presumably they are scaling
            $verb = $lang['scaled'];
            }
        elseif($new_width == 0 && $new_height == 0)
            {
            // No scaling - maybe just rotation/image tweaks
            $verb = $lang['tweaked'];
            }
        }
    elseif (!$cropperestricted)
        {
        $verb = $lang['cropped'];   

        $imgactions["crop"]        = true;
        // Get the crop selection
        $imgactions["xcoord"]      = $xcoord;
        $imgactions["ycoord"]      = $ycoord;
        $imgactions["height"]      = $height;
        $imgactions["width"]       = $width;
        // Required dimensions for new image
        $imgactions["new_height"]  = $new_height;
        $imgactions["new_width"]   = $new_width;
        $imgactions['cropwidth'] = $original_pixels ? $source_width : $cropwidth;
        $imgactions['cropheight'] = $original_pixels ? $source_height : $cropheight;
        }

    // Determine output format
    // prefer what the user requested. If nothing, look for configured default. If nothing, use same as original
    $new_ext = strtolower(getval("new_ext",""));
    if ($saveaction == "slideshow" || $saveaction == "preview")
        {
        $new_ext = "jpg";
        }
    elseif ($new_ext != "")
        {
        // is this an allowed extension?
        if (!in_array(strtoupper($new_ext),$cropper_formatarray))
            {
            $new_ext = strtolower($orig_ext);
            }
        }
    elseif (isset($cropper_default_target_format))
        {
        $new_ext = strtolower($cropper_default_target_format);
        }
    else
        {
        $new_ext = strtolower($orig_ext);
        }   

    // Set path to output file
    $tmpdir = get_temp_dir();
    if(!is_dir("$tmpdir/transform_plugin"))
        {
        // If it does not exist, create it.
        mkdir("$tmpdir/transform_plugin", 0777);
        }
    
    $newpath = "$tmpdir/transform_plugin/download_" . $ref . uniqid() . "." . $new_ext;

    if ($use_system_icc_profile_config && $saveaction != "original")
        {
        $imgactions = array_merge($imgactions, transform_apply_icc_profile($ref, $originalpath));
        }

    // Perform the actual transformation
    $transformed = transform_file($originalpath, $newpath, $imgactions);

    // Only a successful preview replacement needs an unedited source for future sessions.
    // An unused backup can prevent reuse of the resource preview after a failed save.
    if ($transformed && $saveaction === 'preview' && !file_exists($org) && !copy($previewsourcepath, $org)) {
        try_unlink($newpath);
        $transformed = false;
    }

    if($transformed)
        {
        // get final pixel dimensions of resulting file
        $newfilesize = filesize_unlimited($newpath);
        $newfiledimensions = try_getimagesize($newpath);
        $newfilewidth = $newfiledimensions[0];
        $newfileheight = $newfiledimensions[1];

        $name       = getval("filename","");
        $filename   = safe_file_name($name);

        if ($cropper_use_filename_as_title) 
            {
            if(trim((string)$filename) == "")
                {
                // Compute a file name using file naming configuration
                $filename = get_download_filename($ref, "", 0, $new_ext);
                }
            else
                {
                $filename .= "." . $new_ext;                    
                }
            }
        else
            {
            if (trim((string)$filename) == "")
                {
                $filename = $ref . "_" . strtolower($lang['transformed']);
                }
            $filename .= "." . $new_ext;
            }

        // Use the resultant file as requested
        if ($saveaction == "alternative")
            {
            $description    = getval("description","");
            $alt_type       = getval('alt_type','');
            $mpcalc = round(($newfilewidth*$newfileheight)/1000000,1);
            $mptext = $mpcalc == 0 ? "" : " ($mpcalc " . $lang["megapixel-short"] . ")";
            
            $description .= (trim($description) == "" ? "": " - " ) . $newfilewidth . " x " . $newfileheight . " " . $lang['pixels'] . " " . $mptext;
                        
            $newfile = add_alternative_file($ref,$name,$description,$filename,$new_ext,$newfilesize,$alt_type);
            $altpath = get_resource_path($ref, true, "", true, $new_ext, -1, 1, false, "", $newfile);
            rename($newpath,$altpath);
            resource_log($ref,'b','',"$new_ext " . strtolower($verb) . " to $newfilewidth x $newfileheight");
            create_previews($ref,false,$new_ext,false,false,$newfile);
            if (!$resource_image_panel) {
                redirect($view_url);
                exit();
            }
            }
        elseif ($saveaction == "original")
            {
            // Disable offline job queue so that the new resource previews are generated immediately 
            $offline_job_queue = false;
            // Replace the original file with the cropped file in newpath
            // By default keep original as alternative file. To prevent this $replace_resource_preserve_option must be enabled and the user select not to.
            $keep_original = true;
            if ($replace_resource_preserve_option && getval("keep_original", "") == "")
                {
                $keep_original = false;
                }
                
            $success = replace_resource_file($ref,$newpath,true,false,$keep_original);

            if (!$success)
                {
                $onload_message = array("title" => $lang["error"],"text" =>str_replace("%res",$ref,$lang['error-transform-failed']));
                }
            else
                {
                // Original file has been updated so remove original_copy as invalid now
                $is_original_copy_file = ($org != $originalpath && mb_strpos($org, 'original_copy', mb_strrpos($org, '/')) !== false);
                if ($is_original_copy_file && file_exists($org)) 
                    {
                    unlink($org);
                    }
                }
            hook("transformcropafterreplaceoriginal");

            if ($resource_image_panel && $success) {
                header('Content-Type: application/json');
                exit(json_encode(['resourceImagePanelComplete' => true]));
            }
            if ($resource_image_panel) {
                http_response_code(422);
                exit(escape($onload_message['text']));
            }
            if('' !== $return_to_url)
                {
                redirect($return_to_url);
                }

            redirect($view_url);
            exit();
            }
        elseif ($saveaction == "slideshow")
            {
            # Produce slideshow.
            $sequence = getval("sequence", 0, true);
            if ($sequence == 0)
                {
                error_alert($lang['error_slideshow_invalid'], false);
                exit();
                }

            if(file_exists(__DIR__ . '/../../' . $homeanim_folder . '/' . $sequence . '.jpg') &&
                !is_writable(__DIR__ . '/../../' . $homeanim_folder . '/' . $sequence . '.jpg'))
                {
                error_alert(str_replace("[path]",realpath(__DIR__ . '/../../' . $homeanim_folder), $lang['error-file-permissions']));
                exit();
                }
            rename($newpath,__DIR__ . "/../../".$homeanim_folder."/" . $sequence . ".jpg");
            set_slideshow($sequence, $ref);
            if (is_file($crop_pre_file)) {
                unlink($crop_pre_file);
            }
            redirect($baseurl_short . "pages/home.php");
            exit();
            }
        elseif ($saveaction == "download")
            {
            // Move file to user's temp location and then redirect to download via terms/usage
            $randstring=md5(rand() . microtime());
            $dlfile = get_temp_dir(false,'user_downloads') . "/" . $ref . "_" . md5($username . $randstring . $scramble_key) . "." . $new_ext;
            rename($newpath,$dlfile);
            
            $download_url = generateURL($baseurl_short . "pages/download.php", 
            [
                "userfile" => $ref . "_" . $randstring . "." . $new_ext,
                "filename" => strip_extension($filename) 
            ]);

            $dlurl = generateURL($baseurl_short . "pages/download_progress.php", ['url' => $download_url, 'ref' => $ref]);
            if ($download_usage)
                {
                $dlurl = generateURL("pages/download_usage.php",["url" => $dlurl]);
                }
            $url_params["url"]=$dlurl;
            $redirect_to_terms_url=generateURL("pages/terms.php",$url_params);
            redirect($redirect_to_terms_url);
            exit();
            }
        elseif ($saveaction == "preview")
            {
            $pretmp = get_resource_path($ref,true,"tmp",true,"jpg");
            $result = rename($newpath, $pretmp);
            # Create previews
            create_previews($ref,false,"jpg",true);
            if (!$resource_image_panel) {
                redirect($view_url);
                exit();
            }
            }
        hook("aftercropfinish");

        if ($resource_image_panel) {
            header('Content-Type: application/json');
            exit(json_encode(['resourceImagePanelComplete' => true]));
        }
        if ('' !== $return_to_url) {
            redirect($return_to_url);
        }
        // send user back to view page
        redirect($view_url);
        exit();
        }
    else
        {
        $message = str_replace('%res', $ref, $lang['error-transform-failed']);
        if ($resource_image_panel) {
            http_response_code(500);
            exit(escape($message));
        }
        $onload_message = ['title' => $lang['error'], 'text' => $message];
        }
    }

// get resource info
$resource = get_resource_data($ref);

if ((int) $resource['has_image'] === RESOURCE_PREVIEWS_NONE) {
    echo escape($lang['noimagefound']);
    exit;
}
