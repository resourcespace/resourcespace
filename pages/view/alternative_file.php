<?php

include_once __DIR__ . '/../../include/boot.php';

$resource = (int) getval('resource', 0, false, 'is_positive_int_loose');
if ($resource <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
require_resource_view($resource, 'files', false, false, 'alternative_file', $ref);
include_once __DIR__ . '/../../include/authenticate.php';
include_once __DIR__ . '/../../include/image_processing.php';

$resourcedata = get_resource_view_resource($resource);
if (
    (getval('k', '') !== '' && !internal_share_access())
    || !get_edit_access($resource, $resourcedata['archive'], $resourcedata)
    || checkperm('A') || resource_file_readonly($resource)
) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
if ($resourcedata['lock_user'] > 0 && $resourcedata['lock_user'] != $userref) {
    http_response_code(403);
    exit(escape(get_resource_lock_message($resourcedata['lock_user'])));
}
$file = get_alternative_file($resource, $ref);
if ($file === false) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
// Preview controls are available before the first preview has been generated.
$extension = strtolower((string) $file['file_extension']);
$preview_supported = resource_preview_supported($resource, $extension, $ref);
$preview_job_in_progress = resource_preview_job_in_progress($resource, $ref);

$url_params = resource_view_context();
unset($url_params['go'], $url_params['curpos']);
$url_params['ref'] = $resource;

# Tweak images
$tweak = getval('tweak', '', false, static fn($value): bool => true);
if ($tweak !== '' && enforcePostRequest(false)) {
    if (!is_string($tweak) || !in_array($tweak, ['rotateclock', 'rotateanti', 'restore'], true)) {
        http_response_code(400);
        exit(escape($lang['error_invalid_input']));
    }
    if ($preview_job_in_progress) {
        http_response_code(409);
        exit(escape($lang['alternative_preview_job_in_progress']));
    }
    $success = false;
    switch ($tweak) {
        case "rotateclock":
            $success = tweak_preview_images($resource, 270, 0, "jpg", $ref);
            break;
        case "rotateanti":
            $success = tweak_preview_images($resource, 90, 0, "jpg", $ref);
            break;
        case "restore":
            if ($enable_thumbnail_creation_on_upload) {
                $success = create_previews($resource, false, $extension, false, false, $ref);
            }
            break;
    }
    if (!$success) {
        http_response_code(500);
        exit(escape($lang['error_generic']));
    }
}

$altname = getval('name', '', false, static fn($value): bool => true);
if ($altname !== '' && $tweak === '' && enforcePostRequest(false)) {
    $description = getval('description', '', false, static fn($value): bool => true);
    $alt_type = getval('alt_type', $file['alt_type'], false, static fn($value): bool => true);
    if (
        !is_string($altname) || mb_strlen($altname, 'UTF-8') > 100
        || !is_string($description) || mb_strlen($description, 'UTF-8') > 200
        || !is_string($alt_type) || mb_strlen($alt_type, 'UTF-8') > 100
        || ($alt_type !== $file['alt_type'] && !in_array($alt_type, $alt_types, true))
    ) {
        http_response_code(400);
        exit(escape($lang['error_invalid_input']));
    }
    save_alternative_file($resource, $ref, [
        'name' => $altname,
        'description' => $description,
        'alt_type' => $alt_type,
    ]);
    if ($notify_on_resource_change_days != 0) {
        notify_resource_change($resource);
    }
    header('Content-Type: application/json');
    echo json_encode([
        'redirecturl' => generateURL($baseurl_short . 'pages/view/alternative_files.php', $url_params),
        'transition' => 'close',
    ]);
    exit();
}

$back_url = generateURL($baseurl_short . 'pages/view/alternative_files.php', $url_params);
$edit_url = generateURL(
    $baseurl_short . 'pages/view/alternative_file.php',
    $url_params,
    ['resource' => $resource, 'ref' => $ref]
);
$preview = false;
foreach (['pre', 'thm'] as $size) {
    if (file_exists(get_resource_path($resource, true, $size, false, 'jpg', true, 1, false, '', $ref))) {
        $preview = get_resource_path($resource, false, $size, false, 'jpg', true, 1, false, (string) time(), $ref);
        break;
    }
}
?>
<section class="resource-content resource-content-manager">
    <p>
        <a href="<?php echo escape($back_url); ?>" data-resource-content-link data-resource-content-transition="close">
            <i class="icon-arrow-left" aria-hidden="true"></i>
            <?php echo escape($lang['backtomanagealternativefiles']); ?>
        </a>
    </p>
    <div class="resource-content-heading">
        <h5 class="single-resource-section-heading"><?php echo escape($lang['editalternativefile']); ?></h5>
    </div>
    <div class="resource-alternative-editor<?php
        echo $preview ? ' resource-alternative-editor-with-preview' : '';
    ?>">
        <form method="post" class="BasicsBoxLeft" action="<?php echo escape($edit_url); ?>" data-resource-content-form>
            <?php generateFormToken('alternative-content-edit'); ?>
            <input type="hidden" name="resource" value="<?php echo (int) $resource; ?>">
            <input type="hidden" name="ref" value="<?php echo (int) $ref; ?>">
            <div class="field-input">
                <label for="alternative-name"><?php echo escape($lang['name']); ?></label>
                <input
                    type="text"
                    id="alternative-name"
                    name="name"
                    value="<?php echo escape($file['name']); ?>"
                    maxlength="100"
                    required
                >
            </div>
            <div class="field-input">
                <label for="alternative-description"><?php echo escape($lang['description']); ?></label>
                <input
                    type="text"
                    id="alternative-description"
                    name="description"
                    value="<?php echo escape($file['description']); ?>"
                    maxlength="200"
                >
            </div>
            <?php if (count($alt_types) > 1) { ?>
                <div class="field-input">
                    <label for="alternative-type"><?php echo escape($lang['alternatetype']); ?></label>
                    <select id="alternative-type" name="alt_type">
                        <?php foreach ($alt_types as $type) { ?>
                            <option
                                value="<?php echo escape($type); ?>"
                                <?php echo $type === $file['alt_type'] ? 'selected' : ''; ?>
                            >
                                <?php echo escape($type); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>
            <?php } ?>
            <?php if ($preview_supported || $preview) { ?>
                <div
                    class="field-input"
                    <?php echo $preview_job_in_progress
                        ? 'title="' . escape($lang['alternative_preview_job_in_progress']) . '"' : ''; ?>
                >
                    <label for="alternative-tweak"><?php echo escape($lang['imagecorrection']); ?></label>
                    <p class="resource-content-meta" id="alternative-tweak-help">
                        <?php echo escape($lang['previewthumbonly']); ?>
                    </p>
                    <select
                        name="tweak"
                        id="alternative-tweak"
                        aria-describedby="alternative-tweak-help<?php
                            echo $preview_job_in_progress ? ' alternative-preview-job-message' : '';
                        ?>"
                        onchange="this.form.requestSubmit();"
                        <?php echo $preview_job_in_progress
                            ? 'disabled title="' . escape($lang['alternative_preview_job_in_progress']) . '"' : ''; ?>
                    >
                        <option value=""><?php echo escape($lang['select']); ?></option>
                        <option value="<?php echo $image_rotate_reverse_options ? 'rotateanti' : 'rotateclock'; ?>">
                            <?php echo escape($lang['rotateclockwise']); ?>
                        </option>
                        <option value="<?php echo $image_rotate_reverse_options ? 'rotateclock' : 'rotateanti'; ?>">
                            <?php echo escape($lang['rotateanticlockwise']); ?>
                        </option>
                        <option value="restore"><?php echo escape($lang['recreatepreviews']); ?></option>
                    </select>
                    <?php if ($preview_job_in_progress) { ?>
                        <span class="ui-helper-hidden-accessible" id="alternative-preview-job-message">
                            <?php echo escape($lang['alternative_preview_job_in_progress']); ?>
                        </span>
                    <?php } ?>
                </div>
            <?php } ?>
            <div class="button">
                <input type="submit" value="<?php echo escape($lang['savealternativefile']); ?>">
            </div>
        </form>
        <?php if ($preview) { ?>
            <div class="FloatingPreviewContainer">
                <img
                    class="ImageBorder FullWidth"
                    src="<?php echo escape($preview); ?>"
                    alt="<?php echo escape($file['name']); ?>"
                >
            </div>
        <?php } ?>
    </div>
</section>
