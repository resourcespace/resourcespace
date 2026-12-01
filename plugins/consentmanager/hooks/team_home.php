<?php

function HookConsentmanagerTeam_homeCustomteamfunction()
{
    global $lang,$baseurl_short;
    if (!checkperm("a") && !checkperm("cm")) {
        return false;
    }
    ?>
    <li>
        <a href="<?php echo $baseurl_short?>plugins/consentmanager/pages/list.php" onClick="return CentralSpaceLoad(this,true);">
            <span class="admin-page-link-icon">
                <i aria-hidden="true" class="icon-user-check"></i>
            </span>
            <span class="admin-page-link-title">
                <?php echo escape($lang["manageconsent"]); ?>
            </span>
            <span class="admin-page-link-description">
                <?php echo escape($lang["manageconsent-tooltip"]); ?>
            </span>
        </a>
    </li>
    <?php
}
