<?php

use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\editable_source;

/**
 * Render the Edit with AI link in the legacy resource actions menu when the current user can use the source image.
 *
 * @return bool True if the menu item was rendered, false if the editor is unavailable.
 */
function HookOpenai_image_editViewAfterresourceactions()
{
    global $resource, $k, $baseurl_short, $lang;
    require_once __DIR__ . '/../include/openai_image_edit_functions.php';
    if (editable_source($resource, (string) $k) === null) {
        return false;
    }
    ?>
    <li>
        <a href="<?php echo escape(generateURL($baseurl_short . 'plugins/openai_image_edit/pages/edit.php', [
            'ref' => $resource['ref'], 'k' => $k,
        ])); ?>">
            <i class="icon-wand-sparkles"></i> <?php echo escape($lang['openai_image_edit__edit_with_ai']); ?>
        </a>
    </li>
    <?php
    return true;
}
