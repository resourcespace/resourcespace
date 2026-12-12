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
        'system_wide_config_options', 'user_pref_new_action_emails',
        'plugins', 'hook_cache', 'config_show_performance_footer', 'querycount', 'querytime',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('honours the system default and user overrides for action emails', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $preference = 'user_pref_new_action_emails';
    $inherited = $fixtures->user('action_email_inherited_' . $id);
    $enabled = $fixtures->user('action_email_enabled_' . $id);
    $disabled = $fixtures->user('action_email_disabled_' . $id);
    $unapproved = $fixtures->user('action_email_unapproved_' . $id);
    $fixtures->onCleanup(static function () use ($enabled, $disabled, $unapproved, $preference): void {
        foreach ([$enabled, $disabled, $unapproved] as $user) {
            remove_config_option($user, $preference);
        }
    });
    expect(save_user($unapproved, ['approved' => 0, 'fullname' => 'Unapproved user']))->toBeTrue()
        ->and(set_config_option($enabled, $preference, '1'))->toBeTrue()
        ->and(set_config_option($disabled, $preference, '0'))->toBeTrue()
        ->and(set_config_option($unapproved, $preference, '1'))->toBeTrue();

    $GLOBALS['system_wide_config_options'][$preference] = false;
    $GLOBALS[$preference] = true;
    expect(get_user_actions_recent(0, true))->toHaveKey($enabled)
        ->not->toHaveKeys([$inherited, $disabled, $unapproved]);

    $GLOBALS['system_wide_config_options'][$preference] = true;
    $GLOBALS[$preference] = false;
    expect(get_user_actions_recent(0, true))->toHaveKeys([$enabled, $inherited])
        ->not->toHaveKeys([$disabled, $unapproved]);
    expect(get_user_selection_collection($inherited))->toBeNull();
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
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'actions_on' => true]);
    $reviewers = [
        $supervisor => $server->signInFixtureUser($supervisor),
        $contributor => $server->signInFixtureUser($contributor),
    ];
    $listed_refs = static function (int $user) use ($server, $reviewers, $scope): array {
        $path = '/pages/user/user_actions.php?actiontype=resourcereview&per_page_list=99999';
        $page = $server->request($path, headers: $reviewers[$user]);
        expect($page['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $links = (new DOMXPath($document))->query('//tr/td/a[contains(@href, "/pages/edit.php?")]');
        $refs = [];
        foreach ($links as $link) {
            parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $parameters);
            $ref = (int) ($parameters['ref'] ?? 0);
            if (in_array($ref, $scope, true) && trim($link->textContent) === (string) $ref) {
                $refs[] = $ref;
            }
        }
        return $refs;
    };
    $actions = get_user_actions_recent(5, true);
    expect($review_refs($actions, $supervisor))->toEqualCanonicalizing([$photo, $video])
        ->and($review_refs($actions, $contributor))->toBeEmpty()
        ->and($listed_refs($supervisor))->toEqualCanonicalizing([$photo, $video])
        ->and($listed_refs($contributor))->toBeEmpty();

    setup_user(get_user($admin));
    foreach ([$photo, $document, $video] as $ref) {
        update_archive_status($ref, -2);
        expect((int) get_resource_data($ref, false)['archive'])->toBe(-2);
    }
    $actions = get_user_actions_recent(5, true);
    expect($review_refs($actions, $contributor))->toEqualCanonicalizing([$photo, $video])
        ->and($review_refs($actions, $supervisor))->toBeEmpty()
        ->and($listed_refs($contributor))->toEqualCanonicalizing([$photo, $video])
        ->and($listed_refs($supervisor))->toBeEmpty();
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

it('checks recent managed request assignments without queries growing per manager and request', function (
    bool $enabled
) use (&$fixtures): void {
    $plugin = 'autoassign_mrequests';
    $GLOBALS['plugins'] = array_values(array_diff($GLOBALS['plugins'], [$plugin]));
    if ($enabled) {
        $fixtures->plugin($plugin);
        $GLOBALS['plugins'][] = $plugin;
        register_plugin($plugin);
        CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/' . $plugin . '/dbstruct');
    }
    $GLOBALS['hook_cache'] = [];
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Request action managers ' . $id, 's,R,Rb');
    $first = $fixtures->user('First request manager ' . $id, $group);
    $second = $fixtures->user('Second request manager ' . $id, $group);
    $outside = $fixtures->user('Other request manager ' . $id, $group);
    foreach ([$first, $second, $outside] as $manager) {
        expect(save_user($manager, ['fullname' => 'Request manager', 'approved' => 1]))->toBeTrue();
        expect(set_config_option($manager, 'user_pref_new_action_emails', '1'))->toBeTrue()
            ->and(set_config_option($manager, 'actions_resource_requests', '1'))->toBeTrue();
        $fixtures->onCleanup(static function () use ($manager): void {
            remove_config_option($manager, 'user_pref_new_action_emails');
            remove_config_option($manager, 'actions_resource_requests');
        });
    }

    $requester = $fixtures->user('Request action submitter ' . $id);
    $collection = $fixtures->collection($requester, 'Recent requests ' . $id);
    $fixtures->onCleanup(static function () use ($requester, $enabled): void {
        if ($enabled) {
            ps_query(
                'DELETE a FROM autoassign_request_recipient a JOIN request r ON r.ref = a.request WHERE r.user = ?',
                ['i', $requester]
            );
        }
        ps_query('DELETE FROM request WHERE user = ?', ['i', $requester]);
    });
    $make_request = static function (int $assignee) use ($requester, $collection): int {
        ps_query(
            'INSERT INTO request (user, collection, created, status, request_mode, assigned_to)
             VALUES (?, ?, NOW(), 0, 1, ?)',
            ['i', $requester, 'i', $collection, 'i', $assignee]
        );
        return sql_insert_id();
    };
    $shared = $enabled
        ? autoassign_create_request($requester, $collection, 'Shared request', [$first, $second])
        : $make_request($first);
    $individual = $make_request($second);
    $unrelated = $make_request($GLOBALS['userref']);

    // Warm per-user caches before measuring the growth attributable to requests.
    get_user_actions_recent(5, true);
    $GLOBALS['config_show_performance_footer'] = true;
    $GLOBALS['querycount'] = 0;
    $initial = get_user_actions_recent(5, true);
    $initial_queries = $GLOBALS['querycount'];
    for ($index = 0; $index < 24; ++$index) {
        $make_request($GLOBALS['userref']);
    }
    $GLOBALS['querycount'] = 0;
    $expanded = get_user_actions_recent(5, true);
    expect($GLOBALS['querycount'])->toBeLessThanOrEqual($initial_queries + 3);
    foreach ([$initial, $expanded] as $actions) {
        expect(array_column($actions[$first]['resourcerequest'] ?? [], 'ref'))->toBe([$shared])
            ->and(array_column($actions[$second]['resourcerequest'] ?? [], 'ref'))
            ->toBe($enabled ? [$shared, $individual] : [$individual])
            ->and($actions[$outside]['resourcerequest'] ?? [])->toBeEmpty();
    }
    if (!$enabled) {
        setup_user(get_user($second));
        $GLOBALS['querycount'] = 0;
        expect(resource_request_visible(['ref' => $unrelated, 'assigned_to' => $requester]))->toBeFalse()
            ->and($GLOBALS['querycount'])->toBe(0);
    }
})->with(['plugin disabled' => false, 'plugin enabled' => true]);

it('routes a new account request to the configured group and the administrator action list', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Registration ' . $id, 's,g');
    $manager_group = $fixtures->group('Account managers ' . $id, 's,g,t,u,a');
    $manager = $fixtures->user('approver' . $id, $manager_group);
    $email = 'registration' . $id . '@example.invalid';
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $headers = $server->signInFixtureUser($manager);
    $messaged = $fixtures->user('notified' . $id, $manager_group);
    $other_group = $fixtures->group('Other managers ' . $id, 's,g,t,u,a');
    $other = $fixtures->user('otherapprover' . $id, $other_group);
    $fixtures->onCleanup(static function () use ($manager, $messaged, $other): void {
        remove_config_option($manager, 'actions_account_requests');
        $preferences = [
            'actions_account_requests', 'user_pref_user_management_notifications', 'email_user_notifications',
        ];
        foreach ($preferences as $name) {
            remove_config_option($messaged, $name);
            remove_config_option($other, $name);
        }
    });
    expect(save_user($messaged, [
        'fullname' => 'Notifications recipient', 'email' => 'notify' . $id . '@example.invalid', 'approved' => 1,
    ]))->toBeTrue()
        ->and(set_config_option($manager, 'actions_account_requests', true))->toBeTrue()
        ->and(set_config_option($messaged, 'actions_account_requests', false))->toBeTrue()
        ->and(set_config_option($messaged, 'user_pref_user_management_notifications', true))->toBeTrue()
        ->and(set_config_option($messaged, 'email_user_notifications', false))->toBeTrue();

    expect(save_user($other, [
        'fullname' => 'Other manager', 'email' => 'other' . $id . '@example.invalid', 'approved' => 1,
    ]))->toBeTrue()
        ->and(set_config_option($other, 'actions_account_requests', false))->toBeTrue()
        ->and(set_config_option($other, 'user_pref_user_management_notifications', true))->toBeTrue()
        ->and(set_config_option($other, 'email_user_notifications', false))->toBeTrue();
    $outbox = tempnam(sys_get_temp_dir(), 'rs-account-action-');
    expect($outbox)->not->toBeFalse();
    $fixtures->onCleanup(static fn () => unlink($outbox));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'actions_on' => true,
        'allow_account_request' => true, 'user_account_auto_creation' => true,
        'user_account_auto_creation_usergroup' => $group, 'registration_group_select' => false,
        'auto_approve_accounts' => false, 'auto_approve_domains' => [], 'email_notify_usergroups' => [],
        'usergroup_approval_mappings' => [$manager_group => [$group], $other_group => [$other_group]],
        'rs_test_mail_outbox' => $outbox,
    ]);
    $path = '/pages/user_request.php';
    $guest = $server->sessionHeaders('');
    $registration = $server->request($path, headers: $guest);
    $document = new DOMDocument();
    $document->loadHTML($registration['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $challenge = (new DOMXPath($document))->evaluate('string(//*[@data-test-antispam-code]/@data-test-antispam-code)');
    expect($challenge)->not->toBeEmpty();
    $fields = LocalTestServer::hiddenFields($registration['body'], '//form[@id="mainform"]');
    $submitted = $server->request($path, $fields + [
        'name' => 'Catalogue ' . $id, 'email' => $email, 'userrequestcomment' => 'Library account ' . $id,
        'antispam_user_code' => '', 'antispam' => $challenge, 'login_opt_in' => 'yes',
    ], $guest);
    expect($submitted['status'])->toBe(200)->and($submitted['body'])->toContain('/pages/done.php?text=user_request');
    $ref = (int) ps_value('SELECT ref AS value FROM user WHERE email = ?', ['s', $email], 0);
    expect($ref)->toBeGreaterThan(0);
    $fixtures->trackUser($ref);
    $account = get_user($ref);
    expect((int) $account['usergroup'])->toBe($group)->and((int) $account['approved'])->toBe(0);
    $messages = ps_query(
        'SELECT m.ref, m.message FROM message m JOIN user_message um ON um.message = m.ref WHERE um.user = ?',
        ['i', $messaged]
    );
    foreach ($messages as $message) {
        $fixtures->onCleanup(static fn () => message_remove($message['ref']));
    }
    expect(implode(' ', array_column($messages, 'message')))->toContain($email, 'Library account ' . $id);
    $outside_messages = ps_array(
        'SELECT m.message AS value FROM message m JOIN user_message um ON um.message = m.ref WHERE um.user = ?',
        ['i', $other]
    );
    expect(implode(' ', $outside_messages))->not->toContain($email);
    $action = '/pages/user/user_actions.php?actiontype=';
    $edit = "//tr/td/a[contains(@href,'team_user_edit.php?')"
        . " and contains(concat('&',substring-after(@href,'?'),'&'),'&ref={$ref}&')]";
    $filtered = $server->request($action . 'resourcereview', headers: $headers);
    expect($filtered['status'])->toBe(200);
    $document->loadHTML($filtered['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->query($edit)->length)->toBe(0);

    $pending = $server->request($action . 'userrequest', headers: $headers);
    expect($pending['status'])->toBe(200);
    $document->loadHTML($pending['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $href = (new DOMXPath($document))->evaluate('string(' . $edit . '/@href)');
    expect($href)->not->toBeEmpty();
    $form = $server->request($href, headers: $headers);
    $document->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $selected = (new DOMXPath($document))->evaluate('string(//select[@name="approved"]/option[@selected]/@value)');
    expect($selected)->toBe('0');
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[.//select[@name="approved"]]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $saved = $server->request($href, $fields + [
        'approved' => '1', 'username' => $account['username'], 'fullname' => $account['fullname'],
        'email' => $email, 'usergroup' => $group, 'password' => $GLOBALS['lang']['hidden'],
    ], $headers);
    expect($saved['status'])->toBe(302)
        ->and((int) ps_value('SELECT approved AS value FROM user WHERE ref = ?', ['i', $ref], -1))->toBe(1);
    $remaining = $server->request($action . 'userrequest', headers: $headers);
    expect($remaining['status'])->toBe(200);
    $document->loadHTML($remaining['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->query($edit)->length)->toBe(0);
});
