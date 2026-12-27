<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/include/bootstrap.php';

$guide_counters = null;

beforeEach(function () use (&$guide_counters): void {
    CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/resourcebot/dbstruct');
    $guide_counters = ps_query('SELECT account, usage_date, turns FROM resourcebot_usage WHERE account IN (0, 1, 2)');
    ps_query('DELETE FROM resourcebot_usage WHERE account IN (0, 1, 2)');
});

afterEach(function () use (&$guide_counters): void {
    if (is_array($guide_counters)) {
        ps_query('DELETE FROM resourcebot_usage WHERE account IN (0, 1, 2)');
        foreach ($guide_counters as $record) {
            ps_query(
                'INSERT INTO resourcebot_usage (account, usage_date, turns) VALUES (?, ?, ?)',
                ['i', $record['account'], 's', $record['usage_date'], 'i', $record['turns']]
            );
        }
    }
});

it('reserves daily turns atomically across accounts and rolls back rejected reservations', function (): void {
    expect(resourcebot_reserve(1, 1, 2))->toBeTrue()
        ->and(resourcebot_reserve(1, 1, 2))->toBeFalse()
        ->and(resourcebot_reserve(2, 3, 2))->toBeTrue()
        ->and(resourcebot_reserve(2, 3, 2))->toBeFalse()
        ->and((int) ps_value('SELECT turns AS value FROM resourcebot_usage WHERE account = ?', ['i', 0], 0))->toBe(2);

    ps_query(
        'UPDATE resourcebot_usage SET usage_date = DATE_SUB(CURRENT_DATE, INTERVAL 1 DAY) WHERE account IN (0, 1)'
    );
    expect(resourcebot_reserve(1, 1, 2))->toBeTrue()
        ->and(resourcebot_reserve(1, 0, 0))->toBeTrue()
        ->and((int) ps_value('SELECT turns AS value FROM resourcebot_usage WHERE account = ?', ['i', 1], 0))->toBe(1);
});

it('exposes permitted metadata labels without field values', function (): void {
    $fixtures = new Montala\ResourceSpace\Tests\Support\IntegrationFixtures(['userpermissions']);
    try {
        $title = 'Fixture field ' . generateRandomTestID(8);
        $ref = $fixtures->field($title, 1);
        $node = ['role' => 'text'];
        $tree = ['nodes' => [$node]];
        $GLOBALS['userpermissions'] = ['f' . $ref];
        resourcebot_field_labels($tree, [$ref]);
        expect($tree['nodes'][0]['field_label'])->toBe($title);
        $GLOBALS['userpermissions'] = ['f*', 'f-' . $ref];
        $tree['nodes'] = [$node];
        resourcebot_field_labels($tree, [$ref]);
        expect($tree['nodes'][0])->not->toHaveKey('field_label');
    } finally {
        $fixtures->cleanUp();
    }
});

it('loads the installed guide hooks and rechecks permissions on every request', function (): void {
    global $lang, $plugins, $userpermissions, $hook_cache;
    $fixtures = new Montala\ResourceSpace\Tests\Support\IntegrationFixtures([
        'plugins', 'userpermissions', 'lang', 'hook_cache', 'faces_tag_field', 'system_read_only',
    ]);
    try {
        $plugins = [
            'news', 'consentmanager', 'licensemanager', 'offline_archive', 'system_export',
            'refineresults', 'clip', 'faces', 'pdf_split', 'openai_image_edit', 'video_tracks',
            'video_splice', 'video_bookend', 'csv_user_import',
        ];
        foreach ($plugins as $plugin) {
            require_once RESOURCESPACE_BASE_PATH . "/plugins/{$plugin}/hooks/all.php";
            require RESOURCESPACE_BASE_PATH . "/plugins/{$plugin}/languages/en.php";
        }
        $GLOBALS['faces_tag_field'] = 29;
        $GLOBALS['system_read_only'] = false;
        $hook_cache = [];
        $plugins[] = 'openai_gpt';
        $userpermissions = ['a', 's', 't', 'u', 'o', 'i', 'f*'];
        $guides = resourcebot_extensions();
        expect($guides)->toHaveCount(15)
            ->and($guides['plugin_video_splice_trim_video']['choice'])->toBe(['view', 'pick_resource'])
            ->and($guides['plugin_pdf_split_split_pdf']['controls'])->toHaveKey('resource_editor')
            ->and($guides['plugin_csv_user_import_import_users']['page'])->toBe('manage_users');
        $userpermissions = ['s', 'clip-v'];
        $plugins = array_values(array_diff($plugins, ['openai_gpt', 'pdf_split']));
        $limited = resourcebot_extensions();
        expect($limited)->toHaveKey('plugin_refineresults_refine_results')
            ->not->toHaveKeys([
                'plugin_news_manage_news', 'plugin_consentmanager_manage_consent', 'plugin_system_export_export_system',
                'plugin_csv_user_import_import_users', 'plugin_faces_tag_faces', 'plugin_clip_find_similar',
                'plugin_openai_image_edit_edit_with_ai', 'plugin_pdf_split_split_pdf',
            ]);
    } finally {
        $fixtures->cleanUp();
    }
});
