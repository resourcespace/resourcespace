<?php

function HookSystem_resetAllMegamenu_system_link()
{
    global $baseurl,$lang;?>
    <li title="<?php echo escape($lang["system_reset-tooltip"]); ?>">
        <a href="<?php echo $baseurl ?>/plugins/system_reset/pages/reset.php">
            <i aria-hidden="true" class="icon-power"></i>
            <span><?php echo escape($lang["system_reset"]); ?></span>
        </a>
    </li><?php
}
