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

it('exports the selected resources with the correct metadata and field visibility for each mode', function (
    bool $personal_only,
    bool $all_fields,
    bool $has_shape,
    bool $has_technical,
    bool $from_collection = false,
) use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $person_label = 'Contributors ' . $id;
    $shape_label = 'Shape ' . $id;
    $technical_label = 'Technical ' . $id;
    $hidden_label = 'Restricted ' . $id;
    $people = $fixtures->field($person_label, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $shape = $fixtures->field($shape_label);
    $technical = $fixtures->field($technical_label);
    $hidden = $fixtures->field($hidden_label);
    foreach ([
        [$people, 1, 1], [$shape, 0, 1], [$technical, 0, 0], [$hidden, 0, 1],
    ] as [$field, $personal, $include]) {
        $columns = array_intersect_key(get_resource_type_field_columns(), ['personal_data' => true, 'include_in_csv_export' => true]);
        expect(save_resource_type_field($field, $columns, ['personal_data' => $personal, 'include_in_csv_export' => $include]))
            ->toBeTrue();
    }
    $first = set_node(null, $people, 'Contributor A', null, 10);
    $second = set_node(null, $people, 'Contributor B', null, 20);
    $rows = [];
    foreach ([[1, [$first, $second], 'Circle'], [1, [$first], 'Triangle'], [2, [$second], 'Square']] as [$type, $nodes, $name]) {
        $ref = $fixtures->resource($type, 0);
        $errors = [];
        add_resource_nodes($ref, $nodes);
        $value = "Technical note for {$name}";
        expect(update_field($ref, $shape, $name, $errors))->toBeTrue()
            ->and(update_field($ref, $technical, $value, $errors))->toBeTrue()
            ->and(update_field($ref, $hidden, 'Hidden fixture', $errors))->toBeTrue();
        $rows[$ref] = [$name, $value, implode(', ', array_map(
            static fn (int $node): string => $node === $first ? 'Contributor A' : 'Contributor B',
            $nodes
        ))];
    }
    $group = $fixtures->group('CSV readers ' . $id, "s,g,f*,f-{$hidden}");
    $user = $fixtures->user('csv_' . $id, $group);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'offline_job_queue' => false]);
    $session = $server->signInFixtureUser($user);
    $expected_refs = array_keys($rows);
    $path = '/pages/search.php?' . http_build_query(['search' => '!list' . implode(':', $expected_refs)]);
    $menu = '';
    if ($from_collection) {
        $collection = $fixtures->collection($user, 'Metadata export ' . $id);
        array_pop($expected_refs);
        foreach ($expected_refs as $member) {
            expect(add_resource_to_collection($member, $collection))->toBeTrue();
        }
        $path = '/pages/collections.php?collection=' . $collection;
        $menu = '//select[@id="collections_action_selection_bottom_' . $collection . '"]';
    }
    $results = $server->request($path, headers: $session);
    expect($results['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($results['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $url = (new DOMXPath($document))->evaluate('string(' . $menu . '//option[@value="csv_export_results_metadata"]/@data-url)');
    expect($url)->toStartWith('/pages/csv_export_results_metadata.php?');
    $form = $server->request($url, headers: $session);
    expect($form['status'])->toBe(200);
    $selector = '//form[contains(@action,"csv_export_results_metadata.php")]';
    $fields = LocalTestServer::hiddenFields($form['body'], $selector);
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $download = $server->request('/pages/csv_export_results_metadata.php', [
        'submit' => 'true', 'personaldata' => $personal_only ? 'true' : '', 'allavailable' => $all_fields ? 'true' : '',
    ] + $fields, $session);
    expect($download['status'])->toBe(200)->and($download['headers']['content-disposition'])->toContain('.csv');
    $handle = fopen('php://temp', 'w+b');
    fwrite($handle, $download['body']);
    rewind($handle);
    expect($handle)->toBeResource();
    try {
        $headers = fgetcsv($handle, escape: '');
        expect($headers)->toContain($person_label)->not->toContain($hidden_label);
        expect(in_array($shape_label, $headers, true))->toBe($has_shape);
        expect(in_array($technical_label, $headers, true))->toBe($has_technical);
        $refs = [];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $ref = (int) $row[0];
            $refs[] = $ref;
            $values = array_combine($headers, $row);
            expect($values[$person_label])->toBe($rows[$ref][2])
                ->and($values[$GLOBALS['lang']['status']])->toBe($GLOBALS['lang']['status0']);
            if ($has_shape) {
                expect($values[$shape_label])->toBe($rows[$ref][0]);
            }
            if ($has_technical) {
                expect($values[$technical_label])->toBe($rows[$ref][1]);
            }
        }
        expect($refs)->toEqualCanonicalizing($expected_refs);
    } finally {
        fclose($handle);
    }
})->with([
    'personal fields' => [true, false, false, false],
    'ordinary collection export' => [false, false, true, false, true],
    'ordinary export' => [false, false, true, false],
    'all visible data' => [false, true, true, true],
]);
