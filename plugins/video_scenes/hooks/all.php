<?php

include_once dirname(__DIR__) . '/include/video_scene_functions.php';
include_once dirname(__DIR__, 3) . '/include/job_functions.php';

/**
 * Queue analysis when original video previews are created, including manual recreation.
 *
 * @param int  $ref          Resource reference.
 * @param int  $alternative Alternative file reference; -1 means original.
 * @param bool $generateall Whether all preview sizes were requested.
 * @return void
 */
function HookVideo_scenesAllAfterpreviewcreation($ref, $alternative, $generateall = false)
{
    video_scene_on_preview_creation((int) $ref, (int) $alternative);
}

/**
 * Queue uploaded videos even when preview generation is disabled or deferred.
 *
 * @param int $resource_ref Uploaded resource reference supplied by the upload hook.
 * @return void
 */
function HookVideo_scenesAllUploadfilesuccess($resource_ref)
{
    video_scene_on_upload((int) $resource_ref);
}

/**
 * Remove scene data when the resource is permanently deleted.
 *
 * @param array $resource Resource being deleted after core permission checks.
 * @return void
 */
function HookVideo_scenesAllDelete_resource_extra($resource)
{
    video_scene_delete_resource((int) $resource['ref'], $resource);
}

/**
 * Queue the backfill within the validated setup save, including autosaves.
 *
 * @param array $definition Configuration control.
 * @param array $config Previously processed settings.
 * @param bool $omit Whether the setting is omitted.
 * @param mixed $previous Previous setting value.
 * @return void
 */
function HookVideo_scenesAllCustom_config_post($definition, $config, $omit, $previous)
{
    if (!$omit && $definition[1] === 'video_scene_search_field') {
        $field = (int) $GLOBALS['video_scene_search_field'];
        if ($field > 0 && $field !== (int) $previous) {
            job_queue_add('video_scene', ['backfill_field' => $field]);
        }
    }
}

/**
 * Show retained partial results in the list and job details.
 *
 * @param array $job Queue row.
 * @return string|null Translated status when a description pass partially succeeded.
 */
function HookVideo_scenesAllJob_status_label(array $job): ?string
{
    if ($job['type'] !== 'video_scene' || (int) $job['status'] !== STATUS_COMPLETE) {
        return null;
    }
    $data = json_decode($job['job_data'], true);
    if (!isset($data['missing'], $data['total'])) {
        return null;
    }
    return strtr($GLOBALS['lang']['video_scene_partial'], [
        '%done' => $data['total'] - $data['missing'],
        '%total' => (int) $data['total'],
    ]);
}

/**
 * Index every word of the dedicated scene text, including during a full reindex.
 *
 * @param int $field Field being indexed.
 * @return bool Whether to bypass the site character limit.
 */
function HookVideo_scenesAllIndex_full_node_text(int $field): bool
{
    return $field > 0 && $field === (int) $GLOBALS['video_scene_search_field'];
}
