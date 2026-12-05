<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestScript;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('finishes the TMS update when every identifier in successive integer-only batches is invalid', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $field = $fixtures->field('Museum object identifier');
        $title = (int) $GLOBALS['view_title_field'];
        $refs = [];
        $errors = [];
        foreach (['MUSEUM-A', 'MUSEUM-B'] as $identifier) {
            $ref = $fixtures->resource(1, 0);
            expect(update_field($ref, $field, $identifier, $errors))->toBeTrue()
                ->and(update_field($ref, $title, 'Local record', $errors))->toBeTrue();
            $refs[] = $ref;
        }
        foreach (['last_tms_import', 'last_tms_import_start', 'last_tms_import_update', 'tms_link_modules_migrated'] as $key) {
            $original = get_sysvar($key, null);
            $fixtures->onCleanup(static fn () => set_sysvar($key, $original));
        }
        set_sysvar('tms_link_modules_migrated', 1);
        $fixtures->plugin('tms_link');
        expect(set_plugin_config('tms_link', [
            'tms_link_test_mode' => true, 'tms_link_test_count' => 10, 'tms_link_query_chunk_size' => 1,
            'tms_link_dsn_name' => 'pest_unused_' . generateRandomTestID(12),
            'tms_link_modules_saved_mappings' => base64_encode(serialize([[
                'module_name' => 'Objects', 'rs_uid_field' => $field, 'checksum_field' => 0,
                'tms_uid_field' => 'ObjectID', 'tms_uid_field_int' => true, 'applicable_resource_types' => [1],
                'tms_rs_mappings' => [['tms_column' => 'Title', 'rs_field' => $title, 'encoding' => 'UTF-8']],
            ]])),
        ]))->toBeTrue();
        $directory = get_temp_dir(false, 'tms-import-' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => rcRmdir($directory));
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['tempdir' => $directory, 'tms_link_log_directory' => '']);
        $result = LocalTestScript::run('plugins/tms_link/pages/tms_update_script.php');
        expect($result)->toContain(
            'TMS Script completed',
            'Successfully updated 0 resource(s)',
            "Invalid TMS data stored in ResourceSpace: 'MUSEUM-A'",
            "Invalid TMS data stored in ResourceSpace: 'MUSEUM-B'"
        )
            ->not->toContain('Retrieving data from TMS system');
        expect(file_exists($directory . '/process_locks/tms_link'))->toBeFalse();
        foreach ($refs as $ref) {
            expect(get_data_by_field($ref, $title))->toBe('Local record');
        }
    } finally {
        $fixtures->cleanUp();
    }
});
