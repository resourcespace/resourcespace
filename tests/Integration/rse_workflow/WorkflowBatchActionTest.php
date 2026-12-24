<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('offers a configured workflow action and moves only eligible search or collection results', function (string $scope): void {
    $fixtures = new IntegrationFixtures(['lang']);
    try {
        $id = generateRandomTestID(10);
        $admin = $fixtures->user('workflow_batch_' . $id, 3);
        $session = generateSecureKey(32);
        ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
            's', $session, 'i', $admin,
        ]);
        $fixtures->onCleanup(static function () use ($admin): void {
            foreach (ps_array('SELECT message AS value FROM user_message WHERE user = ?', ['i', $admin]) as $message) {
                message_remove($message);
            }
        });
        $term = 'WorkflowCatalogue' . $id;
        $open = $fixtures->resource(1, 0, $admin);
        $restricted = $fixtures->resource(1, 0, $admin);
        $different_state = $fixtures->resource(1, 1, $admin);
        $elsewhere = $fixtures->resource(1, 0, $admin);
        ps_query('UPDATE resource SET access = ? WHERE ref IN (?, ?)', [
            'i', RESOURCE_ACCESS_RESTRICTED, 'i', $restricted, 'i', $different_state,
        ]);
        $errors = [];
        foreach ([$open, $restricted, $different_state] as $ref) {
            expect(update_field($ref, $GLOBALS['view_title_field'], $term, $errors))->toBeTrue();
        }

        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure([
            'baseurl' => $server->url, 'session_autologout' => false, 'search_all_workflow_states' => true,
            'advanced_search_archive_select' => true, 'disable_daily_stat' => true,
        ]);
        $headers = $server->sessionHeaders($session);
        $root = '/pages/rse_workflow/';
        $edit = $root . 'edit_action.php?ref=new';
        $xpath_for = static function (array $page): DOMXPath {
            expect($page['status'])->toBe(200);
            $document = new DOMDocument();
            $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            return new DOMXPath($document);
        };
        if ($scope === 'single resource') {
            $admin_path = '/pages/admin/admin_home.php';
            foreach ([$root . 'edit_workflow.php', $root . 'edit_workflow_actions.php', $edit] as $next) {
                $page = $xpath_for($server->request($admin_path, headers: $headers));
                $link = $page->evaluate('string(//a[contains(@href,"' . $next . '")]/@href)');
                $url = parse_url($link);
                $admin_path = ($url['path'] ?? '') . (isset($url['query']) ? '?' . $url['query'] : '');
                expect($admin_path)->toBe($next);
            }
        }
        $form = $server->request($edit, headers: $headers);
        expect($form['status'])->toBe(200);
        $hidden = LocalTestServer::hiddenFields($form['body'], '//form[@id="form_workflow_action"]');
        expect($hidden)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $name = 'Review catalogue ' . $id;
        $button_text = 'Send for editorial review';
        $description = 'Send the selected resources for review';
        $saved = $server->request($edit, $hidden + [
            'actionname' => $name, 'actiontext' => $description,
            'buttontext' => $button_text, 'from0' => 'yes', 'actionto' => '-1',
        ], $headers);
        expect($saved['status'])->toBe(200);
        $action = (int) ps_value('SELECT ref AS value FROM workflow_actions WHERE name = ?', ['s', $name], 0);
        expect($action)->toBeGreaterThan(0);
        $fixtures->onCleanup(static function () use ($action): void {
            ps_query('DELETE FROM workflow_actions WHERE ref = ?', ['i', $action]);
            clear_query_cache('workflow');
        });

        if ($scope === 'single resource') {
            $state_path = $root . 'edit_state.php?code=-1';
            $state = $server->request($state_path, headers: $headers);
            $settings = LocalTestServer::hiddenFields($state['body'], '//form[@id="form_workflow_state"]');
            $settings['icon'] = WORKFLOW_DEFAULT_ICONS[-1];
            expect($xpath_for($state)->query('//input[@id="more_notes" and @checked]')->length)->toBe(0);
            $fixtures->onCleanup(static fn () => $server->request($state_path, $settings, $headers));
            $notify = $settings + ['notify_user' => '1'];
            $enabled = $server->request($state_path, $notify + ['more_notes' => '1'], $headers);
            expect($xpath_for($enabled)->query('//input[@id="more_notes" and @checked]')->length)->toBe(1);

            $headers[] = 'X-Modal-Request: 1';
            $shell = $xpath_for($server->request('/pages/view.php?ref=' . $open, headers: $headers));
            $tab = '//a[@id="workflow" and contains(concat(" ", normalize-space(@class), " "), " tab ")]';
            $heading = $GLOBALS['lang']['rse_workflow_manage_workflow'];
            expect($shell->evaluate('normalize-space(' . $tab . ')'))->toBe($heading);
            $route = parse_url($shell->evaluate('string(' . $tab . '/@href)'));
            parse_str($route['query'] ?? '', $params);
            expect($route['path'])->toBe('/pages/view/workflow.php')->and($params['ref'])->toBe((string) $open);

            $view = $server->request($route['path'] . '?' . $route['query'], headers: $headers);
            $actions = $xpath_for($view);
            $panel = '//*[contains(concat(" ", normalize-space(@class), " "), " resource-workflow ")]';
            $radios = $panel . '//input[@type="radio" and @name="workflowaction"]';
            $radio = $radios . '[@value="' . $action . '"]';
            $hint = $radio . '/ancestor::label[1]//*[contains(@class,"resource-workflow-description")]';
            expect($actions->evaluate('normalize-space(' . $panel . '//h2)'))->toBe($heading)
                ->and($actions->evaluate('normalize-space(' . $hint . ')'))->toBe($description)
                ->and($actions->evaluate('string(' . $radio . '/@data-workflow-label)'))->toBe($button_text)
                ->and($actions->query($panel . '//button[@data-workflow-submit and @disabled]')->length)->toBe(1)
                ->and($actions->query($radios . '[@checked]')->length)->toBe(0);
            $alternatives = static function (DOMXPath $page) use ($radios): array {
                $values = [];
                foreach ($page->query($radios) as $input) {
                    $values[] = $input->getAttribute('data-workflow-label');
                }
                return $values;
            };
            expect($alternatives($actions))->toContain('Archive', 'Return to review', 'Return to user review')
                ->not->toContain('Publish');
            $other = $xpath_for($server->request(
                '/pages/view/workflow.php?ref=' . $different_state,
                headers: $headers
            ));
            expect($alternatives($other))->toContain('Archive')
                ->not->toContain($button_text)
                ->not->toContain('Return to review')
                ->not->toContain('Return to user review')
                ->not->toContain('Publish');

            $selector = '//form[@id="resource_' . $open . '_workflowaction' . $action . '"]';
            $note_field = 'more_workflow_action_' . $action;
            $textarea = $selector . '//textarea[@name="' . $note_field . '" and not(@required)]';
            expect($actions->query($textarea)->length)->toBe(1);
            $submit = parse_url($actions->evaluate('string(' . $selector . '/@action)'));
            parse_str($submit['query'] ?? '', $params);
            expect($submit['path'])->toBe('/pages/view.php')
                ->and($params['ref'])->toBe((string) $open)
                ->and($params['tab'])->toBe('workflow');
            $path = $submit['path'] . '?' . $submit['query'];
            $fields = LocalTestServer::hiddenFields($view['body'], $selector);
            $csrf = $GLOBALS['CSRF_token_identifier'];
            expect($fields[$csrf])->not->toBeEmpty()
                ->and($fields['workflowaction'])->toBe((string) $action)
                ->and($fields['rse_workflow_action_' . $action])->toBe('true')
                ->and($fields['resource_status_check_' . $action])->toBe('0');

            $without_token = array_diff_key($fields, [$csrf => true]);
            $get = $server->request($path . '&' . http_build_query($without_token), headers: $headers);
            expect($get['status'])->toBe(200)
                ->and((int) get_resource_data($open, false)['archive'])->toBe(0);
            $headers[] = 'X-Resource-Content: 1';
            foreach ([$without_token, [$csrf => 'invalid'] + $fields] as $invalid) {
                expect($server->request($path, $invalid, $headers)['status'])->toBe(400)
                    ->and((int) get_resource_data($open, false)['archive'])->toBe(0);
            }
            $status = 'resource_status_check_' . $action;
            $archive = $actions->evaluate('string(' . $radios . '[@data-workflow-label="Archive"]/@value)');
            $invalid_actions = [
                'missing status' => array_diff_key($fields, [$status => true]),
                'stale status' => [$status => '1'] + $fields,
                'multiple actions' => ['rse_workflow_action_' . $archive => 'true'] + $fields,
            ];
            foreach ($invalid_actions as $case => $invalid) {
                $error = $xpath_for($server->request($path, $invalid, $headers));
                expect($error->query('//*[@data-workflow-feedback and @role="alert"]')->length)->toBe(1, $case)
                    ->and((int) get_resource_data($open, false)['archive'])->toBe(0, $case);
            }

            $note = 'Reviewed ' . $id;
            $fields[$note_field] = $note;
            $moved = $xpath_for($server->request($path, $fields, $headers));
            expect($moved->evaluate('normalize-space(//*[@data-workflow-feedback])'))->not->toBeEmpty()
                ->and($moved->evaluate('string(//*[@data-archive-state]/@data-archive-state)'))->toBe('-1')
                ->and((int) get_resource_data($open, false)['archive'])->toBe(-1)
                ->and((int) get_resource_data($different_state, false)['archive'])->toBe(1);
            expect($alternatives($moved))->toContain('Publish', 'Return to user review', 'Archive')
                ->not->toContain($button_text)
                ->not->toContain('Return to review');
            $log = get_resource_log($open, 1, ['r.type' => LOG_CODE_STATUS_CHANGED]);
            $messages = [];
            message_get($messages, $admin);
            expect($log['data'][0]['notes'])->toBe($note)
                ->and($messages)->toHaveCount(1)
                ->and($messages[0]['message'])->toContain($note);

            // Disable notes after another form was opened. The action can still run without the stale note.
            $tab_path = '/pages/view/workflow.php?ref=' . $restricted;
            $next = $server->request($tab_path, headers: $headers);
            $form = '//form[@id="resource_' . $restricted . '_workflowaction' . $action . '"]';
            $post = LocalTestServer::hiddenFields($next['body'], $form);
            $server->request($state_path, $notify, $headers);
            $disabled = $xpath_for($server->request($tab_path, headers: $headers));
            expect($disabled->query($form)->length)->toBe(1)
                ->and($disabled->query($panel . '//textarea[@data-workflow-note]')->length)->toBe(0);
            $blocked = 'Discard ' . $id;
            $next_path = '/pages/view.php?ref=' . $restricted . '&tab=workflow';
            $result = $xpath_for($server->request($next_path, $post + [$note_field => $blocked], $headers));
            expect($result->query('//*[@data-workflow-feedback and @role="status"]')->length)->toBe(1);
            $log = get_resource_log($restricted, 1, ['r.type' => LOG_CODE_STATUS_CHANGED]);
            $messages = [];
            message_get($messages, $admin);
            expect((int) get_resource_data($restricted, false)['archive'])->toBe(-1)
                ->and($log['data'][0]['notes'])->toBe('')
                ->and($messages)->toHaveCount(2)
                ->and(array_column($messages, 'message'))->each->not->toContain($blocked);
            return;
        }
        $params = ['search' => $term, 'archive' => '0,1'];
        $affected = [$open, $restricted];
        if ($scope === 'restricted search') {
            $advanced_path = '/pages/search_advanced.php';
            $advanced = $server->request($advanced_path, headers: $headers);
            // DOMDocument can mistake closing tags in inline JavaScript for the end of the form.
            $advanced['body'] = preg_replace('~(<script\b[^>]*>).*?(</script\s*>)~is', '$1$2', $advanced['body']);
            $form = '//form[@id="advancedform"]';
            $access_option = $form . '//select[@name="access"]/option[@value="' . RESOURCE_ACCESS_RESTRICTED . '"]';
            expect($xpath_for($advanced)->evaluate('normalize-space(' . $access_option . ')'))
                ->toBe($GLOBALS['lang']['access' . RESOURCE_ACCESS_RESTRICTED]);
            $fields = LocalTestServer::hiddenFields($advanced['body'], $form);
            $results = $server->request($advanced_path, array_replace($fields, [
                'allfields' => $term, 'archive' => [0, 1], 'access' => RESOURCE_ACCESS_RESTRICTED,
                'resourcetype1' => 'yes',
            ]), $headers);
            expect($results['status'])->toBe(302);
            $url = parse_url($results['headers']['location']);
            expect($url['path'])->toBe('/pages/search.php');
            $menu_path = $url['path'] . '?' . $url['query'];
            $menu = '';
            $affected = [$restricted];
        } elseif ($scope === 'collection') {
            $collection = $fixtures->collection($admin, 'Workflow selection ' . $id);
            expect(add_resource_to_collection($open, $collection))->toBeTrue()
                ->and(add_resource_to_collection($different_state, $collection))->toBeTrue();
            $menu_path = '/pages/collections.php?collection=' . $collection;
            $menu = '//select[@id="collections_action_selection_bottom_' . $collection . '"]';
            $affected = [$open];
        } else {
            $menu_path = '/pages/search.php?' . http_build_query($params);
            $menu = '';
        }
        $results = $server->request($menu_path, headers: $headers);
        expect($results['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($results['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $option = $menu . '//option[@value="rse_workflow_move_to_workflow~' . $action . '"]';
        $xpath = new DOMXPath($document);
        expect($xpath->evaluate('normalize-space(' . $option . ')'))->toBe($button_text);
        $route = parse_url($xpath->evaluate('string(' . $option . '/@data-url)'));
        expect($route['path'])->toBe($root . 'batch_action.php');
        $action_path = $route['path'] . '?' . $route['query'];

        $confirmation = $server->request($action_path, headers: $headers);
        expect($confirmation['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($confirmation['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $count = str_replace('%count', (string) count($affected), text('rse_workflow_affected_resources'));
        $button = '//button[contains(@onclick, "process_wf_action")]';
        expect($xpath->evaluate('normalize-space(' . $button . '/../preceding-sibling::p[1])'))->toBe($count);
        $token = $xpath->evaluate('string(' . $button . '/@data-csrf-token)');
        expect($token)->not->toBeEmpty();
        $applied = $server->request($action_path, [
            'ajax' => 'true', 'process_action' => 'true', $GLOBALS['CSRF_token_identifier'] => $token,
        ], $headers);
        expect($applied['status'])->toBe(200);
        $result = json_decode($applied['body'], true, flags: JSON_THROW_ON_ERROR);
        expect($result['status'])->toBe('success')->and($result['data'])->toEqualCanonicalizing($affected);
        foreach ([$open => 0, $restricted => 0, $different_state => 1, $elsewhere => 0] as $ref => $state) {
            expect((int) get_resource_data($ref, false)['archive'])->toBe(in_array($ref, $affected, true) ? -1 : $state);
        }
    } finally {
        $fixtures->cleanUp();
    }
})->with(['search', 'restricted search', 'collection', 'single resource']);

$delegated = null;
it('rechecks delegated workflow actions and protects log details', function () use (&$delegated): void {
    $delegated = new IntegrationFixtures(['lang']);
    $id = generateRandomTestID(16);
    $actions = array_column(rse_workflow_get_actions(), 'ref', 'buttontext');
    $review = $actions['Return to review'];
    $archive_only = 's,g,f*,wf' . $actions['Archive'];
    $permissions = $archive_only . ',wf' . $review;
    $group = $delegated->group('Workflow delegates ' . $id, $permissions);
    $username = 'reviewer' . $id;
    $user = $delegated->user($username, $group);
    $ref = $delegated->resource(1, 0);
    $errors = [];
    expect(update_field($ref, $GLOBALS['view_title_field'], 'Delegated review ' . $id, $errors))->toBeTrue();

    $server = new LocalTestServer();
    $delegated->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'disable_daily_stat' => true]);
    $headers = $server->signInFixtureUser($user);
    $headers[] = 'X-Modal-Request: 1';
    $tab = '/pages/view/workflow.php?ref=' . $ref;
    $view = $server->request($tab, headers: $headers);
    expect($view['status'])->toBe(200);
    $form = '//form[@id="resource_' . $ref . '_workflowaction' . $review . '"]';
    $fields = LocalTestServer::hiddenFields($view['body'], $form);
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);

    // Keep Archive available while revoking the action in the open form.
    $path = '/pages/view.php?ref=' . $ref . '&tab=workflow';
    $post_headers = [...$headers, 'X-Resource-Content: 1'];
    expect(save_usergroup($group, ['permissions' => $archive_only]))->toBeTrue();
    $denied = $server->request($path, $fields, $post_headers);
    expect($denied['status'])->toBe(200)
        ->and($denied['body'])->toContain('role="alert"', escape($GLOBALS['lang']['error-permissiondenied']))
        ->and((int) get_resource_data($ref, false)['archive'])->toBe(0);

    expect(save_usergroup($group, ['permissions' => $permissions]))->toBeTrue();
    $moved = $server->request($path, $fields, $post_headers);
    expect($moved['status'])->toBe(200)
        ->and((int) get_resource_data($ref, false)['archive'])->toBe(-1)
        ->and($moved['body'])->not->toContain($username);
    $without_log = $server->request($tab, headers: $headers);
    expect($without_log['status'])->toBe(200)->and($without_log['body'])->not->toContain($username);
    expect(save_usergroup($group, ['permissions' => $permissions . ',v']))->toBeTrue();
    $with_log = $server->request($tab, headers: $headers);
    expect($with_log['status'])->toBe(200)->and($with_log['body'])->toContain($username);
})->after(function () use (&$delegated): void {
    $delegated?->cleanUp();
});

it('creates a workflow state and applies its edited icon to contributions and search thumbnails', function (): void {
    $fixtures = new IntegrationFixtures([
        'use_error_exception', 'additional_archive_states', 'fixed_archive_states', 'lang', 'wfstates',
        'searchstates', 'workflowicons',
    ]);
    try {
        $GLOBALS['use_error_exception'] = true;
        $id = generateRandomTestID(12);
        $user = $fixtures->user('stateadmin' . $id, 3);
        $group = $fixtures->group('Workflow reviewers ' . $id, 's,g,f*');
        $name = 'Editorial review ' . $id;
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure([
            'baseurl' => $server->url, 'session_autologout' => false,
            'thumbs_display_archive_state' => true, 'search_all_workflow_states' => true,
        ]);
        $headers = $server->signInFixtureUser($user);
        $path = '/pages/rse_workflow/edit_state.php?code=';
        $selector = '//form[@id="form_workflow_state"]';
        $response = $server->request($path . 'new', headers: $headers);
        $form = LocalTestServer::hiddenFields($response['body'], $selector);
        expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $server->request($path . 'new', $form + ['name' => $name, 'icon' => 'clock'], $headers);
        $code = ps_value('SELECT code AS value FROM archive_states WHERE name = ?', ['s', $name], null);
        expect($code)->not->toBeNull();
        $fixtures->onCleanup(static function () use ($code): void {
            ps_query('DELETE FROM archive_states WHERE code = ?', ['i', $code]);
            clear_query_cache('workflow');
        });
        $response = $server->request($path . $code, headers: $headers);
        $form = LocalTestServer::hiddenFields($response['body'], $selector);
        $server->request($path . $code, array_replace($form, ['name' => $name, 'icon' => 'star', 'notify_group' => $group]), $headers);
        $stored = ps_query('SELECT icon, notify_group FROM archive_states WHERE code = ?', ['i', $code])[0];
        expect($stored['icon'])->toBe('star')->and((int) $stored['notify_group'])->toBe($group);
        $ref = $fixtures->resource(1, 0, $user);
        // Normal review permissions supply the default pending state. The workflow hook adds the notified group's state.
        $permissions = 's,g,f*,e-1,e0,e' . $code;
        expect(save_usergroup($group, ['permissions' => $permissions]))->toBeTrue();
        $outsiders = $fixtures->group('Other reviewers ' . $id, $permissions);
        $reviewer = $fixtures->user('reviewer' . $id, $group);
        $muted = $fixtures->user('muted' . $id, $group);
        $outsider = $fixtures->user('outside' . $id, $outsiders);
        $server->configure(['actions_enable' => true]);
        $sessions = [];
        foreach ([$reviewer => true, $muted => false, $outsider => true] as $recipient => $enabled) {
            $sessions[$recipient] = $server->signInFixtureUser($recipient);
            foreach (
                [
                'actions_resource_review' => true,
                'user_pref_resource_notifications' => $enabled,
                ] as $option => $value
            ) {
                expect(set_config_option($recipient, $option, $value))->toBeTrue();
                $fixtures->onCleanup(static fn () => remove_config_option($recipient, $option));
            }
        }
        $listed = static function (int $recipient) use ($server, $sessions, $ref): bool {
            $actions = $server->request(
                '/pages/user/user_actions.php?actiontype=resourcereview&per_page_list=99999',
                headers: $sessions[$recipient]
            );
            expect($actions['status'])->toBe(200);
            $document = new DOMDocument();
            $document->loadHTML($actions['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $link = '//tr/td/a[contains(@href,"/pages/edit.php?") and normalize-space(.)="' . $ref . '"]';
            return (new DOMXPath($document))->query($link)->length > 0;
        };
        expect($listed($reviewer))->toBeFalse();
        // The state was created by the HTTP server after the fixture process initialised its workflow settings.
        initialise_workflow();
        update_archive_status($ref, (int) $code, [0]);
        expect((int) get_resource_data($ref, false)['archive'])->toBe((int) $code)
            ->and($listed($reviewer))->toBeTrue()
            ->and($listed($muted))->toBeFalse()
            ->and($listed($outsider))->toBeFalse();
        $search = '/pages/search.php?' . http_build_query(['search' => '!resource' . $ref, 'archive' => $code, 'display' => 'thumbs']);
        $selectors = [
            '/pages/contribute.php' => "//a[contains(@href,'archive={$code}') and contains(.,'{$name}')]//i[@class='icon-star']",
            $search => "//*[@id='ResourceShell{$ref}']//*[contains(@class,'resource-card-status') and contains(.,'{$name}')]/i[@class='icon-star']",
        ];
        foreach ($selectors as $url => $selector) {
            $page = $server->request($url, headers: $headers);
            $document = new DOMDocument();
            $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            expect((new DOMXPath($document))->query($selector)->length)->toBe(1, $url);
        }
    } finally {
        $fixtures->cleanUp();
    }
});
