<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBootTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

require_once dirname(__DIR__, 2) . '/include/video_scene_functions.php';

$fixture = new class () {
    public ?IntegrationFixtures $environment = null;
    public ?int $resource = null;
    public string $original = '';
    public array $jobs = [];
};

beforeEach(function () use ($fixture): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $configuration = (static function (): array {
        require dirname(__DIR__, 2) . '/config/config.php';
        return get_defined_vars();
    })();
    $fixture->environment = new IntegrationFixtures([
        'plugins', 'hook_cache', 'lang', 'originals_separate_storage', 'offline_job_delete_completed',
        'resource_deletion_state', 'resource_access_cache', 'node_keyword_index_chars', 'stemming',
        'userpermissions', 'hidden_fields_cache', 'k',
        ...array_keys($configuration),
    ]);
    $fixture->environment->plugin('video_scenes');
    foreach ($configuration as $name => $value) {
        $GLOBALS[$name] = $value;
    }
    $GLOBALS['plugins'] = get_global_plugin_names();
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['originals_separate_storage'] = true;
    $GLOBALS['resource_deletion_state'] = null;
    $GLOBALS['k'] = '';
    CheckDBStruct('plugins/video_scenes/dbstruct');
    register_plugin('video_scenes');
    register_plugin_language('video_scenes');

    $ref = create_resource(3, 0, user: 1, file_extension: 'mp4');
    expect((int) $ref)->toBeGreaterThan(0);
    $fixture->resource = (int) $ref;
    $fixture->original = get_resource_path($fixture->resource, true, '', true, 'mp4');
    expect(copy(testFixture('Videos/short_5seconds.mp4'), $fixture->original))->toBeTrue();
});

afterEach(function () use ($fixture): void {
    foreach ($fixture->jobs as $job) {
        job_queue_delete($job);
    }
    $fixture->jobs = [];
    if ($fixture->resource !== null) {
        expect(delete_resource($fixture->resource))->toBeTrue();
        $fixture->resource = null;
    }
    $fixture->environment?->cleanUp();
    $fixture->environment = null;
});

test('queues the original once across upload and preview hooks', function () use ($fixture): void {
    $ref = $fixture->resource;
    $source = video_scene_source($ref);
    expect($source['path'])->toBe($fixture->original);
    $code = 'video_scene_' . $ref . '_' . $source['signature'];

    hook('afterpreviewcreation', '', [$ref, 2, true]);
    expect(job_queue_get_jobs(job_code: $code))->toBe([]);
    hook('uploadfilesuccess', '', [$ref]);
    $jobs = job_queue_get_jobs(job_code: $code);
    $fixture->jobs = array_column($jobs, 'ref');
    expect($jobs)->toHaveCount(1);

    hook('afterpreviewcreation', '', [$ref, -1, true]);
    expect(job_queue_get_jobs(job_code: $code))->toHaveCount(1);
    expect(job_queue_get_jobs('video_scene', STATUS_ACTIVE, job_code: $code))->toHaveCount(1);
    expect(job_queue_get_jobs(job_code: $code, exclude_types: ['video_scene']))->toBe([]);
    job_queue_update($jobs[0]['ref'], [], STATUS_INPROGRESS);
    hook('afterpreviewcreation', '', [$ref, -1, true]);
    expect(job_queue_get_jobs(job_code: $code))->toHaveCount(1);
});

test('honours preview permissions and blocks description edits in external shares', function () use ($fixture): void {
    $resource = get_resource_data($fixture->resource);
    expect(video_scene_can_view($resource))->toBeTrue()
        ->and(video_scene_can_edit($resource))->toBeTrue();
    $GLOBALS['k'] = 'external-share';
    expect(video_scene_can_edit($resource))->toBeFalse();
    $GLOBALS['k'] = '';
    $GLOBALS['userpermissions'][] = 'X3_pre';
    expect(video_scene_can_view($resource))->toBeFalse()
        ->and(video_scene_can_edit($resource))->toBeFalse();
    array_pop($GLOBALS['userpermissions']);
    $GLOBALS['userpermissions'][] = 'T3_pre';
    expect(video_scene_can_view($resource))->toBeFalse()
        ->and(video_scene_can_edit($resource))->toBeFalse();
});

test('publishes scrambled previews and preserves them when a later worker fails', function () use ($fixture): void {
    /** @var ResourceSpaceBootTestCase $this */
    $python = getenv('RS_VIDEO_SCENES_PYTHON');
    if (!$python) {
        $this->markTestSkipped('Set RS_VIDEO_SCENES_PYTHON to the interpreter with the scene detector installed.');
    }
    $GLOBALS['video_scene_python'] = $python;
    $GLOBALS['video_scene_api_key'] = '';
    $GLOBALS['video_scene_search_field'] = 0;
    $GLOBALS['offline_job_delete_completed'] = false;
    $ref = $fixture->resource;
    expect(copy(testFixture('Videos/scene-cuts.mp4'), $fixture->original))->toBeTrue();

    ps_query(
        "INSERT INTO resource_scene
         (resource, start_frame, end_frame, start_time, end_time, description, manual_description, source_signature)
         VALUES (?, 0, 18, 0, 1.9, 'Recorded by editor', 1, ?),
                (?, 20, 38, 2, 3.9, 'Other original', 1, ?),
                (?, 40, 58, 4, 5.9, 'Unverified legacy caption', 1, NULL)",
        ['i', $ref, 's', video_scene_source($ref)['signature'], 'i', $ref, 's', str_repeat('0', 64), 'i', $ref]
    );
    video_scene_queue($ref);
    $source = video_scene_source($ref);
    $jobs = job_queue_get_jobs(job_code: 'video_scene_' . $ref . '_' . $source['signature']);
    $fixture->jobs = array_column($jobs, 'ref');
    expect($jobs)->toHaveCount(1);
    job_queue_run_job($jobs[0], false);
    expect((int) job_queue_get_job($jobs[0]['ref'])['status'])->toBe(STATUS_COMPLETE);

    $rows = ps_query('SELECT * FROM resource_scene WHERE resource = ? ORDER BY start_frame', ['i', $ref]);
    expect($rows)->toHaveCount(3)
        ->and($rows[0]['description'])->toBe('Recorded by editor')
        ->and((int) $rows[0]['manual_description'])->toBe(1)
        ->and(array_column($rows, 'source_signature'))->toBe(array_fill(0, 3, $source['signature']))
        ->and(array_column($rows, 'description'))->toBe(['Recorded by editor', '', '']);
    $paths = [];
    foreach ($rows as $index => $row) {
        $scene = (int) $row['ref'];
        $path = video_scene_thumbnail_path($ref, $scene);
        $paths[] = $path;
        expect((int) $row['shot_id'])->toBe($index + 1)
            ->and((float) $row['probability'])->toBeBetween(0.0, 1.0)
            ->and((int) $row['start_frame'])->toBe($index * 20)
            ->and((int) $row['end_frame'])->toBe($index * 20 + 19)
            ->and(abs((float) $row['start_time'] - $index * 2))->toBeLessThan(0.000001)
            ->and(abs((float) $row['end_time'] - ($index + 1) * 2))->toBeLessThan(0.000001)
            ->and($path)->toBeFile()->toContain('/resized/')
            ->and(basename($path))->toMatch('/_[0-9a-f]{15}\.scene\.jpg$/')
            ->and(dirname($fixture->original) . '/scene_' . $scene . '.jpg')->not->toBeFile();
    }

    $GLOBALS['video_scene_python'] = PHP_BINARY;
    $data = json_decode($jobs[0]['job_data'], true, 512, JSON_THROW_ON_ERROR);
    expect(fn () => video_scene_process($data))->toThrow(RuntimeException::class)
        ->and(ps_query('SELECT * FROM resource_scene WHERE resource = ? ORDER BY start_frame', ['i', $ref]))
        ->toBe($rows);
    foreach ($paths as $path) {
        expect($path)->toBeFile();
    }
    expect(delete_resource($ref))->toBeTrue();
    $fixture->resource = null;
    expect(ps_query('SELECT ref FROM resource_scene WHERE resource = ?', ['i', $ref]))->toBe([]);
    foreach ($paths as $path) {
        expect($path)->not->toBeFile();
    }
});

test('links a caption to a matching text node already used by another resource', function () use ($fixture): void {
    $field = $fixture->environment->field('Scene captions', index: true);
    $ref = $fixture->resource;
    $other = $fixture->environment->resource(3, 0);
    expect(update_field($ref, $field, 'earliercaption'))->toBeTrue()
        ->and(update_field($other, $field, 'sharedcaption'))->toBeTrue()
        ->and(update_field($ref, $field, 'sharedcaption'))->toBeTrue()
        ->and(get_resource_nodes($ref, $field))->toBe(get_resource_nodes($other, $field))
        ->and(get_data_by_field($ref, $field))->toBe('sharedcaption')
        ->and(array_column(do_search('sharedcaption'), 'ref'))->toEqualCanonicalizing([$ref, $other])
        ->and(do_search('earliercaption'))->toBeEmpty()
        ->and(update_field($ref, $field, 'newcaption'))->toBeTrue()
        ->and(get_data_by_field($other, $field))->toBe('sharedcaption');
});

test('blocks publication to field readers denied previews', function (string $deny) use ($fixture): void {
    $field = $fixture->environment->field('Scene captions', index: true);
    $GLOBALS['video_scene_search_field'] = $field;
    $ref = $fixture->resource;
    $fixture->environment->group('Restricted scene viewer', "f*,{$deny}");
    // Give the indexed title and unpublished caption a common prefix to trigger a search suggestion.
    $title = 'restricted' . generateRandomTestID(16);
    $caption = $title . 'caption';
    expect(update_field($ref, $GLOBALS['view_title_field'], $title))->toBeTrue();
    ps_query(
        'INSERT INTO resource_scene
            (resource, start_frame, end_frame, start_time, end_time, description, source_signature)
         VALUES (?, 0, 9, 0, 1, ?, ?)',
        ['i', $ref, 's', $caption, 's', video_scene_source($ref)['signature']]
    );
    expect(fn () => video_scene_backfill($field))->toThrow(RuntimeException::class)
        ->and(video_scene_sync_field($ref))->toBeFalse()
        ->and(get_resource_nodes($ref, $field))->toBe([])
        ->and(search_resource_ids($title, '', 0))->toBe([$ref])
        ->and(search_resource_ids($caption, '', 0))->toBe([]);
})->with(['T3_pre', 'X3_pre']);

test('only backfills verified captions and removes stale metadata after replacement', function () use ($fixture): void {
    $field = $fixture->environment->field('Scene captions', index: true);
    $GLOBALS['video_scene_search_field'] = $field;
    $ref = $fixture->resource;
    $fixture->environment->group('Restricted field viewer', "f*,f-{$field},X3_pre");
    ps_query(
        'INSERT INTO resource_scene
            (resource, start_frame, end_frame, start_time, end_time, description, source_signature)
         VALUES (?, 0, 9, 0, 1, ?, ?), (?, 10, 19, 1, 2, ?, NULL)',
        ['i', $ref, 's', 'currentcaption', 's', video_scene_source($ref)['signature'], 'i', $ref, 's', 'legacycaption']
    );
    video_scene_backfill($field);
    expect(get_data_by_field($ref, $field))->toBe('currentcaption')
        ->and(search_resource_ids('currentcaption', '', 0))->toContain($ref);
    $previous = $GLOBALS['userpermissions'];
    $GLOBALS['hidden_fields_cache'] = null;
    $GLOBALS['userpermissions'] = ['s', 'f*', "f-{$field}", 'X3_pre'];
    expect(metadata_field_view_access($field))->toBeFalse()
        ->and(search_resource_ids('currentcaption', '', 0))->toBe([]);
    $GLOBALS['userpermissions'] = $previous;
    $GLOBALS['hidden_fields_cache'] = null;
    ps_query('DELETE FROM resource_scene WHERE resource = ? AND source_signature IS NULL', ['i', $ref]);
    expect(copy(testFixture('Videos/scene-cuts.mp4'), $fixture->original))->toBeTrue();
    video_scene_on_preview_creation($ref, -1);
    $fixture->jobs = array_column(job_queue_get_jobs('video_scene', STATUS_ACTIVE), 'ref');
    expect(get_resource_nodes($ref, $field))->toBe([]);
    video_scene_backfill($field);
    expect(get_resource_nodes($ref, $field))->toBe([]);
});

test('indexes late words only for the selected field on backfill', function () use ($fixture): void {
    $field = $fixture->environment->field('Scene captions', index: true);
    $other = $fixture->environment->field('Unrelated field', index: true);
    $ref = $fixture->resource;
    // The old limit cuts through the second word, leaving the keyword count unchanged.
    $GLOBALS['node_keyword_index_chars'] = 17;
    $GLOBALS['stemming'] = false;
    $text = 'foreground sunsetorchard';
    expect(update_field($ref, $field, $text))->toBeTrue()
        ->and(update_field($ref, $other, $text))->toBeTrue();
    $matches = static fn(int $id): int => (int) ps_value(
        'SELECT COUNT(*) AS value FROM node_keyword nk JOIN keyword k ON k.ref = nk.keyword
         JOIN node n ON n.ref = nk.node WHERE n.resource_type_field = ? AND k.keyword = ?',
        ['i', $id, 's', 'sunsetorchard'],
        0
    );
    $node = get_resource_nodes($ref, $field)[0];
    $indexed = ps_array(
        'SELECT k.keyword AS value FROM node_keyword nk JOIN keyword k ON k.ref = nk.keyword WHERE nk.node = ?',
        ['i', $node]
    );
    expect($indexed)->toContain('sunset')->toHaveCount(count(split_keywords($text, true, null)))
        ->and($matches($field))->toBe(0);
    ps_query(
        'INSERT INTO resource_scene
            (resource, start_frame, end_frame, start_time, end_time, description, source_signature)
         VALUES (?, 0, 9, 0, 1, ?, ?)',
        ['i', $ref, 's', $text, 's', video_scene_source($ref)['signature']]
    );
    $GLOBALS['video_scene_search_field'] = $field;
    hook('custom_config_post', '', [['single_ftype_select', 'video_scene_search_field'], [], false, $field]);
    expect(job_queue_get_jobs('video_scene', STATUS_ACTIVE))->toBe([]);
    $GLOBALS['offline_job_delete_completed'] = false;
    hook('custom_config_post', '', [['single_ftype_select', 'video_scene_search_field'], [], false, 0]);
    $jobs = job_queue_get_jobs('video_scene', STATUS_ACTIVE);
    $fixture->jobs = array_column($jobs, 'ref');
    expect($jobs)->toHaveCount(1);
    job_queue_run_job($jobs[0], false);
    expect((int) job_queue_get_job($jobs[0]['ref'])['status'])->toBe(STATUS_COMPLETE)
        ->and($matches($field))->toBe(1);
    iterator_to_array(reindex_field_nodes(get_field($field)));
    expect($matches($field))->toBe(1)->and($matches($other))->toBe(0)
        ->and(array_column(do_search('sunsetorchard'), 'ref'))->toEqual([$ref]);
    $GLOBALS['userpermissions'][] = "F{$field}";
    expect(video_scene_sync_field($ref))->toBeFalse();
    array_pop($GLOBALS['userpermissions']);
    $GLOBALS['plugins'] = array_values(array_diff($GLOBALS['plugins'], ['video_scenes']));
    $GLOBALS['hook_cache'] = [];
    iterator_to_array(reindex_field_nodes(get_field($field)));
    expect($matches($field))->toBe(0);
    $GLOBALS['plugins'] = get_global_plugin_names();
    $GLOBALS['hook_cache'] = [];
});

test('retains partial jobs and retries only missing captions', function () use ($fixture): void {
    $ref = $fixture->resource;
    $GLOBALS['offline_job_delete_completed'] = true;
    $GLOBALS['video_scene_api_key'] = 'fixture-placeholder';
    $GLOBALS['video_scene_search_field'] = $fixture->environment->field('Retry captions', index: true);
    $worker = tempnam(sys_get_temp_dir(), 'rs_scene_test_');
    try {
        // Simulate a worker with one intermittent failure, rejecting duplicate requests.
        file_put_contents($worker, <<<'PYTHON'
            #!/usr/bin/python3
            import json, sys
            request = json.load(sys.stdin)
            scenes = request["scenes"]
            assert request["mode"] == "descriptions"
            assert [s["shot_id"] for s in scenes] in ([2, 3], [3])
            for scene in scenes:
                fail = len(scenes) == 2 and scene["shot_id"] == 3
                scene["description"] = "" if fail else "Shot " + str(scene["shot_id"])
            json.dump({"scenes": scenes, "diagnostic": "Scene 3 (Realtime): TimeoutError"}, sys.stdout)
            PYTHON);
        chmod($worker, 0700);
        $GLOBALS['video_scene_python'] = $worker;
        ps_query(
            "INSERT INTO resource_scene (resource, start_frame, end_frame, start_time, end_time, description)
             VALUES (?, 0, 9, 0, 1, 'Existing'), (?, 10, 19, 1, 2, ''), (?, 20, 29, 2, 3, '')",
            ['i', $ref, 'i', $ref, 'i', $ref]
        );
        ps_query(
            'UPDATE resource_scene SET source_signature = ? WHERE resource = ?',
            ['s', video_scene_source($ref)['signature'], 'i', $ref]
        );
        $id = job_queue_add('video_scene', [
            'resource' => $ref, 'signature' => video_scene_source($ref)['signature'], 'retry_descriptions' => true,
        ]);
        $fixture->jobs[] = $id;
        job_queue_run_job(job_queue_get_job($id), false);
        $job = job_queue_get_job($id);
        expect((int) $job['status'])->toBe(STATUS_COMPLETE)
            ->and(hook('job_status_label', '', [$job]))->toContain('2 of 3')
            ->and($job['job_data'])->toContain('TimeoutError')
            ->and(get_data_by_field($ref, $GLOBALS['video_scene_search_field']))->toBe("Existing\nShot 2");
        job_queue_update($id, [], STATUS_ACTIVE);
        job_queue_run_job(job_queue_get_job($id), false);
        expect(job_queue_get_job($id))->toBe([])
            ->and(get_data_by_field($ref, $GLOBALS['video_scene_search_field']))->toBe("Existing\nShot 2\nShot 3");
        $fixture->jobs = [];
    } finally {
        unlink($worker);
    }
});

test('keeps failed job diagnostics and omits credentials', function () use ($fixture): void {
    $GLOBALS['video_scene_api_key'] = 'fixture-placeholder';
    $GLOBALS['video_scene_model'] = '';
    $id = job_queue_add('video_scene', [
        'resource' => $fixture->resource,
        'signature' => video_scene_source($fixture->resource)['signature'],
    ]);
    $fixture->jobs[] = $id;
    job_queue_run_job(job_queue_get_job($id), false);
    $job = job_queue_get_job($id);
    expect((int) $job['status'])->toBe(STATUS_ERROR)
        ->and($job['job_data'])->toContain('Invalid video scene configuration')
        ->not->toContain($GLOBALS['video_scene_api_key']);
});

test('preserves captions across checksum updates and archives unverified edits', function () use ($fixture): void {
    $ref = $fixture->resource;
    $dir = video_scene_workspace();
    $fixture->environment->onCleanup(static fn () => rcRmdir($dir, allowed_root: sys_get_temp_dir()));
    $worker = $dir . '/detector';
    file_put_contents($worker, <<<'PYTHON'
        #!/usr/bin/python3
        import json, sys, shutil
        request = json.load(sys.stdin)
        shutil.copyfile(request["thumbnail"], request["directory"] + "/thumb_0.jpg")
        json.dump({"scenes": [{"shot_id": 1, "probability": 1, "start_frame": 0, "end_frame": 29,
                               "start_time": 0, "end_time": 3, "description": ""}]}, sys.stdout)
        PYTHON);
    chmod($worker, 0700);
    $GLOBALS['video_scene_python'] = $worker;
    $GLOBALS['video_scene_search_field'] = 0;
    $request = ['thumbnail' => $dir . '/input.jpg', 'directory' => $dir];
    imagejpeg(imagecreatetruecolor(100, 80), $request['thumbnail']);
    $source = video_scene_source($ref);
    ps_query(
        "INSERT INTO resource_scene
         (resource, start_frame, end_frame, start_time, end_time, description, manual_description, source_signature)
         VALUES (?, 0, 9, 0, 1, 'Original caption', 1, ?), (?, 10, 19, 1, 2, 'Legacy edit', 1, NULL)",
        ['i', $ref, 's', $source['signature'], 'i', $ref]
    );
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    expect(generate_file_checksum($ref, 'mp4', true))->toBeTrue();
    expect(video_scene_source($ref)['signature'])->toBe($source['signature']);
    touch($fixture->original, time() - 60);
    expect(video_scene_source($ref)['signature'])->toBe($source['signature']);
    video_scene_publish($ref, $source, $request, $dir, null);
    $active = 'SELECT description AS value FROM resource_scene WHERE resource = ?';
    $archive = 'SELECT description AS value FROM resource_scene_recovery WHERE resource = ? ORDER BY scene';
    expect(ps_array($active, ['i', $ref]))->toBe(['Original caption'])
        ->and(ps_array($archive, ['i', $ref]))->toBe(['Legacy edit']);

    expect(copy(testFixture('Videos/scene-cuts.mp4'), $fixture->original))->toBeTrue();
    $replacement = video_scene_source($ref);
    expect($replacement['signature'])->not->toBe($source['signature']);
    video_scene_publish($ref, $replacement, $request, $dir, null);
    expect(ps_array($active, ['i', $ref]))->toBe([''])
        ->and(ps_array($archive, ['i', $ref]))->toBe(['Legacy edit', 'Original caption']);
    expect(delete_resource($ref))->toBeTrue();
    $fixture->resource = null;
    expect(ps_array($archive, ['i', $ref]))->toBe([]);
});
