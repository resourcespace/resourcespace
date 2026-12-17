<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'usergroup', 'can_set_admin_usergroup_perms_array', 'usergroup_approval_mappings',
        'notification_users_cache', 'email_notify_usergroups', 'user_select_internal',
        'user_purge', 'user_purge_disable',
    ]);
    unset($GLOBALS['can_set_admin_usergroup_perms_array']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('validates user edits, disables the account and removes its private dashboard tile on deletion', function () use (
    &$fixtures,
): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/dash_functions.php';
    $suffix = generateRandomTestID(12);
    $admin = $fixtures->user('usereditor' . $suffix, 3);
    $name = 'editeduser' . $suffix;
    $user = $fixtures->user($name, 2);
    $sessions = [$admin => generateSecureKey(32), $user => generateSecureKey(32)];
    foreach ($sessions as $ref => $session) {
        ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', ['s', $session, 'i', $ref]);
    }

    $tile = create_dash_tile('', '', 'Personal dashboard fixture ' . $suffix, 0, 0, 0, 0, 'A note for the account');
    $fixtures->onCleanup(static fn () => delete_dash_tile($tile));
    add_user_dash_tile($user, $tile, 10);
    expect(ps_value('SELECT COUNT(*) AS value FROM user_dash_tile WHERE dash_tile = ?', ['i', $tile], 0))->toBe(1);

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'home_dash' => true]);
    $admin_headers = $server->sessionHeaders($sessions[$admin]);
    $user_headers = $server->sessionHeaders($sessions[$user]);
    expect($server->request('/pages/home.php', headers: $user_headers)['status'])->toBe(200);

    $edit = '/pages/team/team_user_edit.php?ref=' . $user;
    $form = $server->request($edit, headers: $admin_headers);
    expect($form['status'])->toBe(200);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action, "team_user_edit.php")]');
    expect($fields)->toHaveKeys([$GLOBALS['CSRF_token_identifier'], 'save']);
    $data = $fields + [
        'username' => $name, 'fullname' => 'Edited account', 'email' => $name . '@example.invalid',
        'password' => $GLOBALS['lang']['hidden'], 'usergroup' => 2, 'approved' => 1,
    ];
    $invalid = $server->request($edit, $data + ['account_expires' => 'not-a-date'], $admin_headers);
    $validation = str_replace('[value]', 'not-a-date', $GLOBALS['lang']['error_invalid_date_format']);
    expect($invalid['status'])->toBe(200)->and($invalid['body'])->toContain(escape($validation));
    expect(get_user($user)['email'])->not->toBe($data['email']);

    $data['account_expires'] = '2099-12-31';
    expect($server->request($edit, $data, $admin_headers)['status'])->toBe(302);
    unset($GLOBALS['udata_cache'][$user]);
    $updated = get_user($user);
    expect($updated['email'])->toBe($data['email'])->and($updated['account_expires'])->toStartWith('2099-12-31');

    $data['approved'] = 2;
    expect($server->request($edit, $data, $admin_headers)['status'])->toBe(302);
    unset($GLOBALS['udata_cache'][$user]);
    expect((int) get_user($user)['approved'])->toBe(2);
    $disabled = $server->request('/pages/home.php', headers: $user_headers);
    expect($disabled['status'])->toBe(302)
        ->and(parse_url($disabled['headers']['location'], PHP_URL_PATH))->toBe('/login.php');

    expect($server->request($edit, $fields + ['deleteme' => 'yes'], $admin_headers)['status'])->toBe(302);
    unset($GLOBALS['udata_cache'][$user]);
    expect(get_user($user))->toBeFalse()
        ->and(ps_value('SELECT COUNT(*) AS value FROM user_dash_tile WHERE dash_tile = ?', ['i', $tile], 0))->toBe(0)
        ->and(ps_value('SELECT COUNT(*) AS value FROM dash_tile WHERE ref = ?', ['i', $tile], 0))->toBe(0);
});

it('restricts delegated user management to allowed accounts and groups', function () use (&$fixtures): void {
    $suffix = generateRandomTestID(16);
    $admin = $fixtures->group('Boundary admin ' . $suffix, 'a,u');
    $manager = $fixtures->group('Boundary manager ' . $suffix, 'u,U');
    $outside = $fixtures->group('Boundary outside ' . $suffix, 's');
    $user = $fixtures->user('boundary' . $suffix, $outside);
    $before = get_user($user);

    $GLOBALS['userpermissions'] = [];
    expect(checkperm_user_edit($user))->toBeFalse()
        ->and(checkperm_login_as_user($user))->toBeFalse();

    $GLOBALS['userpermissions'] = ['u', 'U'];
    $GLOBALS['usergroup'] = $manager;
    expect(can_set_admin_usergroup($admin))->toBeFalse()
        ->and(can_set_admin_usergroup($outside))->toBeTrue()
        ->and(checkperm_user_edit($user))->toBeFalse()
        ->and(checkperm_login_as_user(['permissions' => 's,a,u']))->toBeFalse();
    expect(save_user($user, ['fullname' => 'Disallowed change', 'usergroup' => $admin]))->not->toBeTrue();
    unset($GLOBALS['udata_cache']);
    expect(get_user($user))->toEqual($before);

    $GLOBALS['userpermissions'] = ['a', 'u'];
    expect(can_set_admin_usergroup($admin))->toBeTrue()
        ->and(checkperm_login_as_user(['permissions' => 'a']))->toBeTrue();
});

it('prevents a delegated manager changing or deleting an administrator account', function () use (&$fixtures): void {
    $request = $_SERVER;
    $post = $_POST;
    $fixtures->onCleanup(static function () use ($request, $post): void {
        $_SERVER = $request;
        $_POST = $post;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';

    $id = generateRandomTestID(10);
    $manager_group = $fixtures->group('Unscoped manager ' . $id, 's,g,t,u');
    $manager = $fixtures->user('unscoped_' . $id, $manager_group);
    $u_only_group = $fixtures->group('API user only ' . $id, 's,g,u');
    $u_only = $fixtures->user('api_user_only_' . $id, $u_only_group);
    $strong_group = $fixtures->group('Strong non-admin ' . $id, 's,g,c,d,e0,f*');
    $strong = $fixtures->user('strong_nonadmin_' . $id, $strong_group);
    $administrator = $fixtures->user('protected_admin_' . $id, 3);
    $administrator_actor = $fixtures->user('admin_actor_' . $id, 3);
    $password_hash = ps_value('SELECT password AS value FROM user WHERE ref = ?', ['i', $administrator], '');
    $password = make_password();
    expect(check_password($password))->toBeTrue();

    $strong_hash = ps_value('SELECT password AS value FROM user WHERE ref = ?', ['i', $strong], '');
    setup_user(get_user($u_only));
    expect(checkperm_user_edit($strong))->toBeTrue()
        ->and(api_save_user($strong, json_encode([
            'password' => $password,
            'fullname' => 'Unauthorised reset',
        ]))['status'])->toBe('fail')
        ->and(save_user($strong, ['password' => $password]))->not->toBeTrue()
        ->and(ps_value('SELECT password AS value FROM user WHERE ref = ?', ['i', $strong], ''))
        ->toBe($strong_hash);

    setup_user(get_user($manager));
    expect(api_save_user($strong, json_encode(['fullname' => 'Permitted edit']))['status'])->toBe('success');
    expect(checkperm_user_edit($administrator))->toBeTrue()
        ->and(api_save_user($administrator, json_encode([
            'password' => $password,
            'fullname' => 'Protected administrator',
        ]))['status'])->toBe('fail')
        ->and(ps_value('SELECT password AS value FROM user WHERE ref = ?', ['i', $administrator], ''))
        ->toBe($password_hash);
    $_POST['deleteme'] = 'yes';
    $delete = api_save_user($administrator, json_encode(['fullname' => 'Protected administrator']));
    expect($delete['status'])->toBe('fail')
        ->and(ps_value('SELECT COUNT(*) AS value FROM user WHERE ref = ?', ['i', $administrator], 0))->toBe(1);
    unset($_POST['deleteme']);

    setup_user(get_user($administrator_actor));
    $update = api_save_user($administrator, json_encode(['fullname' => 'Updated administrator']));
    expect($update['status'])->toBe('success');
});

it('keeps administrator accounts out of delegated purge previews and deletion', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $manager_group = $fixtures->group('Purge manager ' . $id, 's,g,t,u');
    $manager = $fixtures->user('purge_manager_' . $id, $manager_group);
    $u_only_group = $fixtures->group('Purge user only ' . $id, 's,g,u');
    $u_only = $fixtures->user('purge_user_only_' . $id, $u_only_group);
    $administrator = $fixtures->user('purge_admin_' . $id, 3);
    $ordinary = $fixtures->user('purge_ordinary_' . $id, 2);
    $name = 'Preview <em data-probe="inert">account</em>';
    expect(save_user($ordinary, ['fullname' => $name]))->toBeTrue();
    foreach ([$administrator, $ordinary] as $ref) {
        ps_query(
            'UPDATE user SET created = ?, last_active = ? WHERE ref = ?',
            ['s', '2000-01-01 00:00:00', 's', '2000-01-01 00:00:00', 'i', $ref]
        );
    }

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url,
        'session_autologout' => false,
        'user_purge' => true,
        'user_purge_disable' => false,
    ]);
    $u_only_headers = $server->signInFixtureUser($u_only);
    expect($server->request('/pages/team/team_user_purge.php?months=120', headers: $u_only_headers)['status'])
        ->toBe(403);
    $GLOBALS['user_purge'] = true;
    setup_user(get_user($u_only));
    expect(get_user_purge_candidates(120))->toBe([])
        ->and(purge_user_accounts(120))->toBe(0);

    $headers = $server->signInFixtureUser($manager);
    $path = '/pages/team/team_user_purge.php';
    setup_user(get_user($manager));
    expect(get_user_purge_candidates(0))->toBe([])
        ->and(purge_user_accounts(0))->toBe(0)
        ->and(purge_user_account_chunk([$ordinary], 0))->toBe(0);
    $invalid = $server->request($path . '?months=0', headers: $headers);
    expect($invalid['body'])->not->toContain('purge_ordinary_' . $id);
    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $manager], '');
    $invalid_post = $server->request($path, [
        'months' => '0',
        'purge2' => '1',
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'team_user_purge'),
    ], $headers);
    expect($invalid_post['status'])->toBe(200)
        ->and((int) ps_value('SELECT COUNT(*) AS value FROM user WHERE ref = ?', ['i', $ordinary], 0))
        ->toBe(1);
    $preview = $server->request($path . '?months=120', headers: $headers);
    expect($preview['status'])->toBe(200)
        ->and($preview['body'])->toContain('purge_ordinary_' . $id)
        ->not->toContain('purge_admin_' . $id)
        ->and($preview['body'])->toContain(escape($name));
    $document = new DOMDocument();
    $document->loadHTML($preview['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->query('//em[@data-probe="inert"]')->length)->toBe(0);

    $result = $server->request($path, [
        'months' => '120',
        'purge2' => '1',
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'team_user_purge'),
    ], $headers);
    expect($result['status'])->toBe(302)
        ->and((int) ps_value('SELECT COUNT(*) AS value FROM user WHERE ref = ?', ['i', $administrator], 0))->toBe(1)
        ->and((int) ps_value('SELECT COUNT(*) AS value FROM user WHERE ref = ?', ['i', $ordinary], 0))->toBe(0);
});

it('rechecks purge age and group access when mutating a previewed batch', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $manager_group = $fixtures->group('Purge recheck manager ' . $id, 's,g,t,u');
    $manager = $fixtures->user('purge_recheck_manager_' . $id, $manager_group);
    $active = $fixtures->user('purge_recheck_active_' . $id, 2);
    $moved = $fixtures->user('purge_recheck_moved_' . $id, 2);
    $deleted = $fixtures->user('purge_recheck_deleted_' . $id, 2);
    $disabled = $fixtures->user('purge_recheck_disabled_' . $id, 2);
    foreach ([$active, $moved, $deleted, $disabled] as $ref) {
        ps_query(
            'UPDATE user SET created = ?, last_active = ?, approved = 1 WHERE ref = ?',
            ['s', '2000-01-01 00:00:00', 's', '2000-01-01 00:00:00', 'i', $ref]
        );
    }
    $GLOBALS['user_purge'] = true;
    $GLOBALS['user_purge_disable'] = false;
    setup_user(get_user($manager));
    $candidates = array_column(get_user_purge_candidates(120), 'ref');
    expect($candidates)->toContain($active, $moved, $deleted, $disabled);

    ps_query('UPDATE user SET last_active = NOW() WHERE ref = ?', ['i', $active]);
    ps_query('UPDATE user SET usergroup = ? WHERE ref = ?', ['i', 3, 'i', $moved]);
    expect(purge_user_account_chunk([$active, $moved, $deleted], 120))->toBe(1)
        ->and((int) ps_value('SELECT COUNT(*) AS value FROM user WHERE ref = ?', ['i', $active], 0))->toBe(1)
        ->and((int) ps_value('SELECT COUNT(*) AS value FROM user WHERE ref = ?', ['i', $moved], 0))->toBe(1)
        ->and((int) ps_value('SELECT COUNT(*) AS value FROM user WHERE ref = ?', ['i', $deleted], 0))->toBe(0);
    foreach ([$active, $moved, $deleted] as $ref) {
        $logged = (int) ps_value(
            'SELECT COUNT(*) AS value FROM activity_log WHERE remote_table = ? AND remote_ref = ?
             AND log_code = ?',
            ['s', 'user', 's', (string) $ref, 's', LOG_CODE_DELETED],
            0
        );
        expect($logged)->toBe($ref === $deleted ? 1 : 0);
    }

    $GLOBALS['user_purge_disable'] = true;
    expect(purge_user_account_chunk([$active, $moved, $disabled], 120))->toBe(1)
        ->and((int) ps_value('SELECT approved AS value FROM user WHERE ref = ?', ['i', $active], 0))->toBe(1)
        ->and((int) ps_value('SELECT approved AS value FROM user WHERE ref = ?', ['i', $moved], 0))->toBe(1)
        ->and((int) ps_value('SELECT approved AS value FROM user WHERE ref = ?', ['i', $disabled], 0))->toBe(2);
});

it('keeps groups with members and deletes empty groups', function () use (&$fixtures): void {
    $suffix = generateRandomTestID(16);
    $occupied = $fixtures->group('Occupied group ' . $suffix, 's');
    $empty = $fixtures->group('Empty group ' . $suffix, 's');
    $user = $fixtures->user('groupmember' . $suffix, $occupied);

    expect(delete_usergroup($occupied))->toBeFalse()
        ->and((int) get_user($user)['usergroup'])->toBe($occupied);
    expect(delete_usergroup($empty))->toBeTrue()
        ->and(get_usergroup($empty))->toBeFalse();
});

it('finds users with all requested permissions within the caller’s group scope', function () use (&$fixtures): void {
    $suffix = generateRandomTestID(10);
    $permission = 'pest' . $suffix;
    $delegated = $fixtures->group('Delegated directory ' . $suffix, $permission . ',u,U,t,s');
    $all_groups = $fixtures->group('All groups directory ' . $suffix, $permission . ',u,t,s');
    $child = $fixtures->group('Child directory ' . $suffix, $permission . ',s');
    expect(save_usergroup($child, ['parent' => $delegated]))->not->toBeFalse();
    $manager = $fixtures->user('delegated_' . $suffix, $delegated);
    $unrestricted = $fixtures->user('unrestricted_' . $suffix, $all_groups);
    $member = $fixtures->user('child_' . $suffix, $child);
    $fixtures->user('unrelated_' . $suffix);

    setup_user(get_user($manager));
    expect(array_column(get_users_by_permission([$permission]), 'ref'))->toEqualCanonicalizing([$manager, $member]);
    setup_user(get_user($unrestricted));
    expect(array_column(get_users_by_permission([$permission]), 'ref'))
        ->toEqualCanonicalizing([$manager, $unrestricted, $member]);
    expect(array_column(get_users_by_permission([$permission, 'u', 'U', 't', 's']), 'ref'))->toBe([$manager]);
    setup_user(get_user($member));
    expect(get_users_by_permission([$permission]))->toBeEmpty();
});

it('filters the directory by approval, user group and delegated approval mappings', function () use (&$fixtures): void {
    $suffix = generateRandomTestID(10);
    $supervisors = $fixtures->group('Approval supervisors ' . $suffix, 's,t,u');
    $subordinates = $fixtures->group('Approval subordinates ' . $suffix, 's');
    $independent = $fixtures->group('Approval independent ' . $suffix, 's,t,u');
    $manager = $fixtures->user('directory_manager_' . $suffix, $supervisors);
    $subordinate = $fixtures->user('directory_subordinate_' . $suffix, $subordinates);
    $other = $fixtures->user('directory_other_' . $suffix, $independent);
    $pending = $fixtures->user('directory_pending_' . $suffix, $independent);
    $scope = [$manager, $subordinate, $other, $pending];
    ps_query(
        'UPDATE user SET approved = 1 WHERE ref IN (?, ?, ?)',
        ['i', $manager, 'i', $subordinate, 'i', $other]
    );
    ps_query('UPDATE user SET approved = 0 WHERE ref = ?', ['i', $pending]);
    $eligible = static fn (array $users): array => array_values(array_intersect(array_column($users, 'ref'), $scope));
    expect($eligible(get_users(0, $suffix, 'u.username', false, -1, 1)))
        ->toEqualCanonicalizing([$manager, $subordinate, $other]);
    expect($eligible(get_users($independent, $suffix)))->toEqualCanonicalizing([$other, $pending]);
    expect($eligible(get_users("{$supervisors},{$subordinates}", $suffix)))
        ->toEqualCanonicalizing([$manager, $subordinate]);

    $GLOBALS['email_notify_usergroups'] = [];
    $GLOBALS['usergroup_approval_mappings'] = [$supervisors => [$subordinates]];
    setup_user(get_user($manager));
    expect($eligible(get_users(0, $suffix, 'u.username', true)))->toEqualCanonicalizing([$manager, $subordinate]);
    setup_user(get_user($other));
    expect($eligible(get_users(0, $suffix, 'u.username', true)))->toEqualCanonicalizing($scope);

    $GLOBALS['notification_users_cache'] = [];
    expect($eligible(get_notification_users('USER_ADMIN', $independent)))->not->toContain($manager);
    unset($GLOBALS['usergroup_approval_mappings']);
    $GLOBALS['notification_users_cache'] = [];
    expect($eligible(get_notification_users('USER_ADMIN', $independent)))->toContain($manager);
});

it('resolves internal usernames and external addresses and skips ineligible internal recipients', function () use (&$fixtures): void {
    $suffix = generateRandomTestID(10);
    $active_name = 'mail_active_' . $suffix;
    $pending_name = 'mail_pending_' . $suffix;
    $expired_name = 'mail_expired_' . $suffix;
    $invalid_name = 'mail_invalid_' . $suffix;
    $active = $fixtures->user($active_name);
    $pending = $fixtures->user($pending_name);
    $expired = $fixtures->user($expired_name);
    $invalid = $fixtures->user($invalid_name);
    $email = $active_name . '@example.invalid';
    foreach ([
        [$active, $email, 1, null],
        [$pending, $pending_name . '@example.invalid', 0, null],
        [$expired, $expired_name . '@example.invalid', 1, '2000-01-01'],
        [$invalid, 'invalid@localhost', 1, null],
    ] as [$user, $address, $approved, $expiry]) {
        ps_query(
            'UPDATE user SET email = ?, approved = ?, account_expires = ? WHERE ref = ?',
            ['s', $address, 'i', $approved, 's', $expiry, 'i', $user]
        );
    }
    $GLOBALS['user_select_internal'] = false;
    expect(resolve_user_emails([$active_name]))->toBe([
        'unames' => [$active_name], 'emails' => [$email], 'refs' => [$active], 'key_required' => [false],
    ]);
    expect(resolve_user_emails([$email]))->toBe([
        'unames' => [$email], 'emails' => [$email], 'key_required' => [true],
    ]);
    expect(resolve_user_emails([$pending_name, $expired_name, $invalid_name]))->toBeEmpty();
});

it('uses parent permissions only while the child group inherits them', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $parent = $fixtures->group('Parent permissions ' . $id, 's,v');
    $child = $fixtures->group('Child permissions ' . $id, 's,e0');
    $user = $fixtures->user('child_perms_' . $id, $child);

    expect(save_usergroup($child, ['parent' => $parent, 'inherit_flags' => 'permissions']))->toBeTrue();
    unset($GLOBALS['udata_cache'][$user]);
    setup_user(get_user($user));
    expect(checkperm('s'))->toBeTrue()
        ->and(checkperm('v'))->toBeTrue()
        ->and(checkperm('e0'))->toBeFalse();

    expect(save_usergroup($child, ['inherit_flags' => '']))->toBeTrue();
    unset($GLOBALS['udata_cache'][$user]);
    setup_user(get_user($user));
    expect(checkperm('s'))->toBeTrue()
        ->and(checkperm('v'))->toBeFalse()
        ->and(checkperm('e0'))->toBeTrue();
});

it('filters groups by name, parent and permissions and links to their members', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($fixtures->user('groupadmin' . $id, 3));
    $parent = $fixtures->group('Parent ' . $id, 's');
    $child = $fixtures->group('Child ' . $id, 's,g');
    $other = $fixtures->group('Independent ' . $id, 'g');
    expect(save_usergroup($child, ['parent' => $parent]))->not->toBeFalse();
    $fixtures->user('childmember' . $id, $child);
    $fixtures->user('othermember' . $id, $other);
    $path = '/pages/admin/admin_group_management.php';
    foreach (
        [
        [['find' => 'Child ' . $id], [$child]],
        [['find' => $id, 'filterbyparent' => $parent], [$child]],
        [['find' => $id, 'filterbypermissions' => 'g'], [$child, $other]],
        [['find' => $id, 'filterbypermissions' => 's,g'], [$child]],
        ] as [$filter, $expected]
    ) {
        $page = $server->request($path . '?' . http_build_query($filter), headers: $headers);
        expect($page['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $refs = [];
        foreach ($xpath->query('//table[@class="ListviewStyle"]//tr/td[1]/a') as $ref) {
            $refs[] = (int) $ref->textContent;
        }
        expect($refs)->toEqualCanonicalizing($expected);
    }
    $link = $xpath->evaluate('string(//table[@class="ListviewStyle"]//tr/td[3]/a/@href)');
    expect($link)->toContain('team_user.php?group=' . $child);
    $members = $server->request($link, headers: $headers);
    expect($members['status'])->toBe(200)
        ->and($members['body'])->toContain('childmember' . $id)->not->toContain('othermember' . $id);
});

it('saves the group name and serves its uploaded light and dark header logos', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Before ' . $id, 's,g');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'storageurl' => $server->url . '/filestore/rs_test']);
    $admin = $server->signInFixtureUser($fixtures->user('brandadmin' . $id, 3));
    $member = $server->signInFixtureUser($fixtures->user('brandmember' . $id, $group));
    $path = '/pages/admin/admin_group_management_edit.php?ref=' . $group;
    $form = $server->request($path, headers: $admin);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="mainform"]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $images = ['light' => 'Images/image_1.jpg', 'dark' => 'Images/simple_with_embedded_metadata.jpg'];
    foreach (['', '_dark'] as $suffix) {
        $file = $GLOBALS['storagedir'] . "/admin/groupheaderimg/group{$group}{$suffix}.jpg";
        $fixtures->onCleanup(static fn () => !is_file($file) || unlink($file));
    }
    $saved = $server->request($path, array_replace($fields, [
        'save' => 'yes', 'name' => 'After ' . $id, 'permissions' => 's,g',
        'grouplogo' => new CURLFile(testFixture($images['light']), 'image/jpeg', 'light.jpg'),
        'grouplogodark' => new CURLFile(testFixture($images['dark']), 'image/jpeg', 'dark.jpg'),
    ]), $admin);
    expect($saved['status'])->toBe(302)->and(get_usergroup($group)['name'])->toBe('After ' . $id);
    foreach ($images as $appearance => $image) {
        $server->configure(['user_pref_appearance' => $appearance]);
        $home = $server->request('/pages/home.php', headers: $member);
        $document = new DOMDocument();
        $document->loadHTML($home['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $source = (new DOMXPath($document))->evaluate('string(//*[@id="header-container"]//div[@class="logo"]//img/@src)');
        $suffix = $appearance === 'dark' ? '_dark' : '';
        $expected = "/admin/groupheaderimg/group{$group}{$suffix}.jpg";
        expect(parse_url($source, PHP_URL_PATH))->toEndWith($expected)
            ->and(file_get_contents($GLOBALS['storagedir'] . $expected))->toBe(file_get_contents(testFixture($image)));
    }
});

it('creates an account through administration and applies its group on first login', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $admin = $fixtures->user('creator' . $id, 3);
    $group = $fixtures->group('Reader ' . $id, 's,g,f*');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($admin);
    $directory = '/pages/team/team_user.php';
    $list = $server->request($directory, headers: $headers);
    $fields = LocalTestServer::hiddenFields($list['body'], '//form[@id="new_user_form"]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $name = 'onboard' . $id;
    $created = $server->request($directory, $fields + ['newuser' => $name], $headers);
    $ref = (int) ps_value('SELECT ref AS value FROM user WHERE username = ?', ['s', $name], 0);
    expect($ref)->toBeGreaterThan(0);
    $fixtures->trackUser($ref);
    $edit = '/pages/team/team_user_edit.php?ref=' . $ref;
    expect($created['status'])->toBe(302)->and($created['headers']['location'])->toEndWith($edit);
    $form = $server->request($edit, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action,"team_user_edit.php")]');
    expect($fields)->toHaveKeys([$GLOBALS['CSRF_token_identifier'], 'save']);
    $password = 'Onboard!' . $id . '7';
    $saved = $server->request($edit, $fields + [
        'username' => $name, 'fullname' => 'First login', 'email' => $name . '@example.invalid',
        'password' => $password, 'usergroup' => $group, 'approved' => 1,
    ], $headers);
    expect($saved['status'])->toBe(302);
    $guest = $server->sessionHeaders('');
    $login = $server->request('/login.php', headers: $guest);
    $fields = LocalTestServer::hiddenFields($login['body'], '//form[@id="loginform"]');
    $signed_in = $server->request('/login.php', $fields + ['username' => $name, 'password' => $password], $guest);
    expect($signed_in['cookies'])->toHaveKey('user');
    $reader = $server->sessionHeaders($signed_in['cookies']['user']);
    $home = $server->request('/pages/home.php', headers: $reader);
    expect($home['status'])->toBe(200)->and($home['body'])->toContain('id="simple_search_form"')
        ->and(trim($server->request($directory, headers: $reader)['body']))->toBe(escape($GLOBALS['lang']['error-permissiondenied']));
});

it('filters the displayed user directory and limits delegated managers to their group and children', function () use (
    &$fixtures,
): void {
    $id = generateRandomTestID(10);
    $owner = $fixtures->group('Directory owner ' . $id, 's,t,u,U');
    $child = $fixtures->group('Directory child ' . $id, 's');
    $outside = $fixtures->group('Other directory ' . $id, 's');
    expect(save_usergroup($child, ['parent' => $owner]))->toBeTrue();
    $manager = $fixtures->user('manager' . $id, $owner);
    $member = $fixtures->user('staff' . $id, $child);
    $other = $fixtures->user('separate' . $id, $outside);
    $admin = $fixtures->user('directoryadmin' . generateRandomTestID(12), 3);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $admin_headers = $server->signInFixtureUser($admin);
    $manager_headers = $server->signInFixtureUser($manager);
    $path = '/pages/team/team_user.php';
    $document = new DOMDocument();
    foreach (
        [
        [$admin_headers, ['find' => $id], [$member, $manager, $other]],
        [$admin_headers, ['group' => $child], [$member]],
        [$manager_headers, ['find' => $id], [$member, $manager]],
        [$manager_headers, ['group' => $outside], []],
        ] as [$headers, $query, $expected]
    ) {
        $page = $server->request($path . '?' . http_build_query($query), headers: $headers);
        expect($page['status'])->toBe(200);
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->query('//select[@name="group"]')->length)->toBeGreaterThan(0)
            ->and($xpath->query('//input[@name="find"]')->length)->toBeGreaterThan(0);
        $refs = [];
        foreach ($xpath->query('//td/div[@class="ListTitle"]/a[contains(@href,"team_user_edit.php?")]') as $link) {
            parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $params);
            $refs[] = (int) $params['ref'];
        }
        expect($refs)->toEqualCanonicalizing($expected);
    }
    $edit = '/pages/team/team_user_edit.php?ref=';
    $allowed = $server->request($edit . $member, headers: $manager_headers);
    $document->loadHTML($allowed['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->evaluate('string(//input[@name="username"]/@value)'))->toBe('staff' . $id);
    $denied = $server->request($edit . $other, headers: $manager_headers);
    expect($denied['status'])->toBe(403)->and($denied['body'])->toContain(escape($GLOBALS['lang']['error-permissiondenied']));
});

it('limits group and login-as controls on the delegated user edit form', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $privileged = $fixtures->group('Privileged ' . $id, 's,t,u,a');
    $ordinary = $fixtures->group('Ordinary ' . $id, 's');
    $manager = $fixtures->user('manager' . $id, $fixtures->group('Delegated ' . $id, 's,t,u'));
    $administrator = $fixtures->user('admin' . $id, $privileged);
    $member = $fixtures->user('staff' . $id, $ordinary);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'password_expiry' => 0]);
    $headers = $server->signInFixtureUser($manager);
    $server->signInFixtureUser($administrator);
    $server->signInFixtureUser($member);
    $edit = '/pages/team/team_user_edit.php?ref=';
    $document = new DOMDocument();
    foreach ([$member, $administrator] as $target) {
        $page = $server->request($edit . $target, headers: $headers);
        expect($page['status'])->toBe(200);
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->query('//input[@name="username"]')->length)->toBe(1)
            ->and($xpath->query('//select[@name="usergroup"]')->length)->toBe((int) ($target === $member))
            ->and($xpath->query('//a[contains(@href,"loginas=true")]')->length)->toBe((int) ($target === $member));
        if ($target === $member) {
            expect($xpath->query("//select[@name='usergroup']/option[@value='{$privileged}']")->length)->toBe(0)
                ->and($xpath->query("//select[@name='usergroup']/option[@value='{$ordinary}' and @selected]")->length)->toBe(1);
        } else {
            expect($xpath->evaluate('string(//input[@name="usergroup"]/@value)'))->toBe((string) $privileged);
        }
    }
    $denied = $server->request($edit . $administrator . '&loginas=true', headers: $headers);
    expect(trim($denied['body']))->toBe('permission denied')
        ->and($denied['cookies'])->not->toHaveKey('user_impersonation');
});

it('enforces delegated destination groups on creation and changes in the API and editor', function () use (
    &$fixtures,
): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/api_functions.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/ajax_functions.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/api_bindings.php';
    $original = $_SERVER;
    $fixtures->onCleanup(static function () use ($original): void {
        $_SERVER = $original;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $id = generateRandomTestID(10);
    $manager = $fixtures->group('Manager ' . $id, 's,g,t,u,U');
    $child = $fixtures->group('Child ' . $id, 's,g');
    $outside = $fixtures->group('Outside ' . $id, 's,g,t,u');
    $parent = $fixtures->group('Administrator ' . $id, 's,g,a');
    $inherited = $fixtures->group('Inherited ' . $id, 's,g');
    ps_query('UPDATE usergroup SET parent = ? WHERE ref = ?', ['i', $manager, 'i', $child]);
    ps_query("UPDATE usergroup SET parent = ?, inherit_flags = 'permissions' WHERE ref = ?", [
        'i', $parent, 'i', $inherited,
    ]);
    $actor = $fixtures->user('delegate_' . $id, $manager);
    $user = $fixtures->user('managed_' . $id, $child);
    expect(save_user($user, ['fullname' => 'Managed user']))->toBeTrue();
    unset($GLOBALS['udata_cache'][$user], $GLOBALS['can_set_admin_usergroup_perms_array']);
    $GLOBALS['usergroup_approval_mappings'] = [$manager => [$inherited]];
    setup_user(get_user($actor));
    $group = static fn () => (int) ps_value('SELECT usergroup AS value FROM user WHERE ref = ?', ['i', $user], 0);
    expect(checkperm_user_edit($user))->toBeTrue()
        ->and(can_assign_usergroup($manager))->toBeTrue()
        ->and(can_assign_usergroup($child))->toBeTrue()
        ->and(can_assign_usergroup($inherited))->toBeFalse();
    foreach ([$outside, $inherited, 99999999] as $blocked) {
        expect(api_new_user('blocked_' . $id, $blocked)['status'])->toBe('fail')
            ->and(api_save_user($user, json_encode(['usergroup' => $blocked]))['status'])->toBe('fail')
            ->and($group())->toBe($child);
    }
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $headers = $server->signInFixtureUser($actor);
    $path = '/pages/team/team_user_edit.php?ref=' . $user;
    $page = $server->request($path, headers: $headers);
    $form = LocalTestServer::hiddenFields($page['body'], '//form[contains(@action, "team_user_edit.php")]');
    expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $response = $server->request($path, [
        'usergroup' => $outside, 'username' => 'managed_' . $id, 'password' => $GLOBALS['lang']['hidden'],
    ] + $form, $headers);
    expect($response['body'])->toContain(escape($GLOBALS['lang']['error-permissiondenied']))
        ->and($group())->toBe($child)
        ->and(api_save_user($user, json_encode(['usergroup' => $manager])))->toMatchArray(['status' => 'success'])
        ->and($group())->toBe($manager);
    $created = api_new_user('allowed_' . $id, $child);
    expect($created['status'])->toBe('success');
    $fixtures->trackUser($created['data']['ref']);
});

it('limits account unlocks and revokes reset links and sessions for suggested passwords', function () use (
    &$fixtures
): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/api_bindings.php';
    $suffix = generateRandomTestID(10);
    $manager = $fixtures->group('Unlock manager ' . $suffix, 't,u,U');
    $allowed = $fixtures->user('unlock_' . $suffix, $manager);
    $other = $fixtures->user('locked_' . $suffix);
    ps_query(
        'UPDATE user SET login_tries = 5, password_reset_hash = ?, session = ? WHERE ref IN (?, ?)',
        ['s', generateSecureKey(32), 's', generateSecureKey(32), 'i', $allowed, 'i', $other]
    );
    unset($GLOBALS['udata_cache'][$allowed], $GLOBALS['udata_cache'][$other]);
    $GLOBALS['userpermissions'] = ['t', 'u', 'U'];
    $GLOBALS['usergroup'] = $manager;
    expect(unlock_user_account($other))->toBeFalse()
        ->and(unlock_user_account($allowed))->toBeTrue()
        ->and((int) get_user($allowed)['login_tries'])->toBe(0)
        ->and((int) ps_value('SELECT login_tries AS value FROM user WHERE ref = ?', ['i', $other], -1))->toBe(5);
    expect(save_user($allowed, ['suggest' => 'yes', 'fullname' => 'Managed account']))->toBeTrue();
    $saved = get_user($allowed);
    $data = new ReflectionParameter('api_save_user', 'data');
    expect(password_get_info($saved['password'])['algoName'])->not->toBe('unknown')
        ->and($saved['session'] === null)->toBeTrue()
        ->and($saved['password_reset_hash'] === null)->toBeTrue()
        ->and($data->getAttributes(SensitiveParameter::class))->not->toBeEmpty();
});
