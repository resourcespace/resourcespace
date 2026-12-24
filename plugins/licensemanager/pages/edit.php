<?php
include "../../../include/boot.php";
include_once "../../../include/authenticate.php";
include "../include/file_functions.php";
require_once __DIR__ . '/../include/license_functions.php';

$submitted = getval('submitted', '') !== '';
if ($submitted && !enforcePostRequest(getval('ajax', false))) {
    exit;
}

$ref = getval('ref', '');
// A malformed resource must not fall back to the standalone editor.
$resource = getval('resource', '', false, static fn($value): bool => true);

// Check standalone management or write access to the resource before running the migration.
if (
    !in_array('licensemanager', $plugins, true)
    || ($ref !== 'new' && !is_positive_int_loose($ref))
    || ($resource !== '' && !is_positive_int_loose($resource))
    || ($resource === '' && !licensemanager_can_access_license((int) $ref, 0, true))
    || ($resource !== '' && !licensemanager_check_write((int) $resource))
) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

// Legacy mappings must be migrated before checking existing licence links.
include __DIR__ . "/../upgrade/upgrade.php";

if (
    $resource !== '' && $ref !== 'new'
    && !licensemanager_can_access_license((int) $ref, (int) $resource, true)
) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

[$in_panel, $url_params, $redirect_url] = resource_rights_form_context(
    (int) $resource,
    'licenses',
    $baseurl_short . 'plugins/licensemanager/pages/list.php'
);

if ($submitted) {
    // Only an explicitly empty list may clear all links.
    $requested_resources = getval('resources', null);
    $resources = $requested_resources === null ? false : licensemanager_validate_resources($requested_resources);
    if ($resources === false) {
        http_response_code(403);
        exit;
    }

    # Save license data
    
    # Construct expiry date
    $expires = getval("expires","");

    if ($expires == "") {
        $expires = null;
    }
    
    # No expiry date ticked? Insert null
    if (getval("no_expiry_date", "") == "yes") {
        $expires = null;
    }

    # Construct usage
    $license_usage = licensemanager_validate_usage($_POST['license_usage'] ?? []);
    if ($license_usage === false) {
        http_response_code(400);
        exit($lang['error-permissiondenied']);
    }
    
    if ($ref=="new")
        {
        # New record 
        ps_query(
            "insert into license (outbound,holder,license_usage,description,expires) values (?, ?, ?, ?, ?)",
            [
                's', getval('outbound', ''),
                's', getval('holder', ''),
                's', $license_usage,
                's', getval('description',''),
                's', $expires
            ]
        );  
        $ref=sql_insert_id();
        }
    else
        {

        // Determine the previous expiry date and expiration_notice_sent flag
        $previous_data = ps_query("select expires, expiration_notice_sent from license where ref = ?", ['i', $ref]);

        if (count($previous_data) !== 1) {
            http_response_code(404);
            exit(escape($lang['licensemanager_not_found']));
        }

        $expiration_notice_sent = $previous_data[0]['expires'] === $expires
            ? (int) $previous_data[0]['expiration_notice_sent']
            : 0;

        # Existing record   
        ps_query(
            "update license set outbound= ?,holder= ?, license_usage= ?,description= ?,expires= ?, expiration_notice_sent= ? where ref= ?",
            [
                's', getval('outbound', ''),
                's', getval('holder', ''),
                's', $license_usage,
                's', getval('description',''),
                's', $expires,
                'i', $expiration_notice_sent,
                'i', $ref
            ]
        );

        ps_query('DELETE FROM resource_license WHERE license = ?', ['i', $ref]);
        }

    foreach ($resources as $r) {
        ps_query('INSERT INTO resource_license(resource, license) VALUES (?, ?)', ['i', $r, 'i', $ref]);
        resource_log($r, '', '', $lang['new_license'] . ' ' . $ref);
    }

    $file_path = get_license_file_path((int) $ref);

    $upload_status = $_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($upload_status === UPLOAD_ERR_OK) {
        $process_file_upload = process_file_upload($_FILES['file'], new SplFileInfo($file_path), []);

        if ($process_file_upload['success']) {
            ps_query('UPDATE license SET file = ? WHERE ref = ?', ['s', $_FILES['file']['name'], 'i', $ref]);
        } else {
            $upload_error = match ($process_file_upload['error']) {
                ProcessFileUploadErrorCondition::InvalidExtension => str_replace(
                    '[filetype]',
                    parse_filename_extension($_FILES['file']['name']),
                    $lang['error_upload_invalid_file']
                ),
                default => $process_file_upload['error']->i18n($lang),
            };
        }
    } elseif ($upload_status !== UPLOAD_ERR_NO_FILE) {
        $upload_error = $lang['error_upload_failed'];
    } elseif (getval('clear_file', '') !== '' && getval('save', '') === '' && getval('upload_file', '') === '') {
        if (file_exists($file_path)) {
            unlink($file_path);
        }
        ps_query("UPDATE license SET file = '' WHERE ref = ?", ['i', $ref]);
    }

    if (!isset($upload_error)) {
        redirect($redirect_url);
    }
    if (!$in_panel) {
        error_alert($upload_error);
        exit;
    }

    // The links were saved before the upload failed. Check access again before showing the retry form.
    if (
        !licensemanager_check_write((int) $resource)
        || !licensemanager_can_access_license((int) $ref, (int) $resource, true)
    ) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
}


# Fetch license data
if ($ref=="new")
    {
    # Set default values for the creation of a new record.
    $license=array(
        "outbound"=>1,
        "holder"=>"",       
        "license_usage"=>"",
        "description"=>"",
        "expires"=>"",
        "file" =>""
        );
    if ($resource=="") {$resources=array();} else {$resources=array($resource);}
    }
else
    {
    $license=ps_query("select * from license where ref= ?", ['i', $ref]);
    if (count($license) !== 1) {
        http_response_code(404);
        exit(escape($lang['licensemanager_not_found']));
    }
    $license=$license[0];
    $resources=ps_array("select distinct resource value from resource_license where license= ? order by resource", ['i', $ref]);
    }
        
if (!$in_panel) {
    include "../../../include/header.php";
}
$title = $ref === 'new' ? $lang['new_license'] : $lang['edit_license'];
if ($in_panel) {
    ?>
    <div class="resource-content resource-rights-editor resource-plugin-form"
        data-resource-slide-side="right">
        <p>
            <a href="<?php echo escape($redirect_url); ?>" data-resource-content-link data-resource-content-transition="close"
                onclick="return CentralSpaceLoad(this, true);">
                <i class="icon-arrow-left" aria-hidden="true"></i>
                <?php echo escape(str_replace('%area', $lang['license_management'], $lang['back_to'])); ?>
            </a>
        </p>
        <h1 tabindex="-1"><?php echo escape($ref === 'new' ? $lang['create_new_license'] : $title); ?></h1>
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
    $is_admin = checkperm('a');
    render_admin_page_header($title, [
        [
            'title' => $is_admin ? $lang['teamcentre'] : $lang['home'],
            'href' => $baseurl_short . ($is_admin ? 'pages/team/team_home.php' : 'pages/home.php'),
        ],
        ['title' => $lang['managelicenses'], 'href' => $redirect_url],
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
<form method="post" action="<?php echo escape($baseurl_short . 'plugins/licensemanager/pages/edit.php'); ?>" enctype="multipart/form-data" <?php if ($in_panel) { ?>data-resource-content-form<?php } ?>>
<input type=hidden name="submitted" value="true">
<input type=hidden name="ref" value="<?php echo escape($ref)?>">
<input type=hidden name="resource" value="<?php echo escape($resource)?>">
<?php generateFormToken("licensemanager_edit"); ?>
<?php foreach ($url_params as $name => $value) {
    render_hidden_input($name, (string) $value);
} ?>

<div class="field-input"><label><?php echo escape($lang["license_id"]); ?></label><div class="resource-form-value"><?php echo escape($ref == "new" ? $lang["licensemanager_new"] : $ref); ?></div>
</div>

<div class="field-input"><label><?php echo escape($lang["type"]); ?></label>
<div class="resource-form-value resource-rights-types">
<label class="resource-form-choice"><input type=radio name="outbound" id="outbound_1" value="1" <?php if ($license["outbound"]==1) { ?>checked<?php } ?> /> <span><strong><?php echo escape($lang["outbound"]); ?></strong> <?php echo escape($lang["outbound_license_description"]); ?></span></label>
<label class="resource-form-choice"><input type=radio name="outbound" id="outbound_0" value="0" <?php if ($license["outbound"]==0) { ?>checked<?php } ?> /> <span><strong><?php echo escape($lang["inbound"]); ?></strong> <?php echo escape($lang["inbound_license_description"]); ?></span></label>
</div>
</div>


<div class="field-input">
    <label for="holder"><?php echo escape($lang["licensor_licensee"]); ?></label>
    <input type=text class="stdwidth" name="holder" id="holder" value="<?php echo escape($license["holder"])?>" />
</div>

<div class="field-input"><label><?php echo escape($lang["indicateusagemedium"]); ?></label>
<?php $selected = trim_array(explode(',', $license['license_usage'])); ?>
    <div class="checkbox-set">
        <?php foreach ($license_usage_mediums as $medium) { ?>
            <label class="resource-form-choice">
                <input type="checkbox" class="form-checkbox license_usage" name="license_usage[]"
                    value="<?php echo escape($medium); ?>" <?php if (in_array($medium, $selected)) { ?>checked<?php } ?>>
                <?php echo escape(lang_or_i18n_get_translated($medium, 'license_usage-')); ?>
            </label>
        <?php } ?>
        <label class="resource-form-choice">
            <input type="checkbox" class="form-checkbox" <?php if (!array_diff($license_usage_mediums, $selected)) { ?>checked<?php } ?>
                onchange="jQuery(this.form).find('.license_usage').prop('checked', this.checked);">
            <?php echo escape($lang['selectall']); ?>
        </label>
    </div>

</div>

<div class="field-input">
    <label for="description"><?php echo escape($lang["description"]); ?></label>
    <textarea rows="4" class="stdwidth" name="description" id="description"><?php echo escape((string) $license["description"]) ?></textarea>
</div>

<?php render_resource_rights_date('expires', $lang['fieldtitle-expiry_date'], (string) $license['expires'], $in_panel); ?>


<div class="field-input">
    <label for="resources"><?php echo escape($lang["linkedresources"]); ?></label>
    <textarea class="stdwidth" rows="3" name="resources" id="resources"><?php echo escape(join(", ",$resources))?></textarea>
</div>

<div class="field-input">
    <label for="license-attachment"><?php echo escape($lang["file"]); ?></label>
    <?php
    
    if($license["file"]!="")
        {
        $download_url = generateURL($baseurl_short . "plugins/licensemanager/pages/download.php",["resource"=>$resource,"ref"=>$ref]);
        ?>
        <span><i class="icon-file"></i> <a href="<?php echo escape($download_url); ?>" target="_blank" rel="noopener"><?php echo escape($license['file']); ?></a></span>
        <input type="submit" name="clear_file" value="<?php echo escape($lang["clearbutton"]); ?>" onclick="return confirm(<?php echo escape(encode_js_value($lang['confirmdeletelicensefile'])); ?>);">
        <?php
        }
    else
        {
        ?>
        <div class="resource-rights-upload">
            <input type="file" name="file" id="license-attachment">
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
<input name="save" type="submit" value="<?php echo escape($lang[$in_panel ? "save_license" : "save"]); ?>" />
</div>
</form>
</div>

<?php	  
if (!$in_panel) {
    include "../../../include/footer.php";
}
?>
