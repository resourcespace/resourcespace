<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

/*
 * The "!collection" special search: who may search which collection, and the smart collection refresh.
 *
 * search_special_collection() decides access before it builds the query. A user with the 'a' permission may search
 * any collection. Anyone else needs the collection to be one they own, one shared with them or their group, a
 * public collection, a featured collection their 'j' permissions open, a requested collection when they have the
 * 'R' permission, or any collection at all when $ignore_collection_access is set. The collection must then also
 * pass collection_readable(). Any other collection opens only with an external share key that was issued for it,
 * see collection_access_key_valid(). A denied search returns no results.
 */

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'hidden_fields_cache', 'k', 'ignore_collection_access', 'upload_share_active',
        'allow_smart_collections', 'smart_collections_async', 'collection_allow_not_approved_share',
        'smartsearch_ref_cache', 'get_collection_cache', 'collection_readable_key_check_cache', 'anonymous_login',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
    clear_query_cache('featured_collections');
});

/**
 * Create a resource and a collection holding it.
 *
 * @param IntegrationFixtures $fixtures Fixtures of the test
 * @param int                 $owner    User the collection belongs to
 * @param string              $name     Collection name
 * @param bool                $public   Create a public collection
 * @param array               $extra    Extra collection columns, see create_collection()
 *
 * @return array{0: int, 1: int} The collection and the resource in it
 */
function pestSearchCollectionWithResource(
    IntegrationFixtures $fixtures,
    int $owner,
    string $name,
    bool $public = false,
    array $extra = []
): array {
    $resource = $fixtures->resource(1, 0);
    $collection = $fixtures->collection($owner, "Collection access {$name}", 0, 0, 0, $public, $extra);
    add_resource_to_collection($resource, $collection);
    return [$collection, $resource];
}

/**
 * Run a collection search and return the references found among the given resources, in ascending order.
 *
 * @param int   $collection Collection reference
 * @param array $resources  Resources of the test
 *
 * @return array|string Resource references, or a description of an unexpected result
 */
function pestSearchCollectionMembers(int $collection, array $resources): array|string
{
    unset($GLOBALS['get_collection_cache'], $GLOBALS['collection_readable_key_check_cache']);
    $results = do_search("!collection{$collection}", order_by: 'resourceid', sort: 'asc', stats_logging: false);
    if (!is_array($results)) {
        return 'not an array: ' . json_encode($results);
    }
    return array_values(array_intersect(array_column($results, 'ref'), $resources));
}

it('opens a private collection consistently for an administrator without collection permissions', function () use (
    &$fixtures
): void {
    $owner = $fixtures->user('collection_owner_' . generateRandomTestID(8));
    $admin_group = $fixtures->group('Collection admin ' . generateRandomTestID(8), 's,a,g,f*');
    $reader_group = $fixtures->group('Collection reader ' . generateRandomTestID(8), 's,g,f*');
    $admin = $fixtures->user('collection_admin_' . generateRandomTestID(8), $admin_group);
    $reader = $fixtures->user('collection_reader_' . generateRandomTestID(8), $reader_group);
    $collection = $fixtures->collection($owner, 'Private administration test');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'anonymous_login' => null]);

    $paths = [
        '/pages/search.php?' . http_build_query(['search' => '!collection' . $collection]),
        '/pages/ajax/update_search_actions.php?' . http_build_query(['collection' => $collection]),
    ];
    $download = '/pages/collection_download.php?' . http_build_query(['collection' => $collection]);
    $admin_headers = $server->signInFixtureUser($admin);
    foreach ($paths as $path) {
        expect($server->request($path, headers: $admin_headers)['status'])->toBe(200, $path);
    }
    $admin_download = $server->request($download, headers: $admin_headers);
    expect($admin_download['body'])->toContain($GLOBALS['lang']['nodownloadcollection']);
    $reader_headers = $server->signInFixtureUser($reader);
    foreach ([...$paths, $download] as $path) {
        expect($server->request($path, headers: $reader_headers)['status'])->toBe(403, $path);
    }
});

/*
 * Each case runs one search as an administrator or as a user holding only the 's' permission plus the permissions
 * the case names. The cases pin the current behaviour, including the one marked as surprising.
 */
it('searches a collection only for a user who may read it', function (
    string $collection_name,
    array $expected_names,
    array $options,
) use (&$fixtures): void {
    $userref = (int) $GLOBALS['userref'];
    $usergroup = (int) $GLOBALS['usergroup'];
    $scramble_key = $GLOBALS['scramble_key'];
    $other_user = 999715;
    $missing_col = 999715999;
    $id = generateRandomTestID(8);
    $make = static fn (int $owner, string $name, bool $public = false, array $extra = []): array
        => pestSearchCollectionWithResource($fixtures, $owner, "{$name} {$id}", $public, $extra);

    [$own_col, $own_res] = $make($userref, 'own');
    [$private_col, $private_res] = $make($other_user, 'private');
    [$public_col, $public_res] = $make($other_user, 'public', true);
    [$shared_col, $shared_res] = $make($other_user, 'shared with the user');
    [$group_col, $group_res] = $make($other_user, 'shared with the group');
    [$featured_col, $featured_res] = $make($other_user, 'featured', false, ['type' => COLLECTION_TYPE_FEATURED]);
    [$request_col, $request_res] = $make(-2, 'externally requested');
    [$research_col, $research_res] = $make($other_user, 'research');

    ps_query(
        'INSERT INTO user_collection (user, collection, request_feedback) VALUES (?, ?, 0)',
        ['i', $userref, 'i', $shared_col]
    );
    ps_query(
        'INSERT INTO usergroup_collection (usergroup, collection, request_feedback) VALUES (?, ?, 0)',
        ['i', $usergroup, 'i', $group_col]
    );
    ps_query(
        "INSERT INTO research_request (name, created, user, status, collection) VALUES (?, NOW(), ?, 0, ?)",
        ['s', "Collection access research {$id}", 'i', $other_user, 'i', $research_col]
    );
    $research_request = (int) sql_insert_id();
    $fixtures->onCleanup(static function () use ($research_request, $shared_col, $group_col): void {
        ps_query('DELETE FROM research_request WHERE ref = ?', ['i', $research_request]);
        ps_query('DELETE FROM user_collection WHERE collection = ?', ['i', $shared_col]);
        ps_query('DELETE FROM usergroup_collection WHERE collection = ?', ['i', $group_col]);
    });

    // The upload review collection of a user has the negated user reference, as pages/upload_batch.php creates it
    $upload_col = 0 - $userref;
    $upload_col_created = get_collection($upload_col) === false;
    if ($upload_col_created) {
        create_collection($userref, 'New uploads', 1, 1, $upload_col);
    }
    $upload_res = $fixtures->resource(1, 0);
    $add_member = 'INSERT INTO collection_resource (collection, resource) VALUES (?, ?)';
    ps_query($add_member, ['i', $upload_col, 'i', $upload_res]);
    $fixtures->onCleanup(static function () use ($upload_col, $upload_res, $upload_col_created): void {
        ps_query(
            'DELETE FROM collection_resource WHERE collection = ? AND resource = ?',
            ['i', $upload_col, 'i', $upload_res]
        );
        if ($upload_col_created) {
            delete_collection($upload_col);
        }
    });

    // External share keys. The first four are made the way sharing a collection makes them. An upload link and a
    // share whose user no longer exists are written directly.
    $share_password = 'collection access password';
    $key_private = generate_collection_access_key($private_col, 0, '', 0);
    $key_own = generate_collection_access_key($own_col, 0, '', 0);
    $key_expired = generate_collection_access_key($private_col, 0, '', 0, '2000-01-01');
    $key_password = generate_collection_access_key($private_col, 0, '', 0, '', '', $share_password);
    // An access key is at most ten characters
    $key_upload = 'u' . $id;
    $key_orphan = 'o' . $id;
    $key_missing = 'm' . $id;
    ps_query(
        'INSERT INTO external_access_keys (access_key, collection, user, usergroup, upload, date)'
            . ' VALUES (?, ?, ?, ?, 1, NOW())',
        ['s', $key_upload, 'i', $private_col, 'i', $userref, 'i', $usergroup]
    );
    ps_query(
        'INSERT INTO external_access_keys (resource, access_key, collection, user, usergroup, access, date)'
            . ' VALUES (?, ?, ?, ?, ?, 0, NOW())',
        ['i', $private_res, 's', $key_orphan, 'i', $private_col, 'i', $other_user, 'i', $usergroup]
    );
    // The cookie a visitor holds once they have given the share password, see check_share_password()
    $password_hash = hash('sha256', $key_password . $share_password . $scramble_key);
    $password_cookie = hash('sha256', date('Ymd') . $key_password . $password_hash . $scramble_key);

    // A public collection holding an active resource and one that another user has left pending review. The share
    // key is made before the pending resource joins, because a shared collection refuses such a resource by default.
    [$pending_col, $pending_active_res] = $make($other_user, 'public with a pending resource', true);
    $key_pending = generate_collection_access_key($pending_col, 0, '', 0);
    $pending_res = $fixtures->resource(1, -1);
    ps_query('UPDATE resource SET created_by = ? WHERE ref = ?', ['i', $other_user, 'i', $pending_res]);
    ps_query($add_member, ['i', $pending_col, 'i', $pending_res]);
    $fixtures->onCleanup(static fn () => ps_query(
        'DELETE FROM external_access_keys WHERE collection IN (?, ?, ?)',
        ['i', $private_col, 'i', $own_col, 'i', $pending_col]
    ));

    $resources = [
        $own_res, $private_res, $public_res, $shared_res, $group_res, $featured_res, $request_res, $research_res,
        $upload_res, $pending_active_res, $pending_res,
    ];
    clear_query_cache('featured_collections');
    $administrator = $GLOBALS['userpermissions'];

    // The option "admin" runs with the administrator's permissions; otherwise the
    // user holds 's' plus "permissions". The options "k", "ignore_collection_access", "upload_share_active" and
    // "collection_allow_not_approved_share" set that global for the case, and "cookie" the share access cookie.
    $collection_refs = [
        'own' => $own_col,
        'private' => $private_col,
        'public' => $public_col,
        'shared' => $shared_col,
        'group' => $group_col,
        'featured' => $featured_col,
        'request' => $request_col,
        'research' => $research_col,
        'upload' => $upload_col,
        'pending' => $pending_col,
        'missing' => $missing_col,
        'other upload' => 0 - $other_user,
    ];
    $resource_refs = [
        'own' => $own_res,
        'private' => $private_res,
        'public' => $public_res,
        'shared' => $shared_res,
        'group' => $group_res,
        'featured' => $featured_res,
        'request' => $request_res,
        'research' => $research_res,
        'upload' => $upload_res,
        'pending active' => $pending_active_res,
        'pending' => $pending_res,
    ];
    $bindings = ['{featured}' => (string) $featured_col, '{cookie}' => $password_cookie];
    $bindings['{key_private}'] = $key_private;
    $bindings['{key_own}'] = $key_own;
    $bindings['{key_missing}'] = $key_missing;
    $bindings['{key_expired}'] = $key_expired;
    $bindings['{key_orphan}'] = $key_orphan;
    $bindings['{key_upload}'] = $key_upload;
    $bindings['{key_password}'] = $key_password;
    $bindings['{key_pending}'] = $key_pending;
    // An existing key can predate the issuer being configured as the anonymous account.
    $bindings['{issuer}'] = $GLOBALS['username'];
    array_walk_recursive($options, static function (&$value) use ($bindings): void {
        if (is_string($value)) {
            $value = strtr($value, $bindings);
        }
    });
    $collection = $collection_refs[$collection_name];
    $expected = array_map(static fn (string $name): int => $resource_refs[$name], $expected_names);
    $GLOBALS['userpermissions'] = !empty($options['admin'])
        ? $administrator
        : ['s', ...($options['permissions'] ?? [])];
    $GLOBALS['hidden_fields_cache'] = null;
    $GLOBALS['k'] = $options['k'] ?? '';
    if (isset($options['anonymous_login'])) {
        $GLOBALS['anonymous_login'] = $options['anonymous_login'];
    }
    $GLOBALS['ignore_collection_access'] = $options['ignore_collection_access'] ?? false;
    $GLOBALS['collection_allow_not_approved_share'] = $options['collection_allow_not_approved_share'] ?? false;
    unset($GLOBALS['upload_share_active']);
    if (isset($options['upload_share_active'])) {
        $GLOBALS['upload_share_active'] = $options['upload_share_active'];
    }
    $_COOKIE = isset($options['cookie']) ? ['share_access' => $options['cookie']] : [];

    expect(pestSearchCollectionMembers($collection, $resources))->toBe($expected);
})->with([
    "administrator, another user's private collection" => ['private', ['private'], ['admin' => true]],
    'administrator, a collection that does not exist' => ['missing', [], ['admin' => true]],

    'own collection' => ['own', ['own'], []],
    "another user's private collection" => ['private', [], []],
    'a collection that does not exist' => ['missing', [], []],
    "another user's public collection" => ['public', ['public'], []],
    'a collection shared with the user' => ['shared', ['shared'], []],
    "a collection shared with the user's group" => ['group', ['group'], []],

    'featured collection without a j permission' => ['featured', [], []],
    'featured collection with j*' => ['featured', ['featured'], ['permissions' => ['j*']]],
    'featured collection with its own j permission' => [
        'featured', ['featured'], ['permissions' => ["j{featured}"]],
    ],
    'featured collection denied by -j' => ['featured', [], ['permissions' => ['j*', "-j{featured}"]]],

    'requested collection without the R permission' => ['request', [], []],
    'requested collection with the R permission' => ['request', ['request'], ['permissions' => ['R']]],
    'research collection without the r permission' => ['research', [], []],
    // Surprising: the 'r' permission puts a research collection on the list of collections the user may
    // search, but collection_readable() then refuses it, so 'r' opens it only together with a permission that
    // makes it readable. 'h' makes any collection readable, yet does not put a collection on the list by itself.
    'research collection with the r permission' => ['research', [], ['permissions' => ['r']]],
    'research collection with the r and h permissions' => [
        'research', ['research'], ['permissions' => ['r', 'h']],
    ],
    'private collection with the h permission' => ['private', [], ['permissions' => ['h']]],

    'private collection with $ignore_collection_access' => [
        'private', ['private'], ['ignore_collection_access' => true],
    ],
    // A share key opens the collection it was issued for and no other. The search checks the key itself and
    // does not rely on the page having done so: a signed in user can put any key in the URL.
    'private collection with its own share key' => ['private', ['private'], ['k' => '{key_private}']],
    'private collection with an anonymous issuer' => [
        'private', [], ['k' => '{key_private}', 'anonymous_login' => '{issuer}'],
    ],
    'private collection with a share key that does not exist' => ['private', [], ['k' => '{key_missing}']],
    'private collection with the share key of another collection' => ['private', [], ['k' => '{key_own}']],
    'private collection with an expired share key' => ['private', [], ['k' => '{key_expired}']],
    'private collection with a share key whose user no longer exists' => ['private', [], ['k' => '{key_orphan}']],
    'private collection with an upload link key' => ['private', [], ['k' => '{key_upload}']],
    'private collection with a password protected share key' => ['private', [], ['k' => '{key_password}']],
    'private collection with a password protected share key and the share access cookie' => [
        'private', ['private'], ['k' => '{key_password}', 'cookie' => '{cookie}'],
    ],
    'private collection with its own share key during an upload share' => [
        'private', [], ['k' => '{key_private}', 'upload_share_active' => 1],
    ],
    // A key that does not exist takes nothing away from a user who may search the collection anyway
    'own collection with a share key that does not exist' => ['own', ['own'], ['k' => '{key_missing}']],

    // A user without the 'v' permission does not see the pending resources of other users. A collection shared
    // with a key shows them when $collection_allow_not_approved_share is on, but only to a key of that
    // collection.
    'collection holding a pending resource' => ['pending', ['pending active'], []],
    'collection holding a pending resource, pending shares allowed, no key' => [
        'pending', ['pending active'], ['collection_allow_not_approved_share' => true],
    ],
    'collection holding a pending resource, pending shares allowed, a share key that does not exist' => [
        'pending', ['pending active'], ['k' => '{key_missing}', 'collection_allow_not_approved_share' => true],
    ],
    'collection holding a pending resource, pending shares allowed, the share key of another collection' => [
        'pending', ['pending active'], ['k' => '{key_own}', 'collection_allow_not_approved_share' => true],
    ],
    'collection holding a pending resource, pending shares allowed, its own share key' => [
        'pending',
        ['pending active', 'pending'],
        ['k' => '{key_pending}', 'collection_allow_not_approved_share' => true],
    ],
    'collection holding a pending resource, pending shares allowed, anonymous issuer' => [
        'pending',
        ['pending active'],
        ['k' => '{key_pending}', 'collection_allow_not_approved_share' => true, 'anonymous_login' => '{issuer}'],
    ],
    'collection holding a pending resource, its own share key, pending shares not allowed' => [
        'pending', ['pending active'], ['k' => '{key_pending}'],
    ],

    'administrator, own upload review collection' => ['upload', ['upload'], ['admin' => true]],
    'own upload review collection' => ['upload', ['upload'], []],
    "another user's upload review collection" => ['other upload', [], []],
]);

/*
 * A smart collection is refreshed from its saved search before it is listed: the matching resource joins and the
 * stale member leaves. Nothing is refreshed when only the disk usage is asked for, or when smart collections are off.
 */
it('refreshes a smart collection from its saved search before listing it', function () use (&$fixtures): void {
    $id = generateRandomTestID(8);
    [$smart_col, $stale_res] = pestSearchCollectionWithResource($fixtures, (int) $GLOBALS['userref'], "smart {$id}");

    // The saved search matches one resource that is not yet a member
    $node = set_node(null, $GLOBALS['view_title_field'], "smart collection {$id}", '', 1000);
    expect($node)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_node($node));
    $match_res = $fixtures->resource(1, 0);
    add_resource_nodes($match_res, [$node]);
    ps_query(
        'INSERT INTO collection_savedsearch (collection, search, restypes, starsearch, archive, created, result_limit)'
            . " VALUES (?, ?, '', 0, '0', NOW(), 0)",
        ['i', $smart_col, 's', NODE_TOKEN_PREFIX . $node]
    );
    $saved_search = (int) sql_insert_id();
    $fixtures->onCleanup(
        static fn () => ps_query('DELETE FROM collection_savedsearch WHERE ref = ?', ['i', $saved_search])
    );
    ps_query('UPDATE collection SET savedsearch = ? WHERE ref = ?', ['i', $saved_search, 'i', $smart_col]);
    $resources = [$stale_res, $match_res];

    $GLOBALS['smart_collections_async'] = false;
    $GLOBALS['allow_smart_collections'] = false;
    $GLOBALS['smartsearch_ref_cache'] = [];
    expect(pestSearchCollectionMembers($smart_col, $resources))->toBe([$stale_res], 'smart collections off');

    $GLOBALS['allow_smart_collections'] = true;
    $GLOBALS['smartsearch_ref_cache'] = [];
    unset($GLOBALS['get_collection_cache'], $GLOBALS['collection_readable_key_check_cache']);
    do_search("!collection{$smart_col}", return_disk_usage: true, stats_logging: false);
    $members = ps_array('SELECT resource value FROM collection_resource WHERE collection = ?', ['i', $smart_col]);
    expect($members)->toEqual([$stale_res], 'disk usage does not refresh');

    expect(pestSearchCollectionMembers($smart_col, $resources))->toBe([$match_res], 'refreshed');
});
