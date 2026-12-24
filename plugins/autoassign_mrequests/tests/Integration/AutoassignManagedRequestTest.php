<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('assigns a restricted resource request using the configured metadata value', function (string $mode): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('autoassign_mrequests');
        $id = generateRandomTestID(12);
        $admin = $fixtures->user('requestsetup' . $id, 3);
        $managers = $fixtures->group('Request managers ' . $id, 's,g,t,R,Rb,f*');
        $manager = $fixtures->user('requestmanager' . $id, $managers);
        $backup = $fixtures->user('requestbackup' . $id, $managers);
        $unapproved = $fixtures->user('requestunapproved' . $id, $managers);
        $other_group = $fixtures->group('Other managers ' . $id, 's,g,t,R,Rb,f*');
        $other = $fixtures->user('requestother' . $id, $other_group);
        $group = $fixtures->group('Request submitters ' . $id, 's,g,q,f*');
        expect(save_usergroup($group, ['request_mode' => 1]))->toBeTrue();
        $requester = $fixtures->user('requestsubmitter' . $id, $group);
        $sessions = [];
        foreach ([$admin, $manager, $backup, $other, $requester] as $user) {
            $sessions[$user] = generateSecureKey(32);
            ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
                's', $sessions[$user], 'i', $user,
            ]);
        }
        expect(save_user($unapproved, ['fullname' => 'Unapproved manager', 'approved' => 0]))->toBeTrue();
        $field = $fixtures->field('Request routing ' . $id, 1, FIELD_TYPE_DROP_DOWN_LIST);
        $value = 'Collections team';
        $node = set_node(null, $field, $value, null, 10);
        $resource = $fixtures->resource(1, 0);
        expect(put_resource_data($resource, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
        add_resource_nodes($resource, [$node]);
        $fixtures->onCleanup(static function () use ($fixtures, $field, $requester): void {
            ps_query('DELETE FROM assign_request_map WHERE field_id = ?', ['i', $field]);
            $requests = ps_query('SELECT ref, collection FROM request WHERE user = ?', ['i', $requester]);
            ps_query('DELETE FROM request WHERE user = ?', ['i', $requester]);
            foreach ($requests as $request) {
                message_remove_related(MANAGED_REQUEST, $request['ref']);
                ps_query('DELETE FROM autoassign_request_recipient WHERE request = ?', ['i', $request['ref']]);
                $fixtures->trackCollection((int) $request['collection']);
            }
        });

        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure([
            'baseurl' => $server->url, 'session_autologout' => false, 'owner_field' => 0,
            'manage_request_admin' => [],
        ]);
        $setup = '/plugins/autoassign_mrequests/pages/setup.php';
        $admin_headers = $server->sessionHeaders($sessions[$admin]);
        $form = $server->request($setup, headers: $admin_headers);
        expect($form['status'])->toBe(200)->and($form['body'])->toContain('name="field_value_new"');
        $selection = match ($mode) {
            'legacy' => ['user_group_new' => $managers, 'user_new' => $manager],
            'users' => ['recipients' => ['u' . $manager, 'u' . $backup]],
            'group', 'collection' => ['recipients' => ['g' . $managers]],
        };
        $mapping = [
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($sessions[$admin], 'form1'),
            'add_new' => 'yes',
            'field_new' => $field, 'field_value_new' => $value,
        ];
        $submitted = $server->request($setup, $mapping + $selection, $admin_headers);
        expect($submitted['status'])->toBe(200);
        expect(ps_value('SELECT id AS value FROM assign_request_map WHERE field_id = ?', ['i', $field], 0))
            ->toBeGreaterThan(0);

        $request_page_name = 'resource_request.php';
        $target = $resource;
        if ($mode === 'collection') {
            // An overlapping explicit mapping should notify the backup only once.
            $server->request($setup, $mapping + ['recipients' => ['u' . $backup]], $admin_headers);
            $server->request($setup, array_replace($mapping, [
                'field_value_new' => 'Other team', 'recipients' => ['u' . $other],
            ]), $admin_headers);
            $other_resource = $fixtures->resource(1, 0);
            expect(put_resource_data($other_resource, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
            add_resource_nodes($other_resource, [set_node(null, $field, 'Other team', null, 20)]);
            $target = $fixtures->collection($requester, 'Department request ' . $id);
            add_resource_to_collection($resource, $target);
            add_resource_to_collection($other_resource, $target);
            $request_page_name = 'collection_request.php';
        }
        $request = '/pages/' . $request_page_name . '?ref=' . $target;
        $requester_headers = $server->sessionHeaders($sessions[$requester]);
        $request_page = $server->request($request, headers: $requester_headers);
        expect($request_page['status'])->toBe(200);
        $fields = LocalTestServer::hiddenFields(
            $request_page['body'],
            '//form[contains(@action, "' . $request_page_name . '")]'
        );
        expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $reason = 'Access for the publication review';
        $done = $server->request($request, $fields + ['save' => 'yes', 'request' => $reason], $requester_headers);
        expect($done['status'])->toBe(200)->and($done['body'])->toContain('/pages/done.php');
        $requests = ps_query(
            'SELECT ref, assigned_to, request_mode, status, collection, comments
             FROM request WHERE user = ? ORDER BY ref',
            ['i', $requester]
        );
        expect($requests)->toHaveCount($mode === 'collection' ? 2 : 1);
        $requests = array_column($requests, null, 'assigned_to');
        if ($mode === 'collection') {
            expect(get_collection_resources($requests[$other]['collection']))->toBe([$other_resource]);
        }
        $assigned = $requests[$manager];
        expect($assigned)->toMatchArray(['assigned_to' => $manager, 'request_mode' => 1, 'status' => 0]);
        expect($assigned['comments'])->toContain($reason);
        expect(get_collection_resources($assigned['collection']))->toBe([$resource]);
        $ref = $assigned['ref'];
        $recipients = ps_array(
            'SELECT um.user AS value FROM message m JOIN user_message um ON um.message = m.ref
             WHERE m.related_activity = ? AND m.related_ref = ? ORDER BY um.user',
            ['i', MANAGED_REQUEST, 'i', $ref]
        );
        expect($recipients)->toBe($mode === 'legacy' ? [$manager] : [$manager, $backup]);

        $edit = '/pages/team/team_request_edit.php?ref=' . $ref;
        $denied = $server->request($edit, headers: $server->sessionHeaders($sessions[$other]));
        expect($denied['body'])->not->toContain($reason);
        if ($mode !== 'legacy') {
            $backup_headers = $server->sessionHeaders($sessions[$backup]);
            $list = $server->request('/pages/team/team_request.php', headers: $backup_headers);
            $editable = $server->request($edit, headers: $backup_headers);
            expect($list['body'])->toContain('ref=' . $ref)
                ->and($editable['body'])->toContain($reason, 'name="submitted"');
            $form_fields = LocalTestServer::hiddenFields(
                $editable['body'],
                '//form[contains(@action, "team_request_edit.php")]'
            );
            if ($mode === 'users') {
                $admin_edit = $server->request($edit, headers: $admin_headers);
                $admin_fields = LocalTestServer::hiddenFields(
                    $admin_edit['body'],
                    '//form[contains(@action, "team_request_edit.php")]'
                );
                $reassigned = $server->request($edit, array_replace($admin_fields, [
                    'status' => 0, 'assigned_to' => $other,
                ]), $admin_headers);
                expect($reassigned['status'])->toBe(302)
                    ->and(ps_value('SELECT assigned_to AS value FROM request WHERE ref = ?', ['i', $ref], 0))
                    ->toBe($other);
                $updated_list = $server->request('/pages/team/team_request.php', headers: $backup_headers);
                expect($updated_list['body'])->not->toContain('team_request_edit.php?ref=' . $ref . '"');
                $server->request($edit, array_replace($form_fields, ['status' => 1]), $backup_headers);
                expect(ps_value('SELECT status AS value FROM request WHERE ref = ?', ['i', $ref], -1))->toBe(0);
                return;
            }
            $approved = $server->request($edit, array_replace($form_fields, ['status' => 1]), $backup_headers);
            expect($approved['status'])->toBe(302)
                ->and(ps_value('SELECT approved_declined_by AS value FROM request WHERE ref = ?', ['i', $ref], 0))
                ->toBe($backup);
        }
    } finally {
        $fixtures->cleanUp();
    }
})->with([
    'legacy single user' => 'legacy',
    'multiple users' => 'users',
    'user group' => 'group',
    'collection' => 'collection',
]);
