<?php

set_sysvar(SYSVAR_UPGRADE_PROGRESS_SCRIPT, 'Migrating optional features to System Configuration');
check_db_structs();

$transaction = 'migrate_core_features';
if (!db_begin_transaction($transaction, true)) {
    throw new RuntimeException('Could not start feature configuration migration.');
}
try {
    foreach (array_keys(CORE_FEATURES) as $feature_name) {
        migrate_plugin_to_core_feature($feature_name, in_array($feature_name, $legacy_plugins ?? [], true));
    }
    if (!db_end_transaction($transaction, true)) {
        throw new RuntimeException('Could not commit feature configuration migration.');
    }
} catch (Throwable $e) {
    db_rollback_transaction($transaction, true);
    throw $e;
} finally {
    clear_query_cache('plugins');
    clear_query_cache('preferences');
}
