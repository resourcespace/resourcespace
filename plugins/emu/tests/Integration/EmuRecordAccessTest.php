<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('limits EMu details to administrators and the mapped visible resource', function (): void {
    require_once dirname(__DIR__, 2) . '/hooks/view.php';
    $fixtures = new IntegrationFixtures(['emu_irn_field', 'emu_resource_types', 'plugins', 'userpermissions']);
    try {
        $fixtures->plugin('emu');
        $field = $fixtures->field('IRN ' . generateRandomTestID(8));
        $ref = $fixtures->resource(1, 0);
        expect(update_field($ref, $field, '123'))->toBeTrue();
        $GLOBALS['emu_irn_field'] = $field;
        $GLOBALS['emu_resource_types'] = [1];
        expect(set_plugin_config('emu', ['emu_irn_field' => $field, 'emu_resource_types' => [1]]))->toBeTrue();
        $id = generateRandomTestID(8);
        $staff = $fixtures->user('emu_staff' . $id, $fixtures->group('EMu ' . $id, 's,g,f*,t'));
        $admin = $fixtures->user('emu_admin' . $id, 3);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url]);
        $path = '/plugins/emu/pages/emu_object_details.php?ref=' . $ref . '&irn=';
        expect($server->request($path . '123', headers: $server->signInFixtureUser($staff))['status'])->toBe(403)
            ->and($server->request($path . '456', headers: $server->signInFixtureUser($admin))['status'])->toBe(403);

        setup_user(get_user($admin));
        $GLOBALS["plugins"][] = "emu";
        expect(emu_visible_irn($ref))->toBe(123);
        $html = cast_echo_to_string(HookEmuViewRenderfield(...), [
            ['ref' => $field, 'value' => '123', 'title' => '<marker>'], get_resource_data($ref),
        ]);
        expect($html)->toContain('&lt;marker&gt;', 'irn=123');
        $GLOBALS['userpermissions'][] = 'f-' . $field;
        expect(emu_visible_irn($ref))->toBeNull();
    } finally {
        $fixtures->cleanUp();
    }
});
