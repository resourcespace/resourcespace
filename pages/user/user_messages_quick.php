<?php

include "../../include/boot.php";
include "../../include/authenticate.php";
$menu_only = getval('menu_only', '') === 'true';
if (!$menu_only) {
    include "../../include/header.php";
}

if (isset($anonymous_login) && $anonymous_login == $username) {
    die($lang["error-permissions-login"]);
}

$messages = array();
message_get($messages, $userref, true, true, "DESC", "created", 10);

?>
<div id="messages-list" class="messages-modal">
    <div class="message-list-header">
        <h1>
            <a href="<?php echo $baseurl . '/pages/user/user_messages.php'; ?>" onClick="return CentralSpaceLoad(this, true);"><?php echo escape($lang["mymessages"]); ?></a>
        </h1>
        <a class="message-compose" href="<?php echo $baseurl . '/pages/user/user_message.php'; ?>" onClick="return CentralSpaceLoad(this, true);">
            <?php echo LINK_PLUS_CIRCLE . escape($lang["new_message"]); ?>
        </a>
    </div>
    <div id="message-list" class="message-list">
    </div>
</div>
<div id="message-detail" class="messages-modal" style="display: none;">
    <h2>
        <a href="#" onclick="show_list();"><?php echo LINK_CARET_BACK . escape($lang["backtomessages"])?></a>
    </h2>
    <div class="message-body">
        <div class="message-full-text"></div>
        <div class="message-reply">
            <a id="reply-link" href="">
                <i class="icon-reply"></i> <?php echo escape($lang["reply"]); ?>
            </a>
        </div>
    </div>
</div>
<script>

    var interval_id = null;

    function quick_message_poll(force_refresh = false) {
        if (jQuery('#messages-list').is(':visible')) {
            if (interval_id === null) {
                interval_id = setInterval(quick_message_poll, 3000);
            }
        } else {
            clearInterval(interval_id);
            interval_id = null;
        }

        const readVersion = message_read_version;
        jQuery.ajax({
            url: '<?php echo $baseurl; ?>/pages/ajax/messages_quick.php?ajax=true',
            type: 'GET',
            cache: !force_refresh,
            ifModified: !force_refresh,
            success: function(data, textStatus, xhr) {
                if (readVersion !== message_read_version || (!force_refresh && textStatus === "notmodified")) {
                    return;
                }
                update_message_list(data);
            },
            error: function(jqXHR, textStatus, errorThrown) {
                console.error('Error fetching messages:', errorThrown);
            }
        });
    }

    function parseLocalDateTime(s) {
        const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/.exec(s);
        if (!m) return NaN;
        const [, y, mo, d, h, mi, se = '0'] = m;
        return new Date(+y, +mo - 1, +d, +h, +mi, +se).getTime();
    }


    function normalize_messages(obj) {
        return Object.entries(obj).map(([id, m]) => ({
            id: Number(id),
            text_preview: m.message_text_preview || '',
            displayname: m.user_details?.fullname || m.user_details?.user_name || '',
            user: m.user_details?.user || false,
            user_profile_image: m.user_profile_image || '',
            unread: m.unread,
            reply: Number(m.reply),
            created: m.created,
            age: m.age,
            ts: m.created?.includes('Z') ||
                m.created?.match(/[+-]\d{2}:\d{2}$/)
                    ? Date.parse(m.created)
                    : parseLocalDateTime(m.created)
        }))
        .sort((a, b) => (a.ts - b.ts) || (a.id - b.id)); // tie-break with id
    }

    function setMessageContents($el, m) {
        $el.toggleClass('unread', m.unread && !pending_message_reads.has(m.id));
        $el.find('.message-username').text(m.displayname);
        $el.find('.message-age').text(m.age);
        $el.find('.message-text').text(m.text_preview);
    }

    function contentKeyOf(m) {
        return [
            m.age, m.unread ? 1 : 0
        ].join('|');
    }


    function update_message_list(message_list) {
        const list = jQuery('#message-list');
        const messages = normalize_messages(message_list);

        const new_ids = new Set(messages.map(m => 'message' + m.id));

        // Remove old/deleted messages
        list.children('.message').each(function () {
            if (!new_ids.has(this.id)) {
                jQuery(this).fadeOut(250, function () { jQuery(this).remove(); });
            }
        });

        if ( messages.length > 0 ) {

            jQuery('.message-nomessages').remove();
            messages.forEach((m, idx) => {
                const domId = 'message' + m.id;
                let $el = jQuery('#' + domId);

                if ($el.length === 0) {
                    // New message
                    $el = jQuery('<button/>', {type: 'button'})
                            .attr('id', domId)
                            .on('click', () => show_quick_message(m.id, m.reply))
                            .addClass('message');
                    $el.append(jQuery('<span class="message-icon" aria-hidden="true">'));

                    if (m.user) {
                        if (m.user_profile_image != '') {
                            $el.find('.message-icon').append(jQuery('<img />', {src: m.user_profile_image, alt: ''}));
                        } else {
                            $el.find('.message-icon').append('<span class="icon-user-round">')
                        }
                    } else {
                        $el.find('.message-icon').append('<span class="icon-settings">');
                    }

                    $el.append(
                        jQuery('<span class="message-container">')
                            .append(jQuery('<span class="message-username">'))
                            .append(jQuery('<span class="message-age">'))
                            .append(jQuery('<span class="message-text">'))
                    );
                    
                    setMessageContents($el, m);
                    $el.data('ckey', contentKeyOf(m));

                    list.prepend($el);

                } else {
                    // Existing message
                    var newKey = contentKeyOf(m);
                    var oldKey = $el.data('ckey');

                    if (newKey !== oldKey) {
                        setMessageContents($el, m);
                        $el.data('ckey', newKey);
                    }

                }

            });

            let viewall = jQuery('.message-viewall');

            if (viewall.length === 0) {
                // Append view all button to message list
                list.append(jQuery('<div class="message-viewall">' + 
                                '<a id="viewall-link" href="<?php echo generateURL($baseurl . '/pages/user/user_messages.php', ['per_page_list' => 99999]); ?>" onClick="return CentralSpaceLoad(this, true);">' + 
                                '<i class="icon-mail"></i> <?php echo escape($lang["viewallmessages"]); ?>' + 
                                '</a></div>'));
            }

        } else {
            list.html('<div class="message-nomessages"><?php echo escape($lang['mymessages_youhavenomessages']); ?></div>');
        }
    }

    function show_quick_message(messageId, reply) {
        const unread = jQuery('#message-list #message' + messageId).hasClass('unread');
        open_message(messageId, unread, function (response) {
            const link = message_link(response.url);
            jQuery(".message-full-text").html(nl2br(DOMPurify.sanitize(response.message)) + (link ? '<br><br>' + link : ''));

            if (reply === 1) {
                jQuery("#reply-link").attr('href','<?php echo $baseurl_short . "pages/user/user_message.php?msgto="; ?>' + response.owner);
                jQuery(".message-reply").show();
            } else {
                jQuery("#reply-link").attr('href','');
                jQuery(".message-reply").hide();
            }

            jQuery('#messages-list').fadeOut(200, function() {
                jQuery('#message-detail').fadeIn(200);
            });
        });
    }

    function show_list() {
        jQuery('#message-detail').fadeOut(200, function() {
            jQuery('#messages-list').fadeIn(200, function() {
                quick_message_poll(true);
                jQuery(".message-full-text").html("");
            });
        });
        
    }

    jQuery('#messages-list').closest('[data-menu-panel]').one('menuclosing', function () {
        clearInterval(interval_id);
        interval_id = null;
    });
    jQuery(document).ready(function () {
        quick_message_poll(true);
    });

</script>

<?php

if (!$menu_only) {
    include "../../include/footer.php";
}
