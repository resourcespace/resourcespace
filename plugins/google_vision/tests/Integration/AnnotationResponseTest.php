<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('applies returned keyword and face annotations only to configured resource types', function (): void {
    $fixtures = new IntegrationFixtures([
        'google_vision_restypes', 'google_vision_api_key', 'google_vision_label_field', 'google_vision_face_detect_field',
        'google_vision_features', 'google_vision_face_detect_fullface', 'google_vision_face_detect_verbose',
        'google_vision_translation_api_key', 'google_vision_autotitle',
    ]);
    try {
        $fixtures->plugin('google_vision');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        require_once dirname(__DIR__, 2) . '/hooks/all.php';
        $labels = $fixtures->field('Detected labels', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
        $faces = $fixtures->field('Face bounds');
        $temp = get_temp_dir(false, 'vision-' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => rcRmdir($temp));
        $response = $temp . '/annotations.json';
        $data = ['responses' => [[
            'labelAnnotations' => [['description' => 'catalogue'], ['description' => 'shelf']],
            'faceAnnotations' => [['fdBoundingPoly' => ['vertices' => [['x' => 11, 'y' => 22], ['x' => 33, 'y' => 44]]]]],
        ]]];
        file_put_contents($response, json_encode($data, JSON_THROW_ON_ERROR));
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $GLOBALS['google_vision_api_key'] = $server->url . substr($response, strlen(RESOURCESPACE_BASE_PATH));
        $GLOBALS['google_vision_label_field'] = $labels;
        $GLOBALS['google_vision_restypes'] = [1];
        $GLOBALS['google_vision_features'] = ['LABEL_DETECTION'];
        $GLOBALS['google_vision_face_detect_field'] = $faces;
        $GLOBALS['google_vision_face_detect_fullface'] = false;
        $GLOBALS['google_vision_face_detect_verbose'] = false;
        $GLOBALS['google_vision_translation_api_key'] = '';
        $GLOBALS['google_vision_autotitle'] = false;
        foreach ([2, 1] as $type) {
            $ref = $fixtures->resource($type, 0);
            expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, 'pre')))->toBeTrue();
            HookGoogle_visionAllAfterpreviewcreation($ref, -1);
            $nodes = get_resource_nodes($ref, $labels);
            $names = array_column(get_nodes_by_refs($nodes), 'name');
            if ($type === 2) {
                expect($names)->toBeEmpty()->and((string) get_data_by_field($ref, $faces))->toBe('');
            } else {
                expect($names)->toEqualCanonicalizing(['Catalogue', 'Shelf'])
                    ->and(get_data_by_field($ref, $faces))->toContain('{x:11,y:22}{x:33,y:44}');
            }
        }
    } finally {
        $fixtures->cleanUp();
    }
});
