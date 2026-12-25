<?php

include_once __DIR__ . "/../../include/boot.php";
command_line_only();

if (isset($anonymous_login)) {
    $lastrun  = get_sysvar('last_remove_anonymous_collections', '1970-01-01');
    # Don't run if already run in last 24 hours.
    if (time() - strtotime($lastrun) < 24 * 60 * 60) {
        echo " - Skipping remove_anonymous_collections  - last run: " . $lastrun . "<br />\n";
        return false;
    }

    foreach ((array) $anonymous_login as $anonymous_user) {
        $anonref = ps_value('SELECT ref AS value FROM user WHERE username = ?', ['s', $anonymous_user], 0);
        echo "Deleting old anonymous collections for user " . $anonymous_user . "(ref: " . $anonref . ")\r\n";

        // Cron has no signed-in owner. Private collections require 'a' to write and 'h' to delete.
        $dcols = bypass_permissions(['a', 'h'], 'delete_old_collections', [$anonref, 7]);
        echo "Deleted " . $dcols . " collections for user " . $anonymous_user . "\r\n";
    }

    # Update last sent date/time.
    set_sysvar("last_remove_anonymous_collections", date("Y-m-d H:i:s"));
}
