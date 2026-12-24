<?php

/**
 * Keep the search actions in the classic view while the tabbed view renders them in Info.
 *
 * @return bool False so other plugins can render their panels.
 */
function HookClipViewCustompanels()
{
    global $ref;

    if (empty($GLOBALS['resource_view_tabbed'])) {
        HookClipAllResource_view_after_details(['ref' => (int) $ref]);
    }
    return false;
}
