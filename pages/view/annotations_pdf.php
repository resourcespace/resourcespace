<?php

include_once __DIR__ . '/../../include/boot.php';
include_once __DIR__ . '/../../include/authenticate.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = get_resource_view_resource($ref);
if (!resource_can_export_annotations_pdf($resource)) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$output = getval('output', '');
if ($output !== '') {
    if (!enforcePostRequest(false)) {
        exit;
    }
    $size = getval('size', '');
    if (!in_array($output, ['preview', 'download'], true) || !annotation_pdf_size_allowed($size)) {
        http_response_code(400);
        exit(escape($lang['error_invalid_input']));
    }
    create_annotated_pdf($ref, size: $size, inline: $output === 'preview');
    exit;
}

$embedded = getval('resource_image_panel', '') === 'annotations-pdf';
include __DIR__ . '/../../include/header.php';
?>
<section class="resource-annotations-pdf resource-plugin-form"
    <?php echo $embedded ? 'data-resource-tool-embedded' : ''; ?>>
    <?php if (!$embedded) { ?>
        <?php $return_url = generateURL($baseurl_short . 'pages/view.php', resource_view_context(), ['ref' => $ref]); ?>
        <p>
            <a href="<?php echo escape($return_url); ?>">
                <?php echo LINK_CARET_BACK . escape($lang['backtoresourceview']); ?>
            </a>
        </p>
    <?php } ?>
    <h1><?php echo escape($lang['annotate_pdf_sheet_tool']); ?></h1>
    <p class="resource-image-panel-hint"><?php echo escape($lang['annotate_pdf_intro_text']); ?></p>
    <dl>
        <dt><?php echo escape($lang['resourcetitle']); ?></dt>
        <dd><?php echo escape(resource_view_title($resource, $access)); ?></dd>
    </dl>
    <form method="post" action="<?php echo escape($baseurl_short . 'pages/view/annotations_pdf.php'); ?>">
        <?php generateFormToken('annotateform'); ?>
        <input type="hidden" name="ref" value="<?php echo $ref; ?>">
        <div class="field-input">
            <label for="annotations-pdf-size"><?php echo escape($lang['size']); ?></label>
            <select id="annotations-pdf-size" name="size"><?php echo $papersize_select; ?></select>
        </div>
        <div class="annotations-pdf-actions">
            <button type="submit" name="output" value="preview" formtarget="_blank">
                <?php echo escape($lang['annotate_pdf_view_preview']); ?>
            </button>
            <button type="submit" name="output" value="download">
                <?php echo escape($lang['annotate_pdf_create']); ?>
            </button>
        </div>
    </form>
</section>
<?php include __DIR__ . '/../../include/footer.php'; ?>
