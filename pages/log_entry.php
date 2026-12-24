<?php

include __DIR__ . '/../include/boot.php';
include __DIR__ . '/../include/authenticate.php';

$logref = (int) getval('ref', 0, false, 'is_positive_int_loose');
[$log_entry, $change] = get_resource_log_entry($logref);
$back = generateURL($baseurl_short . 'pages/log.php', get_search_params(), ['ref' => $log_entry['resource']]);
?>
<div class="RecordBox">
    <div class="RecordPanel">
        <div class="RecordHeader">
            <p>
                <a href="<?php echo escape($back); ?>" onclick="return ModalLoad(this, true);">
                    <?php echo LINK_CARET_BACK . escape($lang['back']); ?>
                </a>
            </p>
            <div class="backtoresults">
                <a href="#" onclick="ModalClose();" class="closeLink icon-x" title="<?php echo escape($lang['close']); ?>"></a>
            </div>
            <h1><?php echo escape($lang['log-reference'] . ' ' . $logref); ?></h1>
        </div>
    </div>
    <div class="BasicsBox">
        <div class="Listview">
            <table class="ListviewStyle">
                <tr class="ListviewTitleStyle">
                    <th><?php echo escape($lang['log_column']); ?></th>
                    <th><?php echo escape($lang['log_value']); ?></th>
                </tr>
                <?php render_resource_log_entry_rows($log_entry, (bool) $change); ?>
            </table>
        </div>
    </div>
</div>
