<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('requires an authorised POST to disconnect a publishing account', function (string $mode): void {
    $fixtures = new IntegrationFixtures();
    try {
        $youtube = $mode === 'youtube';
        $system = $mode === 'system';
        $plugin = $youtube ? 'youtube_publish' : 'vimeo_publish';
        $fixtures->plugin($plugin);
        CheckDBStruct(RESOURCESPACE_BASE_PATH . "/plugins/{$plugin}/dbstruct");
        // No OAuth client configured. The callback stops locally after processing the disconnect.
        $settings = $youtube
            ? ['youtube_publish_restypes' => [3], 'youtube_publish_client_id' => '']
            : [
                'vimeo_publish_restypes' => [3], 'vimeo_publish_client_id' => '',
                'vimeo_publish_allow_user_accounts' => !$system, 'vimeo_publish_system_token' => 'fixture',
            ];
        expect(set_plugin_config($plugin, $settings))->toBeTrue();
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url]);
        $id = generateRandomTestID(10);
        $group = $fixtures->group('Publishers ' . $id, 's,g,f*');
        $user = $fixtures->user('publisher' . $id, $system ? 3 : $group);
        $ref = $fixtures->resource(3, 0, file_extension: 'mp4');
        $headers = $server->signInFixtureUser($user);
        $field = $youtube ? 'deletetokens' : 'delete_token';
        $form = $youtube ? 'youtube_disconnect' : ($system ? 'vimeo_system_account' : 'vimeo_disconnect');
        $path = $youtube
            ? '/plugins/youtube_publish/pages/youtube_upload.php'
            : '/plugins/vimeo_publish/pages/vimeo_api.php';
        $path .= $system ? '?systemtoken=true' : '?resource=' . $ref;
        if ($youtube) {
            ps_query(
                "UPDATE user SET youtube_access_token = 'fixture', youtube_refresh_token = 'fixture' WHERE ref = ?",
                ['i', $user]
            );
        } else {
            ps_query("UPDATE user SET vimeo_access_token = 'fixture' WHERE ref = ?", ['i', $user]);
        }
        $connected = static function () use ($user, $youtube, $system): bool {
            if ($system) {
                clear_query_cache('plugins');
                return (get_plugin_config('vimeo_publish')['vimeo_publish_system_token'] ?? '') !== '';
            }
            $sql = $youtube
                ? "SELECT (youtube_access_token <> '' OR youtube_refresh_token <> '') AS value FROM user WHERE ref = ?"
                : "SELECT vimeo_access_token IS NOT NULL AS value FROM user WHERE ref = ?";
            return (bool) ps_value($sql, ['i', $user], false);
        };
        $csrf = $GLOBALS['CSRF_token_identifier'];
        $token = static fn (int $actor) => generateCSRFToken(
            ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $actor], ''),
            $form
        );
        $post = [$field => 'true'];
        expect($server->request($path . '&' . $field . '=true', headers: $headers)['status'])->toBe(405)
            ->and($server->request($path, $post, $headers)['status'])->toBe(400)
            ->and($server->request($path, $post + [$csrf => 'invalid'], $headers)['status'])->toBe(400);
        if ($system) {
            $other = $fixtures->user('other' . $id, $group);
            $other_headers = $server->signInFixtureUser($other);
            $denied = $server->request($path, $post + [$csrf => $token($other)], $other_headers);
            expect($denied['status'])->toBe(403);
        }
        expect($connected())->toBeTrue();
        $response = $server->request($path, $post + [$csrf => $token($user)], $headers);
        expect($response['status'])->toBe(200)->and($connected())->toBeFalse();
        if ($system) {
            expect((int) ps_value(
                'SELECT vimeo_access_token IS NOT NULL AS value FROM user WHERE ref = ?',
                ['i', $user],
                0
            ))->toBe(1);
        }
    } finally {
        $fixtures->cleanUp();
    }
})->with(['YouTube' => 'youtube', 'Vimeo user' => 'user', 'Vimeo system' => 'system']);
