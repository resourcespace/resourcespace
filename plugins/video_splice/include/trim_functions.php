<?php
use Montala\ResourceSpace\CommandPlaceholderArg;

/**
 * Trim video as requested from pages/trim.php
 *
 * @param  string   $target                 Path to the target file. This is the output location for the trim.
 * @param  string   $source_video_file      Path to the source video file. This file will be the input for the trim.
 * @param  int      $resource_ref           Ref of the resource to be trimmed.
 * @param  string   $ffmpeg_start_time      Start of trim - formatted with gmdate()
 * @param  string   $ffmpeg_duration_time   Duration of trim - formatted with gmdate()
 * 
 * @return  void
 */
function generate_video_trim(string $target, string $source_video_file, int $resource_ref, string $ffmpeg_start_time, string $ffmpeg_duration_time) : void
    {
    global $config_windows;

    // establish FFMPEG location.
    $ffmpeg_fullpath = get_utility_path("ffmpeg");
    $use_avconv = false;
    if (strpos($ffmpeg_fullpath, 'avconv') !== false) {
        $use_avconv = true;
    }

    if ($config_windows) {
        // Keep paths short for Windows without placing originals in the filestore.
        $folder = create_private_temp_directory();
        if ($folder === false) {
            return;
        }
        $previous = $GLOBALS['use_error_exception'] ?? false;
        $GLOBALS['use_error_exception'] = true;
        try {
            $source_temp = $folder . DIRECTORY_SEPARATOR . 'input.' . pathinfo($source_video_file, PATHINFO_EXTENSION);
            $target_temp = $folder . DIRECTORY_SEPARATOR . 'output.' . pathinfo($target, PATHINFO_EXTENSION);
            if (!copy($source_video_file, $source_temp)) {
                return;
            }
            $options = $use_avconv ? '-strict experimental -acodec copy' : '-c copy';
            run_command(
                "$ffmpeg_fullpath -y -ss %START% -i %SOURCE% -t %DURATION% $options %TARGET%",
                false,
                [
                    '%START%' => $ffmpeg_start_time,
                    '%SOURCE%' => new CommandPlaceholderArg($source_temp, 'is_safe_basename'),
                    '%DURATION%' => $ffmpeg_duration_time,
                    '%TARGET%' => new CommandPlaceholderArg($target_temp, 'is_safe_basename'),
                ]
            );
            if (!is_file($target_temp) || !rename($target_temp, $target)) {
                debug('Video trim did not produce an output file');
            }
        } catch (Throwable $error) {
            debug('Video trim failed: ' . $error->getMessage());
        } finally {
            if (!rcRmdir($folder, [], dirname($folder))) {
                debug('Video trim failed to remove its working directory');
            }
            $GLOBALS['use_error_exception'] = $previous;
        }
    } else {
        $ffprobe_array = get_video_info($source_video_file);
        if(isset($ffprobe_array['streams'][1]['codec_name']) && $ffprobe_array['streams'][1]['codec_name'] = "pcm_s24le")
            {
            # ffmpeg does not support PCM in the MP4 container
            $shell_exec_cmd = $ffmpeg_fullpath . " -y -ss %FFMPEG_START_TIME% -i %SOURCE_VIDEO_FILE% -t '%FFMPEG_DURATION_TIME%' -c copy -c:a aac %TARGET%";
            $shell_exec_params = array(
                '%FFMPEG_START_TIME%' => $ffmpeg_start_time,
                '%SOURCE_VIDEO_FILE%' => new CommandPlaceholderArg($source_video_file, 'is_safe_basename'),
                '%FFMPEG_DURATION_TIME%' => $ffmpeg_duration_time,
                '%TARGET%' => new CommandPlaceholderArg($target, 'is_safe_basename')
                );
            run_command($shell_exec_cmd, false, $shell_exec_params);
            }
        else
            {
            $shell_exec_cmd = $ffmpeg_fullpath . " -y -ss %FFMPEG_START_TIME% -i %SOURCE_VIDEO_FILE% -t %FFMPEG_DURATION_TIME% " . ($use_avconv ? '-strict experimental -acodec copy ' : ' -c copy ') . '%TARGET%';
            $shell_exec_params = array(
                '%FFMPEG_START_TIME%' => $ffmpeg_start_time,
                '%SOURCE_VIDEO_FILE%' => new CommandPlaceholderArg($source_video_file, 'is_safe_basename'),
                '%FFMPEG_DURATION_TIME%' => $ffmpeg_duration_time,
                '%TARGET%' => new CommandPlaceholderArg($target, 'is_safe_basename')
                );
            run_command($shell_exec_cmd, false, $shell_exec_params);
            }
        }
    }
