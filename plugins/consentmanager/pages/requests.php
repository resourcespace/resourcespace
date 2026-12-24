<?php

include_once __DIR__ . '/../../../include/boot.php';
include __DIR__ . '/../../../include/authenticate.php';

$error = '';
$notice = '';
$manual_link = '';
$submitted = null;
$collection = (int) getval('collection', 0);
try {
    consentmanager_external_require_manager();
    $context = $collection > 0 ? consentmanager_external_collection_context($collection) : null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && enforcePostRequest(false)) {
        $action = getval('cm_action', '');
        $ref = (int) getval('request', 0);
        switch ($action) {
            case 'create':
                $selected = $_POST['resources'] ?? [];
                if (!is_array($selected)) {
                    throw new InvalidArgumentException('cm_external_invalid');
                }
                try {
                    $ref = consentmanager_external_create($collection, $_POST, $selected);
                } catch (InvalidArgumentException $e) {
                    $submitted = array_filter($_POST, 'is_string');
                    $submitted['consent_usage'] = is_array($_POST['consent_usage'] ?? null)
                        ? $_POST['consent_usage'] : [];
                    $submitted['resources'] = $selected;
                    $error = $lang[$e->getMessage()] ?? $lang['cm_external_invalid'];
                    break;
                }
                $notice = $lang[consentmanager_external_send($ref) ? 'cm_external_sent' : 'cm_external_mail_failed'];
                $collection = 0;
                $context = null;
                break;
            case 'send':
                $notice = $lang[consentmanager_external_send($ref) ? 'cm_external_sent' : 'cm_external_mail_failed'];
                break;
            case 'link':
                $manual_link = consentmanager_external_issue_link($ref)['url'];
                $notice = $lang['cm_external_manual_link_ready'];
                break;
            case 'revoke':
                consentmanager_external_revoke($ref);
                $notice = $lang['cm_external_revoked'];
                break;
            case 'withdraw':
                consentmanager_external_revoke($ref, true);
                break;
            default:
                throw new InvalidArgumentException('cm_external_invalid');
        }
    }
    $request_find = getval('request_find', '');
    $request_status = getval('request_status', 'all');
    $request_list = consentmanager_external_request_page(
        $request_find,
        $request_status,
        (int) getval('offset', 0),
        (int) $default_perpage_list
    );
    $requests = $request_list['rows'];
    $consent_list_params = ['request_find' => $request_find, 'request_status' => $request_status];
    $request_detail = getval('audit', '') !== ''
        ? consentmanager_external_manage_request((int) getval('audit', 0)) : null;
    if ($request_detail) {
        $request_list['rows'] = [$request_detail];
        $request_list['total'] = 1;
    }
    $templates = consentmanager_external_templates();
    $events = getval('audit', '') !== '' ? consentmanager_external_events((int) getval('audit', 0)) : [];
} catch (Throwable $e) {
    $error = $lang[$e->getMessage()] ?? $lang['cm_external_failed'];
}
include __DIR__ . '/../../../include/header.php';
$title = $lang[$collection > 0 ? 'cm_external_request' : 'cm_external_requests'];
$trail = [];
if (isset($requests)) {
    $is_admin = checkperm('t');
    $trail = [
        [
            'title' => $is_admin ? $lang['teamcentre'] : $lang['home'],
            'href' => $baseurl_short . ($is_admin ? 'pages/team/team_home.php' : 'pages/home.php'),
        ],
        ['title' => $lang['manageconsents'], 'href' => $baseurl_short . 'plugins/consentmanager/pages/list.php'],
        ['title' => !empty($request_detail) ? $lang['cm_external_request_reference'] . ' #' . $request_detail['ref'] : $title],
    ];
}
render_admin_page_header($title, $trail);
?>
<div class="main-content">
    <?php if ($error !== '') {
        ?><p role="alert"><?php echo escape($error); ?></p><?php
    }
    if ($notice !== '') {
        ?><p role="status"><?php echo escape($notice); ?></p><?php
    }
    if ($manual_link !== '') { ?>
        <div class="Question">
            <label for="cm-manual-link"><?php echo escape($lang['cm_external_recipient_link']); ?></label>
            <input class="stdwidth" id="cm-manual-link" type="url" readonly
                value="<?php echo escape($manual_link); ?>" onclick="this.select();">
            <a href="#" onclick="const input=document.getElementById('cm-manual-link'); input.select(); if(navigator.clipboard){navigator.clipboard.writeText(input.value).catch(function(){});} return false;">
                <i class="icon-copy" aria-hidden="true"></i> <?php echo escape($lang['cm_external_copy_link']); ?>
            </a>
            <div class="clearerleft"></div>
        </div>
    <?php }
    if (isset($requests)) { ?>
        <?php if ($context) { ?>
            <h2><?php echo escape($context['collection']['name']); ?></h2>
            <p><?php echo escape($lang['cm_external_owner'] . ': ' . $userfullname); ?></p>
        <?php } ?>

        <?php if ($collection === 0) {
            include __DIR__ . '/../include/external_request_list.php';
        } ?>
        <?php if ($events) { ?>
            <h2><?php echo escape($lang['cm_external_audit']); ?></h2>
            <div class="Listview consent-table">
                <table class="ListviewStyle consent-audit">
                    <thead>
                        <tr class="ListviewTitleStyle">
                            <th scope="col"><?php echo escape($lang['cm_external_date']); ?></th>
                            <th scope="col"><?php echo escape($lang['action']); ?></th>
                            <th scope="col"><?php echo escape($lang['cm_external_revision']); ?></th>
                            <th scope="col"><?php echo escape($lang['cm_external_checksum']); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($events as $event) { ?>
                            <tr>
                                <td><?php echo escape($event['created']); ?></td>
                                <td>
                                    <?php echo escape(
                                        $lang['cm_external_event_' . $event['event']] ?? $event['event']
                                    ); ?>
                                </td>
                                <td><?php echo $event['revision'] ? escape($event['revision']) : '&mdash;'; ?></td>
                                <td>
                                    <?php echo $event['document_hash'] ? escape($event['document_hash']) : '&mdash;'; ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php }
        if ($context && !$context['assets']) { ?>
            <p><?php echo escape($lang['cm_external_empty']); ?></p>
        <?php } elseif ($context && !$templates) { ?>
            <p><?php echo escape($lang['cm_external_no_templates']); ?></p>
        <?php } elseif ($context) {
            $required_label = ' (' . $lang['required'] . ')';
            $selected_template = $submitted['template'] ?? $consentmanager_external_default_template;
            $expiry = $submitted['expires'] ?? date(
                'Y-m-d',
                strtotime('+' . max(1, (int) $consentmanager_external_validity_days) . ' days')
            );
            ?>
            <h2><?php echo escape($lang['cm_external_new']); ?></h2>
            <form method="post" id="cm-create-request" onsubmit="
                for (const group of this.querySelectorAll('fieldset[data-required-message]')) {
                    if (!group.querySelector('input:checked')) {
                        const first = group.querySelector('input');
                        first.setCustomValidity(group.dataset.requiredMessage);
                        first.reportValidity();
                        return false;
                    }
                }
                return CentralSpacePost(this, true);">
                <?php generateFormToken('cm_external_create'); ?>
                <input type="hidden" name="cm_action" value="create">
                <?php foreach (['recipient_name', 'recipient_email', 'guardian', 'personal_message'] as $field) {
                    $required = in_array($field, ['recipient_name', 'recipient_email'], true);
                    $value = $submitted[$field] ?? '';
                    ?>
                    <div class="Question">
                        <label for="cm-<?php echo escape($field); ?>">
                            <?php echo escape($lang['cm_external_' . $field] . ($required ? $required_label : '')); ?>
                        </label>
                        <?php if ($field === 'personal_message') { ?>
                            <textarea class="stdwidth" rows="4" id="cm-personal_message"
                                name="personal_message" maxlength="5000"><?php echo escape($value); ?></textarea>
                        <?php } else { ?>
                            <input class="stdwidth" id="cm-<?php echo escape($field); ?>"
                                name="<?php echo escape($field); ?>" maxlength="200"
                                type="<?php echo $field === 'recipient_email' ? 'email' : 'text'; ?>"
                                value="<?php echo escape($value); ?>" <?php echo $required ? 'required' : ''; ?>>
                        <?php } ?>
                        <div class="clearerleft"></div>
                    </div>
                <?php } ?>
                <div class="Question">
                    <label><?php echo escape($lang['usage'] . $required_label); ?></label>
                    <fieldset class="tickset"
                        data-required-message="<?php echo escape($lang['cm_external_select_usage']); ?>"
                        onchange="this.querySelector('input').setCustomValidity('');">
                        <legend class="accessibility-hidden"><?php echo escape($lang['usage']); ?></legend>
                        <?php foreach ($consent_usage_mediums as $index => $medium) {
                            $checked = in_array($medium, $submitted['consent_usage'] ?? [], true);
                            ?>
                            <div class="Inline">
                                <input type="checkbox" name="consent_usage[]" id="cm-usage-<?php echo (int) $index; ?>"
                                    value="<?php echo escape($medium); ?>"
                                    <?php echo $checked ? 'checked' : ''; ?>>
                                <label for="cm-usage-<?php echo (int) $index; ?>">
                                    <?php echo escape(lang_or_i18n_get_translated($medium, 'consent_usage-')); ?>
                                </label>
                            </div>
                        <?php } ?>
                    </fieldset>
                    <div class="clearerleft"></div>
                </div>
                <div class="Question">
                    <label for="cm-template">
                        <?php echo escape($lang['cm_external_template'] . $required_label); ?>
                    </label>
                    <select class="stdwidth" id="cm-template" name="template" required>
                        <?php foreach ($templates as $template) { ?>
                            <option value="<?php echo (int) $template['ref']; ?>"
                                <?php echo $template['ref'] == $selected_template ? 'selected' : ''; ?>>
                                <?php echo escape($template['title']); ?>
                            </option>
                        <?php } ?>
                    </select>
                    <div class="clearerleft"></div>
                </div>
                <div class="Question">
                    <label for="cm-expires">
                        <?php echo escape($lang['cm_external_expires'] . $required_label); ?>
                    </label>
                    <input class="stdwidth" id="cm-expires" name="expires" type="date" required min="<?php echo date('Y-m-d'); ?>"
                        value="<?php echo escape($expiry); ?>">
                    <div class="clearerleft"></div>
                </div>
                <div class="Question">
                    <label for="cm-consent-expires"><?php echo escape($lang['cm_external_consent_expires']); ?></label>
                    <input class="stdwidth" id="cm-consent-expires" name="consent_expires" type="date"
                        value="<?php echo escape($submitted['consent_expires'] ?? ''); ?>"
                        min="<?php echo date('Y-m-d'); ?>">
                    <div class="clearerleft"></div>
                </div>
                <fieldset data-required-message="<?php echo escape($lang['cm_external_select_assets']); ?>"
                    onchange="this.querySelector('input').setCustomValidity('');">
                    <legend><?php echo escape($lang['cm_external_assets'] . $required_label); ?></legend>
                    <div class="consent-asset-picker">
                        <?php foreach ($context['assets'] as $asset) {
                            $checked = $submitted === null
                                || in_array((string) $asset['ref'], $submitted['resources'], true);
                            ?>
                            <label class="consent-asset-option">
                                <span class="consent-asset-preview">
                                    <?php if ($asset['preview'] !== '') { ?>
                                        <img loading="lazy"
                                            <?php echo render_preview_placeholder_attribute($asset['blurhash']); ?>
                                            src="<?php echo escape($asset['preview']); ?>"
                                            alt="<?php echo escape('#' . $asset['ref']); ?>">
                                    <?php } else {
                                        echo $asset['fallback'];
                                    } ?>
                                </span>
                                <span>
                                    <input name="resources[]" type="checkbox" <?php echo $checked ? 'checked' : ''; ?>
                                        value="<?php echo (int) $asset['ref']; ?>">
                                    <?php echo escape('#' . $asset['ref']); ?>
                                </span>
                            </label>
                        <?php } ?>
                    </div>
                </fieldset>
                <p><?php echo escape($lang['cm_external_snapshot_notice']); ?></p>
                <div class="QuestionSubmit">
                    <input type="submit" value="<?php echo escape($lang['cm_external_create_draft']); ?>">
                </div>
            </form>
        <?php }
    } ?>
</div>
<?php include __DIR__ . '/../../../include/footer.php'; ?>
