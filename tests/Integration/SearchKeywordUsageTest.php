<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['stemming']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * A searched word that is not an indexed keyword can match nothing. The "-word", "field:word", "word*", "a;b" and
 * "!empty" forms, and a number that is a resource ID, used to create a keyword for it, and usage was then logged
 * against that keyword. A group of alternatives was logged as one keyword named after the whole group; each
 * alternative that exists is logged now. With stemming, the stem of a related keyword was created as well.
 */
it('adds no keyword rows and logs usage only for keywords that exist', function (
    string $search,
    array $expected_indexes,
    ?array $logged_words,
    bool $stemming,
) use (&$fixtures): void {
    $GLOBALS['stemming'] = false;
    $id = generateRandomTestID(8);
    $name = 'usage' . $id;
    $word_a = "used{$id}a";
    $word_b = "used{$id}b";
    $orphan = 'orphan' . $id;

    $field = $fixtures->field('Usage test', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    $empty = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($first, $field, $word_a, $errors))->toBeTrue()
        ->and(update_field($second, $field, $word_b, $errors))->toBeTrue();
    // A keyword that no resource uses, as is left behind when the last resource with a word is deleted
    resolve_keyword($orphan, true, true, false);

    // Resources indexed with stemming: a searched word, a word related to it, and a related word nothing is
    // indexed by. The words are invented, so that their stems are known and nothing else uses them.
    $GLOBALS['stemming'] = true;
    $stem_first = $fixtures->resource(1, 0);
    $stem_related = $fixtures->resource(1, 0);
    expect(update_field($stem_first, $field, 'glimberings', $errors))->toBeTrue()
        ->and(update_field($stem_related, $field, 'snorflings', $errors))->toBeTrue();
    save_related_keywords('glimberings', 'snorflings,trindlers');
    $GLOBALS['stemming'] = false;
    $fixtures->onCleanup(static function () use ($orphan, $id): void {
        save_related_keywords('glimberings', '');
        ps_query(
            'DELETE FROM keyword WHERE keyword IN (?, ?) OR keyword LIKE ?',
            ['s', $orphan, 's', 'trindlers', 's', "zzqx%{$id}"]
        );
        clear_query_cache('keyword');
        $GLOBALS['resolve_keyword_cache'] = [];
        $GLOBALS['related_keywords_cache'] = [];
    });

    $resources = [$first, $second, $empty, $stem_first, $stem_related];

    // A keyword for the number of the first resource is not expected to exist, but allow for one
    $number = (string) $first;
    $number_words = resolve_keyword($number, false, true, false) === false ? [] : [$number];

    // Keyword usage logged so far, as "statistic|keyword ref" => count
    $usage = static function (): array {
        $rows = ps_query(
            'SELECT activity_type, object_ref, SUM(`count`) AS total FROM daily_stat'
                . " WHERE activity_type LIKE 'Keyword usage%' GROUP BY activity_type, object_ref"
        );
        $totals = [];
        foreach ($rows as $row) {
            $totals[$row['activity_type'] . '|' . $row['object_ref']] = (int) $row['total'];
        }
        return $totals;
    };
    $keyword_count = static fn (): int => (int) ps_value('SELECT COUNT(*) value FROM keyword', [], 0);
    $bindings = [
        '{first}' => $word_a,
        '{second}' => $word_b,
        '{field}' => $name,
        '{field_ref}' => (string) $field,
        '{id}' => $id,
        '{number}' => $number,
        '{orphan}' => $orphan,
    ];
    $search = strtr($search, $bindings);
    $expected = array_map(static fn (int $index): int => $resources[$index], $expected_indexes);
    $logged_words ??= $number_words === [] ? [] : ['Keyword usage' => $number_words];
    foreach ($logged_words as $statistic => $words) {
        $logged_words[$statistic] = array_map(static fn (string $word): string => strtr($word, $bindings), $words);
    }
    $GLOBALS['stemming'] = $stemming;

    $logged_expected = [];
    foreach ($logged_words as $statistic => $words) {
        foreach ($words as $word) {
            $keyref = resolve_keyword($word, false, true, false);
            expect($keyref)->not->toBeFalse("the keyword {$word} exists");
            $logged_expected["{$statistic}|{$keyref}"] = 1;
        }
    }

    $keywords_before = $keyword_count();
    $usage_before = $usage();
    // Searched a page at a time, as the search page does: usage is then logged for a search that finds
    // nothing too
    $results = do_search($search, archive: 0, fetchrows: [0, 100000]);
    $usage_after = $usage();

    $found = is_array($results) ? array_map('intval', array_column($results['data'] ?? $results, 'ref')) : [];
    $logged = [];
    foreach ($usage_after as $usage_key => $total) {
        if ($total > ($usage_before[$usage_key] ?? 0)) {
            $logged[$usage_key] = $total - ($usage_before[$usage_key] ?? 0);
        }
    }
    ksort($logged);
    ksort($logged_expected);

    expect(array_values(array_intersect($resources, $found)))->toBe($expected)
        ->and($keyword_count())->toBe($keywords_before, "the search added keyword rows")
        ->and($logged)->toBe($logged_expected, "usage logged");
})->with([
    'known word' => ['{first}', [0], ['Keyword usage' => ['{first}']], false],
    'omitted unknown word' => ["-zzqxone{id}", [0, 1, 2, 3, 4], [], false],
    'known word, omitted unknown word' => ["{first} -zzqxtwo{id}", [0], ['Keyword usage' => ['{first}']], false],
    'field with unknown word' => ["{field}:zzqxthree{id}", [], [], false],
    'unknown word with wildcard' => ["zzqxfour{id}*", [], [], false],
    'unknown alternatives' => ["zzqxfive{id};zzqxsix{id}", [], [], false],
    'known and unknown alternatives' => ["{first};zzqxseven{id}", [0], ['Keyword usage' => ['{first}']], false],
    'known alternatives' => ["{first};{second}", [0, 1], ['Keyword usage' => ['{first}', '{second}']], false],
    'empty field' => ["!empty{field_ref}", [2], [], false],
    'resource number' => ['{number}', [0], null, false],
    'keyword no resource uses' => ['{orphan}', [], ['Keyword usage - no results found' => ['{orphan}']], false],
    'stemmed word with related keywords' => [
        'glimberings', [3, 4], ['Keyword usage' => ['glimber']], true,
    ],
]);
