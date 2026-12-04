<?php

include_once __DIR__ . '/../include/emu_api.php';

function HookEmuAllInitialise()
{
    $emu_config = get_plugin_config('emu');
    if (isset($emu_config["emu_log_directory"])) {
        // Legacy config  - remove from plugin settings
        save_removed_ui_config('emu_log_directory');
        unset($emu_config["emu_log_directory"]);
        set_plugin_config('emu', $emu_config);
    }
    check_removed_ui_config("emu_log_directory");
}

function HookEmuAllExtra_checks()
{
    $default_socket_timeout_cache = ini_get('default_socket_timeout');
    ini_set('default_socket_timeout', 5);

    $GLOBALS['use_error_exception'] = true;
    try {
        new EMuAPI($GLOBALS['emu_api_server'], $GLOBALS['emu_api_server_port']);
    } catch (Throwable $t) {
        $message['emu'] = [
            'status' => 'FAIL',
            'info' => "{$GLOBALS['lang']['emu_configuration']}: {$t->getMessage()}",
            'severity' => SEVERITY_WARNING,
            'severity_text' => $GLOBALS["lang"]["severity-level_" . SEVERITY_WARNING],
            ];
        return $message;
    }
    unset($GLOBALS['use_error_exception']);

    ini_set('default_socket_timeout', $default_socket_timeout_cache);
}

/**
 * Route identifier changes through the edit page that validates and imports mapped metadata.
 *
 * @param int $field Metadata field reference.
 * @param int $resource_type Resource type being edited.
 * @return bool Whether the full editor is required.
 */
function HookEmuAllCollection_sheet_requires_full_editor(int $field, int $resource_type): bool
{
    return (int) $GLOBALS['emu_irn_field'] === $field && in_array($resource_type, $GLOBALS['emu_resource_types']);
}
