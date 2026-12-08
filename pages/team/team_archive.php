<?php
include "../../include/boot.php";
include "../../include/authenticate.php";

if (!checkperm("i")) {
    exit("Permission denied.");
}

include "../../include/header.php";

$links_trail = array(
    array(
        'title' => $lang["teamcentre"],
        'href'  => $baseurl_short . "pages/team/team_home.php"
    ),
    array(
        'title' => $lang["managearchiveresources"],
        'help'  => "resourceadmin/archives"
    )
);
render_admin_page_header($lang['managearchiveresources'], $links_trail, description: text('introtext'));
?>
<div class="main-content">
  

    <div class="VerticalNav">
        <ul>
            <li>
                <a href="<?php echo $baseurl_short?>pages/edit.php?ref=-<?php echo (int) $userref?>&single=true&status=2" onClick="return CentralSpaceLoad(this,true);">
                    <?php echo LINK_PLUS_CIRCLE . escape($lang["newarchiveresource"]); ?>
                </a>
            </li>
            <li>
                <a href="<?php echo $baseurl_short?>pages/search_advanced.php?archive=2" onClick="return CentralSpaceLoad(this,true);">
                    <?php echo LINK_CARET . escape($lang["searcharchivedresources"]); ?>
                </a>
            </li>
            <li>
                <a href="<?php echo $baseurl_short?>pages/search.php?search=<?php echo urlencode("!archivepending")?>" onClick="return CentralSpaceLoad(this,true);">
                    <?php echo LINK_CARET . escape($lang["viewresourcespendingarchive"]); ?>
                </a>
            </li>
        </ul>
    </div>
    
  </div>

<?php
include "../../include/footer.php";
?>
