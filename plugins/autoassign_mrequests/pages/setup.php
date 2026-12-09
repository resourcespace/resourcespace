<?php

include '../../../include/boot.php';
include '../../../include/authenticate.php';
require_once __DIR__ . '/../include/autoassign_general.php';

if (!checkperm('a')) {
    exit(escape($lang['error-permissiondenied']));
}

$plugin_name = 'autoassign_mrequests';
if (!in_array($plugin_name, $plugins)) {
    plugin_activate_for_setup($plugin_name);
}

$feedback = '';
$add = getval('add_new', '') !== '';
$save = getval('save', '') !== '';
$delete = getval('delete', '') !== '';
if (($add || $save || $delete) && enforcePostRequest(false)) {
    $id = $add ? 0 : (int) getval('id_row', 0, true);
    if ($id > 0 || $add) {
        if ($delete && !$add) {
            autoassign_delete_mapping($id);
        } else {
            $state = static fn (): array => array_map('strval', autoassign_get_mappings($id));
            if ($save) {
                plugin_setup_autosave_begin($plugin_name, $state);
            }
            $suffix = $add ? 'new' : 'row';
            $success = autoassign_save_selection(
                $id,
                getval('recipients', [], type_check: 'is_array'),
                (int) getval('field_' . $suffix, 0, true),
                getval('field_value_' . $suffix, ''),
                $add ? (int) getval('user_new', 0, true) : (int) getval('user_id_row', 0, true)
            );
            if (!$success) {
                $feedback = $lang['autoassign_mrequests_invalid_mapping'];
                if ($save && isset($_POST['plugin_setup_version'])) {
                    db_rollback_transaction('plugin_setup', true);
                    ajax_send_response(400, ajax_response_fail(ajax_build_message($feedback)));
                }
            } elseif ($save) {
                plugin_setup_autosave_finish($plugin_name, $state);
            }
        }
    }
}

include '../../../include/header.php';

$groups = autoassign_groups();
$users = autoassign_users($groups);
$mapping_fields = autoassign_fields();
$rows = autoassign_get_mappings();
$rows[] = [
    'id' => 0, 'user_id' => null, 'user_group_id' => null, 'user_ids' => null, 'field_id' => 0, 'field_value' => '',
];
render_plugin_setup_header($lang['page-title_autoassign_mrequests_setup']);
?>
<div class="main-content BasicsBox plugin-setup-content">
    <h2><?php echo escape($lang['autoassign_mrequests_mapping_rules']); ?></h2>
    <p id="autoassign-recipient-help"><?php echo escape($lang['autoassign_mrequests_recipient_help']); ?></p>
    <?php if ($feedback !== '') { ?>
        <p role="alert"><?php echo escape($feedback); ?></p>
    <?php } ?>
    <div class="Listview">
        <table id="mappings">
            <thead>
                <tr>
                    <th scope="col"><?php echo escape($lang['autoassign_mrequests_recipients']); ?></th>
                    <th scope="col"><?php echo escape($lang['field']); ?></th>
                    <th scope="col"><?php echo escape($lang['autoassign_mrequests_value']); ?></th>
                    <th scope="col"><?php echo escape($lang['tools']); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row) {
                    $id = (int) $row['id'];
                    $new = $id === 0;
                    $form = $new ? 'form1' : 'mapping-' . $id;
                    $suffix = $new ? 'new' : 'row';
                    $selected = autoassign_mapping_users($row);
                    $group = $row['user_ids'] === '[]' ? (int) $row['user_group_id'] : 0;
                    ?>
                    <tr>
                        <td>
                            <select class="MultiSelect" name="recipients[]"
                                form="<?php echo escape($form); ?>" multiple size="4"
                                aria-label="<?php echo escape($lang['autoassign_mrequests_recipients']); ?>"
                                aria-describedby="autoassign-recipient-help">
                                <optgroup label="<?php echo escape($lang['autoassign_mrequests_groups']); ?>">
                                    <?php foreach ($groups as $ref => $details) { ?>
                                        <option value="g<?php echo (int) $ref; ?>"
                                            <?php echo $group === $ref ? 'selected' : ''; ?>>
                                            <?php echo escape($details['name']); ?>
                                        </option>
                                    <?php } ?>
                                </optgroup>
                                <optgroup label="<?php echo escape($lang['users']); ?>">
                                    <?php foreach ($users as $ref => $details) { ?>
                                        <option value="u<?php echo (int) $ref; ?>"
                                            <?php echo in_array($ref, $selected) ? 'selected' : ''; ?>>
                                            <?php
                                            echo escape($details['fullname'] . ' (' . $details['username'] . ')');
                                            ?>
                                        </option>
                                    <?php } ?>
                                </optgroup>
                            </select>
                        </td>
                        <td>
                            <select name="field_<?php echo escape($suffix); ?>" form="<?php echo escape($form); ?>"
                                aria-label="<?php echo escape($lang['field']); ?>">
                                <option value=""></option>
                                <?php foreach ($mapping_fields as $field => $title) { ?>
                                    <option value="<?php echo (int) $field; ?>"
                                        <?php echo $field == $row['field_id'] ? 'selected' : ''; ?>>
                                        <?php echo escape(i18n_get_translated($title)); ?>
                                    </option>
                                <?php } ?>
                            </select>
                        </td>
                        <td>
                            <input type="text" name="field_value_<?php echo escape($suffix); ?>"
                                aria-label="<?php echo escape($lang['autoassign_mrequests_value']); ?>"
                                form="<?php echo escape($form); ?>"
                                value="<?php echo escape($row['field_value']); ?>">
                        </td>
                        <td>
                            <form id="<?php echo escape($form); ?>" method="post">
                                <?php generateFormToken($form); ?>
                                <?php if ($new) { ?>
                                    <button type="submit" name="add_new" value="yes">
                                        <?php echo escape($lang['autoassign_mrequests_add_mapping']); ?>
                                    </button>
                                <?php } else { ?>
                                    <?php render_plugin_setup_autosave(
                                        $plugin_name,
                                        $form,
                                        static fn (): array => array_map('strval', $row)
                                    ); ?>
                                    <input type="hidden" name="id_row" value="<?php echo $id; ?>">
                                    <noscript>
                                        <button type="submit" name="save" value="yes">
                                            <?php echo escape($lang['save']); ?>
                                        </button>
                                    </noscript>
                                    <button type="submit" name="delete" value="yes">
                                        <?php echo escape($lang['action-delete']); ?>
                                    </button>
                                <?php } ?>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../../../include/footer.php'; ?>
