<?php

/**
 * Check whether the current signed-in user can use the enabled plugin.
 * @return bool
 */
function system_export_allowed(): bool
{
    global $plugins, $anonymous_login, $username;
    return in_array('system_export', $plugins ?? [], true) && checkperm('a') && $username !== $anonymous_login;
}

/**
 * Locate the requested executable in the installation's utility directories.
 * @param bool $database Find a MySQL or MariaDB client instead of tar.
 * @return string|null Executable path, or null when unavailable.
 */
function system_export_utility(bool $database): ?string
{
    global $mysql_bin_path, $archiver_path, $archiver_executable;

    if (!function_exists('proc_open')) {
        return null;
    }
    if ($database) {
        $directory = rtrim($mysql_bin_path, '/\\');
        if ($directory === '') {
            return null;
        }
        $suffix = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        $paths = [$directory . '/mariadb-dump' . $suffix, $directory . '/mysqldump' . $suffix];
    } else {
        $paths = ['/usr/bin/tar', '/bin/tar', '/usr/local/bin/tar'];
        if (in_array($archiver_executable ?? '', ['tar', 'tar.exe', 'bsdtar', 'bsdtar.exe'], true)) {
            array_unshift($paths, rtrim($archiver_path ?? '', '/\\') . '/' . $archiver_executable);
        }
    }

    foreach ($paths as $path) {
        if (is_file($path) && is_executable($path)) {
            return $path;
        }
    }
    return null;
}

/**
 * List the entries that can be exported individually without traversing folders.
 * @param string $root Canonical filestore directory.
 * @return array{folders: list<string>, loose: list<string>}
 */
function system_export_parts(string $root): array
{
    $parts = ['folders' => [], 'loose' => []];
    foreach (new FilesystemIterator($root) as $entry) {
        $name = $entry->getFilename();
        if ($name === 'tmp') {
            continue;
        }
        if ($entry->isDir() && !$entry->isLink()) {
            $parts['folders'][] = $name;
        } elseif ($entry->isLink() || $entry->isFile()) {
            $parts['loose'][] = $name;
        }
    }
    natcasesort($parts['folders']);
    $parts['folders'] = array_values($parts['folders']);
    return $parts;
}

/**
 * Estimate the total bytes of regular files inside a directory without following links.
 * @param string $directory Directory to scan.
 * @param callable $record_file Receives the size of each regular file for progress reporting.
 * @return int|null File contents in bytes, or null if the walk fails.
 */
function system_export_file_bytes(string $directory, callable $record_file): ?int
{
    try {
        $total = 0;
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $directory,
            FilesystemIterator::SKIP_DOTS
        ));
        foreach ($entries as $entry) {
            if (!$entry->isLink() && $entry->isFile()) {
                $bytes = $entry->getSize();
                $total += $bytes;
                $record_file($bytes);
            }
        }
        return $total;
    } catch (RuntimeException) {
        return null;
    }
}

/**
 * Estimate all TAR download sizes in one walk. Directory entries, padding and links are omitted.
 * @param string $root Canonical filestore directory.
 * @param array $parts Top-level entries returned by system_export_parts().
 * @return array{whole: ?int, root: ?int, folders: array<string, ?int>}
 */
function system_export_sizes(string $root, array $parts): array
{
    global $lang;

    $file_count = 0;
    $scanned_bytes = 0;
    $current = $lang['system_export_root_files'];
    $next_update = 0.0;
    $report = static function () use (&$current, &$next_update, &$file_count, &$scanned_bytes, $lang): void {
        $now = microtime(true);
        if ($now < $next_update) {
            return;
        }
        $next_update = $now + 2.5;
        set_processing_message(strtr(escape($lang['system_export_estimate_progress']), [
            '[folder]' => escape($current),
            '[count]' => number_format($file_count),
            '[size]' => formatfilesize($scanned_bytes, false),
        ]));
    };
    $record_file = static function (int $bytes) use (&$file_count, &$scanned_bytes, $report): void {
        $scanned_bytes += $bytes;
        if (++$file_count % 128 === 0) {
            $report();
        }
    };

    try {
        $report();
        $loose_size = 0;
        foreach ($parts['loose'] as $name) {
            $path = $root . '/' . $name;
            if (is_link($path)) {
                continue;
            }
            try {
                $size = (new SplFileInfo($path))->getSize();
            } catch (RuntimeException) {
                $size = false;
            }
            if ($size === false) {
                $loose_size = null;
                break;
            }
            $loose_size += $size;
            $record_file($size);
        }

        $total = $loose_size;
        $folders = [];
        foreach ($parts['folders'] as $folder) {
            $current = $folder;
            $report();
            $path = $root . '/' . $folder;
            $size = !is_link($path) ? system_export_file_bytes($path, $record_file) : null;
            $folders[$folder] = $size;
            $total = $total !== null && $size !== null ? $total + $size : null;
        }
        return ['whole' => $total, 'root' => $loose_size, 'folders' => $folders];
    } finally {
        set_processing_message('');
    }
}

/**
 * Build a shell-free TAR command. All member paths are relative to the filestore root.
 * @param string $utility TAR executable.
 * @param string $root Canonical filestore directory.
 * @param string $mode Whole filestore, one folder or loose root files.
 * @param string $folder Direct child directory selected for a folder export.
 * @return list<string>|null Command arguments, or null for an invalid selection.
 */
function system_export_tar_command(string $utility, string $root, string $mode, string $folder): ?array
{
    $command = [$utility, '-cf', '-', '-C', $root];
    if ($mode === 'whole') {
        return [...$command, '--exclude=./tmp', '--', '.'];
    }
    $parts = system_export_parts($root);
    if ($mode === 'folder' && in_array($folder, $parts['folders'], true)) {
        return [...$command, '--', './' . $folder];
    }
    if ($mode === 'root' && $parts['loose'] !== []) {
        return [...$command, '--no-recursion', '--', ...array_map(
            static fn(string $name): string => './' . $name,
            $parts['loose']
        )];
    }
    return null;
}

/**
 * Open a utility without a shell and suppress raw diagnostics that can contain sensitive details.
 * @param list<string> $command Executable and arguments.
 * @param array $pipes Receives the stdout pipe.
 * @return resource|false
 */
function system_export_open_process(array $command, array &$pipes)
{
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $environment = getenv();
    unset($environment['TAR_OPTIONS'], $environment['MYSQL_PWD'], $environment['MYSQL_TEST_LOGIN_FILE']);
    return proc_open(
        $command,
        [['file', $null, 'r'], ['pipe', 'w'], ['file', $null, 'w']],
        $pipes,
        null,
        $environment
    );
}

/**
 * Build a consistent, streamed SQL dump command using a private, short-lived client option file.
 * @param string $utility Dump executable.
 * @param resource $options Private temporary file handle kept open while the utility runs.
 * @return list<string>|null Command arguments, or null if the client cannot be configured.
 */
function system_export_sql_command(string $utility, $options): ?array
{
    global $mysql_server, $mysql_server_port, $mysql_username, $mysql_password, $mysql_db, $mysql_charset,
        $use_mysqli_ssl, $mysqli_ssl_server_cert, $mysqli_ssl_ca_cert, $mysqli_ssl_ca_path,
        $mysqli_ssl_verify_server_cert;

    $pipes = [];
    $client = system_export_open_process([$utility, '--version'], $pipes);
    if ($client === false) {
        return null;
    }
    $version = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($client) !== 0 || $version === false || trim($version) === '') {
        return null;
    }
    $mariadb = stripos($version, 'mariadb') !== false;

    $settings = [
        'host' => $mysql_server,
        'port' => $mysql_server_port,
        'user' => $mysql_username,
        'password' => $mysql_password,
        'default-character-set' => ($mysql_charset ?? '') ?: 'utf8mb4',
    ];
    if ($use_mysqli_ssl) {
        $settings += array_filter([
            'ssl-cert' => $mysqli_ssl_server_cert ?? null,
            'ssl-ca' => $mysqli_ssl_ca_cert ?? null,
            'ssl-capath' => $mysqli_ssl_ca_path ?? null,
        ]);
        if ($mariadb) {
            $settings['ssl'] = '1';
            $settings['ssl-verify-server-cert'] = $mysqli_ssl_verify_server_cert ? '1' : '0';
        } else {
            $settings['ssl-mode'] = $mysqli_ssl_verify_server_cert ? 'VERIFY_IDENTITY' : 'REQUIRED';
        }
    }

    $contents = "[client]\n";
    foreach ($settings as $key => $value) {
        $contents .= $key . '="' . strtr((string) $value, [
            '\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t',
        ]) . "\"\n";
    }
    if (fwrite($options, $contents) !== strlen($contents) || !fflush($options)) {
        return null;
    }

    $command = [
        $utility,
        '--defaults-file=' . stream_get_meta_data($options)['uri'],
        ...($mariadb ? [] : ['--no-login-paths']),
        '--single-transaction',
        '--quick',
        '--skip-lock-tables',
        '--no-tablespaces',
        '--hex-blob',
        '--routines',
        '--events',
        '--triggers',
    ];
    if (!$mariadb) {
        $command[] = '--set-gtid-purged=OFF';
    }
    return [...$command, '--', $mysql_db];
}

/**
 * Stream bounded blocks from the export utility and release it on disconnect.
 * @param list<string> $command Export utility and arguments.
 * @param string $filename Safe attachment name.
 * @param string $mime Attachment MIME type.
 * @return bool Whether the process completed successfully.
 */
function system_export_stream(array $command, string $filename, string $mime): bool
{
    $pipes = [];
    $process = system_export_open_process($command, $pipes);
    if ($process === false) {
        return false;
    }

    $previous_abort = ignore_user_abort(true);
    $complete = false;
    try {
        $chunk = fread($pipes[1], 65536);
        if ($chunk === false || $chunk === '') {
            return false;
        }

        ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0 && ob_end_clean()) {
            // Drop any bootstrap output and prevent PHP from buffering the archive.
        }
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: private, no-store, no-transform');
        header('Accept-Ranges: none');
        header('X-Accel-Buffering: no');
        header('X-Content-Type-Options: nosniff');

        do {
            echo $chunk;
            flush();
            if (connection_aborted()) {
                return false;
            }
            $chunk = fread($pipes[1], 65536);
        } while ($chunk !== false && $chunk !== '');

        $complete = $chunk !== false && feof($pipes[1]);
    } finally {
        if (!$complete) {
            proc_terminate($process);
        }
        fclose($pipes[1]);
        $status = proc_close($process);
        ignore_user_abort((bool) $previous_abort);
    }

    return $complete && $status === 0;
}

/**
 * Check that a utility command can run, discarding its output in bounded blocks.
 * @param list<string> $command Utility and arguments to validate.
 * @return bool Whether the utility completed successfully.
 */
function system_export_probe(array $command): bool
{
    $pipes = [];
    $process = system_export_open_process($command, $pipes);
    if ($process === false) {
        return false;
    }
    while (!feof($pipes[1])) {
        if (fread($pipes[1], 65536) === false) {
            break;
        }
    }
    fclose($pipes[1]);
    return proc_close($process) === 0;
}

/**
 * Validate export prerequisites, including database connectivity and schema access.
 * @return array{root: ?string, parts: array, database: bool}
 */
function system_export_preflight(): array
{
    global $storagedir, $use_error_exception;
    $result = ['root' => null, 'parts' => [], 'database' => false];
    $previous_error = $use_error_exception;
    $use_error_exception = true;
    try {
        $tar = system_export_utility(false);
        $root = isset($storagedir) && $storagedir !== '' ? realpath($storagedir) : false;
        if ($tar !== null && $root !== false && dirname($root) !== $root && is_dir($root)
            && is_readable($root) && system_export_probe([
                $tar, '-cf', '-', '-C', $root, '--exclude=./tmp', '-T', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null',
            ])
        ) {
            $result['parts'] = system_export_parts($root);
            $result['root'] = $root;
        }
    } catch (Throwable) {
        // The page reports that TAR export is unavailable.
    }

    $options = null;
    try {
        $dump = system_export_utility(true);
        if ($dump !== null && ($options = tmpfile()) !== false) {
            $command = system_export_sql_command($dump, $options);
            if ($command !== null) {
                array_splice($command, -2, 0, ['--no-data']);
                $result['database'] = system_export_probe($command);
            }
        }
    } catch (Throwable) {
        // Suppress connection diagnostics containing installation details.
    } finally {
        if (is_resource($options)) {
            fclose($options);
        }
        $use_error_exception = $previous_error;
    }
    return $result;
}

/**
 * Dispatch a validated download, log failures and notify the requester of incomplete attachments.
 * @param string $mode Type of export requested.
 * @param mixed $folder Candidate directory name used only for a folder export.
 * @return void
 */
function system_export_download(string $mode, $folder): void
{
    global $storagedir, $lang, $use_error_exception, $userref, $baseurl_short;
    $database = $mode === 'database';
    $utility = system_export_utility($database);
    $options = null;
    $ok = false;
    $filename = 'resourcespace-' . gmdate('Ymd-His');
    $previous_error = $use_error_exception;
    $use_error_exception = true;
    // Keep the download request alive long enough to notify the user after a disconnect.
    ignore_user_abort(true);
    try {
        $command = null;
        if ($database) {
            if ($utility !== null && ($options = tmpfile()) !== false) {
                $command = system_export_sql_command($utility, $options);
            }
            $filename .= '.sql';
        } else {
            $root = isset($storagedir) && $storagedir !== '' ? realpath($storagedir) : false;
            if ($utility !== null && $root !== false && dirname($root) !== $root
                && is_dir($root) && is_readable($root)
            ) {
                $command = system_export_tar_command($utility, $root, $mode, $mode === 'folder' ? $folder : '');
                if ($command === null) {
                    http_response_code(400);
                    echo escape($lang['error_invalid_input']);
                    return;
                }
            }
            $suffix = match ($mode) {
                'folder' => '-folder-' . substr(preg_replace('/[^A-Za-z0-9_-]/', '_', $folder), 0, 100),
                'root' => '-root',
                default => '-filestore',
            };
            $filename .= $suffix . '.tar';
        }
        if ($command !== null) {
            log_activity($lang['system_export_started'] . ' (' . $mode . ')', LOG_CODE_DOWNLOADED);
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            set_time_limit(0);
            $ok = system_export_stream($command, $filename, $database ? 'application/sql' : 'application/x-tar');
        }
    } catch (Throwable) {
        // Do not disclose paths, command arguments or client error output.
    } finally {
        if (is_resource($options)) {
            fclose($options);
        }
        $use_error_exception = $previous_error;
    }

    if (!$ok) {
        log_activity($lang['system_export_failed'] . ' (' . $mode . ')', LOG_CODE_SYSTEM);
        if (!headers_sent()) {
            http_response_code(503);
            echo escape($lang['system_export_failed']);
        } else {
            message_add(
                $userref,
                str_replace('[filename]', $filename, $lang['system_export_incomplete']),
                $baseurl_short . 'plugins/system_export/pages/system_export.php',
                0
            );
        }
    }
}
