<?php

function HookOffline_archiveTeam_homeCustomteamfunction()
    {
    global $baseurl, $lang;
    
    if (!checkperm("i")){return false;}
    ?>
    <li>
        <a href="<?php echo $baseurl ?>/plugins/offline_archive/pages/administer_archive.php" onclick="return CentralSpaceLoad(this,true)";>
            <span class="admin-page-link-icon">
                <i aria-hidden="true" class="icon-archive"></i>
            </span>
            <span class="admin-page-link-title">
                <?php echo escape($lang["offline_archive_administer_archive"]) ?>
            </span>
            <span class="admin-page-link-description">
                <?php echo escape($lang["offline_archive_administer_archive-tooltip"]); ?>
            </span>
        </a>
    </li>
    <?php
}
