<?php

/**
 * Authorise the destructive action separately from displaying the administrator form.
 *
 * @return bool True only for a deliberate POST with the current session's reset token.
 */
function system_reset_authorise_submission(): bool
{
    global $CSRF_token_identifier, $usersession;

    $token = $_POST[$CSRF_token_identifier] ?? null;
    if (
        $_SERVER['REQUEST_METHOD'] !== 'POST'
        || ($_POST['submitted'] ?? null) !== 'true'
        || empty($usersession)
        || !is_string($token)
        || !rs_validate_token($token, $usersession)
    ) {
        return false;
    }

    $data = json_decode(rsDecrypt($token, $usersession), true);
    return ($data['form_id'] ?? null) === 'system_reset';
}
