<?php

/** Run due SharePoint rules in an isolated CLI process, keeping the cron user's permissions intact. */
function HookSharepointAllCron(): void
{
    require_once dirname(__DIR__) . '/include/bootstrap.php';
    if (PHP_SAPI !== 'cli') {
        return;
    }
    if (sharepoint_due() !== []) {
        run_command(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/batch/sync.php'));
    } else {
        sharepoint_prune_activity();
    }
}
