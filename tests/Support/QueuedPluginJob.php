<?php

declare(strict_types=1);

namespace Montala\ResourceSpace\Tests\Support;

use Symfony\Component\Process\Process;

/** Exercise a plugin's setup, queue, worker and log pages against disposable local fixtures. */
final class QueuedPluginJob
{
    private array $headers;
    private int $owner;

    /** Create a disposable administrator who configures the jobs and reads their logs. */
    public function __construct(private IntegrationFixtures $fixtures, private LocalTestServer $server)
    {
        $this->owner = $fixtures->user('pluginworker' . generateRandomTestID(12), 3);
        $this->headers = $server->signInFixtureUser($this->owner);
        $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'offline_job_queue' => true]);
    }

    /**
     * Submit the job and examine its live log while the worker waits to update the locked fixture.
     *
     * @param string $plugin Installed plugin directory.
     * @param string $type Handler and setup form name.
     * @param array $options Form selections.
     * @param array $settings Non-sensitive settings for the isolated worker.
     * @param string $line Resource-specific line expected before the write.
     * @param callable $lock Locks only the disposable record the handler will update.
     * @return string Completed log as downloaded by the administrator.
     */
    public function run(
        string $plugin,
        string $type,
        array $options,
        array $settings,
        string $line,
        callable $lock
    ): string {
        $path = "/plugins/{$plugin}/pages/offline_jobs/{$type}.php";
        $setup = $this->server->request("/plugins/{$plugin}/pages/setup.php", headers: $this->headers);
        expect($setup['body'])->toContain($path);
        $form = $this->server->request($path . '?plugin=1', headers: $this->headers);
        $fields = LocalTestServer::hiddenFields($form['body'], "//form[@id='{$type}_form']");
        expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $this->fixtures->onCleanup(function () use ($type): void {
            foreach (job_queue_get_jobs($type, -1, $this->owner) as $job) {
                clear_process_lock('job_' . $job['ref']);
                job_queue_delete($job['ref']);
            }
        });
        $saved = $this->server->request($path, array_replace($fields, $options, ['save' => 'yes']), $this->headers);
        $queue = job_queue_get_jobs($type, STATUS_ACTIVE, $this->owner);
        expect($saved['status'])->toBe(302)->and($queue)->toHaveCount(1);
        $ref = (int) $queue[0]['ref'];
        $details_url = '/pages/job_details.php?job=' . $ref;
        expect(db_begin_transaction('plugin_log_fixture', true))->toBeTrue();
        try {
            $lock();
            LocalTestScript::run('pages/tools/offline_jobs.php', $settings + [
                'offline_job_queue' => true, 'offline_job_delete_completed' => false,
            ], ['--job=' . $ref], function (Process $worker) use ($ref, $details_url, $line): void {
                try {
                    $deadline = microtime(true) + 10;
                    do {
                        $response = $this->server->request(
                            '/pages/ajax/job_log_file.php?type=stream&lines=200&job=' . $ref,
                            headers: $this->headers
                        );
                        $stream = json_decode($response['body'], true);
                        $text = implode("\n", array_column($stream['lines'] ?? [], 'text'));
                        if (str_contains($text, $line)) {
                            break;
                        }
                        usleep(50000);
                    } while ($worker->isRunning() && microtime(true) < $deadline);
                    // Capture the live UI first. Release the fixture write before asserting so that a failed
                    // assertion cannot terminate the worker with its plugin's process lock still held.
                    $details = $this->server->request($details_url, headers: $this->headers);
                } finally {
                    db_end_transaction('plugin_log_fixture', true);
                    $worker->wait();
                }
                expect($response['status'])->toBe(200)->and($text)->toContain($line)->and($stream['done'])->toBeFalse();
                expect($details['body'])->toContain('id="StreamLogSectionHead"');
            });
        } finally {
            if (isset($GLOBALS['sql_transaction_in_progress'])) {
                db_rollback_transaction('plugin_log_fixture', true);
            }
        }
        expect((int) job_queue_get_job($ref)['status'])->toBe(STATUS_COMPLETE);
        $download = '/pages/job_log_download.php?job=' . $ref;
        $details = $this->server->request($details_url, headers: $this->headers);
        expect($details['body'])->toContain($download)->not->toContain('id="StreamLogSectionHead"');
        $log = $this->server->request($download, headers: $this->headers);
        expect($log['status'])->toBe(200)->and($log['headers']['content-disposition'])->toContain('attachment', '.log')
            ->and($log['body'])->toContain($line, "Ending {$type} job", 'Finished job #' . $ref);
        return $log['body'];
    }
}
