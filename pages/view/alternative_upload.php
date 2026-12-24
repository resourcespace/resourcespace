<?php

include_once __DIR__ . '/../../include/boot.php';

$ref = (int) getval('alternative', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
require_resource_view($ref, 'files', false, false, 'alternative_upload');
include_once __DIR__ . '/../../include/authenticate.php';

$resource = get_resource_view_resource($ref);
if (
    (getval('k', '') !== '' && !internal_share_access())
    || (!checkperm('c') && !checkperm('d'))
    || checkperm('A')
    || !get_edit_access($ref, $resource['archive'], $resource)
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
$back_url = generateURL($baseurl_short . 'pages/view/alternative_files.php', $params, ['ref' => $ref]);
$config = get_resource_uploader_config(generateSecureKey(64)) + [
    'resource' => $ref,
    'resourceType' => (int) $resource['resource_type'],
    'backUrl' => $back_url,
];
?>
<section
    class="resource-content resource-content-manager"
    data-resource-content-uploader="<?php echo escape(json_encode($config)); ?>"
>
    <p>
        <a href="<?php echo escape($back_url); ?>" data-resource-content-link data-resource-content-transition="close">
            <i class="icon-arrow-left" aria-hidden="true"></i>
            <?php echo escape($lang['backtomanagealternativefiles']); ?>
        </a>
    </p>
    <div class="resource-content-heading">
        <h5 class="single-resource-section-heading"><?php echo escape($lang['alternativebatchupload']); ?></h5>
    </div>
    <div data-resource-upload-dashboard></div>
</section>
