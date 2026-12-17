<?php

require_once __DIR__ . '/../include/emu_functions.php';

function HookEmuViewRenderfield($field, $resource)
{
    global $baseurl, $emu_irn_field;

    if ($field['ref'] != $emu_irn_field || !isset($resource['ref'])) {
        return false;
    }

    $irn = emu_visible_irn((int) $resource['ref']);
    if ($irn === null || (string) $field['value'] !== (string) $irn) {
        return false;
    }
    $url = generateURL($baseurl . '/plugins/emu/pages/emu_object_details.php', [
        'ref' => $resource['ref'],
        'irn' => $irn,
    ]);
    ?>
    <div class="itemNarrow">
        <h3><?php echo escape($field['title']); ?></h3>
        <p>
            <a href="<?php echo escape($url); ?>"><?php echo escape($field['value']); ?></a>
        </p>
    </div>
    <?php
    return true;
}
