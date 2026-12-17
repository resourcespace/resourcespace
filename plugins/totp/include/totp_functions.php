<?php

include_once dirname(__FILE__) . "/../lib/GoogleAuthenticator.php";

/**
 * Check whether an authenticated user still needs to complete the second factor.
 * Apply the same exceptions to page, download and API requests.
 *
 * @param int $user_ref Authenticated user's reference.
 * @return bool True when access must be held until TOTP is completed.
 */
function TOTP_verification_required(int $user_ref): bool
{
    global $pagename, $anonymous_login, $username, $scramble_key;

    if (
        $user_ref <= 0
        || $pagename === 'totp'
        || (
            $pagename === 'user_change_password'
            && (($GLOBALS['password_reset_mode'] ?? false) || ($GLOBALS['password_change_required'] ?? false))
        )
        || (isset($anonymous_login) && $username === $anonymous_login)
        || getval('totp', '') === TOTP_cookie($user_ref)
        || TOTP_saml_authenticate()
        || (getval('k', '') !== '' && !$username)
    ) {
        return false;
    }

    $impersonation_value = getval(
        'user_impersonation',
        '{}',
        false,
        static fn ($value): bool => is_string($value) && trim($value) !== ''
    );
    $impersonation = json_decode($impersonation_value, true);
    if (
        !is_array($impersonation)
        || !is_positive_int_loose($impersonation['ref'] ?? null)
        || !is_string($impersonation['sign'] ?? null)
    ) {
        return true;
    }
    $impersonator = get_user($impersonation['ref']);
    if (!is_array($impersonator)) {
        return true;
    }
    $derived_key = hash_hmac('sha256', $impersonator['password'], $scramble_key);
    $expected = hash_hmac('sha256', (string) $impersonation['ref'], $derived_key);
    return !hash_equals($expected, $impersonation['sign']);
}

/**
 * Validates a TOTP code for the given user reference.
 *
 * @param string $code      The TOTP code to validate.
 * @param int    $user_ref  The user reference.
 *
 * @return bool  True if the code is valid, false otherwise.
 */
function TOTP_validate(string $code, int $user_ref): bool
{
    $g = new GoogleAuthenticator();

    # Work out the secret
    $secret = TOTP_get_secret($user_ref);

    # Check against provided code
    return $g->checkCode($secret, $code);
}

/**
 * Bind factor verification to the current login and configured validity period.
 *
 * @param int $user_ref  The user reference.
 *
 * @return string  A SHA-256 hash used for TOTP cookie validation.
 */
function TOTP_cookie(int $user_ref): string
{
    global $scramble_key, $totp_date_binding;
    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user_ref], '');
    return hash_hmac('sha256', date($totp_date_binding) . ':' . $user_ref . ':' . $session, $scramble_key);
}

/**
 * Checks whether TOTP is set up for the specified user.
 *
 * @param int $user_ref  The user reference.
 *
 * @return bool  True if TOTP is set up, false otherwise.
 */
function TOTP_is_user_set_up(int $user_ref): bool
{
    return ps_value("select totp value from user where ref=?", ["i",$user_ref], 0) == 1;
}

/**
 * Generates the TOTP secret for the given user.
 *
 * @param int $user_ref  The user reference.
 *
 * @return string  A base32-encoded TOTP secret.
 */
function TOTP_get_secret(int $user_ref): string
{
    global $scramble_key;
    // Preserve existing enrolments until an administrator rotates the user's salt.
    $salt = ps_value('SELECT totp_salt AS value FROM user WHERE ref = ?', ['i', $user_ref], '');
    $secret = $salt
        ? substr(hash_hmac('sha256', $user_ref . ':' . $salt, $scramble_key, true), 0, 20)
        : substr(hash('sha256', $user_ref . "_TOTP_" . $scramble_key), 0, 10);
    $base32 = new FixedBitNotation(5, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', true, true);
    return $base32->encode($secret);
}

/**
 * Constructs the otpauth URL for the user's TOTP setup.
 *
 * @param int $user_ref  The user reference.
 *
 * @return string  The otpauth URL used to generate a QR code in authenticator apps.
 */
function TOTP_get_url(int $user_ref): string
{
    global $applicationname;
    return "otpauth://totp/" . urlencode($applicationname) . "?secret=" . TOTP_get_secret($user_ref) . "&issuer=ResourceSpace";
}

/**
 * Marks TOTP setup as complete for the specified user.
 *
 * @param int $user_ref  The user reference.
 *
 * @return void
 */
function TOTP_setup_complete(int $user_ref): void
{
    ps_query("update user set totp=1,totp_tries=0 where ref=?", ["i",$user_ref]);
}

/**
 * Retrieves the number of failed TOTP attempts for the user.
 *
 * @param int $user_ref  The user reference.
 *
 * @return int  The number of TOTP validation attempts.
 */
function TOTP_tries(int $user_ref): int
{
    return ps_value("select totp_tries value from user where ref=?", ["i",$user_ref], 0);
}

/**
 * Increments the TOTP attempt counter for the specified user.
 *
 * @param int $user_ref  The user reference.
 *
 * @return void
 */
function TOTP_increase_tries(int $user_ref): void
{
    ps_query("update user set totp_tries=totp_tries+1 where ref=?", ["i",$user_ref]);
}
 
/**
 * Checks to see if SAML is authenticated for the given user if TOTP can be skipped for SAML users.
 *
 * @return bool True if SAML is enabled and authenticates, false otherwise
 */
function TOTP_saml_authenticate(): bool
{
    global $totp_saml;

    if ($totp_saml && is_plugin_activated('simplesaml')) {
        return simplesaml_is_authenticated();
    }
    return false;
}
