<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

beforeEach(function (): void {
    $this->fixtures = new IntegrationFixtures([
        'baseurl', 'rs_test_mail_outbox', 'user_email', 'registration_group_select',
        'user_account_auto_creation_usergroup',
        'auto_approve_accounts', 'auto_approve_domains', 'customContents', 'email_notify_usergroups',
        'notification_users_cache',
        'password_brute_force_delay', 'usergroup', 'userref', 'username',
    ]);
    $this->outbox = tempnam(sys_get_temp_dir(), 'rs-mail-');
    expect($this->outbox)->not->toBeFalse();
    $this->fixtures->onCleanup(fn () => unlink($this->outbox));
    $GLOBALS['rs_test_mail_outbox'] = $this->outbox;
    $this->server = new LocalTestServer();
    $this->fixtures->onCleanup($this->server->close(...));
    $GLOBALS['baseurl'] = $this->server->url;
    $GLOBALS['password_brute_force_delay'] = 0;
    $this->server->configure([
        'baseurl' => $this->server->url, 'allow_password_reset' => true, 'password_brute_force_delay' => 0,
        'rs_test_mail_outbox' => $this->outbox, 'anonymous_login' => null, 'terms_login' => false,
    ]);
    $this->id = generateRandomTestID(12);
    $this->email = 'account' . $this->id . '@example.invalid';
});

afterEach(function (): void {
    $this->fixtures->cleanUp();
});

/**
 * Read a single message for a fixture recipient from its private test outbox.
 *
 * @param string $outbox Path allocated for this test.
 * @param string $recipient Expected recipient.
 * @return array Mailable content as submitted to the delivery function.
 */
$mail = static function (string $outbox, string $recipient): array {
    $messages = [];
    foreach (file($outbox, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        if ($record['email'] === $recipient) {
            $messages[] = $record;
        }
    }
    expect(count($messages))->toBe(1, "Expected one fixture email for {$recipient}");
    return $messages[0];
};

it('sends a working reset link from the login page or administrator account editor', function (
    bool $admin
) use ($mail): void {
    $username = 'recover' . $this->id;
    $user = $this->fixtures->user($username);
    expect(save_user($user, ['approved' => 1, 'email' => $this->email, 'fullname' => 'Recover account']))->toBeTrue();
    $this->server->signInFixtureUser($user);
    unset($GLOBALS['udata_cache'][$user]);
    $guest = $this->server->sessionHeaders('');
    if ($admin) {
        expect(save_user($user, ['emailresetlink' => 'yes', 'email' => $this->email, 'approved' => 1]))->toBeTrue();
    } else {
        $login = $this->server->request('/login.php', headers: $guest);
        expect($login['body'])->toContain('pages/user_password.php');
        $path = '/pages/user_password.php';
        $page = $this->server->request($path, headers: $guest);
        $form = LocalTestServer::hiddenFields($page['body'], '//form[contains(@action,"user_password.php")]');
        $reply = $this->server->request($path, $form + ['save' => 'yes', 'email' => $this->email], $guest);
        expect($reply['status'])->toBe(302);
    }
    $record = $mail($this->outbox, $this->email);
    $url = $record['templatevars']['url'];
    expect($record['message'])->toContain($username, $GLOBALS['lang']['passwordresetemail'], $url)
        ->and($url)->toStartWith($this->server->url . '/?rp=' . $user);
    $landing = $this->server->request(substr($url, strlen($this->server->url)), headers: $guest);
    expect($landing['headers']['location'])->toContain('/pages/user/user_change_password.php?rp=');
    $path = '/pages/user/user_change_password.php?' . parse_url($url, PHP_URL_QUERY);
    $reset = $this->server->request($path, headers: $guest);
    expect($reset['body'])->toContain('id="resetkey"');
})->with(['forgotten password' => [false], 'admin reset' => [true]]);

it('uses the auto-approval welcome email to choose a first password and log in', function () use ($mail): void {
    $group = $this->fixtures->group('Signup ' . $this->id, 's,g');
    $GLOBALS['user_account_auto_creation_usergroup'] = $group;
    $GLOBALS['registration_group_select'] = false;
    $GLOBALS['auto_approve_accounts'] = true;
    $GLOBALS['auto_approve_domains'] = [];
    $GLOBALS['customContents'] = '';
    $GLOBALS['user_email'] = $this->email;
    $_POST = ['name' => 'Signup ' . $this->id];
    expect(auto_create_user_account())->toBeTrue();
    $user = (int) ps_value('SELECT ref AS value FROM user WHERE email = ?', ['s', $this->email], 0);
    expect($user)->toBeGreaterThan(0);
    $this->fixtures->trackUser($user);
    unset($GLOBALS['udata_cache'][$user]);
    $account = get_user($user);
    expect((int) $account['approved'])->toBe(1)->and((int) $account['usergroup'])->toBe($group);
    $record = $mail($this->outbox, $this->email);
    $url = $record['templatevars']['url'];
    expect($record['message'])->toContain($account['username'], $GLOBALS['lang']['passwordnewemail'], $url)
        ->and($url)->toStartWith($this->server->url . '/?rp=' . $user);
    $guest = $this->server->sessionHeaders('');
    $path = '/pages/user/user_change_password.php';
    $reset = $this->server->request($path . '?' . parse_url($url, PHP_URL_QUERY), headers: $guest);
    $form = LocalTestServer::hiddenFields($reset['body'], '//form[.//input[@id="resetkey"]]');
    expect($form)->toHaveKey('rp');
    $password = 'Choose123!' . $this->id;
    $this->server->request($path, $form + ['password' => $password, 'password2' => $password, 'save' => 'yes'], $guest);
    $login = $this->server->request('/login.php', headers: $guest);
    $signin = LocalTestServer::hiddenFields($login['body'], '//form[@id="loginform"]');
    $credentials = ['username' => $account['username'], 'password' => $password];
    $this->server->request('/login.php', $signin + $credentials, $guest);
    unset($GLOBALS['udata_cache'][$user]);
    $account = get_user($user);
    expect($account['password_reset_hash'])->toBeNull()->and($account['session'])->not->toBeEmpty()
        ->and(rs_password_verify($password, $account['password'], ['username' => $account['username']]))->toBeTrue();
});

it('emails an internal share and grants access only to the selected assets', function (
    bool $collection_share,
    bool $grant
) use ($mail): void {
    $name = 'recipient' . $this->id;
    $group = $this->fixtures->group('Internal readers ' . $this->id, 's,g,f*');
    $reader = $this->fixtures->user($name, $group);
    expect(save_user($reader, ['approved' => 1, 'fullname' => 'Internal recipient', 'email' => $this->email]))
        ->toBeTrue()
        ->and(set_config_option($reader, 'email_user_notifications', true))->toBeTrue();
    unset($GLOBALS['udata_cache'][$reader]);
    $resource = $this->fixtures->resource(1, 0);
    $control = $this->fixtures->resource(1, 0);
    foreach ([$resource, $control] as $ref) {
        expect(put_resource_data($ref, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
        get_resource_data($ref, false);
    }
    $message = 'Please review this asset ' . $this->id;
    if ($collection_share) {
        $collection = $this->fixtures->collection($GLOBALS['userref'], 'Internal selection ' . $this->id);
        expect(add_resource_to_collection($resource, $collection))->toBeTrue();
        $result = email_collection(
            (string) $collection,
            'Selection',
            'Editor',
            $name,
            $message,
            0,
            add_internal_access: $grant
        );
        $link = $this->server->url . '/?c=' . $collection;
    } else {
        $result = email_resource(
            $resource,
            'Selected asset',
            'Editor',
            $name,
            $message,
            open_internal_access: $grant,
            useraccess: 0
        );
        $link = $this->server->url . '/?r=' . $resource;
    }
    expect($result)->toBe('');
    $record = $mail($this->outbox, $this->email);
    expect($record['message'])->toContain($message, $link)->not->toContain('&k=');
    $headers = $this->server->signInFixtureUser($reader);
    $redirect = $this->server->request(substr($link, strlen($this->server->url)), headers: $headers);
    expect($redirect['status'])->toBe(302)
        ->and($redirect['headers']['location'])->toContain($collection_share ? 'search.php' : 'view.php');
    $sender = get_user($GLOBALS['userref']);
    try {
        setup_user(get_user($reader));
        $GLOBALS['resource_access_cache'] = [];
        expect(get_resource_access($resource))->toBe($grant ? RESOURCE_ACCESS_FULL : RESOURCE_ACCESS_RESTRICTED)
            ->and(get_resource_access($control))->toBe(RESOURCE_ACCESS_RESTRICTED);
    } finally {
        setup_user($sender);
        $GLOBALS['resource_access_cache'] = [];
    }
})->with([
    'resource link' => [false, false], 'collection link' => [true, false],
    'resource with open access' => [false, true], 'collection with open access' => [true, true],
]);

it('emails a pending account request to its approver and confirms receipt', function (
    bool $also_message
) use ($mail): void {
    /**
     * @var object{
     *     fixtures: IntegrationFixtures, outbox: string, server: LocalTestServer, id: string, email: string
     * } $this
     */
    $group = $this->fixtures->group('Requesters ' . $this->id, 's,g');
    $managers = $this->fixtures->group('Approvers ' . $this->id, 's,g,t,u,a');
    $manager = $this->fixtures->user('approve' . $this->id, $managers);
    $manager_email = 'manager' . $this->id . '@example.invalid';
    expect(save_user($manager, ['fullname' => 'Account approver', 'approved' => 1, 'email' => $manager_email]))
        ->toBeTrue()
        ->and(set_config_option($manager, 'actions_account_requests', false))->toBeTrue()
        ->and(set_config_option($manager, 'user_pref_user_management_notifications', true))->toBeTrue()
        ->and(set_config_option($manager, 'email_user_notifications', !$also_message))->toBeTrue()
        ->and(set_config_option($manager, 'email_and_user_notifications', $also_message))->toBeTrue();
    $this->fixtures->onCleanup(static function () use ($manager): void {
        $settings = [
            'actions_account_requests', 'user_pref_user_management_notifications',
            'email_user_notifications', 'email_and_user_notifications',
        ];
        foreach ($settings as $setting) {
            remove_config_option($manager, $setting);
        }
        foreach (ps_array('SELECT message AS value FROM user_message WHERE user = ?', ['i', $manager]) as $message) {
            message_remove($message);
        }
    });
    unset($GLOBALS['udata_cache'][$manager]);
    $GLOBALS['email_notify_usergroups'] = [$managers];
    $GLOBALS['notification_users_cache'] = [];
    $GLOBALS['user_account_auto_creation_usergroup'] = $group;
    $GLOBALS['registration_group_select'] = false;
    $GLOBALS['auto_approve_accounts'] = false;
    $GLOBALS['auto_approve_domains'] = [];
    $GLOBALS['customContents'] = '';
    $GLOBALS['user_email'] = $this->email;
    $name = 'Library applicant ' . $this->id;
    $comment = 'Catalogue access for ' . $this->id;
    $_POST = ['name' => $name, 'userrequestcomment' => $comment];
    expect(auto_create_user_account())->toBeTrue();
    $ref = (int) ps_value('SELECT ref AS value FROM user WHERE email = ?', ['s', $this->email], 0);
    expect($ref)->toBeGreaterThan(0);
    $this->fixtures->trackUser($ref);
    expect((int) get_user($ref)['approved'])->toBe(0)
        ->and($mail($this->outbox, $manager_email)['message'])
        ->toContain($name, $this->email, $comment, '?u=' . $ref)
        ->and($mail($this->outbox, $this->email)['message'])
        ->toBe($GLOBALS['lang']['account_request_confirmation_email_to_requester']);

    $inbox = [];
    expect(message_get($inbox, $manager))->toBe($also_message);
    if ($also_message) {
        expect($inbox)->toHaveCount(1)
            ->and($inbox[0]['message'])->toContain($name, $comment, $this->email)
            ->and($inbox[0]['url'])->toEndWith('?u=' . $ref);
    }
})->with(['email only' => false, 'email and inbox notification' => true]);

it('delivers internal share emails and access grants only to eligible recipient groups', function (bool $collection_share): void {
    $groups = [];
    $names = [];
    $users = [];
    foreach (['own', 'parent', 'child', 'outside'] as $role) {
        $group_name = $role . $this->id;
        $groups[$role] = $this->fixtures->group($group_name, $role === 'own' ? 's,g,f*,e0,v,E' : 's,g');
        $names[$role] = 'member' . $group_name;
        $users[$role] = $this->fixtures->user($names[$role], $groups[$role]);
        expect(save_user($users[$role], [
            'approved' => 1, 'fullname' => $role, 'email' => $names[$role] . '@example.invalid',
        ]))->toBeTrue();
        $recipient = $users[$role];
        expect(set_config_option($recipient, 'email_user_notifications', true))->toBeTrue();
        $this->fixtures->onCleanup(static fn () => remove_config_option($recipient, 'email_user_notifications'));
    }
    expect(save_usergroup($groups['own'], ['parent' => $groups['parent']]))->toBeTrue()
        ->and(save_usergroup($groups['child'], ['parent' => $groups['own']]))->toBeTrue();
    $sender = $this->fixtures->user('sender' . $this->id, $groups['own']);
    $headers = $this->server->signInFixtureUser($sender);
    $this->server->configure([
        'baseurl' => $this->server->url, 'rs_test_mail_outbox' => $this->outbox,
        'allow_share' => true, 'session_autologout' => false,
    ]);
    $resource = $this->fixtures->resource(1, 0);
    $path = '/pages/resource_email.php?ref=' . $resource;
    $form_id = 'resourceform';
    if ($collection_share) {
        $collection = $this->fixtures->collection($sender, 'Share selection ' . $this->id);
        expect(add_resource_to_collection($resource, $collection, true))->toBeTrue();
        $path = '/pages/collection_email.php?ref=' . $collection;
        $form_id = 'collectionform';
    }
    $page = $this->server->request($path, headers: $headers);
    $fields = LocalTestServer::hiddenFields($page['body'], "//form[@id='{$form_id}']");
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier'])
        ->and($page['body'])->toContain('name="grant_internal_access"');
    $recipients = [$names['own'], $names['parent'], $names['outside']];
    foreach (['child', 'outside'] as $role) {
        $recipients[] = $GLOBALS['lang']['groupsmart'] . ': ' . $role . $this->id;
    }
    $reason = 'Review this selection ' . $this->id;
    $sent = $this->server->request($path, $fields + [
        'access' => RESOURCE_ACCESS_FULL,
        'save' => 'yes', 'users' => implode(',', $recipients), 'message' => $reason, 'grant_internal_access' => 'on',
    ], $headers);
    if ($collection_share) {
        expect($sent['body'])->toContain(escape($GLOBALS['lang']['email_error_user_list_some_skipped']));
        $members = ps_array('SELECT user AS value FROM user_collection WHERE collection = ?', ['i', $collection]);
        expect(array_map('intval', $members))->toEqualCanonicalizing([$users['own'], $users['parent'], $users['child']]);
    } else {
        expect($sent['status'])->toBe(302);
    }
    $addresses = [];
    foreach (file($this->outbox, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $letter = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        if (str_contains($letter['message'], $reason)) {
            $addresses[] = $letter['email'];
        }
    }
    $expected = array_map(static fn (string $name): string => $name . '@example.invalid', [
        $names['own'], $names['parent'], $names['child'],
    ]);
    expect($addresses)->toEqualCanonicalizing($expected);
    $grants = ps_query('SELECT user, usergroup FROM resource_custom_access WHERE resource = ?', ['i', $resource]);
    $individuals = array_values(array_map('intval', array_filter(array_column($grants, 'user'))));
    $granted_groups = array_values(array_map('intval', array_filter(array_column($grants, 'usergroup'))));
    expect($individuals)->toEqualCanonicalizing($collection_share
        ? [$users['own'], $users['parent'], $users['child']]
        : [$users['own'], $users['parent']])
        ->and($granted_groups)->toEqualCanonicalizing($collection_share ? [] : [$groups['child']]);
})->with(['resource email' => [false], 'collection email' => [true]]);

it('does not let a viewer grant internal resource access through a forged share form', function (): void {
    $viewer_group = $this->fixtures->group('View sharers ' . $this->id, 's,g,f*,v');
    $recipient_group = $this->fixtures->group('Restricted recipients ' . $this->id, 's,g,f*,X1');
    $viewer = $this->fixtures->user('viewer' . $this->id, $viewer_group);
    $recipient_name = 'recipient' . $this->id;
    $recipient = $this->fixtures->user($recipient_name, $recipient_group);
    expect(save_user($recipient, [
        'approved' => 1,
        'fullname' => 'Restricted recipient',
        'email' => $this->email,
    ]))->toBeTrue();
    $resource = $this->fixtures->resource(1, 0);
    $headers = $this->server->signInFixtureUser($viewer);
    $this->server->configure([
        'baseurl' => $this->server->url,
        'rs_test_mail_outbox' => $this->outbox,
        'allow_share' => true,
        'session_autologout' => false,
    ]);
    $path = '/pages/resource_email.php?ref=' . $resource;
    $page = $this->server->request($path, headers: $headers);
    $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="resourceform"]');
    expect($page['body'])->not->toContain('name="grant_internal_access"')
        ->and($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);

    $reply = $this->server->request($path, $form + [
        'save' => 'yes',
        'users' => $recipient_name,
        'grant_internal_access' => 'on',
    ], $headers);
    expect($reply['status'])->not->toBe(302);
    expect(ps_value(
        'SELECT COUNT(*) AS value FROM resource_custom_access WHERE resource = ? AND user = ?',
        ['i', $resource, 'i', $recipient],
        0
    ))->toBe(0);
});
