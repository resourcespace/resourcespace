<?php

// Both plugin endpoints load this template after boot and authentication.
if (!defined('RESOURCESPACE_BASE_PATH')) {
    exit;
}
require_once __DIR__ . '/usage_functions.php';

$submitted = getval('submitted', '') !== '';
if ($submitted && !enforcePostRequest(false)) {
    exit;
}
$usage = resource_usage_form_record($delete_usage);
[$in_panel, $params, $back] = resource_rights_form_context((int) $usage['resource'], 'usage', '');
$selected = trim_array(explode(',', (string) $usage['usage_medium']));
// Keep retired choices available only on the records that already use them.
$mediums = array_unique(array_merge($resource_usage_mediums, array_diff($selected, [''])));
if ($submitted) {
    if ($delete_usage) {
        resource_usage_delete($usage);
    } elseif (!resource_usage_save($usage, $mediums)) {
        http_response_code(400);
        exit(escape($lang['error_invalid_input']));
    }
    redirect($back);
}

if (!$in_panel) {
    include RESOURCESPACE_BASE_PATH . '/include/header.php';
}
$action = $delete_usage ? 'delete' : 'edit';
$title = $usage['ref'] === 'new' ? $lang['create_new_usage'] : $lang[$action . '_usage'];
?>
<div class="<?php echo $in_panel ? 'resource-content resource-rights-editor' : 'BasicsBox'; ?> resource-plugin-form"
    data-resource-slide-side="right">
    <p>
        <a href="<?php echo escape($back); ?>" data-resource-content-link data-resource-content-transition="close"
            onclick="return CentralSpaceLoad(this, true);">
            <i class="icon-arrow-left" aria-hidden="true"></i>
            <?php echo escape($in_panel
                ? str_replace('%area', $lang['resource_usage'], $lang['back_to'])
                : $lang['backtoresourceview']); ?>
        </a>
    </p>
    <h1 tabindex="-1"><?php echo escape($title); ?></h1>
    <form method="post"
        action="<?php echo escape($baseurl_short . 'plugins/resource_usage/pages/' . $action . '.php'); ?>"
        <?php echo $in_panel ? 'data-resource-content-form' : 'onsubmit="return CentralSpacePost(this, true);"'; ?>>
        <?php
        generateFormToken('resource_usage_' . $action . 'Form');
        render_hidden_input('submitted', 'true');
        render_hidden_input('ref', (string) $usage['ref']);
        render_hidden_input('resource', (string) $usage['resource']);
        foreach ($params as $name => $value) {
            render_hidden_input($name, (string) $value);
        }
        ?>
        <div class="field-input">
            <span><?php echo escape($lang['usage_ref']); ?></span>
            <div class="resource-form-value">
                <?php echo escape($usage['ref'] === 'new' ? $lang['usage_id_new'] : $usage['ref']); ?>
            </div>
        </div>
        <div class="field-input">
            <span><?php echo escape($lang['resourceid']); ?></span>
            <div class="resource-form-value"><?php echo (int) $usage['resource']; ?></div>
        </div>
        <?php if ($delete_usage) { ?>
            <p><?php echo escape($lang['resource_usage_confirm_delete']); ?></p>
            <p><?php echo escape($usage['usage_location']); ?></p>
        <?php } else { ?>
            <div class="field-input">
                <label for="usage_location"><?php echo escape($lang['usage_location']); ?></label>
                <input type="text" name="usage_location" id="usage_location" maxlength="255"
                    value="<?php echo escape($usage['usage_location']); ?>">
            </div>
            <div class="field-input">
                <span id="usage-medium-label"><?php echo escape($lang['usage_medium']); ?></span>
                <div class="checkbox-set" role="group" aria-labelledby="usage-medium-label">
                    <?php foreach ($mediums as $medium) { ?>
                        <label class="resource-form-choice">
                            <input type="checkbox" class="form-checkbox"
                                name="usage_medium[]" value="<?php echo escape($medium); ?>"
                                <?php echo in_array($medium, $selected, true) ? 'checked' : ''; ?>>
                            <?php echo escape($medium); ?>
                        </label>
                    <?php } ?>
                </div>
            </div>
            <div class="field-input">
                <label for="description"><?php echo escape($lang['description']); ?></label>
                <textarea id="description" name="description" rows="4"><?php
                    echo escape($usage['description']);
                ?></textarea>
            </div>
            <?php
            render_resource_rights_date('usage_date', $lang['usage_date'], (string) $usage['usage_date'], $in_panel);
            ?>
        <?php } ?>
        <div class="resource-form-actions">
            <input type="submit" name="<?php echo $delete_usage ? 'delete' : 'save'; ?>"
                value="<?php echo escape($delete_usage ? $lang['delete_usage'] : $lang['save']); ?>">
        </div>
    </form>
</div>
<?php
if (!$in_panel) {
    include RESOURCESPACE_BASE_PATH . '/include/footer.php';
}
