<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

it('requires access to the MuseumPlus resource, identifier and every mapped field', function (): void {
    require_once dirname(__DIR__, 2) . '/include/museumplus_functions.php';
    $fixtures = new IntegrationFixtures([
        'plugins', 'userpermissions', 'museumplus_modules_saved_config', 'museumplus_module_name_field', 'debug_log',
    ]);
    try {
        $uid = $fixtures->field('Object ID', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
        $field = $fixtures->field('Private note', 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
        $ref = $fixtures->resource(1, 0);
        expect(update_field($ref, $uid, '527'))->toBeTrue()
            ->and(update_field($ref, $field, 'Private object details'))->toBeTrue();

        $GLOBALS['debug_log'] = false;
        $GLOBALS['plugins'][] = 'museumplus';
        $GLOBALS['museumplus_module_name_field'] = 0;
        $GLOBALS['museumplus_modules_saved_config'] = plugin_encode_complex_configs([1 => [
            'module_name' => 'Object', 'rs_uid_field' => $uid, 'field_mappings' => [['rs_field' => $field]],
        ]]);
        $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 't'];
        expect(mplus_visible_association($ref)[$ref]['field_values'][$field])->toBe('Private object details');
        foreach ([$uid, $field] as $hidden) {
            $GLOBALS['userpermissions'][] = 'f-' . $hidden;
            expect(mplus_visible_association($ref))->toBeEmpty();
            array_pop($GLOBALS['userpermissions']);
        }
        array_pop($GLOBALS['userpermissions']);
        expect(mplus_visible_association($ref))->toBeEmpty();
    } finally {
        $fixtures->cleanUp();
    }
});
