<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestScript;

/*
 * do_search() SQL snapshot.
 *
 * Compares the pipeline's results, ordering and counts with SQL captured from the original do_search() in
 * SVN trunk r30491. Deliberate differences are asserted explicitly. Only a hash-verified trunk export can
 * write the fixture, with RS_TEST_CAPTURE_TRUNK_SEARCH=30491 and RS_TEST_UPDATE_SNAPSHOTS=1.
 */

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'usersearchfilter', 'usereditfilter', 'userderestrictfilter', 'stemming',
        'wildcard_always_applied', 'index_contributed_by', 'config_search_for_number',
        'category_tree_search_use_and_logic', 'hidden_fields_cache', 'keyword_relationships_one_way',
        'related_keywords_cache', 'resource_field_verbatim_keyword_regex',
        // Configuration read by the base filter steps
        'k', 'resource_created_by_filter', 'heightmin', 'uploader_view_override', 'additional_archive_states',
        'search_all_workflow_states', 'archive_standard', 'collections_omit_archived',
        'collection_allow_not_approved_share', 'edit_access_for_contributor', 'edit_only_own_contributions',
        // Resource table join configuration, which changes the SELECT list
        'sort_fields', 'thumbs_display_fields', 'list_display_fields', 'data_joins', 'config_sheetlist_fields',
        'config_sheetthumb_fields', 'config_sheetsingle_fields', 'metadata_template_title_field',
        'related_pushed_order_by', 'restype_cache',
        'config_show_performance_footer', 'query_cache_enabled', 'querycount', 'querytime', 'querylog',
        'custom_access', 'open_access_for_contributor', 'resolve_keyword_cache', 'use_error_exception',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/**
 * Map a bound value to a named token when it is a fixture ID.
 *
 * @param string $kind  Map name (resource_type_field, node, keyword, resource, user, usergroup, created_by,
 *                      collection)
 * @param mixed  $value Bound value
 * @param array  $maps  Fixture ID maps
 */
function pestSearchSnapshotToken(string $kind, mixed $value, array $maps): mixed
{
    $prefix = [
        'resource_type_field' => 'F',
        'node' => 'N',
        'keyword' => 'K',
        'resource' => 'R',
        'user' => '',
        'usergroup' => '',
        'created_by' => '',
        'collection' => 'C',
    ];
    if (isset($maps[$kind]) && is_numeric($value) && isset($maps[$kind][(int) $value])) {
        $name = $maps[$kind][(int) $value];
        return '{' . ($prefix[$kind] !== '' ? $prefix[$kind] . ':' : '') . $name . '}';
    }
    return $value;
}

/**
 * Normalise a do_search() result into a comparable snapshot entry.
 *
 * Whitespace is collapsed, field columns and fixture IDs are replaced with named tokens so that the snapshot is
 * stable across test databases. Bound parameters are classified by the SQL immediately preceding their placeholder.
 *
 * @param mixed $result           Return value of do_search()
 * @param array $maps             Fixture ID maps
 *
 * @return array Normalised SQL and parameters, or a non-SQL outcome.
 */
function pestSearchSnapshotNormalise(mixed $result, array $maps): array
{
    if (!($result instanceof PreparedStatementQuery)) {
        return ['result' => $result];
    }

    $sql = preg_replace('/\s+/', ' ', trim($result->sql));
    $sql = preg_replace('/\s*,\s*/', ', ', $sql); // Whitespace around commas is not significant
    $sql = preg_replace_callback(
        '/\bfield(\d+)\b/',
        static fn (array $m): string => 'field' . pestSearchSnapshotToken('resource_type_field', $m[1], $maps),
        $sql
    );
    $sql = preg_replace_callback(
        "/\(r\.ref='(\d+)'\)/",
        static fn (array $m): string => "(r.ref='" . pestSearchSnapshotToken('resource', $m[1], $maps) . "')",
        $sql
    );
    $sql = preg_replace_callback(
        '/SELECT (\d+) AS resource/',
        static fn (array $m): string => 'SELECT ' . pestSearchSnapshotToken('resource', $m[1], $maps) . ' AS resource',
        $sql
    );

    $chunks = explode('?', $sql);
    $placeholders = count($chunks) - 1;
    $params = $result->parameters;
    $normalised_params = [];
    $before = '';
    $pattern = '/(resource_type_field|collection|usergroup|user|node|keyword|created_by|resource|related|ref)`?'
        . '\s*(=|<>|IN|NOT IN)\s*\(?\s*(\?\s*,\s*)*$/i';
    for ($i = 0; $i < $placeholders; $i++) {
        $before .= $chunks[$i];
        $type = $params[$i * 2] ?? 'MISSING';
        $value = $params[$i * 2 + 1] ?? 'MISSING';
        if (preg_match($pattern, substr($before, -160), $m)) {
            $kind = in_array(strtolower($m[1]), ['ref', 'related']) ? 'resource' : strtolower($m[1]);
            $value = pestSearchSnapshotToken($kind, $value, $maps);
        }
        array_push($normalised_params, $type, $value);
        $before .= '?';
    }

    $entry = ['sql' => $sql, 'parameters' => $normalised_params];
    if (count($params) !== $placeholders * 2) {
        $entry['parameter_mismatch'] = 'placeholders=' . $placeholders . ' parameters=' . (count($params) / 2);
        $entry['parameters'] = array_merge($normalised_params, array_slice($params, $placeholders * 2));
    }
    return $entry;
}

/**
 * Restore the fixture IDs in a captured trunk statement, keeping all other SQL and bindings unchanged.
 *
 * @param array $entry Captured SQL and alternating parameter types and values.
 * @param array $maps Current fixture ID maps.
 * @return PreparedStatementQuery Executable statement for this test database.
 */
function pestSearchSnapshotRestore(array $entry, array $maps): PreparedStatementQuery
{
    $tokens = [];
    foreach ($maps as $kind => $values) {
        foreach ($values as $ref => $name) {
            $token = pestSearchSnapshotToken($kind, $ref, $maps);
            if (is_string($token)) {
                $tokens[$token] = (string) $ref;
            }
        }
    }
    $sql = strtr($entry['sql'], $tokens);
    $parameters = $entry['parameters'];
    $unresolved_token = '/\{(?:F:|N:|K:|R:|C:|USER\}|GROUP\})/';
    for ($index = 1; $index < count($parameters); $index += 2) {
        if (is_string($parameters[$index])) {
            $parameters[$index] = strtr($parameters[$index], $tokens);
            expect($parameters[$index])->not->toMatch($unresolved_token);
        }
    }
    expect($sql)->not->toMatch($unresolved_token);
    return new PreparedStatementQuery($sql, $parameters);
}

/**
 * Capture an old implementation's outcomes without allowing its intentional HTTP exit to stop Pest.
 *
 * @param array $case Search case, including its name and search string.
 * @param array $arguments Named do_search() arguments.
 * @param array $settings Non-sensitive fixture configuration for an isolated child process.
 * @return mixed Prepared SQL, another return value, or a recorded original error/exit.
 */
function pestSearchSnapshotCapture(array $case, array $arguments, array $settings): mixed
{
    try {
        if ($case['name'] === 'standard empty field not found') {
            $output = LocalTestScript::run('tests/Support/capture-search-snapshot-exit.php', $settings, [
                json_encode(['search' => $case['search']] + $arguments, JSON_THROW_ON_ERROR),
            ]);
            return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        }
        return do_search($case['search'], ...$arguments);
    } catch (Throwable $error) {
        return [
            'historical_error' => get_class($error),
            'message' => str_replace(RESOURCESPACE_BASE_PATH, '{SOURCE_ROOT}', $error->getMessage()),
        ];
    }
}

/**
 * Render a snapshot value as PHP source for the fixture file: scalars via var_export(), lists on one line where
 * they fit, and maps with one entry per line.
 *
 * @param mixed  $value  Value to render
 * @param string $indent Indentation of the line the value starts on
 */
function pestSearchSnapshotExport(mixed $value, string $indent): string
{
    if (!is_array($value)) {
        return var_export($value, true);
    }
    $inner = $indent . '    ';
    if (array_is_list($value)) {
        $items = array_map(static fn ($item): string => pestSearchSnapshotExport($item, $inner), $value);
        $inline = '[' . implode(', ', $items) . ']';
        if (strlen($indent) + strlen($inline) <= 110) {
            return $inline;
        }
        $lines = array_map(static fn ($item): string => $inner . $item . ",\n", $items);
        return "[\n" . implode('', $lines) . $indent . ']';
    }
    $out = "[\n";
    foreach ($value as $key => $item) {
        $out .= $inner . var_export($key, true) . ' => ' . pestSearchSnapshotExport($item, $inner) . ",\n";
    }
    return $out . $indent . ']';
}

it('builds the expected SQL and preserves trunk search results and counts', function () use (&$fixtures): void {
    $capture = (string) getenv('RS_TEST_CAPTURE_TRUNK_SEARCH') !== '';
    $trunk_path = RESOURCESPACE_BASE_PATH . '/tests/Fixtures/Search/do_search_sql_snapshot_trunk.php';
    if ($capture) {
        expect(getenv('RS_TEST_CAPTURE_TRUNK_SEARCH'))->toBe('30491');
        $provenance = json_decode(
            file_get_contents(testFixture('do_search_sql_snapshot_trunk.provenance.json', 'Search')),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        foreach ($provenance['source_sha256'] as $file => $sha256) {
            expect(hash_file('sha256', RESOURCESPACE_BASE_PATH . '/' . $file))->toBe($sha256, $file);
        }
    }
    $userref = $GLOBALS['userref'];
    $usergroup = $GLOBALS['usergroup'];
    $view_title_field = $GLOBALS['view_title_field'];
    $GLOBALS['query_cache_enabled'] = false;

    // Pin the join configuration so the snapshot does not depend on which tests ran earlier
    $GLOBALS['sort_fields'] = [];
    $GLOBALS['thumbs_display_fields'] = [3];
    $GLOBALS['list_display_fields'] = [];
    $GLOBALS['data_joins'] = [];
    $GLOBALS['config_sheetlist_fields'] = [];
    $GLOBALS['config_sheetthumb_fields'] = [];
    $GLOBALS['config_sheetsingle_fields'] = [];
    $GLOBALS['metadata_template_title_field'] = '';
    $GLOBALS['related_pushed_order_by'] = null;

    // Pin indexing configuration before creating fixtures: earlier tests may leave e.g. $stemming changed, which
    // would alter the keywords created by update_field() below
    $GLOBALS['stemming'] = false;
    $GLOBALS['wildcard_always_applied'] = false;
    $GLOBALS['index_contributed_by'] = false;
    $GLOBALS['config_search_for_number'] = false;
    $GLOBALS['category_tree_search_use_and_logic'] = false;

    // A plugin can add workflow states, and search_filter() excludes a state from every editable-only search for
    // each of them
    $GLOBALS['additional_archive_states'] = [];

    // The list of resource types is cached without regard to the user, so start from the administrator's list
    clear_restype_cache();

    // -----------------------------------------------------------------------------------------------------------------
    // Fixtures. Their names are part of the searches, so they are not made unique.
    // -----------------------------------------------------------------------------------------------------------------
    $snaptext = $fixtures->field('Snapshot text', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'snaptext', true);
    $snaplist = $fixtures->field('Snapshot list', 0, FIELD_TYPE_CHECK_BOX_LIST, 'snaplist', true);
    $snapdate = $fixtures->field('Snapshot date', 0, FIELD_TYPE_DATE, 'snapdate', true);
    // Short name with a special character: an !empty search naming it must not be treated as a phrase
    $fixtures->field('Snapshot underscore', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'snap_under', true);
    // Non-global field linked to resource type 1 only
    $snaptyped = $fixtures->field('Snapshot typed', 1, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'snaptyped', true);
    // Two letter resource type name: with $wildcard_always_applied the keyword is too short for a full text search
    $snaptype_tv = create_resource_type('tv');
    expect($snaptype_tv)->toBeInt();
    $fixtures->onCleanup(static function () use ($snaptype_tv): void {
        ps_query('DELETE FROM resource_type WHERE ref = ?', ['i', $snaptype_tv]);
        clear_query_cache('schema');
        clear_restype_cache();
    });
    // Date range field: a date keyword joins both ends of the range
    $fixtures->field('Snapshot range', 0, FIELD_TYPE_DATE_RANGE, 'snaprange', true);

    $node_red = set_node(null, $snaplist, 'Red', '', 10);
    $node_blue = set_node(null, $snaplist, 'Blue', '', 20);

    $res_a = $fixtures->resource(1, 0);
    update_field($res_a, $snaptext, 'alpha beta gamma running');
    update_field($res_a, $view_title_field, 'Snapshot title alpha');
    update_field($res_a, $snapdate, '2024-05-17');
    add_resource_nodes($res_a, [$node_red]);
    // The "integer matching resource" case searches for this number. A keyword for it exists only by chance (a new
    // database has keywords for low numbers), and a search no longer creates one, so create it here.
    resolve_keyword((string) $res_a, true, true, false);

    $res_b = $fixtures->resource(2, 0);
    update_field($res_b, $snaptext, 'beta delta epsilon zeta');
    add_resource_nodes($res_b, [$node_blue]);

    // Archive 0 has both words on one resource. Archive 2 separates direct and related matches.
    $GLOBALS['keyword_relationships_one_way'] = false;
    $GLOBALS['related_keywords_cache'] = [];
    $snap_related_keyword = resolve_keyword('epsilon', false, true, false);
    ps_query(
        'INSERT INTO keyword_related (keyword, related) VALUES (?, ?)',
        ['i', $snap_related_keyword, 'i', resolve_keyword('zeta', false, true, false)]
    );
    clear_query_cache('keywords_related');
    $fixtures->onCleanup(static function () use ($snap_related_keyword): void {
        ps_query('DELETE FROM keyword_related WHERE keyword = ?', ['i', $snap_related_keyword]);
        clear_query_cache('keywords_related');
    });

    $snapfilter = save_filter(0, 'Snapshot filter', (string) RS_FILTER_ALL);
    $fixtures->onCleanup(static fn () => delete_filter($snapfilter));
    save_filter_rule('new', $snapfilter, [[RS_FILTER_NODE_IN, [$node_red]]]);

    $node_amber = set_node(null, $snaplist, 'SnapshotAmber', '', 30);
    expect($node_amber)->toBeInt();
    $compound_filter = save_filter(0, 'Snapshot compound filter', (string) RS_FILTER_ANY);
    expect($compound_filter)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_filter($compound_filter));
    expect(save_filter_rule(0, $compound_filter, [
        [RS_FILTER_NODE_IN, [$node_red]],
        [RS_FILTER_NODE_NOT_IN, [$node_blue]],
    ]))->toBeInt();
    expect(save_filter_rule(0, $compound_filter, [[RS_FILTER_NODE_IN, [$node_amber]]]))->toBeInt();

    // Isolate the expansion cases in archive 2. Only the first resource satisfies all three node conditions.
    $shape = $fixtures->field('Snapshot shape', 0, FIELD_TYPE_CHECK_BOX_LIST, 'snapshape', true);
    $square = set_node(null, $shape, 'Square', '', 10);
    expect($square)->toBeInt();
    $related = $fixtures->resource(1, 2);
    $direct = $fixtures->resource(1, 2);
    $parts = $fixtures->resource(1, 2);
    $whole = $fixtures->resource(1, 2);
    add_resource_nodes($related, [$node_red, $node_blue, $square]);
    add_resource_nodes($direct, [$node_red, $square]);
    add_resource_nodes($parts, [$node_blue, $square]);
    add_resource_nodes($whole, [$node_red, $node_blue]);

    // The typographic apostrophe is a separator that does not trigger automatic phrase matching.
    $verbatim = "snapleft\u{2019}snapright";
    $split = "snapleft\u{2019}snapend";
    $GLOBALS['resource_field_verbatim_keyword_regex'][$snaptext] = "/$verbatim/u";
    expect(update_field($related, $snaptext, 'zeta'))->toBeTrue()
        ->and(update_field($related, $view_title_field, 'fox'))->toBeTrue()
        ->and(update_field($direct, $snaptext, 'epsilon gamma'))->toBeTrue()
        ->and(update_field($parts, $snaptext, 'snapleft snapright snapend'))->toBeTrue()
        ->and(update_field($parts, $view_title_field, 'zeta delta'))->toBeTrue()
        ->and(update_field($whole, $snaptext, $verbatim))->toBeTrue()
        ->and(update_field($whole, $view_title_field, 'snapend delta'))->toBeTrue();
    expect(resolve_keyword($verbatim, false, true, false))->toBeInt()
        ->and(resolve_keyword($split, false, true, false))->toBeFalse();

    // Collection holding one fixture, for the !collection searches
    $snapcol = $fixtures->collection($userref, 'Snapshot collection');
    add_resource_to_collection($res_a, $snapcol);
    // An external share key issued for that collection
    $snap_share_key = generate_collection_access_key($snapcol, 0, '', 0);
    $fixtures->onCleanup(
        static fn () => ps_query('DELETE FROM external_access_keys WHERE collection = ?', ['i', $snapcol])
    );

    // -----------------------------------------------------------------------------------------------------------------
    // Corpus
    // -----------------------------------------------------------------------------------------------------------------
    $admin_permissions = $GLOBALS['userpermissions'];
    $restricted_permissions = ['s', 'f*', 'f-' . $snaptext, 'X2', 'e0'];
    $featured_only_permissions = array_merge($restricted_permissions, ['J']);

    // Named do_search() arguments every case starts from
    $default_args = [
        'restypes' => '',
        'order_by' => 'relevance',
        'archive' => '0',
        'fetchrows' => -1,
        'sort' => 'desc',
        'access_override' => false,
        'starsearch' => DEPRECATED_STARSEARCH,
        'ignore_filters' => false,
        'return_disk_usage' => false,
        'recent_search_daylimit' => '',
        'go' => false,
        'stats_logging' => false,
        'return_refs_only' => false,
        'editable_only' => false,
        'returnsql' => true,
        'access' => null,
        'smartsearch' => false,
    ];
    // Configuration every case starts from; "config" in a case overrides it
    $default_config = [
        'hidden_fields_cache' => null,
        'usersearchfilter' => '',
        'usereditfilter' => '',
        'userderestrictfilter' => '',
        'stemming' => false,
        'wildcard_always_applied' => false,
        'index_contributed_by' => false,
        'config_search_for_number' => false,
        'category_tree_search_use_and_logic' => false,
        'k' => '',
        'resource_created_by_filter' => null,
        'heightmin' => null,
        'uploader_view_override' => true,
        'additional_archive_states' => [],
        'search_all_workflow_states' => false,
        'archive_standard' => null,
        'collections_omit_archived' => false,
        'collection_allow_not_approved_share' => false,
        'edit_access_for_contributor' => false,
        'edit_only_own_contributions' => false,
        'custom_access' => $GLOBALS['custom_access'],
        'open_access_for_contributor' => $GLOBALS['open_access_for_contributor'],
        'use_error_exception' => true,
    ];

    $cases = [
        // plain keyword forms
        [
            "name" => "empty search",
            "search" => "",
        ],
        [
            "name" => "single keyword",
            "search" => "alpha",
        ],
        [
            "name" => "two keywords",
            "search" => "alpha beta",
        ],
        [
            "name" => "comma separated keywords",
            "search" => "alpha, beta",
        ],
        [
            "name" => "omit keyword",
            "search" => "beta -alpha",
        ],
        [
            "name" => "or keywords",
            "search" => "alpha;delta",
        ],
        [
            "name" => "unknown keyword suggests",
            "search" => "alpha zzqxv",
        ],
        [
            "name" => "wildcard only",
            "search" => "*",
        ],
        [
            "name" => "trailing wildcard",
            "search" => "alp*",
        ],
        [
            "name" => "leading wildcard",
            "search" => "*pha",
        ],
        [
            "name" => "wildcard with punctuation",
            "search" => "al-p*",
        ],
        [
            "name" => "quoted phrase",
            "search" => "\"alpha beta\"",
        ],
        [
            "name" => "quoted phrase omitted",
            "search" => "-\"alpha beta\"",
        ],
        [
            "name" => "quoted phrase with noadd",
            "search" => "\"alpha and beta\"",
        ],
        [
            "name" => "full text",
            "search" => "\"" . FULLTEXT_SEARCH_PREFIX . "alpha beta\"",
        ],
        [
            "name" => "integer not a resource",
            "search" => "999999999",
        ],
        [
            "name" => "integer matching resource",
            "search" => (string) $res_a,
        ],
        [
            "name" => "resource type name",
            "search" => "photo",
        ],
        // field specific
        [
            "name" => "field specific keyword",
            "search" => "snaptext:alpha",
        ],
        [
            "name" => "field specific quoted",
            "search" => "snaptext:\"alpha beta\"",
        ],
        [
            "name" => "field specific or",
            "search" => "snaptext:alpha;delta",
        ],
        [
            "name" => "colon not a field",
            "search" => "alpha:beta",
        ],
        [
            "name" => "fixed list legacy value",
            "search" => "snaplist:Red",
        ],
        [
            "name" => "fixed list legacy or",
            "search" => "snaplist:Red;Blue",
        ],
        [
            "name" => "empty field by ref",
            "search" => "!empty" . $snaptext,
        ],
        [
            "name" => "empty field by name",
            "search" => "!emptysnaptext",
        ],
        [
            "name" => "empty field with restypes",
            "search" => "!empty" . $snaptext,
            "args" => ["restypes" => "1,2"],
        ],
        [
            "name" => "empty field name underscore",
            "search" => "!emptysnap_under",
        ],
        [
            "name" => "empty typed field in type",
            "search" => "!empty" . $snaptyped,
            "args" => ["restypes" => "1"],
        ],
        [
            "name" => "empty typed field no types",
            "search" => "!empty" . $snaptyped,
            "args" => ["restypes" => "2"],
        ],
        [
            "name" => "numrange",
            "search" => "snaptext:numrange1|100",
        ],
        [
            "name" => "numrange single",
            "search" => "snaptext:numrange5",
        ],
        // dates
        [
            "name" => "date field year",
            "search" => "snapdate:2024",
        ],
        [
            "name" => "date field month",
            "search" => "snapdate:2024|05",
        ],
        [
            "name" => "date range",
            "search" => "snapdate:rangestart2024-01-01end2024-12-31",
        ],
        [
            "name" => "date range start only",
            "search" => "snapdate:rangestart2024-01-01",
        ],
        [
            "name" => "basic date parts",
            "search" => "basicyear:2024 basicmonth:05",
        ],
        // nodes
        [
            "name" => "node",
            "search" => NODE_TOKEN_PREFIX . $node_red,
        ],
        [
            "name" => "node or",
            "search" => NODE_TOKEN_PREFIX . $node_red . NODE_TOKEN_PREFIX . $node_blue,
        ],
        [
            "name" => "node not",
            "search" => "alpha " . NODE_TOKEN_PREFIX . NODE_TOKEN_NOT . $node_blue,
        ],
        [
            "name" => "node and keyword",
            "search" => "alpha, " . NODE_TOKEN_PREFIX . $node_red,
        ],
        [
            "name" => "node and logic",
            "search" => NODE_TOKEN_PREFIX . $node_red . NODE_TOKEN_PREFIX . $node_blue,
            "config" => ["category_tree_search_use_and_logic" => true],
        ],
        // options
        [
            "name" => "order by date asc",
            "search" => "alpha",
            "args" => ["order_by" => "date", "sort" => "asc"],
        ],
        [
            "name" => "order by title",
            "search" => "alpha",
            "args" => ["order_by" => "title"],
        ],
        [
            "name" => "order by field",
            "search" => "alpha",
            "args" => ["order_by" => "field" . $view_title_field],
        ],
        [
            "name" => "invalid sort",
            "search" => "alpha",
            "args" => ["sort" => "sideways"],
        ],
        [
            "name" => "restypes",
            "search" => "alpha",
            "args" => ["restypes" => "1,2"],
        ],
        [
            "name" => "archive states",
            "search" => "alpha",
            "args" => ["archive" => "-1,0,1"],
        ],
        [
            "name" => "recent days",
            "search" => "alpha",
            "args" => ["recent_search_daylimit" => "30"],
        ],
        [
            "name" => "disk usage",
            "search" => "alpha",
            "args" => ["return_disk_usage" => true],
        ],
        [
            "name" => "refs only",
            "search" => "alpha",
            "args" => ["return_refs_only" => true],
        ],
        [
            "name" => "editable only",
            "search" => "alpha",
            "args" => ["editable_only" => true],
        ],
        [
            "name" => "access restricted",
            "search" => "alpha",
            "args" => ["access" => 1],
        ],
        [
            "name" => "access override",
            "search" => "alpha",
            "args" => ["access_override" => true],
        ],
        [
            "name" => "ignore filters",
            "search" => "snapdate:2024",
            "args" => ["ignore_filters" => true],
        ],
        [
            "name" => "chunked fetchrows",
            "search" => "alpha",
            "args" => ["fetchrows" => [10, 20]],
        ],
        // config
        [
            "name" => "stemming",
            "search" => "running",
            "config" => ["stemming" => true],
        ],
        [
            "name" => "wildcard always applied",
            "search" => "alpha",
            "config" => ["wildcard_always_applied" => true],
        ],
        [
            "name" => "wildcard always short type",
            "search" => "tv",
            "config" => ["wildcard_always_applied" => true],
        ],
        [
            "name" => "contributor indexed",
            "search" => "admin",
            "config" => ["index_contributed_by" => true],
        ],
        [
            "name" => "search for number",
            "search" => (string) $res_a,
            "config" => ["config_search_for_number" => true],
        ],
        [
            "name" => "user search filter",
            "search" => "alpha",
            "config" => ["usersearchfilter" => $snapfilter],
        ],
        [
            'name' => 'compound saved filter',
            'search' => '',
            'config' => ['usersearchfilter' => $compound_filter],
        ],
        [
            'name' => 'compound saved filter with keyword',
            'search' => 'beta',
            'config' => ['usersearchfilter' => $compound_filter],
        ],
        // The search filter is part of the base query, so it comes before the conditions of the keywords
        [
            "name" => "user search filter with omit",
            "search" => "alpha -beta",
            "config" => ["usersearchfilter" => $snapfilter],
        ],
        [
            "name" => "user search filter with date",
            "search" => "alpha snapdate:2024-05-17",
            "config" => ["usersearchfilter" => $snapfilter],
        ],
        [
            "name" => "user edit filter",
            "search" => "alpha",
            "args" => ["editable_only" => true],
            "config" => ["usereditfilter" => $snapfilter],
        ],
        // special searches
        [
            "name" => "special last",
            "search" => "!last10",
        ],
        [
            "name" => "special list",
            "search" => "!list" . $res_a . "," . $res_b,
        ],
        [
            "name" => "special list with node",
            "search" => "!list" . $res_a . "," . NODE_TOKEN_PREFIX . $node_red,
        ],
        [
            "name" => "special unused",
            "search" => "!unused",
        ],
        [
            "name" => "special nopreview",
            "search" => "!nopreview",
        ],
        [
            "name" => "special hasdata",
            "search" => "!hasdata" . $snaptext,
        ],
        [
            "name" => "special contributions",
            "search" => "!contributions" . $userref,
        ],
        // restricted user
        [
            "name" => "restricted empty search",
            "search" => "",
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "restricted keyword",
            "search" => "alpha",
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "restricted wildcard",
            "search" => "alp*",
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "restricted quoted",
            "search" => "\"alpha beta\"",
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "restricted hidden field",
            "search" => "snaptext:alpha",
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "restricted empty hidden",
            "search" => "!empty" . $snaptext,
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "restricted node",
            "search" => NODE_TOKEN_PREFIX . $node_red,
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "restricted editable only",
            "search" => "alpha",
            "permissions" => $restricted_permissions,
            "args" => ["editable_only" => true],
        ],
        [
            "name" => "restricted access override",
            "search" => "alpha",
            "permissions" => $restricted_permissions,
            "args" => ["access_override" => true],
        ],
        [
            "name" => "restricted derestrict filter",
            "search" => "alpha",
            "permissions" => $restricted_permissions,
            "config" => ["userderestrictfilter" => $snapfilter],
        ],
        [
            "name" => "restricted search filter",
            "search" => "alpha",
            "permissions" => $restricted_permissions,
            "config" => ["usersearchfilter" => $snapfilter],
        ],
        [
            "name" => "featured only keyword",
            "search" => "alpha",
            "permissions" => $featured_only_permissions,
        ],
        [
            "name" => "featured only special last",
            "search" => "!last10",
            "permissions" => $featured_only_permissions,
        ],
        // special searches: every branch of search_special()
        [
            "name" => "special last non-integer",
            "search" => "!lastabc",
        ],
        [
            "name" => "special last order by date",
            "search" => "!last10",
            "args" => ["order_by" => "date"],
        ],
        [
            "name" => "special nodownloads",
            "search" => "!nodownloads",
        ],
        [
            "name" => "special duplicates all",
            "search" => "!duplicates",
        ],
        [
            "name" => "special duplicates of resource",
            "search" => "!duplicates" . $res_a,
        ],
        [
            "name" => "special duplicates invalid",
            "search" => "!duplicatesabc",
        ],
        [
            "name" => "special collection",
            "search" => "!collection" . $snapcol,
        ],
        [
            "name" => "special collection order",
            "search" => "!collection" . $snapcol,
            "args" => ["order_by" => "collection"],
        ],
        [
            "name" => "special relatedpushed",
            "search" => "!relatedpushed" . $res_a,
        ],
        [
            "name" => "special related",
            "search" => "!related" . $res_a,
        ],
        [
            "name" => "special geo",
            "search" => "!geo51bm1t52b0",
        ],
        [
            "name" => "special colourkey",
            "search" => "!colourkeyKLMN",
        ],
        [
            "name" => "special colour",
            "search" => "!colourKL",
        ],
        [
            "name" => "special rgb",
            "search" => "!rgb:250,10,10",
        ],
        [
            "name" => "special images",
            "search" => "!images",
        ],
        [
            "name" => "special resource",
            "search" => "!resource" . $res_a,
        ],
        [
            "name" => "special archivepending",
            "search" => "!archivepending",
        ],
        [
            "name" => "special userpending",
            "search" => "!userpending",
        ],
        [
            "name" => "special userpending by rating",
            "search" => "!userpending",
            "args" => ["order_by" => "rating"],
        ],
        [
            "name" => "special listall",
            "search" => "!listall" . $res_a . ":" . $res_b,
        ],
        [
            "name" => "special list empty",
            "search" => "!listabc",
        ],
        [
            "name" => "special properties",
            "search" => "!propertieshmin:100;wmax:200;fmin:1;fmax:2;fext:-.jp*;pi:1;cu:"
                . $userref . ";orientation:portrait",
        ],
        [
            "name" => "special properties unknown",
            "search" => "!propertiesbogus:1",
        ],
        // Parts that are not a known "name:value" are skipped without leaving a gap between the others
        [
            "name" => "special properties skipped parts",
            "search" => "!propertiesbogus:1;hmax:100;orientation:round;"
                . "nocolon;wmin:50;a:b:c;fext:t*;orientation:square",
        ],
        [
            "name" => "special integrityfail",
            "search" => "!integrityfail",
        ],
        [
            "name" => "special locked",
            "search" => "!locked",
        ],
        [
            "name" => "special noningested",
            "search" => "!noningested",
        ],
        [
            "name" => "special report missing",
            "search" => "!report99999",
        ],
        [
            "name" => "special refs only",
            "search" => "!images",
            "args" => ["return_refs_only" => true],
        ],
        [
            "name" => "special disk usage",
            "search" => "!images",
            "args" => ["return_disk_usage" => true],
        ],
        [
            "name" => "special unused disk usage",
            "search" => "!unused",
            "args" => ["return_disk_usage" => true],
        ],
        [
            "name" => "special duplicates all disk usage",
            "search" => "!duplicates",
            "args" => ["return_disk_usage" => true],
        ],
        [
            "name" => "special duplicates of resource disk usage",
            "search" => "!duplicates" . $res_a,
            "args" => ["return_disk_usage" => true],
        ],
        [
            "name" => "special with node",
            "search" => "!images " . NODE_TOKEN_PREFIX . $node_red,
        ],
        [
            "name" => "special with keyword",
            "search" => "!images alpha",
        ],
        [
            "name" => "restricted special collection",
            "search" => "!collection" . $snapcol,
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "restricted special contributions",
            "search" => "!contributions" . $userref,
            "permissions" => $restricted_permissions,
        ],
        // base filter: every branch of the filter steps
        [
            "name" => "filter created by",
            "search" => "alpha",
            "config" => ["resource_created_by_filter" => [-1, 999705]],
        ],
        [
            "name" => "filter height min",
            "search" => "alpha",
            "config" => ["heightmin" => "100"],
        ],
        [
            "name" => "filter type permission",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["T3"]),
        ],
        [
            "name" => "filter pending type exclusion",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["ert1"]),
        ],
        [
            "name" => "filter blocked states",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["z-2", "z3"]),
            "config" => ["uploader_view_override" => false],
        ],
        [
            "name" => "filter blocked states uploader",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["z-2", "z3"]),
            "config" => ["uploader_view_override" => true],
        ],
        [
            "name" => "filter additional state",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["z4"]),
            "config" => ["additional_archive_states" => [4]],
        ],
        [
            "name" => "filter all workflow states",
            "search" => "alpha",
            "config" => ["search_all_workflow_states" => true],
        ],
        [
            "name" => "filter archive standard",
            "search" => "alpha",
            "args" => ["archive" => "2"],
            "config" => ["archive_standard" => true],
        ],
        [
            "name" => "filter archive standard smartsearch",
            "search" => "alpha",
            "args" => ["archive" => "2", "smartsearch" => true],
            "config" => ["archive_standard" => true],
        ],
        [
            "name" => "filter no archive",
            "search" => "alpha",
            "args" => ["archive" => ""],
        ],
        [
            "name" => "filter omit archived collection",
            "search" => "!collection" . $snapcol,
            "permissions" => $restricted_permissions,
            "config" => ["collections_omit_archived" => true],
        ],
        [
            "name" => "filter share key collection",
            "search" => "!collection" . $snapcol,
            "permissions" => $restricted_permissions,
            "config" => ["k" => $snap_share_key, "collection_allow_not_approved_share" => true],
        ],
        // A key that was not issued for the collection does not lift the pending filter
        [
            "name" => "filter share key not for collection",
            "search" => "!collection" . $snapcol,
            "permissions" => $restricted_permissions,
            "config" => ["k" => "snapshotkey", "collection_allow_not_approved_share" => true],
        ],
        [
            "name" => "filter editable full",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["ert1", "XE", "XE-1"]),
            "args" => ["editable_only" => true],
        ],
        [
            "name" => "filter editable blocked type",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["XE2"]),
            "args" => ["editable_only" => true],
            "config" => ["edit_access_for_contributor" => true],
        ],
        [
            "name" => "filter editable with t",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["t"]),
            "args" => ["editable_only" => true],
        ],
        [
            "name" => "filter editable none allowed",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["XE"]),
            "args" => ["editable_only" => true],
        ],
        [
            "name" => "filter editable admin none allowed",
            "search" => "alpha",
            "permissions" => array_merge($admin_permissions, ["XE"]),
            "args" => ["editable_only" => true],
        ],
        [
            "name" => "filter editable allowed contributor",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["XE", "XE-1"]),
            "args" => ["editable_only" => true],
            "config" => ["edit_access_for_contributor" => true],
        ],
        [
            "name" => "filter editable ert contributor",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["ert1", "ert2"]),
            "args" => ["editable_only" => true],
            "config" => ["edit_access_for_contributor" => true],
        ],
        [
            "name" => "filter editable own contributions",
            "search" => "alpha",
            "permissions" => $restricted_permissions,
            "args" => ["editable_only" => true],
            "config" => ["edit_only_own_contributions" => true],
        ],
        [
            "name" => "filter editable additional state",
            "search" => "alpha",
            "permissions" => $restricted_permissions,
            "args" => ["editable_only" => true],
            "config" => ["additional_archive_states" => [4]],
        ],
        [
            "name" => "filter editable access override",
            "search" => "alpha",
            "permissions" => $restricted_permissions,
            "args" => ["editable_only" => true, "access_override" => true],
        ],
        [
            "name" => "filter editable blocked only",
            "search" => "alpha",
            "permissions" => array_merge($restricted_permissions, ["XE2"]),
            "args" => ["editable_only" => true],
        ],
        [
            "name" => "filter editable special",
            "search" => "!collection" . $snapcol,
            "permissions" => array_merge($restricted_permissions, ["ert1"]),
            "args" => ["editable_only" => true],
        ],
        [
            "name" => "filter access level restricted",
            "search" => "alpha",
            "args" => ["access" => 1],
            "permissions" => $restricted_permissions,
        ],
        // fixes: cases that were wrong before the fix they name
        [
            "name" => "order by field not joined",
            "search" => "alpha",
            "args" => ["order_by" => "field" . $snaptext],
        ],
        [
            "name" => "special relatedpushed disk usage",
            "search" => "!relatedpushed" . $res_a,
            "args" => ["return_disk_usage" => true],
        ],
        [
            "name" => "special related disk usage",
            "search" => "!related" . $res_a,
            "args" => ["return_disk_usage" => true],
        ],
        [
            "name" => "special geo with node",
            "search" => "!geo51bm1t52b0 " . NODE_TOKEN_PREFIX . $node_red,
        ],
        // archive states declared by search_special_archive_states()
        // "integrityfail" anywhere in the search covers every workflow state, even when keywords send it to
        // the standard query
        [
            "name" => "archive integrityfail with keyword",
            "search" => "!integrityfail alpha",
        ],
        // A collection covers any state; $search_all_workflow_states does not hand it to the workflow states hook
        [
            "name" => "archive collection all workflow",
            "search" => "!collection" . $snapcol,
            "config" => ["search_all_workflow_states" => true],
        ],
        [
            "name" => "archive list with keyword",
            "search" => "!list" . $res_a . " alpha",
            "args" => ["archive" => "2"],
        ],
        // keywords: every branch of search_keyword_classify()
        // Advanced search writes a full text term as "@FULL_TEXT:words". The older "full text" case above leaves the
        // colon out, so it pins the classifier dropping the first letter of the words instead.
        [
            "name" => "classify fulltext",
            "search" => "\"" . FULLTEXT_SEARCH_PREFIX . ":alpha beta\"",
        ],
        [
            "name" => "classify fulltext at sign",
            "search" => "\"" . FULLTEXT_SEARCH_PREFIX . ":alpha@beta\"",
        ],
        [
            "name" => "classify fulltext inner quotes",
            "search" => "\"" . FULLTEXT_SEARCH_PREFIX . ":" . FULLTEXT_SEARCH_QUOTES_PLACEHOLDER
                                                       . "alpha beta" . FULLTEXT_SEARCH_QUOTES_PLACEHOLDER . "\"",
        ],
        [
            "name" => "classify basic day",
            "search" => "basicyear:2024 basicmonth:05 basicday:17",
        ],
        [
            "name" => "classify numrange ignore filters",
            "search" => "snaptext:numrange1|100",
            "args" => ["ignore_filters" => true],
        ],
        [
            "name" => "classify numrange negative",
            "search" => "snaptext:numrangeneg5|10",
        ],
        [
            "name" => "classify numrange max only",
            "search" => "snaptext:numrange|100",
        ],
        [
            "name" => "classify numrange no numbers",
            "search" => "snaptext:numrange",
        ],
        [
            "name" => "classify fixed list unknown option",
            "search" => "snaplist:Green",
        ],
        [
            "name" => "classify fixed list ignore filters",
            "search" => "snaplist:Red",
            "args" => ["ignore_filters" => true],
        ],
        [
            "name" => "classify fixed list quoted",
            "search" => "\"snaplist:Red\"",
        ],
        [
            "name" => "classify special characters",
            "search" => "alpha-beta",
        ],
        [
            "name" => "classify special characters in field",
            "search" => "snaptext:alpha-beta",
        ],
        [
            "name" => "classify quoted unknown field",
            "search" => "\"notafield:alpha beta\"",
        ],
        // A special search identifier after the first word is an ordinary keyword without its "!"
        [
            "name" => "classify second special is a keyword",
            "search" => "alpha !last10",
        ],
        // Omitting within a field does not work: the term is quoted for its "-", then omits the literal
        // keyword "-alpha"
        [
            "name" => "classify field keyword omitted",
            "search" => "snaptext:-alpha",
        ],
        [
            "name" => "classify date any month",
            "search" => "snapdate:2024|nn|17",
        ],
        [
            "name" => "classify date quoted",
            "search" => "\"snapdate:2024\"",
        ],
        [
            "name" => "classify date range end only",
            "search" => "snapdate:rangeend2024-12-31",
        ],
        [
            "name" => "classify date range field",
            "search" => "snaprange:2024|05|17",
        ],
        [
            "name" => "classify date range field month",
            "search" => "snaprange:2024|05",
        ],
        [
            "name" => "classify date range field range",
            "search" => "snaprange:rangestart2024-01-01end2024-12-31",
        ],
        [
            "name" => "classify restricted date",
            "search" => "snapdate:2024",
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "classify restricted fulltext",
            "search" => "\"" . FULLTEXT_SEARCH_PREFIX . ":alpha beta\"",
            "permissions" => $restricted_permissions,
        ],
        // keywords: every branch of search_keyword_standard() and the unions it hands over to
        [
            "name" => "standard three keywords",
            "search" => "alpha beta gamma",
        ],
        [
            "name" => "standard keyword and phrase",
            "search" => "alpha \"beta gamma\"",
        ],
        [
            "name" => "standard comma separated",
            "search" => "alpha,beta",
        ],
        [
            "name" => "standard noadd keyword",
            "search" => "alpha and",
        ],
        [
            "name" => "standard omit unknown keyword",
            "search" => "alpha -zzqxomit",
        ],
        // The omit is lost when an unknown keyword is split at a separator: both parts become required keywords
        [
            "name" => "standard omit with separator",
            "search" => "-alpha.beta",
        ],
        [
            "name" => "standard unknown keyword alone",
            "search" => "zzqxalone",
        ],
        [
            "name" => "standard unknown field keyword",
            "search" => "snaptext:zzqxfield",
        ],
        // Alternatives work with or without a field prefix: split_keywords() keeps a term containing ";" whole, so its
        // parts are searched as an OR ("or keywords" above). An alternative that is not indexed is left out, and a
        // group of alternatives never produces a suggestion.
        [
            "name" => "standard or all unknown",
            "search" => "zzqxora;zzqxorb",
        ],
        [
            "name" => "standard or one unknown",
            "search" => "alpha;zzqxorc",
        ],
        [
            "name" => "standard consecutive or groups",
            "search" => "alpha;beta gamma;delta",
        ],
        [
            "name" => "standard or with keyword",
            "search" => "alpha;beta gamma",
        ],
        [
            "name" => "standard related keyword",
            "search" => "epsilon",
        ],
        [
            "name" => "standard related keyword in field",
            "search" => "snaptext:epsilon",
        ],
        [
            "name" => "standard related keyword stemming",
            "search" => "epsilon",
            "config" => ["stemming" => true],
        ],
        [
            "name" => "standard restricted related",
            "search" => "epsilon",
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "standard restricted or",
            "search" => "alpha;delta",
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "standard empty unknown field name",
            "search" => "!emptynosuchfield705",
        ],
        [
            "name" => "standard empty no field",
            "search" => "!empty",
        ],
        [
            "name" => "standard empty field not found",
            "search" => "!empty999999705",
        ],
        [
            "name" => "standard empty with keyword",
            "search" => "!empty" . $snaptext . " alpha",
        ],
        [
            "name" => "standard wildcard short",
            "search" => "al*",
        ],
        [
            "name" => "standard wildcard stop word",
            "search" => "abo*",
        ],
        [
            "name" => "standard wildcard middle",
            "search" => "a*a",
        ],
        [
            "name" => "standard wildcard in field",
            "search" => "snaptext:alp*",
        ],
        [
            "name" => "standard wildcard leading in field",
            "search" => "snaptext:*pha",
        ],
        [
            "name" => "standard wildcard or punctuation",
            "search" => "al-p*;be-t*",
        ],
        [
            "name" => "standard wildcard always in field",
            "search" => "snaptext:alpha",
            "config" => ["wildcard_always_applied" => true],
        ],
        [
            "name" => "standard restricted wildcard in field",
            "search" => "snaptext:alp*",
            "permissions" => $restricted_permissions,
        ],
        [
            "name" => "standard phrase single word",
            "search" => "\"alpha\"",
        ],
        [
            "name" => "standard phrase unknown word",
            "search" => "\"alpha zzqxphrase\"",
        ],
        [
            "name" => "standard phrase only noadd",
            "search" => "\"and the\"",
        ],
        [
            "name" => "standard phrase three words",
            "search" => "\"alpha beta gamma\"",
        ],
        [
            'name' => 'resource collection',
            'search' => '',
            'args' => ['resource_collection' => $snapcol],
        ],
        [
            'name' => 'resource collection keyword',
            'search' => 'beta',
            'args' => ['resource_collection' => $snapcol],
        ],
        [
            'name' => 'restricted resource collection',
            'search' => '',
            'permissions' => $restricted_permissions,
            'args' => ['resource_collection' => $snapcol],
        ],
        [
            'name' => 'custom access possible',
            'search' => '',
            'permissions' => array_merge($restricted_permissions, ['g']),
            'args' => ['exclude_confidential_overrides' => true, 'custom_access_mode' => 'possible'],
            'config' => ['custom_access' => true],
        ],
        [
            'name' => 'custom access candidates',
            'search' => 'beta',
            'permissions' => array_merge($restricted_permissions, ['g']),
            'args' => ['exclude_confidential_overrides' => true, 'custom_access_mode' => 'candidates'],
            'config' => ['custom_access' => true],
        ],
        [
            'name' => 'custom access confirmed',
            'search' => '',
            'permissions' => array_merge($restricted_permissions, ['g']),
            'args' => ['exclude_confidential_overrides' => true, 'custom_access_mode' => 'confirmed'],
            'config' => ['custom_access' => true],
        ],
        [
            'name' => 'custom access confirmed edit exception',
            'search' => '',
            'permissions' => array_merge($restricted_permissions, ['g']),
            'args' => [
                'exclude_confidential_overrides' => true,
                'custom_access_mode' => 'confirmed',
                'custom_access_edit_refs' => [$res_a],
            ],
            'config' => ['custom_access' => true],
        ],
        [
            'name' => 'custom access native page',
            'search' => '',
            'permissions' => $restricted_permissions,
            'args' => ['exclude_confidential_overrides' => true],
            'config' => ['custom_access' => true],
        ],
        [
            'name' => 'properties creation date start',
            'search' => '!propertiescreated_start:2024-01-01',
        ],
        [
            'name' => 'properties creation date end',
            'search' => '!propertiescreated_end:2024-12-31',
        ],
        [
            'name' => 'properties modification date start',
            'search' => '!propertiesmodified_start:2024-01-01',
        ],
        [
            'name' => 'properties modification date end',
            'search' => '!propertiesmodified_end:2024-12-31',
        ],
        [
            'name' => 'filter editable forced blocked type',
            'search' => 'alpha',
            'permissions' => array_merge($restricted_permissions, ['ert1', 'XE1']),
            'args' => ['editable_only' => true],
        ],
        [
            'name' => 'filter editable forced empty allowlist',
            'search' => 'alpha',
            'permissions' => array_merge($restricted_permissions, ['ert1', 'XE']),
            'args' => ['editable_only' => true],
        ],
        [
            'name' => 'filter editable blocked allowlisted type',
            'search' => 'alpha',
            'permissions' => array_merge($restricted_permissions, ['XE', 'XE-1', 'XE1']),
            'args' => ['editable_only' => true],
        ],
        [
            'name' => 'filter editable ordinary allowlist',
            'search' => 'alpha',
            'permissions' => array_merge($restricted_permissions, ['XE', 'XE-1']),
            'args' => ['editable_only' => true],
        ],
        [
            'name' => 'filter editable contributor empty allowlist',
            'search' => '',
            'permissions' => array_merge($restricted_permissions, ['XE']),
            'args' => ['editable_only' => true],
            'config' => ['edit_access_for_contributor' => true],
        ],
        // IDs refer to core-search-catalogue.md in cwe/resourcespace at 0a67987c1d17.
        // Use this corpus's fixture refs and vocabulary in place of the catalogue database's values.
        [
            'name' => 'H2 word and named option',
            'search' => 'beta snaplist:Red',
        ],
        [
            'name' => 'H3 field word and node',
            'search' => "snaptext:beta @@{$node_red}",
        ],
        [
            'name' => 'H4 word and two required nodes',
            'search' => "beta @@{$node_red}, @@{$node_blue}",
        ],
        [
            'name' => 'H5 field wildcard and node',
            'search' => "snaptext:alp* @@{$node_red}",
        ],
        [
            'name' => 'H6 positive and excluded nodes',
            'search' => "@@{$node_red}, @@!{$node_blue}",
        ],
        [
            'name' => 'H7 word and date',
            'search' => 'beta snapdate:2024',
        ],
        [
            'name' => 'H8 word node and date ordered by date',
            'search' => "beta @@{$node_red} snapdate:2024",
            'args' => ['order_by' => 'date'],
        ],
        [
            'name' => 'H9 word type and resource order',
            'search' => 'beta',
            'args' => ['restypes' => '1', 'order_by' => 'resourceid', 'sort' => 'asc'],
        ],
        [
            'name' => 'H10 word node type and archive states',
            'search' => "beta @@{$node_red}",
            'args' => ['restypes' => '1', 'archive' => '0,2'],
        ],
        [
            'name' => 'H11 collection keyword and collection order',
            'search' => "!collection{$snapcol} beta",
            'args' => ['order_by' => 'collection', 'sort' => 'asc'],
        ],
        [
            'name' => 'H12 last with trailing word',
            'search' => '!last1 beta',
        ],
        [
            'name' => 'H13 node and omitted word',
            'search' => "@@{$node_red} -delta",
        ],
        [
            'name' => 'H14 phrase and node',
            'search' => "\"alpha beta\" @@{$node_red}",
        ],
        [
            'name' => 'H15 positive and omitted words',
            'search' => 'beta -delta',
        ],
        [
            'name' => 'H16 word and numeric range',
            'search' => 'beta snaptext:numrange0|100',
        ],
        [
            'name' => 'H17 node and date',
            'search' => "@@{$node_red} snapdate:2024",
        ],
        [
            'name' => 'H18 named options and node',
            'search' => "snaplist:Red;Blue @@{$node_blue}",
        ],
        [
            'name' => 'H19 basic year and word',
            'search' => 'basicyear:2024 beta',
        ],
        [
            'name' => 'H20 basic year and node',
            'search' => "basicyear:2024 @@{$node_red}",
        ],
        [
            'name' => 'H21 two date fields',
            'search' => 'snapdate:2024 snaprange:2025',
        ],
        [
            'name' => 'H22 two wildcards',
            'search' => 'alp* gam*',
        ],
        [
            'name' => 'H23 phrase and omitted phrase',
            'search' => '"alpha beta" -"delta epsilon"',
        ],
        [
            'name' => 'H24 four words',
            'search' => 'alpha beta gamma running',
        ],
        [
            'name' => 'H25 two fields node and date',
            'search' => "title:alpha snaptext:beta @@{$node_red} snapdate:2024",
        ],
        [
            'name' => 'H26 collection and date',
            'search' => "!collection{$snapcol} snapdate:2024",
        ],
        [
            'name' => 'H27 contributions word and node',
            'search' => "!contributions{$userref} beta @@{$node_red}",
        ],
        [
            'name' => 'H28 list and node',
            'search' => "!list{$res_a}:{$res_b} @@{$node_blue}",
        ],
        [
            'name' => 'H29 field data and node',
            'search' => "!hasdata{$snaptext} @@{$node_red}",
        ],
        [
            'name' => 'H30 properties and date',
            'search' => "!propertiescu:{$userref} snapdate:2024",
        ],
        [
            'name' => 'H31 mixed words phrase node option date and omission',
            'search' => "beta \"alpha beta\" @@{$node_red} snaplist:Red snapdate:2024 -\"delta epsilon\"",
            'args' => ['restypes' => '1', 'order_by' => 'date'],
        ],
        [
            'name' => 'H32 plain alternatives and node',
            'search' => "alpha;delta @@{$node_red}",
        ],
        [
            'name' => 'H33 wildcard alternatives and node',
            'search' => "alp*;del* @@{$node_red}",
        ],
        [
            'name' => 'H34 field alternatives and node',
            'search' => "snaptext:alpha;delta @@{$node_blue}",
        ],
        [
            'name' => 'H35 date range node and word',
            'search' => "snapdate:rangestart2024-01-01end2024-12-31 @@{$node_red} beta",
        ],
        [
            'name' => 'H36 year as a word and keyword',
            'search' => '2024 beta',
        ],
        [
            'name' => 'H37 type name and keyword',
            'search' => 'photo beta',
        ],
        [
            'name' => 'H38 collection type and archive',
            'search' => "!collection{$snapcol} beta",
            'args' => ['restypes' => '2', 'archive' => '2'],
        ],
        [
            'name' => 'F5 last with node',
            'search' => "!last10 @@{$node_red}",
        ],
        [
            'name' => 'F17 collection comma and keyword',
            'search' => "!collection{$snapcol}, beta",
        ],
        [
            'name' => 'F23 related resource and keyword',
            'search' => "!related{$res_a} beta",
        ],
        [
            'name' => 'F31 resource with digits in a qualifier',
            'search' => '!resource416, snapdate:2024',
        ],
        [
            'name' => 'F44 field data and keyword',
            'search' => "!hasdata{$snaptext} beta",
        ],
        [
            'name' => 'F60 property with keyword',
            'search' => "!propertiescu:{$userref} beta",
        ],
        [
            'name' => 'F68 second command after last',
            'search' => "!last1 !collection{$snapcol}",
        ],
        [
            'name' => 'F69 last with comma before keyword',
            'search' => '!last1, beta',
        ],
        [
            'name' => 'I1 no space after collection',
            'search' => "!collection{$snapcol},delta",
        ],
        [
            'name' => 'I2 comma without space',
            'search' => 'alpha,beta',
        ],
        [
            'name' => 'I3 comma inside field term',
            'search' => 'snaptext:alpha,beta',
        ],
        [
            'name' => 'I4 repeated keyword',
            'search' => 'beta beta',
        ],
        [
            'name' => 'I5 surrounding spaces',
            'search' => '   beta   ',
        ],
        [
            'name' => 'I6 trailing colon',
            'search' => 'beta:',
        ],
        [
            'name' => 'I7 leading colon',
            'search' => ':beta',
        ],
        [
            'name' => 'I8 unbalanced quote',
            'search' => '"beta',
        ],
        [
            'name' => 'I9 upper-case special command',
            'search' => '!LAST10',
        ],
        [
            'name' => 'I10 nodes without a space',
            'search' => "@@{$node_red},@@{$node_blue}",
        ],
        [
            'name' => 'I11 upper-case field and value',
            'search' => 'SNAPTEXT:ALPHA',
        ],
        [
            'name' => 'I12 truncated quoted dropdown value',
            'search' => '"snaplist:ocial medi"',
        ],
        [
            'name' => 'J1 list words field nodes and type',
            'search' => "!list{$res_a}:{$res_b} alpha, beta, snaptext:alpha, @@{$node_red}@@{$node_blue}",
            'args' => ['restypes' => '1', 'order_by' => 'resourceid', 'sort' => 'asc'],
        ],
        [
            'name' => 'J2 properties preceding list and qualifiers',
            'search' => "!propertiescu:$userref ,!list$res_b alpha, beta, snaptext:alpha, @@$node_red@@$node_blue",
            'args' => ['restypes' => '1', 'order_by' => 'resourceid', 'sort' => 'asc'],
        ],
        [
            'name' => 'J3 posted prefix without space',
            'search' => "!contributions{$userref},delta",
        ],
        [
            'name' => 'J4 posted prefix and two qualifiers',
            'search' => "!contributions{$userref},snaptext:delta, alpha",
        ],
        [
            'name' => 'J5 range from year only',
            'search' => 'snapdate:rangestart2024',
        ],
        [
            'name' => 'J6 range between months',
            'search' => 'snapdate:rangestart2024-05end2024-06-31',
        ],
        [
            'name' => 'J8 checkbox options OR and word',
            'search' => "beta, @@{$node_red}@@{$node_blue}",
        ],
        [
            'name' => 'J9 checkbox options AND and word',
            'search' => "beta, @@{$node_red}, @@{$node_blue}",
        ],
        [
            'name' => 'J10 dropdown node and word',
            'search' => "beta, @@{$node_blue}",
        ],
        [
            'name' => 'J11 property prefix word and field',
            'search' => "!propertiescu:{$userref} ,beta, snaptext:alpha",
        ],
        [
            'name' => 'J12 full text and word',
            'search' => 'beta, "@FULL_TEXT:alpha gamma"',
        ],
        [
            'name' => 'J13 date and range on the same field',
            'search' => 'snapdate:2024-05, snapdate:rangestart2024-05-01end2024-05-31',
        ],
        [
            'name' => 'A19 hyphenated text',
            'search' => 'alpha-beta',
        ],
        [
            'name' => 'A20 apostrophe in text',
            'search' => 'alpha\'s',
        ],
        [
            'name' => 'A28 fulltext required terms',
            'search' => '"@FULL_TEXT:+alpha +beta"',
        ],
        [
            'name' => 'A34 fulltext excluded term',
            'search' => '"@FULL_TEXT:+beta -alpha"',
        ],
        [
            'name' => 'B16 omitted field prefix',
            'search' => '-snaptext:alpha',
        ],
        [
            'name' => 'B17 omitted field value',
            'search' => 'snaptext:-alpha',
        ],
        [
            'name' => 'B18 field stop word',
            'search' => 'snaptext:the',
        ],
        [
            'name' => 'B20 two terms on one field',
            'search' => 'snaptext:alpha, snaptext:beta',
        ],
        [
            'name' => 'B21 two named fields',
            'search' => 'title:alpha, snaptext:beta',
        ],
        [
            'name' => 'C7 required options by name',
            'search' => 'snaplist:Red, snaplist:Blue',
        ],
        [
            'name' => 'C18 exclusion inside node group',
            'search' => "@@!{$node_red}@@{$node_blue}",
        ],
        [
            'name' => 'C19 missing node',
            'search' => '@@999999999',
        ],
        [
            'name' => 'C23 named option and explicit node',
            'search' => "snaplist:Red, @@{$node_blue}",
        ],
        [
            'name' => 'D8 open precision date bounds',
            'search' => 'snapdate:rangestart2024-00-00end2024-12-99',
        ],
        [
            'name' => 'D9 upper bound with day 31',
            'search' => 'snapdate:rangestart2024-01-01end2024-02-31',
        ],
        [
            'name' => 'D15 month without year',
            'search' => 'snapdate:nnnn|05',
        ],
        [
            'name' => 'D26 two years on one date field',
            'search' => 'snapdate:2024, snapdate:2025',
        ],
        [
            'name' => 'D27 alternatives on a date field',
            'search' => 'snapdate:2024;2025',
        ],
        [
            'name' => 'E5 decimal bounds',
            'search' => 'snaptext:numrange3|3.14',
        ],
        [
            'name' => 'A4 upper case words',
            'search' => 'ALPHA BETA',
        ],
        [
            'name' => 'A22 reverse related keyword',
            'search' => 'zeta',
        ],
        [
            'name' => 'B10 punctuation within a field',
            'search' => 'snaptext:alpha-beta',
        ],
        [
            'name' => 'B11 dots within a field',
            'search' => 'snaptext:alpha.beta',
        ],
        [
            'name' => 'C5 wildcard option name',
            'search' => 'snaplist:Re*',
        ],
        [
            'name' => 'C25 multi-word option alternative',
            'search' => 'snaplist:Dark Red;Blue',
        ],
        [
            'name' => 'C26 option alternative and partial name',
            'search' => 'snaplist:Blue;Re',
        ],
        [
            'name' => 'D13 basic year and month',
            'search' => 'basicyear:2024, basicmonth:05',
        ],
        [
            'name' => 'D14 basic year month and day',
            'search' => 'basicyear:2024, basicmonth:05, basicday:17',
        ],
        [
            'name' => 'F67 unknown special command',
            'search' => '!nosuchsearch',
        ],
        [
            'name' => 'G3 Global resource types',
            'search' => 'beta',
            'args' => ['restypes' => 'Global'],
        ],
        [
            'name' => 'G4 Global followed by a resource type',
            'search' => 'beta',
            'args' => ['restypes' => 'Global,1'],
        ],
        [
            'name' => 'G10 empty archive parameter',
            'search' => 'beta',
            'args' => ['archive' => ''],
        ],
        [
            'name' => 'G34 year day limit',
            'search' => 'beta',
            'args' => ['recent_search_daylimit' => '365'],
        ],
        [
            'name' => 'G35 quarter day limit',
            'search' => 'beta',
            'args' => ['recent_search_daylimit' => '90'],
        ],
        [
            'name' => 'G37 navigating to next result',
            'search' => 'beta',
            'args' => ['go' => 'next'],
        ],
    ];

    $expansion_cases = [
        'named options with AND logic' => [
            'search' => 'snaplist:Red;Blue',
            'config' => ['category_tree_search_use_and_logic' => true],
            'refs' => [$related, $whole],
        ],
        'named options excluding an explicit node' => [
            'search' => "snaplist:Red;Blue @@!{$node_blue}",
            'refs' => [$direct],
        ],
        'same node by name and ref' => [
            'search' => "snaplist:Red @@{$node_red}",
            'refs' => [$related, $direct, $whole],
        ],
        'two fixed lists and an explicit node' => [
            'search' => "snaplist:Red snapshape:Square @@{$node_blue}",
            'refs' => [$related],
        ],
        'same node required and excluded' => [
            'search' => "snaplist:Red @@!{$node_red}",
            'refs' => [],
        ],
        // Trunk matches the literal alternatives without expanding epsilon to zeta.
        'related keyword inside alternatives' => [
            'search' => 'epsilon;delta',
            'refs' => [$direct, $parts, $whole],
        ],
        'related keyword with omission' => [
            'search' => 'epsilon -gamma',
            'refs' => [$related, $parts],
        ],
        'field scoped related keyword with omission' => [
            'search' => 'snaptext:epsilon -gamma',
            'refs' => [$related],
        ],
        'related keyword and stemmed alternatives' => [
            'search' => 'epsilon foxes;delta',
            'config' => ['stemming' => true],
            'refs' => [$related, $parts],
        ],
        'separator indexed verbatim' => [
            'search' => $verbatim,
            'refs' => [$whole],
        ],
        'separator split across fields' => [
            'search' => $split,
            'refs' => [$parts, $whole],
        ],
        'separator split within a field' => [
            'search' => "snaptext:$split",
            'refs' => [$parts],
        ],
    ];
    foreach ($expansion_cases as $name => $case) {
        $cases[] = ['name' => $name, 'args' => ['archive' => '2']] + $case;
    }

    // -----------------------------------------------------------------------------------------------------------------
    // Run the corpus
    // -----------------------------------------------------------------------------------------------------------------
    $raw_results = [];
    $count_queries = [];
    $corrected_edit_cases = [
        'filter editable forced blocked type' => [
            'reference' => 'filter editable full', 'refs' => [$res_a],
        ],
        'filter editable forced empty allowlist' => [
            'reference' => 'filter editable full', 'refs' => [$res_a],
        ],
        'filter editable contributor empty allowlist' => [
            'reference' => 'restricted empty search', 'refs' => [$res_b, $res_a],
        ],
    ];
    $count_cases = [
        'empty search', 'single keyword', 'restricted empty search', 'special collection',
        'H6 positive and excluded nodes', 'H8 word node and date ordered by date',
        'H31 mixed words phrase node option date and omission',
        'custom access confirmed', 'user search filter with omit', 'H11 collection keyword and collection order',
        'compound saved filter', 'compound saved filter with keyword',
        ...array_keys($corrected_edit_cases),
    ];
    foreach ($cases as $case) {
        // Reset to a known state for every case
        $GLOBALS['userpermissions'] = $case['permissions'] ?? $admin_permissions;
        foreach (array_merge($default_config, $case['config'] ?? []) as $config_name => $config_value) {
            $GLOBALS[$config_name] = $config_value;
        }
        $arguments = array_merge($default_args, $case['args'] ?? []);
        $settings = array_intersect_key($GLOBALS, array_fill_keys(array_merge(
            array_keys($default_config),
            ['userref', 'usergroup', 'userpermissions', 'view_title_field', 'sort_fields',
                'thumbs_display_fields', 'list_display_fields', 'data_joins', 'config_sheetlist_fields',
                'config_sheetthumb_fields', 'config_sheetsingle_fields', 'metadata_template_title_field',
                'related_pushed_order_by']
        ), true));
        $raw_results[$case['name']] = $capture
            ? pestSearchSnapshotCapture($case, $arguments, $settings)
            : do_search($case['search'], ...$arguments);

        if (in_array($case['name'], $count_cases, true)) {
            $GLOBALS['config_show_performance_footer'] = true;
            $GLOBALS['query_cache_enabled'] = false;
            $GLOBALS['querylog'] = [];
            // A zero-length page requires a count even when the fixtures match fewer than one full page.
            $page = do_search($case['search'], ...array_merge($arguments, [
                'returnsql' => false, 'fetchrows' => [0, 0],
            ]));
            expect($page)->toHaveKeys(['data', 'total']);
            foreach ($GLOBALS['querylog'] as $sql => $details) {
                if (str_starts_with($sql, 'SELECT COUNT(*) AS `value` FROM (')) {
                    $count_queries[$case['name']] = new PreparedStatementQuery($sql, $details['params']);
                    break;
                }
            }
            expect($count_queries)->toHaveKey($case['name']);
            $GLOBALS['config_show_performance_footer'] = false;
        }
    }
    $GLOBALS['userpermissions'] = $admin_permissions;

    // Join the sort field only for these searches so earlier projections keep their original fields.
    $version_field = $fixtures->field('Snapshot version', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'snapversion');
    $sort_columns = array_intersect_key(get_resource_type_field_columns(), ['sort_method' => true]);
    expect(save_resource_type_field(
        $version_field,
        $sort_columns,
        ['sort_method' => FIELD_SORT_METHODS['dot-notation']]
    ))->toBeTrue();
    $GLOBALS['data_joins'][] = $version_field;
    $GLOBALS['sort_fields'][] = $version_field;
    $version_search = 'snaptext:beta';
    $version_options = ['archive' => '2', 'order_by' => 'field' . $version_field, 'stats_logging' => false];
    foreach (['asc', 'desc'] as $direction) {
        $raw_results["dot-notation order $direction"] = do_search(
            $version_search,
            ...array_merge($version_options, ['sort' => $direction, 'returnsql' => true])
        );
    }

    // -----------------------------------------------------------------------------------------------------------------
    // Normalise
    // -----------------------------------------------------------------------------------------------------------------
    $maps = [
        'resource_type_field' => array_column(ps_query('SELECT ref, name FROM resource_type_field'), 'name', 'ref'),
        'node' => array_column(
            ps_query('SELECT ref, name FROM node WHERE resource_type_field IN (?, ?)', ['i', $snaplist, 'i', $shape]),
            'name',
            'ref'
        ),
        // Read after the corpus has run, so that a keyword a search created would be named too
        'keyword' => array_column(ps_query('SELECT ref, keyword FROM keyword'), 'keyword', 'ref'),
        'resource' => [$res_a => 'a', $res_b => 'b'],
        'user' => [$userref => 'USER'],
        'usergroup' => [$usergroup => 'GROUP'],
        'collection' => [$snapcol => 'COL'],
    ];
    $maps['created_by'] = $maps['user'];
    // A keyword whose text is a resource ID is named after the resource, so that the token is stable
    foreach ($maps['keyword'] as $keyword_ref => $keyword_text) {
        if (isset($maps['resource'][(int) $keyword_text]) && (string) (int) $keyword_text === (string) $keyword_text) {
            $maps['keyword'][$keyword_ref] = '{R:' . $maps['resource'][(int) $keyword_text] . '}';
        }
    }

    if ($capture) {
        $normalise = static fn ($result): array => pestSearchSnapshotNormalise($result, $maps);
        $snapshot = [
            'searches' => array_map($normalise, $raw_results),
            'counts' => array_map($normalise, $count_queries),
            'unindexed_keywords' => ps_array(
                'SELECT k.keyword AS value FROM keyword k'
                    . ' WHERE NOT EXISTS (SELECT 1 FROM node_keyword nk WHERE nk.keyword = k.ref)'
                    . ' ORDER BY k.keyword',
                []
            ),
        ];
        if ((string) getenv('RS_TEST_UPDATE_SNAPSHOTS') !== '') {
            $source = "<?php\n\n"
                . "// Captured from unchanged SVN trunk r30491, including its existing failures.\n"
                . "// See the adjacent provenance JSON. Do not regenerate with the pipeline.\n\n"
                . 'return ' . pestSearchSnapshotExport($snapshot, '') . ";\n";
            expect(file_put_contents($trunk_path, $source))->toBe(strlen($source));
        }
        expect($snapshot)->toBe(require $trunk_path);
        return;
    }

    $trunk = require $trunk_path;
    expect(array_keys($raw_results))->toBe(array_keys($trunk['searches']));
    $GLOBALS['use_error_exception'] = true;

    // Old searches created orphan keywords. Recreate only those referenced by the captured SQL, after the
    // pipeline has finished compiling, so its no-keyword-creation behaviour is still exercised independently.
    $keyword_names = array_flip(array_filter($maps['keyword'], 'is_string'));
    $new_keywords = [];
    $fixtures->onCleanup(static function () use (&$new_keywords): void {
        if ($new_keywords === []) {
            return;
        }
        ps_query(
            'DELETE FROM keyword WHERE ref IN (' . ps_param_insert(count($new_keywords)) . ')',
            ps_param_fill($new_keywords, 'i')
        );
        clear_query_cache('keyword');
    });
    $GLOBALS['resolve_keyword_cache'] = [];
    foreach (array_merge($trunk['searches'], $trunk['counts']) as $entry) {
        foreach ($entry['parameters'] ?? [] as $value) {
            if (!is_string($value) || !preg_match('/^\{K:([^{}]+)\}$/', $value, $match)) {
                continue;
            }
            $word = $match[1];
            if (isset($keyword_names[$word])) {
                continue;
            }
            expect(in_array($word, $trunk['unindexed_keywords'], true))->toBeTrue($word);
            $ref = resolve_keyword($word, true, false, false);
            expect($ref)->toBeInt()->toBeGreaterThan(0);
            $maps['keyword'][$ref] = $word;
            $keyword_names[$word] = $ref;
            $new_keywords[] = $ref;
        }
    }
    if ($new_keywords !== []) {
        expect((int) ps_value(
            'SELECT COUNT(*) AS value FROM node_keyword WHERE keyword IN ('
                . ps_param_insert(count($new_keywords)) . ')',
            ps_param_fill($new_keywords, 'i'),
            0
        ))->toBe(0);
    }
    $differences = [];
    $invalid_trunk_queries = [
        'special unused disk usage' => ['syntax', 'special unused'],
        'special relatedpushed disk usage' => ['syntax', 'special relatedpushed'],
        'filter height min' => ["Unknown column 'dim.height'", null],
    ];
    foreach ($trunk['searches'] as $case_name => $entry) {
        $result = $raw_results[$case_name];
        if ($result instanceof PreparedStatementQuery) {
            expect(count($result->parameters))->toBe(2 * substr_count($result->sql, '?'), $case_name);
        }

        // Existing, deliberate differences must remain explicit; new discrepancies must fail the comparison.
        if ($case_name === 'order by field not joined') {
            expect($entry['result']['historical_error'])->toBe(ErrorException::class)
                ->and(trim($result->sql))->toMatch('/ORDER BY\s+r\.ref desc$/i')
                ->and(array_column(ps_query($result->sql, $result->parameters), 'ref'))->toBe([$res_a]);
            continue;
        }
        if ($case_name === 'standard unknown keyword alone') {
            expect($entry['result'])->toBe('<i>zzqxomit</i>')
                ->and($result)->toBe('');
            continue;
        }
        if (in_array($case_name, ['standard empty unknown field name', 'standard empty no field'], true)) {
            expect($entry)->toHaveKey('sql')
                ->and($result)->toBeFalse();
            continue;
        }
        if ($case_name === 'standard empty field not found') {
            expect($entry['result'])->toBe([
                'historical_exit' => true,
                'http_status' => 403,
                'message' => 'Field ID not found.',
            ])->and($result)->toBeFalse();
            continue;
        }
        if (array_key_exists('result', $entry)) {
            expect($result)->toBe($entry['result'], $case_name);
            continue;
        }
        expect($result)->toBeInstanceOf(PreparedStatementQuery::class);
        if ($case_name === 'wildcard always short type') {
            // Trunk supplies an extra keyword binding. Its invalid statement cannot serve as an executable oracle.
            expect($entry['parameter_mismatch'])->toBe('placeholders=2 parameters=3')
                ->and(ps_query($result->sql, $result->parameters))->toBe([]);
            continue;
        }
        expect($entry)->not->toHaveKey('parameter_mismatch');
        $original = pestSearchSnapshotRestore($entry, $maps);
        if (isset($corrected_edit_cases[$case_name])) {
            // Check each corrected edit exception against a valid search in the original trunk baseline.
            $expected = $corrected_edit_cases[$case_name];
            $reference = pestSearchSnapshotRestore($trunk['searches'][$expected['reference']], $maps);
            $rows = ps_query($result->sql, $result->parameters);
            expect(ps_query($original->sql, $original->parameters))->toBe([])
                ->and($rows)->toBe(ps_query($reference->sql, $reference->parameters))
                ->and(array_column($rows, 'ref'))->toBe($expected['refs']);
            continue;
        }
        if ($case_name === 'empty field by name') {
            // Trunk binds a field name as an integer and searches a different, empty field.
            expect(array_column(ps_query($original->sql, $original->parameters), 'ref'))->toBe([$res_b, $res_a])
                ->and(ps_query($result->sql, $result->parameters))->toBe([]);
            continue;
        }
        if ($case_name === 'empty field name underscore') {
            // Trunk parses the short name as a phrase; both fixtures actually have this field empty.
            expect(ps_query($original->sql, $original->parameters))->toBe([])
                ->and(array_column(ps_query($result->sql, $result->parameters), 'ref'))->toBe([$res_b, $res_a]);
            continue;
        }
        if (isset($invalid_trunk_queries[$case_name])) {
            [$error_message, $base_case] = $invalid_trunk_queries[$case_name];
            expect(static fn () => ps_query($original->sql, $original->parameters))
                ->toThrow(ErrorException::class, $error_message);
            $rows = ps_query($result->sql, $result->parameters);
            if ($base_case === null) {
                expect($rows)->toBe([]);
            } else {
                $base_query = pestSearchSnapshotRestore($trunk['searches'][$base_case], $maps);
                $base_rows = ps_query($base_query->sql, $base_query->parameters);
                expect($rows)->toHaveCount(1)
                    ->and($rows[0])->toHaveKeys(['total_disk_usage', 'total_resources'])
                    ->and($rows[0]['total_resources'])->toBe(count($base_rows));
            }
            continue;
        }
        if ($case_name === 'special duplicates of resource disk usage') {
            // Trunk returns resource rows instead of the requested disk-usage aggregate.
            expect(ps_query($original->sql, $original->parameters))->toBe([]);
            $rows = ps_query($result->sql, $result->parameters);
            expect($rows)->toHaveCount(1)
                ->and($rows[0])->toHaveKey('total_disk_usage')
                ->and($rows[0]['total_disk_usage'])->toBeNull()
                ->and($rows[0]['total_resources'])->toBe(0);
            continue;
        }
        try {
            $pipeline_rows = ps_query($result->sql, $result->parameters);
            $trunk_rows = ps_query($original->sql, $original->parameters);
            if (isset($expansion_cases[$case_name])) {
                expect(array_column($trunk_rows, 'ref'))
                    ->toEqualCanonicalizing($expansion_cases[$case_name]['refs'], $case_name);
            }
            if ($pipeline_rows !== $trunk_rows) {
                $columns = array_fill_keys([
                    'ref', 'resource', 'score', 'group_access', 'user_access', 'resultant_access', 'total_hit_count',
                ], true);
                $differences[$case_name] = [
                    'trunk' => array_map(static fn ($row) => array_intersect_key($row, $columns), $trunk_rows),
                    'pipeline' => array_map(static fn ($row) => array_intersect_key($row, $columns), $pipeline_rows),
                ];
            }
        } catch (Throwable $error) {
            $differences[$case_name] = ['query_error' => $error->getMessage()];
        }
    }

    expect(array_keys($count_queries))->toBe(array_keys($trunk['counts']));
    foreach ($count_queries as $case_name => $query) {
        expect(count($query->parameters))->toBe(2 * substr_count($query->sql, '?'), $case_name . ' count');
        $original = pestSearchSnapshotRestore($trunk['counts'][$case_name], $maps);
        if (isset($corrected_edit_cases[$case_name])) {
            $expected_total = count($corrected_edit_cases[$case_name]['refs']);
            expect((int) ps_value($original->sql, $original->parameters, -1))->toBe(0)
                ->and((int) ps_value($query->sql, $query->parameters, -1))->toBe($expected_total);
        } else {
            expect(ps_query($query->sql, $query->parameters))
                ->toBe(ps_query($original->sql, $original->parameters), $case_name . ' count');
        }
        if ($case_name !== 'special collection') {
            // Both implementations should count identity columns without selecting display fields or relevance.
            $projection = strstr($query->sql, ' FROM resource r', true);
            expect($projection)->not->toContain('r.file_extension', 'r.creation_date', 'h.score', 'total_hit_count');
        }
    }
    expect($differences)->toBe([], 'Unreviewed differences from original SVN trunk r30491 SQL');

    // Replay only the compound filter cases with resources that distinguish the two rules.
    $red_blue = $fixtures->resource(1, 0);
    $blue_amber = $fixtures->resource(1, 0);
    add_resource_nodes($red_blue, [$node_red, $node_blue]);
    add_resource_nodes($blue_amber, [$node_blue, $node_amber]);
    foreach ([$red_blue, $blue_amber] as $ref) {
        expect(update_field($ref, $snaptext, 'beta'))->toBeTrue();
    }
    expect(filter_check($compound_filter, get_resource_nodes($red_blue)))->toBeFalse()
        ->and(filter_check($compound_filter, get_resource_nodes($blue_amber)))->toBeTrue();

    foreach (['compound saved filter', 'compound saved filter with keyword'] as $case_name) {
        $search = $raw_results[$case_name];
        $count = $count_queries[$case_name];
        $original_search = pestSearchSnapshotRestore($trunk['searches'][$case_name], $maps);
        $original_count = pestSearchSnapshotRestore($trunk['counts'][$case_name], $maps);

        // Trunk ORed the inclusion and exclusion within the first rule, admitting Red + Blue.
        expect(array_column(ps_query($original_search->sql, $original_search->parameters), 'ref'))
            ->toEqualCanonicalizing([$res_a, $red_blue, $blue_amber])
            ->and((int) ps_value($original_count->sql, $original_count->parameters, -1))->toBe(3)
            ->and(array_column(ps_query($search->sql, $search->parameters), 'ref'))
            ->toEqualCanonicalizing([$res_a, $blue_amber])
            ->and((int) ps_value($count->sql, $count->parameters, -1))->toBe(2);
    }

    $versions = [];
    foreach (['1.9', '1.2', '1.10', '1.2'] as $value) {
        $ref = $fixtures->resource(1, 2);
        expect(update_field($ref, $snaptext, 'beta'))->toBeTrue()
            ->and(update_field($ref, $version_field, $value))->toBeTrue();
        $versions[] = $ref;
    }
    update_fieldx($version_field);
    foreach (['asc' => [1, 3, 0, 2], 'desc' => [2, 0, 3, 1]] as $direction => $indexes) {
        $expected = array_map(static fn (int $index): int => $versions[$index], $indexes);
        $original = pestSearchSnapshotRestore($trunk['searches']["dot-notation order $direction"], $maps);
        $original_refs = array_column(ps_query($original->sql, $original->parameters), 'ref');
        expect($original_refs)->toBe($expected);

        // Split the tied 1.2 values across the page boundary in both directions.
        $split = $direction === 'asc' ? 1 : 3;
        foreach ([[0, $split], [$split, 4 - $split]] as [$offset, $limit]) {
            $page = do_search($version_search, ...array_merge($version_options, [
                'sort' => $direction, 'fetchrows' => [$offset, $limit],
            ]));
            expect(array_column($page['data'], 'ref'))->toBe(array_slice($original_refs, $offset, $limit))
                ->and((int) $page['total'])->toBe(count($original_refs));
        }
    }
});
