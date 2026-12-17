<?php
#
# ResourceSpace Analytics - draw a graph
#
include '../../../include/boot.php';
include '../../../include/authenticate.php';
include '../../../include/reporting_functions.php';
include '../../../include/dash_functions.php';

$tile = getval('tile', '', false, 'is_positive_int_loose');
$user_tile = getval('user_tile', 0, true);
$graph_filters = authorised_graph_parameters((int) $tile);
if ($graph_filters === null) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$graph_value = static fn (string $key, $default) => $graph_filters === []
    ? getval($key, $default)
    : ($graph_filters[$key] ?? $default);

$report = $graph_value("report", "");
$activity_type = $graph_value("activity_type", "");
$resource_type = $graph_value("resource_type", "");
$period = $graph_value("period", $reporting_periods_default[1]);
$period_init = $period;

if ($period == 0) {
    # Specific number of days specified.
    $period = $graph_value("period_days", "");
    if (!is_numeric($period) || $period < 1) {
        $period = 1;
    } # Invalid period specified.
}

if ($period == -1) {
    # Specific date range specified.
    $from_y = $graph_value("from-y", "");
    $from_m = $graph_value("from-m", "");
    $from_d = $graph_value("from-d", "");

    $to_y = $graph_value("to-y", "");
    $to_m = $graph_value("to-m", "");
    $to_d = $graph_value("to-d", "");
} else {
    # Work out the from and to range based on the provided period in days.
    $start = time() - (60 * 60 * 24 * $period);

    $from_y = date("Y", $start);
    $from_m = date("m", $start);
    $from_d = date("d", $start);

    $to_y = date("Y");
    $to_m = date("m");
    $to_d = date("d");
}

$groups = $graph_value("groups", "");
$collection = $graph_value("collection", "");
$external = $graph_value("external", "0");
$n = $graph_value("n", "");
$type = $graph_value("type", "");
$from_dash = $graph_value("from_dash", "") != "";
$print = (bool) $graph_value("print", false);

if ($tile != "") {
    $n = $tile;
}
ob_start();
$condition = "where
activity_type=? and
(
d.year>?
or
(d.year=? and d.month>?)
or
(d.year=? and d.month=? and d.day>=?)
)
and
(
d.year<?
or
(d.year=? and d.month<?)
or
(d.year=? and d.month=? and d.day<=?)
)";
$params = array("s",$activity_type,"s",$from_y,"s",$from_y,"s",$from_m,"s",$from_y,"s",$from_m,"s",$from_d,"s",$to_y,"s",$to_y,"s",$to_m,"s",$to_y,"s",$to_m,"s",$to_d);

if ($groups != "") {
    $groups_explode = explode(",", $groups);
    $condition .= " and d.usergroup in (" . ps_param_insert(count($groups_explode)) . ")";
    $params = array_merge($params, ps_param_fill($groups_explode, "i"));
}

// Activity types in table daily_stat where object_ref refers to a resource ID
$resource_activity_types = array(
    'Add resource to collection',
    'Create resource',
    'Removed resource from collection',
    'Resource download',
    'Resource edit',
    'Resource upload',
    'Resource view');

// Add extra SQL condition if filtering by resource type
if ($resource_type != "" && in_array($activity_type, $resource_activity_types)) {
    $condition .= " and d.object_ref in (select resource.ref from resource join resource_type where resource.resource_type=resource_type.ref and resource_type.ref=?)";
    $params[] = "i";
    $params[] = $resource_type;
}

$join = "";
# Using a subquery has proven to be faster for collection limitation (at least with MySQL 5.5 and MyISAM)... left the original join method here in case that proves to be faster with MySQL 5.6 and/or a switch to InnoDB.
#if ($collection!="") {$join.=" join collection_resource cr on cr.collection='$collection' and d.object_ref=cr.resource ";}
if ($collection != "") {
    $condition .= " and d.object_ref in (select cr.resource from collection_resource cr where cr.collection=?)";
    $params[] = "i";
    $params[] = $collection;
}

# External conditions
# 0 = external shares are ignored
# 1 = external shares are combined with the user group of the sharing user
# 2 = external shares are reported as a separate user group
if ($external == 0) {
    $condition .= " and d.external=0";
}

$css_color_scheme = $_COOKIE['css_color_scheme'] ?? 'light';
$graph_dark_mode = false;

if (
    !$print && isset($user_pref_appearance)
    && (
        $user_pref_appearance == "dark" ||
        ($user_pref_appearance == "device" && $css_color_scheme == "dark")
    )
) {
    $graph_dark_mode = true;
}


if (!$from_dash) {
    $activity_title = get_translated_activity_type($activity_type);
    $chart_title = $lang['report-graph-by-' . $type] ?? '';
    $title = trim($activity_title . ' ' . $chart_title);
    ?>
    <div class="analytics-chart-heading">
        <h3><?php echo escape($chart_title ?: $activity_title); ?></h3>
        <?php
        if ($report !== '' && !$print) {
            $graph_params = [
                'activity_type' => $activity_type,
                'groups'        => $groups,
                'period'        => getval('period', ''),
                'period_days'   => getval('period_days', ''),
                'collection'    => $collection,
                'external'      => $external,
                'type'          => $type,
                'resource_type' => $resource_type,
                'from_dash'     => true,
                'from-y'        => $from_y,
                'from-m'        => $from_m,
                'from-d'        => $from_d,
                'to-y'          => $to_y,
                'to-m'          => $to_m,
                'to-d'          => $to_d,
            ];
            $graph_url       = generateURL('pages/team/ajax/graph.php', $graph_params);
            $add_to_dash_url = generateURL(
                    $baseurl_short . 'pages/dash_tile.php',
                    [
                        'create'         => true,
                        'title'          => $title,
                        'link'           => $report !== '' ? generateURL('pages/team/team_analytics_edit.php', ['ref' => $report]) : '',
                        'tltype'         => 'conf', 
                        'tlstyle'        => 'analytics',
                        'url'            => generateURL('pages/ajax/dash_tile.php', ['tltype' => 'conf', 'tlstyle' => 'analytics', 'data' => $graph_url])
                    ]
                ); 
            ?>
            <a
                class="ReportAddToDash"
                href="<?php echo escape($add_to_dash_url); ?>"
                onClick="return CentralSpaceLoad(this,true);">
                <?php echo LINK_PLUS_CIRCLE . escape($lang['report_add_to_dash']); ?>
            </a>
        <?php 
        }
        ?>
    </div>
    <?php
}

if ($type != "summary" && !$from_dash) {
    $id = "placeholder" . $type . $n;
    ?><!-- Start chart canvas -->
    <div class="analytics-chart-plot">
        <?php if ($type == 'line') { ?>
            <script>
                const chartstyling<?php echo escape($id)?> = {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false,
                        }
                    },
                    scales: {
                        x: {
                            type: 'time',
                            time: {
                                unit:'day',
                                displayFormats :{
                                    day: 'dd MMM yy',
                                }
                            },
                            unit: 'seconds',
                            ticks: {
                                maxRotation: 0,
                                maxTicksLimit: 7,
                                color: '<?php echo $graph_dark_mode ? "white": "default"; ?>',
                            },
                            grid: {
                                color: '<?php echo $from_dash ? "#00000033" : ($graph_dark_mode ? "dimgray": "lightgray"); ?>'
                            }
                        },
                        y: {
                            ticks: {color: '<?php echo $from_dash ? '#FFFFFF' : ($graph_dark_mode ? "white": "default"); ?>',},
                            grid: {
                                color: '<?php echo $from_dash ? "#00000033" : ($graph_dark_mode ? "dimgray": "lightgray"); ?>'
                            }
                        }
                    }
                };
            </script>
        <?php } else { ?>
            <script>
                const chartstyling<?php echo escape($id)?> = {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false,
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    let value = context.raw;
                                    let sum = context.dataset.data.reduce(function(s,a){return s+a;},0);

                                    let label = Math.round(value/sum*100) + "% (" + value + ")";
                                    return label;
                                }
                            }
                        }
                    },
                };
            </script>
        <?php } ?>

        <canvas id="<?php echo escape($id); ?>" role="img" aria-label="<?php echo escape($title); ?>"></canvas>
    </div>
    <?php
}

if ($type == "pie") {
    if ($activity_type == "Keyword usage" || $activity_type == "Keyword added to resource") {
        $join_table = "keyword";
        $join_display = "keyword";
    }
    if ($activity_type == "User session") {
        $join_table = "user";
        $join_display = "fullname";
    }

    $data = ps_query("select d.object_ref,j." . $join_display . " name,sum(count) c from daily_stat d join $join_table j on d.object_ref=j.ref $join $condition group by object_ref,j." . $join_display . " order by c desc limit 50", $params); // Note only params in $condition need to be prepared statement parameters - the rest are hardcoded above.

    # Work out total so we can add an "other" block.
    $total = ps_value("select sum(count) value from daily_stat d $join $condition", $params, 0);
    if (count($data) == 0 && !$from_dash) {
        ?>
        <p><?php echo escape($lang["report_no_data"]) ?></p>
        <script>jQuery("#placeholder<?php echo escape($type . $n) ?>").parent().hide();</script>
        <?php
        exit();
    } 
    if ($from_dash) {
        ob_clean();
        echo json_encode(array_slice($data, 0, 10, true));
        exit();
    }
    render_pie_graph($id, $data, $total);
}

if ($type == "piegroup") {
    # External conditions
    # 0 = external shares are ignored
    # 1 = external shares are combined with the user group of the sharing user
    # 2 = external shares are reported as a separate user group

    # External mode 2 support - return the usergroup as '-1' if externally shared
    $usergroup_resolve = "d.usergroup";
    $name_resolve = "ug.name";

    if ($external == 2) {
        $usergroup_resolve = "if(d.external=0,d.usergroup,-1)";
        $name_resolve = "if(d.external=0,ug.name,'" . $lang["report_external_share"] . "')";
    }

    $data = ps_query("select $usergroup_resolve as usergroup,$name_resolve as `name`,sum(count) c from daily_stat d left outer join usergroup ug on d.usergroup=ug.ref $join $condition group by $usergroup_resolve, $name_resolve order by c desc", $params);

    if (count($data) == 0 && !$from_dash) {
        ?>
        <p><?php echo escape($lang["report_no_data"]) ?></p>
        <script>jQuery("#placeholder<?php echo escape($type . $n) ?>").parent().hide();</script>
        <?php
        exit();
    }
    if ($from_dash) {
        ob_clean();
        echo json_encode(array_slice($data, 0, 10, true));
        exit();
    }
    render_pie_graph($id, $data);
}

if ($type == "pieresourcetype") {
    // Pie chart to break down resource activities by type

    $data = ps_query("
    SELECT
        ret.name as name,
        sum(count) c
    FROM
        daily_stat d
    JOIN
        resource res on d.object_ref=res.ref
    JOIN
        resource_type ret ON res.resource_type=ret.ref
        $join $condition
    GROUP BY
        ret.name
    ORDER BY
        c desc", $params);

    // No data found
    if (count($data) == 0 && !$from_dash) {
        ?>
        <p class='analytics-nodata'><?php echo escape($lang["report_no_data"]) ?></p>
        <script>jQuery("#placeholder<?php echo escape($type . $n) ?>").parent().hide();</script>
        <?php
        exit();
    }
    if ($from_dash) {
        ob_clean();
        echo json_encode(array_slice($data, 0, 10, true));
        exit();
    }
    render_pie_graph($id, $data);
}

if ($type == "line") {
    $data = ps_query("select unix_timestamp(concat(year,'-',month,'-',day))*1000 t,sum(count) c from daily_stat d $join $condition group by year,month,day order by t", $params);
    if (count($data) == 0 && !$from_dash) {
        ?>
        <p><?php echo escape($lang["report_no_data"]) ?></p>
        <script>jQuery("#placeholder<?php echo escape($type . $n) ?>").parent().hide();</script>
        <?php
        exit();
    }

    # Find zero days and fill in the gaps

    $day_ms = (60 * 60 * 24 * 1000); # One day in milliseconds.
    $last_t = (strtotime($from_y . "-" . $from_m . "-" . $from_d) * 1000) - $day_ms;
    $newdata = array();

    foreach ($data as $row) {
        if ($row["t"] > 0) {
            if ($last_t != 0 && ($row["t"] - $last_t) > $day_ms) {
                for ($m = $last_t + $day_ms; $m < $row["t"]; $m += $day_ms) {
                    $newdata[(string)$m] = 0;
                }
            }
            $newdata[$row["t"]] = $row["c"];
            $last_t = $row["t"];
        }
    }
    if ($from_dash) {
        ob_clean();
        $values = [];
        foreach ($newdata as $t => $c) {
            $values[] = ['x' => (int) $t, 'y' => (int) $c];
        }
        echo json_encode($values);
        die();
    }
    render_bar_graph($id, $newdata);
}

if ($type == "summary") {

    $total = ps_value(
        "SELECT IFNULL(format(sum(count),0),0) `value` FROM daily_stat d $join $condition",
        $params,
        0
    );
    $average = ps_value(
        "SELECT IFNULL(format(avg(c),1),0) `value` FROM (
            SELECT year,month,day,sum(count) c FROM daily_stat d $join $condition GROUP BY year,month,day
        ) intable",
        $params,
        0
    );

    if ($from_dash) {
        ob_clean();
        echo json_encode(
            [
                'average'   => $average,
                'total'     => $total
            ]
        );
        die();
    }
    ?>
    <table class="ReportSummary" role="presentation">
        <tr>
            <td>
                <?php echo escape($lang['report_total']); ?>
                <span class="ReportMetric"><?php echo escape($total); ?></span>
            </td>
            <td>
                <?php echo escape($lang['report_average']); ?>
                <span class="ReportMetric"><?php echo escape($average); ?></span>
            </td>
        </tr>
    </table>
    <?php
}

if ($from_dash) {
    ob_clean();
}
