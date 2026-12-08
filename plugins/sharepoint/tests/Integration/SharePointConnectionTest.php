<?php

declare(strict_types=1);

use Montala\ResourceSpace\Plugins\SharePoint\GraphClient;
use Montala\ResourceSpace\Plugins\SharePoint\GraphException;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

require_once dirname(__DIR__, 2) . '/include/bootstrap.php';

it('reports the last credential test for the current application', function () {
    $fixtures = new IntegrationFixtures(['sharepoint_tenant_id', 'sharepoint_client_id', 'lang']);
    $saved = get_sysvar('sharepoint_last_connection_test');
    $fixtures->onCleanup(static fn() => set_sysvar('sharepoint_last_connection_test', $saved ?: null));
    $graph = new class extends GraphClient {
        public bool $allowed = false;

        public function __construct()
        {
        }

        public function authenticate(): void
        {
            if (!$this->allowed) {
                throw new GraphException('Microsoft Entra rejected the application credentials.', 401);
            }
        }
    };
    try {
        $GLOBALS['lang']['sharepoint_connected'] = 'Microsoft Entra accepted the application credentials.';
        $GLOBALS['sharepoint_tenant_id'] = 'test-tenant';
        $GLOBALS['sharepoint_client_id'] = 'first-app';
        expect(fn() => sharepoint_test_connection($graph))->toThrow(GraphException::class);
        $failed = sharepoint_last_connection_test();
        expect($failed['ok'])->toBeFalse()->and($failed['message'])->toContain('rejected');
        $graph->allowed = true;
        sharepoint_test_connection($graph);
        expect(sharepoint_last_connection_test()['ok'])->toBeTrue();
        $GLOBALS['sharepoint_client_id'] = 'another-app';
        expect(sharepoint_last_connection_test())->toBeNull();
    } finally {
        $fixtures->cleanUp();
    }
});

it('encrypts saved credentials and gives the server override precedence', function (): void {
    $fixtures = new IntegrationFixtures(['sharepoint_tenant_id', 'sharepoint_client_id']);
    $fixtures->plugin('sharepoint');
    $previous = get_sysvar('sharepoint_client_credential');
    $override = getenv('RS_SHAREPOINT_CLIENT_SECRET');
    $input = [
        'sharepoint_tenant_id' => '11111111-1111-1111-1111-111111111111',
        'sharepoint_client_id' => '22222222-2222-2222-2222-222222222222',
        'sharepoint_service_user' => '0',
        'sharepoint_client_secret' => 'synthetic-credential-' . generateRandomTestID(12),
    ];
    $users = [0 => 'Select a service user'];
    try {
        putenv('RS_SHAREPOINT_CLIENT_SECRET');
        sharepoint_save_connection($input, $users);
        $saved = get_sysvar('sharepoint_client_credential');
        expect($saved)->not->toContain($input['sharepoint_client_secret'])
            ->and(get_plugin_config('sharepoint'))->not->toHaveKey('sharepoint_client_secret')
            ->and(sharepoint_client_secret())->toBe($input['sharepoint_client_secret']);
        $before = sharepoint_connection_identity();
        $input['sharepoint_client_secret'] = '';
        sharepoint_save_connection($input, $users);
        expect(get_sysvar('sharepoint_client_credential'))->toBe($saved);
        putenv('RS_SHAREPOINT_CLIENT_SECRET=synthetic-server-override');
        expect(sharepoint_client_secret())->toBe('synthetic-server-override')
            ->and(sharepoint_connection_identity())->not->toBe($before);
        $input['sharepoint_clear_saved_secret'] = '1';
        sharepoint_save_connection($input, $users);
        expect(sharepoint_has_saved_secret())->toBeFalse()
            ->and(sharepoint_client_secret())->toBe('synthetic-server-override');
        putenv('RS_SHAREPOINT_CLIENT_SECRET');
        expect(sharepoint_client_secret())->toBe('');
    } finally {
        putenv($override === false ? 'RS_SHAREPOINT_CLIENT_SECRET' : 'RS_SHAREPOINT_CLIENT_SECRET=' . $override);
        set_sysvar('sharepoint_client_credential', $previous ?: null);
        $fixtures->cleanUp();
    }
});
