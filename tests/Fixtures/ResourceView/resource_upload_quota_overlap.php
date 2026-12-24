<?php

// Opt-in regression for overlapping alternative uploads that share quota.
if (!defined('RS_TEST_MODE') || PHP_SAPI !== 'cli' || getenv('RS_UPLOAD_QUOTA_OVERLAP') !== '1') {
    exit();
}

$hook_dir = $GLOBALS['storagedir'] . '/plugins/upload_quota_overlap/hooks';
mkdir($hook_dir, 0700, true);
file_put_contents($hook_dir . '/upload_batch.php', <<<'PHP'
<?php
function HookUpload_quota_overlapUpload_batchAdditional_plupload_checks(): void
{
    if (getval('file_name', '') === 'quota-overlap-second.txt') {
        touch($GLOBALS['quota_overlap_directory'] . '/second-arrived');
    }
}

function HookUpload_quota_overlapUpload_batchAfter_alt_upload($resource, $file): void
{
    if ($file['name'] !== 'quota-overlap-first.txt') {
        return;
    }
    $directory = $GLOBALS['quota_overlap_directory'];
    touch($directory . '/first-write');
    for ($attempt = 0; $attempt < 800 && !is_file($directory . '/release-first'); $attempt++) {
        usleep(10000);
        clearstatcache();
    }
}
PHP);

$quota_before = array_column(get_alternative_files($resource), 'ref');
$quota_overlap_config = [
    'plugins' => ['upload_quota_overlap'],
    'quota_overlap_directory' => $directory,
    'disksize' => (get_total_disk_usage(false) + 16) / 1_000_000_000,
] + $configuration;
file_put_contents($directory . '/config.php', '<?php return ' . var_export($quota_overlap_config, true) . ';');
$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
$check($listener !== false, 'Could not reserve a second isolated upload server port');
$second_address = stream_socket_get_name($listener, false);
fclose($listener);
$second_server = proc_open([PHP_BINARY, '-S', $second_address, $directory . '/router.php'], [
    ['pipe', 'r'], ['file', $directory . '/overlap-server.log', 'a'], ['file', $directory . '/overlap-server.log', 'a'],
], $second_pipes);
$check(is_resource($second_server), 'Could not start a second isolated upload server');
$multi = curl_multi_init();
$first = $second = null;
try {
    $ready = false;
    $probe = curl_init('http://' . $second_address . '/ready');
    curl_setopt_array($probe, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 100]);
    for ($attempt = 0; $attempt < 100; $attempt++) {
        if (curl_exec($probe) === 'ready') {
            $ready = true;
            break;
        }
        usleep(20000);
    }
    curl_close($probe);
    $check($ready, 'Second isolated upload server was not ready');
    $submit = static function (string $worker) use ($cookie_file): Closure {
        return static function (array $payload) use ($worker, $cookie_file): CurlHandle {
            $handle = curl_init('http://' . $worker . '/upload-batch');
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_COOKIEFILE => $cookie_file,
                CURLOPT_HTTPHEADER => ['Origin: ' . $GLOBALS['baseurl']],
                CURLOPT_POSTFIELDS => http_build_query($payload),
            ]);
            return $handle;
        };
    };
    [$first] = $finalise_alternative(['file_name' => 'quota-overlap-first.txt'], submit: $submit($second_address));
    curl_multi_add_handle($multi, $first);
    for ($attempt = 0; $attempt < 400; $attempt++) {
        curl_multi_exec($multi, $active);
        clearstatcache();
        if (is_file($directory . '/first-write') || $active === 0) {
            break;
        }
        usleep(10000);
    }
    $check(is_file($directory . '/first-write'), 'First upload did not reach the disk-accounting boundary');
    [$second, $retained_stage, $retained_bytes] = $finalise_alternative(
        ['file_name' => 'quota-overlap-second.txt'],
        submit: $submit($address)
    );
    curl_multi_add_handle($multi, $second);
    for ($attempt = 0; $attempt < 200; $attempt++) {
        curl_multi_exec($multi, $active);
        clearstatcache();
        if (is_file($directory . '/second-arrived')) {
            break;
        }
        usleep(10000);
    }
    $check(is_file($directory . '/second-arrived'), 'Second upload did not arrive while the first was paused');
    // Let the second worker reach the quota check before the first records its usage.
    usleep(250000);
    curl_multi_exec($multi, $active);
    $second_waited = $active === 2;
    touch($directory . '/release-first');
    do {
        curl_multi_exec($multi, $active);
        if ($active) {
            curl_multi_select($multi, 0.2);
        }
    } while ($active);
    $first_result = json_decode(curl_multi_getcontent($first), true);
    $second_result = json_decode(curl_multi_getcontent($second), true);
    $new = array_diff(array_column(get_alternative_files($resource), 'ref'), $quota_before);
    $check(($first_result['status'] ?? false) === true && $second_waited
        && ($second_result['status'] ?? true) === false && ($second_result['error'] ?? 0) === 507
        && count($new) === 1 && is_file($retained_stage) && file_get_contents($retained_stage) === $retained_bytes,
        'Overlapping upload did not wait for quota accounting and retain its staged file upon quota denial');
} finally {
    touch($directory . '/release-first');
    foreach ([$first, $second] as $handle) {
        if ($handle !== null) {
            curl_multi_remove_handle($multi, $handle);
            curl_close($handle);
        }
    }
    curl_multi_close($multi);
    proc_terminate($second_server);
    foreach ($second_pipes as $pipe) {
        fclose($pipe);
    }
    proc_close($second_server);
    file_put_contents($directory . '/config.php', '<?php return ' . var_export($configuration, true) . ';');
    foreach (array_diff(array_column(get_alternative_files($resource), 'ref'), $quota_before) as $ref) {
        delete_alternative_file($resource, $ref);
    }
    unlink($hook_dir . '/upload_batch.php');
    rmdir($hook_dir);
    rmdir(dirname($hook_dir));
}
