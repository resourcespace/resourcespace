<?php

include_once __DIR__ . '/annotation_functions.php';

/**
 * Check access to the requested comment thread using the correct object type.
 *
 * @param int $ref Resource or collection reference.
 * @param bool $collection_mode Whether the reference is a collection.
 * @return bool Whether this user may read the thread.
 */
function comment_target_readable(int $ref, bool $collection_mode): bool
{
    return $ref > 0 && ($collection_mode
        ? collection_readable($ref)
        : get_resource_access($ref) < RESOURCE_ACCESS_CONFIDENTIAL);
}

/**
 * Check the existing visibility/configuration policy for resource commenting.
 *
 * @param array $resource Resource data; the caller must authenticate or validate its share key first.
 * @return bool Whether comments may be displayed or changed in this request.
 */
function resource_comments_available(array $resource): bool
{
    return $GLOBALS['comments_resource_enable']
        && comment_target_readable((int) $resource['ref'], false)
        && (getval('k', '') === '' || internal_share_access());
}

/**
 * Count visible comments in a thread, excluding hidden moderation placeholders.
 *
 * @param array $comments Comment records returned by get_comments_by_ref().
 * @return int Number of visible comments.
 */
function count_visible_comments(array $comments): int
{
    return count(array_filter($comments, static fn(array $comment): bool => !$comment['hide']));
}

/**
 * @param array $comments Authorised thread returned by get_comments_by_ref().
 * @return list<int> Visible comment references from other authors for the resource badge.
 */
function resource_comment_notification_refs(array $comments): array
{
    global $userref;

    $refs = [];
    foreach ($comments as $comment) {
        if (!$comment['hide'] && (int) $comment['user_ref'] !== (int) $userref) {
            $refs[] = (int) $comment['ref'];
        }
    }
    return $refs;
}

/**
 * Detect mutation parameters on the legacy comment endpoint, including GET requests.
 *
 * @return bool Whether the request attempts a comment action and must use POST.
 */
function resource_comment_request_has_action(): bool
{
    foreach (['resource_ref', 'body', 'ref_parent', 'comment_to_hide', 'comment_flag_ref', 'annotation_ref'] as $name) {
        if (getval($name, '') !== '') {
            return true;
        }
    }
    return false;
}

/**
 * Validate resource comment targets before the existing submission/mutation helper.
 *
 * Every reply, flag, moderation target and optional annotation must belong to the
 * authorised resource. The caller must enforce POST, authentication and CSRF first.
 *
 * @param int $ref Resource reference authorised by the caller.
 * @return bool Whether the submitted action has valid, permitted targets.
 */
function resource_comment_request_is_valid(int $ref): bool
{
    $any_type = static fn($value): bool => true;
    if (
        empty($GLOBALS['username']) || $ref <= 0
        || !is_positive_int_loose(getval('resource_ref', '')) || (int) getval('resource_ref', '') !== $ref
        || !in_array(getval('collection_ref', '', false, $any_type), ['', '0', 0], true)
        || getval('collection_mode', '', false, $any_type) !== ''
    ) {
        return false;
    }
    $targets = [];
    foreach (['ref_parent', 'comment_to_hide', 'comment_flag_ref', 'annotation_ref'] as $name) {
        $value = getval($name, '', false, $any_type);
        if (in_array($value, ['', '0', 0], true)) {
            $targets[$name] = 0;
            continue;
        }
        if (!is_positive_int_loose($value)) {
            return false;
        }
        $targets[$name] = (int) $value;
    }
    if ($targets['comment_to_hide'] > 0 && !checkperm('o')) {
        return false;
    }
    foreach (['ref_parent', 'comment_to_hide', 'comment_flag_ref'] as $name) {
        if ($targets[$name] === 0) {
            continue;
        }
        $comment = ps_query('SELECT resource_ref, annotation FROM comment WHERE ref = ?', ['i', $targets[$name]]);
        if ($comment === [] || (int) $comment[0]['resource_ref'] !== $ref) {
            return false;
        }
        if ((int) $comment[0]['annotation'] > 0) {
            $annotation = getAnnotation((int) $comment[0]['annotation']);
            if ($annotation === [] || (int) $annotation['resource'] !== $ref) {
                return false;
            }
        }
    }
    if ($targets['annotation_ref'] > 0) {
        $annotation = getAnnotation($targets['annotation_ref']);
        if ($annotation === [] || (int) $annotation['resource'] !== $ref) {
            return false;
        }
    }
    if ($targets['comment_to_hide'] > 0 || $targets['comment_flag_ref'] > 0) {
        return true;
    }
    return trim(getval('body', '')) !== '';
}

/**
 * Render the existing resource comment forms/thread and configured policy link.
 *
 * Temporarily supplies the legacy AJAX page/resource context for comment hooks.
 *
 * @param array $resource Resource already authorised for commenting by the caller.
 * @return void Outputs the existing comment UI without a second initial AJAX request.
 */
function render_resource_comments(array $resource): void
{
    global $lang, $baseurl_short, $comments_policy_enable, $comments_policy_external_url;

    ?>
    <section class="resource-comments">
        <?php if ($comments_policy_enable) {
            $policy_url = '';
            if ($comments_policy_external_url !== '' && is_safe_url($comments_policy_external_url)) {
                $policy_url = $comments_policy_external_url;
            } elseif (text('comments_policy') !== '') {
                $policy_url = generateURL($baseurl_short . 'pages/content.php', ['content' => 'comments_policy']);
            }
            if ($policy_url !== '') { ?>
                <p>
                    <a href="<?php echo escape($policy_url); ?>" target="_blank" rel="noopener">
                        <?php echo LINK_CARET . escape($lang['comments_box-policy']); ?>
                    </a>
                </p>
            <?php } elseif (checkperm('o')) { ?>
                <p role="status"><?php echo escape($lang['comments_box-policy-placeholder']); ?></p>
            <?php }
        }
        $context = ['pagename' => 'comments_handler', 'ref' => (int) $resource['ref'],
            'resource' => $resource, 'access' => get_resource_access($resource)];
        $saved = [];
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
            comments_show((int) $resource['ref']);
        } finally {
            foreach ($context as $name => $value) {
                if (array_key_exists($name, $saved)) {
                    $GLOBALS[$name] = $saved[$name];
                } else {
                    unset($GLOBALS[$name]);
                }
            }
        }
        ?>
    </section>
    <?php
}

/**
 * Write comments to the database, also deals with hiding and flagging comments
 *
 * @param int|null $ref Expected reference, defaulting to the submitted resource for internal callers.
 * @param bool $collection_mode Whether this is a collection thread.
 * @return void
 */
function comments_submit(?int $ref = null, bool $collection_mode = false)
{
    global $username, $anonymous_login, $userref, $regex_email, $comments_max_characters, $lang, $email_notify, $comments_email_notification_address;

    $resource_ref = (int) getval('resource_ref', 0, true);
    $collection_ref = (int) getval('collection_ref', 0, true);
    $ref ??= $resource_ref;
    if (
        $resource_ref !== ($collection_mode ? 0 : $ref)
        || $collection_ref !== ($collection_mode ? $ref : 0)
        || !comment_target_readable($ref, $collection_mode)
    ) {
        return;
    }

    $parent_ref = (int) getval('ref_parent', 0, true);
    $comment_to_hide = (int) getval('comment_to_hide', 0, true);
    $comment_flag_ref = (int) getval('comment_flag_ref', 0, true);
    foreach ([$parent_ref, $comment_to_hide, $comment_flag_ref] as $related) {
        if (
            $related !== 0
            && !ps_value(
                'SELECT ref AS value FROM comment WHERE ref = ? AND resource_ref <=> ? AND collection_ref <=> ?',
                ['i', $related, 'i', $resource_ref ?: null, 'i', $collection_ref ?: null],
                false
            )
        ) {
            return;
        }
    }

    if (
        $username == $anonymous_login
        && (trim(getval("fullname", "")) === ""
        || preg_match("/{$regex_email}/", getval("email", "")) !== 1)
    ) {
        return;
    }

    if ($comment_to_hide != 0) {
        hide_delete_comment($comment_to_hide);
        return;
    }

    // --- process flag request

    if ($comment_flag_ref != 0) {
        $comment_flag_reason = getval("comment_flag_reason", "");
        $comment_flag_url = getval("comment_flag_url", "");
        $flag_resource = (int) getval('resource_ref', 0, true);
        if ($flag_resource > 0) {
            $comment_flag_url = generateURL(
                $GLOBALS['baseurl'] . '/pages/view.php',
                ['ref' => $flag_resource, 'comments' => '1']
            );
        }

        if ($comment_flag_reason == "" || $comment_flag_url == "") {
            return;
        }

        $comment_flag_url = explode('#', $comment_flag_url, 2)[0];
        $comment_flag_url .= "#comment{$comment_flag_ref}";     // add comment anchor to end of URL

        $comment_body = ps_query("select body from comment where ref=?", array("i",$comment_flag_ref));
        $comment_body = (!empty($comment_body[0]['body'])) ? $comment_body[0]['body'] : "";

        if ($comment_body == "") {
            return;
        }

        $email_subject = (text("comments_flag_notification_email_subject") != "") ?
            text("comments_flag_notification_email_subject") : $lang['comments_flag-email-default-subject'];

        $email_body = (text("comments_flag_notification_email_body") != "") ?
            text("comments_flag_notification_email_body") : $lang['comments_flag-email-default-body'];

        $email_body .=  "\r\n\r\n\"{$comment_body}\"";
        $email_body .= "\r\n\r\n{$comment_flag_url}";
        $email_body .= "\r\n\r\n{$lang['comments_flag-email-flagged-by']} {$username}";
        $email_body .= "\r\n\r\n{$lang['comments_flag-email-flagged-reason']} \"{$comment_flag_reason}\"";

        $email_to = (
                empty($comments_email_notification_address)

                // (preg_match ("/{$regex_email}/", $comments_email_notification_address) === false)        // TODO: make this regex better
            ) ? $email_notify : $comments_email_notification_address;

        rs_setcookie("comment{$comment_flag_ref}flagged", "true");
        $_POST["comment{$comment_flag_ref}flagged"] = "true";  // we set this so that the subsequent getval() function will pick up this comment flagged in the show comments function (headers have already been sent before cookie set)

        send_mail($email_to, $email_subject, $email_body);
        return;
    }

    // --- process comment submission

    if (getval('body', '') === '' || ($collection_mode && !collection_comment_allowed($ref))) {
        return;
    }

    if ($username == $anonymous_login) {  // anonymous user
        $sql_fields = "fullname, email, website_url";
        $sql_values = array(
            "s", getval("fullname", "") ,
            "s", getval("email", ""),
            "s", getval("website_url", "")
        );
    } else {
        $sql_fields = "user_ref";
        $sql_values = array("i", (int)$userref);
    }

    if(
        $GLOBALS['annotate_enabled']
        && $GLOBALS['annotate_text_adds_comment']
        && ($annotation_ref = getval('annotation_ref', 0, false, is_positive_int_loose(...)))
        && $annotation_ref > 0
    ) {
        if ($collection_mode || (int) (getAnnotation($annotation_ref)['resource'] ?? 0) !== $resource_ref) {
            return;
        }
        $sql_fields .= ', annotation';
        $sql_values[] = 'i';
        $sql_values[] = $annotation_ref;
    }

    $body = getval("body", "");
    if (strlen($body) > $comments_max_characters) {
        $body = substr($body, 0, $comments_max_characters); // just in case not caught in submit form
    }

    $sql_values_prepend = array(
        "i", ($parent_ref == 0 ? null : (int)$parent_ref),
        "i", ($collection_ref == 0 ? null : (int)$collection_ref),
        "i", ($resource_ref == 0 ? null : (int)$resource_ref)
    );

    $sql_values = array_merge($sql_values_prepend, $sql_values, array("s",$body));

    ps_query("insert into comment (ref_parent, collection_ref, resource_ref, {$sql_fields}, body) values (" . ps_param_insert(count($sql_values) / 2) . ")", $sql_values);

    // Notify anyone tagged.
    comments_notify_tagged($body, $userref, $resource_ref, $collection_ref);
}

/**
 *  Check all comments that are children of the comment ref provided. If there is a branch made up entirely of hidden comments then remove the branch.
 *
 *  @param  int $ref    Ref of the comment that is being deleted.
 *
 *  @return int         Number of child comments that are not hidden.
 */
function clean_comment_tree($ref)
{
    $parent = ps_query('SELECT resource_ref, collection_ref FROM comment WHERE ref = ?', ['i', $ref]);
    if ($parent === []) {
        return 0;
    }
    $scope = 'ref_parent = ? AND COALESCE(resource_ref, 0) = ? AND COALESCE(collection_ref, 0) = ?';
    $parameters = ['i', $ref, 'i', (int) $parent[0]['resource_ref'], 'i', (int) $parent[0]['collection_ref']];
    $all_comments = ps_query('SELECT ' . columns_in('comment') . ' FROM comment WHERE ' . $scope, $parameters);
    $remaining = 0;

    if (count($all_comments) > 0) {
        foreach ($all_comments as $comment) {
            $remaining += clean_comment_tree($comment['ref']);
            if ($remaining == 0 && $comment['hide'] == 1) {
                ps_query("DELETE FROM comment WHERE ref = ?", ['i', $comment['ref']]);
            }
        }
    }

    $remaining += ps_value('SELECT COUNT(*) value FROM comment WHERE ' . $scope . ' AND hide = 0', $parameters, 0);

    if ($remaining == 0) {
        ps_query("DELETE FROM comment WHERE hide = 1 and ref = ?", ['i', $ref]);
    }

    return $remaining;
}

/**
 * Find the root of a comment tree that the ref provided is a part of
 *
 * @param   int     $ref    ref of a comment
 *
 * @return int|null Root within the same resource/collection; null for a missing comment or cycle.
 */
function find_root_comment($ref)
{
    $seen = [];
    $root = null;
    $scope = null;
    while (is_positive_int_loose($ref)) {
        if (isset($seen[$ref])) {
            return null;
        }
        $seen[$ref] = true;
        $comment = ps_query(
            'SELECT ref, ref_parent, resource_ref, collection_ref FROM comment WHERE ref = ?',
            ['i', $ref]
        );
        if ($comment === []) {
            return $root;
        }
        $comment_scope = [(int) $comment[0]['resource_ref'], (int) $comment[0]['collection_ref']];
        if ($scope !== null && $scope !== $comment_scope) {
            return $root;
        }
        $scope = $comment_scope;
        $root = (int) $comment[0]['ref'];
        $ref = (int) $comment[0]['ref_parent'];
    }
    return $root;
}

/**
 * Replace user, resource and collection tags in HTML-escaped plain comment text.
 *
 * @param string $text Comment text already escaped for HTML.
 * @return string Text with encoded links; generated links are not parsed again.
 */
function comments_tags_to_links($text): string
{
    global $baseurl_short;

    return preg_replace_callback(
        '/@(\S+)|([rc])([0-9]+)/i',
        static function (array $match) use ($baseurl_short): string {
            return '<a href="' . escape(isset($match[1]) && $match[1] !== ''
                ? generateURL($baseurl_short . 'pages/user/user_profile.php', [
                    'username' => html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                ])
                : generateURL($baseurl_short, [strtolower($match[2]) => (int) $match[3]]))
                . '">' . $match[0] . '</a>';
        },
        $text
    );
}

/**
 * Display all comments for a resource or collection
 *
 * @param  integer $ref                 The reference of the resource or collection
 * @param  boolean $bcollection_mode    false == show comments for resources, true == show comments for collection
 *
 * @return void
 */
function comments_show($ref, $bcollection_mode = false)
{
    if (!is_numeric($ref)) {
        return false;
    }

    global $baseurl_short, $username, $anonymous_login, $lang, $comments_max_characters, $comments_flat_view, $regex_email, $comments_show_anonymous_email_address;

    $anonymous_mode = (empty($username) || $username == $anonymous_login);     // show extra fields if commenting anonymously

    $collection_ref = ($bcollection_mode) ? $ref : "";
    $resource_ref = ($bcollection_mode) ? "" : $ref;

    $found_comments = get_comments_by_ref((int) $ref, $bcollection_mode);
    $comment_count = count_visible_comments($found_comments);
    $notifications = $bcollection_mode ? [] : resource_comment_notification_refs($found_comments);
    $comment_url = generateURL(
        $baseurl_short . 'pages/ajax/comments_handler.php',
        ['ref' => (int) $ref, 'k' => getval('k', ''), 'collection_mode' => $bcollection_mode ? 'true' : '']
    );

        // pass this JS function the "this" from the submit button in a form to post it via AJAX call, then refresh the "comments_container"

    if (!$anonymous_mode) {
        echo '<script src="' . $baseurl_short . 'js/tagging.js"></script>';
    }

    ?>

        <div id="comments_container" data-comments-url="<?php echo escape($comment_url); ?>"
            data-resource-comment-count="<?php echo $comment_count; ?>"
            data-last-comment="<?php echo $notifications ? max($notifications) : 0; ?>">
        <script type="text/javascript">

            var regexEmail = new RegExp(<?php echo encode_js_value($regex_email); ?>);

            function validateAnonymousComment(obj) {
                return (
                    regexEmail.test (String(obj.email.value).trim()) &&
                    String(obj.fullname.value).trim() != "" &&
                    validateComment(obj)
                )
            }

            function validateComment(obj) {
                return (String(obj.body.value).trim() != "");
            }

            function validateAnonymousFlag(obj) {
                return (
                    regexEmail.test (String(obj.email.value).trim()) &&
                    String(obj.fullname.value).trim() != "" &&
                    validateFlag(obj)
                )
            }

            function validateFlag(obj) {
                return (String(obj.comment_flag_reason.value).trim() != "");
            }

            function updateResourceCommentCount(container) {
                const root = container.closest('.single-resource');
                if (!root) return;
                const trigger = root.querySelector('#single-resource-comments-button');
                const count = Number(container.dataset.resourceCommentCount);
                if (trigger) {
                    trigger.dataset.commentCount = String(count);
                    if (trigger.title) {
                        trigger.setAttribute('aria-label', trigger.title + (count > 0 ? ' (' + count + ')' : ''));
                    }
                }
                container.dispatchEvent(new CustomEvent('resourcecommentsloaded', {bubbles: true}));
            }
            jQuery(function() {
                document.querySelectorAll('#comments_container').forEach(updateResourceCommentCount);
            });

            function replyToComment(link, ref, level) {
                const container = jQuery(link).closest('#comments_container');
                if (container.find('#comment_respond_' + ref).length) return false;
                const reply = container.find('#comment_form').first().clone()
                    .attr('id', 'comment_respond_' + ref)
                    .css({'--comment-indent': ((level + 1) * 50) + 'px', '--comment-level': level + 1})
                    .insertAfter(jQuery(link).closest('.CommentEntry'));
                jQuery('<input>').attr({type: 'hidden', name: 'ref_parent', value: ref}).appendTo(reply.find('form'));
                reply.find('form')[0].reset();
                reply.find('.TaggingHint').remove();
                reply.find('textarea').trigger('focus');
                return false;
            }

            function cancelComment(button) {
                const composer = button.closest('.comment_form_container');
                const container = composer.closest('#comments_container');
                if (container.dataset.submitting === '1') return false;
                const parent = composer.querySelector('[name="ref_parent"]');
                if (parent) {
                    const trigger = container.querySelector(
                        '#comment_respond_button_' + parent.value + ' .resource-comment-action'
                    );
                    composer.remove();
                    if (trigger) trigger.focus();
                } else {
                    composer.querySelector('form').reset();
                    composer.querySelectorAll('.TaggingHint').forEach(hint => hint.remove());
                    composer.querySelector('textarea').focus();
                }
                return false;
            }

            function submitForm(obj) {
                const container = obj.closest('#comments_container');
                if (!container || container.dataset.submitting === '1') return false;
                const anonymous = Boolean(obj.fullname);
                if ((obj.body && !(anonymous ? validateAnonymousComment(obj) : validateComment(obj)))
                    || (obj.comment_flag_reason && !(anonymous ? validateAnonymousFlag(obj) : validateFlag(obj)))) {
                    alert(<?php echo encode_js_value($lang['comments_validation-fields-failed']); ?>);
                    return false;
                }
                if (obj.comment_flag_url) obj.comment_flag_url.value = document.URL;
                container.dataset.submitting = '1';
                jQuery.post(container.dataset.commentsUrl, jQuery(obj).serialize())
                    .done(function(data) {
                        if (!container.isConnected) return;
                        const panel = container.closest('.single-resource-comments-content');
                        const scrollTop = panel?.scrollTop;
                        const hadFocus = container.contains(document.activeElement);
                        const section = container.parentElement;
                        jQuery(container).replaceWith(data);
                        if (hadFocus) section.querySelector('#comment_form textarea')?.focus({preventScroll: true});
                        if (panel) panel.scrollTop = scrollTop;
                    })
                    .fail(function(xhr) {
                        if (container.isConnected) styledalert('', xhr.statusText);
                    })
                    .always(function() { delete container.dataset.submitting; });
                return false;
            }
        </script>

        <div id="comment_form" class="comment_form_container">
            <form class="comment_form" action="javascript:void(0);" method="post" onsubmit="return submitForm(this);">
        <?php
        generateFormToken("comment_form");
        hook("beforecommentbody");
        $body_placeholder = $lang[$anonymous_mode ? 'comments_body-placeholder-anon' : 'comments_body-placeholder'];
        ?>
                <input id="comment_form_collection_ref" type="hidden" name="collection_ref"
                    value="<?php echo escape($collection_ref); ?>"></input>
                <input id="comment_form_resource_ref" type="hidden" name="resource_ref"
                    value="<?php echo escape($resource_ref); ?>"></input>
                <textarea class="CommentFormBody" id="comment_form_body" name="body"
                    maxlength="<?php echo $comments_max_characters; ?>"
                    placeholder="<?php echo escape($body_placeholder); ?>"
                    aria-label="<?php echo escape($body_placeholder); ?>"
                    <?php if (!$anonymous_mode) { ?>
                        onkeyup="TaggingProcess(this)"
                    <?php } ?>
                    <?php echo generate_csrf_data_for_api_native_authmode('get_users'); ?>></textarea>

        <?php

        if ($anonymous_mode) {
            ?>
                <br />
                <input class="CommentFormFullname" id="comment_form_fullname" type="text" name="fullname" 
                    placeholder="<?php echo escape($lang['comments_fullname-placeholder']); ?>"
                    aria-label="<?php echo escape($lang['comments_fullname-placeholder']); ?>"></input>
                <input class="CommentFormEmail" id="comment_form_email" type="text" name="email" 
                    placeholder="<?php echo escape($lang['comments_email-placeholder']); ?>"
                    aria-label="<?php echo escape($lang['comments_email-placeholder']); ?>"></input>
                <input class="CommentFormWebsiteURL" id="comment_form_website_url" type="text" name="website_url" 
                    placeholder="<?php echo escape($lang['comments_website-url-placeholder']); ?>"
                    aria-label="<?php echo escape($lang['comments_website-url-placeholder']); ?>"></input>

            <?php
        }

        ?>
                <div class="resource-comment-composer-actions">
                    <button type="button" class="resource-comment-cancel" onclick="return cancelComment(this);">
                        <?php echo escape($lang['cancel']); ?>
                    </button>
                    <input class="CommentFormSubmit" type="submit"
                        value="<?php echo escape($lang['comments_submit-comment']); ?>">
                </div>
            </form>
        </div>  <!-- end of comment_form -->

        <?php

        foreach ($found_comments as $comment) {
            $thisRef = $comment['ref'];

            echo '<div class="CommentEntry" id="comment' . (int) $thisRef . '" style="--comment-indent: '
                . ((int) $comment['level'] * 50) . 'px; --comment-level: ' . (int) $comment['level']
                . ';" data-comment-level="' . (int) $comment['level'] . '">';

            # ----- Information line
            hook("beforecommentinfo", "all", array("ref" => $comment["ref"]));

            echo "<div class='CommentEntryInfoContainer'>";
            echo "<div class='CommentEntryInfo'>";
            if ($comment['profile_image'] != "" && $anonymous_mode != true) {
                echo '<div class="resource-comment-avatar"><img src="'
                    . escape(get_profile_image('', $comment['profile_image']))
                    . '" id="CommentProfileImage" alt=""></div>';
            }
            echo "<div class='CommentEntryInfoCommenter'>";


            if (empty($comment['name'])) {
                $comment['name'] = $comment['username'];
            }

            if ($anonymous_mode) {
                echo "<div class='CommentEntryInfoCommenterName'>" . escape($comment['name']) . "</div>";
            } else {
                $profile_url = generateURL(
                    $baseurl_short . 'pages/user/user_profile.php',
                    ['username' => $comment['username']]
                );
                echo '<a href="' . escape($profile_url) . '"><div class="CommentEntryInfoCommenterName">'
                . escape($comment['name']) . '</div></a>';
            }

            if ($comments_show_anonymous_email_address && !empty($comment['email'])) {
                echo "<div class='CommentEntryInfoCommenterEmail'>" . escape($comment['email']) . "</div>";
            }
            if (!empty($comment['website_url'])) {
                echo "<div class='CommentEntryInfoCommenterWebsite'>" . escape($comment['website_url']) . "</div>";
            }

            echo "</div>";

            ?>
            <div class='CommentEntryInfoDetails'><?php
                echo date("D", strtotime($comment["created"])) . ' ' . nicedate($comment["created"], true, true, true);

            if ($comment['annotation'] > 0) {
                echo ' | ';
                ?>
                    <i class="icon-square-pen" aria-hidden="true" title="<?php echo escape($lang['annotate_annotation_label']); ?>"></i>
                    <?php
            }
            ?></div>
            <?php
            echo "</div>";  // end of CommentEntryInfoLine
            echo "</div>";  // end CommentEntryInfoContainer

            echo "<div class='CommentBody'>";
            if ($comment['hide']) {
                if (text("comments_removal_message") != "") {
                    echo escape(text("comments_removal_message"));
                } else {
                    echo "[" . escape($lang["deleted"]) . "]";
                }
            } else {
                echo comments_tags_to_links(escape($comment['body']));
            }
            echo "</div>";

            # ----- Form area

            if (!getval("comment{$thisRef}flagged", "")) {
                ?>

                    <div id="CommentFlagContainer<?php echo (int) $thisRef; ?>" style="display: none;">
                        <form class="comment_form" action="javascript:void(0);" method="post"
                            onsubmit="return submitForm(this);">
                            <input type="hidden" name="comment_flag_ref" value="<?php echo (int) $thisRef; ?>">
                            <input type="hidden" name="resource_ref" value="<?php echo escape($resource_ref); ?>">
                            <input type="hidden" name="collection_ref" value="<?php echo escape($collection_ref); ?>">
                            <input type="hidden" name="comment_flag_url" value=""></input>

                <?php
                hook("beforecommentflagreason");
                generateFormToken("comment_form");
                ?>
                    <textarea class="CommentFlagReason" name="comment_flag_reason"
                        maxlength="<?php echo $comments_max_characters; ?>"
                        placeholder="<?php echo escape($lang['comments_flag-reason-placeholder']); ?>"
                        aria-label="<?php echo escape($lang['comments_flag-reason-placeholder']); ?>"></textarea>
                    <br />
                <?php

                if ($anonymous_mode) { ?>
                    <input class="CommentFlagFullname"
                        id="comment_flag_fullname"
                        type="text"
                        name="fullname" 
                        placeholder="<?php echo escape($lang['comments_fullname-placeholder']); ?>">
                    </input>
                    <input class="CommentFlagEmail"
                        id="comment_flag_email"
                        type="text"
                        name="email"
                        placeholder="<?php echo escape($lang['comments_email-placeholder']); ?>">
                    </input>
                    <br />
                <?php }

                ?>
                            <input class="CommentFlagSubmit" type="submit"
                                value="<?php echo escape($lang['comments_submit-button-label']); ?>">
                        </form>
                    </div>
                <?php
            }

            if (!$comment['hide']) {
                echo '<div class="resource-comment-actions">';
                $respond_button_id = "comment_respond_button_" . $thisRef;

                echo "<div id='{$respond_button_id}' class='CommentRespond'>";      // start respond div
                ?>
            <button type="button" class="resource-comment-action"
                aria-label="<?php echo escape($lang['comments_respond-to-this-comment']); ?>"
                title="<?php echo escape($lang['comments_respond-to-this-comment']); ?>"
                onclick="return replyToComment(this, <?php echo (int) $thisRef; ?>,
                <?php echo (int) $comment['level']; ?>);">
                <i aria-hidden="true" class="icon-reply"></i>
                <span class="resource-comment-action-label">
                    <?php echo escape($lang['comments_respond-to-this-comment']); ?>
                </span>
            </button>
                    <?php
                    echo "</div>";      // end respond

                    echo "<div class='CommentEntryInfoFlag'>";
                    if (getval("comment{$thisRef}flagged", "")) {
                        echo '<div class="CommentFlagged"><i aria-hidden="true" class="icon-flag">&nbsp;</i>'
                        . escape($lang['comments_flag-has-been-flagged'])
                        . '</div>';
                    } else {
                        ?>
                    <div class="CommentFlag">
                        <button type="button" class="resource-comment-action"
                            aria-label="<?php echo escape($lang['comments_flag-this-comment']); ?>"
                            title="<?php echo escape($lang['comments_flag-this-comment']); ?>"
                            onclick="jQuery(this).closest('.CommentEntry')
                                .find('#CommentFlagContainer<?php echo $thisRef; ?>').toggle('fast');">
                            <i aria-hidden="true"
                                class="icon-flag"></i>
                            <span class="resource-comment-action-label">
                                <?php echo escape($lang['comments_flag-this-comment']); ?>
                            </span>
                        </button>
                    </div>
                        <?php
                    }

                    if (checkPerm("o")) {
                        ?>
                    <form class="comment_removal_form">
                        <?php generateFormToken("comment_removal_form"); ?>
                        <input type="hidden" name="comment_to_hide" value="<?php echo escape($thisRef); ?>"></input>
                        <input type="hidden" name="resource_ref" value="<?php echo escape($resource_ref); ?>">
                        <input type="hidden" name="collection_ref" value="<?php echo escape($collection_ref); ?>">
                        <button type="button" class="resource-comment-action resource-comment-delete"
                            aria-label="<?php echo escape($lang['comments_hide-comment-text-link']); ?>"
                            title="<?php echo escape($lang['comments_hide-comment-text-link']); ?>"
                            onclick="if (confirm(
                            <?php echo escape(encode_js_value($lang['comments_hide-comment-text-confirm'])); ?>
                        )) submitForm(this.parentNode);">
                            <i aria-hidden="true" class="icon-trash-2"></i>
                            <span class="resource-comment-action-label">
                                <?php echo escape($lang['comments_hide-comment-text-link']); ?>
                            </span>
                        </button>
                    </form>
                            <?php
                    }

                    echo "</div>";      // end of CommentEntryInfoFlag
                    echo '</div>';     // end of resource-comment-actions
            }

            echo "</div>";      // end of CommentEntry
        }
        echo "</div>";  // end of comments_container
}

/**
 * Notify anyone tagged when a new comment is posted
 *
 * @param  string $comment       The comment body
 * @param  integer $from_user    Who posted the comment
 * @param  integer $resource     If commenting on a resource, the resource ID
 * @param  integer $collection   If commenting on a collection, the collection ID
 *
 * @return void
 */
function comments_notify_tagged($comment, $from_user, $resource = null, $collection = null)
{
    // Find tagged users.
    $success = preg_match_all("/@.*? /", $comment . " ", $tagged, PREG_PATTERN_ORDER);
    if (!$success) {
        return true;
    } // Nothing to do, return out.
    foreach ($tagged[0] as $tag) {
        $tag = substr($tag, 1);
        $tag = trim($tag); // Get just the username.
        $user = get_user_by_username($tag); // Find the matching user ID
        // No match but there's an underscore? Try replacing the underscore with a space and search again. Spaces are swapped to underscores when tagging.
        if ($user === false) {
            $user = get_user_by_username(str_replace("_", " ", $tag));
        }

        if ($user > 0) {
            // Notify them.

            // Build a URL based on whether this is a resource or collection
            global $baseurl,$userref,$lang;
            $url = is_null($resource)
                ? generateURL($baseurl . '/', ['c' => $collection])
                : generateURL($baseurl . '/pages/view.php', ['ref' => $resource, 'comments' => '1']);

            // Send the message.
            message_add(array($user), $lang["tagged_notification"] . " " . $comment, $url, $userref);
        }
    }
    return true;
}


/**
 * Return comments for a resource or collection. There are two options for the output:
 *   1. A flat list of comments ordered by creation date, newest first. Config $comments_flat_view = true
 *   2. A tree view of comments, top level ordered most recent first with lower levels also most recent first while
 *      respecting a hierarchy of nested comments. Config $comments_flat_view = false (default)
 * User permissions are also checked to ensure users can view comments. $comments_responses_max_level limits the
 * number of levels returned in the comments tree (only applies when $comments_flat_view = false).
 *
 * @param  int    $ref               Resource or collection ID.
 * @param  bool   $collection_mode   True if the $ref provided is a collection ID. False if $ref providing resource ID (default)
 * 
 * @param int|null $limit Maximum number of comments, or null for the complete discussion.
 * @param int $offset First comment to return when paginating.
 * @param bool $omit_hidden Exclude removed messages while retaining their visible replies.
 * @return array  Array of comments sorted per $comments_flat_view. Empty array if user doesn't have permission to
 *                to view comments.
 */
function get_comments_by_ref(int $ref, bool $collection_mode = false, ?int $limit = null, int $offset = 0, bool $omit_hidden = false): array
{
    if (!comment_target_readable($ref, $collection_mode)) {
        return array();
    }

    global $lang, $comments_flat_view, $comments_responses_max_level;

    $sql_columns = "c.ref, c.ref_parent, c.annotation, c.hide, c.created, c.body, c.website_url, c.email, u.username, u.ref AS 'user_ref', u.profile_image, parent.created AS 'responseToDateTime',";
    $sql_columns .= " IFNULL(IFNULL(c.fullname, u.fullname), ?) AS 'name', IFNULL(IFNULL(parent.fullname, uparent.fullname), ?) AS 'responseToName'";
    $sql_columns_values = array('s', $lang['comments_anonymous-user'], 's', $lang['comments_anonymous-user']);

    $sql_from = "comment c LEFT JOIN (user u) ON (c.user_ref = u.ref) LEFT JOIN (comment parent)
        ON c.ref_parent = parent.ref AND c.collection_ref <=> parent.collection_ref
        AND c.resource_ref <=> parent.resource_ref LEFT JOIN (user uparent) ON (parent.user_ref = uparent.ref)";

    // first level will look for either collection or resource comments
    $sql_where = $collection_mode
        ? 'c.collection_ref = ? AND c.resource_ref IS NULL'
        : 'c.resource_ref = ? AND c.collection_ref IS NULL';
    $sql_values_where = array("i", $ref);

    $page_sql = $limit === null ? '' : ' LIMIT ?, ?';
    $page_params = $limit === null ? [] : ['i', $offset, 'i', $limit];
    if ($comments_flat_view) {
        $sql_where .= $omit_hidden ? ' AND COALESCE(c.hide, 0) = 0' : '';
        return ps_query("SELECT {$sql_columns}, 0 AS 'level' FROM {$sql_from} WHERE {$sql_where} ORDER BY c.created DESC, c.ref DESC{$page_sql}", array_merge($sql_columns_values, $sql_values_where, $page_params));
    }

    $comments_cte = "WITH RECURSIVE tree AS (
        SELECT
            {$sql_columns},
            0 AS 'level',
            CAST(CONCAT(LPAD(9999999999 - UNIX_TIMESTAMP(c.created), 10, 0), '-', LPAD(c.ref, 10, 0)) AS CHAR(220)) AS `path`
        FROM {$sql_from}
        WHERE {$sql_where} AND c.ref_parent IS NULL
        UNION ALL
        SELECT
            {$sql_columns},
            tree.`level` + 1,
            CONCAT(tree.path, '/', LPAD(9999999999 - UNIX_TIMESTAMP(c.created), 10, 0), '', LPAD(c.ref, 10, 0))
        FROM {$sql_from}
        JOIN tree ON c.ref_parent = tree.ref
        WHERE {$sql_where} AND tree.`level` + 1 < ?
    )

    SELECT ref, ref_parent, annotation, hide, created, body, website_url, email, username, user_ref, profile_image, responseToDateTime, `name`, responseToName, `level`
    FROM tree " . ($omit_hidden ? "WHERE COALESCE(hide, 0) = 0 " : "") . "ORDER BY `path` ASC, ref ASC{$page_sql}";

    return ps_query($comments_cte, array_merge(
        $sql_columns_values,
        $sql_values_where,
        $sql_columns_values,
        $sql_values_where,
        ['i', $comments_responses_max_level],
        $page_params
    ));
}


/**
 * Hide or delete a comment or annotation. Comments will be hidden where they have comments below them.
 * If the comment has no comments below it will be deleted. Trees with all hidden comments will also be deleted.
 * Option to disable deletion / hiding of comments created as annotations e.g. to prevent API use.
 *
 * @param  int    $comment_to_hide     Reference of the comment to be deleted / hidden.
 * @param  bool   $allow_annotations   Should comments created by annotations be deleted / hidden.
 * 
 * @return bool   True if successful else false.
 */
function hide_delete_comment(int $comment_to_hide, $allow_annotations = true): bool
{
    if (!checkPerm("o")) {
        return false;
    }

    $root = find_root_comment($comment_to_hide);
    if ($root === null) {
        return false;
    }
    $linked_annotation = getAnnotation(ps_value(
        'SELECT annotation AS `value` FROM `comment` WHERE ref = ?',
        ['i', $comment_to_hide],
        0
    ));

    if ($linked_annotation !== [] && !$allow_annotations) {
        return false;
    }

    // $request_ctx originates from pages/ajax/annotations.php
    if ($linked_annotation !== [] && deleteAnnotation($linked_annotation, $GLOBALS['request_ctx'] ?? [])) {
        $comment_update_extra_cols = ', annotation = null';
    } else {
        $comment_update_extra_cols = '';
    }

    // Does this comment have any child comments?
    if (ps_value("SELECT ref AS value FROM comment WHERE ref_parent = ?", array("i",$comment_to_hide), '') != '') {
        ps_query("UPDATE `comment` SET hide = 1{$comment_update_extra_cols} WHERE ref = ?", ['i', $comment_to_hide]);
    } else {
        ps_query("DELETE FROM comment WHERE ref = ?", array("i",$comment_to_hide));
    }
    if (!is_null($root)) {
        clean_comment_tree($root);
    }

    return true;
}
