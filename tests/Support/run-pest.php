<?php

declare(strict_types=1);

// Supervise Pest from outside its event loop. A blocked browser or database call can
// prevent PHP timers from running, and Pest can catch a timeout exception and retry.
if (PHP_SAPI !== 'cli') {
    exit(1);
}

if (PHP_OS_FAMILY !== 'Windows' && (!function_exists('posix_getpgid') || !function_exists('posix_kill'))) {
    fwrite(STDERR, "Supervising Pest requires PHP's POSIX process group functions.\n");
    exit(1);
}

$env = getenv();
$limit = filter_var($env['RS_TEST_TIMEOUT'] ?? '180', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($limit === false) {
    fwrite(STDERR, "RS_TEST_TIMEOUT must be a positive number of seconds.\n");
    exit(1);
}

$progress = tmpfile();
if ($progress === false) {
    throw new RuntimeException('Cannot create the Pest progress file.');
}

$command = [
    PHP_BINARY,
    '-d',
    'auto_prepend_file=tests/Support/bootstrap-pest-process.php',
    'vendor/bin/pest',
    ...array_slice($argv, 1),
];
$env['RS_PEST_PROGRESS'] = stream_get_meta_data($progress)['uri'];
$process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, null, $env);
if (!is_resource($process)) {
    throw new RuntimeException('Cannot start Pest.');
}

$test = 'Pest startup';
$started = hrtime(true);
while (($status = proc_get_status($process))['running']) {
    // Only a new test resets the deadline. Log output and retries do not.
    if (fstat($progress)['size'] > ftell($progress)) {
        $started = hrtime(true);
        $records = explode(PHP_EOL, trim(stream_get_contents($progress)));
        $test = end($records);
    }
    if (hrtime(true) - $started >= $limit * 1e9) {
        fwrite(STDERR, "\nFAIL  {$test} exceeded the {$limit}s test timeout. Stopping Pest.\n");
        $pid = $status['pid'];
        if (PHP_OS_FAMILY === 'Windows') {
            // proc_terminate alone would leave child servers running on Windows.
            require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
            $stop = new Symfony\Component\Process\Process(['taskkill', '/T', '/F', '/PID', (string) $pid]);
            $stop->setTimeout(3);
            try {
                $stop->mustRun();
            } catch (Symfony\Component\Process\Exception\ExceptionInterface $error) {
                fwrite(STDERR, $error->getMessage() . PHP_EOL);
                proc_terminate($process, 9);
            }
        } elseif (posix_getpgid($pid) === $pid) {
            // Signal only our isolated group. Keep the leader unreaped during the grace
            // period so its PID cannot be reused even if it exits before its children.
            posix_kill(-$pid, 15);
            usleep(500_000);
            if (posix_kill(-$pid, 0)) {
                posix_kill(-$pid, 9);
            }
        } else {
            // The deadline expired before the child could initialise its process group.
            proc_terminate($process, 9);
        }
        proc_close($process);
        exit(124);
    }
    usleep(100_000);
}

proc_close($process);
exit($status['exitcode'] >= 0 ? $status['exitcode'] : 1);
