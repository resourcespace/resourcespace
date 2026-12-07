<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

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
    $ref = $fixtures->resource(4, 0, file_extension: 'mp3');
    expect(copy(testFixture('Audio/simple_short.mp3'), get_resource_path($ref, true, '', true, 'mp3')))->toBeTrue();
    expect(process_recorded_whisper_response($ref, $fixtures))->toBeTrue();

    $expected = [
        'txt' => "Recorded caption\n",
        'srt' => "1\n00:00:00,000 --> 00:00:02,000\nRecorded caption\n",
        'vtt' => "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nRecorded caption\n",
    ];
    $alternatives = get_alternative_files($ref);
    expect(array_column($alternatives, 'file_extension'))->toEqualCanonicalizing(array_keys($expected));
    $user = $fixtures->user('transcript' . generateRandomTestID(12));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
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
