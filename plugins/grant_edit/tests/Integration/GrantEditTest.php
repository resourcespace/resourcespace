<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('renders granted user names as text and safely quotes the revoke confirmation', function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
    $fixtures->plugin('grant_edit');
    expect(set_plugin_config('grant_edit', ['grant_edit_groups' => [3]]))->toBeTrue();
    $id = generateRandomTestID(12);
    $manager = $fixtures->user('grantmanager' . $id, 3);
    $recipient = $fixtures->user('grantrecipient' . $id);
    $resource = $fixtures->resource(1, 0, $manager);
    $name = 'Recipient </td><span id="rs-grant-breakout">marker</span> ");window.rsMarker=1;//';
    ps_query('UPDATE user SET fullname = ? WHERE ref = ?', ['s', $name, 'i', $recipient]);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($manager);
    $server->request('/pages/edit.php?ref=' . $resource, headers: $headers);
    ps_query('INSERT INTO grant_edit (resource, user) VALUES (?, ?)', ['i', $resource, 'i', $recipient]);
    $fixtures->onCleanup(static fn () => ps_query(
        'DELETE FROM grant_edit WHERE resource = ? AND user = ?',
        ['i', $resource, 'i', $recipient]
    ));

    $page = $server->request('/pages/edit.php?ref=' . $resource, headers: $headers);
    expect($page['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $row = '//tr[@id="grant_edit' . $recipient . '"]';
    expect($xpath->query('//*[@id="rs-grant-breakout"]'))->toHaveCount(0)
        ->and($xpath->evaluate('string(' . $row . '/td[1])'))->toBe($name);
    $delete = $xpath->query($row . '/td[3]/a')->item(0);
    expect($delete)->toBeInstanceOf(DOMElement::class)
        ->and($delete->getAttribute('onclick'))->not->toContain('");window.rsMarker');
});

it('limits the grant control to configured groups and enables editing for the selected recipients', function (
    bool $group_grant
) use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
    $fixtures->plugin('grant_edit');
    expect(set_plugin_config('grant_edit', ['grant_edit_groups' => [3]]))->toBeTrue();
    $id = generateRandomTestID(12);
    $admin = $fixtures->user('grantor' . $id, 3);
    $name = 'Catalogue readers ' . $id;
    $group = $fixtures->group($name, 's,g,f*');
    $editor_group = $fixtures->group('Editors ' . $id, 's,g,f*,e0');
    $user_name = 'recipient' . $id;
    $first = $fixtures->user($user_name, $group);
    $second = $fixtures->user('peer' . $id, $group);
    $editor = $fixtures->user('editor' . $id, $editor_group);
    $resource = $fixtures->resource(1, 0, $admin);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM grant_edit WHERE resource = ?', ['i', $resource]));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $edit = '/pages/edit.php?ref=' . $resource;
    $headers = $server->signInFixtureUser($admin);
    $other = $server->request($edit, headers: $server->signInFixtureUser($editor));
    expect($other['body'])->toContain('id="mainform"')->not->toContain('id="grant_edit_fields"');
    $form = $server->request($edit, headers: $headers);
    expect($form['body'])->toContain('id="grant_edit_fields"');
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="mainform"]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $sessions = [$first => $server->signInFixtureUser($first), $second => $server->signInFixtureUser($second)];
    foreach ($sessions as $session) {
        expect($server->request($edit, headers: $session)['body'])->not->toContain('id="mainform"');
    }
    $server->request($edit, array_replace($fields, [
        'users' => $group_grant ? $GLOBALS['lang']['group'] . ': ' . $name : $user_name,
    ]), $headers);
    $title_field = (int) $GLOBALS['view_title_field'];
    foreach ($sessions as $recipient => $session) {
        $page = $server->request($edit, headers: $session);
        $can_edit = $group_grant || $recipient === $first;
        expect(str_contains($page['body'], 'id="mainform"'))->toBe($can_edit);
        if ($can_edit) {
            $title = "Edited by recipient {$recipient} {$id}";
            $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="mainform"]');
            $saved = $server->request($edit . '&autosave=true&autosave_field=' . $title_field, array_replace(
                $form,
                ['field_' . $title_field => $title]
            ), $session);
            expect($saved['status'])->toBe(200)
                ->and(json_decode($saved['body'], true, flags: JSON_THROW_ON_ERROR)['result'])->toBe('SAVED')
                ->and(get_data_by_field($resource, $title_field))->toBe($title);
        }
    }
})->with(['individual recipient' => [false], 'current group members' => [true]]);

it('requires an authorised POST and token to grant or revoke edit access', function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
    $fixtures->plugin('grant_edit');
    expect(set_plugin_config('grant_edit', ['grant_edit_groups' => [3]]))->toBeTrue();
    $id = generateRandomTestID(12);
    $admin = $fixtures->user('grant_admin_' . $id, 3);
    $attacker_name = 'grant_recipient_' . $id;
    $recipient = $fixtures->user($attacker_name, $fixtures->group('Readers ' . $id, 's,g,f*'));
    $resource = $fixtures->resource(1, 0, $admin);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM grant_edit WHERE resource = ?', ['i', $resource]));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $headers = $server->signInFixtureUser($admin);
    $url = '/pages/edit.php?ref=' . $resource;
    $grant_count = static fn (): int => (int) ps_value(
        'SELECT COUNT(*) AS value FROM grant_edit WHERE resource = ? AND user = ?',
        ['i', $resource, 'i', $recipient],
        0
    );

    $forged = $server->request($url . '&users=' . rawurlencode($attacker_name), headers: $headers);
    expect($forged['status'])->toBeIn([200, 405])
        ->and($grant_count())->toBe(0);
    $without_token = $server->request($url, ['users' => $attacker_name], $headers);
    expect($without_token['status'])->toBeIn([400, 403])
        ->and($grant_count())->toBe(0);

    $form = $server->request($url, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="mainform"]');
    $token = $fields[$GLOBALS['CSRF_token_identifier']];
    $granted = $server->request($url, [
        'users' => $attacker_name,
        $GLOBALS['CSRF_token_identifier'] => $token,
    ], $headers);
    expect($granted['status'])->toBe(200)
        ->and($grant_count())->toBe(1);

    $forged_delete = $server->request($url . '&grant_edit_action=delete&remove_user=' . $recipient, headers: $headers);
    expect($forged_delete['status'])->toBeIn([200, 405])
        ->and($grant_count())->toBe(1);
    $without_token_delete = $server->request($url, [
        'grant_edit_action' => 'delete',
        'remove_user' => (string) $recipient,
    ], $headers);
    expect($without_token_delete['status'])->toBeIn([400, 403])
        ->and($grant_count())->toBe(1);
    $deleted = $server->request($url, [
        'grant_edit_action' => 'delete',
        'remove_user' => (string) $recipient,
        $GLOBALS['CSRF_token_identifier'] => $token,
    ], $headers);
    expect($deleted['status'])->toBe(200)
        ->and($deleted['body'])->toBe('SUCCESS')
        ->and($grant_count())->toBe(0);
});

it('lists only the granted upload as editable in a blocked state', function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'plugins', 'hook_cache', 'grant_edit_custom_edit_access', 'userpermissions', 'hidden_fields_cache',
        'uploader_view_override', 'edit_access_for_contributor', 'usereditfilter',
    ]);
    $fixtures->plugin('grant_edit');
    register_plugin('grant_edit');
    CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/grant_edit/dbstruct');

    $user = $GLOBALS['userref'];
    $granted = $fixtures->resource(1, -1, $user);
    $other = $fixtures->resource(1, -1, $user);
    ps_query('INSERT INTO grant_edit (resource, user) VALUES (?, ?)', ['i', $granted, 'i', $user]);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM grant_edit WHERE resource = ?', ['i', $granted]));

    $GLOBALS['plugins'] = ['grant_edit'];
    $GLOBALS['hook_cache'] = [];
    unset($GLOBALS['grant_edit_custom_edit_access']);
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e-1', 'z-1'];
    $GLOBALS['uploader_view_override'] = true;
    $GLOBALS['edit_access_for_contributor'] = false;
    $GLOBALS['usereditfilter'] = '';

    expect(get_edit_access($granted))->toBeTrue()
        ->and(get_edit_access($other))->toBeFalse();
    $page = do_search("!list{$granted}:{$other}", fetchrows: [0, 10], editable_only: true);
    expect(array_column($page['data'], 'ref'))->toBe([$granted])
        ->and((int) $page['total'])->toBe(1);
});
