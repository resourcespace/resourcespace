<?php

DEFINE('WATCHED_SEARCHES_ITEMS_PER_PAGE',10);

include_once "../../include/boot.php";
include_once "../../include/authenticate.php";
require_core_feature('rse_search_notifications');
include_once "../../include/do_search.php";
include_once "../../include/rse_search_notifications/search_notifications_functions.php";

if (is_anonymous_user())
    {
    redirect("pages/home.php");
    }

$all_users_mode=getval("allusers",0)==1 && checkperm("a");
$find=getval("find","");
$callback=getval("callback","");
$orderby = (int) getval('orderby', -2, false, 'is_int_loose');

if ($callback!="")
    {
    if (!enforcePostRequest(getval('ajax', false))) {
        exit;
    }
    if ($system_read_only) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
    $ref = (int) getval('ref', 0, true);
    if (in_array($callback, ['checknow', 'delete', 'disable', 'enable', 'rename'], true) && $ref < 1) {
        http_response_code(400);
        exit(escape($lang['error_invalid_input']));
    }
    $search = getval("search", "");
    $restypes = getval("restypes", "");
    $archive = getval("archive", "");

    switch ($callback)
        {
        case "add":
            search_notification_add($search,$restypes,$archive);
            break;

        case "rename":
            $name = getval('display_name', null);
            if (!is_string($name) || !search_notification_rename($ref, $name)) {
                http_response_code(400);
                exit(escape($lang['error_invalid_input']));
            }
            break;

        case "delete":
            search_notification_delete($ref,$all_users_mode);
            break;

        case "enable":
            search_notification_enable($ref,$all_users_mode);
            break;

        case "enable_all":
            search_notification_enable_all($all_users_mode);
            break;

        case "disable":
            search_notification_disable($ref,$all_users_mode);
            break;

        case "disable_all":
            search_notification_disable_all($all_users_mode);
            break;

        case "checknow":
            search_notification_process($userref,$ref);
            break;
        }
    }

include "../../include/header.php";

$watched_searches = [];
$watched_searches_found = search_notifications_get(
    $watched_searches,
    $all_users_mode ? '' : $userref,
    false,
    $find,
    abs($orderby),
    $orderby > 0 ? 'ASC' : 'DESC'
);

// ----- Start of pager variables

$offset = clamp_list_offset((int) getval('offset', 0, true), WATCHED_SEARCHES_ITEMS_PER_PAGE, count($watched_searches));
$totalpages=ceil(count($watched_searches)/WATCHED_SEARCHES_ITEMS_PER_PAGE);
$curpage=floor($offset/WATCHED_SEARCHES_ITEMS_PER_PAGE)+1;
$per_page=WATCHED_SEARCHES_ITEMS_PER_PAGE;

$url_params = ['orderby' => $orderby];
if($find != "")
    {
    $url_params["find"] = $find;
    }
if($all_users_mode)
    {
    $url_params["allusers"] = 1;
    }
$url = $watched_searches_url;
$action_url = generateURL($url, $url_params, ['offset' => $offset]);

// ----- End of pager variables

render_user_page_header(
    $lang['search_notifications_watched_searches'],
    static function () use ($find, $lang, $action_url): void {
        ?>
        <form class="admin-header-search" method="post" action="<?php echo escape($action_url); ?>"
            onsubmit="return CentralSpacePost(this, true);">
            <?php generateFormToken('rse_search_notifications_watched_searches'); ?>
            <input type="hidden" name="offset" value="0">
            <input type="text" role="searchbox" name="find" id="find" maxlength="100" value="<?php echo escape($find); ?>"
                aria-label="<?php echo escape($lang['searchbytext']); ?>" placeholder="<?php echo escape($lang['searchbytext']); ?>">
            <input type="submit" name="Submit" value="<?php echo escape($lang['searchbutton']); ?>">
            <input type="button" name="Clear" value="<?php echo escape($lang['clearbutton']); ?>"
                onclick="this.form.elements.find.value = ''; this.form.requestSubmit();">
        </form>
        <?php
    },
    $lang['search_notifications_introtext']
);
?>
<div class="main-content">
    <div class="TopInpageNav">

        <?php
            if (count($watched_searches) > WATCHED_SEARCHES_ITEMS_PER_PAGE)
            {
            ?>
            <div class="TopInpageNavLeft">
                <?php pager(true) ?>
            </div>
            <?php
            }
        ?><div class="clearerleft"></div>

    <?php

    if (checkperm("a"))
        {
        ?><form action="<?php echo $watched_searches_url; ?>" onchange="CentralSpacePost(this,true);">
            <?php generateFormToken("rse_search_notifications_watched_searches"); ?>
            <input type="hidden" name="orderby" value="<?php echo $orderby; ?>">
            <input type="hidden" name="offset" value="0">
            <input type="hidden" name="find" value="<?php echo escape($find); ?>">
            <label for="allusers"><?php echo escape($lang['search_notifications_show_for_all_users']); ?></label>
            <?php
            if ($all_users_mode)
                {
                ?><input type="checkbox" name="allusers" id="allusers" value="0" checked="checked"><br /><?php
                }
            else
                {
                ?><input type="checkbox" name="allusers" id="allusers" value="1"><br /><?php
                }
            ?><div class="clearerleft"></div>
        </form>
        <br />
        <?php
        }

    $any_enabled = false;
    $any_disabled = false;

    foreach ($watched_searches as $ws)      // if there are unread messages show option to mark all as read
        {
        if ($ws['enabled']==1)
            {
            $any_enabled=true;
            }
        else
            {
            $any_disabled=true;
            }
        if ($any_enabled && $any_disabled)
            {
            break;
            }
        }

    if ($any_enabled) {
        render_watched_search_action($action_url, ['callback' => 'disable_all'], $lang['disable_all']);
    }
    if ($any_disabled) {
        render_watched_search_action($action_url, ['callback' => 'enable_all'], $lang['enable_all']);
    }

    function render_sortable_header($title, $col_number)
    {
        global $orderby, $url, $url_params;
        $selected = abs($orderby) === $col_number;
        $link = generateURL($url, $url_params, ['orderby' => $orderby === $col_number ? -$col_number : $col_number]);
        ?>
        <span<?php echo $selected ? ' class="Selected"' : ''; ?>>
            <a href="<?php echo escape($link); ?>" onclick="return CentralSpaceLoad(this);"><?php echo escape($title); ?></a>
            <?php if ($selected) { ?><span class="<?php echo $orderby > 0 ? 'ASC' : 'DESC'; ?>"></span><?php } ?>
        </span>
        <?php
    }

?></div> <!-- end of TopInpageNav -->

<?php
    if(!$watched_searches_found)
    {
        echo '<p>' . escape($lang['search_notifications_no_watched_searches']) . '</p>';
        ?>
        </div>
        <?php
        include "../../include/footer.php";
        return;
    }
?>

    <div class="Listview">
        <table class="ListviewStyle">
            <tr class="ListviewTitleStyle">
                <th><?php render_sortable_header($lang["created"],2); ?></th>
                <th><?php render_sortable_header($lang["username"],3); ?></th>
                <th><?php render_sortable_header($lang["columnheader-title"],4); ?></th>
                <th><?php render_sortable_header($lang["columnheader-last-found"],11); ?></th>
                <th><?php render_sortable_header($lang["columnheader-enabled"],8); ?></th>
                <th><div class="ListTools"><?php echo escape($lang["tools"]); ?></div></th>
            </tr>
            <?php
            $description_context = [];
            $today = offset_user_local_timezone(date('Y-m-d H:i:s'), 'Y-m-d');
            for ($i=$offset; $i<$offset + WATCHED_SEARCHES_ITEMS_PER_PAGE; $i++)
                {
                if(!isset($watched_searches[$i]))
                    {
                    break;
                    }
                $ws = $watched_searches[$i];
                $view_search_url = search_notification_make_url($ws);
                $description = $ws['description'] ?? search_notification_description($ws, $description_context);
                $criteria = $description['criteria'];
                $headline = implode(' · ', array_slice($criteria, 0, 2));
                $named = isset($ws['display_name']) && $ws['display_name'] !== '';
                $can_edit = !$system_read_only && (int) $ws['owner'] === (int) $userref;
                ?><tr>
                    <td>
                        <?php echo escape(nicedate($ws['created'], true, true, true)); ?>
                        <?php if ($ws['created'] && offset_user_local_timezone($ws['created'], 'Y-m-d') === $today) { ?>
                            <span class="new-item-pill"><?php echo escape($lang['new-item']); ?></span>
                        <?php } ?>
                    </td>
                    <td><?php echo escape($ws["username"]); ?></td>
                    <td>
                        <a href="<?php echo escape($view_search_url); ?>" onclick="return CentralSpaceLoad(this, true);">
                            <?php echo escape($named ? $ws['display_name'] : $headline); ?>
                        </a>
                        <?php if ($named) { ?><div><small><?php echo escape($headline); ?></small></div><?php } ?>
                        <?php if (count($criteria) > 2) { ?>
                            <details>
                                <summary><?php echo escape(sprintf($lang['watched_search_more'], count($criteria) - 2)); ?></summary>
                                <?php echo escape(implode(' · ', array_slice($criteria, 2))); ?>
                            </details>
                        <?php } ?>
                        <?php if ($description['types']) { ?>
                            <div><small><?php echo escape(implode(', ', $description['types'])); ?></small></div>
                        <?php } ?>
                    </td>
                    <td><a href="<?php echo escape($view_search_url); ?>"><?php echo escape($ws["checksum_matches"] ?? ''); ?></a></td>
                    <td><?php echo escape($lang[$ws['enabled'] ? 'yes' : 'no']); ?></td>
                    <td>
                        <div class="ListTools watched-search-tools">
                            <?php if (!$disable_geocoding && str_starts_with(trim($ws['search']), '!geo')) {
                                [$area, $remaining] = split_special_search(trim($ws['search']));
                                $valid_area = $area !== null && search_notification_geo_bounds($area) !== null;
                                if ($valid_area || ($can_edit && $remaining === '')) {
                                    $map_url = generateURL($baseurl . '/pages/geo_search.php', $valid_area
                                        ? ['area' => $area]
                                        : ['repair_watch' => $ws['ref'], 'offset' => $offset] + $url_params);
                                    ?>
                                    <a href="<?php echo escape($map_url); ?>" onclick="return CentralSpaceLoad(this, true);">
                                        <i aria-hidden="true" class="icon-globe"></i>
                                        <?php echo escape($lang[$valid_area ? 'watched_search_view_map' : 'watched_search_edit_map']); ?>
                                    </a>
                                    <?php
                                }
                            } ?>
                            <a href="<?php echo escape($view_search_url); ?>" onclick="return CentralSpaceLoad(this, true);">
                                <i aria-hidden="true" class="icon-search"></i>
                                <?php echo escape($lang['searchbutton']); ?>
                            </a>
                            <?php if ($can_edit) {
                                $rename_id = 'rename-watch-' . (int) $ws['ref'];
                                $editing = (int) getval('rename', 0, true) === (int) $ws['ref'] && $callback === '';
                                $rename_url = generateURL($url, $url_params, ['offset' => $offset, 'rename' => $ws['ref']]) . '#' . $rename_id;
                                ?>
                                <a href="<?php echo escape($rename_url); ?>" aria-controls="<?php echo $rename_id; ?>"
                                    aria-expanded="<?php echo $editing ? 'true' : 'false'; ?>"
                                    onclick="const form = document.getElementById(this.getAttribute('aria-controls'));
                                        form.hidden = !form.hidden;
                                        this.setAttribute('aria-expanded', String(!form.hidden));
                                        if (!form.hidden) { form.elements.display_name.focus(); }
                                        return false;">
                                    <i aria-hidden="true" class="icon-square-pen"></i>
                                    <?php echo escape($lang['rename']); ?>
                                </a>
                                <form id="<?php echo $rename_id; ?>" <?php echo $editing ? '' : 'hidden'; ?>
                                    method="post" action="<?php echo escape($action_url); ?>"
                                    onsubmit="return CentralSpacePost(this, true);">
                                    <?php generateFormToken('watched_searches'); ?>
                                    <input type="hidden" name="callback" value="rename">
                                    <input type="hidden" name="ref" value="<?php echo (int) $ws['ref']; ?>">
                                    <label>
                                        <?php echo escape($lang['name']); ?>
                                        <input type="text" name="display_name" maxlength="150" value="<?php echo escape($ws['display_name'] ?? ''); ?>">
                                    </label>
                                    <button type="submit"><?php echo escape($lang['save']); ?></button>
                                </form>
                            <?php } ?>
                            <?php
                            $target = ['ref' => $ws['ref']];
                            if ($ws['enabled'] && (int) $ws['owner'] === (int) $userref) {
                                render_watched_search_action(
                                    $action_url,
                                    $target + ['callback' => 'checknow'],
                                    $lang['checknow'],
                                    'icon-refresh-cw'
                                );
                            }
                            $action = $ws['enabled'] ? 'disable' : 'enable';
                            render_watched_search_action(
                                $action_url,
                                $target + ['callback' => $action],
                                $lang[$action],
                                $ws['enabled'] ? 'icon-bell-off' : 'icon-bell'
                            );
                            render_watched_search_action(
                                $action_url,
                                $target + ['callback' => 'delete'],
                                $lang['action-delete'],
                                'icon-trash-2'
                            );
                            ?>
                        </div>
                    </td>
                </tr>
                <?php
            }
            ?>
        </table>
    </div>  <!-- end Listview -->

    <?php
    if (count($watched_searches) > WATCHED_SEARCHES_ITEMS_PER_PAGE)
        {
        ?>
        <div class="BottomInpageNav">
            <?php pager(false) ?>
        </div>
        <?php
        }
    ?>

</div>

<?php

include "../../include/footer.php";
