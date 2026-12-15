<?php

function HookPdf_splitViewAfterresourceactions()
    {
    global $lang,$ref,$resource;

    if (
        strtoupper((string) $resource["file_extension"]) != "PDF" # PDF files only.
        || resource_file_readonly($ref)
        || !resource_original_processing_allowed($ref)
        || (!resource_alternative_write_allowed($ref) && !can_copy_resource($ref))
    ) {
        return false;
    }
    ?>
    <li><a href="../plugins/pdf_split/pages/pdf_split.php?ref=<?php echo $ref ?>"><?php echo "<i class='icon-scissors'></i>&nbsp;" .$lang["splitpdf"]; ?></a></li>
    <?php

    return false; # Allow other plugins to also use this hook.
    }

