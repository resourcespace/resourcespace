<?php

declare(strict_types=1);

/** Administration requires a named system administrator and an active plugin. */
function sharepoint_can_manage(): bool
{
    return in_array('sharepoint', $GLOBALS['plugins'] ?? [], true)
        && !empty($GLOBALS['userref']) && $GLOBALS['username'] !== ($GLOBALS['anonymous_login'] ?? '')
        && checkperm('a');
}

/**
 * Return approved, unexpired named account choices and the administrator references for the advisory.
 *
 * @return array{choices: array<int, string>, administrators: list<int>}
 */
function sharepoint_service_user_options(): array
{
    $choices = [0 => $GLOBALS['lang']['sharepoint_no_service_user']];
    $administrators = [];
    $groups = array_column(get_usergroups(), null, 'ref');
    $admin_granted = in_array('a', explode(',', trim($GLOBALS['global_permissions'] ?? '')), true);
    $admin_masked = in_array('a', explode(',', trim($GLOBALS['global_permissions_mask'] ?? '')), true);
    foreach (get_users(approvalstate: 1, selectcolumns: 'u.account_expires') as $user) {
        $expires = $user['account_expires'];
        if (
            $user['username'] === ($GLOBALS['anonymous_login'] ?? '')
            || ($expires !== null && $expires !== '0000-00-00 00:00:00' && strtotime($expires) <= time())
        ) {
            continue;
        }
        $choices[$user['ref']] = $user['username'];
        $group = $groups[$user['usergroup']] ?? [];
        $permissions = $group['permissions'] ?? '';
        if (in_array('permissions', explode(',', $group['inherit_flags'] ?? ''), true)) {
            $permissions = $groups[$group['parent']]['permissions'] ?? $permissions;
        }
        if (!$admin_masked && ($admin_granted || in_array('a', explode(',', trim($permissions)), true))) {
            $administrators[] = (int) $user['ref'];
        }
    }
    return ['choices' => $choices, 'administrators' => $administrators];
}

/**
 * Save the connection options and update the encrypted secret only on an explicit replacement or clear.
 * Keep credentials outside the settings written to the plugin configuration activity log.
 */
function sharepoint_save_connection(#[\SensitiveParameter] array $input, array $users): void
{
    $tenant = sharepoint_text($input, 'sharepoint_tenant_id', 36);
    $client = sharepoint_text($input, 'sharepoint_client_id', 36);
    $user = sharepoint_integer($input, 'sharepoint_service_user', 0, PHP_INT_MAX);
    $secret = $input['sharepoint_client_secret'] ?? '';
    $clear = ($input['sharepoint_clear_saved_secret'] ?? '') === '1';
    foreach ([$tenant, $client] as $id) {
        if ($id !== '' && !preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $id)) {
            throw new InvalidArgumentException('sharepoint_invalid_app_ids');
        }
    }
    if (!isset($users[$user])) {
        throw new InvalidArgumentException('sharepoint_identity');
    }
    if (!is_string($secret) || strlen($secret) > 2048 || ($clear && $secret !== '')) {
        throw new InvalidArgumentException('sharepoint_secret_invalid');
    }
    $encrypted = $secret === '' ? null : rsEncrypt($secret, 'sharepoint_client_credential');
    $config = [
        'sharepoint_tenant_id' => $tenant,
        'sharepoint_client_id' => $client,
        'sharepoint_service_user' => $user,
    ];
    sharepoint_locked('connection-settings', static function () use ($config, $clear, $encrypted): void {
        set_plugin_config('sharepoint', $config);
        if ($clear || $encrypted !== null) {
            set_sysvar('sharepoint_client_credential', $encrypted);
        }
    });
}

/** Consume the sensitive form value before rendering, then save through the connection handler. */
function sharepoint_process_connection_post(array $users): void
{
    $input = $_POST;
    unset($_POST['sharepoint_client_secret'], $_REQUEST['sharepoint_client_secret']);
    sharepoint_save_connection($input, $users);
}

/** Read and validate a scalar or reject the complete change. */
function sharepoint_text(array $input, string $key, int $limit = 255): string
{
    $value = $input[$key] ?? '';
    if (!is_scalar($value) || mb_strlen((string) $value) > $limit) {
        throw new InvalidArgumentException('sharepoint_invalid');
    }
    return trim((string) $value);
}

/** Numeric settings must be genuine integers in range, including signed workflow states. */
function sharepoint_integer(array $input, string $key, int $min, int $max): int
{
    $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT);
    if ($value === false || $value < $min || $value > $max) {
        throw new InvalidArgumentException('sharepoint_invalid');
    }
    return $value;
}

/** Accept only an object mapping known ResourceSpace fields and scalar text or SharePoint internal names. */
function sharepoint_fields(string $json, bool $defaults): array
{
    if ($json === '') {
        return [];
    }
    $map = json_decode($json);
    if (!$map instanceof stdClass || count((array) $map) > 100) {
        throw new InvalidArgumentException('sharepoint_invalid_mapping');
    }
    $result = [];
    foreach ($map as $key => $value) {
        $field = $defaults ? $key : $value;
        if (
            !is_scalar($field) || !ctype_digit((string) $field) || (int) $field < 1
            || !get_resource_type_field((int) $field)
            || ($defaults && !is_string($value))
            || (!$defaults && !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $key))
        ) {
            throw new InvalidArgumentException('sharepoint_invalid_mapping');
        }
        $result[$key] = $defaults ? $value : (int) $value;
    }
    return $result;
}

/** Select named collections using the same collection lists available elsewhere in ResourceSpace. */
function sharepoint_collection_choices(int $selected): array
{
    $users = array_unique(array_filter([
        (int) $GLOBALS['userref'],
        (int) ($GLOBALS['sharepoint_service_user'] ?? 0),
    ]));
    $collections = [];
    foreach ($users as $user) {
        foreach (get_user_collections($user, auto_create: false) as $collection) {
            $collections[(int) $collection['ref']] = $collection;
        }
    }
    if ($selected && !isset($collections[$selected]) && ($collection = get_collection($selected))) {
        $collections[$selected] = $collection;
    }
    $choices = [];
    foreach ($collections as $id => $collection) {
        $choices[$id] = html_entity_decode(i18n_get_collection_name($collection), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    natcasesort($choices);
    return $choices;
}

/** Validate and persist a rule. Identity and ownership stay tied to the original drive and source. */
function sharepoint_save_rule(array $input): int
{
    $ref = sharepoint_integer($input, 'ref', 0, PHP_INT_MAX);
    $name = sharepoint_text($input, 'name', 150);
    $direction = sharepoint_text($input, 'direction');
    $site = sharepoint_text($input, 'site_id');
    $drive = sharepoint_text($input, 'drive_id');
    $folder = sharepoint_text($input, 'folder_id') ?: 'root';
    foreach ([$site, $drive, $folder] as $id) {
        if (!preg_match('/^[A-Za-z0-9_!,=.-]{1,255}$/D', $id) || $id === '.' || $id === '..') {
            throw new InvalidArgumentException('sharepoint_invalid_location');
        }
    }
    if ($name === '' || !in_array($direction, ['import', 'publish'], true)) {
        throw new InvalidArgumentException('sharepoint_invalid');
    }
    $interval = sharepoint_integer($input, 'interval_minutes', 1, 525600);
    $source = $direction === 'publish' ? sharepoint_text($input, 'source') : 'collection';
    $source = $source ?: 'collection';
    if (!in_array($source, ['collection', 'filter', 'all'], true)) {
        throw new InvalidArgumentException('sharepoint_invalid');
    }
    $config = [
        'collection' => $source === 'collection'
            ? sharepoint_integer($input, 'collection', $direction === 'publish' ? 1 : 0, PHP_INT_MAX)
            : 0,
        'columns' => sharepoint_fields(sharepoint_text($input, 'columns', 20000), false),
    ];
    if ($config['collection'] && !get_collection($config['collection'])) {
        throw new InvalidArgumentException('sharepoint_invalid');
    }
    if ($direction === 'import') {
        $config += [
            'resource_type' => sharepoint_integer($input, 'resource_type', 1, PHP_INT_MAX),
            'initial_state' => sharepoint_integer($input, 'initial_state', -9999, 9999),
            'defaults' => sharepoint_fields(sharepoint_text($input, 'defaults', 20000), true),
            'include_subfolders' => isset($input['include_subfolders']),
            'update_existing' => isset($input['update_existing']),
            'removal_state' => sharepoint_text($input, 'removal_state') === '' ? null
                : sharepoint_integer($input, 'removal_state', 1, 9999),
        ];
        $states = array_diff(get_workflow_states(), [3, $GLOBALS['resource_deletion_state'] ?? 3]);
        if (
            !in_array($config['initial_state'], $states) ||
            ($config['removal_state'] !== null &&
            !in_array($config['removal_state'], $states)) ||
            !in_array($config['resource_type'], array_column(get_resource_types(), 'ref'))
        ) {
            throw new InvalidArgumentException('sharepoint_invalid');
        }
    } else {
        $config += [
            'source' => $source,
            'saved_search' => $source === 'collection'
                ? sharepoint_integer($input + ['saved_search' => 0], 'saved_search', 0, PHP_INT_MAX)
                : 0,
            'rendition' => sharepoint_text($input, 'rendition', 20),
            'removed' => sharepoint_text($input, 'removed'),
            'ineligible' => sharepoint_text($input, 'ineligible'),
        ];
        if ($source === 'filter') {
            $config['filter'] = sharepoint_integer($input, 'filter', 1, PHP_INT_MAX);
            if (!get_filter($config['filter'])) {
                throw new InvalidArgumentException('sharepoint_filter_unavailable');
            }
        }
        $sizes = array_column(get_all_image_sizes(false), 'id');
        $searches = $config['saved_search'] ? array_column(get_saved_searches($config['collection']), 'ref') : [];
        if (
            ($config['rendition'] !== '' && !in_array($config['rendition'], $sizes, true))
            || ($config['saved_search'] && !in_array($config['saved_search'], $searches))
            || !in_array($config['removed'], ['remove', 'retain'], true)
            || !in_array($config['ineligible'], ['remove', 'retain'], true)
        ) {
            throw new InvalidArgumentException('sharepoint_invalid');
        }
    }
    $save = static function () use ($ref, $name, $direction, $site, $drive, $folder, $interval, $config, $input): int {
        $opposite = ps_query(
            'SELECT ref FROM sharepoint_rule WHERE drive_id = ? AND direction <> ? LIMIT 1',
            ['s', $drive, 's', $direction],
            logthis: 0
        );
        if ($opposite) {
            throw new InvalidArgumentException('sharepoint_overlap');
        }
        $params = [
            's', $name, 'i', isset($input['enabled']) ? 1 : 0,
            'i', $interval, 's', json_encode($config, JSON_THROW_ON_ERROR),
        ];
        if ($ref > 0) {
            $old = sharepoint_rule($ref);
            if (
                $old === null || [$direction, $site, $drive, $folder] !==
                [$old['direction'], $old['site_id'], $old['drive_id'], $old['folder_id']]
            ) {
                throw new InvalidArgumentException('sharepoint_immutable');
            }
            if ($old['config'] !== $config) {
                sharepoint_save_state($ref, []);
                ps_query('DELETE FROM sharepoint_import_queue WHERE rule_id = ?', ['i', $ref]);
            }
            ps_query(
                'UPDATE sharepoint_rule SET name = ?, enabled = ?, interval_minutes = ?, config = ?, next_run = NOW()
                 WHERE ref = ?',
                [...$params, 'i', $ref]
            );
            return $ref;
        }
        ps_query(
            'INSERT INTO sharepoint_rule (name, enabled, interval_minutes, config, direction,
                site_id, drive_id, folder_id, next_run) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [...$params, 's', $direction, 's', $site, 's', $drive, 's', $folder]
        );
        return (int) sql_insert_id();
    };
    $change = static fn() => sharepoint_change($save);
    return sharepoint_locked(
        'rule-definitions',
        static fn() => $ref ? sharepoint_locked("rule-$ref", $change) : $change()
    );
}

/** Queue, pause, resume, rebuild or delete a rule under the worker's lock. Assets never cascade. */
function sharepoint_rule_action(int $ref, string $action): void
{
    $change = static function () use ($ref, $action): void {
        $rule = sharepoint_rule($ref);
        if (!$rule) {
            throw new InvalidArgumentException('sharepoint_invalid');
        }
        $params = ['i', $ref];
        if ($action === 'delete') {
            ps_query('DELETE FROM sharepoint_rule WHERE ref = ?', $params);
            ps_query('DELETE FROM sharepoint_import_queue WHERE rule_id = ?', $params);
            ps_query('DELETE FROM sharepoint_map WHERE rule_id = ?', $params);
        } elseif ($action === 'disable') {
            ps_query("UPDATE sharepoint_rule SET enabled = 0, status = 'idle' WHERE ref = ?", $params);
        } elseif (in_array($action, ['enable', 'run', 'rebuild'], true)) {
            if ($action === 'rebuild') {
                sharepoint_save_state($ref, []);
                ps_query('DELETE FROM sharepoint_import_queue WHERE rule_id = ?', $params);
            }
            if ($action === 'enable') {
                ps_query('UPDATE sharepoint_rule SET enabled = 1 WHERE ref = ?', $params);
            }
            if (!$rule['enabled'] && $action === 'run') {
                throw new InvalidArgumentException('sharepoint_disabled');
            }
            ps_query("UPDATE sharepoint_rule SET next_run = NOW(), status = 'queued' WHERE ref = ?", $params);
        } else {
            throw new InvalidArgumentException('sharepoint_invalid');
        }
        sharepoint_log($ref, 'info', 'Administrator requested ' . $action);
    };
    sharepoint_locked("rule-$ref", static fn() => sharepoint_change($change));
}
