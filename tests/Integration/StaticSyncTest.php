<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBootTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestScript;

$fixtures = null;
$sync = [];
beforeEach(function () use (&$fixtures, &$sync): void {
    $fixtures = new IntegrationFixtures();
    $id = generateRandomTestID(12);
    $directory = get_temp_dir(false, 'pest-staticsync-' . $id);
    $user = $fixtures->user('syncoperator' . $id, 3);
    $prefix = 'sync' . $id;
    $last_run = get_sysvar('lastsync', '');
    $sync = [
        'directory' => $directory,
        'prefix' => $prefix,
        'user' => $user,
        'settings' => [
            'syncdir' => $directory,
            'staticsync_userref' => $user,
            'staticsync_autotheme' => false,
            'staticsync_ingest' => false,
            'staticsync_delete_resources' => false,
            'enable_thumbnail_creation_on_upload' => false,
            'alternative_file_previews' => false,
            'file_upload_block_duplicates' => false,
            'theme_category_levels' => 20,
        ],
    ];
    $fixtures->onCleanup(static function () use ($fixtures, $directory, $prefix, $user, $last_run): void {
        foreach (ps_array('SELECT ref AS value FROM resource WHERE created_by = ?', ['i', $user]) as $ref) {
            $fixtures->trackResource($ref);
        }
        $collections = ps_array(
            'SELECT ref AS value FROM collection WHERE user = ? OR name = ? ORDER BY ref',
            ['i', $user, 's', ucfirst($prefix)]
        );
        foreach ($collections as $ref) {
            $fixtures->trackCollection($ref);
        }
        set_sysvar('lastsync', $last_run);
        rcRmdir($directory);
    });
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

$run = static function (array $sync, array $settings = [], array $arguments = []): string {
    $output = LocalTestScript::run('pages/tools/staticsync.php', $settings + $sync['settings'], $arguments);
    expect($output)->toContain('StaticSync completed')->not->toContain('ERRORS: -');
    clear_query_cache('featured_collections');
    return $output;
};

it('syncs a linked file without creating collections and archives the old path after a move', function () use (
    &$fixtures,
    &$sync,
    $run,
): void {
    $prefix = $sync['prefix'];
    $tree = $fixtures->field('Sync category', 0, FIELD_TYPE_CATEGORY_TREE);
    $path = $fixtures->field('Sync relative path');
    $original = $prefix . '/first';
    $replacement = $prefix . '/renamed';
    $directory = $sync['directory'];
    expect(mkdir($directory . '/' . $original, 0777, true))->toBeTrue();
    expect(copy(testFixture('Images/image_1.jpg'), $directory . '/' . $original . '/photo.jpg'))->toBeTrue();

    $settings = ['staticsync_mapped_category_tree' => $tree, 'staticsync_filepath_to_field' => $path];
    $run($sync, $settings);
    expect($directory . '/' . $original . '/photo.jpg')->toBeFile();
    $find = static fn (string $relative): int => (int) ps_value(
        'SELECT ref AS value FROM resource WHERE created_by = ? AND file_path = ?',
        ['i', $sync['user'], 's', $relative . '/photo.jpg'],
        0
    );
    $first = $find($original);
    expect($first)->toBeGreaterThan(0);
    expect(get_data_by_field($first, $path))->toBe($original . '/photo.jpg')
        ->and(array_column(get_data_by_field($first, $tree, false), 'name'))->toBe([$prefix, 'first']);
    expect(array_column(get_featured_collections(0, ['access_control' => false]), 'name'))->not->toContain(ucfirst($prefix));

    $unrelated = ps_array(
        'SELECT DISTINCT archive AS value FROM resource WHERE LENGTH(file_path) > 0 AND created_by <> ?',
        ['i', $sync['user']]
    );
    expect($unrelated)->toBeEmpty('Start this test with no other linked StaticSync fixtures in the test database.');
    expect(rename($directory . '/' . $original, $directory . '/' . $replacement))->toBeTrue();
    $run($sync, $settings);
    $second = $find($replacement);
    expect($second)->toBeGreaterThan(0)->not->toBe($first);
    expect((int) get_resource_data($first, false)['archive'])->toBe(0);

    $archive = ['staticsync_deleted_state' => 2, 'staticsync_ignore_deletion_states' => []];
    $run($sync, $settings + $archive + ['staticsync_delete_resources' => true], ['-d0']);
    expect((int) get_resource_data($first, false)['archive'])->toBe(0);
    // Switch on featured collections and archive a missing file in the same sync.
    $base = $directory . '/' . $prefix;
    expect(mkdir($base . '/previous'))->toBeTrue();
    $image = testFixture('Images/image_1.jpg');
    expect(copy($image, $base . '/previous/linked.jpg'))->toBeTrue();
    $settings += [
        'staticsync_autotheme' => true,
        'staticsync_extension_mapping' => [1 => ['jpg'], 2 => ['pdf']],
    ];
    $run($sync, $settings + $archive, ['-d1']);
    expect((int) get_resource_data($first, false)['archive'])->toBe(2)
        ->and((int) get_resource_data($second, false)['archive'])->toBe(0);
    $children = static fn (int $parent): array => array_column(
        get_featured_collections($parent, ['access_control' => false]),
        'ref',
        'name'
    );
    $root = $children(0);
    expect($root)->toHaveKey(ucfirst($prefix));
    $parent = $root[ucfirst($prefix)];
    $branches = $children($parent);
    expect($branches)->toHaveKey('Previous');
    $linked = get_collection_resources($branches['Previous']);
    expect($linked)->toHaveCount(1);
    expect(get_resource_data($linked[0], false)['file_path'])->toBe($prefix . '/previous/linked.jpg');

    expect(mkdir($base . '/photos'))->toBeTrue();
    expect(mkdir($base . '/documents'))->toBeTrue();
    $files = [
        ucfirst($prefix) => ['cover.jpg', $image, 1],
        'Photos' => ['photos/image.jpg', $image, 1],
        'Documents' => ['documents/brief.pdf', testFixture('Documents/basic.pdf'), 2],
    ];
    foreach ($files as [$relative, $fixture]) {
        expect(copy($fixture, $base . '/' . $relative))->toBeTrue();
    }
    $run($sync, $settings + ['staticsync_ingest' => true, 'staticsync_ingest_force' => true]);
    expect($directory . '/' . $replacement . '/photo.jpg')->not->toBeFile();
    expect((string) get_resource_data($second, false)['file_path'])->toBe('')
        ->and(get_resource_path($second, true, '', false, 'jpg'))->toBeFile();
    expect($base . '/previous/linked.jpg')->not->toBeFile();
    expect((string) get_resource_data($linked[0], false)['file_path'])->toBe('')
        ->and(get_resource_path($linked[0], true, '', false, 'jpg'))->toBeFile();
    $branches = $children($parent);
    foreach ($files as $collection => [$relative, $fixture, $type]) {
        expect(dirname($base . '/' . $relative))->toBeDirectory()
            ->and($base . '/' . $relative)->not->toBeFile()
            ->and($branches)->toHaveKey($collection);
        $members = get_collection_resources($branches[$collection]);
        expect($members)->toHaveCount(1);
        $resource = $members[0];
        expect(get_data_by_field($resource, $GLOBALS['filename_field']))->toBe(basename($relative))
            ->and((int) get_resource_data($resource, false)['resource_type'])->toBe($type);
    }
});

it('ingests nested collections, mapped metadata and alternatives while skipping excluded folders', function () use (
    &$fixtures,
    &$sync,
    $run,
): void {
    $prefix = $sync['prefix'];
    $base = $sync['directory'] . '/' . $prefix;
    $tree = $fixtures->field('Ingest category', 0, FIELD_TYPE_CATEGORY_TREE);
    $project = $fixtures->field('Ingest project');
    $category = $fixtures->field('Ingest valley', 1);
    $name = $prefix . 'primary';
    $project_path = $base . '/projects/conference';
    $type_name = get_resource_type_name(1);
    foreach ([$project_path . '/paper.txt_alternatives', $base . '/ignored', $base . '/landscape/valley/' . $type_name] as $dir) {
        expect(mkdir($dir, 0777, true))->toBeTrue();
    }
    expect(copy(testFixture('Images/image_1.jpg'), $base . '/' . $name . '.jpg'))->toBeTrue();
    foreach ([
        'projects/conference/paper.txt' => 'Primary document',
        'projects/conference/paper.txt_alternatives/first.txt' => 'First appendix',
        'projects/conference/paper.txt_alternatives/second.txt' => 'Second appendix',
        'projects/conference/suffix.txt' => 'Sidecar original',
        'projects/conference/suffix_odd.txt' => 'Odd content',
        'projects/conference/suffix_side.txt' => 'Sidecar content',
        'landscape/valley/' . $type_name . '/mapped.txt' => 'Assigned to Photo by folder',
        $name . '_alt_notes.txt' => 'First alternative',
        'ignored/excluded.txt' => 'Excluded document',
    ] as $path => $content) {
        expect(file_put_contents($base . '/' . $path, $content))->toBeGreaterThan(0);
    }
    $settings = [
        'staticsync_ingest' => true,
        'staticsync_autotheme' => true,
        'staticsync_mapped_category_tree' => $tree,
        'staticsync_extension_mapping' => [1 => ['jpg'], 2 => ['txt']],
        'staticsync_alternative_file_text' => '_alt_',
        'staticsync_alt_suffixes' => true,
        'staticsync_alt_suffix_array' => ['_odd' => 'Odd file', '_side' => 'Sidecar file'],
        'staticsync_mapfolders' => [
            ['match' => '/projects/', 'field' => $project, 'level' => 3],
            ['match' => '/landscape/', 'field' => 'resource_type', 'level' => 4],
            ['match' => '/landscape/', 'field' => $category, 'level' => 3],
        ],
        'nogo' => '[ignored]',
    ];
    $run($sync, $settings);
    expect($base . '/' . $name . '.jpg')->not->toBeFile();
    expect($project_path)->toBeDirectory()
        ->and($base . '/ignored/excluded.txt')->toBeFile();

    $resources = ps_query(
        'SELECT ref, resource_type FROM resource WHERE created_by = ?',
        ['i', $sync['user']]
    );
    $by_filename = [];
    foreach ($resources as $resource) {
        $by_filename[get_data_by_field($resource['ref'], $GLOBALS['filename_field'])] = $resource;
    }
    expect(array_keys($by_filename))->toEqualCanonicalizing([$name . '.jpg', 'paper.txt', 'suffix.txt', 'mapped.txt']);
    expect($by_filename['paper.txt']['resource_type'])->toBe(2)
        ->and($by_filename['mapped.txt']['resource_type'])->toBe(1);
    $original = $by_filename[$name . '.jpg']['ref'];
    $paper = $by_filename['paper.txt']['ref'];
    $sidecars = $by_filename['suffix.txt']['ref'];
    expect(get_data_by_field($paper, $project))->toBe('conference')
        ->and(get_data_by_field($by_filename['mapped.txt']['ref'], $category))->toBe('valley')
        ->and(array_column(get_data_by_field($paper, $tree, false), 'name'))->toBe([$prefix, 'projects', 'conference'])
        ->and(array_column(get_alternative_files($paper), 'file_name'))->toEqualCanonicalizing(['first.txt', 'second.txt'])
        ->and(array_column(get_alternative_files($sidecars), 'name'))->toEqualCanonicalizing(['Odd file', 'Sidecar file'])
        ->and(array_column(get_alternative_files($original), 'description'))->toBe(['notes']);

    $root = array_column(get_featured_collections(0, ['access_control' => false]), 'ref', 'name');
    expect($root)->toHaveKey(ucfirst($prefix));
    $branches = array_column(get_featured_collections($root[ucfirst($prefix)], ['access_control' => false]), 'ref', 'name');
    expect($branches)->toHaveKeys([ucfirst($prefix), 'Projects']);
    expect(get_collection_resources($branches[ucfirst($prefix)]))->toBe([$original]);
    $projects = array_column(get_featured_collections($branches['Projects'], ['access_control' => false]), 'ref', 'name');
    expect($projects)->toHaveKey('Conference');
    expect(get_collection_resources($projects['Conference']))->toContain($paper, $sidecars);

    $later_alternative = $base . '/' . $name . '_alt_later.txt';
    expect(file_put_contents($later_alternative, 'Another alternative'))->toBeGreaterThan(0);
    $run($sync, $settings);
    expect($later_alternative)->not->toBeFile();
    expect(array_column(get_alternative_files($original), 'description'))->toEqualCanonicalizing(['notes', 'later']);
});

it('creates previews for linked presentations with spaces and apostrophes in their filenames', function () use (
    &$fixtures,
    &$sync,
    $run
): void {
    /** @var ResourceSpaceBootTestCase $this */
    $client = getenv('RS_TEST_UNOSERVER_BIN') ?: ($GLOBALS['unoconv_path'] ?? '');
    if ($client === '') {
        $this->markTestSkipped('Set RS_TEST_UNOSERVER_BIN to the client directory of a running test Unoserver.');
    }
    if (!get_utility_path('im-convert') || !get_utility_path('ghostscript')) {
        $this->markTestSkipped('Presentation previews require ImageMagick and Ghostscript.');
    }

    $store = $fixtures->temporaryFilestore();
    $incoming = $store . '/incoming';
    expect(mkdir($incoming))->toBeTrue();
    $filenames = ['Team briefing.pptx', "Editor's.pptx"];
    $fixture = testFixture('Documents/sample.pptx');
    foreach ($filenames as $name) {
        expect(copy($fixture, $incoming . '/' . $name))->toBeTrue();
    }
    $run($sync, [
        'syncdir' => $incoming,
        'storagedir' => $store,
        'unoconv_path' => $client,
        'enable_thumbnail_creation_on_upload' => true,
        'offline_job_queue' => false,
        'upload_then_process' => false,
        'non_image_types_generate_preview_only' => false,
        'staticsync_extension_mapping' => [2 => ['pptx']],
    ]);

    $resources = ps_query('SELECT ref, file_path FROM resource WHERE created_by = ?', ['i', $sync['user']]);
    expect(array_column($resources, 'file_path'))->toEqualCanonicalizing($filenames);
    foreach ($resources as $resource) {
        $ref = (int) $resource['ref'];
        $source = $incoming . '/' . $resource['file_path'];
        expect($source)->toBeFile()->and(hash_file('sha256', $source))->toBe(hash_file('sha256', $fixture));
        $preview = get_resource_path($ref, true, 'pre', false);
        expect($preview)->toBeFile();
        $image = getimagesize($preview);
        expect($image[2])->toBe(IMAGETYPE_JPEG)->and($image[0])->toBeGreaterThan(0)->and($image[1])->toBeGreaterThan(0);
    }
});
