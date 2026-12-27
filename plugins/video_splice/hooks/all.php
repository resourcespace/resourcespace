<?php

function HookVideo_spliceAllInitialise()
{
    global $videosplice_fieldvars;
    config_register_core_fieldvars("Video splice plugin", $videosplice_fieldvars);
}

function HookVideo_spliceAllRender_actions_add_collection_option($top_actions, array $options)
{
    global $collection,$lang,$pagename,$baseurl_short, $videosplice_allowed_extensions;

    // Make sure this check takes place before $GLOBALS["hook_return_value"] can be unset by subsequent calls to hook()
    if (isset($GLOBALS["hook_return_value"]) && is_array($GLOBALS["hook_return_value"])) {
        // @see hook() for an explanation about the hook_return_value global
        $options = $GLOBALS["hook_return_value"];
    }

    $collection_resources = do_search("!collection" . $collection, '', 'collection', '0', -1, "ASC");
    $videos = [];
    if (is_array($collection_resources)) {
        foreach ($collection_resources as $resource) {
            if (
                isset($resource['file_extension'], $resource['ref'])
                && in_array($resource['file_extension'], $videosplice_allowed_extensions)
                && !resource_file_readonly($resource['ref'])
            ) {
                $videos[] = $resource;
            }
        }
    }

    $min_access = collection_min_access($videos);
    unset($GLOBALS['hook_return_value']);

    if ($pagename == "collections" && count($videos) > 0 && $min_access === 0) {
        $option = array(
            "value" => "video_splice",
            "label" => $lang["action-splice"],
            "data_attr" => array(
                "url" => generateURL("{$baseurl_short}plugins/video_splice/pages/splice.php", array("collection" => $collection)),
            ),
            "category" => ACTIONGROUP_ADVANCED
        );

        $options[] = $option;
    }

    return $options;
}

/**
 * Offer Trim for supported videos when the original can be processed.
 *
 * @param array $tools Toolbar definitions, updated in place.
 * @param array $data Resource data for type and access checks.
 * @param array $params Resource and navigation context.
 * @param string $mime Detected original-file MIME type, if available.
 * @return void
 */
function HookVideo_spliceAllImage_edit_tools(array &$tools, array $data, array $params, string $mime): void
{
    global $baseurl_short, $lang, $videosplice_allowed_extensions, $username, $anonymous_login, $userref, $k;

    if (
        !image_toolbar_matches_file_type($data, $mime, $videosplice_allowed_extensions)
        || str_starts_with(strtolower($mime), 'audio/')
        || (int) $data['ref'] <= 0
        || resource_file_readonly($data['ref'])
        || (isset($anonymous_login) && $username === $anonymous_login)
        || (($params['k'] ?? $k ?? '') !== '' && !internal_share_access())
        || ((int) $data['lock_user'] > 0 && (int) $data['lock_user'] !== (int) $userref)
    ) {
        return;
    }

    require_once __DIR__ . '/../include/splice_functions.php';
    if (!video_splice_can_process_original((int) $data['ref'])) {
        return;
    }

    $tools[] = [
        'icon' => 'icon-scissors-line-dashed',
        'name' => $lang['action-trim'],
        'mode' => 'frame',
        'page' => generateURL($baseurl_short . 'plugins/video_splice/pages/trim.php', $params, ['resource_image_panel' => 'edit']),
    ];
}

/** @return array ResourceBot guides resolved against controls available to the current user. */
function HookVideo_spliceAllResourcebot_sequences(): array
{
    return [
        'trim_video' => [
            'start' => 'image_tools',
            'label' => 'action-trim',
            'finish' => 'video-trim-hint',
        ],
    ];
}
