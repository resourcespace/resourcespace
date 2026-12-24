<?php
include_once __DIR__ . "/../../../include/boot.php";
include __DIR__ . "/../../../include/authenticate.php";

$is_admin = checkperm("t");

if (!consentmanager_check_read()) {
    exit(escape($lang["error-permissiondenied"]));
}

global $baseurl;

$request_find = getval('request_find', '');
$request_status = getval('request_status', 'all');
$consent_status = getval('consent_status', 'all');
$findtext = getval('findtext', '');
$requests_pager = getval('pager_table', '') === 'requests';
$consent_offset = max(0, (int) getval($requests_pager ? 'consent_offset' : 'offset', 0));
$request_offset = max(0, (int) getval($requests_pager ? 'offset' : 'request_offset', 0));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($requests_pager) {
        $request_offset = 0;
    } else {
        $consent_offset = 0;
    }
}
$offset = $consent_offset;
$consent_list_params = [
    'findtext' => $findtext,
    'consent_status' => $consent_status,
    'consent_offset' => $consent_offset,
    'request_find' => $request_find,
    'request_status' => $request_status,
    'request_offset' => $request_offset,
];
$delete = getval("delete", "");
$consent_status = getval("consent_status", "all");

if ($delete != "" && enforcePostRequest(false)) {
    # Delete consent
    consentmanager_delete_consent($delete);
}

include __DIR__ . "/../../../include/header.php";

$url_params = array(
    'search'         => getval('search', ''),
    'order_by'       => getval('order_by', ''),
    'collection'     => getval('collection', ''),
    'offset'         => getval('offset', 0),
    'restypes'       => getval('restypes', ''),
    'archive'        => getval('archive', ''),
    'consent_status' => getval('consent_status', '')
);
render_admin_page_header(
    $lang['manageconsents'],
    [
        [
            'title' => $is_admin ? $lang['teamcentre'] : $lang['home'],
            'href' => $baseurl_short . ($is_admin ? 'pages/team/team_home.php' : 'pages/home.php'),
        ],
        ['title' => $lang['manageconsents']],
    ],
    static function () use ($lang, $findtext): void {
        ?>
        <div class="admin-header-search">
            <input type="text" role="searchbox" name="findtext" id="findtext" maxlength="100" form="consentlist"
                value="<?php echo escape($findtext); ?>" aria-label="<?php echo escape($lang['consentsearch']); ?>"
                placeholder="<?php echo escape($lang['searchbytext']); ?>">
            <input type="submit" form="consentlist" value="<?php echo escape($lang['searchbutton']); ?>">
            <?php if ($findtext !== '') { ?>
                <input type="button" form="consentlist" value="<?php echo escape($lang['clearbutton']); ?>"
                    onclick="this.form.elements.findtext.value = ''; this.form.requestSubmit();">
            <?php } ?>
        </div>
        <?php
    }
);
?>
<div class="main-content">
    <form method=post id="consentlist" action="<?php echo $baseurl_short ?>plugins/consentmanager/pages/list.php" onSubmit="CentralSpacePost(this);return false;">
        <?php generateFormToken("consentlist"); ?>
        <input type=hidden name="delete" id="consentdelete" value="">
 
        <?php
        $consents = consentmanager_get_all_consents($findtext, $consent_status);

        # pager
        $per_page = $default_perpage_list;
        $consent_offset = clamp_list_offset($consent_offset, $per_page, count($consents));
        $offset = $consent_offset;
        $consent_list_params['consent_offset'] = $consent_offset;
        $consent_states = consentmanager_consent_display_statuses(array_column(array_slice($consents, $offset, $per_page), 'ref'));
        $results = count($consents);
        $totalpages = ceil($results / $per_page);
        $curpage = floor($offset / $per_page) + 1;
        $url = "list.php?findtext=" . urlencode($findtext) . "&offset=" . $offset;
        ?>

        <p>
            <a href="<?php echo $baseurl_short ?>plugins/consentmanager/pages/edit.php?ref=new" onClick="CentralSpaceLoad(this);return false;">
                <?php echo LINK_PLUS_CIRCLE . $lang["new_consent"]; ?>
            </a>
        </p>

        <?php if ($consents === []) { ?>
            <p><?php echo escape($lang['no_results_found']); ?></p>
        <?php } else { ?>
        <div class="Listview consent-table">
            <table class="ListviewStyle rights-table">
                <tr class="ListviewTitleStyle">
                    <th><?php echo escape($lang["consent_id"]); ?></th>
                    <th><?php echo escape($lang["name"]); ?></th>
                    <th><?php echo escape($lang["usage"]); ?></th>
                    <th><?php echo escape($lang["fieldtitle-expiry_date"]); ?></th>
                    <th><?php echo escape($lang["date_of_consent"]); ?></th>
                    <th><?php echo escape($lang["user_created_by"]); ?></th>
                    <th>
                        <div class="ListTools"><?php echo escape($lang["tools"]); ?></div>
                    </th>
                </tr>

                <?php
                for ($n = $offset; (($n < count($consents)) && ($n < ($offset + $per_page))); $n++) {
                    $consent = $consents[$n];
                    $consent_usage_mediums = trim_array(explode(", ", $consent["consent_usage"]));
                    $translated_mediums = "";
                    $url_params['ref'] = $consent["ref"];
                    ?>
                    <tr>
                        <td><?php echo escape($consent["ref"]); ?></td>
                        <td class="rights-table-text">
                            <?php consentmanager_render_status_name($consent['name'], $consent_states[$consent['ref']] ?? 'active'); ?>
                        </td>
                        <td class="rights-table-text">
                            <?php
                            foreach ($consent_usage_mediums as $medium) {
                                $translated_mediums = $translated_mediums . lang_or_i18n_get_translated($medium, "consent_usage-") . ", ";
                            }
                            $translated_mediums = substr($translated_mediums, 0, -2); # Remove the last ", "
                            echo escape($translated_mediums);
                            ?>
                        </td>
                        <td><?php echo escape($consent["expires"] == "" ? $lang["no_expiry_date"] : nicedate($consent["expires"])); ?></td>
                        <td><?php echo escape($consent["date_of_consent"] == "" ? $lang["no_consent_date"] : nicedate($consent["date_of_consent"])); ?></td>
                        <td class="rights-table-text">
                            <?php                             
                                $created_by_user = get_user($consent['created_by']);
                                if (is_array($created_by_user)) {
                                    echo escape($created_by_user["fullname"] == "" ? $created_by_user["username"] : $created_by_user["fullname"]);
                                }                                                            
                            ?>
                        </td>
                        <td>
                            <div class="ListTools">
                                <a href="<?php echo escape(generateURL($baseurl_short . 'pages/search.php', [
                                    'search' => '!consent' . $consent['ref'],
                                    'archive' => implode(',', get_workflow_states()),
                                    'restypes' => '',
                                ])); ?>" onClick="return CentralSpaceLoad(this,true);">
                                    <i class="icon-search"></i>&nbsp;<?php echo escape($lang['consent_view_linked_resources_short']); ?>
                                </a>
                                <a href="<?php echo generateURL($baseurl_short . "plugins/consentmanager/pages/edit.php", $url_params); ?>" onClick="return CentralSpaceLoad(this,true);">
                                    <i class="icon-square-pen"></i>&nbsp;<?php echo escape($lang["action-edit"]); ?>
                                </a>
                                <a href="<?php echo generateURL($baseurl_short . "plugins/consentmanager/pages/delete.php", $url_params); ?>" onClick="return CentralSpaceLoad(this,true);">
                                    <i class="icon-trash-2"></i>&nbsp;<?php echo escape($lang["action-delete"]); ?>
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

        <div class="consent-list-controls">
            <input type="hidden" name="request_find" value="<?php echo escape($request_find); ?>">
            <input type="hidden" name="request_status" value="<?php echo escape($request_status); ?>">
            <input type="hidden" name="request_offset" value="<?php echo (int) $request_offset; ?>">
            <label for="consent_status"><?php echo escape($lang['consent_status']); ?></label>
            <select name="consent_status" id="consent_status" onchange="CentralSpacePost(this.form);">
                <?php foreach (['all', 'active', 'expiring', 'expired'] as $status) { ?>
                    <option value="<?php echo escape($status); ?>" <?php echo $consent_status === $status ? 'selected' : ''; ?>>
                        <?php echo escape($lang['consent_status_' . $status]); ?>
                    </option>
                <?php } ?>
            </select>
            <?php if ($totalpages > 1) {
                consentmanager_render_pager([
                    'curpage' => (int) $curpage,
                    'totalpages' => (int) $totalpages,
                    'offset' => (int) $consent_offset,
                    'per_page' => (int) $per_page,
                    'url' => $baseurl_short . 'plugins/consentmanager/pages/list.php',
                    'url_params' => array_merge($consent_list_params, ['pager_table' => 'consents']),
                ]);
            } ?>
        </div>
    </form>
    <?php if (consentmanager_external_enabled() && consentmanager_check_write()) {
        $request_list = consentmanager_external_request_page(
            $request_find, $request_status, $request_offset, (int) $default_perpage_list
        ); ?>
        <h2 class="consent-requests-heading"><?php echo escape($lang['cm_external_requests']); ?></h2>
        <p><?php echo escape($lang['cm_external_create_help']); ?></p>
        <?php if ($request_status === 'awaiting_signature') { ?>
            <p><?php echo escape($lang['cm_external_awaiting_signature_help']); ?></p>
        <?php } ?>
        <?php include __DIR__ . '/../include/external_request_list.php';
    } ?>
</div>

<?php
include __DIR__ . "/../../../include/footer.php";
