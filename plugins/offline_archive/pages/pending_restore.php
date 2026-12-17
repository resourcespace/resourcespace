<?php

include '../../../include/boot.php';
include '../../../include/authenticate.php';
require_once __DIR__ . '/../include/offline_archive_functions.php';

if (!checkperm('i')) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

if (isset($_GET['remove']) && !enforcePostRequest(false)) {
    exit;
}
if (isset($_POST['remove']) && enforcePostRequest(false)) {
    if (!is_positive_int_loose($_POST['remove'])) {
        http_response_code(400);
        exit;
    }
    if (offline_archive_cancel_restore((int) $_POST['remove'])) {
        $resulttext = $lang['offline_archive_resources_restore_cancel_confirmed'];
    }
}

$title_field = "field".$view_title_field;
$pendingrestores=ps_query("SELECT ref, $title_field, file_size FROM resource WHERE pending_restore='1'");


include '../../../include/header.php';

render_admin_page_header($lang['offline_archive_restore_pending'], [
    ['title' => $lang['teamcentre'], 'href' => $baseurl_short . 'pages/team/team_home.php'],
    ['title' => $lang['offline_archive_administer_archive'], 'href' => $baseurl_short . 'plugins/offline_archive/pages/administer_archive.php'],
    ['title' => $lang['offline_archive_restore_pending']],
]);
?>
<div class="main-content">
<?php

if (isset($resulttext))
    {
    echo "<div class=\"projectSaveStatus\">" . escape($resulttext) . "</div>";
    }
?>

<form id="cancel_restore_form" name="form1" method="post"
      action="<?php echo escape($baseurl); ?>/plugins/offline_archive/pages/pending_restore.php">
<?php generateFormToken('cancel_restore_form'); ?>
<input type="hidden" name="remove" id="remove" value="">
<?php if ($pendingrestores === []) { ?>
    <p><?php echo escape($lang['noresourcesfound']); ?></p>
<?php } else { ?>
<div class="Listview">
    <table id="offline_archive_table" class="ListviewStyle offline_archive_table">
        <tr class="ListviewTitleStyle">
            <th style="width:150px"><?php echo  escape($lang['property-reference']); ?></th>
            <th><?php echo escape($lang['property-title']); ?></th>
            <th><?php echo escape($lang['offline_archive_archive_ref']); ?></th>
            <th><?php echo escape($lang["tools"]); ?><th>
        </tr>
        <?php
        foreach ($pendingrestores as $pendingrestore)
            {
            $ref=$pendingrestore['ref'];
            $archivecode = get_data_by_field($ref,$offline_archive_archivefield);
            $tdlink = "<a href='"  . generateURL($baseurl_short . "?r=" . $ref) . "' onclick='return ModalLoad(this,true)'>%%TEXT%%</a>";
            ?>
            <tr>
                <td><?php echo str_replace("%%TEXT%%", (int)$ref,$tdlink);?></td>
                <td><?php echo str_replace("%%TEXT%%",escape($pendingrestore[$title_field]),$tdlink);?></td>
                <td><?php echo escape($archivecode);?></td>
                <td>
                    <a href="#" onclick="
                        if (confirm(<?php echo escape(encode_js_value($lang['offline_archive_cancel_confirm'])); ?>)) {
                            const form = document.getElementById('cancel_restore_form');
                            form.elements.namedItem('remove').value = <?php echo (int) $ref; ?>;
                            CentralSpacePost(form, true);
                        }
                        return false;">
                        <?php echo LINK_CARET . escape($lang['offline_archive_cancel_restore']); ?>
                    </a>
                </td>
            </tr>
            <?php
            }
        ?>
    </table>
</div>
<?php } ?>

</form>
</div>
<?php
include '../../../include/footer.php';
