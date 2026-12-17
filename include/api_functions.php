<?php

/*
 * API v2 functions
 *
 * Montala Limited, July 2016
 *
 * For documentation please see: http://www.resourcespace.com/knowledge-base/api/
 *
 */
global $iiif_enabled;
if ($iiif_enabled) {
    include_once __DIR__ . '/iiif_functions.php';
}

/**
 * Validate an API resource reference before loading data, which can create upload templates.
 *
 * @param mixed $ref Resource ID supplied by the caller.
 * @return bool True for a positive ID or the caller's own upload template. Access must still be checked.
 */
function is_valid_api_resource_ref(mixed $ref): bool
{
    global $userref;

    return (is_int($ref) || is_string($ref))
        && is_int_loose($ref)
        && ($ref > 0 || ($ref < 0 && (int) $ref === -(int) $userref));
}

/**
 * Authorise an upload to an existing original before opening or staging any file.
 *
 * @param mixed $ref Requested resource ID.
 * @return bool Whether this caller may replace the file.
 */
function api_can_replace_original(mixed $ref): bool
{
    return is_valid_api_resource_ref($ref)
        && $ref > 0
        && (checkperm('c') || checkperm('d'))
        && !resource_file_readonly((int) $ref)
        && get_edit_access((int) $ref);
}

/**
 * Return a private scramble key for this user.
 *
 * @param  integer $user The user ID
 * @return string|false
 */
function get_api_key($user)
{
    global $api_scramble_key;
    return hash("sha256", $user . $api_scramble_key);
}

/**
 * Prepare the same query for API signature validation and execution.
 *
 * Preserve argument order and encoding for existing signatures, removing only the
 * unsigned transport fields sign, authmode, pretty and ajax. Reject duplicate
 * values and scalar/array collisions, while allowing distinct array entries.
 *
 * @param string $query URL-encoded API query, including any transport fields.
 * @return string|false Query to sign and execute, or false for ambiguous or malformed parameters.
 */
function prepare_api_query(string $query): string|false
{
    $parts = [];
    $seen = [];
    foreach (explode('&', $query) as $part) {
        if ($part === '') {
            $parts[] = $part;
            continue;
        }

        parse_str($part, $parameter);
        $encoded_name = explode('=', $part, 2)[0];
        $name = urldecode($encoded_name);
        if (
            count($parameter) !== 1
            || preg_match('/^[^\[\]\x00]+((?:\[[^\[\]\x00]*\])*)$/D', $name, $matches) !== 1
        ) {
            return false;
        }

        // Use PHP's normalised root name (e.g. dots and spaces become underscores).
        $root = array_key_first($parameter);
        preg_match_all('/\[([^\[\]]*)\]/', $matches[1], $keys);
        $path = array_merge([$root], $keys[1]);
        $node = &$seen;
        foreach ($path as $key) {
            if (isset($node['value'])) {
                return false;
            }
            if ($key === '') {
                // Match PHP's next numeric index for an appended array entry.
                $node['children'][] = [];
                $key = array_key_last($node['children']);
            }
            if (!isset($node['children'][$key])) {
                $node['children'][$key] = [];
            }
            $node = &$node['children'][$key];
        }
        if (isset($node['value']) || !empty($node['children'])) {
            return false;
        }
        $node['value'] = true;
        unset($node);

        if (in_array($root, ['sign', 'authmode', 'pretty', 'ajax', 'function', 'user'], true)) {
            if (!is_string($parameter[$root])) {
                return false;
            }
            if (in_array($root, ['sign', 'authmode', 'pretty', 'ajax'], true)) {
                continue;
            }
        }
        $parts[] = $part;
    }

    return implode('&', $parts);
}

/**
 * Check a query is signed correctly.
 *
 * @param  string $username The username of the calling user
 * @param  string $querystring The query being passed to the API
 * @param  string $sign The signature to check
 * @param  string $authmode The type of key being provided (user key or session key)
 * @return bool Whether the unambiguous query, excluding transport fields, has a valid signature.
 */
function check_api_key($username, $querystring, $sign, $authmode = "userkey"): bool
{
    $querystring = prepare_api_query($querystring);
    if ($querystring === false) {
        return false;
    }

    // Fetch user ID and API key
    $user = get_user_by_username($username);
    if ($user === false) {
        return false;
    }
    if ($authmode == "sessionkey") {
        $userkey = get_session_api_key($user);
        if ($userkey === '') {
            return false;
        }
    } else {
        $userkey = get_api_key($user);
    }

    # Calculate the expected signature and check it matches
    $expected = hash("sha256", $userkey . $querystring);
    if (hash_equals($expected, $sign)) {
        return true;
    }
    if ($authmode === 'sessionkey') {
        return false;
    }
    # Also try matching against the username - allows remote API use without knowing the user ID, e.g. in the event of managing multiple systems each with a common username but different ID.
    if (hash_equals(hash("sha256", get_api_key($username) . $querystring), $sign)) {
        return true;
    }
    return false;
}

/**
 * Execute the specified API function.
 *
 * @param  string $query The query string passed to the API
 * @param  boolean $pretty Should the JSON encoded result be 'pretty' i.e. formatted for reading?
 * @return bool|string
 */
function execute_api_call($query, $pretty = false)
{
    $query = prepare_api_query($query);
    if ($query === false) {
        debug('API: Ambiguous or malformed query parameters');
        return false;
    }

    $params = [];
    parse_str($query, $params);
    if (!array_key_exists("function", $params)) {
        debug('API: Missing the "function" parameter!');
        return false;
    }
    $function = $params["function"];
    if (!function_exists("api_" . $function)) {
        debug("API: Missing the 'api_{$function}' binding!");
        return false;
    }

    global $lang;

    debug("API: Preparing to call api_{$function}");

    // Check if this is a whitelisted function for browser use (native mode bypasses $enable_remote_apis=false;)
    if (
        defined("API_AUTHMODE_NATIVE")
        && !in_array($function, API_NATIVE_WHITELIST)
    ) {
        ajax_unauthorized();
    }
    // Construct an array of the real params, setting default values as necessary
    $setparams = [];
    $n = 0;
    $fct = new ReflectionFunction("api_" . $function);
    foreach ($fct->getParameters() as $fparam) {
        $paramkey = $n + 1;
        $param_name = $fparam->getName();
        debug("API: Checking for parameter " . $param_name . " (param" . $paramkey . ")");

        $is_sensitive_param = $fparam->getAttributes(\SensitiveParameter::class) !== [];

        if (array_key_exists("param" . $paramkey, $params)) {
            debug("API: " . $param_name . " - value has been passed : '"
                . ($is_sensitive_param ? '[REDACTED]' : $params["param{$paramkey}"])
                . "'");
            $setparams[$n] = $params["param" . $paramkey];
        } elseif (array_key_exists($param_name, $params)) {
            debug("API: {$param_name} - value has been passed (by name): '"
                . ($is_sensitive_param ? '[REDACTED]' : json_encode($params[$param_name]))
                . "'");

            // Check if array;
            $type = $fparam->getType();
            if (gettype($type) == "object") {
                // type is an object
                $type = $type->getName();
            }
            if ($fparam->hasType() && gettype($type) == "string" && $type == "array" && !is_array($params[$param_name])) {
                // Decode as must be json encoded if array
                $GLOBALS["use_error_exception"] = true;
                try {
                    $decoded = json_decode($params[$param_name], JSON_OBJECT_AS_ARRAY);
                } catch (Exception $e) {
                    $error = str_replace(
                        array("%arg", "%expected-type", "%type"),
                        array($param_name, "array (json encoded)",$lang['unknown']),
                        $lang["error-type-mismatch"]
                    );
                    return json_encode($error);
                }
                unset($GLOBALS["use_error_exception"]);
                // Check passed data type after decode
                if (gettype($decoded) != "array") {
                    $error = str_replace(
                        array("%arg", "%expected-type", "%type"),
                        array($param_name, "array (json encoded)", $lang['unknown']),
                        $lang["error-type-mismatch"]
                    );
                    return json_encode($error);
                }
                $params[$param_name] = $decoded;
            }

            $setparams[$n] = $params[$param_name];
        } elseif ($fparam->isOptional()) {
            // Set default value if nothing passed e.g. from API test tool
            debug("API: " . $param_name . " -  setting default value = '" . $fparam->getDefaultValue() . "'");
            $setparams[$n] = $fparam->getDefaultValue();
        } else {
             // Set as empty
            debug("API: {$param_name} -  setting empty value");
            $setparams[$n] = "";
        }
        $n++;
    }

    debug_function_call("api_{$function}", $setparams); # before calling the function (in case of errors)
    $result = call_user_func_array("api_" . $function, $setparams);

    if ($pretty) {
            debug("API: json_encode() using JSON_PRETTY_PRINT");
            $json_encoded_result = json_encode($result, (defined('JSON_PRETTY_PRINT') ? JSON_PRETTY_PRINT : 0));
    } else {
            debug("API: json_encode()");
            $json_encoded_result = json_encode($result);
    }
    if (json_last_error() !== JSON_ERROR_NONE) {
        debug("API: JSON error: " . json_last_error_msg());
        debug("API: JSON error when \$result = " . print_r($result, true));

        $json_encoded_result = json_encode($result, JSON_UNESCAPED_UNICODE);
    }

    return $json_encoded_result;
}

/**
 * Return the session specific key for the given user, or an empty string without a session.
 *
 * @param  integer $user The user ID
 * @return string
 */
function get_session_api_key($user)
{
    global $scramble_key;
    $private_key = get_api_key($user);
    $usersession = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], '');
    return trim((string) $usersession) === '' ? '' : hash_hmac("sha256", "{$usersession}{$private_key}", $scramble_key);
}

/**
* API login function

*
 * @param  string $username         Username
 * @param  string $password         Password to validate
 * @return string|false             FALSE if invalid, session API key if valid
*/
function api_login($username, #[\SensitiveParameter] $password): string|false
{
    global $session_hash, $scramble_key;
    if (
        !is_string($username)
        || !is_string($password)
        || trim($username) === ''
        || trim($password) === ''
    ) {
        return false;
    }

    $result = perform_login($username, $password);
    if ((bool)$result['valid']) {
        if ($GLOBALS['password_expiry'] > 0) {
            $account = validate_user(new PreparedStatementQuery('u.ref = ?', ['i', $result['ref']]))[0] ?? null;
            if (!$account || !setup_user($account) || user_password_expired($account)) {
                return false;
            }
        }
        $GLOBALS['plugins'] = register_group_access_plugins((int) $GLOBALS['usergroup'], $GLOBALS['plugins'] ?? []);
        if (hook('additionalauthenticationrequired', '', [(int) $result['ref']])) {
            return false;
        }
        $private_key = get_api_key($result['ref']);
        return hash_hmac("sha256", "{$session_hash}{$private_key}", $scramble_key);
    }

    return false;
}

/**
 * Validate a remote API upload URL against configured hosts and resolved addresses.
 *
 * @param   string   $url   The full URL.
 *
 * @return bool True for an allowed HTTP(S) URL with a permitted address.
 */
function api_validate_upload_url($url): bool
{
    return api_upload_url_target($url) !== false;
}

/**
 * Check that a resolved upload address is globally routable.
 *
 * @param string $address Resolved IPv4 or IPv6 address.
 * @return bool Whether the address is safe for unrestricted remote uploads.
 */
function api_public_upload_ip(string $address): bool
{
    return (bool) filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
        && !\Symfony\Component\HttpFoundation\IpUtils::checkIp($address, [
            '0.0.0.0/8', '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24',
            '192.88.99.0/24', '198.18.0.0/15', '198.51.100.0/24',
            '203.0.113.0/24', '224.0.0.0/4',
            '64:ff9b::/96', '64:ff9b:1::/48', '2001::/32', '2002::/16',
        ]);
}

/**
 * Resolve a permitted API upload host to a pinned connection address.
 *
 * @param mixed $url URL supplied by an API caller.
 * @return array{host: string, address: string, port: int, url: string}|false Resolved target or false.
 */
function api_upload_url_target(mixed $url): array|false
{
    global $api_upload_urls;

    if (
        !is_string($url)
        || (isset($api_upload_urls) && !is_array($api_upload_urls))
        || str_contains($url, '\\')
    ) {
        return false;
    }
    try {
        $parts = parse_url($url);
    } catch (ValueError $exception) {
        return false;
    }
    if (
        !is_array($parts)
        || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
        || !isset($parts['host'])
        || !isset($parts['path'])
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['fragment'])
    ) {
        return false;
    }
    $path = preg_replace_callback(
        '/[^\x21-\x7E]/u',
        static fn (array $match): string => rawurlencode($match[0]),
        $parts['path']
    );
    if ($path === null) {
        return false;
    }
    $normalised_url = $parts['scheme'] . '://' . $parts['host']
        . (isset($parts['port']) ? ':' . $parts['port'] : '')
        . $path
        . (isset($parts['query']) ? '?' . $parts['query'] : '');
    if (!filter_var($normalised_url, FILTER_VALIDATE_URL, FILTER_FLAG_PATH_REQUIRED)) {
        return false;
    }
    $host = strtolower(trim($parts['host'], '[]'));
    $allowed = array_map('strtolower', array_filter($api_upload_urls ?? [], 'is_string'));
    if (isset($api_upload_urls) && !in_array($host, $allowed, true)) {
        return false;
    }
    $private_host_explicitly_allowed = isset($api_upload_urls)
        && in_array($host, $allowed, true)
        && ($host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP));

    $address = filter_var($host, FILTER_VALIDATE_IP) ? $host : false;
    if ($address !== false && !$private_host_explicitly_allowed && !api_public_upload_ip($address)) {
        return false;
    }
    if ($address === false) {
        $addresses = gethostbynamel($host) ?: [];
        if (!$addresses) {
            return false;
        }
        foreach ($addresses as $candidate) {
            if (!$private_host_explicitly_allowed && !api_public_upload_ip($candidate)) {
                return false;
            }
        }
        $address = $addresses[0];
    }

    return [
        'host' => $host,
        'address' => $address,
        'port' => (int) ($parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80)),
        'url' => $normalised_url,
    ];
}

/**
 * Fetch an API upload through a pinned HTTP connection without following redirects.
 *
 * @param string $url Validated upload URL.
 * @param string $key Optional collision-avoidance key.
 * @return string|false Temporary file path on success, false on failure.
 */
function api_download_remote_file(string $url, string $key = ''): string|false
{
    $target = api_upload_url_target($url);
    if ($target === false || ($key !== '' && preg_match('/\W+/', $key) !== 0)) {
        return false;
    }

    $userref = (int) ($GLOBALS['userref'] ?? 0);
    if ($userref <= 0) {
        return false;
    }
    $directory = get_temp_dir(false) . '/remote_files/'
        . $userref . '_' . $key . generateUserFilenameUID($userref);
    if (!mkdir($directory, 0777, true)) {
        return false;
    }
    $download = $directory . '/download';
    $file = fopen($download, 'wb');
    if ($file === false) {
        rmdir($directory);
        return false;
    }
    $content_disposition = '';
    $curl = curl_init($target['url']);
    if ($curl === false) {
        fclose($file);
        unlink($download);
        rmdir($directory);
        return false;
    }
    $options = [
        CURLOPT_FILE => $file,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_PROXY => '',
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$content_disposition): int {
            if (stripos($header, 'Content-Disposition:') === 0) {
                $content_disposition = trim(substr($header, strlen('Content-Disposition:')));
            }
            return strlen($header);
        },
    ];
    if (!filter_var($target['host'], FILTER_VALIDATE_IP)) {
        $options[CURLOPT_RESOLVE] = ["{$target['host']}:{$target['port']}:{$target['address']}"];
    }
    $configured = curl_setopt_array($curl, $options);
    $success = $configured && curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $connected_address = curl_getinfo($curl, CURLINFO_PRIMARY_IP);
    unset($curl);
    fclose($file);
    if (!$success || $status < 200 || $status >= 300 || $connected_address !== $target['address']) {
        unlink($download);
        rmdir($directory);
        return false;
    }

    $filename = basename(rawurldecode((string) parse_url($target['url'], PHP_URL_PATH)));
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (
        ($extension === '' || is_banned_extension($extension) || is_dynamic_upload_source($url))
        && preg_match('/filename=["\']?([^"\';]+)/i', $content_disposition, $matches)
    ) {
        $filename = basename(trim($matches[1]));
    }
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if ($extension === '' || is_banned_extension($extension)) {
        unlink($download);
        rmdir($directory);
        return false;
    }
    $name = safe_file_name(pathinfo($filename, PATHINFO_FILENAME), true);
    $destination = $directory . '/' . $name . '.' . $extension;
    if ($name === '' || !rename($download, $destination)) {
        unlink($download);
        rmdir($directory);
        return false;
    }
    return $destination;
}

/**
 * Assert API request is using POST method.
 *
 * @param bool $force Force the assertion
 *
 * @return array Returns JSend data back {@see ajax_functions.php} if not POST method
 */
function assert_post_request(bool $force): array
{
    // Legacy use cases we don't want to break backwards compatibility for (e.g JS api() makes only POST requests but
    // other clients might only use GET because it was allowed if not authenticating with native mode)
    if (!$force) {
        return [];
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        return [];
    } else {
        http_response_code(405);
        return ajax_response_fail(ajax_build_message($GLOBALS['lang']['error-method-not_allowed']));
    }
}

/**
 * Assert API sent the expected content type.
 *
 * @param string $expected MIME type
 * @param string $received_raw MIME type
 *
 * @return array Returns JSend data back {@see ajax_functions.php} if received Content-Type is unexpected
 */
function assert_content_type(string $expected, string $received_raw): array
{
    $expected = trim($expected);
    if ($expected === '') {
        trigger_error('Expected MIME type MUST not be a blank string', E_USER_ERROR);
    }

    $encoding = 'UTF-8';
    $received = mb_strcut($received_raw, 0, mb_strlen($expected, $encoding), $encoding);
    if ($expected === $received) {
        return [];
    }

    http_response_code(415);
    header("Accept: {$expected}");
    return ajax_response_fail([]);
}

/**
 * Return a summary of daily statistics
 *
 * @param  int $days The number of days - note max 365 days as only the current and previous year's data is accessed.
 */
function api_get_daily_stat_summary(int $days = 30)
{
    if (!checkperm("a")) {
        return false;
    } // Admin only
    return ps_query("SELECT activity_type,sum(count) `count`
        FROM daily_stat  
        WHERE 
            (`year`=year(NOW()) OR `year`=year(NOW())-1)
        AND
            concat(`year`,'-',`month`,'-',`day`,'-')>date_sub(NOW(), interval ? DAY)
        GROUP BY activity_type
            ", ["i",$days]);
}

/**
 * Delete API log entries older than the configured retention period.
 *
 * The minimum retention period is 7 days. Configured values below this
 * are treated as 7 days.
 *
 * @return void
 */
function truncate_api_log(): void
{
    global $api_log_retention_period;

    $retention_period = max(7, (int) $api_log_retention_period);

    ps_query(
        "DELETE FROM api_log
         WHERE logged < (NOW() - INTERVAL ? DAY)",
        ["i", $retention_period]
    );
}

/**
 * Record an external API request in the API log.
 *
 * Requests from usernames configured in $api_log_excluded_usernames are not logged.
 *
 * @param string $user     Username making the API request.
 * @param string $function API function requested.
 *
 * @return void
 */
function log_api_request(string $user, string $function): void
{
    global $api_log_excluded_usernames;

    if (in_array($user, $api_log_excluded_usernames, true)) {
        return;
    }

    ps_query(
        "INSERT INTO api_log (logged, user, `function`) VALUES (NOW(), ?, ?)",
        ["s", $user, "s", $function]
    );
}
