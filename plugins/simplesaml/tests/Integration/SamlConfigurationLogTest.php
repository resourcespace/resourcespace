<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('keeps the submitted SAML administrator password out of diagnostics', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('simplesaml');
        expect(set_plugin_config('simplesaml', ['simplesaml_login' => false]))->toBeTrue();
        $user = $fixtures->user('saml_admin_' . generateRandomTestID(12), 3);
        $file = tmpfile();
        expect($file)->toBeResource();
        $fixtures->onCleanup(static fn () => fclose($file));
        $log = stream_get_meta_data($file)['uri'];
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'debug_log' => true, 'debug_log_location' => $log]);
        $headers = $server->signInFixtureUser($user);
        $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], '');
        $marker = 'marker-' . generateRandomTestID(12);
        $response = $server->request('/plugins/simplesaml/pages/generate_sp_config.php', [
            'sp_submit' => 'yes',
            'cert_path' => 'fixture.crt',
            'key_path' => 'fixture.pem',
            'auth_adminpassword' => $marker,
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'simplesaml_sp_config'),
        ], $headers);
        expect($response['status'])->toBe(200)
            ->and($response['body'])->toContain('auth.adminpassword')
            ->and(file_get_contents($log))->not->toBeEmpty()->not->toContain($marker);
    } finally {
        $fixtures->cleanUp();
    }
});
