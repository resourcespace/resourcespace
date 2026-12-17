<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/dash_functions.php';

beforeEach(function (): void {
    $this->fixtures = new IntegrationFixtures(['use_error_exception', 'disable_daily_stat']);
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
    $viewer = $this->fixtures->user('graphviewer' . $this->id, $other);
    $headers = $this->server->signInFixtureUser($viewer);
    $url = generateURL('pages/ajax/dash_tile.php', [
        'tltype' => 'conf', 'tlstyle' => 'analytics', 'data' => generateURL('pages/team/ajax/graph.php', $filters),
    ]);
    $tile = create_dash_tile($url, '', 'Analytics ' . $this->id, 0, true, 20, false);
    $text_url = 'pages/ajax/dash_tile.php?tltype=ftxt';
    $ordinary_tile = create_dash_tile($text_url, '', 'Text ' . $this->id, 0, true, 30, false);
    foreach ([$tile, $ordinary_tile] as $ref) {
        $this->fixtures->onCleanup(static fn () => delete_dash_tile($ref, true, true));
    }
    $path = generateURL('/pages/team/ajax/graph.php', ['groups' => $other, 'type' => 'pie'] + $filters);
    foreach ([$path, $path . '&tile=' . $ordinary_tile] as $denied) {
        expect($this->server->request($denied, headers: $headers)['status'])->toBe(403);
    }
    $response = $this->server->request($path . '&tile=' . $tile, headers: $headers);
    expect($response['status'])->toBe(200)
        ->and((int) json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR)['total'])->toBe(10);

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
    $print_link = $xpath->evaluate('string(//a[contains(@href,"print=true")]/@href)');
    expect($print_link)->toBe('team_analytics_edit.php?ref=' . $ref . '&print=true');
    $print = $this->server->request(dirname($edit) . '/' . $print_link, headers: $this->headers);
    expect($print['status'])->toBe(200);
    $document->loadHTML($print['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $printed = new DOMXPath($document);
    expect($printed->evaluate('string(//body/@onload)'))->toContain('window.print()')
        ->and($printed->evaluate('string(//*[@id="ReportForm"]/@style)'))->toContain('display:none')
        ->and($printed->evaluate('count(//div[starts-with(@id,"piegroup")])'))->toBeGreaterThan(0.0)
        ->and($printed->evaluate('count(//div[starts-with(@id,"summary")])'))->toBeGreaterThan(0.0)
        ->and($printed->evaluate('count(//div[starts-with(@id,"line")])'))->toBe(0.0);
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
    $untouched = $this->fixtures->resource(1, 0);
    resource_log($unselected, LOG_CODE_DOWNLOADED, '', 'Outside the search');
    $log = resource_log($resource, LOG_CODE_DOWNLOADED, '', 'Fixture download');
    $logged = ps_value('SELECT DATE(date) AS value FROM resource_log WHERE ref = ?', ['i', $log], '');
    expect($logged)->toMatch('/^\d{4}-\d{2}-\d{2}$/');
    [$year, $month, $day] = explode('-', $logged);
    $collection = $this->fixtures->collection($GLOBALS['userref'], 'Report assets ' . $this->id);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $expire = $this->fixtures->field('Report expiry ' . $this->id, 1, FIELD_TYPE_EXPIRY_DATE);
    $errors = [];
    expect(update_field($resource, $expire, $logged, $errors))->toBeTrue();
    $token = 'reportterm' . $this->id;
    $keyword = resolve_keyword($token, true, false, false);
    $comment = 'Reviewed ' . $this->id;
    $request_reason = 'Publication ' . $this->id;
    $subject = 'Report correspondence ' . $this->id;
    $no_results = 'unmatched' . $this->id;
    $group = $this->group;
    $staff_name = 'analyst' . $this->id;
    $this->fixtures->onCleanup(static function () use ($keyword, $group, $subject, $no_results, $resource, $request_reason): void {
        ps_query('DELETE FROM daily_stat WHERE usergroup = ?', ['i', $group]);
        clear_query_cache('daily_stat');
        ps_query('DELETE FROM keyword WHERE ref = ?', ['i', $keyword]);
        clear_query_cache('keyword');
        ps_query('DELETE FROM mail_log WHERE subject = ?', ['s', $subject]);
        ps_query('DELETE FROM search_log WHERE search_string = ?', ['s', $no_results]);
        ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $resource]);
        ps_query('DELETE FROM request WHERE comments = ?', ['s', $request_reason]);
    });
    $admin = get_user($GLOBALS['userref']);
    setup_user(get_user($this->user));
    try {
        $GLOBALS['disable_daily_stat'] = false;
        daily_stat('Keyword usage', $keyword, 3);
        daily_stat('Resource view', $resource, 5);
        daily_stat('Resource download', $resource);
        daily_stat('Resource download', $unselected);
        daily_stat('E-mailed resource', $resource, 2);
        resource_log($resource, LOG_CODE_DOWNLOADED, '', 'Group total');
        log_mail('reader@example.invalid', $subject, 'editor@example.invalid');
        log_search_event($no_results, [1], [0], 0);
    } finally {
        setup_user($admin);
    }
    ps_query('INSERT INTO comment (resource_ref, user_ref, body, created) VALUES (?, ?, ?, NOW())', [
        'i', $resource, 'i', $this->user, 's', $comment,
    ]);
    ps_query('INSERT INTO request (user, collection, comments, created, status, request_mode) VALUES (?, ?, ?, NOW(), 0, 1)', [
        'i', $this->user, 'i', $collection, 's', $request_reason,
    ]);
    ps_query("UPDATE resource SET integrity_fail = 0, no_file = 0, last_verified = '9999-12-31 23:59:59' WHERE ref = ?", [
        'i', $resource,
    ]);
    $samples = [
        2 => ['Keyword', $token, 'Searches', '3'],
        4 => ['Resource ID', $resource, 'Views', '5'],
        5 => ['Resource ID', $resource, 'Sent', '2'],
        6 => ['Resource', $resource, 'Collection Add Count', '1'],
        10 => ['Group Name', 'Analytics ' . $this->id, 'Resource Downloads', '1'],
        12 => ['Username', $staff_name, 'Group name', 'Analytics ' . $this->id],
        13 => ['Resource ID', $resource, 'Expires', $logged],
        17 => ['subject', $subject, 'TO', 'reader@example.invalid'],
        18 => ['Resource ID', $resource, 'Comment', $comment],
        19 => ['State', 'Newest', 'Resource', $resource],
        20 => ['Comments', $request_reason, 'Outcome', 'Pending'],
        21 => ['search_string', $no_results, 'result_count', '0'],
    ];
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
        } elseif (isset($samples[$ref])) {
            [$key, $value, $column, $expected] = $samples[$ref];
            $matches = array_values(array_filter($rows, static fn (array $row): bool => (string) $row[$key] === (string) $value));
            expect($matches)->toHaveCount(1, 'Sample in report ' . $ref);
            if ($ref === 13) {
                expect((string) $matches[0][$column])->toStartWith($expected);
            } else {
                expect((string) $matches[0][$column])->toBe((string) $expected, 'Sample value in report ' . $ref);
            }
        } elseif (in_array($ref, [8, 9], true)) {
            $ids = array_map('intval', array_column($rows, 'Resource ID'));
            expect($ids)->toContain($untouched)->not->toContain($resource);
        } elseif ($ref === 16) {
            expect((int) $rows[0]['Total resources'])->toBeGreaterThan(0);
        }
    }
});

it('includes the whole selected edit reporting period and preserves customised SQL on upgrade', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/reporting_functions.php';
    $file = fopen(RESOURCESPACE_BASE_PATH . '/dbstruct/data_report.txt', 'r');
    $shipped = fgetcsv($file, 5000, escape: '\\');
    fclose($file);
    expect($shipped[0])->toBe('1');
    $previous = str_replace(
        ["and date >= DATE('[from-y]-[from-m]-[from-d]')", "and date < DATE_ADD(DATE('[to-y]-[to-m]-[to-d]'), INTERVAL 1 DAY)"],
        ["and date > DATE('[from-y]-[from-m]-[from-d]')", "and date > DATE('[to-y]-[to-m]-[to-d]')"],
        $shipped[2],
        $replaced
    );
    expect($replaced)->toBe(2);
    $upgrade = RESOURCESPACE_BASE_PATH . '/upgrade/scripts/037_correct_edit_values_report_period.php';
    $resource = $this->fixtures->resource(1, 0);
    $values = [];
    foreach (['2024-02-28 23:59:59', '2024-02-29 00:00:00', '2024-03-01 23:59:59', '2024-03-02 00:00:00'] as $i => $date) {
        $values[] = 'edited' . $this->id . $i;
        $log = resource_log($resource, LOG_CODE_EDITED, $GLOBALS['view_title_field'], '', 'former', $values[$i]);
        expect($log)->toBeInt();
        ps_query('UPDATE resource_log SET date = ? WHERE ref = ?', ['s', $date, 'i', $log]);
    }

    $txn = 'stock_edit_report_upgrade';
    expect(db_begin_transaction($txn, true))->toBeTrue();
    try {
        ps_query('UPDATE report SET query = ? WHERE ref = 1', ['s', $previous]);
        require $upgrade;
        $read = static fn (): string => ps_value('SELECT query AS value FROM report WHERE ref = 1', [], '');
        expect($read())->toBe($shipped[2]);
        require $upgrade;
        expect($read())->toBe($shipped[2]);
        $rows = do_report(1, '2024', '02', '29', '2024', '03', '01', false, false, false, [], true);
        $reported = array_map('trim', array_column($rows, 'Value'));
        expect($reported)->toContain($values[1], $values[2])->not->toContain($values[0])->not->toContain($values[3]);

        $site_report = $previous . "\n# Site-specific selection";
        ps_query('UPDATE report SET query = ? WHERE ref = 1', ['s', $site_report]);
        require $upgrade;
        expect($read())->toBe($site_report);
    } finally {
        db_rollback_transaction($txn, true);
    }
});

it('runs each shipped search report from the results action and preserves its resource scope', function (): void {
    $match = $this->fixtures->resource(1, 0);
    $outside = $this->fixtures->resource(1, 0);
    $matched_title = 'Included ' . $this->id;
    $outside_title = 'Outside ' . $this->id;
    expect(update_field($match, $GLOBALS['view_title_field'], $matched_title))->toBeTrue()
        ->and(update_field($outside, $GLOBALS['view_title_field'], $outside_title))->toBeTrue();
    resource_log($match, LOG_CODE_DOWNLOADED, '', 'Search report');
    resource_log($match, LOG_CODE_DOWNLOADED, '', 'Second search report download');
    resource_log($outside, LOG_CODE_DOWNLOADED, '', 'Outside the search');

    $result = $this->server->request('/pages/search.php?search=!list' . $match, headers: $this->headers);
    expect($result['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($result['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $action = parse_url($xpath->evaluate('string(//option[@value="run_report_on_search_results"]/@data-url)'));
    expect($action['path'])->toBe('/pages/team/team_report.php');
    $form = $this->server->request($action['path'] . '?' . $action['query'], headers: $this->headers);
    expect($form['status'])->toBe(200);
    $document->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $available = $xpath->query('//select[@id="report"]/option[@value!=""]');
    $ids = array_map(static fn (DOMElement $option): int => (int) $option->getAttribute('value'), iterator_to_array($available));
    expect($ids)->toEqualCanonicalizing([22, 23, 24]);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[.//select[@id="report"]]');
    foreach ([22 => 2, 23 => 1, 24 => 1] as $report => $row_count) {
        $report_page = $this->server->request($action['path'], $fields + ['report' => $report, 'period' => 7], $this->headers);
        expect($report_page['status'])->toBe(200);
        $document->loadHTML($report_page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $rows = '//table[contains(@class,"InfoTable")]/tr[td[not(strong)]]';
        expect($xpath->evaluate("count({$rows})"))->toBe((float) $row_count, "Report {$report}")
            ->and($xpath->evaluate("count({$rows}[td[normalize-space()='{$matched_title}']])"))->toBe((float) $row_count)
            ->and($xpath->evaluate("count({$rows}[td[normalize-space()='{$outside_title}']])"))->toBe(0.0);
        if ($report === 23) {
            expect($xpath->evaluate("string({$rows}/td[last()])"))->toBe('2');
        }
    }
});

it('limits legacy graphs with arbitrary group filters to analytics users', function (): void {
    $reader = $this->fixtures->user('reader' . $this->id, $this->fixtures->group('Basic ' . $this->id, 's,g'));
    $this->fixtures->onCleanup(fn () => ps_query('DELETE FROM daily_stat WHERE usergroup = ?', ['i', $this->group]));
    ps_query(
        "INSERT INTO daily_stat (year, month, day, usergroup, activity_type, object_ref, count, `external`)
         VALUES (2020, 3, 4, ?, 'Search', 0, 7, 0)",
        ['i', $this->group]
    );
    $path = generateURL('/pages/graph.php', [
        'year' => 2020, 'activity_type' => 'Search', 'groupselect' => 'select', 'groups' => $this->group,
    ]);
    $headers = $this->server->signInFixtureUser($reader);
    expect($this->server->request($path, headers: $headers)['status'])->toBe(403);
    if (function_exists('imagettftext')) {
        $result = $this->server->request($path, headers: $this->headers);
        expect($result['status'])->toBe(200)->and($result['body'])->toStartWith("\x89PNG");
    }
});
