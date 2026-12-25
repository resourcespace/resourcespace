<?php

declare(strict_types=1);

// Supervise Pest from outside its event loop. A blocked browser or database call can
// prevent PHP timers from running, and Pest can catch a timeout exception and retry.
if (PHP_SAPI !== 'cli') {
    exit(1);
}

$limit = filter_var(getenv('RS_TEST_TIMEOUT') ?: '180', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($limit === false) {
    fwrite(STDERR, "RS_TEST_TIMEOUT must be a positive number of seconds.\n");
    exit(1);
}

$progress = tmpfile();
if ($progress === false) {
    throw new RuntimeException('Cannot create the Pest progress file.');
}

$command = [PHP_BINARY];
if ($argv[1] !== '--testsuite=Unit') {
    $command[] = '-d';
    $command[] = 'auto_prepend_file=tests/Support/bootstrap-resourcespace-test-env.php';
}
$command[] = 'vendor/bin/pest';
array_push($command, ...array_slice($argv, 1));
$env = getenv();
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
        $test = trim(stream_get_contents($progress));
    }
    if (hrtime(true) - $started >= $limit * 1e9) {
        fwrite(STDERR, "\nFAIL  {$test} exceeded the {$limit}s test timeout. Stopping Pest.\n");
        proc_terminate($process, 9);
        proc_close($process);
        exit(124);
    }
    usleep(100_000);
}

proc_close($process);
exit($status['exitcode'] >= 0 ? $status['exitcode'] : 1);
