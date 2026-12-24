<?php

include_once __DIR__ . '/../../include/boot.php';
include_once __DIR__ . '/../../include/authenticate.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = get_resource_view_resource($ref);
$page = (int) getval('page', 1, false, 'is_positive_int_loose');
$imagepre = resource_annotation_edit_preview($resource, $k, page: $page);
if ($imagepre === false) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$preview_panel = getval('resource_image_panel', '') === 'annotations';
$embedded = getval('embedded', '') === 'true' || $preview_panel;
$params = ['ref' => $ref, 'embedded' => $embedded ? 'true' : 'false'];
$display_preview = $imagepre;
if ($preview_panel) {
    $params['resource_image_panel'] = 'annotations';
    $modes = [
        'view' => ['icon-mouse-pointer-2', $lang['view']],
        'draw' => ['icon-square-pen', $lang['annotate_annotation_label']],
    ];
    // Keep the higher-resolution annotation source within the ordinary preview's display bounds.
    $display_preview = resource_annotation_page_preview($resource, $page, display_bounds: true) ?: $imagepre;
}
$annotation_url = $baseurl_short . 'pages/view/annotations.php';
$aspect = (int) $display_preview['width'] / max(1, (int) $display_preview['height']);
$is_document = get_resource_view_preview_type($resource) === 'document';
$has_next = $is_document && resource_annotation_page_preview($resource, $page + 1) !== false;

include __DIR__ . '/../../include/header.php';
?>
<div class="resource-annotation-canvas"<?php echo $embedded ? ' data-resource-tool-embedded' : ''; ?>>
    <?php if ($preview_panel) { ?>
        <aside class="resource-annotation-tools"
            aria-label="<?php echo escape($lang['annotate_annotations_label']); ?>">
            <div class="image-toolbar" role="group" aria-label="<?php echo escape($lang['tools']); ?>">
                <?php foreach ($modes as $mode => [$icon, $label]) { ?>
                    <button type="button" class="image-toolbar-button single-resource-button"
                        data-annotation-mode="<?php echo escape($mode); ?>" disabled
                        aria-pressed="<?php echo $mode === 'draw' ? 'true' : 'false'; ?>"
                        aria-label="<?php echo escape($label); ?>" title="<?php echo escape($label); ?>">
                        <i class="<?php echo escape($icon); ?>" aria-hidden="true"></i>
                    </button>
                <?php } ?>
                <?php if (resource_can_export_annotations_pdf($resource)) { ?>
                    <a class="image-toolbar-button single-resource-button" data-annotations-pdf target="_top"
                        href="<?php echo escape(generateURL(
                            $baseurl_short . 'pages/view/annotations_pdf.php',
                            resource_view_context(),
                            ['ref' => $ref]
                        )); ?>"
                        aria-label="<?php echo escape($lang['annotate_pdf_sheet_tool']); ?>"
                        title="<?php echo escape($lang['annotate_pdf_sheet_tool']); ?>">
                        <i class="icon-file-text" aria-hidden="true"></i>
                    </a>
                <?php } ?>
            </div>
        </aside>
    <?php } ?>
    <?php if ($is_document && ($page > 1 || $has_next)) { ?>
        <nav class="resource-annotation-pages" aria-label="<?php echo escape($lang['page']); ?>">
            <?php if ($page > 1) { ?>
                <a class="icon-arrow-left" aria-label="<?php echo escape($lang['previousresult']); ?>"
                    href="<?php echo escape(generateURL($annotation_url, $params, ['page' => $page - 1])); ?>"></a>
            <?php } ?>
            <?php echo escape($lang['page']) . ' ' . $page; ?>
            <?php if ($has_next) { ?>
                <a class="icon-arrow-right" aria-label="<?php echo escape($lang['nextresult']); ?>"
                    href="<?php echo escape(generateURL($annotation_url, $params, ['page' => $page + 1])); ?>"></a>
            <?php } ?>
        </nav>
    <?php } ?>
    <div class="resource-annotation-sheet" style="--annotation-aspect: <?php echo $aspect; ?>;
        <?php echo $preview_panel ? '--annotation-preview-width: ' . (int) $display_preview['width'] . 'px;' : ''; ?>">
        <span><img id="PreviewImageLarge" src="<?php echo escape($imagepre['url']); ?>"
            alt="<?php echo escape(resource_view_title($resource, $access)); ?>"
            data-original="<?php echo escape($baseurl . '/annotation/resource/' . $ref); ?>"></span>
    </div>
</div>
<?php include __DIR__ . '/../../include/preview_annotations.php'; ?>
<script>
    window.addEventListener('load', () => {
        const canvas = document.querySelector('.resource-annotation-canvas');
        const sheet = canvas.querySelector('.resource-annotation-sheet');
        const tools = canvas.querySelector('.resource-annotation-tools');
        toggleAnnotationsOption(canvas, () => {
            if (!tools) return;
            const modes = tools.querySelectorAll('[data-annotation-mode]');
            for (const button of modes) {
                button.disabled = false;
                button.addEventListener('click', () => {
                    anno.setSelectionEnabled(button.dataset.annotationMode === 'draw');
                    for (const mode of modes) mode.setAttribute('aria-pressed', String(mode === button));
                });
            }
            // Keep the original editor, field selectors and save handlers in the annotation document.
            const editor = sheet.querySelector('.annotorious-editor');
            if (editor) {
                editor.style.removeProperty('position');
                tools.append(editor);
            }
        });
        // Annotorious creates fixed-size drawing layers. Resize the image and layers together.
        new ResizeObserver(([entry]) => {
            const layer = sheet.querySelector('.annotorious-annotationlayer');
            const image = layer?.querySelector('#previewimagecopy');
            const width = image && parseFloat(getComputedStyle(image).width);
            if (width > 0) layer.style.zoom = entry.contentRect.width / width;
        }).observe(sheet);
    });
</script>
<?php include __DIR__ . '/../../include/footer.php';
