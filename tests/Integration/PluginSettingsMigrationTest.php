<?php

declare(strict_types=1);

it('preserves plugin settings and exact group access across migration and retry', function (
    string $name,
    bool $active,
    bool $restricted,
    bool $site_enabled
): void {
    $list = $name . '_groups';
    $options = ['cropper_rotation' => false, 'cropper_allowed_extensions' => ['PNG', 'TIFF']];
    $transaction = 'test_plugin_settings_migration';
    expect(db_begin_transaction($transaction, true))->toBeTrue();
    try {
        ps_query('DELETE FROM plugins WHERE name = ?', ['s', $name]);
        foreach ([$name, $list, ...array_keys($options)] as $key) {
            ps_query('DELETE FROM user_preferences WHERE parameter = ?', ['s', $key]);
        }
        clear_query_cache('preferences');
        $parent = save_usergroup(0, ['name' => 'Legacy selected parent']);
        $child = save_usergroup(0, [
            'name' => 'Unselected child', 'parent' => $parent, 'inherit_flags' => 'preferences',
        ]);
        $other_parent = save_usergroup(0, ['name' => 'Unselected parent']);
        $other_child = save_usergroup(0, [
            'name' => 'Selected child', 'parent' => $other_parent, 'inherit_flags' => 'preferences',
        ]);
        $groups = $restricted ? "{$parent},{$other_child},2147483647" : '';
        ps_query(
            'INSERT INTO plugins (name, inst_version, enabled_groups, priority, config, config_json) '
            . 'VALUES (?, ?, ?, ?, ?, ?)',
            ['s', $name, 'd', $active && !$site_enabled ? 1.0 : null, 's', $groups, 'i', 42,
                's', base64_encode(serialize($options)),
                's', $active ? json_encode($options, JSON_THROW_ON_ERROR) : null]
        );
        migrate_plugin_settings($name, $site_enabled);
        expect(ps_query('SELECT name FROM plugins WHERE name = ?', ['s', $name]))->toBe([]);
        expect(get_config_option([], 'cropper_rotation', $rotation))->toBe($name === 'transform');
        if ($name === 'transform') {
            expect((string) $rotation)->toBe('0')
                ->and(get_config_option([], 'cropper_allowed_extensions', $formats))->toBeTrue()
                ->and($formats)->toBe('PNG,TIFF');
        }
        $limited = $active && $restricted && in_array($name, GROUP_CONFIG_SWITCHES, true);
        expect(get_config_option([], $name, $default))->toBeTrue()
            ->and((bool) $default)->toBe($active && !$limited)
            ->and(get_config_option([], $list, $unused))->toBeFalse();
        foreach ([$parent => '1', $other_child => '1', $child => '0'] as $group => $expected) {
            expect(get_config_option(['usergroup' => $group], $name, $value))->toBe($limited);
            if ($limited) {
                expect((string) $value)->toBe($expected);
            }
        }
        foreach ([$other_parent, 2147483647] as $unlisted) {
            expect(get_config_option(['usergroup' => $unlisted], $name, $value))->toBeFalse();
        }
        expect(set_config_option(null, $name, $default ? '0' : '1'))->toBeTrue();
        migrate_plugin_settings($name, $site_enabled);
        expect(get_config_option([], $name, $changed))->toBeTrue()->and((bool) $changed)->toBe(!(bool) $default);
    } finally {
        db_rollback_transaction($transaction, true);
        clear_query_cache('preferences');
        clear_query_cache('usergroup');
        clear_query_cache('plugins');
    }
})->with([
    'active restricted' => ['conditional_terms', true, true, false],
    'active unrestricted' => ['transform', true, false, false],
    'inactive restricted' => ['transform', false, true, false],
    'configured globally with obsolete scope' => ['rse_version', true, true, true],
]);
