<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$job_refs = [];
afterEach(function () use (&$job_refs): void {
    setTestConfiguration('');
    foreach ($job_refs as $ref) {
        job_queue_delete($ref);
    }
    $job_refs = [];
});

it('opens My Jobs with failed jobs first and a red failure pill', function () use (&$job_refs): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    setTestConfiguration('$offline_job_queue = true;');
    $suffix = generateRandomTestID(12);
    foreach ([STATUS_ACTIVE => 'active', STATUS_ERROR => 'failed', STATUS_COMPLETE => 'complete'] as $status => $name) {
        $ref = job_queue_add($name . $suffix, [], $GLOBALS['userref']);
        expect($ref)->toBeNumeric();
        $job_refs[] = $ref;
        job_queue_update($ref, [], $status);
    }

    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor($this->browserUrl('/pages/user/user_home.php'), '#user_jobs_link');
    $browser->click('#user_jobs_link')->waitForAjax();
    $page->assertValue('#job_status', (string) JOB_FILTER_ACTIVE_AND_FAILED);
    $state = $page->script(<<<'JS'
        () => {
            const rows = [...document.querySelectorAll('.JobTable tr')];
            const pill = document.querySelector('.JobTable .job-error-pill');
            const reference = document.createElement('span');
            reference.style.backgroundColor = 'var(--colour-feedback-error-default)';
            document.body.append(reference);
            const red = pill && getComputedStyle(pill).backgroundColor === getComputedStyle(reference).backgroundColor;
            reference.remove();
            return [rows.map(row => row.textContent), red, pill?.closest('tr').textContent];
        }
        JS);
    $rows = implode("\n", $state[0]);
    expect($rows)->toContain('failed' . $suffix, 'active' . $suffix)->not->toContain('complete' . $suffix)
        ->and(strpos($rows, 'failed' . $suffix))->toBeLessThan(strpos($rows, 'active' . $suffix))
        ->and($state[1])->toBeTrue()->and($state[2])->toContain('failed' . $suffix);

    $page->select('#job_status', (string) STATUS_ACTIVE);
    $browser->click('#filter')->waitForAjax();
    $page->assertSee('active' . $suffix)
        ->assertDontSee('failed' . $suffix)
        ->assertNotPresent('.JobTable .job-error-pill');
});
