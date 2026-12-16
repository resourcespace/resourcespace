<?php
include "../../include/boot.php";
include "../../include/authenticate.php";
include_once "../../include/log_export_functions.php";

if (!checkperm_user_edit($userref)) {
    redirect($baseurl_short . "login.php?error=error-permissions-login&url={$baseurl_short}pages/admin/admin_system_log.php");
    exit;
}

$log_search = getval("log_search", "");
$backurl = getval("backurl", "");
$requesteduser = getval('actasuser', 0, true);
if (!log_export_allowed(['scope' => 'system', 'actasuser' => (int) $requesteduser])) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

// Filter by a particular table and its reference
$table = getval('table', '');
$table_reference = getval('table_reference', 0, true);
$tables_data = array(
    'resource_type_field' => array(
        'display_title' => $lang['field'],
        'title_column' => 'title',
        'get_data_function' => 'get_resource_type_field',
        'get_data_function_params' => array($table_reference),
    ),
    'user' => array(
        'display_title' => $lang['user'],
        'title_column' => 'fullname',
        'get_data_function' => 'get_user',
        'get_data_function_params' => array($table_reference),
    ),
    'resource' => array(
        'display_title' => "resource",
        'title_column' => 'field' . $view_title_field,
        'get_data_function' => 'get_resource_data',
        'get_data_function_params' => array($table_reference),
    ),
    'collection' => array(
        'display_title' => $lang['collection'],
        'title_column' => 'name',
        'get_data_function' => 'get_collection',
        'get_data_function_params' => array($table_reference),
    )
);

// TODO: over time, these can be put under tables_data once we can use the referenced information (ie. if there is a function to do so - see examples above)
$no_reference_data_tables = $table_reference > 0 ? [] : ps_array(
    '
        SELECT DISTINCT remote_table AS "value"
          FROM activity_log
         WHERE remote_table IS NOT NULL AND remote_table <> ""
    ',
    array(),
    ""
);

$date_range = log_date_range();
if ($date_range === null) {
    error_alert($lang['log_export_dates'], true, 400);
    exit;
}
$log_filters = [
    'scope' => 'system',
    'log_search' => $log_search,
    'actasuser' => (int) $requesteduser,
    'table' => $table,
    'table_reference' => (int) $table_reference,
] + $date_range;
$log_tables_where_statements = system_log_conditions($log_filters);

// Paging functionality
$url = generateURL(
    "{$baseurl_short}pages/admin/admin_system_log.php",
    ['backurl' => $backurl] + $log_filters
);
$offset = max(0, (int) getval('offset', 0, true));
$per_page = max(1, (int) getval('per_page_list', $default_perpage_list, true));
$activity_log_records = get_activity_log($log_search, $offset, $per_page, $log_tables_where_statements, $table, $table_reference);
$page_size = count($activity_log_records);
$all_records = $page_size < $per_page && ($offset === 0 || $page_size > 0)
    ? $offset + $page_size
    : get_activity_log($log_search, null, null, $log_tables_where_statements, $table, $table_reference, true);
if ($page_size === 0 && $all_records > 0) {
    $offset = clamp_list_offset($offset, $per_page, $all_records);
    $activity_log_records = get_activity_log($log_search, $offset, $per_page, $log_tables_where_statements, $table, $table_reference);
}
$totalpages = ceil($all_records / $per_page);
$curpage = floor($offset / $per_page) + 1;
// End of paging functionality

include "../../include/header.php";
?>

<?php
$title = $lang["systemlog"];
if (
    $table != ''
    && $table_reference > 0
    && array_key_exists($table, $tables_data)
    && system_log_target_title_allowed($table, (int) $table_reference)
) {
    $table_data = $tables_data[$table];
    $table_reference_data = call_user_func_array($table_data['get_data_function'], $table_data['get_data_function_params']);

    if ($table_reference_data !== false) {
        $title .= " - {$table_data['display_title']}: {$table_reference_data[$table_data['title_column']]}";
    }
}

// Breadcrumbs
if (strpos($backurl, 'pages/admin/admin_resource_type_fields.php') !== false) {
    $links_trail = [
        ['title' => $lang["systemsetup"], 'href' => "{$baseurl_short}pages/admin/admin_home.php"],
        ['title' => $lang["admin_resource_type_fields"], 'href' => $backurl],
    ];
} elseif (strpos($backurl, "pages/team/team_user.php") !== false) {
    // Arrived from Manage users page
    $links_trail = array(
        array(
            'title' => $lang["teamcentre"],
            'href'  => $baseurl_short . "pages/team/team_home.php"
        ),
        array(
            'title' => $lang["manageusers"],
            'href'  => $backurl
        )
    );
} elseif (strpos($backurl, "pages/team/team_user_edit.php") !== false) {
    // Arrived from edit user page. This may also have a separate backurl
    $back2url = $baseurl_short . "pages/team/team_user.php";
    $url_parse = parse_url($backurl);
    if (isset($url_parse['query'])) {
        parse_str($url_parse['query'], $url2_qs);
        if (strpos($url2_qs["backurl"] ?? "", "pages/team/team_user.php") !== false) {
            $back2url = $url2_qs["backurl"];
        }
    }

    $links_trail = array(
        array(
            'title' => $lang["teamcentre"],
            'href'  => $baseurl_short . "pages/team/team_home.php"
        ),
        array(
            'title' => $lang["manageusers"],
            'href'  => $back2url,
        ),
        array(
            'title' => $lang["edituser"],
            'href'  => $backurl
        )
    );
} else {
    $links_trail = [
        ['title' => $lang["systemsetup"], 'href' => "{$baseurl_short}pages/admin/admin_home.php"]
    ];
}
$links_trail[] = array(
    'title' => escape($title)
);
render_admin_page_header($title, $links_trail, static fn () => render_log_filters(
        $log_filters,
        $baseurl_short . 'pages/admin/admin_system_log.php',
        ['backurl' => $backurl],
        array_unique(array_merge(array_keys($tables_data), $no_reference_data_tables))
    ));
?>
<div class="main-content BasicsBox">

    <?php if ($activity_log_records === []) { ?>
        <p><?php echo escape($lang['no_results_found']); ?></p>
    <?php } else { ?>
    <div class="TopInpageNav">
        <div class="TopInpageNavLeft">&nbsp;</div>
        <?php pager(false); ?>
        <div class="clearerleft"></div>
    </div>

    <div class="Listview">
        <table class="ListviewStyle">
            <tbody>
                <tr class="ListviewTitleStyle">
                    <th><?php echo escape($lang['fieldtype-date_and_time']); ?></th>
                    <th><?php echo escape($lang['user']); ?></th>
                    <th><?php echo escape($lang['property-operation']); ?></th>
                    <th><?php echo escape($lang['fieldtitle-notes']); ?></th>
                    <th><?php echo escape($lang['property-resource-field']); ?></th>
                    <th><?php echo escape($lang['property-old_value']); ?></th>
                    <th><?php echo escape($lang['property-new_value']); ?></th>
                    <th><?php echo escape($lang['difference']); ?></th>
                    <?php if ($table == '' || $table_reference == 0) { ?>
                        <th><?php echo escape($lang['property-table']); ?></th>
                    <?php } ?>
                    <th><?php echo escape($lang['property-column']); ?></th>
                    <?php if ($table == '' || $table_reference == 0) { ?>
                        <th><?php echo escape($lang['property-table_reference']); ?></th>
                    <?php } ?>
                </tr>

                <?php
                $original_permitted_html_tags = $permitted_html_tags;
                $permitted_html_tags = array("html", "body");
                foreach ($activity_log_records as $record) {
                    ?>
                    <tr>
                        <td><?php echo escape((string) nicedate($record['datetime'], true, true, true)); ?></td>
                        <td><?php echo escape($record['user'] ?? $lang["system_user_default"]); ?></td>
                        <td><?php echo escape((string) $record['operation']); ?></td>
                        <td><?php echo hook("userdisplay", "", array(array("access_key" => $record['access_key'],'username' => $record['user']))) ? "" : escape((string) $record['notes']); ?></td>
                        <td><?php echo escape((string) $record['resource_field']); ?></td>
                        <td><?php echo escape((string) $record['old_value']); ?></td>
                        <td><?php echo escape((string) $record['new_value']); ?></td>
                        <td><?php echo strip_tags_and_attributes($record['difference'], array("pre")); ?></td>
                        <?php if ($table == '' || $table_reference == 0) { ?>
                            <td><?php echo escape((string) $record['table']); ?></td>
                        <?php } ?>
                        <td><?php echo escape((string) $record['column']); ?></td>
                        <?php
                        if ($table != '' && $table_reference == 0 && array_key_exists($record['table'], $tables_data)) {
                            $record_table_data = $tables_data[$record['table']];
                            $record_table_reference_data = call_user_func_array(
                                $record_table_data['get_data_function'],
                                array($record['table_reference'])
                            );

                            if ($record_table_reference_data !== false) {
                                ?>
                                <td><?php echo escape($record_table_reference_data[$record_table_data['title_column']]); ?></td>
                                <?php
                            }
                        } elseif ($table == '' || $table_reference == 0) {
                            $ref = escape((string) $record['table_reference']);

                            switch ($record['column']) {
                                case "ref":
                                    if ($record['table'] == "resource") {
                                        ?>
                                        <td>
                                            <a
                                                href="<?php echo "$baseurl/pages/view.php?ref=$ref" ?>"
                                                title="View resource"
                                                onclick="return ModalLoad(this,true);"
                                                ><?php echo $ref ?>
                                            </a>
                                        </td>
                                        <?php
                                    } elseif ($record['table'] == "collection") {
                                        ?>
                                        <td>
                                            <a
                                                href="<?php echo "$baseurl/pages/search.php?search=!$ref" ?>"
                                                title="View collection"
                                                onclick="return CentralSpaceLoad(this,true);"
                                                ><?php echo $ref ?>
                                            </a>
                                        </td>
                                        <?php
                                    }
                                    break;
                                case "job_data":
                                    if ($record['table'] == "job_queue") {
                                        ?>
                                        <td>
                                            <a
                                                href="<?php echo "$baseurl/pages/job_details.php?job=$ref" ?>"
                                                title="View job"
                                                onclick="return ModalLoad(this,true);"
                                                ><?php echo $ref ?>
                                            </a>
                                        </td>
                                        <?php
                                    }
                                    break;
                                default:
                                    echo "<td>$ref</td>";
                                    break;
                            }
                        }
                        ?>
                    </tr>
                    <?php
                }
                $permitted_html_tags = $original_permitted_html_tags;
                ?>
            </tbody>
        </table>
    </div><!-- end of ListView -->

    <div class="BottomInpageNav">
        <div class="BottomInpageNavRight">  
            <?php pager(false, false); ?>
        </div>
    </div>
    <?php } ?>
</div> <!-- End of BasicBox -->

<?php
include "../../include/footer.php";
