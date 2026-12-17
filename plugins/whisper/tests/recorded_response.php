<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

/**
 * Run the real transcription worker with a recorded response from the recogniser executable.
 *
 * @param int $ref Resource fixture containing audio.
 * @param IntegrationFixtures $fixtures Registers cleanup of the command and temporary recogniser output.
 * @param callable|null $process Invokes the desired worker entry point while the recorded recogniser is on PATH.
 * @return bool Whether the worker processed the resource.
 */
function process_recorded_whisper_response(int $ref, IntegrationFixtures $fixtures, ?callable $process = null): bool
{
    $resource = get_resource_data($ref);
    $source = get_resource_path($ref, true, '', false, $resource['file_extension']);
    $bin = sys_get_temp_dir() . '/pest-whisper-' . generateRandomTestID(16);
    expect(mkdir($bin, 0700))->toBeTrue();
    $cli = $bin . '/whisper';
    $fixtures->onCleanup(static function () use ($cli, $bin, $source): void {
        foreach (['txt', 'vtt', 'srt', 'wav'] as $extension) {
            $file = dirname($source) . '/whisper.' . $extension;
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_file($cli . '.directory')) {
            unlink($cli . '.directory');
        }
        if (is_file($cli)) {
            unlink($cli);
        }
        rmdir($bin);
    });
    file_put_contents($cli, <<<'SH'
        #!/bin/sh
        set -eu
        test -s "$1"
        test "$4" = "--output_dir"
        printf '%s' "$5" > "$0.directory"
        printf 'Recorded caption\n' > "$5/whisper.txt"
        printf 'WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nRecorded caption\n' > "$5/whisper.vtt"
        printf '1\n00:00:00,000 --> 00:00:02,000\nRecorded caption\n' > "$5/whisper.srt"
        SH);
    chmod($cli, 0700);
    $path = getenv('PATH');
    try {
        putenv('PATH=' . $bin . PATH_SEPARATOR . $path);
        $result = $process === null ? whisper_process($ref) : $process();
        if (is_file($cli . '.directory')) {
            $directory = file_get_contents($cli . '.directory');
            expect(is_web_served_temp_path($directory))->toBeFalse()
                ->and(file_exists($directory))->toBeFalse();
        }
        return $result;
    } finally {
        putenv('PATH=' . $path);
    }
}
