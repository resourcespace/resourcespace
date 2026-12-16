<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

require_once dirname(__DIR__, 2) . '/include/offline_archive_functions.php';

it('rejects unsafe queued archive names before moving an original', function (): void {
    $fixtures = new IntegrationFixtures([
        'offline_archive_archivepath', 'offline_archive_archivefield',
        'offline_archive_preservedate',
    ]);
    try {
        $fixtures->plugin('offline_archive');
        CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/offline_archive/dbstruct');
        $root = sys_get_temp_dir() . '/rs-archive-' . generateRandomTestID(10);
        mkdir($root);
        $fixtures->onCleanup(static fn () => rmdir($root));
        $GLOBALS['offline_archive_archivepath'] = $root;
        $GLOBALS['offline_archive_archivefield'] = $fixtures->field('Archive code ' . generateRandomTestID(8));
        $GLOBALS['offline_archive_preservedate'] = false;
        $resource = $fixtures->resource(1, 1, file_extension: 'txt');
        $original = get_resource_path($resource, true, '', false, 'txt');
        if (!is_dir(dirname($original))) {
            mkdir(dirname($original), 0777, true);
        }
        file_put_contents($original, 'Archive path fixture');
        $fixtures->onCleanup(static fn () => file_exists($original) ? try_unlink($original) : null);
        $code = '../escape' . generateRandomTestID(8);
        ps_query(
            'INSERT INTO offline_archive (archive_code, archive_date, archive_status) VALUES (?, NOW(), 0)',
            ['s', $code]
        );
        $fixtures->onCleanup(static fn () => ps_query(
            'DELETE FROM offline_archive WHERE archive_code = ?',
            ['s', $code]
        ));

        expect(offline_archive_run_jobs())->toBe(['Invalid archive directory for pending job'])
            ->and(file_get_contents($original))->toBe('Archive path fixture')
            ->and(is_dir(dirname($root) . '/escape' . substr($code, 9)))->toBeFalse()
            ->and((int) ps_value(
                'SELECT archive AS value FROM resource WHERE ref = ?',
                ['i', $resource],
                0
            ))->toBe(1);
    } finally {
        $fixtures->cleanUp();
    }
});

it('archives managed and static-sync originals in one batch', function (): void {
    $fixtures = new IntegrationFixtures([
        'offline_archive_archivepath', 'offline_archive_archivefield',
        'offline_archive_preservedate', 'syncdir', 'lang',
    ]);
    try {
        $fixtures->plugin('offline_archive');
        $lang =& $GLOBALS['lang'];
        require RESOURCESPACE_BASE_PATH . '/plugins/offline_archive/languages/en.php';
        CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/offline_archive/dbstruct');
        $root = sys_get_temp_dir() . '/rs-archive-' . generateRandomTestID(10);
        mkdir($root);
        mkdir($root . '/sync/nested', 0755, true);
        $fixtures->onCleanup(static fn () => rcRmdir($root));
        $GLOBALS['offline_archive_archivepath'] = $root;
        $GLOBALS['offline_archive_archivefield'] = $fixtures->field('Archive code ' . generateRandomTestID(8));
        $GLOBALS['offline_archive_preservedate'] = false;
        $GLOBALS['syncdir'] = $root . '/sync';
        $managed = $fixtures->resource(1, 1, file_extension: 'txt');
        $static = $fixtures->resource(1, 1, file_extension: 'txt');
        $managed_path = get_resource_path($managed, true, '', true, 'txt');
        file_put_contents($managed_path, 'Managed original');
        ps_query('UPDATE resource SET file_path = NULL WHERE ref = ?', ['i', $managed]);
        ps_query('UPDATE resource SET file_path = ? WHERE ref = ?', ['s', 'nested/static.txt', 'i', $static]);
        file_put_contents($root . '/sync/nested/static.txt', 'Static original');
        $code = 'Archive_' . generateRandomTestID(8);
        ps_query('INSERT INTO offline_archive (archive_code, archive_date, archive_status) VALUES (?, NOW(), 0)', ['s', $code]);
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM offline_archive WHERE archive_code = ?', ['s', $code]));

        expect(offline_archive_run_jobs())->toBeTrue()
            ->and(file_get_contents($root . '/' . $code . '/' . basename($managed_path)))->toBe('Managed original')
            ->and(file_get_contents($root . '/' . $code . '/nested/static.txt'))->toBe('Static original')
            ->and(file_exists($managed_path))->toBeFalse()
            ->and(file_exists($root . '/sync/nested/static.txt'))->toBeFalse();
    } finally {
        $fixtures->cleanUp();
    }
});

it('restores a safe legacy archive while a queued archive name is invalid', function (string $extension): void {
    $fixtures = new IntegrationFixtures([
        'offline_archive_archivepath', 'offline_archive_archivefield',
        'offline_archive_preservedate', 'offline_archive_restorepath', 'lang',
    ]);
    try {
        $fixtures->plugin('offline_archive');
        $lang =& $GLOBALS['lang'];
        require RESOURCESPACE_BASE_PATH . '/plugins/offline_archive/languages/en.php';
        CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/offline_archive/dbstruct');
        $root = sys_get_temp_dir() . '/rs-archive-' . generateRandomTestID(10);
        mkdir($root);
        $fixtures->onCleanup(static fn () => rcRmdir($root));
        $GLOBALS['offline_archive_archivepath'] = $root;
        $GLOBALS['offline_archive_archivefield'] = $fixtures->field('Archive code ' . generateRandomTestID(8));
        $GLOBALS['offline_archive_preservedate'] = false;
        $GLOBALS['offline_archive_restorepath'] = '';
        $resource = $fixtures->resource(1, 2, file_extension: $extension);
        $original = get_resource_path($resource, true, '', true, $extension);
        $legacy_code = 'Annual Review.2025';
        mkdir($root . '/' . $legacy_code);
        $archived_name = str_replace('_svg.bin', '.svg', basename($original));
        file_put_contents($root . '/' . $legacy_code . '/' . $archived_name, 'Legacy original');
        update_field($resource, $GLOBALS['offline_archive_archivefield'], $legacy_code);
        ps_query('UPDATE resource SET pending_restore = 1, file_path = NULL WHERE ref = ?', ['i', $resource]);
        $invalid_code = '../invalid' . generateRandomTestID(8);
        ps_query('INSERT INTO offline_archive (archive_code, archive_date, archive_status) VALUES (?, NOW(), 0)', ['s', $invalid_code]);
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM offline_archive WHERE archive_code = ?', ['s', $invalid_code]));

        expect(offline_archive_run_jobs())->toBe(['Invalid archive directory for pending job'])
            ->and(file_get_contents($original))->toBe('Legacy original')
            ->and((int) ps_value('SELECT archive AS value FROM resource WHERE ref = ?', ['i', $resource], 2))->toBe(0);
    } finally {
        $fixtures->cleanUp();
    }
})->with(['txt', 'svg']);
