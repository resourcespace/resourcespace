<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

it('preserves plugin settings and exact group access across migration and retry', function (
    string $name,
    bool $active,
    bool $restricted,
    bool $site_enabled,
    bool $unsaved = false,
    int $site_type = 0
): void {
    $fixtures = new IntegrationFixtures([
        'system_wide_config_options', 'usergroup_parent_for_inherit_flag', ...GROUP_CONFIG_SWITCHES,
        $name . '_resourcetype',
    ]);
    $list = $name . '_groups';
    $options = match ($name) {
        'conditional_terms' => ['conditional_terms_field' => 8, 'conditional_terms_value' => '1.5'],
        'cookies_notification' => ['cookies_notification_allow_using_site_on_no_feedback' => true],
        'embeddocument' => ['embeddocument_resourcetype' => 7],
        'embedslideshow' => ['embedslideshow_textfield' => true, 'embedslideshow_resourcedatatextfield' => 9],
        'embedvideo' => ['embedvideo_resourcetype' => 4],
        'propose_changes' => ['propose_changes_notify_addresses' => ['a@example.com', 'b@example.com']],
        'rse_search_notifications' => ['search_notification_max_thumbnails' => 7, 'only_show_changes' => true],
        'rse_version' => ['rse_version_override_groups' => [2, 3]],
        'track_field_history' => ['track_fields' => [5, 7]],
        'transform' => [
            'cropper_rotation' => false, 'cropper_allowed_extensions' => ['PNG', 'TIFF'],
            'cropper_restricteduse_groups' => [2, 4],
        ],
        default => [],
    };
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
                's', $unsaved ? null : base64_encode(serialize($options)),
                's', !$unsaved && $active ? json_encode($options, JSON_THROW_ON_ERROR) : null]
        );
        if ($unsaved) {
            $GLOBALS[$name . '_resourcetype'] = $site_type;
        }
        migrate_plugin_settings($name, $site_enabled);
        expect(ps_query('SELECT name FROM plugins WHERE name = ?', ['s', $name]))->toBe([]);
        if ($unsaved && $site_type) {
            require_once RESOURCESPACE_BASE_PATH . '/include/embed_functions.php';
            $options = [];
            $GLOBALS[$name] = true;
            $legacy_type = $name === 'embeddocument' ? 2 : 3;
            expect(get_config_option([], $name . '_resourcetype', $stored))->toBeFalse()
                ->and(resource_embed_enabled($name, ['resource_type' => $site_type]))->toBeTrue()
                ->and(resource_embed_enabled($name, ['resource_type' => $legacy_type]))->toBeFalse();
        } elseif ($unsaved) {
            $options = [$name . '_resourcetype' => $name === 'embeddocument' ? 2 : 3];
        }
        foreach ($options as $key => $option) {
            $expected = is_array($option) ? implode(',', $option) : (is_bool($option) ? (int) $option : $option);
            expect(get_config_option([], $key, $stored))->toBeTrue()
                ->and((string) $stored)->toBe((string) $expected);
        }
        $optional = !in_array($name, [
            'transform', 'rse_workflow', 'rse_version', 'rse_search_notifications', 'lightbox_preview', 'csv_upload',
        ], true);
        $limited = $optional && $active && $restricted && $name !== 'cookies_notification';
        expect(get_config_option([], $name, $default))->toBe($optional)
            ->and(get_config_option([], $list, $unused))->toBeFalse();
        if ($optional) {
            expect((bool) $default)->toBe($active && !$limited);
        } else {
            expect(set_usergroup_config_option($parent, $name, '0'))->toBeFalse();
        }
        foreach ([$parent => '1', $other_child => '1', $child => '0'] as $group => $expected) {
            expect(get_config_option(['usergroup' => $group], $name, $value))->toBe($limited);
            if ($limited) {
                expect((string) $value)->toBe($expected);
            }
        }
        foreach ([$other_parent, 2147483647] as $unlisted) {
            expect(get_config_option(['usergroup' => $unlisted], $name, $value))->toBeFalse();
        }
        if ($optional) {
            $GLOBALS['system_wide_config_options'][$name] = (bool) $default;
            foreach ([$parent, $child, $other_parent, $other_child] as $ref) {
                apply_group_config_switches($ref);
                expect($GLOBALS[$name])->toBe($limited ? in_array($ref, [$parent, $other_child], true) : $active);
            }
            expect(set_config_option(null, $name, $default ? '0' : '1'))->toBeTrue();
        }
        migrate_plugin_settings($name, $site_enabled);
        expect(get_config_option([], $name, $changed))->toBe($optional);
        if ($optional) {
            expect((bool) $changed)->toBe(!(bool) $default);
        }
    } finally {
        db_rollback_transaction($transaction, true);
        clear_query_cache('preferences');
        clear_query_cache('usergroup');
        clear_query_cache('plugins');
        $fixtures->cleanUp();
    }
})->with([
    ...array_map(static fn(string $name): array => [$name, true, true, false], RETIRED_PLUGINS),
    'active globally' => ['embedvideo', true, false, false],
    'site document restriction' => ['embeddocument', true, false, false, true, 5],
    'site video restriction' => ['embedvideo', true, false, true, true, 1],
    'unsaved document defaults' => ['embeddocument', true, false, false, true],
    'unsaved group video defaults' => ['embedvideo', true, true, false, true],
    'disabled with old scope' => ['embedvideo', false, true, false],
    'enabled in config' => ['conditional_terms', true, false, true],
    'active unrestricted' => ['transform', true, false, false],
    'inactive restricted' => ['transform', false, true, false],
    'configured globally with obsolete scope' => ['rse_version', true, true, true],
]);
