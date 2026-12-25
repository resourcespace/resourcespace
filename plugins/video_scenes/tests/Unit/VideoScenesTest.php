<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/include/video_scene_functions.php';

test('validates scene configuration before starting a worker', function (string $setting, mixed $value): void {
    $settings = [
        'video_scene_python' => PHP_BINARY,
        'video_scene_threshold' => '0.5',
        'video_scene_api_key' => '',
        'video_scene_model' => 'gpt-realtime-2.1',
        'video_scene_timeout' => '7200',
        'video_scene_audio' => '1',
        'video_scene_prompt' => 'Describe the scene.',
        'video_scene_audio_overlap' => '1',
    ];
    $previous_python = $GLOBALS['video_scene_python'] ?? null;
    $GLOBALS['video_scene_python'] = PHP_BINARY;
    try {
        expect(video_scene_valid_config($settings))->toBeTrue();
        $settings['video_scene_' . $setting] = $value;
        expect(video_scene_valid_config($settings))->toBeFalse();
    } finally {
        $GLOBALS['video_scene_python'] = $previous_python;
    }
})->with([
    'zero threshold' => ['threshold', '0'],
    'maximum threshold' => ['threshold', '1'],
    'invalid timeout' => ['timeout', '-1'],
    'interpreter override' => ['python', '/missing/python'],
    'line break in key' => ['api_key', "key\nextra"],
    'invalid model' => ['model', []],
    'invalid audio flag' => ['audio', 'unexpected'],
    'invalid audio overlap' => ['audio_overlap', 31],
]);

test('formats scene timestamps without wrapping after a day', function (float $seconds, string $expected): void {
    expect(video_scene_timestamp($seconds))->toBe($expected);
})->with([
    'fractional seconds' => [0.04, '00:00:00'],
    'hours' => [3661.99, '01:01:01'],
    'more than a day' => [90000.0, '25:00:00'],
]);

test('rejects invalid worker scene manifests', function (array $changes): void {
    $scene = [
        'shot_id' => 1,
        'probability' => 0.8,
        'start_frame' => 0,
        'end_frame' => 0,
        'start_time' => 0.0,
        'end_time' => 0.04,
        'description' => '',
    ];

    expect(fn () => video_scene_validate_scenes([array_replace($scene, $changes)], sys_get_temp_dir()))
        ->toThrow(RuntimeException::class, 'Invalid scene manifest.');
})->with([
    'zero-length scene' => [['end_time' => 0]],
    'negative frame' => [['start_frame' => -1]],
    'infinite time' => [['end_time' => INF]],
    'out-of-range probability' => [['probability' => 1.5]],
    'invalid shot reference' => [['shot_id' => 0]],
]);

test('preserves edits on shifted, split and merged shots including intentional blanks', function (): void {
    $shot = static fn(int $start, int $end, string $text = '', int $manual = 0): array => [
        'start_frame' => $start, 'end_frame' => $end, 'description' => $text, 'manual_description' => $manual,
    ];
    $new = [$shot(0, 4), $shot(5, 18), $shot(19, 42), $shot(43, 49)];
    $old = [
        $shot(0, 19, 'First edit', 1), $shot(20, 29, 'Automatic'),
        $shot(30, 34, 'Second edit', 1), $shot(35, 39, 'Third edit', 1), $shot(40, 49, '', 1),
    ];
    $result = video_scene_keep_descriptions($new, $old);
    expect(array_column($result, 'description'))->toBe(['', 'First edit', "Second edit\nThird edit", ''])
        ->and(array_column($result, 'manual_description'))->toBe([0, 1, 1, 1]);
});

test('merges long manual captions intact and refuses to truncate overflowing text', function (): void {
    $first = str_repeat('a', 9000);
    $second = str_repeat('b', 9000);
    $old = [
        ['start_frame' => 0, 'end_frame' => 9, 'description' => $first, 'manual_description' => 1],
        ['start_frame' => 10, 'end_frame' => 19, 'description' => $second, 'manual_description' => 1],
    ];
    $new = [['start_frame' => 0, 'end_frame' => 19, 'description' => '']];
    $merged = video_scene_keep_descriptions($new, $old);
    expect($merged[0]['description'])->toBe($first . "\n" . $second)
        ->and($merged[0]['manual_description'])->toBe(1);
    $old[1]['description'] = str_repeat('b', 60000);
    expect(fn () => video_scene_keep_descriptions($new, $old))->toThrow(RuntimeException::class);
});
