<?php

declare(strict_types=1);

beforeEach(function (): void {
    $this->originalRequest = [$_POST, $_GET, $_COOKIE];
    $_POST = $_GET = $_COOKIE = [];
});

afterEach(function (): void {
    [$_POST, $_GET, $_COOKIE] = $this->originalRequest;
});

it('defaults the log filter to today and thirty calendar days earlier', function (): void {
    $today = new DateTimeImmutable('today');
    expect(log_date_range())->toBe(['from' => $today->modify('-30 days')->format('Y-m-d'),
        'to' => $today->format('Y-m-d')]);
});

it('accepts inclusive and open-ended log dates and rejects invalid intervals', function (
    string $from,
    string $to,
    bool $valid,
): void {
    $_GET = ['from' => $from, 'to' => $to];
    expect(log_date_range())->toBe($valid ? $_GET : null);
})->with([
    'single leap day' => ['2024-02-29', '2024-02-29', true],
    'no upper limit' => ['2024-02-29', '', true],
    'no lower limit' => ['', '2023-03-01', true],
    'no limits' => ['', '', true],
    'reversed' => ['2024-03-01', '2024-02-29', false],
    'invalid start even without an end' => ['2023-02-29', '', false],
    'invalid end even without a start' => ['', '2025-04-31', false],
    'unexpected time component' => ['2024-02-29 12:00:00', '2024-03-01', false],
]);
