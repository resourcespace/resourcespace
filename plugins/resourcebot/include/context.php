<?php

declare(strict_types=1);

// Closed vocabulary for semantic nodes. Readable form labels are resolved separately on the server.
const RESOURCEBOT_LABELS = [
    'edit_selected', 'batch_mode', 'batch_save',
    'collection_email_link', 'collection_url_link', 'share_access', 'share_expiry', 'share_generate',
    'collection_recipients', 'collection_send', 'collection_message',
    'tab_info', 'tab_files', 'tab_workflow', 'tab_relations', 'tab_log', 'tab_analytics', 'tab_rights',
    'resource_lock', 'resource_unlock', 'resource_rating', 'resource_editor', 'resource_zoom',
    'resource_replace', 'resource_upload', 'resource_annotations', 'workflow_apply', 'comment_body',
    'post_comment', 'manage_alternatives', 'upload_alternative', 'create_related',
    'approved', 'fullname', 'search_filter_o_id', 'parent', 'search_filter_id', 'edit_filter_id', 'download_limit',
    'permissions_inherit', 'account_expires', 'launchpermissionsmanager', 'allowed_extensions',
    'manage_field_options', 'filter_condition',
    'ruleadd', 'width', 'height', 'text', 'assigned_to', 'report',
    'featured_menus', 'featured_edit', 'themecategory',
    'allfields', 'resourceids', 'geographicsearch',
    'home', 'dash', 'search', 'simplesearch', 'search_resources', 'searchbutton', 'search_filter_panel_toggle',
    'clear', 'advancedsearch', 'searchresults', 'recent', 'themes', 'publiccollections', 'mycollections',
    'managecollectionslink', 'managemycollections', 'addtocollection', 'removefromcollection', 'newcollection',
    'collection', 'createnewcollection', 'editcollection', 'create', 'select', 'selectall', 'deselectall',
    'find', 'name', 'title',
    'description', 'keywords', 'date', 'resourceid', 'resourcetype', 'access', 'status', 'metadata', 'metadatafields',
    'editmetadata', 'edit', 'action-edit', 'action-view', 'view', 'tools', 'actions', 'preview', 'fullscreen',
    'download', 'downloadall', 'share', 'email', 'sharecollection', 'upload', 'uploadhere', 'uploadfiles',
    'uploadcontinue', 'add', 'save', 'savechanges', 'cancel', 'delete', 'remove', 'close', 'back', 'next',
    'previous', 'continue', 'confirm', 'filter', 'sort', 'refresh', 'help', 'language', 'myaccount',
    'userpreferences', 'mymessages', 'profile', 'profile_image', 'profile_bio', 'profile_api_key', 'watchedsearches',
    'mycontributions', 'teamcentre',
    'manageresources', 'manageusers', 'managegroups', 'manageplugins', 'systemsetup', 'systemconfig',
    'pluginssetup', 'plugins-activate', 'plugins-deactivate', 'plugins-availableheader', 'plugins-installedheader',
    'options', 'field_type', 'admin_resource_type_field_create',
    'resourcetypes', 'admin_resource_type_create', 'resource_types_manage', 'reports', 'managejobs',
    'collection-bar', 'collection-actions', 'resource-card', 'search-filters', 'menu', 'more', 'settings',
    'addtocurrentcollection', 'removefromcurrentcollection', 'collectionname', 'collectionpublic',
    'deletecollection', 'viewall', 'public', 'private', 'featuredcollections', 'createcollection',
    'collectionlog', 'currentcollection', 'addresources', 'editall', 'downloadcollection',
    'viewcollection', 'editresources', 'sharelink', 'emailcollection', 'copy', 'submit', 'rename', 'new',
    'showall', 'resource', 'resources', 'resourcepreview', 'original', 'alternativefiles', 'relatedresources',
    'comments', 'contributedby', 'caption', 'author', 'country', 'copyright', 'location', 'files', 'summary',
    'workflow', 'log', 'history', 'archive', 'uploadpreview', 'addfiles', 'browse',
    'replace', 'replacefile', 'downloadoriginal', 'downloadpreview', 'downloadselected', 'addselected',
    'reset', 'searchall', 'save_search', 'clearall', 'viewresults', 'showfilters', 'refine', 'month', 'year',
    'day', 'selectnone', 'hide', 'show', 'contactus', 'mymessages-tooltip', 'myprofile',
    'admin', 'plugins', 'permissions', 'usergroups', 'username', 'newuser', 'newgroup', 'approve', 'reject',
    'managerequestsorders', 'managecontent', 'managethemes', 'user_management', 'edituser', 'usergroup',
    'managefilters', 'fieldtype', 'required', 'newfield', 'order_by', 'enabled', 'disabled',
    'message_recipients', 'new_message', 'message', 'send',
    'createdashtilefreetext', 'specialdashtiles', 'dashtiletitle', 'dashtiletext', 'dashtilelink',
    'savethissearchtodash', 'createnewdashtile',
    'property-query', 'newusergroupname', 'filter_name', 'new_tab_name', 'newsizeid', 'newreportname',
    'download_options',
    'folder', 'file', 'plus', 'pencil', 'trash', 'eye', 'ellipsis', 'chevron-down', 'square-pen', 'x',
];
const RESOURCEBOT_SCREENS = [
    'edit_multiple',
    'collection_sheet', 'collection_edit_previews', 'collection_copy_resources', 'collection_request',
    'share_upload', 'contactsheet_settings',
    'admin_group_permissions', 'admin_group_management_edit', 'admin_filter_edit', 'admin_size_management_edit',
    'admin_content_edit',
    'team_request_edit', 'team_research_edit', 'admin_manage_field_options',
    'collection_set_category', 'geo_search', 'home', 'search', 'search_advanced', 'view', 'preview', 'edit',
    'upload_batch', 'terms', 'share',
    'collection_manage', 'collection_public', 'collection_edit', 'collections_featured', 'collection_share',
    'user_preferences', 'user_profile', 'user_messages', 'team_resource', 'team_user', 'team_plugins',
    'admin_resource_types', 'admin_resource_type_edit', 'admin_resource_type_fields', 'admin_resource_type_field_edit',
    'user_home', 'user_profile_edit', 'watched_searches', 'user_dash_admin', 'team_request', 'team_analytics',
    'team_dash_admin', 'team_user_edit', 'admin_filter_manage', 'admin_content', 'admin_manage_slideshow',
    'admin_download_config', 'admin_size_management', 'admin_report_management', 'manage_external_shares',
    'collection_log', 'collection_email', 'collection_download', 'download', 'resource_email', 'resource_log',
    'user_message', 'admin_report_management_edit', 'dash_tile', 'team_dash_tile_special', 'contribute',
    'requests', 'research_request', 'user_actions', 'user_change_password',
    'change_language', 'team_research', 'api_test', 'tabs', 'check', 'admin_system_log', 'edit_workflow',
    'admin_system_config', 'admin_group_management', 'manage_jobs', 'team_report', 'other',
];
const RESOURCEBOT_ROLES = [
    'heading', 'nav', 'menu', 'dialog', 'breadcrumbs', 'header', 'main', 'section', 'form', 'fieldset', 'row',
    'toolbar', 'group', 'tablist', 'tabpanel', 'search', 'link', 'button', 'menuitem', 'tab', 'summary',
    'option', 'switch',
    'text', 'textarea', 'searchbox', 'select', 'combobox', 'checkbox', 'radio', 'file', 'number', 'date', 'range',
    'submit', 'reset', 'email', 'url', 'control',
];

/**
 * Rebuild the tree from a closed vocabulary. Numeric parent positions must precede children.
 *
 * @param array $data Browser snapshot.
 * @param array $routes Authorised destinations for this request.
 * @param array $caps Current capabilities checked by ResourceSpace.
 * @param array $extensions Enabled, permission-checked plugin guides.
 * @return array Validated context with snapshot-bound IDs and local-only permission inheritance state.
 * @throws InvalidArgumentException On malformed, oversized or mismatched input.
 */
function resourcebot_context(array $data, array $routes, array $caps = [], array $extensions = []): array
{
    $id = $data['id'] ?? '';
    $rows = $data['rows'] ?? null;
    if (
        !is_string($id) || !preg_match('/^[a-f0-9]{16}$/D', $id)
        || !is_array($rows) || !array_is_list($rows) || count($rows) > 4000
        || !is_string($data['current'] ?? '')
        || !in_array($data['screen'] ?? '', RESOURCEBOT_SCREENS, true)
    ) {
        throw new InvalidArgumentException();
    }
    $nodes = [];
    $inherits_permissions = false;
    foreach ($rows as $i => $row) {
        if (!is_array($row) || !array_is_list($row) || count($row) !== 5) {
            throw new InvalidArgumentException();
        }
        [$parent, $role, $label, $flags, $route] = $row;
        if (
            !is_int($parent) || $parent < -1 || $parent >= $i || !in_array($role, RESOURCEBOT_ROLES, true)
            || !is_int($flags) || $flags < 0 || $flags > 15
            || !is_string($label)
            || ($label !== '' && !in_array($label, RESOURCEBOT_LABELS, true)
                && !isset($extensions[$label]['controls'][$label]))
            || !is_string($route) || ($route !== '' && ($role !== 'link' || !isset($routes[$route])))
        ) {
            throw new InvalidArgumentException();
        }
        // Both provider tools and the initial prompt read nodes. Keep form state outside that tree.
        if ($role === 'checkbox' && $label === 'permissions_inherit' && ($flags & 4)) {
            $inherits_permissions = true;
        }
        $nodes[] = array_filter([
            'id' => $id . '-' . $i,
            'parent' => $parent,
            'role' => $role,
            'label' => $label,
            'disabled' => (bool) ($flags & 1),
            'expanded' => (bool) ($flags & 2),
            'active' => $role === 'tab' && ($flags & 4),
            'collapsed' => (bool) ($flags & 8),
            'destination' => $route,
        ], static fn($v) => $v !== '' && $v !== false);
    }
    $actions = $data['actions'] ?? [];
    if (!is_array($actions) || count($actions) > count($nodes)) {
        throw new InvalidArgumentException();
    }
    foreach ($actions as $i => $names) {
        if (
            ($nodes[$i]['role'] ?? '') !== 'select' || !is_array($names)
            || !array_is_list($names) || count($names) > count(RESOURCEBOT_ACTIONS)
        ) {
            throw new InvalidArgumentException();
        }
        foreach ($names as $name) {
            if (!is_string($name) || !isset(RESOURCEBOT_ACTIONS[$name])) {
                throw new InvalidArgumentException();
            }
        }
        $nodes[$i]['actions'] = $names;
    }
    $destinations = [];
    foreach (array_keys($routes) as $key) {
        $destinations[$id . '-r' . count($destinations)] = $key;
    }
    $paths = $data['paths'] ?? [];
    if (!is_array($paths) || count($paths) > count($routes)) {
        throw new InvalidArgumentException();
    }
    $navigation = [];
    foreach ($nodes as $i => $node) {
        if (isset($node['destination']) && !isset($node['disabled'])) {
            $paths[$node['destination']] ??= [$i, []];
        }
    }
    foreach ($paths as $name => $path) {
        if (
            !isset($routes[$name]) || !is_array($path) || !array_is_list($path) || count($path) !== 2
            || !is_int($path[0]) || !isset($nodes[$path[0]]) || isset($nodes[$path[0]]['disabled'])
            || !is_array($path[1]) || !array_is_list($path[1]) || count($path[1]) > 1
            || ($path[1] && !in_array($path[1][0], RESOURCEBOT_LABELS, true))
        ) {
            throw new InvalidArgumentException();
        }
        $first = $nodes[$path[0]];
        if (
            ($first['destination'] ?? '') !== $name
            && !isset($first['collapsed']) && $first['role'] !== 'tab'
        ) {
            throw new InvalidArgumentException();
        }
        $navigation[$name] = [
            'trigger' => !isset($first['destination']),
            'tab' => $first['role'] === 'tab',
            'next' => $first['id'],
            'via' => isset($first['destination'])
                ? [$name]
                : array_merge([$first['label'] ?? $first['role']], $path[1]),
        ];
    }
    return [
        'screen' => $data['screen'],
        'extensions' => $extensions,
        'capabilities' => $caps,
        'routes' => $routes,
        'current' => isset($routes[$data['current'] ?? '']) ? $data['current'] : '',
        'nodes' => $nodes,
        'inherits_permissions' => $inherits_permissions,
        'destinations' => $destinations,
        'navigation' => $navigation,
        'overflow' => ($data['overflow'] ?? false) === true,
    ];
}

/**
 * @param array $context Validated snapshot.
 * @param string $query Topic words.
 * @return array Matching approved destinations and visible controls.
 */
function resourcebot_find(array $context, string $query): array
{
    $terms = preg_split('/[^a-z0-9]+/', strtolower($query), -1, PREG_SPLIT_NO_EMPTY);
    $matches = static function (string $name) use ($terms): bool {
        foreach ($terms as $term) {
            if (str_contains($name, rtrim($term, 's')) && strlen($term) > 2) {
                return true;
            }
        }
        return false;
    };
    return [
        'index' => 3,
        'destinations' => array_filter($context['destinations'], static fn($name) =>
            $matches($name) || ($name === 'profile' && $matches('avatar picture photo bio'))),
        'controls' => array_slice(array_filter(
            $context['nodes'],
            static fn($node) => $matches($node['label'] ?? $node['destination'] ?? '')
        ), 0, 25),
    ];
}

/**
 * @param array $context Validated snapshot.
 * @param string $root Parent ID, or blank for the whole tree.
 * @param int $offset Start within the subtree.
 * @return array Bounded slice with explicit pagination and counts.
 */
function resourcebot_slice(array $context, string $root = '', int $offset = 0): array
{
    $nodes = $context['nodes'];
    if ($root !== '') {
        $keep = [];
        foreach ($nodes as $i => $node) {
            if ($node['id'] === $root || isset($keep[$node['parent']])) {
                $keep[$i] = true;
            }
        }
        $nodes = array_intersect_key($nodes, $keep);
    }
    return [
        'screen' => $context['screen'],
        'guides' => $context['guides'] ?? [],
        'total' => count($nodes),
        'overflow' => $context['overflow'],
        'labels' => array_count_values(array_column($nodes, 'label')),
        'roles' => array_count_values(array_column($nodes, 'role')),
        'offset' => $offset,
        'nodes' => array_slice($nodes, $offset, 60),
    ];
}

/**
 * Add readable display names from the server's field definitions. Never trust DOM text or values.
 *
 * @param array $context Validated screen, updated in place.
 * @param mixed $fields Compact map of visible node positions to metadata field references.
 * @return void
 */
function resourcebot_field_labels(array &$context, mixed $fields): void
{
    global $lang;
    $names = [
        'newfield' => 'admin_resource_type_field_create',
        'newusergroupname' => 'action-title_create_user_group_called',
        'newuser' => 'createuserwithusername',
        'newreportname' => 'action-title_create_report_called',
        'newsizeid' => 'action-title_create_size_with_id',
        'new_tab_name' => 'tabs_create_new',
        'filter_name' => 'filter_create_name',
        'newcollection' => 'createnewcollection',
    ];
    $titles = [];
    if (is_array($fields) && $fields && count($fields) <= 4000) {
        $refs = array_flip(array_filter($fields, 'is_int'));
        foreach (get_resource_type_fields() as $field) {
            $ref = (int) $field['ref'];
            if (isset($refs[$ref]) && metadata_field_view_access($ref)) {
                $titles[$ref] = lang_or_i18n_get_translated($field['title'], 'fieldtitle-');
            }
        }
    } else {
        $fields = [];
    }
    foreach ($context['nodes'] as $i => &$node) {
        if (
            !in_array($node['role'], [
            'group', 'text', 'searchbox', 'textarea', 'file', 'select', 'combobox', 'checkbox',
            'radio', 'number', 'date', 'range', 'email', 'url', 'switch', 'submit',
            ], true)
        ) {
            continue;
        }
        $ref = $fields[$i] ?? null;
        $name = $node['label'] ?? '';
        $label = is_int($ref) ? ($titles[$ref] ?? '') : ($lang[$names[$name] ?? $name] ?? '');
        if (is_string($label) && $label !== '' && mb_strlen($label) <= 100 && !preg_match('/[<>\x00-\x1f]/', $label)) {
            $node['field_label'] = $label;
        }
    }
}
