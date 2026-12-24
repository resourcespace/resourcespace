<?php
#
# ResourceSpace Analytics - list my reports
#

include '../../include/boot.php';
include '../../include/authenticate.php';
require_once '../../include/reporting_functions.php';

$ref = getval("ref", "", true);
$print = (getval("print", "") != ""); # Print mode?

if ($ref != "" && $_SERVER['REQUEST_METHOD'] == "GET") {
    # Load a saved report
    $report = ps_query("select " . columns_in("user_report") . " from user_report where ref= ? and user= ?", ['i', $ref, 'i', $userref]);
    if (count($report) == 0) {
        exit("Report not found.");
    }
    $report = $report[0];
    $params = unserialize($report['params']);

    // Remove params that should not persist as we are just loading an existing report
    unset($params[$CSRF_token_identifier]);
    unset($params['save']);

    $_POST = $params;
}

if (!checkperm("t")) {
    exit("Permission denied.");
}

$offset = getval("offset", 0, true);
$findtext = getval("findtext", "");
$activity_type = getval("activity_type", "");

$resource_type = getval("resource_type", "");
$period = getval("period", $reporting_periods_default[1]);
$period_init = $period;
$period_days = getval("period_days", "");
$from_y = getval("from-y", "");
$from_m = getval("from-m", "");
$from_d = getval("from-d", "");
$to_y = getval("to-y", "");
$to_m = getval("to-m", "");
$to_d = getval("to-d", "");
$groupselect = getval("groupselect", "viewall");
$collection = getval("collection", "");
$external = getval("external", "");


if ($groupselect == "select" && isset($_POST["groups"]) && is_array($_POST["groups"])) {
    $groups = @$_POST["groups"];
} else {
    $groups = array();
        $groupselect = "viewall";
}

if (isset($_POST["graph_types"])) {
    $graph_types = $_POST["graph_types"];
} else {
    $graph_types = array();
}

# Save report
if (getval("name", "") != "" && getval("save", "") != "" && enforcePostRequest(getval("ajax", false))) {
    if ($ref == "") {
        # New report
        ps_query("insert into user_report(name,user) values (?, ?)", ['s', getval("name", ""), 'i', $userref]);
        $ref = sql_insert_id();
    }
    # Saving
    unset($_POST[$CSRF_token_identifier]);
    unset($_POST['save']);
    $params = serialize($_POST);
    ps_query(
        "update user_report set `name`= ?,`params`= ? where ref= ? and user= ?",
        ['s', getval("name", ""),
         's', $params,
         'i', $ref,
         'i', $userref]
    );
}

# Define a list of activity types for which "object_ref" refers to the resource ref and therefore collection filtering will work.
$resource_activity_types = array("Add resource to collection","Create resource","E-mailed resource","Print story","Removed resource from collection","Resource download","Resource edit","Resource upload","Resource view");

if ($print) {
    ?><html>
        <head>
            <style>
                a, .CollapsibleSectionHead {
                    display:none;
                }
            </style>

        <link href="<?php echo escape($baseurl); ?>/css/global.css?css_reload_key=<?php echo (int) $css_reload_key; ?>" rel="stylesheet" type="text/css" media="screen,projection,print" />
        <link href="<?php echo escape($baseurl); ?>/css/light.css?css_reload_key=<?php echo (int) $css_reload_key; ?>" rel="stylesheet" type="text/css" media="screen,projection,print" />

        <style media="print">
            html, body {
                height: auto;
                overflow: visible;
            }
        </style>

        <!-- Load jQuery and jQueryUI -->
        <script src="<?php echo $baseurl . $jquery_path; ?>?css_reload_key=<?php echo $css_reload_key; ?>"></script>
        <script src="<?php echo $baseurl . $jquery_ui_path?>?css_reload_key=<?php echo $css_reload_key; ?>" type="text/javascript"></script>
        <link type="text/css" href="<?php echo $baseurl?>/css/smoothness/jquery-ui.min.css?css_reload_key=<?php echo $css_reload_key?>" rel="stylesheet" />
        <script src="<?php echo $baseurl?>/lib/js/jquery.ui.touch-punch.min.js"></script>
        <script type="text/javascript" src="<?php echo $baseurl?>/lib/js/jquery.tshift.min.js"></script>

        <!-- Chart.js for graphs -->
        <script language="javascript" type="module" src="<?php echo $baseurl_short; ?>lib/js/chart.umd.js?css_reload_key=<?php echo $css_reload_key; ?>"></script>
        <script language="javascript" type="module" src="<?php echo $baseurl_short; ?>lib/js/chartjs-adapter-date-fns.js?css_reload_key=<?php echo $css_reload_key; ?>"></script>

    </head>
    <body onload="window.setTimeout('window.print();',3000);">
    <?php
} else {
    include __DIR__ . "/../../include/header.php";
}

$links_trail = array(
    array(
        'title' => $lang["teamcentre"],
        'href'  => $baseurl_short . "pages/team/team_home.php"
    ),
    array(
        'title' => $lang["rse_analytics"],
        'href'  => $baseurl_short . "pages/team/team_analytics.php?offset=" . $offset . "&findtext=" . $findtext
    ),
    array(
        'title' => $ref != "" ? $lang["edit_report"] : $lang["new_report"]
    )
);
$report_name = getval('name', $report['name'] ?? '');
render_admin_page_header(
    $report_name !== '' ? $report_name : $lang[$ref !== '' ? 'edit_report' : 'new_report'],
    $print ? [] : $links_trail,
    static function () use ($ref, $lang): void {
        $url = generateURL('team_analytics_edit.php', ['ref' => $ref, 'print' => 'true']);
        ?>
        <a target="_blank" rel="noopener" href="<?php echo escape($url); ?>">
            <i aria-hidden="true" class="icon-printer"></i> <?php echo escape($lang['print_report']); ?>
        </a>
        <?php
    }
);
?>
<div class="main-content">
    <h2 id="ReportHeader" class="CollapsibleSectionHead <?php echo ($ref == "") ? 'expanded' : 'collapsed'; ?>">
        <?php
        echo escape($ref == "" ? $lang["new_report"] : $lang["edit_report"]);
        render_help_link('resourceadmin/analytics');
        ?>
    </h2>

<div class="CollapsibleSection" id="ReportForm" <?php echo ($ref != "") ? 'style="display:none;"' : ''; ?>>
    <form method="post" id="mainform" onsubmit="return CentralSpacePost(this);">
        <?php generateFormToken("mainform"); ?>
        <input type="hidden" name="ref" value="<?php echo escape($ref); ?>">

        <div class="Question">
            <label for="report_name"><?php echo escape($lang["report_name"]); ?></label>
            <input type="text" class="stdwidth" id="report_name" name="name" value="<?php echo escape($report_name); ?>"/>
            <div class="clearerleft"></div>
        </div>

        <div class="Question">
            <label for="activity_type"><?php echo escape($lang["activity"]); ?></label>
            <select id="activity_type" name="activity_type" class="stdwidth">
                <option value=""><?php echo escape($lang["all_activity"]); ?></option>
                <?php
                $types = get_stats_activity_types();
                for ($n = 0; $n < count($types); $n++) {
                    if (!isset($lang["stat-" . strtolower(str_replace(" ", "", $types[$n]))])) {
                        $lang["stat-" . strtolower(str_replace(" ", "", $types[$n]))] = str_replace("[type]", $types[$n], $lang["log-missinglang"]);
                    }
                    ?>
                    <option
                        <?php echo ($activity_type == $types[$n]) ? "selected" : ''; ?>
                        value="<?php echo $types[$n]; ?>">
                        <?php echo escape($lang["stat-" . strtolower(str_replace(" ", "", $types[$n]))]); ?>
                    </option>
                    <?php
                }
                ?>
            </select>
            <div class="clearerleft"></div>
        </div>

        <?php include "../../include/usergroup_select.php" ?>

        <div class="Question">
            <label for="resource_type"><?php echo escape($lang["report_resource_type"]); ?></label>
            <select id="resource_type" name="resource_type" class="stdwidth">
                <option value=""><?php echo escape($lang["all_resource_types"]); ?></option>
                <?php $resource_types = get_resource_types();
                foreach ($resource_types as $type) {
                    ?>
                    <option
                        value="<?php echo escape($type['ref']) ?>"
                        <?php if ($resource_type == $type['ref']) { ?>
                            selected
                        <?php } ?>>
                        <?php echo escape($type['name'])?>
                    </option>
                    <?php
                }
                ?>
            </select>
            <div class="clearerleft"></div>
        </div>

        <?php include "../../include/date_range_selector.php" ?>

        <div class="Question">
            <label for="report_collection"><?php echo escape($lang["report_filter_to_collection"]); ?></label>
            <select name="collection" id="report_collection" class="stdwidth" onChange="document.getElementById('mainform').submit();">
                <option value=""><?php echo escape($lang["report_all_resources"]); ?></option>
                <option value="" disabled="disabled" style="background-color:#ccc;">--- <?php echo escape($lang["mycollections"]); ?> ---</option>
                <?php
                $list = get_user_collections($userref);
                for ($n = 0; $n < count($list); $n++) {
                    ?>
                    <option value="<?php echo escape($list[$n]["ref"]) ?>"
                        <?php if ($collection == $list[$n]["ref"]) { ?>
                            selected
                        <?php } ?>>
                        <?php echo escape($list[$n]["name"])?>
                    </option>
                    <?php
                }
                ?>
                <option value="" disabled="disabled" style="background-color:#ccc;">--- <?php echo escape($lang["themes"]); ?> ---</option>
                <?php
                $list = search_public_collections("", "name", "ASC", false, false);
                for ($n = 0; $n < count($list); $n++) {
                    ?>
                    <option value="<?php echo escape($list[$n]["ref"]) ?>"
                        <?php if ($collection == $list[$n]["ref"]) {
                            ?>selected<?php
                        } ?>>
                        <?php echo escape($list[$n]["name"])?>
                    </option>
                    <?php
                }
                ?>
            </select>
            <div class="clearerleft"></div>
        </div>
            
        <div class="Question">
            <label for="report_external"><?php echo escape($lang["report_external_options"]); ?></label>
            <select name="external" id="report_external" class="stdwidth" onChange="document.getElementById('mainform').submit();">
                <?php for ($n = 0; $n <= 2; $n++) { ?>
                    <option
                        value="<?php echo $n ?>"
                        <?php if ($n == $external) { ?>
                            selected
                        <?php } ?>>
                        <?php echo escape($lang["report_external_option" . $n]); ?>
                    </option>
                <?php } ?>
            </select>
            <div class="clearerleft"></div>
        </div>

        <div class="Question analytics-graph-types" role="group" aria-labelledby="graph-types-label">
            <span id="graph-types-label"><?php echo escape($lang["report_graph_types"]); ?></span>
            <div class="analytics-graph-options">
                <?php
                $graph_labels = [
                    'pie' => 'report_breakdown_pie',
                    'piegroup' => 'report_user_group_pie',
                    'pieresourcetype' => 'report_resource_type_pie',
                    'line' => 'report_time_line',
                    'summary' => 'report_summary_block',
                ];
                foreach ($graph_labels as $value => $label) { ?>
                    <label>
                        <input type="checkbox" id="<?php echo escape($value); ?>_check" name="graph_types[]"
                            value="<?php echo escape($value); ?>"
                            <?php if (!$graph_types || in_array($value, $graph_types, true)) { ?>checked<?php } ?>>
                        <?php echo escape($lang[$label]); ?>
                    </label>
                <?php } ?>
            </div>
        </div>

        <div class="QuestionSubmit">
            <input type="hidden" name="save" value="save report">   
            <input name="update" type="submit" value="<?php echo escape($lang["update_report"]); ?>" />
            <input name="save" type="submit" onClick="if (document.getElementById('report_name').value=='') {alert('<?php echo addslashes($lang["report_please_enter_name"]) ?>');}" value="<?php echo escape($lang["save_report"]); ?>" />
        </div>
    </form>
</div>

<div class="ReportSheet">
        <?php
        # ------------------ Draw selected graphs
        $types = get_stats_activity_types();
        $counter = 0;

        for ($n = 0; $n < count($types); $n++) {
            if (($activity_type == "" || $activity_type == $types[$n]) && ($collection == "" || in_array($types[$n], $resource_activity_types))) {
                $graph_params = array(
                    "report"        => $ref,
                    "n"             => $n,
                    "activity_type" => $types[$n],
                    "groups"        => join(",", $groups),
                    "from-y"        => $from_y,
                    "from-m"        => $from_m,
                    "from-d"        => $from_d,
                    "to-y"          => $to_y,
                    "to-m"          => $to_m,
                    "to-d"          => $to_d,
                    "period"        => $period,
                    "period_days"   => $period_days,
                    "collection"    => $collection,
                    "resource_type" => $resource_type,
                    "external"      => $external,
                    "print"         => $print ?? 0
                );

                # Show the object breakdown for certain types only.
                $show_breakdown = false;
                $show_pieresourcetype = false;

                if (in_array($types[$n], array("Keyword usage","Keyword added to resource", "User session"))) {
                    $show_breakdown = true;
                }

                if (!(in_array("pie", $graph_types) || count($graph_types) == 0)) {
                    $show_breakdown = false;
                }

                $show_piegroup = (in_array("piegroup", $graph_types) || count($graph_types) == 0);
                if (in_array($types[$n], array("Add resource to collection","Create resource","Removed resource from collection","Resource download", "Resource edit","Resource upload","Resource view"))) {
                    $show_pieresourcetype = true;
                }

                if (!(in_array("pieresourcetype", $graph_types) || count($graph_types) == 0)) {
                    $show_pieresourcetype = false;
                }

                $show_line = (in_array("line", $graph_types) || count($graph_types) == 0);
                $show_summary = (in_array("summary", $graph_types) || count($graph_types) == 0);
                $charts = array_filter([
                    'summary' => $show_summary,
                    'line' => $show_line,
                    'pie' => $show_breakdown,
                    'piegroup' => $show_piegroup,
                    'pieresourcetype' => $show_pieresourcetype,
                ]);
                if ($charts === []) {
                    continue;
                }
                ?>
                <section class="analytics-report-section" aria-labelledby="analytics-activity-<?php echo (int) $n; ?>">
                    <h2 id="analytics-activity-<?php echo (int) $n; ?>">
                        <?php echo escape(get_translated_activity_type($types[$n])); ?>
                    </h2>
                    <?php
                    foreach (array_keys($charts) as $type) {
                        $graph_url = generateURL($baseurl_short . 'pages/team/ajax/graph.php', $graph_params, ['type' => $type]);
                        ?>
                        <div class="<?php echo str_starts_with($type, 'pie') ? 'pie' : escape($type); ?>"
                            id="<?php echo escape($type . $n); ?>" data-graph-url="<?php echo escape($graph_url); ?>">
                            <?php echo escape($lang['loading']); ?>
                        </div>
                        <?php
                    }
                    ?>
                </section>

                <?php
                $counter++;
            }
        }
        if ($counter == 0) {
            echo "<p>" . escape($lang["report_no_matching_activity_types"]) . "</p>";
        }
        ?>
</div>

<script>
    jQuery(function () {
        jQuery('.analytics-report-section [data-graph-url]').each(function () {
            jQuery(this).load(this.dataset.graphUrl);
        });
    });
    <?php if (!$print) { ?>
        registerCollapsibleSections();
    <?php } ?>
</script>

</div>
<?php
if ($print) {
    ?>
    </body>
    </html>
    <?php
} else {
    include __DIR__ . "/../../include/footer.php";
}
