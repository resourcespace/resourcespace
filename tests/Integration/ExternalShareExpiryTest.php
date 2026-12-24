<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'anonymous_login', 'external_share_view_as_internal', 'userpermissions', 'usergroup',
        'userrequestmode', 'usersearchfilter', 'userresourcedefaults', 'username', 'plugins', 'emulate_plugins_set',
    ]);
    $GLOBALS['anonymous_login'] = '';
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('keeps expiring private shares out of the legacy share manager', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Never share managers ' . $id, 's,g,f*,ex');
    $manager = $fixtures->user('nevermanager' . $id, $group);
    $resource = $fixtures->resource(1, 0);
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Private share ' . $id);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $future = date('Y-m-d', strtotime('+3 days'));
    $owner = (int) $GLOBALS['userref'];
    $expiring_resource = generate_resource_access_key($resource, $owner, RESOURCE_ACCESS_FULL, $future, '');
    $never_resource = generate_resource_access_key($resource, $owner, RESOURCE_ACCESS_FULL, '', '');
    $expiring_collection = generate_collection_access_key($collection, 0, '', RESOURCE_ACCESS_FULL, $future);
    $never_collection = generate_collection_access_key($collection, 0, '', RESOURCE_ACCESS_FULL, '');
    $exists = static fn (string $key): bool => (int) ps_value(
        'SELECT COUNT(*) AS value FROM external_access_keys WHERE access_key = ?',
        ['s', $key],
        0
    ) > 0;
    expect((int) ps_value(
        'SELECT user AS value FROM external_access_keys WHERE access_key = ?',
        ['s', $expiring_resource],
        0
    ))->toBe($owner)
        ->and(ps_value(
            'SELECT expires AS value FROM external_access_keys WHERE access_key = ?',
            ['s', $expiring_resource],
            ''
        ))->toStartWith($future);

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'CSRF_enabled' => true]);
    $headers = $server->signInFixtureUser($manager);
    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $manager], '');
    $token = generateCSRFToken($session, 'delete_access_key');

    $legacy = $server->request('/pages/team/team_external_shares.php', headers: $headers);
    expect($legacy['status'])->toBe(302)
        ->and($legacy['headers']['location'])->toContain('/pages/manage_external_shares.php')
        ->and($legacy['body'])->not->toContain($expiring_resource, $expiring_collection);
    $forged = $server->request('/pages/team/team_external_shares.php', [
        'ajax' => 'true',
        'delete_access_key' => $expiring_resource,
        'resource' => $resource,
        $GLOBALS['CSRF_token_identifier'] => $token,
    ], $headers);
    expect($forged['status'])->toBe(302)
        ->and($exists($expiring_resource))->toBeTrue();

    $manager_page = $server->request('/pages/manage_external_shares.php', headers: $headers);
    expect($manager_page['status'])->toBe(200)
        ->and($manager_page['body'])->not->toContain($expiring_resource, $expiring_collection)
        ->toContain($never_resource, $never_collection);

    foreach ([
        [$expiring_resource, 'delete_resource', $resource, false],
        [$expiring_collection, 'delete_collection', $collection, false],
        [$never_resource, 'delete_resource', $resource, true],
        [$never_collection, 'delete_collection', $collection, true],
    ] as [$key, $target_field, $target, $allowed]) {
        $response = $server->request('/pages/manage_external_shares.php', [
            'delete_access_key' => $key,
            $target_field => $target,
            $GLOBALS['CSRF_token_identifier'] => $token,
        ], $headers);
        expect($response['status'])->toBe(200)
            ->and(json_decode($response['body'], true))->toBe(['success' => $allowed])
            ->and($exists($key))->toBe(!$allowed);
    }
});

it('reserves purging all expired shares for administrators', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Never share managers ' . $id, 's,g,f*,ex');
    $manager = $fixtures->user('nevermanager' . $id, $group);
    $other = $fixtures->user('shareowner' . $id);
    $admin = $fixtures->user('shareadmin' . $id, 3);
    $resource = $fixtures->resource(1, 0);
    $expired = date('Y-m-d', strtotime('-2 days'));
    $own_key = generate_resource_access_key($resource, $manager, RESOURCE_ACCESS_FULL, $expired, '');
    $other_key = generate_resource_access_key($resource, $other, RESOURCE_ACCESS_FULL, $expired, '');
    $fixtures->onCleanup(static fn () => delete_resource_access_key($resource, $own_key));
    $fixtures->onCleanup(static fn () => delete_resource_access_key($resource, $other_key));

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'CSRF_enabled' => true]);
    $manager_headers = $server->signInFixtureUser($manager);
    $manager_session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $manager], '');
    $manager_token = generateCSRFToken($manager_session, 'shareform');
    $purge = ['purge_expired' => 'true', 'share_user' => 0];
    $denied = $server->request('/pages/manage_external_shares.php', $purge + [
        $GLOBALS['CSRF_token_identifier'] => $manager_token,
    ], $manager_headers);
    expect($denied['status'])->toBe(403);

    foreach ([$own_key, $other_key] as $key) {
        expect((int) ps_value(
            'SELECT COUNT(*) AS value FROM external_access_keys WHERE access_key = ?',
            ['s', $key],
            0
        ))->toBe(1);
    }

    $admin_headers = $server->signInFixtureUser($admin);
    $admin_session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $admin], '');
    $admin_token = generateCSRFToken($admin_session, 'shareform');
    $allowed = $server->request('/pages/manage_external_shares.php', $purge + [
        $GLOBALS['CSRF_token_identifier'] => $admin_token,
    ], $admin_headers);
    expect($allowed['status'])->toBe(200);
    foreach ([$own_key, $other_key] as $key) {
        expect((int) ps_value(
            'SELECT COUNT(*) AS value FROM external_access_keys WHERE access_key = ?',
            ['s', $key],
            0
        ))->toBe(0);
    }
});

it('accepts a resource share until it expires and rejects an unknown key', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    $future = date('Y-m-d H:i:s', strtotime('+3 days'));
    $past = date('Y-m-d H:i:s', strtotime('-5 days'));
    $key = generate_resource_access_key($resource, $GLOBALS['userref'], RESOURCE_ACCESS_FULL, $future, '');
    expect($key)->toBeString()->not->toBeEmpty();
    $fixtures->onCleanup(static fn () => delete_resource_access_key($resource, $key));

    expect(check_access_key($resource, $key))->toBeTrue()
        ->and(check_access_key($resource, 'unknown-share-key'))->toBeFalse();
    expect(edit_resource_external_access($key, RESOURCE_ACCESS_FULL, $past))->toBeTrue()
        ->and(check_access_key($resource, $key))->toBeFalse();
});

it('creates distinct unpredictable direct-share keys', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    $user = (int) $GLOBALS['userref'];
    $before = time();
    $first = generate_resource_access_key($resource, $user, RESOURCE_ACCESS_FULL, '', '');
    $second = generate_resource_access_key($resource, $user, RESOURCE_ACCESS_FULL, '', '');
    $after = time();
    expect($first)->toBeString()->toHaveLength(32)
        ->and($second)->toBeString()->toHaveLength(32)
        ->and($first)->not->toBe($second);
    for ($time = $before; $time <= $after; $time++) {
        expect($first)->not->toBe(substr(md5((string) $time), 0, 10));
    }
    expect(check_access_key($resource, $first))->toBeTrue()
        ->and(check_access_key($resource, $second))->toBeTrue();
});

it('expires legacy direct-share keys during upgrade without revoking newer or collection shares', function () use (
    &$fixtures
): void {
    $resource = $fixtures->resource(1, 0);
    $user = (int) $GLOBALS['userref'];
    $legacy = substr(md5((string) time()), 0, 10);
    ps_query(
        'INSERT INTO external_access_keys (resource, access_key, user, access, date) VALUES (?, ?, ?, ?, NOW())',
        ['i', $resource, 's', $legacy, 'i', $user, 'i', RESOURCE_ACCESS_FULL]
    );
    $fixtures->onCleanup(static function () use ($legacy): void {
        ps_query('DELETE FROM external_access_keys WHERE access_key = ?', ['s', $legacy]);
    });
    $new = generate_resource_access_key($resource, $user, RESOURCE_ACCESS_FULL, '', '');
    $collection = $fixtures->collection($user, 'Legacy share ' . generateRandomTestID(10));
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $collection_key = generate_collection_access_key(
        $collection,
        0,
        '',
        RESOURCE_ACCESS_FULL,
        date('Y-m-d H:i:s', strtotime('+3 days'))
    );
    expect(check_access_key($resource, $legacy))->toBeTrue()
        ->and(check_access_key($resource, $new))->toBeTrue()
        ->and(check_access_key_collection($collection, $collection_key))->toBeTrue();

    include RESOURCESPACE_BASE_PATH . '/upgrade/scripts/038_expire_predictable_resource_shares.php';

    expect(check_access_key($resource, $legacy))->toBeFalse()
        ->and(check_access_key($resource, $new))->toBeTrue()
        ->and(check_access_key_collection($collection, $collection_key))->toBeTrue();
});

it('accepts a collection share until it expires and rejects shares of an empty collection', function () use (&$fixtures): void {
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Shared ' . generateRandomTestID(12));
    $empty = $fixtures->collection((int) $GLOBALS['userref'], 'Empty share ' . generateRandomTestID(12));
    foreach (range(1, 3) as $unused) {
        expect(add_resource_to_collection($fixtures->resource(1, 0), $collection))->toBeTrue();
    }
    $future = date('Y-m-d H:i:s', strtotime('+3 days'));
    $past = date('Y-m-d H:i:s', strtotime('-5 days'));
    $key = generate_collection_access_key($collection, 0, '', RESOURCE_ACCESS_FULL, $future);
    expect($key)->toBeString()->not->toBeEmpty();
    $empty_key = generate_collection_access_key($empty, 0, '', RESOURCE_ACCESS_FULL, $future);
    expect(check_access_key_collection($collection, $key))->toBeTrue()
        ->and(check_access_key_collection($collection, 'unknown-share-key'))->toBeFalse()
        ->and(check_access_key_collection($empty, (string) $empty_key))->toBeFalse()
        ->and(check_access_key_collection($empty, 'unknown-share-key'))->toBeFalse();
    expect(edit_collection_external_access($key, RESOURCE_ACCESS_FULL, $past))->toBeTrue()
        ->and(check_access_key_collection($collection, $key))->toBeFalse();
});

it('does not let a restricted viewer mint a full-access share', function (bool $collection_share) use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Restricted sharers ' . $id, 's,g,f*');
    $viewer = $fixtures->user('restrictedsharer' . $id, $group);
    $resource = $fixtures->resource(1, 0);
    expect(put_resource_data($resource, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
    $target = $resource;
    $page = 'resource_share.php';
    $form_id = 'resourceshareform';
    if ($collection_share) {
        $target = $fixtures->collection($viewer, 'Restricted collection ' . $id);
        expect(add_resource_to_collection($resource, $target))->toBeTrue();
        $page = 'collection_share.php';
        $form_id = 'collectionform';
    }

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $outbox = tempnam(sys_get_temp_dir(), 'rs-share-mail-');
    expect($outbox)->not->toBeFalse();
    $fixtures->onCleanup(static fn () => unlink($outbox));
    $server->configure([
        'baseurl' => $server->url,
        'allow_share' => true,
        'restricted_share' => true,
        'session_autologout' => false,
        'share_password_required' => false,
        'rs_test_mail_outbox' => $outbox,
    ]);
    $headers = $server->signInFixtureUser($viewer);
    $path = '/pages/' . $page . '?ref=' . $target;
    $form = $server->request($path . ($collection_share ? '&generateurl=true' : ''), headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="' . $form_id . '"]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);

    $server->request($path, array_replace($fields, [
        'generateurl' => 'yes',
        'access' => RESOURCE_ACCESS_FULL,
    ]), $headers);
    $shares = ps_query(
        'SELECT access_key, access FROM external_access_keys WHERE resource = ? AND user = ?',
        ['i', $resource, 'i', $viewer]
    );
    expect($shares)->toBe([]);

    $server->request($path, array_replace($fields, [
        'generateurl' => 'yes',
        'access' => RESOURCE_ACCESS_RESTRICTED,
    ]), $headers);
    $shares = ps_query(
        'SELECT access_key, access FROM external_access_keys WHERE resource = ? AND user = ?',
        ['i', $resource, 'i', $viewer]
    );
    expect($shares)->toHaveCount(1)
        ->and((int) $shares[0]['access'])->toBe(RESOURCE_ACCESS_RESTRICTED);
    $key = $shares[0]['access_key'];
    $edit_path = $path . '&editaccess=' . urlencode($key);
    $edit_page = $server->request($edit_path, headers: $headers);
    $edit_fields = LocalTestServer::hiddenFields($edit_page['body'], '//form[@id="' . $form_id . '"]');
    $server->request($edit_path, array_replace($edit_fields, [
        'editexternalurl' => 'yes',
        'access' => RESOURCE_ACCESS_FULL,
    ]), $headers);
    expect((int) ps_value(
        'SELECT access AS value FROM external_access_keys WHERE resource = ? AND access_key = ?',
        ['i', $resource, 's', $key],
        -1
    ))->toBe(RESOURCE_ACCESS_RESTRICTED);

    $email_path = '/pages/' . ($collection_share ? 'collection_email.php' : 'resource_email.php')
        . '?ref=' . $target;
    $email_page = $server->request($email_path, headers: $headers);
    $email_fields = LocalTestServer::hiddenFields(
        $email_page['body'],
        '//form[@id="' . ($collection_share ? 'collectionform' : 'resourceform') . '"]'
    );
    $emailed = $server->request($email_path, array_replace($email_fields, [
        'save' => 'yes',
        'users' => 'outside@example.invalid',
        'access' => RESOURCE_ACCESS_FULL,
    ]), $headers);
    expect($emailed['status'])->not->toBe(302);
    expect((int) ps_value(
        'SELECT COUNT(*) AS value FROM external_access_keys WHERE resource = ? AND user = ?',
        ['i', $resource, 'i', $viewer],
        0
    ))->toBe(1);
})->with(['resource share' => [false], 'collection share' => [true]]);

it('reopens a resource share with the saved access and expiry choices', function () use (&$fixtures): void {
    $user = $fixtures->user('expiry' . generateRandomTestID(12), 3);
    $resource = $fixtures->resource(1, 0, $user);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'allow_share' => true,
        'share_password_required' => false, 'resource_share_expire_days' => 14,
    ]);
    $headers = $server->signInFixtureUser($user);
    $path = '/pages/resource_share.php?ref=' . $resource;
    $expiry = static function (string $url) use ($server, $headers): array {
        $response = $server->request($url, headers: $headers);
        expect($response['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $options = '//form[@id="resourceshareform"]//select[@name="expires"]/option';
        expect($xpath->query($options)->length)->toBeGreaterThan(1);
        $selected = $xpath->query($options . '[@selected]')->item(0) ?? $xpath->query($options)->item(0);
        return [$selected->getAttribute('value'), $xpath->query($options . '[@value=""]')->length === 1];
    };

    setup_user(get_user($user));
    $server->configure(['resource_share_expire_days_default' => 3, 'resource_share_expire_never' => false]);
    [$selected, $offers_never] = $expiry($path);
    expect($offers_never)->toBeFalse()->and($selected)->toBe(date('Y-m-d', strtotime('+3 days')));
    $submit = static function (string $url, array $values) use ($server, $headers): void {
        $page = $server->request($url, headers: $headers);
        $fields = LocalTestServer::hiddenFields($page['body'], '//form[@id="resourceshareform"]');
        expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        expect($server->request($url, array_replace($fields, $values), $headers)['status'])->toBe(200);
    };
    $submit($path, ['generateurl' => 'yes', 'access' => RESOURCE_ACCESS_FULL, 'expires' => $selected]);
    $records = get_resource_external_access($resource);
    expect($records)->toHaveCount(1)->and(substr($records[0]['expires'], 0, 10))->toBe($selected);
    $key = $records[0]['access_key'];
    $fixtures->onCleanup(static fn () => delete_resource_access_key($resource, $key));
    $edit = $path . '&editaccess=' . $key;
    expect(edit_resource_external_access($key, RESOURCE_ACCESS_FULL, ''))->toBeTrue();
    foreach ([1, 3, 7] as $days) {
        $server->configure(['resource_share_expire_days_default' => $days]);
        $default = date('Y-m-d', strtotime("+{$days} days"));
        expect($expiry($path))->toBe([$default, false])->and($expiry($edit))->toBe([$default, false]);
    }
    $future = date('Y-m-d', strtotime('+10 days'));
    $submit($edit, ['editexternalurl' => 'yes', 'access' => RESOURCE_ACCESS_FULL, 'expires' => $future]);
    expect($expiry($edit))->toBe([$future, false]);

    $server->configure(['resource_share_expire_never' => true, 'resource_share_expire_days_default' => 0]);
    $submit($edit, [
        'editexternalurl' => 'yes', 'access' => RESOURCE_ACCESS_RESTRICTED, 'expires' => '',
    ]);
    expect($expiry($edit))->toBe(['', true]);
    $record = get_resource_external_access($resource);
    expect($record)->toHaveCount(1)
        ->and((int) $record[0]['access'])->toBe(RESOURCE_ACCESS_RESTRICTED)
        ->and($record[0]['expires'])->toBeNull();
});

it('opens the generated external URL with the selected recipient access until expiry', function (
    bool $collection_share,
    int $access
) use (&$fixtures): void {
    $id = generateRandomTestID(16);
    $owner = $fixtures->user('sharer' . $id, 3);
    $resource = $fixtures->resource(1, 0, $owner, file_extension: 'jpg');
    $title = 'Shared photo ' . $id;
    $field = $fixtures->field('Internal notes ' . $id);
    $private_note = 'Internal catalogue note ' . $id;
    $recipient_group = $fixtures->group('External readers ' . $id, "s,g,f*,f-{$field}");
    $fixture = testFixture('Images/image_1.jpg');
    expect(update_field($resource, $GLOBALS['view_title_field'], $title))->toBeTrue()
        ->and(update_field($resource, $field, $private_note))->toBeTrue()
        ->and(copy($fixture, get_resource_path($resource, true, '', true, 'jpg')))->toBeTrue();

    $target = $resource;
    $page = 'resource_share.php';
    $form_id = 'resourceshareform';
    if ($collection_share) {
        $target = $fixtures->collection($owner, 'Shared album ' . $id);
        expect(add_resource_to_collection($resource, $target))->toBeTrue();
        $page = 'collection_share.php';
        $form_id = 'collectionform';
    }
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'anonymous_login' => null, 'allow_share' => true,
        'share_password_required' => false, 'restricted_full_download' => false,
        'exiftool_write' => false, 'bypass_share_screen' => false,
        'allowed_external_share_groups' => [3, $recipient_group],
        'social_media_links' => ['facebook', 'twitter', 'linkedin'],
    ]);
    $owner_headers = $server->signInFixtureUser($owner);
    $owner_view = $server->request(
        '/pages/view/info.php?ref=' . $resource,
        headers: [...$owner_headers, 'X-Modal-Request: 1']
    );
    expect($owner_view['status'])->toBe(200)->and($owner_view['body'])->toContain($private_note);
    $path = "/pages/{$page}?ref={$target}";
    $form = $server->request($path . ($collection_share ? '&generateurl=true' : ''), headers: $owner_headers);
    $selector = "//form[@id='{$form_id}']";
    $fields = LocalTestServer::hiddenFields($form['body'], $selector);
    $document = new DOMDocument();
    $document->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $option = "{$selector}//select[@name='usergroup']/option[@value='{$recipient_group}']";
    expect((new DOMXPath($document))->query($option)->length)->toBe(1)
        ->and($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $created = $server->request($path, array_replace($fields, [
        'generateurl' => 'yes', 'access' => $access, 'expires' => date('Y-m-d', strtotime('+3 days')),
        'usergroup' => $recipient_group,
    ]), $owner_headers);
    expect($created['status'])->toBe(200);
    $document->loadHTML($created['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $url = $xpath->evaluate("string({$selector}//input[@class='URLDisplay' and contains(@value, 'k=')]/@value)");
    expect($url)->toStartWith($server->url);
    $query = parse_url($url, PHP_URL_QUERY);
    parse_str($query, $params);
    expect($params)->toHaveKey('k')->and($params[$collection_share ? 'c' : 'r'])->toBe((string) $target);
    $key = $params['k'];
    expect($key)->not->toBeEmpty();
    $fixtures->onCleanup(static fn () => $collection_share
        ? delete_collection_access_key($target, $key)
        : delete_resource_access_key($target, $key));
    if (!$collection_share) {
        expect($xpath->evaluate("normalize-space(//div[@class='ListTitle']/a[@target='_blank'])"))
            ->toBe($key);
    }

    $links = $xpath->query("//tr[td/div[@class='ListTitle']/a[normalize-space(.)='{$key}']]//a[@target='_blank']");
    $providers = [
        'www.facebook.com' => ['/sharer/sharer.php', 'u'],
        'twitter.com' => ['/intent/tweet', 'url'],
        'www.linkedin.com' => ['/shareArticle', 'url'],
    ];
    $found = [];
    foreach ($links as $link) {
        $destination = parse_url($link->getAttribute('href'));
        $host = $destination['host'] ?? '';
        if (!isset($providers[$host])) {
            continue;
        }
        [$expected_path, $parameter] = $providers[$host];
        parse_str($destination['query'], $arguments);
        expect($destination['scheme'])->toBe('https')->and($destination['path'])->toBe($expected_path);
        $shared = parse_url($arguments[$parameter]);
        parse_str($shared['query'], $posted_params);
        expect($shared['host'])->toBe(parse_url($server->url, PHP_URL_HOST))
            ->and($shared['port'])->toBe(parse_url($server->url, PHP_URL_PORT))
            ->and($posted_params)->toBe($params);
        $found[] = $host;
    }
    expect($found)->toEqualCanonicalizing(array_keys($providers));

    $guest = $server->sessionHeaders('');
    $public_path = '/?' . $query;
    $opened = $server->request($public_path, headers: $guest);
    expect($opened['status'])->toBe(302);
    $destination = parse_url($opened['headers']['location']);
    expect($destination['path'])->toBe($collection_share ? '/pages/search.php' : '/pages/view.php');
    $landing = $server->request($destination['path'] . '?' . $destination['query'], headers: $guest);
    expect($landing['status'])->toBe(200);
    if ($collection_share) {
        expect($landing['body'])->toContain($title);
    } else {
        parse_str($destination['query'], $route);
        expect($route)->toMatchArray(['ref' => (string) $resource, 'k' => $key]);
    }
    $params = ['ref' => $resource, 'k' => $key];
    $headers = [...$guest, 'X-Modal-Request: 1'];
    $view = $server->request(generateURL('/pages/view.php', $params), headers: $headers);
    $info = $server->request(generateURL('/pages/view/info.php', $params), headers: $headers);
    expect($view['status'])->toBe(200)
        ->and($view['body'])->toContain($title)->not->toContain($private_note)
        ->and($info['status'])->toBe(200)
        ->and($info['body'])->toContain('resource-metadata-section')->not->toContain($private_note);

    $download = $server->request('/pages/download.php?' . http_build_query([
        'ref' => $resource, 'ext' => 'jpg', 'k' => $key,
    ]), headers: $guest);
    if ($access === RESOURCE_ACCESS_FULL) {
        expect($download['status'])->toBe(200)
            ->and(hash('sha256', $download['body']))->toBe(hash_file('sha256', $fixture));
    } else {
        expect($download['body'])->toContain($GLOBALS['lang']['error-permissiondenied']);
    }

    $past = date('Y-m-d', strtotime('-3 days'));
    expect($collection_share
        ? edit_collection_external_access($key, $access, $past)
        : edit_resource_external_access($key, $access, $past))->toBeTrue();
    $expired = $server->request($public_path, headers: $guest);
    expect($expired['status'])->toBe(302)
        ->and(parse_url($expired['headers']['location'], PHP_URL_PATH))->toBe('/login.php');
})->with([
    'open resource' => [false, RESOURCE_ACCESS_FULL],
    'restricted resource' => [false, RESOURCE_ACCESS_RESTRICTED],
    'open collection' => [true, RESOURCE_ACCESS_FULL],
    'restricted collection' => [true, RESOURCE_ACCESS_RESTRICTED],
]);
