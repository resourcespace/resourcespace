<?php

include_once __DIR__ . "/../include/boot.php";
command_line_only();
if (
    !$system_wide_config_options['rse_search_notifications']
    && !in_array(true, get_group_config_switches()['rse_search_notifications'] ?? [], true)
) {
    return;
}

// Don't run more than once every 24 hours
$last_search_notifications_cron  = get_sysvar('last_search_notifications_cron', '1970-01-01');

# No need to run if already run in last 24 hours.
if (time() - strtotime($last_search_notifications_cron) < 24 * 60 * 60) {
    if ('cli' == PHP_SAPI) {
        echo " - Skipping search_notifications cron - last run: " . $last_search_notifications_cron . PHP_EOL;
    }
    return false;
}

# Store time to update last run date/time after completion
$this_run_start = date("Y-m-d H:i:s");

$watch_lock = 'watchedsearchescron';
if (is_process_lock($watch_lock)) {
    echo "Process lock in place" . PHP_EOL;
    return;
}
if (!set_process_lock($watch_lock)) {
    echo "Process lock unable to be set" . PHP_EOL;
    return;
}

try {
    $owners = ps_array('SELECT DISTINCT owner AS value FROM search_saved WHERE enabled = 1 ORDER BY owner', []);
    foreach ($owners as $owner) {
        $userdetails = get_user($owner);
        if (!$userdetails || !setup_user($userdetails) || !$GLOBALS['rse_search_notifications']) {
            continue;
        }
        if ($userdetails['username'] === ($anonymous_login ?? '')) {
            search_notification_delete_by_owner($owner);
            continue;
        }
        search_notification_process($owner);
    }
    set_sysvar('last_search_notifications_cron', $this_run_start);
} finally {
    clear_process_lock($watch_lock);
}
