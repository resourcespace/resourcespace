<?php

include '../include/boot.php';
include '../include/authenticate.php';

$ref = (int) getval('ref', 0, true);
$k = getval('k', '');
$internal_share_access = internal_share_access();
$open_editor = getval('sheet_edit', '') !== '';
$set_all = getval('sheet_set_all', '') !== '';
$save_cell = getval('sheet_save', '') !== '';
if (getval('sheet_finish', '') !== '') {
    enforcePostRequest(true);
    $response = finish_collection_sheet_review($ref, getval('collection_add', ''), getval('redirecturl', ''));
    http_response_code($response['status']);
    header('Content-Type: application/json');
    exit(json_encode($response['data']));
}
$resources = get_collection_sheet_resources($ref, $member_count);
if ($resources === false) {
    http_response_code(403);
    $message = $system_read_only ? $lang['sheet_read_only'] : $lang['no_access_to_collection'];
    if (!$open_editor && ($save_cell || $set_all)) {
        header('Content-Type: application/json');
        exit(json_encode(['errors' => [$message]]));
    }
    if ($open_editor) {
        header('Content-Type: text/plain; charset=UTF-8');
        exit($message);
    }
    exit(escape($message));
}

if ($open_editor) {
    $resource_ref = (int) getval('resource', 0, true);
    $field_ref = (int) getval('field', 0, true);
    $result = get_collection_sheet_editor($resources, $resource_ref, $field_ref);
    if ($result['status'] !== 200) {
        http_response_code($result['status']);
        header('Content-Type: text/plain; charset=UTF-8');
        exit($result['message']);
    }

    $ref = $use = $resource_ref;
    $resource = $result['resource'];
    resource_type_config_override($resource['resource_type']);
    $field = $result['field'];
    $multiple = $is_template = $upload_review_mode = $blank_edit_template = $collapsible_sections = false;
    $edit_autosave = !in_array((int) $field['type'], [
        FIELD_TYPE_CHECK_BOX_LIST,
        FIELD_TYPE_DYNAMIC_KEYWORDS_LIST,
        FIELD_TYPE_CATEGORY_TREE,
        FIELD_TYPE_DATE_RANGE,
        FIELD_TYPE_DATE_AND_OPTIONAL_TIME,
        FIELD_TYPE_EXPIRY_DATE,
    ], true) && ((int) $field['type'] !== FIELD_TYPE_DATE || $use_native_input_for_date_field);
    $check_edit_checksums = true;
    $errors = $save_errors = $locked_fields = [];
    $copyfrom = '';
    $lastglobal = false;
    $fields = [$field];
    $all_selected_nodes = get_resource_nodes($ref);
    node_field_options_override($field);
    header('Content-Type: text/html; charset=UTF-8');
    ?>
    <form class="sheet-editor" method="post">
        <?php generateFormToken('collection_sheet'); ?>
        <?php display_field(0, $field); ?>
        <?php if (!$edit_autosave) { ?>
            <button class="sheet-save" type="submit"><?php echo escape($lang['save']); ?></button>
        <?php } ?>
    </form>
    <?php
    exit();
}

if ($save_cell || $set_all) {
    enforcePostRequest(true);
    $response = $set_all
        ? set_collection_sheet_field_for_all($ref, $resources)
        : save_collection_sheet_cell($resources);
    http_response_code($response['status']);
    header('Content-Type: application/json');
    echo json_encode($response['data']);
    exit();
}

$sheet_url = $baseurl_short . 'pages/collection_sheet.php';
$sheet_params = ['ref' => $ref, 'k' => $k];
$upload_review = collection_sheet_is_upload_review($ref);
if ($upload_review) {
    $collection_add = getval('collection_add', '');
    $return_url = getval('redirecturl', '');
    $return_url = is_internal_url($return_url) ? $return_url : '';
    $review_params = ['collection_add' => $collection_add, 'redirecturl' => $return_url];
    $sheet_params += $review_params;
    $review_url = generateURL($baseurl_short . 'pages/edit.php', ['upload_review_mode' => 1] + $review_params);
    if ($member_count < 2 || count($resources) !== $member_count) {
        if (getval('ajax', '') === '') {
            redirect($review_url);
        }
        ?>
        <script>CentralSpaceLoad(<?php echo encode_js_value($review_url); ?>, true);</script>
        <?php
        return;
    }
}
$batch_url = generateURL($baseurl_short . 'pages/edit.php', [
    'ref' => $ref,
    'collection' => $ref,
    'search' => '!collection' . $ref,
    'editsearchresults' => 'true',
]);
include '../include/header.php';

$collection_name = i18n_get_collection_name(get_collection($ref, true));
$collection_url = generateURL($baseurl_short . 'pages/search.php', ['search' => '!collection' . $ref, 'k' => $k]);
if ($resources === []) {
    $too_large = $member_count > collection_sheet_resource_limit();
    ?>
    <p><?php echo escape($too_large
        ? str_replace('[count]', (string) collection_sheet_resource_limit(), $lang['sheet_limit'])
        : $lang['sheet_no_editable_resources']); ?></p>
    <p><a href="<?php echo escape($collection_url); ?>"><?php echo escape($lang['sheet_back_collection']); ?></a>
        &middot; <?php echo escape($collection_name); ?> (<?php echo (int) $member_count; ?>)</p>
    <?php if ($too_large) { ?>
        <p><a href="<?php echo escape($batch_url); ?>"><?php echo escape($lang['edit_all_resources']); ?></a></p>
    <?php } ?>
    <?php
    include '../include/footer.php';
    return;
}

$sheet = get_collection_sheet_data($resources, (int) getval('offset', 0, true));
$columns = $sheet['columns'];
$sheet_pager = $sheet['pager'];
$skipped = max(0, $member_count - count($resources));
$bulk_available = $member_count > 1 && $member_count <= COLLECTION_SHEET_MAX_BULK && $skipped === 0;
?>
<section id="collection-sheet-panel">
    <div class="sheet-context">
        <strong><?php echo escape($collection_name); ?></strong>
        <span><?php echo (int) $member_count; ?> <?php echo escape($lang[$member_count === 1 ? 'resource-1' : 'resource-2']); ?></span>
        <a href="<?php echo escape($collection_url); ?>"><?php echo escape($lang['sheet_back_collection']); ?></a>
    </div>

    <div class="sheet-scroll" aria-label="<?php echo escape($lang['edit_as_sheet']); ?>">
        <span id="sheet-grid-help" class="ui-helper-hidden-accessible"><?php echo escape($lang['sheet_grid_help']); ?></span>
        <table id="CollectionSheet" role="grid" aria-label="<?php echo escape($lang['edit_as_sheet']); ?>"
               aria-describedby="sheet-grid-help">
            <thead>
                <tr>
                    <th scope="col"><?php echo escape($lang['resourceid']); ?></th>
                    <?php foreach ($columns as $title) { ?>
                        <th scope="col"><?php echo escape($title); ?></th>
                    <?php } ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sheet['rows'] as $resource_ref => $cells) {
                    $locked = isset($sheet['locks'][$resource_ref]);
                    $edit_url = generateURL($baseurl_short . 'pages/edit.php', ['ref' => $resource_ref]);
                    $view_url = generateURL($baseurl_short . 'pages/view.php', ['ref' => $resource_ref]);
                    ?>
                    <tr>
                        <th scope="row">
                            <a class="sheet-resource-link"
                               href="<?php echo escape($locked ? $view_url : $edit_url); ?>">
                                <?php echo (int) $resource_ref; ?>
                                <?php if ($sheet['thumbnails'][$resource_ref] !== '') { ?>
                                    <img class="sheet-thumbnail"
                                         src="<?php echo escape(sanitise_url($sheet['thumbnails'][$resource_ref])); ?>"
                                         <?php if (!empty($sheet['hover_previews'][$resource_ref])) { ?>
                                             data-sheet-preview-src="<?php echo escape(sanitise_url(
                                                 $sheet['hover_previews'][$resource_ref]
                                             )); ?>"
                                         <?php } ?>
                                         alt="" loading="lazy">
                                <?php } ?>
                            </a>
                            <?php if ($locked) { ?>
                                <div class="sheet-lock"><?php echo escape($sheet['locks'][$resource_ref]); ?></div>
                            <?php } ?>
                        </th>
                        <?php foreach ($columns as $id => $title) {
                            $field = $cells[$id] ?? null;
                            if ($locked || !$field) {
                                $reason = $locked ? $sheet['locks'][$resource_ref] : $lang['sheet_cell_unavailable'];
                                ?>
                                <td class="sheet-unavailable" title="<?php echo escape($reason); ?>">
                                    <span class="ui-helper-hidden-accessible"><?php echo escape($reason); ?></span>
                                </td>
                                <?php
                                continue;
                            }
                            $label_key = $field['editable'] ? 'sheet_edit_field' : 'sheet_edit_field_new_tab';
                            $label = strtr($lang[$label_key], [
                                '[field]' => $title,
                                '[resource]' => (string) $resource_ref,
                            ]);
                            $bulk_targets = $bulk_available ? max(0, ($sheet['bulk_counts'][$id] ?? 0) - 1) : 0;
                            ?>
                            <td>
                                <div class="sheet-cell"
                                     data-resource="<?php echo (int) $resource_ref; ?>"
                                     data-title="<?php echo escape($title); ?>"
                                     data-field="<?php echo (int) $id; ?>"
                                     data-bulk-targets="<?php echo $bulk_targets; ?>">
                                    <div class="sheet-preview"><?php echo $field['preview']; ?></div>
                                    <?php if ($field['editable']) { ?>
                                        <button type="button" class="sheet-edit"
                                                aria-label="<?php echo escape($label); ?>"
                                                title="<?php echo escape($label); ?>">
                                            <i class="icon-square-pen" aria-hidden="true"></i>
                                        </button>
                                    <?php } else { ?>
                                        <?php
                                        $field_url = generateURL($baseurl_short . 'pages/edit.php', [
                                            'ref' => $resource_ref,
                                            'sheet_field' => $id,
                                        ]);
                                        ?>
                                        <a href="<?php echo escape($field_url); ?>" class="sheet-full-edit"
                                           target="_blank" rel="noopener"
                                           aria-label="<?php echo escape($label); ?>"
                                           title="<?php echo escape($label); ?>">
                                            <i class="icon-square-pen" aria-hidden="true"></i>
                                        </a>
                                    <?php } ?>
                                    <span class="sheet-status" role="status"></span>
                                </div>
                            </td>
                        <?php } ?>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
    <?php if ($upload_review || $sheet_pager['total'] > 1) { ?>
        <div class="sheet-toolbar">
            <?php if ($upload_review) { ?>
                <div class="sheet-review-actions">
                    <button type="button" class="sheet-finish-review">
                        <?php echo escape($lang['sheet_finish_upload_review']); ?>
                    </button>
                    <button type="button" class="sheet-review-secondary" data-url="<?php echo escape($review_url); ?>">
                        <?php echo escape($lang['sheet_review_one_at_a_time']); ?>
                    </button>
                </div>
            <?php } ?>
            <?php if ($sheet_pager['total'] > 1) { ?>
                <nav aria-label="<?php echo escape($lang['jumptopage']); ?>">
                    <?php pager(false, true, [
                        'curpage' => $sheet_pager['current'],
                        'totalpages' => $sheet_pager['total'],
                        'offset' => $sheet_pager['offset'],
                        'per_page' => $sheet_pager['per_page'],
                        'url' => $sheet_url,
                        'url_params' => $sheet_params,
                        'confirm_page_change' => 'if (!window.collectionSheetCanLeave()) { return false; }',
                    ]); ?>
                </nav>
            <?php } ?>
        </div>
    <?php } ?>
    <p class="sheet-progress" role="status" hidden></p>
    <?php if ($skipped > 0) { ?>
        <p class="sheet-notice">
            <?php echo escape(str_replace('[count]', (string) $skipped, $lang['sheet_skipped'])); ?>
        </p>
        <p class="sheet-notice"><?php echo escape($lang['sheet_bulk_unavailable']); ?></p>
    <?php } elseif ($member_count > COLLECTION_SHEET_MAX_BULK) { ?>
        <p class="sheet-notice">
            <?php echo escape(str_replace('[count]', (string) COLLECTION_SHEET_MAX_BULK, $lang['sheet_bulk_limit'])); ?>
            <a href="<?php echo escape($batch_url); ?>"><?php echo escape($lang['edit_all_resources']); ?></a>
        </p>
    <?php } ?>
    <img class="sheet-hover-preview" popover="manual" alt="" aria-hidden="true">
</section>
<style>
#UICenter:has(#collection-sheet-panel) {
    container-type: size;
    overflow: hidden;
    background: var(--colour-surface-50);
}
body:has(.collection-bar-holder.state-thumbs) #UICenter:has(#collection-sheet-panel) {
    height: calc(var(--uicenter-height)
        - var(--sheet-expanded-bar-height, calc(var(--actions-height) + var(--thumbs-height))));
}
#UICenter:has(#collection-sheet-panel) #CentralSpaceContainer { margin-bottom: 0; }
#UICenter:has(#collection-sheet-panel) #CentralSpace { min-height: 0; vertical-align: top; }
#collection-sheet-panel {
    display: flex;
    flex-direction: column;
    height: 100cqh;
}
body:has(.collection-bar-holder.state-closed) #collection-sheet-panel {
    height: calc(100cqh - var(--toggle-height));
}
body:has(#collection-sheet-panel) .collection-bar-holder:is(.state-actions, .state-thumbs)
    > .collection-bar-toggle-button {
    position: relative;
    transform: translateY(calc(var(--toggle-height) + var(--space-16)));
    margin-left: var(--space-16);
    border-radius: var(--space-4);
}
body:has(#collection-sheet-panel) .collection-bar-holder:is(.state-actions, .state-thumbs)
    > .collection-bar-actions-section {
    padding-inline-start: calc(var(--toggle-height) + 2 * var(--space-16));
}
#collection-sheet-panel > :not(.sheet-scroll) { flex: none; }
.sheet-context { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-12); padding: var(--space-8); }
.sheet-preview .fixedlistnodepill { background: var(--colour-surface-300); color: var(--colour-typography-700); }
.sheet-editor input:checked + .customFieldLabel { background: transparent; color: inherit; }
.sheet-editor textarea { resize: vertical; max-height: min(60vh, 32rem); }
.sheet-bulk-value {
    background: var(--colour-surface-100);
    padding: var(--space-8);
    max-height: 25vh;
    overflow: auto;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}
.sheet-bulk-dialog .ui-dialog-title { white-space: normal; }
.sheet-bulk-dialog .ui-dialog-buttonpane { text-align: end; }
.sheet-bulk-dialog .ui-dialog-buttonpane button { background: var(--colour-surface-100); color: var(--colour-typography-700); }
.sheet-bulk-dialog .ui-dialog-buttonpane .sheet-primary { background: var(--colour-brand-primary-default); color: var(--colour-global-white); }
.sheet-bulk-dialog .ui-dialog-buttonpane .sheet-clear { background: var(--form-destructive-background); color: var(--form-destructive-text); }
.sheet-toolbar {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    align-items: center;
    gap: var(--space-12);
    margin-block: var(--space-12);
    padding-inline: var(--space-16);
}
.sheet-review-actions {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-8);
    margin-inline-end: auto;
}
.sheet-review-actions button { margin: 0; }
.sheet-review-actions .sheet-review-secondary {
    background: var(--colour-surface-50);
    border: 1px solid var(--colour-link-primary-default);
    box-shadow: none;
    color: var(--colour-link-primary-default);
}
.sheet-review-actions .sheet-review-secondary:is(:hover, :focus-visible) {
    background: var(--colour-surface-card-icon-background-hover);
}
.sheet-progress:not([hidden]), .sheet-notice {
    margin: 0;
    padding: var(--space-8) var(--space-16);
    overflow-wrap: anywhere;
}
.sheet-progress[data-state="error"] {
    max-height: 25vh;
    overflow-y: auto;
    white-space: pre-line;
    color: var(--form-destructive-text);
}
.sheet-toolbar .TopInpageNavRight {
    position: static;
    display: block;
    margin: 0;
}
.sheet-scroll {
    flex: 1 1 0;
    overflow: auto;
    max-width: 100%;
    min-height: 0;
}
.sheet-scroll::-webkit-scrollbar { width: 12px; height: 12px; }
.sheet-scroll::-webkit-scrollbar-track, .sheet-scroll::-webkit-scrollbar-corner {
    background: var(--colour-surface-100);
}
.sheet-scroll::-webkit-scrollbar-thumb {
    background: var(--colour-surface-500);
    border: 2px solid var(--colour-surface-100);
    border-radius: var(--space-8);
}
@supports not selector(::-webkit-scrollbar) {
    .sheet-scroll { scrollbar-color: var(--colour-surface-500) var(--colour-surface-100); }
}
#CollectionSheet {
    --sheet-gridline: var(--colour-surface-400);
    --sheet-header: var(--colour-surface-300);
    --sheet-selection: var(--colour-link-primary-default);

    border-collapse: separate;
    border-spacing: 0;
    min-width: 100%;
    width: max-content;
    background: var(--colour-surface-50);
    font-size: 0.875rem;
    line-height: 1.4;
}
#CollectionSheet > :is(thead, tbody) > tr > :is(th, td) {
    border: 0;
    border-block-end: 1px solid var(--sheet-gridline);
    border-inline-end: 1px solid var(--sheet-gridline);
    padding: var(--space-4) var(--space-8);
    vertical-align: top;
    text-align: start;
}
#CollectionSheet > thead > tr > th {
    position: sticky;
    top: 0;
    background: var(--sheet-header);
    border-block-end-color: var(--colour-surface-500);
    padding-block: var(--space-8);
    font-size: inherit;
    letter-spacing: normal;
    text-transform: none;
    z-index: 2;
}
#CollectionSheet > :is(thead, tbody) > tr > th:first-child {
    position: sticky;
    inset-inline-start: 0;
    border-inline-end-color: var(--colour-surface-500);
    z-index: 1;
}
#CollectionSheet > thead > tr > th:first-child { z-index: 3; }
#CollectionSheet > tbody > tr > th { background: var(--colour-surface-200); }
#CollectionSheet > tbody > tr:has(> td .sheet-cell:focus-within) > th {
    background: var(--colour-surface-card-icon-background-hover);
}
#CollectionSheet > tbody > tr > td:has(> .sheet-cell:hover) { background: var(--colour-surface-100); }
#CollectionSheet > tbody > tr > td:has(> .sheet-cell:focus-within, > .sheet-cell > .sheet-editor) {
    box-shadow: inset 0 0 0 2px var(--sheet-selection);
    background: var(--colour-surface-card-icon-background);
}
#CollectionSheet td.sheet-unavailable { background: var(--colour-surface-200); }
.sheet-resource-link {
    display: inline-flex;
    align-items: center;
    gap: var(--space-8);
    min-height: var(--space-24);
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}
.sheet-thumbnail { display: block; max-width: var(--space-48); max-height: var(--space-48); }
.sheet-hover-preview {
    position: fixed;
    inset: auto;
    margin: 0;
    padding: 0;
    max-width: calc(100vw - 2 * var(--space-8));
    border: 1px solid var(--colour-surface-200);
    border-radius: var(--space-4);
    box-shadow: var(--effect-style-elevation-level-1-shadow);
    pointer-events: none;
}
.sheet-lock { max-width: 140px; overflow-wrap: anywhere; }
.sheet-cell {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    column-gap: var(--space-12);
    width: 200px;
    min-height: var(--space-24);
}
.sheet-preview {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
.sheet-preview:not(:has(.fixedlistnodepill)) {
    max-height: 4.2em;
    overflow: hidden;
}
.sheet-preview:has(p) { white-space: normal; }
.sheet-preview p { margin: 0; padding: 0; }
.sheet-preview :is(img, table) { max-width: 100%; }
.sheet-edit, .sheet-full-edit {
    align-self: start;
    margin: 0;
    padding: var(--space-4);
    border: 0;
    box-shadow: none;
    background: transparent;
    color: var(--colour-link-primary-default);
    cursor: pointer;
}
.sheet-edit:is(:hover, :focus-visible), .sheet-full-edit:is(:hover, :focus-visible) {
    background: var(--colour-surface-card-icon-background-hover);
}
.sheet-cell > :is(.sheet-editor, .sheet-status) { grid-column: 1 / -1; }
.sheet-cell:has(.sheet-editor) { width: min(400px, 75vw); }
.sheet-editor { min-width: 0; }
.sheet-editor .Question { border: 0; padding: 0; margin: 0; }
.sheet-editor .Question > label { float: none; width: auto; display: block; }
.sheet-editor :is(.stdwidth, .dynamickeywords, textarea) {
    box-sizing: border-box;
    max-width: 100%;
}
#CollectionSheet .sheet-editor .FormHelp { clear: both; margin-left: 0; }
.sheet-editor .Question .Fixed:has(.CategoryBox), .sheet-editor .CategoryBox {
    box-sizing: border-box;
    width: 100%;
}
.sheet-editor .Fixed > .jstree { overflow-x: auto; }
.sheet-editor .FormHelpInner { width: auto; max-width: 100%; overflow-wrap: anywhere; }
.sheet-save { margin-top: var(--space-8); }
.sheet-editor .customFieldset { min-inline-size: 0; }
.sheet-editor .customFieldset > table { display: block; }
.sheet-editor .customFieldset > table > tbody {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 110px), 1fr));
    align-items: start;
    gap: var(--space-4) var(--space-12);
}
.sheet-editor .customFieldset > table > tbody > tr { display: contents; }
.sheet-editor .customFieldset > table > tbody > tr > td {
    display: flex;
    align-items: baseline;
    gap: var(--space-4);
    min-width: 0;
    max-width: 100%;
    padding: 0;
}
.sheet-editor .customFieldset input[type="checkbox"] {
    flex: none;
    margin: 0;
}
.sheet-editor .customFieldset .customFieldLabel {
    float: none;
    max-width: 100%;
    margin: 0;
    overflow-wrap: anywhere;
}
.sheet-status { display: block; overflow-wrap: anywhere; }
.sheet-cell[data-state="saved"] .sheet-status:not(:empty) {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-4) var(--space-12);
    margin-bottom: var(--space-8);
}
.sheet-saved {
    display: inline-flex;
    align-items: center;
    gap: var(--space-4);
}
.sheet-saved .icon-check { color: var(--colour-feedback-success-default); }
.sheet-status .sheet-set-all {
    background: transparent;
    border: 0;
    box-shadow: none;
    color: var(--colour-link-primary-default);
    font-size: inherit;
    margin: 0;
    padding: var(--space-4);
}
.sheet-status .sheet-set-all:is(:hover, :focus-visible) { text-decoration: underline; }
.sheet-cell[data-state="error"] { outline: 2px solid var(--form-destructive-text); }
</style>
<script>
jQuery(function ($) {
    const panel = $('#collection-sheet-panel');
    const table = panel.find('#CollectionSheet');
    const progress = panel.find('.sheet-progress');
    const center = panel[0]?.closest('#UICenter');
    const collection = document.getElementById('CollectionDiv');
    if (center && collection) {
        const resize = new ResizeObserver(() => {
            if (!panel[0].isConnected) {
                resize.disconnect();
                return;
            }
            const bar = collection.querySelector('.collection-bar-holder');
            const toggle = bar?.querySelector('.collection-bar-toggle-button');
            if (toggle) {
                const height = bar.getBoundingClientRect().height - toggle.getBoundingClientRect().height;
                center.style.setProperty('--sheet-expanded-bar-height', height + 'px');
            }
        });
        resize.observe(collection);
        resize.observe(panel[0]);
    }
    const url = <?php echo encode_js_value(generateURL($sheet_url, $sheet_params)); ?>;
    const tokenName = <?php echo encode_js_value($CSRF_token_identifier); ?>;
    const token = <?php echo encode_js_value(generateCSRFToken($usersession, 'collection_sheet')); ?>;
    const messages = <?php echo encode_js_value([
        'saving' => $lang['sheet_saving'],
        'saved' => $lang['sheet_saved'],
        'failed' => $lang['sheet_failed'],
        'invalidDate' => $lang['invalid_date_generic'],
        'setAll' => $lang['sheet_set_all'],
        'collection' => $collection_name,
        'cancel' => $lang['cancel'],
        'one_target' => $lang['sheet_one_target'],
        'many_targets' => $lang['sheet_many_targets'],
        'apply_title' => $lang['sheet_apply_title'],
        'replace_title' => $lang['sheet_replace_title'],
        'clear_title' => $lang['sheet_clear_title'],
        'bulk_scope' => $lang['sheet_bulk_scope'],
        'replace_warning' => $lang['sheet_replace_warning'],
        'add_warning' => $lang['sheet_add_warning'],
        'clear_warning' => $lang['sheet_clear_warning'],
        'replace_action' => $lang['sheet_replace_action'],
        'clear_action' => $lang['sheet_clear_action'],
        'add_existing' => $lang['sheet_add_existing'],
        'replace_existing' => $lang['sheet_replace_existing'],
        'bulkSaving' => $lang['sheet_bulk_saving'],
        'bulkSaved' => $lang['sheet_set_all_complete'],
    ]); ?>;
    let pending = false;
    let bulkSaving = false;
    let activeCell = null;
    let nextEditor = null;
    let returnFocus = false;

    const gridControls = '.sheet-resource-link, .sheet-edit, .sheet-full-edit, .sheet-preview a[href], .sheet-set-all';
    let gridStop = table.find(gridControls).attr('tabindex', -1).first().attr('tabindex', 0);
    table.on('focusin', gridControls, function () {
        gridStop.attr('tabindex', -1);
        gridStop = $(this).attr('tabindex', 0);
    });
    table.on('keydown', gridControls, function (event) {
        const row = this.closest('tr');
        const column = this.closest('td, th').cellIndex;
        const controls = $(row).find(gridControls).filter(':visible:enabled, a:visible');
        const index = controls.index(this);
        let target;
        if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
            target = controls[index + (event.key === 'ArrowRight' ? 1 : -1)];
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            const step = event.key === 'ArrowDown' ? 1 : -1;
            for (let r = row.rowIndex + step; table[0].rows[r] && !target; r += step) {
                target = $(table[0].rows[r].cells[column]).find(gridControls).filter(':visible:enabled, a:visible')[0];
            }
        } else if (event.key === 'Home' || event.key === 'End') {
            target = controls[event.key === 'Home' ? 0 : controls.length - 1];
        } else {
            return;
        }
        event.preventDefault();
        target?.focus();
    });
    const editorValues = form => form.find(':input').not('[name$="_selector"], [name$="_checksum"]').serialize();
    const closeEditor = () => {
        if (!activeCell) {
            return;
        }
        // Removing a focused control may fire its blur autosave during teardown.
        const cell = activeCell;
        activeCell = null;
        cell.find('.sheet-editor textarea[id]').each(function () {
            window.tinymce?.get(this.id)?.remove();
        });
        cell.find('.sheet-editor').remove();
        cell.find('.sheet-edit, .sheet-preview').show();
    };
    const syncRichText = form => form.find('textarea[id]').each(function () {
        const editor = window.tinymce?.get(this.id);
        if (editor?.isDirty()) {
            editor.save();
        }
    });
    const editorKey = event => {
        const textInput = event.target.matches?.('input:is([type="text"], [type="number"], :not([type]))')
            && event.target.name === 'field_' + activeCell?.data('field');
        if (event.key === 'Enter' && !event.isComposing && activeCell && (textInput || event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            activeCell.find('.sheet-editor').trigger('submit');
            return;
        }
        if (event.key !== 'Escape' || pending || !activeCell) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        const cell = activeCell;
        closeEditor();
        cell.removeAttr('data-state').find('.sheet-status').empty();
        cell.find('.sheet-edit').trigger('focus');
    };
    table.on('keydown', '.sheet-editor', editorKey);
    // Keystrokes in a rich text iframe do not bubble to the sheet.
    panel[0].addEventListener('load', event => {
        const frame = event.target;
        if (frame.matches?.('.sheet-editor iframe.tox-edit-area__iframe')) {
            frame.contentDocument?.addEventListener('keydown', editorKey);
        }
    }, true);
    const requestErrors = xhr => Object.values(xhr?.responseJSON?.errors || {});
    const hasUnsavedValues = () => {
        const form = activeCell?.find('.sheet-editor');
        return form?.length && editorValues(form) !== form.data('saved-values');
    };
    window.collectionSheetCanLeave = () => !panel[0]?.isConnected || (!pending && !hasUnsavedValues());
    panel.on('click', '.sheet-review-actions button[data-url]', function () {
        if (window.collectionSheetCanLeave()) {
            CentralSpaceLoad(this.dataset.url, true);
        }
    });
    panel.on('click', '.sheet-finish-review', function () {
        if (!window.collectionSheetCanLeave()) {
            return;
        }
        pending = true;
        table.prop('inert', true);
        progress.attr('data-state', 'saving').prop('hidden', false).text(messages.saving);
        $.post(url, {sheet_finish: 1, ajax: 'true', [tokenName]: token}, null, 'json')
            .done(result => {
                pending = false;
                CentralSpaceLoad(result.url, true);
            })
            .fail(xhr => progress.attr('data-state', 'error').text(requestErrors(xhr).join('\n') || messages.failed))
            .always(() => {
                pending = false;
                table.prop('inert', false);
            });
    });
    panel[0]?.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && event.target.matches('.JumpTo') && !window.collectionSheetCanLeave()) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);
    panel.find('.sheet-scroll').scrollLeft(0);

    const hoverPreview = panel.find('.sheet-hover-preview')[0];
    if (hoverPreview?.showPopover) {
        const thumbnailSelector = '.sheet-thumbnail[data-sheet-preview-src]';
        let hoveredThumbnail = null;
        let hoverTimer;
        const hidePreview = () => {
            clearTimeout(hoverTimer);
            hoveredThumbnail = null;
            hoverPreview.hidePopover();
        };
        table.on('pointerenter', thumbnailSelector, function (event) {
            if (event.originalEvent?.pointerType === 'touch') {
                return;
            }
            hidePreview();
            const thumbnail = this;
            hoveredThumbnail = thumbnail;
            hoverTimer = window.setTimeout(async () => {
                if (!thumbnail.isConnected) {
                    return;
                }
                hoverPreview.src = thumbnail.dataset.sheetPreviewSrc;
                try {
                    await hoverPreview.decode();
                } catch {
                    return;
                }
                if (hoveredThumbnail !== thumbnail || !thumbnail.isConnected) {
                    return;
                }
                const gap = 8;
                const bounds = panel[0].getBoundingClientRect();
                const bottom = Math.min(bounds.bottom, window.innerHeight);
                hoverPreview.style.maxHeight = Math.max(1, bottom - bounds.top - 2 * gap) + 'px';
                hoverPreview.showPopover();
                const thumb = thumbnail.getBoundingClientRect();
                const {width, height} = hoverPreview.getBoundingClientRect();
                hoverPreview.style.left = (thumb.right + width + 2 * gap <= window.innerWidth
                    ? thumb.right + gap : Math.max(gap, thumb.left - width - gap)) + 'px';
                hoverPreview.style.top = Math.max(bounds.top + gap, Math.min(thumb.top, bottom - height - gap)) + 'px';
            }, 1000);
        }).on('pointerleave', thumbnailSelector, hidePreview);
        panel.find('.sheet-scroll').on('scroll', hidePreview);
    }

    $(document).off('pointerdown.collectionSheet focusin.collectionSheet').on('pointerdown.collectionSheet focusin.collectionSheet', function (event) {
        if (!activeCell?.[0].isConnected || activeCell[0].contains(event.target)
            || $(event.target).closest('.tox-tinymce-aux, .ui-autocomplete, #ui-datepicker-div').length) {
            return;
        }
        returnFocus = false;
        const pencil = event.target.closest('.sheet-edit');
        if (event.type === 'pointerdown') {
            nextEditor = pencil && table[0].contains(pencil) ? pencil : null;
        }
        const form = activeCell.find('.sheet-editor');
        if (!form.length || pending) {
            return;
        }
        syncRichText(form);
        if (hasUnsavedValues()) {
            window.AutoSave(activeCell.data('field'));
        } else if (!nextEditor) {
            closeEditor();
        }
    });

    table.on('click', '.sheet-edit', function (event) {
        event.preventDefault();
        if (pending && activeCell?.attr('data-state') === 'saving') {
            nextEditor = this;
            return;
        }
        if (!window.collectionSheetCanLeave()) {
            return;
        }
        const cell = $(this).closest('.sheet-cell');
        closeEditor();
        table.find('.sheet-cell[data-state="saved"]').removeAttr('data-state data-checksum')
            .find('.sheet-status').empty();
        nextEditor = null;
        returnFocus = true;
        activeCell = cell;
        pending = true;
        $.get(url, {sheet_edit: 1, resource: cell.data('resource'), field: cell.data('field')})
            .done(function (html) {
                cell.find('.sheet-edit, .sheet-preview').hide();
                cell.find('.sheet-status').empty().before(html);
                const form = cell.find('.sheet-editor');
                form.data('saved-values', editorValues(form));
                $(function () {
                    if (activeCell === cell) {
                        form.find(':input:visible').first().trigger('focus');
                    }
                });
            }).fail(function (xhr) {
                if (xhr.status === 403) {
                    cell.find('.sheet-edit').prop('disabled', true);
                }
                cell.find('.sheet-status').text(xhr.status === 403 ? xhr.responseText : messages.failed);
            }).always(function () { pending = false; });
    });

    window.AutoSave = function (field) {
        if (pending || !activeCell?.[0].isConnected || Number(field) !== Number(activeCell.data('field'))) {
            return;
        }
        const cell = activeCell;
        const form = cell.find('.sheet-editor');
        const dateField = 'field_' + field;
        if (form.find('[name="' + dateField + '-y"]').length
            && (!sufficientDateParts(dateField) || window.validate_date_field?.(dateField, false) === false)) {
            nextEditor = null;
            cell.attr('data-state', 'error').find('.sheet-status').text(messages.invalidDate);
            return;
        }
        const submittedValues = editorValues(form);
        const data = form.serializeArray();
        data.push(
            {name: 'sheet_save', value: 1},
            {name: 'resource', value: cell.data('resource')},
            {name: 'field', value: field},
            {name: 'ajax', value: 'true'}
        );
        let saved = false;
        pending = true;
        cell.attr('data-state', 'saving').find('.sheet-status').text(messages.saving);
        $.ajax({url, method: 'POST', data, dataType: 'json'})
            .done(function (result) {
                const errors = Object.values(result.errors || {});
                if (errors.length) {
                    cell.attr('data-state', 'error').find('.sheet-status').text(errors.join('; '));
                    return;
                }
                saved = true;
                form.find('[name="field_' + field + '_checksum"]').val(result.checksum);
                form.data('saved-values', submittedValues);
                cell.data('multiple', result.multiple);
                cell.attr({'data-state': 'saved', 'data-checksum': result.checksum});
                cell.find('.sheet-preview').html(DOMPurify.sanitize(result.preview)).find('a[href]').attr('tabindex', -1);
                const savedLabel = $('<span>', {class: 'sheet-saved'}).append(
                    $('<i>', {class: 'icon-check', 'aria-hidden': 'true'}),
                    $('<span>').text(messages.saved)
                );
                const status = cell.find('.sheet-status').empty().append(savedLabel);
                window.setTimeout(() => savedLabel.remove(), 3000);
                if (cell.data('bulk-targets') > 0) {
                    status.append($('<button>', {type: 'button', tabindex: -1, class: 'sheet-set-all', text: messages.setAll}));
                }
            }).fail(function (xhr) {
                const errors = requestErrors(xhr);
                if (xhr.status === 403) {
                    closeEditor();
                    cell.find('.sheet-edit').prop('disabled', true);
                }
                cell.attr('data-state', 'error').find('.sheet-status').text(errors.join('; ') || messages.failed);
            }).always(function () {
                pending = false;
                if (saved && hasUnsavedValues()) {
                    window.AutoSave(field);
                } else if (saved) {
                    closeEditor();
                    if (nextEditor) {
                        const button = nextEditor;
                        nextEditor = null;
                        $(button).trigger('click');
                    } else if (returnFocus && (document.activeElement === document.body || cell[0].contains(document.activeElement))) {
                        cell.find('.sheet-edit').trigger('focus');
                    }
                }
                if (!pending || !saved) {
                    nextEditor = null;
                }
            });
    };

    // A pointer click on Save should submit the current draft without starting a blur autosave first.
    table.on('pointerdown', '.sheet-save', function (event) {
        event.preventDefault();
    });
    table.on('submit', '.sheet-editor', function (event) {
        event.preventDefault();
        returnFocus = true;
        syncRichText($(this));
        if (hasUnsavedValues()) {
            window.AutoSave($(this).closest('.sheet-cell').data('field'));
        } else if (!pending) {
            const cell = activeCell;
            closeEditor();
            cell?.find('.sheet-edit').trigger('focus');
        }
    });
    table.on('click', '.sheet-set-all', function () {
        if (!window.collectionSheetCanLeave()) {
            return;
        }
        const cell = $(this).closest('.sheet-cell');
        const count = cell.data('bulk-targets');
        const targets = count === 1 ? messages.one_target : messages.many_targets.replace('[count]', count);
        const preview = cell.find('.sheet-preview');
        const pills = preview.find('.fixedlistnodepill');
        const value = pills.length ? pills.map((_, pill) => pill.textContent).get().join(', ') : preview[0].innerText.trim();
        const multiple = value && cell.data('multiple');
        const format = text => text.replace(/\[(targets|field)\]/g, (_, key) => key === 'targets' ? targets : cell.attr('data-title'));
        const dialog = $('<div>').append($('<p>').text(messages.bulk_scope.replace('[collection]', () => messages.collection)));
        if (value) {
            dialog.append($('<p>', {class: 'sheet-bulk-value'}).text(value));
        }
        dialog.append($('<p>').text(!value ? messages.clear_warning : multiple ? messages.add_warning : messages.replace_warning));
        const action = (text, mode, css) => ({
            text, class: css,
            click() {
                dialog.dialog('close');
                applyToCollection(cell, mode);
            }
        });
        const buttons = [{text: messages.cancel, class: 'sheet-cancel', click: () => dialog.dialog('close')}];
        if (multiple) {
            buttons.push(action(messages.replace_existing, 'replace', 'sheet-replace'),
                action(messages.add_existing, 'add', 'sheet-add sheet-primary'));
        } else {
            buttons.push(action(format(value ? messages.replace_action : messages.clear_action), 'replace',
                value ? 'sheet-replace sheet-primary' : 'sheet-clear'));
        }
        dialog.dialog({
            modal: true, resizable: false, width: Math.min(480, window.innerWidth - 24),
            classes: {'ui-dialog': 'sheet-bulk-dialog'}, buttons,
            title: format(!value ? messages.clear_title : multiple ? messages.apply_title : messages.replace_title),
            open: () => dialog.dialog('widget').find('.sheet-cancel').trigger('focus'),
            close: () => dialog.dialog('destroy').remove()
        });
    });
    function applyToCollection(cell, mode) {
        const field = cell.data('field');
        const checksum = 'field_' + field + '_checksum';
        const data = {
            sheet_set_all: 1,
            sheet_mode: mode,
            sheet_target_count: cell.data('bulk-targets'),
            ajax: 'true',
            resource: cell.data('resource'),
            field,
            [tokenName]: token,
            [checksum]: cell.attr('data-checksum'),
        };
        pending = bulkSaving = true;
        table.attr('aria-busy', 'true').prop('inert', true);
        progress.attr('data-state', 'saving').text(messages.bulkSaving).prop('hidden', false);
        $.ajax({url, method: 'POST', data, dataType: 'json'})
            .done(function (result) {
                const errors = Object.values(result.errors || {});
                progress.attr('data-state', errors.length ? 'error' : 'saved')
                    .text(errors.join('; ') || messages.bulkSaved);
                if (!errors.length) {
                    pending = false;
                    CentralSpaceLoad(window.location.href, true);
                }
            }).fail(function (xhr) {
                progress.attr('data-state', 'error').text(requestErrors(xhr).join('; ') || messages.failed);
            }).always(function () {
                pending = bulkSaving = false;
                table.removeAttr('aria-busy').prop('inert', false);
            });
    }
    $(window).off('beforeunload.collectionSheet').on('beforeunload.collectionSheet', function (event) {
        if (bulkSaving || !window.collectionSheetCanLeave()) {
            event.preventDefault();
            event.originalEvent.returnValue = '';
        }
    });
});
</script>
<?php include '../include/footer.php';
