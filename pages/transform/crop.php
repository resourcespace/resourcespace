<?php

use Montala\ResourceSpace\CommandPlaceholderArg;

include_once "../../include/boot.php";
include_once "../../include/authenticate.php";
if (!$transform) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
include_once "../../include/image_processing.php";
include_once "../../include/slideshow_functions.php";

global $cropper_allowed_extensions, $custom_cropper_preset_sizes, $cropper_use_filename_as_title;
global $replace_resource_preserve_option, $replace_resource_preserve_default;

$ref        = getval("ref",0,true);
$search     = getval("search","");
$offset     = getval("offset",0,true);
$order_by   = getval("order_by","");
$sort       = getval("sort","");
$k          = getval("k","");
$dl_key     = getval('dl_key', '');

$reload_image   = getval('reload_image','') != '';
$reset          = getval('reset','') != '';
$saveaction     = getval("saveaction","");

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
if ($resource===false || $ref <= 0)
    {    
    error_alert($lang['resourcenotfound']);
    exit();
    }

if (!in_array(strtoupper($resource['file_extension']), $cropper_allowed_extensions)) 
    {
    error_alert($lang['error_resource_not_image_extension'] . ' (' . implode(', ', $cropper_allowed_extensions) . ')');
    exit();
    }

# Load edit access level
$edit_access=get_edit_access($ref);
$access     =get_resource_access($ref);
$can_process_original = resource_original_processing_allowed((int) $ref);
$can_download_transform = $can_process_original
    && !check_use_watermark($dl_key, $ref, 'download');

$cropperestricted = in_array($usergroup,$cropper_restricteduse_groups);

$sswidth = 1920; 
$ssheight = 640;

$blockcrop = false;

// Check sufficient access
if (
    $access != 0
    || !$can_process_original
    || (!$can_download_transform && !$edit_access && !checkperm('a'))
    || ($saveaction == "original" && !$edit_access)
)
    {
    $blockcrop= true;
    $error = $lang['error-permissiondenied'];
    }
elseif(intval($user_dl_limit) > 0)
    {
    $download_limit_check = get_user_downloads($userref,$user_dl_days);
    if($download_limit_check >= $user_dl_limit)
        {
        $blockcrop= true;
        $error = $lang['download_limit_error'];
        }
    }

if($blockcrop)
    {
    if(getval("ajax","") != "")
        {
        error_alert($error, true, $saveaction === '' ? 200 : 403);
        }
    else
        {
        http_response_code(403);
        include "../../include/header.php";
        $onload_message = array("title" => $lang["error"],"text" => $error);
        include "../../include/footer.php";    
        }
    exit();
    }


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

$imgactions["quality"] = getval("quality",100,true);
$imgactions["resolution"] = getval("resolution",0,true);
$imgactions["gamma"] = getval("gamma",50,true);
$imgactions["srgb"] = ($cropper_jpeg_rgb || ($cropper_srgb_option && getval("use_srgb","") != "")) && $saveaction != "original";

// Generate a preview image for the operation if it doesn't already exist
$crop_pre_file = get_temp_dir(false,'') . "/transform_" . $ref . "_" . md5($username . date("Ymd",time()) . $scramble_key) . ".jpg";
$crop_pre_url = $baseurl . "/pages/download.php?tempfile=transform_" . (int) $ref . "_" . date("Ymd",time()) . ".jpg";

$preview_actions = $imgactions;
$preview_actions["new_width"] = 600;
$preview_actions["new_height"] = 600;
$preview_actions["preview"] = true;

debug(sprintf('[transform][pages/crop][line@%d] $previewsourcepath = %s ', __LINE__, $previewsourcepath));
debug(sprintf('[transform][pages/crop][line@%d] $crop_pre_file = %s ', __LINE__, $crop_pre_file));
$generated = transform_file($previewsourcepath,$crop_pre_file, $preview_actions);

if($reload_image)
    {
    if($generated)
        {
        $response['message'] = "SUCCESS";
        }
    else
        {
        $response['message'] = $lang["transform_preview_gen_error"];            
        }
    exit(json_encode($response));            
    }
elseif(!$generated)
    {
    error_alert($lang["transform_preview_gen_error"]);
    exit();
    }

$cropsizes = false;

if(file_exists($crop_pre_file))
    {
    $cropsizes  = try_getimagesize($crop_pre_file);
    }
else
    {
    error_alert($lang['error-preview-missing'], false); 
    exit();
    }

if($cropsizes)
    {
    $cropwidth  = $cropsizes[0];
    $cropheight = $cropsizes[1];
    }
else
    {
    error_alert($lang['error-dimension-zero'], false); 
    exit();
    }

# check that crop width and crop height are > 0
if ($cropwidth == 0 || $cropheight == 0)
    {
    error_alert($lang['error-dimension-zero'], false); 
    exit();   
    }


// Get parameters from Manage slideshow page
$manage_slideshow_action = getval('manage_slideshow_action', '');
$manage_slideshow_id = getval('manage_slideshow_id', '');

$return_to_url = getval('return_to_url', '');

$terms_url = $baseurl_short."pages/terms.php?ref=".$ref;

$is_resource_template = resource_file_readonly($ref);

if ($saveaction != '' && enforcePostRequest(false))
    {
    debug("[transform][pages/crop] save action triggered - $saveaction");

    if (
        !$can_process_original
        || ($saveaction == 'download' && !$can_download_transform)
        || ($saveaction == 'alternative' && !resource_alternative_write_allowed((int) $ref))
        || (in_array($saveaction, ['original', 'preview']) && (!$edit_access || $is_resource_template))
    ) {
        error_alert($lang['error-permissiondenied'], true, 403);
        exit();
    }

    if ($is_resource_template && !in_array($saveaction, array('download', 'slideshow', 'alternative'))) {
        exit(escape($lang['error-permissiondenied']));
    }

    $imgactions["repage"] = $cropper_use_repage;

    // Get values from crop selection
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
        // Get crop selection info
        $imgactions["xcoord"]      = $xcoord;
        $imgactions["ycoord"]      = $ycoord;
        $imgactions["height"]      = $height;
        $imgactions["width"]       = $width;
        // Required dimensions for new image
        $imgactions["new_height"]  = $new_height;
        $imgactions["new_width"]   = $new_width;
        // Pass dimensions of crop preview to allow calculations
        $imgactions["cropheight"]  = $cropheight; 
        $imgactions["cropwidth"]   = $cropwidth; 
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

    if (($saveaction == "original" && !$edit_access) || ($saveaction == "slideshow" && !checkperm('a')))
        {
        error_alert($lang['error-permissiondenied'], true,200);
        exit();
        }

    // Set path to output file
    $tmpdir = get_temp_dir();
    if(!is_dir("$tmpdir/transform_plugin"))
        {
        // If it does not exist, create it.
        mkdir("$tmpdir/transform_plugin", 0777);
        }
    
    $newpath = "$tmpdir/transform_plugin/download_" . $ref . uniqid() . "." . $new_ext;

    // Preserve original file preview (source) in case transforms are used for previews
    if(!file_exists($org) && $saveaction != "original")
        {
        debug("[transform][pages/crop] copy($previewsourcepath, $org)");
        copy($previewsourcepath, $org);
        }

    if ($use_system_icc_profile_config && $saveaction != "original")
        {
        $imgactions = array_merge($imgactions, transform_apply_icc_profile($ref, $originalpath));
        }

    // Perform the actual transformation
    $transformed = transform_file($originalpath, $newpath, $imgactions);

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
        if ($saveaction == "alternative" && $cropper_enable_alternative_files)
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
            redirect($view_url);
            exit();
            }
        elseif ($saveaction == "original" && $cropper_transform_original && $edit_access && !$cropperestricted)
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

            if('' !== $return_to_url)
                {
                redirect($return_to_url);
                }

            redirect($view_url);
            exit();
            }
        elseif ($saveaction == "slideshow" && !$cropperestricted && checkperm('a'))
            {
            # Produce slideshow.
            $sequence = getval("sequence", 0, true);
            if ($sequence == 0)
                {
                error_alert($lang['error_slideshow_invalid'], false);
                exit();
                }

            if(!checkperm('a'))
                {
                $onload_message = array("title" => $lang["error"],"text" =>$lang['error-permissiondenied']);
                }

            if(file_exists(__DIR__ . '/../../' . $homeanim_folder . '/' . $sequence . '.jpg') &&
                !is_writable(__DIR__ . '/../../' . $homeanim_folder . '/' . $sequence . '.jpg'))
                {
                error_alert(str_replace("[path]",realpath(__DIR__ . '/../../' . $homeanim_folder), $lang['error-file-permissions']));
                exit();
                }
            rename($newpath,__DIR__ . "/../../".$homeanim_folder."/" . $sequence . ".jpg");
            set_slideshow($sequence, $ref);
            unlink($crop_pre_file);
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
            redirect($view_url);
            exit();
            }
        hook("aftercropfinish");

        // If other pages request us to go back to them rather then on the view page, do so
        if('' !== $return_to_url)
            {
            redirect($return_to_url);
            }

        // send user back to view page
        redirect($view_url);
        exit();
        }
    else
        {
        $onload_message = array("title" => $lang["error"],"text" =>str_replace("%res",$ref,$lang['error-transform-failed']));
        }
    }

// get resource info
$resource = get_resource_data($ref);

// retrieve path to image and figure out size we're using
if ((int) $resource["has_image"] !== RESOURCE_PREVIEWS_NONE)
    {
    if (!file_exists($crop_pre_file))
        {
        error_alert($lang['noimagefound']);
        exit();
        }
    }
else
    {
    echo escape($lang['noimagefound']);
    exit;
    }

include "../../include/header.php";

if (strpos($return_to_url, "pages/admin/admin_manage_slideshow.php") !== false)
    {
    // Arrived from Manage slideshow page
    $links_trail = array(
        array(
            'title' => $lang["systemsetup"],
            'href'  => $baseurl_short . "pages/admin/admin_home.php"
        ),
        array(
            'title' => $lang["manage_slideshow"],
            'href'  => $baseurl_short . "pages/admin/admin_manage_slideshow.php",
        )
    );
    }
else
    {
    $links_trail = array(
        array(
            'title' => $lang["backtoview"] . " #" . $ref,
            'href'  => $view_url,
        )
    );
    }

$title = $saveaction === 'original' ? $lang['imagetoolstransformoriginal'] : $lang['imagetoolstransform'];
$links_trail[] = ['title' => $title, 'help' => 'plugins/transform'];
$blurb = $cropperestricted ? $lang['transformblurbrestricted']
    : ($saveaction === 'original' ? $lang['transformblurb-original'] : $lang['transformblurb']);
?>
<div class="transform-page">
    <?php render_admin_page_header($title, $links_trail); ?>
    <div class="main-content transform-editor">
        <p class="transform-instructions"><?php echo strip_tags_and_attributes($blurb); ?></p>
        <div id="cropdiv">
            <div id="cropimgdiv"<?php if (!$cropperestricted) { ?> onmouseover="unfocus_widths();"<?php } ?>>
                <div id="crop_imgholder" style="width: <?php echo (int) $cropwidth; ?>px;
                    aspect-ratio: <?php echo (int) $cropwidth . ' / ' . (int) $cropheight; ?>;">
                    <img alt="" src="<?php echo escape($crop_pre_url . '&v=' . time()); ?>" id="cropimage">
                </div>
            </div>
    <?php
        
    if(!$cropperestricted)
        {
        ?>
        <script>
        var cropper = null;
        var restoreCrop = false;
        var selection = null;
        var tfactions = [];

        function writeCrop(data) {
            const form = document.imagetools_form;
            form.xcoord.value = data.x;
            form.ycoord.value = data.y;
            form.width.value = data.width;
            form.height.value = data.height;
        }

        function attachCropper(data = null) {
            const form = document.imagetools_form;
            form.lastWidthSetting.value = form.new_width.value;
            form.lastHeightSetting.value = form.new_height.value;
            const ratio = Number(form.new_width.value) / Number(form.new_height.value);
            if (cropper) {
                cropper.setAspectRatio(Number.isFinite(ratio) && ratio > 0 ? ratio : NaN);
                return;
            }
            cropper = new Cropper(document.getElementById('cropimage'), {
                viewMode: 1,
                aspectRatio: Number.isFinite(ratio) && ratio > 0 ? ratio : NaN,
                autoCrop: false,
                movable: false,
                rotatable: false,
                scalable: false,
                zoomable: false,
                toggleDragModeOnDblclick: false,
                checkOrientation: false,
                minContainerWidth: 0,
                minContainerHeight: 0,
                ready() {
                    if (data && data.width && data.height) {
                        this.cropper.crop().setData(data);
                    }
                },
                crop() {
                    writeCrop(this.cropper.getData(true));
                }
            });
        }

        function removeCropper() {
            cropper.destroy();
            cropper = null;
            writeCrop({x: 0, y: 0, width: 0, height: 0});
        }

            function unfocus_widths()
                {
                document.getElementById('new_width').blur();
                document.getElementById('new_height').blur();
                }

            function evaluate_values()
                {
                // do we need to redraw the cropper?
                if (
                    (document.getElementById('new_width').value == document.getElementById('lastWidthSetting').value && document.getElementById('new_height').value == document.getElementById('lastHeightSetting').value) 
                    || (document.getElementById('lastWidthSetting').value == '' && document.getElementById('new_width').value == '') 
                    || (document.getElementById('lastHeightSetting').value == '' && document.getElementById('new_height').value == '') 
                    )
                    {
                    return true;
                    }
                else
                    {
                    attachCropper();
                    return true;
                    }
                }
            
            function validate_transform(theform)
                {
                <?php
                if (!$cropper_allow_scale_up) 
                    { ?>
                    if (Number(theform.new_width.value) > Number(theform.origwidth.value) || Number(theform.new_height.value) > Number(theform.origheight.value))
                        {
                        alert('<?php echo addslashes($lang['errorspecifiedbiggerthanoriginal']); ?>');
                        return false;
                        }
                    <?php
                    }?>
                return true;
                }

        function check_cropper_selection()
            {
            if (cropper)
                {
                const data = cropper.getData(true);
                if (!data.width || !data.height)
                    {
                    styledalert('<?php echo escape($lang['error']) ?>','<?php echo escape($lang['error_crop_invalid']) ?>');
                    return false;
                    }
                }

            return true;
            }

        function postCrop(expectedAction, download=false)
            {
            cropform = document.getElementById('imagetools_form');
            const selectedAction = cropform.querySelector('input[name="saveaction"]:checked')
                || cropform.querySelector('input[name="saveaction"][type="hidden"]');
            if (!selectedAction || selectedAction.value !== expectedAction)
                {
                return false;
                }
            if(check_cropper_selection() && validate_transform(cropform))
                {
                if(download)
                    {
                    console.log("submitting");
                    cropform.submit();
                    }
                else
                    {
                    console.log("CentralSpacePost");
                    return CentralSpacePost(cropform,false);
                    }
                }
            }

        function cropReload(action)
            {
            console.log('cropReload');

            const image = document.getElementById('cropimage');
            restoreCrop = Boolean(cropper);
            selection = cropper ? cropper.getData(true) : null;
            if (cropper) {
                removeCropper();
            }
            if (action === 'reset') {
                tfactions = [];
                selection = null;
                restoreCrop = cropper_always;
                document.imagetools_form.lastWidthSetting.value = '';
                document.imagetools_form.lastHeightSetting.value = '';
                document.imagetools_form.gamma.value = '50';
                jQuery('#croptools').hide();
            } else if (action === 'rotate') {
                // If last action was also rotation just change the value
                const lastaction = tfactions[tfactions.length - 1] || '';
                if(lastaction.substring(0,1) == "r")
                    {
                    const newrotation = Number(lastaction.substring(1)) + 90;
                    if (newrotation == 360)
                        {
                        tfactions.pop();
                        }
                    else
                        {
                        tfactions[tfactions.length - 1] = "r" + newrotation;
                        }
                    }
                else
                    {
                    tfactions.push("r90");
                    console.log("standard rotate");  
                    }
                if (selection && slideshow_edit) {
                    selection.x = 0;
                    selection.y = 0;
                } else if (selection) {
                    selection = {
                        x: image.naturalHeight - selection.y - selection.height,
                        y: selection.x,
                        width: selection.height,
                        height: selection.width
                    };
                    const width = jQuery('#new_width').val();
                    jQuery('#new_width').val(jQuery('#new_height').val());
                    jQuery('#new_height').val(width);
                }
            } else if (action === 'flipx') {
                tfactions.push('x');
                if (selection) {
                    selection.x = image.naturalWidth - selection.x - selection.width;
                }
            } else if (action === 'flipy') {
                tfactions.push('y');
                if (selection) {
                    selection.y = image.naturalHeight - selection.y - selection.height;
                }
            }

            // Update form input
            jQuery("#tfactions").val(tfactions.join());
            var crop_data = {
                ref: '<?php echo (int) $ref; ?>',
                dl_key: <?php echo encode_js_value($dl_key); ?>,
                reload_image: 'true',
                gamma: jQuery('#gamma').val(),
                tfactions: tfactions.join(),
                ajax: true,
                <?php echo generateAjaxToken('crop_reload'); ?>
                };
            const previewVersion = Date.now();
            CentralSpaceShowProcessing();
            jQuery.ajax({
                type: 'POST',
                url: baseurl_short + 'pages/transform/crop.php',
                data: crop_data,
                dataType: "json",
                success: function(data) {
                    if (data.message.trim() == "SUCCESS")
                        {
                        console.log('Replacing image');
                        jQuery('#cropimage').attr('src','<?php echo $crop_pre_url ?>&' + previewVersion);
                        }
                    },
                error: function (err) {
                    console.log("AJAX error : " + JSON.stringify(err, null, 2));
                    styledalert("Unable to modify image");
                    }
                }); 
            }
        
        // jQuery UI fires remove before CentralSpace or the modal replaces this image.
        jQuery('#cropimage').on('remove', function () {
            if (cropper === this.cropper) {
                cropper = null;
            }
            this.cropper?.destroy();
        }).on('load', function () {
            const holder = document.getElementById('crop_imgholder');
            holder.style.width = this.naturalWidth + 'px';
            holder.style.aspectRatio = this.naturalWidth + ' / ' + this.naturalHeight;
            CentralSpaceHideProcessing();
            if (restoreCrop) {
                restoreCrop = false;
                attachCropper(selection);
            }
        });

        function toggleCropper()
            {
            if (cropper)
                {
                removeCropper();
                }
            else
                {
                attachCropper();
                }
            }

        function setCropperSize(sizestring)
            {
            cropdims = sizestring.split("x");
            jQuery('#new_width').val(cropdims[0]);
            jQuery('#new_height').val(cropdims[1]);
            evaluate_values();
            }

        <?php 
        if('' === trim($manage_slideshow_action))
            {?>
            keep_original_available = <?php if($replace_resource_preserve_option) {echo "true";} else {echo "false";}?>;
            slideshow_edit  = false;
            cropper_always  = false;
            jQuery(document).ready(function ()
                {
                jQuery('input[type=radio][name=saveaction]').change(function()
                    {        
                    jQuery('.imagetools_save_action').hide();
                    if(this.value=='alternative')
                        {
                        slideshow_edit=false;
                        jQuery('#imagetools_alternative_actions').show();
                        evaluate_values();
                        cropper_always=false;
                        }
                    else if(this.value=='download')
                        {
                        slideshow_edit=false;
                        jQuery('#imagetools_download_actions').show();
                        evaluate_values();
                        cropper_always=false;
                        }
                    else if(this.value=='slideshow')
                        {
                        slideshow_edit=true;
                        jQuery('#imagetools_slideshow_actions').show();
                        jQuery('#new_width').val('<?php echo (int)$sswidth; ?>');
                        jQuery('#new_height').val('<?php echo (int)$ssheight; ?>');
                        jQuery('#size_preset_select').val('');
                        if (!cropper)
                            {
                            attachCropper();
                            }
                        evaluate_values();
                        cropper_always=true;
                        }
                    else if(this.value=='original')
                        {
                        slideshow_edit=false;
                        if(keep_original_available) 
                            {
                            jQuery('#keep_original_question').show();
                            }
                        else 
                            {
                            jQuery('#keep_original_question').hide();
                            }
                        jQuery('#imagetools_original_actions').show();
                        evaluate_values();
                        cropper_always=false;
                        }
                    else if(this.value=='preview')
                        {
                        slideshow_edit=false;
                        jQuery('#imagetools_preview_actions').show();
                        evaluate_values();
                        cropper_always=false;
                        }
                    });
                jQuery('input[type=radio][name=saveaction]:checked').trigger('change');
                });
            <?php
            }
        else
            {
            ?> 
            jQuery(function () {
                jQuery('#new_width').val('<?php echo (int)$sswidth; ?>');
                jQuery('#new_height').val('<?php echo (int)$ssheight; ?>');
                attachCropper();
            });
            cropper_always=true;
            slideshow_edit=true;
            <?php
            }?>

        </script>
        <?php
        }
        ?>  

    <?php
    // Set up available actions 
    $saveactions = array();
    if ($can_download_transform)
        {
        $saveactions["download"] = $lang["download"];
        }
    if ($cropper_enable_replace_slideshow && !$cropperestricted && checkperm('t') && is_writable(__DIR__."/../../" . $homeanim_folder)) 
        {
        $saveactions["slideshow"] = $lang['replaceslideshowimage'];
        }
    if ($cropper_enable_alternative_files && resource_alternative_write_allowed((int) $ref) && !$cropperestricted)
        {
        $saveactions["alternative"] = $lang['savealternative'];
        }
    if(!$is_resource_template && $cropper_transform_original && !$cropperestricted)
        {
        $saveactions["original"] = $lang['transform_original'];
        }
    if(!$is_resource_template && $edit_access)
        {
        $saveactions["preview"] = $lang['useaspreviewimage'];
        }

    $imagetools = array();
    if('' === trim($manage_slideshow_action))
        {
        $imagetools[] = array(
            "name"      => $lang['transform_tool_crop'],
            "action"    => "toggleCropper();jQuery('.imagetools_actions').hide();jQuery('#croptools').show();jQuery('#imagetools_crop_actions').show();return false;",
            "icon"      => "icon-crop",
            );
        }
    $imagetools[] = array(
        "name"      => $lang['job_reset'],
        "action"    => "cropReload('reset');return false;",
        "icon"      => "icon-history",
        );
    if($cropper_rotation)
        {
        $imagetools[] = array(
            "name"      => $lang['transform_tool_rotate'],
            "action"    => "cropReload('rotate');return false;",
            "icon"      => "icon-rotate-cw",
            );
        }
    $imagetools[] = array(
        "name"      => $lang['transform_tool_flip_horizontal'],
        "action"    => "cropReload('flipx');return false;",
        "icon"      => "icon-flip-horizontal",
        );
    $imagetools[] = array(
        "name"      => $lang['transform_tool_flip_vertical'],
        "action"    => "cropReload('flipy');return false;",
        "icon"      => "icon-flip-vertical",
        );
    $imagetools[] = array(
        "name"      => $lang['transform_tool_adjustments'],
        "action"    => "jQuery('.imagetools_actions').hide();jQuery('#croptools').show();jQuery('#imagetools_corrections_actions').show();return false;",
        "icon"      => "icon-sliders-horizontal",
        );

    hook("imagetools_extra");
    
    ?>
    <div id="imagetool-toolbar">
        <?php foreach ($imagetools as $imagetool) { ?>
            <button type="button" class="toolbar-icon" onclick="<?php echo escape($imagetool['action']); ?>"
                title="<?php echo escape($imagetool['name']); ?>" aria-label="<?php echo escape($imagetool['name']); ?>">
                <i aria-hidden="true" class="<?php echo escape($imagetool['icon']); ?>"></i>
            </button>
        <?php } ?>
    </div>
    <p class="transform-image-size">
        <?php echo escape($lang['originalsize']); ?>
        <?php echo (int) $origwidth; ?> &times; <?php echo (int) $origheight; ?> <?php echo escape($lang['pixels']); ?>
        <?php $megapixels = round(($origwidth * $origheight) / 1000000, 1);
        if ($megapixels > 0) { ?>
            (<?php echo escape($megapixels . ' ' . $lang['megapixel-short']); ?>)
        <?php } ?>
    </p>
        </div>

        <form name="imagetools_form" id="imagetools_form" method="post"
            action="<?php echo escape($baseurl_short . 'pages/transform/crop.php'); ?>"
            onsubmit="return validate_transform(this);">
        <!-- Standard form inputs -->
        <input type='hidden' name='xcoord' id='xcoord' value='0' />
        <input type='hidden' name='ycoord' id='ycoord' value='0' />
        <input type='hidden' name='width' id='width' value='' />
        <input type='hidden' name='height' id='height'  value='' />
        <input type='hidden' name='ref' id='ref' value='<?php echo (int) $ref; ?>' />
        <input type='hidden' name='dl_key' value='<?php echo escape($dl_key); ?>' />
        <input type='hidden' name='cropsize' id='cropsize' value='<?php echo $cropper_cropsize; ?>' />
        <input type='hidden' name='lastWidthSetting' id='lastWidthSetting' value='' />
        <input type='hidden' name='lastHeightSetting' id='lastHeightSetting' value='' />
        <input type='hidden' name='origwidth' id='origwidth'  value='<?php echo $origwidth ?>' />
        <input type='hidden' name='origheight' id='origheight'  value='<?php echo $origheight ?>' />
        <input type='hidden' name='tfactions' id='tfactions'  value='<?php echo escape($tfactions); ?>' />
        <?php generateFormToken("imagetools_form"); ?>

    <div class="FloatingOptions">
        <?php
        hook("cropafterhiddeninputs");
        ?>

        <!-- Save actions -->
        <div id="imagetools_save_actions">
            <?php
            if('' === trim($manage_slideshow_action))
                {
                render_radio_buttons_question(
                    $lang["action"],
                    "saveaction",
                    $saveactions,
                    array_key_first($saveactions) ?? '',
                    '',
                    true
                );
                }
            else
                {?>
                <input type='hidden' name='saveaction' id='saveaction_slideshow' value='slideshow' />
                <?php
                }

            if($cropper_enable_alternative_files)
                {
                ?>
                <div class="imagetools_save_action"  id='imagetools_alternative_actions' style="display:none;">
                    <?php
                    render_text_question($lang["name"],"filename");
                    render_text_question($lang["description_for_alternative_file"],"description");
                    // if the system is configured to support a type selector for alt files, show it
                    if (isset($alt_types) && count($alt_types) > 1)
                        {
                        render_dropdown_question($lang['alternatetype'], 'alt_type', array_combine($alt_types, $alt_types));
                        }
                    else
                        {
                        echo "<input type='hidden' name='alt_type' value='' />\n";
                        }
                    ?>
                    <div class="QuestionSubmit">
                        <input type='submit' name='savealternative' value="<?php echo escape($lang['savealternative']); ?>"  onclick="postCrop('alternative');return false;" />
                        <div class="clearerleft"></div>
                    </div>
                </div>
                <?php
                }
                ?>

            <div class="imagetools_save_action" id="imagetools_download_actions" style="display: none;">
                <?php
                render_dropdown_question($lang["format"],"new_ext",array_combine($cropper_formatarray , $cropper_formatarray),strtoupper($orig_ext));
                ?>
                <div class="QuestionSubmit">
                    <input type='submit' name='download' value="<?php echo escape($lang["action-download"]); ?>" onclick="postCrop('download', true);return false;" />
                
                    <div class="clearerleft"></div>
                </div>
               
            </div>
            <?php
            if($cropper_transform_original)
                {?>
                <div class="imagetools_save_action" id="imagetools_original_actions" style="display:none;">
                    <div class="Question" id="keep_original_question">
                        <label for="keep_original"><?php echo escape($lang["replace_resource_preserve_original"]); ?></label>
            <?php
            if($replace_resource_preserve_option && $replace_resource_preserve_default)
            {?>
                        <input type='checkbox' id='keep_original' name='keep_original' value="1" checked />
            <?php
            } else {
            ?>
                        <input type='checkbox' id='keep_original' name='keep_original' value="0" />
            <?php    
            }
            ?>
                        <div class="clearerleft"></div>
                    </div>
                    <div class="Question">
                        <input type='submit' name='replace' value="<?php echo escape($lang['transform_original']); ?>"  onclick="postCrop('original');return false;" />
                        <div class="clearerleft"></div>
                    </div>
                </div>
                <?php
                }?>

            <div class="imagetools_save_action" id="imagetools_preview_actions" style="display:none;">
                <div class="QuestionSubmit">
                    <input type='submit' name='preview' value="<?php echo escape($lang['useaspreviewimage']); ?>"   onclick="postCrop('preview');return false;"/>
                    <div class="clearerleft"></div>
                </div>
            </div>

            <div class="imagetools_save_action" id="imagetools_slideshow_actions" <?php if('' === trim($manage_slideshow_action)) { ?> style="display: none;"<?php } ?>>

                <div class="Question textcenter"><strong><?php echo escape($lang['transformcrophelp']); ?></strong></div>
                <?php
                render_text_question($lang["slideshowsequencenumber"],"sequence",'',true,'',$manage_slideshow_id);
                ?>
                <div class="QuestionSubmit">

                    <input type="submit"
                        name="submitTransformAction"
                        value="<?php echo escape($lang['replaceslideshowimage']); ?>" onclick="postCrop('slideshow');return false;" >
                    <div class="clearerleft"></div>
                </div>
            </div>

        </div>

        <div id="croptools" style="display:none;">
        <!-- Crop actions -->
        <div class="imagetools_actions" id="imagetools_crop_actions" style="display:none;">
            
            <div class="Question">
                <label for="new_width"><?php echo escape($lang["width"]); ?></label>
                <input type="number" class="stdwidth" id="new_width" name="new_width" onblur="evaluate_values();">
                <?php echo escape($lang['px']);?>
                <div class="clearerleft"></div>
            </div>
            <div class="QuestionSubmit">
                <label for="new_height"><?php echo escape($lang["height"]); ?></label>
                <input type="number" class="stdwidth" id="new_height" name="new_height" onblur="evaluate_values();">
                <?php echo escape($lang['px']);?>
                <div class="clearerleft"></div>
            </div>

            <div class="Question">
                <label for="size_preset_select"><?php echo escape($lang["transform_preset_sizes"]); ?></label>
                <select class="stdwidth" onchange="setCropperSize(this.value);" id="size_preset_select">
                    <option value=""><?php echo escape($lang["select"]); ?></option>
                    <?php
                    if(isset($custom_cropper_preset_sizes))
                        {
                        $cropper_preset_sizes = array_merge($cropper_preset_sizes,$custom_cropper_preset_sizes);
                        }

                    foreach($cropper_preset_sizes as $category=>$categorysizes)
                            {
                            echo "<optgroup label='" . escape($category) . "'>\n";
                            foreach($categorysizes as $description=>$size)
                                {
                                echo "<option value='" . escape($size)  . "'>" .escape($description) . "</option>\n";
                                }

                            echo "</optgroup>";
                            }
                    
                    ?>
                </select>
                <div class="clearerleft"></div>
            </div>
        </div>

        <!-- Correction actions -->
        <div class="imagetools_actions" id="imagetools_corrections_actions" style="display:none;">
            <div class="Question">
                <label for="gamma">Gamma</label>
                <input type="range" class="stdwidth" id="gamma" name="gamma" min="0" max="100">
                <div class="clearerleft"></div>
            </div>

            <?php
            if($cropper_quality_select && count($image_quality_presets) > 0)
                {?>
                <div class="Question">
                    <label for="quality"><?php echo escape($lang['property-quality']); ?></label>
                    <select name='quality' id='quality' class="stdwidth" >
                    <?php 
                    foreach ($image_quality_presets as $image_quality_preset) 
                        {
                        echo "<option value='" . escape($image_quality_preset) . "'>" . escape(isset($lang["image_quality_" . $image_quality_preset]) ? $lang["image_quality_" . $image_quality_preset] : $image_quality_preset) . "&nbsp;</option>\n";
                        }
                        ?>
                    </select>
                    <div class="clearerleft"></div>
                </div>
                <?php
                }        
            if (!$cropper_jpeg_rgb && $cropper_srgb_option)
                {?>
                <div class="Question">
                    <label for="use_srgb"><?php echo escape($lang["cropper_use_srgb"]); ?>:</label>
                    <input type="checkbox" id="use_srgb" name="use_srgb" val="1" checked>
                    <div class="clearerleft"></div>
                </div>        
                <?php
                }
                
            if (count($cropper_resolutions)>0)
                {?>
                <div class="Question">
                    <label for="resolution"><?php echo strip_tags_and_attributes($lang['cropper_resolution_select']); ?></label>
                    <select name='resolution' id='resolution' class="stdwidth" >
                    <option value='' selected></option>
                    <?php 
                    foreach ($cropper_resolutions as $cropper_resolution)
                        {
                        echo "<option value='" . escape($cropper_resolution) . "'>" . escape($cropper_resolution) . "&nbsp;</option>\n";
                        }
                        ?>
                    </select>
                    <div class="clearerleft"></div>
                </div>
                <?php
                }
            ?>
            <div class="QuestionSubmit">
                <input type='submit' name='updatepreview' onclick="cropReload();return false;" value="<?php echo escape($lang['transform_update_preview']); ?>" />
                <div class="clearerleft"></div>
            </div>
        </div>
    </div>
            </div>
        </form>
    </div>
</div>

<?php
include "../../include/footer.php";
