<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('updates dependent text and image metadata and records the usage returned by the provider', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Image preview generation requires ImageMagick.');
    }
    // Plugin configuration loads once per process. Capture its defaults before changing them.
    include_plugin_config('openai_gpt');
    $fixtures = new IntegrationFixtures([
        'debug_log', 'debug_log_location', 'use_error_exception',
        'plugins', 'hook_cache', 'lang', 'openai_gpt_api_key', 'openai_gpt_provider_override',
        'openai_gpt_endpoint', 'openai_gpt_model_override', 'openai_response_cache', 'openai_gpt_processed',
        'gpt_fields_processed', 'gpt_processing_ref', 'disable_daily_stat', 'offline_job_queue',
        'openai_gpt_token_limit', 'openai_gpt_token_limit_days', 'valid_upload_paths',
    ]);
    try {
        $fixtures->plugin('openai_gpt');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        $user = $fixtures->user('catalogue_ai_' . generateRandomTestID(12), 3);
        setup_user(get_user($user));
        $GLOBALS['plugins'] = array_unique([...$GLOBALS['plugins'], 'openai_gpt']);
        register_plugin_language('openai_gpt');
        require_once dirname(__DIR__, 2) . '/hooks/all.php';
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
        $headers = $server->signInFixtureUser($user);
        $GLOBALS['openai_gpt_endpoint'] = $server->url . '/plugins/openai_gpt/tests/Fixtures/chat-completion.php';
        $GLOBALS['openai_gpt_api_key'] = 'fixture';
        $GLOBALS['openai_gpt_provider_override'] = 'openai';
        $GLOBALS['openai_gpt_model_override'] = 'test-catalogue';
        $GLOBALS['disable_daily_stat'] = false;
        $GLOBALS['offline_job_queue'] = false;
        $fixtures->onCleanup(static function () use ($user): void {
            ps_query('DELETE FROM daily_stat WHERE activity_type = ? AND object_ref = ?', ['s', 'OpenAI Token Usage', 'i', $user]);
            clear_query_cache('daily_stat');
        });
        $resource = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
        $source = $fixtures->field('GPT Text Input');
        $output = $fixtures->field('GPT Text Output');
        $image_output = $fixtures->field('GPT Image Output');
        foreach (
            [
            [$output, $source, 'Suggest index terms'],
            [$image_output, -1, 'Describe the preview in twenty words.'],
            ] as [$field, $input, $prompt]
        ) {
            $path = '/pages/admin/admin_resource_type_field_edit.php?ref=' . $field;
            $page = $server->request($path, headers: $headers);
            $document = new DOMDocument();
            $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            expect($xpath->query('//select[@name="openai_gpt_input_field"]/option[@value="' . $input . '"]')->length)->toBe(1);
            $form = LocalTestServer::hiddenFields($page['body'], '//form[.//select[@name="openai_gpt_input_field"]]');
            $definition = get_resource_type_field($field);
            $fields = array_filter($definition, static fn ($value): bool => is_scalar($value));
            $post = ['openai_gpt_input_field' => $input, 'openai_gpt_prompt' => $prompt, 'save' => 'yes'];
            expect($server->request($path, $post + $form + $fields, $headers)['status'])->toBe(200);
            clear_query_cache('schema');
            $saved = get_resource_type_field($field);
            expect((int) $saved['openai_gpt_input_field'])->toBe($input)->and($saved['openai_gpt_prompt'])->toBe($prompt);
        }
        $before = openai_gpt_get_tokens_used(30);
        expect(update_field($resource, $source, 'Brass printing plates from the archive.'))->toBeTrue();
        expect(get_data_by_field($resource, $output))->toBe('brass, printing, archive')
            ->and(openai_gpt_get_tokens_used(30))->toBe($before + 11);
        $original = get_resource_path($resource, true, '', true, 'jpg');
        expect(copy(testFixture('Images/image_1.jpg'), $original))->toBeTrue();
        $file = tmpfile();
        expect($file)->toBeResource();
        $fixtures->onCleanup(static fn () => fclose($file));
        $GLOBALS['debug_log_location'] = stream_get_meta_data($file)['uri'];
        $GLOBALS['debug_log'] = true;
        expect(create_previews($resource, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
        $GLOBALS['debug_log'] = false;
        expect(file_get_contents($GLOBALS['debug_log_location']))->toContain('openai_gpt')
            ->not->toContain('jpeg;base64,');
        expect(get_data_by_field($resource, $image_output))->toBe('A photograph in the archive.')
            ->and(openai_gpt_get_tokens_used(30))->toBe($before + 28);
        $tokens_used = $before + 28;
        $GLOBALS['openai_gpt_token_limit_days'] = 30;
        $GLOBALS['openai_gpt_token_limit'] = $tokens_used - 1;
        // A fresh resource has neither generated metadata nor a previous processing marker.
        $limited = $fixtures->resource(1, 0, $user);
        $upload = testFixture('Images/image_1.jpg');
        $GLOBALS['valid_upload_paths'][] = dirname($upload);
        expect(upload_file($limited, no_exif: true, file_path: $upload, deletesource: false))->toBeTrue()
            ->and(get_resource_path($limited, true, 'pre', false, 'jpg'))->toBeFile()
            ->and((string) get_data_by_field($limited, $image_output))->toBe('');
        expect(update_field($limited, $source, 'Brass printing plates from the archive.'))->toBeTrue()
            ->and(get_data_by_field($limited, $source))->toBe('Brass printing plates from the archive.')
            ->and((string) get_data_by_field($limited, $output))->toBe('');
        expect(create_previews($limited, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue()
            ->and((string) get_data_by_field($limited, $image_output))->toBe('')
            ->and(openai_gpt_get_tokens_used(30))->toBe($tokens_used);

        $setup = $server->request('/plugins/openai_gpt/pages/setup.php', headers: $headers);
        expect($setup['body'])->toContain(escape(str_replace(
            '%%TOKEN_COUNT%%',
            number_format($before + 28),
            $GLOBALS['lang']['openai_gpt_token_count']
        )));
    } finally {
        $fixtures->cleanUp();
    }
});
