<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

beforeEach(function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $this->fixtures = new IntegrationFixtures(['offline_job_in_progress']);
    require_once RESOURCESPACE_BASE_PATH . '/include/log_export_functions.php';
});

afterEach(function (): void {
    setTestConfiguration('');
    $this->fixtures->cleanUp();
});

it('downloads CSV from the three log screens and delivers a queued export to its owner', function (): void {
    $user = (int) $GLOBALS['userref'];
    $resource = $this->fixtures->resource(1, 0);
    $collection = $this->fixtures->collection($user, 'Export ' . generateRandomTestID(12));
    $marker = 'Download ' . generateRandomTestID(12);
    resource_log($resource, LOG_CODE_DOWNLOADED, 0, $marker);
    collection_log($collection, LOG_CODE_COLLECTION_ADDED_RESOURCE, $resource, '');
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $selector = 'form[action$="/log_export.php"]';
    $submit = <<<'JS'
        async () => {
            const form = document.querySelector('form[action$="/log_export.php"]');
            const response = await fetch(form.action, {method: 'POST', body: new FormData(form)});
            return [response.status, response.headers.get('Content-Disposition'), await response.text()];
        }
        JS;
    $screens = [
        '/pages/log.php?ref=' . $resource . '&filter_by_type=d&modal=true' => $marker,
        '/pages/collection_log.php?ref=' . $collection => $GLOBALS['lang']['collectionlog-a'],
        '/pages/admin/admin_system_log.php?table=resource&table_reference=' . $resource => $marker,
    ];
    foreach ($screens as $path => $expected) {
        $browser->openAndWaitFor($this->browserUrl($path), $selector);
        $page->assertSee('Download CSV')->assertPresent($selector . ' .icon-download');
        $page->assertValue('.log-filter-fields [name=from]', date('Y-m-d', strtotime('-30 days')))
            ->assertValue('.log-filter-fields [name=to]', date('Y-m-d'));
        expect($page->script("document.querySelectorAll('input[type=date]').length"))->toBe(2);
        [$status, $attachment, $body] = $page->script($submit);
        expect($status)->toBe(200)->and($attachment)->toContain('attachment')->and($body)->toContain($expected);
    }

    $layout = $page->script(<<<'JS'
        () => {
            const bar = document.querySelector('.log-filter-bar');
            const date = bar.querySelector('input[type=date]').getBoundingClientRect();
            const search = bar.querySelector('[name=log_search]').getBoundingClientRect();
            const button = bar.querySelector('.log-download-button').getBoundingClientRect();
            return [
                Math.abs(search.height - date.height) <= 1,
                Math.abs(button.top - date.top) <= 2,
                Math.abs(bar.getBoundingClientRect().right - button.right) <= 2
            ];
        }
        JS);
    expect($layout)->toBe([true, true, true]);
    $page->fill('.log-filter-fields [name=from]', '2000-01-01');
    $page->fill('.log-filter-fields [name=to]', '2000-01-02');
    $browser->click('.log-filter-fields button')->waitForAjax();
    $page->assertValue($selector . ' [name=to]', '2000-01-02');
    [$status, $attachment, $body] = $page->script($submit);
    expect($status)->toBe(200)->and($attachment)->toBeNull()->and($body)->toContain($GLOBALS['lang']['nodata']);
    $browser->openAndWaitFor($this->browserUrl($path), $selector);

    setTestConfiguration('$log_export_offline_limit = 0; $offline_job_queue = true;');
    [$status, $attachment, $body] = $page->script($submit);
    expect($status)->toBe(200)->and($attachment)->toBeNull();
    $jobs = job_queue_get_jobs('log_export', STATUS_ACTIVE, $user);
    $job = end($jobs);
    expect($job)->toBeArray()->and($body)->toContain((string) $job['ref']);
    $jobref = (int) $job['ref'];
    $path = log_export_path($jobref);
    $this->fixtures->onCleanup(static function () use ($jobref, $path): void {
        foreach (job_queue_get_jobs('delete_file', STATUS_ACTIVE) as $cleanup) {
            if ((json_decode($cleanup['job_data'], true)['file'] ?? '') === $path) {
                job_queue_delete($cleanup['ref']);
            }
        }
        if (is_file($path)) {
            unlink($path);
        }
        job_queue_delete($jobref);
    });
    job_queue_run_job($job, false);
    expect((int) job_queue_get_job($jobref)['status'])->toBe((int) STATUS_COMPLETE);
    $download = encode_js_value($this->browserUrl('/pages/log_export.php?job=' . $jobref));
    $csv = $page->script("async () => (await fetch({$download})).text()");
    expect($csv)->toContain($marker)->not->toContain('<html');
    chmod($path, 0000);
    clearstatcache(true, $path);
    if (!is_readable($path)) {
        $response = $page->script(<<<JS
            async () => {
                const result = await fetch({$download});
                return [result.status, await result.text()];
            }
            JS);
        expect($response[0])->toBe(503)
            ->and($response[1])->toContain('the web server cannot read it');
    }
});
