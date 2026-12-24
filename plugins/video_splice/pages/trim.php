<?php
include "../../../include/boot.php";
include "../../../include/authenticate.php";
include_once "../../../include/image_processing.php";
include_once "../include/trim_functions.php";
include_once "../include/splice_functions.php";

$ref=getval("ref","",true);
$alt=getval("alternative","",true);

$search=getval("search","");
$offset=getval("offset",0,true);
$order_by=getval("order_by","");
$archive=getval("archive","",true);
$restypes=getval("restypes","");
if (strpos($search,"!")!==false) {$restypes="";}
$modal = (getval("modal", "") == "true");

$default_sort_direction="DESC";
if (substr($order_by,0,5)=="field"){$default_sort_direction="ASC";}
$sort=getval("sort",$default_sort_direction);
$curpos=getval("curpos","");
$go=getval("go","");

$trimmed_resources_new = empty(getval("trimmed_resources_new",null))?null:explode(",", getval("trimmed_resources_new",null));
$trimmed_resources_alt = empty(getval("trimmed_resources_alt",null))?null:explode(",", getval("trimmed_resources_alt",null));
$collection_add = getval("collection_add",null);
$start_time = getval("input_start",null);
$end_time = getval("input_end",null);
$output_type = getval("output_type",null);
$tool_frame = getval('resource_image_panel', '') === 'edit';
$preview_panel = $tool_frame && getval('resource_tool_frame', '') === 'true';

$urlparams= array(
    "resource" => $ref,
    "ref" => $ref,
    "search" => $search,
    "order_by" => $order_by,
    "offset" => $offset,
    "restypes" => $restypes,
    "archive" => $archive,
    "default_sort_direction" => $default_sort_direction,
    "sort" => $sort,
    "curpos" => $curpos,
    "modal" => ($modal ? "true" : ""),
);

global $lang, $context, $display, $video_preview_original;

// fetch resource data.
$resource = get_resource_view_resource((int) $ref);
$mime = resource_image_toolbar_mime($resource);
if (!in_array('video_splice', $plugins, true) || resource_file_readonly($ref)
    || ($k !== '' && !$internal_share_access) || (isset($anonymous_login) && $username === $anonymous_login)
    || str_starts_with($mime, 'audio/') || !image_toolbar_matches_file_type($resource, $mime, $videosplice_allowed_extensions)) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$editaccess = get_edit_access($resource['ref'], $resource["archive"], $resource);

$can_create_resource = $editaccess && (checkperm("d") || checkperm("c"));
$can_create_alternative = $editaccess && !checkperm("A");
$can_process_original = video_splice_can_process_original((int) $ref);
$can_download = $access === RESOURCE_ACCESS_FULL && $can_process_original;

if ($ref < 0 || !$can_process_original || !$can_create_resource && !$can_create_alternative && !$can_download)
    {
    http_response_code(403);
    exit(escape($lang["error-permissiondenied"]));
    }

if($resource["lock_user"] > 0 && $resource["lock_user"] != $userref)
    {
    $error = get_resource_lock_message($resource["lock_user"]);
    http_response_code(403);
    exit($error);
    }

// try to find a preview file.
$video_preview_file = get_resource_path(
    $ref,
    true,
    "pre",
    false,
    $ffmpeg_preview_extension
);
// get original file to find full duration
$video_original_file = get_resource_path(
    $ref,
    true,
    "",
    false,
    $resource["file_extension"]
);

$preview_duration = get_video_duration($video_preview_file);
if($preview_duration == 0)
    {
    $preview_duration = get_video_duration(get_resource_path($ref, true, 'pre', false, $ffmpeg_preview_extension));
    }
$original_duration = intval(get_video_duration($video_original_file));
$preview_cap = $original_duration;
if(!$video_preview_original && ($preview_duration < $original_duration) && $preview_duration > 0)
    {
    $preview_cap = $preview_duration;
    }

if(isset($start_time) && isset($end_time) && isset($output_type))
    {
    global $ffmpeg_preview_extension, $videosplice_description_field, $alternative_file_previews, $notify_on_resource_change_days, $usercollection;

    if (!enforcePostRequest(false)) {
        exit();
    }
    if (
        !is_int_loose($start_time) || !is_int_loose($end_time)
        || (int) $start_time < 0 || (int) $end_time <= (int) $start_time
        || (int) $end_time > $original_duration
    ) {
        http_response_code(400);
        exit(escape($lang['error_invalid_input']));
    }

    // process video
    // set up the start and end timepoints which will be used
    $ffmpeg_start_time = gmdate("H:i:s", $start_time);
    $ffmpeg_end_time = gmdate("H:i:s", $end_time);
    $ffmpeg_duration_time = gmdate("H:i:s", $end_time - $start_time);

    // create new resource
    if ($output_type == "new" && $can_create_resource)
        {
        // create a new resource.
        $newref=copy_resource($ref,-1,$lang["video_splice_createdfromvideosplice"]);
        $target=get_resource_path(
            $newref,
            true,
            "",
            true,
            $ffmpeg_preview_extension,
            -1,
            1,
            false,
            "",
            -1,
            false
        );
        update_archive_status($newref,get_default_archive_state(0));
        update_field($newref,$videosplice_description_field, "Trimmed video created from resource " . $ref . ":
            Start time from original: " . $ffmpeg_start_time . "
            End time from original: " . $ffmpeg_end_time . "
            Total duration: " . $ffmpeg_duration_time);

        // Set created_by, archive and extension
        ps_query("update resource set created_by=?,archive=?,file_extension=? where ref=?",array("i",$userref,"i",get_default_archive_state(),"s",$ffmpeg_preview_extension,"i",$newref));

            // Unlink the target
        if (file_exists($target)) {unlink ($target);}

        generate_video_trim($target, $video_original_file, $ref, $ffmpeg_start_time, $ffmpeg_duration_time);
        
        create_previews($newref,false,$ffmpeg_preview_extension);

        if ($collection_add == "yes")
            {
            // Add the resource to the user's collection
            add_resource_to_collection($newref,$usercollection);
            }

        // add ref to list
        $trimmed_resources_new[] = $newref;
        }
    elseif ($output_type == "alt" && $can_create_alternative)
        {
        // Upload an alternative file
        $resource_data = get_resource_data($ref);

        // Add a new alternative file
        $alt_filename = "Video trim for resource " . $ref . ": " . $ffmpeg_start_time . "-" . $ffmpeg_end_time;
        $alt_ref=add_alternative_file($ref,$alt_filename);

        // Find the path for this resource.
        $target=get_resource_path(
            $ref,
            true,
            "",
            true,
            $ffmpeg_preview_extension,
            -1,
            1,
            false,
            "",
            $alt_ref
        );

        // Unlink the target
        if (file_exists($target)) {unlink ($target);}

        generate_video_trim($target, $video_original_file, $ref, $ffmpeg_start_time, $ffmpeg_duration_time);
        
        chmod($target,0777);
        $file_size = @filesize_unlimited($target);

        // Save alternative file data.
        ps_query("update resource_alt_files set file_name= ?,file_extension= ?,file_size= ?,creation_date=now() where resource= ? and ref= ?",
                [
                's', $alt_filename,
                's', $ffmpeg_preview_extension,
                'i', $file_size,
                'i', $ref,
                'i', $alt_ref
                ]
        );

        if ($alternative_file_previews)
            {
            create_previews($ref,false,$ffmpeg_preview_extension,false,false,$alt_ref);
            }

        hook('after_alt_upload','',array($ref,array("ref"=>$alt_ref,"file_size"=>$file_size,"extension"=>$ffmpeg_preview_extension,"name"=>$alt_filename,"altdescription"=>"","path"=>$target,"basefilename"=>str_ireplace("." . $ffmpeg_preview_extension, '', $alt_filename))));

        // Check to see if we need to notify users of this change
        if($notify_on_resource_change_days!=0)
            {
            // we don't need to wait for this..
            ob_flush();flush();
            notify_resource_change($ref);
            }

        // Update disk usage
        update_disk_usage($ref);

        // add ref to list
        $trimmed_resources_alt[] = $alt_ref;
        }
    elseif ($output_type == "download" && $can_download)
        {
        $target = get_temp_dir(false, 'user_downloads') . "/" . generateSecureKey(16) . "_$userref." . $ffmpeg_preview_extension;
        $download_filename = escape($lang["action-trim"]) . "_{$ref}_{$ffmpeg_start_time}_{$ffmpeg_end_time}.{$ffmpeg_preview_extension}";

        generate_video_trim($target, $video_original_file, $ref, $ffmpeg_start_time, $ffmpeg_duration_time);
        
        // Download file
        $filesize = filesize_unlimited($target);
        ob_flush();

        header(sprintf('Content-Disposition: attachment; filename="%s"', $download_filename));
        header("Content-Length: " . $filesize);
        set_time_limit(0);

        $sent = 0;
        $handle = fopen($target, "r");

        global $download_chunk_size;

        // Now we need to loop through the file and echo out chunks of file data
        while($sent < $filesize)
            {
            echo fread($handle, $download_chunk_size);
            ob_flush();
            $sent += $download_chunk_size;
            }

        fclose($handle);

        resource_log($ref, LOG_CODE_DOWNLOADED, 0, " - Video trimmed from $ffmpeg_start_time to $ffmpeg_end_time");

        #Delete File:
        unlink($target);
        exit();
        }
    }
if ($tool_frame) {
    include __DIR__ . '/../../../include/header.php';
    $urlparams['resource_image_panel'] = 'edit';
    if ($preview_panel) {
        $urlparams['resource_tool_frame'] = 'true';
    }
}
?>

<div class="<?php echo $preview_panel ? 'resource-image-panel resource-video-trim-panel' : 'BasicsBox'; ?>">
<?php
if (!$preview_panel && (!$modal || getval('context', '') === 'Modal')) {
    if ($modal) {
        $urlparams['context'] = 'Modal';
    }
    ?>
    <p>
        <a onclick="return <?php echo $modal ? 'ModalLoad' : 'CentralSpaceLoad'; ?>(this, true);"
            href="<?php echo escape(generateURL($baseurl . '/pages/view.php', $urlparams)); ?>">
            <?php echo LINK_CARET_BACK . escape($lang['backtoresourceview']); ?>
        </a>
    </p>
    <?php
}
if (!$preview_panel) { ?>
    <div class="RecordHeader">
        <div class="BackToResultsContainer">
            <div class="backtoresults">
            <?php
            if($modal)
                {
                ?>
                <a class="maxLink icon-maximize-2" href="<?php echo generateURL($baseurl . "/plugins/video_splice/pages/trim.php", $urlparams, array("modal" => "")); ?>" onclick="return CentralSpaceLoad(this);" title="<?php echo escape($lang["maximise"]); ?>"></a>
                &nbsp;<a href="#" class="closeLink icon-x" onclick="ModalClose();" title="<?php echo escape($lang["close"]); ?>"></a>
                <?php
                }
                ?>
            </div>
        </div>
    </div>
<?php
}
if(!empty($trimmed_resources_new))
    {
    $links_holder = "";
    foreach ($trimmed_resources_new as $trimmed_ref) {
        $links_holder = $links_holder . '<a href="' . generateURL($baseurl . '/pages/view.php', array('ref' => $trimmed_ref)) . '">' . escape($trimmed_ref) . '</a> ';
    }
    echo "<div class=\"PageInformal\"><i class='icon-square-check'></i>&nbsp;" . str_replace("%links", $links_holder, escape($lang["video-trim_new-response"])) . "</div>";
    }
if(!empty($trimmed_resources_alt))
    {
    $parent_link = '<a href="' . generateURL($baseurl . '/pages/view.php', array('ref' => $ref)) . '">' . $ref . '</a>';
    $links_holder = "";
    foreach ($trimmed_resources_alt as $trimmed_ref) {
        $links_holder = $links_holder . '<a href="' . generateURL($baseurl . '/pages/preview.php', array('ref' => $ref, 'alternative' => $trimmed_ref)) . '">' . escape($trimmed_ref) . '</a> ';
    }
    echo "<div class=\"PageInformal\"><i class='icon-square-check'></i>&nbsp;" . str_replace("%ref", $parent_link, str_replace("%links", $links_holder, escape($lang["video-trim_alt-response"]))) . "</div>";
    }
    ?>
<?php if ($preview_panel) { ?>
    <h2><?php echo escape($lang['page-title_video_splice_trim']); ?></h2>
    <p class="resource-image-panel-hint"><?php echo escape($lang['video-trim-hint']); ?></p>
<?php } else { ?>
<h1><?php echo escape($lang["video-trim"]); render_help_link("plugins/video-splice");?></h1>
<?php
if(isset($resource["field".$view_title_field]))
    {
    echo "<h2>" . escape(i18n_get_translated($resource["field".$view_title_field])) . "</h2><br/>";
    }
?>
<div class="RecordBox">
    <div class="RecordPanel RecordPanelLarge">
        <div class="RecordResource">
        <?php
        if ((!(isset($resource["is_transcoding"]) && $resource["is_transcoding"]!=0) && file_exists($video_preview_file)) && !resource_has_access_denied_by_RT_size($resource['resource_type'], 'pre'))
            {
            // Include the player if a video preview file exists for this resource.
            ?>
            <div id="previewimagewrapper">
                <?php
                include dirname (__FILE__, 4) . "/pages/video_player.php";
                ?>
            </div>
<?php
            }
        ?>
        </div>
    </div>
    <?php
    }
    if($camera_autorotation)
        {
        // If enabled and specified in URL then override the default
        $autorotate = getval("autorotate","");

        if($autorotate == "")
            {
            $autorotate = (isset($autorotation_preference) ? $autorotation_preference : false);
            }
        else
            {
            $autorotate = true;
            }
        }
    else
        {
        $autorotate = false;
        }

    $collection_add = getval("collection_add", "");
    if($embedded_data_user_select)
      {
      $no_exif=getval("exif_option","");
      }
    else
      {
      $no_exif=getval("no_exif","");
      }

    $form_action = generateURL($baseurl_short . "plugins/video_splice/pages/trim.php",$urlparams);
    ?>
    <form method="post"
          action="<?php echo escape($form_action); ?>"
          id="trimform">
            <?php generateFormToken("trimform"); ?>
            <div class="Question" id="video_trim_tool">
            <label for="input-start"><?php echo escape($lang[$preview_panel ? 'action-trim' : 'video-trim']); ?></label>
            <div class="video-trim-tool">
                <input type="range" name="input_start" id="input-start" aria-label="<?php echo escape($lang['video-trim-start']); ?>"
                    min="0" max="<?php echo $original_duration ?>" value="0">
                <input type="range" name="input_end" id="input-end" aria-label="<?php echo escape($lang['video-trim-end']); ?>"
                    min="0" max="<?php echo $original_duration ?>" value="<?php echo $original_duration ?>">

                <div class="video-trim-slider">
                    <p id="start-timestamp">00:00:00</p>
                    <div class="bar"></div>
                    <div class="selected">
                        <p id="duration-timestamp">00:00:00</p>
                    </div>
                    <div class="handle start"></div>
                    <div class="handle end"></div>
                    <p id="end-timestamp">00:00:00</p>
                </div>
            </div>
            <div class="clearerleft"> </div>
            </div>
            <div class="Question" id="resource_ref_div" style="border-top:none;">
            <label><?php echo escape($lang["resourceid"]); ?></label>
            <div class="Fixed"><?php echo urlencode($ref) ?></div>
            <div class="clearerleft"> </div>
            </div>
            <?php if (!$preview_panel) { ?>
            <div class="Question" id="question_file">
                <label><?php echo escape($lang["file"]); ?></label>
            <div class="Fixed">
            <?php
            if ((int) $resource["has_image"] !== RESOURCE_PREVIEWS_NONE)
                {
                $size = $edit_large_preview && !$modal ? 'pre' : 'thm';
                $url = get_resource_path($ref, false, $size, false, $resource['preview_extension'], -1, 1, false);
                ?>
                <img alt="<?php echo escape(i18n_get_translated($resource['field'.$view_title_field] ?? ""));?>"
                <?php echo render_resource_placeholder_attribute($resource, $size); ?>
                id="preview" align="top" src="<?php echo escape($url); ?>"
                class="ImageBorder" style="margin-right:10px; max-width: 40vw;"/>
                <?php // check for watermarked version and show it if it exists
                if (checkperm("w"))
                    {
                    $wmpath=get_resource_path($ref,true,($edit_large_preview?"pre":"thm"),false,$resource["preview_extension"],-1,1,true);
                    if (file_exists($wmpath))
                        { ?>
                        <img alt="<?php echo escape(i18n_get_translated($resource['field'.$view_title_field] ?? ""));?>"
                         style="display:none;" id="wmpreview" align="top" src="<?php echo get_resource_path($ref,false,($edit_large_preview?"pre":"thm"),false,$resource["preview_extension"],-1,1,true)?>" class="ImageBorder"/>
                        <?php
                        }
                    } ?>
                <br />
                <?php
                }
            else
                {
                // Show the no-preview icon
                echo get_nopreview_html((string) $resource["file_extension"], $resource["resource_type"]);
                ?>
                <br />
                <?php
                }
            if ($resource["file_extension"]!="")
                { ?>
                <strong>
                <?php
                echo str_replace_formatted_placeholder("%extension", $resource["file_extension"], $lang["cell-fileoftype"]) . " (" . formatfilesize(@filesize_unlimited(get_resource_path($ref,true,"",false,$resource["file_extension"]))) . ")";
                ?>
                </strong>
                <?php
                if (checkperm("w") && (int) $resource["has_image"] !== RESOURCE_PREVIEWS_NONE && file_exists($wmpath))
                    {?>
                    &nbsp;&nbsp;
                    <a href="#" onclick='jQuery("#wmpreview").toggle();jQuery("#preview").toggle();if (jQuery(this).text()=="<?php echo escape($lang["showwatermark"]); ?>"){jQuery(this).text("<?php echo escape($lang["hidewatermark"]); ?>");} else {jQuery(this).text("<?php echo escape($lang["showwatermark"]); ?>");}'><?php echo escape($lang["showwatermark"]); ?></a>
                    <?php
                    }?>
                <br />
                <?php
                }
            ?>
            </div>
            <div class="clearerleft"> </div>
        </div>
        <?php } ?>
        <div class="Question" id="question_uploadtype">
            <label for="uploadtype"><?php echo escape($lang["video-trim_output"]); ?></label>
            <select name="output_type" id="uploadtype" class="stdwidth">
            <?php if($can_create_alternative) { ?><option value="alt"><?php echo escape($lang["addalternativefile"]); ?></option><?php } ?>
            <?php if($can_create_resource) { ?><option value="new"><?php echo escape($lang["createnewresource"]); ?></option><?php } ?>
            <?php if($can_download) { ?><option value="download"><?php echo escape($lang["download"]); ?></option><?php } ?>
            </select>
            <div class="clearerleft"> </div>
        </div>
        <div class="Question" id="question_collectionadd" style="display:none;">
            <label for="collectionadd"><?php echo escape($lang["addtocurrentcollection"]); ?></label>
            <input name="collection_add" id="collectionadd" value="yes" type="checkbox">
            <div class="clearerleft"> </div>
        </div>
        <div class="QuestionSubmit">
             <input name="trim_submit" class="trimsubmit" type="submit" value="<?php echo escape($lang["action-trim"]); ?>">
             <br />
             <div class="clearerleft"> </div>
        </div>
        <input type="hidden" name="trimmed_resources_new" value="<?php echo escape(isset($trimmed_resources_new)?implode(',', $trimmed_resources_new):''); ?>" />
        <input type="hidden" name="trimmed_resources_alt" value="<?php echo escape(isset($trimmed_resources_alt)?implode(',', $trimmed_resources_alt):''); ?>" />
    </form>
</div>
<?php if (!$preview_panel) { ?></div><?php } ?>
<script>
(() => {
    const form = document.getElementById('trimform');
    const start = form.elements.input_start;
    const end = form.elements.input_end;
    const slider = form.querySelector('.video-trim-slider');
    const selection = slider.querySelector('.selected');
    const max = Number(end.max);
    const timestamp = seconds => new Date(seconds * 1000).toISOString().slice(11, 19);
    let player;

    function updateRange(input) {
        if (input === start) start.value = Math.min(start.valueAsNumber, end.valueAsNumber - 1);
        if (input === end) end.value = Math.max(end.valueAsNumber, start.valueAsNumber + 1);
        const left = (max ? 100 * start.valueAsNumber / max : 0) + '%';
        const right = (max ? 100 - 100 * end.valueAsNumber / max : 0) + '%';
        slider.querySelector('.start').style.left = selection.style.left = left;
        slider.querySelector('.end').style.right = selection.style.right = right;
        slider.querySelector('#start-timestamp').textContent = timestamp(start.valueAsNumber);
        slider.querySelector('#end-timestamp').textContent = timestamp(end.valueAsNumber);
        slider.querySelector('#duration-timestamp').textContent = timestamp(end.valueAsNumber - start.valueAsNumber);
        start.setAttribute('aria-valuetext', timestamp(start.valueAsNumber));
        end.setAttribute('aria-valuetext', timestamp(end.valueAsNumber));
    }

    function loopSelection() {
        if (player.currentTime >= end.valueAsNumber || player.currentTime < start.valueAsNumber) {
            player.currentTime = start.valueAsNumber;
        }
    }

    function playSelection() {
        player.currentTime = start.valueAsNumber;
        player.play().catch(() => {});
    }

    function stopPreview() {
        if (!player) return;
        player.removeEventListener('timeupdate', loopSelection);
        player.removeEventListener('ended', playSelection);
        player.removeEventListener('loadedmetadata', playSelection);
        player.pause();
        player = null;
    }

    function previewSelection() {
        stopPreview();
        <?php if ($preview_panel) { ?>
        const workspace = window.frameElement?.closest('[data-resource-image-workspace]');
        player = workspace?.querySelector('.single-resource-preview .preview-image-container video');
        <?php } else { ?>
        player = form.closest('.RecordBox')?.querySelector('#previewimagewrapper video');
        <?php } ?>
        if (!player) return;
        if (end.valueAsNumber > <?php echo (int) $preview_cap; ?>) {
            const playerWindow = player.ownerDocument.defaultView;
            stopPreview();
            playerWindow.styledalert(<?php echo encode_js_value($lang['video-trim-warning']); ?>,
                <?php echo encode_js_value(strip_tags_and_attributes($lang['video-trim-warning-text'])); ?>, 500);
            return;
        }
        player.addEventListener('timeupdate', loopSelection);
        player.addEventListener('ended', playSelection);
        if (player.readyState > 0) {
            playSelection();
        } else {
            player.addEventListener('loadedmetadata', playSelection, {once: true});
            player.load();
        }
    }

    updateRange();
    for (const input of [start, end]) {
        input.addEventListener('input', () => updateRange(input));
        input.addEventListener('change', previewSelection);
        input.addEventListener('pointerdown', () => {
            start.style.zIndex = end.style.zIndex = '';
            input.style.zIndex = '4';
        });
    }

    const output = form.elements.output_type;
    const updateCollection = () => {
        form.querySelector('#question_collectionadd').style.display = output.value === 'new' ? '' : 'none';
    };
    output.addEventListener('change', updateCollection);
    updateCollection();
    <?php if ($tool_frame) { ?>
    window.addEventListener('pagehide', stopPreview, {once: true});
    <?php } ?>
    jQuery(form).on('submit', function () {
        stopPreview();
        <?php if (!$tool_frame) { ?>
        if (output.value !== 'download') return <?php echo $modal ? 'Modal' : 'CentralSpace'; ?>Post(this, true);
        <?php } ?>
    });
})();
</script>
<?php if ($tool_frame) {
    include __DIR__ . '/../../../include/footer.php';
}
