<?php

set_sysvar(SYSVAR_UPGRADE_PROGRESS_SCRIPT, 'Migrating plugin settings to System Configuration');
check_db_structs();

$transaction = 'migrate_plugin_settings';
if (!db_begin_transaction($transaction, true)) {
    throw new RuntimeException('Could not start plugin configuration migration.');
}
try {
    foreach (RETIRED_PLUGINS as $plugin_name) {
        migrate_plugin_settings($plugin_name, in_array($plugin_name, $legacy_plugins ?? [], true));
    }
    if (!db_end_transaction($transaction, true)) {
        throw new RuntimeException('Could not commit plugin configuration migration.');
    }
} catch (Throwable $e) {
    db_rollback_transaction($transaction, true);
    throw $e;
} finally {
    clear_query_cache('plugins');
    clear_query_cache('preferences');
}
