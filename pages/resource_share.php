<?php
require_once __DIR__ . '/../include/boot.php';
require_once __DIR__ . '/../include/authenticate.php';

$share_drawer = $share_drawer ?? false;
$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$resource = $ref > 0 ? get_resource_data($ref) : false;
if ($resource === false) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
$minaccess = get_resource_access($resource);
if ($minaccess >= RESOURCE_ACCESS_CONFIDENTIAL || !can_share_resource($ref, $minaccess)) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$internal_share_only = checkperm('noex') || ($user_dl_limit ?? 0) > 0 || ($share_drawer && is_anonymous_user());
$state = resource_share_form_state($ref, $minaccess, $internal_share_only, $share_drawer);
if (isset($state['error'])) {
    http_response_code($state['status']);
    exit(escape($state['error']));
}

$editing = $state['editing'];
$editaccess = $editing ? getval('editaccess', '') : '';
$modal = getval('modal', '') === 'true';
$backurl = getval('backurl', '');
$urlparams = resource_view_context();
unset($urlparams['go'], $urlparams['curpos'], $urlparams['k']);
$urlparams['ref'] = $ref;
$share_page = $baseurl_short . ($share_drawer ? 'pages/view/share.php' : 'pages/resource_share.php');
$page_header = $lang['share-resource'];
if ($editing) {
    $page_header .= " - {$lang['editingexternalshare']} $editaccess";
}
if ($share_drawer) {
    $sections = ['share-links' => $lang['share-links']];
    if ($email_available) {
        $sections['share-email'] = $lang['email'];
    }
    if ($state['list_external']) {
        $sections['share-external'] = $lang['externalusersharing'];
    }
    if ($state['view_custom']) {
        $sections['share-custom'] = $lang['custompermissions'];
    }
    $selected = 'share-links';
    if ($email_available && getval('save', '') !== '') {
        $selected = 'share-email';
    } elseif ($state['view_custom'] && getval('remove_user', '') !== '') {
        $selected = 'share-custom';
    }
}
if (!$share_drawer) {
    include __DIR__ . '/../include/header.php';
}
?>
<div class="<?php echo $share_drawer ? 'resource-view-share-options' : 'BasicsBox'; ?>">
    <?php if (!$share_drawer) { ?>
        <div class="RecordHeader">
            <div class="BackToResultsContainer">
                <div class="backtoresults">
                    <?php if ($modal) { ?>
                        <a href="#" class="closeLink icon-x" onclick="ModalClose();" title="<?php echo escape($lang["close"]); ?>"></a>
                    <?php } ?>
                </div>
            </div>

            <?php
            if (strpos($backurl, "/pages/team/team_external_shares.php") !== false) {
                $links_trail = array(
                    array(
                        'title' => $lang["teamcentre"],
                        'href'  => $baseurl_short . "pages/team/team_home.php",
                        'menu' =>  true
                    ),
                    array(
                        'title' => $lang["manage_external_shares"],
                        'href'  => $baseurl . $backurl
                    ),
                    array(
                        'title' => $page_header,
                        'help'  => "user/sharing-resources"
                    )
                );

                renderBreadcrumbs($links_trail);
            } else {
                if (getval("context", false) == 'Modal') {
                    $previous_page_modal = true;
                } else {
                    $previous_page_modal = false;
                }
                ?>

                <h1>
                    <?php
                    echo escape($page_header);
                    render_help_link("user/sharing-resources");
                    ?>
                </h1>

                <p>
                    <?php if ($previous_page_modal) { ?>
                        <a href="<?php echo escape(generateURL($baseurl_short . 'pages/view.php', $urlparams)); ?>" onclick="return ModalLoad(this,true);">
                    <?php } else { ?>
                        <a href="<?php echo escape(generateURL($baseurl_short . 'pages/view.php', $urlparams)); ?>" onclick="return CentralSpaceLoad(this,true);">
                    <?php }

                    echo LINK_CARET_BACK . escape($lang["backtoresourceview"]);
                    ?>
                    </a>
                </p>
                <?php
            }
            ?>
        </div>

    <?php } else {
        render_segmented_control($sections, $lang['share'], $selected);
        if ($email_available) { ?>
            <section id="share-email" role="tabpanel" aria-labelledby="share-email-tab"
                <?php if ($selected !== 'share-email') { ?>hidden<?php } ?>>
                <?php echo $share_email_html; // Rendered by the authorised resource email page. ?>
            </section>
        <?php }
    } ?>
    <form method="post" id="<?php echo $share_drawer ? 'resource-view-share-form' : 'resourceshareform'; ?>" data-resource-share-form
        action="<?php echo escape(generateURL($share_page, $urlparams)); ?>"
        onsubmit="return submitResourceShareForm(event);">
        <?php generateFormToken('resourceshareform'); ?>
        <?php if ($modal) { ?><input type="hidden" name="modal" value="true"><?php } ?>
        <?php if ($editing) { ?>
            <input type="hidden" name="editaccess" value="<?php echo escape($editaccess); ?>">
            <input type="hidden" name="share_user" value="<?php echo (int) getval('share_user', 0, true); ?>">
        <?php } ?>
        <div class="<?php echo $share_drawer ? 'share-management' : 'VerticalNav'; ?>">
            <?php if ($share_drawer) { ?>
                <section id="share-links" role="tabpanel" aria-label="<?php echo escape($lang['share-links']); ?>"
                    <?php if ($selected !== 'share-links') { ?>hidden<?php } ?>>
                    <?php if ($editing) { ?><h3><?php echo escape($page_header); ?></h3><?php } ?>
            <?php } ?>
            <?php if (!$editing) { ?>
                <?php if (!$share_drawer && $email_sharing && !is_anonymous_user()) { ?>
                    <p>
                        <a href="<?php echo escape(generateURL($baseurl_short . 'pages/resource_email.php', $urlparams, [
                            'modal' => $share_drawer || $modal ? 'true' : 'false',
                            'context' => $share_drawer || $modal ? 'Modal' : 'CentralSpace',
                        ])); ?>" onclick="return <?php echo $share_drawer || $modal ? 'ModalLoad' : 'CentralSpaceLoad'; ?>(this, true);">
                            <i aria-hidden="true" class="icon-mail"></i>
                            <?php echo escape($lang['emailresourcetitle']); ?>
                        </a>
                    </p>
                <?php } ?>
                <?php if ($share_drawer) { ?><h3><?php echo escape($lang['share-existing-user-link']); ?></h3><?php } ?>
                <label>
                    <?php echo escape($lang['generateurlinternal']); ?>
                    <input class="URLDisplay" type="url" readonly onclick="this.select();"
                        value="<?php echo escape(generateURL($baseurl . '/', ['r' => $ref])); ?>">
                </label>
            <?php } ?>
            <?php if ($state['url'] !== '') { ?>
                <p><label>
                    <?php echo escape($lang['generateurlexternal']); ?>
                    <input class="URLDisplay" type="url" readonly onclick="this.select();" value="<?php echo escape($state['url']); ?>">
                </label></p>
                <?php
                if ($state['embed'] !== null) {
                    include_once dirname(__DIR__) . '/include/embed_functions.php';
                    render_resource_embed_code((int) $ref, $state['embed']['key'], $state['embed']['access']);
                }
            } ?>
            <?php if (!$internal_share_only && !is_anonymous_user()) { ?>
                <?php if ($share_drawer && !$editing) { ?><h3><?php echo escape($lang['share-external-link']); ?></h3><?php } ?>
                <?php if (!$editing) { ?><p><?php echo strip_tags_and_attributes($lang['selectgenerateurlexternal']); ?></p><?php } ?>
                <?php render_share_options($state['options'] + ['id_prefix' => $share_drawer ? 'resource-view-' : '']); ?>
                <div class="QuestionSubmit">
                    <button type="submit" name="<?php echo $editing ? 'editexternalurl' : 'generateurl'; ?>" value="1">
                        <?php echo escape($lang[$editing ? 'save' : 'generateexternalurl']); ?>
                    </button>
                </div>
            <?php } ?>
            <?php if ($state['list_external']) { ?>
                <h2><?php echo escape($lang[$share_drawer ? 'share-links' : 'externalusersharing']); ?></h2>
                <?php
                $keys = $state['keys'];
                if (!$keys) {
                    ?>
                    <p><?php echo escape($lang['noexternalsharing']); ?></p>
                    <?php
                } else {
                    ?>
                    <div class="Listview<?php echo $share_drawer ? ' share-links-table' : ''; ?>">
                        <table class="ListviewStyle">
                            <tr class="ListviewTitleStyle">
                                <th><?php echo escape($lang["accesskey"]); ?></th>
                                <th><?php echo escape($lang["type"]); ?></th>
                                <th><?php echo escape($lang["sharedby"]); ?></th>
                                <th><?php echo escape($lang["sharedwith"]); ?></th>
                                <th><?php echo escape($lang["lastupdated"]); ?></th>
                                <th><?php echo escape($lang["lastused"]); ?></th>
                                <th><?php echo escape($lang["expires"]); ?></th>
                                <th><?php echo escape($lang["access"]); ?></th>
                                <?php
                                global $social_media_links;
                                if (!empty($social_media_links)) {
                                    ?>
                                    <th><?php echo escape($lang['social_media']); ?></th>
                                    <?php
                                }
                                ?>
                                <th>
                                    <div class="ListTools"><?php echo escape($lang["tools"]); ?></div>
                                </th>
                            </tr>

                            <?php
                            foreach ($keys as $key) {
                                $collection_share = is_numeric($key['collection']);
                                $url = generateURL($baseurl . '/', [
                                    ($collection_share ? 'c' : 'r') => $collection_share ? $key['collection'] : $ref,
                                    'k' => $key['access_key'],
                                ]);
                                $type = ($collection_share) ? $lang["sharecollection"] : $lang["share-resource"];
                                $keyexpires = ($key["expires"] == "") ? $lang["never"] : nicedate($key["expires"], false);
                                $keyaccess  = ($key["access"] == -1) ? "" : $lang["access" . $key["access"]];
                                ?>
                                <tr>
                                    <td>
                                        <div class="ListTitle">
                                            <a target="_blank" href="<?php echo escape($url); ?>">
                                                <?php echo escape($key["access_key"]); ?>
                                            </a>
                                        </div>
                                    </td>
                                    <td><?php echo escape($type); ?></td>
                                    <td><?php echo escape(resolve_users($key["users"])); ?></td>
                                    <td><?php echo escape($key["emails"] ?? ""); ?></td>
                                    <td><?php echo escape(nicedate($key["maxdate"], true)); ?></td>
                                    <td><?php echo escape(nicedate($key["lastused"], true)); ?></td>
                                    <td><?php echo escape($keyexpires); ?></td>
                                    <td><?php echo escape($keyaccess); ?></td>
                                    <?php if (!empty($social_media_links)) { ?>
                                        <td><?php renderSocialMediaShareLinksForUrl($url); ?></td>
                                    <?php } ?>
                                    <td>
                                        <div class="ListTools resource-table-tools">
                                            <?php
                                            if ($collection_share) {
                                                $editlink = generateURL(
                                                    $baseurl . "/pages/collection_share.php",
                                                    array(
                                                        "ref"               => $key["collection"],
                                                        "editaccess"        => $key["access_key"],
                                                        "share_user"        => $key["users"]
                                                    )
                                                );

                                                $viewlink = generateURL($baseurl . "/", array("c" => $key["collection"]));
                                                ?>
                                                <a href="<?php echo escape($editlink); ?>"
                                                    onclick="return <?php echo $share_drawer
                                                        ? 'ModalLoad' : 'CentralSpaceLoad'; ?>(this, true);"
                                                    aria-label="<?php echo escape($lang['action-edit']); ?>"
                                                    title="<?php echo escape($lang['action-edit']); ?>">
                                                    <?php if ($share_drawer) { ?>
                                                        <i class="icon-square-pen" aria-hidden="true"></i>
                                                    <?php } else { ?>
                                                        <?php echo LINK_CARET . escape($lang["action-edit"]); ?>
                                                    <?php } ?>
                                                </a>
                                                <a href="<?php echo escape($viewlink); ?>"
                                                    onclick="return CentralSpaceLoad(this, true);"
                                                    aria-label="<?php echo escape($lang['view']); ?>"
                                                    title="<?php echo escape($lang['view']); ?>">
                                                    <?php if ($share_drawer) { ?>
                                                        <i class="icon-eye" aria-hidden="true"></i>
                                                    <?php } else { ?>
                                                        <?php echo LINK_CARET . escape($lang["view"]); ?>
                                                    <?php } ?>
                                                </a>
                                                <?php
                                            } else {
                                                $editlink = generateURL($share_page, $urlparams, [
                                                    'editaccess' => $key['access_key'],
                                                    'share_user' => $key['users'],
                                                ]);
                                                ?>
                                                <button type="submit" name="deleteaccess" formnovalidate
                                                    value="<?php echo escape($key['access_key']); ?>"
                                                    title="<?php echo escape($lang['action-delete']); ?>"
                                                    aria-label="<?php echo escape($lang['action-delete']); ?>"
                                                    data-confirm="<?php echo escape($lang['confirmdeleteaccessresource']); ?>">
                                                    <?php if ($share_drawer) { ?>
                                                        <i class="icon-trash-2" aria-hidden="true"></i>
                                                    <?php } else { ?>
                                                        <?php echo escape($lang['action-delete']); ?>
                                                    <?php } ?>
                                                </button>
                                                <a href="<?php echo escape($editlink); ?>"
                                                    <?php if ($share_drawer) { ?>
                                                        data-share-edit
                                                        aria-label="<?php echo escape($lang['action-edit']); ?>"
                                                        title="<?php echo escape($lang['action-edit']); ?>"
                                                    <?php } else { ?>
                                                        onclick="return CentralSpaceLoad(this,true);"
                                                    <?php } ?>>
                                                    <?php if ($share_drawer) { ?>
                                                        <i class="icon-square-pen" aria-hidden="true"></i>
                                                    <?php } else { ?>
                                                        <?php echo LINK_CARET . escape($lang["action-edit"]); ?>
                                                    <?php } ?>
                                                </a>
                                                <?php
                                            }
                                            ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php
                            }
                            ?>
                        </table>
                    </div>
                    <?php
                }
            }
            if ($share_drawer) {
                hook('additionalshares');
                ?>
                </section>
                <?php if ($state['list_external']) { ?>
                    <section id="share-external" role="tabpanel" aria-labelledby="share-external-tab" hidden>
                        <?php $recipients = resource_share_recipients($state['keys']); ?>
                        <?php if (!$recipients) { ?>
                            <p><?php echo escape($lang['share-no-external-recipients']); ?></p>
                        <?php } ?>
                        <?php foreach ($recipients as $recipient) { ?>
                            <article class="share-recipient">
                                <h3><?php echo escape($recipient['address']); ?></h3>
                                <?php foreach ($recipient['shares'] as $grant) { ?>
                                    <dl>
                                        <dt><?php echo escape($lang['type']); ?></dt>
                                        <dd><?php echo escape($lang[is_numeric($grant['collection']) ? 'sharecollection' : 'share-resource']); ?></dd>
                                        <dt><?php echo escape($lang['access']); ?></dt>
                                        <dd><?php echo escape($lang['access' . $grant['access']] ?? ''); ?></dd>
                                        <dt><?php echo escape($lang['expires']); ?></dt>
                                        <dd><?php echo escape($grant['expires'] ? nicedate($grant['expires'], false) : $lang['never']); ?></dd>
                                    </dl>
                                <?php } ?>
                            </article>
                        <?php } ?>
                    </section>
                <?php } ?>
            <?php }
            if ($state['view_custom']) { ?>
                <?php if ($share_drawer) { ?>
                    <section id="share-custom" role="tabpanel" aria-labelledby="share-custom-tab"
                        <?php if ($selected !== 'share-custom') { ?>hidden<?php } ?>>
                <?php } else { ?>
                    <h2><?php echo escape($lang['custompermissions']); ?></h2>
                <?php } ?>
                <?php
                $custom_access_rows = $state['custom'];
                if (count($custom_access_rows) == 0) {
                    ?>
                    <p><?php echo escape($lang["remove_custom_access_no_users_found"]); ?></p>
                    <?php if ($share_drawer && resource_view_can_add_custom_access($resource)) { ?>
                        <a href="<?php echo escape(resource_view_content_url($ref, 'edit') . '#resource-edit-access'); ?>"
                            data-resource-content-link data-share-custom-access>
                            <i class="icon-share-2" aria-hidden="true"></i>
                            <?php echo escape($lang['share-add-custom-permissions']); ?>
                        </a>
                    <?php } ?>
                    <?php
                } else {
                    ?>
                    <div class="Listview">
                        <table class="ListviewStyle">
                            <tr class="ListviewTitleStyle">
                                <th><?php echo escape($lang["user"]); ?></th>
                                <th><?php echo escape($lang["property-user_group"]); ?></th>
                                <th><?php echo escape($lang["expires"]); ?></th>
                                <th><?php echo escape($lang["access"]); ?></th>
                                <th>
                                    <div class="ListTools"><?php echo escape($lang["tools"]); ?></div>
                                </th>
                            </tr>

                            <?php
                            foreach ($custom_access_rows as $ca) {
                                $custexpires = ($ca["expires"] == "") ? $lang["never"] : nicedate($ca["expires"], false);
                                $custaccess  = ($ca["access"] == -1)  ? "" : $lang["access" . $ca["access"]];
                                ?>
                                <tr>
                                    <td><?php echo escape($ca["user"] ?? ""); ?></td>
                                    <td><?php echo escape($ca["usergroup"] ?? ""); ?></td>
                                    <td><?php echo escape($custexpires); ?></td>
                                    <td><?php echo escape($custaccess); ?></td>
                                    <td>
                                        <div class="ListTools">
                                            <?php if ($ca['user_ref'] !== null) { ?>
                                                <button type="submit" name="remove_user" formnovalidate
                                                    value="<?php echo (int) $ca['user_ref']; ?>"
                                                    data-confirm="<?php echo escape($lang['confirmdeleteusercustomaccessresource']); ?>">
                                                    <?php echo escape($lang['action-delete']); ?>
                                                </button>
                                            <?php } ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php
                            }
                            ?>
                        </table>
                    </div>
                    <?php
                }
                if ($share_drawer) {
                    echo '</section>';
                }
            }
            if (!$share_drawer) {
                hook('additionalshares');
            }
            ?>
        </div>
    </form>
</div>

<script>
    function submitResourceShareForm(event) {
        const button = event.submitter;
        const form = event.target;
        if (!button || (button.dataset.confirm && !window.confirm(button.dataset.confirm))) {
            return false;
        }
        if (form.closest('.single-resource-share-content')) {
            return true;
        }
        // The AJAX post helpers serialize form controls without the submit button.
        const action = document.createElement('input');
        action.type = 'hidden';
        action.name = button.name;
        action.value = button.value;
        form.append(action);
        try {
            return form.elements.modal?.value === 'true' ? ModalPost(form, true) : CentralSpacePost(form, true);
        } finally {
            action.remove();
        }
    }
</script>
<?php
if (!$share_drawer) {
    include __DIR__ . '/../include/footer.php';
}
