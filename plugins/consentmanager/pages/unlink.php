<?php
include "../../../include/boot.php";
include_once "../../../include/authenticate.php";

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = (int) getval('resource', 0, false, 'is_positive_int_loose');
if ($ref <= 0 || $resource <= 0) {
    http_response_code(400);
    exit(escape($lang['error_invalid_input']));
}
if (!consentmanager_check_write($resource)) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

[$in_panel, $url_params, $redirect_url] = resource_rights_form_context(
    $resource,
    'consents',
    $baseurl_short . 'plugins/consentmanager/pages/list.php'
);

if (getval("submitted", "") != "" && enforcePostRequest(false)) {
    consentmanager_unlink_consent($ref, $resource);
    redirect($redirect_url);
}

if (!$in_panel) {
    include "../../../include/header.php";
}
?>

<div class="<?php echo $in_panel ? 'resource-content' : 'BasicsBox'; ?> resource-plugin-form">
    <p>
        <a href="<?php echo escape($redirect_url); ?>" data-resource-content-link data-resource-content-transition="close"
            onclick="return CentralSpaceLoad(this, true);">
            <i class="icon-arrow-left" aria-hidden="true"></i>
            <?php echo escape($in_panel
                ? str_replace('%area', $lang['consent_management'], $lang['back_to'])
                : $lang[$resource ? 'backtoresourceview' : 'back']); ?>
        </a>
    </p>

    <h1><?php echo escape($lang["unlink_consent"]); ?></h1>

    <form method="post" action="<?php echo escape($baseurl_short . 'plugins/consentmanager/pages/unlink.php'); ?>" <?php echo $in_panel ? 'data-resource-content-form' : 'onsubmit="return CentralSpacePost(this,true);"'; ?>>
        <input type=hidden name="submitted" value="true">
        <input type=hidden name="ref" value="<?php echo (int) $ref; ?>">
        <input type=hidden name="resource" value="<?php echo (int) $resource; ?>">
        <?php generateFormToken("consentmanager_unlink"); ?>
        <?php foreach ($url_params as $name => $value) {
            render_hidden_input($name, (string) $value);
        } ?>

        <div class="field-input">
            <label><?php echo escape($lang["resourceid"]); ?></label>
            <div class="resource-form-value"><?php echo escape($resource)?></div>
        </div>

        <div class="field-input">
            <label><?php echo escape($lang["consent_id"]); ?></label>
            <div class="resource-form-value"><?php echo escape($ref)?></div>
        </div>

        <div class="resource-form-actions">
            <input name="unlink" type="submit" value="<?php echo escape($lang["action-unlink"]); ?>" />
        </div>
    </form>
</div>

<?php
if (!$in_panel) {
    include "../../../include/footer.php";
}
?>
