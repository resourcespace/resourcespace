<?php

include '../../include/boot.php';
include '../../include/authenticate.php';

$resource_id = (int) getval('ref', 0, true);
$field_id = (int) getval('field', 0, true);
$field_log_records = get_field_history($resource_id, $field_id);
if ($field_log_records === null) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

include '../../include/header.php';

$field_title = getval('field_title', '');
$url = generateURL($baseurl_short . 'pages/view.php', ['ref' => $resource_id, 'search' => getval('search', '')]);
?>
<p>
    <a href="<?php echo escape($url); ?>" onClick="return CentralSpaceLoad(this,true);"><?php echo LINK_CARET_BACK . escape($lang['backtoresourceview']); ?></a>
</p>
<div class="BasicsBox">
    <h1><?php echo escape(str_replace('%fieldtitle%', $field_title, $lang['track_field_history_field_history_page_title'])); ?></h1>
    <div class="clearerleft"></div>
    <div class="Listview">
        <table id="track_field_history_table" class="ListviewStyle">
            <tr class="ListviewTitleStyle">
                <th width="10%"><?php echo escape($lang['date']); ?></th>
                <th width="10%"><?php echo escape($lang['user']); ?></th>
                <th><?php echo escape($lang['track_field_history_change']); ?></th>
            </tr>
            <?php
            if ($field_log_records === []) { ?>
                <tr><td colspan="10"><b><?php echo escape($lang['track_field_history_error_no_records']); ?></b></td></tr>
            <?php }

            foreach ($field_log_records as $field_log_record) {
                ?>
                <tr>
                    <td nowrap><?php echo nicedate($field_log_record['date'], true, true, true); ?></td>
                    <td><?php echo escape($field_log_record['user']); ?></td>
                    <td><?php echo nl2br(escape(strip_tags($field_log_record['diff']))); ?></td>
                </tr>
                <?php
            }
            ?>
        </table>
    </div>
</div>
<?php
include '../../include/footer.php';
?>
