<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'get_collection_cache', 'collection_readable_key_check_cache', 'anonymous_login',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('rejects a collection key when its issuer becomes the anonymous account', function (
    bool $per_domain,
) use (&$fixtures): void {
    $issuer = $GLOBALS['username'];
    $collection = $fixtures->collection($GLOBALS['userref'], 'Private share ' . generateRandomTestID(8));
    $resource = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $key = generate_collection_access_key($collection, 0, '', RESOURCE_ACCESS_FULL);
    expect($key)->toBeString()->not->toBeEmpty();

    $reader = $fixtures->user('reader' . generateRandomTestID(12));
    expect(setup_user(get_user($reader)))->toBeTrue();
    $GLOBALS['userpermissions'] = ['s'];
    $_GET['k'] = $key;
    $GLOBALS['anonymous_login'] = $per_domain
        ? [$GLOBALS['baseurl'] => $GLOBALS['username'], 'https://other.example' => $issuer]
        : $GLOBALS['username'];
    expect(is_anonymous_user())->toBeTrue()
        ->and(collection_access_key_valid($collection, $key))->toBeTrue();

    $GLOBALS['anonymous_login'] = $per_domain ? [$GLOBALS['baseurl'] => $issuer] : $issuer;
    expect(is_anonymous_user())->toBeFalse()
        ->and(collection_readable($collection))->toBeFalse()
        ->and(check_access_key_collection($collection, $key, false))->toBeFalse()
        ->and(check_access_key($resource, $key))->toBeFalse();
})->with([
    'single anonymous login' => [false],
    'domain-specific anonymous login' => [true],
]);

/*
 * A key makes a collection readable only when it was issued for that collection, see collection_access_key_valid().
 * Each case asks, as a user holding only the 's' permission, whether another user's private collection is readable
 * with the given key in the request.
 */
it('makes a collection readable only with a key issued for it', function (
    string $key_name,
    bool $has_cookie,
    string $collection_name,
    bool $expected,
) use (&$fixtures): void {
    $userref = $GLOBALS['userref'];
    $scramble_key = $GLOBALS['scramble_key'];
    $other_user = 999885;

    $private = $fixtures->collection($other_user, 'Access key private ' . generateRandomTestID(8), 0, 0, 0, false);
    add_resource_to_collection($fixtures->resource(1, 0), $private);
    $own = $fixtures->collection($userref, 'Access key own ' . generateRandomTestID(8), 0, 0, 0, false);
    add_resource_to_collection($fixtures->resource(1, 0), $own);
    $fixtures->onCleanup(static fn () => ps_query(
        'DELETE FROM external_access_keys WHERE collection IN (?, ?)',
        ['i', $private, 'i', $own]
    ));

    // Keys made the way sharing a collection makes them, and an upload link written directly
    $share_password = 'access key password';
    $key_private = generate_collection_access_key($private, 0, '', 0);
    $key_own = generate_collection_access_key($own, 0, '', 0);
    $key_expired = generate_collection_access_key($private, 0, '', 0, '2000-01-01');
    $key_password = generate_collection_access_key($private, 0, '', 0, '', '', $share_password);
    $key_upload = 'u' . generateRandomTestID(8);
    $key_missing = 'm' . generateRandomTestID(8);
    ps_query(
        'INSERT INTO external_access_keys (access_key, collection, user, usergroup, upload, date)'
            . ' VALUES (?, ?, ?, ?, 1, NOW())',
        ['s', $key_upload, 'i', $private, 'i', $userref, 'i', $GLOBALS['usergroup']]
    );
    // The cookie a visitor holds once they have given the share password, see check_share_password()
    $password_hash = hash('sha256', $key_password . $share_password . $scramble_key);
    $password_cookie = hash('sha256', date('Ymd') . $key_password . $password_hash . $scramble_key);

    $GLOBALS['userpermissions'] = ['s'];
    $keys = [
        '' => '',
        'private' => $key_private,
        'own' => $key_own,
        'expired' => $key_expired,
        'upload' => $key_upload,
        'missing' => $key_missing,
        'password' => $key_password,
    ];
    $key = $keys[$key_name];
    $cookie = $has_cookie ? $password_cookie : null;
    $collection = ['private' => $private, 'own' => $own][$collection_name];
    unset($GLOBALS['get_collection_cache'], $GLOBALS['collection_readable_key_check_cache']);
    $_GET = ['k' => $key];
    $_COOKIE = $cookie === null ? [] : ['share_access' => $cookie];

    expect(collection_readable($collection))->toBe($expected);
})->with([
    'no key' => ['', false, 'private', false],
    'a key that does not exist' => ['missing', false, 'private', false],
    'the key of the collection' => ['private', false, 'private', true],
    // The user can make this key themselves, by sharing a collection of their own
    'the key of another collection' => ['own', false, 'private', false],
    'an expired key of the collection' => ['expired', false, 'private', false],
    'an upload link key of the collection' => ['upload', false, 'private', false],
    'a password protected key of the collection' => ['password', false, 'private', false],
    'a password protected key of the collection with the share access cookie' => [
        'password', true, 'private', true,
    ],
    // A key that does not exist takes nothing away from the owner
    'own collection with a key that does not exist' => ['missing', false, 'own', true],
]);
