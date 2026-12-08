<?php

/**
 * User management start page (part of team center)
 */

include "../../include/boot.php";
include "../../include/authenticate.php";

if (!checkPermission_manage_users()) {
    exit(escape($lang["error-permissiondenied"]));
}

$offset = getval("offset", 0, true);
$find = trim(getval("find", ""));
$order_by = getval("order_by", "u.username");
$group = getval("group", 0, true);
$approval_state_text = array(0 => $lang["notapproved"],1 => $lang["approved"], 2 => $lang["disabled"]);
$backurl = getval("backlink", "");

# Pager
$per_page = getval("per_page_list", get_per_page_cookie(), true);
set_per_page_cookie($per_page);


if (array_key_exists("find", $_POST)) {
    $offset = 0;
} # reset page counter when posting

if (getval("newuser", "") != "" && !hook("replace_create_user_save") && enforcePostRequest(getval("ajax", false))) {
    $new = new_user(getval("newuser", ""));
    if ($new === false) {
        $error = $lang["useralreadyexists"];
    } elseif ($new == -2) {
        $error = $lang["userlimitreached"];
    } else {
        hook("afterusercreated");
        redirect($baseurl_short . "pages/team/team_user_edit.php?ref=" . $new);
    }
}

/**
 * Render the group selector for the user directory.
 *
 * @return void
 */
function show_team_user_filter_search(): void
{
    global $baseurl_short, $lang, $group;
    ?>
    <form class="user-directory-filter" method="get" action="<?php echo escape($baseurl_short); ?>pages/team/team_user.php">
        <label for="group"><?php echo escape($lang['group']); ?></label>
        <select name="group" id="group" onchange="this.form.submit();">
            <option value="0"><?php echo escape($lang['all']); ?></option>
            <?php foreach (get_usergroups(true) as $user_group) { ?>
                <option value="<?php echo (int) $user_group['ref']; ?>" <?php if ($group == $user_group['ref']) { ?>selected<?php } ?>>
                    <?php echo escape($user_group['name']); ?>
                </option>
            <?php } ?>
        </select>
    </form>
    <?php
}

include "../../include/header.php";

// Breadcrumbs links
if (strpos($backurl, "pages/admin/admin_group_management.php") !== false) {
    // Came from Manage user groups page
    $links_trail = array(
        array(
            'title' => $lang["systemsetup"],
            'href'  => $baseurl_short . "pages/admin/admin_home.php"
        ),
        array(
            'title' => $lang["page-title_user_group_management"],
            'href'  => $backurl
        )
    );
} else {
    // Assume we came from Manage users page
    $links_trail = array(
        array(
            'title' => $lang["teamcentre"],
            'href'  => $baseurl_short . "pages/team/team_home.php"
        )
    );
}

$links_trail[] = array(
    'title' => $lang["manageusers"],
    'help' => 'systemadmin/creating-users',
);

render_admin_page_header($lang['manageusers'], $links_trail, static function () use ($baseurl_short, $lang, $find): void {
    ?>
    <form class="admin-header-search" method="get" action="<?php echo escape($baseurl_short); ?>pages/team/team_user.php">
        <input type="text" name="find" id="find" maxlength="100" value="<?php echo escape($find); ?>"
            aria-label="<?php echo escape($lang['searchusers']); ?>" placeholder="<?php echo escape($lang['searchusers']); ?>">
        <input name="Submit" type="submit" value="<?php echo escape($lang['searchbutton']); ?>">
    </form>
    <?php
}, text('introtext'));
?>
<div class="main-content">


    <?php if (isset($error)) { ?>
        <div class="FormError">!! <?php echo $error?> !!</div>
    <?php }

    if ($team_user_filter_top) {
        show_team_user_filter_search();
    }

    # Fetch users
    $usersfound = false;

    $users_sql  = get_users($group, $find, $order_by, true, $offset + $per_page, "", true);
    $users      = sql_limit_with_total_count($users_sql, $per_page, $offset);
    $results    = $users["total"];
    $usersfound = count($users["data"]) > 0;

    if ($usersfound == 0) {
        // No results, go to last page
        $offset     = floor(MAX(($results - 1), 0) / $per_page) * $per_page;
        $users      = sql_limit_with_total_count($users_sql, $per_page, $offset);
        $results    = $users["total"];
    }

    $users      = $users["data"];
    $totalpages = ceil($results / $per_page);
    $curpage    = floor($offset / $per_page) + 1;

    $directory_url = generateURL(
        $baseurl_short . "pages/team/team_user.php",
        ['group' => $group, 'order_by' => $order_by, 'find' => $find, 'offset' => $offset]
    );

    # Create an a-z index
    $atoz = "<div class=\"InpageNavLeftBlock\">";

    if ($find == "") {
        $atoz .= "<span class='Selected'>";
    }

    $atoz .= "<a href=\"" . $baseurl . "/pages/team/team_user.php?order_by=u.username&group=" . (int) $group . "&find=\" onClick=\"return CentralSpaceLoad(this);\">" . $lang["viewall"] . "</a>";

    if ($find == "") {
        $atoz .= "</span>";
    }

    $atoz .= "&nbsp;&nbsp;";

    for ($n = ord("A"); $n <= ord("Z"); $n++) {
        if ($find == chr($n)) {
            $atoz .= "<span class='Selected'>";
        }
        $atoz .= "<a href=\"" . $baseurl . "/pages/team/team_user.php?order_by=u.username&group=" . (int) $group . "&find=" . chr($n) . "\" onClick=\"return CentralSpaceLoad(this);\">&nbsp;" . chr($n) . "&nbsp;</a> ";
        if ($find == chr($n)) {
            $atoz .= "</span>";
        }
        $atoz .= " ";
    }

    $atoz .= "</div>";
    ?>

    <div class="TopInpageNav">
        <div class="TopInpageNavLeft">
            <?php echo $atoz; ?>
            <?php if ($results > 0) { ?>
            <div class="InpageNavLeftBlock">
                <?php echo escape($lang["resultsdisplay"])?>:
                <?php
                for ($n = 0; $n < count($list_display_array); $n++) {
                    if ($per_page == $list_display_array[$n]) {
                        ?>
                        <span class="Selected"><?php echo (int) $list_display_array[$n]; ?></span>
                        <?php
                    } else {
                        $url = generateURL(
                            $baseurl_short . "pages/team/team_user.php",
                            ["group"     => $group,
                            "order_by"  => $order_by,
                            "find"      => $find],
                            ["per_page_list" => (int)$list_display_array[$n]]
                        );
                        ?>
                        <a
                            href="<?php echo $url;?>"
                            onClick="return CentralSpaceLoad(this);"
                        ><?php echo urlencode((int)$list_display_array[$n])?>
                        </a>
                        <?php
                    }
                    ?>&nbsp;|<?php
                }

                if ($per_page == 99999) { ?>
                    <span class="Selected"><?php echo escape($lang["all"])?></span>
                    <?php
                } else {
                    $url = generateURL(
                        $baseurl_short . "pages/team/team_user.php",
                        ["group"     => $group,
                        "order_by"  => $order_by,
                        "find"      => $find],
                        ["per_page_list" => 99999]
                    );
                    ?>
                    <a
                        href="<?php echo $url; ?>"
                        onClick="return CentralSpaceLoad(this);"
                        ><?php echo escape($lang["all"])?>
                    </a>
                    <?php
                } ?>
            </div>
            <?php } ?>
        </div>
        <?php if ($totalpages > 1) { pager(false, true, ['url' => generateURL($baseurl_short . "pages/team/team_user.php", ["group" => $group, "order_by"  => $order_by, "find" => $find]), 'per_page' => $per_page]); } ?>
        <div class="clearerleft"></div>
    </div>

    <?php if ($users === []) { ?>
        <p><?php echo escape($lang['no_results_found']); ?></p>
    <?php } else { ?>
    <div class="Listview user-directory-list">
        <?php
        function addColumnHeader($orderName, $labelKey)
        {
            global $baseurl, $group, $order_by, $find, $lang;

            if ($order_by == $orderName) {
                $image = '<span class="ASC"></span>';
            } elseif ($order_by == $orderName . ' desc') {
                $image = '<span class="DESC"></span>';
            } else {
                $image = '';
            }

            $column_header_url = generateURL(
                $baseurl . "/pages/team/team_user.php",
                ["offset"   => "0",
                "group"     => $group,
                "order_by"  => $orderName . ($order_by == $orderName ? ' desc' : ''),
                "find"      => $find]
            );
            ?>
            <th>
                <a href="<?php echo $column_header_url?>" onClick="return CentralSpaceLoad(this);">
                    <?php echo escape($lang[$labelKey]) . $image ?>
                </a>
            </th>
            <?php
        }
        ?>

        <table class="ListviewStyle">
            <tr class="ListviewTitleStyle">
                <?php
                addColumnHeader('u.username', 'username');
                addColumnHeader('u.fullname', 'fullname');
                addColumnHeader('g.name', 'group');
                addColumnHeader('email', 'email');
                addColumnHeader('created', 'created');
                addColumnHeader('approved', 'status');
                addColumnHeader('last_active', 'lastactive');
                ?>
                <th>
                    <div class="ListTools"><?php echo escape($lang["tools"])?></div>
                </th>
            </tr>

            <?php
            for ($n = 0; ($n < count($users) && $n < ($offset + $per_page)); $n++) {
                $team_user_edit_params = array(
                    'ref' => $users[$n]["ref"],
                    'backurl' => $directory_url,
                );

                $team_user_edit_url = generateURL("{$baseurl}/pages/team/team_user_edit.php", $team_user_edit_params);

                $team_user_log_params = array(
                    'actasuser' => $users[$n]["ref"],
                    'backurl' => $directory_url,
                );

                $team_user_log_url = generateURL("{$baseurl}/pages/admin/admin_system_log.php", $team_user_log_params);

                ?>
                <tr>
                    <td>
                        <div class="ListTitle">
                            <a href="<?php echo $team_user_edit_url; ?>" onClick="return CentralSpaceLoad(this, true);">
                                <?php echo escape($users[$n]["username"]); ?>
                            </a>
                        </div>
                    </td>
                    <td><?php echo escape((string)$users[$n]["fullname"]); ?></td>
                    <td><?php echo escape(i18n_get_translated($users[$n]["groupname"])); ?></td>
                    <td><?php echo htmlentities((string)$users[$n]["email"]); ?></td>
                    <td><?php echo nicedate($users[$n]["created"]); ?></td>
                    <td><?php echo $approval_state_text[$users[$n]["approved"]]; ?></td>
                    <td><?php echo nicedate($users[$n]["last_active"], true, true, true); ?></td>
                    <td>
                        <div class="ListTools">
                            <a href="<?php echo $team_user_log_url; ?>" onClick="return CentralSpaceLoad(this,true);">
                                <i class="icon-history"></i>&nbsp;<?php echo escape($lang["log"])?>
                            </a>
                            &nbsp;
                            <a href="<?php echo $team_user_edit_url; ?>" onClick="return CentralSpaceLoad(this,true);">
                                <i class="icon-square-pen"></i>&nbsp;<?php echo escape($lang["action-edit"])?>
                            </a>
                            <?php
                            if ($userref != $users[$n]["ref"]) {
                                // Add message link
                                $message_link_url = generateURL(
                                    $baseurl_short . "pages/user/user_message.php",
                                    ["msgto" => $users[$n]["ref"]]
                                );
                                ?>
                                <a
                                    href=<?php echo $message_link_url ?>
                                    onClick="return CentralSpaceLoad(this,true);"
                                >
                                    <i class="icon-mail"></i>&nbsp;<?php echo escape($lang["message"])?>
                                </a>
                                <?php
                            }
                            ?>
                        </div>
                    </td>
                </tr>
                <?php
            }
            ?>
        </table>
    </div>

    <div class="BottomInpageNav user-directory-summary">
        <div>
            <strong><?php echo escape($lang["total"] . ": " . $results); ?> </strong>
            <?php echo escape($lang["users"]); ?>
        </div>

        <?php pager(false); ?>
    </div>
    <?php } ?>

    <div class="user-directory-tools">
        <div class="user-directory-actions">
            <?php if (!$team_user_filter_top) {
                show_team_user_filter_search();
            } ?>
            <form id="new_user_form" method="post" action="<?php echo escape($baseurl_short); ?>pages/team/team_user.php">
                <?php generateFormToken('create_new_user'); ?>
                <label for="newuser"><?php echo escape($lang['createuserwithusername']); ?></label>
                <div class="user-directory-create">
                    <input type="text" name="newuser" id="newuser" maxlength="50" required>
                    <input name="Submit" id="create_user_button" type="submit" value="<?php echo escape($lang['create']); ?>">
                </div>
            </form>
            <?php if ($user_purge) { ?>
                <a class="user-directory-purge" href="<?php echo escape($baseurl_short); ?>pages/team/team_user_purge.php"
                    onclick="return CentralSpaceLoad(this, true);">
                    <i class="icon-user-minus" aria-hidden="true"></i>
                    <?php echo escape($lang['purgeusers']); ?>
                </a>
            <?php } ?>
        </div>

        <?php hook('render_options_to_create_users'); ?>

        <section class="user-directory-online">
            <h2><?php echo escape($lang['usersonline']); ?></h2>
            <?php $active_users = get_active_users(); ?>
            <?php if ($active_users === []) { ?>
                <p><?php echo escape($lang['nothing-to-display']); ?></p>
            <?php } else { ?>
                <ul>
                    <?php
                    foreach ($active_users as $active_user) {
                        $profile_image = get_profile_image('', $active_user['profile_image']);
                        $edit_url = generateURL(
                            $baseurl_short . 'pages/team/team_user_edit.php',
                            ['ref' => $active_user['ref'], 'backurl' => $directory_url]
                        );
                        ?>
                        <li>
                            <a href="<?php echo escape($edit_url); ?>" onclick="return CentralSpaceLoad(this, true);">
                                <?php if ($profile_image !== '') { ?>
                                    <img src="<?php echo escape($profile_image); ?>" alt="" width="28" height="28" loading="lazy">
                                <?php } else { ?>
                                    <i class="icon-user-round" aria-hidden="true"></i>
                                <?php } ?>
                                <span><?php echo escape($active_user['username']); ?> (<?php echo (int) $active_user['t']; ?>)</span>
                            </a>
                        </li>
                    <?php } ?>
                </ul>
            <?php } ?>
        </section>
    </div>
</div>

<?php
include "../../include/footer.php";
