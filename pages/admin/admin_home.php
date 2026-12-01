<?php
include "../../include/boot.php";
include "../../include/authenticate.php";

if (!checkperm("a")) {
    exit("Permission denied.");
}

include "../../include/header.php";
?>

<div class="page-title">
    <h1><?php echo escape($lang["systemsetup"]);?></h1>
    <p>
        <?php
        echo escape(text("introtext"));
        ?>
    </p>
</div>

<div class="main-content">
    <ul class="admin-page-link-grid">
        <li>
            <a href="<?php echo $baseurl_short?>pages/admin/admin_group_management.php" onclick="return CentralSpaceLoad(this,true);" >
                <span class="admin-page-link-icon">    
                    <i aria-hidden="true" class="icon-users-round "></i>
                </span>
                <span class="admin-page-link-title">
                    <?php echo escape($lang['page-title_user_group_management']); ?>
                </span>
                <span class="admin-page-link-description">
                    <?php echo escape($lang['page-title_user_group_management-tooltip']); ?>
                </span>
            </a>
        </li>

        <li>
            <a href="<?php echo $baseurl_short?>pages/admin/admin_resource_types.php" onclick="return CentralSpaceLoad(this,true);">
                <span class="admin-page-link-icon">
                    <i aria-hidden="true" class="icon-boxes "></i>
                </span>
                <span class="admin-page-link-title">
                    <?php echo escape($lang["resource_types_manage"]); ?>
                </span>
                <span class="admin-page-link-description">
                    <?php echo escape($lang['resource_types_manage-tooltip']); ?>
                </span>
            </a>
        </li>

        <li>
            <a href="<?php echo $baseurl_short?>pages/admin/admin_resource_type_fields.php" onclick="return CentralSpaceLoad(this,true);">
                <span class="admin-page-link-icon">    
                    <i aria-hidden="true" class="icon-form "></i>
                </span>
                <span class="admin-page-link-title">
                    <?php echo escape($lang["admin_resource_type_fields"]); ?>
                </span>
                <span class="admin-page-link-description">
                    <?php echo escape($lang['admin_resource_type_fields-tooltip']); ?>
                </span>
            </a>
        </li>

        <li>
            <a href="<?php echo $baseurl_short?>pages/admin/admin_filter_manage.php" onclick="return CentralSpaceLoad(this,true);">
                <span class="admin-page-link-icon">    
                    <i aria-hidden="true" class="icon-funnel "></i>
                </span>
                <span class="admin-page-link-title">
                    <?php echo escape($lang["filter_manage"]); ?>
                </span>
                <span class="admin-page-link-description">
                    <?php echo escape($lang['filter_manage-tooltip']); ?>
                </span>
            </a>
        </li>

        <li>
            <a href="<?php echo $baseurl_short?>pages/admin/admin_report_management.php" onclick="return CentralSpaceLoad(this,true);">
                <span class="admin-page-link-icon">    
                    <i aria-hidden="true" class="icon-table "></i>
                </span>
                <span class="admin-page-link-title">
                    <?php echo escape($lang['page-title_report_management']); ?>
                </span>
                <span class="admin-page-link-description">
                    <?php echo escape($lang['page-title_report_management-tooltip']); ?>
                </span>
            </a>
        </li>

        <li>
            <a href="<?php echo $baseurl_short?>pages/admin/admin_size_management.php" onclick="return CentralSpaceLoad(this,true);">
                <span class="admin-page-link-icon">    
                    <i aria-hidden="true" class="icon-files "></i>
                </span>
                <span class="admin-page-link-title">
                    <?php echo escape($lang["page-title_size_management"]); ?>
                </span>
                <span class="admin-page-link-description">
                    <?php echo escape($lang['page-title_size_management-tooltip']); ?>
                </span>
            </a>
        </li>
        
        <?php if (checkperm("o")) { ?>
            <li>
                <a href="<?php echo $baseurl_short?>pages/admin/admin_content.php" onClick="return CentralSpaceLoad(this,true);">
                    <span class="admin-page-link-icon">    
                        <i aria-hidden="true" class="icon-file-pen-line "></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang["managecontent"]); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang['managecontent-tooltip']); ?>
                    </span>
                </a>
            </li>
        <?php } ?>
        
        <li>
            <a href="<?php echo $baseurl_short?>pages/team/team_plugins.php" onClick="return CentralSpaceLoad(this,true);">
                <span class="admin-page-link-icon">    
                    <i aria-hidden="true" class="icon-plug "></i>
                </span>
                <span class="admin-page-link-title">
                    <?php echo escape($lang["pluginssetup"]); ?>
                </span>
                <span class="admin-page-link-description">
                    <?php echo escape($lang['pluginssetup-tooltip']); ?>
                </span>
            </a>
        </li>

        <?php
        if (checkperm('a')) {
            ?>
            <li>
                <a href="<?php echo $baseurl_short; ?>pages/admin/admin_manage_slideshow.php" onClick="return CentralSpaceLoad(this, true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-images "></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang['manage_slideshow']); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang['manage_slideshow-tooltip']); ?>
                    </span>
                </a>
            </li>

            <li>
                <a href="<?php echo $baseurl_short; ?>pages/manage_jobs.php" onClick="return CentralSpaceLoad(this, true);">
                    <span class="admin-page-link-icon">                    
                        <i aria-hidden="true" class="icon-list-todo "></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang['manage_jobs']);?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang['manage_jobs-tooltip']); ?>
                    </span>
                    <span class="AdminFailedJobCountPill Pill"></span>
                </a>
            </li>
            <?php
        }

        if ('' != $mysql_bin_path && $system_download_config) { ?>
            <li>
                <a href="<?php echo $baseurl_short?>pages/admin/admin_download_config.php" onClick="return CentralSpaceLoad(this,true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-database "></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang["exportdata"]); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang['exportdata-tooltip']); ?>
                    </span>
                </a>
            </li>
            <?php
        }

        if (checkperm('a')) {
            if ($enable_remote_apis) {
                ?>
                <li>
                    <a href="<?php echo $baseurl_short?>pages/api_test.php" onClick="return CentralSpaceLoad(this,true);">
                        <span class="admin-page-link-icon">
                            <i aria-hidden="true" class="icon-stethoscope "></i>
                        </span>
                        <span class="admin-page-link-title">
                            <?php echo escape($lang["api-test-tool"]); ?>
                        </span>
                        <span class="admin-page-link-description">
                            <?php echo escape($lang['api-test-tool-tooltip']); ?>
                        </span>
                    </a>
                </li>
                <?php
            }
            ?>

            <li>
                <a href="<?php echo $baseurl_short; ?>pages/admin/tabs.php" onclick="return CentralSpaceLoad(this, true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-app-window "></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang['system_tabs']); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang['system_tabs-tooltip']); ?>
                    </span>
                </a>
            </li>

            <li>
                <a href="<?php echo $baseurl_short?>pages/check.php" onClick="return CentralSpaceLoad(this,true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-square-check "></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang["installationcheck"]); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang['installationcheck-tooltip']); ?>
                    </span>
                </a>
            </li>

            <li>
                <a href="<?php echo $baseurl_short; ?>pages/admin/admin_system_log.php" onClick="return CentralSpaceLoad(this,true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-clipboard-clock "></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang["systemlog"]); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang['systemlog-tooltip']); ?>
                    </span>
                </a>
            </li>

            <li>
                <a href="<?php echo $baseurl_short?>pages/admin/admin_system_performance.php" onClick="return CentralSpaceLoad(this,true);">
                    <span class="admin-page-link-icon">
                        <i aria-hidden="true" class="icon-zap "></i>
                    </span>
                    <span class="admin-page-link-title">
                        <?php echo escape($lang["system_performance"]); ?>
                    </span>
                    <span class="admin-page-link-description">
                        <?php echo escape($lang['system_performance-tooltip']); ?>
                    </span>
                </a>
            </li>
            <?php
        }
        hook("customadminfunction");
        ?>
    </ul>
</div>
<?php
include "../../include/footer.php";
