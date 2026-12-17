<?php

/*

Populate ResourceSpace with random images from Wikimedia Commons to aid testing at scale.

*/

include_once dirname(__FILE__) . '/../../include/boot.php';
include_once dirname(__FILE__) . '/../../include/image_processing.php';

command_line_only();
require_once __DIR__ . '/../../include/cli_functions.php';

// Settings
$resource_type = 1; // Adjust to your desired type
$title_field = 8;   // Adjust to your 'Title' field ref
$image_size = 400; // Image size in pixels to request

$help_text = "NAME
    commons_import - a tool for populating ResourceSpace with random images from Wikimedia Commons

DESCRIPTION
    A tool for populating ResourceSpace with random images from Wikimedia Commons to aid testing at scale.
    Existing JPEG titles and identical JPEGs are skipped and do not count towards the target.

OPTIONS SUMMARY

    -h, --help      display this help and exit
    -u, --user      run script as a ResourceSpace user. Use the ID of the user
    -c, --count     number of images to import successfully
    -j, --jobs      simultaneous workers (1 to 16, default 16)

DEPENDENCIES
    PHP CLI with cURL and proc_open. Each worker uses its own database connection.

EXAMPLES
    Import 10 images as user ID 1:
    php /path/to/pages/tools/commons_import.php --user 1 --count 10

    Import 50 images as user ID 2:
    php /path/to/pages/tools/commons_import.php -u 2 -c 50

    " . PHP_EOL;

$options = getopt('hu:c:j:', ['help', 'user:', 'count:', 'jobs:', 'worker']);
if (!$options || isset($options['help']) || isset($options['h'])) {
    echo $help_text;
    exit(0);
}

$positive = ['options' => ['min_range' => 1]];
$user = filter_var($options['user'] ?? $options['u'] ?? null, FILTER_VALIDATE_INT, $positive);
$count = filter_var($options['count'] ?? $options['c'] ?? null, FILTER_VALIDATE_INT, $positive);
$jobs = filter_var($options['jobs'] ?? $options['j'] ?? 16, FILTER_VALIDATE_INT, $positive);
if (!$user || !$count || !$jobs || $jobs > 16) {
    fwrite(STDERR, "Provide a positive user ID and count, and between 1 and 16 jobs.\n" . $help_text);
    exit(1);
}

$user_select_sql = new PreparedStatementQuery();
$user_select_sql->sql = "u.ref = ?";
$user_select_sql->parameters = ["i", $user];
$user_data = validate_user($user_select_sql, true);

if (!is_array($user_data) || count($user_data) == 0) {
    logScript("ERROR: Unable to validate user ID #{$user}!");
    exit(1);
}

setup_user($user_data[0]);

if (!(checkperm('c') || checkperm('d'))) {
    logScript("ERROR: User ID #{$user} does not have permissions to add resources!");
    exit(1);
}

// Disable output buffering
while (ob_get_level() > 0) {
    ob_end_flush();
}
ob_implicit_flush(true);

/**
 * Fetch Commons metadata or a thumbnail, reusing the connection within each process.
 *
 * @param string $url Commons API or validated thumbnail URL.
 * @return string Response bytes. Throws on transfer failure, with the HTTP status as the code.
 */
function commons_fetch(string $url): string
{
    static $handle = null;
    $handle ??= curl_init();
    curl_setopt_array($handle, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERAGENT => 'ResourceSpaceCommonsImport/1.0 (info@resourcespace.com)',
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_MAXFILESIZE => 8388608,
    ]);
    $data = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
    if ($data === false || $status !== 200) {
        throw new RuntimeException($data === false ? curl_error($handle) : "HTTP {$status}", $status);
    }
    return $data;
}

/**
 * Fetch one batch for the whole pool, keeping only JPEG thumbnail candidates.
 *
 * @param int $limit Number of random file pages to request.
 * @param int $size Maximum thumbnail width and height.
 * @return array List of title and URL pairs. Throws if the API request fails.
 */
function commons_batch(int $limit, int $size): array
{
    $response = commons_fetch('https://commons.wikimedia.org/w/api.php?' . http_build_query([
        'action' => 'query',
        'generator' => 'random',
        'requestid' => bin2hex(random_bytes(8)),
        'grnnamespace' => 6,
        'grnlimit' => $limit,
        'prop' => 'imageinfo',
        'iiprop' => 'url|thumbmime',
        'iiurlwidth' => $size,
        'iiurlheight' => $size,
        'format' => 'json',
    ]));
    $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    if (!isset($data['query']['pages'])) {
        throw new RuntimeException('Commons API error: ' . ($data['error']['code'] ?? 'missing pages'));
    }
    $images = [];
    $thumbnails = 0;
    foreach ($data['query']['pages'] as $page) {
        $info = $page['imageinfo'][0] ?? [];
        $url = $info['thumburl'] ?? '';
        if ($url === '') {
            continue;
        }
        ++$thumbnails;
        // Commons can append query parameters after the extension. Keep them for the download.
        $jpeg = isset($info['thumbmime'])
            ? $info['thumbmime'] === 'image/jpeg'
            : preg_match('~\.jpe?g$~iD', (string) parse_url($url, PHP_URL_PATH)) === 1;
        if ($jpeg) {
            // Match the title stored by previous versions of the importer.
            $title = trim(preg_replace(['/^File:/', '/\.[^.]+$/'], '', $page['title']));
            $images[] = ['title' => $title, 'url' => $url];
        }
    }
    if (!$images) {
        $pages = count($data['query']['pages']);
        throw new RuntimeException("{$pages} pages · {$thumbnails} thumbnail URLs · 0 JPEGs");
    }
    return $images;
}

/**
 * Exclude existing JPEG titles and titles already assigned to workers before downloading.
 *
 * @param array $images Non-empty list of candidate thumbnails.
 * @param int $field Title field used for imports.
 * @param array $active Current worker assignments.
 * @return array Candidates with distinct new titles.
 */
function commons_new_images(array $images, int $field, array $active): array
{
    $candidates = array_column($images, null, 'title');
    $titles = array_column($candidates, 'title');
    db_set_connection_mode('read_write');
    $existing = ps_query(
        "SELECT DISTINCT n.name FROM node n
          JOIN resource_node rn ON rn.node = n.ref
          JOIN resource r ON r.ref = rn.resource
         WHERE n.resource_type_field = ? AND n.name IN (" . ps_param_insert(count($titles)) . ")
           AND r.ref > 0 AND r.no_file = 0 AND r.file_extension IN ('jpg', 'jpeg')",
        array_merge(['i', $field], ps_param_fill($titles, 's')),
        logthis: 0
    );
    $known = array_merge(array_column($existing, 'name'), array_column($active, 'title'));
    return array_values(array_diff_key($candidates, array_fill_keys($known, true)));
}

/**
 * Check older imports and identical images under different names, even with file checksums disabled.
 *
 * @param int $size Downloaded byte count, used to narrow the indexed lookup.
 * @param string $digest SHA-256 of the downloaded JPEG.
 * @return bool True if an existing original has the same contents.
 */
function commons_duplicate(int $size, string $digest): bool
{
    db_set_connection_mode('read_write');
    $matches = ps_query(
        "SELECT ref, file_extension FROM resource
         WHERE file_size = ? AND file_extension IN ('jpg', 'jpeg') AND no_file = 0 AND ref > 0",
        ['i', $size],
        logthis: 0
    );
    foreach ($matches as $match) {
        $original = get_resource_path($match['ref'], true, '', false, $match['file_extension']);
        if (is_readable($original) && hash_file('sha256', $original) === $digest) {
            return true;
        }
    }
    return false;
}

/**
 * Create one titled resource, serialising identical downloads across workers and concurrent runs.
 *
 * @param string $bytes Downloaded thumbnail.
 * @param string $title Cleaned Commons title.
 * @param int $user Validated contributor ID.
 * @param int $type Destination resource type.
 * @param int $field Resource title field.
 * @return int|null Created resource ID or null for a duplicate. Throws on failure.
 */
function commons_save(string $bytes, string $title, int $user, int $type, int $field): ?int
{
    $previous_type = $GLOBALS['resource_type_config_override_last'] ?? 0;
    $path = get_temp_dir() . '/commons_' . bin2hex(random_bytes(16)) . '.jpg';
    $ref = 0;
    $digest = hash('sha256', $bytes);
    $lock = 'commons-' . substr($digest, 0, 56);
    db_set_connection_mode('read_write');
    $rows = ps_query('SELECT GET_LOCK(?, 30) AS acquired', ['s', $lock], logthis: 0, reconnect: false);
    if ((int) ($rows[0]['acquired'] ?? 0) !== 1) {
        throw new RuntimeException('Could not lock image for duplicate checking');
    }
    try {
        if (commons_duplicate(strlen($bytes), $digest)) {
            return null;
        }
        resource_type_config_override($type);
        if (file_put_contents($path, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Could not write thumbnail');
        }
        $ref = create_resource($type, 0, $user);
        if ($ref <= 0) {
            throw new RuntimeException('Could not create resource');
        }
        if (!update_field($ref, $field, $title)) {
            throw new RuntimeException("Could not set title on #{$ref}");
        }
        if (!upload_file($ref, true, false, false, $path, false)) {
            throw new RuntimeException("Image import failed for #{$ref}");
        }
        return $ref;
    } catch (Throwable $error) {
        if ($ref > 0 && !delete_resource($ref)) {
            fwrite(STDERR, "Could not remove failed resource #{$ref}\n");
        }
        throw $error;
    } finally {
        db_set_connection_mode('read_write');
        $rows = ps_query('SELECT RELEASE_LOCK(?) AS released', ['s', $lock], logthis: 0, reconnect: false);
        if ((int) ($rows[0]['released'] ?? 0) !== 1) {
            fwrite(STDERR, "Could not release Commons import lock\n");
        }
        resource_type_config_override($previous_type);
        if (is_file($path) && !unlink($path)) {
            fwrite(STDERR, "Could not remove temporary thumbnail for #{$ref}\n");
        }
    }
}

// Keep the result channel separate from normal ResourceSpace and plugin output.
if (isset($options['worker'])) {
    $output = fopen('php://fd/3', 'w');
    if (!$output) {
        exit(1);
    }
    while (($line = fgets(STDIN)) !== false) {
        $image = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        try {
            $url = $image['url'];
            // Commons serves thumbnails on thumb.wikimedia.org and older URLs on upload.wikimedia.org.
            if (
                !str_starts_with($url, 'https://thumb.wikimedia.org/wikipedia/commons/')
                && !str_starts_with($url, 'https://upload.wikimedia.org/wikipedia/commons/')
            ) {
                $host = parse_url($url, PHP_URL_HOST) ?: 'unknown';
                throw new RuntimeException("Unexpected Commons thumbnail origin or path (host: {$host})");
            }
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                throw new RuntimeException('Malformed Commons thumbnail URL');
            }
            $bytes = commons_fetch($url);
            $info = getimagesizefromstring($bytes);
            if (!$info || $info[2] !== IMAGETYPE_JPEG) {
                throw new RuntimeException('Invalid JPEG');
            }
            if (fwrite($output, "{\"importing\":true}\n") === false) {
                exit(1);
            }
            $ref = commons_save($bytes, $image['title'], $user, $resource_type, $title_field);
            $result = $ref === null ? ['duplicate' => true] : ['ref' => $ref];
        } catch (Throwable $error) {
            $result = ['error' => $error->getMessage(), 'code' => $error->getCode()];
        }
        fwrite($output, json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . "\n");
    }
    exit(0);
}

$jobs = min($jobs, $count);
$started = microtime(true);
$workers = $inputs = $outputs = $active = $queue = [];
$imported = $failed = $consecutive_failures = $batch_failures = $failed_batches = 0;
$duplicates = $consecutive_duplicates = 0;
$rows = $frame = $batch = 0;
$next_display = $resume = 0;
$terminal = cli_terminal_size();
$stop = null;

cli_log('ResourceSpace · Wikimedia Commons import', 'heading');
cli_log("  {$count} images · {$jobs} workers · {$image_size}px · user #{$user}");
try {
    // Start fresh PHP processes so database connections and upload state are never shared.
    for ($slot = 1; $slot <= $jobs; ++$slot) {
        $process = proc_open(
            [PHP_BINARY, __FILE__, '--worker', '--user', (string) $user, '--count', '1'],
            [0 => ['pipe', 'r'], 1 => STDERR, 2 => STDERR, 3 => ['pipe', 'w']],
            $pipes
        );
        if (!$process) {
            throw new RuntimeException("Could not start worker {$slot}");
        }
        $workers[$slot] = $process;
        $inputs[$slot] = $pipes[0];
        $outputs[$slot] = $pipes[3];
    }

    while ($imported < $count) {
        $now = microtime(true);
        // Reserve a place for every outstanding import, including the final partial batch.
        $available = $count - $imported - count($active);
        if ($stop === null && $now >= $resume && $available > 0 && count($active) < $jobs) {
            if (!$queue) {
                cli_clear_status_block($rows);
                ++$batch;
                $limit = min(50, $available + 10);
                cli_log("  Batch {$batch} · requesting {$limit} random files", 'muted');
                try {
                    $images = commons_batch($limit, $image_size);
                    $queue = commons_new_images($images, $title_field, $active);
                    $skipped = count($images) - count($queue);
                    $duplicates += $skipped;
                    $consecutive_duplicates += $skipped;
                    $batch_failures = 0;
                    cli_log('  Queued ' . count($queue) . " JPEGs · {$skipped} duplicate titles skipped", 'heading');
                    if (!$queue && $consecutive_duplicates >= 250) {
                        $stop = 'Skipped 250 duplicates without a new import';
                    }
                } catch (RuntimeException | JsonException $error) {
                    ++$failed_batches;
                    ++$batch_failures;
                    $delay = in_array($error->getCode(), [429, 503], true) ? 60 : 2 ** $batch_failures;
                    $resume = microtime(true) + $delay;
                    $reason = trim(cli_preview_column($error->getMessage(), 70));
                    cli_log("  Batch {$batch} failed · {$reason}", 'warning');
                    if ($batch_failures >= 5) {
                        $stop = 'Five consecutive batches failed';
                    } else {
                        cli_log("  Retrying in {$delay}s", 'warning');
                    }
                }
            }
            foreach (array_diff_key($inputs, $active) as $slot => $input) {
                if (!$queue || $available <= 0) {
                    break;
                }
                $image = array_pop($queue);
                $line = json_encode($image, JSON_THROW_ON_ERROR) . "\n";
                if (fwrite($input, $line) !== strlen($line)) {
                    throw new RuntimeException("Could not dispatch to worker {$slot}");
                }
                --$available;
                $active[$slot] = [
                    'title' => $image['title'],
                    'state' => 'Downloading',
                    'start' => microtime(true),
                ];
            }
        }

        $now = microtime(true);
        if ($now >= $next_display) {
            $elapsed = microtime(true) - $started;
            $rate = $imported / max(0.01, $elapsed);
            $eta = $rate > 0 ? ceil(($count - $imported) / $rate) . 's' : 'pending';
            [$spinner, $filled, $empty] = cli_progress_frame($imported, $count, $frame++);
            $summary = sprintf(
                '%d/%d · %.1f/min · ETA %s · %d duplicates · %d failed',
                $imported,
                $count,
                60 * $rate,
                $eta,
                $duplicates,
                $failed
            );
            $lines = [['text' => "{$spinner} {$filled}{$empty}  {$summary}", 'style' => 'heading']];
            if ($resume > $now || $stop !== null) {
                $pause = $stop ?? ('Retrying in ' . ceil($resume - $now) . 's');
                $lines[] = ['text' => $pause, 'style' => 'warning'];
            }
            foreach ($workers as $slot => $process) {
                $job = $active[$slot] ?? null;
                $lines[] = [
                    'text' => $job === null ? sprintf('  %02d  Idle', $slot) : sprintf(
                        '  %02d  %-11s %5.1fs  %s',
                        $slot,
                        $job['state'],
                        microtime(true) - $job['start'],
                        trim(cli_preview_column($job['title'], 70))
                    ),
                    'style' => $job === null ? 'muted' : ($job['state'] === 'Importing' ? 'success' : ''),
                ];
            }
            if (cli_is_interactive()) {
                cli_render_status_block($lines, $rows, $terminal);
            } else {
                cli_log($summary . ' · ' . count($active) . " active");
            }
            $next_display = microtime(true) + (cli_is_interactive() ? 0.125 : 5);
        }

        if (!$active) {
            if ($stop !== null) {
                break;
            }
            usleep(125000);
            continue;
        }
        $read = array_intersect_key($outputs, $active);
        $write = $except = null;
        if (stream_select($read, $write, $except, 0, 125000) === false) {
            throw new RuntimeException('Could not read worker responses');
        }
        foreach ($read as $stream) {
            $slot = array_search($stream, $outputs, true);
            $line = fgets($stream);
            if ($line === false) {
                throw new RuntimeException("Worker {$slot} exited unexpectedly");
            }
            $result = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            if (isset($result['importing'])) {
                $active[$slot]['state'] = 'Importing';
                continue;
            }
            cli_clear_status_block($rows);
            if (cli_is_interactive()) {
                $next_display = 0;
            }
            $job = $active[$slot];
            unset($active[$slot]);
            $label = sprintf(
                '[%02d] %5.1fs  %s',
                $slot,
                microtime(true) - $job['start'],
                trim(cli_preview_column($job['title'], 70))
            );
            if (isset($result['ref'])) {
                ++$imported;
                $consecutive_failures = $consecutive_duplicates = 0;
                cli_log("  {$label} → #{$result['ref']}  ({$imported}/{$count})", 'success');
            } elseif (isset($result['duplicate'])) {
                ++$duplicates;
                cli_log("  {$label} · duplicate skipped", 'muted');
                if (++$consecutive_duplicates >= 250) {
                    $stop = 'Skipped 250 duplicates without a new import';
                }
            } else {
                ++$failed;
                $reason = trim(cli_preview_column($result['error'], 100));
                cli_log("  {$label} · failed: {$reason}", 'warning');
                if (in_array($result['code'], [429, 503], true)) {
                    $resume = microtime(true) + 60;
                    cli_log('  Commons busy · pausing new downloads for 60s', 'warning');
                }
                if (++$consecutive_failures >= 32) {
                    $stop = '32 consecutive imports failed';
                }
            }
        }
    }
} catch (Throwable $error) {
    $stop = $error->getMessage();
} finally {
    cli_clear_status_block($rows);
    foreach ($inputs as $input) {
        fclose($input);
    }
    foreach (array_reverse($workers, true) as $slot => $process) {
        fclose($outputs[$slot]);
        if (proc_close($process) !== 0) {
            $stop ??= "Worker {$slot} exited with an error";
        }
    }
}

if ($stop !== null) {
    cli_log($stop, 'error');
}
$elapsed = max(0.01, microtime(true) - $started);
cli_log("\nImport summary", 'heading');
cli_log(sprintf(
    '  %d/%d saved · %d duplicates skipped · %d failed batches · %d failed imports · %.1fs · %.1f/min',
    $imported,
    $count,
    $duplicates,
    $failed_batches,
    $failed,
    $elapsed,
    60 * $imported / $elapsed
));
exit($stop === null && $imported === $count ? 0 : 1);
