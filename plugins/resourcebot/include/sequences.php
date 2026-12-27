<?php

declare(strict_types=1);

/*
 * Show me catalogue. A page key resolves through resourcebot_routes() and the current menus.
 * Controls are ordered semantic labels. The values and finish names refer to resourcebot_* language keys.
 * A sequence without a page starts at a control on the current screen.
 */
const RESOURCEBOT_SEQUENCES = [
    'read_messages' => ['page' => 'read_messages', 'finish' => 'read_messages'],
    'send_message' => [
        'page' => 'send_message',
        'controls' => [
            'message_recipients' => 'choose_recipient', 'message' => 'write_message', 'send' => 'send_message',
        ],
        'finish' => 'message_check',
    ],
    'view_api_key' => [
        'page' => 'profile',
        'requires' => 'remoteApi',
        'controls' => ['profile_api_key' => 'reveal_api_key'],
        'finish' => 'protect_api_key',
    ],
    'change_profile_image' => [
        'page' => 'profile',
        'controls' => ['profile_image' => 'pick_image', 'save' => 'save_profile'],
        'finish' => 'check_profile',
    ],
    'edit_profile_bio' => [
        'page' => 'profile',
        'controls' => ['profile_bio' => 'edit_bio', 'save' => 'save_profile'],
        'finish' => 'check_profile',
    ],
    'change_preferences' => ['page' => 'userpreferences', 'finish' => 'preferences'],
    'enable_plugin' => ['page' => 'pluginssetup', 'finish' => 'choose_plugin'],
    'create_metadata_field' => [
        'page' => 'metadatafields',
        'controls' => ['newfield' => 'field_name', 'create' => 'field_create'],
        'finish' => 'field_settings',
    ],
    'create_resource_type' => [
        'page' => 'resourcetypes',
        'controls' => ['admin_resource_type_create' => 'type_name', 'create' => 'type_create'],
        'finish' => 'type_settings',
    ],
    'manage_collections' => ['page' => 'managecollectionslink', 'finish' => 'collections'],
    'create_collection' => [
        'requires' => 'createCollections',
        'page' => 'managecollectionslink',
        'controls' => ['newcollection' => 'collection_name', 'create' => 'collection_create'],
        'finish' => 'collection_settings',
    ],
    'browse_featured_collections' => ['page' => 'featuredcollections', 'finish' => 'browse_featured'],
    'move_featured_collection' => [
        'requires' => 'moveFeaturedCollections',
        'page' => 'featuredcollections',
        'editor' => ['collection_edit', 'themecategory'],
        'controls' => [
            'featured_menus' => 'choose_featured',
            'featured_edit' => 'edit_featured',
            'themecategory' => 'move_featured',
        ],
        'finish' => 'check_move',
    ],
    'create_featured_collection' => [
        'requires' => 'createFeaturedCollections',
        'page' => 'featuredcollections',
        'controls' => [
            'createnewcollection' => 'featured_new',
            'newcollection' => 'featured_name',
            'create' => 'featured_create',
        ],
        'finish' => 'check_featured',
    ],
    'geographic_search' => ['page' => 'geographicsearch', 'finish' => 'geographic'],
    'advanced_search' => ['page' => 'advancedsearch', 'finish' => 'advanced'],
    'search_resources' => [
        'requires' => 'search',
        'controls' => ['simplesearch' => 'search_for', 'search_resources' => 'run_search'],
        'finish' => 'results',
    ],
    'filter_search' => [
        'requires' => 'search',
        'controls' => ['search_filter_panel_toggle' => 'open_filters'],
        'finish' => 'filters',
    ],
    'upload_files' => ['requires' => 'upload', 'controls' => ['upload' => 'open_upload'], 'finish' => 'upload_help'],
    'edit_metadata' => ['controls' => ['editmetadata' => 'open_editor'], 'finish' => 'editor'],
    'share_resource' => [
        'requires' => 'sharingEnabled', 'controls' => ['share' => 'open_share'], 'finish' => 'sharing',
    ],
    'download_resource' => [
        'controls' => ['download_options' => 'download_options'],
        'finish' => 'download_check',
    ],
    'view_comments' => ['controls' => ['comments' => 'open_comments'], 'finish' => 'comments'],
    'collection_bar' => ['controls' => ['collection-bar' => 'open_bar'], 'finish' => 'bar_help'],
    'add_to_collection' => [
        'requires' => 'collections',
        'controls' => ['addtocurrentcollection' => 'add_resource'],
        'finish' => 'check_bar',
    ],
    'remove_from_collection' => [
        'requires' => 'collections',
        'controls' => ['removefromcurrentcollection' => 'remove_resource'],
        'finish' => 'check_bar',
    ],
    'change_password' => ['page' => 'change_password', 'finish' => 'about_change_password'],
    'change_language' => [
        'page' => 'change_language',
        'controls' => ['language' => 'choose_language', 'save' => 'save_language'],
        'finish' => 'about_change_language',
    ],
    'my_contributions' => ['page' => 'my_contributions', 'finish' => 'about_my_contributions'],
    'my_actions' => ['page' => 'my_actions', 'finish' => 'about_my_actions'],
    'create_personal_dash_tile' => [
        'requires' => 'createDash',
        'page' => 'my_dashboard',
        'editor' => ['dash_tile', 'dashtiletitle'],
        'controls' => [
            'createdashtilefreetext' => 'new_tile',
            'dashtiletitle' => 'tile_title',
            'dashtiletext' => 'tile_text',
            'create' => 'create_tile',
        ],
        'finish' => 'view_tile',
    ],
    'create_special_dash_tile' => [
        'requires' => 'createDash',
        'page' => 'manage_dash_tiles',
        'controls' => ['specialdashtiles' => 'special_tiles'],
        'finish' => 'choose_tile',
    ],
    'create_search_dash_tile' => [
        'requires' => 'createDash',
        'controls' => ['savethissearchtodash' => 'search_tile'],
        'finish' => 'tile_details',
    ],
    'create_collection_dash_tile' => [
        'requires' => 'createDash',
        'controls' => ['createnewdashtile' => 'collection_tile'],
        'finish' => 'tile_details',
    ],
    'my_dashboard' => ['page' => 'my_dashboard', 'finish' => 'about_my_dashboard'],
    'my_jobs' => ['page' => 'my_jobs', 'finish' => 'about_my_jobs'],
    'my_shares' => ['page' => 'my_shares', 'finish' => 'about_my_shares'],
    'watched_searches' => ['page' => 'watched_searches', 'finish' => 'about_watched_searches'],
    'public_collections' => ['page' => 'public_collections', 'finish' => 'about_public_collections'],
    'my_requests' => ['page' => 'my_requests', 'finish' => 'about_my_requests'],
    'research_request' => ['page' => 'research_request', 'finish' => 'about_research_request'],
    'manage_resources' => ['page' => 'manage_resources', 'finish' => 'about_manage_resources'],
    'manage_requests' => ['page' => 'manage_requests', 'finish' => 'about_manage_requests'],
    'manage_research' => ['page' => 'manage_research', 'finish' => 'about_manage_research'],
    'manage_users' => ['page' => 'manage_users', 'finish' => 'about_manage_users'],
    'manage_dash_tiles' => ['page' => 'manage_dash_tiles', 'finish' => 'about_manage_dash_tiles'],
    'manage_external_shares' => ['page' => 'manage_external_shares', 'finish' => 'about_manage_external_shares'],
    'analytics' => ['page' => 'analytics', 'finish' => 'about_analytics'],
    'view_reports' => ['page' => 'view_reports', 'finish' => 'about_view_reports'],
    'metadatafields' => ['page' => 'metadatafields', 'finish' => 'about_metadatafields'],
    'resourcetypes' => ['page' => 'resourcetypes', 'finish' => 'about_resourcetypes'],
    'manage_filters' => ['page' => 'manage_filters', 'finish' => 'about_manage_filters'],
    'manage_reports' => ['page' => 'manage_reports', 'finish' => 'about_manage_reports'],
    'manage_sizes' => ['page' => 'manage_sizes', 'finish' => 'about_manage_sizes'],
    'manage_content' => ['page' => 'manage_content', 'finish' => 'about_manage_content'],
    'slideshow' => ['page' => 'slideshow', 'finish' => 'about_slideshow'],
    'manage_jobs' => ['page' => 'manage_jobs', 'finish' => 'about_manage_jobs'],
    'export_data' => ['page' => 'export_data', 'finish' => 'about_export_data'],
    'api_test' => ['page' => 'api_test', 'finish' => 'about_api_test'],
    'metadata_tabs' => ['page' => 'metadata_tabs', 'finish' => 'about_metadata_tabs'],
    'installation_check' => ['page' => 'installation_check', 'finish' => 'about_installation_check'],
    'system_log' => ['page' => 'system_log', 'finish' => 'about_system_log'],
    'workflow' => ['page' => 'workflow', 'finish' => 'about_workflow'],
    'create_user' => [
        'page' => 'manage_users',
        'controls' => ['newuser' => 'name_user', 'create' => 'confirm_create'],
        'finish' => 'check_user',
    ],
    'create_user_group' => [
        'page' => 'user_groups',
        'controls' => ['newusergroupname' => 'name_user_group', 'create' => 'confirm_create'],
        'finish' => 'check_user_group',
    ],
    'create_filter' => [
        'page' => 'manage_filters',
        'controls' => ['filter_name' => 'name_filter', 'create' => 'confirm_create'],
        'finish' => 'check_filter',
    ],
    'create_report' => [
        'requires' => 'editReports',
        'page' => 'manage_reports',
        'editor' => ['admin_report_management_edit', 'property-query'],
        'controls' => [
            'newreportname' => 'name_report',
            'create' => 'confirm_create',
            'property-query' => 'enter_query',
            'save' => 'save_report',
        ],
        'finish' => 'check_report',
    ],
    'create_download_size' => [
        'page' => 'manage_sizes',
        'controls' => ['newsizeid' => 'name_download_size', 'create' => 'confirm_create'],
        'finish' => 'check_download_size',
    ],
    'create_metadata_tab' => [
        'page' => 'metadata_tabs',
        'controls' => ['new_tab_name' => 'name_metadata_tab', 'create' => 'confirm_create'],
        'finish' => 'check_metadata_tab',
    ],
];

// Wait for the user to choose any accessible record. The key is the editor or details screen.
// Each group specifies the directory, the chat instruction while choosing and the steps after selection.
const RESOURCEBOT_RECORDS = [
    'team_user_edit' => ['manage_users', 'pick_user', [
        'change_user_group' => ['usergroup' => 'assign_group', 'save' => 'save_account'],
        'approve_or_disable_user' => ['approved' => 'set_approval', 'save' => 'save_account'],
        'change_user_expiry' => ['account_expires' => 'account_expiry', 'save' => 'save_account'],
        'change_user_email' => ['email' => 'account_email', 'save' => 'save_account'],
        'change_user_full_name' => ['fullname' => 'account_name', 'save' => 'save_account'],
        'change_username' => ['username' => 'account_username', 'save' => 'save_account'],
        'user_search_filter' => ['search_filter_o_id' => 'account_filter', 'save' => 'save_account'],
    ]],
    'collection_edit' => ['managecollectionslink', 'pick_collection', [
        'rename_collection' => ['name' => 'rename_collection', 'save' => 'save_collection'],
        'edit_collection_description' => ['description' => 'describe_collection', 'save' => 'save_collection'],
        'edit_collection_keywords' => ['keywords' => 'collection_keywords', 'save' => 'save_collection'],
        'change_collection_visibility' => ['public' => 'public_collection'],
    ]],
    'admin_group_management_edit' => ['user_groups', 'pick_group', [
        'edit_group_permissions' => ['launchpermissionsmanager' => 'group_permissions'],
        'change_group_parent' => ['parent' => 'group_parent', 'save' => 'save_group'],
        'group_search_filter' => ['search_filter_id' => 'group_search', 'save' => 'save_group'],
        'group_edit_filter' => ['edit_filter_id' => 'group_edit', 'save' => 'save_group'],
        'group_download_limit' => ['download_limit' => 'group_limit', 'save' => 'save_group'],
        'rename_user_group' => ['name' => 'rename_group', 'save' => 'save_group'],
    ]],
    'admin_report_management_edit' => ['manage_reports', 'pick_report', [
        'edit_report_query' => ['property-query' => 'enter_query', 'save' => 'save_report'],
    ]],
    'admin_resource_type_edit' => ['resourcetypes', 'pick_type', [
        'rename_resource_type' => ['name' => 'rename_type', 'save' => 'save_changes'],
        'allowed_file_extensions' => ['allowed_extensions' => 'extensions', 'save' => 'save_changes'],
    ]],
    'admin_resource_type_field_edit' => ['metadatafields', 'pick_field', [
        'manage_field_options' => ['manage_field_options' => 'field_options'],
    ]],
    'admin_filter_edit' => ['manage_filters', 'pick_filter', [
        'rename_filter' => ['filter_name' => 'name_filter', 'save' => 'save_changes'],
        'change_filter_condition' => ['filter_condition' => 'filter_condition', 'save' => 'save_changes'],
        'add_filter_rule' => ['ruleadd' => 'add_filter_rule'],
    ]],
    'admin_size_management_edit' => ['manage_sizes', 'pick_size', [
        'edit_download_size' => ['width' => 'size_width', 'height' => 'size_height', 'save' => 'save_changes'],
    ]],
    'admin_content_edit' => ['manage_content', 'pick_content', [
        'edit_site_text' => ['text' => 'edit_text'],
    ]],
    'team_request_edit' => ['manage_requests', 'pick_request', [
        'assign_request' => ['assigned_to' => 'request_assignee', 'save' => 'save_changes'],
    ]],
    'team_research_edit' => ['manage_research', 'pick_request', [
        'assign_research_request' => ['assigned_to' => 'request_assignee', 'save' => 'save_changes'],
    ]],
    'dash_tile' => ['my_dashboard', 'pick_tile', [
        'edit_dash_tile_title' => ['dashtiletitle' => 'tile_title', 'create' => 'save_changes'],
    ]],
];

// Start from a resource chosen by the user. Each successive control must exist on that resource.
const RESOURCEBOT_RESOURCE_TASKS = [
    'view_resource_files' => ['files_help', 'search', ['tab_files']],
    'manage_alternative_files' => ['alternatives_help', 'editResources', ['tab_files', 'manage_alternatives']],
    'upload_alternative_file' => [
        'alternative_help', 'editResources', ['tab_files', 'manage_alternatives', 'upload_alternative'],
    ],
    'view_resource_relations' => ['relations_help', 'search', ['tab_relations']],
    'create_related_resource' => ['related_help', 'upload', ['tab_relations', 'create_related']],
    'view_resource_log' => ['log_help', 'resourceLog', ['tab_log']],
    'view_resource_analytics' => ['analytics_help', 'resourceAnalytics', ['tab_analytics']],
    'change_resource_workflow_state' => ['state_help', 'workflowActions', ['tab_workflow', 'workflow_apply']],
    'lock_resource' => ['lock_help', 'lockResources', ['resource_lock']],
    'unlock_resource' => ['unlock_help', 'search', ['resource_unlock']],
    'rate_resource' => ['rating_help', 'rating', ['resource_rating']],
    'add_comment' => ['comment_help', 'comments', ['comments', 'comment_body', 'post_comment']],
    'edit_image' => ['image_help', 'search', ['resource_editor']],
    'zoom_image' => ['zoom_help', 'search', ['resource_zoom']],
    'replace_resource_file' => ['replace_help', 'upload', ['resource_replace']],
    'upload_resource_preview' => ['preview_help', 'editResources', ['resource_upload']],
    'annotate_resource' => ['annotation_help', 'search', ['resource_annotations']],
];

// Action label, arrival advice, broad capability and destination after choosing a row's Actions menu.
// Never assume the collection bar or a temporary selection refers to the collection the user wants.
const RESOURCEBOT_COLLECTION_ACTIONS = [
    'share_collection' => ['share', 'sharing', 'shareCollections', 'collection_share'],
    'share_upload' => ['action-share-upload-link', 'share_upload', 'shareUploads', 'share_upload'],
    'edit_collection' => ['editcollection', 'collection_settings', 'collections', 'collection_edit'],
    'edit_all_in_collection' => ['edit_all_resources', 'edit_batch', 'editResources', 'edit_multiple'],
    'edit_collection_as_sheet' => ['edit_as_sheet', 'edit_sheet', 'editResources', 'collection_sheet'],
    'download_collection' => ['action-download', 'download_group', 'collectionDownload', 'collection_download'],
    'contact_sheet' => ['contactsheet', 'contact_sheet', 'contactSheet', 'contactsheet_settings'],
    'collection_log' => ['action-log', 'collection_log', 'collections', 'collection_log'],
    'request_all' => ['requestall', 'request_all', 'request', 'collection_request'],
    'upload_collection' => ['action-upload-to-collection', 'upload_help', 'upload', 'upload_batch'],
    'copy_collection' => ['copyfromcollection', 'copy_resources', 'copyCollection', 'collection_copy_resources'],
    'edit_previews' => ['editcollectionresources', 'edit_previews', 'editResources', 'collection_edit_previews'],
    'collection_set_category' => [
        'collection_set_theme_category', 'publish_collection', 'moveFeaturedCollections', 'collection_set_category',
    ],
];

// render_actions() builds these options after checking permissions for the current collection or search.
const RESOURCEBOT_ACTIONS = RESOURCEBOT_COLLECTION_ACTIONS + [
    'save_search_to_collection' => ['savethissearchtocollection', 'check_bar'],
    'save_search_smart_collection' => ['savesearchassmartcollection', 'smart_collection'],
    'save_search_items_to_collection' => ['savesearchitemstocollection', 'check_bar'],
    'search_items_disk_usage' => ['searchitemsdiskusage', 'disk_usage'],
    'editsearchresults' => ['edit_all_resources', 'edit_batch'],
    'csv_export_results_metadata' => ['csvExportResultsMetadata', 'export_csv'],
    'run_report_on_search_results' => ['run_report_on_search_results', 'about_view_reports'],
    'view_all_resources_in_collection' => ['view_all_resources', 'results'],
];

// Use the same names as the live menus when giving the instruction for the final link.
const RESOURCEBOT_PAGE_LABELS = [
    'change_password' => 'password',
    'change_language' => 'languageselection',
    'my_contributions' => 'user_menu_contributions',
    'my_actions' => 'user_menu_actions',
    'my_dashboard' => 'user_menu_dashboard_tiles',
    'my_jobs' => 'my_jobs',
    'my_shares' => 'user_menu_shares',
    'watched_searches' => 'user_menu_watched_searches',
    'public_collections' => 'publiccollections',
    'my_requests' => 'myrequests',
    'research_request' => 'researchrequest',
    'manage_resources' => 'manageresources',
    'manage_requests' => 'managerequestsorders',
    'manage_research' => 'manageresearchrequests',
    'manage_users' => 'manageusers',
    'manage_dash_tiles' => 'manage_dash_tiles',
    'manage_external_shares' => 'manage_external_shares',
    'analytics' => 'rse_analytics',
    'view_reports' => 'viewreports',
    'user_groups' => 'page-title_user_group_management',
    'metadatafields' => 'admin_resource_type_fields',
    'resourcetypes' => 'resource_types_manage',
    'manage_filters' => 'filter_manage',
    'manage_reports' => 'page-title_report_management',
    'manage_sizes' => 'page-title_size_management',
    'manage_content' => 'managecontent',
    'slideshow' => 'manage_slideshow',
    'manage_jobs' => 'manage_jobs',
    'export_data' => 'exportdata',
    'api_test' => 'api-test-tool',
    'metadata_tabs' => 'system_tabs',
    'installation_check' => 'installationcheck',
    'system_log' => 'systemlog',
    'workflow' => 'rse_workflow_manage_workflow',
];

/**
 * @param array $context Authorised navigation for this user.
 * @return array Local catalogue plus the installed settings categories and registered plugin paths.
 */
function resourcebot_sequences(array $context): array
{
    $sequences = RESOURCEBOT_SEQUENCES + ($context['extensions'] ?? []);
    foreach (RESOURCEBOT_RECORDS as $screen => [$page, $choose, $operations]) {
        foreach ($operations as $id => $controls) {
            $sequences[$id] = [
                'page' => $page, 'choice' => [$screen, $choose], 'controls' => $controls,
                'row' => $screen === 'collection_edit' ? 'edit_collection' : null,
                'finish' => match ($id) {
                    'edit_group_permissions' => 'review_permissions',
                    'manage_field_options' => 'review_options',
                    'add_filter_rule' => 'review_rule',
                    'edit_site_text' => 'review_text',
                    default => 'check_changes',
                },
            ];
        }
    }
    foreach (
        ['edit_metadata', 'download_resource', 'share_resource', 'view_comments',
        'add_to_collection', 'remove_from_collection'] as $id
    ) {
        $sequences[$id]['choice'] = ['view', 'pick_resource'];
    }
    foreach (RESOURCEBOT_RESOURCE_TASKS as $id => [$finish, $requires, $controls]) {
        $sequences[$id] = [
            'choice' => ['view', 'pick_resource'], 'requires' => $requires,
            'controls' => array_combine($controls, $controls), 'finish' => $finish,
        ];
    }
    foreach (RESOURCEBOT_ACTIONS as $action => [$label, $finish]) {
        if (in_array($action, ['editsearchresults', 'edit_all_in_collection'], true)) {
            continue;
        }
        $sequences[$action] = ['controls' => [$action => 'choose_action'], 'label' => $label, 'finish' => $finish];
        if (isset(RESOURCEBOT_COLLECTION_ACTIONS[$action])) {
            $sequences[$action] += [
                'page' => 'managecollectionslink', 'row' => $action,
                'choice' => [RESOURCEBOT_COLLECTION_ACTIONS[$action][3], 'pick_action_collection'],
                'requires' => RESOURCEBOT_COLLECTION_ACTIONS[$action][2],
            ];
            $sequences[$action]['controls'][$action] = 'collection_action';
        }
    }
    foreach (['email_collection' => 'emailSharing', 'create_collection_link' => 'externalLinks'] as $name => $cap) {
        if (!empty($context['capabilities'][$cap])) {
            $sequences[$name] = $sequences['share_collection'];
        }
    }
    if (!empty($context['capabilities']['editResources']) && !empty($context['capabilities']['search'])) {
        $sequences['batch_edit'] = [
            'controls' => [
                'simplesearch' => 'batch_search', 'editsearchresults' => 'batch_all',
                'edit_selected' => 'batch_selected', 'batch_mode' => 'batch_mode', 'batch_save' => 'batch_save',
            ],
            'finish' => 'batch_check',
        ];
        if (!empty($context['capabilities']['collections'])) {
            $sequences['batch_edit_collection'] = [
                'page' => 'managecollectionslink', 'row' => 'edit_all_in_collection',
                'choice' => ['edit_multiple', 'pick_action_collection'], 'label' => 'edit_all_resources',
                'controls' => [
                    'edit_all_in_collection' => 'batch_collection', 'batch_mode' => 'batch_mode',
                    'batch_save' => 'batch_save',
                ],
                'finish' => 'batch_check',
            ];
        }
    }
    foreach ($context['routes'] as $name => $route) {
        if (str_starts_with($name, 'configure_') || str_starts_with($name, 'preferences_')) {
            [$type, $label] = explode('_', $name, 2);
            $sequences[$name] = [
                'page' => $name,
                'label' => $label,
                'finish' => $type === 'configure' ? 'configure' : 'personalise',
            ];
        }
    }
    return $sequences;
}

/**
 * @param array $nodes Validated nodes for one screen.
 * @param string $label Semantic control to highlight.
 * @return array|null One unambiguous, operable target. Never guess between multiple assets.
 */
function resourcebot_control(array $nodes, string $label): ?array
{
    $match = null;
    $action = isset(RESOURCEBOT_ACTIONS[$label]);
    foreach ($nodes as $node) {
        $matches = $action ? in_array($label, $node['actions'] ?? [], true) : ($node['label'] ?? '') === $label;
        if (isset($node['disabled']) || !$matches) {
            continue;
        }
        $roles = $action ? ['select'] : match ($label) {
            'collection_email_link', 'collection_url_link' => ['link'],
            'share_access', 'share_expiry' => ['select'],
            'share_generate', 'collection_send' => ['submit'],
            'collection_recipients' => ['text', 'textarea'],
            'collection_message' => ['textarea'],
            'resource_rating' => ['group'],
            'comment_body' => ['textarea'],
            'post_comment' => ['submit'],
            'edit_selected' => ['button'],
            'batch_mode' => ['select'],
            'batch_save' => ['submit'],
            'profile_image' => ['file'],
            'usergroup', 'approved', 'search_filter_o_id', 'parent', 'search_filter_id', 'edit_filter_id',
            'public', 'filter_condition', 'assigned_to', 'report' => ['select'],
            'account_expires', 'email', 'fullname', 'username', 'name', 'allowed_extensions',
            'width', 'height' => ['text', 'email', 'number', 'date'],
            'download_limit' => ['number'],
            'description', 'keywords', 'text' => ['textarea'],
            'profile_api_key', 'launchpermissionsmanager', 'ruleadd' => ['button'],
            'manage_field_options' => ['link'],
            'dashtiletitle' => ['text'],
            'dashtiletext' => ['textarea'],
            'featured_menus' => ['group', 'button'],
            'featured_edit' => ['menuitem'],
            'themecategory', 'language', 'createnewdashtile', 'savethissearchtodash' => ['select'],
            'message_recipients' => ['text'],
            'message', 'profile_bio', 'property-query' => ['textarea'],
            'simplesearch' => ['searchbox'],
            'newfield', 'newcollection', 'admin_resource_type_create', 'newuser', 'newusergroupname',
            'filter_name', 'newsizeid', 'newreportname', 'new_tab_name' => ['text'],
            'collection-bar' => ['button', 'control'],
            'send', 'save', 'create' => ['submit'],
            'upload', 'createnewcollection' => ['link'],
            default => ['link', 'button', 'menuitem'],
        };
        if (!in_array($node['role'], $roles, true)) {
            continue;
        }
        if ($match !== null) {
            return null;
        }
        $match = $node;
    }
    return $match;
}

/**
 * Follow the actual scope chosen by the user. Selecting individual results replaces the Actions menu.
 *
 * @param array $context Validated screen and enabled actions.
 * @param array $sequence Permission-filtered batch guide.
 * @param array $previous Last issued step, if any.
 * @param string $interaction Observed browser event.
 * @return array|null Next step, completion or null if the required action is unavailable.
 */
function resourcebot_batch_step(array $context, array $sequence, array $previous, string $interaction): ?array
{
    $nodes = $context['nodes'];
    $controls = $sequence['controls'];
    $last = array_keys($controls)[$previous['index'] ?? -1] ?? '';
    $transition = 'screen';
    if ($last === 'batch_save' && $interaction === 'submit' && $context['screen'] !== 'edit_multiple') {
        return ['message' => $sequence['finish']];
    }
    if ($context['screen'] === 'edit_multiple') {
        if ($last === 'batch_save' || ($last === 'batch_mode' && $interaction === 'input')) {
            $label = 'batch_save';
        } elseif (resourcebot_control($nodes, 'batch_mode')) {
            $label = 'batch_mode';
            $transition = 'input';
        } else {
            return ['message' => 'pick_batch_field', 'step' => ['transition' => 'choose', 'until' => 'batch_mode']];
        }
    } elseif ($context['screen'] === 'search') {
        if (isset($controls['edit_selected']) && resourcebot_control($nodes, 'edit_selected')) {
            $label = 'edit_selected';
        } elseif (resourcebot_control($nodes, 'edit_all_in_collection')) {
            $label = 'edit_all_in_collection';
            $controls[$label] = 'batch_collection';
        } elseif (isset($controls['editsearchresults']) && resourcebot_control($nodes, 'editsearchresults')) {
            $label = 'editsearchresults';
        } elseif (isset($controls['edit_selected'])) {
            return ['message' => 'pick_batch_items', 'step' => ['transition' => 'choose', 'until' => 'edit_selected']];
        } else {
            return null;
        }
    } else {
        $label = 'simplesearch';
    }
    $node = resourcebot_control($nodes, $label);
    if (!$node || !isset($controls[$label])) {
        return null;
    }
    return [
        'message' => $controls[$label],
        'step' => [
            'target_id' => $node['id'], 'index' => array_search($label, array_keys($controls), true),
            'transition' => $transition,
        ] + (isset(RESOURCEBOT_ACTIONS[$label]) ? ['action' => $label] : []),
    ];
}

/**
 * Follow the sharing method actually chosen. Both branches may be disabled independently.
 *
 * @param string $id Guide ID, including the optional specific email or link goal.
 * @param array $context Validated screen after opening Share.
 * @param array $previous Last issued step, if any.
 * @param string $interaction Observed browser event.
 * @return array|null Next instruction, or null if sharing is blocked.
 */
function resourcebot_collection_share_step(string $id, array $context, array $previous, string $interaction): ?array
{
    $nodes = $context['nodes'];
    $last = $previous['sharing'] ?? '';
    if ($interaction === 'submit' && $last !== '') {
        return ['message' => 'share_check'];
    }
    if (resourcebot_control($nodes, 'collection_send')) {
        $steps = ['collection_message', 'collection_recipients', 'collection_send'];
    } elseif (resourcebot_control($nodes, 'share_generate')) {
        $steps = ['share_access', 'share_expiry', 'share_generate'];
    } else {
        $email = resourcebot_control($nodes, 'collection_email_link');
        $link = resourcebot_control($nodes, 'collection_url_link');
        if ($id === 'share_collection' && $link && $email) {
            return [
                'message' => 'choose_share_method',
                'step' => ['transition' => 'choose', 'until' => 'share_method'],
            ];
        }
        if (($id === 'email_collection' && !$email) || ($id === 'create_collection_link' && !$link)) {
            return null;
        }
        $steps = [$link && $id !== 'email_collection' ? 'collection_url_link' : 'collection_email_link'];
    }
    $index = array_search($last, $steps, true);
    $start = $index === false ? 0 : $index + (int) ($interaction === 'input');
    foreach (array_slice($steps, $start) as $label) {
        $node = resourcebot_control($nodes, $label);
        if ($node) {
            return [
                'message' => $label,
                'step' => [
                    'target_id' => $node['id'], 'sharing' => $label,
                    'transition' => in_array($node['role'], ['submit', 'link'], true) ? 'screen' : 'input',
                ],
            ];
        }
    }
    return null;
}

/**
 * Resolve one locally authored step. A changed route is re-evaluated from the fresh screen,
 * including any intervening menu, tab or open modal. No form values or URLs are needed.
 *
 * @param string $id Catalogue ID chosen by the assistant and signed into the conversation.
 * @param array $context Validated snapshot and permission-filtered page index.
 * @param array $previous Last step issued for this guide, or empty on first use.
 * @param string $interaction Event observed on the target.
 * @return array|null Next step or final explanation. Null requests fresh answer-only help.
 */
function resourcebot_next(string $id, array $context, array $previous = [], string $interaction = ''): ?array
{
    $sequence = ($context['sequences'] ?? resourcebot_sequences($context))[$id] ?? null;
    if (!$sequence || (isset($sequence['requires']) && empty($context['capabilities'][$sequence['requires']]))) {
        return null;
    }
    $page = $sequence['page'] ?? '';
    $routes = $context['routes'];
    if ($page !== '' && !isset($routes[$page])) {
        return null;
    }

    [$until, $message] = $sequence['choice'] ?? ['', ''];
    $selected = $until !== '' && $context['screen'] === $until;
    if (
        ($id === 'edit_report_query' && empty($context['capabilities']['editReports']))
        || ($until === 'view' && !$selected && !isset($previous['index']) && (
            empty($context['capabilities']['search'])
            || ($id === 'edit_metadata' && empty($context['capabilities']['editResources']))
            || ($id === 'view_comments' && empty($context['capabilities']['comments']))
        ))
    ) {
        return null;
    }
    $controls = $sequence['controls'] ?? [];
    $row = $sequence['row'] ?? '';
    if (
        $row === 'share_collection'
        && ($selected || $context['screen'] === 'collection_email'
            || (isset($previous['sharing']) && $interaction === 'submit'))
    ) {
        return resourcebot_collection_share_step($id, $context, $previous, $interaction);
    }
    if ($id === 'batch_edit' || ($id === 'batch_edit_collection' && ($selected || isset($previous['index'])))) {
        return resourcebot_batch_step($context, $sequence, $previous, $interaction);
    }
    if (
        $row !== '' && isset(RESOURCEBOT_COLLECTION_ACTIONS[$id]) && ($selected
        || ($row === 'upload_collection' && $context['screen'] === 'edit')
        || ($row === 'download_collection' && $context['screen'] === 'terms'))
    ) {
        return ['message' => $sequence['finish']];
    }
    $labels = array_keys($controls);
    $index = $previous['index'] ?? 0;
    if (($controls['simplesearch'] ?? '') === 'search_first') {
        $index = $context['screen'] === 'search' ? 1 : 0;
        if ($index === 0) {
            $search = resourcebot_control($context['nodes'], 'simplesearch');
            return $search ? [
                'message' => 'search_first',
                'step' => ['target_id' => $search['id'], 'transition' => 'screen'],
            ] : null;
        }
    }
    $editor = isset($sequence['editor']) && $sequence['editor'][0] === $context['screen'];
    if ($editor && ($previous['screen'] ?? '') !== $context['screen']) {
        // The user may have submitted the first form with Enter, skipping its Create button.
        $index = array_search($sequence['editor'][1], $labels, true);
    } elseif (isset($previous['index'])) {
        if (!isset($labels[$index])) {
            return null;
        }
        // Pressing Enter can submit a form before the user reaches the highlighted submit button.
        if (
            $interaction === 'submit'
            && ($previous['screen'] !== $context['screen']
                || ($id === 'search_resources' && $context['screen'] === 'search'))
        ) {
            return ['message' => $sequence['finish']];
        }
        $done = match ($previous['transition']) {
            'input' => $interaction === 'input',
            'manual' => in_array($interaction, ['activate', 'submit'], true),
            default => $interaction === 'activate' && ($previous['screen'] !== $context['screen']
                || !resourcebot_control($context['nodes'], $labels[$index])),
        };
        if ($done && ++$index >= count($labels)) {
            return ['message' => $sequence['finish']];
        }
    }
    // For section and plugin pages even the filename can be ambiguous. Match the full local route.
    $here = $context['current'] === $page
        || ($page !== '' && !str_contains($routes[$page], '?') && !str_starts_with($page, 'plugin_')
            && $context['screen'] === basename($routes[$page], '.php'));
    if ($until !== '' && !$selected && !isset($previous['index']) && ($page === '' || $here)) {
        return [
            'message' => $message,
            'step' => ['transition' => 'choose', 'until' => $until] + ($row !== '' ? ['rowAction' => $row] : []),
        ];
    }
    if ($page !== '' && !$here && !$editor && !$selected) {
        if (isset($previous['index'])) {
            return null;
        }
        $destination = $page;
        if (str_starts_with($page, 'preferences_') && !isset($context['navigation'][$page])) {
            $destination = 'userpreferences';
        }
        $path = $context['navigation'][$destination] ?? null;
        if (!$path) {
            return null;
        }
        $next = $path['via'][0];
        $message = 'go_' . $destination;
        if ($path['trigger']) {
            $message = match ($next) {
                'search_filter_panel_toggle' => 'open_filters',
                'teamcentre' => $path['tab'] ? 'go_admin_tab' : 'go_teamcentre',
                'mymessages', 'myaccount', 'systemconfig', 'systemsetup' => 'go_' . $next,
                default => 'go_menu',
            };
        }
        return [
            'message' => $message,
            'step' => ['target_id' => $path['next'], 'destination' => $destination, 'transition' => 'screen'],
        ];
    }
    if (!$controls) {
        return ['message' => $sequence['finish']];
    }
    // A modal can already be open when Show me starts, or can close while the guide is running.
    if ($id === 'create_featured_collection') {
        $index = resourcebot_control($context['nodes'], 'newcollection') ? max(1, $index) : 0;
    }
    if ($id === 'move_featured_collection') {
        // Several tiles can be editable. Wait for the user's choice, then use only the open menu.
        $index = match (true) {
            resourcebot_control($context['nodes'], 'themecategory') !== null => 2,
            resourcebot_control($context['nodes'], 'featured_edit') !== null => 1,
            default => 0,
        };
    }
    if ($until === 'view' && !isset($previous['index'])) {
        // A tab, overlay or image tool rail can already be open at the start of a guide.
        foreach (array_reverse($labels, true) as $position => $control) {
            if (resourcebot_control($context['nodes'], $control)) {
                $index = $position;
                break;
            }
        }
        if ($id === 'add_comment' && resourcebot_control($context['nodes'], 'comment_body')) {
            $index = 1;
        }
    }
    $label = $labels[$index] ?? '';
    $node = resourcebot_control($context['nodes'], $label);
    if ($label === 'launchpermissionsmanager' && !$node && $context['inherits_permissions']) {
        return ['message' => 'inherited'];
    }
    if ($label === 'workflow_apply' && !$node) {
        return ['message' => 'choose_state', 'step' => ['transition' => 'choose', 'until' => 'workflow_apply']];
    }
    if (!$node || ($label === 'search_filter_panel_toggle' && isset($node['expanded']))) {
        return null;
    }
    $transition = match ($node['role']) {
        'text', 'searchbox', 'file', 'textarea', 'select' => 'input',
        'submit' => 'manual',
        default => in_array($label, [
            'createnewcollection', 'upload', 'editmetadata', 'createdashtilefreetext', 'specialdashtiles',
            'featured_menus', 'featured_edit',
        ], true) ? 'screen' : 'manual',
    };
    return [
        'message' => $controls[$label],
        'step' => ['target_id' => $node['id'], 'index' => $index, 'transition' => $transition]
            + (isset(RESOURCEBOT_ACTIONS[$label]) ? ['action' => $label] : []),
    ];
}

/**
 * Identify common setup requests which have an unambiguous local destination.
 * The same section guide serves all its fields. No extra steps are defined per field.
 *
 * @param string $question Current request only.
 * @return array{string,string}|null Section guide ID and caption key, or null for ordinary guide selection.
 */
function resourcebot_setting_target(string $question): ?array
{
    $ui = 'configure_userpreference_user_interface';
    if (
        preg_match('/\bcookies?\b/i', $question)
        && preg_match('/\b(notice|consent|banner|warning|message|accept|show)\b/i', $question)
    ) {
        return [$ui, 'systemconfig_switch_cookies_notification'];
    }
    if (preg_match('/\bfavicon\b/i', $question)) {
        return [$ui, 'systemconfig_header_favicon_label'];
    }
    if (
        preg_match('/\blogo\b/i', $question)
        && preg_match('/\b(top|site|application|header|change|replace|our|dark|light)\b/i', $question)
        && !preg_match('/\b(group|profile|contact sheet|watermark|download|find|search)\b/i', $question)
    ) {
        return [$ui, preg_match('/\bdark\b/i', $question)
            ? 'systemconfig_linkedheaderimgsrc_dark_label' : 'systemconfig_linkedheaderimgsrc_label'];
    }
    if (
        preg_match('/\b(?:dark|light)[ -](?:mode|theme)\b/i', $question)
        && !preg_match('/\b(logo|everyone|site|all users|system)\b/i', $question)
    ) {
        return ['preferences_userpreference_user_interface', 'user_pref_appearance'];
    }
    if (
        preg_match('/\bslide ?show\b/i', $question)
        && preg_match('/\b(slow|speed|delay|interval|seconds)\b/i', $question)
    ) {
        return [$ui, 'systemconfig_slideshow_photo_delay'];
    }
    return null;
}

/**
 * @param array $context Validated snapshot with capabilities and authorised routes.
 * @param string $question Latest question, used to rule out conflicting operations.
 * @return array<string,array> Reachable guide IDs and ordered semantic paths for the model.
 */
function resourcebot_catalogue(array $context, string $question = ''): array
{
    $guides = [];
    $setting = resourcebot_setting_target($question);
    $personal_key = preg_match('/\bapi[ -]?key\b/i', $question)
        && !preg_match('/\b(openai|resourcebot|plugin|provider|third.party|another user|someone else)\b/i', $question);
    $permissions = preg_match('/\b(?:user )?groups?\b/i', $question)
        && preg_match('/\bpermissions?\b/i', $question) && !preg_match('/\b(create|new)\b/i', $question);
    $install = preg_match('/\bplug-?ins?\b/i', $question)
        && preg_match('/\b(install|enable|activate|disable|uninstall|configure|manage)\b/i', $question);
    // An explicit operation on an existing item must not lead to a creation form.
    $existing = preg_match(
        '/\b(move|moving|rearrange|relocate|reparent|rename|delete|edit|existing|reorder)\b/i',
        $question
    )
        && !preg_match('/\b(create|creating|make|build)\b/i', $question);
    $move = preg_match('/\bfeatured collections?\b/i', $question)
        && preg_match('/\b(move|moving|relocate|reparent|change (?:its |the )?category)\b/i', $question);
    $share_collection = preg_match('/\bcollections?\b/i', $question)
        && preg_match('/\b(shar(?:e|ing)|e-?mail|link|url)\b/i', $question);
    $context['sequences'] = resourcebot_sequences($context);
    foreach ($context['sequences'] as $id => $sequence) {
        if (
            ($setting !== null && $id !== $setting[0])
            || ($personal_key && $id !== 'view_api_key')
            || ($permissions && $id !== 'edit_group_permissions')
            || ($install && ($sequence['page'] ?? '') !== 'pluginssetup')
            || (preg_match('/\bcookies?\b/i', $question) && str_starts_with($id, 'plugin_consentmanager_'))
            || ($existing && str_starts_with($id, 'create_') && $id !== 'create_collection_link')
            || ($move && $id !== 'move_featured_collection')
            || ($share_collection && $id === 'share_resource')
            || ($id === 'filter_search' && preg_match('/\badvanced search\b/i', $question))
        ) {
            continue;
        }
        $first = resourcebot_next($id, $context);
        if (!isset($first['step']) && !in_array($first['message'] ?? '', ['configure', 'personalise'], true)) {
            continue;
        }
        $page = $sequence['page'] ?? '';
        $path = [];
        if ($page !== '') {
            $path = $context['navigation'][$page]['via'] ?? [];
            if (str_starts_with($page, 'preferences_') && !$path) {
                $path = $context['navigation']['userpreferences']['via'] ?? [];
                $path[] = 'userpreferences';
            }
            if (end($path) !== $page) {
                $path[] = $page;
            }
        }
        if (isset($first['step']['index'])) {
            $guides[$id] = array_slice(array_keys($sequence['controls']), $first['step']['index']);
            continue;
        }
        if (isset($sequence['choice'])) {
            $path[] = $sequence['choice'][1];
        }
        $guides[$id] = array_merge($path, array_keys($sequence['controls'] ?? []));
    }
    return $guides;
}

/**
 * @param array $local Locally resolved guide step.
 * @param array $context Current validated context.
 * @param string $id Guide ID from the signed conversation.
 * @return string Localised instruction, never supplied by the model.
 */
function resourcebot_instruction(array $local, array $context, string $id): string
{
    global $lang;
    $sequence = resourcebot_sequences($context)[$id];
    if (isset($context['extensions'][$id]) && !isset($local['step'])) {
        return $lang[$sequence['finish']];
    }
    $label = $sequence['label'] ?? RESOURCEBOT_PAGE_LABELS[$sequence['page'] ?? ''] ?? '';
    $text = $lang['resourcebot_' . $local['message']] ?? $lang['resourcebot_select_page'];
    return str_replace('%page', $lang[$label] ?? '', $text);
}
