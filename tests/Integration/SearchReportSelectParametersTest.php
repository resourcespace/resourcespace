<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['userpermissions', 'userderestrictfilter']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * The select list has parameters for a user with the 'g' permission and an 'X' permission, one for each restricted
 * resource type, and for a user whose group has a derestrict filter. Every query the search builds must bind
 * them, including the one that returns no results when the user lacks the 't' permission or the report cannot be
 * shown as resources.
 */
it('binds the parameters of the select list in every !report search', function (
    array $permissions,
    bool $derestrict,
    string $report_kind,
    bool $may_report,
    bool $has_results,
) use (&$fixtures): void {
    // A resource of each of two types, a field and node for the derestrict filter, and two reports
    $type1 = $fixtures->resource(1, 0);
    $type2 = $fixtures->resource(2, 0);
    $resources = [$type1, $type2];

    $field = $fixtures->field('Report list', 0, FIELD_TYPE_CHECK_BOX_LIST, 'report' . generateRandomTestID(8), true);
    $node = set_node(null, $field, 'Open', '', 10);
    $filter = save_filter(0, 'Report filter ' . generateRandomTestID(8), (string) RS_FILTER_ALL);
    expect($node)->toBeInt()->and($filter)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_filter($filter));
    save_filter_rule('new', $filter, [[RS_FILTER_NODE_IN, [$node]]]);

    $insert_report = static function (string $name, string $query) use ($fixtures): int {
        ps_query(
            'INSERT INTO report (`name`, `query`, support_non_correlated_sql) VALUES (?, ?, 0)',
            ['s', $name, 's', $query]
        );
        $report = (int) sql_insert_id();
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM report WHERE ref = ?', ['i', $report]));
        return $report;
    };
    $report = $insert_report(
        'Search test resources',
        "SELECT r.ref AS 'thumbnail' FROM resource AS r WHERE r.ref IN ({$type1}, {$type2})"
    );
    $report_plain = $insert_report('Search test no thumbnail', "SELECT ref FROM resource WHERE ref = {$type1}");
    $report_missing = (int) ps_value('SELECT MAX(ref) value FROM report', [], 0) + 1;

    $searched_report = ['resources' => $report, 'missing' => $report_missing, 'plain' => $report_plain][$report_kind];
    $GLOBALS['userpermissions'] = $may_report ? [...$permissions, 't'] : $permissions;
    $GLOBALS['userderestrictfilter'] = $derestrict ? $filter : '';
    $search = "!report{$searched_report}";

    $sql = do_search($search, returnsql: true);
    expect($sql)->toBeInstanceOf(PreparedStatementQuery::class)
        ->and(intdiv(count($sql->parameters), 2))->toBe(substr_count($sql->sql, '?'));

    $results = do_search($search);
    $found = is_array($results) ? array_map('intval', array_column($results, 'ref')) : [];
    expect($found)->toEqualCanonicalizing($has_results ? $resources : []);
})->with([
    'restricted resource type' => [['s', 'g', 'f*', 'e0', 'X1'], false],
    'derestrict filter' => [['s', 'f*', 'e0'], true],
    'no parameters in the select list' => [['s', 'g', 'f*', 'e0'], false],
])->with([
    "no 't' permission" => ['resources', false, false],
    'missing report' => ['missing', true, false],
    'no thumbnail column' => ['plain', true, false],
    'report of resources' => ['resources', true, true],
]);
