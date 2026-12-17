<?php

declare(strict_types=1);

it('rejects search conditions which could introduce SQL syntax', function (array $condition): void {
    expect(fn () => search_condition_sql($condition))->toThrow(InvalidArgumentException::class);
})->with([
    'field injection' => [['field' => 'ref) OR 1=1', 'operator' => 'equals', 'value' => 1]],
    'operator injection' => [['field' => 'ref', 'operator' => '= 1 OR ref =', 'value' => 1]],
    'unresolved SQL' => [['sql' => '1 = 1']],
    'malformed group' => [['all' => 'ref = 1']],
    'mixed group and predicate' => [['all' => [], 'field' => 'ref']],
    'comparison value injection' => [['field' => 'archive', 'operator' => 'less', 'value' => '0 OR 1=1']],
]);

it('binds the negative workflow-state comparison', function (): void {
    $statement = search_condition_sql(search_condition('archive', 'less', 0));
    expect($statement->sql)->toBe('archive < ?')->and($statement->parameters)->toBe(['i', 0]);
});

it('keeps nested search condition values bound in expression order', function (): void {
    $condition = search_condition_group('all', [
        search_condition('resource_type', 'in', [2, 7]),
        search_condition_group('any', [
            search_condition('archive', 'not_in', [-2, -1]),
            search_condition('created_by', 'equals', 23),
        ]),
    ]);
    $sql = search_condition_sql($condition);
    expect($sql->parameters)->toBe(['i', 2, 'i', 7, 'i', -2, 'i', -1, 'i', 23])
        ->and(substr_count($sql->sql, '?'))->toBe(5);
});

it('handles empty memberships and groups explicitly', function (array $condition, string $sql): void {
    $statement = search_condition_sql($condition);
    expect($statement->sql)->toBe($sql)->and($statement->parameters)->toBe([]);
})->with([
    'nothing allowed' => [search_condition('resource_type', 'in', []), '1 = 0'],
    'nothing excluded' => [search_condition('resource_type', 'not_in', []), '1 = 1'],
    'no alternative' => [search_condition_group('any', []), '1 = 0'],
    'no constraint' => [search_condition_group('all', []), '1 = 1'],
]);
