<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use PHPUnit\Framework\Assert;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/log_export_functions.php';
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'offline_job_in_progress', 'tempdir', 'plugins', 'hook_cache',
        'resource_access_cache', 'get_resource_data_cache',
    ]);
});

afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

/**
 * Create an export owner and clean up their jobs, files and notifications after the test.
 *
 * @param string $username Unique fixture username.
 * @param int $group Group granting log access.
 * @return int User reference.
 */
$export_user = static function (string $username, int $group) use (&$fixtures): int {
    $user = $fixtures->user($username, $group);
    $fixtures->onCleanup(static function () use ($user): void {
        foreach (job_queue_get_jobs(user: $user) as $job) {
            if ($job['type'] === 'log_export') {
                $file = log_export_path((int) $job['ref']);
                if (is_file($file)) {
                    unlink($file);
                }
            }
            job_queue_delete($job['ref']);
        }
        foreach (ps_array('SELECT message AS value FROM user_message WHERE user = ?', ['i', $user]) as $message) {
            message_remove($message);
        }
    });
    return $user;
};

it('streams every matching download across batches and keeps private values out of the CSV', function () use (
    &$fixtures
): void {
    $resource = $fixtures->resource(1, 0);
    $text = "=1+1, \"quoted\"\nCafé";
    for ($i = 0; $i < 260; $i++) {
        resource_log($resource, LOG_CODE_DOWNLOADED, 0, $text);
    }
    resource_log($resource, LOG_CODE_DELETED_ACCESS_KEY, 0, 'private-test-key');
    $filters = ['scope' => 'resource', 'ref' => $resource, 'from' => '', 'to' => '',
        'filter_by_type' => LOG_CODE_DOWNLOADED, 'filter_by_usageoption' => null];
    $first = get_resource_log($resource, 7, ['r.type' => LOG_CODE_DOWNLOADED], null, 250);
    $last = get_resource_log($resource, 7, ['r.type' => LOG_CODE_DOWNLOADED], null, 257);
    expect($first['data'])->toHaveCount(7)->and($last['data'])->toHaveCount(3)
        ->and((int) $last['total'])->toBe(260)
        ->and(array_intersect(array_column($first['data'], 'ref'), array_column($last['data'], 'ref')))->toBeEmpty();
    $stream = fopen('php://temp', 'w+b');
    expect(write_log_export($stream, $filters, 259))->toBe(260);
    rewind($stream);
    expect(write_log_export($stream, $filters, null))->toBe(260);
    rewind($stream);
    fgetcsv($stream, escape: '');
    $records = 0;
    while (($row = fgetcsv($stream, escape: '')) !== false) {
        expect($row[8])->toBe("'" . $text);
        $records++;
    }
    expect($records)->toBe(260);
    fclose($stream);
    $GLOBALS['userpermissions'] = array_values(array_diff($GLOBALS['userpermissions'], ['v']));
    expect(log_export_allowed($filters))->toBeTrue();
    $filters['filter_by_type'] = '';
    expect(log_export_allowed($filters))->toBeFalse();
});

it('applies the log viewer search filter to resource CSV exports', function () use (&$fixtures, $export_user): void {
    $id = generateRandomTestID(12);
    $field = $fixtures->field('Log audience ' . $id, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $field, 'Visible ' . $id, null, 1);
    $visible = $fixtures->resource(1, 0);
    $hidden = $fixtures->resource(1, 0);
    add_resource_nodes($visible, [$node]);
    resource_log($visible, LOG_CODE_DOWNLOADED, 0, 'Visible ' . $id);
    resource_log($hidden, LOG_CODE_DOWNLOADED, 0, 'Hidden ' . $id);

    $group = $fixtures->group('Log viewers ' . $id, 's,g,f*,v');
    $filter = save_filter(0, 'Export filter ' . $id, (string) RS_FILTER_ALL);
    $fixtures->onCleanup(static function () use ($group, $filter): void {
        save_usergroup($group, ['search_filter_id' => 0]);
        delete_filter($filter);
    });
    $rule = save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]);
    expect($rule)->toBeInt()->and(save_usergroup($group, ['search_filter_id' => $filter]))->toBeTrue();
    $user = $export_user('export_' . $id, $group);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'CSRF_enabled' => true,
        'offline_job_queue' => true, 'log_export_offline_limit' => 100,
    ]);
    $headers = $server->signInFixtureUser($user);
    $page = '/pages/log.php?ref=';
    $endpoint = '/pages/log_export.php';
    $form = $server->request($page . $visible, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action,"log_export.php")]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $allowed = $server->request($endpoint, $fields, $headers);
    expect($allowed['status'])->toBe(200)
        ->and($allowed['headers']['content-disposition'])->toContain('attachment')
        ->and($allowed['body'])->toContain('Visible ' . $id);

    $blocked = $server->request($page . $hidden, headers: $headers);
    expect($blocked['body'])->toContain($GLOBALS['lang']['log-adminpermissionsrequired']);
    $denied = $server->request($endpoint, ['ref' => $hidden] + $fields, $headers);
    expect($denied['status'])->toBe(403)
        ->and($denied['headers'])->not->toHaveKey('content-disposition')
        ->and($denied['body'])->not->toContain('Hidden ' . $id);

    // Prepare one export and leave a second job for the same resource in the queue.
    $server->configure(['log_export_offline_limit' => 0]);
    expect($server->request($endpoint, $fields, $headers)['status'])->toBe(200);
    $downloads = ['filter_by_type' => LOG_CODE_DOWNLOADED] + $fields;
    expect($server->request($endpoint, $downloads, $headers)['status'])->toBe(200);
    $jobs = job_queue_get_jobs('log_export', STATUS_ACTIVE, $user);
    expect($jobs)->toHaveCount(2);
    [$ready, $pending] = $jobs;
    job_queue_run_job($ready, false);
    $path = $endpoint . '?job=' . $ready['ref'];
    $download = $server->request($path, headers: $headers);
    expect($download['status'])->toBe(200)
        ->and($download['headers']['content-disposition'])->toContain('attachment')
        ->and($download['body'])->toContain('Visible ' . $id);

    // Change only the filter rule, keeping the group and its permissions unchanged.
    save_filter_rule($rule, $filter, [[RS_FILTER_NODE_NOT_IN, [$node]]]);
    $revoked = $server->request($path, headers: $headers);
    expect($revoked['status'])->toBe(403)
        ->and($revoked['headers'])->not->toHaveKey('content-disposition')
        ->and($revoked['body'])->not->toContain('Visible ' . $id);

    $diagnostic = cast_echo_to_string('job_queue_run_job', [$pending, false]);
    $expected = str_replace('[jobnumber]', (string) $pending['ref'], $GLOBALS['lang']['log_export_access_changed']);
    expect((int) job_queue_get_job($pending['ref'])['status'])->toBe((int) STATUS_ERROR)
        ->and($diagnostic)->toContain($expected)
        ->and(is_file(log_export_path((int) $pending['ref'])))->toBeFalse();
});

it('allows viewers without full log permission to export only download history', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $resource = $fixtures->resource(1, 0);
    resource_log($resource, LOG_CODE_DOWNLOADED, 0, 'Download ' . $id);
    resource_log($resource, LOG_CODE_EDITED, 0, 'Edit ' . $id);
    $group = $fixtures->group('Download viewers ' . $id, 's,g,f*');
    $user = $fixtures->user('downloads_' . $id, $group);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'CSRF_enabled' => true,
        'log_export_offline_limit' => 100,
    ]);
    $headers = $server->signInFixtureUser($user);
    $path = '/pages/log.php?ref=' . $resource . '&filter_by_type=' . LOG_CODE_DOWNLOADED;
    $page = $server->request($path, headers: $headers);
    expect($page['body'])->toContain('Download ' . $id)->not->toContain('Edit ' . $id);
    $fields = LocalTestServer::hiddenFields($page['body'], '//form[contains(@action,"log_export.php")]');
    $endpoint = '/pages/log_export.php';
    $csv = $server->request($endpoint, $fields, $headers);
    expect($csv['status'])->toBe(200)
        ->and($csv['headers']['content-disposition'])->toContain('attachment')
        ->and($csv['body'])->toContain('Download ' . $id)->not->toContain('Edit ' . $id);
    $denied = $server->request($endpoint, ['filter_by_type' => ''] + $fields, $headers);
    expect($denied['status'])->toBe(403)->and($denied['headers'])->not->toHaveKey('content-disposition');
});

it('preserves distinct combined events, table filters and the inclusive date range', function () use (
    &$fixtures
): void {
    $name = generateRandomTestID(12);
    $user = $fixtures->user('log_' . $name, 3);
    $fixtures->onCleanup(fn () => ps_query('DELETE FROM activity_log WHERE user = ?', ['i', $user]));
    foreach ([1, 2] as $unused) {
        log_activity($name, LOG_CODE_CREATED, 'private-test-value', 'user', 'password', $user, null, '', $user);
    }
    $filters = ['scope' => 'system', 'actasuser' => $user, 'table' => 'user', 'table_reference' => $user,
        'log_search' => $name, 'from' => date('Y-m-d'), 'to' => date('Y-m-d')];
    $stream = fopen('php://temp', 'w+b');
    expect(write_log_export($stream, $filters, null))->toBe(2);
    rewind($stream);
    expect(stream_get_contents($stream))->not->toContain('private-test-value');
    $conditions = system_log_conditions($filters);
    $events = get_activity_log('', 0, -1, $conditions, '', 0);
    $page = get_activity_log('', 1, 1, $conditions, '', 0);
    expect(get_activity_log('', 0, 0, $conditions, '', 0, true))->toBe(count($events))
        ->and($page)->toBe(array_slice($events, 1, 1));
    $filters['from'] = $filters['to'] = '2000-01-01';
    expect(write_log_export($stream, $filters, null))->toBe(0);
    fclose($stream);
});

it('marks an export failed when the worker cannot write to the download directory', function () use (&$fixtures): void {
    $root = get_temp_dir(false, generateRandomTestID(16));
    $directory = $root . '/' . md5('user_downloads');
    mkdir($directory, 0555);
    $fixtures->onCleanup(static function () use ($root, $directory): void {
        chmod($directory, 0700);
        rcRmdir($root);
    });
    if (is_writable($directory)) {
        Assert::markTestSkipped('Requires a worker account without write access to a read-only directory.');
    }

    $resource = $fixtures->resource(1, 0);
    $job_data = [
        'filters' => ['scope' => 'resource', 'ref' => $resource, 'filter_by_type' => ''],
        'access' => log_export_access_signature(),
    ];
    $jobref = job_queue_add('log_export', $job_data, $GLOBALS['userref'], failure_text: 'Test export failed.');
    $fixtures->onCleanup(fn () => job_queue_delete($jobref));
    $GLOBALS['tempdir'] = $root;
    ob_start();
    try {
        job_queue_run_job(job_queue_get_job($jobref), false);
        $diagnostic = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $notification = str_replace('[jobnumber]', (string) $jobref, $GLOBALS['lang']['log_export_storage_failed']);
    expect((int) job_queue_get_job($jobref)['status'])->toBe((int) STATUS_ERROR)
        ->and((int) ps_value('SELECT COUNT(*) AS value FROM message WHERE message = ?', ['s', $notification], 0))
        ->toBeGreaterThan(0)
        ->and($diagnostic)->toContain($notification)
        ->and(glob($directory . '/*'))->toBeEmpty();
});

it('rejects a private CSV owned by a different account from the web process', function () use (&$fixtures): void {
    if (!function_exists('posix_geteuid')) {
        Assert::markTestSkipped('Requires Unix user IDs.');
    }
    $resource = $fixtures->resource(1, 0);
    $job_data = [
        'filters' => ['scope' => 'resource', 'ref' => $resource, 'filter_by_type' => ''],
        'access' => log_export_access_signature(),
        'web_uid' => posix_geteuid() + 1,
    ];
    $jobref = job_queue_add('log_export', $job_data, $GLOBALS['userref']);
    $fixtures->onCleanup(fn () => job_queue_delete($jobref));
    $diagnostic = cast_echo_to_string('job_queue_run_job', [job_queue_get_job($jobref), false]);
    $expected = str_replace('[jobnumber]', (string) $jobref, $GLOBALS['lang']['log_export_worker_account']);
    $path = log_export_path($jobref);
    expect((int) job_queue_get_job($jobref)['status'])->toBe((int) STATUS_ERROR)
        ->and($diagnostic)->toContain($expected)
        ->and(is_file($path))->toBeFalse()
        ->and(glob($path . '.*.part'))->toBeEmpty();
});

it('queues and delivers exports for successive owners with different group plugins', function () use (
    &$fixtures,
    $export_user
): void {
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'offline_job_queue' => true, 'log_export_offline_limit' => 0,
        'session_autologout' => false, 'CSRF_enabled' => true,
    ]);
    $id = generateRandomTestID(12);
    $groups = [
        $fixtures->group('Plugin ' . $id, 's,g,v,f*'),
        $fixtures->group('Standard ' . $id, 's,g,v,f*'),
    ];
    $fixtures->plugin('rss2');
    $previous = ps_query('SELECT enabled_groups FROM plugins WHERE name = ?', ['s', 'rss2'])[0]['enabled_groups'];
    $fixtures->onCleanup(static function () use ($previous): void {
        ps_query('UPDATE plugins SET enabled_groups = ? WHERE name = ?', ['s', $previous, 's', 'rss2']);
        clear_query_cache('plugins');
    });
    ps_query('UPDATE plugins SET enabled_groups = ? WHERE name = ?', ['s', (string) $groups[0], 's', 'rss2']);
    clear_query_cache('plugins');

    $jobs = [];
    $sessions = [];
    $resource = $fixtures->resource(1, 0);
    resource_log($resource, LOG_CODE_DOWNLOADED, 0, $id);
    $endpoint = '/pages/log_export.php';
    foreach ($groups as $index => $group) {
        $user = $export_user("export_{$index}_{$id}", $group);
        $sessions[$index] = $server->signInFixtureUser($user);
        $form = $server->request('/pages/log.php?ref=' . $resource, headers: $sessions[$index]);
        expect($form['status'])->toBe(200);
        $fields = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action,"log_export.php")]');
        $token = $GLOBALS['CSRF_token_identifier'];
        expect($fields)->toHaveKey($token);
        $missing = $fields;
        unset($missing[$token]);
        foreach ([$missing, [$token => 'invalid'] + $fields] as $invalid) {
            expect($server->request($endpoint, $invalid, $sessions[$index])['status'])->toBe(400);
            expect(job_queue_get_jobs('log_export', STATUS_ACTIVE, $user))->toBeEmpty();
        }
        expect($server->request($endpoint, $fields, $sessions[$index])['status'])->toBe(200);
        $queued = job_queue_get_jobs('log_export', STATUS_ACTIVE, $user);
        expect($queued)->toHaveCount(1);
        $jobs[] = $queued[0];
    }

    foreach ($jobs as $index => $job) {
        job_queue_run_job($job, false);
        expect((int) job_queue_get_job($job['ref'])['status'])->toBe(STATUS_COMPLETE)
            ->and(in_array('rss2', $GLOBALS['plugins'], true))->toBe($index === 0);
        $path = $endpoint . '?job=' . $job['ref'];
        $download = $server->request($path, headers: $sessions[$index]);
        expect($download['status'])->toBe(200)->and($download['body'])->toContain($id)
            ->and($download['headers']['content-disposition'])->toContain('attachment');
        $denied = $server->request($path, headers: $sessions[1 - $index]);
        expect($denied['status'])->toBe(404)->and($denied['headers'])->not->toHaveKey('content-disposition');
    }
    ps_query('UPDATE usergroup SET permissions = ? WHERE ref = ?', ['s', 's,g,f*', 'i', $groups[1]]);
    $revoked = $server->request($endpoint . '?job=' . $jobs[1]['ref'], headers: $sessions[1]);
    expect($revoked['status'])->toBe(403)->and($revoked['headers'])->not->toHaveKey('content-disposition');
});
