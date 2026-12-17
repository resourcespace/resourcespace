<?php
include "../../../include/boot.php";
include "../../../include/authenticate.php";
if (!checkperm('a')) {
    http_response_code(403);
    exit($lang['error-permissiondenied']);
}

require_once __DIR__ . '/../include/simpleldap_functions.php';
enforcePostRequest(true);

$simpleldap['domain']                = getval('domain', '');
$simpleldap['ldapserver']            = getval('ldapserver', '');
$simpleldap['ldapuser']              = getval('ldapuser', '');
$simpleldap['ldappassword']          = getval('ldappassword', '');
$userdomain                          = getval('userdomain', '');
$simpleldap['port']                  = getval('port', '');
$simpleldap['ldaptype']              = getval('ldaptype', 1);
$simpleldap['basedn']                = getval('basedn', '');
$simpleldap['loginfield']            = getval('loginfield', '');
$simpleldap['ldapgroupfield']        = getval('ldapgroupfield', '');
$simpleldap['email_attribute']       = getval('email_attribute', '');
$simpleldap['phone_attribute']       = getval('phone_attribute', '');
$simpleldap['emailsuffix']           = getval('emailsuffix','');

if ($userdomain !== '') {
    $simpleldap['domain'] = $userdomain;
}
$userdetails = simpleldap_authenticate($simpleldap['ldapuser'], $simpleldap['ldappassword'], $bound);
$response = [
    'bindsuccess' => $bound ? $lang['status-ok'] : $lang['status-fail'],
    'success' => (bool) $userdetails,
    'message' => $userdetails ? $lang['status-ok'] : $lang['status-fail'],
    'complete' => true,
];
if ($userdetails) {
    $response += $userdetails;
}

header('Content-Type: application/json');
echo json_encode($response);
exit();
