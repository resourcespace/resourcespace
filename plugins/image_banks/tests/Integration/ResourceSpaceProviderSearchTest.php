<?php

declare(strict_types=1);

use ImageBanks\ResourceSpace;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('sorts and paginates resources from a signed ResourceSpace image bank without exposing hidden assets', function (): void {
    require_once dirname(__DIR__, 2) . '/config/config.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/api_functions.php';
    $fixtures = new IntegrationFixtures(['resourcespace_instances_cfg']);
    try {
        $id = generateRandomTestID(12);
        $group = $fixtures->group('Image bank readers ' . $id, 's,g,f*');
        $name = 'bankreader' . $id;
        $reader = $fixtures->user($name, $group);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'enable_remote_apis' => true]);
        $server->signInFixtureUser($reader);
        unset($GLOBALS['udata_cache'][$reader]);
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
        $key = get_api_key($name);
        $title_field = (int) $GLOBALS['view_title_field'];
        $term = 'gallery' . $id;
        $refs = [];
        foreach ([3, 1, 2, 4] as $rank) {
            $resource = $fixtures->resource(1, 0);
            expect(update_field($resource, $title_field, $term . ' item ' . $rank))->toBeTrue()
                ->and(put_resource_data($resource, [
                    'user_rating' => $rank, 'access' => $rank === 4 ? RESOURCE_ACCESS_CONFIDENTIAL : RESOURCE_ACCESS_FULL,
                ]))->toBeTrue();
            $refs[$rank] = $resource;
        }
        $cache = get_temp_dir(false, 'imagebank-' . $id);
        $fixtures->onCleanup(static fn () => rcRmdir($cache));
        $provider = new ResourceSpace($GLOBALS['lang'], $cache);
        $provider->registerConfigurationNeeds(['resourcespace_instances_cfg' => implode('|', [
            'Test gallery', $server->url, $name, $key, json_encode(['view_title_field' => $title_field], JSON_THROW_ON_ERROR),
        ])]);
        expect($provider->parseInstancesConfiguration())->toBe([]);
        $provider->selectSystemInstance(array_key_first($provider->getAllInstances()));
        expect($provider->getSortOptions())->toHaveKeys(['popularity', 'resourceid']);
        foreach (['popularity' => [3, 2, 1], 'resourceid' => [2, 1, 3]] as $sort => $ranks) {
            foreach ([1, 2] as $page) {
                $results = $provider->search($term, 2, $page, ['order_by' => $sort]);
                expect($results->getError())->toBe('')->and((int) $results->total)->toBe(3);
                $expected = array_slice($ranks, ($page - 1) * 2, 2);
                expect($results)->toHaveCount(count($expected));
                foreach ($expected as $position => $rank) {
                    $result = $results[$position];
                    expect((int) $result->getId())->toBe($refs[$rank])
                        ->and($result->getTitle())->toBe($term . ' item ' . $rank)
                        ->and($result->getProviderUrl())->toStartWith($server->url);
                }
            }
        }
    } finally {
        $fixtures->cleanUp();
    }
});

it('authorises the mapped upload type before importing from an image bank', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        require_once RESOURCESPACE_BASE_PATH . '/include/api_functions.php';
        $fixtures->plugin('image_banks');
        $provider = new LocalTestServer();
        $fixtures->onCleanup($provider->close(...));
        $provider->configure(['baseurl' => $provider->url, 'enable_remote_apis' => true]);
        $name = 'bankreader' . generateRandomTestID(12);
        $reader = $fixtures->user($name, 3);
        $provider->signInFixtureUser($reader);
        unset($GLOBALS['udata_cache'][$reader]);
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
        $key = get_api_key($name);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure([
            // Both loopback servers share test overrides. API links must identify the provider.
            'baseurl' => $provider->url, 'resource_type_extension_mapping' => [1 => ['jpg']],
            'resource_type_extension_mapping_default' => 1,
        ]);
        expect(set_plugin_config('image_banks', [
            'image_banks_selected_providers' => ['ResourceSpace - Fixture'],
            'resourcespace_instances_cfg' => "Fixture|{$provider->url}|{$name}|{$key}|{}",
        ]))->toBeTrue();
        $original = $fixtures->resource(1, 0, file_extension: 'jpg');
        $path = get_resource_path($original, true, '', true, 'jpg');
        expect(copy(testFixture('Images/image_1.jpg'), $path))->toBeTrue();
        ps_query('UPDATE resource SET has_image = 1, preview_extension = ? WHERE ref = ?', [
            's', 'jpg', 'i', $original,
        ]);
        $query = http_build_query([
            'user' => $name, 'function' => 'get_resource_all_image_sizes', 'resource' => $original,
        ]);
        $response = $provider->request('/api/?' . $query . '&sign=' . hash('sha256', $key . $query));
        $sizes = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
        expect($sizes[0]['size_code'])->toBe('original');
        $source = $sizes[0]['url'];
        $download = static fn (string $file) => '/plugins/image_banks/pages/download.php?' . http_build_query([
            'id' => $original, 'image_bank_provider_id' => 300, 'file' => $file,
        ]);
        foreach (['s,g,f*,c,e0,XU1', 's,g,f*,d,T1', 's,g,f*,c,e0'] as $permissions) {
            $group = $fixtures->group('Importer ' . generateRandomTestID(10), $permissions);
            $user = $fixtures->user('importer' . generateRandomTestID(10), $group);
            $headers = $server->signInFixtureUser($user);
            if ($permissions === 's,g,f*,c,e0') {
                $invalid = $download($provider->url . '/gfx/ajax-loader.gif');
                expect($server->request($invalid, headers: $headers)['body'])->toBeEmpty()
                    ->and($server->request($download($source), headers: $headers)['body'])
                    ->toBe(file_get_contents($path));
            }
            $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], '');
            $response = $server->request('/plugins/image_banks/pages/ajax.php', [
                'original_file_url' => $source,
                'image_bank_provider_id' => 300,
                $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'ImageBanks_createNewResource'),
            ], $headers);
            $created = ps_array('SELECT ref AS value FROM resource WHERE ref > 0 AND created_by = ?', ['i', $user]);
            foreach ($created as $ref) {
                $fixtures->trackResource((int) $ref);
            }
            $result = json_decode($response['body'], true);
            expect($result)->toBeArray();
            if ($permissions === 's,g,f*,c,e0') {
                expect($response['status'])->toBe(200)->and($created)->toHaveCount(1)
                    ->and((int) get_resource_data($created[0])['resource_type'])->toBe(1);
            } else {
                expect($created)->toBeEmpty()->and($response['status'])->toBe(401, $permissions);
            }
        }
    } finally {
        $fixtures->cleanUp();
    }
});
