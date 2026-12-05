<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

beforeEach(function (): void {
    $this->fixtures = new IntegrationFixtures(['use_error_exception']);
    $GLOBALS['use_error_exception'] = true;
    $this->id = generateRandomTestID(12);
    $this->group = $this->fixtures->group('Analytics ' . $this->id, 't,s,g');
    $this->user = $this->fixtures->user('analyst' . $this->id, $this->group);
    $this->server = new LocalTestServer();
    $this->fixtures->onCleanup($this->server->close(...));
    $this->server->configure(['baseurl' => $this->server->url, 'session_autologout' => false]);
    $this->headers = $this->server->signInFixtureUser($this->user);
});
afterEach(function (): void {
    $this->fixtures->cleanUp();
});

it('totals analytics by activity, group, resource type, collection and date range', function (): void {
    $other = $this->fixtures->group('Other group ' . $this->id, 's,g');
    $member = $this->fixtures->resource(1, 0);
    $other_type = $this->fixtures->resource(2, 0);
    $nonmember = $this->fixtures->resource(1, 0);
    $collection = $this->fixtures->collection($GLOBALS['userref'], 'Report selection ' . $this->id);
    foreach ([$member, $other_type] as $resource) {
        expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    }
    $this->fixtures->onCleanup(fn () => ps_query(
        'DELETE FROM daily_stat WHERE usergroup IN (?, ?)',
        ['i', $this->group, 'i', $other]
    ));
    $activities = [
        [$this->group, $member, 'Resource view', 4, 3], [$this->group, $member, 'Resource view', 5, 7],
        [$this->group, $member, 'Resource view', 2, 11], [$this->group, $member, 'Resource download', 4, 13],
        [$other, $member, 'Resource view', 4, 17], [$this->group, $other_type, 'Resource view', 4, 19],
        [$this->group, $nonmember, 'Resource view', 4, 23],
    ];
    foreach ($activities as [$group, $ref, $activity, $day, $count]) {
        ps_query('INSERT INTO daily_stat (year, month, day, usergroup, activity_type, object_ref, count, `external`)
                  VALUES (2020, 3, ?, ?, ?, ?, ?, 0)', [
                      'i', $day, 'i', $group, 's', $activity, 'i', $ref, 'i', $count,
                  ]);
    }
    ps_query(
        "INSERT INTO daily_stat (year, month, day, usergroup, activity_type, object_ref, count, `external`)
         VALUES (2020, 3, 4, ?, 'Resource view', ?, 31, 1)",
        ['i', $this->group, 'i', $member]
    );
    $filters = [
        'from-y' => 2020, 'from-m' => 3, 'from-d' => 4, 'to-y' => 2020, 'to-m' => 3, 'to-d' => 5,
        'period' => -1, 'groups' => $this->group, 'activity_type' => 'Resource view', 'collection' => $collection,
        'resource_type' => 1, 'type' => 'summary', 'from_dash' => 1,
    ];
    $cases = [
        [[], 10], [['from-d' => 2], 21], [['activity_type' => 'Resource download'], 13],
        [['groups' => $other], 17], [['resource_type' => 2], 19], [['collection' => ''], 33], [['external' => 1], 41],
    ];
    foreach ($cases as [$changes, $total]) {
        $path = generateURL('/pages/team/ajax/graph.php', $filters, $changes);
        $response = $this->server->request($path, headers: $this->headers);
        $result = json_decode($response['body'], true);
        expect($response['status'])->toBe(200)
            ->and($result)->toBeArray()
            ->and((int) $result['total'])->toBe($total);
    }
    unset($filters['from_dash']);
    $ordinary = $this->server->request(generateURL('/pages/team/ajax/graph.php', $filters), headers: $this->headers);
    $document = new DOMDocument();
    $document->loadHTML($ordinary['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $metrics = (new DOMXPath($document))->query('//table[@class="ReportSummary"]//span[@class="ReportMetric"]');
    expect(array_map(static fn (DOMElement $metric): string => trim($metric->textContent), iterator_to_array($metrics)))
        ->toBe(['10', '5.0']);
});

it('saves graph selections, finds the renamed report and deletes it through the analytics manager', function (): void {
    $group = $this->group;
    $this->fixtures->onCleanup(fn () => ps_query('DELETE FROM daily_stat WHERE usergroup = ?', ['i', $group]));
    ps_query("INSERT INTO daily_stat (year, month, day, usergroup, activity_type, object_ref, count, `external`)
              VALUES (2020, 3, 4, ?, 'User session', 0, 2, 0)", ['i', $group]);
    $edit = '/pages/team/team_analytics_edit.php';
    $list = '/pages/team/team_analytics.php';
    $first = 'Monthly activity ' . $this->id;
    $second = 'Annual sessions ' . $this->id;
    $this->fixtures->onCleanup(fn () => ps_query('DELETE FROM user_report WHERE user = ?', ['i', $this->user]));
    $page = $this->server->request($edit, headers: $this->headers);
    foreach ([[$first, ['pie', 'line']], [$second, ['piegroup', 'summary']]] as [$name, $types]) {
        $hidden = LocalTestServer::hiddenFields($page['body'], '//form[@id="mainform"]');
        $page = $this->server->request($edit, array_replace($hidden, [
            'name' => $name, 'activity_type' => 'User session', 'graph_types' => $types, 'save' => 'save report',
        ]), $this->headers);
        expect($page['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        foreach (['pie', 'line', 'piegroup', 'summary'] as $type) {
            $elements = $xpath->query('//div[starts-with(@id,"' . $type . '")]');
            $ids = array_map(static fn (DOMElement $e): string => $e->getAttribute('id'), iterator_to_array($elements));
            expect(count(preg_grep('/^' . $type . '[0-9]+$/D', $ids)))->toBe((int) in_array($type, $types, true));
        }
    }
    $ref = (int) $xpath->evaluate('string(//form[@id="mainform"]//input[@name="ref"]/@value)');
    expect($ref)->toBeGreaterThan(0);
    $match = $this->server->request(generateURL($list, ['findtext' => $second]), headers: $this->headers);
    expect($match['body'])->toContain('team_analytics_edit.php?ref=' . $ref);
    $miss = $this->server->request(generateURL($list, ['findtext' => $first]), headers: $this->headers);
    expect($miss['body'])->not->toContain('team_analytics_edit.php?ref=' . $ref);
    $delete = LocalTestServer::hiddenFields($match['body'], '//form[@id="reportsform"]');
    $deleted = $this->server->request($list, array_replace($delete, ['delete' => $ref]), $this->headers);
    expect($deleted['body'])->not->toContain('team_analytics_edit.php?ref=' . $ref)
        ->and(ps_value('SELECT ref AS value FROM user_report WHERE ref = ?', ['i', $ref], 0))->toBe(0);
});

it('runs each provisioned standard report, including reports scoped to search results', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/reporting_functions.php';
    $resource = $this->fixtures->resource(1, 0);
    $unselected = $this->fixtures->resource(1, 0);
    resource_log($unselected, LOG_CODE_DOWNLOADED, '', 'Outside the search');
    $log = resource_log($resource, LOG_CODE_DOWNLOADED, '', 'Fixture download');
    $logged = ps_value('SELECT DATE(date) AS value FROM resource_log WHERE ref = ?', ['i', $log], '');
    expect($logged)->toMatch('/^\d{4}-\d{2}-\d{2}$/');
    [$year, $month, $day] = explode('-', $logged);
    $controls = [
        'search' => '!list' . $resource, 'restypes' => '1', 'order_by' => 'resourceid',
        'archive' => '0', 'sort' => 'ASC', 'recentdaylimit' => '',
    ];
    $definitions = file(RESOURCESPACE_BASE_PATH . '/dbstruct/data_report.txt', FILE_IGNORE_NEW_LINES);
    $reports = [];
    foreach ($definitions as $line) {
        if (preg_match('/^(\d+),"/', $line, $matched)) {
            $reports[] = (int) $matched[1];
        }
    }
    expect($reports)->not->toBeEmpty();
    foreach ($reports as $ref) {
        $rows = do_report($ref, $year, $month, $day, $year, $month, $day, false, false, false, $controls, true);
        expect($rows)->toBeArray('Report ' . $ref);
        if (in_array($ref, [3, 7, 11, 14, 22, 23, 24], true)) {
            $ids = array_map(static fn (array $row): int => (int) ($row['Resource ID'] ?? $row['Resource_ID']), $rows);
            expect($ids)->toContain($resource);
            if (in_array($ref, [22, 23, 24], true)) {
                expect($ids)->not->toContain($unselected);
            } else {
                expect($ids)->toContain($unselected);
            }
        } elseif ($ref === 16) {
            expect((int) $rows[0]['Total resources'])->toBeGreaterThan(0);
        }
    }
});
