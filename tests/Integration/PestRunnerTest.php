<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

it('stops a timed-out Pest server and preserves test deadlines and exit codes', function (): void {
    // Run only the named fixture, without provisioning a second database or invoking this suite recursively.
    $run = static function (string $filter, int $expected): string {
        $process = new Process(
            [
                PHP_BINARY,
                'tests/Support/run-pest.php',
                '--testsuite=Unit',
                'tests/Fixtures/PestRunner.php',
                '--colors=never',
                '--filter=runner fixture ' . $filter,
            ],
            RESOURCESPACE_BASE_PATH,
            ['RS_TEST_TIMEOUT' => '3']
        );
        $process->setTimeout(12);
        $status = $process->run();
        $output = $process->getErrorOutput() . $process->getOutput();
        expect($status)->toBe($expected, $output);
        return $output;
    };

    $output = $run('holds', 124);
    expect($output)->toContain('exceeded the 3s test timeout');
    expect(preg_match('~Listening at (http://127\\.0\\.0\\.1:[0-9]+)~', $output, $matches))->toBe(1);
    $connection = curl_init($matches[1]);
    curl_setopt_array($connection, [CURLOPT_CONNECT_ONLY => true, CURLOPT_TIMEOUT_MS => 1000, CURLOPT_PROXY => '']);
    expect(curl_exec($connection))->toBeFalse()
        ->and(curl_errno($connection))->toBe(CURLE_COULDNT_CONNECT);

    // Each case fits inside three seconds, but their combined runtime exceeds the limit.
    expect($run('receives', 0))->toContain('Completed case 1', 'Completed case 2');
    expect($run('fails', 1))->toContain('runner fixture fails normally');
})->flaky(1);
