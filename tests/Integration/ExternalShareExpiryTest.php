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
    $owner_view = $server->request('/pages/view.php?ref=' . $resource, headers: $owner_headers);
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
    $view = $server->request($destination['path'] . '?' . $destination['query'], headers: $guest);
    expect($view['status'])->toBe(200)->and($view['body'])->toContain($title);
    if ($collection_share) {
        $view = $server->request(generateURL('/pages/view.php', ['ref' => $resource, 'k' => $key]), headers: $guest);
    }
    expect($view['status'])->toBe(200)
        ->and($view['body'])->toContain($title)->not->toContain($private_note);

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
