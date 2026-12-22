<?php

include "../../include/boot.php";
include "../../include/authenticate.php";

$menu_only = getval('menu_only', '') === 'true';
$display_name = $userfullname ?: $username;
if (!$menu_only) {
    include "../../include/header.php";
    render_page_header($display_name, description: text('introtext'));
    ?>
    <div class="main-content">
    <?php
}

$render_link = static function (
    string $url,
    string $icon,
    string $key,
    array $options = []
) use (
    $lang,
    $menu_only
): void {
    render_admin_page_link(
        $url,
        $icon,
        $options['title'] ?? $lang[$key],
        $lang[$key . '-tooltip'],
        $options + ['compact' => $menu_only]
    );
};
?>
<nav class="<?php echo $menu_only ? 'user-menu-links' : ''; ?>" aria-label="<?php echo escape($lang['myaccount']); ?>">
    <?php if ($menu_only) { ?>
        <div class="user-menu-name"><?php echo escape($display_name); ?></div>
    <?php } ?>
    <ul class="<?php echo $menu_only ? '' : 'admin-page-link-grid'; ?>">
        <?php
        $show_account_links = $useracceptedterms == 1 || !$terms_login;
        if ($show_account_links) {
            $render_link(
                $baseurl_short . 'pages/user/user_profile_edit.php',
                'icon-user-round',
                'profile',
                ['id' => 'profile_link', 'title' => $lang['user_menu_profile']]
            );
            if ($allow_password_change && !checkperm('p') && $userorigin == '') {
                $render_link($baseurl_short . 'pages/user/user_change_password.php', 'icon-key-round', 'password');
            }
            if (!$disable_languages && $show_language_chooser) {
                $render_link(
                    $baseurl_short . 'pages/change_language.php',
                    'icon-languages',
                    'languageselection',
                    ['id' => 'language_link']
                );
            }
            if ($user_preferences) {
                $render_link(
                    $baseurl_short . 'pages/user/user_preferences.php',
                    'icon-sliders-horizontal',
                    'userpreferences',
                    ['id' => 'user_preferences_link']
                );
            }
            if ($menu_only) { ?>
    </ul>
    <ul>
                <?php
            }
            if (checkperm('d') || (checkperm('c') && checkperm('e0'))) {
                $render_link(
                    $baseurl_short . 'pages/contribute.php',
                    'icon-file-user',
                    'mycontributions',
                    ['id' => 'contribute_link', 'title' => $lang['user_menu_contributions']]
                );
            }
            if (!checkperm('b')) {
                $render_link(
                    $baseurl_short . 'pages/collection_manage.php',
                    'icon-shopping-bag',
                    'mycollections',
                    ['item_id' => 'MyCollectionsUserMenuItem', 'title' => $lang['user_menu_collections']]
                );
            }
            if ($actions_on) {
                $render_link(
                    $baseurl_short . 'pages/user/user_actions.php',
                    'icon-square-check',
                    'actions_myactions',
                    [
                        'id' => 'user_actions_link',
                        'title' => $lang['user_menu_actions'],
                        'pill' => 'ActionCountPill',
                    ]
                );
            }
            if ($offline_job_queue) {
                $render_link(
                    generateURL($baseurl_short . 'pages/manage_jobs.php', ['job_user' => $userref]),
                    'icon-list-todo',
                    'my_jobs',
                    ['id' => 'user_jobs_link', 'pill' => 'FailedJobCountPill']
                );
            }
            if ($allow_share) {
                $render_link(
                    generateURL($baseurl_short . 'pages/manage_external_shares.php', ['share_user' => $userref]),
                    'icon-share-2',
                    'my_shares',
                    ['id' => 'manages_shares_link', 'title' => $lang['user_menu_shares']]
                );
            }
            if ($home_dash && checkPermission_dashmanage()) {
                $render_link(
                    $baseurl_short . 'pages/user/user_dash_admin.php',
                    'icon-layout-dashboard',
                    'dash',
                    ['id' => 'user_dash_edit_link', 'title' => $lang['user_menu_dashboard_tiles']]
                );
            }
            if ($help_link) {
                $render_link(
                    $baseurl . '/pages/help.php',
                    'icon-life-buoy',
                    'knowledgebase',
                    [
                        'title' => text('helpandadvice'),
                        'item_class' => 'HeaderLink',
                        'navigation' => $help_modal ? 'modal' : 'central',
                    ]
                );
            }
            render_watched_searches_link();
            hook('user_home_additional_links');
        }

        if (empty($password_reset_mode)) {
            if ($menu_only && $show_account_links) { ?>
    </ul>
    <ul>
                <?php
            }
            $render_link(
                generateURL($baseurl . '/login.php', ['logout' => 'true', 'nc' => time()]),
                'icon-log-out',
                'logout',
                ['navigation' => 'direct']
            );
        }
        ?>
    </ul>
</nav>
<?php if (!$menu_only) { ?>
    </div>
    <?php
    include "../../include/footer.php";
}
