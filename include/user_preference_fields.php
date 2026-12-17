<?php

/** Personal preference definitions in category order, including insertion markers for plugins. */

if (!isset($sections, $userref)) {
    return;
}

$page_def = [];
$page_def[] = 'UserPreferenceResultsDisplaySection';
$page_def[] = config_add_boolean_select(
    'retina_mode',
    $lang['retina_mode'],
    title: '',
    autosave: true,
    checkbox: true
);

// Result display section
$all_field_info = get_fields_for_search_display(array_unique(array_merge(
    $sort_fields,
    $thumbs_display_fields,
    $list_display_fields
)));

$field_titles = array_column($all_field_info, 'title', 'ref');

$sort_order_fields = array('relevance' => $lang['relevance']);

if ($popularity_sort) {
    $sort_order_fields['popularity'] = $lang['popularity'];
}

if ($orderbyrating) {
    $sort_order_fields['rating'] = $lang['rating'];
}

if ($date_column) {
    $sort_order_fields['date'] = $lang['date'];
}

if ($colour_sort) {
    $sort_order_fields['colour'] = $lang['colour'];
}

if ($order_by_resource_id) {
    $sort_order_fields['resourceid'] = $lang['resourceid'];
}

if ($random_sort) {
    $sort_order_fields['random'] = $lang['random'];
}

$sort_order_fields['resourcetype'] = $lang['type'];

// Keep the configured order of the metadata fields available for sorting.
foreach ($sort_fields as $ref) {
    if (isset($field_titles[$ref]) && $ref != ($metadata_template_title_field ?? false)) {
        $sort_order_fields['field' . $ref] = $field_titles[$ref];
    }
}

$page_def[] = config_add_single_select(
    'default_sort',
    $lang['userpreference_default_sort_label'],
    $sort_order_fields,
    true,
    300,
    '',
    true
);
$page_def[] = config_add_single_select(
    'default_sort_direction',
    $lang['userpreference_default_sort_order_label'],
    ['ASC' => 'Ascending', 'DESC' => 'Descending'],
    true,
    300,
    '',
    true
);
$page_def[] = config_add_single_select(
    'default_perpage',
    $lang['userpreference_default_perpage_label'],
    array(24, 48, 72, 120, 240),
    false,
    300,
    '',
    true
);

// Default Display
$default_display_array = array();

$default_display_array['thumbs'] = $lang['largethumbstitle'];
if ($xlthumbs || $GLOBALS['default_display'] == 'xlthumbs') {
    $default_display_array['xlthumbs'] = $lang['xlthumbstitle'];
}
$default_display_array['list'] = $lang['listtitle'];
$default_display_array['strip']  = $lang['striptitle'];

$page_def[] = config_add_single_select(
    'default_display',
    $lang['userpreference_default_display_label'],
    $default_display_array,
    true,
    300,
    '',
    true
);

$page_def[] = config_add_boolean_select(
    'resource_view_modal',
    $lang['userpreference_resource_view_modal_label'],
    title: '',
    autosave: true,
    checkbox: true
);

// User interface section
$page_def[] = 'UserPreferenceUserInterfaceSection';
$page_def[] = config_add_single_select(
    'thumbs_default',
    $lang['userpreference_thumbs_default_label'],
    array(
        'show' => $lang['thumbnails_collection_bar'],
        'actions' => $lang['minimal_collection_bar'],
        'hide' => $lang['hide_collection_bar']
    ),
    true,
    300,
    '',
    true
);
$page_def[] = config_add_boolean_select(
    'hide_search_resource_types',
    $lang['userpreference_hide_search_resource_types'],
    title: '',
    autosave: true,
    checkbox: true
);
$page_def[] = config_add_single_select(
    'upload_then_edit',
    $lang['upload_sequence'],
    array(
        true => $lang['upload_first_then_set_metadata'],
        false => $lang['set_metadata_then_upload']
    ),
    true,
    300,
    '',
    true,
    '',
    false,
    true
);
$page_def[] = config_add_boolean_select(
    'modal_default',
    $lang['userpreference_modal_default'],
    title: '',
    autosave: true,
    checkbox: true
);
$page_def[] = config_add_boolean_select(
    'keyboard_navigation',
    $lang['userpreference_keyboard_navigation'],
    title: '',
    autosave: true,
    checkbox: true
);
$page_def[] = config_add_boolean_select(
    'byte_prefix_mode_decimal',
    $lang['byte_prefix_mode_decimal'],
    title: '',
    autosave: true,
    checkbox: true
);
$page_def[] = config_add_single_select(
    'user_local_timezone',
    $lang['systemconfig_user_local_timezone'],
    timezone_identifiers_list(),
    false,
    300,
    '',
    true
);
$page_def[] = config_add_single_select(
    'user_pref_appearance',
    $lang['user_pref_appearance'],
    array(
        'light' => $lang['user_pref_appearance_light'],
        'dark' => $lang['user_pref_appearance_dark'],
        'device' => $lang['user_pref_appearance_device']
    ),
    true,
    300,
    null,
    true,
    "setThemePreference();",
    false,
    true
);
$page_def[] = config_add_boolean_select(
    'high_contrast_mode',
    $lang['userpreference_high_contrast_mode'],
    title: '',
    autosave: true,
    reload_page: true,
    checkbox: true
);

// Email section, only show if user has got an email address
if (isset($sections['UserPreferenceEmailSection'])) {
    $page_def[] = 'UserPreferenceEmailSection';
    $page_def[] = config_add_boolean_select(
        'cc_me',
        $lang['userpreference_cc_me_label'],
        title: '',
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'email_user_notifications',
        $lang['userpreference_email_me_label'],
        title: '',
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'email_and_user_notifications',
        $lang['user_pref_email_and_user_notifications'],
        title: '',
        autosave: true,
        checkbox: true
    );
    if ($actions_on && $new_action_email_interval > 0) {
        $page_def[] = config_add_boolean_select(
            'user_pref_new_action_emails',
            $lang['user_pref_new_action_emails'],
            title: '',
            autosave: true,
            checkbox: true
        );
    }
    $page_def[] = config_add_boolean_select(
        'user_pref_daily_digest',
        $lang['user_pref_daily_digest'],
        title: '',
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'user_pref_inactive_digest',
        str_replace(
            "[days]",
            (string)(int)$inactive_message_auto_digest_period,
            $lang['user_pref_inactive_digest']
        ),
        title: '',
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'user_pref_daily_digest_mark_read',
        $lang['user_pref_daily_digest_mark_read'],
        title: '',
        autosave: true,
        checkbox: true
    );
}

// System notifications section - used to disable system generated messages
$page_def[] = 'UserPreferenceMessageSection';
$page_def[] = config_add_boolean_select(
    'user_pref_show_notifications',
    $lang['user_pref_show_notifications'],
    title: '',
    autosave: true,
    checkbox: true
);
$page_def[] = config_add_boolean_select(
    'user_pref_resource_notifications',
    $lang['userpreference_resource_notifications'],
    title: '',
    autosave: true,
    checkbox: true
);
if (checkperm("a")) {
    $page_def[] = config_add_boolean_select(
        'user_pref_system_management_notifications',
        $lang['userpreference_system_management_notifications'],
        title: '',
        autosave: true,
        checkbox: true
    );
}

if (checkperm("u")) {
    $page_def[] = config_add_boolean_select(
        'user_pref_user_management_notifications',
        $lang['userpreference_user_management_notifications'],
        title: '',
        autosave: true,
        checkbox: true
    );
}
if (checkperm("R")) {
    $page_def[] = config_add_boolean_select(
        'user_pref_resource_access_notifications',
        $lang['userpreference_resource_access_notifications'],
        title: '',
        autosave: true,
        checkbox: true
    );
}
$page_def[] = "AFTER_MESSAGES_MARKER";

// Actions section - used to configure the alerts that appear in 'My actions'
if (isset($sections['UserPreferenceActionSection'])) {
    $page_def[] = 'UserPreferenceActionSection';
    if (checkperm("R")) {
        $page_def[] = config_add_boolean_select(
            'actions_resource_requests',
            $lang['actions_resource_requests'],
            title: '',
            autosave: true,
            checkbox: true
        );
    }
    if (checkperm("u")) {
        $statesjs = "jQuery('#question_actions_approve_hide_groups').toggle(this.checked);";
        $page_def[] = config_add_boolean_select(
            'actions_account_requests',
            $lang['actions_account_requests'],
            title: '',
            autosave: true,
            on_change_js: $statesjs,
            checkbox: true
        );
        $page_def[] = config_add_checkbox_select(
            'actions_approve_hide_groups',
            $lang['actions_approve_hide_groups'],
            get_usergroups(true, '', true),
            true,
            300,
            1,
            true,
            null,
            !$actions_account_requests
        );
    }

    // Make sure all states are unchecked if they had the deprecated option $actions_resource_review set to false.
    // Also only show this option if it is disabled
    get_config_option(
        ['user' => $userref, 'usergroup' => $usergroup],
        'actions_resource_review',
        $legacy_resource_review,
        true
    );
    if (!$legacy_resource_review) {
        $page_def[] = config_add_boolean_select(
            'actions_resource_review',
            $lang['actions_resource_review'],
            title: '',
            autosave: true,
            checkbox: true
        );
    }
    $available_archive_states = [];
    foreach (get_workflow_state_names() as $state => $name) {
        if (checkperm('e' . $state)) {
            $available_archive_states[$state] = $name;
        }
    }
    $page_def[] = config_add_checkbox_select(
        'actions_notify_states',
        $lang['actions_notify_states'],
        $available_archive_states,
        true,
        300,
        1,
        true,
        null
    );
    $actionrestypes = array_column(get_resource_types(), 'name', 'ref');
    $page_def[] = config_add_checkbox_select(
        'actions_resource_types_hide',
        $lang['actions_resource_types_hide'],
        $actionrestypes,
        true,
        300,
        1,
        true,
        null
    );
    $page_def[] = config_add_boolean_select(
        'actions_modal',
        $lang['actions_modal'],
        title: '',
        autosave: true,
        checkbox: true
    );

    if ($propose_changes) {
        $page_def[] = config_add_boolean_select(
            'actions_propose_changes',
            $lang['actions_propose_changes'],
            autosave: true,
            checkbox: true
        );
    }
    $page_def[] = "AFTER_ACTIONS_MARKER";
}

// Metadata section
if (isset($sections['UserPreferenceMetadataSection'])) {
    $page_def[] = 'UserPreferenceMetadataSection';
    $page_def[] = config_add_boolean_select(
        'exiftool_write_option',
        $lang['userpreference_exiftool_write_metadata_label'],
        title: '',
        autosave: true,
        checkbox: true
    );
}

// Upload options
if (isset($sections['UserPreferenceUploadOptionsSection'])) {
    $page_def[] = 'UserPreferenceUploadOptionsSection';
    if (!isset($autorotation_preference)) {
        $autorotation_preference = $camera_autorotation_checked;
    }
    $page_def[] = config_add_boolean_select(
        'autorotation_preference',
        $lang['user_pref_autorotate'],
        title: '',
        autosave: true,
        checkbox: true
    );
}
