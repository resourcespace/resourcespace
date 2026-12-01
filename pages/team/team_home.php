<?php

/**
 * Team center home page (part of Team Center)
 */

include "../../include/boot.php";
include "../../include/authenticate.php";
if (!checkperm("t")) {
    exit("Permission denied.");
}
include "../../include/header.php";
?>

<div class="page-title">
    <h1><?php echo escape($lang["teamcentre"]);?></h1>
    <p>
        <?php
        echo escape(text("introtext"));
        render_help_link('resourceadmin/quick-start-guide');
        ?>
    </p>
</div>

<div class="main-content">
    <ul class="admin-page-link-grid">
        <?php if (checkperm("c")) { ?>
            <li>
                <a href="<?php echo $baseurl_short?>pages/team/team_resource.php" onClick="return CentralSpaceLoad(this,true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-files"></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang["manageresources"]); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang["manageresources-tooltip"]); ?>
                    </span>
                </a>
            </li>
            <?php
        }

        if (checkperm("R")) {
            ?>
            <li>
                <a href="<?php echo $baseurl_short ?>pages/team/team_request.php" onClick="return CentralSpaceLoad(this,true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-shopping-cart"></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang["managerequestsorders"]); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang["managerequestsorders-tooltip"]); ?>
                    </span>
                    <span class="AdminRequestCountPill Pill"></span>
                </a>
            </li>
        <?php } ?>

        <?php if (checkperm("r") && $research_request) { ?>
            <li>
                <a href="<?php echo $baseurl_short?>pages/team/team_research.php" onClick="return CentralSpaceLoad(this,true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-circle-question-mark"></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang["manageresearchrequests"]); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang["manageresearchrequests-tooltip"]); ?>
                    </span>
                    <span class="AdminResearchCountPill Pill"></span>
                </a> 
            </li>
        <?php }

        if (checkperm('u')) {
            ?>
            <li>
                <a href="<?php echo $baseurl_short; ?>pages/team/team_user.php" onClick="return CentralSpaceLoad(this, true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-users-round"></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang['manageusers']); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang["manageusers-tooltip"]); ?>
                    </span>
                </a>
            </li>
            <?php
        }

        // Manage dash tiles
        if (
            $home_dash
            && (
                // All user tiles
                ((checkperm('h') && !checkperm('hdta')) || (checkperm('dta') && !checkperm('h')))
                // User group tiles
                || (checkperm('h') && checkperm('hdt_ug'))
            )
        ) {
            ?>
            <li>
                <a href="<?php echo $baseurl_short; ?>pages/team/team_dash_admin.php" onClick="return CentralSpaceLoad(this, true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-layout-dashboard"></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang['manage_dash_tiles']); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang["manage_dash_tiles-tooltip"]); ?>
                    </span>
                </a>
            </li>
            <?php
        }

        // Manage external shares
        if (checkperm('ex') || checkperm('a')) {
            ?>
            <li>
                <a href="<?php echo $baseurl_short; ?>pages/manage_external_shares.php" onClick="return CentralSpaceLoad(this, true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-share-2"></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang['manage_external_shares']); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang["manage_external_shares-tooltip"]); ?>
                    </span>                    
                </a>
            </li>
            <?php
        }
        ?>

        <li>
            <a href="<?php echo $baseurl_short?>pages/team/team_analytics.php" onClick="return CentralSpaceLoad(this,true);">
                <span class="admin-page-link-icon">
                    <i aria-hidden="true" class="icon-chart-pie"></i>
                </span>
                <span class="admin-page-link-title">
                    <?php echo escape($lang["rse_analytics"]); ?>
                </span>
                <span class="admin-page-link-description">
                    <?php echo escape($lang["rse_analytics-tooltip"]); ?>
                </span>
            </a>
        </li>
        
        <li>
            <a href="<?php echo $baseurl_short?>pages/team/team_report.php" onClick="return CentralSpaceLoad(this,true);">
                <span class="admin-page-link-icon">
                    <i aria-hidden="true" class="icon-table"></i>
                </span>
                <span class="admin-page-link-title">
                    <?php echo escape($lang["viewreports"]); ?>
                </span>
                <span class="admin-page-link-description">
                    <?php echo escape($lang["viewreports-tooltip"]); ?>
                </span>
            </a>
        </li>

        <?php hook("customteamfunction"); ?>

    </ul>
</div>
<?php
include "../../include/footer.php";
?>
