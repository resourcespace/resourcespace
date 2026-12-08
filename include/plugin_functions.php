<?php
/**
 * Functions related to the management of plugins.
 */

require_once __DIR__ . '/core_feature_functions.php';

/**
 * Activate a named plugin.
 *
 * Parses the plugins directory to look for a pluginname.yaml
 * file and adds the plugin to the plugins database, setting
 * the inst_version field to the version specified in the yaml file.
 *
 * @param string $name Name of plugin to be activated.
 * @return bool Returns true if plugin directory was found.
 * @see deactivate_plugin
 */
function activate_plugin($name)
{
    if (isset(CORE_FEATURES[$name])) {
        return false;
    }
    $plugin_dir = get_plugin_path($name);
    if (file_exists($plugin_dir)) {
        $plugin_yaml = get_plugin_yaml($name, false);
        # If no yaml, or yaml file but no description present, attempt to read an 'about.txt' file
        if ('' == $plugin_yaml['desc']) {
            $about = $plugin_dir . $name . '/about.txt';
            if (file_exists($about)) {
                $plugin_yaml['desc'] = substr(file_get_contents($about), 0, 95) . '...';
            }
        }

        # Add/Update plugin information.
        # Check if the plugin is already in the table.
        $c = ps_value("SELECT name as value FROM plugins WHERE name = ?", array("s", $name), '');

        if ($c == '') {
            ps_query("INSERT INTO plugins (name) VALUE (?)", array("s", $name));
        }

        ps_query("UPDATE plugins SET config_url = ?, descrip = ?, author = ?, inst_version = ?, priority = ?, update_url = ?, info_url = ?, disable_group_select = ?,
        title = ?, icon = ? WHERE name = ?", array("s", $plugin_yaml['config_url'], "s", $plugin_yaml['desc'], "s", $plugin_yaml['author'], "d", $plugin_yaml['version'],
        "i", $plugin_yaml['default_priority'], "s", $plugin_yaml['update_url'], "s", $plugin_yaml['info_url'], "i", $plugin_yaml['disable_group_select'], "s",
        $plugin_yaml['title'], "s", $plugin_yaml['icon'], "s", $plugin_yaml['name']));

        log_activity(null, LOG_CODE_ENABLED, $plugin_yaml['version'], 'plugins', 'inst_version', $plugin_yaml['name'], 'name', '', null, true);

        // Clear query cache
        clear_query_cache("plugins");

        hook("after_activate_plugin", "", array($name));
        return true;
    } else {
        return false;
    }
}
/**
 * Deactivate a named plugin.
 *
 * Blanks the inst_version field in the plugins database, which has the effect
 * of deactivating the plugin while maintaining any configuration that is stored
 * in the database.
 *
 * @param string $name Name of plugin to be deativated.
 * @see activate_plugin
 */
function deactivate_plugin($name): void
{
    if (isset(CORE_FEATURES[$name])) {
        return;
    }
    $inst_version = ps_value("SELECT inst_version AS value FROM plugins WHERE name = ?", array("s", $name), '');

    if ($inst_version >= 0) {
        # Remove the version field. Leaving the rest of the plugin information.  This allows for a config column to remain (future).
        ps_query("UPDATE plugins SET inst_version = NULL WHERE name = ?", array("s", $name));

        log_activity(null, LOG_CODE_DISABLED, '', 'plugins', 'inst_version', $name, 'name', $inst_version, null, true);
    }

    // Clear query cache
    clear_query_cache("plugins");
}

/**
 * Purge configuration of a plugin.
 *
 * Replaces config value in plugins table with NULL.  Note, this function
 * will operate on an activated plugin as well so its configuration can
 * be 'defaulted' by the plugin's configuration page.
 *
 * @param string $name Name of plugin to purge configuration.
 * @category PluginAuthors
 */
function purge_plugin_config($name)
{
    ps_query("UPDATE plugins SET config = NULL, config_json = NULL where name = ?", array("s", $name));

    // Clear query cache
    clear_query_cache("plugins");
}
/**
 * Load plugin .yaml file.
 *
 * Load a .yaml file for a plugin and return an array of its
 * values.
 *
 * @param string $plugin Name of the plugin
 * @param bool $validate Check that the .yaml file is complete. [optional, default=false]
 * @param bool $translate Translate the contents to the user's selected language (default=true)
 * @return array|bool Associative array of yaml values. If validate is false, this function will return an array of
 *                    blank values if a yaml isn't available
 */
function get_plugin_yaml($plugin, $validate = true, $translate = true)
{

    # We're not using a full YAML structure, so this parsing function will do
    $plugin_yaml['name'] = $plugin;
    $plugin_yaml['version'] = '0';
    $plugin_yaml['author'] = '';
    $plugin_yaml['info_url'] = '';
    $plugin_yaml['update_url'] = '';
    $plugin_yaml['config_url'] = '';
    $plugin_yaml['desc'] = '';
    $plugin_yaml['default_priority'] = '999';
    $plugin_yaml['disable_group_select'] = '0';
    $plugin_yaml['title'] = '';
    $plugin_yaml['icon'] = '';
    $plugin_yaml['icon-colour'] = '';

    // Validate plugin name (prevent path traversal when getting .yaml)
    if (!ctype_alnum(str_replace(["_","-"], "", $plugin))) {
        return $validate ? false : $plugin_yaml;
    }

    // Find plugin YAML
    $path = get_plugin_path($plugin) . "/" . $plugin . ".yaml";
    if (!(file_exists($path) && is_readable($path))) {
        return $validate ? false : $plugin_yaml;
    }

    $yaml_file_ptr = fopen($path, 'r');

    if ($yaml_file_ptr != false) {
        while (($line = fgets($yaml_file_ptr)) != '') {
            if (
                $line[0] != '#'
                && ($pos = strpos($line, ':')) != false
            ) {
                # Exclude comments from parsing
                $plugin_yaml[trim(substr($line, 0, $pos))] = trim(substr($line, $pos + 1));
            }
        }

        if ($plugin_yaml['config_url'] != '' && $plugin_yaml['config_url'][0] == '/') {
            # Strip leading spaces from the config url
            $plugin_yaml['config_url'] = trim($plugin_yaml['config_url'], '/');
        }

        fclose($yaml_file_ptr);

        if ($validate) {
            if (isset($plugin_yaml['name']) && $plugin_yaml['name'] == basename($path, '.yaml') && isset($plugin_yaml['version'])) {
                return $plugin_yaml;
            } else {
                return false;
            }
        }
    } elseif ($validate) {
        return false;
    }

    // Handle translations for base plugins
    global $language,$languages,$lang;
    if ($translate && $language != "en" && $language != "") {
        // Include relevant language file and use the translations instead, if set.
        if (!array_key_exists($language, $languages)) {
            exit("Invalid language");
        } // Prevent path traversal
        $plugin_lang_file = get_plugin_path($plugin) . "/languages/" . $language . ".php";
        if (file_exists($plugin_lang_file)) {
            include_once $plugin_lang_file;
            if (isset($lang["plugin-" . $plugin_yaml["name"] . "-title"])) {
                // Append the translated title so the English title is still visible, this is so it's still possible to find the relevant plugin
                // in the Knowledge Base (until we have Knowledge Base translations down the line)
                $plugin_yaml["title"] .= " (" . ($lang["plugin-" . $plugin_yaml["name"] . "-title"] ?? $plugin_yaml["title"]) . ")";
            }
            $plugin_yaml["desc"] = $lang["plugin-" . $plugin_yaml["name"] . "-desc"]  ?? $plugin_yaml["desc"];
        }
        $param = "plugin-category-" . strtolower(str_replace(" ", "-", $plugin_yaml["category"] ?? ""));
        $plugin_yaml["category"] = $lang[$param] ?? $plugin_yaml["category"] ?? "";
    }

    return $plugin_yaml;
}

/**
 * A subset json_encode function that only works on $config arrays but has none
 * of the version-to-version variability and other "unusual" behavior of PHP's.
 * implementation.
 *
 * @param $config mixed a configuration variables array. This *must* be an array
 *      whose elements are UTF-8 encoded strings, booleans, numbers or arrays
 *      of such elements and whose keys are either numbers or UTF-8 encoded
 *      strings.
 * @return string encoded version of $config or null if $config is beyond our
 *         capabilities to encode
 */
function config_json_encode($config)
{
    $i = 0;
    $simple_keys = true;

    foreach ($config as $name => $value) {
        if (!is_numeric($name) || ($name != $i++)) {
            $simple_keys = false;
            break;
        }
    }

    $output = $simple_keys ? '[' : '{';

    foreach ($config as $name => $value) {
        if (!$simple_keys) {
            $output .= '"' . config_encode($name) . '":';
        }
        if (is_string($value)) {
            $output .= '"' . config_encode($value) . '"';
        } elseif (is_bool($value)) {
            $output .= $value ? 'true' : 'false';
        } elseif (is_numeric($value)) {
            $output .= strval($value);
        } elseif (is_array($value)) {
            $output .= config_json_encode($value);
        } else {
            return null; // Give up; beyond our capabilities
        }
        $output .= ', ';
    }

    if (substr($output, -2) == ', ') {
        $output = substr($output, 0, -2);
    }

    return $output . ($simple_keys ? ']' : '}');
}

/**
 * Utility function to encode the passed string to something that conforms to
 * the json spec for a string.  Json doesn't allow strings with double-quotes,
 * backslashes or control characters in them. For double-quote and backslash,
 * the encoding is '\"' and '\\' respectively.  The encoding for control
 * characters is of the form '\uxxx' where "xxx" is the UTF-8 4-digit hex
 * value of the encoded character.
 *
 * @param $input string the string that needs encoding
 * @return an encoded version of $input
 */
function config_encode($input)
{
    $output = '';

    for ($i = 0; $i < strlen($input); $i++) {
        $char = substr($input, $i, 1);
        if (ord($char) < 32) {
            $char = '\\u' . substr('0000' . dechex(ord($char)), -4);
        } elseif ($char == '"') {
            $char = '\\"';
        } elseif ($char == '\\') {
            $char = '\\\\';
        }
        $output .= $char;
    }

    return $output;
}

/**
 * Return plugin config stored in plugins table for a given plugin name.
 *
 * Queries the plugins table for a stored config value and, if found,
 * unserializes the data and returns the result.  If config isn't found
 * returns null.
 *
 * @param string $name Plugin name
 * @return mixed|null Returns config data or null if no config.
 * @see set_plugin_config
 */
function get_plugin_config($name)
{
    global $mysql_charset;

    if (isset(CORE_FEATURES[$name]) && (int) get_sysvar('upgrade_system_level', 0) >= 35) {
        return get_core_feature_options($name);
    }

    # Need verbatim queries here
    $cache = ($GLOBALS['plugin_setup_autosave_writing'] ?? null) === $name ? '' : 'plugins';
    $configs = ps_query("SELECT config, config_json from plugins where name = ?", array("s", $name), $cache);
    $configs = $configs[0] ?? [];

    if (!array_key_exists('config', $configs) || is_null($configs['config_json'])) {
        return null;
    } elseif (array_key_exists('config_json', $configs) && function_exists('json_decode')) {
        if (!isset($mysql_charset)) {
            $configs['config_json'] = iconv('ISO-8859-1', 'UTF-8', $configs['config_json']);
        }
            return json_decode($configs['config_json'], true);
    } else {
        return unserialize(base64_decode($configs['config']));
    }
}

/**
 * Store a plugin's configuration in the database.
 *
 * Serializes the $config parameter and stores in the config
 * and config_json columns of the plugins table.
 * <code>
 * <?php
 * $plugin_config['a'] = 1;
 * $plugin_config['b'] = 2;
 * set_plugin_config('myplugin', $plugin_config);
 * ?>
 * </code>
 *
 * @param string $plugin_name Plugin name
 * @param mixed $config Configuration variable to store.
 * @see get_plugin_config
 */
function set_plugin_config($plugin_name, $config)
{
    global $db, $mysql_charset;
    $config = config_clean($config);
    if (isset(CORE_FEATURES[$plugin_name])) {
        return set_core_feature_options($plugin_name, $config);
    }
    $config_ser_bin =  base64_encode(serialize($config));
    $config_ser_json = config_json_encode($config);

    if (!isset($mysql_charset)) {
        $config_ser_json = iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $config_ser_json);
    }

    // We record the activity before running the query because log_activity() is trying to be clever and figure out the old value
    // which will make the new value also show up (incorrectly) as the old value.
    log_activity(null, LOG_CODE_EDITED, $config_ser_json, 'plugins', 'config_json', $plugin_name, 'name', null, null, true);

    ps_query("UPDATE plugins SET config = ?, config_json = ? WHERE name = ?", array("s", $config_ser_bin, "s", $config_ser_json, "s", $plugin_name));

    // An autosave clears the cache once its transaction becomes visible to other requests.
    if (($GLOBALS['plugin_setup_autosave_writing'] ?? null) !== $plugin_name) {
        clear_query_cache('plugins');
    }

    return true;
}

/**
 * Check if a plugin is activated.
 *
 * @param   string  $name Name of plugin to check
 * @param bool $require_files Whether the plugin must be present on disk. Migrations can check historical activation.
 * @return  bool    Returns true if plugin is activated.
 */
function is_plugin_activated(string $name, bool $require_files = true): bool
{
    if ($require_files && isset(CORE_FEATURES[$name])) {
        return core_feature_enabled($name);
    }
    if ($require_files && get_plugin_path($name) === false) {
        return false;
    }

    $activated = ps_query("SELECT name FROM plugins WHERE name = ? and inst_version IS NOT NULL", array("s", $name), "plugins");
    return is_array($activated) && count($activated) > 0;
}


/**
 * Keep plugin records whose directories exist in either supported plugin location.
 *
 * @param array $records Plugin records containing a name field, in caller-defined order.
 * @return array The available records in the same order, indexed from zero.
 */
function filter_available_plugins(array $records): array
{
    return array_values(array_filter(
        $records,
        static fn(array $plugin): bool => !isset(CORE_FEATURES[$plugin['name']]) && get_plugin_path($plugin['name']) !== false
    ));
}

/**
 * Get active plugins
 *
 * @return array
 */
function get_active_plugins()
{
    return filter_available_plugins(ps_query(
        'SELECT name, enabled_groups, config, config_json, priority FROM plugins WHERE inst_version >= 0 ORDER BY priority, name',
        [],
        'plugins'
    ));
}

/**
 * Identify the stored plugin settings and any additional state represented by a setup form.
 *
 * @param string $plugin_name Registered plugin name.
 * @param ?callable $state Optional reader of additional settings, e.g. mapping table rows.
 * @param bool $lock Lock the plugin row for the duration of the current save transaction.
 * @return ?string Opaque version, or null when the plugin record no longer exists.
 */
function plugin_setup_version(string $plugin_name, ?callable $state = null, bool $lock = false): ?string
{
    // On GET use the snapshot that populated the form, even if another administrator has saved since bootstrap.
    $record = null;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && in_array($plugin_name, $GLOBALS['plugins'] ?? [], true)) {
        $loaded = array_column($GLOBALS['active_plugins'] ?? [], null, 'name');
        $record = $loaded[$plugin_name] ?? null;
    }
    if ($record === null) {
        $rows = ps_query(
            'SELECT config, config_json, inst_version IS NOT NULL AS active FROM plugins WHERE name = ?'
                . ($lock ? ' FOR UPDATE' : ''),
            ['s', $plugin_name]
        );
        if ($rows === []) {
            return null;
        }
        $record = $rows[0];
    }
    $snapshot = [$record['config'], $record['config_json'], (bool) ($record['active'] ?? true)];
    if ($state !== null) {
        $snapshot[] = $state();
    }
    return hash_hmac('sha256', serialize($snapshot), $GLOBALS['scramble_key']);
}

/**
 * Lock and check the displayed settings before processing an autosave through its existing form.
 *
 * @param string $plugin_name Registered plugin name.
 * @param ?callable $state Optional additional state used when rendering this form.
 * @return void Ends stale or unavailable autosaves with an error response.
 */
function plugin_setup_autosave_begin(string $plugin_name, ?callable $state = null): void
{
    if (!isset($_POST['plugin_setup_version'])) {
        return;
    }
    require_once __DIR__ . '/ajax_functions.php';
    if (!db_begin_transaction('plugin_setup', true)) {
        ajax_send_response(500, ajax_response_fail(ajax_build_message($GLOBALS['lang']['error_fail_save'])));
    }
    $version = plugin_setup_version($plugin_name, $state, true);
    if ($version === null || !hash_equals($version, getval('plugin_setup_version', ''))) {
        db_rollback_transaction('plugin_setup', true);
        ajax_send_response(
            409,
            ajax_response_fail(ajax_build_message($GLOBALS['lang']['systemconfig_option_list_conflict']))
        );
    }
    $GLOBALS['plugin_setup_autosave_writing'] = $plugin_name;
}

/**
 * Commit an autosave and return the version the next change must match.
 *
 * @param string $plugin_name Registered plugin name.
 * @param ?callable $state Optional additional state used when rendering this form.
 * @param string $message Plain text feedback for the saved settings.
 * @return void Ends a successful autosave request. Manual form posts continue normally.
 */
function plugin_setup_autosave_finish(string $plugin_name, ?callable $state = null, string $message = ''): void
{
    if (!isset($_POST['plugin_setup_version'])) {
        return;
    }
    $version = plugin_setup_version($plugin_name, $state);
    if (!db_end_transaction('plugin_setup', true)) {
        ajax_send_response(500, ajax_response_fail(ajax_build_message($GLOBALS['lang']['error_fail_save'])));
    }
    unset($GLOBALS['plugin_setup_autosave_writing']);
    clear_query_cache('plugins');
    ajax_send_response(200, ajax_response_ok(['version' => $version, 'message' => $message]));
}

/**
 * Enable change-based saves for a setup form, using its existing controls, token and POST action.
 *
 * @param string $plugin_name Registered plugin name.
 * @param string $form_id ID of the form containing this status element.
 * @param ?callable $state Optional reader of extra settings for detecting concurrent changes.
 * @return void
 */
function render_plugin_setup_autosave(string $plugin_name, string $form_id, ?callable $state = null): void
{
    global $lang;
    ?>
    <div class="AutoSaveStatus" hidden>
        <span data-plugin-setup-form="<?php echo escape($form_id); ?>"
            data-version="<?php echo escape(plugin_setup_version($plugin_name, $state) ?? ''); ?>"
            data-saving="<?php echo escape($lang['saving']); ?>"
            data-saved="<?php echo escape($lang['saved']); ?>"
            data-error="<?php echo escape($lang['error_fail_save']); ?>"
            role="status" aria-live="polite"></span>
    </div>
    <?php
}

/**
 * Generate the first half of the "guts" of a plugin setup page from a page definition array. This
 * function deals with processing the POST that comes (usually) as a result of clicking on the Save
 * Configuration button.
 *
 * The page definition array is typically constructed by a series of calls to config_add_xxxx
 * functions (see below). See the setup page for the sample plugin for information on how to use
 * this and the associated functions.
 *
 * If wishing to store array of values in one config option, in your setup page have something like the
 * following which adds a single definition for each key of your config option:
 * foreach($usergroups as $k => $group)
 *   {
 *   global $usergroupemails;
 *   if(!isset($usergroupemails[$group["ref"]])){$usergroupemails[$group["ref"]]=array();} // Define any missing keys
 *   $page_def[] = config_add_text_list_input("usergroupemails[".$group["ref"]."]",$group["name"]); //need to pass a string that looks like: "$configoption["key"]"
 *   }
 * The key can consist of numbers, letters or an underscore contained within "" or ''. If using numbers you don't need the quote marks
 *
 *
 * @param $page_def mixed an array whose elements are generated by calls to config_add_xxxx functions
 *        each of which describes how one of the plugin's configuration variables.
 * @param $plugin_name string the name of the plugin for which the function is being invoked.
 * @param string $message Optional plain text feedback for an autosave.
 * @return void
 */
function config_gen_setup_post($page_def, $plugin_name, string $message = '')
{
    $GLOBALS['plugin_setup_autosave_enabled'][$plugin_name] = true;
    if ((getval('submit', '') != '' || getval('save', '') != '') && enforcePostRequest(false)) {
        plugin_setup_autosave_begin($plugin_name);
        $stored = isset($_POST['plugin_setup_version']) ? get_plugin_config($plugin_name) : null;
        $config = is_array($stored) ? $stored : [];
        foreach ($page_def as $def) {
            $array_offset = "";
            if (preg_match("/\[[\"|']?\w+[\"|']?\]/", $def[1], $array_offset)) {
                $array = preg_replace("/\[[\"|']?\w+[\"|']?\]/", "", $def[1]);
                preg_match("/[\"|']?\w+[\"|']?/", $array_offset[0], $array_offset);
            }

            $omit = false;
            if (!empty($array_offset)) {
                $curr_post = getval($array, "");
                if ($curr_post == "") {
                    continue;
                } //Ignore if Array already handled or blank
                foreach ($curr_post as $key => $val) {
                    $config[$array][$key] = explode(',', $val);
                    $GLOBALS[$array][$key] = explode(',', $val);
                }
                unset($_POST[$array]); //Unset once array has been handled to prevent duplicate changes
                $omit = true;
            } else {
                $config_global = (isset($GLOBALS[$def[1]]) ? $GLOBALS[$def[1]] : false);
                switch ($def[0]) {
                    case 'html':
                    case 'fixed_input':
                        $omit = true;
                        break;
                    case 'section_header':
                        $omit = true;
                        break;
                    case 'text_list':
                        $pval = getval($def[1], '');
                        $GLOBALS[$def[1]] = (trim($pval) != '') ? explode(',', $pval) : array();
                        break;
                    case 'hidden_param':
                        break;
                    default:
                        $def1_is_array = is_array($GLOBALS[$def[1]]);
                        $GLOBALS[$def[1]] = getval(
                            $def[1],
                            $def1_is_array ? [] : '',
                            false,
                            $def1_is_array ? 'is_array' : null
                        );
                        break;
                }

                hook('custom_config_post', '', array($def, $config, $omit, $config_global));
            }

            if (!$omit) {
                $config[$def[1]] = $GLOBALS[$def[1]];
            }
        }

        set_plugin_config($plugin_name, $config);
        plugin_setup_autosave_finish($plugin_name, message: $message);

        if (getval('submit', '') != '') {
            redirect('pages/team/team_plugins.php');
        }
    }
}

/**
 * Generate the second half of the "guts" of a plugin setup page from a page definition array. The
 * page definition array is typically constructed by a series of calls to config_add_xxxx functions
 * (see below). See the setup page for the sample plugin for information on how to use this and the
 * associated functions.
 *
  * If wishing to ouput array of values for one config option, in your setup page have something like the
 * following which adds a single definition for each key of your config option:
 * foreach($usergroups as $k => $group)
 *   {
 *   global $usergroupemails;
 *   if(!isset($usergroupemails[$group["ref"]])){$usergroupemails[$group["ref"]]=array();} // Define any missing keys
 *   $page_def[] = config_add_text_list_input("usergroupemails[".$group["ref"]."]",$group["name"]); //need to pass a string that looks like: "$configoption["key"]"
 *   }
 * The key can consist of numbers, letters or an underscore contained within "" or ''. If using numbers you don't need the quote marks
 *
 * @param $page_def mixed an array whose elements are generated by calls to config_add_xxxx functions
 *          each of which describes how one of the plugin's configuratoin variables.
 * @param $plugin_name string the name of the plugin for which the function is being invoked.
 * @param $upload_status string the status string returned by config_get_setup_post().
 * @param $plugin_page_heading string the heading to be displayed for the setup page for this plugin,
 *          typically a $lang[] variable.
 * @param $plugin_page_frontm string front matter for the setup page in html format. This material is
 *          placed after the page heading and before the form. Default: '' (i.e., no front matter).
 * @param array $errors Plain-text feedback to show before the front matter and form.
 * @param string $description Introduction displayed in the page header.
 * @param bool $formatted_description Preserve permitted markup and links in the introduction.
 * @param bool $custom_autosave Whether a custom POST handler implements the autosave protocol.
 */
function config_gen_setup_html(
    $page_def,
    $plugin_name,
    $upload_status,
    $plugin_page_heading,
    $plugin_page_frontm = '',
    array $errors = [],
    string $description = '',
    bool $formatted_description = false,
    bool $custom_autosave = false
) {
    global $lang;

    $autosave = $custom_autosave || !empty($GLOBALS['plugin_setup_autosave_enabled'][$plugin_name]);
    render_plugin_setup_header(
        $plugin_page_heading,
        description: $description,
        formatted_description: $formatted_description
    );
    ?>
    <div class="main-content BasicsBox plugin-setup-content">
        <?php
        foreach ($errors as $error) {
            render_top_page_error_style($error);
        }
        if ($plugin_page_frontm != '') {
            echo $plugin_page_frontm;
        }

        # For reload of page after save, add toast notification after header.php loaded.
        if (getval('save', '') != '' && getval('submit', '') == '') {
            toast_notification(ToastNotificationType::Success, $lang['saved']);
        }
        ?>
        
        <form id="form1" name="form1" method="post" action="<?php echo escape($_SERVER["PHP_SELF"]); ?>">
            <?php
            generateFormToken("form1");
            if ($autosave) {
                ?>
                <button type="submit" name="save" value="1" data-plugin-setup-default hidden></button>
                <?php
            }

            foreach ($page_def as $def) {
                $array_offset = "";
                if (preg_match("/\[[\"|']?\w+[\"|']?\]/", $def[1], $array_offset)) {
                    $array = preg_replace("/\[[\"|']?\w+[\"|']?\]/", "", $def[1]);
                    preg_match("/[\"|']?\w+[\"|']?/", $array_offset[0], $array_offset);
                }

                hook("custom_config_def", '', array($def)); //this comes first so overriding the below is possible

                switch ($def[0]) {
                    case 'section_header':
                        config_section_header($def[1], $def[2]);
                        break;
                    case 'html':
                        config_html($def[1]);
                        break;
                    case 'text_input':
                        config_text_input($def[1], $def[2], $GLOBALS[$def[1]], $def[3], $def[4], $def[5], $def[6], $def[7], $def[8]);
                        break;
                    case 'text_hidden_input':
                        $value = (trim($def[2]) !== '' ? $def[2] : $GLOBALS[$def[1]]);
                        render_hidden_input($def[1], $value);
                        break;
                    case 'text_list':
                        if (!empty($array_offset)) {
                            config_text_input($def[1], $def[2], implode(',', $GLOBALS[$array][$array_offset[0]]), $def[3], $def[4]);
                        } else {
                            config_text_input($def[1], $def[2], implode(',', $GLOBALS[$def[1]]), $def[3], $def[4]);
                        }
                        break;
                    case 'boolean_select':
                        config_boolean_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3], $def[4]);
                        break;
                    case 'single_select':
                        config_single_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3], $def[4], $def[5]);
                        break;
                    case 'multi_select':
                        config_multi_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3], $def[4], $def[5]);
                        break;
                    case 'single_user_select':
                        config_single_user_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3]);
                        break;
                    case 'multi_user_select':
                        config_multi_user_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3]);
                        break;
                    case 'single_ftype_select':
                        config_single_ftype_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3], $def[4], $def[5], $def[6], $def[7]);
                        break;
                    case 'multi_ftype_select':
                        config_multi_ftype_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3], $def[4], $def[5]);
                        break;
                    case 'single_rtype_select':
                        config_single_rtype_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3]);
                        break;
                    case 'multi_rtype_select':
                        config_multi_rtype_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3]);
                        break;
                    case 'db_single_select':
                        config_db_single_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3], $def[4], $def[5], $def[6], $def[7], $def[8]);
                        break;
                    case 'db_multi_select':
                        config_db_multi_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3], $def[4], $def[5], $def[6], $def[7], $def[8]);
                        break;
                    case 'single_group_select':
                        config_single_group_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3]);
                        break;
                    case 'multi_group_select':
                        config_multi_group_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3]);
                        break;
                    case 'checkbox_select':
                        config_checkbox_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3], $def[4], $def[5], $def[6], $def[7], $def[8], $def[9]);
                        break;
                    case 'multi_archive_select':
                        config_multi_archive_select($def[1], $def[2], $GLOBALS[$def[1]], $def[3]);
                        break;
                    case 'fixed_input':
                        render_fixed_text_question($def[1], $def[2], $def[3]);
                        break;
                    case 'percent_range':
                        config_percent_range($def[1], $def[2], $GLOBALS[$def[1]], $def[3], $def[4], $def[5]);
                        break;
                    default:
                        break;
                }
            }
            ?>
            <?php if ($autosave) {
                render_plugin_setup_autosave($plugin_name, 'form1');
                echo '<noscript>';
            } ?>
            <div class="Question">
                <input type="submit" name="save" id="save" value="<?php echo escape($lang['plugins-saveconfig']); ?>">
                <input type="submit" name="submit" id="submit" value="<?php echo escape($lang['plugins-saveandexit']); ?>">
                <div class="clearerleft"></div>
            </div>
            <?php if ($autosave) {
                echo '</noscript>';
            } ?>
        </form>
    </div>
    <?php
}

/**
 * Render the common header for a plugin configuration page.
 *
 * @param string $title Translated heading; may contain a help link.
 * @param array $parent_links Intermediate breadcrumbs below the Plugins page.
 * @param string|null $help Optional Knowledge Base path for the current breadcrumb.
 * @param string $description Introduction displayed in the page header.
 * @param bool $formatted_description Preserve permitted markup and links in the introduction.
 * @return void
 */
function render_plugin_setup_header(
    string $title,
    array $parent_links = [],
    ?string $help = null,
    string $description = '',
    bool $formatted_description = false
): void {
    global $lang, $baseurl_short;

    $formatted_title = preg_match('/<\/?[a-z][\w-]*(?:\s[^>]*)?\/?>/i', $title) === 1;
    $crumb = ['title' => $formatted_title ? strip_tags($title) : $title];
    if ($help !== null) {
        $crumb['help'] = $help;
    }
    render_page_header(
        $formatted_title ? $title : html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        [
            ['title' => $lang['systemconfig'], 'href' => $baseurl_short . 'pages/admin/admin_system_config.php'],
            ['title' => $lang['pluginmanager'], 'href' => $baseurl_short . 'pages/team/team_plugins.php'],
            ...$parent_links,
            $crumb,
        ],
        description: $description,
        formatted_description: $formatted_description,
        formatted_title: $formatted_title
    );
}

/**
 * Generate an html text section header
 *
 * @param string $title the title of the section.
 * @param string $description the user text displayed to describe the section. Usually a $lang string.
 */
function config_section_header($title, $description)
{
    ?>
    <div class="Question plugin-setup-section">
        <h2><?php echo escape($title); ?></h2>
        <?php if ($description != "") { ?>
            <p><?php echo escape($description); ?></p>
        <?php } ?>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to add
 * a section header.
 *
 * @param string $title the title of the section.
 * @param string $description Usually a $lang string.
 */
function config_add_section_header($title, $description = '')
{
    return array('section_header',$title,$description);
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a comma-separated list text entry configuration variable to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the text block. Usually a $lang string.
 * @param boolean $password whether this is a "normal" text-entry field or a password-style
 *          field. Defaulted to false.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_add_text_list_input($config_var, $label, $password = false, $width = 300)
{
    return array('text_list', $config_var, $label, $password, $width);
}

/**
 * Generate an html multi-select + options block
 *
 * @param string $name the name of the select block. Usually the name of the config variable being set.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param string array $current the current value of the config variable being set.
 * @param string array $choices the array of choices -- the options in the select block. The keys are
 *          used as the values of the options, and the values are the choices the user sees. (But see
 *          $usekeys, below.) Usually a $lang entry whose value is an array of strings.
 * @param boolean $usekeys tells whether to use the keys from $choices as the values of the options.
 *          If set to false the values from $choices will be used for both the values of the options
 *          and the text the user sees. Defaulted to true.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_multi_select($name, $label, $current, $choices, $usekeys = true, $width = 300)
{
    global $lang;
    ?>
    <div class="Question">
        <label for="<?php echo escape($name);?>" title="<?php echo escape(str_replace('%cvn', $name, $lang['plugins-configvar'])); ?>"><?php echo escape($label); ?></label>
        <div class="AutoSaveStatus">
            <span id="AutoSaveStatus-<?php echo escape($name);?>" style="display:none;"></span>
        </div>
        <fieldset
            name="<?php echo escape($name);?>[]"
            id="<?php echo escape($name);?>"
            class="MultiRTypeSelect"
            style="width:<?php echo (int) $width; ?>px"
        >
            <div class="MultiRtypeSelectContainer">
                <?php foreach ($choices as $key => $choice) {
                    $value = $usekeys ? $key : $choice; ?>
                    <span id="option<?php echo escape($value);?>">
                        <input
                            type="checkbox"
                            value="<?php echo escape($value); ?>"
                            name="<?php echo escape($name); ?>[]"
                            id="<?php echo escape($name . $choice); ?>"
                            <?php echo (in_array($value, $current)) ? ' checked="checked"' : ''; ?>
                        >
                            <?php echo escape($choice);?>
                        </input>
                        <br />
                    </span>
                <?php } ?>
            </div>
        </fieldset>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a multi select configuration variable to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param string array $choices the array of choices -- the options in the select block. The keys are
 *          used as the values of the options, and the values are the choices the user sees. (But see
 *          $usekeys, below.) Usually a $lang entry whose value is an array of strings.
 * @param boolean $usekeys tells whether to use the keys from $choices as the values of the options.
 *          If set to false the values from $choices will be used for both the values of the options
 *          and the text the user sees. Defaulted to true.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_add_multi_select($config_var, $label, $choices, $usekeys = true, $width = 300)
{
    return array('multi_select', $config_var, $label, $choices, $usekeys, $width);
}

/**
 * Generate an html single-select block for selecting one of the RS users.
 *
 * The user key (i.e., the value from the "ref" column of the user table) of the selected user is the
 * value posted.
 *
 * @param string $name the name of the select block. Usually the name of the config variable being set.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer $current the current value of the config variable being set.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_single_user_select($name, $label, $current = array(), $width = 300)
{
    global $lang;
    ?>
    <div class="Question">
        <label for="<?php echo escape($name); ?>" title="<?php echo escape(str_replace('%cvn', $name, $lang['plugins-configvar'])); ?>">
            <?php echo escape($label); ?>
        </label>
        <select
            name="<?php echo escape($name); ?>"
            id="<?php echo escape($name); ?>"
            style="width:<?php echo (int) $width; ?>px"
        >
            <?php
            $users = get_users();
            foreach ($users as $user) { ?>
                <option value="<?php echo (int) $user['ref']; ?>" <?php echo $user['ref'] == $current ? ' selected' : ''; ?>>
                    <?php echo escape($user['fullname'] . ' (' . $user['email'] . ')'); ?>
                </option>
            <?php } ?>
        </select>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a single RS user select configuration variable to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_add_single_user_select($config_var, $label, $width = 300)
{
    return array('single_user_select', $config_var,$label, $width);
}

/**
 * Generate an html multi-select block for selecting from among RS users.
 *
 * An array consisting of the user keys (i.e., values from the "ref" column of the user table) for the
 * selected users is the value posted.
 *
 * @param string $name the name of the select block. Usually the name of the config variable being set.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer array $current the current value of the config variable being set.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_multi_user_select($name, $label, $current = array(), $width = 420)
{
    global $lang;
    ?>
    <div class="Question">
        <label for="<?php echo escape($name); ?>" title="<?php echo escape(str_replace('%cvn', $name, $lang['plugins-configvar'])); ?>">
            <?php echo escape($label); ?>
        </label>
        <fieldset
            name="<?php echo escape($name); ?>[]"
            id="<?php echo escape($name); ?>"
            class="MultiRTypeSelect"
            style="width:<?php echo (int) $width; ?>px"
        >
            <div class="MultiRtypeSelectContainer">
                <?php
                $users = get_users();
                foreach ($users as $user) { ?>
                    <span id="user<?php echo (int) $user['ref'];?>">
                        <input
                            type="checkbox"
                            value="<?php echo (int) $user['ref']; ?>"
                            name="<?php echo escape($name); ?>[]"
                            id="<?php echo escape($name . $user['ref']); ?>"
                            <?php echo in_array($user['ref'], $current) ? ' checked="checked"' : ''; ?>
                        >
                            <?php echo escape($user['fullname'] . ' (' . $user['email'] . ')'); ?>
                        </input>
                    </span>
                    <br />
                <?php } ?>
            </div>
        </fieldset>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a multiple RS user select configuration variable to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer $width the width of the input field in pixels. Default: 420.
 */
function config_add_multi_user_select($config_var, $label, $width = 420)
{
    return array('multi_user_select', $config_var, $label, $width);
}

/**
 * Generate an html single-select block for selecting from among RS user groups.
 *
 * @param string $name the name of the select block. Usually the name of the config variable being set.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer array $current the current value of the config variable being set.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_single_group_select($name, $label, $current = array(), $width = 300)
{
    global $lang;
    ?>
    <div class="Question">
        <label for="<?php echo escape($name); ?>" title="<?php echo escape(str_replace('%cvn', $name, $lang['plugins-configvar'])); ?>">
            <?php echo escape($label); ?>
        </label>
        <select
            name="<?php echo escape($name); ?>"
            id="<?php echo escape($name); ?>"
            style="width:<?php echo (int) $width; ?>px"
        >
            <?php
            $usergroups = get_usergroups();
            foreach ($usergroups as $usergroup) { ?>
                <option value="<?php echo (int) $usergroup['ref']; ?>" <?php echo $usergroup['ref'] == $current ? ' selected' : ''; ?>>
                    <?php echo escape($usergroup['name']); ?>
                </option>
            <?php } ?>
        </select>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a single RS group select configuration variable to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_add_single_group_select($config_var, $label, $width = 300)
{
    return array('single_group_select', $config_var, $label, $width);
}

/**
 * Generate an html multi-select block for selecting from among RS user groups.
 *
 * An array consisting of the group keys (i.e., values from the "ref" column of the usergroup table) for the
 * selected groups is the value posted.
 *
 * @param string $name the name of the select block. Usually the name of the config variable being set.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer array $current the current value of the config variable being set.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_multi_group_select($name, $label, $current = array(), $width = 420)
{
    global $lang;
    ?>
    <div class="Question">
        <label for="<?php echo escape($name); ?>" title="<?php echo escape(str_replace('%cvn', $name, $lang['plugins-configvar'])); ?>">
            <?php echo escape($label); ?>
        </label>
        <fieldset 
            name="<?php echo escape($name); ?>"
            id="<?php echo escape($name); ?>"
            class="MultiRTypeSelect"
            style="width:<?php echo (int) $width; ?>px"
        >
            <div class="MultiRtypeSelectContainer">
                <?php
                $usergroups = get_usergroups();
                foreach ($usergroups as $usergroup) { ?>
                    <span id="usergroup<?php echo (int) $usergroup['ref']; ?>">
                        <input
                            type="checkbox"
                            value="<?php echo (int) $usergroup['ref']; ?>"
                            name="<?php echo escape($name) . '[]'; ?>"
                            id="<?php echo escape($name . $usergroup['ref']); ?>"
                            <?php echo in_array($usergroup['ref'], $current) ? ' checked="checked"' : ''; ?>
                        />
                        <label for="<?php echo escape($name . $usergroup['ref']); ?>">
                            <?php echo escape($usergroup['name']); ?>
                        </label>
                        <br />
                    </span>
                    <?php
                }
                ?>
            </div>
        </fieldset>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a multiple RS user select configuration variable to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_add_multi_group_select($config_var, $label, $width = 420)
{
    return array('multi_group_select', $config_var, $label, $width);
}

/**
 * Generate an html multi-select + options block for selecting multiple RS field types. The
 * selected field type is posted as an array of the values of the "ref" column of the selected
 * field types.
 *
 * @param string $name the name of the select block. Usually the name of the config variable being set.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param array  $current Array holding the current field IDs of the config variable being set
 * @param integer $width the width of the input field in pixels. Default: 300.
 * @param integer $size - Number of visible options. Default 7
 * @param integer $rtype - Limit to fields associated with a specific resource type
 */
function config_multi_ftype_select($name, $label, $current, $width = 300, $size = 7, $rtype = false)
{
    global $lang;

    if ($rtype === false) {
        $fields = get_resource_type_fields("", "order_by");
    } else {
        $fields = get_resource_type_fields($rtype, "order_by");
    }

    $all_resource_types = get_resource_types();
    $resource_types = array_column($all_resource_types, "name", "ref");
    ?>
    <div class="Question">
        <label for="<?php echo escape($name); ?>" title="<?php echo escape(str_replace('%cvn', $name, $lang['plugins-configvar'])); ?>">
            <?php echo escape($label); ?>
        </label>
        <fieldset
            name="<?php echo escape($name); ?>[]"
            id="<?php echo escape($name); ?>"
            class="MultiRTypeSelect"
            style="width:<?php echo (int) $width; ?>px;"
        >
            <div style="height:<?php echo (int) $size * 21;?>px;overflow:auto">
                <?php
                foreach ($fields as $field) {
                    $str_restypes = "";
                    $fieldrestypes = explode(",", (string) $field["resource_types"]);
                    $fieldrestypenames = [];

                    if ($field["global"] != 1) {
                        if ($fieldrestypes === [""]) {
                            // No types are assigned to this field
                            continue;
                        }
                        foreach ($fieldrestypes as $fieldrestype) {
                            $fieldrestypenames[] = i18n_get_translated($resource_types[$fieldrestype]);
                        }

                        if (count($fieldrestypes) < count($all_resource_types) - 2) {
                            // Don't show this if they are linked to all but one resource types
                            $str_restypes = " (" .  implode(",", $fieldrestypenames) . ")";
                        }
                    } ?>
                    <span id="ftype<?php echo (int) $field['ref'];?>">
                        <input
                            type="checkbox"
                            value="<?php echo (int) $field['ref']; ?>"
                            name="<?php echo escape($name); ?>[]"
                            id="<?php echo escape($name . $field['ref']); ?>"
                            <?php echo in_array($field['ref'], $current) ? ' checked="checked"' : ''; ?>
                        >
                            <?php echo escape(lang_or_i18n_get_translated($field['title'], 'fieldtitle-') .  $str_restypes); ?>
                        </input>
                        <br />
                    </span>
                <?php } ?>
            </div>
        </fieldset>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a multiple RS field-type select configuration variable to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_add_multi_ftype_select($config_var, $label, $width = 300, $size = 7, $ftype = false)
{
    return array('multi_ftype_select',$config_var, $label, $width,$size,$ftype);
}

/**
 * Generate an html single-select + options block for selecting one of the RS resource types. The
 * selected field type is posted as the value of the "ref" column of the selected resource type.
 *
 * @param string $name the name of the select block. Usually the name of the config variable being set.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer $current the current value of the config variable being set
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_single_rtype_select($name, $label, $current, $width = 300)
{
    global $lang;
    $rtypes = get_resource_types("", true, false, true);
    ?>
    <div class="Question">
        <label for="<?php echo escape($name); ?>" title="<?php echo escape(str_replace('%cvn', $name, $lang['plugins-configvar'])); ?>">
            <?php echo escape($label); ?>
        </label>
        <select name="<?php echo escape($name); ?>" id="<?php echo escape($name); ?>" style="width:<?php echo (int) $width; ?>px">
            <?php
            foreach ($rtypes as $rtype) { ?>
                <option value="<?php echo (int) $rtype['ref']; ?>" <?php echo $current == $rtype['ref'] ? ' selected' : ''; ?>>
                    <?php echo escape(lang_or_i18n_get_translated($rtype['name'], 'resourcetype-')); ?>
                </option>
            <?php } ?>
        </select>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a single RS resource-type select configuration variable to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_add_single_rtype_select($config_var, $label, $width = 300)
{
    return array('single_rtype_select',$config_var, $label, $width);
}

/**
 * Generate an html multi-select check boxes block for selecting multiple the RS resource types. The
 * selected field type is posted as an array of the values of the "ref" column of the selected
 * resource types.
 *
 * @param string $name the name of the select block. Usually the name of the config variable being set.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer array $current the current value of the config variable being set
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_multi_rtype_select($name, $label, $current, $width = 300)
{
    global $lang;
    $rtypes = get_resource_types();
    ?>
    <div class="Question">
        <label for="<?php echo escape($name) ?>" title="<?php echo escape(str_replace('%cvn', $name, $lang['plugins-configvar'])) ?>"><?php echo escape($label) ?></label>
        <fieldset id="<?php echo escape($name) ?>" class="MultiRTypeSelect">
            <?php foreach ($rtypes as $rtype) { ?>
                <input
                    type="checkbox"
                    value="<?php echo escape($rtype['ref']) ?>"
                    name="<?php echo escape($name) ?>[]"
                    id="<?php echo escape($name . $rtype['ref']) ?>"
                    <?php echo in_array($rtype['ref'], $current) ? ' checked="checked"' : '' ?>
                >
                <label for="<?php echo escape($name . $rtype['ref']) ?>"><?php echo escape(lang_or_i18n_get_translated($rtype['name'], 'resourcetype-')) ?></label>
                <br />
            <?php } ?>
        </fieldset>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a multiple RS resource-type select configuration variable to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_add_multi_rtype_select($config_var, $label, $width = 300)
{
    return array('multi_rtype_select', $config_var, $label, $width);
}


/**
 * Generate an html multi-select check boxes block for selecting multiple the RS archive states.
 * The selections are posted as an array of the archive states
 * archive state.
 *
 * @param string $name the name of the select block. Usually the name of the config variable being set.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer array $current the current value of the config variable being set
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_multi_archive_select($name, $label, $current, $choices, $width = 300)
{
    global $lang;
    ?>
    <div class="Question">
        <label for="<?php echo escape($name)?>" title="<?php echo escape(str_replace('%cvn', $name, $lang['plugins-configvar']))?>"><?php echo escape($label)?></label>
        <fieldset id="<?php echo escape($name)?>" class="MultiRTypeSelect">
            <?php foreach ($choices as $statekey => $statename) { ?>
                <span id="archivestate<?php echo escape($statekey) ?>">
                    <input type="checkbox"
                        value="<?php echo escape($statekey) ?>"
                        name="<?php echo escape($name) . '[]' ?>"
                        id="<?php echo escape($name . $statekey) ?>"
                        <?php echo isset($current) && $current != '' && in_array($statekey, $current) ? ' checked="checked"' : '' ?>
                    >
                    <label for="<?php echo escape($name . $statekey) ?>"><?php echo escape($statename) ?></label>
                    <br />
                </span>
            <?php } ?>
        </fieldset>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a multiple RS archive select configuration variable to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_add_multi_archive_select($config_var, $label, $choices, $width = 300)
{
    return array('multi_archive_select', $config_var, $label, $choices, $width);
}

/**
 * Generate an html single-select + options block for selecting from among rows returned by a
 * database query in which one of the columns is the unique key (by default, the "ref" column) and
 * one of the others is the text to display (by default the "name" column). The value posted is the
 * value at the intersection of the selected rown with the column given by the $ixcol variable.
 *
 * @param string $name the name of the select block. Usually the name of the config variable being set.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param string $current the current value of the config variable being set.
 * @param array $choices the array of db rows that make up the choices.
 * @param string $ixcol the key in $choices (i.e., the db column) for the value of the choice.
 *          Defaulted to 'ref'.
 * @param string $dispcolA the key in $choices (i.e., the db column) for the text to display to the
 *          user. Defaulted to 'name'.
 * @param string $dispcolB the key in $choices (i.e., the db column) for secondary text to display to
 *          the user. Defaulted to '' indicating that only $dispcolA is to be displayed.
 * @param string $fmt the formatting string for combining $dispcolA and B when both are specified.
 *          Defaulted to $lang['plugin_field_fmt']. $fmt is all literal except for %A and %B which
 *          are replaced with values. In English $fmt is '%A(%B)' which results in the i-th choice
 *          displaying as: $choices[i][$dispcolA] . '(' . $choices[i][$dispcolB] . ')'
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_db_single_select($name, $label, $current, $choices, $ixcol = 'ref', $dispcolA = 'name', $dispcolB = '', $fmt = '', $width = 300)
{
    global $lang;
    ?>
    <div class="Question">
        <label for="<?php echo escape($name); ?>" title="<?php echo escape(str_replace('%cvn', $name, $lang['plugins-configvar'])); ?>">
            <?php echo escape($label); ?>
        </label>
        <select name="<?php echo escape($name); ?>" id="<?php echo escape($name); ?>" style="width:<?php echo (int) $width; ?>px">
            <?php
            foreach ($choices as $item) {
                if ($dispcolB != '') {
                    $usertext = str_replace(array('%A', '%B'), array($item[$dispcolA], $item[$dispcolB]), $fmt == '' ? $lang['plugin_field_fmt'] : $fmt);
                } else {
                    $usertext = $item[$dispcolA];
                } ?>
                <option value="<?php echo escape($item[$ixcol]); ?>" <?php echo $item[$ixcol] == $current ? ' selected' : ''; ?>>
                    <?php echo escape($usertext); ?>
                </option>
            <?php } ?>
        </select>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a single select configuration variable whose value is chosen from among the results of
 * a db query to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param array $choices the array of db rows that make up the choices.
 * @param string $ixcol the key in $choices (i.e., the db column) for the value of the choice.
 *          Defaulted to 'ref'.
 * @param string $dispcolA the key in $choices (i.e., the db column) for the text to display to the
 *          user. Defaulted to 'name'.
 * @param string $dispcolB the key in $choices (i.e., the db column) for secondary text to display to
 *          the user. Defaulted to '' indicating that only $dispcolA is to be displayed.
 * @param string $fmt the formatting string for combining $dispcolA and B when both are specified.
 *          Defaulted to $lang['plugin_field_fmt']. $fmt is all literal except for %A and %B which are
 *          replaced with values. In English $fmt is '%A(%B)' which results in the i-th choice
 *          displaying as: $choices[i][$dispcolA] . '(' . $choices[i][$dispcolB] . ')'
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_add_db_single_select($config_var, $label, $choices, $ixcol = 'ref', $dispcolA = 'name', $dispcolB = '', $fmt = '', $width = 300)
{
    return array('db_single_select', $config_var, $label, $choices, $ixcol, $dispcolA, $dispcolB, $fmt, $width);
}

/**
 * Generate an html multi-select + options block for selecting from among rows returned by a
 * database query in which one of the columns is the unique key (by default, the "ref" column) and one
 * of the others is the text to display (by default the "name" column). The value posted is an array
 * of the values of the column given by the $ixcol variable for the rows selected.
 *
 * @param string $name the name of the select block. Usually the name of the config variable being set.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param string array $current the current value of the config variable being set.
 * @param array $choices the array of db rows that make up the choices.
 * @param string $ixcol the key in $choices (i.e., the db column) for the value of the choice
 *          Defaulted to 'ref'.
 * @param string $dispcolA the key in $choices (i.e., the db column) for the text to display to the
 *          user. Defaulted to 'name'.
 * @param string $dispcolB the key in $choices (i.e., the db column) for secondary text to display to
 *          the user.  Defaulted to '' indicating that only $dispcolA is to be displayed.
 * @param string $fmt the formatting string for combining $dispcolA and B when both are specified.
 *          Defaulted to $lang['plugin_field_fmt']. $fmt is all literal except for %A and %B which are
 *          replaced with values. In English $fmt is '%A(%B)' which results in the i-th choice
 *          displaying as: $choices[i][$dispcolA] . '(' . $choices[i][$dispcolB] . ')'
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_db_multi_select($name, $label, $current, $choices, $ixcol = 'ref', $dispcolA = 'name', $dispcolB = '', $fmt = '', $width = 300)
{
    global $lang;
    ?>
    <div class="Question">
        <label for="<?php echo escape($name); ?>" title="<?php echo escape(str_replace('%cvn', $name, $lang['plugins-configvar'])); ?>">
            <?php echo strip_tags_and_attributes($label, ['a'], ['href', 'target']); ?>
        </label>
        <fieldset
            id="<?php echo escape($name); ?>"
            class="MultiRTypeSelect"
        >
            <div class="MultiRtypeSelectContainer">
                <?php
                foreach ($choices as $item) {
                    if ($dispcolB != '') {
                        $usertext = str_replace(
                            array('%A', '%B'),
                            array($item[$dispcolA], $item[$dispcolB]),
                            $fmt == '' ? $lang['plugin_field_fmt'] : $fmt
                        );
                    } else {
                        $usertext = $item[$dispcolA];
                    } ?>
                    <span id="<?php echo escape($name . $item[$ixcol]); ?>">
                        <input
                            type="checkbox"
                            value="<?php echo escape($item[$ixcol]); ?>"
                            name="<?php echo escape($name); ?>[]"
                            id="<?php echo escape($name . $item[$ixcol]); ?>"
                            <?php echo in_array($item[$ixcol], $current) ? ' checked="checked"' : ''; ?>
                        >
                            <?php echo escape($usertext); ?>
                        </input>
                        <br />
                    </span>
                <?php } ?>
            </div>
        </fieldset>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a multi select configuration variable whose values are chosen from among the results of
 * a db query to the setup page.
 *
 * @param string $config_var the name of the configuration variable to be added.
 * @param string $label the user text displayed to label the select block. Usually a $lang string.
 * @param array $choices the array of db rows that make up the choices.
 * @param string $ixcol the key in $choices (i.e., the db column) for the value of the choice.
 *          Defaulted to 'ref'.
 * @param string $dispcolA the key in $choices (i.e., the db column) for the text to display to the
 *          user. Defaulted to 'name'.
 * @param string $dispcolB the key in $choices (i.e., the db column) for secondary text to display to
 *          the user. Defaulted to '' indicating that only $dispcolA is to be displayed.
 * @param string $fmt the formatting string for combining $dispcolA and B when both are specified.
 *          Defaulted to $lang['plugin_field_fmt']. $fmt is all literal except for %A and %B which are
 *          replaced with values. In English $fmt is '%A(%B)' which results in the i-th choice
 *          displaying as: $choices[i][$dispcolA] . '(' . $choices[i][$dispcolB] . ')'
 * @param integer $width the width of the input field in pixels. Default: 300.
 */
function config_add_db_multi_select($config_var, $label, $choices, $ixcol = 'ref', $dispcolA = 'name', $dispcolB = '', $fmt = '', $width = 300)
{
    return array('db_multi_select', $config_var, $label, $choices, $ixcol, $dispcolA, $dispcolB, $fmt, $width);
}

/**
 * Return a data structure that will instruct the configuration page generator functions to
 * add a hidden configuration variable.
 *
 * @param string $config_var the name of the configuration variable to be added.
 */
function config_add_hidden($config_var)
{
    return array('hidden_param', $config_var);
}

/**
 *  Deprecated -- use config_text_input instead
 */
function config_text_field($name, $label, $value, $size = '30')
{
    config_text_input($name, $label, $value, false, $size * 10);
}

/**
 *  Deprecated -- use config_multi_user_select instead
 */
function config_userselect_field($name, $label, $values = array())
{
    config_multi_user_select($name, $label, $values);
}

/**
 *  Deprecated -- use config_single_ftype_select instead
 */
function config_field_select($name, $label, $value)
{
    config_single_ftype_select($name, $label, $value);
}

/**
 *  Deprecated -- use config_boolean_select instead
 */
function config_boolean_field($name, $label, $value)
{
    config_boolean_select($name, $label, $value, array('False','True'));
}

/**
 *  Deprecated -- use config_db_multi_select instead
 */
function config_custom_select_multi($name, $label, $available, $values, $index = 'ref', $nameindex = 'name', $additional = '')
{
    config_db_multi_select($name, $label, $values, $available, $index, $nameindex, $additional, '%A(%B)');
}

/**
 *  Deprecated -- use config_single_select instead
 */
function config_custom_select($name, $label, $available, $value)
{
    config_single_select($name, $label, $value, $available, false);
}

function get_plugin_css()
{
    global $plugins,$baseurl,$language,$css_reload_key;

    $plugincss = "";
    for ($n = count($plugins) - 1; $n >= 0; $n--) {
        if (!isset($plugins[$n])) {
            continue;
        }

        $name = $plugins[$n];
        if (!isset(CORE_FEATURES[$name])) {
            $css_directory = get_plugin_path($name) . '/css';
            $css_url = get_plugin_path($name, true) . '/css';
            foreach (['style.css', 'style-dark.php', 'style-' . safe_file_name($language) . '.css'] as $file) {
                if (is_file($css_directory . '/' . $file)) {
                    $url = generateURL($css_url . '/' . $file, ['css_reload_key' => $css_reload_key]);
                    $plugincss .= '<link href="' . escape($url) . '" rel="stylesheet" type="text/css" '
                        . 'media="screen,projection,print" class="plugincss" />';
                }
            }
        }
        # additional plugin css functionality
        $plugincss .= hook('moreplugincss', '', array($plugins, $n));
    }

    return $plugincss;
}
/*
Activate language and configuration for plugins for use on setup page if plugin is not enabled for user group

@param string $plugin_name the name of the plugin to activate
*/
function plugin_activate_for_setup($plugin_name)
{
    // Add language file
    register_plugin_language($plugin_name);

    // Include <plugin>/hooks/all.php case functions are included here
    $pluginpath = get_plugin_path($plugin_name);
    $hookpath = $pluginpath . "/hooks/all.php";

    if (file_exists($hookpath)) {
        include_once $hookpath;
    }

    // Include plugin configuration for displaying on Options page
    $active_plugin = ps_query("SELECT `name`, enabled_groups, config, config_json FROM plugins WHERE `name` = ? AND inst_version >= 0 order by priority", array("s", $plugin_name));

    if (empty($active_plugin)) {
        include_plugin_config($plugin_name);
    } else {
        include_plugin_config($plugin_name, $active_plugin[0]['config'], $active_plugin[0]['config_json']);
    }

    return true;
}

/**
 * Includes configuration files for a specified plugin.
 *
 * @param string $plugin_name The name of the plugin whose configuration files are to be included.
 * @param string $config Optional serialized base64-encoded configuration string.
 * @param string $config_json Optional JSON-encoded configuration string.
 * @return void This function does not return a value; it modifies global variables.
 */
function include_plugin_config($plugin_name, $config = "", $config_json = "")
{
    global $mysql_charset;

    if (isset(CORE_FEATURES[$plugin_name])) {
        // Preferences saved by earlier installations can contain nested options.
        $options = $config_json !== null && $config_json !== ''
            ? json_decode($config_json, true)
            : ($config ? unserialize(base64_decode($config), ['allowed_classes' => false]) : []);
        foreach ($options ?? [] as $name => $value) {
            $GLOBALS[$name] = $value;
        }
        if ($plugin_name === 'conditional_terms') {
            require_once __DIR__ . '/conditional_terms/conditional_terms_functions.php';
        }
        return;
    }

    $pluginpath = get_plugin_path($plugin_name);

    $configpath = $pluginpath . "/config/config.default.php";
    if (file_exists($configpath)) {
        include_once $configpath;
    }

    $configpath = $pluginpath . "/config/config.php";
    if (file_exists($configpath)) {
        include_once $configpath;
    }

    if ($config_json != "" && function_exists('json_decode')) {
        if (!isset($mysql_charset)) {
            $config_json = iconv('ISO-8859-1', 'UTF-8', $config_json);
        }

        $config_json = json_decode($config_json, true);
        if ($config_json) {
            foreach ($config_json as $key => $value) {
                $$key = $value;
            }
        }
    } elseif ($config != "") {
        $config = unserialize(base64_decode($config));
        foreach ($config as $key => $value) {
            $$key = $value;
        }
    }

    # Copy config variables to global scope.
    unset($plugin_name, $config, $config_json, $configpath);
    $vars = get_defined_vars();
    foreach ($vars as $name => $value) {
        global $$name;
        $$name = $value;
    }
}


/**
 * Registers the language files for a specified plugin.
 *
 * @param string $plugin The name of the plugin for which to register language files.
 * @return void This function does not return a value; it modifies the global $lang variable.
 */
function register_plugin_language($plugin)
{
    global $plugins,$language,$pagename,$lang,$applicationname,$customsitetext;

    if (isset(CORE_FEATURES[$plugin])) {
        return; // Built-in translations are already in the core language pack.
    }

    # Include language file
    $langpath = get_plugin_path($plugin) . "/languages/";

    if (file_exists($langpath . "en.php")) {
        include $langpath . "en.php";
    }

    if ($language != "en") {
        if (
            substr($language, 2, 1) == '-'
            && substr($language, 0, 2) != 'en'
            && file_exists($langpath . safe_file_name(substr($language, 0, 2)) .  ".php")
        ) {
            include $langpath . safe_file_name(substr($language, 0, 2)) . ".php";
        }

        if (file_exists($langpath . safe_file_name($language) . ".php")) {
            include $langpath . safe_file_name($language) . ".php";
        }
    }

    // If we have custom text created from Manage Content we need to reset this
    if (isset($customsitetext)) {
        foreach ($customsitetext as $customsitetextname => $customsitetextentry) {
            $lang[$customsitetextname] = $customsitetextentry;
        }
    }
}

/**
 * Retrieves the file path for a specified plugin.
 *
 * This function checks both the standard plugin directory and the user-uploaded filestore directory to locate
 * the plugin. It can return either the file path on disk or a URL to the plugin based on the provided parameter.
 *
 * @param string $plugin The short name of the plugin to locate.
 * @param bool $url Optional. If true, return the URL to the plugin instead of the file path. Default is false.
 * @return string|false The path to the plugin on disk or the URL to the plugin, or false if the plugin is not found.
 */
function get_plugin_path($plugin, $url = false)
{
    # For the given plugin shortname, return the path on disk
    # Supports plugins being in the filestore folder (for user uploaded plugins)
    global $baseurl_short,$storagedir,$storageurl;

    # Sanitise $plugin
    $plugin = safe_file_name($plugin);
    if ($plugin === '') {
        return false;
    }

    if (isset(CORE_FEATURES[$plugin])) {
        return false;
    }

    # Standard location
    $pluginpath = __DIR__ . "/../plugins/" . $plugin;
    if (is_dir($pluginpath)) {
        return $url ? $baseurl_short . "plugins/" . $plugin : $pluginpath;
    }

    # Filestore location
    $pluginpath = $storagedir . "/plugins/" . $plugin;
    if (is_dir($pluginpath)) {
        return $url ? $storageurl . "/plugins/" . $plugin : $pluginpath;
    }

    return false;
}

/**
 * Registers a specified plugin by including its hooks and API bindings.
 *
 * This function attempts to load hook files specific to the current page, as well as an 'all' hook that is
 * applicable across all pages. Additionally, it loads any API bindings that the plugin may have.
 *
 * @param string $plugin The short name of the plugin to register.
 * @return bool Always returns true after attempting to include the relevant files.
 */
function register_plugin($plugin)
{
    global $plugins,$language,$pagename,$lang,$applicationname;

    # Also include plugin hook file for this page.
    if ($pagename == "collections_frameless_loader") {
        $pagename = "collections";
    }

    $pluginpath = isset(CORE_FEATURES[$plugin]) ? __DIR__ . '/' . $plugin : get_plugin_path($plugin);

    $hookpath = $pluginpath . "/hooks/" . $pagename . ".php";
    if (file_exists($hookpath)) {
        include_once $hookpath;
    }

    # Support an 'all' hook
    $hookpath = $pluginpath . "/hooks/all.php";
    if (file_exists($hookpath)) {
        include_once $hookpath;
    }

    # Support standard location for API bindings
    $api_bindings_path = $pluginpath . "/api/api_bindings.php";
    if (file_exists($api_bindings_path)) {
        include_once $api_bindings_path;
    }

    return true;
}

/**
* Encode complex plugin configuration (e.g mappings defined by users on plugins' setup page)
*
* @param mixed $c Configuration requiring encoding
*
* @return string
*/
function plugin_encode_complex_configs($c)
{
    return base64_encode(serialize($c));
}

/**
* Decode complex plugin configuration (e.g mappings defined by users on plugins' setup page)
*
* @param string $b64sc Configuration encoded prior with {@see plugin_encode_complex_configs()}
*
* @return mixed
*/
function plugin_decode_complex_configs(string $b64sc)
{
    return unserialize(base64_decode($b64sc));
}

/**
 * Check a plugin's group restriction, using null for the global bootstrap context.
 *
 * @param string|null $groups Comma-separated group references from the plugin registry.
 * @param bool $global_only Whether the plugin manifest disables group selection.
 * @param int|null $group Current user's group, or null before a user has been selected.
 * @return bool Whether the plugin is available in this context.
 */
function plugin_enabled_for_group(?string $groups, bool $global_only, ?int $group): bool
{
    return $global_only || ($groups ?? '') === ''
        || ($group !== null && in_array((string) $group, explode(',', $groups), true));
}

/**
 * Return the global plugins a fresh request starts with, before setting up a user.
 *
 * @return string[] Plugin names in bootstrap order.
 */
function get_global_plugin_names(): array
{
    return array_column(array_filter(get_active_extensions(), static function (array $plugin): bool {
        return extension_enabled_for_group($plugin, null);
    }), 'name');
}

/**
 * Load group specific plugins and reorder plugins list
 *
 * @param  int   $usergroup Usergroup reference
 * @param  array $plugins   Enabled Plugins
 * @param bool $register Load group configuration, hooks and languages. Set false to only resolve names.
 * @return array
 */
function register_group_access_plugins(?int $usergroup = -1, array $plugins = [], bool $register = true): array
{
    // Retain callback ordering while dropping features that belonged only to the previous user.
    $unavailable_features = CORE_FEATURES;
    $active_plugins = get_active_extensions();

    foreach ($active_plugins as $plugin) {
        if (!extension_enabled_for_group($plugin, $usergroup)) {
            continue;
        }
        unset($unavailable_features[$plugin['name']]);
        if ($register && !extension_enabled_for_group($plugin, null)) {
            include_plugin_config($plugin['name'], $plugin['config'], $plugin['config_json']);
            register_plugin($plugin['name']);
            register_plugin_language($plugin['name']);
        }
        $plugins[] = $plugin['name'];
    }

    $resolved = array_values(array_diff(array_unique($plugins), array_keys($unavailable_features)));
    if ($register && $resolved !== ($GLOBALS['plugins'] ?? [])) {
        $GLOBALS['hook_cache'] = [];
    }
    return $resolved;
}

/**
 * Load ALL group specific plugins and reorder plugins list
 * This will bypass any group access controls for use with CLI scripts
 *
 * @param  array $plugins   Enabled Plugins
 * @return array
 */
function register_all_group_access_plugins(array $plugins): array
{
    # Load group specific plugins and reorder plugins list
    $active_plugins = get_active_extensions();

    foreach ($active_plugins as $plugin) {
        # Check group access and applicable for this user in the group, only if group access is permitted as otherwise will have been processed already
        if (!extension_enabled_for_group($plugin, null)) {
            include_plugin_config($plugin['name'], $plugin['config'], $plugin['config_json']);
            register_plugin($plugin['name']);
            register_plugin_language($plugin['name']);
            $plugins[] = $plugin['name'];
        } else {
            $plugins[] = $plugin['name'];
        }
    }

    return array_values(array_unique($plugins));
}

/**
 * Render the plugin in the Plugin Manager with options to activate and configure.
 *
 * @param  array   $plugin    An array containing the plugin data, loaded from the plugin table
 * @param  boolean $active    If true, display options to deactivate and allow group configuration
 * @return void
 */
function RenderPlugin($plugin, $active = true)
{
    global $lang, $plugin_config_url, $baseurl_short, $disabled_plugins, $disabled_plugins_message;

    // Determine activation/deactivation labels, classes, and icons
    $is_legacy = isset($plugin["legacy_inst"]);
    $label = $is_legacy ? $lang["plugins-legacyinst"] : ($active ? $lang["plugins-deactivate"] : $lang["plugins-activate"]);
    $class = $is_legacy ? "nowrap" : ($active ? "p-deactivate" : "p-activate");
    $icon = $is_legacy ? "" : ($active ? "icon-circle-x" : "icon-circle-plus");
    $href = $is_legacy ? "" : $plugin['name'];

    // Determine icon colour
    $icon_colour = isset($plugin["icon-colour"]) && isValidCssColor($plugin["icon-colour"])
        ? $plugin["icon-colour"]
        : "";

    // Handle no icon or old Font Awesome icon
    if ($plugin['icon'] == "" || str_starts_with($plugin['icon'], "fa ") || str_starts_with($plugin['icon'], "fa-")) {
        $plugin['icon'] = "plug-2";
    }

    // Render the plugin display
    echo '<div class="PluginDisplay">';
    echo '<h2>';
    echo '<span class="plugin-header">';
    echo '<i class="plugin-icon lucide-lg icon-' . escape($plugin['icon']) . '"';
    echo $icon_colour != "" ? ' style="color:' . escape($icon_colour) . ';"' : '';
    echo '></i>';
    echo '<span class="plugin-title">' . escape($plugin['title'] ?: $plugin['name']) . '</span>';
    echo '</span>';
    echo '</h2>';
    echo '<p>' . escape($plugin['desc']) . '</p>';
    echo '<p class="PluginTools">';

    // Render activation/deactivation or disabled message
    if (!$is_legacy && (!in_array($plugin["name"], $disabled_plugins) || isset($plugin["inst_version"]))) {
        echo '<a href="#' . escape($href) . '" class="' . escape($class) . '">';
        echo '<i class="' . escape($icon) . '"></i>&nbsp;' . escape($label);
        echo '</a>';
    } elseif (in_array($plugin["name"], $disabled_plugins)) {
        $message = $disabled_plugins_message ?: $lang['plugins-disabled-plugin-message'];
        echo strip_tags_and_attributes(i18n_get_translated($message), ['a'], ['href', 'target']);
    }

    // Render "more info" link if available
    if (!empty($plugin['info_url'])) {
        echo '<a class="nowrap" href="' . escape($plugin['info_url']) . '" target="_blank">';
        echo '<i class="icon-book-text"></i>&nbsp;' . escape($lang['plugins-moreinfo']);
        echo '</a> ';
    }

    // Render group access link for active plugins
    if ($active && empty($plugin['disable_group_select'])) {
        echo '<a onClick="return CentralSpaceLoad(this, true);" class="nowrap" href="';
        echo $baseurl_short . 'pages/team/team_plugins_groups.php?plugin=' . urlencode($plugin['name']);
        echo '"><i class="icon-users-round"></i>&nbsp;' . escape($lang['groupaccess']);
        if (!empty(trim((string) $plugin['enabled_groups']))) {
            $s = explode(",", $plugin['enabled_groups']);
            echo ' <span class="Pill">' . count($s) . '</span>';
        }
        echo '</a> ';
    }

    // Render configuration options link if available
    if (!empty($plugin['config_url']) && $active) {
        $plugin_config_url = (substr($plugin['config_url'], 0, 8) === "/plugins")
            ? str_replace("/plugins/" . $plugin['name'], get_plugin_path($plugin['name'], true), $plugin['config_url'])
            : $baseurl_short . $plugin['config_url'];
        echo '<a onClick="return CentralSpaceLoad(this, true);" class="nowrap" href="' . escape($plugin_config_url) . '">';
        echo '<i class="icon-settings"></i>&nbsp;' . escape($lang['options']);
        echo '</a> ';
    }

    // Render purge configuration link if applicable
    if (!empty($plugin['config'])) {
        echo '<a href="#' . escape($plugin['name']) . '" class="p-purge">';
        echo '<i class="icon-trash-2"></i>&nbsp;' . escape($lang['purge']);
        echo '</a> ';
    }

    echo '</p></div>';
}
