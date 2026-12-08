<?php

DEFINE("MESSAGE_POLLING_ABSENT_USER_TIMEOUT_SECONDS", 30);
DEFINE("MESSAGE_FADEOUT_SECONDS", 5);

// check for callback, i.e. this file being called directly to get any new messages
if (basename(__FILE__) == basename($_SERVER['PHP_SELF'])) {
    include_once __DIR__ . "/../../include/boot.php";
    include __DIR__ . "/../../include/authenticate.php";
    
    if ($actions_on) {
        include_once __DIR__ . "/../../include/action_functions.php";
    }

    if ($actions_on || checkperm("R")) {
        include_once __DIR__ . "/../../include/request_functions.php";
    }

    if (getval("check_upgrade_in_progress", "") != "") {
        $data["upgrade_in_progress"] = false;
        if (is_process_lock("process_lock_upgrade_in_progress")) {
            $data["upgrade_in_progress"] = true;
        }

        header('Content-Type: application/json');
        echo json_encode(array(
            "status" => "success",
            "data" => $data));
        exit();
    }

    $open_message = getval('open_message', 0, true);
    if ($open_message > 0) {
        enforcePostRequest(true);
        if (is_anonymous_user()) {
            http_response_code(403);
            return;
        }
        $message = open_user_message($open_message);
        if ($message === false) {
            http_response_code(404);
        }
        header('Content-Type: application/json');
        echo json_encode($message);
        return;
    }

    $user            = getval('user', 0, true);
    $seen            = getval('seen', 0, true);
    $unseen          = getval('unseen', 0, true);
    $allseen         = getval('allseen', 0, true);
    $deleteselusrmsg = getval('deleteselusrmsg', [], false, 'is_array_of_pos_or_zero_ints');
    $selectedseen    = getval('selectedseen', [], false, 'is_array_of_pos_or_zero_ints');
    $selectedunseen  = getval('selectedunseen', [], false, 'is_array_of_pos_or_zero_ints');
    $getrefs         = getval('getrefs', 0, true);

    if (0 < $user) {
        if (is_numeric($user) && !checkperm_user_edit($user)) {
            exit($lang['error-permissiondenied']);
        }
    } else {
        // no user specified so default to the current user
        $user = $userref;
    }

    // It is an acknowledgement so set as seen and get out of here
    if (0 < $seen && enforcePostRequest(true)) {
        message_seen($seen);
        return;
    }

    if (0 < $unseen && enforcePostRequest(true)) {
        message_unseen($unseen);
        return;
    }

    // Acknowledgement all messages then get out of here
    if (0 < $allseen && enforcePostRequest(true)) {
        message_seen_all($allseen);
        return;
    }

    // Purge messages that have an expired TTL then get out of here
    if ('' != getval('purge', '') && enforcePostRequest(true)) {
        message_purge();
        return;
    }

    // Delete all selected messages
    if (count($deleteselusrmsg) > 0 && enforcePostRequest(true)) {
        message_deleteselusrmsg($deleteselusrmsg);
        return;
    }

    // Mark all selected messages as seen
    if (count($selectedseen) > 0 && enforcePostRequest(true)) {
        message_selectedseen($selectedseen);
        return;
    }

    // Mark all selected messages as unseen
    if (count($selectedunseen) > 0 && enforcePostRequest(true)) {
        message_selectedunseen($selectedunseen);
        return;
    }

    // Return list of references of all messages
    if ($getrefs > 0) {
        message_getrefs($getrefs);
        return;
    }

    // Check if there are messages
    $messages = array();
    message_get($messages, $user, true, false);   // note: messages are passed by reference - include expired but not seen in count

    $actioncount = 0;
    $requestcount = 0;
    $researchcount = 0;
    $userfailedjobs = 0;
    $allfailedjobs = 0;

    if ($actions_on) {
        $actioncount = get_user_actions(true);
    }

    if (checkperm("R")) {
        $requestcount = count(get_requests(true, true));
    }

    if (checkperm("r") && $research_request) {
        $researchcount = ps_value(
            "SELECT COUNT(*) value FROM research_request WHERE status = 0",
            array(),
            0
        );
    }

    if ($offline_job_queue) {
        $userfailedjobs = count(job_queue_get_jobs("", STATUS_ERROR, $userref));
    }

    if (checkperm("a")) {
        $allfailedjobs = count(job_queue_get_jobs("", STATUS_ERROR));
    }

    if (
        $actioncount > 0
        || $requestcount > 0
        || $researchcount > 0
        || $userfailedjobs > 0
        || $allfailedjobs > 0
    ) {
        $messages[] = [
            'ref' => 0,
            'actioncount' => $actioncount,
            'requestcount' => $requestcount,
            'researchcount' => $researchcount,
            'failedjobcount' => [
                'user' => $userfailedjobs,
                'all' => $allfailedjobs,
            ],
        ];
    }

    ob_clean(); // just in case we have any stray whitespace at the start of this file
    header('Content-Type: application/json');
    echo json_encode($messages);
    return;
}

?><script>

    var activeSeconds=<?php echo MESSAGE_POLLING_ABSENT_USER_TIMEOUT_SECONDS; ?>;

    var message_timer = null;
    var message_refs = new Array();
    var message_poll_first_run = true;

    var counter = 0;

    var message_counts = {
        messages: 0,
        actions: 0,
        userfailedjobs: 0,
        requests: 0,
        research: 0,
        failedjobs: 0
    };

    var message_read_version = 0;
    var message_read_queue = Promise.resolve();

    var pending_message_reads = new Set();

    function set_message_read_appearance(messageId, read) {
        const row = jQuery('#user_messages tr[data-message-id="' + messageId + '"]');
        row.children('td').slice(1, -1).toggleClass('MessageUnread', !read);
        row.find('.icon-mail, .icon-mail-open').toggleClass('icon-mail-open', read).toggleClass('icon-mail', !read);
        jQuery('#message-list #message' + messageId).toggleClass('unread', !read).removeData('ckey');
    }

    function open_message(messageId, unread, display) {
        if (unread) {
            pending_message_reads.add(messageId);
            set_message_read_appearance(messageId, true);
            update_count_pills();
        }
        // Reconcile with the server in click order, even when several messages are opened quickly.
        message_read_queue = message_read_queue.then(async () => {
            let message;
            try {
                message = await jQuery.post(
                    <?php echo encode_js_value($baseurl_short . 'pages/ajax/message.php'); ?>,
                    {open_message: messageId, ajax: true, <?php echo generateAjaxToken('open_message'); ?>},
                    null,
                    'json'
                );
            } catch (error) {
                if (pending_message_reads.delete(messageId)) {
                    set_message_read_appearance(messageId, false);
                }
                update_count_pills();
                styledalert(<?php echo encode_js_value($lang['error']); ?>, <?php echo encode_js_value($lang['message_open_failed']); ?>);
                return;
            }
            message_read_version++;
            pending_message_reads.delete(messageId);
            message_counts.messages = message.unread_count;
            set_message_read_appearance(messageId, true);
            update_count_pills();
            if (display) {
                display(message);
            }
        }).catch(console.error);
    }

    function update_count_pill(selector, count)
    {
        let pill = jQuery(selector);

        if (count > 0)
            {
            let label = count > 999 ? "999+" : count.toString();
            pill.html(DOMPurify.sanitize(label));
            }
        else
            {
            pill.empty();
            }
    }

    function update_count_pills()
    {
        let usertotalcount = message_counts.actions + message_counts.userfailedjobs;
        let adminsectioncount = message_counts.requests + message_counts.research;
        let systemsectioncount = message_counts.failedjobs;
        let admintotalcount = adminsectioncount + systemsectioncount;

        update_count_pill('span.UserMenuCountPill', usertotalcount);
        update_count_pill('span.ActionCountPill', message_counts.actions);
        const unread = Math.max(0, message_counts.messages - pending_message_reads.size);
        update_count_pill('span.MessageCountPill', unread);
        jQuery('#messages-mark-all-read').toggle(unread > 0);
        update_count_pill('span.FailedJobCountPill', message_counts.userfailedjobs);

        update_count_pill('span.AdminRequestCountPill', message_counts.requests);
        update_count_pill('span.AdminResearchCountPill', message_counts.research);
        update_count_pill('span.AdminFailedJobCountPill', message_counts.failedjobs);

        update_count_pill('span.AdminSectionCountPill', adminsectioncount);
        update_count_pill('span.SystemSectionCountPill', systemsectioncount);
        update_count_pill('span.AdminMenuCountPill', admintotalcount);
    }

    function message_poll()
    {

        if (message_timer != null)
        {
            clearTimeout(message_timer);
            message_timer = null;
        }
        activeSeconds-=<?php echo $message_polling_interval_seconds; ?>;
        <?php
        if ($message_polling_interval_seconds > 0) {
            ?>if(activeSeconds < 0)
            {
                message_timer = window.setTimeout(message_poll,<?php echo $message_polling_interval_seconds; ?> * 1000);
                return;
            }
            <?php
        }
        ?>
        const readVersion = message_read_version;
        jQuery.ajax({
            url: '<?php echo $baseurl; ?>/pages/ajax/message.php?ajax=true',
            type: 'GET',
            success: function(messages, textStatus, xhr) {
                if(xhr.status == 200 && messages && messages.length > 0) {

                    let messagecount = messages.length;
                    let actioncount = 0;
                    let requestcount = 0;
                    let researchcount = 0;
                    let userfailedjobcount = 0;
                    let failedjobcount = 0;

                    if (messages[messages.length - 1]['ref'] == 0) {
                        // The last message is a dummy entry containing notification counts.
                        messagecount--;

                        const countdata = messages[messagecount];

                        actioncount = parseInt(countdata['actioncount']) || 0;
                        requestcount = parseInt(countdata['requestcount']) || 0;
                        researchcount = parseInt(countdata['researchcount']) || 0;

                        if (countdata['failedjobcount']) {
                            userfailedjobcount = parseInt(countdata['failedjobcount']['user']) || 0;
                            failedjobcount = parseInt(countdata['failedjobcount']['all']) || 0;
                        }
                    }

                    if (readVersion === message_read_version && pending_message_reads.size === 0) {
                        message_counts.messages = messagecount;
                    }
                    message_counts.actions = actioncount;
                    message_counts.userfailedjobs = userfailedjobcount;
                    message_counts.requests = requestcount;
                    message_counts.research = researchcount;
                    message_counts.failedjobs = failedjobcount;

                    update_count_pills();

                    if (activeSeconds > 0 || message_poll_first_run) {
                        for(var i = 0; i < messagecount; i++) {
                            var ref = messages[i]['ref'];
                            if (message_poll_first_run)
                                {
                                message_refs.push(ref);
                                continue;
                                }
                            if (message_refs.indexOf(ref)!=-1)
                                {
                                continue;
                                }
                            message_refs.push(ref);
                            var message = nl2br(messages[i]['message']);
                            var url = messages[i]['url'];
                            if(messages[i]['type'] & <?php echo MESSAGE_ENUM_NOTIFICATION_TYPE_USER_MESSAGE ?> && pagename =='user_message' && parseInt(messages[i]['ownerid']) == parseInt(msgto))
                                {
                                // Show the message directly on the page if on user_message.php and communicating with this user
                                showUserMessage(messages[i]['message'],false);
                                }
                            else
                                {
                                // Show message popup if configured
                                <?php
                                if ($user_pref_show_notifications) {
                                    ?>
                                    const messageId = messages[i].message_id;
                                    message_display(message, url, ref, () => open_message(Number(messageId), true));
                                    <?php
                                }
                                ?>                                
                                }                           
                        }
                    }

                } else {
                    if (readVersion === message_read_version && pending_message_reads.size === 0) {
                        message_counts.messages = 0;
                    }
                    message_counts.actions = 0;
                    message_counts.userfailedjobs = 0;
                    message_counts.requests = 0;
                    message_counts.research = 0;
                    message_counts.failedjobs = 0;

                    update_count_pills();
                }
            }
        }).done(function() {
            <?php if ($message_polling_interval_seconds > 0) {
                ?>message_timer = window.setTimeout(message_poll,<?php echo $message_polling_interval_seconds; ?> * 1000);
                <?php
            }
            ?>
            message_poll_first_run = false;
        });

        check_upgrade_in_progress();
    }

    jQuery(document).bind("blur focus focusin focusout load resize scroll unload click dblclick mousedown mouseup mousemove mouseover mouseout mouseenter mouseleave change select submit keydown keypress keyup error",
        function() {
            activeSeconds=<?php echo MESSAGE_POLLING_ABSENT_USER_TIMEOUT_SECONDS; ?>;
        });

    jQuery(document).ready(function () {
        message_poll();
    });

    jQuery(document).on(
        'CentralSpaceLoaded',
        '#CentralSpace, #modal',
        message_poll
    );

    function message_display(message, url, ref, callback)
    {
        if (typeof ref==="undefined")
        {
            ref=new Date().getTime();
        }
        var id='notification-message-' + ref;
        if (jQuery("#" + id).length)        // already being displayed
        {
            return;
        }

    jQuery('div#MessageContainer')
        .append("<div class='MessageBox' style='display: none;' id='" + id + "'>" + nl2br(DOMPurify.sanitize(message)) + "<br />" + message_link(url) + "</div>")
        .after(function()
        {

            var t = window.setTimeout(function()
            {
                jQuery("div#" + id).fadeOut("fast",function()
                    {
                        this.remove()
                    }
                )
            },<?php echo MESSAGE_FADEOUT_SECONDS; ?>000);

            jQuery("div#" + id).show().bind("click",function()
            {
                jQuery("div#" + id).fadeOut("fast", function()
                {
                    jQuery("div#" + id).remove();
                });
                if (typeof callback === 'function') {
                    callback(ref);
                }
            });

            jQuery("div#" + id).bind("mouseenter",function()
            {
                window.clearTimeout(t);
                jQuery("div#" + id).fadeIn("fast");
            });

            jQuery("div#" + id).bind("mouseleave",function()
            {
                window.clearTimeout(t);
                t = window.setTimeout(function()
                {
                    jQuery("div#" + id).fadeOut("fast",function()
                        {
                            this.remove();
                        }
                    )},<?php echo ceil(MESSAGE_FADEOUT_SECONDS / 2); ?>000);
            });
        });
    }
    
    function message_link(url) {
        if (!url) {
            return '';
        }
        const link = document.createElement('a');
        link.className = 'message_link';
        link.href = url;
        link.textContent = <?php echo encode_js_value($lang['link']); ?>;
        return DOMPurify.sanitize(link.outerHTML);
    }

    function message_modal(message, url, ref, owner)
        {
        if (typeof owner==="undefined" || owner=='')
            {
            owner = '<?php echo escape($applicationname); ?>';
            }

        jQuery("#modal_dialog").html("<div class='MessageText'>" + nl2br(DOMPurify.sanitize(message)) + "</div>" + message_link(url));
        jQuery("#modal_dialog").addClass('message_dialog');
        jQuery("#modal_dialog").dialog({
            title: '<?php echo escape($lang['message'] . " " . strtolower($lang["from"])) . " "; ?>' + owner,
            modal: true,
            resizable: false,
            buttons: [{text: "<?php echo escape($lang['ok']); ?>",
                        click: function() {
                        jQuery( this ).dialog( "close" );
                        }}],
            width: (jQuery(window).width() <= 1280) ? jQuery(window).width()*0.7 : 600,
            maxHeight: jQuery(window).height()*0.8,
            draggable: true,
            open: function(event, ui) {
                jQuery('.ui-widget-overlay').bind('click', function(){ jQuery("#modal_dialog").dialog('close'); });
                jQuery( ".ui-dialog-content" ).scrollTop(0);
                },
            close: function( event, ui ) {
                jQuery('#modal_dialog').html('');
                jQuery("#modal_dialog").removeClass('message_dialog');
                },
            classes: {'ui-dialog': 'ui-corner-all no-close'}
            });
                
        }

</script>
