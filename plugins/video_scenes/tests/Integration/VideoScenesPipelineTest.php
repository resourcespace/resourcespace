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
        'resource_deletion_state', 'resource_access_cache', 'userpermissions', 'k',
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
         (resource, start_frame, end_frame, start_time, end_time, description, manual_description)
         VALUES (?, 0, 18, 0, 1.9, 'Recorded by editor', 1)",
        ['i', $ref]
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
        ->and((int) $rows[0]['manual_description'])->toBe(1);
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

test('indexes late words only for the selected field on backfill', function () use ($fixture): void {
    $field = $fixture->environment->field('Scene captions', index: true);
    $other = $fixture->environment->field('Unrelated field', index: true);
    $ref = $fixture->resource;
    $text = str_repeat('foreground ', 55) . 'sunsetorchard';
    expect(update_field($ref, $field, $text))->toBeTrue()
        ->and(update_field($ref, $other, $text))->toBeTrue();
    $matches = static fn(int $id): int => (int) ps_value(
        'SELECT COUNT(*) AS value FROM node_keyword nk JOIN keyword k ON k.ref = nk.keyword
         JOIN node n ON n.ref = nk.node WHERE n.resource_type_field = ? AND k.keyword = ?',
        ['i', $id, 's', 'sunsetorchard'],
        0
    );
    expect($matches($field))->toBe(0);
    ps_query(
        'INSERT INTO resource_scene (resource, start_frame, end_frame, start_time, end_time, description)
         VALUES (?, 0, 9, 0, 1, ?)',
        ['i', $ref, 's', $text]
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
