<?php

include_once dirname(__DIR__) . '/include/video_scene_functions.php';

video_scene_log('Starting scene job #' . (int) $jobref, $log_file);
$summary = [];
unset($job_data['diagnostic'], $job_data['missing'], $job_data['total']);
try {
    if (isset($job_data['backfill_field'])) {
        video_scene_backfill((int) $job_data['backfill_field']);
        $completed = true;
    } else {
        $completed = video_scene_process($job_data, $log_file, $summary);
    }
    if ($completed && $GLOBALS['offline_job_delete_completed']) {
        job_queue_delete($jobref);
    } else {
        // Retain partially successful jobs so an administrator can retry the missing shots.
        $partial = !$completed && $summary['missing'] < $summary['total'];
        job_queue_update($jobref, $summary + $job_data, $completed || $partial ? STATUS_COMPLETE : STATUS_ERROR);
    }
    video_scene_log($completed ? 'Completed' : 'Scene boundaries saved with missing descriptions.', $log_file);
} catch (Throwable $error) {
    $summary['diagnostic'] = $error instanceof RuntimeException
        ? $error->getMessage() : 'Unexpected scene processing error (' . get_class($error) . ').';
    video_scene_log($summary['diagnostic'], $log_file);
    job_queue_update($jobref, $summary + $job_data, STATUS_ERROR);
}
