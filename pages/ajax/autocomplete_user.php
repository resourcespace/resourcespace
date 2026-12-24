<?php
# Feeder page for AJAX user/group search for the user selection include file.

include "../../include/boot.php";
include "../../include/authenticate.php";

$find = getval("term", "");
$getrefs = (getval("getrefs", "") != "") ? true : false;
$getuserref = (getval("getuserref", ""));

if (is_anonymous_user()) {
    exit(escape($lang['error-permissiondenied']));
}

if (!empty($getuserref)) {
    ob_clean();
    echo ps_value("select max(ref) as value from user where username=?", array("s",$getuserref), '');
    return;
}

$allowed_groups = get_share_recipient_usergroups();

$ignoregroups = (getval("nogroups", "") != "") ? true : false;
$ignoresmartgroups = (getval("nosmartgroups", "") != "") ? true : false;

$matches = [];
header('Content-Type: application/json');

if (!$ignoregroups) {
    $groups = get_usergroups(true, $find);

    for ($n = 0; $n < count($groups) && $n <= 20; $n++) {
        if ($allowed_groups === null || in_array((int) $groups[$n]['ref'], $allowed_groups, true)) {
            $users = get_users($groups[$n]["ref"]);
            $ulist = "";

            for ($m = 0; $m < count($users); $m++) {
                if ($ulist != "") {
                    $ulist .= ", ";
                }
                $ulist .= $users[$m]["username"];
            }

            if ($ulist != "") {
                $label = $lang['group'] . ': ' . $groups[$n]['name'];
                $match = ['label' => $label, 'value' => $label];
                if ($getrefs) {
                    $match['ref'] = (string) $groups[$n]['ref'];
                }
                $matches[] = $match;
            }
        }
    }
}

if (!$ignoregroups && !$ignoresmartgroups) {
    if (!isset($groups)) {
        $groups = get_usergroups(true, $find);
    }
    for ($n = 0; $n < count($groups) && $n <= 20; $n++) {
        if ($allowed_groups === null || in_array((int) $groups[$n]['ref'], $allowed_groups, true)) {
            $users = get_users($groups[$n]["ref"]);
            $ulist = "";

            for ($m = 0; $m < count($users); $m++) {
                if ($ulist != "") {
                    $ulist .= ", ";
                }
                $ulist .= $users[$m]["username"];
            }

            if ($ulist != "") {
                $label = $lang['groupsmart'] . ': ' . $groups[$n]['name'];
                $match = ['label' => $label, 'value' => $label];
                if ($getrefs) {
                    $match['ref'] = (string) $groups[$n]['ref'];
                }
                $matches[] = $match;
            }
        }
    }
}

$users = get_users(0, $find);
for ($n = 0; $n < count($users) && $n <= 20; $n++) {
    if ($allowed_groups === null || in_array((int) $users[$n]['groupref'], $allowed_groups, true)) {
        $match = ['label' => $users[$n]['fullname'], 'value' => $users[$n]['username']];
        if ($getrefs) {
            $match['ref'] = (string) $users[$n]['ref'];
        }
        $matches[] = $match;
    }
}

echo json_encode($matches, JSON_INVALID_UTF8_SUBSTITUTE);
