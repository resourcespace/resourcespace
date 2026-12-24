<?php

/**
 * Show the permitted Split PDF action in the legacy resource menu.
 *
 * @return bool Always false so other plugins can add actions.
 */
function HookPdf_splitViewAfterresourceactions()
{
    global $lang, $resource;

    require_once __DIR__ . '/../include/pdf_split_functions.php';
    $url = pdf_split_tool_url($resource);
    if ($url !== null) {
        ?>
        <li>
            <a href="<?php echo escape($url); ?>">
                <i class="icon-scissors"></i>&nbsp;<?php echo escape($lang['splitpdf']); ?>
            </a>
        </li>
        <?php
    }

    return false;
}
