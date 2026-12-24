<?php

use Montala\ResourceSpace\CommandPlaceholderArg;

ob_start(); 

$nocache = true;

include_once "../../../include/boot.php";
include_once "../../../include/authenticate.php";
if (!in_array("video_bookend", $plugins)) {
    error_alert($lang["error-plugin-not-activated"]);
    exit();
}
include_once "../../../include/image_processing.php";
include_once "../../../include/video_functions.php";

require_once __DIR__ . '/../include/bookend_functions.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = get_resource_view_resource($ref);
$source_pre = video_bookend_preview($resource, $bookend_status);
if ($source_pre === false) {
    http_response_code($bookend_status);
    exit(escape($lang[$bookend_status === 404 ? 'downloadfile_nofile' : 'error-permissiondenied']));
}

$alternatives = array_column(array_filter(
    get_alternative_files($ref),
    static fn(array $file): bool => in_array(strtolower($file['file_extension']), ['jpg', 'png', 'gif'], true)
        && resource_download_allowed($ref, '', $resource['resource_type'], $file['ref'])
), null, 'ref');
$ffmpeg_fullpath = get_utility_path("ffmpeg");

# Process submitted form

if (getval('submit', '') !== '' && enforcePostRequest(false)) {
    $selected = [];
    for ($n = 1; $n <= 2; $n++) {
        $alt = getval("image{$n}", '');
        if ($alt === '' || $alt === '-1') {
            continue;
        }
        if (!is_positive_int_loose($alt) || !isset($alternatives[(int) $alt])) {
            http_response_code(403);
            exit;
        }
        $selected[$n] = (int) $alt;
    }

    $temp_dir = get_temp_dir(false, uniqid('bookend'));

    # Join videos (this will stitch the 2 image => video files into one (variable $final)

    $final = "{$temp_dir}/video_bookend_temp_final_{$ref}.mp4";

    $video_properties = get_video_resolution($source_pre);

    $scaling_params = "scale=" . $video_properties['width'] . ":" . $video_properties['height'] . 
                        ":force_original_aspect_ratio=decrease,pad=" . 
                        $video_properties['width'] . ":" . $video_properties['height'] . 
                        ":-1:-1:color=black";

    $framerate_params = '-r ' . $video_properties['framerate'];
    
    $bookend_clips = [];
    foreach ($selected as $n => $alt) {
        $extension = $alternatives[$alt]['file_extension'];
        $image = get_resource_path($ref, true, '', false, $extension, true, 1, false, '', $alt);
        $bookend_clips[$n] = "{$temp_dir}/video_bookend_temp_{$n}.mp4";

        // Animated GIFs keep their own duration. Still images use the configured duration.
        if (strtolower($extension) === 'gif') {
            run_command(
                "{$ffmpeg_fullpath} -i image $framerate_params -filter:v \"$scaling_params\" path_n",
                false,
                [
                    'image' => new CommandPlaceholderArg($image, 'is_valid_rs_path'),
                    'path_n' => new CommandPlaceholderArg($bookend_clips[$n], 'is_safe_basename'),
                ]
            );
        } else {
            run_command(
                "{$ffmpeg_fullpath} -y -loop 1 -i image -t video_bookend_seconds $framerate_params"
                    . " -filter:v \"crop=trunc(iw/2)*2:trunc(ih/2)*2, $scaling_params\" path_n",
                false,
                [
                    'image' => new CommandPlaceholderArg($image, 'is_valid_rs_path'),
                    'video_bookend_seconds' => new CommandPlaceholderArg($video_bookend_seconds, 'is_int_loose'),
                    'path_n' => new CommandPlaceholderArg($bookend_clips[$n], 'is_safe_basename'),
                ]
            );
        }
    }

    # Build text file so it works with mp4. Also don't use the original mp4 for source as this just freezes when outputed
    # Only add a line (for the title/closing) if the exist

    $myfile = fopen("{$temp_dir}/bookend_videos.txt", "w");

    $txt = "";
    if(isset($bookend_clips[1])) { $txt .= "file '$bookend_clips[1]' \n"; }
    $txt .= "file '$source_pre' \n";
    if(isset($bookend_clips[2])) { $txt .= "file '$bookend_clips[2]' \n"; }
    fwrite($myfile, $txt);
    fclose($myfile);

    # ffmpeg join using text file (that stores all the files to be joined)
    run_command(
        "{$ffmpeg_fullpath} -f concat -safe 0 -i bookend_videos -c copy final",
        false,
        [
            'bookend_videos' => new CommandPlaceholderArg("{$temp_dir}/bookend_videos.txt", 'is_valid_rs_path'),
            'final' => new CommandPlaceholderArg($final, 'is_safe_basename'),
        ]
    );

    # Download the finished file to user...

    if (is_file($final) && ($size = filesize_unlimited($final)) > 0) {
        $stream = fopen($final, 'rb');
        if ($stream !== false) {
            ob_end_clean();
            header("Content-Disposition: attachment; filename=\"bookend_final_{$ref}.mp4\"");
            header('Content-Type: video/mp4');
            header("Content-Length: {$size}");
            fpassthru($stream);
            fclose($stream);
            rcRmdir($temp_dir);
            exit();
        }
        $error = $lang['bookend-could-not-open-file'];
    } else {
        $error = $lang['bookend-failed'];
    }
    rcRmdir($temp_dir);
}

# Display page

include "../../../include/header.php";

?>
<section class="resource-plugin-form" id="bookend-form">
    <h1><?php echo escape($lang['bookend']); ?></h1>
    <p><?php echo escape($lang['bookend-intro']); ?></p>
    <?php if (isset($error)) { ?>
        <p role="alert" class="PageInformal"><?php echo escape($error); ?></p>
    <?php } ?>
    <form method="post">
        <?php generateFormToken('video_bookend'); ?>
        <?php for ($n = 1; $n <= 2; ++$n) { ?>
            <div class="field-input">
                <label for="image<?php echo $n; ?>" id="bookend-label-<?php echo $n; ?>"><?php echo escape($lang['bookend-image-' . $n]); ?></label>
                <select name="image<?php echo $n; ?>" id="image<?php echo $n; ?>">
                    <option value="-1"><?php echo escape($lang['bookend-noimage-' . $n]); ?></option>
                    <?php foreach ($alternatives as $alternative) { ?>
                        <option value="<?php echo (int) $alternative['ref']; ?>"
                            <?php if (getval("image{$n}", -1, true) == $alternative['ref']) { ?>selected<?php } ?>>
                            <?php echo escape($alternative['name']); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>
        <?php } ?>
        <div class="resource-form-actions">
            <button type="submit" name="submit" value="1"><?php echo escape($lang['action-download']); ?></button>
        </div>
    </form>
</section>
<script>
    jQuery(function () {
        const panel = jQuery('#bookend-form');
        panel.find('select').select2({width: '100%', dropdownParent: panel, minimumResultsForSearch: 10}).each(function () {
            const control = jQuery(this).next('.select2').find('[role="combobox"]');
            control.attr({'aria-describedby': control.attr('aria-labelledby'), 'aria-labelledby': this.labels[0].id});
        });
    });
</script>
<?php
include "../../../include/footer.php";
