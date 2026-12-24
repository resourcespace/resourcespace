<?php
include "../../../include/boot.php";
include_once "../../../include/authenticate.php";
include_once "../include/file_functions.php";

$submitted = getval('submitted', '') !== '';
if ($submitted && !enforcePostRequest(getval('ajax', false))) {
    exit;
}
// Keep malformed IDs distinct from a missing ref or resource.
$ref = getval('ref', 'new', false, static fn($value): bool => true);
$resource = getval('resource', '', false, static fn($value): bool => true);
if (
    !in_array('consentmanager', $plugins, true)
    || ($ref !== 'new' && !is_positive_int_loose($ref))
    || ($resource !== '' && !is_positive_int_loose($resource))
    || !consentmanager_check_write()
    || ($resource !== '' && !consentmanager_check_write((int) $resource))
) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

if ($ref !== 'new' && consentmanager_external_immutable((int) $ref)) {
    try {
        $evidence = consentmanager_external_record((int) $ref);
    } catch (Throwable $e) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    include __DIR__ . '/../include/external_record.php';
    exit;
}
if ($ref !== 'new') {
    $consent = consentmanager_get_consent((int) $ref);
    if (!$consent || !consentmanager_can_edit_resources($consent['resources'])) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
}

[$in_panel, $url_params, $redirect_url] = resource_rights_form_context(
    (int) $resource,
    'consents',
    $baseurl_short . 'plugins/consentmanager/pages/list.php'
);

if ($submitted) {
    // An array would otherwise become an empty string and clear all links.
    $requested_resources = getval('resources', '', false, static fn($value): bool => true);
    if (!is_string($requested_resources)) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }

    # Construct expiry date
    $expires = getval("expires","");

    if ($expires == "") {
        $expires = null;
    }

    # Construct date of birth
    $date_of_birth = getval("date_of_birth", null);

    if ($date_of_birth == "") {
        $date_of_birth = null;
    }

    # Construct date of consent
    $date_of_consent = getval("date_of_consent", null);

    if ($date_of_consent == "") {
        $date_of_consent = null;
    }

    # Construct usage
    $consent_usage = "";
    if (isset($_POST["consent_usage"])) {
        $consent_usage = join(", ", $_POST["consent_usage"]);
    }

    # No expiry date ticked? Insert null
    if (getval("no_expiry_date", "") == "yes") {
        $expires = null;
    }

    $ref = consentmanager_save_record((int) $ref, [
        getval('name', ''),
        $date_of_birth,
        getval('address', ''),
        getval('parent_guardian_name', ''),
        getval('email', ''),
        getval('telephone', ''),
        $consent_usage,
        getval('notes', ''),
        $date_of_consent,
        $expires,
    ], $requested_resources);
    if ($ref === false) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    $file_path = get_consent_file_path($ref);

    # Handle file upload
    global $banned_extensions;
    if (isset($_FILES["file"]) && $_FILES["file"]["tmp_name"] != "") {
        $process_file_upload = process_file_upload($_FILES['file'], new SplFileInfo($file_path), []);

        if ($process_file_upload['success']) {
            ps_query("UPDATE consent set file= ? where ref= ?", ['s', $_FILES["file"]["name"], 'i', $ref]);
        } else {
            $upload_error = match ($process_file_upload['error']) {
                ProcessFileUploadErrorCondition::InvalidExtension => str_replace(
                    '[filetype]',
                    parse_filename_extension($_FILES['file']['name']),
                    $lang['error_upload_invalid_file']
                ),
                default => $process_file_upload['error']->i18n($lang),
            };
            if (!$in_panel) {
                error_alert($upload_error);
                exit();
            }
        }
    } elseif (!empty($_POST['clear_file'])) {
        if (file_exists($file_path)) {
            unlink($file_path);
        }
        ps_query("UPDATE consent set file='' where ref= ?", ['i', $ref]);
    }

    if (!isset($upload_error)) {
        redirect($redirect_url);
    }

    // The consent was saved before the upload failed. Reload it for the panel retry.
    $consent = consentmanager_get_consent($ref);
    if (!$consent || !consentmanager_can_edit_resources($consent['resources'])) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
}

# Fetch consent data
if ($ref == "new") {
    # Set default values for the creation of a new record.
    $consent = array(
        "name" => "",
        "date_of_birth" => "",
        "address" => "",
        "parent_guardian_name" => "",
        "email" => "",
        "telephone" => "",
        "consent_usage" => "",
        "notes" => "",
        "date_of_consent" => "",
        "expires" => "",
        "file" => ""
        );
    if ($resource == "") {
        $resources = array();
    } else {
        $resources = array($resource);
    }
} else {
    $resources = $consent["resources"];

    $created_by_user = get_user($consent['created_by']);
}

if (!$in_panel) {
    include "../../../include/header.php";
}
$title = $ref === 'new' ? $lang['new_consent'] : $lang['edit_consent'];
if ($in_panel) {
    ?>
    <div class="resource-content resource-rights-editor resource-plugin-form"
        data-resource-slide-side="right">
        <p>
            <a href="<?php echo escape($redirect_url); ?>" data-resource-content-link data-resource-content-transition="close"
                onclick="return CentralSpaceLoad(this, true);">
                <i class="icon-arrow-left" aria-hidden="true"></i>
                <?php echo escape(str_replace('%area', $lang['consent_management'], $lang['back_to'])); ?>
            </a>
        </p>
        <h1 tabindex="-1"><?php echo escape($ref === 'new' ? $lang['create_new_consent'] : $title); ?></h1>
    <?php
} elseif ($resource !== '') {
    ?>
    <div class="BasicsBox resource-plugin-form">
        <p><a href="<?php echo escape($redirect_url); ?>" onclick="return CentralSpaceLoad(this, true);">
            <?php echo LINK_CARET_BACK . escape($lang['backtoresourceview']); ?>
        </a></p>
        <h1><?php echo escape($title); ?></h1>
    <?php
} else {
    $is_admin = checkperm('t');
    render_admin_page_header($title, [
        [
            'title' => $is_admin ? $lang['teamcentre'] : $lang['home'],
            'href' => $baseurl_short . ($is_admin ? 'pages/team/team_home.php' : 'pages/home.php'),
        ],
        ['title' => $lang['manageconsents'], 'href' => $redirect_url],
        ['title' => $title],
    ]);
    ?>
    <div class="main-content resource-plugin-form">
    <?php
}
?>

    <?php if (isset($upload_error)) { ?>
        <p role="alert" class="PageInformal"><?php echo escape($upload_error); ?></p>
    <?php } ?>
    <form method="post" action="<?php echo escape($baseurl_short . 'plugins/consentmanager/pages/edit.php'); ?>" enctype="multipart/form-data" <?php if ($in_panel) { ?>data-resource-content-form<?php } ?>>
        <input type=hidden name="submitted" value="true">
        <input type=hidden name="ref" value="<?php echo escape($ref); ?>">
        <input type=hidden name="resource" value="<?php echo escape($resource); ?>">
        <?php generateFormToken("consentmanager_edit"); ?>
        <?php foreach ($url_params as $name => $value) {
            render_hidden_input($name, (string) $value);
        } ?>

        <?php if (!$in_panel || $ref !== "new") { ?>
            <div class="field-input">
                <label><?php echo escape($lang["consent_id"]); ?></label>
                <div class="resource-form-value"><?php echo escape($ref == "new" ? $lang["consentmanager_new"] : $ref)?></div>
            </div>
        <?php } ?>
        <?php if ($ref != "new"): ?>
        <div class="field-input">
            <label><?php echo escape($lang['user_created_by']); ?></label>
            <div class="resource-form-value">
                <?php 
                if (is_array($created_by_user)) {
                    echo escape($created_by_user["fullname"] == "" ? $created_by_user["username"] : $created_by_user["fullname"]); 
                }                
                ?>                
            </div>
        </div>
        <?php endif; ?>

        <div class="field-input">
            <label for="name"><?php echo escape($lang["name"]); ?></label>
            <input type=text class="stdwidth" name="name" id="name" value="<?php echo escape($consent["name"]); ?>" />
        </div>

        <?php render_resource_rights_date('date_of_birth', $lang['date_of_birth'], (string) $consent['date_of_birth'], $in_panel); ?>

        <div class="field-input">
            <label for="address"><?php echo escape($lang["address"]); ?></label>
            <textarea class="stdwidth" rows="5" name="address" id="address"><?php echo escape((string) $consent["address"]); ?></textarea>
        </div>

        <div class="field-input">
            <label for="parent_guardian_name"><?php echo escape($lang["parent_guardian"]); ?></label>
            <input type=text class="stdwidth" name="parent_guardian_name" id="parent_guardian_name" value="<?php echo escape((string) $consent["parent_guardian_name"]); ?>" />
        </div>

        <div class="field-input">
            <label for="email"><?php echo escape($lang["email"]); ?></label>
            <input type=text class="stdwidth" name="email" id="email" value="<?php echo escape((string) $consent["email"]); ?>" />
        </div>

        <div class="field-input">
            <label for="telephone"><?php echo escape($lang["telephone"]); ?></label>
            <input type=text class="stdwidth" name="telephone" id="telephone" value="<?php echo escape((string) $consent["telephone"]); ?>" />
        </div>

        <div class="field-input">
            <label><?php echo escape($lang["indicateusagemedium"]); ?></label>
            <?php $selected = trim_array(explode(',', $consent['consent_usage'])); ?>
            <div class="checkbox-set">
                <?php foreach ($consent_usage_mediums as $medium) { ?>
                    <label class="resource-form-choice">
                        <input type="checkbox" class="form-checkbox consent_usage" name="consent_usage[]"
                            value="<?php echo escape($medium); ?>" <?php if (in_array($medium, $selected)) { ?>checked<?php } ?>>
                        <?php echo escape(lang_or_i18n_get_translated($medium, 'consent_usage-')); ?>
                    </label>
                <?php } ?>
                <label class="resource-form-choice">
                    <input type="checkbox" class="form-checkbox" <?php if (!array_diff($consent_usage_mediums, $selected)) { ?>checked<?php } ?>
                        onchange="jQuery(this.form).find('.consent_usage').prop('checked', this.checked);">
                    <?php echo escape($lang['selectall']); ?>
                </label>
            </div>

        </div>

        <?php render_resource_rights_date('date_of_consent', $lang['date_of_consent'], $consent['date_of_consent'] ?: date('Y-m-d'), $in_panel); ?>

        <?php render_resource_rights_date('expires', $lang['fieldtitle-expiry_date'], (string) $consent['expires'], $in_panel); ?>

        <div class="field-input">
            <label for="resources"><?php echo escape($lang["linkedresources"]); ?></label>
            <textarea class="stdwidth" rows="3" name="resources" id="resources"><?php echo escape(join(", ", $resources))?></textarea>
        </div>

        <div class="field-input">
            <label for="notes"><?php echo escape($lang["notes"]); ?></label>
            <textarea class="stdwidth" rows="5" name="notes" id="notes"><?php echo escape($consent["notes"]) ?></textarea>
        </div>

        <div class="field-input">
            <label for="consent-attachment"><?php echo escape($lang["file"]); ?></label>
            <?php
            if ($consent["file"] != "") {
                ?>
                <span>
                    <i class="icon-file"></i>
                    <a href="<?php echo escape(generateURL(
                        $baseurl_short . 'plugins/consentmanager/pages/download.php',
                        ['resource' => $resource === '' ? '' : (int) $resource, 'ref' => (int) $ref]
                    )); ?>" target="_blank" rel="noopener"><?php echo escape($consent['file']); ?></a>
                </span>
                <input type="submit" name="clear_file" value="<?php echo escape($lang["clearbutton"]); ?>" onclick="return confirm(<?php echo escape(encode_js_value($lang['confirmdeleteconsentfile'])); ?>);">
                <?php
            } else {
                ?>
                <div class="resource-rights-upload">
                    <input type="file" name="file" id="consent-attachment">
                    <?php if ($in_panel) { ?>
                        <button type="submit" name="upload_file" value="1">
                            <i class="icon-upload" aria-hidden="true"></i><?php echo escape($lang['upload']); ?>
                        </button>
                    <?php } else { ?>
                        <input type="submit" name="upload_file" value="<?php echo escape($lang['upload']); ?>">
                    <?php } ?>
                </div>
                <?php
            }
            ?>
        </div>

        <div class="resource-form-actions">
            <input name="save" type="submit" value="<?php echo escape($lang[$in_panel ? "save_consent" : "save"]); ?>" />
        </div>
    </form>
</div>

<?php
if (!$in_panel) {
    include "../../../include/footer.php";
}
?>
