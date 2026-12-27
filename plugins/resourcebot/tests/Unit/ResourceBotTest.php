<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/include/bootstrap.php';

require_once __DIR__ . '/../Fixtures/context.php';

$guide_original_key = null;
beforeEach(function () use (&$guide_original_key): void {
    $guide_original_key = $GLOBALS['scramble_key'] ?? null;
    $GLOBALS['scramble_key'] = 'fixture';
});

afterEach(function () use (&$guide_original_key): void {
    if ($guide_original_key === null) {
        unset($GLOBALS['scramble_key']);
    } else {
        $GLOBALS['scramble_key'] = $guide_original_key;
    }
});

it('replays complete response items and correlates multiple outputs before giving sourced help', function (): void {
    $round = 0;
    $provider = function (string $url, ?array $request) use (&$round): string {
        if ($url === RESOURCEBOT_KB . 'search.php?search=upload') {
            return '<main role="main"><h3><a href="https://invalid.example">No</a></h3>'
                . '<h3><a href="/knowledge-base/user/uploading">Uploading</a></h3><p>Upload help</p></main>';
        }
        if ($url === RESOURCEBOT_KB . 'user/uploading') {
            return '<main role="main"><div class="knowledge-base-content"><h2>Upload</h2>'
                . '<script>danger</script><p>Choose files.</p></div></main>';
        }
        expect($url)->toBe(RESOURCEBOT_API)->and($request['store'])->toBeFalse()
            ->and($request['tools'][0]['strict'])->toBeTrue();
        $input = $request['input'];
        $call = static fn($id, $name, $args) => [
            'type' => 'function_call', 'call_id' => $id, 'name' => $name, 'arguments' => json_encode($args),
        ];
        if (++$round === 1) {
            $output = [
                ['type' => 'reasoning', 'encrypted_content' => 'opaque'],
                $call('a', 'search_knowledge_base', ['query' => 'upload CONFIDENTIAL_FIXTURE']),
                $call('b', 'get_page_context', ['root' => '0123456789abcdef-0', 'offset' => 0]),
            ];
        } elseif ($round === 2) {
            expect($input[0]['encrypted_content'])->toBe('opaque')
                ->and(array_column(array_slice($input, -2), 'call_id'))->toBe(['a', 'b'])
                ->and($input[3]['output'])->toContain('Upload help')->not->toContain('invalid.example')
                ->and($input[4]['output'])->toContain('upload');
            $output = [$call('c', 'read_kb_article', ['article_id' => 'kb0'])];
        } else {
            expect(end($input)['output'])->toContain('Choose files')->not->toContain('danger');
            $output = [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Use Upload.']]]];
        }
        return json_encode(['status' => 'completed', 'output' => $output]);
    };
    $result = resourcebot_respond([], resourcebot_test_tree(), $provider, RESOURCEBOT_TEST_SETTINGS, null);
    expect($round)->toBe(3)->and($result['answer'])->toBe('Use Upload.')
        ->and($result['sources'])->toBe([['title' => 'Uploading', 'url' => RESOURCEBOT_KB . 'user/uploading']]);
});

it('rejects unsafe targets and malformed arguments', function (string $name, array $args): void {
    $state = [];
    $result = resourcebot_tool(
        ['name' => $name, 'arguments' => json_encode($args)],
        resourcebot_test_tree(),
        $state,
        static fn() => throw new LogicException(),
        null
    );
    expect($result)->toHaveKey('error')->and($state)->toBe([]);
})->with([
    'old snapshot' => ['show_step', [
        'target_id' => 'ffffffffffffffff-1', 'transition' => 'input', 'instruction' => 'Click',
    ]],
    'disabled' => ['show_step', [
        'target_id' => '0123456789abcdef-2', 'transition' => 'screen', 'instruction' => 'Click',
    ]],
    'invented action' => ['submit', []],
    'script' => ['show_step', ['target_id' => '0123456789abcdef-1', 'transition' => 'eval', 'instruction' => 'Do']],
    'forged guide' => ['offer_guide', ['guide_id' => 'send_message', 'field_label' => '']],
    'forged URL' => ['offer_guide', ['guide_id' => 'https://invalid.example/', 'field_label' => '']],
    'extra target' => ['offer_guide', ['guide_id' => 'advanced_search', 'field_label' => '', 'target_id' => '#unsafe']],
    'selector' => ['navigate', ['target_id' => '#upload', 'instruction' => 'Go']],
    'url' => ['navigate', ['target_id' => 'https://example.invalid', 'instruction' => 'Go']],
    'wrong kind' => ['navigate', ['target_id' => '0123456789abcdef-1', 'instruction' => 'Go']],
    'extra field' => ['find_feature', ['query' => 'edit', 'code' => 'alert()']],
    'article injection' => ['read_kb_article', ['article_id' => '../../admin']],
    'bad offset' => ['get_page_context', ['root' => '', 'offset' => -1]],
]);

it('only accepts allowlisted structure', function (array $row): void {
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'][] = $row;
    resourcebot_context($shot, []);
})->with([
    [[-1, 'link', 'upload', 0, 'admin_resource_types.php']],
    [[-1, 'button', 'secret filename', 0, '']],
    [[-1, 'password', '', 0, '']],
    [[-1, 'text', '', 0, '', 'private value']],
    [[3, 'button', 'upload', 0, '']],
])->throws(InvalidArgumentException::class);

it('searches authorised destinations and paginates without losing later controls', function (): void {
    $caps = [
        'admin' => false, 'search' => true, 'advancedSearch' => true, 'collections' => false, 'preferences' => true,
    ];
    expect(resourcebot_routes($caps))->not->toHaveKeys(['managecollectionslink', 'resourcetypes', 'metadatafields']);
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'] = array_fill(0, 100, [-1, 'link', '', 0, '']);
    $shot['rows'][] = [-1, 'link', 'advancedsearch', 0, 'advancedsearch'];
    $tree = resourcebot_context($shot, resourcebot_routes($caps));
    expect(resourcebot_slice($tree)['total'])->toBe(101)
        ->and(resourcebot_slice($tree, '', 60)['nodes'])->toHaveCount(41)
        ->and(resourcebot_find($tree, 'search')['controls'][0]['id'])->toBe('0123456789abcdef-100');
    expect(resourcebot_next('advanced_search', $tree)['step'])->toBe([
        'target_id' => '0123456789abcdef-100', 'destination' => 'advancedsearch', 'transition' => 'screen',
    ]);
});

it('binds signed history to a single login and refuses changed data', function (): void {
    $history = ['expires' => time() + 60, 'messages' => []];
    $data = ['history' => $history, 'signature' => resourcebot_sign($history, 'one')];
    expect(resourcebot_history($data, 'one'))->toBe($history)
        ->and(fn() => resourcebot_history($data, 'two'))->toThrow(InvalidArgumentException::class);
    $data['history']['messages'][] = 'forged';
    expect(fn() => resourcebot_history($data, 'one'))->toThrow(InvalidArgumentException::class);
});

it('bounds a repeated tool loop even when the model ignores tool choice', function (): void {
    $rounds = 0;
    $provider = static function () use (&$rounds): string {
        return json_encode(['status' => 'completed', 'output' => [[
            'type' => 'function_call', 'call_id' => 'id' . ++$rounds, 'name' => 'find_feature',
            'arguments' => '{"query":"search"}',
        ]]]);
    };
    expect(fn() => resourcebot_respond([], resourcebot_test_tree(), $provider, RESOURCEBOT_TEST_SETTINGS, null))
        ->toThrow(RuntimeException::class);
    expect($rounds)->toBe(4);
});

it('rejects unsafe article URLs without invoking the transport', function (string $path): void {
    expect(resourcebot_public_url($path))->toBeFalse();
})->with([
    RESOURCEBOT_KB . '../admin', RESOURCEBOT_KB . 'user/upload?delete=1', RESOURCEBOT_KB . '%2Fuser',
    'https://www.resourcespace.com.example/knowledge-base/test', 'file:///etc/passwd',
]);

it('handles provider failures without using the network', function (string $body): void {
    resourcebot_respond([], resourcebot_test_tree(), fn() => $body, RESOURCEBOT_TEST_SETTINGS, null);
})->with(['{"status":"incomplete"}', '{"status":"completed","output":[]}', 'bad json'])->throws(Exception::class);

it('only proposes a named sequence with one current enabled control', function (): void {
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'][1] = [0, 'link', 'upload', 0, ''];
    $caps = ['upload' => true];
    $tree = resourcebot_context($shot, [], $caps);
    expect(resourcebot_catalogue($tree))->toHaveKey('upload_files')
        ->and(resourcebot_next('upload_files', $tree)['step']['target_id'])->toBe('0123456789abcdef-1');
    $shot['id'] = 'abcdef0123456789';
    $fresh = resourcebot_context($shot, [], $caps);
    expect(resourcebot_next('upload_files', $fresh)['step']['target_id'])->toBe('abcdef0123456789-1')
        ->and(resourcebot_catalogue(resourcebot_context($shot, [], ['upload' => false])))->toBe([]);
    $shot['rows'][1][3] = 1;
    expect(resourcebot_catalogue(resourcebot_context($shot, [], $caps)))->toBe([]);
    $shot['rows'][1][3] = 0;
    $shot['rows'][] = $shot['rows'][1];
    expect(resourcebot_catalogue(resourcebot_context($shot, [], $caps)))->toBe([]);
});

it('rejects untrusted menu paths', function (array $paths): void {
    resourcebot_context(RESOURCEBOT_TEST_SHOT + ['paths' => $paths], ['profile' => 'user/user_profile_edit.php']);
})->with([
    'forged page' => [['pluginssetup' => [1, []]]],
    'unknown label' => [['profile' => [1, ['SECRET']]]],
    'wrong control' => [['profile' => [1, []]]],
    'disabled' => [['profile' => [2, []]]],
    'invalid position' => [['profile' => [999, []]]],
])->throws(InvalidArgumentException::class);

it('returns plain answer-only help when a KB search fails', function (): void {
    $provider = static function (string $url, ?array $request): string {
        if ($request === null) {
            return '';
        }
        $item = $request['input'] === []
            ? ['type' => 'function_call', 'call_id' => 'a', 'name' => 'search_knowledge_base',
                'arguments' => '{"query":"upload"}']
            : ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Check local settings.']]];
        return json_encode(['status' => 'completed', 'output' => [$item]]);
    };
    expect(resourcebot_respond([], resourcebot_test_tree(), $provider, RESOURCEBOT_TEST_SETTINGS, null))
        ->toBe(['answer' => 'Check local settings.', 'sources' => [], 'guide' => null]);
});

it('fits a grounded navigation proposal into the default request budget', function (): void {
    require dirname(__DIR__, 2) . '/config/config.php';
    $transport = static function (string $url, ?array $request): string {
        if ($url === RESOURCEBOT_KB . 'search.php?search=advanced+search') {
            return '<main role="main"><h3><a href="/knowledge-base/user/search">Search</a></h3></main>';
        }
        if ($url === RESOURCEBOT_KB . 'user/search') {
            return '<main role="main"><div class="knowledge-base-content"><h2>Advanced search</h2>'
                . '<p>Combine filters.</p></div></main>';
        }
        $results = array_values(array_filter(
            $request['input'],
            static fn($item) => $item['type'] === 'function_call_output'
        ));
        $round = count($results);
        if ($round === 4) {
            expect($request['tool_choice'])->toBe('none');
            $item = ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Combine filters.']]];
        } else {
            [$name, $args] = match ($round) {
                0 => ['search_knowledge_base', ['query' => 'advanced search']],
                1 => ['read_kb_article', ['article_id' => json_decode($results[0]['output'], true)[0]['article_id']]],
                2 => ['find_feature', ['query' => 'advanced search']],
                3 => ['offer_guide', ['guide_id' => 'advanced_search', 'field_label' => '']],
            };
            $item = [
                'type' => 'function_call', 'call_id' => 'step_' . $round,
                'name' => $name, 'arguments' => json_encode($args),
            ];
        }
        return json_encode(['status' => 'completed', 'output' => [$item]]);
    };
    $result = resourcebot_respond([], resourcebot_test_tree(), $transport, [
        'model' => $resourcebot_model, 'tokens' => $resourcebot_tokens,
        'question' => true, 'rounds' => $resourcebot_rounds,
    ], null);
    expect($result['guide'])->toBe('advanced_search')
        ->and($result['sources'][0]['title'])->toBe('Search');
});

it('classifies provider failures without repeating provider messages', function (
    int $status,
    int $errno,
    string $code,
    string $category
): void {
    $body = json_encode(['error' => ['message' => 'PRIVATE_FIXTURE', 'code' => $code]]);
    $error = resourcebot_provider_error($status, $errno, $body);
    expect($error->getCode())->toBe($status)->and($error->getMessage())->toBe($category);
})->with([
    [401, 0, '', 'authentication'],
    [403, 0, '', 'forbidden'],
    [404, 0, 'model_not_found', 'model_access'],
    [400, 0, 'context_length_exceeded', 'response_limit'],
    [429, 0, 'insufficient_quota', 'quota'],
    [429, 0, 'rate_limit_exceeded', 'rate'],
    [0, CURLE_OPERATION_TIMEDOUT, '', 'timeout'],
    [0, CURLE_COULDNT_CONNECT, '', 'connection'],
    [500, 0, 'PRIVATE_FIXTURE', 'provider'],
]);

it('keeps, replaces and removes a standard key without encryption', function (): void {
    $original = array_intersect_key($GLOBALS, array_flip(['resourcebot_key', 'resourcebot_model']));
    try {
        $GLOBALS['resourcebot_key'] = 'offline-fixture';
        $fields = [
            'resourcebot_model' => 'other-model', 'resourcebot_rounds' => '5', 'resourcebot_tokens' => '1600',
            'resourcebot_user_limit' => '1000', 'resourcebot_site_limit' => '4000',
        ];
        foreach (['' => 'offline-fixture', 'new-setting' => 'new-setting', 'REMOVE' => ''] as $key => $expected) {
            $post = ['resourcebot_key' => $key] + $fields;
            expect(resourcebot_prepare_settings($post))->toBeTrue()->and($post['resourcebot_key'])->toBe($expected);
        }
    } finally {
        unset($GLOBALS['resourcebot_key'], $GLOBALS['resourcebot_model']);
        foreach ($original as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }
});

it('does not cite unread search results or an unavailable article', function (): void {
    expect(resourcebot_topics('create featured collection'))->toBe('create featured collection');
    $transport = static function (string $url, ?array $request): string {
        if ($request === null) {
            return str_contains($url, '?')
                ? '<main role="main"><h3><a href="/knowledge-base/other">Other</a></h3></main>'
                : '';
        }
        $item = match (count($request['input'])) {
            0 => ['type' => 'function_call', 'name' => 'search_knowledge_base', 'call_id' => 'a',
                'arguments' => '{"query":"featured collection"}'],
            2 => ['type' => 'function_call', 'name' => 'read_kb_article', 'call_id' => 'b',
                'arguments' => '{"article_id":"kb0"}'],
            default => ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Answer only.']]],
        };
        return json_encode(['status' => 'completed', 'output' => [$item]]);
    };
    $result = resourcebot_respond([], resourcebot_test_tree(), $transport, RESOURCEBOT_TEST_SETTINGS, null);
    expect($result['sources'])->toBeEmpty();
});

it('limits the model to a list of reachable guides and omits stock excuses', function (): void {
    $context = resourcebot_test_tree();
    $transport = static function (string $url, array $request): string {
        $tools = array_column($request['tools'], null, 'name');
        expect($tools['offer_guide']['parameters']['properties']['guide_id']['enum'])->toBe(['advanced_search'])
            ->and($tools)->not->toHaveKeys(['navigate', 'show_step', 'draft_report']);
        return json_encode(['status' => 'completed', 'output' => [[
            'type' => 'message', 'content' => [[
                'type' => 'output_text', 'text' => 'I don’t see that option on this screen. Click the cog. '
                    . 'Show me can guide you through the Workflow area.',
            ]],
        ]]]);
    };
    $result = resourcebot_respond([], $context, $transport, RESOURCEBOT_TEST_SETTINGS, null);
    expect($result['guide'])->toBeNull()->and($result['answer'])->toBe('Click the cog.');
});

it('checks every named sequence and its localised instructions', function (string $id): void {
    $lang = [];
    require dirname(__DIR__, 2) . '/languages/en.php';
    $sequence = RESOURCEBOT_SEQUENCES[$id];
    $page = $sequence['page'] ?? '';
    $routes = $page === '' ? [] : [$page => 'search.php'];
    $caps = isset($sequence['requires']) ? [$sequence['requires'] => true] : [];
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'] = [];
    if ($page !== '') {
        $shot['rows'][] = [-1, 'link', '', 0, $page];
        $context = resourcebot_context($shot, $routes, $caps);
        expect(resourcebot_catalogue($context))->toHaveKey($id)
            ->and(resourcebot_next($id, $context)['step']['target_id'])->toBe($shot['id'] . '-0')
            ->and(resourcebot_next($id, resourcebot_context(RESOURCEBOT_TEST_SHOT, [])))->toBeNull();
        expect(isset($lang['resourcebot_go_' . $page]) || isset(RESOURCEBOT_PAGE_LABELS[$page]))->toBeTrue();
        $shot['screen'] = 'search';
    }
    expect($lang['resourcebot_' . $sequence['finish']])->not->toBeEmpty();
    if (empty($sequence['controls'])) {
        expect(resourcebot_next($id, resourcebot_context($shot, $routes, $caps)))
            ->toBe(['message' => $sequence['finish']]);
        return;
    }
    if (
        in_array($id, [
        'edit_metadata', 'download_resource', 'share_resource', 'view_comments', 'add_to_collection',
        'remove_from_collection',
        ], true)
    ) {
        $shot['screen'] = 'view';
    }
    $previous = [];
    $interaction = '';
    foreach ($sequence['controls'] as $label => $message) {
        expect(RESOURCEBOT_LABELS)->toContain($label)->and($lang['resourcebot_' . $message])->not->toBeEmpty();
        if (($sequence['editor'][1] ?? null) === $label) {
            $shot['screen'] = $sequence['editor'][0];
        }
        $role = match ($label) {
            'simplesearch' => 'searchbox',
            'profile_image' => 'file',
            'property-query', 'profile_bio', 'message', 'dashtiletext' => 'textarea',
            'save', 'create', 'send' => 'submit',
            'createdashtilefreetext', 'specialdashtiles', 'upload', 'createnewcollection', 'editmetadata' => 'link',
            'featured_menus' => 'group',
            'featured_edit' => 'menuitem',
            'themecategory', 'language', 'createnewdashtile', 'savethissearchtodash' => 'select',
            'profile_api_key', 'search_filter_panel_toggle', 'search_resources', 'collection-bar', 'download_options',
            'addtocurrentcollection', 'removefromcurrentcollection', 'comments', 'share' => 'button',
            default => 'text',
        };
        $shot['rows'] = [[-1, $role, $label, 0, '']];
        if ($id === 'create_featured_collection' && $label === 'create') {
            $shot['rows'][] = [-1, 'text', 'newcollection', 0, ''];
        }
        $step = resourcebot_next($id, resourcebot_context($shot, $routes, $caps), $previous, $interaction);
        expect($step['message'])->toBe($message)->and($step['step']['target_id'])->toBe($shot['id'] . '-0');
        $previous = ['screen' => $shot['screen']] + $step['step'];
        $interaction = $step['step']['transition'] === 'input' ? 'input' : 'activate';
    }
    $shot['rows'] = [];
    expect(resourcebot_next($id, resourcebot_context($shot, $routes, $caps), $previous, $interaction))
        ->toBe(['message' => $sequence['finish']]);
})->with(array_keys(RESOURCEBOT_SEQUENCES));

it('builds only permitted report drafts from fixed expressions', function (): void {
    $tree = resourcebot_test_tree();
    $state = [];
    $draft = static function ($metric, $group) use (&$tree, &$state) {
        return resourcebot_tool([
            'name' => 'draft_report',
            'arguments' => json_encode(['metric' => $metric, 'group_by' => $group, 'period' => 'report_dates']),
        ], $tree, $state, static fn() => throw new LogicException(), null);
    };
    expect($draft('downloads', 'month'))->toHaveKey('error');
    $tree['capabilities']['editReports'] = true;
    expect($draft('accounts', 'resource_type'))->toHaveKey('error')
        ->and($draft('resources', 'month; DELETE FROM resource'))->toHaveKey('error')
        ->and($state)->toBe([])
        ->and($draft('downloads', 'month'))->toBe(['drafted' => true])
        ->and($state['draft'])->toContain('SELECT DATE_FORMAT', "l.type = 'd'", '[from-y]', '[to-d]', 'INTERVAL 1 DAY')
        ->and($draft('accounts', 'user_group'))->toHaveKey('error');
});

it('reads exact public product matches before answering even on the minimum budget', function (string $product): void {
    $topic = strtolower($product);
    $calls = [];
    $provider = static function ($url, $payload) use (&$calls, $product, $topic): string {
        if ($payload === null) {
            $calls[] = $url;
            if ($url === RESOURCEBOT_KB . 'search.php?search=' . urlencode($topic)) {
                return '<main role="main"><h3><a href="/knowledge-base/plugins/example">' . $product . '</a></h3>'
                    . '<p>A short summary.</p></main>';
            }
            if ($url === RESOURCEBOT_KB . 'plugins/example') {
                return '<main role="main"><div class="knowledge-base-content"><h2>Integration</h2>'
                    . '<ol><li><p>Open Apps in the other product.</p></li></ol></div></main>';
            }
            throw new LogicException('Unexpected URL');
        }
        if (!$payload['input']) {
            $item = ['type' => 'function_call', 'name' => 'search_knowledge_base', 'call_id' => 'a',
                'arguments' => json_encode(['query' => $product])];
        } else {
            expect($payload['tool_choice'])->toBe('none')
                ->and($payload['input'][1]['output'])->toContain('Open Apps in the other product.');
            $item = ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Open Apps.']]];
        }
        return json_encode(['status' => 'completed', 'output' => [$item]]);
    };
    $settings = ['rounds' => 2] + RESOURCEBOT_TEST_SETTINGS;
    $result = resourcebot_respond([], resourcebot_test_tree(), $provider, $settings, null);
    expect($calls)->toHaveCount(2)->and($result['guide'])->toBeNull()
        ->and($result['sources'][0]['title'])->toBe($product);
})->with(['Canva', 'NovelProduct', 'Microsoft 365']);

it('keeps new public topics while discarding unsafe tokens', function (): void {
    expect(resourcebot_topics('O365 artist@example.test document.png https://example.test a/b Team-Files'))
        ->toBe('o365 team-files');
});

it('only offers an action when its actual enabled menu is unambiguous', function (string $id): void {
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'][] = [0, 'select', 'actions', 0, ''];
    $shot['actions'] = [3 => [$id]];
    $tree = resourcebot_context($shot, []);
    $next = resourcebot_next($id, $tree);
    expect(resourcebot_catalogue($tree))->toHaveKey($id)
        ->and($next['step']['action'])->toBe($id)
        ->and($next['step']['target_id'])->toBe($shot['id'] . '-3');
    $previous = $next['step'] + ['screen' => 'home'];
    expect(resourcebot_next($id, $tree, $previous, 'input'))->toBe(['message' => RESOURCEBOT_ACTIONS[$id][1]]);
    $shot['rows'][] = $shot['rows'][3];
    $shot['actions'][4] = [$id];
    expect(resourcebot_next($id, resourcebot_context($shot, [])))->toBeNull();
    $shot['rows'][3][3] = 1;
    unset($shot['actions'][4]);
    expect(resourcebot_next($id, resourcebot_context($shot, [])))->toBeNull();
})->with(array_diff(
    array_keys(RESOURCEBOT_ACTIONS),
    array_keys(RESOURCEBOT_COLLECTION_ACTIONS),
    ['editsearchresults']
));

it('rejects data outside the fixed action vocabulary', function (): void {
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'][] = [0, 'select', 'actions', 0, ''];
    $shot['actions'] = [3 => ['customer supplied text']];
    resourcebot_context($shot, []);
})->throws(InvalidArgumentException::class);

it('rules out a different operation on the same object even if the model asks for it', function (): void {
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'][] = [0, 'link', 'featuredcollections', 0, 'featuredcollections'];
    $tree = resourcebot_context($shot, ['featuredcollections' => 'collections_featured.php'], [
        'createFeaturedCollections' => true, 'moveFeaturedCollections' => true,
    ]);
    $question = 'How do I move a featured collection to a new place in the tree?';
    $tree['guides'] = resourcebot_catalogue($tree, $question);
    expect(array_keys($tree['guides']))->toBe(['move_featured_collection']);
    $state = [];
    $result = resourcebot_tool(
        ['name' => 'offer_guide', 'arguments' => '{"guide_id":"create_featured_collection","field_label":""}'],
        $tree,
        $state,
        static fn() => throw new LogicException(),
        null
    );
    expect($result)->toHaveKey('error')->and($state)->toBe([]);
    $tree['capabilities']['moveFeaturedCollections'] = false;
    expect(resourcebot_catalogue($tree, $question))->toBe([]);
});

it('waits for the chosen record and checks every field anew', function (string $editor): void {
    $lang = [];
    require dirname(__DIR__, 2) . '/languages/en.php';
    [$page, $choose, $operations] = RESOURCEBOT_RECORDS[$editor];
    expect(RESOURCEBOT_SCREENS)->toContain($editor)->and($lang['resourcebot_' . $choose])->not->toBeEmpty();
    $routes = [$page => 'search.php'];
    foreach ($operations as $id => $controls) {
        $shot = RESOURCEBOT_TEST_SHOT;
        $shot['screen'] = 'search';
        $caps = ['editReports' => true];
        $directory = resourcebot_context($shot, $routes, $caps);
        $next = resourcebot_next($id, $directory);
        $row = $editor === 'collection_edit' ? ['rowAction' => 'edit_collection'] : [];
        expect($next['step'])->toBe(['transition' => 'choose', 'until' => $editor] + $row)
            ->and(resourcebot_catalogue($directory))->toHaveKey($id);
        $previous = ['screen' => 'search'] + $next['step'];
        $shot['screen'] = $editor;
        $interaction = 'other';
        foreach ($controls as $label => $message) {
            $role = match ($label) {
                'usergroup', 'approved', 'search_filter_o_id', 'parent', 'search_filter_id', 'edit_filter_id',
                'public', 'filter_condition', 'assigned_to' => 'select',
                'save', 'create' => 'submit',
                'launchpermissionsmanager', 'ruleadd' => 'button',
                'manage_field_options' => 'link',
                'download_limit' => 'number',
                'description', 'keywords', 'property-query', 'text' => 'textarea',
                default => 'text',
            };
            $shot['rows'] = [[-1, $role, $label, 1, '']];
            $denied = resourcebot_context($shot, $routes, $caps);
            expect(resourcebot_next($id, $denied, $previous, $interaction))->toBeNull();
            $shot['rows'][0][3] = 0;
            $tree = resourcebot_context($shot, $routes, $caps);
            $next = resourcebot_next($id, $tree, $previous, $interaction);
            expect($next['message'])->toBe($message)->and($lang['resourcebot_' . $message])->not->toBeEmpty()
                ->and($next['step']['target_id'])->toBe($shot['id'] . '-0');
            $previous = ['screen' => $editor] + $next['step'];
            $interaction = $previous['transition'] === 'input' ? 'input' : 'activate';
        }
        $finish = resourcebot_next($id, $tree, $previous, $interaction);
        expect($finish)->not->toHaveKey('step')->and($lang['resourcebot_' . $finish['message']])->not->toBeEmpty();
    }
})->with(array_keys(RESOURCEBOT_RECORDS));

it('recognises a second search submitted with Enter before moving to the button', function (): void {
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['screen'] = 'search';
    $shot['rows'] = [[-1, 'searchbox', 'simplesearch', 0, ''], [-1, 'button', 'search_resources', 0, '']];
    $context = resourcebot_context($shot, [], ['search' => true]);
    $first = resourcebot_next('search_resources', $context)['step'] + ['screen' => 'search'];
    expect(resourcebot_next('search_resources', $context, $first, 'submit'))->toBe(['message' => 'results'])
        ->and(resourcebot_next('search_resources', $context, $first, 'input')['message'])->toBe('run_search');
});

it('checks each permitted collection action in the chosen row', function (string $action): void {
    $lang = [];
    require dirname(__DIR__, 2) . '/languages/en.php';
    $id = $action === 'edit_all_in_collection' ? 'batch_edit_collection' : $action;
    $required = RESOURCEBOT_COLLECTION_ACTIONS[$action][2];
    $routes = ['managecollectionslink' => 'collection_manage.php'];
    $caps = ['collections' => true, 'search' => true, $required => true];
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['screen'] = 'collection_manage';
    $directory = resourcebot_context($shot, $routes, $caps);
    $first = resourcebot_next($id, $directory);
    expect($first['step'])->toBe([
        'transition' => 'choose', 'until' => RESOURCEBOT_COLLECTION_ACTIONS[$action][3], 'rowAction' => $action,
    ])->and($lang['resourcebot_' . $first['message']])->not->toBeEmpty()
        ->and(resourcebot_catalogue($directory))->toHaveKey($id)
        ->and(resourcebot_next($id, resourcebot_context($shot, $routes, [])))->toBeNull();
    $shot['screen'] = RESOURCEBOT_COLLECTION_ACTIONS[$action][3];
    $shot['rows'] = [[-1, 'link', 'collection_email_link', 0, '']];
    $previous = $first['step'] + ['screen' => 'collection_manage'];
    $next = resourcebot_next($id, resourcebot_context($shot, $routes, $caps), $previous, 'other');
    expect($lang['resourcebot_' . $next['message']])->not->toBeEmpty();
})->with(array_keys(RESOURCEBOT_COLLECTION_ACTIONS));

it('keeps a collection sharing question separate from the single resource and upload paths', function (): void {
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'][] = [0, 'link', 'managecollectionslink', 0, 'managecollectionslink'];
    $routes = ['managecollectionslink' => 'collection_manage.php'];
    $caps = ['search' => true, 'collections' => true, 'sharingEnabled' => true, 'shareCollections' => true];
    $context = resourcebot_context($shot, $routes, $caps);
    expect(resourcebot_catalogue($context, 'How can I share a collection?'))->toHaveKey('share_collection')
        ->not->toHaveKeys(['share_resource', 'share_upload', 'create_collection_link', 'email_collection'])
        ->and(resourcebot_catalogue($context, 'Share a resource'))->toHaveKey('share_resource');
});

it('keeps setting titles and fixed choices separate from values and record names', function (): void {
    $captions = array_fill_keys(['Appearance', 'Light', 'Dark', 'Sort by', 'Secret', 'Upload'], true);
    $definitions = [
        ['single_select', 'user_pref_appearance', 'Appearance', ['Light', 'Dark'], 'selected' => 'PRIVATE_FIXTURE'],
        ['single_select', 'default_sort', 'Sort by', ['PRIVATE_FIXTURE', 'Light']],
        ['file_input', 'linkedheaderimgsrc', 'Upload', '/PRIVATE_FIXTURE'],
        ['text_input', 'password', 'Secret', true],
        ['html', '<input value="PRIVATE_FIXTURE">'],
        ['text_input', 'custom', 'PRIVATE_FIXTURE', false],
    ];
    expect(resourcebot_setting_labels($definitions, $captions))->toBe([
        'user_pref_appearance' => ['Appearance', 'Light', 'Dark'],
        'default_sort' => 'Sort by',
        'linkedheaderimgsrc' => 'Upload',
    ]);
});

it('distinguishes account appearance from site branding and consent records', function (): void {
    $preferences = 'preferences_userpreference_user_interface';
    $site = 'configure_userpreference_user_interface';
    $consent = 'plugin_consentmanager_manage_consent';
    $extension = [$consent => ['page' => $consent, 'finish' => 'manageconsent-tooltip']];
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'][] = [0, 'link', 'userpreferences', 0, 'userpreferences'];
    $routes = ['userpreferences' => 'user/user_preferences.php', $preferences => 'user/user_preferences.php?section=1'];
    $member = resourcebot_context($shot, $routes, ['search' => true]);
    expect(resourcebot_catalogue($member, 'How do I enable a plugin?'))->toBe([])
        ->and(resourcebot_catalogue($member, 'I want a cookie warning'))->toBe([])
        ->and(array_keys(resourcebot_catalogue($member, 'Is there a dark mode?')))->toBe([$preferences]);
    $shot['rows'][] = [0, 'link', '', 0, $site];
    $shot['rows'][] = [0, 'link', '', 0, $consent];
    $routes += [
        $site => 'admin/admin_system_config.php?section=1', $consent => '/plugins/consentmanager/pages/list.php',
    ];
    $admin = resourcebot_context($shot, $routes, ['admin' => true], $extension);
    expect(resourcebot_catalogue($admin, 'Manage consent records'))->toHaveKey($consent)
        ->and(array_keys(resourcebot_catalogue($admin, 'Show an accept cookies message')))->toBe([$site])
        ->and(array_keys(resourcebot_catalogue($admin, 'No it was a cookie notice')))->toBe([$site])
        ->and(array_keys(resourcebot_catalogue($admin, 'How do I slow the slideshow down?')))->toBe([$site])
        ->and(array_keys(resourcebot_catalogue($admin, 'Change the dark mode logo')))->toBe([$site])
        ->and(array_keys(resourcebot_catalogue($admin, 'Change to dark mode')))->toBe([$preferences]);
});

it('keeps form selections out of initial, subtree and feature tool payloads', function (): void {
    $payloads = static function (int $flag): array {
        $shot = RESOURCEBOT_TEST_SHOT;
        foreach (['checkbox', 'radio', 'option', 'switch', 'button', 'select'] as $role) {
            $shot['rows'][] = [0, $role, 'permissions_inherit', $flag, ''];
        }
        $context = resourcebot_context($shot, []);
        $state = [];
        $payloads = [resourcebot_slice($context)];
        $queries = [
            'get_page_context' => ['root' => $shot['id'] . '-0', 'offset' => 3],
            'find_feature' => ['query' => 'permissions'],
        ];
        foreach ($queries as $name => $args) {
            $call = ['name' => $name, 'arguments' => json_encode($args)];
            $payloads[] = resourcebot_tool($call, $context, $state, static fn() => throw new LogicException(), null);
        }
        return $payloads;
    };
    $checked = $payloads(4);
    expect($checked[1]['nodes'])->toHaveCount(6)
        ->and($checked[2]['controls'])->toHaveCount(6)
        ->and($checked)->toBe($payloads(0));
});

it('keeps active navigation tabs separate from form selections', function (): void {
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'][] = [0, 'tab', '', 4, ''];
    $shot['rows'][] = [0, 'tab', '', 0, ''];
    $nodes = resourcebot_slice(resourcebot_context($shot, []))['nodes'];
    expect($nodes[3]['active'])->toBeTrue()->and($nodes[4])->not->toHaveKey('active');
});

it('explains inherited permissions without prompting to remove inheritance', function (): void {
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['screen'] = 'admin_group_management_edit';
    $shot['rows'][] = [-1, 'checkbox', 'permissions_inherit', 4, ''];
    $routes = ['user_groups' => 'admin/admin_group_management.php'];
    $context = resourcebot_context($shot, $routes);
    expect(resourcebot_next('edit_group_permissions', $context))->toBe(['message' => 'inherited'])
        ->and(resourcebot_next('edit_group_permissions', resourcebot_context($shot, [])))->toBeNull();
});

it('uses only available controls on a chosen resource', function (string $id): void {
    $lang = [];
    require dirname(__DIR__, 2) . '/languages/en.php';
    [$finish, $required, $controls] = RESOURCEBOT_RESOURCE_TASKS[$id];
    $shot = RESOURCEBOT_TEST_SHOT;
    $caps = ['search' => true, $required => true];
    expect(resourcebot_next($id, resourcebot_context($shot, [])))->toBeNull()
        ->and(resourcebot_next($id, resourcebot_context($shot, [], $caps))['step']['until'])->toBe('view')
        ->and($lang['resourcebot_' . $finish])->not->toBeEmpty();
    $shot['screen'] = 'view';
    $previous = [];
    $event = 'other';
    foreach ($controls as $control) {
        $role = match ($control) {
            'resource_rating' => 'group',
            'comment_body' => 'textarea',
            'post_comment' => 'submit',
            default => 'button',
        };
        $shot['rows'] = [[-1, $role, $control, 1, '']];
        $disabled = resourcebot_next($id, resourcebot_context($shot, [], $caps), $previous, $event);
        expect(isset($disabled['step']['target_id']))->toBeFalse();
        $shot['rows'][0][3] = 0;
        $step = resourcebot_next($id, resourcebot_context($shot, [], $caps), $previous, $event);
        expect($step['step']['target_id'])->toBe($shot['id'] . '-0')
            ->and($lang['resourcebot_' . $step['message']])->not->toBeEmpty();
        $previous = $step['step'] + ['screen' => 'view'];
        $event = $previous['transition'] === 'input' ? 'input' : 'activate';
    }
})->with(array_keys(RESOURCEBOT_RESOURCE_TASKS));

it('resolves a personal key to Profile and excludes the admin test tool', function (): void {
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['rows'][] = [0, 'link', 'profile', 0, 'profile'];
    $shot['rows'][] = [0, 'link', '', 0, 'api_test'];
    $routes = ['profile' => 'user/user_profile_edit.php', 'api_test' => 'api_test.php'];
    $tree = resourcebot_context($shot, $routes, ['remoteApi' => true, 'admin' => true]);
    $question = 'How do I find my API key?';
    $tree['guides'] = resourcebot_catalogue($tree, $question);
    expect($tree['guides'])->toBe(['view_api_key' => ['profile', 'profile_api_key']])
        ->and(resourcebot_catalogue($tree, 'How can I test the API?'))->toHaveKey('api_test')
        ->and(resourcebot_catalogue(resourcebot_context($shot, $routes), $question))->toBe([]);
    $state = [];
    $rejected = resourcebot_tool([
        'name' => 'offer_guide',
        'arguments' => json_encode(['guide_id' => 'api_test', 'field_label' => '']),
    ], $tree, $state, static fn() => throw new LogicException(), null);
    expect($rejected)->toHaveKey('error')->and($state)->toBe([]);
});

it('does not substitute another sharing method for an unavailable one', function (): void {
    $shot = RESOURCEBOT_TEST_SHOT;
    $shot['screen'] = 'collection_share';
    $shot['rows'] = [[-1, 'link', 'collection_url_link', 0, '']];
    $routes = ['managecollectionslink' => 'collection_manage.php'];
    $caps = ['shareCollections' => true, 'emailSharing' => true, 'externalLinks' => true];
    $link_only = resourcebot_context($shot, $routes, $caps);
    expect(resourcebot_next('email_collection', $link_only))->toBeNull()
        ->and(resourcebot_next('share_collection', $link_only)['message'])->toBe('collection_url_link');
    $shot['rows'][0][2] = 'collection_email_link';
    $email_only = resourcebot_context($shot, $routes, $caps);
    expect(resourcebot_next('create_collection_link', $email_only))->toBeNull()
        ->and(resourcebot_next('share_collection', $email_only)['message'])->toBe('collection_email_link');
});
