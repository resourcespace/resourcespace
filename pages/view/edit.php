<?php

include_once __DIR__ . '/../../include/boot.php';
$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
include_once __DIR__ . '/../../include/authenticate.php';
include_once __DIR__ . '/../../include/image_processing.php';

// Resolve and authorise the resource before rendering fields or handling a save.
$resource = get_resource_view_resource($ref);
if (
    (getval('k', '') !== '' && !internal_share_access())
    || !get_edit_access($ref, $resource['archive'], $resource)
) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
if ($resource['lock_user'] > 0 && $resource['lock_user'] != $userref) {
    http_response_code(403);
    exit(escape(get_resource_lock_message($resource['lock_user'])));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    require_resource_view($ref, 'info', false, false, 'edit');
}

// Apply the same type/extension restrictions as the legacy edit selector.
$resource_types = [];
foreach (get_resource_types() as $type) {
    $current = (int) $type['ref'] === (int) $resource['resource_type'];
    $allowed_mime_types = trim((string) $type['allowed_extensions']) !== ''
        ? array_map('allowed_type_mime', explode(',', mb_strtolower($type['allowed_extensions'])))
        : [];
    if (
        !acl_can_edit_resource_of_type((int) $type['ref'])
        || (!$current && $resource['file_extension'] !== '' && $allowed_mime_types !== []
            && !in_array(allowed_type_mime(mb_strtolower($resource['file_extension'])), $allowed_mime_types))
    ) {
        continue;
    }
    $resource_types[(int) $type['ref']] = $type['name'];
}
$can_adjust_previews = !checkperm('F*') && !resource_file_readonly($ref);
$preview_message = '';
$refresh_preview = false;

// Initialise the shared field renderers for single-resource editing.
$use = $ref;
$multiple = $is_template = $upload_review_mode = false;
$collapsible_sections = false;
$autosave = getval('autosave', '') !== '';
$check_edit_checksums = true;
$original_fields = $original_nodes = $locked_fields = $required_fields_exempt = [];
$errors = $save_errors = [];
$extra = '';
// Order fields independently of tab assignments; sections supply global precedence.
$fields = get_resource_field_data($ref, false, !hook('customgetresourceperms'), null, '', true) ?: [];
$groups = resource_view_edit_field_groups($fields, $tabs_on_edit);

$back_params = resource_view_context();
unset($back_params['go'], $back_params['curpos']);
$back_url = generateURL($baseurl_short . 'pages/view/info.php', $back_params, ['ref' => $ref]);

if (getval('submitted', '') !== '') {
    enforcePostRequest(true);
    $tweak = getval('tweak', '');
    $requested_type = getval('resource_type', (string) $resource['resource_type']);
    if (!is_scalar($requested_type) || !ctype_digit((string) $requested_type)) {
        http_response_code(400);
        exit(escape($lang['error_invalid_input']));
    }
    $requested_type = (int) $requested_type;
    $type_changed = !$autosave && $requested_type !== (int) $resource['resource_type'];
    if ($type_changed && !isset($resource_types[$requested_type])) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    if ($autosave && (!$edit_autosave || $tweak !== '')) {
        http_response_code(400);
        exit(escape($lang['error_invalid_input']));
    }
    if ($tweak !== '') {
        if (!$can_adjust_previews) {
            http_response_code(403);
            exit(escape($lang['error-permissiondenied']));
        }
        if (!in_array($tweak, ['rotateclock', 'rotateanti', 'gammaplus', 'gammaminus', 'restore'], true)) {
            http_response_code(400);
            exit(escape($lang['error_invalid_input']));
        }
        if ($tweak === 'restore') {
            $result = start_previews($ref);
            $preview_message = $result === 2 ? $lang['recreatepreviews_pending'] : '';
            $success = $result > 0;
        } else {
            $success = tweak_preview_images(
                $ref,
                $tweak === 'rotateclock' ? 270 : ($tweak === 'rotateanti' ? 90 : 0),
                $tweak === 'gammaplus' ? 1.3 : ($tweak === 'gammaminus' ? 0.7 : 0),
                $resource['preview_extension'],
                -1,
                $resource['file_extension']
            );
        }
        hook('moretweakingaction', '', [$tweak, $ref, $resource]);
        if (!$success) {
            $save_errors['tweak'] = $lang['error'];
        }
        $refresh_preview = $success;
    } elseif ($type_changed && getval('resource_type_checksum', '') != $resource['resource_type']) {
        $save_errors['resource_type'] = $lang['resourcetype'] . ': ' . $lang['save-conflict-error'];
    } else {
        hook('editbeforesave');
        $editable_fields = [];
        foreach ($groups as $group) {
            $editable_fields = array_merge($editable_fields, array_column($group, 'ref'));
        }
        if ($autosave) {
            $autosave_field = getval('autosave_field', '');
            if (
                !is_scalar($autosave_field) || !ctype_digit((string) $autosave_field)
                || !in_array((int) $autosave_field, $editable_fields)
            ) {
                http_response_code(400);
                exit(escape($lang['error_invalid_input']));
            }
            $autosave_field = (int) $autosave_field;
            $editable_fields = [$autosave_field];
        }
        // Metadata autosaves must leave controls that are saved with the form alone.
        $settings = $autosave ? [] : getval('resource_settings', [], false, 'is_array');
        $save_errors = save_resource_data($ref, false, $editable_fields, $settings);
        if (!$autosave && $save_errors === true && $type_changed && !update_resource_type($ref, $requested_type)) {
            $save_errors = ['resource_type' => $lang['error']];
        }
        if (!$autosave && $save_errors === true) {
            header('Content-Type: application/json');
            // Re-enter the editor so new resource-type configuration is loaded from scratch.
            echo json_encode(['redirecturl' => $type_changed ? resource_view_content_url($ref, 'edit') : $back_url]);
            exit();
        }
    }
    if ($autosave) {
        $checksums = $save_errors === true ? $new_checksums : [];
        if ($save_errors !== true && isset($new_checksums[$autosave_field])) {
            // The save helper can calculate a checksum before validation has finished.
            // Advance only to the attempted value, and only if it actually persisted.
            $submitted_checksum = getval('field_' . $autosave_field . '_checksum', '');
            $attempted_checksum = $new_checksums[$autosave_field];
            if ($submitted_checksum !== '' && $submitted_checksum !== $attempted_checksum) {
                $field_type = array_column($fields, 'type', 'ref')[$autosave_field];
                if ($field_type === FIELD_TYPE_DATE_RANGE || in_array($field_type, $FIXED_LIST_FIELD_TYPES, true)) {
                    $stored_checksum = md5(implode(',', get_resource_nodes($ref, $autosave_field, false, SORT_ASC)));
                } else {
                    $nodes = get_resource_nodes($ref, $autosave_field, true);
                    $value = implode(', ', array_column($nodes, 'name'));
                    if (!in_array($field_type, $DATE_FIELD_TYPES, true)) {
                        $value = trim(preg_replace('/\s\s+/', ' ', $value));
                    }
                    $stored_checksum = md5($value);
                }
                if ($stored_checksum === $attempted_checksum) {
                    $checksums[$autosave_field] = $attempted_checksum;
                }
            }
        }
        header('Content-Type: application/json');
        echo json_encode([
            'result' => $save_errors === true ? 'SAVED' : 'ERROR',
            'errors' => $save_errors === true ? [] : $save_errors,
            'checksums' => $checksums,
        ]);
        exit();
    }
    $resource = get_resource_data($ref, false);
    $show_error = true;
    $fields = get_resource_field_data($ref, false, !hook('customgetresourceperms'), null, '', true) ?: [];
    $groups = resource_view_edit_field_groups($fields, $tabs_on_edit);
}

$all_selected_nodes = get_resource_nodes($ref);
$tab_names = get_tab_name_options();
$settings_enabled = !resource_file_readonly($ref) && upload_share_active() === false;
$settings_options = $settings_enabled ? get_resource_edit_settings_options($resource) : ['status' => [], 'access' => []];
$edit_relationships = $settings_enabled && $enable_related_resources;
$related_resources = $edit_relationships ? get_editable_relationship_targets(get_related_resources($ref)) : [];
$custom_groups = isset($settings_options['access'][RESOURCE_ACCESS_CUSTOM_GROUP])
    ? get_resource_edit_custom_groups($ref)
    : [];
$metadata_sections = [];
foreach (['global', 'specific'] as $section) {
    $section_fields = array_filter(
        $fields,
        static fn(array $field): bool => (bool) $field['global'] === ($section === 'global')
    );
    $section_groups = resource_view_edit_field_groups($section_fields, $tabs_on_edit);
    if ($section_groups === []) {
        continue;
    }
    $prefix = 'resource-edit-' . $ref . '-' . $section . '-';
    $tabs = [];
    foreach ($section_groups as $tab => $group) {
        $tabs[$prefix . $tab] = $tab_names[$tab] ?? $lang['metadata'];
    }
    $selected = $prefix . (int) getval('metadata_tab', 0, true);
    if (!isset($tabs[$selected])) {
        $selected = (string) array_key_first($tabs);
    }
    // Each section independently reveals its first invalid field.
    foreach ($section_groups as $tab => $group) {
        if (array_intersect(array_keys($save_errors), array_column($group, 'ref')) !== []) {
            $selected = $prefix . $tab;
            break;
        }
    }
    $metadata_sections[$section] = [
        'groups' => $section_groups, 'tabs' => $tabs, 'selected' => $selected, 'prefix' => $prefix,
    ];
}

?>
<section class="resource-content resource-edit"
    <?php echo $refresh_preview ? 'data-resource-preview-refresh="true"' : ''; ?>>
    <template data-resource-header-status><?php render_resource_header_status((int) $resource['archive']); ?></template>
    <div class="resource-content-manager resource-edit-scroll">
        <p>
            <a href="<?php echo escape($back_url); ?>" data-resource-content-link>
                <i class="icon-arrow-left" aria-hidden="true"></i>
                <?php echo escape($lang['backtoresourceview']); ?>
            </a>
        </p>
        <div class="resource-content-heading">
            <h5 class="single-resource-section-heading"><?php echo escape($lang['action-editmetadata']); ?></h5>
        </div>
        <?php if ($save_errors !== []) { ?>
            <div class="FormError" role="alert">
                <?php foreach ($save_errors as $error) { ?>
                    <p><?php echo escape(strip_tags((string) $error)); ?></p>
                <?php } ?>
            </div>
        <?php } ?>
        <form
            id="resource-edit-form-<?php echo (int) $ref; ?>"
            class="resource-edit-form"
            method="post"
            action="<?php echo escape(resource_view_content_url($ref, 'edit')); ?>"
            data-resource-content-form
            data-autosave="<?php echo $edit_autosave ? '1' : '0'; ?>"
            data-ctrls-to-save="<?php echo $ctrls_to_save ? '1' : '0'; ?>"
            data-saving-text="<?php echo escape($lang['saving']); ?>"
            data-saved-text="<?php echo escape($lang['saved']); ?>"
            data-save-error-text="<?php echo escape($lang['save-error']); ?>"
        >
            <div class="Question field-input" id="question_resourceid">
                <div class="Label">
                    <label class="form-input-label" for="resource-id"><?php echo escape($lang['resourceid']); ?></label>
                </div>
                <div class="field">
                    <output id="resource-id"><?php echo (int) $ref; ?></output>
                </div>
            </div>
            <?php generateFormToken('mainform'); ?>
            <input type="hidden" name="submitted" value="true">
            <?php hook('beforeimagecorrection'); ?>
            <?php if ($can_adjust_previews) { ?>
                <div class="Question field-input" id="question_imagecorrection">
                    <div class="Label">
                        <label class="form-input-label" for="tweak">
                            <?php echo escape($lang['imagecorrection']); ?>
                        </label>
                        <label class="form-input-help-text" for="tweak">
                            <?php echo escape($lang['previewthumbonly']); ?>
                        </label>
                    </div>
                    <div class="field">
                        <?php if ($preview_message !== '') { ?>
                            <p role="status"><?php echo escape($preview_message); ?></p>
                        <?php } ?>
                        <select class="stdwidth" name="tweak" id="tweak" onchange="this.form.requestSubmit();">
                            <option value=""><?php echo escape($lang['select']); ?></option>
                            <?php if ((int) $resource['has_image'] !== RESOURCE_PREVIEWS_NONE) { ?>
                                <option value="<?php
                                echo $image_rotate_reverse_options ? 'rotateanti' : 'rotateclock'; ?>">
                                    <?php echo escape($lang['rotateclockwise']); ?>
                                </option>
                                <option value="<?php
                                echo $image_rotate_reverse_options ? 'rotateclock' : 'rotateanti'; ?>">
                                    <?php echo escape($lang['rotateanticlockwise']); ?>
                                </option>
                                <option value="gammaplus"><?php echo escape($lang['increasegamma']); ?></option>
                                <option value="gammaminus"><?php echo escape($lang['decreasegamma']); ?></option>
                            <?php } ?>
                            <option value="restore"><?php
                                echo escape($lang[(int) $resource['has_image'] === RESOURCE_PREVIEWS_NONE
                                    ? 'retrypreviews' : 'recreatepreviews']); ?></option>
                        </select>
                        <div class="clearerleft"></div>
                    </div>
                </div>
                <?php
            }
            hook('editbefresmetadata');
            if (!hook('replaceedittype')) {
                ?>
                <div class="Question field-input" id="question_resourcetype">
                    <div class="Label">
                        <label class="form-input-label" for="resourcetype">
                            <?php echo escape($lang['resourcetype']); ?>
                        </label>
                    </div>
                    <div class="field">
                        <input type="hidden" name="resource_type_checksum"
                            value="<?php echo (int) $resource['resource_type']; ?>">
                        <select class="stdwidth" name="resource_type" id="resourcetype" onchange="
                            if (confirm(<?php echo escape(encode_js_value($lang['editresourcetypewarning'])); ?>)) {
                                this.form.requestSubmit();
                            } else {
                                this.value = <?php echo (int) $resource['resource_type']; ?>;
                            }
                        ">
                            <?php foreach ($resource_types as $type_ref => $type_name) { ?>
                                <option value="<?php echo (int) $type_ref; ?>"
                                    <?php echo $type_ref === (int) $resource['resource_type'] ? 'selected' : ''; ?>
                                ><?php echo escape($type_name); ?></option>
                            <?php } ?>
                        </select>
                        <div class="clearerleft"></div>
                    </div>
                </div>
            <?php } ?>
            <?php if ($metadata_sections !== []) { ?>
                <h5 class="single-resource-section-heading resource-edit-heading">
                    <?php echo escape($lang['resourcemetadata']); ?>
                </h5>
            <?php } ?>
            <?php foreach ($metadata_sections as $section => $section_data) {
                $tabs = $section_data['tabs'];
                $selected = $section_data['selected'];
                ?>
                <section class="resource-edit-metadata-section"
                    data-resource-edit-section="<?php echo escape($section); ?>">
                    <?php if ($section === 'specific') { ?>
                        <h5 class="single-resource-section-heading resource-edit-heading"><?php
                            echo escape(str_replace(
                                '%resourcetype',
                                get_resource_type_name($resource['resource_type']),
                                $lang['resource_type_specific_fields']
                            )); ?></h5>
                    <?php } ?>
                    <?php if ($tabs_on_edit) {
                        render_segmented_control($tabs, $lang['metadata'], $selected);
                    } ?>
                    <?php foreach ($section_data['groups'] as $tab => $group) {
                        $panel = $section_data['prefix'] . $tab;
                        ?>
                        <div
                            id="<?php echo escape($panel); ?>"
                            class="resource-metadata-panel"
                            data-segmented-panel
                            <?php if ($tabs_on_edit && count($tabs) > 1) { ?>
                                role="tabpanel"
                                aria-labelledby="<?php echo escape($panel . '-tab'); ?>"
                                tabindex="0"
                            <?php } ?>
                            <?php echo $tabs_on_edit && $panel !== $selected ? 'hidden' : ''; ?>
                        >
                            <?php
                            $extra = '';
                            foreach ($group as $index => $field) {
                                node_field_options_override($field);
                                $field['field_input'] = true;
                                display_field($index, $field, false, true);
                            }
                            echo $extra;
                            ?>
                        </div>
                    <?php } ?>
                </section>
            <?php } ?>
            <input type="hidden" name="exemptfields"
                value="<?php echo escape(implode(',', $required_fields_exempt)); ?>">
            <?php hook('endofmetadataaddcustomfield'); ?>
            <section>
                <h5 class="single-resource-section-heading resource-edit-heading">
                    <?php echo escape($lang['statusandrelationships']); ?>
                </h5>
                <?php foreach (['status' => 'archive', 'access' => 'access'] as $control => $column) {
                    $choices = $settings_options[$control];
                    $value = (int) $resource[$column];
                    $label = $control === 'status'
                        ? ($lang['status' . $value] ?? $value)
                        : ($lang['access' . $value] ?? $lang['accessinvalid']);
                    ?>
                    <div class="Question field-input">
                        <label for="resource-edit-<?php echo escape($control); ?>">
                            <?php echo escape($lang[$control]); ?>
                        </label>
                        <?php if (count($choices) > 1 || ($control === 'access' && $custom_groups !== [])) { ?>
                            <input type="hidden" name="resource_settings[<?php echo escape($control); ?>_checksum]"
                                value="<?php echo $value; ?>">
                            <select id="resource-edit-<?php echo escape($control); ?>"
                                name="resource_settings[<?php echo escape($control); ?>]"
                                <?php if ($control === 'access' && $custom_groups !== []) { ?>
                                    onchange="
                                        const groups = this.form.querySelector('[data-resource-custom-access]');
                                        const customAccess = '<?php echo RESOURCE_ACCESS_CUSTOM_GROUP; ?>';
                                        if (this.value !== customAccess && this.dataset.initialAccess === customAccess
                                            && !confirm(<?php echo escape(encode_js_value(
                                                $lang['confirm_remove_custom_usergroup_access']
                                            )); ?>)) {
                                            this.value = this.dataset.initialAccess;
                                        }
                                        groups.hidden = groups.disabled = this.value !== customAccess;
                                    " data-initial-access="<?php echo $value; ?>"
                                <?php } ?>
                            >
                                <?php foreach ($choices as $option => $name) { ?>
                                    <option value="<?php echo (int) $option; ?>"
                                        <?php echo (int) $option === $value ? 'selected' : ''; ?>>
                                        <?php echo escape($name); ?>
                                    </option>
                                <?php } ?>
                            </select>
                        <?php } else { ?>
                            <div id="resource-edit-<?php echo escape($control); ?>"><?php echo escape($label); ?></div>
                        <?php } ?>
                        <?php if ($control === 'access' && $custom_groups !== []) { ?>
                            <fieldset class="resource-edit-custom-access" data-resource-custom-access
                                aria-label="<?php echo escape($lang['access3']); ?>"
                                <?php if ($value !== RESOURCE_ACCESS_CUSTOM_GROUP) { ?>hidden disabled<?php } ?>>
                                <?php foreach ($custom_groups as $group_ref => $group) { ?>
                                    <div class="Question field-input">
                                        <label for="resource-edit-access-<?php echo $group_ref; ?>">
                                            <?php echo escape($group['name']); ?>
                                        </label>
                                        <select id="resource-edit-access-<?php echo $group_ref; ?>"
                                            name="resource_settings[custom_access][<?php echo $group_ref; ?>]"
                                            <?php echo $group['editable'] ? '' : 'disabled'; ?>>
                                            <?php foreach ([RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED,
                                                RESOURCE_ACCESS_CONFIDENTIAL] as $option) { ?>
                                                <option value="<?php echo $option; ?>"
                                                    <?php echo $option === $group['access'] ? 'selected' : ''; ?>>
                                                    <?php echo escape($lang['access' . $option]); ?>
                                                </option>
                                            <?php } ?>
                                        </select>
                                    </div>
                                <?php } ?>
                            </fieldset>
                        <?php } ?>
                    </div>
                    <?php
                } ?>
                <?php if ($edit_relationships) { ?>
                    <div class="Question field-input">
                        <label for="resource-edit-related"><?php echo escape($lang['relatedresources']); ?></label>
                        <input type="hidden" name="resource_settings[related_checksum]"
                            value="<?php echo escape(md5(implode(',', $related_resources))); ?>">
                        <textarea id="resource-edit-related" name="resource_settings[related]" rows="3"
                            ><?php echo escape(implode(', ', $related_resources)); ?></textarea>
                    </div>
                <?php } ?>
            </section>
        </form>
    </div>
    <div class="resource-edit-save button">
        <input type="submit" form="resource-edit-form-<?php echo (int) $ref; ?>"
            value="<?php echo escape($lang['save']); ?>">
        <span class="resource-edit-status" role="status" aria-live="polite"></span>
    </div>
</section>
