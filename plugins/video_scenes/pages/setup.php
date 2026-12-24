<?php

include '../../../include/boot.php';
include '../../../include/authenticate.php';

if (!checkperm('a')) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$plugin_name = 'video_scenes';
if (!in_array($plugin_name, $plugins)) {
    plugin_activate_for_setup($plugin_name);
}
include_once dirname(__DIR__) . '/include/video_scene_functions.php';

$page_def = [];
foreach (['threshold', 'api_key', 'model'] as $setting) {
    $name = 'video_scene_' . $setting;
    $page_def[] = config_add_text_input($name, $lang[$name], $setting === 'api_key');
}
$page_def[] = config_add_html(
    '<div class="Question"><button type="button" id="video-scene-test">'
    . escape($lang['video_scene_test']) . '</button> <span role="status" id="video-scene-result"></span></div>'
);
$page_def[] = config_add_boolean_select('video_scene_audio', $lang['video_scene_audio']);
$page_def[] = config_add_text_input('video_scene_audio_overlap', $lang['video_scene_audio_overlap']);
$page_def[] = config_add_text_input(
    'video_scene_prompt',
    $lang['video_scene_prompt'],
    false,
    700,
    true,
    null,
    false,
    false,
    'video_scene_prompt_help'
);
$page_def[] = config_add_single_ftype_select(
    'video_scene_search_field',
    $lang['video_scene_search_field'] . ' ' . $lang['video_scene_backfill'],
    700,
    false,
    $TEXT_FIELD_TYPES
);
// This revision's plugin form renderer supports text inputs, but not integer inputs.
$page_def[] = config_add_text_input('video_scene_timeout', $lang['video_scene_timeout']);

$invalid_config = false;
$test_connection = getval('test_connection', '') === '1';
if ($test_connection || getval('submit', '') !== '' || getval('save', '') !== '') {
    if (!enforcePostRequest(false)) {
        exit();
    }
    $settings = [];
    foreach ($page_def as $definition) {
        if ($definition[0] === 'html') {
            continue;
        }
        $settings[$definition[1]] = getval($definition[1], '');
    }
    if ($test_connection) {
        require_once RESOURCESPACE_BASE_PATH . '/include/ajax_functions.php';
        video_scene_test_connection($settings);
    }
    $invalid_config = !video_scene_valid_config($settings);
    if (!$invalid_config) {
        config_gen_setup_post($page_def, $plugin_name);
    } else {
        $error = $lang['video_scene_invalid_config'] . ' ' . $lang['video_scene_require_field'];
        if (isset($_POST['plugin_setup_version'])) {
            require_once RESOURCESPACE_BASE_PATH . '/include/ajax_functions.php';
            ajax_send_response(400, ajax_response_fail(ajax_build_message($error)));
        }
        foreach ($settings as $name => $value) {
            $GLOBALS[$name] = $value;
        }
        // The shared form renderer otherwise displays a saved notification for any save POST.
        $_POST['save'] = '';
        $_POST['submit'] = '';
    }
}

if ($invalid_config) {
    http_response_code(400);
}
include '../../../include/header.php';
?>
<link rel="stylesheet" href="<?php echo escape($baseurl_short . 'plugins/video_scenes/css/setup.css?v=1.4'); ?>">
<?php
$warning = $invalid_config
    ? '<div class="FormError" role="alert">' . escape($error) . '</div>'
    : '';
config_gen_setup_html(
    $page_def,
    $plugin_name,
    null,
    $lang['video_scene_title'],
    $warning,
    description: $lang['video_scene_intro'],
    custom_autosave: true
);
?>
<script>
    document.getElementById('video-scene-test').addEventListener('click', async function () {
        const status = document.getElementById('video-scene-result');
        const data = new FormData(this.form);
        data.set('test_connection', '1');
        this.disabled = true;
        status.textContent = '';
        try {
            const response = await fetch(this.form.action, {method: 'POST', body: data});
            status.textContent = (await response.json()).data.message;
        } catch {
            status.textContent = <?php echo encode_js_value($lang['video_scene_test_failed']); ?>;
        } finally {
            this.disabled = false;
        }
    });
</script>
<?php
include '../../../include/footer.php';
