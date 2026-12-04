<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/include/openai_gpt_functions.php';

$resource = (int) ($job_data['resource'] ?? 0);
$field_ref = (int) ($job_data['field'] ?? 0);
$field = get_resource_type_field($field_ref);
$status = STATUS_ERROR;

if ($field && !openai_gpt_image_search_enabled($field)) {
    // The provider, source or field setting was changed while the job was waiting.
    $status = STATUS_COMPLETE;
} elseif (
    $field && get_edit_access($resource)
    && metadata_field_edit_access($field_ref) && metadata_field_view_access($field_ref)
) {
    if (trim((string) get_data_by_field($resource, $field_ref)) !== '') {
        $status = STATUS_COMPLETE;
    } else {
        $preview = get_resource_path($resource, true, 'pre');
        if (is_file($preview) && is_readable($preview)) {
            $previous_overwrite = $GLOBALS['openai_gpt_overwrite_data'];
            try {
                $GLOBALS['openai_gpt_overwrite_data'] = false;
                $updated = openai_gpt_update_field($resource, $field, [], $preview, true);
                $status = !empty($updated[$resource]) ? STATUS_COMPLETE : STATUS_ERROR;
            } catch (Throwable $error) {
                logScript("OpenAI image search job #{$jobref} failed (" . get_class($error) . ')', $log_file);
            } finally {
                $GLOBALS['openai_gpt_overwrite_data'] = $previous_overwrite;
            }
        }
    }
}
if ($status === STATUS_COMPLETE && $GLOBALS['offline_job_delete_completed']) {
    job_queue_delete($jobref);
} else {
    job_queue_update($jobref, $job_data, $status);
}
