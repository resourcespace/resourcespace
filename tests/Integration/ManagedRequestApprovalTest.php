<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['userpermissions', 'owner_field', 'owner_field_mappings']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('changes request status and access only for authorised managers', function () use (&$fixtures): void {
    include_once dirname(__DIR__, 2) . '/include/request_functions.php';
    $user = $fixtures->user('requester_' . generateRandomTestID(6));
    $resource = $fixtures->resource(1, 0);
    $collection = $fixtures->collection($user, 'Request fixture');
    add_resource_to_collection($resource, $collection, true);
    ps_query('INSERT INTO request (user,collection,created,status,request_mode) VALUES (?,?,NOW(),0,1)', ['i', $user, 'i', $collection]);
    $request = sql_insert_id();
    $fixtures->onCleanup(static function () use ($request): void {
        ps_query('DELETE FROM request WHERE ref = ?', ['i', $request]);
    });
    expect(get_request($request)['status'] == 0)->toBeTrue('Pending request fixture missing');
    $_GET = [];
    $_POST = ['status' => '1', 'expires' => '2099-12-31', 'assigned_to' => '0', 'reasonapproved' => 'Approved for testing'];
    $GLOBALS['userpermissions'] = array_unique(array_merge($GLOBALS['userpermissions'], ['R', 'Ra']));
    expect(save_request($request))->toBeTrue('Request approval failed');
    $row = get_request($request);
    expect($row['status'] == 1 && $row['reasonapproved'] === 'Approved for testing')->toBeTrue('Approval status/reason not persisted');
    $access = ps_query('SELECT * FROM resource_custom_access WHERE resource = ? AND user = ?', ['i', $resource, 'i', $user]);
    expect(count($access) === 1 && $access[0]['access'] == 0)->toBeTrue('Approval did not grant access');
    save_request($request);
    expect(ps_value('SELECT COUNT(*) value FROM resource_custom_access WHERE resource = ? AND user = ?', ['i', $resource, 'i', $user], 0) == 1)->toBeTrue('Repeated approval duplicated grant');
    $_POST = ['status' => '2', 'expires' => '', 'assigned_to' => '0', 'reason' => 'Declined for testing'];
    expect(save_request($request))->toBeTrue('Request rejection failed');
    expect(get_request($request)['status'] == 2 && get_request($request)['reason'] === 'Declined for testing')->toBeTrue('Rejection not persisted');
    expect(ps_value('SELECT COUNT(*) value FROM resource_custom_access WHERE resource = ? AND user = ?', ['i', $resource, 'i', $user], -1) == 0)->toBeTrue('Rejection retained access grant');
});

it('renders requester, comment and warning values as text in a managed request', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $manager = $fixtures->user(
        'requestviewer' . $id,
        $fixtures->group('Request viewers ' . $id, 's,g,R,Ra')
    );
    $requester = $fixtures->user('requestauthor' . $id);
    $fullname = 'Requester <svg id="rs-requester-breakout">';
    expect(save_user($requester, ['fullname' => $fullname, 'approved' => 1]))->toBeTrue();
    $collection = $fixtures->collection($requester, 'Request values ' . $id);
    $resource = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $field = $fixtures->field('Request warning ' . $id, 0, FIELD_TYPE_DROP_DOWN_LIST);
    $warning = 'Warning <svg id="rs-warning-breakout">';
    $node = set_node(null, $field, $warning, null, 10);
    add_resource_nodes($resource, [$node]);
    $comment = "Please review<br onmouseover=\"window.rsRequestProbe=1\">\nNext line";
    ps_query(
        'INSERT INTO request (user, collection, created, status, request_mode, comments, assigned_to)
         VALUES (?, ?, NOW(), 0, 1, ?, ?)',
        ['i', $requester, 'i', $collection, 's', $comment, 'i', $manager]
    );
    $request = sql_insert_id();
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM request WHERE ref = ?', ['i', $request]));

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url,
        'session_autologout' => false,
        'warn_field_request_approval' => $field,
    ]);
    $headers = $server->signInFixtureUser($manager);
    $response = $server->request('/pages/team/team_request_edit.php?ref=' . $request, headers: $headers);
    expect($response['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    foreach (['rs-requester-breakout', 'rs-warning-breakout'] as $marker) {
        expect($xpath->query('//*[@id="' . $marker . '"]'))->toHaveCount(0);
    }
    expect($xpath->query('//br[@onmouseover]'))->toHaveCount(0)
        ->and($response['body'])->toContain(escape($fullname), escape($warning), 'Next line');
});

it('validates the request owner field and discards malformed routing rules', function () use (&$fixtures): void {
    require_once dirname(__DIR__, 2) . '/include/request_functions.php';
    $field = $fixtures->field('Request owner configuration', 0, FIELD_TYPE_DROP_DOWN_LIST);
    $text = $fixtures->field('Unsupported request owner field');
    $node = set_node(null, $field, 'Mapped owner', null, 10);
    $invalid = ['not a node' => 3, $node => 'not a group', $node + 1 => [], $node + 2 => false, $node + 3 => null];
    foreach ([
        [$field, [$node => 3], true],
        ['invalid field', [$node => 3], false],
        [$text, [$node => 3], false],
        [$field, $invalid, false],
        ['invalid field', $invalid, false],
    ] as [$selected, $mapping, $expected]) {
        $GLOBALS['owner_field'] = $selected;
        $GLOBALS['owner_field_mappings'] = $mapping;
        expect(can_use_owner_field())->toBe($expected);
        if ($mapping === $invalid) {
            expect($GLOBALS['owner_field_mappings'])->toBeEmpty();
        }
    }
});

it('routes managed request notifications to eligible owners of the requested resources', function () use (&$fixtures): void {
    require_once dirname(__DIR__, 2) . '/include/request_functions.php';
    $id = generateRandomTestID(12);
    $field = $fixtures->field('Request routing field', 0, FIELD_TYPE_DROP_DOWN_LIST);
    $group_a = $fixtures->group('Owner A ' . $id, 's');
    $group_b = $fixtures->group('Owner B ' . $id, 's');
    $user_a = $fixtures->user('requestownera' . $id, $group_a);
    $user_b = $fixtures->user('requestownerb' . $id, $group_b);
    $unrelated = $fixtures->user('requestownerother' . $id);
    $fixtures->user('nonrecipient' . $id, $group_a);
    $candidates = [
        ['ref' => $user_a, 'email' => 'owner-a@example.invalid'],
        ['ref' => $user_b, 'email' => 'owner-b@example.invalid'],
        ['ref' => $unrelated, 'email' => 'unrelated@example.invalid'],
    ];
    $recipients = array_column($candidates, 'email', 'ref');

    $node_a = set_node(null, $field, 'Ownership A', null, 10);
    $node_b = set_node(null, $field, 'Ownership B', null, 20);
    $unmapped = set_node(null, $field, 'Unmapped', null, 30);
    $GLOBALS['owner_field'] = $field;
    $GLOBALS['owner_field_mappings'] = [$node_a => $group_a, $node_b => $group_b];

    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    $third = $fixtures->resource(1, 0);
    $fourth = $fixtures->resource(1, 0);
    foreach ([$first => $node_a, $second => $node_b, $third => $unmapped] as $ref => $node) {
        add_resource_nodes($ref, [$node]);
    }

    expect(get_notification_users_by_owner_field($candidates, [$first, $fourth]))
        ->toBe([$user_a => $recipients[$user_a]]);
    expect(get_notification_users_by_owner_field($candidates, [$first, $second, $fourth]))
        ->toEqual(array_intersect_key($recipients, [$user_a => true, $user_b => true]));
    expect(get_notification_users_by_owner_field($candidates, [$third, $fourth]))->toBeEmpty()
        ->and(get_notification_users_by_owner_field($candidates, [$fourth]))->toBe($recipients)
        ->and(get_notification_users_by_owner_field($candidates, []))->toBeEmpty()
        ->and(get_notification_users_by_owner_field([], [$first, $second, $third]))->toBeEmpty();

    $GLOBALS['owner_field'] = 0;
    expect(get_notification_users_by_owner_field($candidates, [$first, $second, $third]))->toBe($recipients);
});

it('assigns a request through its edit form and links to the resource request log', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/request_functions.php';
    $id = generateRandomTestID(12);
    $manager = $fixtures->user('requestmanager' . $id, $fixtures->group('Managers ' . $id, 's,g,R,Ra,Rb,t,f*'));
    $recipient = $fixtures->user('assignee' . $id, $fixtures->group('Assignees ' . $id, 's,g,R,Rb'));
    $user = $fixtures->user('borrower' . $id, 6);
    $resource = $fixtures->resource(1, 0);
    expect(put_resource_data($resource, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
    $fixtures->onCleanup(static function () use ($user, $manager, $recipient): void {
        $messages = ps_array('SELECT DISTINCT message AS value FROM user_message WHERE user IN (?, ?, ?)', [
            'i', $user, 'i', $manager, 'i', $recipient,
        ]);
        foreach ($messages as $message) {
            message_remove($message);
        }
        foreach (['actions_resource_requests', 'user_pref_resource_access_notifications'] as $preference) {
            remove_config_option($manager, $preference);
        }
    });
    expect(set_config_option($manager, 'actions_resource_requests', true))->toBeTrue()
        ->and(set_config_option($manager, 'user_pref_resource_access_notifications', true))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $settings = [
        'baseurl' => $server->url, 'session_autologout' => false, 'actions_on' => true,
        'manage_request_admin' => [1 => $manager], 'user_pref_resource_access_notifications' => false,
        'email_user_notifications' => false,
    ];
    $server->configure($settings + ['display_request_log_link' => true]);
    $headers = $server->signInFixtureUser($manager);
    $server->signInFixtureUser($recipient);
    $borrower = $server->signInFixtureUser($user);
    $path = '/pages/resource_request.php';
    $page = $server->request($path . '?ref=' . $resource, headers: $borrower);
    $form = LocalTestServer::hiddenFields($page['body'], '//form[.//textarea[@name="request"]]');
    expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $reason = 'Editorial use ' . $id;
    $submitted = $server->request($path, $form + ['request' => $reason], $borrower);
    $request = (int) ps_value('SELECT ref AS value FROM request WHERE user = ?', ['i', $user], 0);
    expect($request)->toBeGreaterThan(0);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM request WHERE ref = ?', ['i', $request]));
    $row = get_request($request);
    $collection = $fixtures->trackCollection((int) $row['collection']);
    expect($submitted['status'])->toBe(200)->and($submitted['body'])->toContain('done.php?text=resource_request')
        ->and((int) $row['assigned_to'])->toBe($manager)
        ->and((int) $row['status'])->toBe(0)
        ->and(get_collection_resources($collection))->toEqual([$resource]);

    $notifications = ps_query(
        'SELECT um.user, m.message, m.url FROM message m JOIN user_message um ON um.message = m.ref
          WHERE m.related_activity = ? AND m.related_ref = ?',
        ['i', MANAGED_REQUEST, 'i', $request]
    );
    expect($notifications)->toHaveCount(1)
        ->and((int) $notifications[0]['user'])->toBe($manager)
        ->and($notifications[0]['message'])->toContain($reason)
        ->and($notifications[0]['url'])->toEndWith('/?q=' . $request);

    $actions = $server->request('/pages/user/user_actions.php?actiontype=resourcerequest', headers: $headers);
    $document = new DOMDocument();
    $document->loadHTML($actions['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $link = "//tr/td/a[contains(@href,'team_request_edit.php?')"
        . " and contains(concat('&',substring-after(@href,'?'),'&'),'&ref={$request}&')]";
    $path = (new DOMXPath($document))->evaluate('string(' . $link . '/@href)');
    expect($actions['status'])->toBe(200)->and($path)->not->toBeEmpty();
    $page = $server->request($path, headers: $headers);
    $form = LocalTestServer::hiddenFields($page['body'], '//form[input[@name="submitted"]]');
    expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier'])
        ->and($page['body'])->toContain("ChangeCollection({$collection},'');", 'assignee' . $id);
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $select = (new DOMXPath($document))->evaluate('string(//a[starts-with(@onclick,"ChangeCollection(")]/@onclick)');
    expect(preg_match('/^ChangeCollection\\((\\d+),/', $select, $match))->toBe(1);
    $bar = $server->request('/pages/collections.php?collection=' . $match[1] . '&thumbs=show', headers: $headers);
    $document->loadHTML($bar['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $cards = (new DOMXPath($document))->query('//*[@class="collection-bar-resource-card" and starts-with(@id,"ResourceShell")]');
    expect($bar['status'])->toBe(200)->and($cards->length)->toBe(1)
        ->and($cards->item(0)->getAttribute('id'))->toBe('ResourceShell' . $resource)
        ->and((int) ps_value('SELECT current_collection AS value FROM user WHERE ref = ?', ['i', $manager], 0))
        ->toBe($collection);
    $server->request($path, $form + ['assigned_to' => $recipient, 'status' => 0, 'expires' => ''], $headers);
    expect((int) get_request($request)['assigned_to'])->toBe($recipient);
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $expiry = (new DOMXPath($document))->evaluate('string(//select[@name="expires"]/option[@value!=""][1]/@value)');
    expect($expiry)->toMatch('/^\d{4}-\d{2}-\d{2}$/')
        ->and(get_custom_access_user($resource, $user))->toBeFalse();
    $decision = $form + ['assigned_to' => $recipient, 'status' => 1, 'expires' => $expiry, 'reasonapproved' => $reason];
    $approved = $server->request($path, $decision, $headers);
    expect($approved['status'])->toBe(302)
        ->and((int) get_request($request)['status'])->toBe(1)
        ->and(get_request($request)['reasonapproved'])->toBe($reason)
        ->and(get_request($request)['expires'])->toStartWith($expiry)
        ->and((string) get_custom_access_user($resource, $user))->toBe((string) RESOURCE_ACCESS_FULL);
    $grant_params = ['i', $resource, 'i', $user];
    expect(ps_value('SELECT DATE(user_expires) AS value FROM resource_custom_access WHERE resource = ? AND user = ?', $grant_params, ''))
        ->toBe($expiry);

    // Advance this grant past expiry without changing the database clock.
    ps_query(
        'UPDATE resource_custom_access SET user_expires = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE resource = ? AND user = ?',
        $grant_params
    );
    expect(get_custom_access_user($resource, $user))->toBeFalse();
    $decision = $form + ['assigned_to' => $recipient, 'status' => 2, 'expires' => '', 'reason' => 'Request withdrawn'];
    $declined = $server->request($path, $decision, $headers);
    expect($declined['status'])->toBe(302)
        ->and((int) get_request($request)['status'])->toBe(2)
        ->and(get_request($request)['reason'])->toBe('Request withdrawn')
        ->and(ps_value('SELECT COUNT(*) AS value FROM resource_custom_access WHERE resource = ? AND user = ?', $grant_params, -1))
        ->toEqual(0);
    $view = '/pages/view.php?ref=' . $resource;
    $match = '//a[contains(@href,"/pages/request_log.php")]';
    foreach ([true, false] as $enabled) {
        $server->configure($settings + ['display_request_log_link' => $enabled]);
        $page = $server->request($view, headers: $headers);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        expect((new DOMXPath($document))->query($match)->length)->toBe((int) $enabled);
    }
});

it('requires the group request permission for both resource and collection request forms', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $resource = $fixtures->resource(1, 0);
    expect(put_resource_data($resource, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    foreach ([false, true] as $permitted) {
        $role = $permitted ? 'requester' : 'viewer';
        $group = $fixtures->group($role . $id, $permitted ? 's,g,f*,q' : 's,g,f*');
        $user = $fixtures->user($role . $id, $group);
        $headers = $server->signInFixtureUser($user);
        $collection = $fixtures->collection($user, 'Request example ' . $role);
        expect(add_resource_to_collection($resource, $collection))->toBeTrue();
        foreach (['/pages/resource_request.php?ref=' . $resource, '/pages/collection_request.php?ref=' . $collection] as $path) {
            $response = $server->request($path, headers: $headers);
            if ($permitted) {
                $form = LocalTestServer::hiddenFields($response['body'], '//form[.//textarea[@name="request"]]');
                expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
            } else {
                expect($response['body'])->toContain($GLOBALS['lang']['error-permissiondenied'])
                    ->not->toContain('name="request"');
            }
        }
    }
});
