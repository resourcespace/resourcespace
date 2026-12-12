<?php

require_once dirname(__DIR__, 3) . '/include/boot.php';
require_once dirname(__DIR__, 3) . '/include/authenticate.php';
require_once dirname(__DIR__) . '/include/system_export_functions.php';

if (!system_export_allowed()) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$export = system_export_preflight();
$page_url = $baseurl_short . 'plugins/system_export/pages/system_export.php';
$download_url = $baseurl_short . 'plugins/system_export/pages/system_export_download.php';
$estimate = $export['root'] !== null && getval('estimate', '') === 'true';
$sizes = $estimate ? system_export_sizes($export['root'], $export['parts']) : null;
$size_label = static fn(?int $size): string => $size === null ? '–' : formatfilesize($size, false);

include dirname(__DIR__, 3) . '/include/header.php';
render_admin_page_header($lang['system_export_title'], [
    ['title' => $lang['systemsetup'], 'href' => $baseurl_short . 'pages/admin/admin_home.php'],
    ['title' => $lang['system_export_title']],
], description: $lang['system_export_intro']);
?>
<div class="main-content">
    <?php if ($export['root'] !== null || $export['database']) { ?>
        <p><?php echo escape($lang['system_export_failure_notice']); ?></p>
    <?php } ?>
    <h2><?php echo escape($lang['system_export_filestore']); ?></h2>
    <?php if ($export['root'] === null) { ?>
        <p role="status"><?php echo escape($lang['system_export_tar_unavailable']); ?></p>
    <?php } else { ?>
        <p><?php echo escape($lang['system_export_filestore_note']); ?></p>
        <form method="post" action="<?php echo escape($download_url); ?>">
            <?php generateFormToken('system_export'); ?>
            <button type="submit" name="export_mode" value="whole">
                <?php echo escape($lang['system_export_download_all']); ?>
            </button>
            <?php if ($sizes !== null) { ?>
                <span><?php echo escape($size_label($sizes['whole'])); ?></span>
            <?php } ?>
        </form>
    <?php } ?>

    <h2><?php echo escape($lang['system_export_database']); ?></h2>
    <?php if ($export['database']) { ?>
        <form method="post" action="<?php echo escape($download_url); ?>">
            <?php generateFormToken('system_export'); ?>
            <button type="submit" name="export_mode" value="database">
                <?php echo escape($lang['system_export_download_sql']); ?>
            </button>
        </form>
    <?php } else { ?>
        <p role="status"><?php echo escape($lang['system_export_sql_unavailable']); ?></p>
    <?php } ?>
    <p><?php echo escape($lang['system_export_snapshot_note']); ?></p>
    <?php if ($export['root'] !== null && ($export['parts']['folders'] !== [] || $export['parts']['loose'] !== [])) { ?>
        <details<?php if ($estimate) { ?> open<?php } ?>>
            <summary><?php echo escape($lang['system_export_folder_downloads']); ?></summary>
            <form method="post" action="<?php echo escape($download_url); ?>">
                <?php generateFormToken('system_export'); ?>
                <p><?php echo escape($lang['system_export_retry_note']); ?></p>
                <?php if (!$estimate) { ?>
                    <p>
                        <a href="<?php echo escape(generateURL($page_url, ['estimate' => 'true'])); ?>"
                            onclick="CentralSpaceShowProcessing(0,
                                <?php echo escape(encode_js_value($lang['system_export_estimate_starting'])); ?>);
                                return CentralSpaceLoad(this, true);">
                            <i class="icon-calculator" aria-hidden="true"></i>
                            <?php echo escape($lang['system_export_estimate_sizes']); ?>
                        </a>
                    </p>
                <?php } ?>
                <p><?php echo escape($lang['system_export_size_note']); ?></p>
                <div class="Listview">
                    <table class="ListviewStyle">
                        <thead>
                            <tr>
                                <th scope="col"><?php echo escape($lang['name']); ?></th>
                                <?php if ($sizes !== null) { ?>
                                    <th scope="col"><?php echo escape($lang['filesize']); ?></th>
                                <?php } ?>
                                <th scope="col"><?php echo escape($lang['tools']); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($export['parts']['folders'] as $folder) { ?>
                                <tr>
                                    <td><?php echo escape($folder); ?></td>
                                    <?php if ($sizes !== null) { ?>
                                        <td><?php echo escape($size_label($sizes['folders'][$folder])); ?></td>
                                    <?php } ?>
                                    <td>
                                        <button type="submit" name="export_folder" value="<?php echo escape($folder); ?>">
                                            <?php echo escape($lang['action-download']); ?>
                                        </button>
                                    </td>
                                </tr>
                            <?php } ?>
                            <?php if ($export['parts']['loose'] !== []) { ?>
                                <tr>
                                    <td><?php echo escape($lang['system_export_root_files']); ?></td>
                                    <?php if ($sizes !== null) { ?>
                                        <td><?php echo escape($size_label($sizes['root'])); ?></td>
                                    <?php } ?>
                                    <td>
                                        <button type="submit" name="export_mode" value="root">
                                            <?php echo escape($lang['action-download']); ?>
                                        </button>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </form>
        </details>
    <?php } ?>
</div>
<?php
include dirname(__DIR__, 3) . '/include/footer.php';
