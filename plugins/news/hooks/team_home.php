<?php

function HookNewsTeam_homeCustomteamfunction()
    {
    global $baseurl, $lang;
    if (!checkperm("o")) {return false;}
    ?>
    <li>
        <a href="<?php echo $baseurl ?>/plugins/news/pages/news_edit.php">
            <span class="admin-page-link-icon">
                <i aria-hidden="true" class="icon-newspaper"></i>
            </span>
            <span class="admin-page-link-title">
                <?php echo escape($lang["news_manage"]); ?>
            </span>
            <span class="admin-page-link-description">
                <?php echo escape($lang["news_manage-tooltip"]); ?>
            </span>
        </a>
    </li>
    <?php
}
