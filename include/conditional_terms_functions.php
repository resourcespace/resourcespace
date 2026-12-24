<?php

function conditional_terms_config_check()
{
    global $conditional_terms_field, $conditional_terms_value;

    return trim($conditional_terms_value) !== '' && get_resource_type_field($conditional_terms_field) !== false;
}

function register_conditional_terms_fields()
{
    global $conditional_terms_fieldvars;
    config_register_core_fieldvars("Conditional terms", $conditional_terms_fieldvars);
}


function check_conditional_terms()
{
    global $lang;

    if (!conditional_terms_config_check()) {
        $message['conditional_terms'] = [
            'status' => 'FAIL',
            'info' => $lang['conditional_terms_plugin_misconfigured'],
            'severity' => SEVERITY_WARNING,
            'severity_text' => $GLOBALS["lang"]["severity-level_" . SEVERITY_WARNING],
            ];
        return $message;
    }
}

function render_conditional_terms_check()
{
    global $lang;

    if (!conditional_terms_config_check()) {
        ?>
        <tr>
            <td colspan="2"><?php echo escape($lang['systemconfig_switch_conditional_terms']); ?></td>
            <td><b><?php echo escape($lang['status-fail']); ?></b></td>
        </tr>
        <?php
    }

    return false;
}

/**
 * Render the terms URL for a matching resource on the view page.
 *
 * @param array $link_params Resource and file parameters for this download.
 * @param bool $view_in_browser Whether the file should open inline.
 * @return bool Whether the link was rendered.
 */
function render_conditional_download_link(array $link_params, bool $view_in_browser = false): bool
{
    global $baseurl, $lang, $resource, $conditional_terms_field, $conditional_terms_value, $fields, $search, $order_by, $archive, $sort, $offset, $download_usage;

    $additional_params = array();

    $conditional_terms_resource_field_values = get_data_by_field($resource['ref'], $conditional_terms_field, false);
    $conditional_terms_field_info = get_resource_type_field($conditional_terms_field);
    if ($conditional_terms_field_info === false || !is_array($conditional_terms_resource_field_values)) {
        return false;
    }

    if ($conditional_terms_field_info['type'] === FIELD_TYPE_CATEGORY_TREE) {
        $resource_values_to_test = get_node_strings($conditional_terms_resource_field_values, false);
    } else {
        $resource_values_to_test = array_column($conditional_terms_resource_field_values, 'name');
    }

    if (!in_array((string) $conditional_terms_value, $resource_values_to_test, true)) {
        return false;
    }

    if (!$view_in_browser) {
        $redirect = "pages/download_progress.php";
    } else {
        $redirect = "pages/download.php";
        $additional_params = array(
            'direct' => '1',
            'noattach' => 'true',
            );
    }

    // For inline files, terms.php forwards the download URL to Usage after acceptance.
    if ($download_usage && !$view_in_browser) {
        $redirect = "pages/download_usage.php";
    }

    // Build redirect url
    $redirect_params = array_merge($link_params, array(
        'search' => $search,
        'offset' => $offset,
        'archive' => $archive,
        'sort' => $sort,
        'order_by' => $order_by
    ));

    $redirect_url = generateURL($redirect, $redirect_params, $additional_params);

    $link_params = array_merge($link_params, array('search' => $search, 'url' => $redirect_url));
    $return_url = generateURL($baseurl . '/pages/terms.php', $link_params, array('noredir' => 'true'));

    ?>href="<?php echo escape($return_url);?>"<?php

    return true;
}
