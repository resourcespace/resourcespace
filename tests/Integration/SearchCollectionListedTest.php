<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

/*
 * "!collection": the list of collections a user may search without an external share key.
 *
 * search_special_collection_listed() tests one collection against the rules of that list without building it. The
 * rules belong to the functions that return the lists: get_user_collections(), search_public_collections(),
 * get_requests(), get_research_requests(), get_session_collections() and get_all_featured_collections().
 *
 * For users with different permissions and settings, and for every collection of a fixture, the test checks that
 * the answer is the expected one and that it is the answer the list functions give, see
 * pestSearchCollectionListedByLists(). A change to one of the list functions that the single collection test does
 * not follow fails here.
 */

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'usergroup', 'anonymous_login', 'anonymous_user_session_collection', 'rs_session',
        'themes_in_my_collections', 'public_collections_confine_group', 'upload_share_active', 'k',
        'get_collection_cache', 'plugins', 'hook_cache', 'ignore_collection_access',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/**
 * The list as the search built it before it tested the one collection: every collection the list functions return
 * for the current user, then a membership test.
 *
 * @param int $collection Collection ID
 */
function pestSearchCollectionListedByLists(int $collection): bool
{
    $userref = $GLOBALS['userref'];

    if (upload_share_active() !== false) {
        $valid = get_session_collections(get_rs_session_id(), $userref);
    } else {
        $valid = array_merge(
            array_column(get_user_collections($userref, '', 'name', 'ASC', -1, false), 'ref'),
            [$GLOBALS['USER_SELECTION_COLLECTION']],
            array_column(search_public_collections('', 'name', 'ASC', true, false, false), 'ref')
        );
        if (checkperm('R')) {
            include_once dirname(__DIR__, 2) . '/include/request_functions.php';
            $valid = array_merge(
                $valid,
                array_column(get_requests(), 'collection'),
                ps_array('SELECT ref value FROM collection WHERE user = -2')
            );
        }
        if (checkperm('r')) {
            include_once dirname(__DIR__, 2) . '/include/research_functions.php';
            $valid = array_merge($valid, array_column(get_research_requests(), 'collection'));
        }
    }
    $valid[] = 0 - $userref;

    return in_array($collection, $valid)
        || (
            in_array($collection, array_column(get_all_featured_collections(), 'ref'))
            && featured_collection_check_access_control($collection)
        );
}

it('includes managed request co-assignees without a collection attachment', function () use (&$fixtures): void {
    $plugin = 'autoassign_mrequests';
    $fixtures->plugin($plugin);
    register_plugin($plugin);
    CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/' . $plugin . '/dbstruct');

    $id = generateRandomTestID(16);
    $requester = $fixtures->user('requester_' . $id);
    $primary = $fixtures->user('primary_' . $id);
    $collection = $fixtures->collection($requester, 'Managed request ' . $id);
    $unrelated = $fixtures->collection($requester, 'Unrelated ' . $id);
    $resource = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $request = autoassign_create_request($requester, $collection, 'Shared request', [$primary, $GLOBALS['userref']]);
    $fixtures->onCleanup(static function () use ($request): void {
        ps_query('DELETE FROM autoassign_request_recipient WHERE request = ?', ['i', $request]);
        ps_query('DELETE FROM request WHERE ref = ?', ['i', $request]);
    });

    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'R', 'Rb'];
    $GLOBALS['ignore_collection_access'] = false;
    $GLOBALS['k'] = '';
    $GLOBALS['plugins'] = array_values(array_diff($GLOBALS['plugins'], [$plugin]));
    $GLOBALS['hook_cache'] = [];
    expect(search_special_collection_listed($collection))->toBeFalse();

    $GLOBALS['plugins'][] = $plugin;
    $GLOBALS['hook_cache'] = [];
    expect(pestSearchCollectionListedByLists($collection))->toBeTrue()
        ->and(search_special_collection_listed($collection))->toBeTrue()
        ->and(search_special_collection_listed($unrelated))->toBeFalse();
    $page = do_search('!collection' . $collection, fetchrows: [0, 10], stats_logging: false);
    expect(array_column($page['data'], 'ref'))->toBe([$resource])
        ->and((int) $page['total'])->toBe(1);

    // Manual reassignment removes the additional assignments through this hook.
    hook('request_assignment_reset', '', [$request]);
    expect(pestSearchCollectionListedByLists($collection))->toBeFalse()
        ->and(search_special_collection_listed($collection))->toBeFalse();
});

// Listed for every user outside an upload share
$always = [
    'own', 'own public', 'own request', 'own, session', 'own, another session',
    'shared with user', 'shared with group',
    'public, own group', 'public, child group', 'public, parent group', 'public, sibling group',
    'public, other group', 'public, owner not a user',
    'selection', 'upload review',
];
$all_featured = ['own featured', 'own featured, empty', 'shared featured', 'featured category', 'featured'];
$all_requests = [
    'externally requested', 'requested, unassigned', 'requested, assigned to user', 'requested, assigned to another',
];
$in_upload_share = ['own, session', 'own upload, session', 'own share upload, session', 'upload review'];
$confined = array_diff($always, ['public, other group', 'public, owner not a user']);
$upload_share = ['upload_share_active' => 'own share upload, session', 'rs_session' => 71801];

it('lists the collections a user may search, as the list functions do', function (
    array $permissions,
    array $globals,
    array $expected,
) use (&$fixtures): void {
    $userref = (int) $GLOBALS['userref'];
    $GLOBALS['k'] = '';
    $id = generateRandomTestID(8);
    $collection_name = "Listed {$id}";
    $group_prefix = "Listed {$id} ";
    $user_prefix = "pestlisted{$id}";
    $research_name = "Listed research {$id}";
    $session = 71801;

    // The fixtures are written directly, and removed by name
    $fixtures->onCleanup(static function () use (
        $collection_name,
        $group_prefix,
        $user_prefix,
        $research_name,
        $userref
    ): void {
        $collections = ps_array('SELECT ref value FROM collection WHERE name = ?', ['s', $collection_name]);
        $users = ps_array('SELECT ref value FROM user WHERE username LIKE ?', ['s', $user_prefix . '%']);
        ps_query('DELETE FROM research_request WHERE name = ?', ['s', $research_name]);
        if ($users !== []) {
            ps_query(
                'DELETE FROM request WHERE user IN (' . ps_param_insert(count($users)) . ')',
                ps_param_fill($users, 'i')
            );
            ps_query(
                'DELETE FROM user WHERE ref IN (' . ps_param_insert(count($users)) . ')',
                ps_param_fill($users, 'i')
            );
        }
        if ($collections !== []) {
            $in = ps_param_insert(count($collections));
            $params = ps_param_fill($collections, 'i');
            ps_query("DELETE FROM user_collection WHERE collection IN ({$in})", $params);
            ps_query("DELETE FROM usergroup_collection WHERE collection IN ({$in})", $params);
            ps_query("DELETE FROM collection_resource WHERE collection IN ({$in})", $params);
            ps_query("DELETE FROM collection WHERE ref IN ({$in})", $params);
        }
        ps_query('DELETE FROM usergroup WHERE name LIKE ?', ['s', $group_prefix . '%']);
        clear_query_cache('featured_collections');
        clear_query_cache('usergroup');
        clear_query_cache('collection_access' . $userref);
    });

    // Create a collection. Options: "session" (session ID), "parent" (parent featured collection), "resource"
    // (true to put a resource in it)
    $make = static function (?int $owner, int $type, array $options = []) use ($collection_name): int {
        ps_query(
            'INSERT INTO collection (name, `user`, created, `type`, public, session_id, parent)'
                . ' VALUES (?, ?, NOW(), ?, ?, ?, ?)',
            [
                's', $collection_name,
                'i', $owner,
                'i', $type,
                'i', (int) in_array($type, [COLLECTION_TYPE_PUBLIC, COLLECTION_TYPE_FEATURED]),
                'i', $options['session'] ?? null,
                'i', $options['parent'] ?? null,
            ]
        );
        $collection = (int) sql_insert_id();
        if (!empty($options['resource'])) {
            ps_query('INSERT INTO collection_resource (collection, resource) VALUES (?, 900718)', ['i', $collection]);
        }
        return $collection;
    };

    // User groups around the user's own: a parent, a sibling and a child, and one that is unrelated
    $groups = [];
    $group_parents = ['parent' => null, 'own' => 'parent', 'sibling' => 'parent', 'child' => 'own', 'other' => null];
    foreach ($group_parents as $name => $parent) {
        ps_query(
            'INSERT INTO usergroup (name, parent) VALUES (?, ?)',
            ['s', $group_prefix . $name, 'i', $parent === null ? 0 : $groups[$parent]]
        );
        $groups[$name] = (int) sql_insert_id();
    }
    $GLOBALS['usergroup'] = $groups['own'];

    // An owner in each group, and one that is not a user
    $owners = ['none' => 999718];
    foreach ($groups as $name => $group) {
        ps_query(
            'INSERT INTO user (username, usergroup, approved) VALUES (?, ?, 1)',
            ['s', "{$user_prefix}_{$name}", 'i', $group]
        );
        $owners[$name] = (int) sql_insert_id();
    }
    $other = $owners['other'];

    $standard = COLLECTION_TYPE_STANDARD;
    $featured = COLLECTION_TYPE_FEATURED;
    $public = COLLECTION_TYPE_PUBLIC;
    $upload = COLLECTION_TYPE_UPLOAD;
    $in_session = ['session' => $session];
    $collections = [
        'own' => $make($userref, $standard),
        'own public' => $make($userref, $public),
        'own request' => $make($userref, COLLECTION_TYPE_REQUEST),
        'own upload' => $make($userref, $upload),
        'own featured' => $make($userref, $featured, ['resource' => true]),
        'own featured, empty' => $make($userref, $featured),
        'own, session' => $make($userref, $standard, $in_session),
        'own, another session' => $make($userref, $standard, ['session' => $session + 1]),
        'own upload, session' => $make($userref, $upload, $in_session),
        'own share upload, session' => $make($userref, COLLECTION_TYPE_SHARE_UPLOAD, $in_session),
        "another user's, session" => $make($other, $standard, $in_session),
        'private' => $make($other, $standard),
        'shared with user' => $make($other, $standard),
        'shared with group' => $make($other, $standard),
        'shared with another group' => $make($other, $standard),
        'shared upload' => $make($other, $upload),
        'shared featured' => $make($other, $featured, ['resource' => true]),
        'shared, no owner' => $make(null, $standard),
        'public, own group' => $make($owners['own'], $public),
        'public, child group' => $make($owners['child'], $public),
        'public, parent group' => $make($owners['parent'], $public),
        'public, sibling group' => $make($owners['sibling'], $public),
        'public, other group' => $make($owners['other'], $public),
        'public, owner not a user' => $make($owners['none'], $public),
        'featured category' => $make($other, $featured),
        'externally requested' => $make(-2, $standard),
        'requested, unassigned' => $make($other, $standard),
        'requested, assigned to user' => $make($other, $standard),
        'requested, assigned to another' => $make($other, $standard),
        'research' => $make($other, $standard),
        'selection' => (int) $GLOBALS['USER_SELECTION_COLLECTION'],
        'upload review' => 0 - $userref,
        "another user's upload review" => 0 - $other,
        'does not exist' => 999718999,
    ];
    $collections['featured'] = $make(
        $other,
        $featured,
        ['resource' => true, 'parent' => $collections['featured category']]
    );

    foreach (['shared with user', 'shared upload', 'shared featured', 'shared, no owner'] as $name) {
        ps_query(
            'INSERT INTO user_collection (user, collection, request_feedback) VALUES (?, ?, 0)',
            ['i', $userref, 'i', $collections[$name]]
        );
    }
    foreach (['shared with group' => 'own', 'shared with another group' => 'other'] as $name => $group) {
        ps_query(
            'INSERT INTO usergroup_collection (usergroup, collection, request_feedback) VALUES (?, ?, 0)',
            ['i', $groups[$group], 'i', $collections[$name]]
        );
    }
    $requests = [
        'requested, unassigned' => null,
        'requested, assigned to user' => $userref,
        'requested, assigned to another' => $other,
    ];
    foreach ($requests as $name => $assigned_to) {
        ps_query(
            'INSERT INTO request (user, collection, created, request_mode, status, assigned_to)'
                . ' VALUES (?, ?, NOW(), 1, 0, ?)',
            ['i', $other, 'i', $collections[$name], 'i', $assigned_to]
        );
    }
    ps_query(
        'INSERT INTO research_request (name, created, user, status, collection) VALUES (?, NOW(), ?, 0, ?)',
        ['s', $research_name, 'i', $other, 'i', $collections['research']]
    );
    clear_query_cache('featured_collections');

    $featured_ref = $collections['featured'];
    $category_ref = $collections['featured category'];

    $permissions = array_map(
        static fn (string $permission): string => strtr(
            $permission,
            ['{featured}' => (string) $featured_ref, '{category}' => (string) $category_ref]
        ),
        $permissions
    );
    $GLOBALS['userpermissions'] = ['s', ...$permissions];
    $GLOBALS['themes_in_my_collections'] = $globals['themes_in_my_collections'] ?? false;
    $GLOBALS['public_collections_confine_group'] = $globals['public_collections_confine_group'] ?? false;
    $GLOBALS['anonymous_user_session_collection'] = $globals['anonymous_user_session_collection'] ?? false;
    $GLOBALS['rs_session'] = $globals['rs_session'] ?? '';
    unset($GLOBALS['anonymous_login'], $GLOBALS['upload_share_active']);
    if (isset($globals['anonymous_login'])) {
        $GLOBALS['anonymous_login'] = $GLOBALS['username'];
    }
    if (isset($globals['upload_share_active'])) {
        $GLOBALS['upload_share_active'] = $collections[$globals['upload_share_active']];
    }

    $listed = [];
    foreach ($collections as $name => $collection) {
        $by_lists = pestSearchCollectionListedByLists($collection);
        expect(search_special_collection_listed($collection))->toBe($by_lists, $name);
        if ($by_lists) {
            $listed[] = $name;
        }
    }
    expect($listed)->toEqualCanonicalizing(array_values($expected));
})->with([
    'no further permission' => [[], [], $always],
    'R' => [['R'], [], [...$always, ...$all_requests]],
    'R and Ra' => [['R', 'Ra'], [], [...$always, ...$all_requests]],
    'R and Rb' => [['R', 'Rb'], [], [...$always, 'externally requested', 'requested, assigned to user']],
    'R, Ra and Rb' => [['R', 'Ra', 'Rb'], [], [...$always, ...$all_requests]],
    'Ra without R' => [['Ra'], [], $always],
    'r' => [['r'], [], [...$always, 'research']],
    'j*' => [['j*'], [], [...$always, ...$all_featured]],
    'j of the featured collection' => [["j{featured}"], [], [...$always, 'featured']],
    'j of the featured category' => [["j{category}"], [], [...$always, 'featured category', 'featured']],
    // The -j permission closes the category itself. A collection inside it stays open: j* answers first
    'j* and -j of the featured category' => [
        ['j*', "-j{category}"],
        [],
        [...$always, 'own featured', 'own featured, empty', 'shared featured', 'featured'],
    ],
    // Featured collections in My Collections: those the user owns or was given, but not empty ones
    '$themes_in_my_collections' => [
        [], ['themes_in_my_collections' => true], [...$always, 'own featured', 'shared featured'],
    ],
    '$public_collections_confine_group' => [[], ['public_collections_confine_group' => true], $confined],
    // The anonymous user owns only the collections of the session. A public one is listed as a public
    // collection
    'anonymous user with session collections' => [
        [],
        [
            'anonymous_login' => '{username}',
            'anonymous_user_session_collection' => true,
            'rs_session' => 71801,
        ],
        array_diff($always, ['own', 'own request', 'own, another session']),
    ],
    'upload share' => [[], $upload_share, $in_upload_share],
    'upload share and j*' => [['j*'], $upload_share, [...$in_upload_share, ...$all_featured]],
    'every permission and setting' => [
        ['R', 'r', 'j*'],
        ['themes_in_my_collections' => true, 'public_collections_confine_group' => true],
        [...$confined, ...$all_requests, 'research', ...$all_featured],
    ],
]);
