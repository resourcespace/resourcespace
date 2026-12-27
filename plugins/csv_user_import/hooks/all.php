<?php

/** @return array ResourceBot guides resolved against controls available to the current user. */
function HookCsv_user_importAllResourcebot_sequences(): array
{
    if (!checkperm('u')) {
        return [];
    }
    return [
        'import_users' => [
            'start' => 'manage_users',
            'label' => 'csv_user_import_import',
            'finish' => 'csv_user_import_guide',
        ],
    ];
}
