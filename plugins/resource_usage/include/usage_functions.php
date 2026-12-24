<?php

/**
 * Usage records are internal to the installation and are never exposed via share links.
 *
 * @param array $resource Resource being viewed.
 * @return bool Whether usage may be read.
 */
function resource_usage_can_read(array $resource): bool
{
    return is_authenticated() && !is_anonymous_user() && getval('k', '') === '' && empty($GLOBALS['k'])
        && upload_share_active() === false
        && in_array(get_resource_access($resource), [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true);
}

/**
 * Downloaders may record a use. Only editors may change or delete an existing record.
 *
 * @param array $resource Resource already authorised for reading usage.
 * @param bool $create Check creation instead of editing or deleting.
 * @return bool Whether to offer or accept the requested action.
 */
function resource_usage_can_write(array $resource, bool $create): bool
{
    global $system_read_only, $userref;

    if ($system_read_only || ($resource['lock_user'] > 0 && $resource['lock_user'] != $userref)) {
        return false;
    }
    return $create
        ? resource_download_allowed($resource, '', $resource['resource_type'])
        : get_edit_access($resource['ref'], $resource['archive'], $resource);
}

/**
 * Check for a usable Rights panel without fetching the list on the main resource view.
 *
 * @param array $resource Current resource.
 * @return bool Whether a Create action or an existing usage is visible.
 */
function resource_usage_rights_available(array $resource): bool
{
    return resource_usage_can_read($resource) && (
        resource_usage_can_write($resource, true)
        || ps_value('SELECT ref AS value FROM resource_usage WHERE resource = ? LIMIT 1', ['i', $resource['ref']], 0)
    );
}

/**
 * Load an authorised usage for a form. Recheck the stored resource on each request.
 *
 * @param bool $delete Require an existing usage and an explicit resource for deletion.
 * @return array Usage record or defaults for a new record. Exits on invalid or denied requests.
 */
function resource_usage_form_record(bool $delete): array
{
    global $lang, $plugins;

    $id = getval('ref', '', false, static fn($value): bool => true);
    $resource = getval('resource', '', false, static fn($value): bool => true);
    $create = !$delete && in_array($id, ['new', '0', ''], true);
    if (
        !in_array('resource_usage', $plugins, true)
        || (!$create && !is_positive_int_loose($id))
        || (($resource !== '' || $delete || $create) && !is_positive_int_loose($resource))
        || (getval('submitted', '') !== '' && ($id === '' || $resource === ''))
    ) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }

    if (!$create) {
        $usage = ps_query(
            'SELECT ref, resource, usage_location, usage_medium, description, usage_date
               FROM resource_usage
              WHERE ref = ?',
            ['i', $id]
        )[0] ?? null;
        if (!$usage || ($resource !== '' && (int) $resource !== (int) $usage['resource'])) {
            http_response_code(403);
            exit(escape($lang['error-permissiondenied']));
        }
        $resource = $usage['resource'];
    }

    $record = get_resource_view_resource((int) $resource, 'rights');
    if (!resource_usage_can_read($record) || !resource_usage_can_write($record, $create)) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }

    return $usage ?? [
        'ref' => 'new',
        'resource' => (int) $resource,
        'usage_location' => '',
        'usage_medium' => '',
        'description' => '',
        'usage_date' => date('Y-m-d'),
    ];
}

/**
 * Validate and save the submitted values for an authorised record.
 *
 * @param array $usage Existing usage or defaults from resource_usage_form_record().
 * @param array $mediums Configured options and retired options attached to this usage.
 * @return bool False for invalid form data. Logs successful changes.
 */
function resource_usage_save(array $usage, array $mediums): bool
{
    global $lang, $minyear;

    $location = getval('usage_location', null);
    $description = getval('description', null);
    $selected = getval('usage_medium', [], false, static fn($value): bool => true);
    // Standalone forms opened before the change submit three date parts.
    $date = getval('usage_date', implode('-', [
        getval('usage_date_year', ''), getval('usage_date_month', ''), getval('usage_date_day', ''),
    ]));
    if (
        $location === null || mb_strlen($location) > 255 || $description === null || strlen($description) > 65535
        || !is_array($selected) || !array_is_list($selected)
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || !validateDatetime($date, 'Y-m-d')
        || (int) $date < $minyear || (int) $date > (int) date('Y') + 30
    ) {
        return false;
    }
    foreach ($selected as $medium) {
        if (!is_string($medium) || !in_array($medium, $mediums, true)) {
            return false;
        }
    }
    $medium = implode(', ', array_unique($selected));
    if (mb_strlen($medium) > 255) {
        return false;
    }

    $ref = $usage['ref'];
    $resource = (int) $usage['resource'];
    $parameters = ['s', $location, 's', $medium, 's', $description, 's', $date, 'i', $resource];
    if ($ref === 'new') {
        ps_query(
            'INSERT INTO resource_usage (usage_location, usage_medium, description, usage_date, resource)
                  VALUES (?, ?, ?, ?, ?)',
            $parameters
        );
        $ref = sql_insert_id();
        $action = $lang['new_usage'];
    } else {
        ps_query(
            'UPDATE resource_usage
                SET usage_location = ?, usage_medium = ?, description = ?, usage_date = ?
              WHERE resource = ? AND ref = ?',
            array_merge($parameters, ['i', $ref])
        );
        $action = $lang['edit_usage'];
    }
    resource_log($resource, '', '', $action . ' ' . $ref);
    return true;
}

/**
 * Delete one authorised usage and log the change on its resource.
 *
 * @param array $usage Stored record from resource_usage_form_record().
 * @return void
 */
function resource_usage_delete(array $usage): void
{
    ps_query(
        'DELETE FROM resource_usage WHERE ref = ? AND resource = ?',
        ['i', $usage['ref'], 'i', $usage['resource']]
    );
    resource_log($usage['resource'], '', '', $GLOBALS['lang']['delete_usage'] . ' ' . $usage['ref']);
}
