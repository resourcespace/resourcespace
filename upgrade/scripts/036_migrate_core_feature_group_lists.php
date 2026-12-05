<?php

set_sysvar(SYSVAR_UPGRADE_PROGRESS_SCRIPT, 'Migrating feature access to user group configuration');

$transaction = 'migrate_core_feature_group_lists';
if (!db_begin_transaction($transaction, true)) {
    throw new RuntimeException('Could not start feature group access migration.');
}
try {
    foreach (array_keys(CORE_FEATURES) as $feature_name) {
        migrate_core_feature_group_list($feature_name);
    }
    if (!db_end_transaction($transaction, true)) {
        throw new RuntimeException('Could not commit feature group access migration.');
    }
} catch (Throwable $e) {
    db_rollback_transaction($transaction, true);
    throw $e;
} finally {
    clear_query_cache('preferences');
}
