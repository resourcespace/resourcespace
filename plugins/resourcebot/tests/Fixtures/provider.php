<?php

declare(strict_types=1);

if (!defined('RS_TEST_MODE')) {
    exit;
}

// Exercise the real endpoint, schemas, parsing and continuation. There is no network fallback.
$GLOBALS['resourcebot_fixture'] = static function (string $url, ?array $payload): string {
    if ($payload === null) {
        if (!str_contains($url, '?')) {
            return '<main role="main"><div class="knowledge-base-content"><h2>Collections</h2>'
                . '<p>Group resources without copying files.</p></div></main>';
        }
        return '<main role="main"><h3><a href="/knowledge-base/user/collections">'
            . 'Collections, public collections and featured collections</a></h3>'
            . '<h3><a href="/knowledge-base/user/create-featured-collection">Creating featured collections</a></h3>'
            . '<p>Group resources without copying files.</p></main>';
    }
    $input = $payload['input'];
    if (str_contains(json_encode($input), 'PRIVATE_FIXTURE')) {
        throw new RuntimeException('Unsafe snapshot');
    }
    $request = json_decode($input[0]['content'], true);
    $goal = $input[1]['content'];
    if (($input[1]['role'] ?? '') !== 'user' || isset($request['goal'])) {
        throw new LogicException('Missing standalone current question');
    }
    $page = $request['page'];
    $call = static fn($name, $args) => [
        'type' => 'function_call', 'call_id' => 'call_' . count($input), 'name' => $name,
        'arguments' => json_encode($args),
    ];
    $message = static fn($text) => [
        'type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]],
    ];
    if ($goal === 'Timeout') {
        throw resourcebot_provider_error(0, CURLE_OPERATION_TIMEDOUT, '');
    }
    if ($goal === 'Rejected key') {
        throw resourcebot_provider_error(401, 0, '{"error":{"message":"PRIVATE_FIXTURE"}}');
    }
    if (
        $goal === 'How to change my language' && array_column($request['recent_conversation'], 'content') !== [
            'How do I change a user group?', 'Review your user groups.',
        ]
    ) {
        throw new LogicException('Unexpected guide events in conversation history');
    }
    if ($goal === 'Is there a dark mode?') {
        $prefs = $request['settings']['preferences_userpreference_user_interface'] ?? [];
        if (!in_array(['Appearance', 'Light', 'Dark', 'Device default'], $prefs, true)) {
            throw new LogicException('Missing appearance choices');
        }
    }
    if (
        !$request['capabilities']['admin'] && (
            preg_grep('/^configure_/', array_keys($request['settings'] ?? []))
            || isset($page['guides']['enable_plugin']) || isset($page['guides']['plugin_news_manage_news'])
        )
    ) {
        throw new LogicException('Unexpected administration option');
    }
    $guide = match ($goal) {
        'How do I find my API key?' => 'view_api_key',
        'How do I refine results?' => 'plugin_refineresults_refine_results',
        'Is there a dark mode?' => 'preferences_userpreference_user_interface',
        'How do I slow down the home slideshow?' => 'configure_userpreference_user_interface',
        'How do I add our logo at the top?', 'I want to show a cookie warning',
        'How do I change our colour theme?' => 'configure_userpreference_user_interface',
        'How do I add a comment?' => 'add_comment',
        'Where are alternative files?' => 'manage_alternative_files',
        'How do I batch edit?' => 'batch_edit',
        'How do I share a collection?' => 'share_collection',
        'How do I email a collection?' => 'email_collection',
        'How do I make a link to a collection?' => 'create_collection_link',
        'How do I edit every resource in a collection?' => 'batch_edit_collection',
        'How do I move a featured collection to a new place in the tree?' => 'move_featured_collection',
        'How do I move a user to another group?' => 'change_user_group',
        'How do I edit resource metadata?' => 'edit_metadata',
        'How do I search for a resource?' => 'search_resources',
        'How do I rename a collection?' => 'rename_collection',
        'How do I create a featured collection?' => 'create_featured_collection',
        'How do I enable a plugin?' => 'enable_plugin',
        'How to change my language' => 'change_language',
        'How do I change a user group?' => 'edit_group_permissions',
        'How do I create a new field?' => 'create_metadata_field',
        'How do I do an advanced search?' => 'advanced_search',
        'How do I change my profile image?' => 'change_profile_image',
        'How do I change my preferences?' => 'change_preferences',
        'How do I create a dash tile?' => 'create_personal_dash_tile',
        'How do I message someone?' => 'send_message',
        'Can I create a new report?' => 'create_report',
        'How do I manage the news?' => 'plugin_news_manage_news',
        'Organise photos', 'How do collections work?' => 'create_collection',
        default => '',
    };
    $featured = $guide === 'create_featured_collection';
    $last = end($input);
    $results = json_decode($last['output'] ?? '{}', true);
    $query = match ($guide) {
        'create_featured_collection' => 'featured collection',
        'create_collection' => 'collections',
        default => 'help',
    };
    $output = match (true) {
        // The full list of paths is longer than an individual answer. Check generated families separately.
        $goal === 'Catalogue check' => $message(implode(' ', array_keys(array_diff_key(
            $page['guides'],
            RESOURCEBOT_ACTIONS,
            RESOURCEBOT_RESOURCE_TASKS,
            ...array_map(static fn($record) => $record[2], array_values(RESOURCEBOT_RECORDS))
        )))),
        $goal === 'Plain text' => $message('<img src=x onerror="alert(1)"> Follow the instructions.'),
        $request['mode'] !== 'question' => $message('Fresh help for this screen.'),
        is_array($payload['tool_choice']) => $call('search_knowledge_base', ['query' => $query]),
        $goal === 'Draft a monthly downloads report' && isset($results['drafted'])
            => $message('This draft counts downloads by month.'),
        $goal === 'Draft a monthly downloads report' => $call('draft_report', [
            'metric' => 'downloads', 'group_by' => 'month', 'period' => 'report_dates',
        ]),
        $payload['tool_choice'] === 'none' => $message(match ($guide) {
            'batch_edit', 'batch_edit_collection'
                => 'Select your resources. Show me can guide you through the Workflow area.',
            'create_collection', 'create_featured_collection' => 'Collections group resources without copying files.',
            'advanced_search' => 'Use the sliders and select Advanced search.',
            'move_featured_collection' => 'Choose Edit on the tile, then Featured collection category.',
            'edit_group_permissions' => 'Review your user groups.',
            'change_language' => 'You can change your language from your account menu.',
            'send_message' => 'Choose New message from the messages menu.',
            default => 'I can show you how to get there.',
        }),
        $featured && !$request['capabilities']['createFeaturedCollections']
            => $message('This account cannot create featured collections.'),
        $guide === 'enable_plugin' && !$request['capabilities']['admin']
            => $message('Ask an administrator to enable the plugin for your group.'),
        $guide === 'create_collection' && !$request['capabilities']['collections']
            => $message('Collections are unavailable for this account.'),
        isset($results[0]['article_id']) && ($featured || $guide === 'create_collection')
            => $call('read_kb_article', ['article_id' => $featured ? 'kb1' : 'kb0']),
        !isset($page['guides'][$guide]) => $message('No matching guide.'),
        default => $call('offer_guide', [
            'guide_id' => $guide,
            'field_label' => $goal === 'How do I change our colour theme?' ? 'Colour theme' : '',
        ]),
    };
    return json_encode(['status' => 'completed', 'output' => [$output]]);
};
