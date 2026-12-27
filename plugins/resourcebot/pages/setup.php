<?php

declare(strict_types=1);

require '../../../include/boot.php';
require '../../../include/authenticate.php';
require_once __DIR__ . '/../include/access.php';

if (!resourcebot_admin()) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
$plugin_name = 'resourcebot';
if (!in_array($plugin_name, $plugins, true)) {
    plugin_activate_for_setup($plugin_name);
}
$page_def = [config_add_text_input('resourcebot_key', $lang['resourcebot_key'], true)];
foreach (['model', 'user_limit', 'site_limit', 'rounds', 'tokens'] as $field) {
    $name = 'resourcebot_' . $field;
    $page_def[] = config_add_text_input($name, $lang[$name]);
}
if (getval('submit', '') !== '' || getval('save', '') !== '') {
    if (!enforcePostRequest(false)) {
        exit;
    }
    unset($_REQUEST["resourcebot_key"]);
    if (!resourcebot_prepare_settings($_POST)) {
        http_response_code(400);
        exit(escape($lang['error_invalid_input']));
    }
}
config_gen_setup_post($page_def, $plugin_name);
include '../../../include/header.php';
$resourcebot_setup_configured = resourcebot_api_key() !== '';
$description = $lang['resourcebot_about'] . ($resourcebot_setup_configured ? ' ' . $lang['resourcebot_saved'] : '');
$resourcebot_key = '';
config_gen_setup_html($page_def, $plugin_name, null, $lang['resourcebot_title'], description: $description);
?>
<script>
    document.getElementById("form1").addEventListener("PluginSetupAutosaveComplete", event => {
        const key = event.target.elements.resourcebot_key;
        const submitted = event.detail.get(key.name);
        if (key.value === submitted) key.value = "";
        if (submitted.trim()) {
            document.getElementById("resourcebot")?.dispatchEvent(new CustomEvent("ResourceBotConfigured", {
                detail: submitted.trim() !== "REMOVE"
            }));
        }
    });
</script>
<?php
include '../../../include/footer.php';
