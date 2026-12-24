<?php

/**
 * Render resource licences using the plugin's existing controls and permissions.
 *
 * Runs the established licence-table migration when legacy mappings are found.
 *
 * @return bool False after rendering or when record access is denied.
 */
function render_licensemanager_resource_rights(): bool
{
    global $lang, $baseurl_short, $ref, $k;

    if ($k !== '' || !licensemanager_check_read((int) $ref)) {
        return false;
    }

    # Check if it's necessary to upgrade the database structure
    include_once __DIR__ . "/../upgrade/upgrade.php";

    $licenses = licensemanager_get_licenses((int) $ref);
    if ($licenses === false) {
        return false;
    }
    $can_edit_resource = licensemanager_check_write((int) $ref);
    $editable = $can_edit_resource ? licensemanager_edit_permissions(array_column($licenses, 'ref'), (int) $ref) : [];
    ?>
    <div class="resource-rights-list">
        <div class="resource-rights-heading">
            <h5 class="single-resource-section-heading">
                <?php echo escape($lang['license_management']); ?>
                <?php render_help_link('plugins/license-manager'); ?>
            </h5>
            <?php if ($can_edit_resource) { ?>
                <a href="<?php echo escape(generateURL(
                    $baseurl_short . 'plugins/licensemanager/pages/edit.php',
                    resource_view_context(),
                    [
                        'ref' => 'new',
                        'resource' => (int) $ref,
                        'collection' => getval('collection', ''),
                        'rights_panel' => 'licenses',
                        'rights_create' => '1',
                    ]
                )); ?>" data-resource-content-link data-resource-content-transition="open"
                    data-resource-rights-create="licenses">
                    <i class="icon-plus" aria-hidden="true"></i>
                    <?php echo escape($lang['create_new_license']); ?>
                </a>
            <?php } ?>
        </div>
        <?php if ($licenses) { ?>
            <?php render_resource_rights_table_controls(); ?>
            <div class="table">
                <div class="Listview">
                    <table class="ListviewStyle rights-table">
                        <tr class="ListviewTitleStyle">
                            <th><?php echo escape($lang['license_id']); ?></th>
                            <th><?php echo escape($lang['type']); ?></th>
                            <th><?php echo escape($lang['licensor_licensee']); ?></th>
                            <th><?php echo escape($lang['indicateusagemedium']); ?></th>
                            <th><?php echo escape($lang['description']); ?></th>
                            <th><?php echo escape($lang['fieldtitle-expiry_date']); ?></th>
                            <?php if ($can_edit_resource) { ?>
                                <th>
                                    <div class="ListTools"><?php echo escape($lang['tools']); ?></div>
                                </th>
                            <?php } ?>
                        </tr>
                        <?php foreach ($licenses as $license) { ?>
                            <tr>
                                <td><?php echo escape($license['ref']); ?></td>
                                <td>
                                    <?php echo escape($license['outbound'] ? $lang['outbound'] : $lang['inbound']); ?>
                                </td>
                                <td class="rights-table-text"><?php echo escape($license['holder']); ?></td>
                                <td class="rights-table-text">
                                    <?php
                                    $mediums = trim_array(explode(', ', $license['license_usage']));
                                    echo escape(implode(', ', array_map(
                                        static fn($medium) => lang_or_i18n_get_translated($medium, 'license_usage-'),
                                        $mediums
                                    )));
                                    ?>
                                </td>
                                <td class="rights-table-text"><?php echo escape($license['description']); ?></td>
                                <td>
                                    <?php echo escape($license['expires'] == ''
                                        ? $lang['no_expiry_date'] : nicedate($license['expires'])); ?>
                                </td>
                                <?php if ($can_edit_resource) { ?>
                                    <td>
                                        <div class="ListTools resource-table-tools">
                                            <?php if ($editable[$license['ref']] ?? false) { ?>
                                            <a href="<?php echo escape(generateURL(
                                                $baseurl_short . 'plugins/licensemanager/pages/edit.php',
                                                resource_view_context(),
                                                ['ref' => (int) $license['ref'], 'resource' => (int) $ref]
                                            )); ?>" data-resource-content-link data-resource-content-transition="open"
                                                title="<?php echo escape($lang['action-edit']); ?>"
                                                aria-label="<?php echo escape($lang['action-edit']); ?>">
                                                <i class="icon-square-pen" aria-hidden="true"></i>
                                            </a>
                                            <?php } ?>
                                            <a href="<?php echo escape(generateURL(
                                                $baseurl_short . 'plugins/licensemanager/pages/unlink.php',
                                                resource_view_context(),
                                                ['ref' => (int) $license['ref'], 'resource' => (int) $ref]
                                            )); ?>" data-resource-content-link data-resource-content-transition="open"
                                                title="<?php echo escape($lang['action-unlink']); ?>"
                                                aria-label="<?php echo escape($lang['action-unlink']); ?>">
                                                <i class="icon-unlink" aria-hidden="true"></i>
                                            </a>
                                        </div>
                                    </td>
                                <?php } ?>
                            </tr>
                        <?php } ?>
                    </table>
                </div>
            </div>
        <?php } ?>
    </div>
    <?php
    return false;
}
