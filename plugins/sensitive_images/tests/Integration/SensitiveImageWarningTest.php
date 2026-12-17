<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

it('keeps the blur but withholds a private sensitivity reason', function (): void {
    require_once dirname(__DIR__, 2) . '/hooks/view.php';
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'resource', 'sensitive_images_field', 'sensitive_images_blur_level',
        'image_preview_zoom', 'lang',
    ]);
    try {
        register_plugin_language('sensitive_images');
        $field = $fixtures->field('Sensitivity reason', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
        $GLOBALS['sensitive_images_field'] = $field;
        $GLOBALS['sensitive_images_blur_level'] = 3;
        $GLOBALS['resource'] = get_resource_data($fixtures->resource(1, 0));
        $GLOBALS['resource']['field' . $field] = 'Private reason';
        $render = static fn () => cast_echo_to_string(HookSensitive_imagesViewReplacepreviewlink(...), ['']);
        $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
        expect($render())->toContain('Private reason');
        $GLOBALS['userpermissions'][] = 'f-' . $field;
        expect($render())->toContain('blur(', $GLOBALS['lang']['sensitive_images_warning'])
            ->not->toContain('Private reason');
    } finally {
        $fixtures->cleanUp();
    }
});
