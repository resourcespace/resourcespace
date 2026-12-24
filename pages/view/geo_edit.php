<?php

include_once __DIR__ . '/../../include/boot.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
include_once __DIR__ . '/../../include/authenticate.php';

$resource = get_resource_view_resource($ref);
if ($disable_geocoding) {
    http_response_code(403);
    exit(escape($lang['maps-disabled']));
}
if (
    is_anonymous_user()
    || (getval('k', '') !== '' && !internal_share_access())
    || !get_edit_access($ref, $resource['archive'], $resource)
    || resource_file_readonly($ref)
) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
if ((int) $resource['lock_user'] > 0 && (int) $resource['lock_user'] !== (int) $userref) {
    http_response_code(403);
    exit(escape(get_resource_lock_message($resource['lock_user'])));
}
// A resource-type override can enable geolocation after the common bootstrap.
require_once __DIR__ . '/../../include/map_functions.php';

$params = resource_view_context();
unset($params['go'], $params['curpos']);
$back_url = generateURL($baseurl_short . 'pages/view/info.php', $params, ['ref' => $ref]);
$edit_url = resource_view_content_url($ref, 'geo_edit');
$coordinates = resource_view_location_coordinates($resource);
$location = implode(', ', $coordinates);
$zoom = (string) ($resource['mapzoom'] ?? '');
$invalid = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' || getval('save_location', '') === '1') {
    if (!enforcePostRequest(false)) {
        exit();
    }
    $autosave = getval('location_autosave', '') === '1';
    if ($autosave && !$edit_autosave) {
        http_response_code(400);
        exit(escape($lang['error_invalid_input']));
    }
    $location = getval('geo-loc', null);
    $zoom = getval('map-zoom', '');
    if (save_resource_location($resource, $location, $zoom)) {
        if ($autosave) {
            http_response_code(204);
            exit();
        }
        if (($_SERVER['HTTP_X_MODAL_REQUEST'] ?? '') === '1' || IsModal()) {
            header('Content-Type: application/json');
            echo json_encode(['redirecturl' => $back_url, 'transition' => 'close']);
            exit();
        }
        redirect($back_url);
    }
    if ($autosave) {
        http_response_code(422);
        exit(escape($lang['location-validation-error']));
    }
    $invalid = true;
} else {
    require_resource_view($ref, 'info', false, false, 'geo_edit');
}
?>
<section class="resource-content resource-location-editor" data-resource-location-editor data-resource-slide-side="left">
    <p>
        <a href="<?php echo escape($back_url); ?>" data-resource-content-link data-resource-content-transition="close">
            <i class="icon-arrow-left" aria-hidden="true"></i>
            <?php echo escape($lang['backtoresourceview']); ?>
        </a>
    </p>
    <h5 class="single-resource-section-heading">
        <?php
        echo escape($lang['location-title']);
        render_help_link('user/geolocation');
        ?>
    </h5>
    <?php render_resource_location_map($resource, $coordinates, true); ?>
    <form method="post" action="<?php echo escape($edit_url); ?>"
        data-resource-content-form
        data-location-autosave="<?php echo $edit_autosave ? '1' : '0'; ?>"
        data-saving-text="<?php echo escape($lang['saving']); ?>"
        data-saved-text="<?php echo escape($lang['saved']); ?>"
        data-error-text="<?php echo escape($lang['error_fail_save']); ?>"
    >
        <?php generateFormToken('resource-location-form'); ?>
        <input type="hidden" name="save_location" value="1">
        <input type="hidden" name="map-zoom" value="<?php echo escape($zoom); ?>">
        <label for="resource-location-coordinates">
            <?php echo escape($lang['marker'] . ' ' . strtolower($lang['latlong'])); ?>
        </label>
        <input type="text" name="geo-loc" id="resource-location-coordinates"
            value="<?php echo escape($location ?? ''); ?>"
            <?php echo $invalid ? 'aria-invalid="true" aria-describedby="resource-location-error"' : ''; ?>>
        <button type="submit"><?php echo escape($lang['save']); ?></button>
        <span data-location-status role="status"></span>
        <?php if ($invalid) { ?>
            <p class="FormIncorrect" role="alert" id="resource-location-error">
                <?php echo escape($lang['location-validation-error']); ?>
            </p>
        <?php } ?>
    </form>
</section>
