<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['tempdir', 'query_cache_enabled', 'query_cache_already_completed_this_time']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('limits hierarchy data to navigable featured collections and saves only a CSRF-protected preference', function () use (
    &$fixtures,
): void {
    $user = (int) $GLOBALS['userref'];
    $suffix = generateRandomTestID(10);
    $root = $fixtures->collection($user, 'Hierarchy root ' . $suffix);
    $category = $fixtures->collection($user, 'Hierarchy category ' . $suffix);
    $leaf = $fixtures->collection($user, 'Hierarchy collection ' . $suffix);
    $denied = $fixtures->collection($user, 'Hierarchy denied ' . $suffix);
    $below_denied = $fixtures->collection($user, 'Hierarchy denied child ' . $suffix);
    $outside = $fixtures->collection($user, 'Hierarchy outside ' . $suffix);
    foreach ([$root => 0, $category => $root, $leaf => $root, $denied => $root,
        $below_denied => $denied, $outside => 0] as $ref => $parent) {
        save_collection($ref, ['featured_collections_changes' => [
            'update_parent' => $parent, 'force_featured_collection_type' => true,
        ]]);
    }
    expect(add_resource_to_collection($fixtures->resource(1, 0), $leaf))->toBeTrue();
    save_collection($leaf, ['tile_text_only' => 1, 'description' => '']);
    save_collection($category, ['tile_text_only' => 1, 'description' => '   ']);
    sql_reorder_records('collection', [$leaf, $denied, $category]);
    $group = $fixtures->group('Hierarchy readers ' . $suffix, "s,f*,j{$root},-j{$denied}");
    $reader = $fixtures->user('hierarchy_reader_' . $suffix, $group);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'enable_themes' => true, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($reader);
    $endpoint = '/pages/ajax/featured_collection_hierarchy.php';
    $response = $server->request($endpoint . '?open=1', headers: $headers);
    expect($response['status'])->toBe(200);
    $tree = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR)['data'];
    expect(array_column($tree[0], 0))->toBe([$root])
        ->and(array_column($tree[$root], 0))->toBe([$leaf, $category])
        ->and($tree[$root][0][2])->toContain('search=%21collection' . $leaf)
        ->and($tree[$root][0][2])->toContain('featured_navigation=1')
        ->and($tree[$root][1][2])->toContain('parent=' . $category)
        ->and($tree)->not->toHaveKey($denied);
    $preference = ['user' => $reader];
    $name = 'featured_collection_hierarchy_open';
    expect(get_config_option($preference, $name, $value, false))->toBeFalse();
    expect($server->request($endpoint, ['open' => '1'], $headers)['status'])->toBe(400);
    expect(get_config_option($preference, $name, $value, false))->toBeFalse();
    $page = $server->request('/pages/collections_featured.php?parent=' . $root, headers: $headers);
    expect($page['body'])->toContain('<p>Hierarchy collection ' . $suffix . '</p>')
        ->toContain('<p>Hierarchy category ' . $suffix . '</p>');
    $token_name = $GLOBALS['CSRF_token_identifier'];
    expect(preg_match('/token: \{' . preg_quote($token_name, '/') . ': "([^"]+)"\}/', $page['body'], $token))
        ->toBe(1);
    $csrf = [$token_name => $token[1]];
    expect($server->request($endpoint, ['open' => '1', $GLOBALS['CSRF_token_identifier'] => 'invalid'], $headers)['status'])
        ->toBe(400);
    expect($server->request($endpoint, ['open' => '1'] + $csrf, $headers)['status'])->toBe(200);
    expect(get_config_option($preference, $name, $value, false))->toBeTrue()->and((bool) $value)->toBeTrue();
});

it('reports direct resource and child flags without changing featured collection ordering', function () use (
    &$fixtures,
): void {
    $suffix = generateRandomTestID(12);
    $user = (int) $GLOBALS['userref'];
    $parent = $fixtures->collection($user, "FC tile parent {$suffix}");
    $category = $fixtures->collection($user, "FC tile category {$suffix}");
    $leaf = $fixtures->collection($user, "FC tile leaf {$suffix}");
    $grandchild = $fixtures->collection($user, "FC tile grandchild {$suffix}");
    $resource = $fixtures->resource(1, 0);

    foreach ([$parent => 0, $category => $parent, $leaf => $parent, $grandchild => $category] as $ref => $parent_ref) {
        save_collection($ref, [
            'featured_collections_changes' => [
                'update_parent' => $parent_ref,
                'force_featured_collection_type' => true,
            ],
        ]);
    }
    expect(add_resource_to_collection($resource, $leaf))->toBeTrue();
    sql_reorder_records('collection', [$category, $leaf]);

    $all_featured = array_column(get_all_featured_collections(), null, 'ref');
    expect($all_featured)->toHaveKeys([$parent, $category, $leaf, $grandchild])
        ->and((int) $all_featured[$parent]['has_resources'])->toBe(0)
        ->and((int) $all_featured[$parent]['has_children'])->toBe(1)
        ->and((int) $all_featured[$category]['has_resources'])->toBe(0)
        ->and((int) $all_featured[$category]['has_children'])->toBe(1)
        ->and((int) $all_featured[$leaf]['has_resources'])->toBe(1)
        ->and((int) $all_featured[$leaf]['has_children'])->toBe(0)
        ->and((int) $all_featured[$grandchild]['has_resources'])->toBe(0)
        ->and((int) $all_featured[$grandchild]['has_children'])->toBe(0);

    $children = get_featured_collections($parent, ['access_control' => false]);
    expect(array_column($children, 'ref'))->toBe([$category, $leaf])
        ->and((int) $children[0]['has_resources'])->toBe(0)
        ->and((int) $children[0]['has_children'])->toBe(1)
        ->and((int) $children[1]['has_resources'])->toBe(1)
        ->and((int) $children[1]['has_children'])->toBe(0);

    $tile_data = get_featured_collection_tile_data($parent, 0, null);
    expect(array_column($tile_data['featured'], 'ref'))->toBe([$category, $leaf])
        ->and($tile_data['smart'])->toBe([]);
});

it('creates nested featured categories from the plus tile and publishes a collection through its edit form', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $user = $fixtures->user('featured_publisher_' . $id, 3);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'enable_themes' => true, 'disable_daily_stat' => true]);
    $headers = $server->signInFixtureUser($user);
    $browse = '/pages/collections_featured.php';
    $xpath = static function (array $page): DOMXPath {
        expect($page['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($document);
    };

    $parent = 0;
    $levels = [];
    foreach (['Library', 'Photographs', 'Portraits'] as $label) {
        $category = $server->request($browse . '?parent=' . $parent, headers: $headers);
        $plus = '//a[contains(@class,"featured-collection-action-tile") and contains(@href,"cta=true")]';
        $create_url = $xpath($category)->evaluate('string(' . $plus . '/@href)');
        expect($create_url)->toStartWith($browse . '?');
        $form = $server->request($create_url, headers: $headers);
        $selector = '//form[@id="new_collection_form"]';
        $action = $xpath($form)->evaluate('string(' . $selector . '/@action)');
        $hidden = LocalTestServer::hiddenFields($form['body'], $selector);
        expect($hidden['parent'])->toBe((string) $parent)->and($hidden['call_to_action_tile'])->toBe('true');
        $name = $label . ' ' . $id;
        $created = $server->request($action, ['name' => $name] + $hidden, $headers);
        $ref = (int) ps_value('SELECT ref AS value FROM collection WHERE user = ? AND name = ?', ['i', $user, 's', $name], 0);
        expect($ref)->toBeGreaterThan(0);
        $fixtures->trackCollection($ref);
        expect($created['status'])->toBe(302)->and((int) get_collection($ref)['parent'])->toBe($parent)
            ->and((int) get_collection($ref)['type'])->toBe(COLLECTION_TYPE_FEATURED);
        $levels[] = $ref;
        $parent = $ref;
    }

    [$root, $middle, $leaf] = $levels;
    $list = $browse . '?parent=' . $middle;
    $leaf_tile = '//a[contains(@class,"FeaturedSimpleTile") and .//h2[normalize-space(.)="Portraits ' . $id . '"]]';
    $empty = $xpath($server->request($list, headers: $headers));
    expect($empty->evaluate('string(' . $leaf_tile . '/@href)'))->toBe($browse . '?parent=' . $leaf);
    $ref = $fixtures->resource(1, 0, $user);
    $selected = $server->request('/pages/collections.php?collection=' . $leaf, headers: $headers);
    unset($GLOBALS['udata_cache'][$user]);
    expect($selected['status'])->toBe(200)->and((int) get_user($user)['current_collection'])->toBe($leaf);
    $view = $xpath($server->request('/pages/search.php?display=thumbs&search=!list' . $ref, headers: $headers));
    $link = '//a[contains(@class,"addToCollection") and @data-resource-ref="' . $ref . '"]';
    $csrf = $view->evaluate('string(' . $link . '/@data-api-native-csrf)');
    expect($csrf)->not->toBeEmpty();
    $query = http_build_query(['function' => 'add_resource_to_collection', 'resource' => $ref, 'collection' => $leaf]);
    $post = ['authmode' => 'native', 'query' => $query] + json_decode($csrf, true, flags: JSON_THROW_ON_ERROR);
    $added = $server->request('/api/index.php', $post, $headers);
    expect($added['status'])->toBe(200)->and(json_decode($added['body'], true, flags: JSON_THROW_ON_ERROR))->toBeTrue();
    $populated = $xpath($server->request($list, headers: $headers));
    $leaf_url = $populated->evaluate('string(' . $leaf_tile . '/@href)');
    parse_str((string) parse_url($leaf_url, PHP_URL_QUERY), $query);
    expect(parse_url($leaf_url, PHP_URL_PATH))->toBe('/pages/search.php')
        ->and($query['search'])->toBe('!collection' . $leaf);
    $resources = $xpath($server->request($leaf_url, headers: $headers));
    expect($resources->query('//*[@id="ResourceShell' . $ref . '"]'))->toHaveCount(1);

    $name = 'Published catalogue ' . $id;
    $existing = $fixtures->collection($user, $name);
    $edit = '/pages/collection_edit.php?ref=' . $existing;
    $form = $server->request($edit, headers: $headers);
    $selector = '//form[@id="collectionform"]';
    $change = static function (array $page, array $values) use ($server, $edit, $headers, $name, $selector): array {
        $fields = LocalTestServer::hiddenFields($page['body'], $selector);
        return $server->request($edit, $values + ['name' => $name, 'public' => 1, 'redirect' => ''] + $fields, $headers);
    };
    $published = $change($form, []);
    expect((int) get_collection($existing)['type'])->toBe(COLLECTION_TYPE_PUBLIC);
    $category_option = '//select[@name="selected_featured_collection_category_0"]/option[@value="' . $root . '"]';
    expect($xpath($published)->query($category_option))->toHaveCount(1);
    $featured = $change($published, ['update_parent' => 'true', 'selected_featured_collection_category_0' => $root]);
    expect($featured['status'])->toBe(200)
        ->and((int) get_collection($existing)['type'])->toBe(COLLECTION_TYPE_FEATURED)
        ->and((int) get_collection($existing)['parent'])->toBe($root);
    $children = $xpath($server->request($browse . '?parent=' . $root, headers: $headers));
    $new_tile = '//a[contains(@class,"FeaturedSimpleTile") and .//h2[normalize-space(.)="' . $name . '"]]';
    expect($children->query($new_tile))->toHaveCount(1);
});

it('shows the selected featured collection cover and keeps the most popular image first in a multi-image tile', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $name = 'Featured covers ' . $id;
    $user = $fixtures->user('featured_covers_' . $id, 3);
    $parent = $fixtures->collection($user, 'Cover gallery ' . $id);
    $collection = $fixtures->collection($user, $name);
    foreach ([$parent => 0, $collection => $parent] as $child => $category) {
        save_collection($child, ['featured_collections_changes' => [
            'update_parent' => $category, 'force_featured_collection_type' => true,
        ]]);
    }
    $by_hits = [];
    foreach ([90, 10, 70, 100] as $hits) {
        $ref = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        foreach (['pre', 'thm'] as $size) {
            expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, $size, true, 'jpg')))->toBeTrue();
        }
        ps_query('UPDATE resource SET hit_count = ? WHERE ref = ?', ['i', $hits, 'i', $ref]);
        $by_hits[$hits] = $ref;
    }

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'enable_themes' => true,
        'themes_simple_images' => true, 'hide_real_filepath' => true,
    ]);
    $headers = $server->signInFixtureUser($user);
    $edit = '/pages/collection_edit.php?ref=' . $collection;
    $image_source = '/pages/ajax/featured_collection_image.php?node=' . $collection;
    $form = $server->request($edit, headers: $headers);
    $modes = $GLOBALS['FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS'];
    foreach (
        [
        'most_popular_image' => [$by_hits[100]],
        'manual' => [$by_hits[10]],
        'most_popular_images' => [$by_hits[100], $by_hits[90], $by_hits[70]],
        ] as $mode => $expected
    ) {
        $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="collectionform"]');
        $document = new DOMDocument();
        $document->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $option = '//select[@name="thumbnail_selection_method"]/option[@value="' . $modes[$mode] . '"]';
        expect((new DOMXPath($document))->query($option))->toHaveCount(1);
        $form = $server->request($edit, [
            'name' => $name, 'public' => 1, 'redirect' => '', 'thumbnail_selection_method' => $modes[$mode],
            'bg_img_resource_ref' => $mode === 'manual' ? $by_hits[10] : '',
        ] + $fields, $headers);
        expect($form['status'])->toBe(200)
            ->and((int) get_collection($collection)['thumbnail_selection_method'])->toBe($modes[$mode]);
        $tile_selector = '//a[contains(@class,"FeaturedSimpleTile") and .//h2[normalize-space(.)="' . $name . '"]]';
        foreach ([$image_source => '', '/pages/collections_featured.php?parent=' . $parent => $tile_selector] as $url => $container) {
            $tile = $server->request($url, headers: $headers);
            expect($tile['status'])->toBe(200);
            $document->loadHTML($tile['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $images = (new DOMXPath($document))->query($container . '//img[@data-preview-src]');
            $actual = [];
            foreach ($images as $image) {
                $preview = parse_url($image->getAttribute('data-preview-src'));
                expect($preview['path'])->toBe('/pages/download.php');
                parse_str($preview['query'], $params);
                expect($params['size'])->toBe($actual === [] ? 'pre' : 'thm');
                $actual[] = (int) $params['ref'];
            }
            expect($actual)->toBe($expected, $mode);
        }
    }
});

it('refreshes a cached hierarchy after a rename, reorder or membership change', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/api_functions.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/api_bindings.php';

    $owner = (int) $GLOBALS['userref'];
    $parent = $fixtures->collection($owner, 'Cached parent');
    $first = $fixtures->collection($owner, 'First');
    $second = $fixtures->collection($owner, 'Second');
    foreach ([$parent => 0, $first => $parent, $second => $parent] as $ref => $category) {
        save_collection($ref, ['featured_collections_changes' => [
            'update_parent' => $category, 'force_featured_collection_type' => true,
        ]]);
    }
    $resource = $fixtures->resource(1, 0);
    $cache = get_temp_dir(false, 'hierarchy-' . generateRandomTestID(10));
    $fixtures->onCleanup(static fn () => rcRmdir($cache));
    $GLOBALS['tempdir'] = $cache;
    $GLOBALS['query_cache_enabled'] = true;
    $read = static function () use ($parent): array {
        // Each page request can read and populate the shared query cache again.
        $GLOBALS['query_cache_already_completed_this_time'] = [];
        return featured_collection_hierarchy_links()[$parent];
    };
    expect(api_reorder_featured_collections([$first, $second]))->toBeTrue()
        ->and(array_column($read(), 0))->toBe([$first, $second])
        ->and(glob($cache . '/querycache/featured_collections_*.json'))->not->toBeEmpty();
    save_collection($first, ['name' => 'Renamed']);
    expect($read()[0][1])->toBe('Renamed');
    expect(api_reorder_featured_collections([$second, $first]))->toBeTrue()
        ->and(array_column($read(), 0))->toBe([$second, $first]);
    expect(add_resource_to_collection($resource, $first))->toBeTrue()
        ->and($read()[1][2])->toContain('search=%21collection' . $first);
    expect(remove_resource_from_collection($resource, $first))->toBeTrue()
        ->and($read()[1][2])->toContain('parent=' . $first);
});
