<script>
function downloadImageBankFile(element)
    {
    event.preventDefault();

    var form = jQuery('<form id="downloadImageBankFile"></form>')
        .attr("action", "<?php echo $baseurl; ?>/plugins/image_banks/pages/download.php")
        .attr("method", "get");

    form.append(jQuery("<input></input>").attr("type", "hidden").attr("name", "file").attr("value", element.href));
    form.append(jQuery("<input></input>").attr("type", "hidden").attr("name", "id").attr("value", jQuery(element).data("id")));
    form.append(jQuery('<input>', {type: 'hidden', name: 'image_bank_provider_id',
        value: <?php echo encode_js_value((int) $image_bank_provider_id); ?>}));

    form.appendTo('body').submit().remove();
    }

function createNewResource(event, element) {
    event.preventDefault();
    runImageBankImport([element]);
}

function importImageBankPage(button) {
    const results = button.closest('.image-bank-toolbar').nextElementSibling;
    runImageBankImport(Array.from(results.querySelectorAll('.image-bank-import')), button);
}

async function runImageBankImport(links, bulkButton) {
    if (!links.length || document.getElementById('image-bank-import-progress')) {
        return;
    }

    const status = jQuery('<span>').text(<?php echo encode_js_value($lang['pleasewait']); ?>);
    const processing = jQuery('<div>', {id: 'image-bank-processing-status', role: 'status'});
    const progress = jQuery('<div>', {id: 'image-bank-import-progress'}).append(
        jQuery('<i>', {class: 'icon-loader-circle lucide--spin', 'aria-hidden': 'true'}),
        ' ', status, processing
    ).dialog({
        title: <?php echo encode_js_value($lang['image_banks_importing_resource']); ?>,
        classes: {'ui-dialog': 'ui-corner-all no-close'},
        width: Math.min(360, document.documentElement.clientWidth - 32),
        modal: true,
        closeOnEscape: false,
        draggable: false,
        resizable: false
    });
    progress.dialog('widget').attr('aria-modal', 'true');
    CentralSpaceShowProcessing(0, '', processing);

    const messages = new Set();
    let imported = 0;
    let resource;
    try {
        for (const [index, link] of links.entries()) {
            if (bulkButton) {
                status.text(<?php echo encode_js_value($lang['image_banks_importing_page']); ?>
                    .replace('%CURRENT%', index + 1).replace('%TOTAL%', links.length));
            }
            try {
                const response = await requestImageBankImport(link);
                resource = response?.data?.new_resource_ref;
                if (!resource) {
                    throw new Error();
                }
                imported++;
                if (bulkButton) {
                    // Leave failed results available for a retry without offering the successful imports again.
                    link.remove();
                }
                if (response.data.license_warning) {
                    messages.add(response.data.license_warning);
                }
            } catch (error) {
                messages.add(error.responseJSON?.data?.message || <?php echo encode_js_value($lang['error_generic']); ?>);
            }
        }
    } finally {
        CentralSpaceHideProcessing();
        progress.dialog('close').dialog('destroy').remove();
    }
    if (bulkButton) {
        if (imported === links.length) {
            bulkButton.disabled = true;
        }
        const summary = <?php echo encode_js_value($lang['image_banks_import_summary']); ?>
            .replace('%IMPORTED%', imported).replace('%FAILED%', links.length - imported);
        styledalert(<?php echo encode_js_value($lang['image_banks_import_resource']); ?>,
            [summary, ...messages].map(message => escape_HTML(message)).join('<br>'));
    } else {
        if (imported) {
            CentralSpaceLoad(baseurl_short + '?r=' + resource, true, false);
        }
        if (messages.size) {
            styledalert('', Array.from(messages, message => escape_HTML(message)).join('<br>'));
        }
    }
}

function requestImageBankImport(element) {
    return jQuery.ajax({
        type: 'POST',
        url: <?php echo encode_js_value("{$baseurl}/plugins/image_banks/pages/ajax.php"); ?>,
        data: {
            ajax: true,
            original_file_url: element.href,
            id: jQuery(element).data("id"),
            image_bank_provider_id: <?php echo encode_js_value((int) $image_bank_provider_id); ?>,
            <?php echo generateAjaxToken("ImageBanks_createNewResource"); ?>
        },
        dataType: "json"
    });
}
</script>
