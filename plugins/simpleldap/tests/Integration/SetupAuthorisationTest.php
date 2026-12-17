<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('requires an administrator to configure or test SimpleLDAP', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('simpleldap');
        $id = generateRandomTestID(10);
        $group = $fixtures->group('LDAP manager ' . $id, 's,g,u');
        $manager = $fixtures->user('ldap_manager_' . $id, $group);
        $administrator = $fixtures->user('ldap_admin_' . $id, 3);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
        $setup = '/plugins/simpleldap/pages/setup.php';
        $test = '/plugins/simpleldap/pages/ajax_test_auth.php';

        $manager_headers = $server->signInFixtureUser($manager);
        $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $manager], '');
        $token = generateCSRFToken($session, 'simpleldap_setup');
        expect($server->request($setup, headers: $manager_headers)['status'])->toBe(403)
            ->and($server->request($setup, [
                'save' => '1',
                'fallbackusergroup' => '1',
                $GLOBALS['CSRF_token_identifier'] => $token,
            ], $manager_headers)['status'])->toBe(403)
            ->and($server->request($test, [
                'ldapserver' => '127.0.0.1',
                $GLOBALS['CSRF_token_identifier'] => $token,
            ], $manager_headers)['status'])->toBe(403);

        $admin_headers = $server->signInFixtureUser($administrator);
        $admin_page = $server->request($setup, headers: $admin_headers);
        expect($admin_page['status'])->toBe(200)
            ->and($admin_page['body'])->toContain('fallbackusergroup', 'StartTLS')
            ->not->toContain('LDAPTLS_REQCERT_never');
        expect($server->request($test, headers: $admin_headers)['status'])->toBe(405);

        $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $administrator], '');
        $response = $server->request($test, [
            'ldapserver' => 'invalid://directory.example.org',
            'ldapuser' => 'fixture',
            'ldappassword' => 'example',
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'simpleldap_test'),
        ], $admin_headers);
        expect($response['status'])->toBe(200)
            ->and(json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR)['success'])->toBeFalse();
    } finally {
        $fixtures->cleanUp();
    }
});
