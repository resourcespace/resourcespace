<?php

include_once __DIR__ . '/../../include/boot.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
require_resource_view($ref, 'files', false, false, 'alternative_files');
include_once __DIR__ . '/../../include/authenticate.php';

$resource = get_resource_view_resource($ref);
$edit_access = get_edit_access($ref, $resource['archive'], $resource);
if (
    (getval('k', '') !== '' && !internal_share_access())
    || !$edit_access
    || checkperm('A')
) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
if ($resource['lock_user'] > 0 && $resource['lock_user'] != $userref) {
    http_response_code(403);
    exit(escape(get_resource_lock_message($resource['lock_user'])));
}
$urlparams = resource_view_context();
unset($urlparams['go'], $urlparams['curpos']);
$urlparams['ref'] = $ref;
$urlparams['resource'] = $ref;

// File mutations are unavailable for read-only resources.
$readonly = resource_file_readonly($ref);
$can_upload = !$readonly && (checkperm('c') || checkperm('d'));
$preview_failed = false;
$copy_source = getval('copyalternative', '', false, static fn($value): bool => true);
if ($copy_source !== '' && enforcePostRequest(false)) {
    if ($readonly) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    $source = is_positive_int_loose($copy_source) ? get_alternative_file($ref, (int) $copy_source) : false;
    if ($source === false) {
        http_response_code(404);
        exit(escape($lang['resourcenotfound']));
    }
    $copy = copy_alternative_file($ref, (int) $source['ref'], $preview_failed);
    if ($copy === false) {
        http_response_code(500);
        exit(escape($lang['error_generic']));
    }
}
$manager_id = 'alternative-manager-' . $ref;
$files = get_alternative_files($ref, $alt_types_organize ? 'alt_type' : '', $alt_types_organize ? 'asc' : '');
?>
<div class="resource-content resource-content-manager" id="<?php echo escape($manager_id); ?>" data-alternative-manager>
    <p>
        <a
            href="<?php echo escape(generateURL($baseurl_short . 'pages/view/files.php', $urlparams)); ?>"
            data-resource-content-link
            data-resource-content-transition="close"
        >
            <i class="icon-arrow-left" aria-hidden="true"></i>
            <?php echo escape($lang['backtofilesoverview']); ?>
        </a>
    </p>
    <?php if ($preview_failed) { ?>
        <p role="alert"><?php echo escape(str_replace(
            '%ALTFILE',
            $copy,
            $lang['jq_create_alt_previews_failure_text']
        )); ?></p>
    <?php } ?>
    <div class="resource-content-heading">
        <h5 class="single-resource-section-heading">
            <?php echo escape($lang['managealternativefilestitle']); ?>
            <?php render_help_link('user/alternative-files'); ?>
        </h5>
        <?php if ($can_upload) { ?>
            <a
                href="<?php echo escape(generateURL(
                    $baseurl_short . 'pages/view/alternative_upload.php',
                    $urlparams,
                    ['alternative' => $ref]
                )); ?>"
                data-resource-content-link
                data-resource-content-transition="open"
            >
                <i class="icon-upload" aria-hidden="true">
                </i>
                <?php echo escape($lang['alternativebatchupload']); ?>
            </a>
        <?php } ?>
    </div>
    <form
        method="post"
        id="alternative-copy-form"
        action="<?php echo escape(generateURL(
            $baseurl_short . 'pages/view/alternative_files.php',
            $urlparams
        )); ?>"
        data-resource-content-form
    >
        <?php generateFormToken('alternative-copy-form'); ?>
        <input type="hidden" name="copyalternative" value="">
    </form>
    <div class="resource-content-list">
        <?php foreach ($files as $file) {
            $id = (int) $file['ref']; ?>
            <div class="resource-content-row" data-alternative-row="<?php echo $id; ?>">
                <input
                    type="checkbox"
                    name="altcheckbox[]"
                    value="<?php echo $id; ?>"
                    aria-label="<?php echo escape($lang['select'] . ': ' . $file['name']); ?>"
                    <?php echo $readonly ? 'disabled' : ''; ?>
                >
                <?php render_alternative_file_thumbnail((int) $ref, $file); ?>
                <div class="resource-content-details">
                    <h3><?php echo escape($file['name']); ?></h3>
                    <p><?php echo escape($file['description']); ?></p>
                    <p>
                        <?php echo escape(strtoupper($file['file_extension']) ?: $lang['notuploaded']); ?> /
                        <?php echo formatfilesize($file['file_size']); ?>
                    </p>
                    <p><?php echo nicedate($file['creation_date'], true); ?></p>
                    <?php if (count($alt_types) > 1) { ?>
                        <p><?php echo escape($file['alt_type']); ?></p>
                    <?php } ?>
                </div>
                <?php if (!$readonly) { ?>
                    <div class="resource-content-actions">
                        <a
                            class="resource-content-button icon-pencil"
                            href="<?php echo escape(generateURL(
                                $baseurl_short . 'pages/view/alternative_file.php',
                                $urlparams,
                                ['ref' => $id]
                            )); ?>"
                            data-resource-content-link
                            data-resource-content-transition="open"
                            title="<?php echo escape($lang['action-edit']); ?>"
                            aria-label="<?php echo escape($lang['action-edit']); ?>"
                        ></a>
                        <button
                            type="button"
                            class="resource-content-button icon-copy"
                            data-alternative-copy="<?php echo $id; ?>"
                            title="<?php echo escape($lang['copy']); ?>"
                            aria-label="<?php echo escape($lang['copy']); ?>"
                        >
                        </button>
                        <button
                            type="button"
                            class="resource-content-button resource-content-delete icon-trash-2"
                            data-alternative-delete="<?php echo $id; ?>"
                            title="<?php echo escape($lang['action-delete']); ?>"
                            aria-label="<?php echo escape($lang['action-delete']); ?>"
                        >
                        </button>
                    </div>
                <?php } ?>
            </div>
        <?php } ?>
    </div>
    <?php if (!$readonly) { ?>
        <button type="button" class="resource-content-delete-selected" data-alternative-delete-selected disabled>
            <?php echo escape($lang['deleteselected']); ?>
        </button>
    <?php } ?>
</div>
<script>
(() => {
    const manager = document.getElementById(<?php echo encode_js_value($manager_id); ?>);
    const selectedButton = manager.querySelector('[data-alternative-delete-selected]');
    const selected = () => Array.from(manager.querySelectorAll('input[name="altcheckbox[]"]:checked'));
    const update = () => { if (selectedButton) selectedButton.disabled = selected().length === 0; };
    const form = manager.querySelector('#alternative-copy-form');
    let deleting = false;
    manager.addEventListener('change', update);
    manager.addEventListener('click', async (event) => {
        if (deleting || form.dataset.saving === '1') return;
        const copyButton = event.target.closest('[data-alternative-copy]');
        if (copyButton) {
            form.elements.copyalternative.value = copyButton.dataset.alternativeCopy;
            form.requestSubmit();
            return;
        }
        const button = event.target.closest('[data-alternative-delete], [data-alternative-delete-selected]');
        if (!button || button.disabled) return;
        const ids = button.hasAttribute('data-alternative-delete')
            ? [button.dataset.alternativeDelete] : selected().map(input => input.value);
        if (!ids.length || !confirm(<?php echo encode_js_value($lang['confirm-deletion']); ?>)) return;
        deleting = true;
        manager.querySelectorAll('button, input[type="checkbox"]').forEach(control => control.disabled = true);
        const results = await Promise.all(ids.map(id => new Promise(resolve => {
            api('delete_alternative_file', {resource: <?php echo (int) $ref; ?>, ref: id}, response => {
                if (response === true && manager.isConnected) {
                    manager.querySelector('[data-alternative-row="' + id + '"]')?.remove();
                }
                resolve(response === true);
            }, <?php echo generate_csrf_js_object('delete_alternative_file'); ?>, {onEnd: () => resolve(false)});
        })));
        if (!manager.isConnected) return;
        deleting = false;
        manager.querySelectorAll('button, input[type="checkbox"]').forEach(control => control.disabled = false);
        update();
        if (results.includes(false)) styledalert(
            <?php echo encode_js_value($lang['error']); ?>,
            <?php echo encode_js_value($lang['altfilesdeletefail']); ?>
        );
    });
})();
</script>

