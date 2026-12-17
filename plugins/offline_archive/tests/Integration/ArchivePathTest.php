<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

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

it('requires a tokenised archive operator form to cancel a pending restore', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('offline_archive');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        $field = $fixtures->field('Archive identifier');
        expect(set_plugin_config('offline_archive', ['offline_archive_archivefield' => $field]))->toBeTrue();
        $resource = $fixtures->resource(1, 2);
        ps_query('UPDATE resource SET pending_restore = 1 WHERE ref = ?', ['i', $resource]);
        $pending = static fn () => (int) ps_value(
            'SELECT pending_restore AS value FROM resource WHERE ref = ?',
            ['i', $resource],
            0
        );
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url]);
        $id = generateRandomTestID(10);
        $operator = $fixtures->user('operator' . $id, $fixtures->group('Archive ' . $id, 's,g,f*,i'));
        $reader = $fixtures->user('reader' . $id, $fixtures->group('Reader ' . $id, 's,g,f*'));
        $path = '/plugins/offline_archive/pages/pending_restore.php';
        $headers = $server->signInFixtureUser($operator);
        $page = $server->request($path, headers: $headers);
        $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="cancel_restore_form"]');
        $post = ['remove' => $resource];
        $csrf = $GLOBALS['CSRF_token_identifier'];
        expect($server->request($path . '?remove=' . $resource, headers: $headers)['status'])->toBe(405)
            ->and($server->request($path, $post, $headers)['status'])->toBe(400)
            ->and($server->request($path, $post + [$csrf => 'invalid'], $headers)['status'])->toBe(400);
        $reader_headers = $server->signInFixtureUser($reader);
        $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $reader], '');
        $denied = $server->request(
            $path,
            $post + [$csrf => generateCSRFToken($session, 'cancel_restore_form')],
            $reader_headers
        );
        expect($denied['status'])->toBe(403)->and($pending())->toBe(1);
        expect($server->request($path, $post + $form, $headers)['status'])->toBe(200)
            ->and($pending())->toBe(0);
    } finally {
        $fixtures->cleanUp();
    }
});
