<?php

include '../../include/boot.php';
include '../../include/authenticate.php';
include_once '../../include/config_functions.php';

if (isset($anonymous_login) && $anonymous_login == $username) {
    http_response_code(401);
    exit('Permission denied!');
}

$preferences_url = $baseurl . '/pages/user/user_preferences.php';
$sections = user_preference_sections();
$section = getval('section', '');
if ($section !== '' && !isset($sections[$section])) {
    http_response_code(404);
    exit(escape($lang['error_invalid_input']));
}

$filter = trim(getval('filter', ''));
$only_modified = getval('only_modified', 'no');
$searching = $filter !== '' || $only_modified === 'yes';
$autosave = getval('ajax', '') === 'true' && getval('autosave', '') === 'true';
if ($autosave) {
    enforcePostRequest(true);
}

$landing = $section === '' && !$searching && !$autosave;
if (!$landing) {
    include '../../include/user_preference_fields.php';
    $extended = hook('add_user_preference_page_def', '', [$page_def], true);
    if (is_array($extended) && $extended !== []) {
        $page_def = $extended;
    }

    $definitions = [];
    $save_urls = [];
    $category = array_key_first($sections);
    foreach ($page_def as $item) {
        if (is_string($item)) {
            // Category boundaries and plugin insertion markers are not editable preferences.
            if (isset($sections[$item])) {
                $category = $item;
            }
        } elseif (is_array($item) && ($section === '' || $section === $category)) {
            $definitions[] = $item;
            if ($item[0] !== 'html') {
                $save_urls[$item[1]] = generateURL($preferences_url, ['section' => $category]);
            }
        }
    }

    if ($autosave) {
        header('Content-Type: application/json');
        $name = $_POST['autosave_option_name'] ?? null;
        $value = $_POST['autosave_option_value'] ?? null;
        $fields = array_column($definitions, null, 1);
        if (
            !is_string($name)
            || !is_string($value)
            || !isset($save_urls[$name])
            || !config_check_valid_option($fields[$name], $value)
        ) {
            echo json_encode(['success' => false, 'message' => $lang['systemconfig_option_not_allowed_error']]);
            exit;
        }

        $saved = set_config_option($userref, $name, $value, 'User configuration change');
        if ($saved && $name === 'user_local_timezone') {
            rs_setcookie('user_local_timezone', $value, 365);
        }
        echo json_encode(['success' => $saved, 'message' => '']);
        exit;
    }

    $definitions = config_filter_by_search($definitions, ['user' => $userref], $filter, $only_modified);
}

include '../../include/header.php';
render_user_page_header(
    $section === '' ? $lang['userpreferences'] : $lang[$sections[$section][0]],
    static fn () => render_config_filter_by_search($filter, $only_modified, $preferences_url, true),
    $section === '' ? $lang['modifyuserpreferencesintro'] : null,
    parents: $section === '' ? [] : [['title' => $lang['userpreferences'], 'href' => $preferences_url]]
);

if ($landing) {
    ?>
    <div class="main-content">
        <?php render_config_section_menu($preferences_url, $sections); ?>
    </div>
    <script>
        // Bookmarks and older digest emails used the section's fragment identifier.
        (() => {
            const section = window.location.hash.slice(1);
            if (section && <?php echo encode_js_value(array_keys($sections)); ?>.includes(section)) {
                const url = new URL(<?php echo encode_js_value($preferences_url); ?>);
                url.searchParams.set('section', section);
                window.location.replace(url.href);
            }
        })();
    </script>
    <?php
} else {
    ?>
    <div class="main-content system-config-fields">
        <div id="<?php echo escape($section === '' ? 'user-preference-search-results' : $section); ?>">
            <?php
            if ($searching && $definitions === []) {
                echo '<p>' . escape($lang['no_results_found']) . '</p>';
            }
            config_generate_html($definitions);
            ?>
        </div>
        <?php config_generate_AutoSaveConfigOption_function($preferences_url, $save_urls); ?>
    </div>
    <?php
}
include '../../include/footer.php';
