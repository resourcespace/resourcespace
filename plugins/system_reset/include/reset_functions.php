<?php

/**
 * Check access to both the reset form and the destructive action.
 *
 * @return bool True only for an administrator with a session and the plugin enabled.
 */
function system_reset_can_access(): bool
{
    global $plugins, $usersession;

    return is_array($plugins)
        && in_array('system_reset', $plugins, true)
        && is_string($usersession)
        && !empty($usersession)
        && checkperm('a') === true;
}

/**
 * Authorise the destructive action separately from displaying the administrator form.
 *
 * @return bool True only for an authorised POST with the current session's reset token.
 */
function system_reset_authorise_submission(): bool
{
    global $CSRF_token_identifier, $usersession;

    return ($_SERVER['REQUEST_METHOD'] ?? null) === 'POST'
        && ($_POST['submitted'] ?? null) === 'true'
        && system_reset_can_access()
        && is_string($CSRF_token_identifier)
        && $CSRF_token_identifier !== ''
        && is_string($_POST[$CSRF_token_identifier] ?? null)
        && rs_validate_token($_POST[$CSRF_token_identifier], $usersession, 'system_reset') === true;
}
