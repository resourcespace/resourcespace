<?php

include __DIR__ . '/../../include/boot.php';
include __DIR__ . '/../../include/authenticate.php';
include_once __DIR__ . '/../../include/image_processing.php';

if (is_valid_revert_state_request()) {
    if (!collection_writeable((int) getval('collection', 0, true))) {
        exit(escape($lang['error-permissiondenied']));
    }
    process_revert_state_form();
    include __DIR__ . '/../../include/header.php';
    render_revert_state_form();
    include __DIR__ . '/../../include/footer.php';
    exit;
}

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
[$entry, $change] = get_resource_log_entry($ref);
$params = ['ref' => $entry['resource']];
if (getval('revert_action', '') !== '') {
    submit_resource_log_revert($entry, $change, generateURL('pages/view.php', $params));
}
if (!$change) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
$url = generateURL($baseurl_short . 'pages/rse_version/revert.php', ['ref' => $ref]);
include __DIR__ . '/../../include/header.php';
?>
<div class="BasicsBox">
    <p>
        <a href="<?php echo escape(generateURL($baseurl_short . 'pages/log.php', $params)); ?>"
            onclick="return CentralSpaceLoad(this, true);">
            <?php echo LINK_CARET_BACK . escape($lang['back']); ?>
        </a>
    </p>
    <h1><?php echo escape($lang['revert']); ?></h1>
    <?php render_resource_log_revert($entry, $change, $url, false); ?>
</div>
<?php
include __DIR__ . '/../../include/footer.php';
