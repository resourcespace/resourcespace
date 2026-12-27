<?php

declare(strict_types=1);

// Isolate the supervised process before Pest, the application or any plugins can spawn children.
if (PHP_SAPI !== 'cli' || getenv('RS_PEST_PROGRESS') === false) {
    exit(1);
}

if (PHP_OS_FAMILY !== 'Windows' && (!function_exists('posix_setpgid') || !posix_setpgid(0, 0))) {
    fwrite(STDERR, "Cannot isolate the Pest process group. Check PHP's POSIX extension.\n");
    exit(1);
}

if ($argv[1] !== '--testsuite=Unit') {
    require __DIR__ . '/bootstrap-resourcespace-test-env.php';
}
