<?php
use Montala\ResourceSpace\UserInterfaceComponents\Icon;
$admin_menu_section_count = 1;

// capture any error admin messaging
ob_start();
if (checkperm("a")) {
    $admin_menu_section_count = 3;
    hook("megamenu_error_admin");
}
$admin_menu_errors = trim(ob_get_clean());

if (checkperm("t")) {
    # Work out free space / usage for display
    if (isset($disksize)) { # Use disk quota rather than real disk size
        $avail = $disksize * 1000 * 1000 * 1000;
        $used = get_total_disk_usage();
        $free = $avail - $used;
    } else {
        $avail = disk_total_space($storagedir);
        $free = disk_free_space($storagedir);
        $used = $avail - $free;
    }
}
?>

<section id="admin-menu-panel" hidden>
    <div id="admin-menu-content" style="--admin-menu-sections: <?php echo (int) $admin_menu_section_count; ?>">
        <button
            type="button"
            id="admin-menu-back"
            class="admin-menu-back"
            hidden
        >
            <i aria-hidden="true" class="icon-chevron-left"></i>
            <span>Back</span>
        </button>
        <div id="admin-menu-section-label" hidden></div>
        <?php if(checkperm("t")){ ?>
            <div class="admin-menu-section">
                <div class="admin-menu-section-header">
                    <a class="admin-menu-section-title" href="<?php echo $baseurl_short?>pages/team/team_home.php">
                        <i aria-hidden="true" class="icon-folder-cog"></i>
                        <span><?php echo escape($lang['teamcentre']);?></span>
                        <span class="AdminSectionCountPill Pill"></span>
                    </a>
                    <button
                        type="button"
                        class="admin-menu-section-trigger"
                        aria-label="<?php echo escape($lang['teamcentre']); ?>"
                    >
                        <i aria-hidden="true" class="icon-chevron-right"></i>
                    </button>
                </div>
                <ul class="admin-menu-links">
                    <?php if (checkperm("c")) { ?>
                        <li title="<?php echo escape($lang["manageresources-tooltip"]); ?>">
                            <a href="<?php echo $baseurl_short?>pages/team/team_resource.php" onClick="return CentralSpaceLoad(this,true);">
                                <i aria-hidden="true" class="icon-files"></i>                            
                                <span><?php echo escape($lang["manageresources"]); ?></span>
                            </a>
                        </li>
                        <?php
                    }

                    if (checkperm("R")) {
                        ?>
                        <li title="<?php echo escape($lang["managerequestsorders-tooltip"]); ?>">
                            <a href="<?php echo $baseurl_short ?>pages/team/team_request.php" onClick="return CentralSpaceLoad(this,true);">
                                <i aria-hidden="true" class="icon-message-square-text"></i>
                                <span><?php echo escape($lang["managerequestsorders"]); ?></span>
                            </a>
                            <span class="AdminRequestCountPill Pill"></span>
                        </li>
                    <?php } ?>

                    <?php if (checkperm("r") && $research_request) { ?>
                        <li title="<?php echo escape($lang["manageresearchrequests-tooltip"]); ?>">
                            <a href="<?php echo $baseurl_short?>pages/team/team_research.php" onClick="return CentralSpaceLoad(this,true);">
                                <i aria-hidden="true" class="icon-circle-question-mark"></i>
                                <span><?php echo escape($lang["manageresearchrequests"]); ?></span>
                            </a>
                            <span class="AdminResearchCountPill Pill"></span>
                        </li>
                    <?php }

                    if (checkperm('u')) {
                        ?>
                        <li title="<?php echo escape($lang["manageusers-tooltip"]); ?>">
                            <a href="<?php echo $baseurl_short; ?>pages/team/team_user.php" onClick="return CentralSpaceLoad(this, true);">
                                <i aria-hidden="true" class="icon-users-round"></i>
                                <span><?php echo escape($lang['manageusers']); ?></span>
                            </a>
                        </li>
                        <?php
                    }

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
                        <li title="<?php echo escape($lang["manage_dash_tiles-tooltip"]); ?>">
                            <a href="<?php echo $baseurl_short; ?>pages/team/team_dash_admin.php" onClick="return CentralSpaceLoad(this, true);">
                                <i aria-hidden="true" class="icon-layout-dashboard"></i>
                                <span><?php echo escape($lang['manage_dash_tiles']); ?></span>
                            </a>
                        </li>
                        <?php
                    }

                    if (checkperm('ex') || checkperm('a')) {
                        ?>
                        <li title="<?php echo escape($lang["manage_external_shares-tooltip"]); ?>">
                            <a href="<?php echo $baseurl_short; ?>pages/manage_external_shares.php" onClick="return CentralSpaceLoad(this, true);">
                                <i aria-hidden="true" class="icon-share-2"></i>
                                <span><?php echo escape($lang['manage_external_shares']); ?></span>
                            </a>
                        </li>
                        <?php
                    }
                    ?>

                    <li title="<?php echo escape($lang["rse_analytics-tooltip"]); ?>">
                        <a href="<?php echo $baseurl_short?>pages/team/team_analytics.php" onClick="return CentralSpaceLoad(this,true);">
                            <i aria-hidden="true" class="icon-chart-pie"></i>
                            <span><?php echo escape($lang["rse_analytics"]); ?></span>
                        </a>
                    </li>
                    
                    <li title="<?php echo escape($lang["viewreports-tooltip"]); ?>">
                        <a href="<?php echo $baseurl_short?>pages/team/team_report.php" onClick="return CentralSpaceLoad(this,true);">
                            <i aria-hidden="true" class="icon-file-spreadsheet"></i>
                            <span><?php echo escape($lang["viewreports"]); ?></span>
                        </a>
                    </li>
                    <?php hook("megamenu_admin_link"); ?>
                </ul>
            </div>
        <?php } ?>

        <?php if(checkperm("a")){ ?>
            <div class="admin-menu-section">
               <div class="admin-menu-section-header">
                    <a class="admin-menu-section-title" href="<?php echo $baseurl_short?>pages/admin/admin_home.php">
                        <i aria-hidden="true" class="icon-settings-2"></i>
                        <span><?php echo escape($lang['systemsetup']);?></span>
                        <span class="SystemSectionCountPill Pill"></span>
                    </a>
                    <button
                        type="button"
                        class="admin-menu-section-trigger"
                        aria-label="<?php echo escape($lang['systemsetup']); ?>"
                    >
                        <i aria-hidden="true" class="icon-chevron-right"></i>
                    </button>
                </div>
                <ul class="admin-menu-links">
                    <li title="<?php echo escape($lang['page-title_user_group_management-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_group_management.php" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-user-cog"></i>
                            <span><?php echo escape($lang['page-title_user_group_management']); ?></span>
                        </a>
                    </li>

                    <li title="<?php echo escape($lang['resource_types_manage-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_resource_types.php" onclick="return CentralSpaceLoad(this,true);">
                            <i aria-hidden="true" class="icon-boxes"></i>
                            <span><?php echo escape($lang["resource_types_manage"]); ?></span>
                        </a>
                    </li>

                    <li title="<?php echo escape($lang['admin_resource_type_fields-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_resource_type_fields.php" onclick="return CentralSpaceLoad(this,true);">
                            <i aria-hidden="true" class="icon-table"></i>
                            <span><?php echo escape($lang["admin_resource_type_fields"]); ?></span>
                        </a>
                    </li>

                    <li title="<?php echo escape($lang['filter_manage-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_filter_manage.php" onclick="return CentralSpaceLoad(this,true);">
                            <i aria-hidden="true" class="icon-funnel"></i>
                            <span><?php echo escape($lang["filter_manage"]); ?></span>
                        </a>
                    </li>

                    <li title="<?php echo escape($lang['page-title_report_management-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_report_management.php" onclick="return CentralSpaceLoad(this,true);">
                            <i aria-hidden="true" class="icon-file-cog"></i>
                            <span><?php echo escape($lang['page-title_report_management']); ?></span>
                        </a>
                    </li>

                    <li title="<?php echo escape($lang['page-title_size_management-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_size_management.php" onclick="return CentralSpaceLoad(this,true);">
                            <i aria-hidden="true" class="icon-image-upscale"></i>
                            <span><?php echo escape($lang["page-title_size_management"]); ?></span>
                        </a>
                    </li>
                    
                    <?php if (checkperm("o")) { ?>
                        <li title="<?php echo escape($lang['managecontent-tooltip']); ?>">
                            <a href="<?php echo $baseurl_short?>pages/admin/admin_content.php" onClick="return CentralSpaceLoad(this,true);">
                                <i aria-hidden="true" class="icon-monitor-cog"></i>
                                <span><?php echo escape($lang["managecontent"]); ?></span>
                            </a>
                        </li>
                    <?php } ?>
                    
                    <li title="<?php echo escape($lang['pluginssetup-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/team/team_plugins.php" onClick="return CentralSpaceLoad(this,true);">
                            <i aria-hidden="true" class="icon-plug"></i>
                            <span><?php echo escape($lang["pluginssetup"]); ?></span>
                        </a>
                    </li>

                    <li title="<?php echo escape($lang['manage_slideshow-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short; ?>pages/admin/admin_manage_slideshow.php" onClick="return CentralSpaceLoad(this, true);">
                            <i aria-hidden="true" class="icon-images"></i>
                            <span><?php echo escape($lang['manage_slideshow']); ?></span>
                        </a>
                    </li>

                    <li title="<?php echo escape($lang['manage_jobs-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short; ?>pages/manage_jobs.php" onClick="return CentralSpaceLoad(this, true);">
                            <i aria-hidden="true" class="icon-list-checks"></i>
                            <span><?php echo escape($lang['manage_jobs']);?></span>
                        </a>
                        <span class="AdminFailedJobCountPill Pill"></span>
                    </li>

                    <?php
                    if ('' != $mysql_bin_path && $system_download_config) { ?>
                        <li title="<?php echo escape($lang['exportdata-tooltip']); ?>">
                            <a href="<?php echo $baseurl_short?>pages/admin/admin_download_config.php" onClick="return CentralSpaceLoad(this,true);">
                                <i aria-hidden="true" class="icon-database"></i>
                                <span><?php echo escape($lang["exportdata"]); ?></span>
                            </a>
                        </li>
                        <?php
                    }

                    if ($enable_remote_apis) {
                        ?>
                        <li title="<?php echo escape($lang['api-test-tool-tooltip']); ?>">
                            <a href="<?php echo $baseurl_short?>pages/api_test.php" onClick="return CentralSpaceLoad(this,true);">
                                <i aria-hidden="true" class="icon-stethoscope"></i>
                                <span><?php echo escape($lang["api-test-tool"]); ?></span>
                            </a>
                        </li>
                        <?php
                    }
                    ?>

                    <li title="<?php echo escape($lang['system_tabs-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short; ?>pages/admin/tabs.php" onclick="return CentralSpaceLoad(this, true);">
                            <i aria-hidden="true" class="icon-app-window"></i>
                            <span><?php echo escape($lang['system_tabs']); ?></span>
                        </a>
                    </li>

                    <li title="<?php echo escape($lang['installationcheck-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/check.php" onClick="return CentralSpaceLoad(this,true);">
                            <i aria-hidden="true" class="icon-activity"></i>
                            <span><?php echo escape($lang["installationcheck"]); ?></span>
                        </a>
                    </li>

                    <li title="<?php echo escape($lang['systemlog-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short; ?>pages/admin/admin_system_log.php" onClick="return CentralSpaceLoad(this,true);">
                            <i aria-hidden="true" class="icon-clipboard-clock"></i>
                            <span><?php echo escape($lang["systemlog"]); ?></span>
                        </a>
                    </li>

                    <li title="<?php echo escape($lang['system_performance-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_performance.php" onClick="return CentralSpaceLoad(this,true);">
                            <i aria-hidden="true" class="icon-circle-gauge"></i>
                            <span><?php echo escape($lang["system_performance"]); ?></span>
                        </a>
                    </li>
                    <?php
                    hook("megamenu_system_link");
                    ?>
                </ul>
            </div>

            <div class="admin-menu-section">
               <div class="admin-menu-section-header">
                    <a class="admin-menu-section-title" href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php">
                        <i aria-hidden="true" class="icon-wrench"></i>
                        <span><?php echo escape($lang['systemconfig']);?></span>
                    </a>
                    <button
                        type="button"
                        class="admin-menu-section-trigger"
                        aria-label="<?php echo escape($lang['systemconfig']); ?>"
                    >
                        <i aria-hidden="true" class="icon-chevron-right"></i>
                    </button>
                </div>
                <ul class="admin-menu-links">
                    <li title="<?php echo escape($lang['systemconfig-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigGeneralSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-globe"></i>
                            <span><?php echo escape($lang['systemconfig_general']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['userpreference_user_interface']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigUserInterfaceSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-users-round"></i>
                            <span><?php echo escape($lang['userpreference_user_interface']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['annotate_annotations_and_comments_label']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigAnnotationsSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-square-pen"></i>
                            <span><?php echo escape($lang['annotate_annotations_and_comments_label']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['watermark_header']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigWatermarkSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-image-plus"></i>
                            <span><?php echo escape($lang['watermark_header']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['languageselection-tooltip']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigMultilingualSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-languages"></i>
                            <span><?php echo escape($lang['languageselection']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['searchcapability']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigSearchSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-zoom-in"></i>
                            <span><?php echo escape($lang['searchcapability']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['systemconfig_navigation']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigNavigationSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-monitor-cog"></i>
                            <span><?php echo escape($lang['systemconfig_navigation']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['collections']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigCollectionSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-folder"></i>
                            <span><?php echo escape($lang['collections']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['actions']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigActionsSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-square-check"></i>
                            <span><?php echo escape($lang['actions']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['systemconfig_sharing']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigSharingSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-share-2"></i>
                            <span><?php echo escape($lang['systemconfig_sharing']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['metadata']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigMetadataSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-form"></i>
                            <span><?php echo escape($lang['metadata']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['systemconfig_resource_view']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigResourceViewSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-wallpaper"></i>
                            <span><?php echo escape($lang['systemconfig_resource_view']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['systemconfig_uploading']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigUploadingSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-upload"></i>
                            <span><?php echo escape($lang['systemconfig_uploading']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['systemconfig_downloads']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigDownloadsSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-download"></i>
                            <span><?php echo escape($lang['systemconfig_downloads']); ?></span>
                        </a>
                    </li>                    
                    <li title="<?php echo escape($lang['systemconfig_user_accounts']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigUserAccountsSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-user-round"></i>
                            <span><?php echo escape($lang['systemconfig_user_accounts']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['systemconfig_security']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigSecuritySection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-key-round"></i>
                            <span><?php echo escape($lang['systemconfig_security']); ?></span>
                        </a>
                    </li>
                    <li title="<?php echo escape($lang['systemconfig_debug']); ?>">
                        <a href="<?php echo $baseurl_short?>pages/admin/admin_system_config.php?section=SystemConfigDebugSection" onclick="return CentralSpaceLoad(this,true);" >
                            <i aria-hidden="true" class="icon-bug-off"></i>
                            <span><?php echo escape($lang['systemconfig_debug']); ?></span>
                        </a>
                    </li>
                </ul>
            </div>
        <?php } ?>
    </div>

    <?php
    if ($admin_menu_errors !== '') {
        ?>
        <div class="admin-menu-error-row">
            <?php echo $admin_menu_errors; ?>
        </div>
        <?php
    }
    ?>

    <div class="admin-menu-info-row">
        <?php hook("megamenu_info"); ?>
        <div class="admin-menu-info-primary">
            <p id="admin-menu-service"></p>
            <?php if (checkperm("t")) { ?>
                <p>
                    <i aria-hidden="true" class="icon-hard-drive"></i>
                    <span>
                        <?php echo escape($lang["diskusage"]); ?>:
                        <?php echo round(($avail ? $used / $avail : 0) * 100, 0)?>%
                        <b><?php echo formatfilesize($used)?></b> of <b><?php echo formatfilesize($avail)?></b>
                    </span>
                </p>
            <?php } ?>
            <p id="admin-menu-trees"></p>
        </div>

        <div class="admin-menu-info-secondary">
            <a id="admin-menu-contact"></a>
            <a id="admin-menu-extranet"></a>
        </div>
    </div>
</section>

<button
    id="admin-menu-close"
    type="button"
    class="<?php echo Icon::X->value; ?>"
    aria-label="<?php echo escape($lang["close"]); ?>"
    hidden
></button>
