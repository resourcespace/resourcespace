<?php

include_once __DIR__ . '/../../include/boot.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
include_once __DIR__ . '/../../include/authenticate.php';

$resource = get_resource_view_resource($ref);
if (
    (getval('k', '') !== '' && !internal_share_access())
    || in_array($resource['resource_type'], $data_only_resource_types)
    || (!checkperm('c') && !checkperm('d')) || !get_edit_access($ref, $resource['archive'], $resource)
    || resource_file_readonly($ref)
) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
if ($resource['lock_user'] > 0 && $resource['lock_user'] != $userref) {
    http_response_code(403);
    exit(escape(get_resource_lock_message($resource['lock_user'])));
}
if (overquota()) {
    http_response_code(403);
    exit(escape($lang['overquota']));
}

$params = resource_view_context();
unset($params['go'], $params['curpos']);
$back_url = generateURL($baseurl_short . 'pages/view.php', $params, ['ref' => $ref]);
// Match the replacement target available to the upload_batch metadata hook.
$replace_resource = $ref;
$config = get_resource_uploader_config(generateSecureKey(64)) + [
    'resource' => $replace_resource,
    'resourceType' => (int) $resource['resource_type'],
    'backUrl' => $back_url,
    'replace' => true,
    'accessKey' => $params['k'] ?? '',
    'keepOriginal' => (bool) $replace_resource_preserve_default,
    'successMessage' => $lang['uploadcomplete'],
    'logMessages' => get_upload_log_messages(),
];
$log_intro = $lang['plupload_log_intro'] . date('d M y @ H:i');
?>
<div class="resource-image-replace" data-resource-content-uploader="<?php echo escape(json_encode($config)); ?>">
    <div>
        <h2 class="single-resource-section-heading"><?php echo escape(resource_view_upload_label($resource)); ?></h2>
        <p class="resource-image-panel-hint"><?php echo escape($lang['intro-plupload_upload-replace_resource']); ?></p>
        <div data-resource-upload-dashboard></div>
    </div>
    <fieldset class="resource-replace-options">
        <legend><?php echo escape($lang['upload-options']); ?></legend>
        <?php if ($replace_resource_preserve_option) { ?>
            <label>
                <input class="form-checkbox" type="checkbox" id="image-panel-keep-original" data-replace-keep-original
                    <?php echo $replace_resource_preserve_default ? 'checked' : ''; ?>>
                <?php echo escape($lang['replace_resource_preserve_original']); ?>
            </label>
        <?php } ?>
        <?php if (!hook('replacemetadatacheckbox', 'upload_batch') && $metadata_read) { ?>
            <label>
                <input class="form-checkbox" type="checkbox" id="image-panel-no-exif" name="no_exif" value="yes"
                    <?php echo !$metadata_read_default ? 'checked' : ''; ?>>
                <?php echo escape($lang['no_exif']); ?>
            </label>
        <?php } ?>
    </fieldset>
    <details class="resource-replace-upload-log">
        <summary>
            <?php echo escape($lang['log']); ?>
            <span data-upload-log-latest aria-live="polite"><?php echo escape($log_intro); ?></span>
        </summary>
        <textarea readonly rows="6" aria-label="<?php echo escape($lang['upload_summary']); ?>"><?php echo escape($log_intro); ?></textarea>
    </details>
</div>
