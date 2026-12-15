<?php
include "../../../include/boot.php";

include "../../../include/authenticate.php";

require_once __DIR__ . '/../include/reset_functions.php';

if (!in_array('system_reset', $plugins, true) || !checkperm('a') || empty($usersession)) {
    http_response_code(403);
    exit;
}

if (isset($_GET['submitted']) || isset($_POST['submitted'])) {
    if (!enforcePostRequest(false)) {
        exit;
    }
    if (!system_reset_authorise_submission()) {
        http_response_code(403);
        exit;
    }

    // Allow longer to execute
    set_time_limit(60 * 60 * 2);

    // Delete all files.
    $folders = scandir($storagedir);
    foreach ($folders as $folder) {
        if ($folder != "." && $folder != "..") {
            // Recursively delete, ignoring storagedir and slideshow folders.
            $slideshow_dir = substr($homeanim_folder, strrpos($homeanim_folder, "/") + 1);
            rcRmdir(
                $storagedir . "/" . $folder,
                array($storagedir . "/system", $storagedir . "/system/" . $slideshow_dir)
            );
        }
    }

    // It's unlikely we have permission to drop the whole DB so we drop the tables one by one.
    // Omit user and usergroup table so user is still logged in.
    $tables = ps_query("show tables");
    foreach ($tables as $table) {
        $table = (array_values($table)[0]); # Get table name
        if ($table != "user" && $table != "usergroup") {
            ps_query("drop table " . $table, array(), false, -1, false);
        }
    }

    // Recreate tables
    check_db_structs();
    set_sysvar(SYSVAR_CURRENT_UPGRADE_LEVEL, SYSTEM_UPGRADE_LEVEL);
    // Back to login screen
    sleep(5); // Wait for any background DB creation to finish.
    // Start the resource table after template resources
    if ($fstemplate_alt_threshold > 0) {
        ps_query("ALTER TABLE resource AUTO_INCREMENT = " . (int) $fstemplate_alt_threshold);
    }
    resign_all_code(false, false);

    redirect("/login.php");
}


include "../../../include/header.php";
render_admin_page_header($lang['system_reset'], [
    ['title' => $lang['systemsetup'], 'href' => $baseurl_short . 'pages/admin/admin_home.php'],
    ['title' => $lang['system_reset']],
]);
?>
<div class="main-content">

<p><?php echo escape($lang["system_reset_warning"]); ?></p>

<form 
    method="post"
    action="<?php echo $baseurl_short?>plugins/system_reset/pages/reset.php"
    onSubmit="return confirm('<?php echo escape($lang["system_reset_confirm"]); ?>');"
>
<!-- Reset always requires a session token, even when general CSRF checks are disabled. -->
<input type="hidden" name="<?php echo escape($CSRF_token_identifier); ?>"
    value="<?php echo escape(generateCSRFToken($usersession, 'system_reset')); ?>">
<input type=hidden name="submitted" value="true">

<div class="QuestionSubmit">
<label for="buttons"><?php echo escape($lang["proceed"]); ?></label>
<input
    name="save"
    type="submit"
    value="&nbsp;&nbsp;<?php echo escape($lang["system_reset_delete_all"]); ?>&nbsp;&nbsp;"
/>
</div>
</form>
</div>

<?php
include "../../../include/footer.php";
?>
