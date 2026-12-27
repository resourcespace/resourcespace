<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\LocalTestServer;

// Only the runner regression invokes these deliberately slow and failing cases.
if (PHP_SAPI !== 'cli' || getenv('RS_TEST_MODE') !== '1' || getenv('RS_PEST_PROGRESS') === false) {
    return;
}

test('runner fixture holds a local server open', function (): void {
    $server = new LocalTestServer();
    try {
        fwrite(STDERR, "Listening at {$server->url}\n");
        sleep(20);
    } finally {
        $server->close();
    }
});

test('runner fixture receives a fresh deadline', function (int $number): void {
    usleep(1_750_000);
    fwrite(STDERR, "Completed case {$number}\n");
    expect($number)->toBeGreaterThan(0);
})->with([1, 2]);

test('runner fixture fails normally', function (): void {
    expect('actual')->toBe('expected');
})->flaky(1);
