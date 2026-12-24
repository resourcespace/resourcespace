<?php

include_once __DIR__ . '/../../include/boot.php';
include_once __DIR__ . '/../../include/authenticate.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = get_resource_view_resource($ref);
$source = embedvideo_source($resource);
if ($source === null) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$code = '';
if (getval('generate', '') === 'true') {
    if (!enforcePostRequest(false)) {
        exit;
    }
    $key = generate_resource_access_key($ref, $userref, RESOURCE_ACCESS_FULL, '', $lang['embedvideo_share']);
    if ($key === false) {
        http_response_code(403);
        exit(escape($lang['error_generating_access_key']));
    }
    $code = embedvideo_html($resource, $source, $key);
}

$panel = getval('resource_image_panel', '') === 'embed-video';
if (!$panel) {
    include __DIR__ . '/../../include/header.php';
}
?>
<section class="embed-video-form resource-plugin-form">
    <?php if (!$panel) { ?>
        <p>
            <a href="<?php echo escape(generateURL(
                $baseurl_short . 'pages/view.php',
                resource_view_context(),
                ['ref' => $ref]
            )); ?>">
                <?php echo LINK_CARET_BACK . escape($lang['backtoresourceview']); ?>
            </a>
        </p>
    <?php } ?>
    <h1 class="single-resource-section-heading"><?php echo escape($lang['embedvideo_share']); ?></h1>
    <p class="resource-image-panel-hint" id="embed-video-hint"><?php
        echo escape($code === '' ? $lang['embedvideo_generate_help'] : $lang['embed_help']); ?></p>
    <?php if ($code === '') { ?>
        <form method="post" action="<?php echo escape($baseurl_short . 'pages/embedvideo/embed.php'); ?>">
            <?php generateFormToken('embedvideo'); ?>
            <input type="hidden" name="ref" value="<?php echo $ref; ?>">
            <input type="hidden" name="generate" value="true">
            <input type="submit" value="<?php echo escape($lang['embedvideo_generate']); ?>">
        </form>
    <?php } else { ?>
        <textarea readonly rows="8" aria-label="<?php echo escape($lang['embedvideo_code']); ?>"
            aria-describedby="embed-video-hint"><?php echo escape($code); ?></textarea>
    <?php } ?>
</section>
<?php
if (!$panel) {
    include __DIR__ . '/../../include/footer.php';
}
