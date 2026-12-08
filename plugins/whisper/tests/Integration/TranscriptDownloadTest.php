<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\Support\QueuedPluginJob;

require_once dirname(__DIR__) . '/recorded_response.php';

$fixtures = null;
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('downloads the Whisper transcript and both timed subtitle formats for the processed resource', function () use (
    &$fixtures,
): void {
    require_once dirname(__DIR__, 2) . '/include/whisper_functions.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/video_functions.php';
    $fixtures = new IntegrationFixtures([
        'lang', 'whisper_field', 'whisper_prompt', 'whisper_subtitles', 'whisper_transcript',
    ]);
    $fixtures->plugin('whisper');
    register_plugin_language('whisper');
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
    $GLOBALS['whisper_field'] = $fixtures->field('Whisper transcription');
    $GLOBALS['whisper_subtitles'] = true;
    $GLOBALS['whisper_transcript'] = true;
    $GLOBALS['whisper_prompt'] = '';
    // Whisper scans by extension. Restrict this job to the one fixture, which contains genuine MP3 audio.
    $extension = 't' . generateRandomTestID(6);
    $ref = $fixtures->resource(4, 0, file_extension: $extension);
    $original = get_resource_path($ref, true, '', true, $extension);
    expect(copy(testFixture('Audio/simple_short.mp3'), $original))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $jobs = new QueuedPluginJob($fixtures, $server);
    $settings = [
        'whisper_field' => $GLOBALS['whisper_field'], 'whisper_subtitles' => true, 'whisper_transcript' => true,
        'whisper_prompt' => '', 'whisper_extensions' => $extension,
    ];
    expect(process_recorded_whisper_response($ref, $fixtures, static function () use ($ref, $jobs, $settings): bool {
        $log = $jobs->run('whisper', 'process_whisper', [], $settings, 'Processing resource #' . $ref, static fn () =>
            ps_query('SELECT ref FROM resource WHERE ref = ? FOR UPDATE', ['i', $ref]));
        expect($log)->toContain('....completed', '[PROGRESS] 100%')->not->toContain('[ERROR]');
        return (int) ps_value('SELECT whisper_processed AS value FROM resource WHERE ref = ?', ['i', $ref], 0) === 1;
    }))->toBeTrue();

    $expected = [
        'txt' => "Recorded caption\n",
        'srt' => "1\n00:00:00,000 --> 00:00:02,000\nRecorded caption\n",
        'vtt' => "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nRecorded caption\n",
    ];
    $alternatives = get_alternative_files($ref);
    expect(array_column($alternatives, 'file_extension'))->toEqualCanonicalizing(array_keys($expected));
    $user = $fixtures->user('transcript' . generateRandomTestID(12));
    $headers = $server->signInFixtureUser($user);
    foreach ($alternatives as $alternative) {
        $extension = $alternative['file_extension'];
        $url = generateURL('/pages/download.php', [
            'ref' => $ref, 'alternative' => $alternative['ref'], 'ext' => $extension,
        ]);
        $download = $server->request($url, headers: $headers);
        expect($download['status'])->toBe(200)
            ->and($download['headers']['content-disposition'] ?? '')->toContain('attachment', '.' . $extension)
            ->and($download['body'])->toBe($expected[$extension]);
    }
});
