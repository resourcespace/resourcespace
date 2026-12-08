<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/include/boot.php';
require dirname(__DIR__, 3) . '/include/authenticate.php';
require_once dirname(__DIR__) . '/include/bootstrap.php';

if (!sharepoint_can_manage()) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
$url = $baseurl_short . 'plugins/sharepoint/pages/manage.php';
$setup_url = $baseurl_short . 'plugins/sharepoint/pages/setup.php';
$section = getval('section', 'activity');
if (!in_array($section, ['import', 'publish', 'activity', 'connection'], true)) {
    http_response_code(400);
    exit(escape($lang['sharepoint_invalid']));
}
$notice = '';
$error_text = '';
$ref = (int) getval('ref', 0, true);
$edit = getval('edit', '') !== '';
$rule = $ref > 0 ? sharepoint_rule($ref) : null;
$site_input = getval('site', '', false, 'is_string');
$drive = getval('drive', '', false, 'is_string');
$folder = getval('folder', 'root', false, 'is_string');
$site_id = '';
$libraries = [];
$preview = null;
$rule_preview = null;
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && enforcePostRequest(false)) {
        $action = sharepoint_text($_POST, 'action');
        if ($action === 'test') {
            sharepoint_test_connection(sharepoint_graph());
            $notice = $lang['sharepoint_connected'];
        } elseif ($action === 'preview') {
            $rule_preview = sharepoint_admin_preview($ref);
        } elseif ($action === 'save') {
            sharepoint_save_rule($_POST);
            redirect(generateURL($url, ['section' => $section]));
        } else {
            sharepoint_rule_action($ref, $action);
            redirect(generateURL($url, ['section' => $section]));
        }
    }
    if ($section === 'connection' && $site_input !== '') {
        $graph = sharepoint_graph();
        $site_id = sharepoint_site($graph, $site_input)['id'];
        $libraries = sharepoint_libraries($graph, $site_id);
        if ($drive !== '') {
            $token = getval('page_token', '', false, 'is_string');
            $preview = sharepoint_preview($graph, $site_id, $drive, $folder, $token);
            if (getval('test_delta', '') === '1') {
                $probe = $graph->request('GET', '/drives/' . rawurlencode($drive) . '/root/delta?token=latest');
                if (empty($probe['@odata.deltaLink'])) {
                    throw new RuntimeException('sharepoint_delta_failed');
                }
                $notice = $lang['sharepoint_delta_ok'];
            }
        }
    }
} catch (Throwable $error) {
    $error_text = sharepoint_diagnostic($error);
}
$title = $lang['sharepoint_open_' . $section];
$link = static fn(array $params): string => escape(generateURL($url, $params));
require dirname(__DIR__, 3) . '/include/header.php';
?>
<div id="CentralSpaceContainer">
    <div id="CentralSpace">
        <?php render_plugin_setup_header($title, [['title' => $lang['sharepoint_title'], 'href' => $setup_url]]); ?>
        <div class="main-content BasicsBox plugin-setup-content">
            <?php
            if ($error_text !== '') {
                render_top_page_error_style($error_text);
            }
            if ($notice !== '') {
                echo '<p role="status">' . escape($notice) . '</p>';
            }
            if ($rule_preview !== null) {
                echo '<h2>' . escape($lang['sharepoint_preview']) . '</h2>';
                echo '<p>' . escape($lang['sharepoint_preview_note']) . '</p><ul>';
                foreach ($rule_preview as [$label, $effect]) {
                    echo '<li>' . escape($label) . ' &ndash; '
                        . escape($lang['sharepoint_effect_' . $effect]) . '</li>';
                }
                echo '</ul>';
            }
            if ($section === 'connection') {
                ?>
                <form method="post" action="<?php echo $link(['section' => $section]); ?>">
                    <?php generateFormToken('sharepoint-test'); ?>
                    <button name="action" value="test"><?php echo escape($lang['sharepoint_test']); ?></button>
                </form>
                <form method="get" action="<?php echo escape($url); ?>">
                    <input type="hidden" name="section" value="connection">
                    <div class="Question">
                        <label for="site"><?php echo escape($lang['sharepoint_site_url']); ?></label>
                        <input type="text" id="site" name="site" value="<?php echo escape($site_input); ?>"
                               style="width:640px" required>
                        <button>
                            <i class="icon-globe" aria-hidden="true"></i>
                            <?php echo escape($lang['sharepoint_browse']); ?>
                        </button>
                        <div class="clearerleft"></div>
                    </div>
                </form>
                <?php if ($libraries) { ?>
                    <h2><?php echo escape($lang['sharepoint_libraries']); ?></h2>
                    <ul>
                        <?php foreach ($libraries as $id => $name) { ?>
                            <?php $href = $link(['section' => $section, 'site' => $site_id, 'drive' => $id]); ?>
                            <li>
                                <a href="<?php echo $href; ?>">
                                    <?php echo escape($name); ?>
                                </a>
                            </li>
                        <?php } ?>
                    </ul>
                <?php }
                if ($preview !== null) {
                    $location = ['site' => $site_id, 'drive' => $drive, 'folder' => $folder];
                    ?>
                    <h2><?php echo escape($lang['sharepoint_folders']); ?></h2>
                    <p><?php echo escape($lang['sharepoint_preview_help']); ?></p>
                    <ul>
                        <?php foreach ($preview['items'] as $item) { ?>
                            <li>
                                <?php if (isset($item['folder'])) {
                                    $href = $link(['section' => $section, 'folder' => $item['id']] + $location);
                                    ?>
                                    <a href="<?php echo $href; ?>">
                                        <?php echo escape($item['name']); ?>
                                    </a>
                                <?php } else {
                                    echo escape($item['name']);
                                } ?>
                            </li>
                        <?php } ?>
                    </ul>
                    <?php if ($preview['next'] !== '') { ?>
                        <?php $href = $link(['section' => $section, 'page_token' => $preview['next']] + $location); ?>
                        <p>
                            <a href="<?php echo $href; ?>">
                                <?php echo escape($lang['sharepoint_more']); ?>
                            </a>
                        </p>
                    <?php }
                    foreach (['import' => 'icon-download', 'publish' => 'icon-upload'] as $direction => $icon) { ?>
                        <?php $href = $link(['section' => $direction, 'edit' => 1] + $location); ?>
                        <p>
                            <a href="<?php echo $href; ?>">
                                <i class="<?php echo escape($icon); ?>" aria-hidden="true"></i>
                                <?php echo escape($lang['sharepoint_select_' . $direction]); ?>
                            </a>
                        </p>
                    <?php } ?>
                    <?php $href = $link(['section' => $section, 'test_delta' => 1] + $location); ?>
                    <p>
                        <a href="<?php echo $href; ?>">
                            <i class="icon-list-checks" aria-hidden="true"></i>
                            <?php echo escape($lang['sharepoint_test_delta']); ?>
                        </a>
                    </p>
                <?php }
            } elseif ($edit && $section !== 'activity') {
                if ($ref && (!$rule || $rule['direction'] !== $section)) {
                    render_top_page_error_style($lang['sharepoint_invalid']);
                } else {
                    require_once dirname(__DIR__) . '/include/rule_form.php';
                    $location = ['site' => $site_input, 'drive' => $drive, 'folder' => $folder];
                    sharepoint_render_rule_form($url, $section, $rule, $location, $_POST);
                }
            } else {
                $overview = sharepoint_overview();
                $rules = $section === 'activity' ? $overview['rules']
                    : array_filter($overview['rules'], static fn($entry) => $entry['direction'] === $section);
                echo '<p>' . escape($lang['sharepoint_cron_help']) . '</p>';
                if ($section !== 'activity') {
                    ?>
                    <p>
                        <a href="<?php echo $link(['section' => $section, 'edit' => 1]); ?>">
                            <span class="icon-circle-plus" aria-hidden="true"></span>
                            <?php echo escape($lang['sharepoint_new']); ?>
                        </a>
                    </p>
                <?php }
                if (!$rules) { ?>
                    <p><?php echo escape($lang['sharepoint_no_rules']); ?></p>
                <?php } else { ?>
                    <div class="Listview"><table class="ListviewStyle">
                        <thead><tr class="ListviewTitleStyle">
                            <?php
                            $headers = ['name', 'status', 'last_attempt', 'last_success',
                                'next_run', 'assets', 'actions'];
                            foreach ($headers as $key) { ?>
                                <th scope="col"><?php echo escape($lang['sharepoint_' . $key]); ?></th>
                            <?php } ?>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($rules as $entry) {
                            $actions = $entry['enabled'] ? ['run', 'disable'] : ['enable'];
                            $actions[] = 'preview';
                            $actions[] = 'rebuild';
                            $status = $entry['enabled'] ? $entry['status'] : 'paused';
                            $edit_url = ['section' => $entry['direction'], 'edit' => 1, 'ref' => $entry['ref']];
                            $confirm = encode_js_value($lang['sharepoint_confirm_delete']);
                            ?>
                            <tr><td><?php echo escape($entry['name']); ?></td>
                                <td><?php echo escape($lang['sharepoint_' . $status]); ?></td>
                                <?php foreach (['last_attempt', 'last_success', 'next_run'] as $key) {
                                    $scheduled = $key !== 'next_run' || $entry['enabled'];
                                    $time = $scheduled && $entry[$key] ? $entry[$key] : $lang['sharepoint_never'];
                                    ?>
                                    <td><?php echo escape($time); ?></td>
                                <?php } ?>
                                <td><?php echo (int) $entry['assets']; ?></td>
                                <td><div class="ListTools">
                                    <a href="<?php echo $link($edit_url); ?>">
                                        <?php echo escape($lang['sharepoint_edit']); ?>
                                    </a>
                                    <form method="post" action="<?php echo $link(['section' => $section]); ?>">
                                        <?php generateFormToken('sharepoint-rule-action'); ?>
                                        <input type="hidden" name="ref" value="<?php echo (int) $entry['ref']; ?>">
                                        <?php foreach ($actions as $action) { ?>
                                            <button name="action" value="<?php echo escape($action); ?>">
                                                <?php echo escape($lang['sharepoint_' . $action]); ?>
                                            </button>
                                        <?php } ?>
                                        <button name="action" value="delete"
                                                onclick="return confirm(<?php echo escape($confirm); ?>)">
                                            <?php echo escape($lang['sharepoint_delete']); ?>
                                        </button>
                                    </form>
                                </div></td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table></div>
                <?php }
                if ($section === 'activity') {
                    if (!$overview['events']) {
                        echo '<p>' . escape($lang['sharepoint_no_activity']) . '</p>';
                    } else { ?>
                        <h2><?php echo escape($lang['sharepoint_event']); ?></h2>
                        <div class="Listview"><table class="ListviewStyle">
                            <thead><tr class="ListviewTitleStyle">
                                <?php foreach (['time', 'name', 'status', 'event'] as $key) { ?>
                                    <th scope="col"><?php echo escape($lang['sharepoint_' . $key]); ?></th>
                                <?php } ?>
                            </tr></thead><tbody>
                            <?php foreach ($overview['events'] as $event) { ?>
                                <tr><?php foreach (['created_at','name','level','message'] as $key) { ?>
                                    <td><?php echo escape($event[$key] ?? ''); ?></td>
                                    <?php } ?></tr>
                            <?php } ?>
                            </tbody>
                        </table></div>
                    <?php }
                }
            } ?>
        </div>
    </div>
</div>
<?php require dirname(__DIR__, 3) . '/include/footer.php'; ?>
