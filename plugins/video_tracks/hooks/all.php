<?php
    
use Captioning\Format\SubripFile;

function HookVideo_tracksAllStaticsync_after_alt ($resource, $altfile="")
    {
    if(!is_array($altfile))
        {
        return false;
        }
    global $lang;
    if (mb_strtolower($altfile["extension"])=="srt")  
        {
        $newvtt["name"]=trim($altfile["name"])==""?str_replace("?", "VTT", $lang["fileoftype"]):str_ireplace("SRT", "VTT",$altfile["name"]);
        $newvtt["ref"] = add_alternative_file($resource, $newvtt["name"], $altfile["altdescription"], $altfile["basefilename"] . ".vtt", "vtt", $altfile["file_size"]);
        $newvtt["path"] = get_resource_path($resource, true, '', true, "vtt", -1, 1, false, '',  $newvtt["ref"]);
        
        try {
            $srt = new SubripFile($altfile["path"]);
            $srt->convertTo('webvtt')->save($newvtt["path"]);
            }
        catch(Exception $e)
            {
            echo "Error: ".$e->getMessage()."\n";
            }       
        }
    return true;        
    }

/**
 * Offer track creation or configured custom formats for downloadable videos.
 *
 * @param array $tools Toolbar definitions, updated in place.
 * @param array $data Resource data for type and access checks.
 * @param array $params Resource and navigation context.
 * @param string $mime Detected original-file MIME type, if available.
 * @return void
 */
function HookVideo_tracksAllImage_edit_tools(array &$tools, array $data, array $params, string $mime): void
{
    global $baseurl_short, $lang, $userref, $k;
    global $video_tracks_permitted_video_extensions, $video_tracks_allow_original_custom_formats;

    if (
        !in_array(strtolower($data['file_extension'] ?? ''), $video_tracks_permitted_video_extensions, true)
        || str_starts_with(strtolower($mime), 'audio/')
        || !image_toolbar_matches_file_type($data, $mime, $video_tracks_permitted_video_extensions)
        || resource_file_readonly($data['ref'])
        || (($params['k'] ?? $k ?? '') !== '' && !internal_share_access())
        || ((int) $data['lock_user'] > 0 && (int) $data['lock_user'] !== (int) $userref)
        || !resource_original_processing_allowed((int) $data['ref'])
    ) {
        return;
    }

    if ($video_tracks_allow_original_custom_formats) {
        $params['for_original'] = 'true';
    } elseif (get_alternative_files($data['ref']) === []) {
        return;
    }

    $tools[] = [
        'icon' => 'icon-captions',
        'name' => $lang['video_tracks_create_video_link'],
        'mode' => 'frame',
        'page' => generateURL(
            $baseurl_short . 'plugins/video_tracks/pages/create_video.php',
            $params,
            ['resource_image_panel' => 'edit']
        ),
    ];
}

/** @return array ResourceBot guides resolved against controls available to the current user. */
function HookVideo_tracksAllResourcebot_sequences(): array
{
    return [
        'custom_video' => [
            'start' => 'image_tools',
            'label' => 'video_tracks_create_video_link',
            'finish' => 'video_tracks_intro',
        ],
    ];
}
