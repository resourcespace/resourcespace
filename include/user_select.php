<?php

if (is_anonymous_user()) {
    return;
}

# AJAX user selection.

if (!isset($userstring)) {
    $userstring = "";
}

// $autocomplete_user_scope needs to be set if we have more than one user select field on a page
if (!isset($autocomplete_user_scope)) {
    $autocomplete_user_scope = "";
}

?>
<table class="user_select_table" cellpadding="0" cellspacing="0">
    <!-- autocomplete -->
    <tr>
        <td>
            <input type="text" class="<?php echo !empty($user_select_internal) ? 'stdwidth' : 'medwidth'; ?>"
                id="<?php echo escape($autocomplete_user_scope); ?>autocomplete" name="autocomplete_parameter"
                <?php if (isset($user_select_placeholder)) { ?>
                    placeholder="<?php echo escape($user_select_placeholder); ?>"
                <?php } else { ?>
                    value="<?php echo escape($lang['starttypingusername']); ?>" onpaste="return false;"
                    onfocus="if (this.value === this.defaultValue) this.value = '';"
                    onblur="if (this.value === '') this.value = this.defaultValue;"
                <?php } ?> />
        </td>
        <?php if (empty($user_select_internal)) { ?>
            <td>
                <input id="<?php echo escape($autocomplete_user_scope); ?>adduserbutton" type="button" value="+"
                    aria-label="<?php echo escape($lang['add']); ?>" class="medcomplementwidth"
                    onclick="<?php echo escape($autocomplete_user_scope); ?>addUser();" />
            </td>
        <?php } ?>
    </tr>

    <?php if (isset($single_user_select_field_id)) { ?>
        <tr>
            <td colspan="2" align="left">
                <input type="text" readonly="readonly" class="stdwidth" name="<?php echo escape($autocomplete_user_scope); ?>users" id="<?php echo escape($autocomplete_user_scope); ?>users" value="<?php
                if (isset($single_user_select_field_value)) {
                    $found_single_user_select_field_value = ps_value("select username as value from user where ref=?", array("s",$single_user_select_field_value), '');
                    echo escape($found_single_user_select_field_value);
                }
                ?>" />

                <?php if (isset($found_single_user_select_field_value) && $found_single_user_select_field_value != '') { ?>
                    <script>jQuery("#<?php echo escape($autocomplete_user_scope); ?>adduserbutton").attr('value', '<?php echo escape($lang["clearbutton"]); ?>');</script>
                <?php } ?>

                <input type="hidden" id="<?php echo escape($single_user_select_field_id); ?>" name="<?php echo escape($single_user_select_field_id); ?>" value="<?php
                if (isset($single_user_select_field_value)) {
                    echo escape($single_user_select_field_value);
                } ?>" />
            </td>
        </tr>
    <?php } else { ?>
        <!-- user string -->
        <tr>
            <td colspan="2" align="left">
                <textarea
                    aria-label="<?php echo escape($lang['share-selected-recipients']); ?>"
                    rows=6
                    class="stdwidth"
                    name="<?php echo escape($autocomplete_user_scope); ?>users"
                    id="<?php echo escape($autocomplete_user_scope); ?>users"
                    onChange="this.value=this.value.replace(/[^,] /g,function replacespaces(str) {return str.substring(0,1) + ', ';});"
                ><?php echo escape($userstring); ?></textarea>
            </td>
        </tr>
        <?php
    }
    ?>
</table>

<script type="text/javascript">
    function <?php echo escape($autocomplete_user_scope); ?>addUser(event, ui) {
        var username = document.getElementById("<?php echo escape($autocomplete_user_scope); ?>autocomplete").value;
        var users = document.getElementById("<?php echo escape($autocomplete_user_scope); ?>users");

        if (typeof ui !== 'undefined') {
            username = ui.item.value;
        }
        
        if (username.indexOf("<?php echo escape($lang["group"]); ?>") != -1) {
            if ((confirm("<?php echo escape($lang["confirmaddgroup"]); ?>")) == false) {
                return false;
            }
            
        }

        if (username.indexOf("<?php echo escape($lang["groupsmart"]); ?>") != -1) {
            if ((confirm("<?php echo escape($lang["confirmaddgroupsmart"]); ?>")) == false) {
                return false;
            }
        }

        <?php if (isset($single_user_select_field_id)) { ?>
            var user_ref = '';
            jQuery.ajax({
                url: '<?php echo $baseurl; ?>/pages/ajax/autocomplete_user.php?getuserref=' + username,
                type: 'GET',
                async: false,
                success: function(ref, textStatus, xhr) {
                    if (xhr.status == 200 && ref > 0) {
                        user_ref=ref;
                    }
                }
            });

            var single_user_field = document.getElementById("<?php echo escape($single_user_select_field_id); ?>");
            single_user_field.value = user_ref;
            users.value = '';

            if (user_ref == '') {
                username = '';
                jQuery("#<?php echo escape($autocomplete_user_scope); ?>adduserbutton").attr('value', '+');
            } else {
                jQuery("#<?php echo escape($autocomplete_user_scope); ?>adduserbutton").attr('value', '<?php echo escape($lang["clearbutton"]); ?>');
            }
            <?php
            if (isset($single_user_select_field_onchange)) {
                echo $single_user_select_field_onchange;
            }
        }
        ?>

        if (username != "") {
            if (users.value.length != 0) {
                users.value += ", ";}
            users.value += username;
         }
            
        document.getElementById("<?php echo escape($autocomplete_user_scope); ?>autocomplete").value = "";
        
        return false;
    }

    <?php
    # Limit results - default is users, groups and smart groups.
    $limit_results = '';
    if (isset($single_user_select_field_id)) {
        $limit_results = '?nogroups=true';
    } elseif (isset($no_smart_groups)) {
        $limit_results = '?nosmartgroups=true';
    }
    ?>

    jQuery(document).ready(function () {
        jQuery('#<?php echo escape($autocomplete_user_scope); ?>autocomplete').autocomplete({
            <?php if (isset($user_select_placeholder)) { ?>
            appendTo: jQuery('#<?php echo escape($autocomplete_user_scope); ?>autocomplete').closest('.Question'),
            <?php } ?>
            source: "<?php echo $baseurl; ?>/pages/ajax/autocomplete_user.php<?php echo escape($limit_results); ?>",
            select: <?php echo escape($autocomplete_user_scope); ?>addUser,
            classes: {
                "ui-autocomplete": "userselect"
            }
        });
    });
</script>