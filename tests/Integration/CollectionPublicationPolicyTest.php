<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/api_functions.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'k', '_GET', 'collection_commenting', 'get_collection_cache',
        'collection_readable_key_check_cache', 'resource_access_cache',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('checks collection publication through the editor and signed API', function () use (&$fixtures): void {
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'enable_remote_apis' => true,
        'enable_themes' => true, 'enable_public_collections' => false,
    ]);
    $parent = $fixtures->collection($GLOBALS['userref'], 'Featured root');
    save_collection($parent, ['type' => COLLECTION_TYPE_FEATURED]);
    foreach (['s,g,f*,j*', "s,g,f*,h,j*,-j{$parent}", 's,g,f*,h,j*'] as $index => $permissions) {
        $name = 'publish' . generateRandomTestID(10);
        $group = $fixtures->group($name, $permissions);
        $user = $fixtures->user($name, $group);
        $headers = $server->signInFixtureUser($user);
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
        $ref = $fixtures->collection($user, 'Private album');
        $path = '/pages/collection_edit.php?ref=' . $ref;
        $form = $server->request($path, headers: $headers);
        $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="collectionform"]');
        expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $server->request($path, ['submitted' => '1', 'name' => 'Album', 'public' => '1'] + $fields, $headers);
        $expected = $index === 0 ? COLLECTION_TYPE_STANDARD : COLLECTION_TYPE_PUBLIC;
        expect((int) get_collection($ref)['type'])->toBe($expected);

        $query = http_build_query([
            'user' => $name, 'function' => 'save_collection', 'ref' => $ref,
            'coldata' => json_encode(['type' => COLLECTION_TYPE_FEATURED, 'parent' => $parent, 'public' => 1]),
        ]);
        $signature = hash('sha256', get_api_key($name) . $query);
        $response = $server->request('/api/index.php', [
            'user' => $name, 'sign' => $signature, 'query' => $query . '&sign=' . $signature,
        ]);
        expect(json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR))->toBe($index === 2);
        $collection = get_collection($ref);
        expect((int) $collection['type'])->toBe($index === 2 ? COLLECTION_TYPE_FEATURED : $expected)
            ->and((int) $collection['parent'])->toBe($index === 2 ? $parent : 0);
    }

    $protected = $fixtures->collection($GLOBALS['userref'], 'Protected album', 0, 1);
    $fixtures->onCleanup(static fn () => save_collection($protected, ['cant_delete' => 0]));
    expect(save_collection($protected, ['public' => 1]))->toBeFalse()
        ->and(save_collection($protected, ['type' => COLLECTION_TYPE_FEATURED]))->toBeFalse();
});

it('binds a feedback share to its collection even with identical membership', function () use (&$fixtures): void {
    $owner = (int) $GLOBALS['userref'];
    $shared = $fixtures->collection($owner, 'Shared');
    $private = $fixtures->collection($owner, 'Private');
    $resource = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $shared))->toBeTrue()
        ->and(add_resource_to_collection($resource, $private))->toBeTrue();
    $key = generate_collection_access_key($shared, 1, 'URL', RESOURCE_ACCESS_FULL);
    expect($key)->toBeString()->not->toBeEmpty();
    $reader = $fixtures->user('feedback' . generateRandomTestID(10));
    setup_user(get_user($reader));
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $GLOBALS['collection_commenting'] = true;
    $GLOBALS['k'] = $_GET['k'] = $key;
    // Start a fresh request as the recipient. The creator's cached data has no feedback request.
    $GLOBALS['get_collection_cache'] = [];
    $GLOBALS['resource_access_cache'] = [];
    expect((int) get_collection($shared)['request_feedback'])->toBe(1)
        ->and((int) get_collection($private)['request_feedback'])->toBe(0)
        ->and(collection_readable($private))->toBeFalse()
        ->and(check_access_key_collection($private, $key, false))->toBeFalse()
        ->and(check_access_key_collection($private, $key))->toBeFalse()
        ->and(collection_readable($shared))->toBeTrue()
        ->and(collection_comment_allowed($shared, $resource))->toBeTrue()
        ->and(collection_comment_allowed($private, $resource))->toBeFalse()
        ->and(check_access_key_collection($shared, $key, false))->toBeTrue();
});

it('requires an authorised form submission for collection share changes', function () use (&$fixtures): void {
    $group = $fixtures->group('Sharers ' . generateRandomTestID(10), 's,g,f*');
    $owner = $fixtures->user('share' . generateRandomTestID(10), $group);
    $ref = $fixtures->collection($owner, 'Protected link');
    expect(add_resource_to_collection($fixtures->resource(1, 0), $ref))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $options = ['baseurl' => $server->url, 'allow_share' => true, 'bypass_share_screen' => false];
    $server->configure($options + ['share_password_required' => false]);
    $headers = $server->signInFixtureUser($owner);
    $path = '/pages/collection_share.php?ref=' . $ref;
    $form = $server->request($path . '&generateurl=1&access=0', headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="collectionform"]');
    $shares = static fn (): array => ps_query(
        'SELECT access_key, password_hash FROM external_access_keys WHERE collection = ?',
        ['i', $ref]
    );
    expect($shares())->toBeEmpty();
    $server->request($path, ['generateurl' => '1', 'access' => 0, 'sharepassword' => 'fixture'] + $fields, $headers);
    $original = $shares();
    expect($original)->toHaveCount(1)->and($original[0]['password_hash'])->not->toBeEmpty();
    $key = $original[0]['access_key'];
    $edit = ['ref' => $ref, 'editaccess' => $key, 'editexternalurl' => '1', 'access' => 0, 'sharepassword' => ''];
    $server->request($path . '&' . http_build_query($edit), headers: $headers);
    expect($shares())->toBe($original);
    expect($server->request($path, $edit, $headers)['status'])->toBe(400);
    $server->configure($options + ['share_password_required' => true]);
    $server->request($path, $edit + $fields, $headers);
    expect($shares())->toBe($original);
    $server->configure($options + ['share_password_required' => false]);
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    expect(edit_collection_external_access($key, RESOURCE_ACCESS_FULL))->toBeFalse();
    $server->request($path, $edit + $fields, $headers);
    expect((string) $shares()[0]['password_hash'])->toBe('');
});

it('requires an approved issuer when loading a collection upload share', function () use (&$fixtures): void {
    $owner = $fixtures->user('uploadissuer' . generateRandomTestID(10), 3);
    $collection = $fixtures->collection($owner, 'Upload link');
    $keys = create_upload_link($collection, [
        'user' => $owner, 'usergroup' => 3, 'expires' => date('Y-m-d', strtotime('+3 days')),
    ]);
    expect($keys)->toBeArray()->not->toBeEmpty();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $path = '/pages/upload_batch.php?' . http_build_query(['collection_add' => $collection, 'k' => $keys[0]]);
    $headers = $server->sessionHeaders('');
    expect($server->request($path, headers: $headers)['body'])->toContain('uppy-auth-token');
    ps_query('UPDATE user SET approved = 2 WHERE ref = ?', ['i', $owner]);
    expect(check_upload_share_access_key_collection($collection, $keys[0]))->toBeFalse()
        ->and($server->request($path, headers: $headers)['body'])->not->toContain('uppy-auth-token');
});

it('retains access to intermediate featured categories only under the shared root', function () use (&$fixtures): void {
    $owner = (int) $GLOBALS['userref'];
    $root = $fixtures->collection($owner, 'Shared root');
    $middle = $fixtures->collection($owner, 'Intermediate');
    $leaf = $fixtures->collection($owner, 'Leaf');
    $other = $fixtures->collection($owner, 'Unrelated root');
    foreach ([$root => 0, $middle => $root, $leaf => $middle, $other => 0] as $ref => $parent) {
        save_collection($ref, ['type' => COLLECTION_TYPE_FEATURED, 'parent' => $parent]);
    }
    expect(add_resource_to_collection($fixtures->resource(1, 0), $leaf))->toBeTrue();
    $key = generate_collection_access_key($root, access: RESOURCE_ACCESS_FULL);
    expect($key)->toBeString()->not->toBeEmpty()
        ->and(check_access_key_collection($middle, $key, false))->toBeTrue()
        ->and(check_access_key_collection($other, $key))->toBeFalse()
        ->and(check_access_key_collection($middle, $key))->toBeTrue();
});
