<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/action_functions.php';
require_once RESOURCESPACE_BASE_PATH . '/include/request_functions.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'actions_resource_requests', 'actions_account_requests', 'actions_notify_states',
        'actions_approve_hide_groups', 'usergroup_approval_mappings',
        'user_account_auto_creation_usergroup', 'user_email', 'auto_approve_accounts', 'auto_approve_domains',
        'registration_group_select', 'customContents', 'email_notify_usergroups',
        'notification_users_cache', 'user_pref_user_management_notifications',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('returns recent review actions by workflow state, resource type and reviewer', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $admin = (int) $GLOBALS['userref'];
    $supervisor = $fixtures->user('review_supervisor_' . $id, 3);
    $contributor = $fixtures->user('review_contributor_' . $id, 2);
    $fixtures->onCleanup(static function () use ($supervisor, $contributor): void {
        ps_query('DELETE FROM user_preferences WHERE user IN (?, ?)', ['i', $supervisor, 'i', $contributor]);
        clear_query_cache('preferences');
    });
    ps_query('UPDATE user SET approved = 1 WHERE ref IN (?, ?)', ['i', $supervisor, 'i', $contributor]);
    foreach ([$supervisor => '-1', $contributor => '-2'] as $user => $state) {
        foreach ([
            'user_pref_new_action_emails' => '1', 'actions_resource_review' => '1',
            'actions_notify_states' => $state, 'actions_resource_types_hide' => '2',
        ] as $key => $value) {
            expect(set_config_option($user, $key, $value))->toBeTrue();
        }
    }

    $active = $fixtures->resource(1, 0, $contributor);
    $photo = $fixtures->resource(1, -1, $contributor);
    $document = $fixtures->resource(2, -1, $contributor);
    $video = $fixtures->resource(3, -1, $contributor);
    $scope = [$active, $photo, $document, $video];
    $review_refs = static fn (array $actions, int $user): array => array_values(
        array_intersect($scope, array_column($actions[$user]['resourcereview'] ?? [], 'ref'))
    );
    $actions = get_user_actions_recent(5, true);
    expect($review_refs($actions, $supervisor))->toEqualCanonicalizing([$photo, $video])
        ->and($review_refs($actions, $contributor))->toBeEmpty();

    setup_user(get_user($admin));
    foreach ([$photo, $document, $video] as $ref) {
        update_archive_status($ref, -2);
        expect((int) get_resource_data($ref, false)['archive'])->toBe(-2);
    }
    $actions = get_user_actions_recent(5, true);
    expect($review_refs($actions, $contributor))->toEqualCanonicalizing([$photo, $video])
        ->and($review_refs($actions, $supervisor))->toBeEmpty();
});

it('includes pending managed requests and account approvals for the current administrator', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $manager_group = $fixtures->group('Action managers ' . $id, 's,g,t,u,R,Ra,e0,f*');
    $manager = $fixtures->user('action_manager_' . $id, $manager_group);
    $requester = $fixtures->user('requester_' . $id);
    $pending = $fixtures->user('account_pending_' . $id);
    ps_query('UPDATE user SET approved = 0 WHERE ref = ?', ['i', $pending]);
    $collection = $fixtures->collection($requester, 'Pending request ' . $id, extraparams: ["type" => COLLECTION_TYPE_REQUEST]);
    ps_query(
        'INSERT INTO request (user, collection, created, status, request_mode) VALUES (?, ?, NOW(), 0, 1)',
        ['i', $requester, 'i', $collection]
    );
    $request = sql_insert_id();
    $fixtures->onCleanup(static function () use ($request): void {
        ps_query('DELETE FROM request WHERE ref = ?', ['i', $request]);
    });
    setup_user(get_user($manager));
    $GLOBALS['usergroup_approval_mappings'] = [];
    $GLOBALS['actions_resource_requests'] = true;
    $GLOBALS['actions_account_requests'] = true;
    $GLOBALS['actions_approve_hide_groups'] = '';

    $actions = get_user_actions_recent(5, false);
    expect(array_keys($actions))->toBe([$manager])
        ->and(array_column($actions[$manager]['resourcerequest'], 'ref'))->toContain($request)
        ->and(array_column($actions[$manager]['userrequest'], 'ref'))->toContain($pending);
    $GLOBALS['actions_resource_requests'] = false;
    $GLOBALS['actions_account_requests'] = false;
    $disabled = get_user_actions_recent(5, false)[$manager];
    expect($disabled)->not->toHaveKey('userrequest')->not->toHaveKey('resourcerequest');
});

it('routes a new account request to the configured group and the administrator action list', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Registration ' . $id, 's,g');
    $manager_group = $fixtures->group('Account managers ' . $id, 's,g,t,u,a');
    $manager = $fixtures->user('approver' . $id, $manager_group);
    $email = 'registration' . $id . '@example.invalid';
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $headers = $server->signInFixtureUser($manager);
    expect(save_user($manager, ['fullname' => 'Approver', 'email' => 'approver' . $id . '@example.invalid', 'approved' => 1]))->toBeTrue();
    $GLOBALS['user_account_auto_creation_usergroup'] = $group;
    $GLOBALS['user_email'] = $email;
    $GLOBALS['registration_group_select'] = false;
    $GLOBALS['auto_approve_accounts'] = false;
    $GLOBALS['auto_approve_domains'] = [];
    $GLOBALS['customContents'] = '';
    $GLOBALS['email_notify_usergroups'] = [$manager_group];
    $GLOBALS['notification_users_cache'] = [];
    $GLOBALS['actions_account_requests'] = false;
    expect(set_config_option($manager, 'actions_account_requests', false))->toBeTrue()
        ->and(set_config_option($manager, 'user_pref_user_management_notifications', true))->toBeTrue()
        ->and(set_config_option($manager, 'email_user_notifications', false))->toBeTrue();
    $_POST = ['name' => 'Catalogue ' . $id, 'userrequestcomment' => 'Library account ' . $id];
    expect(auto_create_user_account())->toBeTrue();
    $ref = (int) ps_value('SELECT ref AS value FROM user WHERE email = ?', ['s', $email], 0);
    expect($ref)->toBeGreaterThan(0);
    $fixtures->trackUser($ref);
    $account = get_user($ref);
    expect((int) $account['usergroup'])->toBe($group)->and((int) $account['approved'])->toBe(0);
    $messages = ps_query('SELECT m.ref, m.message FROM message m JOIN user_message um ON um.message = m.ref WHERE um.user = ?', ['i', $manager]);
    foreach ($messages as $message) {
        $fixtures->onCleanup(static fn () => message_remove($message['ref']));
    }
    expect(implode(' ', array_column($messages, 'message')))->toContain($email, 'Library account ' . $id);
    expect(set_config_option($manager, 'actions_account_requests', true))->toBeTrue();
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'actions_on' => true, 'actions_account_requests' => true,
    ]);
    $action = '/pages/user/user_actions.php?actiontype=';
    $edit = "//tr/td/a[contains(@href,'team_user_edit.php?') and contains(concat('&',substring-after(@href,'?'),'&'),'&ref={$ref}&')]";
    foreach (['userrequest' => true, 'resourcereview' => false] as $type => $visible) {
        $page = $server->request($action . $type, headers: $headers);
        expect($page['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $href = (new DOMXPath($document))->evaluate('string(' . $edit . '/@href)');
        if ($visible) {
            expect($href)->not->toBeEmpty();
            $form = $server->request($href, headers: $headers);
            $document->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            expect((new DOMXPath($document))->evaluate('string(//select[@name="approved"]/option[@selected]/@value)'))->toBe('0');
        } else {
            expect($href)->toBe('');
        }
    }
});
