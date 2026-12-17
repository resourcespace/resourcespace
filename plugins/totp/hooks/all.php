<?php
include_once __DIR__ . '/../include/totp_functions.php';

/**
 * Redirects the user to the TOTP setup page if their TOTP cookie is invalid or missing.
 *
 * This hook runs before the page header output and ensures that users with TOTP enabled
 * are redirected to complete setup or authentication if needed.
 *
 * @return void
 */
function HookTotpAllPreheaderoutput()
{
    if (TOTP_verification_required((int) ($GLOBALS['userref'] ?? 0))) {
        redirect("plugins/totp/pages/totp.php");
    }
}

/**
 * Enforce the second factor on authenticated requests that do not render a header.
 *
 * @param int $user_ref Authenticated user's reference.
 * @return void
 */
function HookTotpAllHandleuserref(int $user_ref): void
{
    if (!TOTP_verification_required($user_ref)) {
        return;
    }
    if (defined('API_CALL')) {
        http_response_code(401);
        exit($GLOBALS['lang']['unauthorized']);
    }
    redirect('plugins/totp/pages/totp.php');
}

/**
 * Tell API login and signed API dispatch when a second factor is outstanding.
 *
 * @param int $user_ref Account whose primary credentials or signature were accepted.
 * @return bool True when API access must be denied.
 */
function HookTotpAllAdditionalauthenticationrequired(int $user_ref): bool
{
    return TOTP_verification_required($user_ref);
}

/**
 * Includes the QR code JavaScript library needed for TOTP setup.
 *
 * This hook appends the necessary JS to the page header.
 *
 * @return void
 */
function HookTotpAllAdditionalheaderjs()
{
    global $baseurl_short;
    ?><script src="<?php echo $baseurl_short; ?>plugins/totp/js/qrcode.min.js"></script><?php
}

/**
 * Adds a TOTP reset checkbox to the user edit form.
 *
 * This allows administrators to reset a user's TOTP configuration, e.g. if they have lost their device.
 *
 * @return void
 */
function HookTotpTeam_user_editAdditionaluserfields()
{
    global $lang;
    ?>
    <div class="Question">
        <label><?php echo escape($lang["totp_reset"]); ?></label>
        <input name="totp_reset" type="checkbox" value="yes">
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Processes the TOTP reset checkbox and prepares a query to reset the user's TOTP data.
 *
 * If the reset checkbox was ticked, returns a PreparedStatementQuery that modifies the user save action to clear the user's TOTP fields.
 *
 * @return PreparedStatementQuery|null A query to reset TOTP fields, or null if not resetting.
 */
function HookTotpTeam_user_editAdditionaluserfieldssave()
{
    if (getval("totp_reset", "") != "") {
        return new PreparedStatementQuery(
            ', totp = 0, totp_tries = 0, totp_salt = ?, session = NULL, csrf_token = NULL, logged_in = 0',
            ['s', bin2hex(random_bytes(32))]
        );
    }
}

function HookTotpAllBeforetermsredirect() 
{
    return ['totp'];
}
