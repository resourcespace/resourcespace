<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
$jobs = [];
afterEach(function () use (&$jobs, &$fixtures): void {
    foreach ($jobs as $ref) {
        job_queue_delete($ref);
    }
    $jobs = [];
    $fixtures?->cleanUp();
    $fixtures = null;
});

it('deduplicates jobs and filters them by priority, due date and status', function () use (&$jobs): void {
    $type = 'test_queue_' . generateRandomTestID(12);
    $past = date('Y-m-d H:i:s', time() - 3600);
    $future = date('Y-m-d H:i:s', time() + 86400);
    $first = job_queue_add($type, ['path' => '/fixture/one'], '', $past, '', '', '', 20);
    expect($first)->toBeNumeric();
    $jobs[] = $first;
    expect(job_queue_add($type, ['path' => '/fixture/one']))->not->toBeNumeric()
        ->and(job_queue_get_jobs($type))->toHaveCount(1);

    $second = job_queue_add($type, ['path' => '/fixture/two'], '', $future, '', '', '', 5);
    expect($second)->toBeNumeric();
    $jobs[] = $second;
    expect(array_column(job_queue_get_jobs($type), 'ref'))->toEqual([$second, $first]);
    $due = job_queue_get_jobs($type, -1, '', '', 'priority', 'asc', '', false, 0, true);
    expect(array_column($due, 'ref'))->toEqual([$first]);

    job_queue_update($second, ['updated' => 'café'], STATUS_COMPLETE, $past, 30);
    $row = job_queue_get_job($second);
    expect(json_decode($row['job_data'], true))->toBe(['updated' => 'café'])
        ->and($row['status'])->toEqual(STATUS_COMPLETE)
        ->and($row['start_date'])->toBe($past)
        ->and($row['priority'])->toEqual(30)
        ->and(array_column(job_queue_get_jobs($type, STATUS_ACTIVE), 'ref'))->toEqual([$first]);

    job_queue_delete($first);
    expect(job_queue_get_job($first))->toBe([])
        ->and(job_queue_get_jobs($type))->toHaveCount(1);
});

it('filters the rendered job list independently by owner, type and status', function () use (&$jobs, &$fixtures): void {
    $fixtures = new IntegrationFixtures();
    $id = generateRandomTestID(12);
    $admin = $fixtures->user('jobs_admin_' . $id, 3);
    $member = $fixtures->user('jobs_member_' . $id, 2);
    $type = 'first_' . $id;
    $other_type = 'second_' . $id;
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'offline_job_queue' => true, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($admin);

    $fixtures_to_queue = [
        [$admin, $type, STATUS_ACTIVE], [$member, $type, STATUS_ACTIVE],
        [$admin, $other_type, STATUS_ACTIVE], [$admin, $type, STATUS_COMPLETE],
    ];
    foreach ($fixtures_to_queue as [$owner, $kind, $state]) {
        $job = job_queue_add($kind, ['owner' => $owner, 'status' => $state], $owner);
        expect($job)->toBeNumeric();
        $jobs[] = (int) $job;
        if ($state !== STATUS_ACTIVE) {
            job_queue_update($job, [], $state);
        }
    }

    $filters = [
        [$admin, $type, STATUS_ACTIVE, [0]], [$member, $type, STATUS_ACTIVE, [1]],
        [$admin, $other_type, STATUS_ACTIVE, [2]], [$admin, $type, STATUS_COMPLETE, [3]],
        [0, $type, STATUS_ACTIVE, [0, 1]],
    ];
    foreach ($filters as [$owner, $kind, $state, $expected]) {
        $query = http_build_query(['job_user' => $owner, 'job_type' => $kind, 'job_status' => $state]);
        $response = $server->request('/pages/manage_jobs.php?' . $query, headers: $headers);
        expect($response['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        foreach ($jobs as $index => $job) {
            $url = $server->url . '/pages/job_details.php?job=' . $job;
            expect($xpath->evaluate('boolean(//a[@href="' . $url . '"])'))->toBe(in_array($index, $expected, true));
        }
    }
});
