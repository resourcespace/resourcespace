<?php

/**
 * User purge form display page (part of Team Center)
 */

include "../../include/boot.php";
include "../../include/authenticate.php";

if (!$user_purge || !checkPermission_manage_users()) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$months = getval("months", "");

if ($months != "") {
    if (!is_int_loose($months) || (int) $months < 1) {
        $error = $lang["pleaseenteravalidnumber"];
    } else {
        $users = get_user_purge_candidates((int) $months);
        $count = count($users);
    }
}

if (isset($count) && getval("purge2", "") != "" && enforcePostRequest(false)) {
    purge_user_accounts((int) $months);
    redirect("pages/team/team_user.php");
}

include "../../include/header.php";

// Breadcrumbs links
$links_trail = array(
    array(
        'title' => $lang["teamcentre"],
        'href'  => $baseurl_short . "pages/team/team_home.php"
    ),
    array(
        'title' => $lang["manageusers"],
        'href'  => $baseurl_short . "pages/team/team_user.php"
    ),
    array(
        'title' => $lang["purgeusers"],
        'href'  => $baseurl_short . "pages/team/team_user_purge.php"
    )
);
render_admin_page_header($lang['purgeusers'], $links_trail);
?>
<div class="main-content">
    <?php

    if (isset($error)) { ?>
        <div class="FormError">!! <?php echo escape($error); ?> !!</div>
    <?php } ?>

    <form method=post action="<?php echo $baseurl_short?>pages/team/team_user_purge.php">
        <?php
        generateFormToken("team_user_purge");

        if (isset($count) && $count == 0) {
            ?>
            <p><?php echo escape($lang["purgeusersnousers"]); ?></p>

            <?php
        } elseif (isset($count)) { ?>
            <p>
                <?php echo escape(str_replace("%", $count, ($user_purge_disable ? $lang["purgeusersconfirmdisable"] : $lang["purgeusersconfirm"] ))); ?>
                <br />
                <br />
                <input type="hidden" name="months" value="<?php echo escape($months); ?>">
                <input name="purge2" type="submit" value="<?php echo escape($lang["purgeusers"]); ?>" />
            </p>
            <table class="InfoTable">
                <tr>
                    <td><strong><?php echo escape($lang["username"]); ?></strong></td>
                    <td><strong><?php echo escape($lang["fullname"]); ?></strong></td>
                    <td><strong><?php echo escape($lang["email"]); ?></strong></td>
                    <td><strong><?php echo escape($lang["created"]); ?></strong></td>
                    <td><strong><?php echo escape($lang["lastactive"]); ?></strong></td>
                </tr>
                <?php foreach ($users as $user) { ?>
                    <tr>
                        <td><?php echo escape($user["username"]); ?></td>
                        <td><?php echo escape($user["fullname"]); ?></td>
                        <td><?php echo escape($user["email"]); ?></td>
                        <td><?php echo escape(nicedate($user["created"])); ?></td>
                        <td><?php echo escape(nicedate($user["last_active"])); ?></td>
                    </tr>
                    <?php
                } ?>
            </table>
        <?php } else { ?>
            <p>
                <?php echo str_replace("%", "<input type='number' class='PurgeUsersMonths' name=months value=12 min=1>", escape($lang["purgeuserscommand"])); ?>
                <br />
                <br />
                <input name="purge1" type="submit" value="<?php echo escape($lang["purgeusers"]); ?>" />
            </p>
        <?php } ?>
    </form>
</div>

<?php
include "../../include/footer.php";
?>
