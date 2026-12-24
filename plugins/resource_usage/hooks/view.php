<?php

/**
 * Keep the legacy panel available to callers using the classic resource layout.
 *
 * @return bool False so other plugins can render their panels.
 */
function HookResource_usageViewCustompanels()
{
    global $resource;
    require_once __DIR__ . '/../include/usage_functions.php';

    if (empty($GLOBALS['resource_view_tabbed']) && resource_usage_can_read($resource)) {
        require_once __DIR__ . '/rights.php';
        render_resource_usage_list($resource, false);
    }
    return false;
}
