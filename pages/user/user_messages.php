<?php

include "../../include/boot.php";
include "../../include/authenticate.php";

if (isset($anonymous_login) && $anonymous_login == $username) {
    die($lang["error-permissions-login"]);
}

$offset = getval("offset", 0, true);
$msg_order_by = getval("msg_order_by", getval("saved_msg_order_by", "created"));
rs_setcookie('saved_msg_order_by', $msg_order_by);
$sort = getval("sort", getval("saved_msg_sort", "DESC"));
rs_setcookie('saved_msg_sort', $sort);
$revsort = ($sort == "ASC") ? "DESC" : "ASC";
$per_page = getval("per_page_list", get_per_page_cookie(), true);
set_per_page_cookie($per_page);

global $user_preferences;

if (getval("allseen", "") != "") {
    // Acknowledgement all messages
    message_seen_all($userref);
}

include "../../include/header.php";
render_user_page_header($lang['mymessages'], description: $lang['mymessages_introtext'], help: 'user/messages');
?>
<div class="main-content">
    <div class="VerticalNav">
        <ul>
            <?php if ($user_preferences) { ?>
                <li>
                    <a href="<?php echo escape(generateURL($baseurl_short . 'pages/user/user_preferences.php', ['section' => 'UserPreferenceMessageSection'])); ?>"
                        onclick="return CentralSpaceLoad(this, true);">
                        <?php echo LINK_CARET . "&nbsp;" . escape($lang["userpreferences"]); ?>
                    </a>
                </li>
                <li>
                    <a href="<?php echo $baseurl_short?>pages/user/user_message.php" onClick="return CentralSpaceLoad(this,true);">
                        <?php echo LINK_PLUS_CIRCLE . escape($lang["new_message"]); ?>
                    </a>
                </li>
            <?php }

            $messages = [];
            if (!message_get($messages, $userref, true, true, $sort, $msg_order_by)) {
                ?>
        </ul>
    </div>
    <p><?php echo escape($lang['mymessages_youhavenomessages']); ?></p>
</div>
                <?php
                include "../../include/footer.php";
                return;
            }

            $results = count($messages);
            $offset = clamp_list_offset((int) $offset, (int) $per_page, $results);
            $totalpages = ceil($results / $per_page);
            $curpage = floor($offset / $per_page) + 1;

            $unread = false;
            foreach ($messages as $message) {
                if ($message['seen'] == 0) {
                    $unread = true;
                    break;
                }
            }

            if ($unread) { ?>
                <li id="messages-mark-all-read">
                    <a href="<?php echo generateURL("{$baseurl_short}pages/user/user_messages.php", ['allseen' => $userref]); ?>" onclick="return CentralSpaceLoad(this,true);">    <?php echo LINK_CARET . "&nbsp;" . escape($lang['mymessages_markallread']); ?>
                    </a>
                </li>
            <?php } ?>
        </ul>
    </div> <!-- End of VerticalNav -->

    <?php
    $url = $baseurl_short . "pages/user/user_messages.php?paging=true&msg_order_by=" . urlencode($msg_order_by) . "&sort=" . urlencode($sort);
    ?>
 
    <div class="TopInpageNav">
        <div class="TopInpageNavLeft">
            <div class="InpageNavLeftBlock"><?php echo escape($lang["resultsdisplay"])?>:
                <?php
                for ($n = 0; $n < count($list_display_array); $n++) {
                    if ($per_page == $list_display_array[$n]) { ?>
                        <span class="Selected"><?php echo escape($list_display_array[$n]) ?></span>
                        <?php
                    } else { ?>
                        <a href="<?php echo $url; ?>&per_page_list=<?php echo urlencode($list_display_array[$n])?>" onClick="return CentralSpaceLoad(this);">
                            <?php echo escape($list_display_array[$n]) ?>
                        </a>
                        <?php
                    } ?>&nbsp;|
                    <?php
                }

                if ($per_page == 99999) { ?>
                    <span class="Selected"><?php echo escape($lang["all"])?></span>
                    <?php
                } else { ?>
                    <a href="<?php echo $url; ?>&per_page_list=99999" onClick="return CentralSpaceLoad(this);">
                        <?php echo escape($lang["all"])?>
                    </a>
                    <?php
                }
                ?>
            </div>
        </div>
        <?php pager(false); ?>
        <div class="clearerleft"></div>
    </div>

    <div class="ListViewBulkActions">
        <span id="messages-delete-selected" class="DisabledLink">
            <i class="icon-trash-2"></i><?php echo escape($lang["action-delete"]); ?>
                </span>
        <span id="messages-mark-selected-read" class="DisabledLink">
            <i class="icon-mail-open"></i><?php echo escape($lang["mymessages_markread"]); ?>
                </span>
        <span id="messages-mark-selected-unread" class="DisabledLink">
            <i class="icon-mail"></i><?php echo escape($lang["mymessages_markunread"]); ?>
                </span>
    </div>

    <div class="Listview" id="user_messages">
        <table class="ListviewStyle">
            <tr class="ListviewTitleStyle">
                <th><input type="checkbox" id="messages-select-all"></th>
                <th>
                    <a href="<?php echo $baseurl_short?>pages/user/user_messages.php?offset=0&msg_order_by=created&sort=<?php echo urlencode($revsort)?>" onClick="return CentralSpaceLoad(this);">
                        <?php echo escape($lang["created"])?>
                    </a>
                    <?php if ($msg_order_by == "created") { ?>
                        <div class="<?php echo urlencode($sort)?>">&nbsp;</div>
                    <?php } ?>
                </th>
                <th>
                    <a href="<?php echo $baseurl_short?>pages/user/user_messages.php?offset=0&msg_order_by=from&sort=<?php echo urlencode($revsort)?>" onClick="return CentralSpaceLoad(this);">
                        <?php echo escape($lang["from"])?>
                    </a>
                    <?php if ($msg_order_by == "from") { ?>
                        <div class="<?php echo urlencode($sort)?>">&nbsp;</div>
                    <?php } ?>
                </th>
                <th>
                    <a href="<?php echo $baseurl_short?>pages/user/user_messages.php?offset=0&msg_order_by=fullname&sort=<?php echo urlencode($revsort)?>" onClick="return CentralSpaceLoad(this);">
                        <?php echo escape($lang["fullname"])?>
                    </a>
                    <?php if ($msg_order_by == "fullname") { ?>
                        <div class="<?php echo urlencode($sort)?>">&nbsp;</div>
                    <?php } ?>
                </th>
                <?php if ($messages_actions_usergroup) { ?>
                    <th><?php echo escape($lang["property-user_group"]); ?></th>
                <?php } ?>
                <th>
                    <a href="<?php echo $baseurl_short?>pages/user/user_messages.php?offset=0&msg_order_by=message&sort=<?php echo urlencode($revsort)?>" onClick="return CentralSpaceLoad(this);">
                        <?php echo escape($lang["message"])?>
                    </a>
                    <?php if ($msg_order_by == "message") { ?>
                        <div class="<?php echo urlencode($sort)?>">&nbsp;</div>
                    <?php } ?>
                </th>
                <th>
                    <a href="<?php echo $baseurl_short?>pages/user/user_messages.php?offset=0&msg_order_by=expires&sort=<?php echo urlencode($revsort)?>" onClick="return CentralSpaceLoad(this);">
                        <?php echo escape($lang["expires"])?>
                    </a>
                    <?php if ($msg_order_by == "expires") { ?>
                        <div class="<?php echo urlencode($sort)?>">&nbsp;</div>
                    <?php } ?>
                </th>
                <th>
                    <a href="<?php echo $baseurl_short?>pages/user/user_messages.php?offset=0&msg_order_by=seen&sort=<?php echo urlencode($revsort)?>" onClick="return CentralSpaceLoad(this);">
                        <?php echo escape($lang["seen"])?>
                    </a>
                    <?php if ($msg_order_by == "seen") { ?>
                        <div class="<?php echo urlencode($sort)?>">&nbsp;</div>
                    <?php } ?>
                </th>
                <th><div class="ListTools"><?php echo escape($lang["tools"])?></div></th>
            </tr>
            <?php
            for ($n = $offset; (($n < count($messages)) && ($n < ($offset + $per_page))); $n++) {
                $message = $messages[$n]["message"];
                // Full message is retrieved via api to avoid long messages killing the page
                if (mb_strlen($message) > 100) {
                    $message = mb_strcut($messages[$n]["message"], 0, 70) . "...";
                }
                $message = strip_tags_and_attributes($message);
                $message = nl2br($message);
                // Attempt to tidy up message text for action dates / expiry notification messages with embedded links.
                $div_pos = mb_strpos($message, '<div');
                if ($div_pos !== false) {
                    $message = mb_substr($message, 0, $div_pos);
                    $message = str_replace(array('<p>', '</p>'), '', $message);
                }
                $unread_css = ($messages[$n]["seen"] == 0 ? " MessageUnread" : "");
                $userbyname = get_user_by_username($messages[$n]["owner"]);
                $user = get_user($userbyname);
                if (!$user) {
                    $user = array('fullname' => $applicationname,'groupname' => '');
                }
                $sender = trim($user['fullname'] ?? '') !== '' ? $user['fullname'] : $user['username'];
                ?>
                <tr data-message-id="<?php echo (int) $messages[$n]['message_id']; ?>">
                    <td><input type="checkbox" class="message-checkbox" data-message="<?php echo (int)$messages[$n]['ref'];?>" id="message-checkbox-<?php echo (int)$messages[$n]['ref'];?>"></td>
                    <td class="SingleLine<?php echo $unread_css; ?>"><?php echo nicedate($messages[$n]["created"], true, true, true); ?></td>
                    <td class="<?php echo $unread_css; ?>"><?php echo escape((string)$messages[$n]["owner"]); ?></td>
                    <td class="SingleLine<?php echo $unread_css; ?>"><?php echo escape($sender); ?></td>
                    <?php if ($messages_actions_usergroup) { ?>
                        <td class="<?php echo $unread_css; ?>"><?php echo $user['groupname']; ?></td>
                    <?php } ?>
                    <td class="<?php echo $unread_css; ?>">
                        <a href="#Header" data-sender="<?php echo escape($sender); ?>"
                            onclick="show_message(<?php echo (int) $messages[$n]['message_id']; ?>, this.dataset.sender); return false;"><?php echo $message; ?></a>
                    </td>
                    <td class="SingleLine<?php echo $unread_css; ?>"><?php echo nicedate($messages[$n]["expires"]); ?></td>
                    <td class="<?php echo $unread_css; ?>"><?php echo $messages[$n]["seen"] == 0 ? '<i class="icon-mail"></i>' : '<i class="icon-mail-open"></i>'; ?></td>
                    <td>
                        <div class="ListTools">
                            <?php
                            if ($messages[$n]["type"] & MESSAGE_ENUM_NOTIFICATION_TYPE_USER_MESSAGE) {
                                $replyurl = $baseurl_short . "pages/user/user_message.php?msgto=" . (int)$messages[$n]["ownerid"];
                                ?>
                                <a href="<?php echo $replyurl; ?>"><?php echo '<i class="icon-reply"></i>&nbsp;' . escape($lang["reply"]); ?></a>
                                <?php
                            }

                            if ($messages[$n]["url"] != "") { ?>
                                <a href="<?php echo escape($messages[$n]["url"]); ?>"><?php echo '<i class="icon-link"></i>&nbsp;' . escape($lang["link"]); ?></a>
                                <?php
                            } ?> 
                        </div>
                    </td>
                </tr>
            <?php } ?>
        </table>
    </div>
</div>

<script>
    // Array of selected message refs
    if (typeof selected_messages == 'undefined')
        {
        var selected_messages = [];
        }
 
    // Select all messages ticked
    if (typeof select_all_checkbox == 'undefined')
        {
        var select_all_checkbox = false;
        }
 
    jQuery(document).ready(function()
        {
        // Selecting and deselecting all messages shown
        jQuery("#messages-select-all").click(function(e)
            {
            var input = e.target;
            var input_checked = jQuery(input).prop("checked");
            
            if (!input_checked)
                {
                jQuery('.message-checkbox').prop('checked', false);
                selected_messages = [];
                select_all_checkbox = false;
                display_message_actions(false);
                }
            else
                {
                jQuery('.message-checkbox').prop('checked', true);
                
                jQuery('.message-checkbox').each(function() {
                    var message_ref = jQuery(this).data('message');
                    selected_messages.push(message_ref);
                });

                display_message_actions(selected_messages.length > 0);
                select_all_checkbox = true;
                }
            });
 
        // Selecting and deselecting a single message
        jQuery(".message-checkbox").click(function(e)
            {
            var input = e.target;
            var input_checked = jQuery(input).prop("checked");
            var message_ref = jQuery(input).data("message");
            var message_array_index = selected_messages.indexOf(message_ref);
 
            if (!input_checked)
                {
                // Unticked, remove from array
                if (message_array_index >= 0)
                    {
                    selected_messages.splice(message_array_index,1);
                    }
                }
            else
                {
                // Ticked, add to array
                if (message_array_index < 0)
                    {
                    selected_messages.push(message_ref);
                    }
                }
 
            display_message_actions(selected_messages.length > 0);
            });
        
        jQuery("#messages-select-all").prop("checked", select_all_checkbox);
        tick_selected_messages();
        });
      
    function display_message_actions(show)
        {
        if (show == true)
            {
            jQuery(".ListViewBulkActions span").removeClass("DisabledLink"); 
            jQuery('.ListViewBulkActions').children().click(function(e){
                
                if (e.currentTarget.id === 'messages-delete-selected') {
                    jQuery.post('<?php echo $baseurl; ?>/pages/ajax/message.php', 
                        {
                            deleteselusrmsg: selected_messages,
                            <?php echo generateAjaxToken('delete_messages')?>
                        },
                        function() {message_poll();CentralSpaceLoad('',true);}
                    );
                } else if (e.currentTarget.id === 'messages-mark-selected-read') {
                    jQuery.post('<?php echo $baseurl; ?>/pages/ajax/message.php',
                        {
                            selectedseen: selected_messages, 
                            <?php echo generateAjaxToken('seen_messages')?>
                        },
                        function() {message_poll();CentralSpaceLoad('',true);}
                    );
                } else if (e.currentTarget.id === 'messages-mark-selected-unread') {
                    jQuery.post('<?php echo $baseurl; ?>/pages/ajax/message.php',
                        {
                            selectedunseen: selected_messages, 
                            <?php echo generateAjaxToken('unseen_messages')?>
                        }, 
                        function() {message_poll();CentralSpaceLoad('',true);}
                    );
                } 
                jQuery('.message-checkbox').prop('checked', false);
                selected_messages = [];
                select_all_checkbox = false;
                display_message_actions(false);
                window.history.pushState('/pages/user/user_messages.php', 'user_messages.php', '<?php echo $baseurl?>/pages/user/user_messages.php');
                e.stopImmediatePropagation(); 
            });  
           }
        else
            {
           jQuery(".ListViewBulkActions span").addClass("DisabledLink");
            }
        }
 
    function tick_selected_messages()
        {
        // Tick messages that have been selected
        for (i = 0; i < selected_messages.length; i++)
            {
            var tickbox = "message-checkbox-" + selected_messages[i];
            if (document.getElementById(tickbox) != null)
                {
                document.getElementById(tickbox).checked = true;
                }
            }
        display_message_actions(selected_messages.length > 0);
        }

    function show_message(ref, sender) {
        const unread = jQuery('#user_messages tr[data-message-id="' + ref + '"] .MessageUnread').length > 0;
        open_message(ref, unread, function (message) {
            message_modal(message.message, message.url, ref, sender);
        });
    }

</script>

<?php

include "../../include/footer.php";
