<?php

/**
 * Manage research requests page (part of Team Center)
 */

include "../../include/boot.php";
include "../../include/authenticate.php";

if (!checkperm("r")) {
    exit("Permission denied.");
}

include "../../include/research_functions.php";

$offset     = getval("offset", 0, true);
$find       = getval("find", "");
$order_by   = getval("order_by", "ref");
$sort       = getval("sort", "ASC") == "ASC" ? "ASC" : "DESC";
$revsort    = ($sort == "ASC") ? "DESC" : "ASC";

if (array_key_exists("find", $_POST)) {
    $offset = 0;
} # reset page counter when posting

if (getval("reload", "") != "") {
    refresh_collection_frame();
}

include "../../include/header.php";

render_admin_page_header($lang['manageresearchrequests'], [
    ['title' => $lang['teamcentre'], 'href' => $baseurl_short . 'pages/team/team_home.php'],
    ['title' => $lang['manageresearchrequests'], 'help' => 'resourceadmin/user-research-requests'],
], static function () use ($baseurl_short, $lang, $find): void {
    ?>
    <form method="get" action="<?php echo escape($baseurl_short); ?>pages/team/team_research.php">
        <input type="text" name="find" id="find" maxlength="100" value="<?php echo escape($find); ?>"
            aria-label="<?php echo escape($lang['searchresearchrequests']); ?>" placeholder="<?php echo escape($lang['searchresearchrequests']); ?>">
        <input name="Submit" type="submit" value="<?php echo escape($lang['searchbutton']); ?>">
    </form>
    <?php
}, text('introtext'), formatted_description: true);
?>
<div class="main-content">
    
    <?php
    $requests = get_research_requests($find, $order_by, $sort);

    # pager
    $per_page = 10;
    $results = count($requests);
    $offset = clamp_list_offset((int) $offset, (int) $per_page, $results);
    $totalpages = ceil($results / $per_page);
    $curpage = floor($offset / $per_page) + 1;
    $url = "team_research.php?find=" . urlencode($find) . "&order_by=" . $order_by . "&sort=" . $sort . "&find=" . urlencode($find) . "";
    ?>

    <?php if ($requests === []) { ?>
        <p><?php echo escape($lang['no_requests_to_display']); ?></p>
    <?php } else { ?>
    <div class="TopInpageNav"><?php pager(); ?></div>

    <div class="Listview">
        <table class="ListviewStyle">
            <tr class="ListviewTitleStyle">
                <th>
                    <a href="<?php echo $baseurl_short?>pages/team/team_research.php?offset=0&order_by=ref&sort=<?php echo $revsort?>&find=<?php echo urlencode($find)?>" onClick="return CentralSpaceLoad(this,true);"><?php echo escape($lang["researchid"])?></a>
                </th>
                <th>
                    <a href="<?php echo $baseurl_short?>pages/team/team_research.php?offset=0&order_by=name&sort=<?php echo $revsort?>&find=<?php echo urlencode($find)?>" onClick="return CentralSpaceLoad(this,true);"><?php echo escape($lang["nameofproject"])?></a>
                </th>
                <th>
                    <a href="<?php echo $baseurl_short?>pages/team/team_research.php?offset=0&order_by=created&sort=<?php echo $revsort?>&find=<?php echo urlencode($find)?>" onClick="return CentralSpaceLoad(this,true);"><?php echo escape($lang["date"])?></a>
                </th>
                <th>
                    <a href="<?php echo $baseurl_short?>pages/team/team_research.php?offset=0&order_by=status&sort=<?php echo $revsort?>&find=<?php echo urlencode($find)?>" onClick="return CentralSpaceLoad(this,true);"><?php echo escape($lang["status"])?></a>
                </th>
                <th>
                    <a href="<?php echo $baseurl_short?>pages/team/team_research.php?offset=0&order_by=assigned_to&sort=<?php echo $revsort?>&find=<?php echo urlencode($find)?>" onClick="return CentralSpaceLoad(this,true);"><?php echo escape($lang["assignedto"])?></a>
                </th>
                <th>
                    <a href="<?php echo $baseurl_short?>pages/team/team_research.php?offset=0&order_by=collection&sort=<?php echo $revsort?>&find=<?php echo urlencode($find)?>" onClick="return CentralSpaceLoad(this,true);"><?php echo escape($lang["collectionid"])?></a>
                </th>
                <th>
                    <div class="ListTools"><?php echo escape($lang["tools"])?></div>
                </th>
            </tr>

            <?php
            $statusname = array($lang["requeststatus0"],$lang["requeststatus1"],$lang["requeststatus2"]);
            for ($n = $offset; (($n < count($requests)) && ($n < ($offset + $per_page))); $n++) {
                ?>
                <tr>
                    <td><?php echo $requests[$n]["ref"]; ?></td>
                    <td>
                        <div class="ListTitle">
                            <a href="<?php echo $baseurl_short?>pages/team/team_research_edit.php?ref=<?php echo $requests[$n]["ref"]; ?>" onClick="return CentralSpaceLoad(this,true);"><?php echo escape(i18n_get_translated($requests[$n]["name"]));?></a>&nbsp;
                        </div>
                    </td>
                    <td><?php echo nicedate($requests[$n]["created"], false, true)?></td>
                    <td><?php echo escape($statusname[$requests[$n]["status"]])?></td>
                    <td><?php echo (strlen((string) $requests[$n]["assigned_username"]) == 0) ? "-" : escape($requests[$n]["assigned_username"])?></td>
                    <td><?php echo (strlen((string) $requests[$n]["collection"]) == 0) ? "-" : escape($requests[$n]["collection"])?></td>
                    <td>
                        <div class="ListTools">
                            <a href="<?php echo $baseurl_short?>pages/team/team_research_edit.php?ref=<?php echo $requests[$n]["ref"]; ?>" onClick="return CentralSpaceLoad(this,true);"><?php echo '<i class="icon-notebook-pen"></i>&nbsp' . escape($lang["editresearch"])?></a>&nbsp;&nbsp;
                            <a href="<?php echo escape($baseurl_short . 'pages/collections.php'); ?>"
                               onclick="return CollectionDivLoad(this, false, false, {
                                   research: <?php echo (int) $requests[$n]['ref']; ?>,
                                   <?php echo escape(generateAjaxToken('research_collection')); ?>
                               });">
                                <i class="icon-shopping-bag"></i>&nbsp;<?php echo escape($lang["editcollection"]); ?>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php
            }
            ?>
        </table>
    </div>
    <?php } ?>
    <div class="BottomInpageNav">
        <div class="InpageNavLeftBlock">
            <a href="<?php echo $baseurl_short?>pages/research_request.php?assign=true" onClick="return CentralSpaceLoad(this,true);">
                <?php echo LINK_PLUS_CIRCLE . escape($lang["createresearchforuser"]); ?>
            </a>
        </div>
        <?php if ($totalpages > 1) { pager(false); } ?>
    </div>
</div>



<?php
include "../../include/footer.php";
?>
