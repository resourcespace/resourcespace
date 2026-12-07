<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('hides the API key control and reports an exceeded token limit in setup and administration', function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['lang', 'disable_daily_stat']);
    $fixtures->plugin('openai_gpt');
    register_plugin_language('openai_gpt');
    $user = $fixtures->user('aiadmin' . generateRandomTestID(12), 3);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($user);
    $setup = '/plugins/openai_gpt/pages/setup.php';
    $settings = ['openai_gpt_provider' => 'openai', 'openai_gpt_token_limit_days' => 1];
    expect(set_plugin_config('openai_gpt', $settings + [
        'openai_gpt_hide_api_key' => false, 'openai_gpt_token_limit' => 0,
    ]))->toBeTrue();
    $page = $server->request($setup, headers: $headers);
    expect($page['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $key = '//input[contains(@name,"openai_gpt_api_key")]';
    expect((new DOMXPath($document))->query($key)->length)->toBe(1);
    $form = LocalTestServer::hiddenFields($page['body'], '//form[.//input[@name="openai_gpt_api_key"]]');
    expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $test_key = 'fixture-' . generateRandomTestID(16);
    $saved = $server->request($setup, $form + ['save' => 'yes', 'openai_gpt_api_key' => $test_key], $headers);
    expect($saved['status'])->toBe(200);
    $reopened = $server->request($setup, headers: $headers);
    $document->loadHTML($reopened['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->evaluate("string({$key}/@value)"))->toBe($test_key);

    $resource = $fixtures->resource(1, 0);
    $GLOBALS['disable_daily_stat'] = false;
    daily_stat('OpenAI Token Usage', $resource, 20);
    $fixtures->onCleanup(static function () use ($resource): void {
        ps_query('DELETE FROM daily_stat WHERE activity_type = ? AND object_ref = ?', ['s', 'OpenAI Token Usage', 'i', $resource]);
        clear_query_cache('daily_stat');
    });
    expect(set_plugin_config('openai_gpt', $settings + [
        'openai_gpt_hide_api_key' => true, 'openai_gpt_token_limit' => 10,
    ]))->toBeTrue();
    $page = $server->request($setup, headers: $headers);
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->query($key)->length)->toBe(0)
        ->and($page['body'])->toContain(escape($GLOBALS['lang']['openai_gpt_limit_warning']));
    $home = $server->request('/pages/home.php', headers: $headers);
    expect($home['status'])->toBe(200)
        ->and($home['body'])->toContain(escape($GLOBALS['lang']['openai_gpt_limit_warning_short']));
});

it('queues a configured GPT field and preserves metadata and token usage above the limit', function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['disable_daily_stat', 'valid_ai_field_types', 'openai_gpt_provider',
        'openai_gpt_token_limit', 'openai_gpt_token_limit_days', 'openai_gpt_provider_override', 'openai_gpt_endpoint']);
    $fixtures->plugin('openai_gpt');
    require_once dirname(__DIR__, 2) . '/include/openai_gpt_functions.php';
    CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
    $id = generateRandomTestID(12);
    $admin = $fixtures->user('gptjobs' . $id, 3);
    $ref = $fixtures->resource(1, 0);
    $source = $fixtures->field('Input text ' . $id);
    $target = $fixtures->field('Suggested description ' . $id);
    ps_query('UPDATE resource_type_field SET openai_gpt_input_field = ?, openai_gpt_prompt = ? WHERE ref = ?', [
        'i', $source, 's', 'Suggest a description', 'i', $target,
    ]);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'offline_job_queue' => true]);
    $headers = $server->signInFixtureUser($admin);
    $job = 'process_gpt_existing';
    $path = '/plugins/openai_gpt/pages/offline_jobs/' . $job . '.php';
    $setup = $server->request('/plugins/openai_gpt/pages/setup.php', headers: $headers);
    expect(str_contains($setup['body'], $path))->toBeTrue();
    $page = $server->request($path, headers: $headers);
    $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="process_gpt_existing_form"]');
    expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $fixtures->onCleanup(static function () use ($job, $admin, $ref): void {
        foreach (job_queue_get_jobs($job, -1, $admin) as $queued) {
            job_queue_delete($queued['ref']);
        }
        ps_query('DELETE FROM daily_stat WHERE activity_type = ? AND object_ref = ?', ['s', 'OpenAI Token Usage', 'i', $ref]);
        clear_query_cache('daily_stat');
    });
    $result = $server->request($path, $form + ['save' => 'yes', 'field_ref' => $target, 'overwrite' => '1'], $headers);
    expect($result['status'])->toBe(302);
    $jobs = job_queue_get_jobs($job, STATUS_ACTIVE, $admin);
    expect($jobs)->toHaveCount(1);
    $data = json_decode($jobs[0]['job_data'], true, flags: JSON_THROW_ON_ERROR);
    expect((int) $data['field_ref'])->toBe($target)->and($data['overwrite'])->toBeTrue();
    $GLOBALS['disable_daily_stat'] = false;
    $GLOBALS['openai_gpt_provider'] = 'openai';
    $GLOBALS['openai_gpt_provider_override'] = 'openai';
    $GLOBALS['openai_gpt_endpoint'] = $server->url . '/unused';
    $GLOBALS['openai_gpt_token_limit'] = 1;
    $GLOBALS['openai_gpt_token_limit_days'] = 1;
    $GLOBALS['valid_ai_field_types'] = [FIELD_TYPE_TEXT_BOX_SINGLE_LINE];
    daily_stat('OpenAI Token Usage', $ref, 10);
    $before = openai_gpt_get_tokens_used(1);
    expect($before)->toBeGreaterThan(1);
    expect(update_field($ref, $target, 'Existing description'))->toBeTrue();
    expect(openai_gpt_update_field($ref, get_resource_type_field($target), ['New input']))->toBeFalse()
        ->and(get_data_by_field($ref, $target))->toBe('Existing description')
        ->and(openai_gpt_get_tokens_used(1))->toBe($before);
});
