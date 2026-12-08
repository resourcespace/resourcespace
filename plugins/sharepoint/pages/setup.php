<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/include/boot.php';
require dirname(__DIR__, 3) . '/include/authenticate.php';
require_once dirname(__DIR__) . '/include/bootstrap.php';

if (!sharepoint_can_manage()) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
$plugin_name = 'sharepoint';
$url = $baseurl_short . 'plugins/sharepoint/pages/manage.php';
$user_options = sharepoint_service_user_options();
$users = $user_options['choices'];
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && enforcePostRequest(false)) {
    try {
        sharepoint_process_connection_post($users);
        if (isset($_POST['submit'])) {
            redirect('pages/team/team_plugins.php');
        }
        redirect($baseurl_short . 'plugins/sharepoint/pages/setup.php?saved=1');
    } catch (Throwable $error) {
        $errors[] = sharepoint_diagnostic($error);
        unset($_POST['save']);
    }
}
$page_def = [config_add_section_header($lang['sharepoint_connection'])];
if (getval('saved', '') === '1') {
    $page_def[] = config_add_html('<p role="status">' . escape($lang['saved']) . '</p>');
}
$last_test = sharepoint_last_connection_test();
if ($last_test !== null) {
    $page_def[] = config_add_html('<p>' . escape($lang['sharepoint_last_test']) . ' '
        . escape($last_test['time']) . ' &ndash; ' . escape($last_test['message']) . '</p>');
}
foreach (['tenant_id', 'client_id'] as $key) {
    $page_def[] = config_add_text_input('sharepoint_' . $key, $lang['sharepoint_' . $key]);
}
$has_secret = sharepoint_has_saved_secret();
ob_start();
?>
<div class="Question">
    <label for="sharepoint_client_secret"><?php echo escape($lang['sharepoint_client_secret']); ?></label>
    <input type="password" name="sharepoint_client_secret" id="sharepoint_client_secret" class="stdwidth"
           autocomplete="new-password" maxlength="2048"
           aria-describedby="sharepoint-secret-status sharepoint-secret-help">
    <div class="clearerleft"></div>
</div>
<p id="sharepoint-secret-status">
    <?php echo escape($lang[$has_secret ? 'sharepoint_secret_saved' : 'sharepoint_secret_missing']); ?>
    <?php if (sharepoint_secret_override() !== '') {
        echo escape($lang['sharepoint_secret_override']);
    } ?>
</p>
<p id="sharepoint-secret-help"><?php echo escape($lang['sharepoint_secret_guidance']); ?></p>
<?php if ($has_secret) { ?>
    <div class="Question">
        <label for="sharepoint_clear_saved_secret"><?php echo escape($lang['sharepoint_secret_clear']); ?></label>
        <input type="checkbox" id="sharepoint_clear_saved_secret" name="sharepoint_clear_saved_secret" value="1">
        <div class="clearerleft"></div>
    </div>
<?php }
$page_def[] = config_add_html(ob_get_clean());
$page_def[] = config_add_single_select('sharepoint_service_user', $lang['sharepoint_service_user'], $users);
ob_start();
$administrator_refs = $user_options['administrators'];
?>
<p id="sharepoint-admin-advisory" role="status"
   <?php echo in_array((int) $sharepoint_service_user, $administrator_refs, true) ? '' : 'hidden'; ?>>
    <i class="icon-triangle-alert" aria-hidden="true"></i>
    <?php echo escape($lang['sharepoint_admin_advisory']); ?>
</p>
<script>
    (() => {
        const user = document.getElementById('sharepoint_service_user');
        const advisory = document.getElementById('sharepoint-admin-advisory');
        const administrators = <?php echo encode_js_value($administrator_refs); ?>;
        user.addEventListener('change', () => {
            advisory.hidden = !administrators.includes(Number(user.value));
        });
    })();
</script>
<?php
$page_def[] = config_add_html(ob_get_clean());
ob_start();
render_config_section_menu($url, [
    'connection' => ['sharepoint_open_connection', 'icon-plug'],
    'import' => ['sharepoint_open_import', 'icon-download'],
    'publish' => ['sharepoint_open_publish', 'icon-upload'],
    'activity' => ['sharepoint_open_activity', 'icon-activity'],
]);
$menu = ob_get_clean();
require dirname(__DIR__, 3) . '/include/header.php';
config_gen_setup_html(
    $page_def,
    $plugin_name,
    null,
    $lang['sharepoint_title'],
    $menu,
    errors: $errors,
    description: $lang['sharepoint_intro']
);
require dirname(__DIR__, 3) . '/include/footer.php';
