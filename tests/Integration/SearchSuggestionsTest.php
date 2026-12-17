<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'custom_access', 'edit_access_for_contributor', 'open_access_for_contributor', 'resource_access_cache',
        'autocomplete_search_items', 'config_show_performance_footer', 'querycount', 'querytime', 'querylog',
        'usersearchfilter', 'search_page_filter_lookup', 'hook_cache', 'pagename', 'get_resource_data_cache',
        'dynamic_keyword_suggest_contains', 'dynamic_keyword_suggest_contains_characters',
        'userpermissions', 'hidden_fields_cache', 'autocomplete_search_min_hitcount', 'keywords_remove_diacritics',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('offers the first visible correction and keeps the search filters', function () use (&$fixtures): void {
    $prefix = 'снимок' . strtolower(generateRandomTestID(8));
    $errors = [];
    foreach (['а', 'б', 'в', 'г'] as $letter) {
        $ref = $fixtures->resource($letter === 'г' ? 1 : 2, 0);
        expect(update_field($ref, $GLOBALS['view_title_field'], $prefix . $letter, $errors))->toBeTrue();
    }
    $typo = $prefix . 'д';
    $target = $prefix . 'г';
    expect(search_spelling_candidates($typo))->toHaveCount(4)
        ->and(search_spelling_candidates($typo)[3])->toBe($target);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'disable_daily_stat' => false]);
    $params = ['s', 'Keyword usage', 'i', resolve_keyword($target)];
    $fixtures->onCleanup(static fn() => ps_query(
        'DELETE FROM daily_stat WHERE activity_type = ? AND object_ref = ?',
        $params
    ));
    $usage = static fn(): int => (int) ps_value(
        'SELECT SUM(count) AS value FROM daily_stat WHERE activity_type = ? AND object_ref = ?',
        $params,
        0
    );
    $headers = $server->signInFixtureUser($fixtures->user('suggest' . generateRandomTestID(8), 3));
    $get_link = static function (int $type, array $headers) use ($server, $typo): string {
        $page = $server->request('/pages/search.php?' . http_build_query([
            'search' => $typo, 'restypes' => $type, 'archive' => 0, 'display' => 'thumbs',
        ]), headers: $headers);
        expect($page['status'])->toBe(200);
        $doc = new DOMDocument();
        $doc->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        expect($xpath->evaluate('count(//div[@class="NoFind"])'))->toBe(1.0);
        return $xpath->evaluate('string(//div[@class="NoFind"]//a[contains(@href,"search.php")]/@href)');
    };
    $link = $get_link(1, $headers);
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
    expect($query)->toMatchArray(['search' => $target, 'restypes' => '1', 'offset' => '0']);
    expect($usage())->toBe(0);
    expect($server->request($link, headers: $headers)['body'])->toContain('id="ResourceShell' . $ref . '"');
    expect($usage())->toBe(1);
    expect($get_link(3, $headers))->toBe('');
    $group = $fixtures->group('Hidden title ' . generateRandomTestID(8), 's,g,f*,f-' . $GLOBALS['view_title_field']);
    $reader = $fixtures->user('hidden' . generateRandomTestID(8), $group);
    expect($get_link(1, $server->signInFixtureUser($reader)))->toBe('');
});

it('keeps the typed separators and suggests words rather than index stems', function () use (&$fixtures): void {
    $ref = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($ref, $GLOBALS['view_title_field'], 'City bus', $errors))->toBeTrue();
    // A valid word elsewhere in the catalogue can still be a typo in this combination.
    $other = $fixtures->resource(1, 0);
    expect(update_field($other, $GLOBALS['view_title_field'], 'Buss', $errors))->toBeTrue();
    // Fill the prefix shortlist with other indexed words before the transposition.
    $noise = $fixtures->resource(1, 0);
    $words = array_map(static fn(int $i): string => 'appa' . $i, range(10, 69));
    expect(update_field($noise, $GLOBALS['view_title_field'], implode(' ', $words), $errors))->toBeTrue();
    $fruit = $fixtures->resource(1, 0);
    expect(update_field($fruit, $GLOBALS['view_title_field'], 'Apple banana', $errors))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'use_refine_searchstring' => true, 'stemming' => true]);
    $headers = $server->signInFixtureUser($fixtures->user('typo' . generateRandomTestID(8), 3));
    $cases = [
        'city buss' => 'city bus',
        'city, buss' => 'city, bus',
        'city busss' => 'city bus',
        'city busssss' => 'city bus',
        'ciiiity bus' => 'city bus',
        'appel' => 'apple',
        'appel banana' => 'apple banana',
    ];
    foreach ($cases as $typo => $expected) {
        $page = $server->request('/pages/search.php?search=' . rawurlencode($typo), headers: $headers);
        $doc = new DOMDocument();
        $doc->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        $link = '//div[@class="NoFind"]//a[contains(@href,"search.php")]';
        expect($xpath->evaluate("normalize-space({$link})"))->toBe($expected, $typo);
        parse_str((string) parse_url($xpath->evaluate("string({$link}/@href)"), PHP_URL_QUERY), $query);
        expect($query['search'])->toBe($expected);
        if ($typo === 'appel banana') {
            $url = $xpath->evaluate("string({$link}/@href)");
            expect($server->request($url, headers: $headers)['body'])->toContain('id="ResourceShell' . $fruit . '"');
        }
    }
});

it('requires a visible match for all words in a suggestion', function () use (&$fixtures): void {
    $errors = [];
    foreach (['Apple', 'Banana', 'Apple banana'] as $title) {
        $ref = $fixtures->resource(1, 0);
        expect(update_field($ref, $GLOBALS['view_title_field'], $title, $errors))->toBeTrue();
    }
    expect(put_resource_data($ref, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'autocomplete_search_min_hitcount' => 1]);
    $headers = $server->signInFixtureUser($fixtures->user('reader' . generateRandomTestID(8), 2));
    $page = $server->request('/pages/search.php?search=appel%20banana', headers: $headers);
    $doc = new DOMDocument();
    $doc->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($doc);
    expect($xpath->evaluate('count(//div[@class="NoFind"])'))->toBe(1.0)
        ->and($xpath->evaluate('count(//div[@class="NoFind"]//a[contains(@href,"search.php")])'))->toBe(0.0);
    $complete = static function (string $term) use ($server, $headers): array {
        $url = '/pages/ajax/autocomplete_search.php?term=' . rawurlencode($term);
        $response = $server->request($url, headers: $headers);
        expect($response['status'])->toBe(200);
        return json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    };
    expect($complete('app'))->toContain('apple')
        ->and($complete('banana app'))->toBeEmpty();
});

it('samples past repeated occurrences when completing the first word', function () use (&$fixtures): void {
    $GLOBALS['autocomplete_search_min_hitcount'] = 10;
    $errors = [];
    foreach (range(1, 10) as $index) {
        $ref = $fixtures->resource(1, 0);
        expect(update_field($ref, $GLOBALS['view_title_field'], "Temple temple $index", $errors))->toBeTrue();
    }
    expect(get_suggested_keywords('temp'))->toContain('temple');
});

it('finds a second word beyond the first twelve unrelated keyword matches', function () use (&$fixtures): void {
    $GLOBALS['autocomplete_search_min_hitcount'] = 10;
    $field = $GLOBALS['view_title_field'];
    $errors = [];
    foreach (range(1, 13) as $index) {
        $ref = $fixtures->resource(1, 0);
        expect(update_field($ref, $field, "Village station $index", $errors))->toBeTrue();
    }
    $ref = $fixtures->resource(2, 0);
    expect(update_field($ref, $field, 'Town station stadium', $errors))->toBeTrue();
    expect(get_suggested_keywords('sta', '', 'town'))->toContain('station', 'stadium')
        ->and(get_suggested_keywords('sta', '', 'town', '1'))->toBeEmpty()
        ->and(get_suggested_keywords('sta'))->not->toContain('stadium');
});

it('batches autocomplete checks for whole words with matches', function () use (&$fixtures): void {
    $prefix = 'thi' . strtr(strtolower(generateRandomTestID(8)), '0123456789', 'abcdefghij');
    $GLOBALS['autocomplete_search_min_hitcount'] = 2;
    $field = $GLOBALS['view_title_field'];
    $errors = [];
    foreach (['town', 'village'] as $place) {
        foreach (range('a', 'j') as $letter) {
            $ref = $fixtures->resource($letter === 'a' ? 1 : 2, 0);
            expect(update_field($ref, $field, "$place $prefix$letter {$prefix}3rall", $errors))->toBeTrue();
        }
    }
    $rare = $fixtures->resource(1, 0);
    expect(update_field($rare, $field, "{$prefix}rare", $errors))->toBeTrue();
    expect(get_suggested_keywords($prefix, $field, 'town', '1'))->toBe([$prefix . 'a'])
        ->and(get_suggested_keywords($prefix, '', 'unrelated' . $prefix))->toBeEmpty()
        ->and(get_suggested_keywords($prefix, $GLOBALS['date_field']))->toBeEmpty();
    $GLOBALS['config_show_performance_footer'] = true;
    foreach (['', 'town'] as $previous) {
        foreach ([1, 10] as $limit) {
            $GLOBALS['autocomplete_search_items'] = $limit;
            $before = $GLOBALS['querycount'] ?? 0;
            $suggestions = get_suggested_keywords($prefix, '', $previous);
            $counts[$limit] = $GLOBALS['querycount'] - $before;
            expect($suggestions)->toHaveCount($limit)->not->toContain($prefix . 'rare', $prefix . '3rall');
        }
        expect($counts[10])->toBeLessThanOrEqual($counts[1] + 1);
    }
});

it('does not suggest hidden keywords from text or fixed-list metadata', function () use (&$fixtures): void {
    $suffix = strtr(strtolower(generateRandomTestID(12)), '0123456789', 'abcdefghij');
    $GLOBALS['autocomplete_search_min_hitcount'] = 1;
    foreach ([FIELD_TYPE_TEXT_BOX_SINGLE_LINE => 'hiddenowl', FIELD_TYPE_CHECK_BOX_LIST => 'hiddenlion'] as $type => $str) {
        $field = $fixtures->field('Hidden suggestion', 0, $type, '', true);
        $resource = $fixtures->resource(1, 0);
        $keyword = $str . $suffix;
        if ($type === FIELD_TYPE_CHECK_BOX_LIST) {
            $node = set_node(null, $field, $keyword, null, 10);
            add_resource_nodes($resource, [$node]);
        } else {
            $errors = [];
            expect(update_field($resource, $field, $keyword, $errors))->toBeTrue();
        }
        expect(get_suggested_keywords($str))->toContain($keyword);
        $GLOBALS['userpermissions'][] = "f-{$field}";
        unset($GLOBALS['hidden_fields_cache']);
        expect(get_suggested_keywords($str))->not->toContain($keyword);
    }
});

it('suggests matching dynamic keywords and requires permission to propose another', function () use (&$fixtures): void {
    $field = $fixtures->field('Dynamic suggestions', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST, '', true);
    $accented = set_node(null, $field, 'Anaée', null, 10);
    $plain = set_node(null, $field, 'Anais', null, 20);
    $values = static fn (string $input, bool $readonly): array =>
        array_column(suggest_dynamic_keyword_nodes($field, $input, $readonly), 'value');

    $suggestions = $values('ana', false);
    expect($suggestions)->toHaveCount(3)->toContain($accented, $plain);
    expect($values('anaé', false))->toHaveCount(2)->toContain($accented)->not->toContain($plain);
    expect($values('ana', true))->toEqualCanonicalizing([$accented, $plain]);

    $GLOBALS['dynamic_keyword_suggest_contains'] = true;
    $GLOBALS['dynamic_keyword_suggest_contains_characters'] = 3;
    expect($values('nai', true))->toBe([$plain])
        ->and($values('na', true))->toBe([$GLOBALS['lang']['noentryexists'] . ' na']);
    $GLOBALS['dynamic_keyword_suggest_contains'] = false;

    foreach (["bdk{$field}", "F{$field}"] as $restriction) {
        $permissions = $GLOBALS['userpermissions'];
        $GLOBALS['userpermissions'][] = $restriction;
        expect($values('ana', false))->toEqualCanonicalizing([$accented, $plain]);
        $GLOBALS['userpermissions'] = $permissions;
    }
    $GLOBALS['userpermissions'][] = "f-{$field}";
    expect($values('ana', true))->toBeEmpty();
});

it('respects effective access overrides for every search suggestion', function (
    bool $group_override,
    int $access,
) use (&$fixtures): void {
    $group = $fixtures->group('Suggestion readers ' . generateRandomTestID(8), 's,f*');
    $user = $fixtures->user('suggestions' . generateRandomTestID(8), $group);
    $ref = $fixtures->resource(1, 0, $user);
    $errors = [];
    expect(update_field($ref, $GLOBALS['view_title_field'], 'Harbour lighthouse', $errors))->toBeTrue();
    if ($access === RESOURCE_ACCESS_RESTRICTED) {
        expect(put_resource_data($ref, ['access' => $access]))->toBeTrue();
    }
    ps_query(
        'INSERT INTO resource_custom_access (resource, user, usergroup, access) VALUES (?, ?, ?, ?)',
        ['i', $ref, 'i', $group_override ? null : $user, 'i', $group_override ? $group : null,
            'i', RESOURCE_ACCESS_CONFIDENTIAL]
    );
    setup_user(get_user($user));
    expect((int) get_resource_data_batch([$ref])[$ref]['access'])->toBe($access);
    $GLOBALS['custom_access'] = true;
    $GLOBALS['edit_access_for_contributor'] = false;
    $GLOBALS['autocomplete_search_min_hitcount'] = 1;
    $params = [
        'search' => 'lighthuose', 'restypes' => '', 'archive' => '0', 'sort' => 'desc',
        'order_by' => 'resourceid', 'recentdaylimit' => '', 'foredit' => '', 'access' => null,
    ];
    $cases = [
        [false, [], false],
        [true, [], true],
        [false, ['g'], $access === RESOURCE_ACCESS_FULL],
        [false, ['g', 'e0'], true],
    ];
    foreach ($cases as [$contributor, $permissions, $visible]) {
        $GLOBALS['open_access_for_contributor'] = $contributor;
        $GLOBALS['userpermissions'] = ['s', 'f*', ...$permissions];
        $GLOBALS['resource_access_cache'] = [];
        expect(get_resource_access($ref) < RESOURCE_ACCESS_CONFIDENTIAL)->toBe($visible);
        expect(in_array('lighthouse', get_suggested_keywords('ligh'), true))->toBe($visible)
            ->and(in_array('lighthouse', get_suggested_keywords('ligh', '', 'harbour'), true))->toBe($visible)
            ->and(search_visible_suggestion($params['search'], $params))->toBe($visible ? 'lighthouse' : '');
    }
})->with(['user override' => false, 'group override' => true])
    ->with(['open' => RESOURCE_ACCESS_FULL, 'restricted' => RESOURCE_ACCESS_RESTRICTED]);

it('samples 128 visible matches for editor autocomplete', function (bool $filtered) use (&$fixtures): void {
    $word = 'harbour' . strtr(strtolower(generateRandomTestID(10)), '0123456789', 'abcdefghij');
    $type = create_resource_type($word);
    $group = $fixtures->group($word, 's,g,e0,f*');
    $user = $fixtures->user($word, $group);
    $field = $fixtures->field($word, $type, FIELD_TYPE_CHECK_BOX_LIST, '', true);
    $node = set_node(null, $field, $word, null, 1);
    $fixtures->onCleanup(static function () use ($type, $group, $node): void {
        ps_query('DELETE FROM resource_node WHERE node = ?', ['i', $node]);
        ps_query('DELETE FROM resource_custom_access WHERE usergroup = ?', ['i', $group]);
        ps_query('DELETE FROM resource WHERE resource_type = ?', ['i', $type]);
        ps_query('DELETE FROM resource_type WHERE ref = ?', ['i', $type]);
        clear_query_cache('schema');
    });
    $values = implode(',', array_fill(0, 300, '(?, 1, 0, NOW())'));
    ps_query(
        "INSERT INTO resource (resource_type, access, archive, creation_date) VALUES {$values}",
        ps_param_fill(array_fill(0, 300, $type), 'i')
    );
    $refs = ps_array('SELECT ref AS value FROM resource WHERE resource_type = ? ORDER BY ref DESC', ['i', $type]);
    add_resource_nodes_multi($refs, [$node], false);
    setup_user(get_user($user));
    $GLOBALS['custom_access'] = true;
    $GLOBALS['config_show_performance_footer'] = true;
    if ($filtered) {
        $filter = save_filter(0, $word, (string) RS_FILTER_ALL);
        $fixtures->onCleanup(static fn () => delete_filter($filter));
        save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]);
        $GLOBALS['usersearchfilter'] = $filter;
    }
    $GLOBALS['pagename'] = 'search';
    $previous_lookup = static fn () => null;
    $GLOBALS['search_page_filter_lookup'] = $previous_lookup;
    foreach ([false, true] as $overrides) {
        if ($overrides) {
            ps_query(
                'INSERT INTO resource_custom_access (resource, usergroup, access)
                 SELECT ref, ?, 2 FROM resource WHERE resource_type = ?',
                ['i', $group, 'i', $type]
            );
            // Deny the first candidate so the sample must continue into a second batch.
            $GLOBALS['hook_cache']['customediteaccess|search'] = [
                static fn ($ref) => (int) $ref === (int) $refs[0] ? 'false' : 'true',
            ];
        }
        $GLOBALS['resource_access_cache'] = [];
        $GLOBALS['querylog'] = [];
        $rows = search_context_rows($word, '', 'harbour');
        // Count executions, including repeated parameterised searches, independently of schema cache warm-up.
        $searches = array_filter(
            $GLOBALS['querylog'],
            static fn (string $sql): bool => str_contains($sql, 'FROM resource r '),
            ARRAY_FILTER_USE_KEY
        );
        $batches = $overrides ? 2 : 1;
        expect(array_unique(array_column($rows, 'resource')))
            ->toEqualCanonicalizing(array_slice($refs, (int) $overrides, 128))
            ->and(array_sum(array_column($searches, 'dupe')))->toBe($batches * ($filtered ? 2 : 1))
            ->and($GLOBALS['search_page_filter_lookup'])->toBe($previous_lookup)
            ->and(implode(' ', array_keys($GLOBALS['querylog'])))->not->toContain('AS count_select')
            ->and(count($GLOBALS['resource_access_cache']))->toBeLessThanOrEqual(128 + (int) $overrides);
    }
})->with(['unfiltered' => false, 'numeric search filter' => true]);

it('counts only accessible first-word matches towards the minimum suggestion threshold', function () use (
    &$fixtures,
): void {
    $GLOBALS['autocomplete_search_min_hitcount'] = 2;
    $word = 'sailboat' . strtr(strtolower(generateRandomTestID(10)), '0123456789', 'abcdefghij');
    foreach ([0, -2] as $archive) {
        $ref = $fixtures->resource(1, $archive);
        expect(update_field($ref, $GLOBALS['view_title_field'], $word))->toBeTrue();
    }
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    expect(get_suggested_keywords(substr($word, 0, 12)))->not->toContain($word);
    $GLOBALS['autocomplete_search_min_hitcount'] = 1;
    expect(get_suggested_keywords(substr($word, 0, 12)))->toContain($word);
});
