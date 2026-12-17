<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
$cache_settings = [
    'CACHE_FC_ACCESS_CONTROL', 'CACHE_FC_CATEG_SUB_FCS', 'CACHE_FC_PERMS_FILTER_SQL',
    'CACHE_FCS_BY_ROOT', 'CACHE_FC_RESOURCES',
];
beforeEach(function () use (&$fixtures, $cache_settings): void {
    $fixtures = new IntegrationFixtures([
        ...$cache_settings, 'userpermissions', 'public_collections_confine_group',
        'keysearch', 'restype_cache', 'hidden_fields_cache',
        'config_show_performance_footer', 'query_cache_enabled', 'querycount', 'querylog', 'querytime',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('avoids hierarchy queries for all or no featured collection access', function (): void {
    unset($GLOBALS['CACHE_FC_ACCESS_CONTROL'], $GLOBALS['CACHE_FC_PERMS_FILTER_SQL']);
    $GLOBALS['config_show_performance_footer'] = true;
    $GLOBALS['query_cache_enabled'] = false;
    $GLOBALS['querycount'] = 0;
    foreach ([[['J', 'j*'], true], [['J'], false], [['J', 'j*'], true]] as [$permissions, $allowed]) {
        $GLOBALS['userpermissions'] = $permissions;
        for ($i = 0; $i < 5; $i++) {
            expect(compute_featured_collections_access_control())->toBe($allowed);
        }
        $filter = featured_collections_permissions_filter_sql('AND', 'c.ref');
        expect($filter)->toBe($allowed ? '' : [' AND 1 = 0', []]);
        expect(featured_collections_permissions_filter_sql('AND', 'c.ref', true))->toBe($allowed ? '' : ' AND 1 = 0');
        expect($GLOBALS['querycount'])->toBe(0);
    }
});

it('refreshes cached grants and their SQL when the featured hierarchy changes', function () use (&$fixtures): void {
    $category = $fixtures->collection((int) $GLOBALS['userref'], 'Parent ' . generateRandomTestID(12));
    $child = $fixtures->collection((int) $GLOBALS['userref'], 'Child ' . generateRandomTestID(12));
    save_collection($category, ['featured_collections_changes' => [
        'update_parent' => 0, 'force_featured_collection_type' => true,
    ]]);
    $GLOBALS['userpermissions'][] = "j{$category}";
    $GLOBALS['userpermissions'] = array_values(array_diff($GLOBALS['userpermissions'], ['j*']));
    $GLOBALS['query_cache_enabled'] = false;
    $GLOBALS['config_show_performance_footer'] = true;
    $before = featured_collections_permissions_filter_sql('AND', 'c.ref');
    $queries = $GLOBALS['querycount'];
    expect(compute_featured_collections_access_control())->toContain($category)->not->toContain($child)
        ->and($GLOBALS['querycount'])->toBe($queries);

    save_collection($child, ['featured_collections_changes' => [
        'update_parent' => $category, 'force_featured_collection_type' => true,
    ]]);
    expect(featured_collections_permissions_filter_sql('AND', 'c.ref'))->not->toBe($before)
        ->and(compute_featured_collections_access_control())->toContain($child);

    $GLOBALS['userpermissions'] = ['J', 'j0'];
    expect(featured_collections_permissions_filter_sql('AND', 'c.ref'))->toBe([' AND 1 = 0', []]);
});

it('denies malformed references in the featured collection SQL string', function (): void {
    $GLOBALS['CACHE_FC_ACCESS_CONTROL'] = [
        'permissions' => $GLOBALS['userpermissions'],
        'allowed' => [12, '13invalid'],
    ];
    unset($GLOBALS['CACHE_FC_PERMS_FILTER_SQL']);

    expect(featured_collections_permissions_filter_sql('AND', 'jc.ref', true))->toBe(' AND 1 = 0');
});

it('keeps large featured collection grants within the parameter limit for related searches', function () use (
    &$fixtures,
): void {
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Large grant ' . generateRandomTestID(8));
    $source = $fixtures->resource(1, 0);
    $first = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($first, $collection))->toBeTrue()
        ->and(add_resource_to_collection($second, $collection))->toBeTrue()
        ->and(update_related_resource($source, [$first, $outside, $second]))->toBeTrue();

    // Both directions of the relation repeat the join. Pad the grant with unused collection references.
    $GLOBALS['userpermissions'] = ['s', 'f*', 'J', "j{$collection}"];
    $GLOBALS['CACHE_FC_ACCESS_CONTROL'] = [
        'permissions' => $GLOBALS['userpermissions'],
        'allowed' => range($collection + 32999, $collection),
    ];
    unset($GLOBALS['CACHE_FC_PERMS_FILTER_SQL']);
    foreach (['!related', '!relatedpushed'] as $command) {
        $statement = do_search($command . $source, returnsql: true);
        expect(count($statement->parameters) / 2)->toBeLessThanOrEqual(65535);
    }

    $page = do_search("!related{$source}", order_by: 'resourceid', sort: 'asc', fetchrows: [1, 1]);
    expect($page['total'])->toBe(2)
        ->and(array_column($page['data'], 'ref'))->toBe([$second]);
});

it('keeps large featured collection grants within the parameter limit for a full provider page', function () use (
    &$fixtures,
): void {
    $owner = (int) $GLOBALS['userref'];
    $other = $fixtures->collection($owner, 'Excluded ' . generateRandomTestID(8));
    $collection = $fixtures->collection($owner, 'Allowed ' . generateRandomTestID(8));
    $first = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($first, $collection))->toBeTrue()
        ->and(add_resource_to_collection($second, $collection))->toBeTrue()
        ->and(add_resource_to_collection($outside, $other))->toBeTrue();

    $allowed = range($collection, $collection + 5999);
    $GLOBALS['userpermissions'] = ['s', 'f*', 'J', "j{$collection}"];
    $GLOBALS['CACHE_FC_ACCESS_CONTROL'] = [
        'permissions' => $GLOBALS['userpermissions'],
        'allowed' => $allowed,
    ];
    unset($GLOBALS['CACHE_FC_PERMS_FILTER_SQL']);

    $query = search_query_base(search_parse('landscape'), search_context_create([]));
    // Each provider reference is bound twice. Check the order and permissions at both ends of the page.
    $refs = [$second, $outside, ...range($second + 1, $second + SEARCH_PROVIDER_MAX_REFS - 3), $first];
    $statement = search_provider_statement($query, $refs);
    expect($query->conditions)->toContain(search_condition('collections', 'in', $allowed))
        ->and(count($statement->parameters) / 2)->toBeLessThanOrEqual(65535);

    $rows = ps_query($statement->sql, $statement->parameters);
    expect(array_column($rows, 'ref'))->toBe([$second, $first]);
});

it('searches only resources in the featured collection categories available to a restricted user', function () use (
    &$fixtures,
    $cache_settings,
): void {
    $id = generateRandomTestID(12);
    $owner = (int) $GLOBALS['userref'];
    $reader = $fixtures->user('categoryreader' . $id);
    $category = $fixtures->collection($owner, 'Mountains ' . $id);
    $subcategory = $fixtures->collection($owner, 'Cuillin ' . $id);
    $unrelated_category = $fixtures->collection($owner, 'Seasons ' . $id);
    $collections = [];
    foreach ([$category, $subcategory, $unrelated_category] as $parent) {
        $collections[$parent] = $fixtures->collection($owner, 'Assets ' . $parent);
    }
    foreach ([
        $category => 0, $subcategory => $category, $unrelated_category => 0,
        $collections[$category] => $category, $collections[$subcategory] => $subcategory,
        $collections[$unrelated_category] => $unrelated_category,
    ] as $collection => $parent) {
        save_collection($collection, ['featured_collections_changes' => [
            'update_parent' => $parent, 'force_featured_collection_type' => true,
        ]]);
    }

    $field = $fixtures->field('Category search marker', 0, FIELD_TYPE_CHECK_BOX_LIST, 'category' . $id, true);
    $node = set_node(null, $field, 'marker' . $id, null, 10);
    $resources = [];
    foreach ([...array_values($collections), null] as $collection) {
        $ref = $fixtures->resource(1, 0);
        add_resource_nodes($ref, [$node]);
        if ($collection !== null) {
            expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        }
        $resources[] = $ref;
    }

    setup_user(get_user($reader));
    foreach ($cache_settings as $setting) {
        $GLOBALS[$setting] = null;
    }
    clear_query_cache('featured_collections');
    foreach ([
        [['j*'], $resources],
        [['j*', 'J'], array_slice($resources, 0, 3)],
        [["j{$category}", 'J'], array_slice($resources, 0, 2)],
        [["j{$category}", "-j{$subcategory}", 'J'], [$resources[0]]],
        [['j*', "-j{$subcategory}", 'J'], [$resources[0], $resources[2]]],
        [['J'], []],
        [['j*', 'J'], array_slice($resources, 0, 3)],
    ] as [$permissions, $expected]) {
        $GLOBALS['userpermissions'] = ['s', 'f*', ...$permissions];
        $results = do_search(NODE_TOKEN_PREFIX . $node);
        expect(array_column((array) $results, 'ref'))->toEqualCanonicalizing($expected);
    }

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'enable_themes' => true]);
    $groups = [
        ['all', 'j*', true, true],
        ['selected', "j{$category}", false, true],
        ['exception', "j*,-j{$subcategory}", true, false],
    ];
    setup_user(get_user($owner));
    foreach ($groups as [$role, $permissions, $sees_other, $sees_child]) {
        $group = $fixtures->group($role . $id, 's,g,f*,' . $permissions);
        $headers = $server->signInFixtureUser($fixtures->user('browser' . $role . $id, $group));
        foreach (
            [
            [0, ['Mountains ' . $id => true, 'Seasons ' . $id => $sees_other]],
            [$category, ['Cuillin ' . $id => $sees_child]],
            ] as [$parent, $titles]
        ) {
            $page = $server->request('/pages/collections_featured.php?parent=' . $parent, headers: $headers);
            expect($page['status'])->toBe(200);
            $document = new DOMDocument();
            $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            foreach ($titles as $title => $visible) {
                $count = (new DOMXPath($document))->query('//a[.//h2[normalize-space(.)="' . $title . '"]]');
                expect($count->length > 0)->toBe($visible, $role . ' / ' . $title);
            }
        }
    }
});

it('filters public and featured collection searches by name, date, type and owner group', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $owner = (int) $GLOBALS['userref'];
    $outsider = $fixtures->user('collectionreader' . $id, $fixtures->group('Unrelated group ' . $id, 's'));
    $public = $fixtures->collection($owner, 'Alpha ' . $id, 0, 0, 0, true);
    $outside = $fixtures->collection($outsider, 'Beta ' . $id, 0, 0, 0, true);
    $private = $fixtures->collection($outsider, 'Private ' . $id);
    $category = $fixtures->collection($owner, 'Category ' . $id);
    $featured = $fixtures->collection($owner, 'Gallery ' . $id);
    foreach ([$category => 0, $featured => $category] as $ref => $parent) {
        save_collection($ref, ['featured_collections_changes' => [
            'update_parent' => $parent, 'force_featured_collection_type' => true,
        ]]);
    }
    save_collection($featured, ['created' => '2021-09-01 00:00:00', 'name' => 'Gallery ' . $id]);
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($first, $public))->toBeTrue()
        ->and(add_resource_to_collection($second, $public))->toBeTrue()
        ->and(add_resource_to_collection($first, $featured))->toBeTrue();
    $GLOBALS['public_collections_confine_group'] = false;
    $scope = 'collectiontitle:*' . $id;
    $search = static fn (bool $exclude_featured, bool $exclude_public, bool $override = false): array =>
        search_public_collections(
            $scope,
            exclude_themes: $exclude_featured,
            exclude_public: $exclude_public,
            include_resources: true,
            override_group_restrict: $override
        );
    expect(array_column($search(true, false), 'ref'))->toBe([$public, $outside])
        ->and(array_column($search(false, true), 'ref'))->toBe([$featured])
        ->and(array_column($search(true, true), 'ref'))->toBe([$public, $outside]);
    expect(array_map('intval', array_column($search(false, false), 'count', 'ref')))
        ->toBe([$public => 2, $outside => 0, $featured => 1]);
    expect(array_column(search_public_collections('A'), 'ref'))->toContain($public)
        ->not->toContain($outside, $private);
    $dated = search_public_collections($scope . ' basicyear:2021', exclude_themes: false);
    expect(array_column($dated, 'ref'))->toBe([$featured]);

    $GLOBALS['public_collections_confine_group'] = true;
    expect(array_column($search(false, false), 'ref'))->toBe([$public, $featured])
        ->and(array_column($search(false, false, true), 'ref'))->toBe([$public, $outside, $featured]);
});
