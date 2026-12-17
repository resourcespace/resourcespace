<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

beforeEach(function (): void {
    $this->fixtures = new IntegrationFixtures(['userpermissions', 'resource_access_cache', 'get_resource_data_cache']);
    $this->id = generateRandomTestID(10);
    $this->group = $this->fixtures->group('Collection reader ' . $this->id, 's,g,q,f*');
    $this->reader = $this->fixtures->user('reader' . $this->id, $this->group);
    $this->server = new LocalTestServer();
    $this->fixtures->onCleanup($this->server->close(...));
    $this->server->configure([
        'baseurl' => $this->server->url, 'session_autologout' => false,
        'research_request' => true, 'propose_changes' => true, 'propose_changes_always_allow' => true,
    ]);
    $this->headers = $this->server->signInFixtureUser($this->reader);
});
afterEach(function (): void {
    $this->fixtures->cleanUp();
});

it('checks private collections before requests, actions, downloads or collection selection', function (): void {
    $name = 'Unlisted ' . $this->id;
    $collection = $this->fixtures->collection($GLOBALS['userref'], $name);
    $resource = $this->fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    save_collection($collection, ['allow_changes' => 1]);
    $paths = [
        '/pages/collection_request.php?ref=' . $collection,
        '/pages/ajax/update_search_actions.php?collection=' . $collection,
        '/pages/collections.php?collection=' . $collection . '&reorder=true&order=[]',
        '/pages/search.php?search=!collection' . $collection . '&k=invalid',
        '/pages/collection_download.php?collection=' . $collection . '&k=invalid',
    ];
    foreach ($paths as $path) {
        $result = $this->server->request($path, headers: $this->headers);
        expect($result['status'])->toBe(403, $path)->and($result['body'])->not->toContain($name);
    }
    expect((int) get_user($this->reader)['current_collection'])->not->toBe($collection);
});

it('checks resource visibility independently of permission to request or propose changes', function (): void {
    $resource = $this->fixtures->resource(1, 0);
    expect(put_resource_data($resource, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    foreach (['resource_request', 'propose_changes/propose_changes'] as $page) {
        $path = '/pages/' . $page . '.php?ref=' . $resource;
        expect($this->server->request($path, headers: $this->headers)['status'])->toBe(403, $path);
    }
});

it('requires a form submission to remove a saved search or reorder collection members', function (): void {
    $collection = $this->fixtures->collection($this->reader, 'My searches');
    $resource = $this->fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $second = $this->fixtures->resource(1, 0);
    expect(add_resource_to_collection($second, $collection))->toBeTrue();
    update_collection_order([$resource, $second], $collection);
    add_saved_search($collection);
    $saved = get_saved_searches($collection)[0]['ref'];
    $path = '/pages/collections.php?collection=' . $collection;
    $this->server->request($path . '&removesearch=' . $saved, headers: $this->headers);
    $reorder = $path . '&reorder=true';
    $order = json_encode([$second, $resource]);
    $this->server->request($reorder . '&order=' . urlencode($order), headers: $this->headers);
    expect(get_saved_searches($collection))->toHaveCount(1)
        ->and(get_collection_resources($collection))->toBe([$resource, $second]);
    $form = $this->server->request('/pages/research_request.php?assign=1', headers: $this->headers);
    expect($form['body'])->not->toContain('name="as_user"');
    $token = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action, "research_request.php")]');
    expect($token)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $this->server->request($path, ['removesearch' => $saved] + $token, $this->headers);
    expect(get_saved_searches($collection))->toBeEmpty();
    $this->server->request($reorder, ['order' => $order] + $token, $this->headers);
    expect(get_collection_resources($collection))->toBe([$second, $resource]);
});

it('requires a viewable member when selecting a promoted collection image', function (): void {
    $collection = $this->fixtures->collection($this->reader, 'Promoted album');
    $resource = $this->fixtures->resource(1, 0);
    expect(save_collection($collection, ['home_page_image' => $resource]))->toBeFalse()
        ->and(add_resource_to_collection($resource, $collection))->toBeTrue();
    save_collection($collection, ['home_page_image' => $resource]);
    expect((int) get_collection($collection)['home_page_image'])->toBe($resource);
    expect(put_resource_data($resource, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    // Simulate a new request after the resource was made confidential.
    setup_user(get_user($this->reader));
    $GLOBALS['userpermissions'] = ['s', 'g', 'h'];
    unset($GLOBALS['get_resource_data_cache'][$resource], $GLOBALS['resource_access_cache'][$resource]);
    expect(get_resource_access($resource))->toBe(RESOURCE_ACCESS_CONFIDENTIAL);
    expect(save_collection($collection, ['home_page_image' => $resource]))->toBeFalse()
        ->and(promoted_collection_preview(get_collection($collection)))->toBeNull();
});

it('binds research collections only for research managers', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/research_functions.php';
    $owner = (int) $GLOBALS['userref'];
    ps_query(
        'INSERT INTO research_request (name, created, user, status) VALUES (?, NOW(), ?, 0)',
        ['s', 'Research ' . $this->id, 'i', $owner]
    );
    $request = (int) sql_insert_id();
    $this->fixtures->onCleanup(static function () use ($request): void {
        $collection = get_research_request_collection($request);
        ps_query('DELETE FROM research_request WHERE ref = ?', ['i', $request]);
        if ($collection) {
            delete_collection($collection);
        }
    });
    $path = '/pages/collections.php';
    $form = $this->server->request('/pages/research_request.php?assign=1', headers: $this->headers);
    expect($form['body'])->not->toContain('name="as_user"');
    $token = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action, "research_request.php")]');
    $result = $this->server->request($path, ['research' => $request] + $token, $this->headers);
    expect($result['status'])->toBe(403)->and(get_research_request_collection($request))->toBeFalse();

    $group = $this->fixtures->group('Research manager ' . $this->id, 's,g,q,f*,r');
    $manager = $this->fixtures->user('researcher' . $this->id, $group);
    $headers = $this->server->signInFixtureUser($manager);
    $this->server->request($path . '?research=' . $request, headers: $headers);
    expect(get_research_request_collection($request))->toBeFalse();
    $form = $this->server->request('/pages/research_request.php?assign=1', headers: $headers);
    expect($form['body'])->toContain('name="as_user"');
    $token = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action, "research_request.php")]');
    $this->server->request($path, ['research' => $request] + $token, $headers);
    $collection = get_research_request_collection($request);
    expect($collection)->toBeGreaterThan(0)->and((int) get_collection($collection)['user'])->toBe($owner);
});

it('keeps hidden original filenames out of collection feedback and its email summary', function (): void {
    $field = (int) $GLOBALS['filename_field'];
    $outbox = tempnam(sys_get_temp_dir(), 'rs-feedback-');
    $this->fixtures->onCleanup(static fn () => try_unlink($outbox));
    $this->server->configure([
        'baseurl' => $this->server->url, 'feedback_resource_select' => true,
        'collection_feedback_display_field' => $field, 'rs_test_mail_outbox' => $outbox,
    ]);
    $owner = $this->fixtures->user('owner' . $this->id, $this->group);
    ps_query('UPDATE user SET email = ? WHERE ref = ?', ['s', 'feedback@example.test', 'i', $owner]);
    $collection = $this->fixtures->collection($owner, 'Feedback ' . $this->id);
    $resource = $this->fixtures->resource(1, 0);
    $filename = 'Original' . $this->id . '.jpg';
    update_field($resource, $field, $filename);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $group = $this->fixtures->group('Limited fields ' . $this->id, 's,g,f*,f-' . $field);
    $limited = $this->fixtures->user('limited' . $this->id, $group);
    $path = '/pages/collection_feedback.php?collection=' . $collection;
    foreach ([$limited, $this->reader] as $reader) {
        ps_query('UPDATE user SET fullname = ? WHERE ref = ?', ['s', 'Feedback reader', 'i', $reader]);
        ps_query('INSERT INTO user_collection (collection, user, request_feedback) VALUES (?, ?, 1)', [
            'i', $collection, 'i', $reader,
        ]);
        $headers = $this->server->signInFixtureUser($reader);
        $form = $this->server->request($path, headers: $headers);
        expect($form['body'])->toContain('select_' . $resource)
            ->and(str_contains($form['body'], $filename))->toBe($reader === $this->reader);
        $fields = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action, "collection_feedback.php")]');
        $post = ['save' => 'yes', 'comment' => 'Fixture feedback', 'select_' . $resource => 'yes'];
        $sent = $this->server->request($path, $post + $fields, $headers);
        expect($sent['status'])->toBe(200)->and($sent['body'])->toContain(escape($GLOBALS['lang']['feedbacksent']));
        $mail = file_get_contents($outbox);
        expect($mail)->toContain('Fixture feedback')
            ->and(str_contains($mail, $filename))->toBe($reader === $this->reader);
    }
});

it('limits collection request back links to local application URLs', function (): void {
    $collection = $this->fixtures->collection($this->reader, 'Requested ' . $this->id);
    $path = '/pages/collection_request.php?ref=' . $collection . '&backlink=';
    $back = $this->server->url . '/pages/search.php?search=example';
    $valid = $this->server->request($path . rawurlencode($back), headers: $this->headers);
    expect($valid['body'])->toContain("href='" . $back . "'");
    $other = 'https://example.test/elsewhere';
    $invalid = $this->server->request($path . rawurlencode($other), headers: $this->headers);
    expect($invalid['body'])->not->toContain("href='" . $other . "'");
});

it('requires management access to revoke a custom grant on the share page', function (): void {
    $resource = $this->fixtures->resource(1, 0);
    $this->server->configure(['baseurl' => $this->server->url, 'allow_share' => true]);
    open_access_to_user($this->reader, $resource, '');
    foreach (['s,g,q,f*,v,e0,z0', 's,g,q,f*,v', 's,g,q,f*,v,e0'] as $index => $permissions) {
        $group = $this->fixtures->group('Revocation ' . $index . $this->id, $permissions);
        $user = $this->fixtures->user('revoker' . $index . $this->id, $group);
        $headers = $this->server->signInFixtureUser($user);
        $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], '');
        $post = [
            'deleteusercustomaccess' => 'yes',
            'user' => $this->reader,
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'resourceshareform'),
        ];
        $this->server->request('/pages/resource_share.php?ref=' . $resource, $post, $headers);
        expect(get_custom_access_user($resource, $this->reader) === false)->toBe($index === 2);
    }
});
