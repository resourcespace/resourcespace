<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once dirname(__DIR__, 2) . '/include/reset_functions.php';

it('requires the reset form token in the POST body before authorising a reset', function (): void {
    $fixtures = new IntegrationFixtures(['usersession', 'CSRF_enabled', 'plugins', 'userpermissions']);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $original = [$_SERVER, $_POST, $_GET];
    try {
        $fixtures->plugin('system_reset');
        $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'CSRF_enabled' => false]);
        $admin = $fixtures->user('reset_admin_' . generateRandomTestID(10), 3);
        $session = generateSecureKey(32);
        ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
            's', $session, 'i', $admin,
        ]);
        $path = '/plugins/system_reset/pages/reset.php';
        $group = $fixtures->group('Reset readers ' . generateRandomTestID(10), 's,g,f*');
        $reader = $fixtures->user('reset_reader_' . generateRandomTestID(10), $group);
        expect($server->request($path, headers: $server->signInFixtureUser($reader))['status'])->toBe(403);
        $page = $server->request($path, headers: $server->sessionHeaders($session));
        expect($page['status'])->toBe(200);
        $fields = LocalTestServer::hiddenFields($page['body'], '//form[input[@name="submitted"]]');
        $key = $GLOBALS['CSRF_token_identifier'];
        expect($fields)->toHaveKeys(['submitted', $key]);

        // Exercise the production guard directly. Never dispatch the destructive operation.
        $GLOBALS['usersession'] = $session;
        $GLOBALS['plugins'] = ['system_reset'];
        $GLOBALS['userpermissions'] = ['a'];
        $GLOBALS['CSRF_enabled'] = false;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = $fields;
        $_POST = [];
        expect(system_reset_authorise_submission())->toBeFalse();

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['submitted' => 'true'];
        expect(system_reset_authorise_submission())->toBeFalse();
        $_POST = [$key => generateCSRFToken($session, 'other_form')] + $fields;
        expect(system_reset_authorise_submission())->toBeFalse();
        $_POST = [$key => generateCSRFToken(generateSecureKey(32), 'system_reset')] + $fields;
        expect(system_reset_authorise_submission())->toBeFalse();
        $_POST = $fields;
        expect(system_reset_authorise_submission())->toBeTrue();

        $GLOBALS['userpermissions'] = [];
        expect(system_reset_authorise_submission())->toBeFalse();
        $GLOBALS['userpermissions'] = ['a'];
        $GLOBALS['plugins'] = [];
        expect(system_reset_authorise_submission())->toBeFalse();
    } finally {
        [$_SERVER, $_POST, $_GET] = $original;
        $fixtures->cleanUp();
    }
});
