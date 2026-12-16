<?php
include "../include/boot.php";
include "../include/authenticate.php";

$ref = getval("ref", "", false, "is_int_loose");
$k = getval("k", "");
$modal = (getval("modal", "") == "true");

$filter_by_type = trim(getval("filter_by_type", ""));
$filter_by_usageoption = getval("filter_by_usageoption", null, true);
$date_range = log_date_range();
if ($date_range === null) {
    error_alert($lang['log_export_dates'], true, 400);
    exit;
}
$filter_url_params = array(
    "filter_by_type" => $filter_by_type,
    "filter_by_usageoption" => $filter_by_usageoption,
) + $date_range;

# fetch the current search (for finding simlar matches)
$search = getval("search", "");
$order_by = getval("order_by", "relevance");
$search_offset = getval("search_offset", 0, true);
$restypes = getval("restypes", "");

if (strpos($search, "!") !== false) {
    $restypes = "";
}

$archive = getval("archive", 0, true);
$default_sort_direction = "DESC";

if (substr($order_by, 0, 5) == "field") {
    $default_sort_direction = "ASC";
}

$sort = getval("sort", $default_sort_direction);
$offset = max(0, (int) getval("offset", 0, true));
$per_page = getval("per_page", get_per_page_cookie(), true);
$per_page = $per_page > 0 ? (int) $per_page : $default_perpage_list;
set_per_page_cookie($per_page);
// When filtering by download records only the table output will be slightly different, showing only the following columns:
// date, user, usage option and usage reason
$filter_dld_records_only = ($filter_by_type == LOG_CODE_DOWNLOADED);

# next / previous resource browsing
$go = getval("search_go", "");

if ($go != "") {
    $origref = $ref; # Store the reference of the resource before we move, in case we need to revert this.

    # Re-run the search and locate the next and previous records.
    $modified_result_set = hook("modifypagingresult");
    if ($modified_result_set) {
        $result = $modified_result_set;
    } else {
        $result = do_search($search, $restypes, $order_by, $archive, 240 + $search_offset + 1, $sort, false, DEPRECATED_STARSEARCH);
    }

    if (is_array($result)) {
        # Locate this resource
        $pos = -1;
        for ($n = 0; $n < count($result); $n++) {
            if (isset($result[$n]["ref"]) && $result[$n]["ref"] == $ref) {
                $pos = $n;
            }
        }

        if ($pos != -1) {
            if (($go == "previous") && ($pos > 0)) {
                $ref = $result[$pos - 1]["ref"];
            }
            if (($go == "next") && ($pos < ($n - 1))) {
                $ref = $result[$pos + 1]["ref"];
                if (($pos + 1) >= ($search_offset + 72)) {
                    $search_offset = $pos + 1;
                }
            } # move to next page if we've advanced far enough
        } else {
            ?>
            <script type="text/javascript">
            alert('<?php echo escape($lang["resourcenotinresults"]); ?>');
            </script>
            <?php
        }
    }

    if ($k != "" && !check_access_key($ref, $k)) {
        $ref = $origref;
    } # cancel the move.
}

$bypass_permission_check = can_view_download_log((int) $ref, $filter_by_type);
if (
    (checkperm('v') && trim((string) $usersearchfilter) !== ''
        && get_resource_access((int) $ref) >= RESOURCE_ACCESS_CONFIDENTIAL)
    || (!checkperm('v') && !$bypass_permission_check)
) {
    exit(escape($lang['log-adminpermissionsrequired']));
}

$url_params = array(
    "ref" => $ref,
    "search" => $search,
    "search_offset" => $search_offset,
    "order_by" => $order_by,
    "sort" => $sort,
    "archive" => $archive,
    "k" => $k,
    "search_go" => $go,
);

if ($ref === "") {
    $error = $lang['resourcenotfound'];
    include "../include/header.php";
    $onload_message = array("title" => $lang["error"], "text" => $error);
    include "../include/footer.php";
    exit();
}

include "../include/header.php";
?>

<div class="BasicsBox">
    <?php
    if (getval("context", false) == 'Modal') {
        $previous_page_modal = true;
    } else {
        $previous_page_modal = false;
    }

    if (!$modal) {
        ?>
        <p>
            <a href="<?php echo generateURL($baseurl_short . "pages/view.php", $url_params);?>" onclick="return CentralSpaceLoad(this,true);">
                <?php echo LINK_CARET_BACK . escape($lang["backtoresourceview"]); ?>
            </a>
        </p>
        <?php
    } elseif ($previous_page_modal) {
        ?>
        <p>
            <a href="<?php echo generateURL($baseurl_short . "pages/view.php", $url_params);?>"  onclick="return ModalLoad(this,true);">
                <?php echo LINK_CARET_BACK . escape($lang["backtoresourceview"]); ?>
            </a>
        </p>
        <?php
    }
    ?>

    <div class="RecordHeader">
        <div class="BackToResultsContainer">
            <div class="backtoresults">
                <a href="<?php echo generateURL("{$baseurl_short}pages/log.php", array_merge($url_params, $filter_url_params), array("search_go" => "previous")) . hook("nextpreviousextraurl"); ?>" onclick="return <?php echo $modal ? 'Modal' : 'CentralSpace'; ?>Load(this, true);">
                    <?php echo LINK_CARET_BACK . escape($lang["previousresult"])?>
                </a>
                <?php
                hook("viewallresults");
                if ($k == "") { ?>
                    |
                    <a href="<?php echo $baseurl_short?>pages/search.php?search=<?php echo urlencode($search)?>&offset=<?php echo urlencode($search_offset)?>&order_by=<?php echo urlencode($order_by)?>&sort=<?php echo urlencode($sort)?>&archive=<?php echo urlencode($archive)?>&k=<?php echo urlencode($k)?>" onclick="return CentralSpaceLoad(this, true);">
                        <?php echo escape($lang["viewallresults"]); ?>
                    </a>
                <?php } ?>
                |
                <a href="<?php echo generateURL("{$baseurl_short}pages/log.php", array_merge($url_params, $filter_url_params), array("search_go" => "next")) . hook("nextpreviousextraurl"); ?>" onclick="return <?php echo $modal ? 'Modal' : 'CentralSpace'; ?>Load(this, true);">
                    <?php echo escape($lang["nextresult"])?>&nbsp;<?php echo LINK_CARET ?>
                </a>
                <?php if ($modal) { ?>
                    &nbsp;&nbsp;<a class="maxLink icon-maximize-2" href="<?php echo generateURL("{$baseurl_short}pages/log.php", array_merge($url_params, $filter_url_params)); ?>" onclick="return CentralSpaceLoad(this);" title="<?php echo escape($lang["maximise"]); ?>"></a>
                    &nbsp;<a href="#" class="closeLink icon-x" onclick="ModalClose();" title="<?php echo escape($lang["close"]); ?>"></a>
                <?php } ?>
            </div>
        </div>
        <h1>
            <?php
            echo escape("{$lang["resourcelog"]} : {$lang["resourceid"]} {$ref}");
            render_help_link("user/logs");
            ?>
        </h1>
    </div>

    <?php
    render_log_filters(
        ["scope" => "resource", "ref" => $ref] + $filter_url_params,
        $baseurl_short . 'pages/log.php',
        ['modal' => $modal ? 'true' : 'false', 'context' => getval('context', ''), 'search_go' => ''] + $url_params
    );
    $filters = array();

    if ($filter_by_type != "") {
        $filters["r.type"] = $filter_by_type;
    }

    if (!is_null($filter_by_usageoption) && $filter_by_usageoption >= 0) {
        $filters["r.usageoption"] = $filter_by_usageoption;
    }

    if ($bypass_permission_check) {
        $log = bypass_permissions(array("v"), "get_resource_log", array($ref, $per_page, $filters, $date_range, $offset));
    } else {
        $log = get_resource_log($ref, $per_page, $filters, $date_range, $offset);
    }

    # Calculate pager vars.
    $results    =   $log["total"];
    $log        =   $log["data"];
    $totalpages =   ceil($results / $per_page);
    $curpage    =   floor($offset / $per_page) + 1;
    $url        =  generateURL(
        "{$baseurl_short}pages/log.php",
        array_merge($url_params, $filter_url_params)
    ) . hook("nextpreviousextraurl");

    $headers = array(
        "date" => array("name" => $lang["date"],"sortable" => false, "width" => "170px"),
        "user" => array("name" => $lang["user"],"sortable" => false),
    );

    if ($filter_dld_records_only) {
        $headers["usagemedium"] = array("name" => $lang["indicateusagemedium"],"sortable" => false);
        $headers["usage"] = array("name" => $lang["usage"],"sortable" => false);
    } else {
        $headers["action"] = array("name" => $lang["action"],"sortable" => false);
        $headers["field"] = array("name" => $lang["field"],"sortable" => false, "html" => true);
    }

    hook("log_extra_columns_header");

    $tabledata = array(
        "class" => "LogTable",
        "headers" => $headers,
        "defaulturl" => $baseurl . "/pages/log.php",
        "params" => array_merge($url_params, $filter_url_params),
        "pager" => array("current" => $curpage,"total" => $totalpages, "per_page" => $per_page, "break" => false),
        "modal" => $modal,
        "data" => array()
    );

    foreach ($log as $entry) {
        $logentry = array();
        $logentry["date"] = nicedate($entry["date"], true, true, true);

        if (!isset($lang["log-" . $entry["type"]])) {
            $lang["log-" . $entry["type"]] = "";
        }

        $logusertext = $entry["access_key"] != "" ?
            ($lang["externalusersharing"] . ": " . $entry["access_key"] . " " . $lang["viauser"] . " " . (empty($entry["shared_by"]) ? $entry["fullname"] : $entry["shared_by"]))
            : (trim((string) $entry["fullname"]) !== "" ? $entry["fullname"] : $lang["system_user_default"]);
        $logentry["user"] = hook("userdisplay", "", array($entry)) ? "" : $logusertext;

        if ($filter_dld_records_only) {
            $usage_id = $entry['usageoption'];
            $usage_label = $download_usage_options[$usage_id] ?? $download_usage_options_retired[$usage_id] ?? null;
            if ($usage_id >= 0 && $usage_label !== null) {
                $logentry['usage'] = nl2br(escape(i18n_get_translated($usage_label)));
            }
            $logentry["usagemedium"]  = escape($entry["notes"]);
            $tabledata["data"][] = $logentry;
        } else {
            $logentry["action"]     = escape($lang["log-" . $entry["type"]] . " " . $entry["notes"]);
            $logentry["field"]      = escape($entry["title"]);
            $logentry["rowlink"]    = generateURL("{$baseurl_short}pages/log_entry.php", array_merge($url_params, $filter_url_params), array("ref" => $entry["ref"]));
            $tabledata["data"][] = $logentry;
        }
    }
    ?>
    <div id='log_container'>
        <?php render_table($tabledata); ?>
    </div>
</div>

<?php
include "../include/footer.php";
