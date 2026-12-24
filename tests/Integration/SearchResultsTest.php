<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['index_contributed_by']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('finds dates inside a requested range and excludes dates outside it', function (
    string $from,
    string $to,
    array $expected,
) use (&$fixtures): void {
    $name = 'rangedate' . generateRandomTestID(8);
    $field = $fixtures->field('Range search date', 0, FIELD_TYPE_DATE_AND_OPTIONAL_TIME, $name);
    $resources = [];
    $errors = [];
    foreach (['1985-07-15', '1999-12-31', '2015-03-08'] as $value) {
        $resource = $fixtures->resource(1, 0);
        expect(update_field($resource, $field, $value, $errors))->toBeTrue();
        $resources[] = $resource;
    }

    $result = do_search("{$name}:rangestart{$from}end{$to}");
    $ids = is_array($result) ? array_column($result, 'ref') : [];
    expect($ids)->toEqualCanonicalizing(array_map(static fn (int $index): int => $resources[$index], $expected));
})->with([
    'all dates' => ['1970-02-02', '2016-09-06', [0, 1, 2]],
    'no dates' => ['1975-03-25', '1982-02-04', []],
    'some dates' => ['1976-06-01', '2000-01-02', [0, 1]],
]);

it('can narrow search results to populated or empty metadata', function () use (&$fixtures): void {
    $field = $fixtures->field('Presence to test');
    $populated = $fixtures->resource(1, 0);
    $empty = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($populated, $field, 'Present', $errors))->toBeTrue();

    $ids = array_column(do_search("!hasdata{$field}"), 'ref');
    expect($ids)->toContain($populated)->not->toContain($empty);
    $ids = array_column(do_search("!empty{$field}"), 'ref');
    expect($ids)->toContain($empty)->not->toContain($populated);
});

it('can match an uploader by name and returns only their contributions for explicit searches', function () use (&$fixtures): void {
    $username = 'creator' . generateRandomTestID(16);
    $author = $fixtures->user($username);
    $first = $fixtures->resource(1, 0, $author);
    $second = $fixtures->resource(1, 0, $author);
    $decoy = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($second, $GLOBALS['view_title_field'], $username . ' title', $errors))->toBeTrue();

    $GLOBALS['index_contributed_by'] = false;
    expect(array_column(do_search($username), 'ref'))->toBe([$second]);
    $GLOBALS['index_contributed_by'] = true;
    expect(array_column(do_search($username, order_by: 'resourceid', sort: 'ASC'), 'ref'))->toBe([$first, $second]);

    foreach (["!propertiescu:{$author}", "!contributions{$author}"] as $query) {
        expect(array_column(do_search($query), 'ref'))->toEqualCanonicalizing([$first, $second])
            ->not->toContain($decoy);
    }
});

it('follows each contribution link to the current user resources in that workflow state', function () use (
    &$fixtures,
): void {
    $author = $fixtures->user('contributor' . generateRandomTestID(12), 1);
    $expected = [];
    foreach (get_workflow_states() as $state) {
        $expected[$state] = $fixtures->resource(1, $state, $author);
        $fixtures->resource(1, $state);
    }

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'default_display' => 'thumbs', 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($author);
    $page = $server->request('/pages/contribute.php', headers: $headers);
    expect($page['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $links = (new DOMXPath($document))->query('//ul[@class="admin-page-link-grid"]//a[contains(@href, "search.php")]');
    expect($links->length)->toBe(count($expected));

    foreach ($links as $link) {
        $url = $link->getAttribute('href');
        $query = parse_url($url, PHP_URL_QUERY);
        parse_str($query, $params);
        $state = (int) $params['archive'];
        expect($expected)->toHaveKey($state);
        expect(trim($link->textContent))->toContain($GLOBALS['lang']["status{$state}"]);
        $page = $server->request(parse_url($url, PHP_URL_PATH) . '?' . $query, headers: $headers);
        expect($page['status'])->toBe(200);
        $results = new DOMDocument();
        $results->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $cards = (new DOMXPath($results))->query('//*[@id="CentralSpace"]//*[starts-with(@id, "ResourceShell")]');
        expect($cards->length)->toBe(1, "Contributions for workflow state {$state}")
            ->and($cards->item(0)->getAttribute('id'))->toBe('ResourceShell' . $expected[$state]);
        unset($expected[$state]);
    }
});

it('scopes special searches for explicit lists, duplicates, and non-ingested files', function () use (&$fixtures): void {
    $a = $fixtures->resource(1, 0);
    $b = $fixtures->resource(1, 0);
    $c = $fixtures->resource(1, 0);
    $non_ingested = $fixtures->resource(1, 0);
    $field = $fixtures->field('Special search option', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $field, 'Include only this resource', null, 10);
    expect($node)->toBeInt();
    add_resource_nodes($a, [$node]);
    $checksum = generateRandomTestID(32);
    ps_query(
        'UPDATE resource SET file_checksum = ? WHERE ref IN (?, ?, ?)',
        ['s', $checksum, 'i', $a, 'i', $b, 'i', $c]
    );
    ps_query('UPDATE resource SET file_path = ? WHERE ref = ?', [
        's', 'pest-noningested-' . generateRandomTestID(16) . '.jpg', 'i', $non_ingested,
    ]);

    $cases = [
        "!list{$a}" => [$a],
        "!list{$a}:{$b}" => [$a, $b],
        "!list{$a},@@{$node}" => [$a],
        "!list{$b},@@{$node}" => [],
        "!unused,@@{$node}" => [$a],
        "!duplicates{$b}" => [$a, $b, $c],
        "!duplicates{$b},@@{$node}" => [$a],
        '!duplicates' => [$a, $b, $c],
        '!noningested' => [$non_ingested],
    ];
    foreach ($cases as $query => $expected) {
        $result = do_search($query, return_refs_only: true);
        $refs = is_array($result) ? array_column($result, 'ref') : [];
        expect(array_values(array_intersect($refs, [$a, $b, $c, $non_ingested])))->toEqualCanonicalizing($expected);
    }
});

it('searches within geographic bounds and excludes unlocated and out-of-bounds resources', function () use (&$fixtures): void {
    $inside = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    $unlocated = $fixtures->resource(1, 0);
    expect(put_resource_data($inside, ['geo_lat' => 51.5, 'geo_long' => -0.12]))->toBeTrue()
        ->and(put_resource_data($outside, ['geo_lat' => 52.2, 'geo_long' => -0.12]))->toBeTrue();

    $results = array_column(do_search('!geo51bm1t52b0'), 'ref');
    expect($results)->toContain($inside)->not->toContain($outside)->not->toContain($unlocated);
});

it('orders each page and its total for a reader across the available result sorts', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $reader = $fixtures->user('sortreader' . $id, $fixtures->group('Sort readers ' . $id, 's,g,f*'));
    $field = $fixtures->field('Search sort fixture', 0, FIELD_TYPE_CHECK_BOX_LIST, '', true);
    $node = set_node(null, $field, $id, null, 10);
    expect($node)->toBeInt();
    $types = array_column(get_resource_types('1,2,3,4'), 'ref');
    expect($types)->toHaveCount(4);

    // Each sort has its own order so a fallback to resource ID or another key is observable.
    $rows = [
        // Title, type position, date, modified, stars, popularity, search hits, RGB.
        ['Blue',  2, '2019', '2022', 2, 4, 3, [0, 0, 255]],
        ['Cyan',  0, '2017', '2020', 4, 1, 2, [0, 255, 255]],
        ['Red',   3, '2018', '2021', 1, 3, 4, [255, 0, 0]],
        ['Green', 1, '2020', '2019', 3, 2, 1, [0, 255, 0]],
    ];
    $refs = [];
    $errors = [];
    foreach ($rows as [$name, $type, $date, $modified, $stars, $popularity, $hits, $rgb]) {
        $ref = $fixtures->resource($types[$type], 0);
        $refs[$name] = $ref;
        add_resource_nodes($ref, [$node]);
        // Keep the title sort order without indexing bare colour names used by other search fixtures.
        expect(update_field($ref, $GLOBALS['view_title_field'], $name . $id, $errors))->toBeTrue()
            ->and(update_field($ref, $GLOBALS['date_field'], $date . '-06-15', $errors))->toBeTrue();
        $image = imagecreatetruecolor(20, 20);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));
        extract_mean_colour($image, $ref);

        // The live hit-count rollover is site-wide. Seed its published value on the fixture node alone.
        ps_query(
            'UPDATE resource_node SET hit_count = ? WHERE resource = ? AND node = ?',
            ['i', $hits, 'i', $ref, 'i', $node]
        );
        expect(put_resource_data($ref, [
            'rating' => $stars, 'user_rating' => $popularity,
            'access' => $name === 'Red' ? RESOURCE_ACCESS_RESTRICTED : RESOURCE_ACCESS_FULL,
        ]))->toBeTrue();
        // Logging an access change updates modified, so set the fixture date after that operation.
        expect(put_resource_data($ref, ['modified' => $modified . '-01-01 12:00:00']))->toBeTrue();
    }

    $hidden = $fixtures->resource(1, 0);
    add_resource_nodes($hidden, [$node]);
    expect(put_resource_data($hidden, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    setup_user(get_user($reader));
    // A new request starts with empty per-resource caches for the signed-in reader.
    foreach ([...array_values($refs), $hidden] as $ref) {
        unset($GLOBALS['resource_access_cache'][$ref], $GLOBALS['get_resource_data_cache'][$ref]);
    }
    expect(get_resource_access($refs['Red']))->toBe(RESOURCE_ACCESS_RESTRICTED)
        ->and(get_resource_access($hidden))->toBe(RESOURCE_ACCESS_CONFIDENTIAL);

    $query = NODE_TOKEN_PREFIX . $node;
    $random = do_search($query, order_by: 'random');
    expect(array_column($random, 'ref'))->toEqualCanonicalizing(array_values($refs))
        ->and(do_search($query, order_by: 'random', returnsql: true)->sql)->toContain('ORDER BY RAND()');

    $orders = [
        'relevance' => ['Green', 'Cyan', 'Blue', 'Red'],
        'popularity' => ['Cyan', 'Green', 'Red', 'Blue'],
        'rating' => ['Red', 'Blue', 'Green', 'Cyan'],
        'date' => ['Cyan', 'Red', 'Blue', 'Green'],
        'colour' => ['Red', 'Green', 'Blue', 'Cyan'],
        'resourceid' => ['Blue', 'Cyan', 'Red', 'Green'],
        'resourcetype' => ['Cyan', 'Green', 'Blue', 'Red'],
        'modified' => ['Green', 'Cyan', 'Red', 'Blue'],
        'field' . $GLOBALS['view_title_field'] => ['Blue', 'Cyan', 'Green', 'Red'],
    ];
    foreach ($orders as $order => $names) {
        $ascending = array_map(static fn (string $name): int => $refs[$name], $names);
        foreach (['ASC' => $ascending, 'DESC' => array_reverse($ascending)] as $direction => $expected) {
            foreach ([0, 3] as $offset) {
                $page = do_search(
                    $query,
                    order_by: $order,
                    fetchrows: [$offset, 3],
                    sort: $direction
                );
                expect($page['total'])->toBe(count($expected))
                    ->and(array_column($page['data'], 'ref'))->toBe(
                        array_slice($expected, $offset, 3),
                        "{$order} {$direction} at offset {$offset}"
                    );
            }
        }
    }
});

it('paginates search previews and returns matching thumbnail URLs and totals', function () use (&$fixtures): void {
    $term = 'thumbnailresults' . generateRandomTestID(12);
    $file = testFixture('Images/image_1.jpg');
    $resources = [];
    $errors = [];
    for ($i = 0; $i < 8; $i++) {
        $ref = $fixtures->resource(1, 0);
        expect(copy($file, get_resource_path($ref, true, 'thm', true, 'jpg')))->toBeTrue();
        ps_query(
            'UPDATE resource SET has_image = ?, preview_extension = ? WHERE ref = ?',
            ['i', RESOURCE_PREVIEWS_ALL, 's', 'jpg', 'i', $ref]
        );
        expect(update_field($ref, $GLOBALS['view_title_field'], $term, $errors))->toBeTrue();
        $resources[] = $ref;
    }
    $find = static fn (int|array|string $rows): array|string =>
        search_get_previews($term, order_by: 'ref', fetchrows: $rows, sort: 'ASC', getsizes: ['thm']);
    $assert_urls = static function (array $data): void {
        foreach ($data as $result) {
            expect($result['url_thm'])->toBe(get_resource_path($result['ref'], false, 'thm'));
        }
    };
    $all = $find(-1);
    expect(array_column($all, 'ref'))->toBe($resources);
    $assert_urls($all);
    $limited = array_values(array_filter($find(3), 'is_array'));
    expect(array_column($limited, 'ref'))->toBe(array_slice($resources, 0, 3));
    $assert_urls($limited);

    foreach ([[[0, 3], 0, 3], [[6, 5], 6, 2], ['2,3', 2, 3], ['2,', 2, 0], [',4', 0, 4]] as [$rows, $offset, $count]) {
        $results = $find($rows);
        expect($results['total'])->toBe(count($resources))
            ->and(array_column($results['data'], 'ref'))->toBe(array_slice($resources, $offset, $count));
        $assert_urls($results['data']);
    }
    expect($find('foo,5,'))->toBe('');
});

it('limits search-preview URLs to permitted sizes and watermarked files', function () use (&$fixtures): void {
    $suffix = generateRandomTestID(12);
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $title = 'previewaccess' . $suffix;
    $errors = [];
    expect(update_field($resource, $GLOBALS['view_title_field'], $title, $errors))->toBeTrue();
    expect(put_resource_data($resource, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
    $image = testFixture('Images/image_1.jpg');
    foreach (['scr', 'thm'] as $size) {
        expect(copy($image, get_resource_path($resource, true, $size, true, 'jpg')))->toBeTrue();
    }
    expect(copy($image, get_resource_path($resource, true, 'thm', true, 'jpg', true, 1, true)))->toBeTrue();

    $previous_size = ps_value('SELECT allow_restricted AS value FROM preview_size WHERE id = ?', ['s', 'scr'], 0);
    $previous_watermark = $GLOBALS['watermark'];
    $previous_open = $GLOBALS['watermark_open_search'];
    $previous_hide = $GLOBALS['hide_real_filepath'];
    $previous_user = get_user($GLOBALS['userref']);
    $fixtures->onCleanup(static function () use (
        $previous_size, $previous_watermark, $previous_open, $previous_hide, $previous_user
    ): void {
        ps_query('UPDATE preview_size SET allow_restricted = ? WHERE id = ?', ['i', $previous_size, 's', 'scr']);
        clear_query_cache('schema');
        $GLOBALS['watermark'] = $previous_watermark;
        $GLOBALS['watermark_open_search'] = $previous_open;
        $GLOBALS['hide_real_filepath'] = $previous_hide;
        setup_user($previous_user);
    });
    ps_query('UPDATE preview_size SET allow_restricted = 0 WHERE id = ?', ['s', 'scr']);
    clear_query_cache('schema');
    $GLOBALS['watermark'] = 'watermark.jpg';
    $GLOBALS['watermark_open_search'] = true;
    $group = $fixtures->group('Preview readers ' . $suffix, 's,g,f*,w');
    $reader = $fixtures->user('previewreader' . $suffix, $group);
    setup_user(get_user($reader));
    $GLOBALS['get_resource_data_cache'] = [];
    expect(get_resource_access($resource))->toBe(RESOURCE_ACCESS_RESTRICTED)
        ->and(resource_download_allowed($resource, 'thm', 1))->toBeTrue()
        ->and(file_exists(get_resource_path($resource, true, 'thm', false, 'jpg', true, 1, true)))->toBeTrue();

    $results = search_get_previews($title, getsizes: ['scr', 'thm']);
    $row = current(array_filter($results, static fn ($result) => is_array($result) && $result['ref'] === $resource));
    expect($row)->toBeArray()
        ->not->toHaveKey('url_scr')
        ->toHaveKey('url_thm')
        ->and($row['url_thm'])->toBe(get_resource_path($resource, false, 'thm', false, 'jpg', true, 1, true));
    $api_results = api_search_get_previews($title, getsizes: 'scr,thm');
    $api_row = current(array_filter($api_results, static fn ($result) => is_array($result) && $result['ref'] === $resource));
    expect($api_row)->toBeArray()->not->toHaveKey('url_scr')
        ->toHaveKey('url_thm');
    $GLOBALS['hide_real_filepath'] = true;
    $guarded = api_search_get_previews($title, getsizes: 'scr,thm');
    $guarded_row = current(array_filter($guarded, static fn ($result) => is_array($result) && $result['ref'] === $resource));
    expect($guarded_row)->toBeArray()->not->toHaveKey('url_scr')
        ->and($guarded_row['url_thm'])->toContain('/pages/download.php');
});

it('links search card actions to the selected resource and honours user and collection context', function () use (
    &$fixtures,
): void {
    $id = generateRandomTestID(12);
    $admin = $fixtures->user('cardadmin' . $id, 3);
    $reader = $fixtures->user('cardreader' . $id, $fixtures->group('Card readers ' . $id, 's,g,f*,D'));
    $ref = $fixtures->resource(1, 0);
    $collection = $fixtures->collection($admin, 'Card collection ' . $id);
    expect(add_resource_to_collection($ref, $collection))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $settings = ['baseurl' => $server->url, 'collection_commenting' => true, 'session_autologout' => false];
    $server->configure(['allow_share' => true] + $settings);
    $owner = $server->signInFixtureUser($admin);
    $viewer = $server->signInFixtureUser($reader);
    $card = static function (string $search, array $headers) use ($server, $ref): DOMXPath {
        $query = http_build_query(['search' => $search, 'display' => 'thumbs']);
        $response = $server->request('/pages/search.php?' . $query, headers: $headers);
        expect($response['status'])->toBe(200);
        $doc = new DOMDocument();
        $doc->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        expect($xpath->evaluate('count(//*[@id="ResourceShell' . $ref . '"])'))->toBe(1.0);
        return $xpath;
    };
    $action = static fn (string $name): string => '//*[@id="ResourceShell' . $ref . '"]//*[@data-action="' . $name . '"]';
    $search = '!list' . $ref;
    $actions = $card($search, $owner);
    expect($actions->evaluate('count(' . $action('collection-comment') . ')'))->toBe(0.0);
    foreach (['edit' => "resource-edit-form-{$ref}", 'share' => 'resourceshareform'] as $name => $form_id) {
        $url = $actions->evaluate('string(' . $action($name) . '/@data-url)');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        expect((int) $params['ref'])->toBe($ref);
        $headers = $owner;
        if ($name === 'edit') {
            $headers[] = 'X-Modal-Request: 1';
            $overlay = $server->request($url, headers: $headers);
            expect($overlay['status'])->toBe(200);
            $doc = new DOMDocument();
            $doc->loadHTML($overlay['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $url = (new DOMXPath($doc))->evaluate('string(//@data-resource-initial-content-url)');
            expect($url)->toStartWith('/pages/view/edit.php?');
        }
        $target = $server->request($url, headers: $headers);
        expect($target['status'])->toBe(200)->and($target['body'])->toContain('id="' . $form_id . '"');
    }
    $restricted = $card($search, $viewer);
    expect($restricted->evaluate('count(' . $action('edit') . ')'))->toBe(0.0)
        ->and($restricted->evaluate('count(' . $action('delete') . ')'))->toBe(0.0);

    $actions = $card('!collection' . $collection, $owner);
    $url = $actions->evaluate('string(' . $action('collection-comment') . '/@data-url)');
    expect($url)->toStartWith('/pages/collection_comment.php?');
    $form = $server->request($url, headers: $owner);
    expect($form['status'])->toBe(200);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action,"collection_comment.php")]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $saved = $server->request($url, ['comment' => $id] + $fields, $owner);
    expect($saved['status'])->toBe(302)->and(get_collection_resource_comment($ref, $collection)['comment'])->toBe($id);

    $server->configure(['allow_share' => false] + $settings);
    expect($card($search, $owner)->evaluate('count(' . $action('share') . ')'))->toBe(0.0);
});

it('applies the resource ID and property prefixes assembled by Advanced Search', function (
    bool $with_extension,
    array $expected_indexes,
) use (&$fixtures): void {
    $scope = 'catalogue' . generateRandomTestID(12);
    $refs = [];
    foreach (['jpg', 'png', 'jpg', 'jpg'] as $index => $extension) {
        $ref = $fixtures->resource(1, 0, -1, '', $extension);
        $refs[] = $ref;
        if ($index < 3) {
            expect(update_field($ref, $GLOBALS['view_title_field'], $scope))->toBeTrue();
        }
    }
    $post = $_POST;
    try {
        $_POST = ['resourceids' => "$refs[0] $refs[1]", 'allfields' => $scope];
        if ($with_extension) {
            $_POST['media_fileextension'] = 'jpg';
        }
        $query = search_form_to_search_query([]);
    } finally {
        $_POST = $post;
    }
    $expected = array_map(static fn (int $i): int => $refs[$i], $expected_indexes);
    foreach ([[0, 0], [0, 1], [1, 1], [2, 1]] as [$offset, $limit]) {
        $page = do_search($query, order_by: 'resourceid', sort: 'asc', fetchrows: [$offset, $limit]);
        expect((int) $page['total'])->toBe(count($expected))
            ->and(array_column($page['data'], 'ref'))->toBe(array_slice($expected, $offset, $limit));
    }
})->with([
    'J1 IDs with a qualifying word' => [false, [0, 1]],
    'J2 property before IDs with a qualifying word' => [true, [0, 2]],
]);

it('recognises legacy date form inputs as search text', function (): void {
    $post = $_POST;
    try {
        $_POST = ['startdate' => '2024-01-01', 'enddate' => '2024-12-31'];
        $search = search_form_to_search_query([]);
    } finally {
        $_POST = $post;
    }
    // Suggestions depend on keywords left by other searches. The form does not emit a date-field range.
    expect($search)->toBe('startdate:2024-01-01, enddate:2024-12-31')
        ->and(do_search($search))->toBeString();
});

it('keeps map points in page order and skips missing coordinates within the cap', function () use (&$fixtures): void {
    $left = $fixtures->resource(1, 0);
    $right = $fixtures->resource(2, 0);
    $missing = $fixtures->resource(1, 0);
    expect(put_resource_data($left, ['geo_lat' => 51.5, 'geo_long' => -0.12]))->toBeTrue()
        ->and(put_resource_data($right, ['geo_lat' => -30.5, 'geo_long' => 0]))->toBeTrue();
    $results = [['ref' => $right], ['ref' => $missing], ['ref' => $left]];
    expect(iterator_to_array(search_map_markers($results, 2)))->toBe([0 => [0.0, -30.5, $right, 2]])
        ->and(iterator_to_array(search_map_markers($results, 0)))->toBe([
            0 => [0.0, -30.5, $right, 2],
            2 => [-0.12, 51.5, $left, 1],
        ]);
});
