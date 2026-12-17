<?php
include '../../../include/boot.php';
include '../../../include/authenticate.php';

require_once __DIR__ . '/../include/emu_functions.php';

$irn = emu_visible_irn((int) getval('ref', 0, false, 'is_positive_int_loose'));
if ($irn === null || $irn !== (int) getval('irn', 0, false, 'is_positive_int_loose')) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

require_once __DIR__ . '/../include/emu_api.php';
$emu_rs_mappings = plugin_decode_complex_configs($emu_rs_saved_mappings);
$emu_data        = get_emu_data($emu_api_server, $emu_api_server_port, array($irn), $emu_rs_mappings);

include '../../../include/header.php';
?>

<h2>EMu Object details</h2>
<div id="EmuObjectDetailContainer" class='Listview'>
    <table>
        <?php
        if (isset($emu_data[$irn])) {
            foreach ($emu_data[$irn] as $key => $value) {
                ?>
                <tr> 
                    <td><strong><?php echo escape((string) $key); ?></strong></td>
                    <td><?php echo escape((string) emu_convert_to_atomic($value)); ?></td>
                </tr>
                <?php
            }
        }
        ?>
    </table>
</div>

<?php
include '../../../include/footer.php';
