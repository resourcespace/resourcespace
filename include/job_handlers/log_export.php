<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/log_export_functions.php';

global $baseurl_short, $lang, $use_error_exception;
$filters = $job_data['filters'];
$partial = null;
$previous_error_mode = $use_error_exception ?? false;
$failure_message = $job_failure_text;
try {
    $use_error_exception = true;
    if ($filters['scope'] === 'resource') {
        // A previous job in this worker may have used a different user or search filter.
        $ref = $filters['ref'];
        unset($GLOBALS['resource_access_cache'][$ref], $GLOBALS['get_resource_data_cache'][$ref]);
    }
    $active_user = validate_user(new PreparedStatementQuery('u.ref = ?', ['i', $job['user']]), true);
    if (
        !$active_user || !setup_user($active_user[0]) || !log_export_allowed($filters)
        || $job_data['access'] !== log_export_access_signature()
    ) {
        $failure_message = $lang['log_export_access_changed'];
        throw new RuntimeException('Log export permission changed');
    }
    $failure_message = $lang['log_export_storage_failed'];
    $path = log_export_path((int) $jobref);
    $use_error_exception = true;
    $directory = dirname($path);
    if (!is_dir($directory) || !is_writable($directory)) {
        throw new RuntimeException('Cannot create log export file');
    }
    // Create exclusively on the destination filesystem so publication by rename is atomic.
    $candidate = $path . '.' . bin2hex(random_bytes(16)) . '.part';
    $previous_umask = umask(0077);
    try {
        $stream = fopen($candidate, 'xb');
    } finally {
        umask($previous_umask);
    }
    if ($stream === false) {
        throw new RuntimeException('Cannot create log export file');
    }
    $partial = $candidate;
    try {
        // The CSV has mode 0600. Verify that the download process can read it before generating the export.
        $failure_message = $lang['log_export_worker_account'];
        $owner = fstat($stream)['uid'];
        if (isset($job_data['web_uid']) && $owner !== $job_data['web_uid']) {
            throw new RuntimeException('Worker file ownership differs from web account');
        }
        // Older jobs have no recorded UID. Catch root-owned files in a service-owned download directory.
        if (!isset($job_data['web_uid']) && $owner === 0 && fileowner($directory) !== 0) {
            throw new RuntimeException('Root-owned private CSV in service download directory');
        }
        $failure_message = $job_failure_text;
        $count = write_log_export($stream, $filters, null);
        if (!fflush($stream)) {
            throw new RuntimeException('Unable to flush log export file');
        }
    } finally {
        fclose($stream);
    }
    if ($count === 0) {
        job_queue_update($jobref, $job_data, STATUS_COMPLETE);
        message_add($job['user'], $lang['nodata']);
        return;
    }
    $job_data['expires'] = time() + 86400 * DOWNLOAD_FILE_LIFETIME;
    $cleanup = job_queue_add('delete_file', ['file' => $path], $job['user'], date('Y-m-d H:i:s', $job_data['expires']));
    if (!is_int_loose($cleanup) && $cleanup !== $lang['job_queue_duplicate_message']) {
        throw new RuntimeException('Unable to schedule log export cleanup');
    }
    if (!rename($partial, $path)) {
        throw new RuntimeException('Unable to publish log export file');
    }
    job_queue_update($jobref, $job_data, STATUS_COMPLETE);
    $url = generateURL($baseurl_short . 'pages/log_export.php', ['job' => $jobref]);
    message_add($job['user'], $job_success_text, $url);
} catch (Throwable $exception) {
    $notification = str_replace('[jobnumber]', (string) $jobref, $failure_message);
    $diagnostic = 'Log export job ' . (int) $jobref . ': ' . $notification;
    log_error('log_export', $diagnostic, get_class($exception));
    logScript($diagnostic);
    job_queue_update($jobref, $job_data, STATUS_ERROR);
    message_add($job['user'], $notification);
} finally {
    try {
        if ($partial !== null && is_file($partial) && !unlink($partial)) {
            throw new RuntimeException('Unable to remove partial export');
        }
    } catch (Throwable $exception) {
        log_error('log_export', 'Could not clean up partial log export job ' . (int) $jobref, get_class($exception));
    } finally {
        $use_error_exception = $previous_error_mode;
    }
}
