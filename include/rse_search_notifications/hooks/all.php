<?php

include_once __DIR__ . '/../search_notifications_functions.php';

function HookRse_search_notificationsAllRender_search_actions_add_option($options)
    {
    global $lang, $watched_searches_url, $search, $restypes, $archive, $k, $system_read_only, $anonymous_login, $username;

    // Make sure this check takes place before $GLOBALS["hook_return_value"] can be unset by subsequent calls to hook()
    if(isset($GLOBALS["hook_return_value"]) && is_array($GLOBALS["hook_return_value"]))
        {
        // @see hook() for an explanation about the hook_return_value global
        $options = $GLOBALS["hook_return_value"];
        }

    if (isset($anonymous_login) && $username == $anonymous_login)
        {
        return $options;
        }

    if($k != '' || $system_read_only)
        {
        return false;
        }

    // Prevent watch if search criteria are absent
    if(    (!isset($search)   || $search == '') 
        && (!isset($restypes) || $restypes == '') 
        && (!isset($archive)  || $archive == '') )
        {
        return array();
        }

    $option = array(
        'value'     => 'watch_this_search',
        'label'     => $lang['search_notifications_watch_this_search'],
        'data_attr' => array(
            'url' => escape($watched_searches_url),
            'params' => escape(encode_js_value([
                'callback' => 'add', 'search' => $search, 'restypes' => $restypes, 'archive' => $archive,
            ])),
        ),
        'category' => ACTIONGROUP_ADVANCED
    );

    array_push($options, $option);

    return $options;
    }

function HookRse_search_notificationsAllRender_actions_add_collection_option($top_actions,array $options)
    {
    if($top_actions)
        {
        return;
        }
    
    // Make sure this check takes place before $GLOBALS["hook_return_value"] can be unset by subsequent calls to hook()
    if(isset($GLOBALS["hook_return_value"]) && is_array($GLOBALS["hook_return_value"]))
        {
        // @see hook() for an explanation about the hook_return_value global
        $options = $GLOBALS["hook_return_value"];
        }

    return HookRse_search_notificationsAllRender_search_actions_add_option($options);
    }

/**
 * Submit the search or collection action with the same token as the account form.
 *
 * @param string $id Search actions dropdown ID.
 * @return string JavaScript switch case for the shared action handler.
 */
function HookRse_search_notificationsAllRender_actions_add_option_js_case(string $id): string
{
    $selector = encode_js_value('#' . $id . ' option:selected');
    $token = generate_csrf_js_object('watched_searches');
    return <<<JS
    case 'watch_this_search': {
        const option = jQuery({$selector});
        const form = jQuery('<form>', {method: 'post', action: option.data('url')});
        const fields = {...option.data('params'), ...{$token}};
        Object.entries(fields).forEach(([name, value]) => {
            jQuery('<input>', {type: 'hidden', name: name, value: value}).appendTo(form);
        });
        CentralSpacePost(form[0], true);
        break;
    }
    JS;
}
