<?php

#region Header functions

/**
 * Check the effective share mode after authentication, including signed-in visitors following a link.
 *
 * @return bool Whether the resource is being viewed with external access.
 */
function resource_view_is_external_share(): bool
{
    return getval('k', '') !== '' && !internal_share_access();
}

/**
 * Render the saved workflow state for the resource summary or Workflow tab.
 *
 * @param int $state Saved archive state used for the workflow label and icon.
 * @param bool $header Whether this is the summary chip updated when the resource changes.
 * @return void
 */
function render_resource_header_status(int $state, bool $header = true): void
{
    global $lang, $workflowicons;
    ?>
    <div class="<?php
        echo $header ? 'single-resource-header-card-status ' : '';
    ?>resource-card-pill resource-card-status"
        data-archive-state="<?php echo $state; ?>">
        <i class="icon-<?php echo escape(
            $workflowicons[$state] ?? WORKFLOW_DEFAULT_ICONS[$state] ?? WORKFLOW_DEFAULT_ICON
        ); ?>" aria-hidden="true"></i>
        <span><?php echo escape($lang['status' . $state] ?? ($lang['status'] . ' ' . $state)); ?></span>
    </div>
    <?php
}

/**
 * Check whether the resource view may expose a field, including through a preview.
 *
 * @param int $field Metadata field reference.
 * @param int $access Effective resource access.
 * @return bool Whether the field is available to this viewer and share.
 */
function resource_view_field_visible(int $field, int $access): bool
{
    return resource_metadata_field_visible($field, $access)
        && (!resource_view_is_external_share()
            || !empty(get_resource_type_field($field)['external_user_access']));
}

/**
 * Read the translated title from an authorised resource, including metadata templates.
 *
 * @param array $resource Resource row with its type and joined title fields.
 * @param int $access Effective access returned by get_resource_access().
 * @param array $visibility Optional field visibility cache for one viewer and share during a single export.
 * @return string The visible title, or an empty string when unavailable.
 */
function resource_view_title(array $resource, int $access, array &$visibility = []): string
{
    global $view_title_field, $metadata_template_resource_type, $metadata_template_title_field;

    $field = (int) $view_title_field;
    if (
        isset($metadata_template_resource_type, $metadata_template_title_field)
        && $resource['resource_type'] == $metadata_template_resource_type
    ) {
        $field = (int) $metadata_template_title_field;
    }
    $visibility[$field][$access] ??= resource_view_field_visible($field, $access);

    return $visibility[$field][$access] ? i18n_get_translated($resource['field' . $field] ?? '') : '';
}

/**
 * Output the resource title, tools, deletion, and navigation controls.
 * Outputs nothing when the user has no access to the resource.
 *
 * @param array $resource Resource data, including the configured title field, reference, and archive state.
 * @param array $urlparams Query parameters to preserve in action and navigation URLs.
 * @param array|null $tabs Visible tabs for the current resource, when already resolved.
 * @return void
 */
function render_resource_header(array $resource, array $urlparams, ?array $tabs = null): void
{
    $access = get_resource_access($resource);
    if ($access == RESOURCE_ACCESS_CONFIDENTIAL) {
        return;
    }

    $title = resource_view_title($resource, $access);
    $tabs ??= get_resource_view_tabs($resource);
    $external = resource_view_is_external_share();
    // A shared collection has results to navigate and return to. A single shared resource does not.
    $standalone = $external && !str_starts_with($urlparams['search'] ?? '', '!collection');
    ?>
    <div class="single-resource-header"<?php echo $standalone ? ' data-resource-standalone' : ''; ?>>
        <div class="single-resource-header-text">
            <h5 title="<?php echo escape($title); ?>"><?php echo escape($title); ?></h5>
        </div>
        <?php
        render_view_tools_buttons($resource, $urlparams, in_array('files', $tabs, true));
        if (!$external && (!checkperm('D') || hook('check_single_delete'))) {
            render_view_delete_button($resource, $urlparams);
        }
        if (!$standalone) {
            render_view_navigation_buttons($resource, $urlparams);
        }
        ?>
    </div>
    <?php
}

/**
 * Output the resource's download control and any internal tools.
 *
 * @param array $resource Resource data containing the resource reference.
 * @param array $urlparams Query parameters to preserve in the share and comments URLs.
 * @param bool $show_downloads Whether the Files tab is available.
 * @return void
 */
function render_view_tools_buttons(array $resource, array $urlparams, bool $show_downloads = false)
{
    ?>
    <div class="single-resource-header-controls">
        <?php
        if ($show_downloads && !empty($resource['file_extension'])) {
            render_resource_view_files($resource, header_only: true);
        }
        if (!resource_view_is_external_share()) {
            render_resource_internal_tools($resource, $urlparams);
        }
        ?>
    </div>
    <?php
}

/**
 * Output the internal collection, sharing, comments and lock controls.
 *
 * @param array $resource Resource data containing the resource reference.
 * @param array $urlparams Query parameters to preserve in the share and comments URLs.
 * @return void
 */
function render_resource_internal_tools(array $resource, array $urlparams): void
{
    global $baseurl_short, $lang, $usercollection, $userref;
    include_once __DIR__ . '/comment_functions.php';
    $collection_allowed = !checkperm('b');
    $collection_available = $collection_allowed && (int) $usercollection > 0;
    $in_collection = $collection_available
        && in_array($resource['ref'], get_collection_resources($usercollection) ?: []);
    $collection_label = $lang[$in_collection ? 'removefromcurrentcollection' : 'addtocurrentcollection'];

    $share_url = generateURL(
        $baseurl_short . "pages/view/share.php",
        $urlparams,
        ['ref' => (int) $resource['ref'], 'go' => '']
    );
    $comments_url = generateURL(
        $baseurl_short . 'pages/view/comments.php',
        $urlparams,
        ['ref' => (int) $resource['ref'], 'go' => '']
    );
    ?>
        <button
            type="button"
            class="<?php echo $in_collection ? 'icon-circle-minus' : 'icon-circle-plus'; ?>"
            data-resource-collection
            data-resource-ref="<?php echo (int) $resource['ref']; ?>"
            data-collection-ref="<?php echo (int) $usercollection; ?>"
            data-collection-allowed="<?php echo $collection_allowed ? '1' : '0'; ?>"
            data-in-collection="<?php echo $in_collection ? '1' : '0'; ?>"
            data-add-label="<?php echo escape($lang['addtocurrentcollection']); ?>"
            data-remove-label="<?php echo escape($lang['removefromcurrentcollection']); ?>"
            data-error-label="<?php echo escape($lang['cantmodifycollection']); ?>"
            data-add-csrf="<?php echo escape(generate_csrf_js_object('add_resource_to_collection')); ?>"
            data-remove-csrf="<?php echo escape(generate_csrf_js_object('remove_resource_from_collection')); ?>"
            title="<?php echo escape($collection_label); ?>"
            aria-label="<?php echo escape($collection_label); ?>"
            <?php echo $collection_available ? '' : 'disabled'; ?>
        ></button>
        <?php if (resource_view_can_share($resource)) { ?>
        <a
            class="icon-share-2"
            id="single-resource-share-button"
            href="<?php echo escape($share_url); ?>"
            title="<?php echo escape($lang["share"]); ?>"
            aria-label="<?php echo escape($lang["share"]); ?>"
            aria-controls="single-resource-share"
            aria-expanded="false"
        ></a>
        <?php } ?>
        <?php if (resource_comments_available($resource)) {
            $comments = get_comments_by_ref((int) $resource['ref']);
            $comment_count = count_visible_comments($comments);
            ?>
        <a
            class="icon-message-square-text"
            id="single-resource-comments-button"
            href="<?php echo escape($comments_url); ?>"
            data-comment-count="<?php echo $comment_count; ?>"
            data-comment-refs="<?php echo escape(json_encode(resource_comment_notification_refs($comments))); ?>"
            data-comments-key="comments-<?php echo (int) $userref; ?>-<?php echo (int) $resource['ref']; ?>"
            title="<?php echo escape($lang['comments']); ?>"
            aria-label="<?php echo escape($lang['comments'] . ($comment_count > 0 ? ' (' . $comment_count . ')' : '')); ?>"
            aria-controls="single-resource-comments"
            aria-expanded="false"
        ></a>
        <?php } ?>
        <?php render_view_lock_button($resource, $urlparams); ?>
    <?php
}

/**
 * Output the resource lock status and the permitted lock/unlock action.
 *
 * @param array $resource Resource data including reference, archive state and lock owner.
 * @param array $urlparams Navigation parameters, including any external share key.
 * @return void Outputs a button disabled when the current user cannot change the lock.
 */
function render_view_lock_button(array $resource, array $urlparams): void
{
    global $baseurl_short, $lang, $userref, $internal_share_access;

    $lock_user = (int) $resource['lock_user'];
    $locked = $lock_user > 0;
    $can_update = (empty($urlparams['k']) || $internal_share_access)
        && (checkperm('a')
            || $lock_user == $userref
            || (!$locked && !checkperm('nolock')
                && get_edit_access($resource['ref'], $resource['archive'], $resource)));
    $label = $lang[$locked ? 'action_unlock' : 'action_lock'];
    $details = $locked ? get_resource_lock_message($lock_user) : '';
    ?>
    <button
        type="button"
        class="<?php echo $locked ? 'icon-lock' : 'icon-lock-open'; ?>"
        data-resource-lock
        data-resource-ref="<?php echo (int) $resource['ref']; ?>"
        data-locked="<?php echo $locked ? '1' : '0'; ?>"
        data-lock-url="<?php echo escape($baseurl_short . 'pages/ajax/user_action.php'); ?>"
        data-lock-csrf="<?php echo escape(generate_csrf_js_object('UpdateLock')); ?>"
        data-lock-label="<?php echo escape($lang['action_lock']); ?>"
        data-unlock-label="<?php echo escape($lang['action_unlock']); ?>"
        data-locked-label="<?php echo escape($lang['status_locked_self']); ?>"
        data-error-label="<?php echo escape($lang['error']); ?>"
        data-error-message="<?php echo escape($lang['error_generic']); ?>"
        title="<?php echo escape($details ?: $label); ?>"
        aria-label="<?php echo escape($can_update ? $label : ($details ?: $label)); ?>"
        <?php echo $can_update ? '' : 'disabled'; ?>
    ></button>
    <?php
}

/**
 * Output the delete control with confirmation text, completion URL, and CSRF data.
 *
 * The caller is responsible for checking whether the user may delete the resource.
 *
 * @param array $resource Resource data containing the reference and archive state.
 * @param array $urlparams Search parameters for returning from a standalone view.
 * @return void
 */
function render_view_delete_button(array $resource, array $urlparams)
{
    global $lang, $resource_deletion_state, $baseurl_short;
    if (isset($resource_deletion_state) && $resource["archive"] == $resource_deletion_state) {
        $id = "delete-permanent";
        $text = $lang["resource-card-menu-delete-perm"];
    } else {
        $id = "delete";
        $text = $lang["resource-card-menu-delete"];
    }

    unset($urlparams['k'], $urlparams['tab'], $urlparams['go']);
    $results_url = generateURL($baseurl_short . "pages/search.php", $urlparams);
    ?>

    <div class="single-resource-header-controls">
        <a
            id="<?php echo escape($id); ?>"
            class="icon-trash-2"
            href="#"
            title="<?php echo escape($lang["action-delete"]); ?>"
            aria-label="<?php echo escape($lang["action-delete"]); ?>"
            data-resource-delete
            data-resource-ref="<?php echo (int) $resource["ref"]; ?>"
            data-delete-confirm="<?php echo escape($text); ?>"
            data-delete-results-url="<?php echo escape($results_url); ?>"
            data-delete-success="<?php echo escape($lang["deletedresource"]); ?>"
            data-delete-error="<?php echo escape($lang["error-failed-to-delete"]); ?>"
            data-delete-csrf="<?php echo escape(generate_csrf_js_object("delete_resource")); ?>"
        ></a>
    </div>
    <?php
}

/**
 * Output previous and next resource links and the resource view close button.
 * Links start enabled and are disabled asynchronously when there is no adjacent result.
 *
 * @param array $resource Resource data containing the current resource reference.
 * @param array $urlparams Query parameters preserving the resource navigation context.
 * @return void
 */
function render_view_navigation_buttons(array $resource, array $urlparams)
{
    global $lang, $baseurl;

    $navigation_url = generateURL(
        $baseurl . "/pages/view.php",
        $urlparams,
        ['ref' => (int) $resource['ref'], 'navigation_only' => 'true', 'go' => '']
    );
    $previous_url = generateURL(
        $baseurl . "/pages/view.php",
        $urlparams,
        ["ref" => $resource["ref"], "go" => "previous"]
    ) . '&' . hook("nextpreviousextraurl");
    $next_url = generateURL(
        $baseurl . "/pages/view.php",
        $urlparams,
        ["ref" => $resource["ref"], "go" => "next"]
    ) . '&' . hook("nextpreviousextraurl");
    ?>
    <div
        class="single-resource-header-controls"
        data-resource-navigation-check="<?php echo escape($navigation_url); ?>"
        aria-busy="true"
    >
        <a
            class="icon-arrow-left"
            data-resource-navigation-direction="previous"
            data-resource-navigation-url="<?php echo escape($previous_url); ?>"
            data-resource-navigation
            href="<?php echo escape($previous_url); ?>"
            role="link"
            title="<?php echo escape($lang["previousresult"]); ?>"
            aria-label="<?php echo escape($lang["previousresult"]); ?>"
        ></a>
        <a
            class="icon-arrow-right"
            data-resource-navigation-direction="next"
            data-resource-navigation-url="<?php echo escape($next_url); ?>"
            data-resource-navigation
            href="<?php echo escape($next_url); ?>"
            role="link"
            title="<?php echo escape($lang["nextresult"]); ?>"
            aria-label="<?php echo escape($lang["nextresult"]); ?>"
        ></a>
        <button type="button" class="icon-x" data-resource-close
            title="<?php echo escape($lang['close']); ?>"
            aria-label="<?php echo escape($lang['close']); ?>"></button>
    </div>
    <?php
}
#endregion Header functions

/**
 * Check whether the viewer may use workflow actions on an authorised resource.
 * The workflow handler checks the source state and each action's permissions.
 *
 * @param array $resource Current resource, including its lock owner.
 * @return bool Whether workflow actions are available in this view.
 */
function resource_view_can_use_workflow(array $resource): bool
{
    global $system_read_only, $userref;

    return !$system_read_only && is_authenticated() && !is_anonymous_user()
        && !resource_view_is_external_share()
        && upload_share_active() === false
        && ($resource['lock_user'] <= 0 || $resource['lock_user'] == $userref)
        && get_resource_access($resource) < RESOURCE_ACCESS_CONFIDENTIAL;
}

/**
 * Render the current status, permitted transitions and any feedback from saving.
 * Each choice keeps its own form so plugins and CSRF tokens stay scoped to the action.
 *
 * @param array $resource Authorised resource with its current archive state.
 * @param array $actions Configured workflow actions.
 * @param array|null $result Result of submit_resource_workflow_action(), if posted.
 * @return void
 */
function render_resource_workflow_tab(array $resource, array $actions, ?array $result = null): void
{
    global $lang, $baseurl_short, $resource_deletion_state;

    $ref = (int) $resource['ref'];
    $state = (int) $resource['archive'];
    $available = resource_workflow_actions($resource, $actions);
    $selected = $result !== null && !$result['success']
        ? getval('workflowaction', '', false, 'is_positive_int_loose') : '';
    $params = resource_view_context();
    unset($params['go'], $params['curpos']);
    $url = generateURL($baseurl_short . 'pages/view.php', $params, ['ref' => $ref, 'tab' => 'workflow']);
    if (checkperm('v') && resource_view_can_view_tab('log', $resource)) {
        $type = $state == $resource_deletion_state ? LOG_CODE_DELETED : LOG_CODE_STATUS_CHANGED;
        $entry = get_resource_log($ref, 1, ['r.type' => $type])['data'][0] ?? null;
        if ($entry !== null && !resource_log_user_hidden($entry)) {
            $actor = trim($entry['fullname'] ?? '') ?: ($entry['username'] ?? '');
        }
    }
    ?>
    <section class="resource-content resource-workflow" data-workflow-cancel="<?php echo escape($lang['cancel']); ?>"
        data-workflow-selected="<?php echo escape($selected); ?>">
        <h2 class="single-resource-section-heading"><?php echo escape($lang['rse_workflow_manage_workflow']); ?></h2>
        <?php if ($result !== null) { ?>
            <p data-workflow-feedback tabindex="-1" role="<?php echo $result['success'] ? 'status' : 'alert'; ?>">
                <?php echo escape($result['message']); ?>
            </p>
        <?php } ?>
        <div class="resource-workflow-current">
            <strong><?php echo escape($lang['resource-workflow-current']); ?></strong>
            <?php render_resource_header_status($state, false); ?>
            <?php if (!empty($actor)) { ?>
                <span class="resource-workflow-description field-hint-text">
                    <?php echo escape(strtr($lang['resource-workflow-attribution'], [
                        '%user' => $actor,
                        '%date' => nicedate($entry['date']),
                    ])); ?>
                </span>
            <?php } ?>
        </div>
        <?php if ($available === []) { ?>
            <p><?php echo escape($lang['resource-workflow-unavailable']); ?></p>
        <?php } else { ?>
            <fieldset class="resource-workflow-choices">
                <legend><?php echo escape($lang['resource-workflow-choices']); ?></legend>
                <span class="resource-workflow-description field-hint-text">
                    <?php echo escape($lang['resource-workflow-help']); ?>
                </span>
                <div class="resource-workflow-options">
                    <?php foreach ($available as $id => $action) {
                        $delete = $action['statusto'] == $resource_deletion_state;
                        $label = $action['buttontext'] ?: $action['name'];
                        $hint = i18n_get_translated($action['text'], 'workflow-actions');
                        // The default actions repeat the button label in the description.
                        $destination = $lang['status' . $action['statusto']] ?? '';
                        if (($hint === '' || $hint === $label) && $destination !== '') {
                            $hint = str_replace('%status', $destination, $lang['resource-workflow-destination']);
                        }
                        ?>
                        <label>
                            <input type="radio" name="workflowaction" value="<?php echo (int) $id; ?>"
                                data-workflow-form="resource_<?php echo $ref; ?>_workflowaction<?php echo (int) $id; ?>"
                                data-workflow-label="<?php
                                    echo escape($delete ? $lang['resource-workflow-delete'] : $label);
                                ?>"
                                <?php if ($delete) { ?>
                                    data-workflow-confirm="<?php echo escape($lang['resource-card-menu-delete']); ?>"
                                <?php } ?>>
                            <span>
                                <span><?php echo escape($label); ?></span>
                                <?php if ($hint !== '' && $hint !== $label) { ?>
                                    <span class="resource-workflow-description"><?php echo escape($hint); ?></span>
                                <?php } ?>
                            </span>
                        </label>
                    <?php } ?>
                </div>
            </fieldset>
            <?php foreach ($available as $id => $action) {
                $form_id = "resource_{$ref}_workflowaction{$id}";
                ?>
                <form id="<?php echo escape($form_id); ?>" hidden method="post" data-resource-content-form
                    action="<?php echo escape($url); ?>">
                    <input type="hidden" name="workflowaction" value="<?php echo (int) $id; ?>">
                    <input type="hidden" name="rse_workflow_action_<?php echo (int) $id; ?>" value="true">
                    <input type="hidden" name="resource_status_check_<?php echo (int) $id; ?>"
                        value="<?php echo $state; ?>">
                    <?php
                    generateFormToken($form_id);
                    hook('rse_wf_formend', 'view', [$resource['archive'], $action['statusto']]);
                    if (workflow_allows_notes($action)) {
                        $note_field = 'more_workflow_action_' . $id;
                        ?>
                        <label class="resource-workflow-note">
                            <strong><?php echo escape($lang['resource-workflow-note']); ?></strong>
                            <textarea name="<?php echo escape($note_field); ?>" data-workflow-note rows="3"><?php
                                echo (string) $id === $selected ? escape(getval($note_field, '')) : '';
                            ?></textarea>
                        </label>
                    <?php } ?>
                </form>
            <?php } ?>
            <button type="submit" class="button" disabled data-workflow-submit>
                <?php echo escape($lang['log-s']); ?>
            </button>
        <?php } ?>
    </section>
    <?php
}

/**
 * Check whether the authenticated viewer may share this resource.
 *
 * @param array $resource Authorised resource data.
 * @return bool Whether the sharing tools may be offered.
 */
function resource_view_can_share(array $resource): bool
{
    return is_authenticated() && !resource_view_is_external_share()
        && can_share_resource((int) $resource['ref'], get_resource_access($resource));
}

/**
 * Check whether the Share drawer can link to editable custom groups in the resource editor.
 *
 * @param array $resource Resource already authorised for the Share drawer.
 * @return bool Whether the editor is available with at least one editable group.
 */
function resource_view_can_add_custom_access(array $resource): bool
{
    global $userref;

    $ref = (int) $resource['ref'];
    return ($resource['lock_user'] <= 0 || $resource['lock_user'] == $userref)
        && !resource_file_readonly($ref) && upload_share_active() === false
        && get_edit_access($ref, $resource['archive'], $resource)
        && in_array('info', get_resource_view_tabs($resource), true)
        && isset(get_resource_edit_settings_options($resource)['access'][RESOURCE_ACCESS_CUSTOM_GROUP])
        && in_array(true, array_column(get_resource_edit_custom_groups($ref), 'editable'), true);
}

/**
 * Output the initially hidden share overlay and its loading and error messages.
 *
 * @param bool $open Whether to mark the overlay for opening by the client-side code.
 * @return void
 */
function render_resource_share_overlay(bool $open = false): void
{
    global $lang;
    ?>
    <div class="single-resource-share-backdrop" aria-hidden="true" hidden></div>
    <aside
        id="single-resource-share"
        class="single-resource-share"
        aria-labelledby="single-resource-share-title"
        data-open="<?php echo $open ? '1' : '0'; ?>"
        data-loading-text="<?php echo escape($lang["loading"]); ?>"
        data-error-text="<?php echo escape($lang["error-pageload"]); ?>"
        hidden
    >
        <div class="single-resource-drawer-header">
            <h2 id="single-resource-share-title">
                <?php echo escape($lang["share"]); ?>
                <?php render_help_link('user/sharing-resources'); ?>
            </h2>
            <button type="button" class="resource-share-close"><?php echo escape($lang["close"]); ?></button>
        </div>
        <div class="single-resource-share-content" aria-live="polite"></div>
    </aside>
    <?php
}

/**
 * Output the initially hidden comments overlay and its loading and error messages.
 *
 * @param bool $open Whether to mark the overlay for opening by the client-side code.
 * @return void
 */
function render_resource_comments_overlay(bool $open = false): void
{
    global $lang;
    ?>
    <div class="single-resource-comments-backdrop" aria-hidden="true" hidden></div>
    <aside
        id="single-resource-comments"
        class="single-resource-comments"
        aria-labelledby="single-resource-comments-title"
        data-open="<?php echo $open ? '1' : '0'; ?>"
        data-loading-text="<?php echo escape($lang['loading']); ?>"
        data-error-text="<?php echo escape($lang['error-pageload']); ?>"
        hidden
    >
        <div class="single-resource-drawer-header">
            <h2 id="single-resource-comments-title"><?php echo escape($lang['comments']); ?></h2>
            <button type="button" class="resource-comments-close"><?php echo escape($lang['close']); ?></button>
        </div>
        <div class="single-resource-comments-content" aria-live="polite"></div>
    </aside>
    <?php
}

#region Tab functions
/**
 * Output resource summary/tab links, respecting configured detail visibility.
 * Marks the selected tab in a data attribute.
 *
 * @param array $resource Resource data containing the reference and saved workflow state.
 * @param string $tab Selected tab name; unsupported names fall back to 'info'.
 * @param array|null $tabs Visible tabs for the current resource, when already resolved.
 * @return void
 */
function render_tab_row(array $resource, string $tab = 'info', ?array $tabs = null)
{
    global $lang, $show_resourceid, $show_access_field;

    $resource_access = get_resource_access($resource);
    if ($resource_access == RESOURCE_ACCESS_CONFIDENTIAL) {
        return;
    }
    $tabs ??= get_resource_view_tabs($resource);
    $external = resource_view_is_external_share();
    if (!in_array($tab, $tabs, true)) {
        $tab = in_array('info', $tabs, true) ? 'info' : ($tabs[0] ?? '');
    }

    ?>
    <div class="tab-row" data-resource-tab="<?php echo escape($tab); ?>">
        <div class="tab-info-container">
            <?php if ($show_resourceid) { ?>
                <div class="tab-info">
                    <div class="tab-info-label" title="<?php echo escape($lang['resourceid']); ?>">
                        <?php echo escape($lang['id']); ?>
                    </div>
                    <div class="tab-info-value">#<?php echo (int) $resource['ref']; ?></div>
                </div>
            <?php } ?>
            <?php if ($show_access_field && !$external) { ?>
                <div class="tab-info">
                    <div class="tab-info-label"><?php echo escape($lang['access']); ?></div>
                    <div class="tab-info-value">
                        <?php echo escape($lang['access' . $resource_access] ?? $lang['accessinvalid']); ?>
                    </div>
                </div>
            <?php } ?>
            <?php if (!$external && in_array('workflow', $tabs, true)) { ?>
                <a data-resource-workflow-open
                    href="<?php echo escape(resource_view_tab_url('workflow', $resource)); ?>"
                    title="<?php echo escape($lang['rse_workflow_manage_workflow']); ?>">
                    <?php render_resource_header_status((int) $resource['archive']); ?>
                </a>
            <?php } elseif (!$external) {
                render_resource_header_status((int) $resource['archive']);
            } ?>
        </div>
        <div class="tabs-container">
            <?php
            foreach ($tabs as $name) {
                render_tab($name, $resource);
            }
            ?>
        </div>
    </div>
    <?php
}

/**
 * Build a tab link for the resource currently displayed.
 *
 * @param string $name Registered tab name.
 * @param array $resource Resource data containing the resource reference.
 * @return string URL with the current navigation context.
 */
function resource_view_tab_url(string $name, array $resource): string
{
    global $baseurl_short;
    $params = resource_view_context();
    // Header navigation has already resolved the resource; do not repeat it in content actions.
    unset($params['go'], $params['curpos']);
    return generateURL(
        $baseurl_short . "pages/view/{$name}.php",
        $params,
        ['ref' => (int) $resource['ref']]
    );
}

/**
 * Output a translated resource tab link, preserving the current navigation context.
 *
 * @param string $name Tab name used for the page path, element ID, and translation key.
 * @param array $resource Resource data containing the resource reference.
 * @return void
 */
function render_tab(string $name, array $resource)
{
    global $lang;
    $label = $name === 'workflow' ? 'rse_workflow_manage_workflow' : $name;
    ?>
    <a
        class="tab"
        id="<?php echo escape($name); ?>"
        href="<?php echo escape(resource_view_tab_url($name, $resource)); ?>"
    >
        <div class="tab-name"><?php echo escape($lang[$label] ?? ""); ?></div>
    </a>
    <?php
}
#endregion

#region Preview_contain functions
/**
 * Choose the toolbar icon and label from the original file, independently of any preview.
 *
 * @param array $resource Resource record for the authorised upload.
 * @return array{icon: string, label: string} Icon class and translated action label.
 */
function resource_view_upload_action(array $resource): array
{
    global $lang;

    $extension = $resource['file_extension'] ?? '';
    return $extension !== '' && is_file(get_resource_path($resource['ref'], true, '', false, $extension))
        ? ['icon' => 'icon-replace', 'label' => $lang['replacefile']]
        : ['icon' => 'icon-upload', 'label' => $lang['upload_file']];
}

/**
 * Get the heading for the original file upload panel.
 *
 * @param array $resource Resource record for the authorised upload.
 * @return string Translated action label.
 */
function resource_view_upload_label(array $resource): string
{
    return resource_view_upload_action($resource)['label'];
}

/**
 * Detect the original file's MIME once per request for toolbar contributors.
 *
 * @param array $resource Resource record.
 * @return string Detected MIME type, or an empty string for extension fallback.
 */
function resource_image_toolbar_mime(array $resource): string
{
    $original_path = get_resource_path(
        $resource['ref'],
        true,
        '',
        false,
        $resource['file_extension'] ?? ''
    );
    if (is_file($original_path) && is_readable($original_path)) {
        return function_exists('mime_content_type')
            ? (mime_content_type($original_path) ?: '')
            : (get_mime_type($original_path, null, true)[0] ?? '');
    }
    return '';
}

/**
 * Collect permitted Edit Image pages from active plugins. Register an AllImage_edit_tools
 * hook so it runs on both the preview and editor requests. Append name, icon and page
 * (a standalone URL that also supports the edit panel). Set mode to frame for native forms and downloads. Each destination authorises its requests.
 *
 * @param array $resource Resource record with type configuration applied.
 * @param array $params Resource and navigation context.
 * @param string|null $mime Original MIME if already detected.
 * @return array Available tool pages in toolbar order.
 */
function resource_image_edit_tools(array $resource, array $params, ?string $mime = null): array
{
    $tools = [];
    $mime ??= resource_image_toolbar_mime($resource);
    hook('image_edit_tools', 'view', [&$tools, $resource, $params, $mime]);
    return $tools;
}

/**
 * Get the translated editor label for the original media shown in the preview.
 *
 * @param array $resource Resource record containing the original file extension.
 * @param string $mime Detected original MIME type, or an empty string.
 * @return string Localised toolbar label and panel heading.
 */
function resource_image_edit_label(array $resource, string $mime): string
{
    global $ffmpeg_supported_extensions, $lang;

    if (image_toolbar_matches_file_type($resource, $mime, $ffmpeg_supported_extensions, ['video/', 'application/mxf'])) {
        return $lang['action-edit-video'];
    }

    return $lang['imagetools'];
}

/**
 * Check whether an extension maps to an image MIME type in ResourceSpace.
 *
 * @param string $extension File extension without a leading dot.
 * @return bool Whether image tools can recognise the extension.
 */
function image_toolbar_is_image_extension(string $extension): bool
{
    foreach (get_mime_types_by_extension($extension) as $type) {
        if (str_starts_with($type, 'image/')) {
            return true;
        }
    }
    return false;
}

/**
 * Check the shared image extension list for preview and editing tools.
 * A detected image takes priority over a misleading filename. If the extension
 * matches the MIME type, honour the exact extension even for aliases such as JPG and JPEG.
 *
 * @param array $resource Resource with its original file extension.
 * @param string $mime Detected original MIME type, if available.
 * @return bool Whether the resource is an enabled image format.
 */
function image_toolbar_supports_image(array $resource, string $mime): bool
{
    global $image_toolbar_allowed_extensions;

    $extension = strtolower($resource['file_extension'] ?? '');
    $mime = strtolower(trim(explode(';', $mime, 2)[0]));
    $allowed = array_map('strtolower', $image_toolbar_allowed_extensions);
    if ($mime === '' || $mime === 'application/octet-stream') {
        return in_array($extension, $allowed, true) && image_toolbar_is_image_extension($extension);
    }
    if (!str_starts_with($mime, 'image/')) {
        return false;
    }

    return in_array($mime, get_mime_types_by_extension($extension), true)
        ? in_array($extension, $allowed, true)
        : image_toolbar_matches_file_type($resource, $mime, $allowed);
}

/**
 * Check whether the image toolbar can open the shared Transform editor.
 *
 * @param array $resource Current resource with type configuration applied.
 * @param string $key Share key from the navigation context.
 * @param string $mime Original MIME type, or an empty string for extension fallback.
 * @return bool Whether the editor can process this original for the viewer.
 */
function resource_view_can_transform(array $resource, string $key, string $mime): bool
{
    global $userref;

    $ref = (int) $resource['ref'];
    return (int) $resource['has_image'] !== RESOURCE_PREVIEWS_NONE
        && ($key === '' || internal_share_access())
        && ($resource['lock_user'] <= 0 || $resource['lock_user'] == $userref)
        && !resource_file_readonly($ref)
        && resource_original_processing_allowed($ref)
        && transform_supports_image($resource, $mime)
        && (!resource_watermark_required($ref, 'download')
            || get_edit_access($ref, $resource['archive'], $resource)
            || checkperm('a'));
}

/**
 * Build the Lightbox action for an image or PDF with an authorised preview.
 *
 * @param array $resource Current resource with its type configuration applied.
 * @param string $mime Detected original MIME type, or empty for extension fallback.
 * @return array|null Toolbar link and any permitted additional pages, or null when unavailable.
 */
function resource_view_lightbox_button(array $resource, string $mime): ?array
{
    global $plugins, $lang, $pdf_pages;

    if (
        empty($resource['has_image'])
        || preg_match('/TRIDENT|MSIE/i', $_SERVER['HTTP_USER_AGENT'] ?? '')
    ) {
        return null;
    }

    $pdf = image_toolbar_matches_file_type($resource, $mime, ['pdf'], ['application/pdf']);
    if (!$pdf && !image_toolbar_supports_image($resource, $mime)) {
        return null;
    }

    $access = get_resource_access($resource);
    if (
        !in_array($access, [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true)
        || (in_array('panoramic_viewer', $plugins, true) && panoramic_viewer_enabled($resource))
    ) {
        return null;
    }

    // Use the same preview sizes and page permissions as the standalone viewer.
    $preview = static fn(int $page) => get_resource_preview(
        $resource,
        ['scr', 'pre'],
        $access,
        page: $page,
        try_pulled_resource: false,
        document_view: $pdf
    );
    $first = $preview(1);
    if (!$first) {
        return null;
    }

    $pages = [];
    if ($pdf && $pdf_pages > 1 && can_preview_document_pages($access)) {
        $limit = min($pdf_pages, get_page_count($resource));
        for ($page = 2; $page <= $limit; $page++) {
            $next = $preview($page);
            if ($next) {
                $pages[] = $next['url'];
            }
        }
    }

    return [
        'icon' => 'icon-image-upscale',
        'label' => $lang['preview'],
        'href' => $first['url'],
        'data_attributes' => [
            'lightbox' => 'resource-toolbar-' . (int) $resource['ref'],
            'title' => strip_tags(resource_view_title($resource, $access)),
        ],
        'lightbox_pages' => $pages,
    ];
}

/**
 * Select existing OpenSeadragon levels served by the guarded download endpoint.
 * Generated tiles contain original detail and have no watermarked variant.
 *
 * @param array $resource Current resource with type settings applied.
 * @return array|null Tile source, or null to try a permitted static preview.
 */
function resource_view_zoom_tiles(array $resource): ?array
{
    global $preview_tiles, $preview_tile_size;

    $ref = (int) $resource['ref'];
    if (
        !$preview_tiles || $preview_tile_size <= 0
        || !resource_original_processing_allowed($ref)
        || resource_watermark_required($ref, 'view')
        || resource_watermark_required($ref, 'download')
    ) {
        return null;
    }

    $extension = $resource['file_extension'];
    $size = strtolower($extension) === 'jpg' ? '' : 'hpr';
    $dimensions = get_original_imagesize($ref, get_resource_path($ref, true, $size, false));
    if (!$dimensions) {
        return null;
    }

    $width = (int) $dimensions[1];
    $height = (int) $dimensions[2];
    $max_level = (int) ceil(log(max($width, $height, 1), 2));
    $min_level = $max_level + 1;
    // Each lower viewer level doubles the scale. Stop at the first missing level.
    for ($scale = 1; $scale * $preview_tile_size <= max($width, $height); $scale *= 2) {
        $tiles = compute_tiles_at_scale_factor($scale, $width, $height);
        if (
            !$tiles
            || !is_file(get_resource_path($ref, true, $tiles[0]['id'], false))
            || !is_file(get_resource_path($ref, true, $tiles[array_key_last($tiles)]['id'], false))
        ) {
            break;
        }
        $min_level--;
    }
    if ($min_level > $max_level) {
        return null;
    }

    return [
        'tileUrl' => get_resource_path($ref, false, '', false, $extension, guarded_url: true),
        'width' => $width,
        'height' => $height,
        'tileSize' => (int) $preview_tile_size,
        'maxLevel' => $max_level,
        'minLevel' => $min_level,
    ];
}

/**
 * Build the Zoom action independently of Lightbox for a permitted image source.
 *
 * @param array $resource Current resource with type settings applied.
 * @param string $mime Detected original MIME type, or empty for extension fallback.
 * @param array $params Resource and navigation context for the standalone preview.
 * @return array|null Toolbar action, or null when no zoom source is available.
 */
function resource_view_zoom_button(array $resource, string $mime, array $params): ?array
{
    global $image_preview_zoom, $lang, $plugins, $baseurl, $baseurl_short;

    if (
        !$image_preview_zoom || empty($resource['has_image']) || !isset($resource['preview_tweaks'])
        || !image_toolbar_supports_image($resource, $mime)
        || (in_array('panoramic_viewer', $plugins, true) && panoramic_viewer_enabled($resource))
    ) {
        return null;
    }

    $source = resource_view_zoom_tiles($resource);
    $degrees = (360 - (int) explode('|', $resource['preview_tweaks'])[0]) % 360;
    if ($source === null) {
        $ref = (int) $resource['ref'];
        $extension = $resource['preview_extension'];
        $watermarked = resource_watermark_required($ref, 'view');
        foreach (['lpr', 'scr'] as $size) {
            if (
                !resource_download_allowed($ref, $size, $resource['resource_type'])
                || !is_file(get_resource_path($ref, true, $size, false, $extension, watermarked: $watermarked))
            ) {
                continue;
            }
            $source = [
                'type' => 'image',
                'url' => get_resource_path($ref, false, $size, false, $extension, watermarked: $watermarked),
            ];
            // Screen and other preview sizes have already been rotated by tweak_preview_images().
            if ($degrees !== 0) {
                $settings = array_column(get_all_image_sizes(true), null, 'id')[$size] ?? [];
                if ($size === 'scr' || !empty($settings['internal']) || !empty($settings['allow_preview'])) {
                    $degrees = 0;
                }
            }
            break;
        }
    }
    if ($source === null) {
        return null;
    }

    return [
        'label' => $lang['zoom'],
        'icon' => 'icon-zoom-in',
        'panel' => 'zoom',
        'href' => generateURL($baseurl_short . 'pages/preview.php', $params, ['ext' => $resource['preview_extension']]),
        'data_attributes' => [
            'zoom-library' => $baseurl . LIB_OPENSEADRAGON,
            'zoom-source' => json_encode($source, JSON_THROW_ON_ERROR),
            'zoom-degrees' => $degrees,
        ],
    ];
}

/**
 * Collect preview actions and add one editor launcher for Transform or plugin tools.
 *
 * @param array $buttons Core preview actions.
 * @param array $resource Authorised resource.
 * @param array $params Resource and navigation context.
 * @param string $mime Original MIME type.
 * @return array Preview actions, including any available editor.
 */
function resource_image_toolbar_buttons(array $buttons, array $resource, array $params, string $mime): array
{
    global $baseurl_short, $lang;
    hook('image_toolbar_buttons', 'view', [&$buttons, $resource, $params, $mime]);
    $key = (string) ($params['k'] ?? '');
    if (!in_array('edit', array_column($buttons, 'panel'), true)) {
        $can_transform = resource_view_can_transform($resource, $key, $mime);
        if ($can_transform || resource_image_edit_tools($resource, $params, $mime) !== []) {
            $page = $can_transform ? 'pages/transform/crop.php' : 'pages/view/image_tools.php';
            $editor = [
                'icon' => 'icon-pencil-ruler',
                'label' => resource_image_edit_label($resource, $mime),
                'panel' => 'edit',
                'href' => generateURL($baseurl_short . $page, $params),
            ];
            if ($can_transform) {
                $editor['panel_url'] = generateURL($baseurl_short . 'pages/transform/image_edit.php', $params);
                $editor['onclick'] = 'return CentralSpaceLoad(this, true);';
            }
            array_unshift($buttons, $editor);
        }
    }
    $lightbox = resource_view_lightbox_button($resource, $mime);
    if ($lightbox !== null) {
        $buttons[] = $lightbox;
    }
    $zoom = resource_view_zoom_button($resource, $mime, $params);
    if ($zoom !== null) {
        $buttons[] = $zoom;
    }
    if (resource_annotation_edit_preview($resource, $key, $mime) !== false) {
        $buttons[] = [
            'label' => $lang['annotate_annotations_label'],
            'icon' => 'icon-square-pen',
            'panel' => 'annotations',
            'href' => generateURL($baseurl_short . 'pages/view/annotations.php', $params),
        ];
    }
    return $buttons;
}

/**
 * Render one registered Edit Image page in the tool rail.
 *
 * @param array $tool Translated name, icon class and permitted page URL.
 * @return void
 */
function render_resource_image_edit_tool(array $tool): void
{
    ?>
    <a href="<?php echo escape($tool['page']); ?>" data-resource-image-tool-page
        <?php if (($tool['mode'] ?? '') === 'frame') { ?>data-resource-image-tool-frame<?php } ?>
        aria-label="<?php echo escape($tool['name']); ?>" title="<?php echo escape($tool['name']); ?>">
        <span class="<?php echo escape($tool['icon']); ?>" aria-hidden="true"></span>
    </a>
    <?php
}

/**
 * Match a toolbar action's supported file types, preferring a detected MIME type.
 * Unknown/generic MIME types fall back to the resource's file extension.
 *
 * @param array $resource Resource data containing file_extension.
 * @param string $mime Detected original-file MIME type, or an empty string.
 * @param array $extensions Supported extensions, also used to derive allowed MIME types.
 * @param array $mimes Explicit allowed MIME types or prefixes ending in '/'.
 *                     If empty, use MIME types mapped to the supported extensions.
 * @return bool Whether the file matches a supported type.
 */
function image_toolbar_matches_file_type(array $resource, string $mime, array $extensions, array $mimes = []): bool
{
    $mime = strtolower(trim(explode(';', $mime, 2)[0]));
    if ($mime === '' || $mime === 'application/octet-stream') {
        return in_array(strtolower($resource['file_extension'] ?? ''), array_map('strtolower', $extensions));
    }

    if ($mimes === []) {
        foreach ($extensions as $extension) {
            $mimes = array_merge($mimes, get_mime_types_by_extension($extension));
        }
    }
    foreach ($mimes as $allowed) {
        $allowed = strtolower($allowed);
        if ($mime === $allowed || (str_ends_with($allowed, '/') && str_starts_with($mime, $allowed))) {
            return true;
        }
    }
    return false;
}

/**
 * Output an image toolbar with the supplied buttons in order. An empty list
 * outputs nothing. Callers select buttons according to permissions, plugins,
 * and configuration; this renderer does not authorise actions.
 *
 * @param array $buttons Button definitions, each containing an 'icon' CSS class
 *                       and a translated 'label' used for the accessible name
 *                       and tooltip. Only include buttons that should be shown.
 *                       An optional 'href' renders an action link, with optional
 *                       'onclick' and 'id' attributes. URLs must be generated/validated by the
 *                       caller; onclick must contain trusted application code.
 *                       Optional 'data_attributes' entries add escaped data-*
 *                       attributes to action links (keys omit the data- prefix).
 *                       'lightbox_pages' contains additional authorised preview URLs for the same album.
 *                       Optional 'panel' names a container registered through
 *                       image_toolbar_panels; the link remains the non-JavaScript fallback.
 *                       Optional 'panel_url' selects a separate layout for the panel.
 * @return void
 */
function render_image_toolbar(array $buttons): void
{
    global $lang;

    if ($buttons === []) {
        return;
    }
    ?>
    <div class="image-toolbar" role="group" aria-label="<?php echo escape($lang['tools']); ?>">
        <?php foreach ($buttons as $button) { ?>
            <?php if (isset($button['href'])) { ?>
                <a
                    class="image-toolbar-button single-resource-button"
                    href="<?php echo escape($button['href']); ?>"
                    title="<?php echo escape($button['label']); ?>"
                    aria-label="<?php echo escape($button['label']); ?>"
                    <?php if (isset($button['panel'])) { ?>
                        data-resource-image-panel-target="<?php echo escape($button['panel']); ?>"
                        aria-controls="resource-image-panel-<?php echo escape($button['panel']); ?>"
                        aria-expanded="false"
                        <?php if (isset($button['panel_url'])) { ?>
                            data-resource-image-panel-url="<?php echo escape($button['panel_url']); ?>"
                        <?php } ?>
                    <?php } ?>
                    <?php if (isset($button['id'])) { ?>
                        id="<?php echo escape($button['id']); ?>"
                    <?php } ?>
                    <?php if (isset($button['onclick'])) { ?>
                        onclick="<?php echo escape($button['onclick']); ?>"
                    <?php } ?>
                    <?php foreach ($button['data_attributes'] ?? [] as $name => $value) {
                        if (preg_match('/^[a-z][a-z0-9-]*$/D', $name)) { ?>
                            data-<?php echo escape($name); ?>="<?php echo escape($value); ?>"
                        <?php }
                    } ?>
                >
                    <i class="<?php echo escape($button['icon']); ?>" aria-hidden="true"></i>
                </a>
                <?php foreach ($button['lightbox_pages'] ?? [] as $url) { ?>
                    <a hidden href="<?php echo escape($url); ?>"
                        data-lightbox="<?php echo escape($button['data_attributes']['lightbox']); ?>"
                        data-title="<?php echo escape($button['data_attributes']['title']); ?>"
                    ></a>
                <?php } ?>
            <?php } else { ?>
                <button
                    type="button"
                    class="image-toolbar-button single-resource-button"
                    title="<?php echo escape($button['label']); ?>"
                    aria-label="<?php echo escape($button['label']); ?>"
                >
                    <i class="<?php echo escape($button['icon']); ?>" aria-hidden="true"></i>
                </button>
            <?php } ?>
        <?php } ?>
    </div>
    <?php
}

/**
 * Select a supported, permitted preview type without rendering it.
 *
 * @param array $resource_data Resource data used to check format, files and preview access.
 * @return string 'video', 'audio', 'document', or the default 'image'.
 *                Image previews also provide the fallback when media cannot be played.
 */
function get_resource_view_preview_type(array $resource_data): string
{
    global $ffmpeg_supported_extensions, $ffmpeg_preview_gif, $video_preview_original;
    global $ffmpeg_preview_extension, $open_access_for_contributor, $userref;
    global $ffmpeg_audio_extensions, $mp3_player, $hide_real_filepath;
    global $unoconv_extensions, $ghostscript_extensions;

    if (get_resource_access($resource_data) == RESOURCE_ACCESS_CONFIDENTIAL) {
        return 'image';
    }
    $extension = strtolower((string) ($resource_data['file_extension'] ?? ''));
    $ref = (int) $resource_data['ref'];
    $transcoding = isset($resource_data['is_transcoding']) && $resource_data['is_transcoding'] !== 0;
    if (!$transcoding) {
        if (
            (in_array($extension, $ffmpeg_supported_extensions)
                || ($ffmpeg_preview_gif && $extension === 'gif'))
            && (($open_access_for_contributor && $userref == $resource_data['created_by'])
                || !resource_has_access_denied_by_RT_size($resource_data['resource_type'], 'pre'))
            && file_exists(get_resource_path(
                $ref,
                true,
                $video_preview_original ? '' : 'pre',
                false,
                $video_preview_original ? $extension : $ffmpeg_preview_extension
            ))
        ) {
            return 'video';
        }
        if ($mp3_player && ($extension === 'mp3' || in_array($extension, $ffmpeg_audio_extensions))) {
            $type = $resource_data['resource_type'];
            $original_mp3 = $extension === 'mp3';
            $uses_videojs = !$original_mp3 || $hide_real_filepath || !empty($resource_data['file_path']);
            // Generated previews respect the type restriction without requiring original download access.
            $allowed = $original_mp3
                ? resource_download_allowed($ref, '', $type)
                : !resource_has_access_denied_by_RT_size($type, '');
            if (
                $allowed
                && (!$uses_videojs || resource_download_allowed($ref, 'videojs', $type))
                && file_exists(get_resource_path($ref, true, '', false, 'mp3'))
            ) {
                return 'audio';
            }
        }
    }
    return in_array($extension, array_merge($unoconv_extensions, $ghostscript_extensions, ['pdf', 'eps', 'ai']))
        ? 'document' : 'image';
}

/**
 * Render a video selected by get_resource_view_preview_type().
 * Temporarily supplies the global context expected by the player and its hooks.
 *
 * @param array $resource_data Resource data for the selected video preview.
 * @return bool True after rendering the player or its plugin replacement.
 */
function render_resource_view_video(array $resource_data): bool
{
    $ref = (int) $resource_data['ref'];
    // The shared player and its hooks expect these values in the global scope.
    $saved = [];
    foreach (['resource', 'alternative', 'display', 'context'] as $name) {
        $saved[$name] = $GLOBALS[$name] ?? null;
    }
    $GLOBALS['resource'] = $resource_data;
    $GLOBALS['alternative'] = -1;
    $GLOBALS['display'] = 'resource_preview';
    $GLOBALS['context'] = $GLOBALS['context'] ?? 'ResourceView';
    try {
        if (!hook('customflvplay', 'view')) {
            include __DIR__ . '/../pages/video_player.php';
        }
    } finally {
        foreach ($saved as $name => $value) {
            if ($value === null) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = $value;
            }
        }
    }
    return true;
}

/**
 * Render the existing MP3 player with an optional, permitted preview image.
 * The caller must select a playable audio resource with get_resource_view_preview_type().
 *
 * @param array $resource_data Audio resource data used to locate the MP3 and poster.
 * @param bool $show_preview_image Whether to include an available image as the player's poster.
 * @return void Outputs the player or its plugin replacement; restores temporary global player context.
 */
function render_resource_view_audio(array $resource_data, bool $show_preview_image = true): void
{
    global $hide_real_filepath, $baseurl_short, $ffmpeg_preview_max_width, $ffmpeg_preview_max_height;
    global $video_search_play_hover, $video_view_play_hover, $video_preview_play_hover;

    $ref = (int) $resource_data['ref'];
    $pagename = 'view';
    $mp3path = get_resource_path($ref, false, $hide_real_filepath ? 'videojs' : '', false, 'mp3');
    if (
        !$hide_real_filepath && strtolower($resource_data['file_extension']) === 'mp3'
        && !empty($resource_data['file_path'])
    ) {
        // Staticsync originals may be served through download.php instead of a direct file URL.
        $mp3path = str_replace('size=', 'size=videojs', $mp3path);
    }
    $preview = $show_preview_image
        ? get_resource_preview(
            $resource_data,
            ['scr', 'pre', 'thm'],
            get_resource_access($resource_data),
            check_use_watermark()
        )
        : false;
    $thumb_url = $preview !== false ? $preview['url'] : '';
    $audio_only_mode = $thumb_url === '';
    $saved = [];
    foreach (['resource', 'alternative', 'display', 'context'] as $name) {
        $saved[$name] = $GLOBALS[$name] ?? null;
    }
    $GLOBALS['resource'] = $resource_data;
    $GLOBALS['alternative'] = -1;
    $GLOBALS['display'] = 'resource_preview';
    $GLOBALS['context'] = $GLOBALS['context'] ?? 'ResourceView';
    ?>
    <div class="resource-audio-preview<?php echo $thumb_url !== '' ? ' resource-audio-preview-image' : ''; ?>">
        <?php
        try {
            if (!hook('replacemp3player', 'view')) {
                include __DIR__ . '/../pages/mp3_play.php';
            }
        } finally {
            foreach ($saved as $name => $value) {
                if ($value === null) {
                    unset($GLOBALS[$name]);
                } else {
                    $GLOBALS[$name] = $value;
                }
            }
        }
        ?>
    </div>
    <?php
}

/**
 * Get the image displayed in the resource preview pane.
 *
 * @param array $resource Resource data used for preview and access checks.
 * @param int $page One-based document page number.
 * @return array|false Permitted preview with its intrinsic dimensions, or false if unavailable.
 */
function get_resource_view_preview_image(array $resource, int $page = 1): array|false
{
    global $retina_mode, $resource_view_use_pre;

    $access = get_resource_access($resource);
    if ($access === RESOURCE_ACCESS_CONFIDENTIAL) {
        return false;
    }
    // Keep the screen fallback for full access when a preferred preview is missing.
    $sizes = $access === RESOURCE_ACCESS_FULL
        ? ($resource_view_use_pre && !$retina_mode ? ['pre', 'scr', 'thm'] : ['scr', 'pre', 'thm'])
        : ['pre', 'thm'];
    $preview = get_resource_preview($resource, $sizes, $access, check_use_watermark(), $page, false);
    if ($preview || (int) $resource['has_image'] !== RESOURCE_PREVIEWS_NONE) {
        return $preview;
    }

    // A pulled preview must use the source's access, watermark and plugin flags.
    $source = related_resource_pull($resource);
    if (!$source) {
        return false;
    }
    $select = static function (array $item, int $level) use (&$preview, $sizes, $access, $page): void {
        $level = max($level, $access);
        $GLOBALS['access'] = $level;
        $preview = get_resource_preview($item, $sizes, $level, check_use_watermark(), $page, false);
        if ($preview) {
            $preview['source'] = $item;
        }
    };
    render_visible_resource_view_relations([$source], $resource, $select);
    return $preview;
}

/**
 * Render optional image attributes for the selected, permitted overlay preview.
 *
 * @param array $preview Selected preview with intrinsic dimensions and any eligible BlurHash.
 * @param string|false $style A plugin's inline image style, or false for the default.
 * @return string Escaped attributes including their leading space.
 */
function resource_view_preview_attributes(array $preview, string|false $style): string
{
    $attributes = $style ? ' style="' . escape($style) . '"' : '';
    return $attributes . render_preview_placeholder_attribute(
        $preview['blurhash'] ?? '',
        $preview['width'],
        $preview['height']
    );
}

/**
 * Render the first-page preview image, or the standard file/resource type placeholder.
 * Preview selection respects restricted sizes and watermark settings.
 *
 * @param array $resource Resource data used to locate the preview and choose a fallback icon.
 * @param bool $link_to_preview Whether an available image opens the full preview page.
 * @return void
 */
function render_resource_view_preview_image(array $resource, bool $link_to_preview = false): void
{
    global $lang, $baseurl_short;

    $preview = get_resource_view_preview_image($resource);
    if ($preview === false) {
        ?>
        <div class="resource-preview-placeholder" role="img" aria-label="<?php echo escape($lang['preview']); ?>">
            <?php echo get_nopreview_html((string) ($resource['file_extension'] ?? ''), $resource['resource_type']); ?>
        </div>
        <?php
        return;
    }

    // Plugins can add a control alongside the image and style the image itself.
    $style = hook('resource_view_preview_image', 'view', [$resource, false, $preview['source'] ?? $resource]);
    if ($link_to_preview) {
        $params = resource_view_context();
        unset($params['go']);
        $url = generateURL(
            $baseurl_short . 'pages/preview.php',
            $params,
            ['ref' => (int) $resource['ref'], 'ext' => $resource['preview_extension'], 'page' => 1]
        );
        ?>
        <a class="resource-document-preview" href="<?php echo escape($url); ?>"
            aria-label="<?php echo escape($lang['preview']); ?>"
            onclick="return CentralSpaceLoad(this);"
        >
    <?php } ?>
        <img src="<?php echo escape($preview['url']); ?>" alt=""<?php
            echo resource_view_preview_attributes($preview, $style);
        ?>>
    <?php if ($link_to_preview) { ?>
        </a>
    <?php }
}

/**
 * Render an embedded provider player within the available preview area.
 *
 * @param string $url Embed URL constructed by the provider plugin.
 * @param string $title Accessible name of the player.
 * @param string $class Provider-specific iframe class.
 */
function render_resource_view_video_embed(string $url, string $title, string $class): void
{
    global $ffmpeg_preview_max_width, $ffmpeg_preview_max_height;

    $width = (int) $ffmpeg_preview_max_width;
    $height = (int) $ffmpeg_preview_max_height;
    if ($width <= 0 || $height <= 0) {
        $width = 700;
        $height = 394;
    }
    ?>
    <div id="videoContainer" class="resource-provider-preview"
         style="--video-width: <?php echo $width; ?>px; --video-ratio: <?php echo $width / $height; ?>;">
        <iframe title="<?php echo escape($title); ?>" class="<?php echo escape($class); ?>"
                src="<?php echo escape($url); ?>" allowfullscreen></iframe>
    </div>
    <?php
}

/**
 * Render the authorised preview media for a resource view or an upload refresh.
 *
 * @param array $resource Authorised resource data with its type configuration applied.
 * @return void
 */
function render_resource_view_media(array $resource): void
{
    if (hook('resource_view_media', 'view', [(int) $resource['ref'], (int) $GLOBALS['access']])) {
        return;
    }

    $type = get_resource_view_preview_type($resource);
    if ($type === 'video') {
        render_resource_view_video($resource);
    } elseif ($type === 'audio') {
        render_resource_view_audio($resource);
    } else {
        render_resource_view_preview_image($resource, $type === 'document');
    }
}

/**
 * Check whether queued processing or the periodic preview script still owes this file previews.
 *
 * @param array $resource Authorised resource data with its type configuration applied.
 * @return bool Whether a refreshed viewer should check again.
 */
function resource_view_previews_pending(array $resource): bool
{
    if ($GLOBALS['offline_job_queue']) {
        return resource_preview_job_in_progress((int) $resource['ref'], include_upload_processing: true);
    }
    $max_size_mb = (int) ($GLOBALS['preview_generate_max_file_size'] ?? PHP_INT_MAX);
    return (int) $resource['has_image'] !== RESOURCE_PREVIEWS_ALL
        && (int) $resource['preview_attempts'] < SYSTEM_MAX_PREVIEW_ATTEMPTS
        && !in_array(strtolower((string) $resource['file_extension']), $GLOBALS['no_preview_extensions'], true)
        && (!$GLOBALS['enable_thumbnail_creation_on_upload']
            || (int) $resource['file_size'] / (1024 * 1024) >= $max_size_mb);
}

/**
 * Output the resource preview, preview toolbar and tab content container.
 * Outputs nothing when access is denied. Updates the global resource access
 * used by watermark selection.
 *
 * @param array $resource Resource data containing the reference used to locate the preview image.
 * @param string $page Tab content page path. Currently unused.
 * @param callable|null $render_content Optional initial tab renderer for a refreshed resource view.
 * @return void
 */
function render_preview_container(array $resource, string $page = "./view/info.php", ?callable $render_content = null)
{
    global $access, $lang, $baseurl_short, $top_nav_upload_type, $data_only_resource_types, $userref;

    $access = get_resource_access($resource);
    // Restricted previews use the permitted sizes; confidential resources render nothing.
    if ($access == RESOURCE_ACCESS_CONFIDENTIAL) {
        return;
    }

    $urlparams = resource_view_context();
    $urlparams['ref'] = (int) $resource['ref'];
    unset($urlparams['go']);
    $buttons = [];
    if (
        (empty($urlparams['k']) || internal_share_access())
        && get_edit_access($resource['ref'], $resource['archive'], $resource)
        && !resource_file_readonly($resource['ref'])
        && ((int) $resource['lock_user'] === 0 || (int) $resource['lock_user'] === (int) $userref)
    ) {
        if (can_upload_preview_image($resource['ref'])) {
            $buttons[] = [
                'icon' => 'icon-image-up',
                'label' => $lang['uploadpreview'],
                'id' => 'view_upload_preview_link',
                'panel' => 'upload',
                'panel_url' => generateURL($baseurl_short . 'pages/view/upload_preview.php', $urlparams),
                'href' => generateURL($baseurl_short . 'pages/upload_preview.php', $urlparams),
                'onclick' => 'return ModalLoad(this, true);',
            ];
        }
        if (
            !in_array($resource['resource_type'], $data_only_resource_types)
            && (checkperm('c') || checkperm('d'))
        ) {
            $upload_type = $top_nav_upload_type === 'local' ? 'batch' : $top_nav_upload_type;
            $upload_action = resource_view_upload_action($resource);
            $buttons[] = $upload_action + [
                'id' => 'view_replace_link',
                'panel' => 'replace',
                'panel_url' => generateURL($baseurl_short . 'pages/view/replace.php', $urlparams),
                'href' => generateURL(
                    $baseurl_short . 'pages/upload_' . $upload_type . '.php',
                    $urlparams,
                    ['replace_resource' => (int) $resource['ref'], 'resource_type' => $resource['resource_type']]
                ),
                'onclick' => "if (jQuery('#uploader').length) {return CentralSpaceLoad(this, true);}"
                    . 'return ModalLoad(this, true);',
            ];
        }
    }

    $mime = resource_image_toolbar_mime($resource);
    $buttons = resource_image_toolbar_buttons($buttons, $resource, $urlparams, $mime);
    $panels = [
        'replace' => ['label' => $upload_action['label'] ?? $lang['replacefile'], 'mode' => 'inline'],
        'upload' => ['label' => $lang['uploadpreview'], 'mode' => 'inline'],
        'edit' => ['label' => $lang['action-edit'], 'mode' => 'inline'],
    ];
    $tools = array_column($buttons, 'panel');
    if (in_array('zoom', $tools, true)) {
        $panels['zoom'] = ['label' => $lang['zoom'], 'mode' => 'inline'];
    }
    if (in_array('annotations', $tools, true)) {
        $panels['annotations'] = ['label' => $lang['annotate_annotations_label'], 'mode' => 'frame'];
        if (resource_can_export_annotations_pdf($resource)) {
            $panels['annotations-pdf'] = ['label' => $lang['annotate_pdf_sheet_tool']];
        }
    }
    $embeds = [];
    if (embeddocument_can_embed($resource)) {
        $embeds['embed-document'] = [
            embeddocument_labels($resource, $mime)['title'],
            'pages/embeddocument/embed.php',
        ];
    }
    if (embedvideo_source($resource, $mime) !== null) {
        $embeds['embed-video'] = [$lang['embedvideo_share'], 'pages/embedvideo/embed.php'];
    }
    foreach ($embeds as $panel => [$label, $path]) {
        $panels[$panel] = ['label' => $label, 'mode' => 'inline'];
        $buttons[] = [
            'icon' => 'icon-square-code',
            'label' => $label,
            'panel' => $panel,
            'href' => generateURL($baseurl_short . $path, $urlparams),
        ];
    }
    // Plugins register named panels and associate toolbar buttons using their 'panel' key.
    // Inline pages return fragments; frame pages retain their existing page lifecycle.
    hook('image_toolbar_panels', 'view', [&$panels, &$buttons, $resource, $urlparams]);
    ?>
    <div class="preview-content-container"
        data-resource-image-workspace
        data-discard-tool-changes="<?php echo escape($lang['image_tool_discard_changes']); ?>"
        data-resource-view-url="<?php echo escape(generateURL($baseurl_short . 'pages/view.php', $urlparams)); ?>"
        data-loading-text="<?php echo escape($lang['loading']); ?>"
        data-error-text="<?php echo escape($lang['error-pageload']); ?>"
    >
        <div class="single-resource-preview">
            <div class="preview-image-container">
                <?php render_resource_view_media($resource); ?>
                <div class="preview-image-toolbar">
                    <?php render_image_toolbar($buttons); ?>
                </div>
            </div>
            <?php
            $preview_panels = array_intersect_key($panels, ['annotations' => true, 'zoom' => true]);
            render_resource_image_panels($preview_panels);
            $panels = array_diff_key($panels, $preview_panels);
            ?>
        </div>
        <div class="resource-image-panels">
            <div class="resource-image-panel-group" data-resource-slide-side="left">
                <div class="resource-image-tool-rail" hidden></div>
                <?php render_resource_image_panels($panels); ?>
            </div>
        </div>
        <div id="single-resource-content" class="single-resource-content">
            <?php
            if ($render_content !== null) {
                $render_content();
            }
            render_resource_view_custom_panels($resource);
            ?>
        </div>
    </div>
    <?php
}

/**
 * Output legacy plugin panels below the resource's tab content.
 *
 * Supplies the view globals expected by custompanels hooks, including the preview
 * player's context and display name. Restores them even if a hook changes them or
 * throws. Confidential resources and hooks without output render nothing.
 *
 * @param array $resource Authorised resource data, including reference and archive state.
 * @return void Outputs trusted plugin HTML; propagates hook exceptions after cleanup.
 */
function render_resource_view_custom_panels(array $resource): void
{
    $access = get_resource_access($resource);
    if ($access == RESOURCE_ACCESS_CONFIDENTIAL) {
        return;
    }

    $key = getval('k', '');
    $internal = internal_share_access();
    $panel_context = [
        'ref' => (int) $resource['ref'],
        'resource' => $resource,
        'access' => $access,
        'edit_access' => ($key === '' || $internal)
            && get_edit_access($resource['ref'], $resource['archive'], $resource),
        'k' => $key,
        'internal_share_access' => $internal,
        'context' => $GLOBALS['context'] ?? 'ResourceView',
        'display' => 'resource_preview',
        'resource_view_tabbed' => true,
        'alternative' => -1,
        'pagename' => 'view',
    ];
    $saved = [];
    foreach ($panel_context as $name => $value) {
        if (array_key_exists($name, $GLOBALS)) {
            $saved[$name] = $GLOBALS[$name];
        }
        $GLOBALS[$name] = $value;
    }
    ob_start();
    try {
        hook('custompanels', 'view');
    } finally {
        $html = ob_get_clean();
        foreach ($panel_context as $name => $value) {
            if (array_key_exists($name, $saved)) {
                $GLOBALS[$name] = $saved[$name];
            } else {
                unset($GLOBALS[$name]);
            }
        }
    }
    if (trim($html) === '') {
        return;
    }
    ?>
    <div class="resource-content resource-custom-panels" data-resource-custom-panels>
        <?php echo $html; ?>
    </div>
    <?php
}

/**
 * Output image tool containers registered by core or image_toolbar_panels hooks.
 * Panel definitions do not grant access: linked pages must authorise every request.
 *
 * @param array $panels Map of kebab-case names to translated 'label' and optional
 *                      'mode' ('inline' for fragments, 'frame' for existing pages).
 * @return void
 */
function render_resource_image_panels(array $panels): void
{
    global $lang;

    foreach ($panels as $name => $panel) {
        if (!is_string($name) || !preg_match('/^[a-z][a-z0-9-]*$/D', $name)) {
            continue;
        }
        ?>
        <div
            id="resource-image-panel-<?php echo escape($name); ?>"
            class="resource-image-panel"
            role="region"
            data-resource-image-panel="<?php echo escape($name); ?>"
            data-load-mode="<?php echo ($panel['mode'] ?? 'frame') === 'inline' ? 'inline' : 'frame'; ?>"
            aria-label="<?php echo escape($panel['label']); ?>"
            hidden
        >
            <button type="button" class="resource-image-panel-close icon-x"
                data-resource-image-panel-close aria-label="<?php echo escape($lang['close']); ?>"
            ></button>
            <div class="resource-image-panel-content"></div>
        </div>
        <?php
    }
}

/**
 * Load the ordered display fields and server-side dependencies for a metadata panel.
 *
 * @param int $ref Authorised resource reference.
 * @param bool $external Whether external field restrictions apply.
 * @return array Permission-filtered fields followed by the display-condition data.
 */
function get_resource_view_metadata(int $ref, bool $external): array
{
    $all_fields = get_resource_field_data(
        $ref,
        use_permissions: false,
        external_access: $external,
        include_visibility: true
    ) ?: [];
    $visible_fields = [];
    foreach ($all_fields as $index => $field) {
        unset($all_fields[$index]['can_view']);
        if ($field['can_view']) {
            $visible_fields[] = $all_fields[$index];
        }
    }
    return [$visible_fields, $all_fields];
}

/**
 * Output permitted resource details, plugin actions and metadata tabs.
 * Honours the existing detail visibility settings; hidden contributors are not looked up.
 *
 * @param array $resource Resource data containing the reference, access, creation date, and creator.
 * @return void
 */
function render_info_tab(array $resource)
{
    global $lang, $baseurl_short, $userref, $show_resourceid, $show_access_field, $show_contributed_by;
    global $metadata_download;
    $external = resource_view_is_external_share();
    $ref = (int) $resource['ref'];
    [$visible_fields, $all_fields] = get_resource_view_metadata($ref, $external);
    $edit_access = !$external && get_edit_access($resource['ref'], $resource['archive'], $resource);
    $locked = (int) $resource['lock_user'] > 0 && (int) $resource['lock_user'] !== (int) $userref;
    $edit_url = resource_view_content_url($ref, 'edit');

    $contributor = $show_contributed_by ? (get_user($resource['created_by'])['fullname'] ?? '') : '';
    $resource_access = get_resource_access($resource);
    if (!$external) {
        ?>
        <template data-resource-header-status>
            <?php render_resource_header_status((int) $resource['archive']); ?>
        </template>
        <?php
    }
    ?>
    <div class="info-global-detail">
        <h5 class="single-resource-section-heading"><?php echo escape($lang["resourcedetails"]); ?></h5>
        <div class="resource-details">
            <?php if ($show_resourceid) { ?>
            <div class="metadata-field">
                <div class="field-label"><?php echo escape($lang['resourceid']); ?></div>
                <div class="field-text"><?php echo escape($resource["ref"]); ?></div>
            </div>
            <?php } ?>
            <?php if ($show_access_field) { ?>
            <div class="metadata-field">
                <div class="field-label"><?php echo escape($lang['access']); ?></div>
                <div class="field-text">
                    <?php echo escape($lang['access' . $resource_access] ?? $lang['accessinvalid']); ?>
                </div>
            </div>
            <?php } ?>
            <div class="metadata-field">
                <div class="field-label"><?php echo escape($lang["uploaddate"]); ?></div>
                <div class="field-text">
                    <?php if (!empty($resource['creation_date'])) {
                        echo escape(nicedate($resource['creation_date'], false));
                    } ?>
                </div>
            </div>
            <?php if ($show_contributed_by) { ?>
            <div class="metadata-field">
                <div class="field-label"><?php echo escape($lang["contributedby"]); ?></div>
                <div class="field-text"><?php echo escape($contributor); ?></div>
            </div>
            <?php } ?>
        </div>
    </div>
    <?php hook('resource_view_after_details', 'all', [$resource]); ?>
    <section class="resource-content resource-metadata-section">
        <div class="resource-metadata-heading">
            <h5 class="single-resource-section-heading"><?php echo escape($lang['metadata']); ?></h5>
            <?php if ($metadata_download && $visible_fields) { ?>
                <a class="resource-metadata-download" href="<?php echo escape(generateURL(
                    $baseurl_short . 'pages/metadata_download.php',
                    resource_view_context(),
                    ['ref' => (int) $resource['ref']]
                )); ?>" onclick="return ModalLoad(this, true);">
                    <i class="icon-download" aria-hidden="true"></i>
                    <?php echo escape($lang['downloadmetadata']); ?>
                </a>
            <?php } ?>
            <?php if ($edit_access) { ?>
                <?php if ($locked) { ?>
                    <span class="resource-metadata-edit DisabledLink" aria-disabled="true">
                        <i class="icon-square-pen" aria-hidden="true"></i>
                        <?php echo escape($lang['action-editmetadata']); ?>
                    </span>
                <?php } else { ?>
                    <a
                        class="resource-metadata-edit"
                        data-resource-content-link
                        href="<?php echo escape($edit_url); ?>"
                    >
                        <i class="icon-square-pen" aria-hidden="true"></i>
                        <?php echo escape($lang['action-editmetadata']); ?>
                    </a>
                <?php } ?>
            <?php } ?>
        </div>
        <?php
        render_metadata_tabs($visible_fields, $resource, $all_fields);
        ?>
    </section>
    <?php
    render_resource_view_attachments($resource, $external);
    if (!hook('replaceuserratingsbox', 'view') && resource_view_can_rate()) {
        render_resource_view_rating($resource);
    }
    render_resource_view_location($resource, $edit_access && !$locked);

    if (resource_metadata_report_allowed($ref, $external)) {
        ?>
        <details
            class="resource-content resource-metadata-report"
            data-metadata-report-url="<?php echo escape(generateURL(
                $baseurl_short . 'pages/ajax/metadata_report.php',
                ['ref' => $ref, 'context' => 'Modal']
            )); ?>"
        >
            <summary class="single-resource-section-heading">
                <i class="icon-chevron-right" aria-hidden="true"></i>
                <?php echo escape($lang['metadata-report']); ?>
            </summary>
            <div
                class="Listview"
                tabindex="0"
                role="region"
                aria-label="<?php echo escape($lang['metadata-report']); ?>"
            ></div>
        </details>
        <?php
    }
}

/**
 * Check access to the metadata embedded in the original file after resource type overrides.
 *
 * @param int $ref Resource reference.
 * @param bool $external Whether the viewer is using external share access.
 * @return bool Whether to offer or generate the metadata report.
 */
function resource_metadata_report_allowed(int $ref, bool $external): bool
{
    global $metadata_report, $exiftool_path;
    return $metadata_report && isset($exiftool_path) && !$external && resource_original_processing_allowed($ref);
}

/**
 * Match a reported tag to bare and qualified field mappings, including XMP namespaces.
 *
 * @param array $fields Visible labels by mapping and field reference.
 * @param string $groups ExifTool family 0 and 1 groups, e.g. xmp:xmp-dc.
 * @param string $tag Lower-case tag name.
 * @return array Unique field labels keyed by field reference.
 */
function resource_metadata_report_fields(array $fields, string $groups, string $tag): array
{
    $matches = $fields[$tag] ?? [];
    foreach (explode(':', $groups) as $group) {
        $matches += $fields[$group . ':' . $tag] ?? [];
    }
    return $matches;
}

/**
 * Check whether the current viewer may rate an authorised resource after type overrides.
 *
 * @return bool External viewers and anonymous accounts cannot submit personal ratings.
 */
function resource_view_can_rate(): bool
{
    global $user_rating, $system_read_only;
    return $user_rating && !$system_read_only && is_authenticated() && !is_anonymous_user()
        && !resource_view_is_external_share();
}

/**
 * Get the displayed average and localised count for initial display and after a rating change.
 *
 * @param array $resource Current resource data.
 * @return array{average: int, label: string, count: string}
 */
function resource_view_rating_summary(array $resource): array
{
    global $lang;
    $count = (int) $resource['user_rating_count'];
    $average = (int) (hook('modifyuserrating', 'view') ?: $resource['user_rating']);
    return [
        'average' => $average,
        'label' => $lang['average'] . ' ' . $average . '/5',
        'count' => $count . ' ' . $lang[$count === 1 ? 'rating_lowercase' : 'ratings'],
    ];
}

/**
 * Render the Info rating controls for the parent resource, after all attached metadata.
 *
 * @param array $resource Authorised resource data.
 * @return void
 */
function render_resource_view_rating(array $resource): void
{
    global $baseurl_short, $lang, $userref, $user_rating_only_once, $user_rating_stats;

    $ref = (int) $resource['ref'];
    $summary = resource_view_rating_summary($resource);
    $current = $user_rating_only_once ? (int) ps_value(
        'SELECT rating AS value FROM user_rating WHERE ref = ? AND user = ?',
        ['i', $ref, 'i', $userref],
        0
    ) : 0;
    ?>
    <section class="resource-content resource-view-rating">
        <h5 class="single-resource-section-heading" id="resource-rating-heading">
            <?php echo escape($lang['ratethisresource']); ?>
        </h5>
        <form method="post" action="<?php echo escape($baseurl_short . 'pages/ajax/user_rating_save.php'); ?>"
            aria-labelledby="resource-rating-heading" data-error="<?php echo escape($lang['error_fail_save']); ?>">
            <?php generateFormToken('UserRatingSet'); ?>
            <input type="hidden" name="ref" value="<?php echo $ref; ?>">
            <div class="resource-rating-stars" role="group" aria-label="<?php echo escape($summary['label']); ?>">
                <?php for ($star = 1; $star <= 5; $star++) { ?>
                    <button type="submit" name="rating" value="<?php echo $star; ?>"
                        aria-label="<?php echo escape($star . ' ' . $lang[$star === 1 ? 'star' : 'stars']); ?>"
                        <?php if ($user_rating_only_once) { ?>
                            aria-pressed="<?php echo $star === $current ? 'true' : 'false'; ?>"
                        <?php } ?>
                        class="<?php echo $star <= $summary['average'] ? 'rated' : ''; ?>"></button>
                <?php } ?>
            </div>
            <span id="RatingCount">
                <?php if ($user_rating_stats && $user_rating_only_once) { ?>
                    <a href="<?php echo escape(generateURL(
                        $baseurl_short . 'pages/user_ratings.php',
                        resource_view_context(),
                        ['ref' => $ref]
                    )); ?>" onclick="return CentralSpaceLoad(this, true);"><?php echo escape($summary['count']); ?></a>
                <?php } else { ?>
                    <?php echo escape($summary['count']); ?>
                <?php } ?>
            </span>
            <?php if ($user_rating_only_once) { ?>
                <button type="submit" name="rating" value="0" <?php echo $current ? '' : 'hidden'; ?>>
                    <?php echo escape($lang['ratingremovehover']); ?>
                </button>
            <?php } ?>
            <span role="status"></span>
        </form>
    </section>
    <?php
}

/**
 * Visit related resources using each target's configuration and effective access.
 *
 * @param array $results Entries returned by the authorised related-resource search.
 * @param array $parent Resource currently displayed by the overlay.
 * @param callable $render Called with the permitted target and its effective access.
 * @return void Restores the parent resource-type configuration and view globals.
 */
function render_visible_resource_view_relations(array $results, array $parent, callable $render): void
{
    global $configs_overwritten, $resource_type_config_override_last;
    $key = getval('k', '');
    $external = $key !== '' && !internal_share_access();
    $parent_type = (int) $parent['resource_type'];
    $current_type = $parent_type;
    $saved = [];
    $context = ['ref', 'access', 'pagename', 'extra', 'display_check_data', 'customgroupaccess', 'customuseraccess'];
    foreach ($context as $name) {
        if (array_key_exists($name, $GLOBALS)) {
            $saved[$name] = $GLOBALS[$name];
        }
    }
    $parent_override = $resource_type_config_override_last ?? null;
    try {
        foreach ($results as $result) {
            $ref = (int) $result['ref'];
            if ($ref <= 0 || $ref === (int) $parent['ref'] || ($external && !check_access_key($ref, $key, false))) {
                continue;
            }
            $type = (int) $result['resource_type'];
            if ($current_type !== $type) {
                if (!empty($configs_overwritten['resource_type'])) {
                    override_rs_variables_by_eval($GLOBALS, '', 'resource_type');
                }
                resource_type_config_override($type);
                $current_type = $type;
            }
            $access = get_resource_access($result);
            if ($access === RESOURCE_ACCESS_FULL || $access === RESOURCE_ACCESS_RESTRICTED) {
                // Watermarks depend on the target's access and the View page, including in an AJAX tab.
                $GLOBALS['access'] = $access;
                $GLOBALS['pagename'] = 'view';
                $render($result, $access);
            }
        }
    } finally {
        if ($current_type !== $parent_type) {
            if (!empty($configs_overwritten['resource_type'])) {
                override_rs_variables_by_eval($GLOBALS, '', 'resource_type');
            }
            if ($parent_override !== null) {
                resource_type_config_override($parent_override);
            } else {
                unset($GLOBALS['resource_type_config_override_last']);
            }
        }
        foreach ($context as $name) {
            if (array_key_exists($name, $saved)) {
                $GLOBALS[$name] = $saved[$name];
            } else {
                unset($GLOBALS[$name]);
            }
        }
    }
}

/**
 * Read the configured title from the target's visible metadata, respecting display conditions.
 *
 * @param array $fields Permission-filtered fields of the related resource.
 * @param array $dependencies Metadata used to evaluate display conditions.
 * @param int $ref Related resource reference.
 * @param int $access Effective access to the related resource.
 * @param bool $metadata_heading Apply the metadata display flag for attached metadata headings.
 * @return string The visible title, or an empty string for the caller's fallback.
 */
function resource_view_relation_title(
    array $fields,
    array $dependencies,
    int $ref,
    int $access,
    bool $metadata_heading
): string {
    global $view_title_field;

    foreach ($fields as $index => $field) {
        if (
            $field['ref'] == $view_title_field
            && (!$metadata_heading || $field['display_field'] == 1)
            && ($access === RESOURCE_ACCESS_FULL || !$field['hide_when_restricted'])
            && check_display_condition($index, $field, $dependencies, false, $ref, use_submitted_values: false)
        ) {
            return trim((string) $field['value']);
        }
    }
    return '';
}

/**
 * Render related records that contribute metadata to the parent resource.
 *
 * @param array $resource Authorised parent resource.
 * @param bool $external Whether external field restrictions apply.
 * @return void Outputs visible attached-resource cards.
 */
function render_resource_view_attachments(array $resource, bool $external): void
{
    $results = get_pushed_metadata_resources((int) $resource['ref']);
    if ($results === []) {
        return;
    }

    $params = resource_view_context();
    unset($params['go'], $params['curpos']);
    $found = false;
    $render = static function (array $item, int $access) use ($params, $external, &$found): void {
        global $baseurl_short, $lang, $show_resourceid, $show_access_field, $show_contributed_by;
        $ref = (int) $item['ref'];
        [$fields, $dependencies] = get_resource_view_metadata($ref, $external);
        $title = resource_view_relation_title($fields, $dependencies, $ref, $access, metadata_heading: true);
        $type = lang_or_i18n_get_translated($item['resource_type_name'] ?? '', 'resourcetype-');
        $heading = trim($type . ($title !== '' ? ': ' . $title : ''), ': ');
        $url = generateURL($baseurl_short . 'pages/view.php', $params, ['ref' => $ref, 'tab' => 'info']);
        if (!$found) {
            $found = true;
            ?>
            <section class="resource-content resource-attached-resources">
                <h5 class="single-resource-section-heading"><?php echo escape($lang['attached-resources']); ?></h5>
            <?php
        }
        ?>
        <article class="resource-attached-card">
            <div class="resource-metadata-heading resource-attached-heading">
                <h6><?php echo escape($heading !== '' ? $heading : $lang['resourceid'] . ' ' . $ref); ?></h6>
                <a href="<?php echo escape($url); ?>" data-resource-navigation>
                    <i class="icon-eye" aria-hidden="true"></i>
                    <span><?php echo escape($lang['view']); ?></span>
                </a>
            </div>
            <?php if ($show_resourceid || $show_access_field || $show_contributed_by) { ?>
                <dl class="resource-details">
                    <?php if ($show_resourceid) { ?>
                        <div class="metadata-field">
                            <dt class="field-label"><?php echo escape($lang['resourceid']); ?></dt>
                            <dd class="field-text"><?php echo $ref; ?></dd>
                        </div>
                    <?php } ?>
                    <?php if ($show_access_field) { ?>
                        <div class="metadata-field">
                            <dt class="field-label"><?php echo escape($lang['access']); ?></dt>
                            <dd class="field-text"><?php echo escape($lang['access' . $access]); ?></dd>
                        </div>
                    <?php } ?>
                    <?php if ($show_contributed_by) { ?>
                        <div class="metadata-field">
                            <dt class="field-label"><?php echo escape($lang['contributedby']); ?></dt>
                            <dd class="field-text"><?php echo escape(get_user($item['created_by'])['fullname'] ?? ''); ?></dd>
                        </div>
                    <?php } ?>
                </dl>
            <?php } ?>
            <?php if ($fields !== []) { ?>
                <h6 class="resource-attached-metadata-heading"><?php echo escape($lang['metadata']); ?></h6>
                <?php render_metadata_tabs($fields, $item, $dependencies); ?>
            <?php } ?>
        </article>
        <?php
    };
    render_visible_resource_view_relations($results, $resource, $render);
    if ($found) {
        echo '</section>';
    }
}

/**
 * Show the related-search results as thumbnail links in the Relations tab.
 *
 * @param array $resource Authorised parent resource.
 * @return void Outputs the visible items or an empty state.
 */
function render_resource_view_relations(array $resource): void
{
    global $baseurl, $baseurl_short, $lang, $show_related_themes, $userref;

    $ref = (int) $resource['ref'];
    $search = '!related' . $ref;
    $results = do_search($search);
    $params = resource_view_context();
    unset($params['go']);
    $return_url = generateURL($baseurl . '/pages/view.php', $params, ['ref' => $ref, 'tab' => 'relations']);
    unset($params['restypes'], $params['archive'], $params['order_by'], $params['sort'], $params['curpos']);
    $params = array_replace($params, ['search' => $search, 'offset' => 0, 'tab' => 'info']);
    $external = isset($params['k']) && !internal_share_access();
    $can_search = !$external && checkperm('s');
    $by_extension = $GLOBALS['sort_relations_by_filetype'];
    $types = !$by_extension && $GLOBALS['sort_relations_by_restype']
        ? array_column(get_resource_types(), 'name', 'ref')
        : [];
    $groups = [];
    $total = 0;
    $collect = static function (
        array $item,
        int $access
    ) use (
        &$groups,
        &$total,
        $can_search,
        $external,
        $lang,
        $by_extension,
        $types
    ): void {
        ++$total;
        // The design previews two rows. Keep every visible card when there is no result-set link.
        if ($can_search && $total > 8) {
            return;
        }
        $ref = (int) $item['ref'];
        [$fields, $dependencies] = get_resource_view_metadata($ref, $external);
        $preview = get_resource_preview($item, ['thm', 'col'], $access, check_use_watermark('', $ref), 1, false);
        $title = resource_view_relation_title($fields, $dependencies, $ref, $access, metadata_heading: false);
        $group = $by_extension ? (string) $item['file_extension'] : ($types[$item['resource_type']] ?? '');
        $groups[$group][] = [
            'ref' => $ref,
            'title' => $title !== '' ? i18n_get_translated($title) : $lang['resourceid'] . ' ' . $ref,
            'preview' => $preview,
            'style' => $preview ? hook('resource_view_preview_image', 'view', [$item, true, $item]) : '',
        ];
    };
    render_visible_resource_view_relations(is_array($results) ? $results : [], $resource, $collect);
    ?>
    <section class="resource-content resource-related-resources">
        <div class="resource-content-heading">
            <h5 class="single-resource-section-heading">
                <?php echo escape($lang['relatedresources']); ?>
                <?php if ($external) { ?>
                    <a class="HelpLink" href="https://www.resourcespace.com/knowledge-base/user/related-resources"
                        target="_blank" rel="noreferrer" title="<?php echo escape($lang['help-tooltip']); ?>">
                        <i class="icon-circle-question-mark" aria-hidden="true"></i>
                    </a>
                <?php } else {
                    render_help_link('user/related-resources');
                } ?>
            </h5>
            <?php if (can_create_related_resource($resource)) { ?>
                <a class="resource-related-create" href="<?php echo escape(generateURL($baseurl_short . 'pages/edit.php', [
                    'ref' => -(int) $userref,
                    'relateto' => $ref,
                    'noupload' => 'true',
                    'recordonly' => 'true',
                    'collection_add' => 'false',
                    'redirecturl' => $return_url,
                ])); ?>" onclick="return ModalLoad(this, true);">
                    <i class="icon-plus" aria-hidden="true"></i>
                    <span><?php echo escape($lang['related_resource_create']); ?></span>
                </a>
            <?php } ?>
        </div>
        <?php if ($groups === []) { ?>
            <p><?php echo escape($lang['noresourcesfound']); ?></p>
        <?php } else { ?>
            <p><?php echo escape(str_replace('[count]', (string) $total, $lang['related-resources-total'])); ?></p>
            <?php foreach ($groups as $heading => $cards) { ?>
                <?php if ($heading !== '') { ?>
                    <h6><?php echo escape((string) $heading); ?></h6>
                <?php } ?>
                <ul class="resource-related-grid">
                    <?php foreach ($cards as $card) { ?>
                        <li>
                            <a href="<?php echo escape(generateURL(
                                $baseurl_short . 'pages/view.php',
                                $params,
                                ['ref' => $card['ref']]
                            )); ?>" data-resource-navigation>
                                <?php if ($card['preview']) { ?>
                                    <img src="<?php echo escape($card['preview']['url']); ?>" alt="" loading="lazy"<?php
                                        echo resource_view_preview_attributes($card['preview'], $card['style']);
                                    ?>>
                                <?php } else { ?>
                                    <i class="icon-file" aria-hidden="true"></i>
                                <?php } ?>
                                <span><?php echo escape($card['title']); ?></span>
                            </a>
                        </li>
                    <?php } ?>
                </ul>
            <?php } ?>
            <?php if ($can_search) { ?>
                <a class="resource-related-results" href="<?php echo escape(generateURL(
                    $baseurl_short . 'pages/search.php',
                    ['search' => $search, 'restypes' => '', 'archive' => 0]
                )); ?>">
                    <i class="icon-layout-grid" aria-hidden="true"></i>
                    <span><?php echo escape($lang['clicktoviewasresultset']); ?></span>
                </a>
            <?php } ?>
        <?php } ?>
    </section>
    <?php
    $collections = $show_related_themes && !$external ? get_themes_by_resource($ref) : [];
    if ($collections !== []) { ?>
        <section class="resource-content resource-content-panel resource-related-collections">
            <h5 class="single-resource-section-heading"><?php echo escape($lang['collectionsthemes']); ?></h5>
            <ul>
                <?php foreach ($collections as $collection) { ?>
                    <li>
                        <a href="<?php echo escape(generateURL(
                            $baseurl_short . 'pages/search.php',
                            ['search' => '!collection' . $collection['ref']]
                        )); ?>"><?php echo escape($collection['path']); ?></a>
                    </li>
                <?php } ?>
            </ul>
        </section>
    <?php }
}

/**
 * Render the Location section and its editor link inside the Info tab.
 *
 * @param array $resource Authorised resource record.
 * @param bool $editable Whether the caller may edit this resource.
 * @return void
 */
function render_resource_view_location(array $resource, bool $editable): void
{
    global $disable_geocoding, $hide_geolocation_panel, $lang;
    if ($disable_geocoding) {
        return;
    }

    $ref = (int) $resource['ref'];
    $editable = $editable && is_authenticated() && !is_anonymous_user() && !resource_file_readonly($ref);
    $coordinates = resource_view_location_coordinates($resource);
    $has_location = $coordinates !== [];
    if (!$has_location && !$editable) {
        return;
    }
    ?>
    <details
        class="resource-content resource-view-location"
        <?php echo $hide_geolocation_panel ? '' : 'open'; ?>
    >
        <summary class="single-resource-section-heading">
            <?php echo escape($lang['resource-view-location']); ?>
        </summary>
        <?php if ($has_location) { ?>
            <?php render_resource_location_map($resource, $coordinates); ?>
            <p><?php echo escape(round($coordinates[0], 6) . ', ' . round($coordinates[1], 6) . ' (WGS84)'); ?></p>
        <?php } ?>
        <?php if ($editable) { ?>
            <a href="<?php echo escape(resource_view_content_url($ref, 'geo_edit')); ?>"
                data-resource-content-link data-resource-content-transition="open">
                <i class="<?php echo $has_location ? 'icon-pencil' : 'icon-plus'; ?>" aria-hidden="true"></i>
                <span><?php echo escape($lang[$has_location ? 'location-edit' : 'location-add']); ?></span>
            </a>
        <?php } ?>
    </details>
    <?php
}

/**
 * Read a resource's saved WGS84 coordinates, including coordinates on either zero axis.
 *
 * @param array $resource Resource record.
 * @return list<float> Latitude and longitude, or an empty array when unlocated.
 */
function resource_view_location_coordinates(array $resource): array
{
    $lat = $resource['geo_lat'] ?? null;
    $lon = $resource['geo_long'] ?? null;
    return is_numeric($lat) && is_numeric($lon) && abs((float) $lat) <= 90 && abs((float) $lon) <= 180
        ? [(float) $lat, (float) $lon]
        : [];
}

/**
 * Render a Leaflet map container for the Info tab or the inline location editor.
 *
 * @param array $resource Authorised resource record.
 * @param list<float> $coordinates Saved coordinates, or an empty array for an unlocated resource.
 * @param bool $editing Whether to use the editor's map size and options.
 * @return void
 */
function render_resource_location_map(array $resource, array $coordinates, bool $editing = false): void
{
    global $baseurl_short, $lang, $geolocation_default_bounds, $mapedit_mapheight, $view_mapheight;
    global $map_default, $map_default_cache, $map_retina, $map_zoomslider, $map_zoomnavbar, $map_kml, $map_kml_file;
    global $MARKER_COLORS;

    $height = $editing ? (int) $mapedit_mapheight : (int) ($view_mapheight ?? 300);
    $bounds = array_map('floatval', explode(',', $geolocation_default_bounds));
    $zoom = $coordinates === [] ? ($bounds[2] ?? 2) : leaflet_map_zoom($resource['mapzoom'] ?? null, $resource);
    $resource_type = (int) $resource['resource_type'];
    $type = get_resource_types($resource_type)[0] ?? [];
    $colour = $MARKER_COLORS[$type['colour'] ?? -1] ?? $MARKER_COLORS[$resource_type % count($MARKER_COLORS)];
    $layers = get_resource_location_map_layers((int) $resource['ref'], $editing);
    $marker_title = $coordinates === [] ? ''
        : round($coordinates[0], 6) . ', ' . round($coordinates[1], 6) . ' (WGS84)';
    $kml_url = $editing && $map_kml && is_safe_basename($map_kml_file)
        ? $baseurl_short . 'filestore/system/' . rawurlencode($map_kml_file) : '';
    ?>
    <div
        class="resource-location-map"
        data-resource-location-map
        data-latitude="<?php echo escape((string) ($coordinates[0] ?? '')); ?>"
        data-longitude="<?php echo escape((string) ($coordinates[1] ?? '')); ?>"
        data-centre-x="<?php echo escape((string) ($bounds[0] ?? 0)); ?>"
        data-centre-y="<?php echo escape((string) ($bounds[1] ?? 0)); ?>"
        data-zoom="<?php echo (int) $zoom; ?>"
        data-provider="<?php echo escape($map_default); ?>"
        data-layers="<?php echo escape(json_encode($layers, JSON_INVALID_UTF8_SUBSTITUTE)); ?>"
        data-use-cache="<?php echo $map_default_cache ? '1' : '0'; ?>"
        data-retina="<?php echo $map_retina ? '1' : '0'; ?>"
        data-zoom-slider="<?php echo $map_zoomslider ? '1' : '0'; ?>"
        data-zoom-history="<?php echo $map_zoomnavbar && ($editing || $height >= 400) ? '1' : '0'; ?>"
        data-marker-colour="<?php echo escape(strtolower($colour)); ?>"
        data-marker-title="<?php echo escape($marker_title); ?>"
        data-kml-url="<?php echo escape($kml_url); ?>"
        style="height: <?php echo $height; ?>px;"
        aria-label="<?php echo escape($lang['resource-view-location']); ?>"
    ></div>
    <?php
}

/**
 * Render populated, permitted metadata tabs using the legacy view's visibility rules.
 *
 * Loads enabled view hooks and renders with their legacy page/resource context,
 * restoring that context afterwards. Updates global ref, access and display-condition
 * data for field renderers. Replacement hook HTML stays inside its metadata row.
 * Field rendering hooks may suppress fields or append HTML to the global extra buffer.
 *
 * Narrow fields share wrapping rows; full-width fields are direct children of their tab group.
 * Deferred field templates and warnings remain after the other fields in each tab.
 *
 * @param array $resource_data Permission-filtered fields eligible for rendering.
 * @param array $resource Resource data used for access checks and field rendering hooks.
 * @param array|null $dependency_fields Server-side display condition data; loaded here if omitted.
 * @return void Outputs tabs and rendered field HTML; empty panels are omitted.
 */
function render_metadata_tabs(array $resource_data, array $resource, ?array $dependency_fields = null): void
{
    global $ref, $access, $extra, $display_check_data, $lang, $baseurl_short;

    // AJAX info requests boot under 'info'; metadata retains the legacy view hooks.
    $saved = [];
    $context = ['pagename' => 'view', 'resource' => $resource];
    foreach ($context as $name => $value) {
        if (array_key_exists($name, $GLOBALS)) {
            $saved[$name] = $GLOBALS[$name];
        }
        $GLOBALS[$name] = $value;
    }
    try {
        foreach ($GLOBALS['plugins'] as $plugin) {
            register_plugin($plugin);
        }
        $ref = (int) $resource['ref'];
        $access = get_resource_access($resource);
        if ($dependency_fields === null) {
            $external = resource_view_is_external_share();
            $dependency_fields = get_resource_field_data($ref, false, false, null, $external) ?: [];
        }
        $display_check_data = $dependency_fields;
        $system_tabs = get_tab_name_options();
        $groups = [];
        $custom_fields = [];
        foreach ($resource_data as $index => $field) {
            if (
                $field['display_field'] != 1
                || trim((string) $field['value']) === '' || trim((string) $field['value']) === ','
                || !($access == 0 || ($access == 1 && !$field['hide_when_restricted']))
                || !check_display_condition($index, $field, $display_check_data, false, $ref, use_submitted_values: false)
            ) {
                continue;
            }
            $tab = (int) $field['tab'];
            $tab = $tab > 0 && isset($system_tabs[$tab]) ? $tab : 1;
            ob_start();
            try {
                $replaced = hook('renderfield', 'view', [$field, $resource]);
            } finally {
                $custom_html = ob_get_clean();
            }
            if ($replaced && trim($custom_html) === '') {
                continue;
            }
            $groups[$tab][$index] = $field;
            $custom_fields[$index] = ['html' => $custom_html, 'replaced' => (bool) $replaced];
        }
        // Formatting, translation, and plugins may suppress a field with a stored value.
        // Build each panel once so only tabs with actual rendered fields are included.
        $panels = [];
        foreach ($groups as $tab => $fields) {
            $extra = '';
            $rendered_fields = [];
            $deferred_fields = [];
            foreach ($fields as $index => $field) {
                ob_start();
                try {
                    echo $custom_fields[$index]['html'];
                    if (!$custom_fields[$index]['replaced']) {
                        display_field_data($field);
                    }
                } finally {
                    $html = ob_get_clean();
                }
                if (trim($html) !== '') {
                    $rendered_fields[] = ['field' => $field, 'html' => $html];
                }
                if (trim($extra) !== '') {
                    $deferred_fields[] = ['field' => $field, 'html' => $extra];
                }
                $extra = '';
            }
            ob_start();
            $row_open = false;
            foreach (array_merge($rendered_fields, $deferred_fields) as $rendered) {
                $full_width = (bool) $rendered['field']['full_width'];
                if ($full_width && $row_open) {
                    echo '</div>';
                    $row_open = false;
                } elseif (!$full_width && !$row_open) {
                    echo '<div class="metadata-row">';
                    $row_open = true;
                }
                ?>
                <div class="metadata" data-metadata-field="<?php echo (int) $rendered['field']['ref']; ?>">
                    <?php echo $rendered['html']; ?>
                </div>
                <?php
            }
            if ($row_open) {
                echo '</div>';
            }
            $html = ob_get_clean();
            if (trim($html) !== '') {
                $panels[$tab] = $html;
            }
        }
        $tabs = [];
        foreach ($system_tabs as $tab => $name) {
            if ($tab > 0 && isset($panels[$tab])) {
                $tabs['resource-metadata-' . $ref . '-' . $tab] = $name;
            }
        }
        // With no configured tabs, metadata still appears as a single panel.
        if ($tabs === [] && $panels !== []) {
            $panels = [1 => implode('', $panels)];
            $tabs['resource-metadata-' . $ref . '-1'] = $lang['metadata'];
        }
        $multiple = count($tabs) > 1;
        $selected = 'resource-metadata-' . $ref . '-' . (int) getval('metadata_tab', 0, true);
        if (!isset($tabs[$selected])) {
            $selected = (string) array_key_first($tabs);
        }
        $params = resource_view_context();
        unset($params['go'], $params['curpos']);
        $urls = [];
        foreach ($tabs as $panel => $name) {
            $tab = (int) substr($panel, strrpos($panel, '-') + 1);
            $urls[$panel] = generateURL($baseurl_short . 'pages/view.php', $params, [
                'ref' => $ref, 'tab' => 'info', 'metadata_tab' => $tab,
            ]);
        }
        ?>
        <div class="metadata-tab-module">
        <?php
        render_segmented_control($tabs, $lang['metadata'], $selected, $urls);
        foreach ($tabs as $panel => $name) {
            $tab = (int) substr($panel, strrpos($panel, '-') + 1);
            ?>
            <div
                id="<?php echo escape($panel); ?>"
                class="resource-metadata-panel metadata-groups"
                data-segmented-panel
                <?php if ($multiple) { ?>
                    role="tabpanel"
                    aria-labelledby="<?php echo escape($panel . '-tab'); ?>"
                    tabindex="0"
                <?php } ?>
                <?php echo $panel === $selected ? '' : 'hidden'; ?>
            >
                <?php echo $panels[$tab]; ?>
            </div>
            <?php
        }
        ?>
        </div>
        <?php
    } finally {
        foreach ($context as $name => $value) {
            if (array_key_exists($name, $saved)) {
                $GLOBALS[$name] = $saved[$name];
            } else {
                unset($GLOBALS[$name]);
            }
        }
    }
}

/**
 * Group editable metadata fields according to tabs_on_edit, preserving field indexes.
 *
 * Uses the current resource and user globals for edit visibility and plugin hooks.
 * With tabs disabled, all fields share one group in their original order.
 * Invalid or unassigned tabs fall back to the default tab; empty tabs are omitted.
 *
 * @param array $fields Resource field data from get_resource_field_data().
 * @param bool|null $show_tabs Whether to group by tab; null uses tabs_on_edit.
 * @return array Tab references mapped to editable fields keyed by original index.
 */
function resource_view_edit_field_groups(array $fields, ?bool $show_tabs = null): array
{
    global $tabs_on_edit;

    $show_tabs ??= (bool) $tabs_on_edit;
    $tabs = $show_tabs ? get_tab_name_options() : [];
    $groups = [];
    foreach ($fields as $index => $field) {
        if (!is_field_displayed($field)) {
            continue;
        }
        $tab = (int) $field['tab'];
        $tab = $tab > 0 && isset($tabs[$tab]) ? $tab : 1;
        $groups[$tab][$index] = $field;
    }
    $ordered = [];
    foreach ($tabs as $tab => $name) {
        if ($tab > 0 && isset($groups[$tab])) {
            $ordered[$tab] = $groups[$tab];
            unset($groups[$tab]);
        }
    }
    return $ordered + $groups;
}

/**
 * Validate a resource tab name against the tabs that may be selected by a URL.
 *
 * @param string $tab Requested tab name.
 * @return string The supported tab name, or 'info' if the name is unsupported.
 */
function resource_view_tab(string $tab): string
{
    return in_array($tab, get_resource_view_tabs(), true) ? $tab : 'info';
}

/**
 * Apply the destination's additional access rules after resolving the resource.
 * In hooks/all.php, plugins may append a callable to $checks[$tab][] in resource_view_tab_access_checks.
 * Each callable receives the resource and must return true to permit the page.
 * External shares can only open Info and Files, subject to the same additional checks.
 *
 * @param string $tab Registered destination name.
 * @param array $resource Resource being viewed.
 * @return bool Whether the current viewer passes the tab-specific checks.
 */
function resource_view_can_view_tab(string $tab, array $resource): bool
{
    if (resource_view_is_external_share() && !in_array($tab, ['info', 'files'], true)) {
        return false;
    }

    $core_checks = [
        'workflow' => 'resource_view_can_use_workflow',
        'analytics' => static fn(): bool => $GLOBALS['download_summary'],
        'log' => static fn(array $resource): bool => is_authenticated() && (
            checkperm('v') || (trim(getval('filter_by_type', '')) === LOG_CODE_DOWNLOADED
                && in_array(get_resource_access($resource), [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true))
        ),
    ];
    if (isset($core_checks[$tab]) && !$core_checks[$tab]($resource)) {
        return false;
    }

    $checks = [];
    hook('resource_view_tab_access_checks', 'all', [&$checks]);
    $rules = $checks[$tab] ?? [];
    if (!is_array($rules)) {
        return false;
    }
    foreach ($rules as $can_view) {
        if (!is_callable($can_view) || $can_view($resource) !== true) {
            return false;
        }
    }
    return true;
}

/**
 * Get resource content tabs, including tabs registered by enabled plugins.
 *
 * Plugins append core page names through resource_view_tabs. Duplicate names
 * are removed; names must identify an existing resource-content PHP page.
 *
 * @param array|null $resource Resource to display; null registers valid routes without visibility filtering.
 * @return array List of valid and, when a resource is supplied, visible tab names in display order.
 */
function get_resource_view_tabs(?array $resource = null): array
{
    $tabs = ['info', 'files', 'workflow', 'relations', 'log'];
    hook('resource_view_tabs', 'view', [&$tabs, $resource]);
    $tabs[] = 'analytics';
    return array_values(array_unique(array_filter($tabs, static function ($name) use ($resource): bool {
        return is_string($name) && preg_match('/^[a-z][a-z0-9-]*$/D', $name)
            && is_file(__DIR__ . '/../pages/view/' . $name . '.php')
            && ($resource === null || resource_view_can_view_tab($name, $resource));
    })));
}

/**
 * Resolve resource data for an authenticated resource-content request.
 *
 * The caller must authenticate or validate its external share key first. Applies
 * type configuration and sets the access/share globals used by shared renderers.
 *
 * @param int $ref Requested resource reference.
 * @param string|null $tab Tab destination to authorise, when loading a tab page.
 * @return array Authorised resource data; exits with 404 or 403 when unavailable.
 */
function get_resource_view_resource(int $ref, ?string $tab = null): array
{
    global $lang, $access, $k, $internal_share_access;

    $resource = $ref > 0 ? get_resource_data($ref) : false;
    if ($resource === false) {
        http_response_code(404);
        exit(escape($lang['resourcenotfound']));
    }
    resource_type_config_override($resource['resource_type']);
    $k = getval('k', '');
    $internal_share_access = internal_share_access();
    $access = get_resource_access($resource);
    if ($access == RESOURCE_ACCESS_CONFIDENTIAL || ($tab !== null && !resource_view_can_view_tab($tab, $resource))) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    return $resource;
}

/**
 * Build the return link and hidden navigation fields for a Rights plugin form.
 *
 * A direct GET for a Rights create link opens the resource view. Its AJAX request returns the editor fragment.
 *
 * @param int $ref Resource being viewed, or zero when opened from administration.
 * @param string $segment Rights segment registered by the plugin.
 * @param string $list_url Standalone management list for this plugin.
 * @return array Form display mode, navigation fields and return URL.
 */
function resource_rights_form_context(int $ref, string $segment, string $list_url): array
{
    global $baseurl_short;

    $params = resource_view_context();
    unset($params['go']);
    $params['collection'] = getval('collection', '');
    if ($ref <= 0) {
        return [false, $params, generateURL($list_url, $params)];
    }

    $panel = ($_SERVER['HTTP_X_RESOURCE_CONTENT'] ?? '') === '1';
    if (
        !$panel && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
        && getval('rights_create', '') === '1' && getval('ref', '') === 'new'
        && getval('rights_panel', '') === $segment
    ) {
        require_resource_view($ref, 'rights');
        // A modal content request returns here. A full-page request has already redirected.
        $panel = true;
    }
    $url = $baseurl_short . ($panel ? 'pages/view/rights.php' : 'pages/view.php');
    return [$panel, $params, generateURL($url, $params, ['ref' => $ref, 'tab' => 'rights', 'rights_panel' => $segment])];
}

/**
 * Render the plugin date input with labelled date parts when opened in the resource view.
 *
 * @param string $name Existing ISO date field submitted to the plugin.
 * @param string $label Translated field name.
 * @param string $value Existing ISO date or an empty string.
 * @param bool $in_panel Use the overlay layout and calendar controls.
 * @return void
 */
function render_resource_rights_date(string $name, string $label, string $value, bool $in_panel): void
{
    global $lang, $minyear;
    $expiry = $name === 'expires';
    [$year, $month, $day] = array_pad(explode('-', $value), 3, '');
    ?>
    <div class="field-input<?php if ($in_panel) { ?> resource-rights-date<?php } ?>">
        <?php if ($in_panel) { ?>
        <fieldset data-resource-date-parts="<?php echo escape($name); ?>"
            data-invalid-date="<?php echo escape($lang['invalid_date_generic']); ?>"
            <?php if ($expiry && $value === '') { ?>disabled<?php } ?>>
            <legend><?php echo escape($label); ?></legend>
            <div class="resource-date-parts">
                <?php foreach (['d' => ['day', $day], 'm' => ['month', $month], 'y' => ['year', $year]] as $part => [$key, $text]) { ?>
                    <label class="resource-date-part<?php if ($part === 'y') { ?> resource-date-year<?php } ?>">
                        <?php echo escape($lang[$key]); ?>
                        <input type="text" inputmode="numeric" maxlength="<?php echo $part === 'y' ? 4 : 2; ?>"
                            id="<?php echo escape($name . '-' . $part); ?>" value="<?php echo escape($text); ?>">
                    </label>
                <?php } ?>
                <div class="resource-date-calendar">
                    <button type="button" class="resource-date-calendar-button">
                        <i class="icon-calendar" aria-hidden="true"></i><?php echo escape($lang['show_calendar']); ?>
                    </button>
        <?php } else { ?>
            <label for="<?php echo escape($name); ?>"><?php echo escape($label); ?></label>
        <?php } ?>
        <input type="date" id="<?php echo escape($name); ?>" name="<?php echo escape($name); ?>"
            value="<?php echo escape($value); ?>"
            <?php if ($in_panel) { ?>class="resource-date-picker" tabindex="-1" aria-label="<?php echo escape($label); ?>"<?php } ?>
            <?php if ($expiry) { ?>
                min="<?php echo escape($minyear . '-01-01'); ?>" max="<?php echo (int) date('Y') + 30; ?>-12-31"
                <?php if (!$in_panel && $value === '') { ?>disabled<?php } ?>
            <?php } ?>>
        <?php if ($in_panel) { ?>
                </div>
            </div>
        </fieldset>
        <?php } ?>
        <?php if ($expiry) { ?>
            <label class="resource-form-choice">
                <input type="checkbox" class="form-checkbox" name="no_expiry_date" value="yes"
                    <?php if (!$in_panel) { ?>onchange="this.form.elements.expires.disabled = this.checked;"<?php } ?>
                    <?php if ($value === '') { ?>checked<?php } ?>>
                <?php echo escape($lang['no_expiry_date']); ?>
            </label>
        <?php } ?>
    </div>
    <?php
}

/**
 * Render the controls for a fully loaded, permission-filtered Rights table.
 *
 * @return void
 */
function render_resource_rights_table_controls(): void
{
    global $lang;
    ?>
    <div class="table-actions" data-rights-controls hidden>
        <div class="count">
            <?php echo escape($lang['show']); ?>:
            <?php foreach ([15, 30, 60, 0] as $size) { ?>
                <button type="button" data-rights-size="<?php echo $size; ?>">
                    <?php echo $size ?: escape($lang['all']); ?>
                </button>
            <?php } ?>
        </div>
        <div class="table-action-controls">
            <button type="button" class="table-action-button" data-rights-display-all>
                <?php echo escape($lang['displayall']); ?>
            </button>
            <details class="resource-log-columns">
                <summary class="table-action-button">
                    <span><?php echo escape($lang['select_columns']); ?>
                        <i class="icon-chevron-down" aria-hidden="true"></i>
                    </span>
                </summary>
                <div class="resource-log-columns-menu"></div>
            </details>
        </div>
        <div class="table-action-controls" data-rights-pager hidden>
            <button type="button" class="table-action-button" data-step="-1">
                <?php echo escape($lang['previous']); ?>
            </button>
            <span aria-live="polite"></span>
            <button type="button" class="table-action-button" data-step="1">
                <?php echo escape($lang['next']); ?>
            </button>
        </div>
    </div>
    <?php
}

/**
 * Render enabled rights plugins using the shared segmented-control component.
 *
 * Rights plugins register translated labels and render callbacks through
 * resource_view_rights_panels. Optional numeric order defaults to zero. Equal
 * values retain registration order. Each callback retains its own access checks.
 * Temporarily supplies the same resource/edit/share context as the legacy view.
 *
 * @param array $resource Authorised resource data.
 * @return void Outputs permitted plugin content or a 403 message when none is available.
 */
function render_resource_view_rights(array $resource): void
{
    global $lang;

    $key = getval('k', '');
    $context = [
        'ref' => (int) $resource['ref'],
        'resource' => $resource,
        'access' => get_resource_access($resource),
        'edit_access' => ($key === '' || internal_share_access())
            && get_edit_access($resource['ref'], $resource['archive'], $resource),
        'k' => $key,
        'pagename' => 'rights',
    ];
    $saved = [];
    foreach ($context as $name => $value) {
        if (array_key_exists($name, $GLOBALS)) {
            $saved[$name] = $GLOBALS[$name];
        }
        $GLOBALS[$name] = $value;
    }
    $content = $tabs = $urls = [];
    $params = resource_view_context();
    unset($params['go'], $params['curpos']);
    try {
        foreach ($GLOBALS['plugins'] as $plugin) {
            register_plugin($plugin);
        }
        $panels = [];
        hook('resource_view_rights_panels', 'rights', [&$panels, $resource]);
        uasort($panels, static fn($a, $b): int => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
        foreach ($panels as $name => $panel) {
            if (
                !is_string($name) || !preg_match('/^[a-z][a-z0-9-]*$/D', $name)
                || !isset($panel['label'], $panel['render']) || !is_callable($panel['render'])
            ) {
                continue;
            }
            ob_start();
            try {
                $panel['render']();
            } finally {
                $html = ob_get_clean();
            }
            if (trim($html) !== '') {
                $id = 'resource-rights-' . (int) $resource['ref'] . '-' . $name;
                $tabs[$id] = $panel['label'];
                $content[$id] = $html;
                $urls[$id] = generateURL(
                    $GLOBALS['baseurl_short'] . 'pages/view/rights.php',
                    $params,
                    ['ref' => (int) $resource['ref'], 'rights_panel' => $name]
                );
            }
        }
    } finally {
        foreach ($context as $name => $value) {
            if (array_key_exists($name, $saved)) {
                $GLOBALS[$name] = $saved[$name];
            } else {
                unset($GLOBALS[$name]);
            }
        }
    }
    if ($tabs === []) {
        http_response_code(403);
        echo escape($lang['error-permissiondenied']);
        return;
    }
    $selected = 'resource-rights-' . (int) $resource['ref'] . '-'
        . getval('rights_panel', '', false, 'is_string');
    if (!isset($tabs[$selected])) {
        $selected = (string) array_key_first($tabs);
    }
    ?>
    <section class="resource-content resource-rights">
        <?php render_segmented_control($tabs, $lang['rights'], $selected, $urls); ?>
        <?php foreach ($content as $id => $html) { ?>
            <div id="<?php echo escape($id); ?>" data-segmented-panel
                <?php if (count($tabs) > 1) { ?>
                    role="tabpanel" aria-labelledby="<?php echo escape($id . '-tab'); ?>" tabindex="0"
                <?php } ?>
                <?php echo $id === $selected ? '' : 'hidden'; ?>
            >
                <?php echo $html; ?>
            </div>
        <?php } ?>
    </section>
    <?php
}

/**
 * Read resource navigation parameters from the request, optionally using a name prefix.
 *
 * Only non-empty scalar values from the supported parameter names are retained.
 * Featured collection navigation is retained only for the explicit value '1'.
 * Returned keys omit the prefix so resource navigation can be kept separate from
 * the landing page's own search parameters.
 *
 * @param string $prefix Prefix applied to request parameter names, such as 'open_resource_'.
 * @return array<string, string> Resource navigation parameters with unprefixed keys.
 */
function resource_view_context(string $prefix = ''): array
{
    $params = [];
    $names = [
        'search', 'restypes', 'archive', 'order_by', 'sort', 'offset', 'k',
        'go', 'curpos', 'per_page', 'metadata_tab', 'rights_panel', 'filter_by_type', 'filter_by_usageoption',
    ];
    foreach ($names as $name) {
        $value = getval($prefix . $name, '');
        if (is_scalar($value) && (string) $value !== '') {
            $params[$name] = (string) $value;
        }
    }
    if (getval($prefix . 'featured_navigation', '') === '1') {
        $params['featured_navigation'] = '1';
    }
    return $params;
}

/**
 * Validate a resource content subpage that can be opened by a direct link.
 *
 * @param string $page Requested content subpage name without its file extension.
 * @return string Allowed subpage name, or an empty string when unsupported.
 */
function resource_view_content_page(string $page): string
{
    return in_array($page, ['alternative_files', 'alternative_file', 'alternative_upload', 'edit', 'geo_edit'], true) ? $page : '';
}

/**
 * Build a content subpage URL using the current resource and request navigation context.
 *
 * @param int $resource Resource reference to open in the content area.
 * @param string $page Content subpage name, validated against the supported subpages.
 * @param int $alternative Alternative reference used by the alternative-file editor.
 * @return string Encoded URL, or an empty string for an unsupported subpage.
 */
function resource_view_content_url(int $resource, string $page, int $alternative = 0): string
{
    global $baseurl_short;
    $page = resource_view_content_page($page);
    if ($page === '') {
        return '';
    }
    $params = resource_view_context();
    unset($params['go'], $params['curpos']);
    $params['ref'] = $resource;
    if ($page === 'alternative_file') {
        $params['resource'] = $resource;
        $params['ref'] = $alternative;
    } elseif ($page === 'alternative_upload') {
        $params['alternative'] = $resource;
    }
    return generateURL($baseurl_short . 'pages/view/' . $page . '.php', $params);
}

/**
 * @return bool Whether the caller requested the view fragment.
 */
function resource_view_is_modal_request(): bool
{
    return ($_SERVER['HTTP_X_MODAL_REQUEST'] ?? '') === '1'
        || (getval('ajax', '') === 'true' && getval('modal', '') === 'true');
}

/**
 * Redirect a full-page resource request to a landing page that opens the resource view.
 *
 * Modal requests return without redirecting. Other requests preserve navigation
 * context and the requested tab and overlay state in the landing page URL.
 *
 * @param int $ref Reference of the resource to open.
 * @param string $tab Tab to open; unsupported names fall back to 'info'.
 * @param bool $share Whether to open the share overlay with the resource view.
 * @param bool $comments Whether to open the comments overlay with the resource view.
 * @param string $content_page Optional subpage to open in the resource content area.
 * @param int $alternative Alternative file reference when opening its edit page.
 * @return void
 */
function require_resource_view(
    int $ref,
    string $tab = 'info',
    bool $share = false,
    bool $comments = false,
    string $content_page = '',
    int $alternative = 0
): void
{
    global $use_theme_as_home, $use_recent_as_home, $recent_search_quantity;
    if (resource_view_is_modal_request()) {
        return;
    }

    $resource_context = resource_view_context();
    if (isset($resource_context['k']) && !str_starts_with($resource_context['search'] ?? '', '!collection')) {
        // A shared tab must open on the resource, since home requires a login.
        redirect(generateURL('pages/view.php', $resource_context, [
            'ref' => $ref,
            'tab' => resource_view_tab($tab),
            'content_page' => resource_view_content_page($content_page),
            'alternative_ref' => $alternative,
        ]));
    }

    $topurl = 'pages/home.php';
    $params = ['login' => 'true'];
    if ($use_theme_as_home) {
        $topurl = 'pages/collections_featured.php';
        $params = [];
    }
    if ($use_recent_as_home) {
        $topurl = 'pages/search.php';
        $params = ['search' => '!last' . $recent_search_quantity];
    }
    if (isset($resource_context['search'])) {
        $topurl = 'pages/search.php';
        $params = $resource_context;
        unset($params['go'], $params['curpos']);
    }
    foreach ($resource_context as $name => $value) {
        $params['open_resource_' . $name] = $value;
    }
    if ($tab === 'rights' && getval('rights_create', '') === '1') {
        $params['open_rights_create'] = '1';
    }
    $content_page = resource_view_content_page($content_page);
    if ($content_page !== '') {
        $tab = in_array($content_page, ['edit', 'geo_edit'], true) ? 'info' : 'files';
        $params['open_content_page'] = $content_page;
        $params['open_alternative_ref'] = max(0, $alternative);
    }
    redirect(generateURL($topurl, $params, [
        'open_resource' => $ref,
        'open_tab' => resource_view_tab($tab),
        'open_share' => $share ? '1' : '0',
        'open_comments' => $comments ? '1' : '0',
    ]));
}

/**
 * Output a visible loading layout and queue the requested resource view for AJAX loading.
 *
 * Call immediately after the opening body tag to cover the landing page before it paints.
 * The client starts the queued request once the document and view overlay container are ready.
 * Outputs nothing unless the request contains a positive open_resource reference.
 *
 * @return void
 */
function render_resource_view_onload(): void
{
    global $lang;
    // Check presence through getval without treating malformed arrays as absent.
    if (getval('open_resource', null, false, static fn($value): bool => true) === null) {
        return;
    }
    $ref = (int) getval('open_resource', 0, false, 'is_positive_int_loose');
    if ($ref <= 0) {
        http_response_code(404);
        exit(escape($lang['resourcenotfound']));
    }
    $params = resource_view_context('open_resource_');
    $params['ref'] = $ref;
    $params['tab'] = resource_view_tab(getval('open_tab', 'info'));
    if ($params['tab'] === 'rights' && getval('open_rights_create', '') === '1') {
        $params['rights_create'] = '1';
    }
    $params['share'] = getval('open_share', '') === '1' ? '1' : '0';
    $params['comments'] = getval('open_comments', '') === '1' ? '1' : '0';
    $content_page = resource_view_content_page(getval('open_content_page', ''));
    if ($content_page !== '') {
        $params['tab'] = in_array($content_page, ['edit', 'geo_edit'], true) ? 'info' : 'files';
        $params['content_page'] = $content_page;
        $params['alternative_ref'] = $content_page === 'alternative_file'
            ? (int) getval('open_alternative_ref', 0, false, 'is_positive_int_loose') : 0;
        if ($content_page === 'alternative_file' && $params['alternative_ref'] <= 0) {
            http_response_code(404);
            exit(escape($lang['resourcenotfound']));
        }
    }
    render_resource_view_loading($params);
}

/**
 * Render the loading placeholder with the parameters for the authorised view request.
 *
 * @param array $params Resource reference, tab and permitted navigation context.
 * @param bool $standalone Keep Escape from closing a shared landing page while it loads.
 * @return void
 */
function render_resource_view_loading(array $params, bool $standalone = false): void
{
    global $baseurl_short, $lang;
    ?>
    <div
        class="resource-view-loading"
        data-open-resource-url="<?php echo escape($baseurl_short . 'pages/view.php'); ?>"
        data-open-resource-params="<?php echo escape(json_encode($params)); ?>"
    >
        <div
            class="single-resource"
            data-view-initialized="1"
            aria-busy="true"
            aria-label="<?php echo escape($lang['loading']); ?>"
        >
            <div class="single-resource-header"<?php echo $standalone ? ' data-resource-standalone' : ''; ?>></div>
            <div class="single-resource-body">
                <div class="tab-row"></div>
                <div class="preview-content-container">
                    <div class="single-resource-preview"></div>
                    <div class="single-resource-content"></div>
                </div>
            </div>
        </div>
    </div>
    <?php
}

#endregion

/**
 * Render a permitted alternative thumbnail, or a file icon when no preview exists.
 *
 * @param int $ref Resource reference used for access checks and preview paths.
 * @param array $file Alternative data including reference, name, creation date and preview extension.
 * @return void Outputs an escaped image element or a decorative file icon.
 */
function render_alternative_file_thumbnail(int $ref, array $file): void
{
    global $alternative_file_previews;
    $resource = get_resource_data($ref);
    $resource['preview_extension'] = $file['preview_extension'] ?? 'jpg';
    $resource['file_modified'] = $file['creation_date'];
    $preview = $alternative_file_previews
        ? get_resource_preview($resource, ['col', 'thm'], -1, check_use_watermark(), 1, false, (int) $file['ref'])
        : false;
    if ($preview) {
        echo '<img class="resource-content-thumbnail" src="' . escape($preview['url'])
            . '" alt="' . escape($file['name']) . '">';
    } else {
        echo '<span class="resource-content-thumbnail resource-content-placeholder icon-file"'
            . ' aria-hidden="true"></span>';
    }
}

/**
 * Render the return link for a download form displayed inside the Files tab.
 *
 * @param int $ref Resource being downloaded.
 * @return void
 */
function render_resource_files_back_link(int $ref): void
{
    global $baseurl_short, $lang;
    ?>
    <p>
        <a href="<?php echo escape(generateURL($baseurl_short . 'pages/view/files.php', resource_view_context(), ['ref' => $ref])); ?>"
            data-resource-content-link data-resource-content-transition="close" data-resource-files-back>
            <i class="icon-arrow-left" aria-hidden="true"></i>
            <?php echo escape($lang['backtofilesoverview']); ?>
        </a>
    </p>
    <?php
}

/**
 * Render quick downloads for existing standard sizes, largest permitted first.
 * Called inside the Files hook context. Custom button replacements belong on Files.
 *
 * @param array $resource Authorised resource with its type configuration applied.
 * @return void Outputs nothing when none of the files are downloadable.
 */
function render_resource_header_download(array $resource): void
{
    global $lang, $download_usage;

    $ref = (int) $resource['ref'];
    $labels = [
        '' => $lang['collection_download_original'],
        'hpr' => $lang['download_size_large'],
        'lpr' => $lang['download_size_medium'],
        'scr' => $lang['download_size_small'],
    ];
    $sizes = array_column(get_image_sizes($ref, false, $resource['file_extension']), null, 'id');
    $downloads = [];
    foreach (array_intersect_key($labels, $sizes) as $id => $label) {
        if (!resource_download_allowed($ref, $id, $resource['resource_type'])) {
            continue;
        }

        // A plugin can replace a download with arbitrary table cells or suppress it altogether.
        $GLOBALS['size_info_array'] = $sizes[$id];
        ob_start();
        try {
            if (hook('downloadbuttonreplace')) {
                continue;
            }
            ob_clean();
            render_download_link_attributes($ref, $sizes[$id]);
            $attributes = trim(ob_get_contents());
            if ($attributes !== '') {
                $downloads[$id] = [$label, $sizes[$id], $attributes];
            }
        } finally {
            ob_end_clean();
        }
    }
    if (!$downloads) {
        return;
    }

    $primary = array_key_first($downloads);
    $action = $lang['download_header_' . ($primary === '' ? 'original' : $primary)];
    ?>
    <div class="resource-header-download">
        <button type="button" class="icon-download" data-resource-download
            title="<?php echo escape($action); ?>" aria-label="<?php echo escape($action); ?>"></button>
        <button type="button" class="icon-chevron-down" data-resource-download-toggle
            popovertarget="resource-download-menu" aria-expanded="false"
            title="<?php echo escape($lang['download_options']); ?>"
            aria-label="<?php echo escape($lang['download_options']); ?>"></button>
        <div id="resource-download-menu" data-resource-download-menu popover="auto"
            <?php echo $download_usage ? 'data-resource-usage-downloads' : ''; ?>>
            <?php foreach ($downloads as $id => [$label, $size, $attributes]) { ?>
                <a data-download-size="<?php echo escape($id); ?>" <?php echo $attributes; ?>>
                    <span><?php echo escape($label); ?></span>
                    <span class="resource-download-detail">
                        <?php echo escape(strtoupper($size['extension'])); ?>
                        &middot; <?php echo strip_tags_and_attributes($size['filesize']); ?>
                        <?php if ((int) $size['width'] > 0 && (int) $size['height'] > 0) { ?>
                            &middot; <?php echo (int) $size['width']; ?> &times; <?php echo (int) $size['height']; ?>
                            <?php echo escape($lang['px']); ?>
                        <?php } ?>
                    </span>
                </a>
            <?php } ?>
            <hr>
            <a data-resource-download-files href="<?php echo escape(resource_view_tab_url('files', $resource)); ?>">
                <?php echo escape($lang['all_files_and_alternatives']); ?>
            </a>
        </div>
    </div>
    <?php
}

/**
 * Render the eye for an authorised download row. Images use the existing preview modal.
 *
 * @param array $resource Authorised resource.
 * @param array $size Stored size or alternative with its download extension.
 * @return void Outputs nothing for unavailable or unsupported files.
 */
function render_resource_file_view(array $resource, array $size): void
{
    global $lang, $baseurl_short, $urlparams;

    $id = $size['id'];
    $params = ['size' => $id];
    if ($id !== '') {
        // Generated JPEGs have a separate Show preview setting for each size.
        if (!$size['allow_preview'] || !is_file($size['path'])) {
            return;
        }
        $mime = 'image/jpeg';
    } else {
        $extension = strtolower($size['extension']);
        $mime = get_mime_types_by_extension($extension)[0] ?? '';
        if ($mime === '' || is_banned_extension($extension) || in_array($extension, SVG_EXTENSIONS, true)) {
            return;
        }
        if (isset($size['alternative'])) {
            $params['alternative'] = $size['alternative'];
        }
        if (!allow_in_browser($size['path'], $mime)) {
            return;
        }
    }

    // Without a usable preview, open the authorised original through the same download forms as a PDF.
    $modal = $id !== '' || (str_starts_with($mime, 'image/') && get_resource_preview(
        $resource,
        ['scr', 'pre'],
        try_pulled_resource: false,
        alt: (int) ($size['alternative'] ?? -1),
        document_view: true
    ));
    $label = $modal ? $lang['preview'] : $lang['view_in_browser_new_tab'];
    ?>
    <a class="resource-content-button icon-eye"
        title="<?php echo escape($label); ?>"
        aria-label="<?php echo escape($label); ?>"
        <?php if ($modal) { ?>
            href="<?php echo escape(generateURL($baseurl_short . 'pages/preview.php', $urlparams, $params)); ?>"
            onclick="return ModalLoad(this, true);"
        <?php } else {
            if (str_starts_with($mime, 'audio/') || str_starts_with($mime, 'video/')) { ?>
                data-view-media="<?php echo escape($mime); ?>"
            <?php }
            render_download_link_attributes((int) $resource['ref'], $size, true);
        } ?>
    ></a>
    <?php
}

/**
 * Render a hosted preview in place of local files, with the permitted request action.
 *
 * @param string $title Translated online preview label.
 * @param string $provider Display name of the video service.
 * @return void
 */
function render_resource_view_online_preview(string $title, string $provider): void
{
    global $baseurl_short, $lang, $urlparams, $prevent_external_requests;
    ?>
    <section class="resource-content resource-content-overview">
        <h5 class="single-resource-section-heading"><?php echo escape($lang['downloads']); ?></h5>
        <div class="resource-content-row">
            <div class="resource-content-details">
                <h3><?php echo escape($title); ?></h3>
                <p><?php echo escape($provider); ?></p>
            </div>
            <?php if (checkperm('q') && (!$prevent_external_requests || !resource_view_is_external_share())) { ?>
                <div class="resource-content-actions">
                    <a class="resource-content-button resource-content-request"
                        href="<?php echo escape(generateURL(
                            $baseurl_short . 'pages/resource_request.php',
                            $urlparams
                        )); ?>"
                        onclick="return ModalLoad(this, true);">
                        <?php echo escape($lang['action-request']); ?>
                    </a>
                </div>
            <?php } ?>
        </div>
    </section>
    <?php
}

/**
 * Render the authorised resource's downloads with the legacy view hook context.
 *
 * @param array $resource Authorised resource data after resource-type configuration.
 * @param bool $header_only Render only the header's quick downloads.
 * @return void Outputs the requested controls and restores temporary globals even on failure.
 */
function render_resource_view_files(array $resource, bool $header_only = false): void
{
    global $baseurl_short, $lang, $userref, $terms_download, $save_as, $download_usage;
    global $alt_files_visible_when_restricted, $alt_types_organize, $alt_types;

    $ref = (int) $resource['ref'];
    $k = getval('k', '');
    $access = get_resource_access($resource);
    $internal_share_access = internal_share_access();
    $urlparams = resource_view_context();
    unset($urlparams['go'], $urlparams['curpos']);
    $urlparams['ref'] = $ref;
    // The legacy view supplies this per-resource value to download hooks.
    $extension = strtolower((string) $resource['file_extension']);
    $download_multisize = !$GLOBALS['non_image_types_generate_preview_only']
        || !in_array($extension, config_merge_non_image_types(), true);
    if (get_resource_view_preview_type($resource) === 'video') {
        $download_multisize = $extension === 'gif';
    }

    $view_context = [
        'download_multisize' => $download_multisize,
        'pagename' => 'view', 'ref' => $ref, 'resource' => $resource,
        'access' => $access, 'k' => $k, 'urlparams' => $urlparams,
        'internal_share_access' => $internal_share_access,
        'altfiles' => [], 'n' => 0, 'alt_access' => false, 'size_info_array' => null,
        'edit_access' => ($k === '' || $internal_share_access)
            && get_edit_access($ref, $resource['archive'], $resource),
    ];
    foreach (['search', 'offset', 'order_by', 'sort', 'archive'] as $name) {
        $view_context[$name] = $urlparams[$name] ?? $GLOBALS[$name] ?? '';
    }
    $saved = [];
    foreach ($view_context as $name => $value) {
        if (array_key_exists($name, $GLOBALS)) {
            $saved[$name] = $GLOBALS[$name];
        }
        $GLOBALS[$name] = $value;
    }
    try {
        foreach ($GLOBALS['plugins'] as $plugin) {
            register_plugin($plugin);
        }
        // A replacement owns the Files tab. Keep its markup out of the header and omit quick downloads.
        ob_start();
        try {
            $replaced = hook('replacedownloadoptions', 'view');
        } finally {
            $replacement = ob_get_clean();
        }
        if (!$header_only) {
            echo $replacement;
        }
        if ($replaced) {
            return;
        }
        if ($header_only) {
            render_resource_header_download($resource);
            return;
        }
        $can_manage = ($k === '' || $internal_share_access)
            && get_edit_access($ref, $resource['archive'], $resource)
            && !checkperm('A')
            && !resource_file_readonly($ref)
            && (empty($resource['lock_user']) || $resource['lock_user'] == $userref);
        ?>
        <section class="resource-content resource-content-overview"<?php if ($download_usage) { ?> data-resource-usage-downloads<?php } ?>>
            <h5 class="single-resource-section-heading"><?php echo escape($lang['downloads']); ?></h5>
            <div class="resource-content-items">
            <?php
            $size_picker = hook('modifycheckifexists', 'view', [$resource]);
            $sizes = get_image_sizes($ref, false, $resource['file_extension'], !$size_picker);
            foreach ($sizes as $size) {
                if ($size_picker && $size['id'] !== '') {
                    continue;
                }
                $allowed = resource_download_allowed($ref, $size['id'], $resource['resource_type']);
                if (!$allowed && !checkperm('q')) {
                    continue;
                }
                $name = $size['original']
                    ? str_replace_formatted_placeholder('%extension', $size['extension'], $lang['originalfileoftype'])
                    : $size['name'];
                ?>
                <div class="resource-content-row">
                    <div class="resource-content-details">
                        <h3><?php echo escape($name); ?></h3>
                        <div class="resource-content-meta"><?php echo get_size_info($size); ?></div>
                    </div>
                    <div class="resource-content-actions">
                        <?php
                        ob_start();
                        try {
                            $standard_download = add_download_column($ref, $size, $allowed);
                        } finally {
                            $download_html = ob_get_clean();
                        }
                        if ($standard_download || ($allowed && !$size['original'])) {
                            render_resource_file_view($resource, $size);
                        } ?>
                        <table class="resource-content-download"
                            data-download-allowed="<?php echo $allowed ? '1' : '0'; ?>">
                            <tr>
                                <?php
                                echo str_replace(
                                    'id="downloadlink"',
                                    'id="resource-download-' . escape($size['id'] ?: 'original')
                                        . '" title="' . escape($lang['action-download'])
                                        . '" aria-label="' . escape($lang['action-download']) . '"',
                                    $download_html
                                );
                                ?>
                            </tr>
                        </table>
                    </div>
                </div>
            <?php }
            if ($size_picker) {
                render_resource_tools_size_download_options($resource, [
                    'download_multisize' => $GLOBALS['download_multisize'],
                    'sizes' => $sizes,
                    'urlparams' => $urlparams,
                    'context' => 'Files',
                    'files_tab' => true,
                ]);
            } ?>
            </div>
            <?php
            $alt_access = hook('altfilesaccess', 'view');
            if ($access == RESOURCE_ACCESS_FULL || $alt_files_visible_when_restricted) {
                $alt_access = true;
            }
            $files = $alt_access
                ? get_alternative_files($ref, $alt_types_organize ? 'alt_type' : '', $alt_types_organize ? 'asc' : '')
                : [];
            if ($files !== [] || $can_manage) { ?>
                <section class="resource-content-panel">
                    <div class="resource-content-heading">
                        <h5 class="single-resource-section-heading">
                            <?php echo escape($lang['alternativefiles']); ?>
                            <?php render_help_link('user/alternative-files'); ?>
                        </h5>
                        <?php if ($can_manage) { ?>
                            <a
                                href="<?php echo escape(generateURL(
                                    $baseurl_short . 'pages/view/alternative_files.php',
                                    $urlparams
                                )); ?>"
                                data-resource-content-link
                                data-resource-content-transition="open"
                            >
                                <i class="icon-pencil" aria-hidden="true">
                                </i>
                                <?php echo escape($lang['managealternativefilestitle']); ?>
                            </a>
                        <?php } ?>
                    </div>
                    <?php
                    $GLOBALS['altfiles'] = $files;
                    $GLOBALS['alt_access'] = $alt_access;
                    foreach ($files as $n => $file) {
                        $GLOBALS['n'] = $n;
                        ?>
                        <div class="resource-content-row">
                            <?php render_alternative_file_thumbnail($ref, $file); ?>
                            <div class="resource-content-details">
                                <h3><?php echo escape($file['name']); ?></h3>
                                <?php if ($alt_types_organize && count($alt_types) > 1 && $file['alt_type'] !== '') { ?>
                                    <p><?php echo escape($file['alt_type']); ?></p>
                                <?php } ?>
                                <p><?php echo formatfilesize($file['file_size']); ?></p>
                            </div>
                            <div class="resource-content-actions">
                            <?php
                            if (resource_download_allowed($ref, '', $resource['resource_type'], $file['ref'])) {
                                $download_url = generateURL(
                                    $baseurl_short . 'pages/download_progress.php',
                                    $urlparams,
                                    ['alternative' => $file['ref'], 'ext' => $file['file_extension']]
                                );
                                $modal_download = $terms_download || $save_as || $download_usage;
                                if ($modal_download) {
                                    $download_url = generateURL(
                                        $baseurl_short . 'pages/'
                                            . (($terms_download || $save_as) ? 'terms.php' : 'download_usage.php'),
                                        $urlparams,
                                        ['url' => $download_url]
                                    );
                                }
                                if (!(($terms_download || $save_as) && hook('downloadbuttonreplace', 'view'))) {
                                    $extension = $file['file_extension'];
                                    render_resource_file_view($resource, [
                                        'id' => '',
                                        'extension' => $extension,
                                        'alternative' => $file['ref'],
                                        'path' => get_resource_path(
                                            $ref,
                                            true,
                                            '',
                                            false,
                                            $extension,
                                            alternative: $file['ref']
                                        ),
                                    ]);
                                    ?>
                                    <a
                                        class="resource-content-button icon-download"
                                        <?php
                                        $conditional = $GLOBALS['conditional_terms']
                                            && render_conditional_download_link([
                                                'ref' => $ref,
                                                'alternative' => $file['ref'],
                                                'k' => $k,
                                                'ext' => $file['file_extension'],
                                            ]);
                                        $custom_link = $conditional || hook('downloadlink', 'view', [
                                            'ref=' . $ref . '&alternative=' . $file['ref']
                                                . '&k=' . $k . '&ext=' . $file['file_extension'],
                                        ]);
                                        if (!$custom_link) { ?>
                                            href="<?php echo escape($download_url); ?>"
                                        <?php }
                                        if ($modal_download) { ?>
                                            onclick="return ModalLoad(this, true);"
                                        <?php } elseif (!$custom_link) { ?>
                                            onclick="directDownload(this.href, this); return false;"
                                        <?php } ?>
                                        title="<?php echo escape($lang['action-download']); ?>"
                                        aria-label="<?php echo escape($lang['action-download']); ?>"
                                    >
                                    </a>
                                <?php }
                            } elseif (checkperm('q')) { ?>
                                <a
                                    class="resource-content-button resource-content-request"
                                    href="<?php echo escape(generateURL(
                                        $baseurl_short . 'pages/resource_request.php',
                                        $urlparams
                                    )); ?>"
                                    onclick="return ModalLoad(this, true);"
                                >
                                    <?php echo escape($lang['action-request']); ?>
                                </a>
                            <?php } ?>
                            </div>
                        </div>
                    <?php } ?>
                </section>
            <?php } ?>
        </section>
        <?php
    } finally {
        foreach ($view_context as $name => $value) {
            if (array_key_exists($name, $saved)) {
                $GLOBALS[$name] = $saved[$name];
            } else {
                unset($GLOBALS[$name]);
            }
        }
    }
}

/**
 * Build the shared dashboard configuration and set its TUS upload session cookie.
 *
 * @param string $upload_session Identifier for the temporary upload directory.
 * @param string $form_id CSRF form name for the authenticated finalisation request.
 * @return array Uppy transport, source, appearance and localisation settings.
 */
function get_resource_uploader_config(string $upload_session, string $form_id = 'upload_batch'): array
{
    global $baseurl_short, $CSRF_enabled, $CSRF_token_identifier, $uppy_companion_url, $upload_concurrent_limit,
        $upload_chunk_size, $upload_retry_delays, $upload_max_file_size, $user_pref_appearance, $lang;

    rs_setcookie('upload_session', $upload_session);
    return [
        'endpoint' => $baseurl_short . 'pages/upload_batch.php',
        'session' => $upload_session,
        'csrf' => json_decode(generate_csrf_js_object($form_id), true),
        'meta' => $CSRF_enabled
            ? ['rs_' . $CSRF_token_identifier => generateCSRFToken($upload_session, 'upload_batch')]
            : new stdClass(),
        'headers' => [
            'uppy-auth-token' => 'cs:' . $upload_session . '-ct:' . generate_tus_upload_token($upload_session),
        ],
        'plugins' => get_uploader_plugins(),
        'companionUrl' => $uppy_companion_url,
        'limit' => max(1, (int) $upload_concurrent_limit),
        'chunkSize' => trim($upload_chunk_size) !== '' ? (int) filesize2bytes($upload_chunk_size) : null,
        'retryDelays' => is_array($upload_retry_delays)
            ? array_values(array_map('intval', array_filter($upload_retry_delays, 'is_int_loose')))
            : [0, 1000, 3000, 5000],
        'maxFileSize' => isset($upload_max_file_size) ? (int) filesize2bytes((string) $upload_max_file_size) : null,
        'theme' => ($user_pref_appearance ?? '') === 'device'
            ? 'auto' : (($user_pref_appearance ?? '') === 'dark' ? 'dark' : 'light'),
        'strings' => [
            'uploadComplete' => $lang['upload_complete_processing'],
            'browseFiles' => $lang['upload_browse'],
            'uploadXFiles' => $lang['upload_start'],
            'dropPasteFiles' => $lang['upload_droparea_text'],
        ],
        'errorTitle' => $lang['error'],
        'errorMessage' => $lang['upload_error_unknown'],
    ];
}

/**
 * Configure a JPEG dashboard whose completed file is applied to the resource preview.
 *
 * @param int $ref Resource being edited.
 * @return array Dashboard settings, or an empty array to use the direct JPEG form.
 */
function get_resource_preview_uploader_config(int $ref): array
{
    // Preview editors can lack the upload permissions required by the TUS endpoint.
    if (!checkperm('c') && !checkperm('d')) {
        return [];
    }

    return get_resource_uploader_config(get_preview_upload_session($ref), 'upload_preview') + [
        'previewUrl' => generateURL($GLOBALS['baseurl_short'] . 'pages/view/upload_preview.php', resource_view_context(), ['ref' => $ref]),
        'successMessage' => $GLOBALS['lang']['uploadcomplete'],
    ];
}

/**
 * Render the direct JPEG form for the preview panel or standalone page.
 *
 * @param string $action URL of the authorised preview handler.
 * @return void
 */
function render_resource_preview_upload_form(string $action): void
{
    global $lang;
    ?>
    <form method="post" class="form" enctype="multipart/form-data" action="<?php echo escape($action); ?>">
        <?php generateFormToken('upload_preview'); ?>
        <div class="Question">
            <label for="userfile"><?php echo escape($lang['clickbrowsetolocate']); ?></label>
            <input type="file" name="userfile" id="userfile" accept=".jpg,.jpeg,image/jpeg" required>
        </div>
        <div class="QuestionSubmit">
            <input name="save" type="submit" value="<?php echo escape($lang['upload_file']); ?>">
        </div>
    </form>
    <?php
}
