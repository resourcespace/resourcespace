<?php
include __DIR__."/../../../include/boot.php";
include __DIR__."/../../../include/authenticate.php";

$is_admin = checkperm("a");

if (!$is_admin && !checkperm("lm")) {
    exit ("Permission denied.");
}

global $baseurl;

# Check if it's necessary to upgrade the database structure
include __DIR__ . "/../upgrade/upgrade.php";


$offset=getval("offset",0,true);
if (array_key_exists("findtext",$_POST)) {$offset=0;} # reset page counter when posting
$findtext=getval("findtext","");

$delete = getval("delete","");
$license_status = getval("license_status", "all");

if ($delete!="" && enforcePostRequest(false)) {
    # Delete consent
    licensemanager_delete_license($delete);
}



include __DIR__."/../../../include/header.php";

$url_params = array(
    'search'         => getval('search',''),
    'order_by'       => getval('order_by',''),
    'collection'     => getval('collection',''),
    'offset'         => getval('offset',0),
    'restypes'       => getval('restypes',''),
    'archive'        => getval('archive',''),
    'license_status' => getval('license_status', '')
);
render_admin_page_header(
    $lang['managelicenses'],
    [
        [
            'title' => $is_admin ? $lang['teamcentre'] : $lang['home'],
            'href' => $baseurl_short . ($is_admin ? 'pages/team/team_home.php' : 'pages/home.php'),
        ],
        ['title' => $lang['managelicenses']],
    ],
    static function () use ($lang, $findtext): void {
        ?>
        <div class="admin-header-search">
            <input type="text" role="searchbox" name="findtext" id="findtext" maxlength="100" form="licenselist"
                value="<?php echo escape($findtext); ?>" aria-label="<?php echo escape($lang['licensesearch']); ?>"
                placeholder="<?php echo escape($lang['searchbytext']); ?>">
            <input type="submit" form="licenselist" value="<?php echo escape($lang['searchbutton']); ?>">
            <?php if ($findtext !== '') { ?>
                <input type="button" form="licenselist" value="<?php echo escape($lang['clearbutton']); ?>"
                    onclick="this.form.elements.findtext.value = ''; this.form.requestSubmit();">
            <?php } ?>
        </div>
        <?php
    }
);
?>
<div class="main-content">
    <form method=post id="licenselist" action="<?php echo $baseurl_short ?>plugins/licensemanager/pages/list.php" onSubmit="CentralSpacePost(this);return false;">
<?php generateFormToken("licenselist"); ?>
<input type=hidden name="delete" id="licensedelete" value="">
 
<?php 

$licenses = licensemanager_get_all_licenses($findtext, $license_status);

# pager
$per_page = $default_perpage_list;
$results=count($licenses);
$offset = clamp_list_offset((int) $offset, (int) $per_page, $results);
$totalpages=ceil($results/$per_page);
$curpage=floor($offset/$per_page)+1;
$url="list.php?findtext=".urlencode($findtext)."&offset=". $offset;
?>

<p><a href="<?php echo $baseurl_short ?>plugins/licensemanager/pages/edit.php?ref=new" onClick="CentralSpaceLoad(this);return false;"><?php echo LINK_PLUS_CIRCLE . $lang["new_license"]; ?></a></p>


<?php if ($licenses === []) { ?>
    <p><?php echo escape($lang['no_results_found']); ?></p>
<?php } else { ?>
<div class="Listview">
<table class="ListviewStyle rights-table">
<tr class="ListviewTitleStyle">
<th><?php echo escape($lang["license_id"]); ?></a></th>
<th><?php echo escape($lang["type"]); ?></a></th>
<th><?php echo escape($lang["licensor_licensee"]); ?></a></th>
<th><?php echo escape($lang["indicateusagemedium"]); ?></a></th>
<th><?php echo escape($lang["description"]); ?></a></th>
<th><?php echo escape($lang["fieldtitle-expiry_date"]); ?></a></th>
<th><div class="ListTools"><?php echo escape($lang["tools"]); ?></div></th>
</tr>

<?php
for ($n=$offset;(($n<count($licenses)) && ($n<($offset+$per_page)));$n++)
    {
    $license=$licenses[$n];
    $license_usage_mediums = trim_array(explode(", ", $license["license_usage"]));
    $translated_mediums = "";
    $url_params['ref'] = $license["ref"];
    ?>
    <tr>
    <td>
            <?php echo $license["ref"]; ?></td>
            <td><?php echo escape($license["outbound"] ? $lang["outbound"] : $lang["inbound"]); ?></td>
            <td class="rights-table-text"><?php echo escape($license["holder"]); ?></td>
            <td class="rights-table-text"><?php
                foreach ($license_usage_mediums as $medium)
                    {
                    $translated_mediums = $translated_mediums . lang_or_i18n_get_translated($medium, "license_usage-") . ", ";
                    }
                $translated_mediums = substr($translated_mediums, 0, -2); # Remove the last ", "
                echo escape($translated_mediums);
                ?>
            </td>
            <td class="rights-table-text"><?php echo escape($license["description"]); ?></td>
            <td><?php echo escape($license["expires"] == "" ? $lang["no_expiry_date"] : nicedate($license["expires"])); ?></td>
        
            <td>
                <div class="ListTools">
                    <a href="<?php echo escape(generateURL($baseurl_short . 'pages/search.php', [
                        'search' => '!license' . $license['ref'],
                        'archive' => implode(',', get_workflow_states()),
                        'restypes' => '',
                    ])); ?>" onClick="return CentralSpaceLoad(this,true);">
                        <i class="icon-search"></i>&nbsp;<?php echo escape($lang['license_view_linked_resources_short']); ?>
                    </a>
                    <a href="<?php echo generateURL($baseurl_short . "plugins/licensemanager/pages/edit.php",$url_params); ?>" onClick="return CentralSpaceLoad(this,true);"><i class="icon-square-pen"></i>&nbsp;<?php echo escape($lang["action-edit"]); ?></a>
                    <a href="<?php echo generateURL($baseurl_short . "plugins/licensemanager/pages/delete.php",$url_params); ?>" onClick="return CentralSpaceLoad(this,true);"><i class="icon-trash-2"></i>&nbsp;<?php echo escape($lang["action-delete"]); ?></a>
                </div>
            </td>
    </tr>
    <?php
    }
?>

</table>
</div>
<div class="BottomInpageNav"><?php pager(true); ?></div>
<?php } ?>

        <div class="Question">  
            <label for="license_status"><?php echo escape($lang["license_status"]); ?></label>
            <div class="tickset">
                <div class="Inline">
                    <select name="license_status" id="license_status" onChange="this.form.submit();">
                        <option value="all" <?php echo ($license_status == 'all') ? " selected" : ''; ?>>
                            <?php echo escape($lang["license_status_all"]); ?>
                        </option>
                        <option value="active" <?php echo ($license_status == 'active') ? " selected" : ''; ?>>
                            <?php echo escape($lang["license_status_active"]); ?>
                        </option>
                        <option value="expiring" <?php echo ($license_status == 'expiring') ? " selected" : ''; ?>>
                            <?php echo escape($lang["license_status_expiring"]); ?>
                        </option>
                        <option value="expired" <?php echo ($license_status == 'expired') ? " selected" : ''; ?>>
                            <?php echo escape($lang["license_status_expired"]); ?>
                        </option>
                    </select>
                </div>
            </div>
            <div class="clearerleft"></div>
        </div>

</form>
</div>
<?php

include __DIR__."/../../../include/footer.php";
