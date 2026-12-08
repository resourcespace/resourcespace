<?php

/**
 * Manage resource request page (part of Team Center)
 */

include "../../include/boot.php";
include "../../include/authenticate.php";

if (!checkperm("R")) {
    exit("Permission denied.");
}

include "../../include/request_functions.php";
include "../../include/header.php";

$links_trail = array(
    array(
        'title' => $lang["teamcentre"],
        'href'  => $baseurl_short . "pages/team/team_home.php"
    ),
    array(
        'title' => $lang["managerequestsorders"],
        'help'  => "resourceadmin/user-resource-requests"
    )
);
render_admin_page_header($lang['managerequestsorders'], $links_trail);
?>
<div class="main-content">
    <?php
    $requests = get_requests();
    $per_page = 20;
    $totalpages = (int) ceil(count($requests) / $per_page);
    $offset = max(0, min((int) getval('offset', 0, true), ($totalpages - 1) * $per_page));
    $curpage = intdiv($offset, $per_page) + 1;
    $url = 'team_request.php';

    $headers = [
        'ref' => $lang['requestorderid'],
        'username' => $lang['username'],
        'fullname' => $lang['fullname'],
        'created' => $lang['date'],
        'items' => $lang['itemstitle'],
        'type' => $lang['type'],
        'assignee' => $lang['assignedto'],
        'status' => $lang['status'],
        'tools' => $lang['tools'],
    ];
    $rows = [];
    foreach (array_slice($requests, $offset, $per_page) as $request) {
        $rows[] = [
            'ref' => $request['ref'],
            'username' => (string) $request['username'],
            'fullname' => (string) $request['fullname'],
            'created' => nicedate($request['created'], true, true, true),
            'items' => $request['c'],
            'type' => $lang['resourcerequesttype' . $request['request_mode']],
            'assignee' => (string) $request['assigned_to_username'],
            'status' => $lang['resourcerequeststatus' . $request['status']],
            'tools' => [[
                'url' => generateURL($baseurl_short . 'pages/team/team_request_edit.php', ['ref' => $request['ref']]),
                'text' => $lang['action-edit'],
                'icon' => 'icon-square-pen',
                'modal' => $modal_default,
            ]],
        ];
    }

    if ($totalpages > 1) { ?>
        <div class="TopInpageNav"><?php pager(); ?></div>
    <?php }
    render_table([
        'headers' => array_map(static fn ($name) => ['name' => $name], $headers),
        'data' => $rows,
    ], $lang['no_requests_to_display']);
    if ($totalpages > 1) { ?>
        <div class="BottomInpageNav"><?php pager(false); ?></div>
    <?php } ?>
</div>

<?php
include "../../include/footer.php";
