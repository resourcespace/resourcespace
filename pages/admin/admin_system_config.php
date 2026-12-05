<?php
include '../../include/boot.php';
include '../../include/authenticate.php';

if (!checkperm('a')) {
    exit('Permission denied.');
}

include_once '../../include/config_functions.php';
include_once '../../include/ajax_functions.php';
include_once '../../include/annotation_functions.php';

$ajax = getval('ajax', '') === 'true';
$section = getval('section', '');
$autosave_request = $ajax && getval('autosave', '') === 'true';

if ($autosave_request) {
    enforcePostRequest($ajax);
    // Navigation forms opened before the home page settings moved still post to their original section.
    if (
        $section === 'SystemConfigNavigationSection'
        && in_array($_POST['autosave_option_name'] ?? null, ['use_recent_as_home', 'use_theme_as_home'], true)
    ) {
        $section = 'SystemConfigGeneralSection';
    }
}
$config_url = $baseurl . '/pages/admin/admin_system_config.php';
$sections = system_config_sections();
if ($section !== '' && !isset($sections[$section])) {
    http_response_code(404);
    exit(escape($lang['error_invalid_input']));
}

$filter = trim(getval('filter', ''));
$only_modified = getval('only_modified', 'no');
$global_search = $section === '' && ($filter !== '' || $only_modified === 'yes');
if ($section === '' && $autosave_request) {
    ajax_send_response(400, ajax_response_fail(ajax_build_message($lang['systemconfig_option_not_allowed_error'])));
}
if ($section === '' && !$global_search) {
    include '../../include/header.php';
    render_system_config_banner($filter, $only_modified, $config_url);
    ?>
    <div class="main-content">
        <ul class="admin-page-link-grid">
            <?php foreach ($sections as $id => [$label, $icon]) { ?>
                <li>
                    <a href="<?php echo escape(generateURL($config_url, ['section' => $id])); ?>"
                        onclick="return CentralSpaceLoad(this, true);">
                        <span class="admin-page-link-icon"><i aria-hidden="true" class="<?php echo escape($icon); ?>"></i></span>
                        <span class="admin-page-link-title"><?php echo escape($lang[$label]); ?></span>
                    </a>
                </li>
            <?php } ?>
        </ul>
    </div>
    <?php
    include '../../include/footer.php';
    return;
}

$requested_section = $section;
$definitions = [];
$save_urls = [];
foreach ($global_search ? array_keys($sections) : [$section] as $section) {
    $section_url = generateURL($config_url, ['section' => $section]);
    include '../../include/system_config_fields.php';
    foreach ($page_def as $definition) {
        $name = $definition[1];
        if ($global_search && isset($save_urls[$name])) {
            continue;
        }
        $definitions[] = $definition;
        if ($definition[0] !== 'html') {
            $save_urls[$name] = $section_url;
        }
    }
}
$section = $requested_section;
$section_url = $global_search ? $config_url : generateURL($config_url, ['section' => $section]);
$page_def = $definitions;

// Strip out any configs that are blocked from being edited in the UI.
$page_def = config_exclude_hidden_fields($page_def, $system_config_hide, $system_wide_config_options);

// Process autosaving requests
// Note: $page_def must be defined by now in order to make sure we only save options that we've defined
if ($autosave_request) {
    header('Content-Type: application/json');
    enforcePostRequest(true);
    $response['success'] = true;
    $response['message'] = '';

    $autosave_option_name = $_POST['autosave_option_name'] ?? null;
    $autosave_option_value = $_POST['autosave_option_value'] ?? null;

    // Search for the option name within our defined (allowed) options
    // if it is not there, error and don't allow saving it
    $page_def_option_index = is_string($autosave_option_name)
        ? array_search($autosave_option_name, array_column($page_def, 1), true)
        : false;
    if (
        !is_string($autosave_option_value)
        || $page_def_option_index === false
        || !config_check_valid_option($page_def[$page_def_option_index], $autosave_option_value)
        || !config_parents_enabled($page_def[$page_def_option_index], array_column($page_def, null, 1), $system_wide_config_options)
        || (
            $autosave_option_name === 'resource_share_expire_never'
            && $autosave_option_value === '0'
            && (int) $system_wide_config_options['resource_share_expire_days'] < 1
        )
    ) {
        $response['success'] = false;
        $response['message'] = $lang['systemconfig_option_not_allowed_error'];

        echo json_encode($response);
        exit();
    }

    if (
        $system_wide_config_options['remove_usage_textbox']
        && (
            ($autosave_option_name === 'usage_comment_blank' && $autosave_option_value === '0')
            || (
                $autosave_option_name === 'download_usage'
                && $autosave_option_value === '1'
                && !$system_wide_config_options['usage_comment_blank']
            )
        )
    ) {
        $response['success'] = false;
        $response['message'] = $lang['systemconfig_usage_comment_blank_help'];
        echo json_encode($response);
        exit();
    }

    if (isset($page_def[$page_def_option_index]['feature'])) {
        $response['success'] = config_save_core_feature_option($page_def[$page_def_option_index], $autosave_option_value);
    } elseif ($page_def[$page_def_option_index][0] === 'field_list') {
        $response = config_save_search_field_list(
            $autosave_option_name,
            $autosave_option_value,
            getval('autosave_option_version', ''),
            $page_def[$page_def_option_index][4]
        );
    } elseif ($page_def[$page_def_option_index][0] === 'option_list') {
        $version = config_save_option_list(
            $autosave_option_name,
            $autosave_option_value,
            getval('autosave_option_version', '')
        );
        $response['success'] = $version !== null;
        $response['version'] = $version;
        if ($version === null) {
            $response['message'] = $lang['systemconfig_option_list_conflict'];
        }
    } elseif (!set_config_option(null, $autosave_option_name, $autosave_option_value, 'System configuration change')) {
        $response['success'] = false;
    }

    echo json_encode($response);
    exit();
}

if ($section === 'SystemConfigDebugSection' && $ajax && getval('action', '') === 'create_debug_log_override' && enforcePostRequest($ajax)) {
    $debug_user = getval('debug_override_user', '');
    $debug_expires = getval('debug_override_expires', '');
    if ($debug_user !== '' && $debug_expires !== '') {
        create_debug_log_override($debug_user, $debug_expires);
        unset($GLOBALS['debug_log_override']);
        ajax_send_response(200, ajax_response_ok_no_data());
    }
    ajax_send_response(400, ajax_response_fail(ajax_build_message($lang['error_invalid_input'])));
}

if (!$global_search) {
    $fields = array_column($page_def, null, 1);
    config_process_file_input(
        array_filter($page_def, static fn($field) => $field[0] === 'file_input'
            && config_parents_enabled($field, $fields, $system_wide_config_options)),
        'system/config',
        $section_url
    );
}

# $lang is not a config option!
unset($system_wide_config_options['lang']);
foreach ($system_wide_config_options as $key => $value) {
    // Some varible names are used multiple times, only get the first value
    $GLOBALS[$key] = $GLOBALS[$key] ?? $value;
}

# Get user ref for use in header.php when loading profile image.
if (!isset($userref)) {
    $userref = $userdata[0]['ref'];
}

$page_def = config_filter_by_search($page_def, [], $filter, $only_modified);
$visible_names = array_column($page_def, 1);
$show_debug_controls = in_array('system_config_debug_log_interim', $visible_names, true);
if ($show_debug_controls && isset($user_select_html) && !in_array($user_select_html, $visible_names, true)) {
    $page_def[] = config_add_html($user_select_html);
}

// Show file-configured selections that are outside the editable choices.
foreach ($page_def as &$option) {
    if (
        $option[0] !== 'single_select'
        || !in_array($option[1], ['portrait_landscape_field', 'user_account_auto_creation_usergroup'], true)
    ) {
        continue;
    }
    $configured_choice = (string) ($system_wide_config_options[$option[1]] ?? '');
    if (!array_key_exists($configured_choice, $option[3])) {
        $option[3][$configured_choice] = sprintf(
            $lang['systemconfig_configured_choice_unavailable'],
            $configured_choice
        );
    }
}
unset($option);

include '../../include/header.php';
render_system_config_banner($filter, $only_modified, $config_url, $global_search ? null : $lang[$sections[$section][0]]);
?>
<div class="main-content system-config-fields">
    <div id="<?php echo escape($global_search ? 'system-config-search-results' : $section); ?>">
        <?php
            // Remove user preferences from being applied, then render page
            config_remove_user_preferences($page_def);
            if ($global_search && $page_def === []) {
                echo '<p>' . escape($lang['no_results_found']) . '</p>';
            }
            config_generate_html($page_def, $system_wide_config_options);
            
            // Put back system / user preferences
            process_config_options(array());
            process_config_options(array('usergroup' => $usergroup));
            process_config_options(array('user' => $userref));
        ?>
    </div>
    <template id="autosave_tpl">
        <div class="AutoSaveStatus">
            <span id="AutoSaveStatus-option_name" style="display:none;"></span>
        </div>
    </template>

    <?php
    config_generate_AutoSaveConfigOption_function(
        $section_url,
        $global_search ? array_intersect_key($save_urls, array_flip($visible_names)) : []
    );
    ?>
    <script>
        jQuery('#help_link, #public_collections_top_nav, #mycollections_link, #myrequests_link, #mycontributions_link, '
            + '#recent_link, #recent_search_quantity, #themes_navlink, #enable_themes, #research_request')
            .on('ConfigAutosaveComplete', function(event, response) {
                if (response.success && !response.queued) {
                    ResourceSpace.Modules.Header.reloadNavigation();
                }
            });

        <?php if (in_array('sort_fields', $visible_names, true)) { ?>
        jQuery('#sort_fields').on('ConfigAutosaveComplete', function(event, response) {
            const defaultSort = document.getElementById('default_sort');
            if (!response.success || response.queued || !defaultSort) {
                return;
            }
            const current = defaultSort.value;
            Array.from(defaultSort.options).forEach(option => {
                if (/^field\d+$/.test(option.value)) {
                    option.remove();
                }
            });
            document.querySelectorAll('#question_sort_fields [data-option-value]').forEach(picker => {
                defaultSort.add(new Option(picker.selectedOptions[0].text, 'field' + picker.value));
            });
            defaultSort.value = current;
        });

        <?php } ?>
        <?php if (array_intersect(['annotate_fields', 'annotate_exclude_restypes'], $visible_names) !== []) { ?>
        /**
         * Provide Autosave status container (so that AutoSaveConfigOption() can be useful) to page definitions that
         * don't support it.
         * @param {string} selector HTML selector before which the Autosave container should be added to
         * @param {string} identifier The same identifier used by the AutoSaveConfigOption()
         */
        function dom_add_autosave_status_container(selector, identifier) {
            const autosave_tpl_clone = document.querySelector('#autosave_tpl').content.cloneNode(true);
            let autosave_span = autosave_tpl_clone.querySelector('span#AutoSaveStatus-option_name');
            autosave_span.setAttribute('id', `AutoSaveStatus-${identifier}`);
            jQuery(selector).before(autosave_tpl_clone);
        }

        jQuery('fieldset#annotate_fields :input:checkbox').on('change', () => AutoSaveConfigOption('annotate_fields'));

        dom_add_autosave_status_container('fieldset#annotate_exclude_restypes', 'annotate_exclude_restypes');
        jQuery('fieldset#annotate_exclude_restypes :input:checkbox').on('change', function() {
            AutoSaveConfigOption('annotate_exclude_restypes');
            return disable_annotate_fields_by_excl_resource_type(this);
        });

        jQuery(document).ready(function () {
            jQuery('fieldset#annotate_exclude_restypes input:checked')
                .each((i, el) => disable_annotate_fields_by_excl_resource_type(el));
        });

        function disable_annotate_fields_by_excl_resource_type(resource_type_el) {
            const resource_type_ref = jQuery(resource_type_el).val();
            const map_rt_fields = <?php 
                echo json_encode(
                    array_map(
                        static fn (string $V): array => explode(',', $V),
                        array_filter(array_column(get_all_resource_types(), 'resource_type_field', 'ref'))
                    ),
                    JSON_NUMERIC_CHECK
                );
            ?>;

            if (!map_rt_fields.hasOwnProperty(resource_type_ref)) {
                return;
            }

            // (En/Dis)able annotate_fields (DON'T change its value!) options associated with an excluded resource type.
            // Inapplicable fields get filtered at runtime (@see get_annotate_fields()) so no need to save the change.
            jQuery('fieldset#annotate_fields :input:checkbox')
                .filter((i, el) => jQuery.inArray(parseInt(jQuery(el).val()), map_rt_fields[resource_type_ref]) > -1)
                .prop('disabled', jQuery(resource_type_el).is(':checked'));
        }

        <?php } ?>
        <?php if ($show_debug_controls) { ?>
        function debug_log_selector_onchange(el) {
            let value = jQuery(el).val();
            let options_to_show_duration = <?php echo json_encode([
                escape($lang['systemconsoleonallusers']),
                escape($lang['systemconfig_debug_log_on_specific_user']),
            ]);?>;

            // Display the user selection (if applicable)
            if (value === '<?php echo escape($lang['systemconfig_debug_log_on_specific_user']); ?>') {
                jQuery('#SystemConfigDebugForUser').removeClass('DisplayNone');
            } else {
                jQuery('#SystemConfigDebugForUser').addClass('DisplayNone');
            }

            // Display the timer
            if (options_to_show_duration.includes(value)) {
                jQuery('#question_system_config_debug_log_duration').removeClass('DisplayNone');
                create_debug_log_override();
            } else {
                jQuery('#question_system_config_debug_log_duration').addClass('DisplayNone');
            }

            if (value === '<?php echo escape($lang['off']); ?>') {
                create_debug_log_override(-1, -1);
            }
            return;
        }

        function create_debug_log_override(user_id, duration) {
            user_id = Number(typeof user_id !== 'undefined' ? user_id : jQuery('#debug_override_user').val());
            duration = Number(typeof duration !== 'undefined' ? duration : jQuery('#system_config_debug_log_duration_input').val());

            // Clearing the user is the same as having this enabled for all users.
            if (user_id === 0) {
                user_id = -1;
            }
            console.debug('create_debug_log_override(user_id = %o, duration = %o)', user_id, duration);

            jQuery.post(
                <?php echo encode_js_value(generateURL($config_url, ['section' => 'SystemConfigDebugSection'])); ?>,
                {
                    ajax: true,
                    action: 'create_debug_log_override',
                    debug_override_user: user_id,
                    debug_override_expires: duration,
                    <?php echo generateAjaxToken('create_debug_log_override'); ?>
                },
                null,
                'json'
            )
            .done(function(data) {
                let system_config_debug_log_interim = jQuery('#system_config_debug_log_interim');
                if (system_config_debug_log_interim.data('timer_started')) {
                    system_config_debug_log_interim.data('reset_expiry', duration);
                } else {
                    debug_log_override_timer(duration, 'DebugLogOverrideTimerText')
                        .then(debug_log_override_timer_done);
                    system_config_debug_log_interim.data('timer_started', true);
                }
            })
            .fail(function(jqXHR, textStatus, errorThrown) {
                let response = typeof jqXHR.responseJSON.data.message !== 'undefined'
                    ? jqXHR.responseJSON.data.message
                    : textStatus;
                console.error("create_debug_log_override: %s - %s", errorThrown, response);
            });

            return;
        }

        function debug_log_override_timer(time_left, update_el) {
            console.debug('debug_log_override_timer(time_left = %o, update_el = %o)', time_left, update_el);
            return new Promise((resolve, reject) => {
                var debug_log_override_timer = setInterval(() => {
                    let system_config_debug_log_interim = jQuery('#system_config_debug_log_interim');
                    let reset_expiry = system_config_debug_log_interim.data('reset_expiry');

                    // Reset the time left if the user changed settings while still running
                    if (typeof reset_expiry !== 'undefined') {
                        time_left = Number(reset_expiry);
                        system_config_debug_log_interim.removeData('reset_expiry');
                    }

                    --time_left;

                    document.getElementById(update_el).textContent = time_left;
                    console.log('debug_log_override_timer: tick');

                    if (time_left <= 0) {
                        document.getElementById(update_el).textContent = 0;
                        clearInterval(debug_log_override_timer);
                        resolve(true);
                    }
                },
                1000);
            });
        }

        function debug_log_override_timer_done() {
            console.debug('debug_log_override_timer_done');
            let option_off = '<?php echo escape($lang['off']); ?>';
            let system_config_debug_log_interim = jQuery('#system_config_debug_log_interim');

            system_config_debug_log_interim.removeData('timer_started');
            
            if (system_config_debug_log_interim.val() !== option_off) {
                system_config_debug_log_interim.val(option_off).change();
            }
        }

        <?php if (!empty($debug_log_override_timer_active)) { ?>
            jQuery(function() {
                let system_config_debug_log_interim = jQuery('#system_config_debug_log_interim');
                debug_log_override_timer(<?php echo (int) $debug_log_override_time_left; ?>, 'DebugLogOverrideTimerText')
                    .then(debug_log_override_timer_done);
                system_config_debug_log_interim.data('timer_started', true);
            });
        <?php } ?>

        <?php } ?>
    </script>
</div>

<?php
include '../../include/footer.php';
