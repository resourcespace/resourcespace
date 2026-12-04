<?php

// Use normal ResourceSpace login, session and CSRF protection for browser consent.
$_GET = array_intersect_key($_GET, array_flip([
    'client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'resource', 'scope', 'state',
]));
$_REQUEST = $_GET + $_POST;
require_once dirname(__DIR__, 2) . '/include/boot.php';
require_once dirname(__DIR__, 2) . '/include/mcp_functions.php';
require_once dirname(__DIR__, 2) . '/include/user_api_session_functions.php';
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: frame-ancestors 'none'");
if (!$enable_remote_apis || !mcp_secure_url($baseurl)) {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 2) . '/include/authenticate.php';
if (isset($anonymous_login) && $username === $anonymous_login) {
    $return_url = generateURL($baseurl . '/api/mcp/authorise.php', $_GET);
    header('Location: ' . generateURL($baseurl . '/login.php', ['url' => $return_url]), true, 303);
    exit;
}
if (!empty($k) || !get_api_session_code_user($userref)) {
    mcp_json(['error' => 'access_denied'], 403);
}
$request = mcp_authorisation_request($_GET);
if ($request === false) {
    mcp_json(['error' => 'invalid_request'], 400);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST[$CSRF_token_identifier] ?? '';
    if (!enforcePostRequest(false) || !is_string($token) || $token === '' || !rs_validate_token($token, $usersession)) {
        mcp_json(['error' => 'invalid_request'], 400);
    }
    mcp_consent_redirect($request, (int) $userref, $usersession, ($_POST['decision'] ?? '') === 'allow');
}
include dirname(__DIR__, 2) . '/include/header.php';
?>
<div class="BasicsBox">
    <h1><?php echo escape($lang['mcp_consent_title']); ?></h1>
    <p><?php echo escape(str_replace('%client', $request['name'], $lang['mcp_consent_text'])); ?></p>
    <?php if (mcp_automatic_client($request['client_id'])) { ?>
        <p><?php echo escape($lang['mcp_client_identity'] . ' ' . $request['client_id']); ?></p>
        <p><?php echo escape($lang['mcp_redirect_host'] . ' ' . parse_url($request['redirect_uri'], PHP_URL_HOST)); ?></p>
    <?php } ?>
    <form method="post">
        <input type="hidden" name="<?php echo escape($CSRF_token_identifier); ?>" value="<?php echo escape(generateCSRFToken($usersession, 'mcp_consent')); ?>">
        <button type="submit" name="decision" value="allow"><?php echo escape($lang['user_api_session_grant_access']); ?></button>
        <button type="submit" name="decision" value="deny"><?php echo escape($lang['cancel']); ?></button>
    </form>
</div>
<?php
include dirname(__DIR__, 2) . '/include/footer.php';
