<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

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
