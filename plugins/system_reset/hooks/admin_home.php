<?php

function HookSystem_resetAdmin_homeCustomadminfunction()
    {
    global $baseurl,$lang;
    ?>
    <li>
        <a href="<?php echo $baseurl ?>/plugins/system_reset/pages/reset.php">
            <span class="admin-page-link-icon">
                <i aria-hidden="true" class="icon-eraser"></i>
            </span>
            <span class="admin-page-link-title">
                <?php echo escape($lang["system_reset"]); ?>
            </span>
            <span class="admin-page-link-description">
                <?php echo escape($lang["system_reset-tooltip"]); ?>
            </span>
        </a>
    </li>
    <?php
}
