<?php

declare(strict_types=1);

it('resolves plugin availability for bootstrap and individual groups', function (
    ?string $groups,
    bool $global_only,
    ?int $group,
    bool $expected
): void {
    expect(plugin_enabled_for_group($groups, $global_only, $group))->toBe($expected);
})->with([
    'unset selection before login' => [null, false, null, true],
    'empty selection after login' => ['', false, 2, true],
    'restricted before login' => ['12,20', false, null, false],
    'second selected group' => ['12,20', false, 20, true],
    'partial group number' => ['12,20', false, 2, false],
    'manifest disables group restrictions' => ['12,20', true, null, true],
]);
