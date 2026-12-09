<?php

require_once __DIR__ . '/../include/autoassign_general.php';

/**
 * Prepare metadata routing for a single-resource request and clear routing state from any previous request.
 *
 * @param int $user_ref Requester reference.
 * @param int $collection_ref Request collection.
 * @param ResourceSpaceUserNotification $message Request details.
 * @param bool $collection_request Whether this is a collection request.
 * @return void
 */
function HookAutoassign_mrequestsAllAutoassign_individual_requests(
    $user_ref,
    $collection_ref,
    $message,
    $collection_request
) {
    global $autoassign_request_routes, $manage_request_admin;

    $autoassign_request_routes = [];
    if (!$collection_request) {
        $routes = autoassign_request_routes(get_collection_resources($collection_ref));
        if (array_diff(array_keys($routes), ['']) !== []) {
            $autoassign_request_routes = $routes;
            $manage_request_admin = [];
        }
    }
}

/**
 * Prepare metadata routing for a collection request.
 *
 * @param int $user_ref Requester reference.
 * @param array $collection_data Request collection.
 * @param ResourceSpaceUserNotification $message Request details.
 * @param bool $collection_request Whether this is a collection request.
 * @return void
 */
function HookAutoassign_mrequestsAllAutoassign_collection_requests(
    $user_ref,
    $collection_data,
    $message,
    $collection_request
) {
    global $autoassign_request_routes, $manage_request_admin;

    if ($collection_request) {
        $routes = autoassign_request_routes(get_collection_resources($collection_data['ref']));
        if (array_diff(array_keys($routes), ['']) !== []) {
            $autoassign_request_routes = $routes;
            $manage_request_admin = [];
        }
    }
}

/**
 * Create the routed requests and send notifications. Let core handle requests with no matching mapping.
 *
 * @param bool $individual Whether a single resource was requested.
 * @param int $collection Request collection.
 * @param PreparedStatementQuery $query Default request creation query.
 * @param ResourceSpaceUserNotification $message Request details.
 * @param array $templatevars Email variables.
 * @param array|null $assignee Core assignee, if one was selected.
 * @param string $admin_template Standard administrator email template.
 * @param string $user_template Requester email template.
 * @return bool Whether the plugin handled the request.
 */
function HookAutoassign_mrequestsAllBypass_end_managed_collection_request(
    $individual,
    $collection,
    $query,
    $message,
    $templatevars,
    $assignee,
    $admin_template,
    $user_template
) {
    global $autoassign_request_routes, $userref, $lang;

    if (empty($autoassign_request_routes)) {
        return false;
    }
    $routes = $autoassign_request_routes;
    $autoassign_request_routes = [];
    $created = [];
    foreach ($routes as $key => $resources) {
        $recipients = $key === '' ? [] : array_map('intval', explode(',', (string) $key));
        $target = $collection;
        if (count($routes) > 1) {
            $target = create_collection(
                $userref,
                $lang['request'] . ' ' . date('ymdHis'),
                0,
                0,
                0,
                false,
                ['type' => COLLECTION_TYPE_REQUEST]
            );
            foreach ($resources as $resource) {
                add_resource_to_collection($resource, $target, true);
            }
        }
        $request = autoassign_create_request($userref, $target, $message->get_text(), $recipients);
        foreach ($recipients as $recipient) {
            add_collection($recipient, $target);
        }
        $created[$request] = $recipients;
    }
    autoassign_notify_requests($created, $userref, $collection, $message, $templatevars, $user_template);
    return true;
}

/**
 * Add plugin-managed co-assignees to the core request-assignee predicate.
 *
 * @param int $user Request manager reference.
 * @return PreparedStatementQuery Predicate in the context of request alias r.
 */
function HookAutoassign_mrequestsAllRequest_additional_assignment(int $user): PreparedStatementQuery
{
    return new PreparedStatementQuery(
        'EXISTS (SELECT 1 FROM autoassign_request_recipient a WHERE a.request = r.ref AND a.user = ?)',
        ['i', $user]
    );
}

/**
 * Clear co-assignees when a request is manually reassigned or deleted.
 *
 * @param int $request Request reference.
 * @return void
 */
function HookAutoassign_mrequestsAllRequest_assignment_reset(int $request): void
{
    ps_query('DELETE FROM autoassign_request_recipient WHERE request = ?', ['i', $request]);
}

/** @return array Plugin tables included in exports. */
function HookAutoassign_mrequestsAllExport_add_tables()
{
    return ['assign_request_map' => [], 'autoassign_request_recipient' => []];
}

/**
 * Remove direct legacy mappings and pending request assignments for a deleted user.
 *
 * @param int $ref User reference.
 * @return void
 */
function HookAutoassign_mrequestsAllOn_delete_user($ref)
{
    ps_query('DELETE FROM assign_request_map WHERE user_id = ? AND user_ids IS NULL', ['i', $ref]);
    ps_query('DELETE FROM autoassign_request_recipient WHERE user = ?', ['i', $ref]);
}
