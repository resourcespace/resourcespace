<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\Support\QueuedPluginJob;

it('applies returned keyword and face annotations only to configured resource types', function (): void {
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Google Vision upload previews require ImageMagick.');
    }
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $fixtures = new IntegrationFixtures([
        'debug_log', 'debug_log_location', 'use_error_exception',
        'plugins', 'hook_cache', 'valid_upload_paths', 'offline_job_queue', 'upload_then_process',
        'enable_thumbnail_creation_on_upload', 'image_alternatives', 'google_vision_blocked_by_script',
        'google_vision_restypes', 'google_vision_api_key', 'google_vision_label_field', 'google_vision_face_detect_field',
        'google_vision_features', 'google_vision_face_detect_fullface', 'google_vision_face_detect_verbose',
        'google_vision_translation_api_key', 'google_vision_autotitle',
    ]);
    try {
        $fixtures->plugin('google_vision');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        $GLOBALS['plugins'] = array_unique([...$GLOBALS['plugins'], 'google_vision']);
        $GLOBALS['hook_cache'] = [];
        require_once dirname(__DIR__, 2) . '/hooks/all.php';
        $labels = $fixtures->field('Detected labels', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
        $faces = $fixtures->field('Face bounds');
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $GLOBALS['google_vision_api_key'] = $server->url . '/plugins/google_vision/tests/Fixtures/annotations.php';
        $GLOBALS['google_vision_label_field'] = $labels;
        $GLOBALS['google_vision_restypes'] = [1];
        $GLOBALS['google_vision_features'] = ['LABEL_DETECTION'];
        $GLOBALS['google_vision_face_detect_field'] = $faces;
        $GLOBALS['google_vision_face_detect_fullface'] = false;
        $GLOBALS['google_vision_face_detect_verbose'] = false;
        $GLOBALS['google_vision_translation_api_key'] = '';
        $GLOBALS['google_vision_autotitle'] = false;
        $source = testFixture('Images/image_1.jpg');
        $GLOBALS['valid_upload_paths'][] = dirname($source);
        $GLOBALS['offline_job_queue'] = false;
        $GLOBALS['upload_then_process'] = false;
        $GLOBALS['enable_thumbnail_creation_on_upload'] = true;
        $GLOBALS['image_alternatives'] = [];
        $GLOBALS['google_vision_blocked_by_script'] = false;
        $file = tmpfile();
        expect($file)->toBeResource();
        $fixtures->onCleanup(static fn () => fclose($file));
        $GLOBALS['debug_log_location'] = stream_get_meta_data($file)['uri'];
        $GLOBALS['debug_log'] = true;
        foreach ([2, 1] as $type) {
            $ref = $fixtures->resource($type, 0);
            expect(upload_file($ref, no_exif: true, file_path: $source, deletesource: false))->toBeTrue()
                ->and(get_resource_path($ref, true, 'pre', false, 'jpg'))->toBeFile();
            $nodes = get_resource_nodes($ref, $labels);
            $names = array_column(get_nodes_by_refs($nodes), 'name');
            if ($type === 2) {
                expect($names)->toBeEmpty()->and((string) get_data_by_field($ref, $faces))->toBe('');
            } else {
                expect($names)->toEqualCanonicalizing(['Catalogue', 'Shelf'])
                    ->and(get_data_by_field($ref, $faces))->toContain('{x:11,y:22}{x:33,y:44}');
            }
        }
        $GLOBALS['debug_log'] = false;
        $preview = file_get_contents(get_resource_path($ref, true, 'pre', false, 'jpg'));
        expect(file_get_contents($GLOBALS['debug_log_location']))->not->toBeEmpty()
            ->not->toContain(substr(base64_encode($preview), 0, 64));
        // The submitted collection explicitly includes this resource even though its type is excluded by default.
        $ref = $fixtures->resource(2, 0);
        expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, 'pre', true)))->toBeTrue();
        $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Vision job ' . $ref);
        expect(add_resource_to_collection($ref, $collection))->toBeTrue();
        $settings = array_intersect_key($GLOBALS, array_flip([
            'google_vision_api_key', 'google_vision_label_field', 'google_vision_restypes', 'google_vision_features',
            'google_vision_face_detect_field', 'google_vision_face_detect_fullface',
            'google_vision_face_detect_verbose',
            'google_vision_translation_api_key', 'google_vision_autotitle',
        ]));
        $jobs = new QueuedPluginJob($fixtures, $server);
        $log = $jobs->run(
            'google_vision',
            'process_gv_existing',
            ['collection_refs' => (string) $collection],
            $settings,
            'Processing resource #' . $ref,
            static fn () => ps_query(
                'SELECT ref FROM resource WHERE ref = ? FOR UPDATE',
                ['i', $ref]
            )
        );
        expect($log)->toContain('....completed', '[PROGRESS] 100%')->not->toContain('[ERROR]')
            ->and(array_column(get_nodes_by_refs(get_resource_nodes($ref, $labels)), 'name'))
            ->toEqualCanonicalizing(['Catalogue', 'Shelf'])
            ->and(get_data_by_field($ref, $faces))->toContain('{x:11,y:22}{x:33,y:44}');
    } finally {
        $fixtures->cleanUp();
    }
});
