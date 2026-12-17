<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/*
 * A word inside quotes that is not an indexed keyword can match nothing. The search used to create a keyword for
 * it, so anyone who could search could fill the keyword table. The results must be the same without that: a
 * phrase with an unknown word finds nothing, and omitting such a phrase excludes nothing.
 */
it('searches quoted phrases without adding rows to the keyword table', function (
    string $search,
    array $expected_indexes,
) use (&$fixtures): void {
    $id = generateRandomTestID(8);
    $name = 'phrase' . $id;
    $field = $fixtures->field('Phrase test', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, $name, true);
    $with_phrase = $fixtures->resource(1, 0);
    $without_phrase = $fixtures->resource(1, 0);
    $resources = [$with_phrase, $without_phrase];
    $errors = [];
    expect(update_field($with_phrase, $field, "quoted{$id} worded{$id}", $errors))->toBeTrue()
        ->and(update_field($without_phrase, $field, "other{$id}", $errors))->toBeTrue();
    // Remove any keyword a search creates, so that a failure here does not affect later tests
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM keyword WHERE keyword LIKE ?', ['s', "zzqx%{$id}"]));

    // Each search and the fixtures it must return; other resources in the database are ignored
    $keyword_count = static fn (): int => (int) ps_value('SELECT COUNT(*) value FROM keyword', [], 0);
    $search = strtr($search, ['{id}' => $id, '{field}' => $name]);
    $expected = array_map(static fn (int $index): int => $resources[$index], $expected_indexes);
    $keywords_before = $keyword_count();
    $results = do_search($search);
    $found = is_array($results) ? array_map('intval', array_column($results, 'ref')) : [];

    expect(array_values(array_intersect($resources, $found)))->toBe($expected)
        ->and($keyword_count())->toBe($keywords_before, "the search added keyword rows");
})->with([
    'known phrase' => ["\"quoted{id} worded{id}\"", [0]],
    'one unknown word' => ["\"quoted{id} zzqxfirst{id}\"", []],
    'unknown word first' => ["\"zzqxsecond{id} worded{id}\"", []],
    'two unknown words' => ["\"zzqxthird{id} zzqxfourth{id}\"", []],
    'field phrase, unknown word' => ["{field}:\"quoted{id} zzqxfifth{id}\"", []],
    'omitted known phrase' => ["-\"quoted{id} worded{id}\"", [1]],
    'omitted phrase, unknown word' => ["-\"quoted{id} zzqxsixth{id}\"", [0, 1]],
]);
