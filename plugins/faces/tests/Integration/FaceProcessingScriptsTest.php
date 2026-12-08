<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestScript;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\Support\QueuedPluginJob;

it('detects faces then tags only resources in the selected collection', function (bool $queued): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('faces');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        // The detector scans every pending image. Temporarily exclude unrelated records from the fixture service.
        foreach ([null, 0] as $previous) {
            $pending = ps_array(
                'SELECT ref AS value FROM resource WHERE has_image = 1 AND faces_processed <=> ?',
                ['i', $previous]
            );
            if ($pending === []) {
                continue;
            }
            $where = ' WHERE ref IN (' . ps_param_insert(count($pending)) . ')';
            $params = ps_param_fill($pending, 'i');
            $fixtures->onCleanup(static fn () => ps_query(
                'UPDATE resource SET faces_processed = ?' . $where,
                array_merge(['i', $previous], $params)
            ));
            ps_query('UPDATE resource SET faces_processed = 1' . $where, $params);
        }
        $field = $fixtures->field('Recognised person', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
        $node = set_node(null, $field, 'Test sitter', null, 10);
        $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Face tagging selection');
        $refs = [];
        for ($i = 0; $i < 2; $i++) {
            $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
            expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue();
            ps_query('UPDATE resource SET has_image = 1, faces_processed = 0 WHERE ref = ?', ['i', $ref]);
            $refs[] = $ref;
        }
        $fixtures->onCleanup(static fn () => ps_query(
            'DELETE FROM resource_face WHERE resource IN (?, ?)',
            ps_param_fill($refs, 'i')
        ));
        expect(add_resource_to_collection($refs[0], $collection))->toBeTrue();
        $directory = get_temp_dir(false, 'face-service-' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => rcRmdir($directory));
        $detection = ['bbox' => [10, 10, 80, 90], 'det_score' => 0.98, 'embedding' => array_fill(0, 512, 0.125)];
        file_put_contents($directory . '/extract_faces', json_encode([$detection], JSON_THROW_ON_ERROR));
        file_put_contents($directory . '/find_similar_faces', json_encode([['node' => $node]], JSON_THROW_ON_ERROR));
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $settings = [
            'faces_service_endpoint' => $server->url . substr($directory, strlen(RESOURCESPACE_BASE_PATH)),
            'faces_confidence_threshold' => 0.7, 'faces_tag_threshold' => 0.5,
            'userref' => $GLOBALS['userref'], 'userpermissions' => $GLOBALS['userpermissions'],
        ];
        if ($queued) {
            $jobs = new QueuedPluginJob($fixtures, $server);
            $line = 'Detecting faces for resource #' . $refs[1];
            $log = $jobs->run('faces', 'faces_detect', [], $settings, $line, static fn () => ps_query(
                'SELECT ref FROM resource WHERE ref = ? FOR UPDATE',
                ['i', $refs[1]]
            ));
            expect($log)->toContain('[PROGRESS] 100%', '....completed')->not->toContain('[ERROR]');
        } else {
            LocalTestScript::run('plugins/faces/scripts/faces_detect.php', $settings);
        }
        $tag = static fn (int $ref): array => ps_query('SELECT node FROM resource_face WHERE resource = ?', ['i', $ref]);
        expect($tag($refs[0]))->toBe([['node' => null]])->and($tag($refs[1]))->toBe([['node' => null]]);
        if ($queued) {
            $log = $jobs->run(
                'faces',
                'faces_tag',
                ['collection_refs' => (string) $collection],
                $settings,
                'Tagging faces for resource #' . $refs[0],
                static fn () => ps_query(
                    'SELECT ref FROM resource_face WHERE resource = ? FOR UPDATE',
                    ['i', $refs[0]]
                )
            );
            expect($log)->toContain('[PROGRESS] 100%', '....completed')
                ->not->toContain('[ERROR]', 'resource #' . $refs[1]);
        } else {
            LocalTestScript::run('plugins/faces/scripts/faces_tag.php', $settings, ['-c' . $collection]);
        }
        expect((int) $tag($refs[0])[0]['node'])->toBe($node)->and($tag($refs[1]))->toBe([['node' => null]])
            ->and(array_map('intval', get_resource_nodes($refs[0], $field)))->toBe([$node])
            ->and(get_resource_nodes($refs[1], $field))->toBeEmpty();
    } finally {
        $fixtures->cleanUp();
    }
})->with(['standalone commands' => false, 'user-triggered jobs' => true]);
