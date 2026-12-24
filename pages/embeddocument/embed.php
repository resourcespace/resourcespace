<?php

include_once __DIR__ . '/../../include/boot.php';
include_once __DIR__ . '/../../include/authenticate.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = get_resource_view_resource($ref);
if (!embeddocument_can_embed($resource)) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$labels = embeddocument_labels($resource);
$pdf_available = embeddocument_has_pdf($resource);
$code = '';
if (getval('generate', '') === 'true') {
    if (!enforcePostRequest(false)) {
        exit;
    }
    $download = getval('download', '') === 'true';
    if ($download && !$pdf_available) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    $key = generate_resource_access_key($ref, $userref, RESOURCE_ACCESS_FULL, '', $labels['title']);
    if ($key === false) {
        http_response_code(403);
        exit(escape($lang['error_generating_access_key']));
    }
    $code = embeddocument_html($resource, $key, $download, $labels['title']);
}

$panel = getval('resource_image_panel', '') === 'embed-document';
if (!$panel) {
    $lang['page-title_embeddocument_embed'] = $labels['title'];
    include __DIR__ . '/../../include/header.php';
}
?>
<section class="embed-document-form resource-plugin-form">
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
    <h1 class="single-resource-section-heading"><?php echo escape($labels['title']); ?></h1>
    <p class="resource-image-panel-hint" id="embed-document-hint"><?php
        echo escape($labels[$code === '' ? 'generate_help' : 'help']); ?></p>
    <?php if ($code === '') { ?>
        <form method="post" action="<?php echo escape($baseurl_short . 'pages/embeddocument/embed.php'); ?>">
            <?php generateFormToken('embeddocument'); ?>
            <input type="hidden" name="ref" value="<?php echo $ref; ?>">
            <input type="hidden" name="generate" value="true">
            <?php if ($pdf_available) { ?>
                <label class="resource-form-choice">
                    <input type="checkbox" name="download" value="true">
                    <?php echo escape($lang['embeddocument_show_download']); ?>
                </label>
            <?php } ?>
            <input type="submit" value="<?php echo escape($lang['embeddocument_generate']); ?>">
        </form>
    <?php } else { ?>
        <textarea readonly rows="8" aria-label="<?php echo escape($lang['embeddocument_code']); ?>"
            aria-describedby="embed-document-hint"><?php echo escape($code); ?></textarea>
    <?php } ?>
</section>
<?php
if (!$panel) {
    include __DIR__ . '/../../include/footer.php';
}
