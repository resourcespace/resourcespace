<?php

/**
 * Ensures the file name cannot leave the directory set. Returns a file name stripped of all non alphanumeric values.
 * Spaces are replaced with underscores. A maximum of 250 characters will be returned to stay below 255 limit for filename and extension.
 * By default only these characters are allowed: 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-'
 * Set $extended to true to allow any letter or number from any language (non ascii characters) plus _ and -
 * Only to be used for internal ResourceSpace paths as only a limited character set is supported.
 *
 * @param  string   $name       Filename to process. Do not include file extension.
 * @param  bool     $extended   (Optional - default false) Allow any character or number from any language.
 * 
 * @return  string   File name modified by processing to remove invalid characters.
 */
function safe_file_name(string $name, bool $extended = false) : string
{
    $name = str_replace(' ', '_', $name);

    if ($extended) {
        $allowed_characters = '/[^\p{L}\p{N}_-]/u';
    } else {
        $allowed_characters = '/[^a-zA-Z0-9_-]/'; 
    }

    $newname = preg_replace($allowed_characters, '', $name);

    return mb_substr($newname, 0, 250);
}

/**
 * Return the configured Uppy sources available on this installation, in display order.
 *
 * @return list<string> Supported plugin names, including remote providers when Companion is configured.
 */
function get_uploader_plugins(): array
{
    $upload_plugins = [];
    $supported = [
        'Webcam', 'Url', 'GoogleDrive', 'Facebook', 'Dropbox',
        'OneDrive', 'Box', 'Instagram', 'Zoom', 'Unsplash',
    ];
    foreach ($GLOBALS['uploader_plugins'] as $plugin) {
        $plugin = $plugin === 'Onedrive' ? 'OneDrive' : $plugin;
        if (in_array($plugin, $supported, true) && ($plugin === 'Webcam' || trim($GLOBALS['uppy_companion_url']) !== '')) {
            $upload_plugins[] = $plugin;
        }
    }
    return array_values(array_unique($upload_plugins));
}

/**
 * Get the localised lifecycle messages used by CreateUploadLog().
 *
 * @return array<string,string> Messages for selection, upload start, transfer completion and processing completion.
 */
function get_upload_log_messages(): array
{
    global $lang;
    return [
        'selected' => $lang['upload_log_selected'],
        'started' => $lang['upload_log_started'],
        'processing' => $lang['upload_complete_processing'],
        'completed' => $lang['upload_log_processing_complete'],
    ];
}

/**
 * Locate the TUS staging directory for a server-issued upload session.
 *
 * @param string $session Upload session identifier.
 * @param string|false|null $tus_temp_dir Receives the staging root for the upload path allowlist.
 * @return string|false Session directory, or false if no staging root outside the web root is available.
 */
function get_tus_upload_directory(string $session, string|false|null &$tus_temp_dir = null): string|false
{
    $tus_temp_dir = get_tus_temp_dir();
    if ($tus_temp_dir === false) {
        return false;
    }

    return $tus_temp_dir . DIRECTORY_SEPARATOR . 'tus' . DIRECTORY_SEPARATOR
        . 'upload_' . hash('sha256', $session . $GLOBALS['scramble_key']);
}

/**
 * Build the staging filename for a completed TUS upload.
 *
 * @param string $filename Original filename provided by Uppy.
 * @param string $upload_temp_id Lowercase UUID v4, or an empty string for a legacy upload.
 * @param int $legacy_key Numeric prefix used for duplicate names by older uploaders.
 * @return string|false Staged basename, or false for invalid input.
 */
function get_tus_upload_filename(string $filename, string $upload_temp_id = '', int $legacy_key = 0): string|false
{
    if ($upload_temp_id !== '' && preg_match('/\A' . TUS_UPLOAD_UUID_V4_PATTERN . '\z/', $upload_temp_id) !== 1) {
        return false;
    }

    $extension = parse_filename_extension($filename);
    $stem = $extension === '' ? basename($filename) : basename($filename, '.' . $extension);
    $encoded_name = str_replace('/', 'RS_FORWARD_SLASH', base64_encode($stem));
    $encoded_name .= $extension === '' ? '' : '.' . $extension;
    $prefix = $upload_temp_id !== '' ? $upload_temp_id . '-' : ($legacy_key > 0 ? $legacy_key . '-' : '');
    $staged_name = $prefix . substr($encoded_name, -30);
    return $staged_name !== '' && strpbrk($staged_name, "/\\\0") === false ? $staged_name : false;
}

/**
 * Check the raw byte count before processing a completed TUS upload.
 *
 * @param string $path Completed upload path.
 * @param string $expected_size Decimal size reported by the client.
 * @param int|false|null $actual_file_size Receives the measured byte count or false on failure.
 * @return bool Whether the size is valid and matches the staged file.
 */
function completed_upload_size_matches(string $path, string $expected_size, &$actual_file_size = null): bool
{
    $actual_file_size = filesize_unlimited($path);
    if (preg_match('/\A[0-9]+\z/', $expected_size) !== 1) {
        return false;
    }
    $expected_size = ltrim($expected_size, '0');
    return $actual_file_size !== false && (string) $actual_file_size === ($expected_size === '' ? '0' : $expected_size);
}

/**
 * Determine whether a resolved temporary path is within the application or web root.
 *
 * @param string $path Canonical directory path.
 * @return bool Whether this location must be excluded from private staging.
 */
function is_web_served_temp_path(string $path): bool
{
    $roots = [realpath(dirname(__DIR__))];
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $roots[] = realpath($_SERVER['DOCUMENT_ROOT']);
    }
    $roots = array_filter($roots, 'is_string');
    foreach ($roots as $root) {
        $path_to_check = str_replace('\\', '/', $path);
        $root_to_check = str_replace('\\', '/', $root);
        if ($GLOBALS['config_windows']) {
            $path_to_check = strtolower($path_to_check);
            $root_to_check = strtolower($root_to_check);
        }
        if ($path_to_check === $root_to_check || str_starts_with($path_to_check, rtrim($root_to_check, '/') . '/')) {
            return true;
        }
    }
    return false;
}

/**
 * Create a private, per-job directory for intermediate files outside the web roots.
 *
 * @return string|false Absolute path, or false if no private directory could be created.
 *     Call rcRmdir($path, [], dirname($path)) in finally after use.
 */
function create_private_temp_directory(): string|false
{
    $root = realpath(sys_get_temp_dir());
    if ($root === false || is_web_served_temp_path($root)) {
        return false;
    }
    $path = $root . DIRECTORY_SEPARATOR . 'rs-' . bin2hex(random_bytes(12));
    $previous = $GLOBALS['use_error_exception'] ?? false;
    $GLOBALS['use_error_exception'] = true;
    try {
        return mkdir($path, 0700) ? $path : false;
    } catch (Throwable $error) {
        debug('Unable to create private temporary directory: ' . $error->getMessage());
        return false;
    } finally {
        $GLOBALS['use_error_exception'] = $previous;
    }
}

/**
 * Select a TUS temporary root outside the application and web server document roots.
 * Preserve a configured external temporary directory when it is safe to use.
 *
 * @return string|false Root path, or false when no non-web-served root is available.
 */
function get_tus_temp_dir(): string|false
{
    global $scramble_key;

    $preferred = realpath(get_temp_dir());
    if ($preferred !== false && !is_web_served_temp_path($preferred)) {
        return $preferred;
    }

    $system_temp = realpath(sys_get_temp_dir());
    if ($system_temp === false || is_web_served_temp_path($system_temp)) {
        return false;
    }

    return $system_temp . DIRECTORY_SEPARATOR . 'resourcespace-tus-' . substr(hash('sha256', $scramble_key), 0, 16);
}

/**
 * Issue a Companion token bound to the authenticated login or external upload share.
 * Companion can continue a transfer without forwarding the browser cookies.
 *
 * @param string $session Upload session identifier.
 * @param int $collection Validated upload share collection, or zero for an internal uploader.
 * @param string $key Validated share key for an external upload.
 * @return string Encrypted upload token.
 */
function generate_tus_upload_token(string $session, int $collection = 0, string $key = ''): string
{
    $identity = $collection > 0
        ? ['collection' => $collection, 'key' => $key]
        : ['user' => (int) $GLOBALS['userref'], 'login' => hash('sha256', (string) $GLOBALS['usersession'])];
    return generateCSRFToken($session, 'companion_upload', $identity);
}

/**
 * Recheck the credential that authorised a previously issued TUS token.
 *
 * @param array $identity Authenticated token claims.
 * @return bool Whether the share or uploader still has upload access.
 */
function authorise_tus_upload(array $identity): bool
{
    if (isset($identity['collection'], $identity['key'])) {
        return collection_upload_key_current($identity['collection'], $identity['key']);
    }
    if (!isset($identity['user'], $identity['login'])) {
        return false;
    }
    $user = validate_user(new PreparedStatementQuery('u.ref = ?', ['i', $identity['user']]))[0] ?? null;
    if (!$user || !hash_equals($identity['login'], hash('sha256', (string) $user['session']))) {
        return false;
    }
    return setup_user($user)
        && !expire_idle_session($user)
        && (trim((string) $user['session']) !== '' || $user['username'] === ($GLOBALS['anonymous_login'] ?? null))
        && !user_password_expired($user)
        && (checkperm('c') || checkperm('d'));
}

/**
 * Enforce the upload size limit with a short quota reservation. Transfers run
 * without holding the staging lock so unrelated chunks can progress together.
 *
 * @param \TusPhp\Tus\Server $server Initialised upload server.
 * @param string $root TUS staging root.
 * @return \Symfony\Component\HttpFoundation\Response|false Response or false when the size cannot be accepted.
 */
function serve_tus_upload(\TusPhp\Tus\Server $server, string $root): \Symfony\Component\HttpFoundation\Response|false
{
    global $upload_max_file_size, $disksize;

    $request = $server->getRequest();
    if (isset($upload_max_file_size)) {
        $server->setMaxUploadSize((int) filesize2bytes($upload_max_file_size));
    }
    if (!isset($disksize) || !in_array($request->method(), ['POST', 'PATCH'], true)) {
        return $server->serve();
    }

    $length = $request->method() === 'POST' ? $request->header('Upload-Length') : $request->header('Content-Length');
    if ($length === null || !ctype_digit($length)) {
        return false;
    }

    $reservation = tus_quota_reserve($root, (int) $length);
    if ($reservation === false) {
        return false;
    }

    $response = null;
    try {
        $response = $server->serve();
        return $response;
    } catch (Throwable $error) {
        log_error('upload_batch', 'TUS staging failed: ' . $error->getMessage());
        throw $error;
    } finally {
        $accepted = 0;
        $failed = $response === null || $response->getStatusCode() >= 400;
        if ($request->method() === 'PATCH') {
            $accepted = (int) $length;
            if (!$failed) {
                $start = $request->header('Upload-Offset');
                $end = $response->headers->get('Upload-Offset');
                if (is_string($start) && ctype_digit($start) && is_string($end) && ctype_digit($end)) {
                    $accepted = max(0, (int) $end - (int) $start);
                }
            }
        }
        tus_quota_complete($root, $reservation, $accepted, $failed);
    }
}

/**
 * Change the quota ledger under a short exclusive lock. Rebuild the staged
 * total after failures, processing cleanup or a five-minute idle interval.
 *
 * @param string $root TUS staging root.
 * @param callable $update Callback receiving the ledger by reference.
 * @return mixed Callback result.
 */
function tus_quota_update(string $root, callable $update): mixed
{
    $previous = $GLOBALS['use_error_exception'] ?? false;
    $GLOBALS['use_error_exception'] = true;
    $lock = false;
    $temporary = false;
    try {
        $lock = fopen($root . '/.quota.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Unable to lock the TUS quota ledger');
        }
        $ledger_path = $root . '/.quota.state';
        $contents = is_file($ledger_path) ? file_get_contents($ledger_path) : '';
        if ($contents === false) {
            throw new RuntimeException('Unable to read the TUS quota ledger');
        }
        $state = $contents === '' ? null : json_decode($contents, true);
        if (
            $contents !== ''
            && (!is_array($state) || !isset($state['staged'], $state['reservations'], $state['scanned']))
        ) {
            throw new RuntimeException('Invalid TUS quota ledger');
        }
        if ($state === null) {
            $state = [
                'staged' => tus_staging_bytes($root),
                'reservations' => [],
                'reservation_times' => [],
                'scanned' => time(),
            ];
        }
        foreach ($state['reservation_times'] ?? [] as $id => $started) {
            if ($started < time() - 24 * 3600) {
                unset($state['reservations'][$id], $state['reservation_times'][$id]);
                $state['reconcile'] = true;
            }
        }
        $result = $update($state);
        if ($state['reservations'] === [] && (($state['reconcile'] ?? false) || time() - $state['scanned'] >= 300)) {
            $state['staged'] = tus_staging_bytes($root);
            $state['scanned'] = time();
            unset($state['reconcile']);
        }
        $encoded = json_encode($state, JSON_THROW_ON_ERROR);
        $temporary = tempnam($root, '.quota-');
        if (
            $temporary === false
            || file_put_contents($temporary, $encoded) !== strlen($encoded)
            || !rename($temporary, $ledger_path)
        ) {
            throw new RuntimeException('Unable to write the TUS quota ledger');
        }
        return $result;
    } finally {
        $GLOBALS['use_error_exception'] = $previous;
        if (is_string($temporary) && is_file($temporary)) {
            unlink($temporary);
        }
        if (is_resource($lock)) {
            fclose($lock);
        }
    }
}

/**
 * Reserve bytes while checking the current resource and staged-file quota.
 *
 * @param string $root TUS staging root.
 * @param int $bytes Maximum bytes this request may write.
 * @return string|false Reservation ID or false when over quota.
 */
function tus_quota_reserve(string $root, int $bytes): string|false
{
    return tus_quota_update($root, static function (array &$state) use ($bytes): string|false {
        $reserved = array_sum($state['reservations']);
        if ($GLOBALS['disksize'] * 1e9 - get_total_disk_usage() - $state['staged'] - $reserved < $bytes) {
            return false;
        }
        $id = bin2hex(random_bytes(16));
        $state['reservations'][$id] = $bytes;
        $state['reservation_times'][$id] = time();
        return $id;
    });
}

/**
 * Replace an in-flight reservation with bytes accepted by the TUS server.
 * A failed transfer requests an exact rescan because it may leave partial data.
 *
 * @param string $root TUS staging root.
 * @param string $reservation Reservation ID.
 * @param int $accepted Bytes written by the request.
 * @param bool $failed Whether the TUS server rejected or interrupted the request.
 * @return void
 */
function tus_quota_complete(string $root, string $reservation, int $accepted, bool $failed): void
{
    tus_quota_update($root, static function (array &$state) use ($reservation, $accepted, $failed): void {
        unset($state['reservations'][$reservation], $state['reservation_times'][$reservation]);
        $state['staged'] += $accepted;
        if ($failed) {
            $state['reconcile'] = true;
        }
    });
}

/**
 * Reconcile staged bytes after a completed file leaves temporary storage.
 *
 * @param string $root TUS staging root.
 * @return void
 */
function tus_quota_reconcile(string $root): void
{
    tus_quota_update($root, static function (array &$state): void {
        $state['reconcile'] = true;
    });
}

/**
 * Recount staged bytes after upload processing, including early exits.
 *
 * @param string $root TUS staging root containing the upload session directories.
 * @return void
 */
function schedule_tus_quota_reconciliation(string $root): void
{
    if (!isset($GLOBALS['disksize'])) {
        return;
    }

    register_shutdown_function(static function () use ($root): void {
        try {
            tus_quota_reconcile($root);
        } catch (Throwable $error) {
            log_error('upload_batch', 'TUS quota reconciliation failed: ' . $error->getMessage());
        }
    });
}

/**
 * Count staged bytes against the configured resource quota. Used by callers
 * that need a direct check; TUS requests use the quota ledger instead.
 *
 * @param string $root TUS staging root.
 * @param int $bytes Requested additional bytes.
 * @return bool Whether the transfer fits the configured quota.
 */
function tus_staging_space_available(string $root, int $bytes): bool
{
    return $GLOBALS['disksize'] * 1e9 - get_total_disk_usage() - tus_staging_bytes($root) >= $bytes;
}

/**
 * Count application-owned staged upload files for ledger initialisation and reconciliation.
 *
 * @param string $root TUS staging root.
 * @return int Staged bytes.
 */
function tus_staging_bytes(string $root): int
{
    $total = 0;
    foreach (new DirectoryIterator($root) as $directory) {
        if (
            !$directory->isDir()
            || $directory->isLink()
            || !preg_match('/^upload_[a-f0-9]{64}$/D', $directory->getFilename())
        ) {
            continue;
        }
        foreach (new DirectoryIterator($directory->getPathname()) as $file) {
            if ($file->isFile() && !$file->isLink()) {
                $total += $file->getSize();
            }
        }
    }
    return $total;
}

/**
 * Check the filename that the TUS server will place in its staging directory.
 * Reject paths, hidden files and executable components of double extensions.
 *
 * @param string $filename Decoded TUS name or filename metadata.
 * @return bool True for an ordinary upload filename with an allowed extension.
 */
function is_valid_tus_upload_filename(string $filename): bool
{
    if (
        $filename === ''
        || strlen($filename) > 255
        || $filename[0] === '.'
        || strpbrk($filename, '/\\:<>|?*') !== false
        || preg_match('/[\x00-\x1f\x7f]/', $filename) === 1
    ) {
        return false;
    }

    $parts = explode('.', $filename);
    if (count($parts) < 2) {
        return false;
    }
    foreach (array_slice($parts, 1) as $extension) {
        if (is_banned_extension($extension)) {
            return false;
        }
    }

    return true;
}

/**
 * Validate a short-lived token issued specifically by the TUS upload page.
 *
 * @param string $token Encrypted companion upload token.
 * @param string $session Upload session embedded in the token.
 * @param int $max_age Maximum token age in seconds. New uploads use six hours.
 * @param array|null $claims Receives the signed data for checking current upload permissions.
 * @return bool True only for a matching token issued within the allowed age.
 */
function is_valid_tus_upload_token(
    string $token,
    string $session,
    int $max_age = 6 * 3600,
    ?array &$claims = null
): bool {
    $claims = null;
    if ($token === '' || $session === '' || $max_age <= 0) {
        return false;
    }

    $plaintext = rsDecrypt($token, $session);
    $data = $plaintext === false ? null : json_decode($plaintext, true);
    $valid = is_array($data)
        && ($data['session'] ?? null) === $session
        && ($data['form_id'] ?? null) === 'companion_upload'
        && is_int($data['timestamp'] ?? null)
        && $data['timestamp'] <= time()
        && $data['timestamp'] >= time() - $max_age;
    $claims = $valid ? $data : null;
    return $valid;
}

/**
 * Permit a previously created TUS upload to continue after its creation token expires.
 * The upload must still be present in the TUS cache for this session, and the token
 * remains bounded to one day. This accommodates Companion transfers, which retain
 * the header supplied when the remote transfer began.
 *
 * @param string $token Original TUS token.
 * @param string $session Upload session embedded in the token.
 * @param \TusPhp\Tus\Server $server TUS server with its cache and request initialised.
 * @param string $target_dir Staging directory for this upload session.
 * @return bool True when a matching incomplete upload may continue.
 */
function is_valid_tus_upload_continuation(
    string $token,
    string $session,
    \TusPhp\Tus\Server $server,
    string $target_dir
): bool {
    if (!is_valid_tus_upload_token($token, $session, 24 * 3600)) {
        return false;
    }

    $request = $server->getRequest();
    if (!in_array($request->method(), ['HEAD', 'PATCH'], true)) {
        return false;
    }

    $key = $request->key();
    if (preg_match('/\A' . TUS_UPLOAD_UUID_V4_PATTERN . '\z/', $key) !== 1) {
        return false;
    }

    $metadata = $server->getCache()->get($key);
    return is_array($metadata)
        && is_string($metadata['file_path'] ?? null)
        && dirname($metadata['file_path']) === $target_dir
        && is_numeric($metadata['offset'] ?? null)
        && is_numeric($metadata['size'] ?? null)
        && (int) $metadata['offset'] < (int) $metadata['size'];
}

/**
 * Split a TUS auth header without treating hyphens in the encrypted token as separators.
 *
 * @param string $header Companion authentication header.
 * @return array{session: string, token: string}|false Parsed fields or false for invalid syntax.
 */
function parse_tus_upload_auth_header(string $header): array|false
{
    if (!str_starts_with($header, 'cs:')) {
        return false;
    }
    $marker = strpos($header, '-ct:', 3);
    if ($marker === false || $marker <= 3 || $marker + 4 >= strlen($header)) {
        return false;
    }
    return [
        'session' => substr($header, 3, $marker - 3),
        'token' => substr($header, $marker + 4),
    ];
}

/**
* Generate a UID for filnames that can be different from user to user (e.g. contact sheets)
*
* @param integer $user_id
*
* @return string
*/
function generateUserFilenameUID($user_id)
{
    if (!is_numeric($user_id) || 0 >= $user_id) {
        trigger_error('Bad parameter for generateUserFilenameUID()!');
    }

    global $rs_session, $scramble_key;

    $filename_uid = '';

    if (isset($rs_session)) {
        $filename_uid .= $rs_session;
    }

    $filename_uid .= $user_id;

    return substr(hash('sha256', $filename_uid . $scramble_key), 0, 15);
}

/**
* Checks if a path is part of a whitelisted list of paths. This applies to both folders and files.
*
* Note: the function is not supposed to check/ validate the syntax of the path (ie. UNIX/ Windows)
*
* @param  string  $path               Path which is going to be checked against whitelisted paths
* @param  array   $whitelisted_paths  List of whitelisted paths
*
* @return boolean
*/
function isPathWhitelisted($path, array $whitelisted_paths)
{
    foreach ($whitelisted_paths as $whitelisted_path) {
        if (substr_compare($whitelisted_path, $path, 0, strlen($path)) === 0) {
            return true;
        }
    }

    return false;
}

/**
* Return a checksum for the given file path.
*
* @param  string  $path     Path to file
* @param  bool  $forcefull  Force use of whole file and ignore $file_checksums_50k setting
*
* @return string|false Return the checksum value, false otherwise.
*/
function get_checksum($path, $forcefull = false)
{
    debug("get_checksum( \$path = {$path} );");
    global $file_checksums_50k;
    if (!is_readable($path)) {
        return false;
    }

    # Generate the ID
    if ($file_checksums_50k && !$forcefull) {
        # Fetch the string used to generate the unique ID
        $use = filesize_unlimited($path) . "_" . file_get_contents($path, false, null, 0, 50000);
        $checksum = md5($use);
    } else {
        $checksum = md5_file($path);
    }
    return $checksum;
}

/**
 * Should a configured dynamic download URL use the response filename?
 *
 * @param string $url Original remote URL
 * @return bool Whether a configured prefix matches
 */
function is_dynamic_upload_source(string $url): bool
{
    foreach ($GLOBALS['valid_upload_remote_sources'] as $source) {
        if (url_starts_with($source, $url)) {
            return true;
        }
    }
    return false;
}

/**
 * Download remote file to the temp filestore location.
 *
 * @param string $url Source URL
 * @param string $key Optional key to use - to prevent conflicts when simultaneous calls use same file name
 *
 * @return string|bool Returns the new temp filestore location or false otherwise.
 */
function temp_local_download_remote_file(string $url, string $key = "")
{
    $userref = $GLOBALS['userref'] ?? 0;
    if ($userref === 0) {
        return false;
    }

    if ($key != "" && preg_match('/\W+/', $key) !== 0) {
        // Block potential path traversal - allow only word characters.
        return false;
    }

    $url = trim($url);
    $url_original = $url;
    // Remove query string from URL
    $url = explode('?', $url);
    $url = reset($url);

    $path_parts = pathinfo(basename($url));
    $filename = safe_file_name($path_parts['filename'] ?? '', true);
    $extension = $path_parts['extension'] ?? '';
    $filename .= ($extension !== '' ? ".{$extension}" : '');

    // When the filename isn't valid, try and get from the HTTP header
    $check_in_header = strpos($filename, ".") === false && filter_var($url_original, FILTER_VALIDATE_URL);
    if ($check_in_header || is_dynamic_upload_source($url_original)) {
        $urlinfo = parse_url($url);
        if (!isset($urlinfo["scheme"]) || !in_array($urlinfo["scheme"], ["http","https"])) {
            return false;
        }

        $headers = get_headers($url_original, true);
        foreach ($headers as $header => $headervalue) {
            if (
                strtolower($header) == "content-disposition"
                // Check for double quotes first (e.g. attachment; filename="O'Malley's Bar.pdf")
                // OR Check for single quotes (e.g. attachment; filename='Space Travel.jpg')
                // OR Get file name up to first space
                &&
                (
                    preg_match('/.*filename=[\"]([^\"]+)/', $headervalue, $matches)
                    || preg_match('/.*filename=[\']([^\']+)/', $headervalue, $matches)
                    || preg_match("/.*filename=([^ ]+)/", $headervalue, $matches)
                )
            ) {
                    $filename = $matches[1];
            }
        }

        $extension = pathinfo(basename($filename), PATHINFO_EXTENSION);
        $filename = safe_file_name(pathinfo(basename($filename), PATHINFO_FILENAME), true) . ".{$extension}";
    }

    if (is_banned_extension($extension)) {
        debug('[temp_local_download_remote_file] WARN: Banned extension for ' . $filename);
        return false;
    }

    // Get temp location
    $tmp_uniq_path_id = $userref . "_" . $key . generateUserFilenameUID($userref);
    $tmp_dir = get_temp_dir(false) . "/remote_files/" . $tmp_uniq_path_id;
    if (!is_dir($tmp_dir)) {
        mkdir($tmp_dir, 0777, true);
    }
    $tmp_file_path = $tmp_dir . "/" . $filename;
    if ($tmp_file_path == $url) {
        // Already downloaded earlier by API call
        return $tmp_file_path;
    }

    // Download the file
    $GLOBALS['use_error_exception'] = true;
    try {
        if (copy($url_original, $tmp_file_path)) {
            return $tmp_file_path;
        }
    } catch (Throwable $t) {
        debug(sprintf(
            'Failed to download remote file from "%s" to temp location "%s". Reason: %s',
            $url_original,
            $tmp_file_path,
            $t->getMessage()
        ));
    }
    unset($GLOBALS['use_error_exception']);

    return false;
}

/**
 * Basic check of uploaded file against list of allowed extensions
 *
 * @param array{name: string} $uploadedfile An element from the $_FILES PHP reserved variable
 * @param array $validextensions Array of valid extension strings
 */
function check_valid_file_extension(array $uploadedfile, array $validextensions): bool
{
    $extension = parse_filename_extension($uploadedfile['name']);
    return in_array(strtolower($extension), array_map("strtolower", $validextensions)) && !is_banned_extension($extension);
}

/**
 * Is the given extension in the list of blocked extensions?
 * Also ensures extension is no longer than 10 characters due to resource.file_extension database column limit
 *
 * @param  string    $extension - file extension to check
 */
function is_banned_extension(string $extension): bool
{
    return !(
        preg_match('/^[a-zA-Z0-9_-]{1,10}$/', $extension) === 1
        && !in_array(mb_strtolower($extension), array_map('mb_strtolower', $GLOBALS['banned_extensions']))
    );
}

/**
 * Remove empty folder from path to file. Helpful to remove a temp directory once the file it was created to hold no longer exists.
 * This function should be called only once the directory to be removed is empty.
 *
 * @param   string   $path_to_file   Full path to file in filestore.
 *
 * @return void
 */
function remove_empty_temp_directory(string $path_to_file = "")
{
    if ($path_to_file != "" && !file_exists($path_to_file)) {
        $tmp_path_parts = pathinfo($path_to_file);
        $path_to_folder = str_replace(DIRECTORY_SEPARATOR . $tmp_path_parts['basename'], '', $path_to_file);
        rmdir($path_to_folder);
    }
}

/**
 * Confirm upload path is one of valid paths.
 *
 * @param   string   $file_path            Upload path.
 * @param   array    $valid_upload_paths   Array of valid upload paths to test against.
 *
 * @return  bool     true when path is valid else false
 */
function is_valid_upload_path(string $file_path, array $valid_upload_paths): bool
{
    if ($file_path === '' || str_contains($file_path, "\0")) {
        return false;
    }
    $previous = $GLOBALS['use_error_exception'] ?? false;
    $GLOBALS['use_error_exception'] = true;
    try {
        $candidate = realpath($file_path);
        if ($candidate === false || !is_file($candidate)) {
            return false;
        }
        foreach ($valid_upload_paths as $root) {
            if (!is_string($root) || $root === '' || str_contains($root, "\0")) {
                continue;
            }
            $directory = realpath($root);
            if (
                $directory !== false
                && is_dir($directory)
                && str_starts_with($candidate, rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
            ) {
                return true;
            }
        }
    } catch (Exception $e) {
        debug("Invalid upload path: " . $e->getMessage());
    } finally {
        $GLOBALS['use_error_exception'] = $previous;
    }

    return false;
}

/**
 * Validate the files on disk that are associated with the given resources
 *
 * @param array $resources      Array of resource IDs or
 *                              array of resource data e.g, from search results
 * @param array $criteria       Array with an array of callables for each resource with the
 *                              required return values in order to pass the check e.g.
 *                              'file_exists" =>true for a file presence only check
 *
 * @return array $results       An array with resource ID as the index and the results of the check as the value (boolean)
 *                              e.g. ["1234" => true, "1235" => false]
 */
function validate_resource_files(array $resources, array $criteria = []): array
{
    $checkresources = isset($resources[0]["ref"]) ? $resources : get_resource_data_batch($resources);
    $results = [];
    foreach ($checkresources as $resource) {
        if (!is_int_loose($resource["ref"])) {
            $results[$resource["ref"]] = false;
            continue;
        }
        $filepath = get_resource_path($resource["ref"], true, '', false, $resource["file_extension"] ?? "jpg");
        $results[$resource["ref"]] = false;
        foreach ($criteria as $criterion => $expected) {
            if (!is_callable($criterion)) {
                $results[$resource["ref"]] = false;
                // Not a valid check
                continue 2;
            }
            $cscheck = $expected === "%RESOURCE%file_checksum";
            if (substr($expected, 0, 10) == "%RESOURCE%") {
                // $expected is a resource table column
                $expected = $resource[substr($expected, 10)];
            }
            $testresult = call_user_func($criterion, $filepath);
            if ($cscheck && ($expected === null || $expected === "")) {
                // No checksum is currently recorded. Update it now that it's been calculated
                $results[$resource["ref"]] = true;
                debug("Skipping checksum check for resource " . $resource["ref"] . " - no existing checksum");
                ps_query("UPDATE resource SET file_checksum = ? WHERE ref = ?", ['s', $testresult, 'i', $resource["ref"]]);
                continue;
            }

            $results[$resource["ref"]] = $testresult === $expected;
            if ($results[$resource["ref"]] === false) {
                debug($resource["ref"] . " failed integrity check. Expected: " . $criterion . "=" . $expected . ", got : " . $testresult);
                // No need to continue with other $criteria as check has failed
                continue 2;
            }
        }
    }
    return $results;
}

/**
 * Check if a given file path is from a valid RS accessible location
 *
 * @param   string   $path
 * @param   array    $override_paths   Override checking of the default RS paths to check a specific location only.
 */
function is_valid_rs_path(string $path, array $override_paths = []): bool
{
    debug_function_call(__FUNCTION__, func_get_args());
    if ($GLOBALS["config_windows"]) {
        $path = str_replace("\\", "/", $path);
    }

    $sourcerealpath = realpath($path);
    $source_path_not_real = !$sourcerealpath || !file_exists($sourcerealpath);
    debug('source_path_not_real = ' . json_encode($source_path_not_real));

    $checkname  = $path;
    $pathinfo = pathinfo($path);
    if (($pathinfo["extension"] ?? "") === "icc") {
        // ResourceSpace generated .icc files have a double extension, need to strip extension again before checking
        $checkname = $pathinfo["filename"] ?? "";
    }
    debug("checkname = {$checkname}");

    if (
        $source_path_not_real
        && !(preg_match('/^(?!\.)(?!.*\.$)(?!.*\.\.)[a-zA-Z0-9_\-[:space:]\/:.]+$/', ($pathinfo['dirname'] ?? ""))
            && is_safe_basename($checkname))
    ) {
        debug('Invalid non-existing path');
        return false;
    }

    // Check if path contains symlinks, if so don't use the value returned by realpath() as it is unlikely to match the expected paths
    $symlink = false;
    $path_parts = array_filter(explode("/", $path));

    if ($GLOBALS["config_windows"]) {
        $checkpath = "";
    } else {
        $checkpath = "/";
    }

    foreach ($path_parts as $path_part) {
        $checkpath .=  $path_part;
        if (!file_exists($checkpath)) {
            break;
        }
        if (check_symlink($checkpath)) {
            debug("{$checkpath} is a symlink");
            $symlink = true;
            break;
        }
        $checkpath .= "/";
    }
    $path_to_validate = ($source_path_not_real || $symlink) ? $path : $sourcerealpath;
    debug("path_to_validate = {$path_to_validate}");

    if (count($override_paths) > 0) {
        $default_paths = $override_paths;
    } else {
        $default_paths = [
            dirname(__DIR__) . '/gfx',
            $GLOBALS['storagedir'],
            $GLOBALS['syncdir'],
            $GLOBALS['fstemplate_alt_storagedir'],
        ];
        if (isset($GLOBALS['tempdir'])) {
            $default_paths[] = $GLOBALS['tempdir'];
        }
    }
    $allowed_paths = array_filter(array_map('trim', array_unique($default_paths)));
    debug('allowed_paths = ' . implode(', ', $allowed_paths));

    foreach ($allowed_paths as $allowed_path) {
        debug("Iter allowed path - {$allowed_path}");
        $validpath = ($source_path_not_real || $symlink) ? $allowed_path : realpath($allowed_path);
        if ($GLOBALS["config_windows"]) {
            $allowed_path = str_replace("\\", "/", $allowed_path);
            $validpath = str_replace("\\", "/", $validpath);
            $path_to_validate = str_replace("\\", "/", $path_to_validate);
        }
        debug("validpath = {$validpath}");
        debug("path_to_validate = {$path_to_validate}");
        if ($validpath !== false && mb_strpos($path_to_validate, $validpath) === 0) {
            debug('Path allowed');
            return true;
        }
    }

    debug('Default as an invalid path');
    return false;
}

/**
 * Validation helper function to determine if a path base name is unsafe (e.g OS command injection).
 * Very strict, limited to specific characters only. Should only be used for filenames originating in ResourceSpace.
 */
function is_safe_basename(string $val): bool
{
    $file_name = pathinfo($val, PATHINFO_FILENAME);
    return
        safe_file_name($file_name) === str_replace(' ', '_', $file_name)
        && !is_banned_extension(parse_filename_extension($val));
}

/**
 * Validate a client-supplied original filename without changing safe Unicode or punctuation.
 * This is metadata, rather than a ResourceSpace-generated path component.
 *
 * @param string $filename Original filename supplied for an uploaded file.
 * @return bool True for a plain filename with no path or executable extension.
 */
function is_safe_original_filename(string $filename): bool
{
    if (
        $filename === ''
        || strlen($filename) > 255
        || $filename[0] === '.'
        || str_ends_with($filename, '.')
        || strpbrk($filename, '/\\:<>|?*"') !== false
        || preg_match('/[\x00-\x1f\x7f]/', $filename) === 1
    ) {
        return false;
    }

    $parts = explode('.', $filename);
    $final_extension = count($parts) > 1 ? array_pop($parts) : '';
    if ($final_extension !== '' && is_banned_extension($final_extension)) {
        return false;
    }
    $banned = array_map('mb_strtolower', $GLOBALS['banned_extensions']);
    foreach (array_slice($parts, 1) as $component) {
        if (in_array(mb_strtolower($component), $banned, true)) {
            return false;
        }
    }

    return true;
}

// phpcs:disable
enum ProcessFileUploadErrorCondition
{
    case MissingSourceFile;
    case EmptySourceFile;
    case InvalidUploadPath;
    case SpecialFile;
    case InvalidExtension;
    case InvalidMimeType;
    case MimeTypeMismatch;
    case FileMoveFailure;

    /**
     * Translate error condition to users' language.
     * @param array $lang Language string mapping (i.e. the global $lang var)
     * @return string The translated version or the conditions' name if not found in the map
     */
    public function i18n(array $lang): string
    {
        return $lang["error_file_upload_cond-{$this->name}"] ?? $this->name;
    }
}
// phpcs:enable

/**
 * Remove an obsolete or staged file without changing the caller's warning handling.
 *
 * @param string $path Existing file to remove.
 * @return void Logs failed removals.
 */
function remove_replaced_file(string $path): void
{
    $previous = $GLOBALS['use_error_exception'] ?? false;
    try {
        if (try_unlink($path) !== true) {
            log_activity('Failed to remove obsolete file ' . basename($path), LOG_CODE_SYSTEM);
        }
    } finally {
        $GLOBALS['use_error_exception'] = $previous;
    }
}

/**
 * Publish managed SVG files and other atomic replacements only after the entire transfer succeeds.
 * For local moves, retain the source until publication and log any subsequent cleanup failure.
 *
 * @param string $source Validated source path.
 * @param string $destination Final filestore path.
 * @param string $operation Transfer method, one of copy, rename or move_uploaded_file.
 * @param int|null $expected_size Verify this byte count for batch copies. SVG transfers always verify the size.
 * @param bool $atomic Stage and verify the replacement before overwriting an existing file.
 * @return bool False on transfer, size validation or publication failure.
 */
function store_resource_file(
    string $source,
    string $destination,
    string $operation = 'copy',
    ?int $expected_size = null,
    bool $atomic = false
): bool {
    if (!in_array($operation, ['copy', 'rename', 'move_uploaded_file'], true)) {
        return false;
    }
    $suffix = strrchr(basename($destination), '_');
    $svg = $suffix && str_ends_with($suffix, '.bin') && in_array(substr($suffix, 1, -4), SVG_EXTENSIONS, true);
    if (!$atomic && !$svg) {
        return $operation($source, $destination)
            && ($expected_size === null || completed_upload_size_matches($destination, (string) $expected_size));
    }

    $temporary = $destination . '.' . bin2hex(random_bytes(16)) . '.tmp';
    $previous = $GLOBALS['use_error_exception'] ?? false;
    $GLOBALS['use_error_exception'] = true;
    try {
        clearstatcache(true, $source);
        $expected_size ??= filesize($source);
        $local_move = $operation === 'rename';
        if ($local_move && is_file($destination) && realpath($source) === realpath($destination)) {
            return $expected_size > 0 && completed_upload_size_matches($source, (string) $expected_size);
        }
        $transfer = $local_move ? 'copy' : $operation;
        if (
            $expected_size <= 0
            || !$transfer($source, $temporary)
            || !completed_upload_size_matches($temporary, (string) $expected_size)
            || !rename($temporary, $destination)
        ) {
            return false;
        }
        if ($local_move) {
            remove_replaced_file($source);
        }
        return true;
    } catch (Exception $e) {
        debug('File transfer failed: ' . $e->getMessage());
        return false;
    } finally {
        $GLOBALS['use_error_exception'] = $previous;
        if (is_file($temporary)) {
            remove_replaced_file($temporary);
        }
    }
}

/**
 * High level function which can handle processing file uploads.
 *
 * @param SplFileInfo|array{name: string, full_path: string, type: string, tmp_name: string, error: int, size: int} $source
 * @param array{
 *      allow_extensions?: list<string>,
 *      file_move?: 'move_uploaded_file'|'rename'|'copy'|'dry_run',
 *      mime_file_based_detection?: bool,
 * } $processor Processors which can override different parts of the main logic (e.g. allow specific extensions).
 *              dry_run validates without moving the file.
 *
 * @return array{success: bool, error?: ProcessFileUploadErrorCondition}
 */
function process_file_upload(SplFileInfo|array $source, SplFileInfo $destination, array $processor): array
{
    if ($source instanceof SplFileInfo) {
        $source_file_name = $source->getFilename();
        $source_file_path = $source->getRealPath();
        $source_is_file = $source->isFile();
        $source_file_size = $source_is_file ? $source->getSize() : 0;
        $file_move_processor = $processor['file_move'] ?? 'rename';
    } else {
        $source_file_name = $source['name'];
        $source_file_path = $source['tmp_name'];
        $source_is_file = file_exists($source_file_path);
        $source_file_size = $source_is_file ? filesize($source_file_path) : 0;
        $file_move_processor = ($processor['file_move'] ?? null) === 'dry_run' ? 'dry_run' : 'move_uploaded_file';

        if (!is_uploaded_file($source['tmp_name'])) {
            trigger_error('Invalid $source input. For files not uploaded via HTTP POST, please use SplFileInfo');
            exit();
        }
    }

    $fail_due_to = static fn(ProcessFileUploadErrorCondition $cond): array => ['success' => false, 'error' => $cond];

    // Source validation
    if (!$source_is_file) {
        debug("Missing source file - {$source_file_path}");
        return $fail_due_to(ProcessFileUploadErrorCondition::MissingSourceFile);
    } elseif ($source_file_size === 0) {
        return $fail_due_to(ProcessFileUploadErrorCondition::EmptySourceFile);
    } elseif (
        $source instanceof SplFileInfo
        && !is_valid_upload_path(
            $source_file_path,
            [...$GLOBALS['valid_upload_paths'], ini_get('upload_tmp_dir'), sys_get_temp_dir()]
        )
    ) {
        debug("[WARN] Invalid upload path detected - {$source_file_path}");
        return $fail_due_to(ProcessFileUploadErrorCondition::InvalidUploadPath);
    }

    // Check for "special" files
    if (
        array_intersect(
            [
                'crossdomain.xml',
                'clientaccesspolicy.xml',
                '.htaccess',
                '.htpasswd',
            ],
            [$source_file_name]
        ) !== []
    ) {
        return $fail_due_to(ProcessFileUploadErrorCondition::SpecialFile);
    }

    // Extension validation
    $source_file_ext = parse_filename_extension($source_file_name);
    if (
        (
            isset($processor['allow_extensions'])
            && $processor['allow_extensions'] !== []
            && !check_valid_file_extension(['name' => $source_file_name], $processor['allow_extensions'])
        )
        || is_banned_extension($source_file_ext)
    ) {
        return $fail_due_to(ProcessFileUploadErrorCondition::InvalidExtension);
    }

    // Check content (MIME) type based on the file received (don't trust the header from the upload)
    $mime_file_based_detection = $processor['mime_file_based_detection'] ?? true;
    $mime_type_by_ext = get_mime_types_by_extension($source_file_ext);
    $mime_type_from_file = $mime_file_based_detection || $mime_type_by_ext === []
        ? get_mime_type($source_file_path, $source_file_ext, true)
        : [];

    // SVG content must use an extension that triggers attachment-only delivery.
    if (
        in_array('image/svg+xml', $mime_type_from_file, true)
        && !in_array(strtolower($source_file_ext), SVG_EXTENSIONS, true)
    ) {
        return $fail_due_to(ProcessFileUploadErrorCondition::MimeTypeMismatch);
    }

    // Reject PHP content even when there is no MIME mapping for the extension.
    if (
        $mime_file_based_detection
        && array_intersect($mime_type_from_file, get_mime_types_by_extension('php')) !== []
    ) {
        debug("PHP content detected in uploaded file '{$source_file_name}'");
        return $fail_due_to(ProcessFileUploadErrorCondition::MimeTypeMismatch);
    }

    if ($mime_type_by_ext === []) {
        // Log unmapped extensions while allowing content that passed the checks above.
        log_activity(
            "Unknown MIME type for file extension '{$source_file_ext}'",
            LOG_CODE_SYSTEM,
            $mime_type_from_file[0]
        );
    } elseif (
        $mime_file_based_detection
        && array_intersect($mime_type_by_ext, $mime_type_from_file) === []
    ) {
        debug("MIME type mismatch for file '{$source_file_name}'");

        if (in_array('application/octet-stream', $mime_type_from_file)) {
            return $fail_due_to(ProcessFileUploadErrorCondition::InvalidMimeType);
        } elseif (array_intersect($mime_type_from_file, get_unsafe_mime_types()) !== []) {
            return $fail_due_to(ProcessFileUploadErrorCondition::MimeTypeMismatch);
        } else {
            log_activity(
                "MIME type mismatch for file '{$source_file_name}' "
                . '(by ext: ' . implode(', ', $mime_type_by_ext)
                . '; by content: ' . implode(', ', $mime_type_from_file) . ')',
                LOG_CODE_SYSTEM
            );
        }        
    }

    // Destination processing
    $dest_path = $destination->isFile() ? $destination->getRealPath() : $destination->getPathname();
    if ($destination->isDir()) {
        debug("Destination path '{$dest_path}' is a directory not a file");
        trigger_error('Destination path must be for a file, not a directory!');
        exit();
    } elseif (!(is_valid_rs_path($dest_path) && is_safe_basename($destination->getBasename()))) {
        debug("Destination path '{$dest_path}' not allowed!");
        trigger_error('Destination path not allowed');
        exit();
    } elseif ($file_move_processor === 'dry_run') {
        return ['success' => true];
    } elseif (array_intersect(['move_uploaded_file', 'rename', 'copy'], [$file_move_processor]) === []) {
        debug("Invalid upload (file move) processor '" . print_r($file_move_processor, true) . "'");
        trigger_error('Invalid upload (file move) processor');
        exit();
    } elseif (store_resource_file($source_file_path, $dest_path, $file_move_processor)) {
        return ['success' => true];
    } else {
        debug("Unable to move file uploaded FROM '{$source_file_path}' TO '$dest_path'");
        return $fail_due_to(ProcessFileUploadErrorCondition::FileMoveFailure);
    }
}

/**
 * Parse file name (can include path, although it's unnecessary) to prevent known security bypasses associated with
 * extensions, such as:
 * - Double extensions, e.g. .jpg.php
 * - Null bytes, e.g. .php%00.jpg, where .jpg gets truncated and .php becomes the new extension
 * - Using Windows (DOS) 8.3 short path feature where it's possible to replace existing files by using their shortname
 * (e.g. ".htaccess" can be replaced by "HTACCE~1")
 */
function parse_filename_extension(string $filename): string
{
    $orig_use_error_exception_val = $GLOBALS['use_error_exception'] ?? false;
    $GLOBALS["use_error_exception"] = true;
    try {
        $finfo = new SplFileInfo($filename);
    } catch (Throwable $t) {
        debug("[WARN] Bad file '{$filename}'. Reason: {$t->getMessage()}");
        return '';
    }
    $GLOBALS['use_error_exception'] = $orig_use_error_exception_val;

    /*
    Windows (DOS) 8.3 short paths (e.g. "HTACCE~1" = ".htaccess"). Example file info in such scenario:
    Filename is: HTACCE~1
    Path is: (note, depends if input is a file name with path)
    Path name is: HTACCE~1
    Real path is: C:\path\to\.htaccess
    */
    if (preg_match('/^[A-Z0-9]{1,6}~([A-Z0-9]?)(\.[A-Z0-9_]{1,3})?$/i', $finfo->getFilename()) === 1) {
        if ($finfo->getRealPath() !== false && basename($finfo->getRealPath()) !== $finfo->getFilename()) {
            return parse_filename_extension($finfo->getRealPath());
        } else {
            // Invalid if not a real file to avoid potential exploits
            debug("[WARN] Windows (DOS) 8.3 short path for non-existent file '{$filename}' - considered invalid");
            return '';
        }
    }

    // Invalidate if it's a hidden file without an extension (e.g .htaccess or .htpasswd) which would be incorrectly
    // picked up as an extension
    if (trim($finfo->getBasename($finfo->getExtension())) === '.') {
        debug("Hidden file '{$filename}' without an extension - considered invalid");
        return '';
    }

    return $finfo->getExtension();
}


/**
 * Delete old files and folders from tempo directory based on the configured $purge_temp_folder_age value
 * Affects filestore/tmp, $storagedir/tmp or the configured $tempdir directory
 */
function delete_temp_files(): void
{
    if ($GLOBALS["purge_temp_folder_age"] === 0) {
        // Disabled
        return;
    }
    // Set up array of folders to scan
    $folderstoscan = [];
    $folderstoscan[] = get_temp_dir();
    $tus_temp_dir = get_tus_temp_dir();
    $tus_staging_root = $tus_temp_dir === false ? false : $tus_temp_dir . DIRECTORY_SEPARATOR . 'tus';
    if ($tus_staging_root !== false) {
        $folderstoscan[] = $tus_staging_root;
    }

    $modified_folderstoscan = hook("add_folders_to_delete_from_temp", "", array($folderstoscan));
    if (is_array($modified_folderstoscan) && !empty($modified_folderstoscan)) {
        $folderstoscan = $modified_folderstoscan;
    }

    // Set up array of folders to exclude
    $excludepaths = [];

    $excludepaths[] = get_temp_dir() . "/offline_job_logs";
    $excludepaths[] = get_temp_dir() . "/querycache"; # purge_query_cache() is used instead
    if ($tus_staging_root !== false) {
        // Inspect each upload directory's age instead of removing the whole staging root.
        $excludepaths[] = $tus_staging_root;
    }

    if (isset($GLOBALS["geo_tile_cache_directory"])) {
        $excludepaths[] = $GLOBALS["geo_tile_cache_directory"];
    } else {
        $excludepaths[] = get_temp_dir() . "/tiles";
    }

    if (DOWNLOAD_FILE_LIFETIME > $GLOBALS["purge_temp_folder_age"]) {
        $excludepaths[] = get_temp_dir(false, "user_downloads");
    } else {
        # user_downloads folder is a special case. Folder will be modified regularly.
        # Scan within to find old files that need to be deleted.
        $folderstoscan[] = get_temp_dir(false, "user_downloads");
    }

    $excludeplugindirs = hook('temp_block_deletion');
    if (is_array($excludeplugindirs)) {
        $excludepaths[] = array_merge($excludepaths, $excludeplugindirs);
    }

    // Set up arrays to hold items to delete
    $folderstodelete = [];
    $filestodelete = [];

    foreach ($folderstoscan as $foldertoscan) {
        if (!file_exists($foldertoscan)) {
            continue;
        }
        $foldercontents = new DirectoryIterator($foldertoscan);
        foreach ($foldercontents as $object) {
            if (time() - $object->getMTime() > $GLOBALS["purge_temp_folder_age"] * 24 * 60 * 60) {
                $tmpfilename = $object->getFilename();
                if ($object->isDot()) {
                    continue;
                }
                if (
                    $foldertoscan === $tus_staging_root
                    && ($object->isLink() || preg_match('/^upload_[a-f0-9]{64}$/', $tmpfilename) !== 1)
                ) {
                    continue;
                }

                foreach ($excludepaths as $excludepath) {
                    if (
                        ($tmpfilename == $excludepath)
                        || $object->getRealPath() === realpath($excludepath)
                    ) {
                        continue 2;
                    }
                }
                if ($object->isDir()) {
                    $folderstodelete[] = $foldertoscan . DIRECTORY_SEPARATOR . $tmpfilename;
                } elseif ($object->isFile()) {
                    $filestodelete[] = $foldertoscan . DIRECTORY_SEPARATOR . $tmpfilename;
                }
            }
        }
    }

    $tus_staging_deleted = false;
    foreach ($folderstodelete as $foldertodelete) {
        $is_tus_staging_dir = $tus_staging_root !== false
            && dirname($foldertodelete) === $tus_staging_root
            && preg_match('/^upload_[a-f0-9]{64}$/', basename($foldertodelete)) === 1;
        // Extra check that folder is in an expected path
        if (
            !$is_tus_staging_dir
            &&
            strpos($foldertodelete, $GLOBALS["storagedir"]) === false
            && strpos($foldertodelete, $GLOBALS["tempdir"]) === false
            && strpos($foldertodelete, 'filestore/tmp') === false
        ) {
            continue;
        }

        $success = rcRmdir($foldertodelete, [], $is_tus_staging_dir ? $tus_staging_root : '');
        $tus_staging_deleted = $tus_staging_deleted || ($success && $is_tus_staging_dir);
        if ('cli' == PHP_SAPI) {
            echo " - deleting directory " . $foldertodelete . " - " . ($success ? "SUCCESS" : "FAILED")  . PHP_EOL;
        }
        debug(" - deleting directory " . $foldertodelete . " - " . ($success ? "SUCCESS" : "FAILED"));
    }

    foreach ($filestodelete as $filetodelete) {
        $is_tus_staging_file = $tus_staging_root !== false
            && dirname($filetodelete) === $tus_staging_root
            && preg_match('/^upload_[a-f0-9]{64}$/', basename($filetodelete)) === 1;
        // Extra check that file is in an expected path
        if (
            !$is_tus_staging_file
            &&
            strpos($filetodelete, $GLOBALS["storagedir"]) === false
            && strpos($filetodelete, $GLOBALS["tempdir"]) === false
            && strpos($filetodelete, 'filestore/tmp') === false
        ) {
            continue;
        }

        $success = try_unlink($filetodelete);

        if ('cli' == PHP_SAPI) {
            echo " - deleting file " . $filetodelete . " - " . ($success ? "SUCCESS" : "FAILED")  . PHP_EOL;
        }
        debug(" - deleting file " . $filetodelete . " - " . ($success ? "SUCCESS" : "FAILED"));
    }
    if (
        $tus_staging_deleted
        && isset($GLOBALS['disksize'])
        && is_file($tus_staging_root . '/.quota.state')
    ) {
        try {
            tus_quota_reconcile($tus_staging_root);
        } catch (Throwable $error) {
            log_error('upload_batch', 'TUS quota cleanup failed: ' . $error->getMessage());
        }
    }
}


function purge_query_cache(): void
{
    global $query_cache_expires_minutes;

    $query_cache_location = get_query_cache_location();
    if (!file_exists($query_cache_location)) {
        return;
    }

    $query_cache_contents = new DirectoryIterator($query_cache_location);
    foreach ($query_cache_contents as $cache_file) {
        if (
            !$cache_file->isDot()
            && (time() - $cache_file->getMTime()) > $query_cache_expires_minutes * 60
        ) {
            $cache_name = $cache_file->getFilename();
            $success = try_unlink($query_cache_location . DIRECTORY_SEPARATOR . $cache_name);
            if ('cli' == PHP_SAPI) {
                echo " - deleting file " . $cache_name . " - " . ($success ? "SUCCESS" : "FAILED")  . PHP_EOL;
            }
            debug(" - deleting file " . $cache_name . " - " . ($success ? "SUCCESS" : "FAILED"));
        }
    }
}

/**
 * Are the arguments set in $archiver_settings["arguments"] permitted?
 * Allows word characters, '@', and '-' only
 *
 * @param string    Argument string
 *
 */
function permitted_archiver_arguments($string): bool
{
    return preg_match('/[^\@\-\w]/', $string) === 0;
}

/**
 * Check if a given path is absolute or contains a symlink or junction
 * is_link() does not accurately detect junction links on Windows systems
 * instead we check if the output from stat() and lstat() differ.
 *
 * @param  string $checkpath
 * @return bool
 */
function check_symlink(string $checkpath): bool
{
    if ($GLOBALS["config_windows"]) {
        return stat($checkpath) != lstat($checkpath);
    } else {
        return is_link($checkpath);
    }
}

/**
 * Check TUS upload ownership and resumable offsets before the library handles a request.
 *
 * Covers existing-upload operations and every part of a final concatenation. Missing
 * cache entries remain the TUS server's responsibility. Uses existing file paths so
 * authorised in-progress uploads do not need cache migration or a new metadata format.
 *
 * PATCH offsets must match even when the requested offset is zero. The installed
 * library skips its comparison for zero, allowing a resumed file to be overwritten.
 * This check leaves cached uploads and staged files unchanged.
 *
 * @param \TusPhp\Tus\Server $server TUS server after transport-token validation.
 * @param string $directory Staging directory derived from the validated upload session.
 * @return int|null HTTP error status, or null to continue through normal TUS handling.
 */
function tus_request_error_status(\TusPhp\Tus\Server $server, string $directory): ?int
{
    $request = $server->getRequest();
    $keys = $request->isFinal() ? $request->extractPartials() : [];
    if (in_array($request->method(), ['HEAD', 'PATCH', 'DELETE'], true)) {
        $keys[] = $request->key();
    }
    $prefix = rtrim(str_replace('\\', '/', $directory), '/') . '/';
    foreach (array_unique($keys) as $key) {
        $metadata = $server->getCache()->get($key);
        if (!is_array($metadata)) {
            continue;
        }
        $path = $metadata['file_path'] ?? null;
        if (!is_string($path) || !str_starts_with(str_replace('\\', '/', $path), $prefix)) {
            return 404;
        }
        if ($request->method() === 'PATCH' && $request->header('Upload-Offset') !== (string) $metadata['offset']) {
            return 409;
        }
    }
    return null;
}
