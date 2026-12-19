<?php

/**
 * Map a directory login name to the ResourceSpace username, including the configured suffix.
 *
 * @param string $username Username supplied to LDAP authentication.
 * @return string ResourceSpace username used for account lookup and creation.
 */
function simpleldap_get_username(string $username): string
{
    global $simpleldap;

    $suffix = $simpleldap['usersuffix'];
    if ($suffix === '') {
        return $username;
    }

    return $username . (str_starts_with($suffix, '.') ? '' : '.') . $suffix;
}

/**
 * Open one LDAP connection with mandatory server certificate checks.
 * LDAP URLs and legacy hosts on ports other than 636 must complete StartTLS.
 *
 * @param array $settings SimpleLDAP configuration.
 * @return LDAP\Connection|false Secure connection or false before any bind on failure.
 */
function simpleldap_connect_secure(array $settings): LDAP\Connection|false
{
    if (
        !function_exists('ldap_connect')
        || !defined('LDAP_OPT_X_TLS_REQUIRE_CERT')
        || !defined('LDAP_OPT_X_TLS_DEMAND')
    ) {
        return false;
    }
    $url = trim($settings['ldapserver'] ?? '');
    if ($url === '' || preg_match('/[\x00-\x20]/', $url)) {
        return false;
    }
    if (!str_contains($url, '://')) {
        $port = filter_var($settings['port'] ?? '', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        if ($port === false) {
            return false;
        }
        $url = ($port === 636 ? 'ldaps://' : 'ldap://') . $url . ':' . $port;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['ldap', 'ldaps'], true) || !parse_url($url, PHP_URL_HOST)) {
        return false;
    }

    $previous = $GLOBALS['use_error_exception'] ?? false;
    $GLOBALS['use_error_exception'] = true;
    try {
        // LDAPS uses the global TLS options at connection creation.
        if (!ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND)) {
            return false;
        }
        $connection = ldap_connect($url);
        if (!$connection) {
            return false;
        }
        if (
            !ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, 2)
            || !ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3)
            || !ldap_set_option($connection, LDAP_OPT_REFERRALS, 0)
            || ($scheme === 'ldap' && (!function_exists('ldap_start_tls') || !ldap_start_tls($connection)))
        ) {
            ldap_unbind($connection);
            return false;
        }
        return $connection;
    } catch (Throwable $error) {
        debug('SimpleLDAP secure connection failed: ' . $error->getMessage());
        return false;
    } finally {
        $GLOBALS['use_error_exception'] = $previous;
    }
}

/**
 * Confirm that a secure LDAP connection can perform a bounded root DSE read.
 * This forces LDAPS to connect and verify the server certificate before setup
 * reports that the server is reachable.
 *
 * @param array $settings SimpleLDAP configuration.
 * @return bool Whether the server completed the read.
 */
function simpleldap_test_connection(array $settings): bool
{
    $connection = simpleldap_connect_secure($settings);
    if ($connection === false) {
        return false;
    }

    $previous = $GLOBALS['use_error_exception'] ?? false;
    $GLOBALS['use_error_exception'] = true;
    try {
        return ldap_read($connection, '', '(objectClass=*)', ['supportedLDAPVersion'], 0, 1, 2) !== false;
    } catch (Throwable $error) {
        debug('SimpleLDAP connection test failed: ' . $error->getMessage());
        return false;
    } finally {
        $GLOBALS['use_error_exception'] = $previous;
        ldap_unbind($connection);
    }
}

/**
 * Authenticate to the directory by binding and performing an LDAP search.
 *
 * @param string $username Directory username.
 * @param string $password Password supplied by the user.
 * @param bool|null $bound Reports whether binding succeeded independently of the user lookup.
 * @return array|false User details or false on failure.
 */
function simpleldap_authenticate(string $username, string $password, ?bool &$bound = null)
{
    $bound = false;
    if (!function_exists('ldap_connect')) {
        return false;
    }
    // given a username and password, return false if not authenticated, or
    // associative array of displayname, username, e-mail, group if valid
    global $simpleldap;

    $email_attribute = mb_strtolower($simpleldap['email_attribute']);
    $phone_attribute = mb_strtolower($simpleldap['phone_attribute']);
    $loginfield = $simpleldap['loginfield'];
    $userdomain = $simpleldap['domain'];
    $searchdns = explode(";",$simpleldap['basedn']); // These can be searched in parallel

    if (!(strlen($password) > 0 && strlen($username) > 0)){
        return false;
    }

    $ds = simpleldap_connect_secure($simpleldap);
    if (!$ds) {
        return false;
    }
    $ldap_username = ldap_escape($username, '', LDAP_ESCAPE_DN);

    // Bind to server
    // Set up array of different username formats to try and bind with
    $binddomains = explode(";",$simpleldap['basedn']);
    $binduserstrings[] = $ldap_username;
    if (
        (!isset($simpleldap['ldaptype']) || $simpleldap['ldaptype'] == 1)
        && strpos($ldap_username, "@" .  $userdomain) === false
        ) {
        // Ad and not in username@domain format, add that as well as cn
        $binduserstrings[] = $ldap_username . "@" . ldap_escape($userdomain, '', LDAP_ESCAPE_DN);
        foreach ($binddomains as $binddomain) {
            $binduserstrings[] = $loginfield . "=" . $ldap_username . "," . $binddomain;
            $binduserstrings[] = "cn=" . $ldap_username . "," . $binddomain;
        }
    } else {
        foreach ($binddomains as $binddomain) {
            $binduserstrings[] = $loginfield . "=" . str_replace("@" .  $userdomain,"",$ldap_username) . "," . $binddomain;
            $binduserstrings[] = "cn=" . str_replace("@" .  $userdomain,"",$ldap_username) . "," . $binddomain;
        }
    }
    // Try binding with each
    $login = false;
    foreach (array_unique($binduserstrings) as $binduserstring) {
        debug("LDAP - Attempting to bind to LDAP server as : " . $binduserstring);
        $previous = $GLOBALS['use_error_exception'] ?? false;
        $GLOBALS["use_error_exception"] = true;
        try {
            $login = ldap_bind($ds, $binduserstring, $password);
            if ($login) {
                $bound = true;
                break;
            }
        } catch (Exception $e) {
            $message = $e->getMessage();
            debug("LDAP ERROR: LDAP bind failed " . $message);
            if (strpos($message, "Can't contact") !== false) {
                // Server is not accesssible, no point in trying different bind formats
                return false;
            }
        } finally {
            $GLOBALS['use_error_exception'] = $previous;
        }
    }
    if (!$login) {
        debug("LDAP - failed to bind to LDAP server");
        return false;
    }

    // Search
    $ldapgroupfield = $simpleldap['ldapgroupfield'];
    $attributes = array("displayname",$ldapgroupfield,$email_attribute,$phone_attribute);
    if (strpos($ldap_username, "@" .  $userdomain) !== false) {
        // Remove domain suffix for search
        $ldap_username = str_replace("@" .  $userdomain,"",$ldap_username);
    }
    $filter = "(&(objectClass=person)(". $loginfield . "=" . ldap_escape($ldap_username,'',LDAP_ESCAPE_FILTER) . "))";

    debug("LDAP - performing search: filter=" . $filter);
    debug("LDAP - retrieving attributes: " . implode(",",$attributes));

    $foundmatch = false;
    foreach ($searchdns as $searchdn)
        {
        debug("LDAP - preparing search DN: " . $searchdn);
        $ldapresult = ldap_search($ds, $searchdn, $filter, $attributes);
        if ($ldapresult) {
            $resultcount = ldap_count_entries($ds,$ldapresult);
            debug("LDAP - found " . $resultcount . " entries");
            if ($resultcount > 0) {
                $foundmatch = true;
                break;
            }
        }
    }
    if (!$foundmatch) {
        debug("LDAP - search returned no values");
        return false;
    }

    $entries = ldap_get_entries($ds, $ldapresult);
    if ($entries["count"] > 0) {
        debug("LDAP - search returned values");
        if (isset($entries[0]['displayname']) && count($entries[0]['displayname']) > 0) {
            $displayname = simpleldap_to_utf8($entries[0]['displayname'][0]);
        } else {
            $displayname = '';
        }

        $department = '';
        debug("LDAP - checking for group attribute - " . $ldapgroupfield);

        $usermemberof=array();

        if (isset($entries[0][$ldapgroupfield]) && count($entries[0][$ldapgroupfield]) > 0) {
            debug("LDAP - found group attribute - checking against configured mappings");
            $usermemberofgroups=$entries[0][$ldapgroupfield];
            $deptresult = ps_query('SELECT ldapgroup, rsgroup FROM simpleldap_groupmap ORDER BY priority ASC');

            // Go through each configured ldap->RS group mapping, adding each to the array of groups that user is a member of. Update $department with each match so we end up with the highest priority dept
            foreach ($deptresult as $thedeptresult) {
                $deptname = $thedeptresult['ldapgroup'];
                $deptmap = $thedeptresult['rsgroup'];
                $knowndept[strtolower($deptname)] = $deptmap;
                if (
                    (isset($deptmap) && !empty($deptmap))
                    && in_array(strtolower($deptname), array_map('strtolower', $usermemberofgroups))
                    ) {
                    $department=$deptname;
                    $usermemberof[]=$deptname;
                }
            }
            // Go through all mappings and add any unknown groups to the list of mappings so that it can be easily used (LDAP group names can be hard to remember)
            foreach ($usermemberofgroups as $usermemberofgroup) {
                if (
                    !isset($knowndept[strtolower($usermemberofgroup)]) // This group is not in the current list
                    && !is_numeric($usermemberofgroup)
                    ) {
                    // Ignore numbers; some ldap servers return a result count as the first value
                    $newdept = simpleldap_to_utf8($usermemberofgroup);
                    $usermemberof[]=$newdept;
                    ps_query("REPLACE INTO simpleldap_groupmap (ldapgroup, rsgroup) VALUES (?, NULL)", ['s', $newdept]);
                }
            }
        }
        // Extract email info
        if (isset($entries[0][$email_attribute]) && count($entries[0][$email_attribute]) > 0) {
            $email = simpleldap_to_utf8($entries[0][$email_attribute][0]);
        } elseif (strpos($username, "@" . $simpleldap['emailsuffix']) === false) {
            $email = $username . '@' . $simpleldap['emailsuffix'];
        } else {
            $email = $username;
        }

        // Extract phone info
        if (isset($entries[0][$phone_attribute]) && count($entries[0][$phone_attribute]) > 0) {
            $phone = simpleldap_to_utf8($entries[0][$phone_attribute][0]);
        } else {
            $phone = $GLOBALS["lang"]['unknown'];
        }

        $return['domain'] = $userdomain;
        $return['username'] = $username;
        $return['binduser'] = $binduserstring;
        $return['displayname'] = $displayname;
        $return['group'] = $department;
        $return['email'] = $email;
        $return['phone'] = $phone;
        $return['memberof'] = $usermemberof;
    } else {
        $return = false;
    }

    ldap_unbind($ds);
    return $return;
}


/**
* Helper function to convert received data from LDAP server to UTF-8
*
* @param string $str String to convert to UTF8
*
* @return string
*/
function simpleldap_to_utf8($str)
{
    global $simpleldap;

    if (!is_string($str) || !isset($simpleldap['ldap_encoding']) || trim($simpleldap['ldap_encoding']) == "") {
        return $str;
    }
    $converted_str = iconv($simpleldap['ldap_encoding'], "UTF-8", $str);
    return $converted_str !== false ? $converted_str : $str;
}

/**
 * List configured LDAP group mappings in the order shown on the setup form.
 *
 * @return array Configured mappings, excluding unassigned directory groups.
 */
function simpleldap_get_group_mappings(): array
{
    return ps_query(
        'SELECT ldapgroup, rsgroup, priority FROM simpleldap_groupmap
          WHERE rsgroup IS NOT NULL OR priority IS NOT NULL ORDER BY priority DESC, ldapgroup'
    );
}

/**
 * Replace the configured mappings from the setup form, preserving unassigned directory groups.
 *
 * @param array $groups Directory group names, keyed by form row.
 * @param array $resource_groups ResourceSpace group IDs, keyed by form row.
 * @param array $priorities Optional mapping priority for each row.
 */
function simpleldap_save_group_mappings(array $groups, array $resource_groups, array $priorities): void
{
    if ($groups === []) {
        return;
    }
    ps_query('DELETE FROM simpleldap_groupmap WHERE rsgroup IS NOT NULL');
    foreach ($groups as $i => $name) {
        $group = $resource_groups[$i] ?? '';
        if (is_string($name) && $name !== '' && is_int_loose($group)) {
            $priority = $priorities[$i] ?? '';
            ps_query(
                'REPLACE INTO simpleldap_groupmap (ldapgroup, rsgroup, priority) VALUES (?, ?, ?)',
                ['s', $name, 'i', $group, 'i', is_int_loose($priority) ? $priority : null]
            );
        }
    }
}
