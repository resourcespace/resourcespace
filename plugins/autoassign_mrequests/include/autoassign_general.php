<?php

/**
 * List groups with effective permission to open and manage assigned requests.
 *
 * @return array Groups keyed by reference.
 */
function autoassign_groups(): array
{
    $groups = array_column(get_usergroups(), null, 'ref');
    return array_filter($groups, static function (array $group) use ($groups): bool {
        $permissions = $group['permissions'];
        if (in_array('permissions', explode(',', (string) $group['inherit_flags']), true)) {
            $permissions = $groups[$group['parent']]['permissions'] ?? $permissions;
        }
        $perms = array_map('trim', explode(',', (string) $permissions));
        return in_array('R', $perms, true) && (in_array('Ra', $perms, true) || in_array('Rb', $perms, true));
    });
}

/**
 * Get approved, unexpired recipients in eligible groups.
 *
 * @param array $groups Groups keyed by reference.
 * @return array User records keyed by reference.
 */
function autoassign_users(array $groups): array
{
    if ($groups === []) {
        return [];
    }
    $users = get_users(
        implode(',', array_keys($groups)),
        approvalstate: 1,
        selectcolumns: 'u.account_expires'
    );
    return array_column(array_filter($users, static function (array $user): bool {
        $expiry = $user['account_expires'];
        return !$expiry || $expiry === '0000-00-00 00:00:00' || strtotime($expiry) > time();
    }), null, 'ref');
}

/**
 * Read a mapping's explicit user references, including the original single-user format.
 *
 * @param array $mapping Routing rule.
 * @return array User references, or an empty list for a group rule.
 */
function autoassign_mapping_users(array $mapping): array
{
    return $mapping['user_ids'] !== null
        ? (json_decode($mapping['user_ids'], true) ?? [])
        : ((int) $mapping['user_id'] > 0 ? [(int) $mapping['user_id']] : []);
}

/**
 * Fetch the stored mappings or a single mapping for autosave versioning.
 *
 * @param int $id Optional rule reference.
 * @return array Stored mappings, or the identified rule.
 */
function autoassign_get_mappings(int $id = 0): array
{
    $sql = 'SELECT id, user_id, user_group_id, user_ids, field_id, field_value FROM assign_request_map';
    if ($id > 0) {
        return ps_query($sql . ' WHERE id = ?', ['i', $id])[0] ?? [];
    }
    return ps_query($sql . ' ORDER BY id');
}

/**
 * Return the metadata fields an administrator can use in mappings.
 *
 * @return array Field titles keyed by reference.
 */
function autoassign_fields(): array
{
    $fields = array_column(
        ps_query('SELECT ref, title FROM resource_type_field ORDER BY title, name', [], 'schema'),
        'title',
        'ref'
    );
    return array_filter(
        $fields,
        static fn (int $field): bool => metadata_field_view_access($field),
        ARRAY_FILTER_USE_KEY
    );
}

/**
 * Validate recipient options submitted by the mapping form and save the resulting mapping.
 *
 * @param int $id Rule reference, zero to create.
 * @param array $choices Selected group or user options.
 * @param int $field Metadata field reference.
 * @param string $value Matching value.
 * @param int $legacy_user Single user reference submitted by the previous setup form.
 * @return bool Whether the mapping was saved.
 */
function autoassign_save_selection(int $id, array $choices, int $field, string $value, int $legacy_user): bool
{
    $group = 0;
    $users = [];
    foreach ($choices as $choice) {
        if (!is_string($choice) || !preg_match('/^([gu])([1-9][0-9]*)$/D', $choice, $parts)) {
            return false;
        }
        if ($parts[1] === 'g') {
            if ($group !== 0) {
                return false;
            }
            $group = (int) $parts[2];
        } else {
            $users[] = (int) $parts[2];
        }
    }
    if ($choices === [] && $legacy_user > 0) {
        $users[] = $legacy_user;
    }
    return autoassign_save_mapping($id, $group, $users, $field, $value);
}

/**
 * Save a rule for explicit users or a group. The legacy single-user representation remains readable.
 *
 * @param int $id Rule reference, zero to create.
 * @param int $group Selected group reference, zero for explicit users.
 * @param array $selected Submitted user references.
 * @param int $field Field reference.
 * @param string $value Value to match.
 * @return bool Whether the submission is valid and was written.
 */
function autoassign_save_mapping(int $id, int $group, array $selected, int $field, string $value): bool
{
    if (!checkperm('a') || $value === '' || !isset(autoassign_fields()[$field])) {
        return false;
    }
    $groups = autoassign_groups();
    $users = [];
    if ($group > 0) {
        if (!isset($groups[$group]) || $selected !== []) {
            return false;
        }
    } else {
        $eligible = autoassign_users($groups);
        foreach ($selected as $user) {
            if (!is_int_loose($user) || !isset($eligible[$user])) {
                return false;
            }
            $users[(int) $user] = (int) $user;
        }
        if ($users === []) {
            return false;
        }
    }

    $params = [
        'i', count($users) === 1 ? reset($users) : null,
        'i', $group ?: null,
        's', count($users) === 1 ? null : json_encode(array_values($users), JSON_THROW_ON_ERROR),
        'i', $field, 's', $value,
    ];
    if ($id > 0) {
        ps_query(
            'UPDATE assign_request_map SET user_id = ?, user_group_id = ?, user_ids = ?, field_id = ?, field_value = ?
             WHERE id = ?',
            [...$params, 'i', $id]
        );
    } else {
        ps_query(
            'INSERT INTO assign_request_map (user_id, user_group_id, user_ids, field_id, field_value)
             VALUES (?, ?, ?, ?, ?)',
            $params
        );
    }
    return true;
}

/**
 * Delete a mapping. Existing request assignments remain valid.
 *
 * @param int $id Rule reference.
 * @return void
 */
function autoassign_delete_mapping(int $id): void
{
    if (checkperm('a')) {
        ps_query('DELETE FROM assign_request_map WHERE id = ?', ['i', $id]);
    }
}

/**
 * Match the resource against all configured field/value pairs and resolve eligible recipients.
 * Matching is independent of which metadata the requester can see.
 *
 * @param int $resource Resource reference.
 * @param array $fields Mapped field references keyed by reference.
 * @param array $users Eligible users keyed by reference.
 * @param array $groups Group members already indexed by group reference.
 * @return array Sorted, deduplicated recipient references.
 */
function autoassign_resource_recipients(int $resource, array $fields, array $users, array $groups): array
{
    if ($fields === []) {
        return [];
    }
    $conditions = [];
    $params = [];
    foreach (
        get_resource_field_data($resource, use_permissions: false, translate_value: false) ?: [] as $data
    ) {
        if (isset($fields[$data['ref']])) {
            $conditions[] = '(m.field_id = ? AND m.field_value = ?)';
            array_push($params, 'i', $data['ref'], 's', $data['value']);
        }
    }
    $rows = ps_query(
        'SELECT m.user_id, m.user_group_id, m.user_ids FROM assign_request_map m
         WHERE EXISTS (
             SELECT 1 FROM resource_node rn JOIN node n ON n.ref = rn.node
             WHERE rn.resource = ? AND n.resource_type_field = m.field_id AND n.name = m.field_value
         )' . ($conditions === [] ? '' : ' OR ' . implode(' OR ', $conditions)),
        ['i', $resource, ...$params]
    );
    $recipients = [];
    foreach ($rows as $mapping) {
        $selected = autoassign_mapping_users($mapping);
        if ($mapping['user_ids'] === '[]' && $mapping['user_id'] === null) {
            $selected = $groups[$mapping['user_group_id']] ?? [];
        }
        foreach ($selected as $user) {
            if (isset($users[$user])) {
                $recipients[$user] = (int) $user;
            }
        }
    }
    sort($recipients, SORT_NUMERIC);
    return $recipients;
}

/**
 * Partition requested resources by their full set of recipients.
 *
 * @param array $resources Resource references.
 * @return array Resource subsets keyed by comma-separated recipient references.
 */
function autoassign_request_routes(array $resources): array
{
    $fields = array_fill_keys(
        ps_array('SELECT DISTINCT field_id AS value FROM assign_request_map WHERE field_id IS NOT NULL', []),
        true
    );
    $users = $fields === [] ? [] : autoassign_users(autoassign_groups());
    $groups = [];
    foreach ($users as $user) {
        $groups[$user['usergroup']][] = $user['ref'];
    }
    $routes = [];
    foreach ($resources as $resource) {
        $recipients = autoassign_resource_recipients((int) $resource, $fields, $users, $groups);
        $routes[implode(',', $recipients)][] = $resource;
    }
    return $routes;
}

/**
 * Create a managed request with a primary assignee and optionally additional assignees.
 *
 * @param int $user Requester reference.
 * @param int $collection Request collection reference.
 * @param string $comments Request details.
 * @param array $recipients Assignees, in primary-first order.
 * @return int New request reference.
 */
function autoassign_create_request(int $user, int $collection, string $comments, array $recipients): int
{
    if (!db_begin_transaction('autoassign_request', true)) {
        throw new RuntimeException('Could not create managed request.');
    }
    try {
        $primary = array_shift($recipients);
        ps_query(
            'INSERT INTO request (user, collection, created, request_mode, status, comments, assigned_to)
             VALUES (?, ?, NOW(), 1, 0, ?, ?)',
            ['i', $user, 'i', $collection, 's', $comments, 'i', $primary]
        );
        $request = sql_insert_id();
        foreach ($recipients as $recipient) {
            ps_query(
                'INSERT INTO autoassign_request_recipient (request, user) VALUES (?, ?)',
                ['i', $request, 'i', $recipient]
            );
        }
        if (!db_end_transaction('autoassign_request', true)) {
            throw new RuntimeException('Could not save managed request assignees.');
        }
        return (int) $request;
    } catch (Throwable $error) {
        db_rollback_transaction('autoassign_request', true);
        throw $error;
    }
}

/**
 * Send the standard managed-request messages for the created routes.
 *
 * @param array $routes Request references mapped to recipient lists.
 * @param int $user Requester reference.
 * @param int $collection Original request collection.
 * @param ResourceSpaceUserNotification $message Core request details.
 * @param array $templatevars Core email template variables.
 * @param string $user_template Requester confirmation email template.
 * @return void
 */
function autoassign_notify_requests(
    array $routes,
    int $user,
    int $collection,
    ResourceSpaceUserNotification $message,
    array $templatevars,
    string $user_template
): void {
    global $applicationname, $baseurl, $username;

    foreach ($routes as $request => $recipients) {
        hook('afterrequestcreate', '', [$request]);
        $url = generateURL($baseurl . '/', ['q' => $request]);
        $notice = new ResourceSpaceUserNotification();
        $notice->set_subject($applicationname . ': ');
        $notice->append_subject('lang_requestassignedtoyou');
        $notice->set_text('lang_requestassignedtoyoumail');
        $notice->append_text('<br/><br/>');
        $notice->append_text('lang_username');
        $notice->append_text(': ' . $username . '<br/>');
        $notice->append_text_multi($message->get_text(true));
        $notice->url = $url;
        $notice->eventdata = ['type' => MANAGED_REQUEST, 'ref' => $request];
        $notice->templatevars = array_replace($templatevars, [
            'request_id' => $request, 'requesturl' => $url, 'requestreason' => $message->get_text(),
        ]);
        send_user_notification($recipients ?: get_notification_users('RESOURCE_ACCESS'), $notice);
    }

    $url = generateURL($baseurl . '/', ['c' => $collection]);
    $confirmation = new ResourceSpaceUserNotification();
    $confirmation->set_subject($applicationname . ': ');
    $confirmation->append_subject('lang_requestsent');
    $confirmation->set_text('lang_requestsenttext');
    $confirmation->append_text('<br/><br/>');
    $confirmation->append_text_multi($message->get_text(true));
    $confirmation->append_text('<br/><br/>');
    $confirmation->append_text('lang_viewrequesturl');
    $confirmation->url = $url;
    $confirmation->template = $user_template;
    $confirmation->templatevars = array_replace($templatevars, ['requesturl' => $url]);
    send_user_notification([$user], $confirmation);
}
