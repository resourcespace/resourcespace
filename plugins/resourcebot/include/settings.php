<?php

declare(strict_types=1);

/**
 * Reduce native form definitions to translated captions and a small set of fixed choices.
 * Never serialise a definition. Even its choices can contain users, groups or other site data.
 *
 * @param array $definitions Fields in one section, keyed or sequential.
 * @param array $captions Set of recognised language strings.
 * @return array<string, string|list<string>> Captions by local option name. Names stay on the server.
 */
function resourcebot_setting_labels(array $definitions, array $captions): array
{
    $labels = [];
    foreach ($definitions as $field) {
        if (
            !is_array($field) || !isset($field[1], $field[2]) || !is_string($field[2])
            || !isset($captions[$field[2]]) || mb_strlen($field[2]) > 180
            || !in_array($field[0], [
                'text_input', 'integer_input', 'file_input', 'single_select', 'boolean_select', 'checkbox_select',
                'multi_select', 'multi_rtype_select', 'field_list', 'option_list', 'format_list',
            ], true)
            || ($field[0] === 'text_input' && $field[3])
        ) {
            continue;
        }
        $label = $field[2];
        if (
            $field[0] === 'single_select' && in_array($field[1], [
                'user_pref_appearance', 'thumbs_default', 'upload_then_edit', 'default_display',
            ], true)
        ) {
            $choices = array_filter($field[3], static fn($choice) => is_string($choice) && isset($captions[$choice]));
            $label = array_merge([$label], array_values($choices));
        }
        $labels[$field[1]] = $label;
    }
    return $labels;
}

/**
 * Read the same field definitions as Preferences and System Configuration, only for a question.
 * Restrict output by server-authorised sections, conditional preferences and locked settings.
 *
 * @param array $routes Permitted page keys from resourcebot_routes().
 * @return array Section guide IDs and lists of captions, without current selections or form values.
 */
function resourcebot_settings(array $routes): array
{
    global $lang, $userref, $usergroup, $sort_fields, $thumbs_display_fields, $list_display_fields,
        $popularity_sort, $orderbyrating, $date_column, $colour_sort, $order_by_resource_id, $random_sort,
        $metadata_template_title_field, $xlthumbs, $actions_on, $new_action_email_interval,
        $inactive_message_auto_digest_period, $actions_account_requests, $propose_changes,
        $camera_autorotation_checked, $languages, $system_config_hide, $results_display_array;

    $captions = array_fill_keys(array_filter($lang, 'is_string'), true);
    $settings = [];
    if (isset($routes['userpreferences'])) {
        $sections = user_preference_sections();
        require RESOURCESPACE_BASE_PATH . '/include/user_preference_fields.php';
        $groups = [];
        $guide = '';
        foreach ($page_def as $item) {
            if (is_string($item) && isset($sections[$item])) {
                $guide = 'preferences_' . $sections[$item][0];
            } elseif (is_array($item) && isset($routes[$guide])) {
                $groups[$guide][] = $item;
            }
        }
        foreach ($groups as $guide => $fields) {
            $settings[$guide] = array_values(resourcebot_setting_labels($fields, $captions));
        }
    }
    if (isset($routes['pluginssetup'])) {
        require_once RESOURCESPACE_BASE_PATH . '/include/annotation_functions.php';
        // Use the read-only global search path. Never build the debug user picker or a live form.
        $global_search = true;
        $section_url = '';
        $system_wide_config_options = $GLOBALS['system_wide_config_options'];
        foreach (system_config_sections() as $section => [$key]) {
            $guide = 'configure_' . $key;
            if (!isset($routes[$guide]) || $section === 'SystemConfigDebugSection') {
                continue;
            }
            require RESOURCESPACE_BASE_PATH . '/include/system_config_fields.php';
            $fields = config_exclude_hidden_fields($page_def, $system_config_hide, $system_wide_config_options);
            $settings[$guide] = array_values(resourcebot_setting_labels($fields, $captions));
        }
    }
    return array_filter($settings);
}
