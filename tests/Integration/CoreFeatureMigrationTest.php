<?php

declare(strict_types=1);

it('preserves feature settings and exact group access across migration and retry', function (
    int $level,
    string $name,
    bool $active,
    bool $restricted,
    bool $site_enabled
): void {
    $setting = 'core_feature_' . $name;
    $list = $setting . '_groups';
    $options = ['legacy_path' => 'a\\b', 'labels' => ['A < B', "two\nlines"], 'enabled' => false];
    $transaction = 'test_core_feature_migration';
    expect(db_begin_transaction($transaction, true))->toBeTrue();
    try {
        ps_query('DELETE FROM plugins WHERE name = ?', ['s', $name]);
        foreach ([$setting, $list, $setting . '_priority', $setting . '_options'] as $key) {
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
        if ($level === 35) {
            ps_query(
                'INSERT INTO plugins (name, inst_version, enabled_groups, priority, config, config_json) '
                . 'VALUES (?, ?, ?, ?, ?, ?)',
                ['s', $name, 'd', $active && !$site_enabled ? 1.0 : null, 's', $groups, 'i', 42,
                    's', base64_encode(serialize($options)),
                    's', $active ? json_encode($options, JSON_THROW_ON_ERROR) : null]
            );
            migrate_plugin_to_core_feature($name, $site_enabled);
            expect(get_config_option([], $setting . '_priority', $priority))->toBeTrue()
                ->and((int) $priority)->toBe(42)
                ->and(get_config_option([], $setting . '_options', $stored))->toBeTrue()
                ->and(json_decode($stored, true, flags: JSON_THROW_ON_ERROR))->toBe($options)
                ->and(ps_query('SELECT name FROM plugins WHERE name = ?', ['s', $name]))->toBe([]);
        } else {
            set_config_option(null, $setting, $active ? '1' : '0');
            set_config_option(null, $list, $groups);
            migrate_core_feature_group_list($name);
        }
        $limited = $active && $restricted && !in_array($name, CORE_FEATURES_ALL_GROUPS, true);
        expect(get_config_option([], $setting, $default))->toBeTrue()
            ->and((bool) $default)->toBe($active && !$limited)
            ->and(get_config_option([], $list, $unused))->toBeFalse();
        foreach ([$parent => '1', $other_child => '1', $child => '0'] as $group => $expected) {
            expect(get_config_option(['usergroup' => $group], $setting, $value))->toBe($limited);
            if ($limited) {
                expect((string) $value)->toBe($expected);
            }
        }
        foreach ([$other_parent, 2147483647] as $unlisted) {
            expect(get_config_option(['usergroup' => $unlisted], $setting, $value))->toBeFalse();
        }
        expect(set_config_option(null, $setting, $default ? '0' : '1'))->toBeTrue();
        migrate_plugin_to_core_feature($name, $site_enabled);
        migrate_core_feature_group_list($name);
        expect(get_config_option([], $setting, $changed))->toBeTrue()->and((bool) $changed)->toBe(!(bool) $default);
    } finally {
        db_rollback_transaction($transaction, true);
        clear_query_cache('preferences');
        clear_query_cache('usergroup');
        clear_query_cache('plugins');
    }
})->with([35, 36])->with([
    'active restricted' => ['conditional_terms', true, true, false],
    'active unrestricted' => ['transform', true, false, false],
    'inactive restricted' => ['transform', false, true, false],
    'configured globally with obsolete scope' => ['rse_version', true, true, true],
]);
