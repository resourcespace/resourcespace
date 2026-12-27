<?php

declare(strict_types=1);

/** @return void Render once outside CentralSpace and the collection bar on internal pages. */
function HookResourcebotAllAfteruilayout(): void
{
    require_once __DIR__ . "/../include/access.php";
    require_once __DIR__ . "/../include/context.php";
    require_once __DIR__ . "/../include/sequences.php";

    global $lang, $baseurl_short, $css_reload_key, $resourcebot_key, $pagename;

    if (!resourcebot_allowed() || in_array($pagename, ['login', 'user_password'], true)) {
        return;
    }
    $configured = $GLOBALS['resourcebot_setup_configured'] ?? !empty($resourcebot_key);
    if (!$configured && !resourcebot_admin()) {
        return;
    }
    $caps = resourcebot_capabilities();
    $labels = array_intersect_key($lang, array_flip(RESOURCEBOT_LABELS));
    $labels['featuredcollections'] = $lang['themes'];
    $extensions = resourcebot_extensions();
    foreach ($extensions as $id => $sequence) {
        if (isset($sequence['controls'][$id])) {
            $labels[$id] = $lang[$sequence['label']];
        }
    }
    // Guide instructions are translated when a step is issued. Only send drawer strings on idle loads.
    $strings = [];
    $drawer_strings = [
        'source', 'new_tab', 'title', 'setup', 'privacy', 'welcome', 'start', 'goal', 'example', 'upload',
        'admin', 'branding', 'field_found', 'ask', 'send', 'show', 'stop', 'complete', 'resume', 'unavailable',
        'reset', 'close', 'busy', 'failure', 'limit', 'authentication', 'model_access', 'forbidden', 'quota',
        'rate', 'request', 'response_limit', 'provider', 'timeout', 'connection', 'end', 'expired', 'review',
    ];
    foreach ($drawer_strings as $name) {
        $strings[$name] = $lang['resourcebot_' . $name];
    }
    $path = get_plugin_path('resourcebot', true);
    $options = [
        'configured' => $configured,
        'endpoint' => $path . '/pages/ask.php',
        'setup' => $path . '/pages/setup.php',
        'base' => $baseurl_short . 'pages/',
        'scope' => resourcebot_scope(),
        'routes' => resourcebot_routes($caps) + array_column($extensions, 'route', 'page'),
        'actions' => array_keys(RESOURCEBOT_ACTIONS),
        'collectionActions' => array_keys(RESOURCEBOT_COLLECTION_ACTIONS),
        'accountLinks' => RESOURCEBOT_ACCOUNT_LINKS,
        'admin' => $caps['admin'],
        'needsBranding' => $caps['needsBranding'],
        'upload' => $caps['upload'],
        'screens' => RESOURCEBOT_SCREENS,
        'roles' => RESOURCEBOT_ROLES,
        'keys' => RESOURCEBOT_LABELS,
        'labels' => $labels,
        'strings' => $strings,
    ];
    ?>
    <aside id="resourcebot" aria-label="<?php echo escape($lang['resourcebot_title']); ?>"></aside>
    <script src="<?php echo escape(generateURL($path . '/js/guide.js', ['v' => $css_reload_key])); ?>"></script>
    <script>
        resourceBot(<?php echo encode_js_value($options); ?>, {<?php echo generateAjaxToken('resourcebot'); ?>});
    </script>
    <?php
}
