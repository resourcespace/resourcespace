<?php
include_once '../include/boot.php';
include_once '../include/authenticate.php';
include_once '../include/csv_export_functions.php';

$search     = getval('search', '');
$restypes   = getval('restypes', '');
$order_by   = getval('order_by', '');
$archive    = getval('archive', '');
$access     = getval('access', null, true);
$sort       = getval('sort', '');
$offline    = getval("process_offline", "") != "";
$submitted  = getval("submit", "") != "";
$personaldata   = (getval('personaldata', '') != '');
$allavailable    = (getval('allavailable', '') != '');
$search_count = (getval('count', '', false, 'is_positive_or_zero_int_loose'));

if ($submitted) {

    if ($offline || (($search_count > $metadata_export_offline_limit) && $offline_job_queue)) {
        $findstrings = array("[search]","[time]");
        $replacestrings = array(mb_substr(safe_file_name($search), 0, 150), date("Ymd-H:i", time()));
        $csv_filename = str_replace($findstrings, $replacestrings, $lang["csv_export_filename"]);

        $csv_filename_noext = strip_extension($csv_filename);
        // Generate offline job
        $job_data = array();
        $job_data["personaldata"]   = $personaldata;
        $job_data["allavailable"]   = $allavailable;
        $job_data["exportresources"] = null;
        $job_data["search"]         = $search;
        $job_data["restypes"]       = $restypes;
        $job_data["archive"]        = $archive;
        $job_data["access"]         = $access;
        $job_data["sort"]           = $sort;
        $job_data["order_by"]       = $order_by;

        $job_code = "csv_metadata_export_" . md5($userref . json_encode($job_data)); // unique code for this job, used to prevent duplicate job creation.
        $jobadded = job_queue_add("csv_metadata_export", $job_data, $userref, '', $lang["csv_export_file_ready"] . " : " . $csv_filename, $lang["download_file_creation_failed"], $job_code);
        if ((string)(int)$jobadded !== (string)$jobadded) {
            $message = $lang["oj-creation-failure-text"];
        } else {
            $message = str_replace('[jobnumber]', $jobadded, $lang['oj-creation-success']);
        }
    } else {
        
        $do_search_result = do_search($search, $restypes, $order_by, $archive, 1, $sort, false, DEPRECATED_STARSEARCH, false, false, '', false, false, false, false, false, $access);

        $resources_found = 0;

        if (is_array($do_search_result)) {
            $resources_found = count($do_search_result);
        }

        $resources_to_process = array();

        if ($resources_found > 0) {
            $search_chunk_size = SYSTEM_CSV_SEARCH_CHUNK_SIZE;
            $chunk_offset = 0; // Return data in batches. Required for particularly large csv export where there is a risk of PHP memory_limit being exceeded by search returning too many results.

            while ($chunk_offset < $resources_found) {
                $search_results = do_search($search, $restypes, $order_by, $archive, array($chunk_offset, $search_chunk_size), $sort, false, DEPRECATED_STARSEARCH, false, false, '', false, false, true, false, false, $access, null);
                $resources_to_process = array_merge($resources_to_process, array_column($search_results["data"], "ref"));
                $chunk_offset = $chunk_offset + $search_chunk_size;
            }
        }

        $resultcount = count($resources_to_process);

        if ($resultcount == 0) {
            $error = $lang["noresourcesfound"];
        }

        if ($resultcount > 0) {
            $findstrings = array("[search]","[time]");
            $replacestrings = array(mb_substr(safe_file_name($search), 0, 150), date("Ymd-H:i", time()));
            $csv_filename = str_replace($findstrings, $replacestrings, $lang["csv_export_filename"]);

            $csv_filename_noext = strip_extension($csv_filename);

            if ($offline || (($resultcount > $metadata_export_offline_limit) && $offline_job_queue)) {
                // Generate offline job
                $job_data = array();
                $job_data["personaldata"]   = $personaldata;
                $job_data["allavailable"]   = $allavailable;
                $job_data["exportresources"] = $resources_to_process;
                $job_data["search"]         = $search;
                $job_data["restypes"]       = $restypes;
                $job_data["archive"]        = $archive;
                $job_data["access"]         = $access;
                $job_data["sort"]           = $sort;
                $job_data["order_by"]       = $order_by;

                $job_code = "csv_metadata_export_" . md5($userref . json_encode($job_data)); // unique code for this job, used to prevent duplicate job creation.
                $jobadded = job_queue_add("csv_metadata_export", $job_data, $userref, '', $lang["csv_export_file_ready"] . " : " . $csv_filename, $lang["download_file_creation_failed"], $job_code);
                if ((string)(int)$jobadded !== (string)$jobadded) {
                    $message = $lang["oj-creation-failure-text"];
                } else {
                    $message = str_replace('[jobnumber]', $jobadded, $lang['oj-creation-success']);
                }
            } else {
                log_activity($lang['csvExportResultsMetadata'], LOG_CODE_DOWNLOADED, $search . ($restypes == '' ? '' : ' (' . $restypes . ')'));
                debug("csv_export_metadata created zip download file {$csv_filename}");

                if (!hook('csvreplaceheader')) {
                    header("Content-type: application/octet-stream");
                    header("Content-disposition: attachment; filename=" . $csv_filename_noext  . ".csv");
                }

                generateResourcesMetadataCSV($resources_to_process, $personaldata, $allavailable);
                exit();
            }
        }
    }
}

include "../include/header.php";

render_page_header($lang['csvExportResultsMetadata'], [
    ['title' => $lang['searchresults'], 'href' => generateURL($baseurl_short . 'pages/search.php', get_search_params())],
    ['title' => $lang['csvExportResultsMetadata'], 'help' => 'user/csv_export'],
]);
?>
<div class="main-content">
    <?php if (isset($error)) { ?>
        <div class="FormError"><?php echo escape($lang['error']) . ': ' . escape($error); ?></div>
    <?php } elseif (isset($message)) { ?>
        <div class="PageInformal"><?php echo escape($message); ?></div>
    <?php } ?>
    <!-- Below is intentionally not an AJAX POST -->
    <form method="post" action="<?php echo $baseurl_short?>pages/csv_export_results_metadata.php" >
        <?php generateFormToken("csv_export_results"); ?>

        <input type="hidden" name="search" value="<?php echo escape((string)$search) ?>" />
        <input type="hidden" name="restypes" value="<?php echo escape((string)$restypes) ?>" />
        <input type="hidden" name="order_by" value="<?php echo escape((string)$order_by) ?>" />
        <input type="hidden" name="archive" value="<?php echo escape((string)$archive) ?>" />
        <input type="hidden" name="access" value="<?php echo escape((string)$access) ?>" />
        <input type="hidden" name="sort" value="<?php echo escape((string)$sort) ?>" />
        
        <div class="Question" id="question_personal">
            <label for="personaldata"><?php echo escape($lang['csvExportResultsMetadataPersonal']) ?></label>
            <input name="personaldata" id="personaldata" type="checkbox" value="true" style="margin-top:7px;" <?php echo $personaldata ? " checked " : ''; ?>> 
            <div class="clearerleft"></div>
        </div>
        
        <div class="Question" id="question_allavailable">
            <label for="allavailable"><?php echo escape($lang['csvExportResultsMetadataAll']) ?></label>
            <input name="allavailable" id="allavailable" type="checkbox" value="true" style="margin-top:7px;" <?php echo $allavailable ? " checked " : ''; ?>> 
            <div class="clearerleft"></div>
        </div>

        <div class="Question" >
            <label for="process_offline"><?php echo escape($lang["csv_export_offline_option"]); ?></label>
            <?php
            if ($offline_job_queue) {
                echo "<input type='checkbox' id='process_offline' name='process_offline' value='1' " . ($search_count > $metadata_export_offline_limit ? "onclick='styledalert(\"" .  escape($lang["csvExportResultsMetadata"])  . "\",\"" . escape(str_replace("[resource_count]", $metadata_export_offline_limit, $lang['csv_export_offline_only'])) . "\");return false;' checked" : ($submitted && !$offline ? "" : " checked ")) . ">";
            } else {
                echo "<div class='Fixed'>" . escape($lang["offline_processing_disabled"]) . "</div>";
            }?>
            <div class="clearerleft"></div>
        </div>


        <div class="QuestionSubmit">       
            <input type="hidden" name="submit" value="true" />  
            <input name="submit" type="submit" id="submit" value="<?php echo escape($lang["action-download"]); ?>" />
        </div>
    </form>
</div>

<?php
include "../include/footer.php";



