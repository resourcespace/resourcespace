<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/dash_functions.php';

it('rejects active markup supplied as a dashboard graph preview path', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'home_dash' => true]);
        $user = $fixtures->user('graphpreview' . generateRandomTestID(12), 3);
        $headers = $server->signInFixtureUser($user);
        $path = '/pages/ajax/dash_tile_preview.php?'
            . http_build_query([
                'tltype' => 'conf',
                'tlstyle' => 'analytics',
                'data' => '<svg onload="globalThis.rsGraphPreviewProbe=true">',
            ]);

        $response = $server->request($path, headers: $headers);
        expect($response['body'])->not->toContain('<svg', 'onload=');

        $valid = '/pages/ajax/dash_tile_preview.php?'
            . http_build_query([
                'tltype' => 'conf',
                'tlstyle' => 'analytics',
                'data' => 'pages/team/ajax/graph.php?type=summary',
            ]);
        $response = $server->request($valid, headers: $headers);
        expect($response['body'])->toContain('tile-summary');
    } finally {
        $fixtures->cleanUp();
    }
});

it('creates a tile from its management or analytics link and displays it on the dashboard', function (
    string $source,
    string $match,
    string $type,
    string $style
): void {
    $fixtures = new IntegrationFixtures();
    try {
        $id = generateRandomTestID(12);
        $user = $fixtures->user('tileeditor' . $id, 3);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure([
            'baseurl' => $server->url, 'home_dash' => true, 'managed_home_dash' => false, 'session_autologout' => false,
        ]);
        $headers = $server->signInFixtureUser($user);
        if ($style === 'analytics') {
            ps_query('INSERT INTO user_report (user, name, params) VALUES (?, ?, ?)', [
                'i', $user, 's', 'Fixture ' . $id, 's', serialize([]),
            ]);
            $report = sql_insert_id();
            $fixtures->onCleanup(static fn () => ps_query('DELETE FROM user_report WHERE ref = ?', ['i', $report]));
            $source = generateURL($source, [
                'report' => $report, 'type' => $match, 'activity_type' => 'Resource view', 'n' => 1,
            ]);
            $selector = '//a[@class="ReportAddToDash"]';
        } else {
            $selector = '//a[contains(@href, "dash_tile.php?") and contains(@href, "' . $match . '")]';
        }
        $page = $server->request($source, headers: $headers);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $href = (new DOMXPath($document))->evaluate('string(' . $selector . '/@href)');
        expect($href)->not->toBeEmpty();
        $path = parse_url($href, PHP_URL_PATH) . '?' . parse_url($href, PHP_URL_QUERY);
        parse_str(parse_url($href, PHP_URL_QUERY), $options);
        expect($options['tltype'])->toBe($type);
        $page = $server->request($path, headers: $headers);
        $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="create_dash"]');
        expect($form)->toHaveKeys(['tltype', 'submitdashtile']);
        $title = 'Tile ' . $id;
        $note = $options['freetext'] ?? '';
        if ($type === 'ftxt') {
            $note = 'Important dates ' . $id;
        }
        $saved = $server->request($path, array_replace($form, [
            'title' => $title, 'freetext' => $note, 'link' => $options['link'] ?? '',
            'tlstyle' => $style, 'tile_audience' => 'false', 'default_order_by' => 'append',
        ]), $headers);
        $tiles = ps_array('SELECT ref AS value FROM dash_tile WHERE title = ?', ['s', $title]);
        foreach ($tiles as $tile) {
            $fixtures->onCleanup(static fn () => delete_dash_tile($tile, true, true));
        }
        expect($saved['status'])->toBe(302)->and($tiles)->toHaveCount(1);
        $tile = get_tile($tiles[0]);
        expect($tile['txt'])->toBe($note)->and($tile['url'])->toContain('tltype=' . $type);
        if ($style === 'analytics') {
            parse_str(parse_url($tile['url'], PHP_URL_QUERY), $tile_params);
            parse_str(parse_url($tile_params['data'], PHP_URL_QUERY), $graph);
            expect($graph['type'])->toBe($match)->and($graph['activity_type'])->toBe('Resource view');
            $render = $server->request('/' . $tile['url'] . '&tile=' . $tiles[0], headers: $headers);
            $chart = match ($match) {
                'line' => 'tile-line-graph',
                'piegroup' => 'tile-pie-graph',
                'summary' => 'tile-summary',
            };
            expect($render['body'])->toContain($chart, $title);
        }
        $home = $server->request('/pages/home.php', headers: $headers);
        $document->loadHTML($home['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->query('//*[@id="HomePanelContainer"]//a[@tile="' . $tiles[0] . '"]')->length)->toBe(1);
    } finally {
        $fixtures->cleanUp();
    }
})->with([
    'personal text tile' => ['/pages/user/user_dash_admin.php', 'tltype=ftxt', 'ftxt', ''],
    'special text tile' => ['/pages/team/team_dash_tile_special.php', 'tltype=ftxt', 'ftxt', ''],
    'upload tile' => ['/pages/team/team_dash_tile_special.php', 'tlstyle=upld', 'conf', 'upld'],
    'pending submission tile' => ['/pages/team/team_dash_tile_special.php', 'userpendingsubmission', 'conf', 'pend'],
    'analytics group pie' => ['/pages/team/ajax/graph.php', 'piegroup', 'conf', 'analytics'],
    'analytics timeline' => ['/pages/team/ajax/graph.php', 'line', 'conf', 'analytics'],
    'analytics summary' => ['/pages/team/ajax/graph.php', 'summary', 'conf', 'analytics'],
]);

it('renders thumbnail, multi-image and blank layouts for each supported dashboard tile type', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure([
            'baseurl' => $server->url, 'session_autologout' => false, 'enable_themes' => true,
        ]);
        $id = generateRandomTestID(12);
        $owner = $fixtures->user('tilestyles' . $id, 3);
        $headers = $server->signInFixtureUser($owner);
        $category = $fixtures->collection($owner, 'Tile category ' . $id);
        $collection = $fixtures->collection($owner, 'Tile selection ' . $id);
        save_collection($category, ['type' => COLLECTION_TYPE_FEATURED]);
        save_collection($collection, ['featured_collections_changes' => ['update_parent' => $category]]);
        for ($i = 0; $i < 3; $i++) {
            expect(add_resource_to_collection($fixtures->resource(1, 0), $collection))->toBeTrue();
        }
        foreach (['srch', 'thmsl', 'fcthm'] as $type) {
            foreach (['thmbs', 'multi', 'blank'] as $style) {
                $url = generateURL('pages/ajax/dash_tile.php', ['tltype' => $type, 'tlstyle' => $style]);
                $link = generateURL('pages/search.php', ['search' => '!collection' . $collection]);
                if ($type === 'fcthm') {
                    $link = generateURL('pages/collections_featured.php', [
                        'parent' => $collection, 'collection' => $collection,
                    ]);
                }
                $tile = create_dash_tile($url, $link, 'Style ' . $id, 0, false, 'append', false, 'Caption');
                $fixtures->onCleanup(static fn () => delete_dash_tile($tile, true, true));
                add_user_dash_tile($owner, $tile, 'append');
                $render = $server->request('/' . $url . '&tile=' . $tile, headers: $headers);
                $document = new DOMDocument();
                $document->loadHTML($render['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
                $xpath = new DOMXPath($document);
                expect($xpath->query('//div[contains(@class,"tile-desc")]')->length)
                    ->toBeGreaterThan(0, "$type $style");
                if ($type === 'thmsl') {
                    expect($xpath->query('//select[@id="themeselect"]')->length)->toBe(1);
                }
                $multi = $xpath->query('//div[@class="tile-multi"]')->length;
                expect($multi)->toBe((int) ($style === 'multi'), "$type $style");
                if ($style === 'blank' && $type !== 'thmsl') {
                    expect($xpath->query('//div[contains(@class,"tile-freetext")]')->length)->toBe(1);
                }
            }
        }
    } finally {
        $fixtures->cleanUp();
    }
});
