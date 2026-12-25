<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

require_once dirname(__DIR__, 2) . '/include/video_scene_functions.php';

$fixture = new class () {
    public array $plugins = [];
    public array $config = [];
    public int $field = 0;
    public bool $activated = false;
    public ?int $resource = null;
    public string $legacy_thumbnail = '';
    public string $original_description = '<img src=x onerror="window.sceneXss=true">';
};

beforeAll(function () use ($fixture): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixture->plugins = $GLOBALS['plugins'];
    if (!is_plugin_activated('video_scenes')) {
        $fixture->activated = activate_plugin('video_scenes');
        expect($fixture->activated)->toBeTrue();
    }
    $fixture->config = get_plugin_config('video_scenes') ?? [];
    $fixture->field = create_resource_type_field('Video scene search', index: true);
    CheckDBStruct('plugins/video_scenes/dbstruct');
});

afterEach(function () use ($fixture): void {
    if ($fixture->resource === null) {
        return;
    }
    video_scene_delete_resource($fixture->resource);
    $previous_state = $GLOBALS['resource_deletion_state'];
    $GLOBALS['resource_deletion_state'] = null;
    try {
        expect(delete_resource($fixture->resource))->toBeTrue();
    } finally {
        $GLOBALS['resource_deletion_state'] = $previous_state;
        $fixture->resource = null;
    }
});

afterAll(function () use ($fixture): void {
    set_plugin_config('video_scenes', $fixture->config);
    delete_resource_type_field($fixture->field);
    if ($fixture->activated) {
        deactivate_plugin('video_scenes');
    }
    $GLOBALS['plugins'] = $fixture->plugins;
});

test('migrates thumbnails and synchronises edits in the resource view', function (bool $dark) use ($fixture): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $ref = create_resource(3, 0, user: 1, file_extension: 'mp4');
    expect((int) $ref)->toBeGreaterThan(0);
    $fixture->resource = (int) $ref;
    $original = get_resource_path($ref, true, '', true, 'mp4');
    expect(copy(testFixture('Videos/short_5seconds.mp4'), $original))->toBeTrue();
    expect(copy($original, get_resource_path($ref, true, 'pre', true, 'mp4')))->toBeTrue();
    ps_query(
        'INSERT INTO resource_scene
            (resource, start_frame, end_frame, start_time, end_time, description, source_signature)
         VALUES (?, 10, 19, 1, 2, ?, ?)',
        ['i', $ref, 's', $fixture->original_description, 's', video_scene_source($ref)['signature']]
    );
    $scene = (int) sql_insert_id();
    // The same scene must remain visible and editable after offline checksum maintenance.
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    expect(generate_file_checksum($ref, 'mp4', true))->toBeTrue();
    $fixture->legacy_thumbnail = dirname($original) . '/scene_' . $scene . '.jpg';
    $thumbnail = imagecreatetruecolor(320, 180);
    expect($thumbnail)->toBeInstanceOf(GdImage::class);
    expect(imagejpeg($thumbnail, $fixture->legacy_thumbnail))->toBeTrue();

    set_plugin_config('video_scenes', ['video_scene_search_field' => $fixture->field]);
    $login = visit($this->browserUrl('/login.php'), ['colorScheme' => $dark ? 'dark' : 'light']);
    $page = new BrowserPage($this->loginAsAdmin($login));
    $page->resize($dark ? 390 : 1440, 900);
    $description = '.video-scene-description-text';
    $form = '.video-scene-description-form';
    $page->openAndWaitFor($this->browserUrl('/pages/view.php?ref=' . $ref), '.video-scene-panel')
        ->assertSeeIn($description, $fixture->original_description)
        ->assertScript('window.sceneXss === undefined');

    $thumbnail_response = $page->script(<<<'JS'
        (async () => {
            const image = document.querySelector('.video-scene-thumbnail');
            image.scrollIntoView();
            const response = await fetch(image.src);
            return [response.status, response.headers.get('content-type')];
        })()
        JS);
    expect($thumbnail_response)->toBe([200, 'image/jpeg']);
    expect(video_scene_thumbnail_path($ref, $scene))->toBeFile()
        ->and($fixture->legacy_thumbnail)->not->toBeFile();
    $page->assertVisible('.video-scene-time');
    expect($page->script(<<<'JS'
        (() => {
            const panel = document.querySelector('.video-scene-panel');
            const buttons = [...panel.querySelectorAll('.video-scene-play')];
            const video = document.querySelector('video');
            buttons.forEach(button => button.dataset.start = String(video.duration));
            video.dispatchEvent(new Event('durationchange'));
            const hidden = buttons.every(button => button.disabled && button.getClientRects().length === 0);
            buttons.forEach(button => button.dataset.start = '1');
            video.dispatchEvent(new Event('durationchange'));
            return [hidden, buttons.every(button => !button.disabled)];
        })()
        JS))->toBe([true, true]);
    $page->click('.video-scene-thumbnail-button');
    $page->assertScript(<<<'JS'
        (() => {
            const id = document.querySelector('.video-scene-panel').dataset.playerId;
            return window.videojs.getPlayer(id)?.currentTime() >= 1;
        })()
        JS);

    $invalid_requests = $page->script(<<<'JS'
        (async () => {
            const form = document.querySelector('.video-scene-description-form');
            const data = new FormData(form);
            data.set('description', 'This must never be saved');
            const withoutToken = new FormData(form);
            withoutToken.set('description', 'This must never be saved');
            for (const key of withoutToken.keys()) {
                if (!['ref', 'scene', 'ajax', 'description'].includes(key)) {
                    withoutToken.delete(key);
                }
            }
            const get = await fetch(form.action);
            const noToken = await fetch(form.action, {method: 'POST', body: withoutToken});
            const badData = new FormData(form);
            for (const key of badData.keys()) {
                if (!withoutToken.has(key)) {
                    badData.set(key, 'invalid');
                }
            }
            const badToken = await fetch(form.action, {method: 'POST', body: badData});
            data.set('scene', '2147483647');
            const missing = await fetch(form.action, {method: 'POST', body: data});
            return [
                get.status, (await get.json()).error.status,
                noToken.status, badToken.status, missing.status, (await missing.json()).status,
            ];
        })()
        JS);
    expect($invalid_requests)->toBe([405, 405, 400, 400, 404, 'fail']);
    expect(ps_value('SELECT description AS value FROM resource_scene WHERE ref = ?', ['i', $scene], ''))
        ->toBe($fixture->original_description);

    $edited = '<script>window.sceneXss=true</script> Edited scene';
    if ($dark) {
        $edited .= str_repeat(' text', 3600);
    }
    $edit = '.video-scene-edit';
    $page->click($edit)
        ->fill($form . ' textarea', 'Unsaved text')
        ->click('.video-scene-edit-cancel')
        ->click($edit)
        ->assertValue($form . ' textarea', $fixture->original_description)
        ->fill($form . ' textarea', $edited)
        ->click($form . ' button[type=submit]')
        ->assertSeeIn($description, $edited)
        ->assertScript('window.sceneXss === undefined');
    expect(ps_value('SELECT description AS value FROM resource_scene WHERE ref = ?', ['i', $scene], ''))->toBe($edited);

    expect(get_data_by_field($ref, $fixture->field))->toContain('Edited scene');
    $page->resize(1440, 900);
    $view_url = encode_js_value($this->browserUrl('/pages/view.php?ref=' . $ref));
    $page->script("ModalLoad({$view_url})");
    // The previous view stays visible until the new overlay replaces it.
    $page->waitForAjax()
        ->assertSeeIn('#viewoverlay ' . $description, $edited)
        ->click('#viewoverlay ' . $edit)
        ->fill('#viewoverlay ' . $form . ' textarea', '')
        ->click('#viewoverlay ' . $form . ' button[type=submit]')
        ->assertSeeIn('#viewoverlay ' . $description, 'No description available');
    expect(ps_value('SELECT description AS value FROM resource_scene WHERE ref = ?', ['i', $scene], null))->toBe('');
    expect(get_data_by_field($ref, $fixture->field))->toBe('');
})->with([false, true]);

test('tests the connection and queues a backfill on a valid autosave', function (bool $dark) use ($fixture): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    set_plugin_config('video_scenes', []);
    $login = visit($this->browserUrl('/login.php'), ['colorScheme' => $dark ? 'dark' : 'light']);
    $page = new BrowserPage($this->loginAsAdmin($login));
    $page->resize($dark ? 390 : 1440, 900);
    $timeout = 'input[name=video_scene_timeout]';
    $page->openAndWaitFor($this->browserUrl('/plugins/video_scenes/pages/setup.php'), $timeout);
    $page->page()->locator('#video-scene-test')->hover();
    $page->page()->locator('#video-scene-test')->focus();
    $page->assertScript("document.activeElement.id === 'video-scene-test'");
    $page->click('#video-scene-test')->assertSeeIn('#video-scene-result', 'Enter an OpenAI API key');
    $result = $page->script(<<<'JS'
        (async () => {
            const form = document.querySelector('input[name=video_scene_timeout]').form;
            const data = new FormData(form);
            data.set('save', '1');
            data.set('video_scene_timeout', '1');
            const response = await fetch(form.action, {method: 'POST', body: data});
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            return [response.status, page.querySelector('.FormError[role=alert]') !== null];
        })()
        JS);
    expect($result)->toBe([400, true]);
    $page->select('#video_scene_search_field', (string) $fixture->field);
    $page->page()->locator('[data-plugin-setup-form]:text-is("Saved")')->waitFor(['state' => 'visible']);
    $jobs = job_queue_get_jobs('video_scene', STATUS_ACTIVE);
    $backfills = array_filter($jobs, static fn($job) => isset(json_decode($job['job_data'], true)['backfill_field']));
    foreach ($backfills as $job) {
        job_queue_delete($job['ref']);
    }
    expect($backfills)->toHaveCount(1);
})->with([false, true]);
