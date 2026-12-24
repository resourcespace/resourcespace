<?php

/**
 * Render the resource's consents using the plugin's existing read/write policy.
 *
 * @return bool False after rendering or when access is denied.
 */
function render_consentmanager_resource_rights(): bool
{
    global $lang, $baseurl_short, $ref, $k;

    if ($k != "") {
        return false;
    }

    if (!consentmanager_check_read($ref)) {
        return false;
    }

    $consents = consentmanager_get_consents($ref);
    $ids = array_column($consents, 'ref');
    $consent_states = consentmanager_consent_display_statuses($ids, (int) $ref);
    $can_unlink = consentmanager_check_write((int) $ref);
    $can_create = $can_unlink && consentmanager_check_write();
    $editable = $can_create ? consentmanager_edit_permissions($ids) : [];
    ?>
    <div class="resource-rights-list">
        <div class="resource-rights-heading">
            <h5 class="single-resource-section-heading">
                <?php echo escape($lang['consent_management']); ?>
                <?php render_help_link('plugins/consent-manager'); ?>
            </h5>
            <?php if ($can_create) { ?>
                <a href="<?php echo escape(generateURL(
                    $baseurl_short . 'plugins/consentmanager/pages/edit.php',
                    resource_view_context(),
                    [
                        'ref' => 'new',
                        'resource' => (int) $ref,
                        'collection' => getval('collection', ''),
                        'rights_panel' => 'consents',
                        'rights_create' => '1',
                    ]
                )); ?>" data-resource-content-link data-resource-content-transition="open"
                    data-resource-rights-create="consents">
                    <i class="icon-plus" aria-hidden="true"></i>
                    <?php echo escape($lang['create_new_consent']); ?>
                </a>
            <?php } ?>
        </div>
        <?php if ($consents) { ?>
            <?php render_resource_rights_table_controls(); ?>
            <div class="table">
                <div class="Listview">
                    <table class="ListviewStyle rights-table">
                        <tr class="ListviewTitleStyle">
                            <th><?php echo escape($lang["consent_id"]); ?></th>
                            <th><?php echo escape($lang["name"]); ?></th>
                            <th><?php echo escape($lang['cm_external_status']); ?></th>
                            <th><?php echo escape($lang["usage"]); ?></th>
                            <th><?php echo escape($lang["fieldtitle-expiry_date"]); ?></th>
                            <th><?php echo escape($lang["date_of_consent"]); ?></th>
                            <th><?php echo escape($lang["user_created_by"]); ?></th>

                            <?php if ($can_unlink) { ?>
                                <th>
                                    <div class="ListTools"><?php echo escape($lang["tools"]); ?></div>
                                </th>
                            <?php } ?>
                        </tr>

                        <?php foreach ($consents as $consent) { ?>
                            <tr>
                                <td><?php echo escape($consent["ref"]); ?></td>
                                <?php $consent_state = $consent_states[$consent['ref']] ?? 'active'; ?>
                                <td class="rights-table-text">
                                    <?php consentmanager_render_status_name($consent['name'], $consent_state, false); ?>
                                </td>
                                <td>
                                    <span <?php echo $consent_state === 'withdrawn' ? 'class="consent-withdrawn-status"' : ''; ?>>
                                        <?php echo escape($lang['cm_external_status_' . $consent_state]); ?>
                                    </span>
                                </td>
                                <td class="rights-table-text">
                                    <?php
                                    $mediums = trim_array(explode(', ', $consent['consent_usage']));
                                    echo escape(implode(', ', array_map(
                                        static fn($medium) => lang_or_i18n_get_translated($medium, 'consent_usage-'),
                                        $mediums
                                    )));
                                    ?>
                                </td>
                                <td>
                                    <?php echo escape($consent['expires'] == ''
                                        ? $lang['no_expiry_date'] : nicedate($consent['expires'])); ?>
                                </td>
                                <td>
                                    <?php echo escape($consent['date_of_consent'] == ''
                                        ? $lang['no_consent_date'] : nicedate($consent['date_of_consent'])); ?>
                                </td>
                                <td class="rights-table-text">
                                    <?php
                                    $created_by_user = get_user($consent['created_by']);
                                    if (is_array($created_by_user)) {
                                        echo escape($created_by_user['fullname'] == ''
                                            ? $created_by_user['username'] : $created_by_user['fullname']);
                                    }
                                    ?>
                                </td>
                                <?php if ($can_unlink) { ?>
                                    <td>
                                        <div class="ListTools resource-table-tools">
                                            <?php if ($editable[$consent['ref']] ?? false) { ?>
                                            <a href="<?php echo escape(generateURL(
                                                $baseurl_short . 'plugins/consentmanager/pages/edit.php',
                                                resource_view_context(),
                                                ['ref' => (int) $consent['ref'], 'resource' => (int) $ref]
                                            )); ?>" data-resource-content-link data-resource-content-transition="open"
                                                title="<?php echo escape($lang['action-edit']); ?>"
                                                aria-label="<?php echo escape($lang['action-edit']); ?>">
                                                <i class="icon-square-pen" aria-hidden="true"></i>
                                            </a>
                                            <?php } ?>
                                            <a href="<?php echo escape(generateURL(
                                                $baseurl_short . 'plugins/consentmanager/pages/unlink.php',
                                                resource_view_context(),
                                                ['ref' => (int) $consent['ref'], 'resource' => (int) $ref]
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
