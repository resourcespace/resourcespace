<?php

include "../../include/boot.php";
include "../../include/authenticate.php";

if (!checkperm("a")) {
    exit("Permission denied.");
}

include "../../include/header.php";

$find = getval("find", "");
$filter_by_parent = getval("filterbyparent", "");
$filter_by_permissions = trim(getval("filterbypermissions", ""), " ,\t\n\r\0\x0B");

$sql_permission_filter_params = array();

if ($filter_by_permissions != "") {
    foreach (explode(",", $filter_by_permissions) as $permission) {
        $permission = trim($permission);
        if ($permission == "") {
            continue;
        }
        if (isset($sql_permission_filter)) {
            $sql_permission_filter .= " and 
            ";
        } else {
            $sql_permission_filter = "(";
        }
        # The filter will include usergroups with this permission either at the usergroup level or (if permissions are inherited) at the parent usergroup level
        $sql_permission_filter .= " ( FIND_IN_SET(binary ?,usergroup.permissions) OR ( FIND_IN_SET('permissions', usergroup.inherit_flags) AND FIND_IN_SET(binary ?,parentusergroup.permissions) ) ) ";
        $sql_permission_filter_params = array_merge($sql_permission_filter_params, array("s",$permission, "s",$permission));
    }
    $sql_permission_filter .= ")";
}

$sql_where = "";
$sql_params = array();

if ($find != "") {
    $sql_where = " and (usergroup.ref like ? or usergroup.name like ? or parentusergroup.name like ?)";
    $sql_params = array_merge($sql_params, array("s", "%" . $find . "%", "s", "%" . $find . "%", "s", "%" . $find . "%"));
}
if ($filter_by_parent != "") {
    $sql_where .= " and parentusergroup.ref = ?";
    $sql_params = array_merge($sql_params, array("i", $filter_by_parent));
}
if ($filter_by_permissions != "") {
    $sql_where .= " and $sql_permission_filter";
    $sql_params = array_merge($sql_params, $sql_permission_filter_params);
}

$offset = getval("offset", 0, true);
$order_by = getval("orderby", "name");

if (!in_array($order_by, array("ref","name","users","pname","ref desc","name desc","users desc","pname desc"))) {
    $order_by = "name";
}

$groups = ps_query(
    "
	select 
		usergroup.ref as ref,
		usergroup.name as name,
		count(user.ref) as users,
		if (usergroup.parent is not null and usergroup.parent<>'' and usergroup.parent<>'0' and (parentusergroup.name is null or parentusergroup.name=''),usergroup.ref,parentusergroup.ref) as pref,
		if (usergroup.parent is not null and usergroup.parent<>'' and usergroup.parent<>'0' and (parentusergroup.name is null or parentusergroup.name=''),'orphaned',parentusergroup.name) as pname,
		(usergroup.parent is not null and usergroup.parent<>'' and usergroup.parent<>'0' and (parentusergroup.name is null or parentusergroup.name='')) as orphaned
	from
		usergroup 
	left outer join usergroup parentusergroup
	on 	
		usergroup.parent=parentusergroup.ref
	left outer join user
	on
		usergroup.ref=user.usergroup where true" . $sql_where .
    " group by
		usergroup.ref
	order by {$order_by}",
    $sql_params
);

# pager
$per_page = $default_perpage_list;
$results = count($groups);
$offset = clamp_list_offset((int) $offset, (int) $per_page, $results);
$totalpages = ceil($results / $per_page);
$curpage = floor($offset / $per_page) + 1;
$url = $baseurl_short . 'pages/admin/admin_group_management.php';
$url_params = [
    'find' => $find,
    'orderby' => $order_by,
    'filterbyparent' => $filter_by_parent,
    'filterbypermissions' => $filter_by_permissions,
];

function addColumnHeader($orderName, $labelKey)
{
    global $url, $url_params, $order_by, $lang;

    $sort = $order_by === $orderName ? $orderName . ' desc' : $orderName;
    $sort_url = generateURL($url, $url_params, ['orderby' => $sort]);

    if ($order_by == $orderName) {
        $image = '<span class="ASC"></span>';
    } elseif ($order_by == $orderName . ' desc') {
        $image = '<span class="DESC"></span>';
    } else {
        $image = '';
    }
    ?>

    <th>
        <a href="<?php echo escape($sort_url); ?>"
            onClick="return CentralSpaceLoad(this);"><?php echo escape($lang[$labelKey]) . $image ?>
        </a>
    </th>
    <?php
}
?>

<?php
$links_trail = array(
    array(
        'title' => $lang["systemsetup"],
        'href'  => $baseurl_short . "pages/admin/admin_home.php"
    ),
    array(
        'title' => $lang["page-title_user_group_management"],
        'help' => 'systemadmin/creating-user-groups',
    )
);
render_admin_page_header($lang["page-title_user_group_management"], $links_trail, static function () use (
    $url,
    $find,
    $filter_by_parent,
    $filter_by_permissions,
    $lang,
    $order_by
): void {
    $groups = get_usergroups();
    $parents = array_intersect_key(
        array_column($groups, 'name', 'ref'),
        array_fill_keys(array_filter(array_column($groups, 'parent')), true)
    );
    natcasesort($parents);
    ?>
    <form class="admin-filter-fields" method="post" action="<?php echo escape($url); ?>"
        onsubmit="return CentralSpacePost(this, false);">
        <?php generateFormToken("admin_group_management_find"); ?>
        <input type="hidden" name="orderby" value="<?php echo escape($order_by); ?>">
        <?php
        render_dropdown_question(
            $lang['action-title_filter_by_parent_group'],
            'filterbyparent',
            ['' => $lang['all']] + $parents,
            $filter_by_parent,
            'onchange="this.form.requestSubmit();"'
        );
        ?>
        <div class="Question">
            <label for="filterbypermissions"><?php echo escape($lang['action-title_filter_by_permissions']); ?></label>
            <input name="filterbypermissions" id="filterbypermissions" type="text"
                title="<?php echo escape($lang['fieldhelp-permissions_filter']); ?>"
                value="<?php echo escape($filter_by_permissions); ?>">
        </div>
        <div class="admin-header-search">
            <input name="find" type="text" role="searchbox" value="<?php echo escape($find); ?>"
                aria-label="<?php echo escape($lang['property-search_filter']); ?>">
            <input name="save" type="submit" value="<?php echo escape($lang['searchbutton']); ?>">
            <?php if ($find !== '' || $filter_by_permissions !== '' || $filter_by_parent !== '') { ?>
                <a href="<?php echo escape(generateURL($url, ['orderby' => $order_by])); ?>"
                    onclick="return CentralSpaceLoad(this, false);"><?php echo escape($lang['clearall']); ?></a>
            <?php } ?>
        </div>
    </form>
    <?php
}, $lang['page-subtitle_user_group_management']);
?>
<div class="main-content BasicsBox">
    <?php if ($totalpages > 1) { ?>
        <div class="TopInpageNav">
            <?php pager(false); ?>
        </div>
    <?php } ?>
    <?php if ($groups === []) { ?>
        <p><?php echo escape($lang['no_results_found']); ?></p>
    <?php } else { ?>
    <div class="Listview">
        <table class="ListviewStyle">
            <tr class="ListviewTitleStyle">
                <?php addColumnHeader("ref", "property-reference"); ?>
                <?php addColumnHeader("name", "property-user_group"); ?>
                <?php addColumnHeader("users", "users"); ?>
                <?php addColumnHeader("pname", "property-user_group_parent"); ?>
                <th>
                    <div class="ListTools"><?php echo escape($lang["tools"]); ?></div>
                </th>
            </tr>

            <?php
            $url_params['offset'] = $offset;
            for ($n = $offset; (($n < count($groups)) && ($n < ($offset + $per_page))); $n++) {
                $edit_url = generateURL($baseurl_short . "pages/admin/admin_group_management_edit.php", array_merge(["ref" => $groups[$n]["ref"]], $url_params));
                $users_url = generateURL($baseurl_short . "pages/team/team_user.php", ["group" => $groups[$n]["ref"], "backlink" => generateURL($baseurl_short . "pages/admin/admin_group_management.php", $url_params)]);
                ?>
                <tr>
                    <td>
                        <a href="<?php echo $edit_url; ?>" onClick="return CentralSpaceLoad(this,true);">
                            <?php echo escape($groups[$n]["ref"]); ?>
                        </a>
                    </td>

                    <td>
                        <a href="<?php echo $edit_url; ?>" onClick="return CentralSpaceLoad(this,true);">
                            <?php echo escape($groups[$n]["name"]); ?>
                        </a>
                    </td>
                
                    <td>                    
                        <a href="<?php echo $users_url; ?>" onClick="return CentralSpaceLoad(this,true);">
                            <?php echo escape($groups[$n]["users"]); ?>
                        </a>
                    </td>

                    <td>
                        <?php if ($groups[$n]["orphaned"]) { ?>
                            <a href="<?php echo $edit_url; ?>" onClick="return CentralSpaceLoad(this,true);">
                                &lt;<?php echo escape((string)$groups[$n]["pname"]) ;?>&gt;
                            </a>
                        <?php } else { ?>
                            <a
                                href="<?php echo $baseurl_short; ?>pages/admin/admin_group_management.php?filterbyparent=<?php echo $groups[$n]["pref"]; ?>"
                                onClick="return CentralSpaceLoad(this,false);">
                                <?php echo escape((string)$groups[$n]["pname"]); ?>
                            </a>
                        <?php } ?>
                    </td>

                    <td>
                        <div class="ListTools">
                            <a href="<?php echo $edit_url; ?>" onClick="return CentralSpaceLoad(this,true);">
                                <i class="icon-square-pen"></i>&nbsp;<?php echo escape($lang["action-edit"]); ?>
                            </a>
                            &nbsp;
                            <a href="<?php echo $users_url; ?>" onClick="return CentralSpaceLoad(this,true);">
                                <i class="icon-users-round"></i>&nbsp;<?php echo escape($lang["users"]); ?>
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
    <?php if ($totalpages > 1) { ?>
        <div class="BottomInpageNav">
            <?php pager(false); ?>
        </div>
    <?php } ?>

    <form method="post" action="<?php echo escape($baseurl_short); ?>pages/admin/admin_group_management_edit.php"
        onsubmit="return CentralSpacePost(this, false);">
        <?php generateFormToken("admin_group_management"); ?>
        <div class="Question">
            <label for="newusergroupname">
                <?php echo escape($lang['action-title_create_user_group_called']); ?>
            </label>
            <div class="tickset">
                <div class="Inline">
                    <input name="newusergroupname" id="newusergroupname" type="text" class="shrtwidth" required>
                </div>
                <div class="Inline">
                    <input name="Submit" type="submit" value="<?php echo escape($lang["create"]); ?>">
                </div>
            </div>          
            <div class="clearerleft"></div>     
        </div>

        <?php if ($offset) { ?>
            <input type="hidden" name="offset" value="<?php echo $offset; ?>">
            <?php
        }

        if ($order_by) { ?>
            <input type="hidden" name="order_by" value="<?php echo $order_by; ?>">
            <?php
        }
        ?> 
    </form>
</div>

<?php
include "../../include/footer.php";
?>
