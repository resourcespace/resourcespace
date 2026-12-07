<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('requires a token-protected owner request to change a watched search', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->coreFeature('rse_search_notifications');
        $owner = $fixtures->user('watch' . generateRandomTestID(12), 2);
        $other = $fixtures->user('watch' . generateRandomTestID(12), 2);
        ps_query(
            'INSERT INTO search_saved (created, owner, title, search, restypes, archive, enabled)
             VALUES (NOW(), ?, ?, ?, ?, ?, 1)',
            ['i', $owner, 's', 'Test', 's', 'test', 's', '', 's', '0']
        );
        $ref = (int) sql_insert_id();
        $fixtures->onCleanup(static fn() => ps_query('DELETE FROM search_saved WHERE ref = ?', ['i', $ref]));
        $enabled = static fn(): int => (int) ps_value(
            'SELECT enabled AS value FROM search_saved WHERE ref = ?',
            ['i', $ref],
            -1
        );

        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'CSRF_enabled' => true, 'session_autologout' => false]);
        $path = '/pages/user/watched_searches.php';
        $headers = $server->signInFixtureUser($owner);
        $action = ['callback' => 'disable', 'ref' => $ref];
        $form = $server->request($path, headers: $headers);
        $fields = LocalTestServer::hiddenFields($form['body'], '//form[input[@name="callback" and @value="disable"]]');
        expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $invalid = $action + [$GLOBALS['CSRF_token_identifier'] => 'invalid'];
        expect($server->request($path . '?' . http_build_query($action), headers: $headers)['status'])->toBe(405)
            ->and($server->request($path, $action, $headers)['status'])->toBe(400)
            ->and($server->request($path, $invalid, $headers)['status'])->toBe(400)
            ->and($enabled())->toBe(1);

        $other_headers = $server->signInFixtureUser($other);
        $other_form = $server->request($path, headers: $other_headers);
        $other_fields = LocalTestServer::hiddenFields($other_form['body'], '//form[.//input[@type="text" and @name="find"]]');
        expect($other_fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        expect($server->request($path, $action + $other_fields, $other_headers)['status'])->toBe(200)
            ->and($enabled())->toBe(1)
            ->and($server->request($path, $fields, $headers)['status'])->toBe(200)
            ->and($enabled())->toBe(0);
    } finally {
        $fixtures->cleanUp();
    }
});
