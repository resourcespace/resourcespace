<?php

/**
 * Register Rights if a usage can be created or there is a record to display.
 *
 * @param array $tabs Resource view tabs to extend.
 * @param array|null $resource Current resource, or null when registering routes.
 * @return void
 */
function HookResource_usageAllResource_view_tabs(array &$tabs, ?array $resource = null): void
{
    require_once __DIR__ . '/../include/usage_functions.php';

    if ($resource === null || resource_usage_rights_available($resource)) {
        $tabs[] = 'rights';
    }
}

/**
 * Add the usage list after the existing Rights panels, regardless of plugin load order.
 *
 * @param array $panels Rights panel definitions to extend.
 * @param array $resource Current resource.
 * @return void
 */
function HookResource_usageAllResource_view_rights_panels(array &$panels, array $resource): void
{
    require_once __DIR__ . '/../include/usage_functions.php';

    if (resource_usage_can_read($resource)) {
        $panels['usage'] = [
            'label' => $GLOBALS['lang']['resource_usage'],
            'order' => 1,
            'render' => static fn() => render_resource_usage_list($resource, true),
        ];
    }
}
