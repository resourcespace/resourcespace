<?php

declare(strict_types=1);

require '../include/boot.php';
require '../include/authenticate.php';
require_once '../include/log_export_functions.php';

try {
    $job = (int) getval('job', 0, false, 'is_int_loose');
    if ($job > 0) {
        $message = download_prepared_log_export($job);
    } else {
        enforcePostRequest(false);
        $message = process_log_export(log_export_request());
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    $message = $exception->getMessage();
} catch (Throwable $exception) {
    log_error('log_export', get_class($exception));
    http_response_code(500);
    $message = $lang['log_export_failed'];
}

if ($message !== '') {
    include '../include/header.php';
    ?>
    <div class="BasicsBox">
        <h1><?php echo escape($lang['download_log_csv']); ?></h1>
        <p><?php echo escape($message); ?></p>
    </div>
    <?php
    include '../include/footer.php';
}
