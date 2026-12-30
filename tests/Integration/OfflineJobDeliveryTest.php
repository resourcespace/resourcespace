<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBootTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestScript;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';

$fixtures = null;
$user = 0;
$session = '';
beforeEach(function () use (&$fixtures, &$user, &$session): void {
    $fixtures = new IntegrationFixtures([
        'valid_upload_paths', 'enable_thumbnail_creation_on_upload', 'image_alternatives', 'offline_job_queue',
        'minimal_preview_creation_exclude_extensions', 'minimal_previews_sizes', 'upload_then_process',
        'previews_allow_enlarge', 'resource_path_pull_cache',
    ]);
    $user = $fixtures->user('offlineuser' . generateRandomTestID(14), 3);
    $session = generateSecureKey(32);
    ps_query(
        'UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?',
        ['s', $session, 'i', $user]
    );
    unset($GLOBALS['udata_cache'][$user]);
    $fixtures->onCleanup(static function () use ($user): void {
        foreach (job_queue_get_jobs(user: $user) as $job) {
            if ($job['type'] === 'delete_file') {
                $data = json_decode($job['job_data'], true, flags: JSON_THROW_ON_ERROR);
                $path = $data['file'] ?? '';
                if (is_file($path)) {
                    unlink($path);
                }
            }
            clear_process_lock('job_' . $job['ref']);
            job_queue_delete($job['ref']);
        }
        foreach (ps_array('SELECT message AS value FROM user_message WHERE user = ?', ['i', $user]) as $message) {
            message_remove($message);
        }
    });
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

$run_job = static function (int $ref, array $overrides = []): void {
    LocalTestScript::run('pages/tools/offline_jobs.php', $overrides + [
        'offline_job_queue' => true,
        'offline_job_delete_completed' => false,
    ], ['--job=' . $ref]);
    expect((int) job_queue_get_job($ref)['status'])->toBe(STATUS_COMPLETE);
};

it('creates only eligible core previews on upload and completes them in the worker', function (
    bool $excluded,
) use (&$fixtures, &$user, &$session, $run_job): void {
    /** @var ResourceSpaceBootTestCase $this */
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Image previews require ImageMagick.');
    }
    setup_user(get_user($user));
    $GLOBALS['offline_job_queue'] = true;
    $GLOBALS['enable_thumbnail_creation_on_upload'] = true;
    $GLOBALS['upload_then_process'] = false;
    $GLOBALS['previews_allow_enlarge'] = true;
    $GLOBALS['image_alternatives'] = [];
    $GLOBALS['minimal_previews_sizes'] = ['col', 'thm', 'pre'];
    $GLOBALS['minimal_preview_creation_exclude_extensions'] = $excluded ? ['jpg'] : [];
    $GLOBALS['valid_upload_paths'][] = RESOURCESPACE_BASE_PATH . '/tests/Fixtures/Files';

    $resource = $fixtures->resource(1, 0, $user);
    expect(upload_file($resource, no_exif: true, file_path: testFixture('Images/image_1.jpg'), deletesource: false))
        ->toBeTrue();
    $sizes = ['col', 'thm', 'pre'];
    $exists = static fn (string $size): bool => is_file(get_resource_path($resource, true, $size, false, 'jpg'));
    foreach ($sizes as $size) {
        expect($exists($size))->toBe(!$excluded, $size);
    }
    expect($exists('lpr'))->toBeFalse();
    $jobs = job_queue_get_jobs('create_previews', STATUS_ACTIVE, $user);
    expect($jobs)->toHaveCount(1)
        ->and(json_decode($jobs[0]['job_data'], true, flags: JSON_THROW_ON_ERROR)['resource'])->toBe($resource);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'offline_job_queue' => true, 'session_autologout' => false]);
    $headers = $server->sessionHeaders($session);
    $link = '/pages/job_details.php?job=' . $jobs[0]['ref'];
    $list = '/pages/manage_jobs.php?' . http_build_query(['job_user' => $user, 'job_type' => 'create_previews']);
    $active = $server->request($list . '&job_status=' . STATUS_ACTIVE, headers: $headers);
    expect($active['status'])->toBe(200)->and($active['body'])->toContain($link);

    $run_job($jobs[0]['ref'], ['previews_allow_enlarge' => true, 'image_alternatives' => []]);
    foreach ([...$sizes, 'lpr'] as $size) {
        expect($exists($size))->toBeTrue($size);
    }
    expect(get_job_queue_log_path_by_ref($jobs[0]['ref']))->toBeFalse();
    $details = $server->request($link, headers: $headers);
    $download = '/pages/job_log_download.php?job=' . $jobs[0]['ref'];
    expect($details['status'])->toBe(200)
        ->and($details['body'])->toContain($GLOBALS['lang']['job_text'] . ' #' . $jobs[0]['ref'])
        ->and($details['body'])->not->toContain($download, 'id="StreamLogSectionHead"')
        ->and($server->request($download, headers: $headers)['status'])->toBe(404);
    $system_job = (int) $jobs[0]['ref'];
    $deleted = $server->request('/pages/manage_jobs.php', [
        'delete_job' => $system_job,
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'jobform'),
    ], $headers);
    expect($deleted['status'])->toBe(200)
        ->and(job_queue_get_job($system_job))->toBeEmpty()
        ->and(ps_array(
            'SELECT note AS value FROM activity_log WHERE remote_table = ? AND note LIKE ?',
            ['s', 'job_queue', 's', '% create_previews job ' . $system_job]
        ))->toBeEmpty();
})->with(['core previews on upload' => [false], 'excluded extension' => [true]]);

it('runs a requested preview job and makes successful and skipped resources visible in its downloadable log', function () use (
    &$fixtures,
    &$user,
    &$session,
    $run_job,
): void {
    /** @var ResourceSpaceBootTestCase $this */
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Image previews require ImageMagick.');
    }
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'offline_job_queue' => true, 'session_autologout' => false,
    ]);
    $headers = $server->sessionHeaders($session);
    $collection = $fixtures->collection($user, 'Preview job ' . generateRandomTestID(12));
    $image = $fixtures->resource(1, 0, $user);
    $inherited = $fixtures->resource(2, 0, $user);
    $preview_only = $fixtures->resource(1, 0, $user);
    foreach ([$image, $inherited, $preview_only] as $resource) {
        expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    }
    $GLOBALS['valid_upload_paths'][] = RESOURCESPACE_BASE_PATH . '/tests/Fixtures/Files';
    $GLOBALS['offline_job_queue'] = false;
    $GLOBALS['upload_then_process'] = false;
    $GLOBALS['enable_thumbnail_creation_on_upload'] = true;
    $GLOBALS['previews_allow_enlarge'] = true;
    expect(upload_file($image, no_exif: true, file_path: testFixture('Images/image_1.jpg'), deletesource: false))
        ->toBeTrue();
    $preview = get_resource_path($image, true, 'pre', false, 'jpg');
    expect($preview)->toBeFile();

    $previous = ps_value('SELECT pull_images AS value FROM resource_type WHERE ref = ?', ['i', 2], 0);
    $fixtures->onCleanup(static fn () => save_resource_type(2, ['pull_images' => $previous]));
    expect(save_resource_type(2, ['pull_images' => true]))->toBeTrue();
    relate_all_resources([$image, $inherited]);
    $GLOBALS['resource_path_pull_cache'] = [];
    expect((int) related_resource_pull(get_resource_data($inherited))['ref'])->toBe($image);

    $upload_path = '/pages/upload_preview.php?ref=' . $preview_only;
    $upload = $server->request($upload_path, headers: $headers);
    $upload_fields = LocalTestServer::hiddenFields($upload['body'], '//form[.//input[@name="userfile"]]');
    expect($upload_fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $uploaded = $server->request($upload_path, $upload_fields + [
        'userfile' => new CURLFile(testFixture('Images/image_1.jpg'), 'image/jpeg', 'preview.jpg'),
    ], $headers);
    $only_path = get_resource_path($preview_only, true, 'thm', false, 'jpg');
    expect($uploaded['status'])->toBe(302)->and($only_path)->toBeFile();
    $preview_hash = hash_file('sha256', $only_path);
    foreach ([$inherited, $preview_only] as $fileless) {
        expect((int) get_resource_data($fileless)['no_file'])->toBe(1);
    }

    expect(unlink($preview))->toBeTrue();
    expect(is_file($preview))->toBeFalse();

    $path = '/pages/offline_jobs/recreate_previews.php?job_user=' . $user;
    $form = $server->request($path, headers: $headers);
    expect($form['status'])->toBe(200);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="recreate_previews_form"]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $saved = $server->request($path, $fields + [
        'save' => 'yes', 'process_type' => 'collections', 'refs' => (string) $collection,
        'delete_existing' => 'yes', 'resource_types' => [1, 2],
    ], $headers);
    expect($saved['status'])->toBe(302);
    $queued = job_queue_get_jobs('recreate_previews', STATUS_ACTIVE, $user);
    expect($queued)->toHaveCount(1);
    $job = (int) $queued[0]['ref'];
    $log_notes = [
        "Added recreate_previews job {$job}",
        "Completed recreate_previews job {$job}",
        "Deleted recreate_previews job {$job}",
    ];
    $fixtures->onCleanup(static fn () => ps_query(
        'DELETE FROM activity_log WHERE remote_table = ? AND note IN (?, ?, ?)',
        array_merge(['s', 'job_queue'], ps_param_fill($log_notes, 's'))
    ));
    $log_path = get_job_queue_log_path_by_ref($job);
    // Hold the worker at its first resource update while the live log is read.
    expect(db_begin_transaction('preview_log', true))->toBeTrue();
    try {
        ps_query('SELECT ref FROM resource WHERE ref = ? FOR UPDATE', ['i', $image]);
        LocalTestScript::run('pages/tools/offline_jobs.php', [
            'offline_job_queue' => true, 'offline_job_delete_completed' => false, 'previews_allow_enlarge' => true,
        ], ['--job=' . $job], function ($process) use ($job, $log_path, $image, $server, $headers): void {
            $deadline = microtime(true) + 10;
            $line = "Recreating previews for resource #{$image}";
            while ($process->isRunning() && microtime(true) < $deadline) {
                clearstatcache(true, $log_path);
                if (is_file($log_path) && str_contains(file_get_contents($log_path), $line)) {
                    break;
                }
                usleep(50000);
            }
            $details = $server->request('/pages/job_details.php?job=' . $job, headers: $headers);
            expect($details['body'])->toContain('id="StreamLogSectionHead"');
            $response = $server->request('/pages/ajax/job_log_file.php?type=stream&lines=200&job=' . $job, headers: $headers);
            expect($response['status'])->toBe(200);
            $stream = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
            expect($stream['done'])->toBeFalse()
                ->and(implode("\n", array_column($stream['lines'], 'text')))->toContain($line);
            db_end_transaction('preview_log', true);
        });
    } finally {
        if (isset($GLOBALS['sql_transaction_in_progress'])) {
            db_rollback_transaction('preview_log', true);
        }
    }
    expect((int) job_queue_get_job($job)['status'])->toBe(STATUS_COMPLETE);
    expect(get_resource_path($image, true, 'pre', false, 'jpg'))->toBeFile();
    $details = $server->request('/pages/job_details.php?job=' . $job, headers: $headers);
    $download = '/pages/job_log_download.php?job=' . $job;
    expect($details['status'])->toBe(200)->and($details['body'])->toContain($download);
    $document = new DOMDocument();
    $document->loadHTML($details['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    foreach (
        [
        'Type' => 'recreate_previews', 'Status' => $GLOBALS['lang']['job_status_' . STATUS_COMPLETE],
        'process_type' => 'collections', 'refs' => (string) $collection, 'delete_existing' => 'TRUE',
        'use_existing' => 'FALSE',
        ] as $label => $value
    ) {
        expect($xpath->evaluate('string(//tr[td[1]="' . $label . '"]/td[2])'))->toBe($value);
    }
    expect($xpath->evaluate('string(//tr[td[1]="User"]/td[2])'))->toStartWith('#' . $user . ' - ');
    $log = $server->request($download, headers: $headers);
    expect($log['status'])->toBe(200)->and($log['headers']['content-disposition'])->toContain('.log');
    expect($log['body'])->toMatch("/resource #{$image}\.\.\.[^\n]*\n[^\n]*\.\.\.\.completed/");
    foreach ([$inherited, $preview_only] as $fileless) {
        expect($log['body'])->toMatch("/resource #{$fileless}\.\.\.[^\n]*\n[^\n]*\[ERROR\] Failed - skipping/");
    }
    expect(hash_file('sha256', $only_path))->toBe($preview_hash);
    $GLOBALS['resource_path_pull_cache'] = [];
    expect((int) related_resource_pull(get_resource_data($inherited))['ref'])->toBe($image);

    $filter = '/pages/manage_jobs.php?' . http_build_query([
        'job_user' => $user, 'job_type' => 'recreate_previews', 'job_status' => STATUS_COMPLETE,
    ]);
    $list = $server->request($filter, headers: $headers);
    expect($list['status'])->toBe(200)
        ->and($list['body'])->toContain('/pages/job_details.php?job=' . $job, 'delete_job');
    $document->loadHTML($list['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $purge = (new DOMXPath($document))->query('//a[contains(@onclick,"purge_jobs")]');
    expect($purge->length)->toBe(1)
        ->and($purge->item(0)->textContent)->toContain($GLOBALS['lang']['jobs_action_purge_complete']);
    $log_path = get_job_queue_log_path_by_ref($job);
    expect($log_path)->toBeFile();
    $deleted = $server->request($filter, [
        'delete_job' => $job,
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'jobform'),
    ], $headers);
    expect($deleted['status'])->toBe(200)
        ->and(job_queue_get_job($job))->toBeEmpty()
        ->and(file_exists($log_path))->toBeFalse();
    expect(ps_array(
        'SELECT log_code AS value FROM activity_log WHERE remote_table = ? AND note IN (?, ?, ?)',
        array_merge(['s', 'job_queue'], ps_param_fill($log_notes, 's'))
    ))->toEqualCanonicalizing([LOG_CODE_JOB_ADDED, LOG_CODE_JOB_COMPLETED, LOG_CODE_JOB_DELETED]);
});

it('logs a purged user job and preserves active jobs and the system job logging policy', function () use (&$user): void {
    setup_user(get_user($user));
    expect(db_begin_transaction('test_job_purge', true))->toBeTrue();
    try {
        // Protect other tests' queue entries and logs from this queue-wide operation until rollback.
        ps_query('UPDATE job_queue SET status = ? WHERE status IN (?, ?)', [
            'i', STATUS_ACTIVE, 'i', STATUS_COMPLETE, 'i', STATUS_ERROR,
        ]);
        $requested = job_queue_add('recreate_previews', ['refs' => $user], $user);
        $system = job_queue_add('create_previews', ['resource' => $user], $user);
        $active = job_queue_add('recreate_previews', ['refs' => $user, 'use_existing' => true], $user);
        expect($requested)->toBeInt()->and($system)->toBeInt()->and($active)->toBeInt();
        job_queue_update($requested, [], STATUS_COMPLETE);
        job_queue_update($system, [], STATUS_ERROR);
        job_queue_purge(STATUS_COMPLETE);
        expect(job_queue_get_job($requested))->toBeEmpty()
            ->and((int) job_queue_get_job($system)['status'])->toBe(STATUS_ERROR);
        job_queue_purge(STATUS_ERROR);
        expect(job_queue_get_job($system))->toBeEmpty()
            ->and((int) job_queue_get_job($active)['status'])->toBe(STATUS_ACTIVE);
        $activity = ps_query('SELECT log_code, note FROM activity_log WHERE remote_table = ? AND note IN (?, ?, ?)', [
            's', 'job_queue', 's', "Deleted recreate_previews job {$requested}",
            's', "Deleted create_previews job {$system}", 's', "Deleted recreate_previews job {$active}",
        ]);
        expect(array_column($activity, 'note'))->toBe(["Deleted recreate_previews job {$requested}"])
            ->and($activity[0]['log_code'])->toBe(LOG_CODE_JOB_DELETED);
    } finally {
        db_rollback_transaction('test_job_purge', true);
    }
});

it('previews and then applies a collection-scoped duplicate purge without touching unrelated resources', function () use (
    &$fixtures,
    &$user,
    &$session,
    $run_job,
): void {
    $collection = $fixtures->collection($user, 'Duplicates ' . generateRandomTestID(12));
    [$older, $newer, $unrelated_a, $unrelated_b] = array_map(
        static fn (): int => $fixtures->resource(1, 0, $user),
        range(1, 4)
    );
    foreach ([[$older, $newer], [$unrelated_a, $unrelated_b]] as $pair) {
        $checksum = md5(implode(':', $pair) . generateRandomTestID(10));
        ps_query('UPDATE resource SET file_checksum = ? WHERE ref IN (?, ?)', [
            's', $checksum, 'i', $pair[0], 'i', $pair[1],
        ]);
    }
    expect(add_resource_to_collection($older, $collection))->toBeTrue();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'offline_job_queue' => true, 'resource_deletion_state' => 3,
        'session_autologout' => false,
    ]);
    $headers = $server->sessionHeaders($session);
    $path = '/pages/offline_jobs/purge_duplicates.php?job_user=' . $user;
    $form = $server->request($path, headers: $headers);
    expect($form['status'])->toBe(200);
    $hidden = LocalTestServer::hiddenFields($form['body'], '//form[@id="purge_duplicates_form"]');
    expect($hidden)->toHaveKey($GLOBALS['CSRF_token_identifier']);

    foreach (['yes', ''] as $dry_run) {
        $saved = $server->request($path, $hidden + [
            'save' => 'yes', 'collection_refs' => (string) $collection, 'manage_method' => 'lifo', 'dry_run' => $dry_run,
        ], $headers);
        expect($saved['status'])->toBe(302);
        $jobs = job_queue_get_jobs('purge_duplicates', STATUS_ACTIVE, $user);
        expect($jobs)->toHaveCount(1);
        $job = (int) $jobs[0]['ref'];
        $notes = ["Added purge_duplicates job {$job}", "Completed purge_duplicates job {$job}", "Deleted purge_duplicates job {$job}"];
        $fixtures->onCleanup(static function () use ($job, $notes): void {
            job_queue_delete($job);
            ps_query('DELETE FROM activity_log WHERE remote_table = ? AND note IN (?, ?, ?)', [
                's', 'job_queue', ...ps_param_fill($notes, 's'),
            ]);
        });
        $run_job($job, ['resource_deletion_state' => 3]);
        $log = $server->request('/pages/job_log_download.php?job=' . $job, headers: $headers);
        expect($log['status'])->toBe(200)
            ->and($log['body'])->toContain("keep resource #{$older}", "deleting resource #{$newer}")
            ->not->toContain("resource #{$unrelated_a}", "resource #{$unrelated_b}");
        expect(str_contains($log['body'], '[DRY-RUN]'))->toBe($dry_run === 'yes');
        $states = array_map(static fn (int $ref): int => (int) get_resource_data($ref, false)['archive'], [
            $older, $newer, $unrelated_a, $unrelated_b,
        ]);
        expect($states)->toBe([0, $dry_run === 'yes' ? 0 : 3, 0, 0]);
    }
});

it('queues a download and delivers the requested content through the completion message', function (
    string $type,
) use (&$fixtures, &$user, &$session, $run_job): void {
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url,
        'offline_job_queue' => true,
        'collection_download' => true,
        'use_zip_extension' => true,
        'exiftool_write' => false,
        'terms_download' => false,
        'download_usage' => false,
        'download_filename_format' => '%resource.%extension',
        'session_autologout' => false,
    ]);
    $headers = $server->sessionHeaders($session);
    $resource = $fixtures->resource(1, 0, $user, file_extension: 'txt');
    $outsider = $fixtures->resource(1, 0, $user, file_extension: 'txt');
    $title = 'Offline delivery ' . generateRandomTestID(12);
    $content = 'Offline asset bytes for ' . $resource;
    $errors = [];
    expect(update_field($resource, $GLOBALS['view_title_field'], $title, $errors))->toBeTrue();
    expect(file_put_contents(get_resource_path($resource, true, '', true, 'txt'), $content))->toBe(strlen($content));
    expect(file_put_contents(get_resource_path($outsider, true, '', true, 'txt'), 'Other asset'))->toBeInt();

    if ($type === 'collection_download') {
        $collection = $fixtures->collection($user, $title);
        expect(add_resource_to_collection($resource, $collection))->toBeTrue();
        $form_url = '/pages/collection_download.php?collection=' . $collection;
        $form_selector = '//form[@id="collection_download_form"]';
        $submission = ['collection' => $collection, 'size' => 'original', 'submitted' => 'true'];
    } else {
        $search = '!list' . $resource;
        $results = $server->request('/pages/search.php?' . http_build_query(['search' => $search]), headers: $headers);
        expect($results['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($results['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $form_url = (new DOMXPath($document))->evaluate('string(//option[@value="csv_export_results_metadata"]/@data-url)');
        expect($form_url)->toStartWith('/pages/csv_export_results_metadata.php?');
        $form_selector = '//form[contains(@action, "csv_export_results_metadata.php")]';
        $submission = ['search' => $search, 'count' => 1, 'process_offline' => '1', 'submit' => 'true'];
    }
    $response = $server->request($form_url, headers: $headers);
    expect($response['status'])->toBe(200);
    $form = LocalTestServer::hiddenFields($response['body'], $form_selector);
    $token_name = $GLOBALS['CSRF_token_identifier'];
    expect($form)->toHaveKey($token_name);
    $submitted = $server->request($form_url, $submission + [$token_name => $form[$token_name]], $headers);
    expect($submitted['status'])->toBe(200);
    $jobs = job_queue_get_jobs($type, STATUS_ACTIVE, $user);
    expect($jobs)->toHaveCount(1);
    $job_data = json_decode($jobs[0]['job_data'], true, flags: JSON_THROW_ON_ERROR);
    if ($type === 'collection_download') {
        expect((int) $job_data['collection'])->toBe($collection)->and(array_values($job_data['result']))->toBe([$resource]);
        expect($submitted['body'])->toContain($GLOBALS['lang']['jq_notify_user_preparing_archive']);
    } else {
        expect($job_data['search'])->toBe($search);
    }

    $link = '/pages/job_details.php?job=' . $jobs[0]['ref'];
    $list = '/pages/manage_jobs.php?' . http_build_query(['job_user' => $user, 'job_type' => $type]);
    $active = $server->request($list . '&job_status=' . STATUS_ACTIVE, headers: $headers);
    expect($active['status'])->toBe(200)->and($active['body'])->toContain($link);

    $run_job($jobs[0]['ref'], [
        'download_filename_format' => '%resource.%extension',
        'use_zip_extension' => true,
        'collection_download_original' => true,
    ]);
    $active = $server->request($list . '&job_status=' . STATUS_ACTIVE, headers: $headers);
    $complete = $server->request($list . '&job_status=' . STATUS_COMPLETE, headers: $headers);
    expect($active['status'])->toBe(200)->and($active['body'])->not->toContain($link)
        ->and($complete['status'])->toBe(200)->and($complete['body'])->toContain($link);
    $inbox = [];
    expect(message_get($inbox, $user))->toBeTrue();
    expect($inbox)->toHaveCount(1);
    $url = $inbox[0]['url'];
    expect($url)->toContain('/pages/download.php?userfile=');
    $downloaded = $server->request($url, headers: $headers);
    expect($downloaded['status'])->toBe(200);

    if ($type === 'collection_download') {
        $archive = tempnam(get_temp_dir(), 'offline_zip_');
        expect($archive)->toBeString();
        $fixtures->onCleanup(static fn () => unlink($archive));
        expect(file_put_contents($archive, $downloaded['body']))->toBeGreaterThan(0);
        $zip = new ZipArchive();
        expect($zip->open($archive))->toBeTrue();
        $fixtures->onCleanup(static fn () => $zip->close());
        expect($zip->numFiles)->toBe(1)
            ->and($zip->getFromName($resource . '.txt'))->toBe($content);
    } else {
        $records = preg_split('/\R/', trim($downloaded['body']));
        expect($records)->toHaveCount(2);
        $row = str_getcsv($records[1], escape: '');
        expect($row)->toContain((string) $resource, $title);
    }
})->with(['collection ZIP' => ['collection_download'], 'metadata CSV' => ['csv_metadata_export']]);

it('extracts a ZIP file listing without generating a recurring preview job', function () use (&$fixtures, &$user, $run_job): void {
    /** @var ResourceSpaceBootTestCase $this */
    if (!(new Symfony\Component\Process\ExecutableFinder())->find('unzip')) {
        $this->markTestSkipped('Archive listings require the unzip utility.');
    }
    setup_user(get_user($user));
    $GLOBALS['offline_job_queue'] = true;
    $GLOBALS['upload_then_process'] = false;
    $directory = get_temp_dir(false, 'zip-fixture-' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($directory));
    $file = $directory . '/archive.zip';
    $zip = new ZipArchive();
    expect($zip->open($file, ZipArchive::CREATE))->toBeTrue();
    expect($zip->addFromString('first.txt', 'First example'))->toBeTrue()
        ->and($zip->addFromString('nested/second.txt', 'Second example'))->toBeTrue()
        ->and($zip->close())->toBeTrue();

    $resource = $fixtures->resource(2, 0, $user);
    expect(upload_file($resource, no_exif: true, file_path: $file, deletesource: false))->toBeTrue();
    $jobs = job_queue_get_jobs(user: $user, status: STATUS_ACTIVE);
    foreach ($jobs as $job) {
        $run_job($job['ref']);
    }
    expect(job_queue_get_jobs(user: $user, status: STATUS_ACTIVE))->toBeEmpty()
        ->and(job_queue_get_jobs(user: $user, status: STATUS_ERROR))->toBeEmpty();
    expect(get_data_by_field($resource, $GLOBALS['extracted_text_field']))->toContain('first.txt', 'nested/second.txt');
});

it('matches replacement files within the batch collection and regenerates alternative previews', function (
    bool $alternative,
) use (&$fixtures, &$user, $run_job): void {
    $folder = get_temp_dir(false, 'replacement' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($folder));
    $collection = $fixtures->collection($user, 'Replacement batch');
    $name = 'match' . generateRandomTestID(12) . '.jpg';
    $before = testFixture('Images/image_1.jpg');
    $after = testFixture('Images/simple_with_embedded_metadata.jpg');
    $paths = [];
    foreach ([true, false] as $member) {
        $ref = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
        $alt = -1;
        if ($alternative) {
            $alt = add_alternative_file($ref, 'Replacement specimen', '', $name, 'jpg', filesize($before));
        } else {
            $errors = [];
            expect(update_field($ref, $GLOBALS['filename_field'], $name, $errors))->toBeTrue();
        }
        $path = get_resource_path($ref, true, '', true, 'jpg', true, 1, false, '', $alt);
        expect(copy($before, $path))->toBeTrue();
        $paths[] = $path;
        if ($member) {
            expect(add_resource_to_collection($ref, $collection))->toBeTrue();
            $thumb = get_resource_path($ref, true, 'thm', false, 'jpg', true, 1, false, '', $alt);
        }
    }
    expect(copy($after, $folder . '/' . $name))->toBeTrue();
    $job = job_queue_add($alternative ? 'replace_batch_local_alternatives' : 'replace_batch_local', [
        'import_path' => $folder, 'batch_replace_col' => $collection, 'batch_replace_min' => 0,
        'batch_replace_max' => 0, 'filename_field' => $GLOBALS['filename_field'], 'no_exif' => 'yes',
    ], $user);
    $run_job($job, ['alternative_file_previews' => true, 'previews_allow_enlarge' => true]);
    expect(hash_file('sha256', $paths[0]))->toBe(hash_file('sha256', $after))
        ->and(hash_file('sha256', $paths[1]))->toBe(hash_file('sha256', $before));
    if ($alternative) {
        expect($thumb)->toBeFile()->and(getimagesize($thumb)[0])->toBeGreaterThan(0);
    }
})->with(['original' => false, 'alternative' => true]);

it('checks local batch replacement permissions and collection access before queuing', function () use (
    &$fixtures,
    &$user,
    &$session,
    $run_job,
): void {
    $folder = get_temp_dir(false, 'replacement' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($folder));
    $collection = $fixtures->collection($GLOBALS['userref'], 'Private batch ' . generateRandomTestID(12));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'offline_job_queue' => true,
        'batch_replace_local_folder' => $folder, 'CSRF_enabled' => true,
    ]);
    $headers = $server->sessionHeaders($session);
    $path = '/pages/upload_replace_batch.php';
    $params = ['submit' => 'true', 'batch_replace_mode' => 'fetch_local'];
    $token = [$GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'upload_replace_batch')];
    $jobs = static fn () => job_queue_get_jobs(
        'replace_batch_local,replace_batch_local_alternatives',
        STATUS_ACTIVE,
        $user
    );

    $server->request($path . '?' . http_build_query($params + $token), headers: $headers);
    $server->request($path, $params, $headers);
    $server->request($path, $params + [$GLOBALS['CSRF_token_identifier'] => 'invalid'], $headers);
    expect($jobs())->toBeEmpty();

    $group = $fixtures->group('Batch manager ' . generateRandomTestID(12), 's,g,t,e0,f*');
    user_set_usergroup($user, $group);
    $server->request($path, $params + $token, $headers);
    expect($jobs())->toBeEmpty();

    expect(save_usergroup($group, ['permissions' => 's,g,t,c,e0,f*']))->toBeTrue();
    foreach ([$collection, 'invalid', -1] as $invalid) {
        $server->request($path, $params + $token + ['batch_replace_col' => $invalid], $headers);
        expect($jobs())->toBeEmpty();
    }

    $resource = $fixtures->resource(1, 0, file_extension: 'txt');
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $original = get_resource_path($resource, true, '', true, 'txt');
    $source = $folder . '/' . $resource . '.txt';
    expect(file_put_contents($original, 'original'))->toBe(8)
        ->and(file_put_contents($source, 'replacement'))->toBe(11);
    expect(save_usergroup($group, ['permissions' => 's,g,t,c,e0,f*,h']))->toBeTrue();
    $response = $server->request($path, $params + $token + ['batch_replace_col' => $collection], $headers);
    expect($response['status'])->toBe(200)
        ->and($jobs())->toHaveCount(1)
        ->and((int) $jobs()[0]['user'])->toBe($user);

    // The owner can still edit the resource but has lost access to this collection.
    $job = $jobs()[0]['ref'];
    expect(save_usergroup($group, ['permissions' => 's,g,t,c,e0,f*']))->toBeTrue();
    LocalTestScript::run('pages/tools/offline_jobs.php', [
        'offline_job_queue' => true, 'offline_job_delete_completed' => false,
    ], ['--job=' . $job]);
    $inbox = [];
    expect(message_get($inbox, $user))->toBeTrue()
        ->and($inbox[0]['message'])->toContain($GLOBALS['lang']['error-permissiondenied'])
        ->and((int) job_queue_get_job($job)['status'])->toBe(STATUS_ERROR)
        ->and(file_get_contents($original))->toBe('original')
        ->and($source)->toBeFile();

    $server->request($path, $params + $token + [
        'batch_replace_col' => '', 'batch_replace_min' => $resource, 'batch_replace_max' => $resource,
        'no_exif' => 'yes',
    ], $headers);
    expect($jobs())->toHaveCount(1);
    $run_job($jobs()[0]['ref']);
    clearstatcache(true, $source);
    expect(file_get_contents($original))->toBe('replacement')
        ->and(is_file($source))->toBeFalse();
});

it('notifies the local batch owner when the import directory is missing', function (string $type) use (&$user): void {
    $job = job_queue_add($type, [
        'import_path' => get_temp_dir() . '/' . generateRandomTestID(16), 'batch_replace_col' => 0,
        'batch_replace_min' => 0, 'batch_replace_max' => 0, 'filename_field' => 0, 'no_exif' => 'yes',
    ], $user);
    expect($job)->toBeInt();
    LocalTestScript::run('pages/tools/offline_jobs.php', ['offline_job_queue' => true], ['--job=' . $job]);

    $inbox = [];
    expect((int) job_queue_get_job($job)['status'])->toBe(STATUS_ERROR)
        ->and(message_get($inbox, $user))->toBeTrue()
        ->and($inbox)->toHaveCount(1)
        ->and($inbox[0]['message'])->toContain($GLOBALS['lang']['error_file_upload_cond-InvalidUploadPath']);
})->with(['replace_batch_local', 'replace_batch_local_alternatives']);

it('reports unmatched local batch filenames before checking edit rights', function () use (&$fixtures, &$user): void {
    $folder = get_temp_dir(false, 'replacement' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($folder));
    $ref = $fixtures->resource(1, 0, file_extension: 'txt');
    $outside = $fixtures->resource(1, 1, file_extension: 'txt');
    $names = ["0{$ref}.txt", "{$outside}.txt", PHP_INT_MAX . '.txt', 'invalid.txt'];
    foreach ($names as $name) {
        expect(file_put_contents($folder . '/' . $name, 'replacement'))->toBe(11);
    }
    $job = job_queue_add('replace_batch_local', [
        'import_path' => $folder, 'batch_replace_col' => 0, 'batch_replace_min' => $ref,
        'batch_replace_max' => $ref, 'filename_field' => 0, 'no_exif' => 'yes',
    ], $user);
    expect($job)->toBeInt();
    LocalTestScript::run('pages/tools/offline_jobs.php', ['offline_job_queue' => true], ['--job=' . $job]);

    $inbox = [];
    expect((int) job_queue_get_job($job)['status'])->toBe(STATUS_ERROR)
        ->and(message_get($inbox, $user))->toBeTrue();
    foreach ($names as $name) {
        expect($inbox[0]['message'])->toContain("no ref matching filename: '{$name}'")
            ->and($folder . '/' . $name)->toBeFile();
    }
});

it('rechecks local batch replacement rights for each match when the job runs', function (
    string $match,
    string $permissions,
    bool $multiple,
    bool $type_override = false,
) use (
    &$fixtures,
    &$user,
): void {
    $folder = get_temp_dir(false, 'replacement' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($folder));
    $denied = $fixtures->resource(1, 1, file_extension: 'txt');
    $allowed = $multiple ? $fixtures->resource(2, 0, file_extension: 'txt') : null;
    $name = ($match === 'id' ? $denied : generateRandomTestID(12)) . '.txt';
    $source = $folder . '/' . $name;
    expect(file_put_contents($source, 'replacement'))->toBe(11);
    $paths = [];
    foreach (array_filter([$denied, $allowed]) as $ref) {
        $alt = -1;
        if ($match === 'alternative') {
            $alt = add_alternative_file($ref, $name, '', $name, 'txt', 8);
        } elseif ($match === 'metadata') {
            $errors = [];
            expect(update_field($ref, $GLOBALS['filename_field'], $name, $errors))->toBeTrue();
        }
        $paths[$ref] = get_resource_path($ref, true, '', true, 'txt', alternative: $alt);
        expect(file_put_contents($paths[$ref], 'original'))->toBe(8);
    }

    $type = $match === 'alternative' ? 'replace_batch_local_alternatives' : 'replace_batch_local';
    $job = job_queue_add($type, [
        'import_path' => $folder, 'batch_replace_col' => 0, 'batch_replace_min' => $denied,
        'batch_replace_max' => $allowed ?? $denied, 'no_exif' => 'yes',
        'filename_field' => $match === 'metadata' ? $GLOBALS['filename_field'] : 0,
    ], $user);
    expect($job)->toBeInt();
    $group = $fixtures->group('Batch editor ' . generateRandomTestID(12), $permissions);
    user_set_usergroup($user, $group);
    if ($type_override) {
        $previous = ps_value('SELECT config_options AS value FROM resource_type WHERE ref = ?', ['i', 1], '');
        $fixtures->onCleanup(static fn () => save_resource_type(1, ['config_options' => $previous]));
        $code = '$edit_only_own_contributions = true;';
        expect(save_resource_type(1, ['config_options' => '//SIG' . sign_code($code) . "\n" . $code]))->toBeTrue();
    }
    LocalTestScript::run('pages/tools/offline_jobs.php', [
        'offline_job_queue' => true, 'offline_job_delete_completed' => false,
        'replace_batch_existing' => true, 'replace_alt_batch_existing' => true,
    ], ['--job=' . $job]);

    $inbox = [];
    expect(message_get($inbox, $user))->toBeTrue()->and($inbox)->toHaveCount(1);
    expect(file_get_contents($paths[$denied]))->toBe('original')
        ->and((int) job_queue_get_job($job)['status'])->toBe(STATUS_ERROR)
        ->and($source)->toBeFile();
    if ($allowed !== null) {
        expect(file_get_contents($paths[$allowed]))->toBe('replacement');
    }
})->with([
    'resource ID' => ['id', 's,g,t,c,e0,f*', false],
    'metadata' => ['metadata', 's,g,t,c,e0,f*', false],
    'mixed metadata matches' => ['metadata', 's,g,t,c,e0,f*', true],
    'alternative' => ['alternative', 's,g,t,c,e0,f*', false],
    'mixed alternatives' => ['alternative', 's,g,t,c,e0,f*', true],
    'type-specific edit restriction' => ['metadata', 's,g,t,c,e0,e1,f*', true, true],
    'alternative management disabled' => ['alternative', 's,g,t,c,e1,A,f*', false],
    'batch permission revoked' => ['id', 's,g,t,e1,f*', false],
]);

it('creates missing previews above the configured size limit with the batch override', function () use (&$fixtures, &$user): void {
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Image previews require ImageMagick.');
    }
    $ref = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    expect(copy(testFixture('Images/simple_with_embedded_metadata.jpg'), $original))->toBeTrue();
    ps_query('UPDATE resource SET has_image = ?, no_file = 0, preview_attempts = 0 WHERE ref = ?', [
        'i', RESOURCE_PREVIEWS_NONE, 'i', $ref,
    ]);
    setTestConfiguration('$preview_generate_max_file_size = 0.001; $previews_allow_enlarge = true;');
    $fixtures->onCleanup(static fn () => setTestConfiguration(''));
    $sizes = ['thm', 'col', 'pre'];
    LocalTestScript::run('batch/create_previews.php');
    foreach ($sizes as $size) {
        expect(is_file(get_resource_path($ref, true, $size, false, 'jpg')))->toBeFalse($size);
    }
    LocalTestScript::run('batch/create_previews.php', arguments: ['-ignoremaxsize']);
    foreach ($sizes as $size) {
        expect(get_resource_path($ref, true, $size, false, 'jpg'))->toBeFile();
    }
});
