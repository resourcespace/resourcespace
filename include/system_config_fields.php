<?php

// Build one section in the authenticated System Configuration page context.
if (!isset($section, $section_url, $system_wide_config_options)) {
    return;
}

$page_def = [];
// Common config fields' options
$enable_disable_options = array($lang['userpreference_disable_option'], $lang['userpreference_enable_option']);

if ($section === 'SystemConfigGeneralSection') {
    $page_def[] = config_add_text_input('applicationname', $lang['setup-applicationname'], false, 420, false, null, true);
    $page_def[] = config_add_boolean_select(
        'use_theme_as_home',
        $lang['systemconfig_use_theme_as_home_label'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'use_recent_as_home',
        $lang['systemconfig_use_recent_as_home_label'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_text_input('email_from', $lang['setup-emailfrom'], false, 420, false, null, true);
    $page_def[] = config_add_text_input('email_notify', $lang['setup-emailnotify'], false, 420, false, null, true);
    $page_def[] = config_add_single_select(
        'user_local_timezone',
        $lang['systemconfig_user_local_timezone'],
        timezone_identifiers_list(),
        false,
        420,
        null,
        true
    );
    $page_def[] = config_add_text_input(
        'download_filename_format',
        $lang['setup-download_filename_format'],
        false,
        420,
        false,
        null,
        true,
        false,
        'resourceadmin/download_filename_format'
    );
    $page_def[] = config_add_boolean_select('date_yyyy', $lang['systemconfig_date_yyyy'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('imperial_measurements', $lang['systemconfig_imperial_measurements'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('site_text_custom_create', $lang['systemconfig_site_text_custom_create'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('no_welcometext', $lang['systemconfig_no_welcometext'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('internal_preview_sizes_editable', $lang['systemconfig_internal_preview_sizes_editable'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('edit_autosave', $lang['systemconfig_edit_autosave'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('resource_request_reason_required', $lang['systemconfig_resource_request_reason_required'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('iiif_enabled', $lang['iiif_enable_option'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('research_request', $lang['systemconfig_research_request'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('custom_access', $lang['systemconfig_custom_access'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select(
        'enable_related_resources',
        $lang['systemconfig_enable_related_resources'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select('search_engine_noindex', $lang['search_engine_noindex'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('search_engine_noindex_external_shares', $lang['search_engine_noindex_external_shares'], autosave: true, checkbox: true);
}

if ($section === 'SystemConfigUserInterfaceSection') {
    $page_def[] = config_add_file_input(
        'custom_font',
        $lang['systemconfig_customfont_label'],
        $section_url,
        316,
        array('woff2', 'woff', 'ttf', 'otf')
    );

    $page_def[] = config_add_file_input(
        'custom_heading_font',
        $lang['systemconfig_customheadingfont_label'],
        $section_url,
        316,
        array('woff2', 'woff', 'ttf', 'otf')
    );

    $page_def[] = config_add_file_input(
        'linkedheaderimgsrc',
        $lang['systemconfig_linkedheaderimgsrc_label'],
        $section_url,
        316,
        array('gif','jpg','png','svg'),
        true
    );
    $page_def[] = config_add_file_input(
        'linkedheaderimgsrc_dark',
        $lang['systemconfig_linkedheaderimgsrc_dark_label'],
        $section_url,
        316,
        array('gif','jpg','png','svg'),
        true
    );
    $page_def[] = config_add_file_input(
        'header_favicon',
        $lang['systemconfig_header_favicon_label'],
        $section_url,
        316,
        array('ico','png','svg'),
        true
    );

    $page_def[] = config_add_single_select(
        'colour_theme',
        $lang['userpreference_colourtheme'],
        config_colour_theme_options(),
        true,
        420,
        null,
        true,
        null,
        false,
        true
    );
    $page_def[] = config_add_boolean_select('modal_default', $lang['systemconfig_modal_default'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('byte_prefix_mode_decimal', $lang['byte_prefix_mode_decimal'], autosave: true, checkbox: true);
    $page_def[] = config_add_integer_input('slideshow_photo_delay', $lang['systemconfig_slideshow_photo_delay'], 2, 60, 55, null, true);
}

if ($section === 'SystemConfigAnnotationsSection') {
    $page_def[] = config_add_boolean_select('annotate_enabled', $lang['annotate_annotations_and_comments_label'], autosave: true, checkbox: true);
    $page_def[] = config_add_multi_rtype_select('annotate_exclude_restypes', $lang['annotate_exclude_restypes'], 420);
    $page_def[] = config_add_multi_select(
        'annotate_fields',
        $lang['annotate_tagging_fields'],
        array_map(
            static fn(string $title) => lang_or_i18n_get_translated($title, 'fieldtitle-'),
            array_column(
                get_resource_type_fields('', 'title, name', 'asc', '', get_valid_annotate_field_types(), false),
                'title',
                'ref'
            )
        ),
        true,
        412
    );
    $page_def[] = config_add_boolean_select('annotate_text_adds_comment', $lang['annotate_text_adds_comment'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('annotate_public_view', $lang['annotate_public_view'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('annotate_show_author', $lang['annotate_show_author'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('comments_resource_enable', $lang['systemconfig_comments'], autosave: true, checkbox: true);
}

if ($section === 'SystemConfigWatermarkSection') {
    $page_def[] = config_add_file_input(
        'watermark',
        $lang['watermark_label'],
        $section_url,
        316,
        array('png'),
        true
    );
    if ($system_wide_config_options['watermark'] !== '') {
        $page_def[] = config_add_boolean_select(
            'watermark_open', $lang['systemconfig_watermark_open'], autosave: true, checkbox: true
        );
        $page_def[] = config_add_boolean_select(
            'watermark_open_search', $lang['systemconfig_watermark_open_search'], autosave: true, checkbox: true
        );
        $page_def[] = config_add_boolean_select(
            'watermark_single_image_enabled', $lang['watermark_single_image_enabled'], autosave: true, checkbox: true
        );
        $page_def[] = config_add_single_select(
            'watermark_single_image_position',
            $lang['watermark_single_image_position'],
            $lang['watermark_positions'],
            autosave: true
        );
        $page_def[] = config_add_integer_input(
            'watermark_single_image_scale', $lang['watermark_single_image_scale'], 1, 100, 55, autosave: true
        );
        $page_def[] = config_add_boolean_select(
            'contact_sheet_force_watermarks', $lang['contact_sheet_force_watermarks'], autosave: true, checkbox: true
        );
        $page_def[] = config_add_boolean_select(
            'contact_sheet_force_watermark_option', $lang['contact_sheet_force_watermark_option'], autosave: true, checkbox: true
        );
    }
}

if ($section === 'SystemConfigMultilingualSection') {
    // Add localised language for display when selecting languages.
    $display_languages = $languages;
    foreach ($display_languages as $key => $value) {
        $display_languages[$key] = get_display_language($key, $value);
    }
    $page_def[] = config_add_single_select('defaultlanguage', $lang['systemconfig_default_language_label'], $display_languages, true, 420, null, true);
    $page_def[] = config_add_boolean_select('disable_languages', $lang['disable_languages'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('browser_language', $lang['systemconfig_browser_language_label'], autosave: true, checkbox: true);
}

if ($section === 'SystemConfigSearchSection') {
    $sort_order_fields = array('relevance' => $lang['relevance']);

    if ($popularity_sort) {
        $sort_order_fields['popularity'] = $lang['popularity'];
    }

    if ($orderbyrating) {
        $sort_order_fields['rating'] = $lang['rating'];
    }

    if ($date_column) {
        $sort_order_fields['date'] = $lang['date'];
    }

    if ($colour_sort) {
        $sort_order_fields['colour'] = $lang['colour'];
    }

    if ($order_by_resource_id) {
        $sort_order_fields['resourceid'] = $lang['resourceid'];
    }

    if ($random_sort) {
        $sort_order_fields['random'] = $lang['random'];
    }

    $sort_order_fields['resourcetype'] = $lang['type'];

    $search_field_choices = config_search_field_choices();
    foreach ($system_wide_config_options['sort_fields'] as $field) {
        $field_data = get_resource_type_field($field);
        if ($field_data !== false) {
            $sort_order_fields["field$field"] = lang_or_i18n_get_translated($field_data['title'], 'fieldtitle-');
        }
    }

    $page_def[] = config_add_field_list(
        'sort_fields',
        $lang['systemconfig_sort_fields'],
        $lang['systemconfig_sort_fields_help'],
        $search_field_choices
    );
    $page_def[] = config_add_single_select(
        'default_sort',
        $lang['userpreference_default_sort_label'],
        $sort_order_fields,
        true,
        420,
        null,
        true
    );

    $page_def[] = config_add_single_select(
        'default_sort_direction',
        $lang['userpreference_default_sort_order_label'],
        ['ASC' => 'Ascending', 'DESC' => 'Descending'],
        true,
        420,
        null,
        true
    );
    $default_display_array = array();
    $default_display_array['thumbs'] = $lang['largethumbstitle'];
    if ($xlthumbs || $GLOBALS['default_display'] == 'xlthumbs') {
        $default_display_array['xlthumbs'] = $lang['xlthumbstitle'];
    }
    $default_display_array['list'] = $lang['listtitle'];
    $default_display_array['strip']  = $lang['striptitle'];

    $page_def[] = config_add_single_select('default_perpage', $lang['userpreference_default_perpage_label'], $results_display_array, false, 420, null, true);
    $page_def[] = config_add_single_select(
        'default_display',
        $lang['userpreference_default_display_label'],
        $default_display_array,
        true,
        420,
        null,
        true
    );
    $page_def[] = config_add_field_list(
        'list_display_fields',
        $lang['systemconfig_list_display_fields'],
        $lang['systemconfig_search_display_fields_help'],
        $search_field_choices
    );
    $page_def[] = config_add_field_list(
        'thumbs_display_fields',
        $lang['systemconfig_thumbs_display_fields'],
        $lang['systemconfig_search_display_fields_help'],
        $search_field_choices
    );
    $page_def[] = config_add_boolean_select('archive_search', $lang['stat-archivesearch'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('display_resource_id_in_thumbnail', $lang['systemconfig_display_resource_id_in_thumbnail_label'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('advanced_search_contributed_by', $lang['systemconfig_advanced_search_contributed_by_label'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('advanced_search_media_section', $lang['systemconfig_advanced_search_media_section_label'], autosave: true, checkbox: true);
    $page_def[] = config_add_integer_input('minyear', $lang['systemconfig_minyear'], 1500, (int) date('Y'), 55, null, true);
    $page_def[] = config_add_boolean_select('searchbyday', $lang['systemconfig_searchbyday'], autosave: true, checkbox: true);
    $page_def[] = config_add_single_select('default_collection_sort', $lang['systemconfig_default_collection_sort'], array('date', 'colour', 'collection', 'popularity', 'country', 'resourcetype'), false, 420, null, true);
    $page_def[] = config_add_boolean_select('thumbs_display_archive_state', $lang['systemconfig_systemconfig_searchbyday'], autosave: true, checkbox: true);
    $page_def[] = config_add_integer_input('recent_search_quantity', $lang['systemconfig_recent_search_quantity'], 10, 5000, 55, null, true);
    $page_def[] = config_add_boolean_select('category_tree_search_use_and', $lang['systemconfig_category_tree_search_use_and'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('category_tree_search_use_and_logic', $lang['systemconfig_category_tree_search_use_and_logic'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select(
        'list_view_status_column',
        $lang['systemconfig_list_view_status_column'],
        autosave: true,
        checkbox: true
    );
}

if ($section === 'SystemConfigNavigationSection') {
    $navigation_options = [
        'help_link' => 'systemconfig_help_link_label',
        'recent_link' => 'systemconfig_recent_link_label',
        'mycollections_link' => 'systemconfig_mycollections_link_label',
        'myrequests_link' => 'systemconfig_myrequests_link_label',
        'themes_navlink' => 'systemconfig_themes_navlink_label',
        'public_collections_top_nav' => 'systemconfig_public_collections_top_nav',
        'mycontributions_link' => 'systemconfig_mycontributions_link',
    ];
    foreach ($navigation_options as $option => $label) {
        $page_def[] = config_add_boolean_select($option, $lang[$label], autosave: true, checkbox: true);
    }
}

if ($section === 'SystemConfigCollectionSection') {
    $page_def[] = config_add_integer_input('collection_sheet_page_size', $lang['systemconfig_collection_sheet_page_size'], 1, COLLECTION_SHEET_MAX_PAGE_SIZE, 55, null, true);
    $page_def[] = config_add_integer_input('collection_sheet_max_resources', $lang['systemconfig_collection_sheet_max_resources'], 1, 10000, 55, null, true);
    $page_def[] = config_add_boolean_select('show_collection_name', $lang['systemconfig_show_collection_name'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('enable_themes', $lang['systemconfig_enable_themes'], autosave: true, checkbox: true);
    $page_def[] = config_add_single_select('thumbs_default', $lang['userpreference_thumbs_default_label'], array('show' => $lang['thumbnails_collection_bar'], 'actions' => $lang['minimal_collection_bar'], 'hide' => $lang['hide_collection_bar']), true, 420, null, true);
    $page_def[] = config_add_boolean_select(
        'allow_smart_collections',
        $lang['systemconfig_allow_smart_collections'],
        autosave: true,
        help: $lang['systemconfig_allow_smart_collections_help'],
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'themes_in_my_collections',
        $lang['systemconfig_themes_in_my_collections'],
        autosave: true,
        checkbox: true
    );
}

if ($section === 'SystemConfigActionsSection') {
    $page_def[] = config_add_boolean_select('actions_enable', $lang['actions-enable'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('actions_resource_requests', $lang['actions_resource_requests_default'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('actions_account_requests', $lang['actions_account_requests_default'], autosave: true, checkbox: true);
}

if ($section === 'SystemConfigSharingSection') {
    $page_def[] = config_add_boolean_select('share_password_required', $lang['systemconfig_external_share_requires_password_label'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('external_share_groups_config_options', $lang['systemconfig_external_share_groups_config_options'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select(
        'resource_share_expire_never',
        $lang['systemconfig_resource_share_expire_never'],
        autosave: true,
        help: $lang['systemconfig_resource_share_expire_never_help'],
        reload_page: true,
        checkbox: true
    );
    $page_def[] = config_add_integer_input(
        'resource_share_expire_days',
        $lang['systemconfig_resource_share_expire_days'],
        max(
            $system_wide_config_options['resource_share_expire_never'] ? 0 : 1,
            (int) $system_wide_config_options['resource_share_expire_days_default']
        ),
        3650,
        80,
        autosave: true,
        reload_page: true
    );
    $page_def[] = config_add_integer_input(
        'resource_share_expire_days_default',
        $lang['systemconfig_resource_share_expire_days_default'],
        0,
        (int) $system_wide_config_options['resource_share_expire_days'],
        55,
        autosave: true,
        reload_page: true
    );
    $page_def[] = config_add_boolean_select('restricted_share', $lang['systemconfig_restricted_share'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select(
        'external_share_view_as_internal',
        $lang['systemconfig_external_share_view_as_internal'],
        autosave: true,
        help: $lang['systemconfig_external_share_view_as_internal_help'],
        checkbox: true
    );
}

if ($section === 'SystemConfigMetadataSection') {
    $page_def[] = config_add_boolean_select('metadata_report', $lang['metadata-report'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('metadata_read_default', $lang['embedded_metadata'], array($lang['embedded_metadata_donot_extract_option'], $lang['embedded_metadata_extract_option']), 420, null, true);
    $page_def[] = config_add_boolean_select('blank_edit_template', $lang['systemconfig_blank_edit_template'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('enable_copy_data_from', $lang['systemconfig_enable_copy_data_from'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select(
        'use_native_input_for_date_field',
        $lang['systemconfig_use_native_input_for_date_field'],
        autosave: true,
        help: $lang['systemconfig_native_date_input_no_partials_supported'],
        checkbox: true
    );
    $orientation_fields = get_resource_type_fields('', 'title', 'asc', '', [
        FIELD_TYPE_TEXT_BOX_SINGLE_LINE,
        FIELD_TYPE_TEXT_BOX_MULTI_LINE,
        FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE,
        FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE,
    ]);
    $page_def[] = config_add_single_select(
        'portrait_landscape_field',
        $lang['systemconfig_portrait_landscape_field'],
        ['' => $lang['disabled']] + array_map(
            static fn($title) => lang_or_i18n_get_translated($title, 'fieldtitle-'),
            array_column($orientation_fields, 'title', 'ref')
        ),
        title: $lang['systemconfig_portrait_landscape_field_help'],
        autosave: true
    );
    $system_wide_config_options['portrait_landscape_field'] ??= '';
    $page_def[] = config_add_boolean_select(
        'tabs_on_edit',
        $lang['systemconfig_tabs_on_edit'],
        autosave: true,
        checkbox: true
    );
}

if ($section === 'SystemConfigResourceViewSection') {
    $page_def[] = config_add_text_input(
        'image_toolbar_allowed_extensions',
        $lang['image_toolbar_allowed_extensions'],
        width: 280,
        autosave: true
    ) + ['current' => implode(', ', $system_wide_config_options['image_toolbar_allowed_extensions'])];
    $page_def[] = config_add_boolean_select('show_resourceid', $lang['systemconfig_show_resourceid'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('show_resource_type', $lang['systemconfig_show_resource_type'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('show_access_field', $lang['systemconfig_show_access_field'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('show_contributed_by', $lang['systemconfig_show_contributed_by'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('show_related_themes', $lang['systemconfig_show_related_themes'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('metadata_download', $lang['systemconfig_metadata_download'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select(
        'restricted_document_page_previews',
        $lang['restricted_document_page_previews'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'view_resource_collections',
        $lang['systemconfig_view_resource_collections'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'disable_geocoding',
        $lang['systemconfig_disable_geocoding'],
        autosave: true,
        help: $lang['systemconfig_disable_geocoding_help'],
        checkbox: true
    );
}

if ($section === 'SystemConfigUploadingSection') {
    $page_def[] = config_add_single_select('upload_then_edit', $lang['default_upload_sequence'], array(true => $lang['upload_first_then_set_metadata'], false => $lang['set_metadata_then_upload']), true, 420, null, true);
    $page_def[] = config_add_boolean_select(
        'upload_review_in_sheet',
        $lang['systemconfig_upload_review_in_sheet'],
        autosave: true,
        help: $lang['systemconfig_upload_review_in_sheet_help'],
        checkbox: true
    );
    $page_def[] = config_add_boolean_select('upload_add_to_new_collection', $lang['systemconfig_upload_add_to_new_collection'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('upload_add_to_new_collection_opt', $lang['systemconfig_upload_add_to_new_collection_opt'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('upload_do_not_add_to_new_collection_opt', $lang['systemconfig_upload_do_not_add_to_new_collection_opt'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('upload_collection_name_required', $lang['systemconfig_upload_collection_name_required'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select(
        'relate_on_upload',
        $lang['systemconfig_relate_on_upload'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'relate_on_upload_default',
        $lang['systemconfig_relate_on_upload_default'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'show_status_and_access_on_upload',
        $lang['systemconfig_show_status_and_access_on_upload'],
        autosave: true,
        help: $lang['systemconfig_show_status_and_access_on_upload_help'],
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'replace_resource_preserve_option',
        $lang['systemconfig_replace_resource_preserve_option'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'replace_resource_preserve_default',
        $lang['systemconfig_replace_resource_preserve_default'],
        autosave: true,
        help: $lang['systemconfig_replace_resource_preserve_default_help'],
        checkbox: true
    );
}

if ($section === 'SystemConfigDownloadsSection') {
    $page_def[] = config_add_boolean_select(
        'download_summary',
        $lang['systemconfig_download_summary'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'download_usage',
        $lang['systemconfig_download_usage'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_option_list(
        'download_usage_options',
        $lang['systemconfig_download_usage_options'],
        $lang['systemconfig_download_usage_options_help'],
        false
    );
    $page_def[] = config_add_boolean_select(
        'download_usage_email',
        $lang['systemconfig_download_usage_email'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'usage_comment_blank',
        $lang['systemconfig_usage_comment_blank'],
        autosave: true,
        help: $lang['systemconfig_usage_comment_blank_help'],
        checkbox: true
    );
}

if ($section === 'SystemConfigUserAccountsSection') {
    $page_def[] = config_add_boolean_select(
        'allow_account_request',
        $lang['systemconfig_allow_account_request_label'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select('terms_download', $lang['systemconfig_terms_download_label'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('terms_login', $lang['systemconfig_terms_login_label'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('terms_upload', $lang['systemconfig_terms_upload_label'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('user_rating', $lang['systemconfig_user_rating_label'], autosave: true, checkbox: true);
    $page_def[] = config_add_integer_input('inactive_user_disable_days', $lang['systemconfig_inactive_user_disable_days'], 0, 1825, 55, null, true);
    $page_def[] = config_add_boolean_select(
        'user_account_auto_creation',
        $lang['systemconfig_user_account_auto_creation'],
        autosave: true,
        help: $lang['systemconfig_user_account_auto_creation_help'],
        checkbox: true
    );
    $page_def[] = config_add_single_select(
        'user_account_auto_creation_usergroup',
        $lang['systemconfig_user_account_auto_creation_usergroup'],
        get_usergroups(id_name_pair_array: true),
        autosave: true
    );
    if ($system_wide_config_options['registration_group_select'] || get_registration_selectable_usergroups() !== []) {
        $page_def[] = config_add_boolean_select(
            'registration_group_select',
            $lang['systemconfig_registration_group_select'],
            autosave: true,
            help: $lang['systemconfig_registration_group_select_help'],
            checkbox: true
        );
    }
}

if ($section === 'SystemConfigSecuritySection') {
    $page_def[] = config_add_boolean_select(
        'case_insensitive_username',
        $lang['systemconfig_case_insensitive_username'],
        autosave: true,
        checkbox: true
    );
    $page_def[] = config_add_boolean_select(
        'login_autocomplete',
        $lang['systemconfig_login_autocomplete'],
        autosave: true,
        help: $lang['systemconfig_login_autocomplete_help'],
        checkbox: true
    );
    $page_def[] = config_add_single_select(
        'password_min_length',
        $lang['systemconfig_password_min_length_label'],
        range(0, 30),
        false,
        420,
        null,
        true
    );
    $page_def[] = config_add_single_select(
        'password_min_alpha',
        $lang['systemconfig_password_min_alpha_label'],
        range(0, 30),
        false,
        420,
        null,
        true
    );
    $page_def[] = config_add_single_select(
        'password_min_numeric',
        $lang['systemconfig_password_min_numeric_label'],
        range(0, 30),
        false,
        420,
        null,
        true
    );
    $page_def[] = config_add_single_select(
        'password_min_uppercase',
        $lang['systemconfig_password_min_uppercase_label'],
        range(0, 30),
        false,
        420,
        null,
        true
    );
    $page_def[] = config_add_single_select(
        'password_min_special',
        $lang['systemconfig_password_min_special_label'],
        range(0, 30),
        false,
        420,
        null,
        true
    );
    $page_def[] = config_add_single_select(
        'password_expiry',
        $lang['systemconfig_password_expiry_label'],
        array_merge(array(0 => $lang['never']), range(1, 90)),
        true,
        420,
        null,
        true
    );
    $page_def[] = config_add_single_select(
        'max_login_attempts_per_ip',
        $lang['systemconfig_max_login_attempts_per_ip_label'],
        range(10, 50),
        false,
        420,
        null,
        true
    );
    $page_def[] = config_add_single_select(
        'max_login_attempts_per_username',
        $lang['systemconfig_max_login_attempts_per_username_label'],
        range(0, 30),
        false,
        420,
        null,
        true
    );
    $page_def[] = config_add_single_select(
        'max_login_attempts_wait_minutes',
        $lang['systemconfig_max_login_attempts_wait_minutes_label'],
        range(0, 30),
        false,
        420,
        null,
        true
    );
    $page_def[] = config_add_single_select(
        'password_brute_force_delay',
        $lang['systemconfig_password_brute_force_delay_label'],
        range(0, 30),
        false,
        420,
        null,
        true
    );
    $page_def[] = config_add_boolean_select('allow_password_change', $lang['systemconfig_allow_password_change'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('allow_password_reset', $lang['systemconfig_allow_password_reset'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('allow_keep_logged_in', $lang['systemconfig_allow_keep_logged_in'], autosave: true, checkbox: true);
    $page_def[] = config_add_boolean_select('remember_me_checked', $lang['systemconfig_remember_me_checked'], autosave: true, checkbox: true);
    $page_def[] = config_add_integer_input('session_length', $lang['systemconfig_session_length'], 30, 1440, 55, null, true);
    $page_def[] = config_add_boolean_select('session_autologout', $lang['systemconfig_session_autologout'], autosave: true, checkbox: true);
}

if ($section === 'SystemConfigDebugSection') {
    // Determine the time left on debug log override
    $debug_log_default_duration = 300;
    $time_left = get_sysvar('debug_override_expires', time()) - time();
    if ($time_left > 0) {
        $debug_log_override_time_left = $time_left;
        $system_config_debug_log_duration_question_class = '';
        $debug_log_override_timer_active = true;
    } else {
        // reset
        if (!$global_search) {
            remove_config_option(null, 'system_config_debug_log_interim');
        }
        $system_config_debug_log_duration_question_class = 'DisplayNone';
        $debug_log_override_timer_active = false;
    }
    $debug_log_override_time_left ??= $debug_log_default_duration;

    // "Faking" a config option so that we can apply some logic before deciding to override debug_log
    $system_config_debug_log_interim = $lang['off'];
    $debug_log_options = [
        $lang['systemconsoleonallusers'],
        $lang['systemconfig_debug_log_on_specific_user'],
        $lang['off'],
    ];
    if ($debug_log) {
        $debug_log_options = [$lang['systemconsoleonpermallusers']];
        $system_config_debug_log_interim = $lang['systemconsoleonpermallusers'];
    }
    get_config_option([], 'system_config_debug_log_interim', $system_config_debug_log_interim);

    $page_def[] = config_add_single_select(
        'system_config_debug_log_interim',
        $lang['systemconsoledebuglog'],
        $debug_log_options,
        false,
        420,
        '',
        true,
        'debug_log_selector_onchange(this);'
    );

    // Create a temp OB for render_text_question() call below to prevent modifying header information when we include header.php later
    ob_start();
    $autocomplete_user_scope = 'SystemConfigDebugLogSpecificUser_';
    $debug_override_user = (int) get_sysvar('debug_override_user', -1);
    $single_user_select_field_id = 'debug_override_user';
    $single_user_select_field_value = $debug_override_user;
    $single_user_select_field_onchange = 'create_debug_log_override();';
    $SystemConfigDebugForUser_class = $system_config_debug_log_interim === $lang['systemconfig_debug_log_on_specific_user']
        ? ''
        : 'DisplayNone';
    ?>
    <div id="SystemConfigDebugForUser" class="Question <?php echo escape($SystemConfigDebugForUser_class); ?>">
        <label></label>
        <?php include __DIR__ . "/user_select.php"; ?>
        <div class="clearerleft"></div>
    </div>
    <?php
    render_text_question(
        "{$lang['systemconsoleturnoffafter']} X {$lang['seconds']}",
        'system_config_debug_log_duration',
        sprintf(
            '<span class="MarginLeft1rem"><span id="DebugLogOverrideTimerText">%s</span>s %s</span>',
            $debug_log_override_time_left,
            escape($lang['remaining'])
        ),
        true,
        ' onchange="create_debug_log_override(undefined, this.value);"',
        $debug_log_default_duration,
        ['div_class' => [$system_config_debug_log_duration_question_class]]
    );
    $user_select_html = ob_get_contents();
    ob_end_clean();
    $page_def[] = config_add_html($user_select_html);
}

// These relationships reflect where each option is used, including switches in other sections.
$parents = [
    'search_engine_noindex_external_shares' => ['search_engine_noindex', false],
    'annotate_exclude_restypes' => ['annotate_enabled'],
    'annotate_fields' => ['annotate_enabled'],
    'annotate_text_adds_comment' => ['annotate_enabled'],
    'annotate_public_view' => ['annotate_enabled'],
    'annotate_show_author' => ['annotate_enabled'],
    'watermark_open_search' => ['watermark_open'],
    'watermark_single_image_position' => ['watermark_single_image_enabled'],
    'watermark_single_image_scale' => ['watermark_single_image_enabled'],
    'contact_sheet_force_watermarks' => ['contact_sheet'],
    'contact_sheet_force_watermark_option' => ['contact_sheet_force_watermarks'],
    'browser_language' => ['disable_languages', false],
    'themes_navlink' => $system_wide_config_options['theme_direct_jump'] ? ['theme_direct_jump', false] : ['enable_themes'],
    'remember_me_checked' => ['allow_keep_logged_in'],
    'upload_add_to_new_collection' => ['enable_add_collection_on_upload'],
    'upload_add_to_new_collection_opt' => ['enable_add_collection_on_upload'],
    'upload_do_not_add_to_new_collection_opt' => ['enable_add_collection_on_upload'],
    'upload_review_in_sheet' => ['upload_then_edit'],
    'upload_collection_name_required' => ['upload_add_to_new_collection_opt'],
    'relate_on_upload' => ['enable_related_resources'],
    'relate_on_upload_default' => ['relate_on_upload'],
    'replace_resource_preserve_default' => ['replace_resource_preserve_option'],
    'download_usage_options' => ['download_usage'],
    'download_usage_email' => ['download_usage'],
    'user_account_auto_creation' => ['allow_account_request'],
    'user_account_auto_creation_usergroup' => ['user_account_auto_creation'],
    'registration_group_select' => ['user_account_auto_creation'],
];
if (!$system_wide_config_options['remove_usage_textbox']) {
    $parents['usage_comment_blank'] = ['download_usage'];
}
if (empty($system_wide_config_options['actions_permissions'])) {
    $parents['actions_resource_requests'] = ['actions_enable'];
    $parents['actions_account_requests'] = ['actions_enable'];
}
foreach ($page_def as &$definition) {
    if (isset($parents[$definition[1]])) {
        $definition = config_with_parent($definition, ...$parents[$definition[1]]);
    }
}
unset($definition);

$section_switches = array_keys(SYSTEM_CONFIG_OPTION_SECTIONS, $section, true);
if ($section_switches !== []) {
    $page_def = array_merge(
        $page_def,
        config_switch_definitions($section_switches, $enable_disable_options)
    );
}

// Let plugins hook onto page definition and add their own configs if needed
// or manipulate the list
$plugin_specific_definition = hook('add_system_config_page_def', '', array($page_def));
if (is_array($plugin_specific_definition) && !empty($plugin_specific_definition)) {
    $page_def = $plugin_specific_definition;
}
