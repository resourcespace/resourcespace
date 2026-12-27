<?php
include_once __DIR__ . "/../include/license_functions.php";

function HookLicensemanagerAllExport_add_tables()
{
    return array("license"=>array("scramble"=>array("holder"=>"mix_text","license_usage"=>"mix_text","description"=>"mix_text")));
}

function HookLicensemanagerAllRender_actions_add_collection_option($top_actions,array $options, array $collection_data)
{
    // Add the options to link a license and unlink the license
    global $search,$lang,$k,$baseurl_short;
    
    // Make sure this check takes place before $GLOBALS["hook_return_value"] can be unset by subsequent calls to hook()
    if (isset($GLOBALS["hook_return_value"]) && is_array($GLOBALS["hook_return_value"])) {
        // @see hook() for an explanation about the hook_return_value global
        $options = $GLOBALS["hook_return_value"];
    }

    if ($k != '' || !(checkperm("a") || checkperm("lm"))) {
        return $options;
    }

    $collection = (isset($collection_data["ref"]) ? $collection_data["ref"] : null);

    $data_attr_url = generateURL(
        $baseurl_short . "plugins/licensemanager/pages/batch.php",
        array(
            'collection' => $collection,
            'unlink'     => 'true',
            'search'     => getval('search', $search),
            'order_by'   => getval('order_by',''),
            'offset'     => getval('offset',0),
            'restypes'   => getval('restypes',''),
            'archive'    => getval('archive','')
        )
    );

    $option = array(
        'value'     => 'license_batch',
        'label'     => $lang['unlinklicense'],
        'data_attr' => array(
            'url' => $data_attr_url,
        ),
        'category' => 80
    );


    array_push($options, $option);

    $data_attr_url = generateURL(
        $baseurl_short . "plugins/licensemanager/pages/batch.php",
        array(
            'collection' => $collection,
            'search'     => getval('search', $search),
            'order_by'   => getval('order_by',''),
            'offset'     => getval('offset',0),
            'restypes'   => getval('restypes',''),
            'archive'    => getval('archive','')
        )
    );

    $option = array(
        'value'     => 'license_batch',
        'label'     => $lang['linklicense'],
        'data_attr' => array(
            'url' => $data_attr_url,
        ),
        'category' => 80
    );

    array_push($options, $option);



    return $options;
}

function HookLicensemanagerAllHandleuserref()
{
    if (!checkperm("a") && checkperm("lm")) {
        $GLOBALS['custom_top_nav'][] = [
            'title' => '(lang)managelicenses',
            'link' => "{$GLOBALS['baseurl']}/plugins/licensemanager/pages/list.php",
        ];
    }
}

function HookLicensemanagerAllCron()
{
    global $license_expiry_notification, $license_expired_workflow_state;

    // Check if expiry notifications are enabled globally
    if ($license_expiry_notification) {
        licensemanager_process_expiry_notifications();
    } else {
        logScript("License Manager: notifications disabled globally");
    }

    // Check if expired workflow state has been set
    if ($license_expired_workflow_state !== '') {
        licensemanager_process_expired_auto_archive();
    } else {
        logScript("License Manager: automatic archiving disabled");
    }
}

function HookLicensemanagerAllAddspecialsearch($search, $select, $sql_join, $sql_filter)
{
    if (!str_starts_with($search, '!license')) {
        return null;
    }

    $ref = substr($search, 8);
    $record = is_positive_int_loose($ref) ? licensemanager_get_license((int) $ref) : false;
    $linked = search_condition_sql(search_condition('ref', 'in', $record['resources'] ?? []));

    // The record lists its linked resources in ascending reference order.
    return new PreparedStatementQuery(
        "SELECT DISTINCT r.hit_count score, {$select->sql}
           FROM resource r {$sql_join->sql}
          WHERE r.ref > 0 AND {$linked->sql} AND ({$sql_filter->sql})
          ORDER BY r.ref",
        array_merge($select->parameters, $sql_join->parameters, $linked->parameters, $sql_filter->parameters)
    );
}


/**
 * Add the Rights tab when this plugin is enabled for the current user.
 *
 * @param array $tabs Resource tab names, updated in place.
 * @param array|null $resource Resource whose permitted content is being displayed; null registers routes only.
 * @return void
 */
function HookLicensemanagerAllResource_view_tabs(array &$tabs, ?array $resource = null): void
{
    if ($resource === null || licensemanager_resource_rights_available($resource)) {
        $tabs[] = 'rights';
    }
}

/**
 * Register this plugin's existing resource controls in the Rights content page.
 *
 * @param array $panels Label/render-callback definitions, updated in place.
 * @param array $resource Resource whose permitted content is being displayed.
 * @return void
 */
function HookLicensemanagerAllResource_view_rights_panels(array &$panels, array $resource): void
{
    global $lang;

    if (!licensemanager_resource_rights_available($resource)) {
        return;
    }
    $panels['licenses'] = [
        'label' => $lang['license_management'],
        'render' => 'render_licensemanager_resource_rights',
    ];
}


function HookLicensemanagerAllMegamenu_admin_link()
{
global $lang,$baseurl_short;
if (!checkperm("a") && !checkperm("lm")) {return false;}
    ?>
    <li title="<?php echo escape($lang["managelicenses-tooltip"]); ?>">
        <a href="<?php echo $baseurl_short?>plugins/licensemanager/pages/list.php" onClick="return CentralSpaceLoad(this,true);">
            <i aria-hidden="true" class="icon-scroll-text"></i>
            <span><?php echo escape($lang["managelicenses"]); ?></span>
        </a>
    </li>
    <?php
}

/** @return array ResourceBot guides available to the current user from the admin menu. */
function HookLicensemanagerAllResourcebot_sequences(): array
{
    if (!(checkperm('a') || checkperm('lm'))) {
        return [];
    }
    return [
        'manage_licences' => [
            'page' => 'list.php',
            'label' => 'managelicenses',
            'finish' => 'managelicenses-tooltip',
        ],
    ];
}
