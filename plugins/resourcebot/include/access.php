<?php

declare(strict_types=1);

const RESOURCEBOT_ACCOUNT_LINKS = [
    'profile', 'userpreferences', 'managecollectionslink', 'change_language', 'change_password',
    'my_dashboard', 'my_actions', 'my_jobs', 'my_shares', 'my_contributions', 'watched_searches',
];
const RESOURCEBOT_DEFAULT_MODEL = 'gpt-6-luna';

/** @return string Standard plugin setting, or an empty string if unconfigured or invalid. */
function resourcebot_api_key(): string
{
    $key = $GLOBALS['resourcebot_key'];
    return is_string($key) && preg_match('/^[A-Za-z0-9_.-]{1,512}$/D', $key) ? $key : '';
}

/** @return bool Whether this is an authenticated, internal session with plugin access. */
function resourcebot_allowed(): bool
{
    global $plugins, $userref, $usersession, $k;

    return is_authenticated() && !empty($userref) && !empty($usersession)
        && ($k ?? '') === '' && getval('k', '') === '' && !is_anonymous_user()
        && in_array('resourcebot', $plugins, true);
}

/** @return bool Whether the current account can administer plugin configuration. */
function resourcebot_admin(): bool
{
    return checkperm('a') && !is_anonymous_user() && getval('k', '') === '';
}

/** @return string Opaque browser storage namespace bound to login, account and installation. */
function resourcebot_scope(): string
{
    global $usersession, $userref, $baseurl, $scramble_key;

    return hash_hmac('sha256', "resourcebot|$baseurl|$userref|$usersession", $scramble_key);
}

/** @return array<string,bool> General capabilities only. Item permissions remain contextual. */
function resourcebot_capabilities(): array
{
    $root = (int) $GLOBALS['featured_collections_root_collection'];
    $featured = checkperm('s') && $GLOBALS['enable_themes']
        && ($root <= 0 || featured_collection_check_access_control($root));
    $create = can_create_collections();
    $account_links = $GLOBALS['useracceptedterms'] == 1 || !$GLOBALS['terms_login'];
    return [
        'admin' => resourcebot_admin(),
        'needsBranding' => resourcebot_admin() && empty($GLOBALS['linkedheaderimgsrc'])
            && empty($GLOBALS['linkedheaderimgsrc_dark']),
        'search' => checkperm('s'),
        'advancedSearch' => !$GLOBALS['advancedsearch_disabled'] || $GLOBALS['advanced_search_nav'],
        'geographicSearch' => !$GLOBALS['disable_geocoding'],
        'profile' => $account_links,
        'remoteApi' => $account_links && $GLOBALS['enable_remote_apis'],
        'team' => $account_links && checkperm('t'),
        'editReports' => resourcebot_admin() && (db_use_multiple_connection_modes() || !$GLOBALS['execution_lockout']),
        'editResources' => !empty(get_editable_states($GLOBALS['userref'])),
        'comments' => (bool) $GLOBALS['comments_resource_enable'],
        'resourceLog' => checkperm('v'),
        'resourceAnalytics' => (bool) $GLOBALS['download_summary'],
        'workflowActions' => !$GLOBALS['system_read_only'],
        'lockResources' => checkperm('a') || !checkperm('nolock'),
        'rating' => $GLOBALS['user_rating'] && !$GLOBALS['system_read_only'],
        'manageUsers' => checkPermission_manage_users(),
        'manageRequests' => checkperm('R'),
        'manageResearch' => $GLOBALS['research_request'] && checkperm('r'),
        'manageDash' => $GLOBALS['home_dash'] && checkPermission_dashadmin(),
        'manageShares' => checkperm('ex') || checkperm('a'),
        'createDash' => $GLOBALS['home_dash'] && checkPermission_dashcreate(),
        'editDash' => $GLOBALS['home_dash'] && checkPermission_dashmanage(),
        'contribute' => checkperm('d') || (checkperm('c') && checkperm('e0')),
        'manageResources' => checkperm('c'),
        'request' => checkperm('q'),
        'research' => checkperm('q') && $GLOBALS['research_request'],
        'actions' => (bool) $GLOBALS['actions_on'],
        'jobs' => (bool) $GLOBALS['offline_job_queue'],
        'language' => !$GLOBALS['disable_languages'] && $GLOBALS['show_language_chooser'],
        'password' => $GLOBALS['allow_password_change'] && !checkperm('p') && $GLOBALS['userorigin'] == '',
        'preferences' => $account_links && $GLOBALS['user_preferences'],
        'upload' => checkperm('c') || checkperm('d'),
        'uploadThenEdit' => (bool) $GLOBALS['upload_then_edit'],
        'collections' => !checkperm('b'),
        'createCollections' => $create,
        'featuredCollections' => $featured,
        'moveFeaturedCollections' => $featured && !checkperm('b') && checkperm('h'),
        'createFeaturedCollections' => $featured && $create && checkperm('h'),
        'sharingEnabled' => (bool) $GLOBALS['allow_share'],
        'shareCollections' => $GLOBALS['allow_share'] && $GLOBALS['manage_collections_share_link']
            && !$GLOBALS['system_read_only'] && !checkperm('b'),
        'externalLinks' => !checkperm('noex') && empty($GLOBALS['user_dl_limit']) && !$GLOBALS['bypass_share_screen'],
        'emailSharing' => (bool) $GLOBALS['email_sharing'],
        'shareUploads' => checkperm('a') || checkperm('exup')
            || in_array($GLOBALS['usergroup'], $GLOBALS['upload_link_usergroups']),
        'collectionDownload' => (bool) $GLOBALS['collection_download'],
        'contactSheet' => $GLOBALS['contact_sheet'] && $GLOBALS['contact_sheet_link_on_collection_bar'],
        'copyCollection' => (bool) $GLOBALS['enable_collection_copy'],
    ];
}

/**
 * Page index v3. Use the same gates and exact GET links as user_home.php, admin_megamenu.php
 * and render_header_links(). Only fixed read-only links with server-built parameters are eligible.
 *
 * @param array $caps Current server capabilities.
 * @return array<string,string> Relative paths keyed by semantic name.
 */
function resourcebot_routes(array $caps): array
{
    $routes = [];
    if (!empty($caps['profile'])) {
        $routes['send_message'] = 'user/user_message.php';
        $routes['read_messages'] = 'user/user_messages.php';
        $routes['profile'] = 'user/user_profile_edit.php';
        $routes['watched_searches'] = 'user/watched_searches.php';
        $routes += array_filter([
            'change_password' => $caps['password'] ? 'user/user_change_password.php' : null,
            'change_language' => $caps['language'] ? 'change_language.php' : null,
            'my_contributions' => $caps['contribute'] ? 'contribute.php' : null,
            'my_actions' => $caps['actions'] ? 'user/user_actions.php' : null,
            'my_dashboard' => $caps['editDash'] ? 'user/user_dash_admin.php' : null,
            'my_jobs' => $caps['jobs'] ? generateURL('manage_jobs.php', ['job_user' => $GLOBALS['userref']]) : null,
            'my_shares' => $caps['sharingEnabled']
                ? generateURL('manage_external_shares.php', ['share_user' => $GLOBALS['userref']]) : null,
        ]);
    }
    if ($caps['preferences']) {
        $routes['userpreferences'] = 'user/user_preferences.php';
        if (!empty($caps['profile'])) {
            foreach (user_preference_sections() as $section => [$label]) {
                $routes['preferences_' . $label] = generateURL($routes['userpreferences'], ['section' => $section]);
            }
        }
    }
    if ($caps['search']) {
        if (!empty($caps['advancedSearch'])) {
            $routes['advancedsearch'] = 'search_advanced.php';
        }
        if (!empty($caps['geographicSearch'])) {
            $routes['geographicsearch'] = 'geo_search.php';
        }
        $routes['public_collections'] = 'collection_public.php';
        if (!empty($caps['request'])) {
            $routes['my_requests'] = 'requests.php';
        }
        if (!empty($caps['research'])) {
            $routes['research_request'] = 'research_request.php';
        }
    }
    if ($caps['collections']) {
        $routes['managecollectionslink'] = 'collection_manage.php';
    }
    if (!empty($caps['featuredCollections'])) {
        $routes['featuredcollections'] = 'collections_featured.php';
    }
    if (!empty($caps['team'])) {
        $routes += array_filter([
            'manage_resources' => $caps['manageResources'] ? 'team/team_resource.php' : null,
            'manage_requests' => $caps['manageRequests'] ? 'team/team_request.php' : null,
            'manage_research' => $caps['manageResearch'] ? 'team/team_research.php' : null,
            'manage_users' => $caps['manageUsers'] ? 'team/team_user.php' : null,
            'manage_dash_tiles' => $caps['manageDash'] ? 'team/team_dash_admin.php' : null,
            'manage_external_shares' => $caps['manageShares'] ? 'manage_external_shares.php' : null,
            'analytics' => 'team/team_analytics.php',
            'view_reports' => 'team/team_report.php',
        ]);
    }
    if ($caps['admin']) {
        $routes += array_filter([
            'pluginssetup' => 'team/team_plugins.php',
            'user_groups' => 'admin/admin_group_management.php',
            'resourcetypes' => 'admin/admin_resource_types.php',
            'metadatafields' => 'admin/admin_resource_type_fields.php',
            'manage_filters' => 'admin/admin_filter_manage.php',
            'manage_reports' => 'admin/admin_report_management.php',
            'manage_sizes' => 'admin/admin_size_management.php',
            'manage_content' => checkperm('o') ? 'admin/admin_content.php' : null,
            'slideshow' => 'admin/admin_manage_slideshow.php',
            'manage_jobs' => 'manage_jobs.php',
            'export_data' => checkperm('v') && $GLOBALS['mysql_bin_path'] !== '' && $GLOBALS['system_download_config']
                ? 'admin/admin_download_config.php' : null,
            'api_test' => $GLOBALS['enable_remote_apis'] ? 'api_test.php' : null,
            'metadata_tabs' => acl_can_manage_tabs() ? 'admin/tabs.php' : null,
            'installation_check' => 'check.php',
            'system_log' => checkperm_user_edit($GLOBALS['userref']) ? 'admin/admin_system_log.php' : null,
            'workflow' => 'rse_workflow/edit_workflow.php',
        ]);
        foreach (system_config_sections() as $section => [$label]) {
            $routes['configure_' . $label] = generateURL('admin/admin_system_config.php', ['section' => $section]);
        }
    }
    return $routes;
}

/**
 * Validate setup fields before passing them to the normal plugin configuration flow.
 *
 * @param array $post Submitted form, updated in place. Blank keeps the previous key.
 * @return bool Whether the settings can be saved.
 */
function resourcebot_prepare_settings(array &$post): bool
{
    $key = is_string($post['resourcebot_key'] ?? null) ? trim($post['resourcebot_key']) : '';
    unset($post['resourcebot_key']);
    if (
        ($key !== '' && !preg_match('/^[A-Za-z0-9_.-]{1,512}$/D', $key))
        || !is_string($post['resourcebot_model'] ?? null)
        || !preg_match('/^[a-zA-Z0-9_.:-]{1,100}$/D', $post['resourcebot_model'])
    ) {
        return false;
    }
    $ranges = ['user_limit' => [0, 100000], 'site_limit' => [0, 1000000], 'rounds' => [2, 6], 'tokens' => [500, 4000]];
    foreach ($ranges as $name => [$min, $max]) {
        $value = $post['resourcebot_' . $name] ?? null;
        if (!is_string($value) || !ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
            return false;
        }
    }
    $post['resourcebot_key'] = match ($key) {
        '' => resourcebot_api_key(),
        'REMOVE' => '',
        default => $key,
    };
    return true;
}

/**
 * Collect named guides from enabled plugins only. The declaring plugin checks its own permissions.
 * Accept a local landing page in that plugin, never a URL, query, selector or arbitrary file path.
 *
 * @return array<string,array> Namespaced sequences, indexed by guide ID.
 */
function resourcebot_extensions(): array
{
    global $plugins, $lang;
    $result = [];
    foreach (get_hook_functions('resourcebot_sequences', 'all') as $hook) {
        if (!preg_match('/^Hook(\w+)AllResourcebot_sequences$/iD', $hook, $matches)) {
            continue;
        }
        $plugin = strtolower($matches[1]);
        if (!in_array($plugin, $plugins, true)) {
            continue;
        }
        foreach ($hook() as $id => $entry) {
            $start = $entry['start'] ?? 'menu';
            $file = $entry['page'] ?? '';
            if (
                !preg_match('/^[a-z][a-z0-9_]{0,39}$/D', (string) $id)
                || !in_array($start, ['menu', 'view', 'image_tools', 'manage_users', 'search'], true)
                || !isset($lang[$entry['label'] ?? ''], $lang[$entry['finish'] ?? ''])
            ) {
                continue;
            }
            $name = 'plugin_' . $plugin . '_' . $id;
            $sequence = ['label' => $entry['label'], 'finish' => $entry['finish']];
            if ($start === 'menu') {
                if (
                    !is_string($file) || !preg_match('/^[a-z0-9_]+\.php$/D', $file)
                    || !is_file(get_plugin_path($plugin) . '/pages/' . $file)
                ) {
                    continue;
                }
                $sequence['route'] = get_plugin_path($plugin, true) . '/pages/' . $file;
                $sequence['page'] = $name;
            } else {
                // Resolve the plugin's translated label only on the live control. Never construct a resource URL.
                if ($start === 'view' || $start === 'image_tools') {
                    $sequence['choice'] = ['view', 'pick_resource'];
                } elseif ($start === 'manage_users') {
                    $sequence['page'] = 'manage_users';
                } else {
                    $sequence['requires'] = 'search';
                }
                $sequence['controls'] = match ($start) {
                    'image_tools' => ['resource_editor' => 'resource_editor'],
                    'search' => ['simplesearch' => 'search_first'],
                    default => [],
                };
                $sequence['controls'][$name] = 'select_page';
            }
            $result[$name] = $sequence;
        }
    }
    return $result;
}
