<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$mapping_fixtures = null;
it('offers only permitted metadata targets in every Step 3 mapping list', function () use (&$mapping_fixtures): void {
    $mapping_fixtures = new IntegrationFixtures();
    $id = generateRandomTestID(16);
    $visible = $mapping_fixtures->field('Caption ' . $id);
    $hidden = $mapping_fixtures->field('Hidden ' . $id);
    $locked = $mapping_fixtures->field('Locked ' . $id);
    $range = $mapping_fixtures->field('Range ' . $id, 0, FIELD_TYPE_DATE_RANGE);
    $columns = ['linked_data_field' => get_resource_type_field_columns()['linked_data_field']];
    expect(save_resource_type_field($range, $columns, ['linked_data_field' => $locked]))->toBeTrue();
    $group = $mapping_fixtures->group('CSV editors ' . $id, "s,g,c,e0,f*,f-{$hidden},F{$locked}");
    $user = $mapping_fixtures->user('csvmapper' . $id, $group);

    $temp = get_temp_dir(false, 'csv-mapping-' . $id);
    $mapping_fixtures->onCleanup(static fn () => rcRmdir($temp));
    $server = new LocalTestServer();
    $mapping_fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'tempdir' => $temp]);
    $headers = $server->signInFixtureUser($user);
    $path = '/pages/csv_upload/csv_upload.php';
    $form = '//form[@id="upload_csv_form"]';
    $start = $server->request($path, headers: $headers);
    $file = $temp . '/mapping.csv';
    file_put_contents($file, "Caption {$id},Hidden {$id},Title,Title,Title,Caption {$id}\nExample,Test,A,B,C,D\n");
    $defaults = $server->request($path, [
        "user_{$user}_uploaded_meta" => new CURLFile($file),
        'csv_mode' => 'create_new',
    ] + LocalTestServer::hiddenFields($start['body'], $form), $headers);
    $mapping = $server->request($path, [
        'resource_type_default' => '1',
        'saved_csv_options' => json_encode(['fieldmapping' => [
            2 => $hidden,
            3 => (string) $locked,
            4 => '-1',
            5 => (string) $GLOBALS['view_title_field'],
        ]]),
    ] + LocalTestServer::hiddenFields($defaults['body'], $form), $headers);
    expect($mapping['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($mapping['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $lists = $xpath->query('//table[@id="csv_upload_table"]//select');
    expect($lists)->toHaveCount(6);
    foreach ($lists as $column => $list) {
        $values = [];
        foreach ($xpath->query('option', $list) as $option) {
            $values[] = (int) $option->getAttribute('value');
        }
        expect($values)->toContain(-1, $visible, (int) $GLOBALS['view_title_field'])
            ->and(array_intersect($values, [$hidden, $locked, $range]))->toBeEmpty();
        if (in_array($column, [2, 3, 4], true)) {
            expect($xpath->query('option[@selected]', $list))->toHaveCount(1)
                ->and($xpath->evaluate('string(option[@selected]/@value)', $list))->toBe('-1');
        }
        if (in_array($column, [2, 3], true)) {
            $warning = $list->getAttribute('aria-describedby');
            expect($warning)->not->toBe('')
                ->and($xpath->evaluate("normalize-space(../*[@id='{$warning}'])", $list))
                ->toBe($GLOBALS['lang']['csv_upload_mapping_unavailable']);
        } else {
            expect($list->hasAttribute('aria-describedby'))->toBeFalse();
        }
    }
    expect($xpath->evaluate('string(option[@selected]/@value)', $lists->item(0)))->toBe((string) $visible)
        ->and($xpath->query('option[@selected and @value!="-1"]', $lists->item(1)))->toHaveCount(0)
        ->and($xpath->query('option[@selected]', $lists->item(5)))->toHaveCount(1)
        ->and($xpath->evaluate('string(option[@selected]/@value)', $lists->item(5)))
        ->toBe((string) $GLOBALS['view_title_field']);
})->after(function () use (&$mapping_fixtures): void {
    $mapping_fixtures?->cleanUp();
});

it('validates and processes a CSV through the wizard without changing resources during the preview', function (
    bool $update
): void {
    $fixtures = new IntegrationFixtures();
    try {
        $id = generateRandomTestID(12);
        $owner = $fixtures->user('csvcataloguer' . $id, 3);
        $title_field = (int) $GLOBALS['view_title_field'];
        $title = 'Edited, note ' . $id;
        $temp = get_temp_dir(false, 'csv-forms-' . $id);
        $fixtures->onCleanup(static fn () => rcRmdir($temp));
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure([
            'baseurl' => $server->url, 'session_autologout' => false, 'offline_job_queue' => false,
            'tempdir' => $temp,
        ]);
        $path = '/pages/csv_upload/csv_upload.php';
        $group = $fixtures->group('CSV readers ' . $id, 's,t');
        $reader = $fixtures->user('csvreader' . $id, $group);
        $denied = $server->request($path, headers: $server->signInFixtureUser($reader));
        expect($denied['status'])->toBe(403)->and($denied['body'])->not->toContain('upload_csv_form');
        $headers = $server->signInFixtureUser($owner);
        $document = new DOMDocument();
        $submit = static function (array $response, array $values, int $step) use ($server, $path, $headers, $document): array {
            $fields = LocalTestServer::hiddenFields($response['body'], '//form[@id="upload_csv_form"]');
            expect($fields)->toHaveKeys(['csvstep', $GLOBALS['CSRF_token_identifier']]);
            $session = $headers;
            if (isset($response['cookies']['saved_csv_options'])) {
                foreach ($session as &$header) {
                    if (str_starts_with($header, 'Cookie: ')) {
                        $header .= '; saved_csv_options=' . $response['cookies']['saved_csv_options'];
                    }
                }
                unset($header);
            }
            $response = $server->request($path, $values + $fields, $session);
            expect($response['status'])->toBe(200);
            $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            expect((new DOMXPath($document))->evaluate('string(//h2[contains(., "Step ")])'))
                ->toBe($GLOBALS['lang']['csv_upload_step' . $step]);
            return $response;
        };

        $start = $server->request($path, headers: $headers);
        $document->loadHTML($start['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $file_input = (new DOMXPath($document))->evaluate('string(//form[@id="upload_csv_form"]//input[@type="file"]/@name)');
        expect($file_input)->not->toBe('');
        $file = $temp . '/resources.csv';
        if ($update) {
            $ref = $fixtures->resource(1, 0, $owner);
            $errors = [];
            expect(update_field($ref, $title_field, 'Before export ' . $id, $errors))->toBeTrue();
            $results = $server->request('/pages/search.php?search=!list' . $ref, headers: $headers);
            $document->loadHTML($results['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $export = (new DOMXPath($document))->evaluate('string(//option[@value="csv_export_results_metadata"]/@data-url)');
            expect($export)->toStartWith('/pages/csv_export_results_metadata.php?');
            $form = $server->request($export, headers: $headers);
            $fields = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action,"csv_export_results_metadata.php")]');
            $download = $server->request('/pages/csv_export_results_metadata.php', [
                'submit' => 'true', 'allavailable' => 'true',
            ] + $fields, $headers);
            expect($download['headers']['content-disposition'])->toContain('.csv');
            file_put_contents($file, $download['body']);
            $input = fopen($file, 'rb');
            $columns = fgetcsv($input, escape: '');
            $data = fgetcsv($input, escape: '');
            expect(fgetcsv($input, escape: ''))->toBeFalse();
            fclose($input);
            $title_column = array_search('Title', $columns, true);
            $status_column = array_search($GLOBALS['lang']['status'], $columns, true);
            $access_column = array_search($GLOBALS['lang']['access'], $columns, true);
            expect($title_column)->toBeInt()->and($status_column)->toBeInt()->and($access_column)->toBeInt()
                ->and((int) $data[0])->toBe($ref)->and($data[$title_column])->toBe('Before export ' . $id);
            $data[$title_column] = $title;
            $data[$status_column] = '2';
            $data[$access_column] = '2';
            $options = ['id_column' => '0', 'id_column_match' => '0'];
        } else {
            file_put_contents($file, "Title,Status,Access\nInvalid,\xFF,0\n");
            $start = $submit($start, [$file_input => new CURLFile($file), 'csv_mode' => 'create_new'], 1);
            expect($start['body'])->toContain('Invalid character on line 2');
            $columns = ['Title', 'Status', 'Access'];
            [$title_column, $status_column, $access_column] = [0, 1, 2];
            $data = [$title, 'Unrecognised state', 'Unrecognised access'];
            $options = ['resource_type_default' => '1'];
        }
        $output = fopen($file, 'wb');
        fputcsv($output, $columns, escape: '');
        fputcsv($output, $data, escape: '');
        if ($update) {
            // The second exported row supplies an empty workflow state and an unknown access value.
            $fallback_ref = $fixtures->resource(1, 0, $owner);
            $fallback_row = $data;
            $fallback_row[0] = (string) $fallback_ref;
            $fallback_row[$title_column] = 'Fallback ' . $id;
            $fallback_row[$status_column] = '';
            $fallback_row[$access_column] = 'Unknown';
            fputcsv($output, $fallback_row, escape: '');
        }
        fclose($output);
        $defaults = $submit($start, [
            $file_input => new CURLFile($file), 'csv_mode' => $update ? 'update_existing' : 'create_new',
        ], 2);
        if (!$update) {
            expect((new DOMXPath($document))->query('//select[(@id="status_default" or @id="access_default") and @required]')->length)
                ->toBe(2);
        }
        $mapping = $submit($defaults, $options + [
            'status_column' => $status_column, 'access_column' => $access_column,
            'status_default' => '-1', 'access_default' => '1',
        ], 3);
        $xpath = new DOMXPath($document);
        $selector = '//tr[td/select[@name="fieldmapping[' . $title_column . ']"]]';
        expect($xpath->evaluate('string(' . $selector . '//div[@class="keywordselected"])'))->toBe($title);
        $check = $submit($mapping, ['fieldmapping' => [$title_column => $title_field]], 4);
        $report = (new DOMXPath($document))->evaluate('string(//textarea)');
        expect($report)->toContain('successfully validated');
        $owned = static fn (): array => ps_array('SELECT ref AS value FROM resource WHERE created_by = ? AND ref > 0', ['i', $owner]);
        if ($update) {
            expect(get_data_by_field($ref, $title_field))->toBe('Before export ' . $id)
                ->and(get_resource_data($fallback_ref, false)['archive'])->toBe(0)
                ->and(get_resource_data($fallback_ref, false)['access'])->toBe(RESOURCE_ACCESS_FULL)
                ->and($report)->toContain('Invalid resource workflow state', 'Invalid resource access level');
        } else {
            expect($owned())->toBeEmpty()->and($report)->toContain('Invalid resource workflow state', 'Invalid resource access level');
            $fixtures->onCleanup(static function () use ($owned, $fixtures): void {
                foreach ($owned() as $resource) {
                    $fixtures->trackResource($resource);
                }
            });
        }
        $submit($check, [], 5);
        if ($update) {
            expect($owned())->toHaveCount(2);
            $fallback = get_resource_data($fallback_ref, false);
            expect(get_data_by_field($fallback_ref, $title_field))->toBe('Fallback ' . $id)
                ->and($fallback['archive'])->toBe(-1)
                ->and($fallback['access'])->toBe(RESOURCE_ACCESS_RESTRICTED);
        } else {
            expect($owned())->toHaveCount(1);
            $ref = (int) $owned()[0];
        }
        $stored = get_resource_data($ref, false);
        expect(get_data_by_field($ref, $title_field))->toBe($title)
            ->and($stored['archive'])->toBe($update ? 2 : -1)
            ->and($stored['access'])->toBe($update ? RESOURCE_ACCESS_CONFIDENTIAL : RESOURCE_ACCESS_RESTRICTED);
    } finally {
        $fixtures->cleanUp();
    }
})->with(['new resources with invalid state and access' => false, 'edited search export' => true]);
