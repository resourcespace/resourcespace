<?php

declare(strict_types=1);

// LocalTestScript supplies the test bootstrap and fixture settings before this isolated entry point runs.
if (PHP_SAPI !== 'cli' || getenv('RS_TEST_MODE') !== '1' || !defined('RS_TEST_MODE')) {
    throw new RuntimeException('Search snapshot capture requires the isolated test environment.');
}

$buffer = ob_get_level();
ob_start();
register_shutdown_function(static function () use ($buffer): void {
    $output = '';
    while (ob_get_level() > $buffer) {
        $output = ob_get_clean() . $output;
    }
    $message = str_contains($output, 'Field ID not found.')
        ? 'Field ID not found.'
        : trim(strip_tags($output));
    echo json_encode([
        'historical_exit' => true,
        'http_status' => http_response_code(),
        'message' => $message,
    ], JSON_THROW_ON_ERROR);
});

do_search(...json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR));
