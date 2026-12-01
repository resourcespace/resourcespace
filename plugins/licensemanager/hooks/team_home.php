<?php

function HookLicensemanagerTeam_homeCustomteamfunction()
{
global $lang,$baseurl_short;
if (!checkperm("a") && !checkperm("lm")) {return false;}
    ?>
    <li>
        <a href="<?php echo $baseurl_short?>plugins/licensemanager/pages/list.php" onClick="return CentralSpaceLoad(this,true);">
            <span class="admin-page-link-icon">
                <i aria-hidden="true" class="icon-scroll"></i>
            </span>
            <span class="admin-page-link-title">
                <?php echo escape($lang["managelicenses"]); ?>
            </span>
            <span class="admin-page-link-description">
                <?php echo escape($lang["managelicenses-tooltip"]); ?>
            </span>
        </a>
    </li>
    <?php
}
