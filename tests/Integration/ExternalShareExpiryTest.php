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

    foreach ([1, 3, 7] as $days) {
        $server->configure(['resource_share_expire_days_default' => $days, 'resource_share_expire_never' => false]);
        expect($expiry($path))->toBe([date('Y-m-d', strtotime("+{$days} days")), false]);
    }

    setup_user(get_user($user));
    $future = date('Y-m-d', strtotime('+10 days'));
    $key = generate_resource_access_key($resource, $user, RESOURCE_ACCESS_FULL, $future, '');
    expect($key)->toBeString()->not->toBeEmpty();
    $fixtures->onCleanup(static fn () => delete_resource_access_key($resource, $key));
    $edit = $path . '&editaccess=' . $key;
    expect($expiry($edit))->toBe([$future, false]);

    $server->configure(['resource_share_expire_never' => true, 'resource_share_expire_days_default' => 0]);
    $form = $server->request($edit, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="resourceshareform"]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $save = $server->request($edit, array_replace($fields, [
        'editexternalurl' => 'yes', 'access' => RESOURCE_ACCESS_RESTRICTED, 'expires' => '',
    ]), $headers);
    expect($save['status'])->toBe(200)
        ->and($expiry($edit))->toBe(['', true]);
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
    $fixture = testFixture('Images/image_1.jpg');
    expect(update_field($resource, $GLOBALS['view_title_field'], $title))->toBeTrue()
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
    ]);
    $owner_headers = $server->signInFixtureUser($owner);
    $path = "/pages/{$page}?ref={$target}";
    $form = $server->request($path . ($collection_share ? '&generateurl=true' : ''), headers: $owner_headers);
    $selector = "//form[@id='{$form_id}']";
    $fields = LocalTestServer::hiddenFields($form['body'], $selector);
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $created = $server->request($path, array_replace($fields, [
        'generateurl' => 'yes', 'access' => $access, 'expires' => date('Y-m-d', strtotime('+3 days')),
    ]), $owner_headers);
    expect($created['status'])->toBe(200);
    $document = new DOMDocument();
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

    $guest = $server->sessionHeaders('');
    $public_path = '/?' . $query;
    $opened = $server->request($public_path, headers: $guest);
    expect($opened['status'])->toBe(302);
    $destination = parse_url($opened['headers']['location']);
    expect($destination['path'])->toBe($collection_share ? '/pages/search.php' : '/pages/view.php');
    $view = $server->request($destination['path'] . '?' . $destination['query'], headers: $guest);
    expect($view['status'])->toBe(200)->and($view['body'])->toContain($title);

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
