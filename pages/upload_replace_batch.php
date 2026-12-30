<?php

/**
 * Batch resource replace
 *
 */

include "../include/boot.php";
include "../include/authenticate.php";

if (!checkperm("t")) {
    exit("Permission denied.");
}

$no_exif = getval('no_exif', '');
$filename_field = getval("filename_field", 0, true);
$batch_replace_min = getval("batch_replace_min", 0, true);
$batch_replace_max = getval("batch_replace_max", 0, true);
$batch_replace_col = getval("batch_replace_col", 0, true);
$mode = getval("batch_replace_mode", "upload");
$batch_replace_alternatives = getval("batch_replace_alternatives", 0, true);
$submitted = getval("submit", "") != "";

if ($submitted) {
    if ($mode === 'fetch_local') {
        // Only a blank or omitted collection may default to an unrestricted ID range.
        $batch_replace_col = getval('batch_replace_col', 0, type_check: static fn($value): bool => $value !== '');
        if (!local_batch_replace_allowed($batch_replace_col, (bool) $batch_replace_alternatives)) {
            http_response_code(403);
            exit(escape($lang['error-permissiondenied']));
        }
    }
    if ($mode == "upload") {
        $upload_params = array();
        $upload_params["replace"]               = "true";
        $upload_params["filename_field"]        = $filename_field;
        $upload_params["batch_replace_col"]     = $batch_replace_col;
        $upload_params["batch_replace_min"]     = $batch_replace_min;
        $upload_params["batch_replace_max"]     = $batch_replace_max;
        $upload_params["no_exif"]               = $no_exif;
        $upload_params["replace_alternatives"]  = $batch_replace_alternatives;

        redirect(generateURL($baseurl_short . "pages/upload_batch.php", $upload_params));
        exit();
    } elseif ($mode == "fetch_local" && $offline_job_queue && enforcePostRequest(false)) {
        // Create offline job to retrieve files
        $replace_batch_local_data = array(
            'import_path'           => $batch_replace_local_folder,
            'filename_field'        => $filename_field,
            'batch_replace_col'     => $batch_replace_col,
            'batch_replace_min'     => $batch_replace_min,
            'batch_replace_max'     => $batch_replace_max,
            'no_exif'               => $no_exif
        );

        job_queue_add(
            $batch_replace_alternatives ? 'replace_batch_local_alternatives' : 'replace_batch_local',
            $replace_batch_local_data,
            '',
            '',
            $lang["oj-batch-replace-local-alternatives-success-text"],
            $lang["oj-batch-replace-local-failure-text"]
        );

        $info_text = $lang["replacebatch_job_created"];
    }
}

// Get list of fields to allow selection of field containing file name to folder path
$allfields = get_resource_type_fields();

include "../include/header.php";

render_admin_page_header($lang['replaceresourcebatch'], [
    ['title' => $lang['teamcentre'], 'href' => $baseurl_short . 'pages/team/team_home.php'],
    ['title' => $lang['manageresources'], 'href' => $baseurl_short . 'pages/team/team_resource.php'],
    ['title' => $lang['replaceresourcebatch'], 'help' => 'resourceadmin/batch-replace'],
], description: $lang['batch_replace_filename_intro']);
?>
<div class="main-content">
    <?php if (isset($info_text)) { ?>
        <div class="PageInformal"><?php echo escape($info_text); ?></div>
    <?php } ?>

    <form id="batch-replace-form" method="post" action="<?php echo escape($baseurl_short . 'pages/upload_replace_batch.php'); ?>">
        <?php generateFormToken("upload_replace_batch"); ?>
        <input id="batch_replace_mode" type="hidden" name="batch_replace_mode" value="<?php echo escape($mode); ?>" />
        <input id="submit" type="hidden" name="submit" value="true" />

        <div class="Question">
            <label for="batch_replace_alternatives"><?php echo escape($lang["batch_replace_alternatives"]); ?></label>
            <table>
                <tr>
                    <td>
                        <label>
                            <input
                                type="radio"
                                id="batch_replace_alternatives_0"
                                name="batch_replace_alternatives"
                                value="0"
                                <?php echo !$batch_replace_alternatives ? 'checked' : ''; ?>
                            >
                            <?php echo escape($lang["batch_replace_upload_resources"]); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <td>
                        <label>
                            <input
                                type="radio"
                                id="batch_replace_alternatives_1"
                                name="batch_replace_alternatives"
                                value="1"
                                <?php echo $batch_replace_alternatives ? 'checked' : ''; ?>
                            >
                            <?php echo escape($lang["batch_replace_upload_alternatives"]); ?>
                        </label>
                    </td>
                </tr>
            </table>
        </div>
            
        <div class="Question replace_originals">
            <label for="use_resourceid"><?php echo escape($lang["batch_replace_use_resourceid"]); ?></label>
            <input type="checkbox" value="yes" <?php echo ($filename_field == 0) ? " checked " : ''; ?> name="use_resourceid" id="use_resourceid"/>
            <div class="clearerleft"></div>
        </div>

        <div class="Question replace_originals" id="question_filename_field">
            <label for="filename_field"><?php echo escape($lang["batch_replace_filename_field_select"]); ?></label>
            <select class="stdwidth" name="filename_field" id="filename_field" <?php echo $filename_field == 0 ? 'disabled' : ''; ?>>
                <option value="0"></option>
                <?php foreach ($allfields as $metadatafield) { ?>
                    <option value="<?php echo $metadatafield["ref"]; ?>" <?php echo ($metadatafield["ref"] == $filename_field) ? " selected" : ''; ?>>
                        <?php echo escape(i18n_get_translated($metadatafield["title"])); ?>
                    </option>    
                <?php } ?>
            </select>
            <div class="clearerleft"></div>
        </div>

        <div class="Question">
            <label class="replace_originals" for="batch_replace_col"><?php echo escape($lang["replacebatch_collection"]); ?></label>
            <label class="replace_alternatives" for="batch_replace_col"><?php echo escape($lang["replacebatch_collection_alternatives"]); ?></label>
            <input type="text" class="shrtwidth" value="<?php echo ($batch_replace_col > 0) ? escape($batch_replace_col) : ""; ?>" name="batch_replace_col" id="batch_replace_col" />
            <div class="clearerleft"></div>
        </div>

        <div class="Question">
            <label class="replace_originals" for="batch_replace_min"><?php echo escape($lang["replacebatch_resource_min"]); ?></label>
            <label class="replace_alternatives" for="batch_replace_min"><?php echo escape($lang["replacebatch_resource_min_alternatives"]); ?></label>
            <input type="text" class="shrtwidth" value="<?php echo ($batch_replace_min > 0) ? escape($batch_replace_min) : ""; ?>" name="batch_replace_min" id="batch_replace_min" />
            <div class="clearerleft"></div>
        </div>

        <div class="Question">
            <label class="replace_originals" for="batch_replace_max"><?php echo escape($lang["replacebatch_resource_max"]); ?></label>
            <label class="replace_alternatives" for="batch_replace_max"><?php echo escape($lang["replacebatch_resource_max_alternatives"]); ?></label>
            <input type="text" class="shrtwidth" value="<?php echo ($batch_replace_max > 0) ?  escape($batch_replace_max) : ""; ?>" name="batch_replace_max" id="batch_replace_max" />
            <div class="clearerleft"></div>
        </div>

        <div class="Question replace_originals">
            <label for="no_exif"><?php echo escape($lang["no_exif"]); ?></label>
            <input type=checkbox checked id="no_exif" name="no_exif" value="yes">
            <div class="clearerleft"></div>
        </div>

        <?php if ($offline_job_queue) { ?>
            <div class="Question">
                <label for="replace_batch_local"><?php echo escape($lang["replacebatchlocalfolder"]); ?></label>
                <input type="checkbox" value="yes" <?php echo ($mode == "fetch_local") ? " checked" : ''; ?> name="replace_batch_local" id="replace_batch_local" onClick="if(this.checked){document.getElementById('batch_replace_mode').value = 'fetch_local';}else{document.getElementById('batch_replace_mode').value = 'upload'}" />
                <div class="clearerleft"></div>
            </div>
        <?php } ?>

        <div class="QuestionSubmit">
            <input type="submit" value="<?php echo escape($lang["start"]); ?>" name="upload" id="upload_button" />
            <div class="clearerleft"></div>
        </div>
    </form>
</div>

<script>
document.getElementById('use_resourceid').addEventListener('change', function () {
    this.form.elements.filename_field.disabled = this.checked;
});
</script>

<?php
include "../include/footer.php";
