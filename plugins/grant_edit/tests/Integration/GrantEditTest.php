<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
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
