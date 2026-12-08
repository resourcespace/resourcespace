<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\Support\QueuedPluginJob;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('queues the configured processing job from plugin setup', function (
    string $plugin,
    string $job,
    array $options
) use (&$fixtures): void {
    $fixtures->plugin($plugin);
    $user = $fixtures->user('jobform' . generateRandomTestID(12), 3);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'offline_job_queue' => true]);
    $headers = $server->signInFixtureUser($user);
    $setup = $server->request("/plugins/{$plugin}/pages/setup.php", headers: $headers);
    $path = "/plugins/{$plugin}/pages/offline_jobs/{$job}.php";
    expect($setup['status'])->toBe(200)->and($setup['body'])->toContain($path);
    $form = $server->request($path . '?job_user=0&plugin=1', headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], "//form[@id='{$job}_form']");
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $fixtures->onCleanup(static function () use ($job, $user): void {
        foreach (job_queue_get_jobs($job, -1, $user) as $row) {
            job_queue_delete($row['ref']);
        }
    });
    $response = $server->request($path, $fields + ['save' => 'yes'] + $options, $headers);
    expect($response['status'])->toBe(302)
        ->and(parse_url($response['headers']['location'], PHP_URL_PATH))->toEndWith('/pages/manage_jobs.php');
    $queued = job_queue_get_jobs($job, STATUS_ACTIVE, $user);
    expect($queued)->toHaveCount(1)
        ->and(json_decode($queued[0]['job_data'], true, flags: JSON_THROW_ON_ERROR))->toBe($options);
})->with([
    'CLIP vectors' => ['clip', 'generate_vectors', ['limit' => 27]],
    'Vision collection range' => ['google_vision', 'process_gv_existing', ['collection_refs' => '1-3']],
    'face detection' => ['faces', 'faces_detect', []],
    'face tagging collection range' => ['faces', 'faces_tag', ['collection_refs' => '2-4']],
    'Whisper transcription' => ['whisper', 'process_whisper', []],
]);

it('refreshes a stale CLIP vector through its configured job and streams progress', function () use (&$fixtures): void {
    $fixtures->plugin('clip');
    CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/clip/dbstruct');
    $type = create_resource_type('CLIP worker ' . generateRandomTestID(12));
    $fixtures->onCleanup(static function () use ($type): void {
        ps_query('DELETE FROM resource_type WHERE ref = ?', ['i', $type]);
        clear_query_cache('schema');
    });
    $ref = $fixtures->resource($type, 0, file_extension: 'jpg');
    $path = get_resource_path($ref, true, 'pre', true, 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), $path))->toBeTrue();
    $checksum = md5_file($path);
    ps_query('UPDATE resource SET has_image = 1, file_checksum = ? WHERE ref = ?', ['s', $checksum, 'i', $ref]);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM resource_clip_vector WHERE resource = ?', ['i', $ref]));
    ps_query('INSERT INTO resource_clip_vector (resource, vector_blob, checksum, is_text) VALUES (?, ?, ?, 0)', [
        'i', $ref, 's', 'previous vector', 's', md5('previous'),
    ]);
    $vector = array_fill(0, 512, 0.125);
    $directory = get_temp_dir(false, 'clip-worker-' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => rcRmdir($directory));
    file_put_contents($directory . '/vector', json_encode($vector, JSON_THROW_ON_ERROR));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $jobs = new QueuedPluginJob($fixtures, $server);
    $settings = [
        'clip_resource_types' => [$type],
        'clip_service_url' => $server->url . substr($directory, strlen(RESOURCESPACE_BASE_PATH)),
    ];
    $log = $jobs->run(
        'clip',
        'generate_vectors',
        ['limit' => 1],
        $settings,
        'Generating vector for resource #' . $ref,
        static fn () => ps_query('SELECT ref FROM resource_clip_vector WHERE resource = ? FOR UPDATE', ['i', $ref])
    );
    $stored = ps_query(
        'SELECT vector_blob, checksum FROM resource_clip_vector WHERE resource = ? AND is_text = 0',
        ['i', $ref]
    );
    expect($log)->toContain('....completed', '[PROGRESS] 100%')->not->toContain('[ERROR]')
        ->and($stored)->toHaveCount(1)->and($stored[0]['vector_blob'])->toBe(pack('f*', ...$vector))
        ->and($stored[0]['checksum'])->toBe($checksum);
});
