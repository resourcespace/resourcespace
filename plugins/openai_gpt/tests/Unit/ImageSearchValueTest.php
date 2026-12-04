<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/include/openai_gpt_functions.php';

it('extracts one field only from a completed image-grounded response', function (): void {
    $response = [
        'status' => 'completed',
        'output' => [
            ['type' => 'web_search_call', 'status' => 'completed', 'results' => [['type' => 'image_result']]],
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => '{"value":"A painted ceiling"}']]],
        ],
    ];
    expect(openai_gpt_image_search_value($response, false))->toBe('A painted ceiling')
        ->and(openai_gpt_image_search_value($response, true))->toBe('');
    $response['output'][1]['content'][0]['text'] = '{"value":["ceiling","painting"]}';
    expect(openai_gpt_image_search_value($response, true))->toBe('["ceiling","painting"]')
        ->and(openai_gpt_image_search_value($response, false))->toBe('');
    $response['status'] = 'incomplete';
    expect(openai_gpt_image_search_value($response, true))->toBe('');
    $response['status'] = 'completed';
    $response['output'][0]['results'] = [['type' => 'text_result']];
    expect(openai_gpt_image_search_value($response, true))->toBe('');
});
