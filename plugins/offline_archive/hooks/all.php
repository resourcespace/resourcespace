<?php

include_once __DIR__ . "/../include/offline_archive_functions.php";

function HookOffline_archiveAllInitialise()
{
    $offline_archive_config = get_plugin_config('offline_archive');
    if (isset($offline_archive_config["offline_archive_archivepath"]) || isset($offline_archive_config["offline_archive_restorepath"])) {
        // Legacy configs  - remove from plugin settings
        save_removed_ui_config('offline_archive_archivepath');
        save_removed_ui_config('offline_archive_restorepath');
        unset($offline_archive_config["offline_archive_archivepath"]);
        unset($offline_archive_config["offline_archive_restorepath"]);
        set_plugin_config('offline_archive', $offline_archive_config);
    }
	check_removed_ui_config("offline_archive_archivepath");
	check_removed_ui_config("offline_archive_restorepath");
}

function HookOffline_archiveAllAddplugincronjob()
    {
    $linebreak = PHP_SAPI == "cli" ? PHP_EOL : "<br/>"; // Cron may be called from browser
    echo $linebreak . "Offline_archive plugin: running jobs" . $linebreak;
    $errors = offline_archive_run_jobs(PHP_SAPI == "cli");
    if(is_array($errors) && PHP_SAPI == "cli")
        {
        echo "Errors: " . $linebreak . implode($linebreak,$errors) . $linebreak;
        }
    else
        {
        echo "Offline archive job complete" . $linebreak;
        }
    }

function HookOffline_archiveAllMegamenu_admin_link()
{
    global $baseurl, $lang;

    if (checkperm("i")){?>
        <li title="<?php echo escape($lang["offline_archive_administer_archive-tooltip"]); ?>">
            <a href="<?php echo $baseurl ?>/plugins/offline_archive/pages/administer_archive.php" onclick="return CentralSpaceLoad(this,true);">
                <i aria-hidden="true" class="icon-archive"></i>
                <span><?php echo escape($lang["offline_archive_administer_archive"]) ?></span>
            </a>
        </li>
        <?php
    }
}

/** @return array ResourceBot guides available to the current user from the admin menu. */
function HookOffline_archiveAllResourcebot_sequences(): array
{
    if (!checkperm('i')) {
        return [];
    }
    return [
        'manage_offline_archive' => [
            'page' => 'administer_archive.php',
            'label' => 'offline_archive_administer_archive',
            'finish' => 'offline_archive_administer_archive-tooltip',
        ],
    ];
}

/**
 * Show pending restores alongside the resource details in the Info tab.
 *
 * @param array $resource Authorised resource row.
 * @return void
 */
function HookOffline_archiveAllResource_view_after_details(array $resource): void
{
    global $lang;

    if ((int) $resource['archive'] === 2 && !empty($resource['pending_restore'])) {
        echo '<p class="PageInformal">' . escape($lang['offline_archive_restore_pending']) . '</p>';
    }
}
