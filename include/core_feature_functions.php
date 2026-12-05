<?php

/**
 * Locate a built-in feature's settings within System Configuration.
 *
 * @param string $name Registered core feature name.
 * @return string Absolute URL to the corresponding settings section.
 */
function core_feature_config_url(string $name): string
{
    return generateURL(
        $GLOBALS['baseurl'] . '/pages/admin/admin_system_config.php',
        ['section' => CORE_FEATURE_SECTIONS[$name]]
    );
}

/**
 * Read a feature's stored options, preserving JSON value types.
 *
 * @param string $name Registered core feature name.
 * @return array|null Settings, or null if the installation has no stored overrides.
 * @throws JsonException If persisted settings contain invalid JSON.
 */
function get_core_feature_options(string $name): ?array
{
    if (!isset(CORE_FEATURES[$name]) || !get_config_option([], "core_feature_{$name}_options", $json)) {
        return null;
    }
    return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Store a feature's setup options as a system preference, retaining array structure and scalar types.
 *
 * @param string $name Core feature name.
 * @param array $options Settings accepted by the feature's setup form.
 * @return bool Whether the settings were saved.
 */
function set_core_feature_options(string $name, array $options): bool
{
    if (!isset(CORE_FEATURES[$name])) {
        return false;
    }
    $json = json_encode($options, JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    return set_config_option(null, "core_feature_{$name}_options", $json);
}

/**
 * Get enabled core features and their hook configuration. Before the upgrade runs, honour the old registry.
 *
 * @return array Feature records keyed by name, including priority and group restrictions.
 */
function get_active_core_features(): array
{
    $level = (int) get_sysvar('upgrade_system_level', 0);
    if ($level < 35) {
        $records = ps_query(
            'SELECT name, enabled_groups, config, config_json, priority FROM plugins WHERE inst_version >= 0',
            [],
            'plugins'
        );
        return array_intersect_key(array_column($records, null, 'name'), CORE_FEATURES);
    }

    if (isset($GLOBALS['active_core_features'])) {
        return $GLOBALS['active_core_features'];
    }
    $options = [];
    get_config_options([], $options);
    $settings = array_column($options, 'value', 'parameter');
    $overrides = [];
    $group_settings = array_map(
        static fn(string $name): string => 'core_feature_' . $name,
        array_diff(array_keys(CORE_FEATURES), CORE_FEATURES_ALL_GROUPS)
    );
    $rows = ps_query(
        'SELECT usergroup, parameter, `value` FROM user_preferences
          WHERE user IS NULL AND usergroup IS NOT NULL AND parameter IN (' . ps_param_insert(count($group_settings)) . ')',
        ps_param_fill($group_settings, 's'),
        'preferences'
    );
    foreach ($rows as $row) {
        $overrides[$row['parameter']][(int) $row['usergroup']] = $row['value'] === '1';
    }

    $features = [];
    foreach (CORE_FEATURES as $name => $priority) {
        $setting = "core_feature_{$name}";
        $default = (bool) ($settings[$setting] ?? $GLOBALS['system_wide_config_options'][$setting] ?? $GLOBALS[$setting] ?? false);
        $groups = $overrides[$setting] ?? [];
        if (!$default && !in_array(true, $groups, true)) {
            continue;
        }
        $features[$name] = [
            'name' => $name,
            'system_enabled' => $default,
            'group_options' => $groups,
            'enabled_groups' => '',
            'config' => null,
            'config_json' => $settings[$setting . '_options'] ?? null,
            'priority' => (int) ($settings[$setting . '_priority'] ?? $priority),
        ];
        // A request can load before the upgrade converts the old system-scoped allowlist.
        if ($level === 35 && ($settings[$setting . '_groups'] ?? '') !== '') {
            $features[$name]['enabled_groups'] = $settings[$setting . '_groups'];
            unset($features[$name]['system_enabled']);
        }
    }
    $GLOBALS['active_core_features'] = $features;
    return $features;
}

/**
 * Resolve a feature or plugin's activation in the pre-login or user group context.
 * An explicit group feature switch overrides the inherited preference and system default.
 *
 * @param array $record Feature or plugin registry record.
 * @param int|null $group User group reference, or null before login.
 * @return bool Whether callbacks should run in this context.
 */
function extension_enabled_for_group(array $record, ?int $group): bool
{
    if (!isset($record['system_enabled'])) {
        return plugin_enabled_for_group(
            $record['enabled_groups'],
            $record['disable_group_select'] ?? in_array($record['name'], CORE_FEATURES_ALL_GROUPS, true),
            $group
        );
    }
    $overrides = $record['group_options'];
    if ($group === null || $group < 1 || $overrides === []) {
        return $record['system_enabled'];
    }
    return $overrides[$group]
        ?? $overrides[get_usergroup_parent_for_inherit_flag($group, 'preferences')]
        ?? $record['system_enabled'];
}

/**
 * Check whether a core feature is available to a user group.
 *
 * @param string $name Core feature name.
 * @param int|null $group Group to check, defaulting to the current user or the pre-login context.
 * @return bool Whether the feature is enabled for this group.
 */
function core_feature_enabled(string $name, ?int $group = null): bool
{
    if (!isset(CORE_FEATURES[$name])) {
        return false;
    }
    $feature = get_active_core_features()[$name] ?? null;
    return $feature !== null && extension_enabled_for_group(
        $feature,
        $group ?? (isset($GLOBALS['usergroup']) ? (int) $GLOBALS['usergroup'] : null)
    );
}

/**
 * Enforce feature availability on a direct request.
 *
 * @param string $name Core feature name.
 * @return void Ends the request with HTTP 403 when unavailable.
 */
function require_core_feature(string $name): void
{
    if (!core_feature_enabled($name)) {
        http_response_code(403);
        exit(escape($GLOBALS['lang']['error-permissiondenied']));
    }
}

/**
 * Combine core feature and plugin callbacks in their configured execution order.
 *
 * @return array Active records in priority and name order, before group selection.
 */
function get_active_extensions(): array
{
    $records = array_merge(get_active_plugins(), array_values(get_active_core_features()));
    foreach ($records as &$record) {
        $record['disable_group_select'] = isset(CORE_FEATURES[$record['name']])
            ? in_array($record['name'], CORE_FEATURES_ALL_GROUPS, true)
            : (bool) get_plugin_yaml($record['name'], false)['disable_group_select'];
    }
    unset($record);
    usort($records, static fn(array $a, array $b): int =>
        ((int) $a['priority'] <=> (int) $b['priority']) ?: strcmp($a['name'], $b['name']));
    return $records;
}
