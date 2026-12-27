<?php
include_once __DIR__ . "/../include/consent_functions.php";
include_once __DIR__ . "/../include/file_functions.php";
include_once __DIR__ . "/../include/external_functions.php";

function HookConsentmanagerAllExport_add_tables()
{
    return array("consent" => array("scramble" => array("name" => "mix_text","email" => "mix_email","telephone" => "mix_text","consent_usage" => "mix_text","expires" => "mix_date")));
}

function HookConsentmanagerAllRender_actions_add_collection_option($top_actions, array $options, array $collection_data)
{
    // Add the options to link/unlink consent
    global $search,$lang,$k,$baseurl_short;

    // Make sure this check takes place before $GLOBALS["hook_return_value"] can be unset by subsequent calls to hook()
    if (isset($GLOBALS["hook_return_value"]) && is_array($GLOBALS["hook_return_value"])) {
    // @see hook() for an explanation about the hook_return_value global
        $options = $GLOBALS["hook_return_value"];
    }

    $collection = (int) ($collection_data['ref'] ?? 0);
    if (empty($k) && consentmanager_external_enabled() && consentmanager_check_write()
        && $collection > 0 && collection_writeable($collection)) {
        $options[] = [
            'value' => 'request_consent',
            'label' => $lang['cm_external_request'],
            'data_attr' => ['url' => generateURL(
                $baseurl_short . 'plugins/consentmanager/pages/requests.php',
                ['collection' => $collection]
            )],
            'category' => 70,
        ];
    }

    if ($k != '' || !(checkperm("a") || checkperm("cm"))) {
        return $options;
    }

    $collection = (isset($collection_data["ref"]) ? $collection_data["ref"] : null);

    $data_attr_url = generateURL(
        $baseurl_short . "plugins/consentmanager/pages/batch.php",
        array(
            'collection' => $collection,
            'unlink'     => 'true',
            'search'     => getval('search', $search),
            'order_by'   => getval('order_by', ''),
            'offset'     => getval('offset', 0),
            'restypes'   => getval('restypes', ''),
            'archive'    => getval('archive', '')
        )
    );

    $option = array(
        'value'     => 'unlink_consent_batch',
        'label'     => $lang['unlinkconsent'],
        'data_attr' => array(
            'url' => $data_attr_url,
        ),
        'category' => 70
    );

    array_push($options, $option);

    $data_attr_url = generateURL(
        $baseurl_short . "plugins/consentmanager/pages/batch.php",
        array(
            'collection' => $collection,
            'search'     => getval('search', $search),
            'order_by'   => getval('order_by', ''),
            'offset'     => getval('offset', 0),
            'restypes'   => getval('restypes', ''),
            'archive'    => getval('archive', '')
        )
    );

    $option = array(
        'value'     => 'link_consent_batch',
        'label'     => $lang['linkconsent'],
        'data_attr' => array(
            'url' => $data_attr_url,
        ),
        'category' => 70
    );

    array_push($options, $option);

    return $options;
}

function HookConsentmanagerAllHandleuserref()
{
    if (!checkperm("t") && checkperm("cm")) {
        $GLOBALS['custom_top_nav'][] = [
            'title' => '(lang)manageconsent',
            'link' => "{$GLOBALS['baseurl']}/plugins/consentmanager/pages/list.php",
        ];
    }
}

function HookConsentmanagerAllCron()
{
    global $consent_expiry_notification, $consent_expired_workflow_state;

    try {
        consentmanager_external_cron();
    } catch (Throwable $e) {
        logScript('Consent Manager: external request maintenance failed; continuing consent expiry processing');
    }

    // Check if expiry notifications are enabled globally
    if ($consent_expiry_notification) {
        consentmanager_process_expiry_notifications();
    } else {
        logScript("Consent Manager: notifications disabled globally");
    }

    // Check if expired workflow state has been set
    if ($consent_expired_workflow_state !== '') {
        consentmanager_process_expired_auto_archive();
    } else {
        logScript("Consent Manager: automatic archiving disabled");
    }
}

function HookConsentmanagerAllAddspecialsearch($search, $select, $sql_join, $sql_filter)
{
    if (!str_starts_with($search, '!consent')) {
        return null;
    }

    $ref = substr($search, 8);
    $record = is_positive_int_loose($ref) ? consentmanager_get_consent((int) $ref) : false;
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
function HookConsentmanagerAllResource_view_tabs(array &$tabs, ?array $resource = null): void
{
    if ($resource === null || consentmanager_resource_rights_available($resource)) {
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
function HookConsentmanagerAllResource_view_rights_panels(array &$panels, array $resource): void
{
    global $lang;

    if (!consentmanager_resource_rights_available($resource)) {
        return;
    }
    $panels['consents'] = [
        'label' => $lang['consent_management'],
        'render' => 'render_consentmanager_resource_rights',
    ];
}


function HookConsentmanagerAllMegamenu_admin_link()
{
?>

<?php

    global $lang,$baseurl_short;
    if (!checkperm("a") && !checkperm("cm")) {
        return false;
    }
    ?>
    <li title="<?php echo escape($lang["manageconsent-tooltip"]); ?>">
        <a href="<?php echo $baseurl_short?>plugins/consentmanager/pages/list.php" onClick="return CentralSpaceLoad(this,true);">
            <i aria-hidden="true" class="icon-badge-check"></i>
            <span><?php echo escape($lang["manageconsent"]); ?></span>
        </a>
    </li>
    <?php
}

/** @return array ResourceBot guides available to the current user from the admin menu. */
function HookConsentmanagerAllResourcebot_sequences(): array
{
    if (!((checkperm('a') || checkperm('cm')) && consentmanager_check_read())) {
        return [];
    }
    return [
        'manage_consent' => [
            'page' => 'list.php',
            'label' => 'manageconsent',
            'finish' => 'manageconsent-tooltip',
        ],
    ];
}
