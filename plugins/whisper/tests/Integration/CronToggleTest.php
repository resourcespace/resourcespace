<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('leaves an unprocessed video untouched when Whisper cron is disabled in setup', function (): void {
    $fixtures = new IntegrationFixtures(['whisper_cron_enable']);
    try {
        $fixtures->plugin('whisper');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        require_once dirname(__DIR__, 2) . '/hooks/all.php';
        $ref = $fixtures->resource(3, 0, file_extension: 'mp4');
        expect(copy(testFixture('Videos/short_5seconds.mp4'), get_resource_path($ref, true, '', true, 'mp4')))->toBeTrue();
        $user = $fixtures->user('transcription' . generateRandomTestID(12), 3);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
        $headers = $server->signInFixtureUser($user);
        $path = '/plugins/whisper/pages/setup.php';
        $page = $server->request($path, headers: $headers);
        $fields = LocalTestServer::hiddenFields($page['body'], '//form[.//select[@name="whisper_cron_enable"]]');
        expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $server->request($path, $fields + [
            'submit' => '1', 'whisper_cron_enable' => '0', 'whisper_extensions' => 'mp4', 'whisper_field' => 72,
        ], $headers);
        $config = get_plugin_config('whisper');
        expect((int) $config['whisper_cron_enable'])->toBe(0);
        $GLOBALS['whisper_cron_enable'] = $config['whisper_cron_enable'];
        $log = cast_echo_to_string(HookWhisperAllCron(...));
        expect($log)->toContain('Processing disabled via plugin config')
            ->and((int) ps_value('SELECT whisper_processed AS value FROM resource WHERE ref = ?', ['i', $ref], 0))->toBe(0)
            ->and(get_alternative_files($ref))->toBeEmpty();
    } finally {
        $fixtures->cleanUp();
    }
});
