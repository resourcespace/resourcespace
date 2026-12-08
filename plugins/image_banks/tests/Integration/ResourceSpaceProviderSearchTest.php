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
