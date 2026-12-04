<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('queues an image field once and writes its value only when the worker completes', function (): void {
    $fixtures = new IntegrationFixtures([
        'openai_gpt_allow_image_search', 'openai_gpt_provider_override', 'openai_gpt_api_key',
        'plugins', 'openai_gpt_responses_endpoint', 'offline_job_delete_completed', 'offline_job_in_progress',
    ]);
    try {
        $fixtures->plugin('openai_gpt');
        $GLOBALS['plugins'] = array_unique([...$GLOBALS['plugins'], 'openai_gpt']);
        $admin = $fixtures->user('imagesearch' . generateRandomTestID(12), 3);
        setup_user(get_user($admin));
        include_plugin_config('openai_gpt');
        require_once dirname(__DIR__, 2) . '/hooks/all.php';
        register_plugin_language('openai_gpt');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        $GLOBALS['openai_gpt_allow_image_search'] = true;
        $GLOBALS['openai_gpt_provider_override'] = 'openai';
        $GLOBALS['offline_job_delete_completed'] = false;
        $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
        $field = $fixtures->field('Image search description');
        ps_query('UPDATE resource_type_field SET openai_gpt_input_field = -1, openai_gpt_image_search = 1,
                  openai_gpt_prompt = ? WHERE ref = ?', ['s', 'Describe this image.', 'i', $field]);
        clear_query_cache('schema');
        $preview = get_resource_path($resource, true, 'pre', true);
        expect(copy(testFixture('Images/simple_with_embedded_metadata.jpg'), $preview))->toBeTrue();

        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $response = tempnam($GLOBALS['storagedir'], 'image-search-');
        $fixtures->onCleanup(static fn () => unlink($response));
        $GLOBALS['openai_gpt_api_key'] = 'test-only';
        $GLOBALS['openai_gpt_responses_endpoint'] = $server->url . substr($response, strlen(RESOURCESPACE_BASE_PATH));
        file_put_contents($response, json_encode([
            'status' => 'completed',
            'output' => [
                ['type' => 'web_search_call', 'status' => 'completed', 'results' => [['type' => 'image_result']]],
                ['type' => 'message', 'content' => [
                    ['type' => 'output_text', 'text' => '{"value":"Painted ceiling"}'],
                ]],
            ],
        ], JSON_THROW_ON_ERROR));

        $queue = static function () use ($resource, $fixtures): array {
            expect(HookOpenai_gptAllAfterpreviewcreation($resource, -1))->toBeTrue();
            $jobs = job_queue_get_jobs('openai_image_search', STATUS_ACTIVE, $GLOBALS['userref']);
            expect($jobs)->toHaveCount(1);
            $fixtures->onCleanup(static fn () => job_queue_delete($jobs[0]['ref']));
            return $jobs[0];
        };
        $job = $queue();
        expect(HookOpenai_gptAllAfterpreviewcreation($resource, -1))->toBeTrue()
            ->and(job_queue_get_jobs('openai_image_search', STATUS_ACTIVE, $GLOBALS['userref']))->toHaveCount(1)
            ->and(get_data_by_field($resource, $field))->toBe('');
        $run = static function (array $job): void {
            expect(job_queue_run_job($job, false))->toBe('Complete')
                ->and((int) job_queue_get_job($job['ref'])['status'])->toBe(STATUS_COMPLETE);
        };
        $GLOBALS['openai_gpt_allow_image_search'] = false;
        $run($job);
        expect(get_data_by_field($resource, $field))->toBe('');
        $GLOBALS['openai_gpt_allow_image_search'] = true;
        $job = $queue();
        expect(update_field($resource, $field, 'User description'))->toBeTrue();
        $run($job);
        expect(get_data_by_field($resource, $field))->toBe('User description');
        expect(update_field($resource, $field, ''))->toBeTrue();
        $run($queue());
        expect(get_data_by_field($resource, $field))->toBe('Painted ceiling');
    } finally {
        $fixtures->cleanUp();
    }
});
