<?php

declare(strict_types=1);

use Montala\ResourceSpace\Plugins\SharePoint\GraphException;
use Montala\ResourceSpace\Plugins\SharePoint\SyncException;
use Montala\ResourceSpace\Plugins\SharePoint\Tests\ImportLibrary;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

require_once dirname(__DIR__, 2) . '/include/bootstrap.php';

require_once dirname(__DIR__) . '/Support/ImportLibrary.php';

$case = new class () {
    public IntegrationFixtures $fixtures;
    public int $title;
    public int $manual;
    public int $collection;
    public array $definition;
    public int $ruleId;
    public ImportLibrary $graph;
    /** Process one batch using this rule's latest checkpoint. */
    public function runImport(): bool
    {
        return sharepoint_run_import(sharepoint_rule($this->ruleId), $this->graph);
    }
};

beforeEach(function () use ($case): void {
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
    $case->fixtures = new IntegrationFixtures([
        'offline_job_queue', 'upload_then_process', 'enable_thumbnail_creation_on_upload',
        'userpermissions', 'data_only_resource_types', 'resource_deletion_state',
    ]);
    $GLOBALS['offline_job_queue'] = false;
    $GLOBALS['upload_then_process'] = false;
    $GLOBALS['enable_thumbnail_creation_on_upload'] = true;
    $case->title = (int) $GLOBALS['view_title_field'];
    $case->manual = $case->fixtures->field('SharePoint manual ' . generateRandomTestID(8));
    $case->collection = $case->fixtures->collection((int) $GLOBALS['userref'], 'Import ' . generateRandomTestID(8));
    $case->definition = [
        'ref' => '0', 'name' => 'Import ' . generateRandomTestID(8), 'direction' => 'import', 'interval_minutes' => '5',
        'site_id' => 'test-site', 'drive_id' => 'test-drive', 'folder_id' => 'source', 'include_subfolders' => '1',
        'resource_type' => '1', 'initial_state' => '0', 'update_existing' => '1', 'collection' => $case->collection,
        'defaults' => json_encode([$case->manual => 'Default']), 'columns' => json_encode(['Caption' => $case->title]),
    ];
    $case->ruleId = sharepoint_save_rule($case->definition);
    $case->graph = new ImportLibrary();
    $case->graph->items['source'] = ['id' => 'source', 'folder' => []];
    $case->graph->items['root'] = ['id' => 'root', 'folder' => [], 'root' => []];
});

afterEach(function () use ($case): void {
    if (isset($case->ruleId)) {
        $resources = ps_array('SELECT resource AS value FROM sharepoint_map WHERE rule_id = ?', ['i', $case->ruleId]);
        foreach ($resources as $resource) {
            $case->fixtures->trackResource((int) $resource);
        }
        sharepoint_rule_action($case->ruleId, 'delete');
        ps_query('DELETE FROM sharepoint_activity WHERE rule_id = ?', ['i', $case->ruleId]);
    }
    if (isset($case->fixtures)) {
        $case->fixtures->cleanUp();
    }
});

it('skips unrelated files but reconciles moves out of a non-recursive rule', function () use ($case): void {
    $input = array_replace($case->definition, ['ref' => $case->ruleId]);
    unset($input['include_subfolders']);
    sharepoint_save_rule($input);
    $case->graph->addFile('inside');
    $case->graph->addFile('outside', 'other');
    $case->graph->pages['initial'] = [
        'value' => [$case->graph->items['inside'], $case->graph->items['outside']],
        '@odata.deltaLink' => 'checkpoint',
    ];
    expect($case->runImport())->toBeTrue()->and($case->graph->downloads)->toBe(1);
    foreach ($case->graph->calls as $path) {
        expect($path)->not->toContain('/items/outside');
    }
    $case->graph->items['inside']['parentReference']['id'] = 'other';
    $case->graph->pages['checkpoint'] = [
        'value' => [$case->graph->items['inside']],
        '@odata.deltaLink' => 'checkpoint',
    ];
    expect($case->runImport())->toBeTrue()
        ->and(sharepoint_mapping($case->ruleId, 'inside')['data']['removed'])->toBeTrue();
});

it('replays file changes by ID and preserves local metadata', function () use ($case): void {
    $case->graph->addFile('photo');
    $case->graph->pages = [
        'initial' => ['value' => [['id' => 'photo', 'file' => []]], '@odata.nextLink' => 'page2'],
        'page2' => ['value' => [['id' => 'photo', 'file' => []]], '@odata.deltaLink' => 'watermark'],
        'watermark' => ['value' => [['id' => 'photo', 'file' => []]], '@odata.deltaLink' => 'watermark'],
    ];
    expect($case->runImport())->toBeFalse()
        ->and($case->runImport())->toBeTrue()
        ->and($case->graph->downloads)->toBe(1);
    $mapped = sharepoint_mapping($case->ruleId, 'photo');
    $ref = (int) $mapped['resource'];
    expect($ref)->toBeGreaterThan(0)
        ->and((int) get_resource_data($ref, false)['archive'])->toBe(0)
        ->and(get_data_by_field($ref, $case->title))->toBe('Library caption')
        ->and(get_data_by_field($ref, $case->manual))->toBe('Default')
        ->and(get_collection_resources($case->collection, [$ref], true))->toBe(1)
        ->and(get_resource_path($ref, true, '', false, 'jpg'))->toBeFile();
    expect(update_field($ref, $case->manual, 'Curator annotation'))->toBeTrue();

    $case->graph->items['sub'] = ['id' => 'sub', 'folder' => [], 'parentReference' => ['id' => 'source']];
    $case->graph->items['photo']['parentReference']['id'] = 'sub';
    $case->graph->items['photo']['name'] = 'renamed.jpg';
    $case->graph->items['photo']['eTag'] = 'rev2';
    expect($case->runImport())->toBeTrue()
        ->and($case->graph->downloads)->toBe(1)
        ->and(get_data_by_field($ref, $GLOBALS['filename_field']))->toBe('photo.jpg')
        ->and(sharepoint_mapping($case->ruleId, 'photo')['data']['name'])->toBe('renamed.jpg');

    $case->graph->items['photo']['eTag'] = 'rev3';
    $case->graph->items['photo']['cTag'] = 'bytes2';
    $case->graph->caption = 'Updated library caption';
    expect($case->runImport())->toBeTrue()
        ->and($case->graph->downloads)->toBe(2)
        ->and((int) sharepoint_mapping($case->ruleId, 'photo')['resource'])->toBe($ref)
        ->and(get_data_by_field($ref, $case->title))->toBe('Updated library caption')
        ->and(get_data_by_field($ref, $case->manual))->toBe('Curator annotation');
    unset($case->graph->items['photo']);
    expect($case->runImport())->toBeTrue()
        ->and((int) get_resource_data($ref, false)['archive'])->toBe(0)
        ->and(sharepoint_mapping($case->ruleId, 'photo')['data']['removed'])->toBeTrue();
});

it('retries files independently and reconciles moves after token expiry', function () use ($case): void {
    $case->graph->addFile('a');
    $case->graph->addFile('b');
    $case->graph->fail = ['a'];
    $case->graph->pages = [
        'initial' => ['value' => [['id' => 'a'], ['id' => 'b']], '@odata.deltaLink' => 'delta'],
        'delta' => 410,
    ];
    expect(fn() => $case->runImport())->toThrow(SyncException::class, 'Some files are awaiting retry.')
        ->and(sharepoint_mapping($case->ruleId, 'a'))->toBeNull();
    $b = (int) sharepoint_mapping($case->ruleId, 'b')['resource'];
    expect($b)->toBeGreaterThan(0);
    $case->graph->fail = [];
    // Simulate the scheduled retry becoming due without making the suite sleep.
    ps_query('UPDATE sharepoint_import_queue SET next_attempt = NOW() WHERE rule_id = ?', ['i', $case->ruleId]);
    $case->graph->items['b']['parentReference']['id'] = 'root';
    $rule = sharepoint_rule($case->ruleId);
    $rule['config']['removal_state'] = 2;
    ps_query(
        'UPDATE sharepoint_rule SET config = ? WHERE ref = ?',
        ['s', json_encode($rule['config']), 'i', $case->ruleId]
    );
    $case->graph->pages['initial'] = ['value' => [['id' => 'a']], '@odata.deltaLink' => 'new-delta'];
    expect($case->runImport())->toBeFalse()
        ->and($case->runImport())->toBeTrue()
        ->and((int) sharepoint_mapping($case->ruleId, 'a')['resource'])->toBeGreaterThan(0)
        ->and((int) get_resource_data($b, false)['archive'])->toBe(2)
        ->and(sharepoint_rule($case->ruleId)['state']['delta'])->toBe('new-delta');
});

it('applies each import type configuration and restores it after failed transfers', function () use ($case): void {
    if (!get_utility_path('exiftool')) {
        $this->markTestSkipped('ExifTool is required to verify embedded metadata extraction.');
    }
    $previous_type = $GLOBALS['resource_type_config_override_last'] ?? null;
    $case->fixtures->onCleanup(static function () use ($previous_type): void {
        unset($GLOBALS['resource_type_config_override_last']);
        resource_type_config_override($previous_type ?? 0);
        if ($previous_type === null) {
            unset($GLOBALS['resource_type_config_override_last']);
        }
    });
    // A previous test may have applied a type whose configuration this test is about to replace.
    unset($GLOBALS['resource_type_config_override_last']);
    resource_type_config_override(0);
    $filename = $GLOBALS['filename_field'];
    $no_process = $GLOBALS['exiftool_no_process'];
    $photo_filename = $case->fixtures->field('SharePoint photo filename');
    $document_filename = $case->fixtures->field('SharePoint document filename');
    $embedded = $case->fixtures->field('SharePoint embedded description');
    $columns = array_intersect_key(get_resource_type_field_columns(), ['exiftool_field' => true]);
    expect(save_resource_type_field($embedded, $columns, ['exiftool_field' => 'XMP:Description']))->toBeTrue();
    foreach ([1 => [$photo_filename, ['jpg']], 2 => [$document_filename, []]] as $type => [$field, $blocked]) {
        $previous = ps_value('SELECT config_options AS value FROM resource_type WHERE ref = ?', ['i', $type], '');
        $case->fixtures->onCleanup(static fn () => save_resource_type($type, ['config_options' => $previous]));
        $config = '$filename_field = ' . $field . '; $exiftool_no_process = ' . var_export($blocked, true) . ';';
        expect(save_resource_type($type, ['config_options' => '//SIG' . sign_code($config) . "\n" . $config]))
            ->toBeTrue();
    }

    $document_rule = sharepoint_save_rule(array_replace($case->definition, [
        'name' => 'Import documents', 'folder_id' => 'documents', 'resource_type' => '2',
    ]));
    $case->fixtures->onCleanup(static function () use ($case, $document_rule): void {
        $map = sharepoint_mapping($document_rule, 'document');
        if ($map !== null) {
            $case->fixtures->trackResource((int) $map['resource']);
        }
        sharepoint_rule_action($document_rule, 'delete');
        ps_query('DELETE FROM sharepoint_activity WHERE rule_id = ?', ['i', $document_rule]);
    });
    $source = testFixture('Images/simple_with_embedded_metadata.jpg');
    $case->graph->items['documents'] = ['id' => 'documents', 'folder' => []];
    $case->graph->addFile('failed', source: $source);
    $case->graph->addFile('photo', source: $source);
    $case->graph->addFile('document', 'documents', $source);
    $case->graph->fail = ['failed'];
    $case->graph->pages['initial'] = [
        'value' => [$case->graph->items['photo'], $case->graph->items['failed']], '@odata.deltaLink' => 'checkpoint',
    ];
    expect(fn () => $case->runImport())->toThrow(SyncException::class, 'Some files are awaiting retry.')
        ->and(sharepoint_mapping($case->ruleId, 'failed'))->toBeNull()
        ->and($GLOBALS['filename_field'])->toBe($filename)
        ->and($GLOBALS['exiftool_no_process'])->toBe($no_process);
    $photo = (int) sharepoint_mapping($case->ruleId, 'photo')['resource'];
    expect(get_data_by_field($photo, $photo_filename))->toBe('photo.jpg')
        ->and(get_data_by_field($photo, $embedded))->toBeEmpty();

    $case->graph->pages['initial']['value'] = [$case->graph->items['document']];
    expect(sharepoint_run_import(sharepoint_rule($document_rule), $case->graph))->toBeTrue();
    $document = (int) sharepoint_mapping($document_rule, 'document')['resource'];
    expect(get_data_by_field($document, $document_filename))->toBe('document.jpg')
        ->and(get_data_by_field($document, $photo_filename))->toBeEmpty()
        ->and(get_data_by_field($document, $embedded))->toBe('A description of the image')
        ->and($GLOBALS['filename_field'])->toBe($filename)
        ->and($GLOBALS['exiftool_no_process'])->toBe($no_process);
});

it('walks folders on denied delta and delays archiving until completion', function () use ($case): void {
    $case->graph->addFile('nested', 'sub');
    $case->graph->addFile('previous');
    $case->graph->items['sub'] = ['id' => 'sub', 'folder' => [], 'parentReference' => ['id' => 'source']];
    $case->graph->pages = [
        'initial' => ['value' => [['id' => 'previous']], '@odata.deltaLink' => 'cursor'],
        'cursor' => 403,
    ];
    expect($case->runImport())->toBeTrue();
    $previous = (int) sharepoint_mapping($case->ruleId, 'previous')['resource'];
    $rule = sharepoint_rule($case->ruleId);
    $rule['config']['removal_state'] = 2;
    ps_query(
        'UPDATE sharepoint_rule SET config = ? WHERE ref = ?',
        ['s', json_encode($rule['config']), 'i', $case->ruleId]
    );
    unset($case->graph->items['previous']);
    $root = '/drives/test-drive/items/source/children?$top=20&$select=id,file,folder,remoteItem';
    $sub = '/drives/test-drive/items/sub/children?$top=20&$select=id,file,folder,remoteItem';
    $case->graph->pages += [
        $root => ['value' => [['id' => 'sub', 'folder' => []]], '@odata.nextLink' => 'folder-page-2'],
        'folder-page-2' => 403,
        $sub => ['value' => [['id' => 'nested', 'file' => []]]],
    ];
    expect($case->runImport())->toBeFalse()
        ->and(fn() => $case->runImport())->toThrow(GraphException::class)
        ->and($case->runImport())->toBeFalse()
        ->and((int) sharepoint_mapping($case->ruleId, 'nested')['resource'])->toBeGreaterThan(0)
        ->and(fn() => $case->runImport())->toThrow(SyncException::class, 'Folder enumeration is incomplete')
        ->and((int) get_resource_data($previous, false)['archive'])->toBe(0);

    $case->graph->pages['folder-page-2'] = ['value' => []];
    ps_query('UPDATE sharepoint_import_queue SET next_attempt = NOW() WHERE rule_id = ?', ['i', $case->ruleId]);
    expect($case->runImport())->toBeFalse()
        ->and($case->runImport())->toBeTrue()
        ->and((int) get_resource_data($previous, false)['archive'])->toBe(2)
        ->and(sharepoint_rule($case->ruleId)['state'])->toBe(['listing' => true])
        ->and(array_count_values($case->graph->calls)['cursor'])->toBe(1);
});

it('imports PNG files into the configured state with optional metadata', function (string $metadata) use ($case): void {
    $source = tempnam(sys_get_temp_dir(), 'rs-sp-png-');
    $case->fixtures->onCleanup(static fn() => unlink($source));
    $image = imagecreatetruecolor(320, 240);
    expect(imagepng($image, $source))->toBeTrue();
    $case->graph->addFile('photo', source: $source, extension: 'PNG');
    $case->graph->caption = $metadata === 'mapped' ? 'A title' : '';
    $case->graph->pages['initial'] = ['value' => [['id' => 'photo', 'file' => []]], '@odata.deltaLink' => 'cursor'];
    sharepoint_save_rule(array_replace($case->definition, [
        'ref' => $case->ruleId,
        'defaults' => $metadata === 'default' ? json_encode([$case->title => 'A title']) : '{}',
    ]));

    expect($case->runImport())->toBeTrue()->and($case->graph->downloads)->toBe(1);
    $ref = (int) sharepoint_mapping($case->ruleId, 'photo')['resource'];
    $resource = get_resource_data($ref, false);
    expect((int) $resource['archive'])->toBe(0)
        ->and($resource['file_extension'])->toBe('png')
        ->and(hash_file('sha256', get_resource_path($ref, true, '', false, 'png')))->toBe(hash_file('sha256', $source))
        ->and(is_file(get_resource_path($ref, true, 'thm', false, 'jpg')))->toBeTrue()
        ->and((string) get_data_by_field($ref, $case->title))->toBe($metadata === 'none' ? '' : 'A title');
    expect(ps_value(
        'SELECT COUNT(*) AS value FROM sharepoint_import_queue WHERE rule_id = ?',
        ['i', $case->ruleId],
        0
    ))->toBe(0);
    if ($metadata !== 'none') {
        return;
    }

    // Reproduce a stored file and unfinished mapping from the earlier staging workflow.
    update_archive_status($ref, -2);
    $map = sharepoint_mapping($case->ruleId, 'photo');
    sharepoint_put_mapping($case->ruleId, $ref, 'photo', $map['data'] + ['initialising' => true]);
    $case->graph->pages['cursor'] = $case->graph->pages['initial'];
    expect($case->runImport())->toBeTrue()
        ->and($case->graph->downloads)->toBe(1)
        ->and((int) sharepoint_mapping($case->ruleId, 'photo')['resource'])->toBe($ref)
        ->and((int) get_resource_data($ref, false)['archive'])->toBe(0);

    update_archive_status($ref, 2);
    $case->graph->items['photo']['eTag'] = 'rev2';
    expect($case->runImport())->toBeTrue()
        ->and($case->graph->downloads)->toBe(1)
        ->and((int) get_resource_data($ref, false)['archive'])->toBe(2);
})->with(['no title' => 'none', 'mapped title' => 'mapped', 'default title' => 'default']);

it('respects field, resource type and workflow constraints', function () use ($case): void {
    $GLOBALS['resource_deletion_state'] = null;
    $case->graph->addFile('protected');
    $case->graph->pages = [
        'initial' => ['value' => [['id' => 'protected']], '@odata.deltaLink' => 'cursor'],
        'cursor' => ['value' => [], '@odata.deltaLink' => 'cursor'],
    ];
    $permissions = $GLOBALS['userpermissions'];
    $GLOBALS['userpermissions'][] = 'f-' . $case->manual;
    expect(fn() => $case->runImport())->toThrow(SyncException::class, 'Some files are awaiting retry.')
        ->and(sharepoint_mapping($case->ruleId, 'protected'))->toBeNull()
        ->and($case->graph->downloads)->toBe(0);
    $GLOBALS['userpermissions'] = $permissions;
    $GLOBALS['data_only_resource_types'] = [1];
    ps_query('UPDATE sharepoint_import_queue SET next_attempt = NOW() WHERE rule_id = ?', ['i', $case->ruleId]);
    expect(fn() => $case->runImport())->toThrow(SyncException::class)
        ->and(sharepoint_mapping($case->ruleId, 'protected'))->toBeNull()
        ->and($case->graph->downloads)->toBe(0);
    $GLOBALS['data_only_resource_types'] = [];
    ps_query('UPDATE sharepoint_import_queue SET next_attempt = NOW() WHERE rule_id = ?', ['i', $case->ruleId]);
    expect($case->runImport())->toBeTrue()
        ->and((int) sharepoint_mapping($case->ruleId, 'protected')['resource'])->toBeGreaterThan(0);
});

it('serialises competing reservations and keeps one owner when import folders overlap', function () use ($case): void {
    $case->graph->items['sub'] = ['id' => 'sub', 'folder' => [], 'parentReference' => ['id' => 'source']];
    $case->graph->addFile('shared', 'sub');
    $case->graph->pages['initial'] = ['value' => [['id' => 'shared']], '@odata.deltaLink' => 'cursor'];
    $other = sharepoint_save_rule(array_replace($case->definition, ['name' => 'Nested folder', 'folder_id' => 'sub']));
    $case->fixtures->onCleanup(static function () use ($other): void {
        sharepoint_rule_action($other, 'delete');
        ps_query('DELETE FROM sharepoint_activity WHERE rule_id = ?', ['i', $other]);
    });
    $secondary = sharepoint_rule($other);
    sharepoint_locked('import/test-drive/shared', static function () use ($secondary): void {
        $original = $GLOBALS['db'];
        try {
            sql_connect();
            expect(fn() => sharepoint_import_reserve($secondary, 'shared'))
                ->toThrow(RuntimeException::class, 'sharepoint_busy');
        } finally {
            foreach ($GLOBALS['db'] as $connection) {
                if (!in_array($connection, $original, true)) {
                    $connection->close();
                }
            }
            $GLOBALS['db'] = $original;
        }
    });
    expect($case->runImport())->toBeTrue();
    $original = sharepoint_mapping($case->ruleId, 'shared');
    expect(sharepoint_run_import($secondary, $case->graph))->toBeTrue()
        ->and(sharepoint_mapping($other, 'shared'))->toBeNull()
        ->and($case->graph->downloads)->toBe(1)
        ->and(ps_value('SELECT COUNT(*) AS value FROM sharepoint_import_queue WHERE rule_id = ?', ['i', $other], null))
        ->toEqual(0)
        ->and(ps_value(
            "SELECT message AS value FROM sharepoint_activity WHERE rule_id = ? AND level = 'warning'",
            ['i', $other],
            ''
        ))
        ->toContain('rule #' . $case->ruleId, 'resource #' . $original['resource']);
});

it('re-baselines a rejected saved cursor but surfaces a bad initial delta request', function () use ($case): void {
    $case->graph->pages['initial'] = ['value' => [], '@odata.nextLink' => 'saved'];
    $case->graph->pages['saved'] = 400;
    expect($case->runImport())->toBeFalse()
        ->and(sharepoint_rule($case->ruleId)['state']['next'])->toBe('saved')
        ->and($case->runImport())->toBeFalse()
        ->and(sharepoint_rule($case->ruleId)['state'])->toBe([]);
    $case->graph->pages['initial'] = 400;
    expect(fn() => $case->runImport())->toThrow(GraphException::class, 'Invalid cursor.');
});
