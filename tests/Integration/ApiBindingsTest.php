<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

foreach ([
    'image_processing', 'api_functions', 'ajax_functions', 'api_bindings',
    'login_functions', 'dash_functions', 'tab_functions',
] as $include) {
    require_once RESOURCESPACE_BASE_PATH . '/include/' . $include . '.php';
}

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'enable_related_resources', 'comments_resource_enable', 'valid_upload_paths', 'userpermissions',
        'get_resource_data_cache', 'resource_access_cache', 'anonymous_login', 'usersearchfilter', 'k', 'custom_access',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('requires collection deletion rights even when the collection is writable', function (
    string $role,
    bool $allowed,
    string $entry
) use (&$fixtures): void {
    $server = $_SERVER;
    $fixtures->onCleanup(static function () use ($server): void {
        $_SERVER = $server;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $id = generateRandomTestID(16);
    $group = $fixtures->group('Collection users ' . $id, 's,g,f*');
    $owner = $fixtures->user('owner_' . $id, $group);
    $actor = match ($role) {
        'administrator', 'request' => $GLOBALS['userref'],
        'public', 'attached' => $fixtures->user('editor_' . $id, $group),
        default => $owner,
    };

    $collection = $fixtures->collection(
        $owner,
        'Shared ' . $id,
        allowchanges: 1,
        cant_delete: (int) ($role === 'protected'),
        public: $role === 'public',
        extraparams: $role === 'request' ? ['type' => COLLECTION_TYPE_REQUEST] : []
    );
    if ($role === 'attached') {
        save_collection($collection, ['users' => 'editor_' . $id]);
    }
    $resource = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $key = generate_collection_access_key($collection, 0, '', RESOURCE_ACCESS_FULL);
    expect($key)->toBeString()->not->toBeEmpty();

    $user = get_user($actor);
    expect($user)->toBeArray();
    setup_user($user);
    $GLOBALS['k'] = $role === 'external' ? $key : '';
    $details = get_collection($collection);
    expect(collection_writeable($collection))->toBeTrue()
        ->and(can_delete_collection($details, $actor, $GLOBALS['k']))->toBe($allowed);

    $result = $entry === 'API' ? api_delete_collection((string) $collection) : delete_collection($collection);
    expect(get_collection($collection))->toBe($allowed ? false : $details)
        ->and($result)->toBe($allowed ? null : false)
        ->and(get_collection_resources($collection))->toBe($allowed ? [] : [$resource])
        ->and((int) ps_value(
            'SELECT COUNT(*) AS value FROM external_access_keys WHERE collection = ? AND access_key = ?',
            ['i', $collection, 's', $key],
            -1
        ))->toBe($allowed ? 0 : 1)
        ->and(get_resource_data($resource, false))->not->toBeFalse();
})->with([
    'owner' => ['owner', true],
    'administrator' => ['administrator', true],
    'public contributor' => ['public', false],
    'attached private contributor' => ['attached', false],
    'owner using an external share' => ['external', false],
    'owner of a protected collection' => ['protected', false],
    'administrator of a request collection' => ['request', false],
])->with(['API', 'helper']);

it('limits API metadata to the resource and field access of the reader', function (int $access) use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $resource = $fixtures->resource(1, 0);
    $visible = $fixtures->field('Visible ' . $id);
    $hidden = $fixtures->field('Full access only ' . $id);
    $denied = $fixtures->field('Denied ' . $id);
    ps_query('UPDATE resource_type_field SET hide_when_restricted = 1 WHERE ref = ?', ['i', $hidden]);
    clear_query_cache('schema');
    $errors = [];
    foreach ([$visible, $hidden, $denied] as $field) {
        expect(update_field($resource, $field, "Value {$field}", $errors))->toBeTrue();
    }
    if ($access !== RESOURCE_ACCESS_FULL) {
        expect(put_resource_data($resource, ['access' => $access]))->toBeTrue();
    }
    $group = $fixtures->group('API readers ' . $id, "s,g,f*,f-{$denied}");
    setup_user(get_user($fixtures->user('api_reader_' . $id, $group)));
    unset($GLOBALS['get_resource_data_cache'][$resource], $GLOBALS['resource_access_cache'][$resource]);
    expect(get_resource_access($resource))->toBe($access);

    $result = api_get_resource_field_data((string) $resource);
    if ($access === RESOURCE_ACCESS_CONFIDENTIAL) {
        expect($result)->toBeFalse()
            ->and(api_get_data_by_field($resource, $visible))->toBeFalse();
        return;
    }

    expect(api_get_data_by_field($resource, $visible))->not->toBeFalse()
        ->and(api_get_data_by_field($resource, $denied))->toBeFalse();
    if ($access === RESOURCE_ACCESS_RESTRICTED) {
        expect(api_get_data_by_field($resource, $hidden))->toBeFalse();
    } else {
        expect(api_get_data_by_field($resource, $hidden))->not->toBeFalse();
    }

    expect(array_is_list($result))->toBeTrue();
    $values = array_column($result, 'value', 'ref');
    expect($values)->toHaveKey($visible, "Value {$visible}")->not->toHaveKey($denied);
    if ($access === RESOURCE_ACCESS_RESTRICTED) {
        expect($values)->not->toHaveKey($hidden);
    } else {
        expect($values)->toHaveKey($hidden, "Value {$hidden}");
    }
})->with([RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED, RESOURCE_ACCESS_CONFIDENTIAL]);

it('requires resource edit access and a permitted destination for API type changes', function (
    string $permissions,
    string $target,
    bool $allowed
) use (&$fixtures): void {
    $server = $_SERVER;
    $fixtures->onCleanup(static function () use ($server): void {
        $_SERVER = $server;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $id = generateRandomTestID(10);
    $resource = $fixtures->resource(1, 0);
    $field = $fixtures->field('Photo only ' . $id, 1, FIELD_TYPE_CHECK_BOX_LIST, 'photo_' . $id);
    $node = set_node(null, $field, 'Photo option', '', 10);
    add_resource_nodes($resource, [$node]);
    $before = get_resource_nodes($resource);
    $group = $fixtures->group('API users ' . $id, $permissions);
    setup_user(get_user($fixtures->user('api_user_' . $id, $group)));
    unset($GLOBALS['resource_access_cache']);
    expect(get_edit_access($resource))->toBe(str_contains($permissions, 'e0'));
    $changed = api_update_resource_type((string) $resource, $target);
    expect((int) get_resource_data($resource, false)['resource_type'])->toBe($allowed ? 2 : 1)
        ->and($changed)->toBe($allowed);
    if (!$allowed) {
        expect(get_resource_nodes($resource))->toBe($before);
    }
})->with([
    'viewer' => ['s,g,f*', '2', false],
    'editor' => ['s,g,f*,e0', '2', true],
    'blocked destination' => ['s,g,f*,e0,XU2', '02', false],
    'hidden destination' => ['s,g,f*,e0,T2', '2', false],
    'read-only destination' => ['s,g,f*,e0,XE2', '2', false],
    'missing destination' => ['s,g,f*,e0', '999999', false],
]);

it('rejects invalid resource references and other users’ upload templates', function () use (&$fixtures): void {
    $server = $_SERVER;
    $fixtures->onCleanup(static function () use ($server): void {
        $_SERVER = $server;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $user = $fixtures->user('api_template_' . generateRandomTestID(10), 3);
    expect(is_valid_api_resource_ref(-$GLOBALS['userref']))->toBeTrue();
    foreach ([0, -$user, ['ref' => 1], 'invalid', 2147483647] as $ref) {
        expect(api_get_resource_field_data($ref))->toBeFalse()
            ->and(api_update_resource_type($ref, 2))->toBeFalse();
    }
});

it('keeps resource status and type changes within the editor permissions', function () use (&$fixtures): void {
    $server = $_SERVER;
    $fixtures->onCleanup(static function () use ($server): void {
        $_SERVER = $server;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $group = $fixtures->group('Pending API editors ' . generateRandomTestID(10), 's,g,e-2,XE2,XU2');
    $user = $fixtures->user('pending_api_' . generateRandomTestID(10), $group);
    $resource = $fixtures->resource(1, -2, $user);
    setup_user(get_user($user));
    unset($GLOBALS['get_resource_data_cache'][$resource], $GLOBALS['resource_access_cache'][$resource]);
    expect(get_edit_access($resource))->toBeTrue()
        ->and(checkperm('e0'))->toBeFalse()
        ->and(api_put_resource_data($resource, ['archive' => 0]))->toBeFalse()
        ->and(api_put_resource_data($resource, ['resource_type' => 2]))->toBeFalse()
        ->and(api_put_resource_data($resource, ['resource_type' => 2, 'archive' => 0]))->toBeFalse()
        ->and(api_update_resource_type($resource, 2))->toBeFalse();
    $data = get_resource_data($resource, false);
    expect((int) $data['archive'])->toBe(-2)
        ->and((int) $data['resource_type'])->toBe(1)
        ->and(api_put_resource_data($resource, ['geo_lat' => 51.5]))->toBeTrue();

    setup_user(get_user($fixtures->user('workflow_admin_' . generateRandomTestID(10), 3)));
    expect(api_put_resource_data($resource, ['resource_type' => 2]))->toBeTrue()
        ->and((int) get_resource_data($resource, false)['resource_type'])->toBe(2)
        ->and(api_put_resource_data($resource, ['archive' => $GLOBALS['resource_deletion_state']]))->toBeTrue()
        ->and((int) get_resource_data($resource, false)['archive'])->toBe($GLOBALS['resource_deletion_state']);
});

it('checks access levels before applying any API resource changes', function (
    string $permissions,
    int $current,
    mixed $access,
    bool $custom_access,
    bool $allowed
) use (&$fixtures): void {
    $server = $_SERVER;
    $fixtures->onCleanup(static function () use ($server): void {
        $_SERVER = $server;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $id = generateRandomTestID(10);
    $group = $fixtures->group('API access editors ' . $id, $permissions);
    $editor = get_user($fixtures->user('api_access_' . $id, $group));
    expect($editor)->toBeArray();
    $resource = $fixtures->resource(1, 0);
    if ($current !== RESOURCE_ACCESS_FULL) {
        expect(put_resource_data($resource, ['access' => $current]))->toBeTrue();
    }
    setup_user($editor);
    $GLOBALS['custom_access'] = $custom_access;
    $before = get_resource_data($resource);
    expect((int) $before['access'])->toBe($current)
        ->and(get_edit_access($resource))->toBeTrue();
    if (is_int($access) || is_string($access)) {
        $choices = get_resource_edit_settings_options($before)['access'];
        expect(isset($choices[$access]))->toBe($allowed);
    }
    expect(api_put_resource_data($resource, ['geo_lat' => 51.5, 'access' => $access]))->toBe($allowed);

    $after = get_resource_data($resource, false);
    if ($allowed) {
        expect((int) $after['access'])->toBe((int) $access)
            ->and((float) $after['geo_lat'])->toBe(51.5);
    } else {
        expect($after['access'])->toBe($before['access'])
            ->and($after['geo_lat'])->toBe($before['geo_lat'])
            ->and(api_put_resource_data($resource, ['access' => (string) $current]))->toBeFalse()
            ->and(api_put_resource_data($resource, ['access' => (string) $current, 'geo_lat' => 50]))->toBeTrue()
            ->and((float) get_resource_data($resource, false)['geo_lat'])->toBe(50.0)
            ->and(api_put_resource_data($resource, ['geo_lat' => 51.5]))->toBeTrue()
            ->and((float) get_resource_data($resource, false)['geo_lat'])->toBe(51.5)
            ->and((int) get_resource_data($resource)['access'])->toBe($current);
    }
})->with([
    'open denied' => ['s,g,e0,ea0', 1, '0', true, false],
    'restricted denied' => ['s,g,e0,ea1', 0, 1, true, false],
    'confidential denied despite v' => ['s,g,e0,v,ea2', 0, 2, true, false],
    'confidential requires v' => ['s,g,e0', 0, 2, true, false],
    'custom denied' => ['s,g,e0,ea3', 0, 3, true, false],
    'custom disabled' => ['s,g,e0', 0, 3, false, false],
    'cannot leave open' => ['s,g,e0,ea0', 0, '1', true, false],
    'cannot leave restricted' => ['s,g,e0,ea1', 1, 0, true, false],
    'cannot leave confidential despite v' => ['s,g,e0,v,ea2', 2, 1, true, false],
    'leaving confidential requires v' => ['s,g,e0', 2, 0, true, false],
    'cannot leave custom' => ['s,g,e0,ea3', 3, 1, true, false],
    'cannot leave disabled custom' => ['s,g,e0', 3, 0, false, false],
    'unknown level' => ['s,g,e0,v', 0, 4, true, false],
    'non-integer string' => ['s,g,e0,v', 0, '0.0', true, false],
    'boolean' => ['s,g,e0,v', 1, true, true, false],
    'null' => ['s,g,e0,v', 0, null, true, false],
    'array' => ['s,g,e0,v', 0, [1], true, false],
    'open allowed' => ['s,g,e0', 1, '0', true, true],
    'restricted allowed' => ['s,g,e0', 0, 1, true, true],
    'confidential allowed' => ['s,g,e0,v', 0, '2', true, true],
    'custom allowed' => ['s,g,e0', 0, 3, true, true],
    'confidential to restricted allowed' => ['s,g,e0,v,ea0', 2, 1, true, true],
    'custom to restricted allowed' => ['s,g,e0,ea0', 3, 1, true, true],
]);

it('refreshes cached resource data and reader access after an API access change', function () use (&$fixtures): void {
    $server = $_SERVER;
    $fixtures->onCleanup(static function () use ($server): void {
        $_SERVER = $server;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $id = generateRandomTestID(10);
    $reader_group = $fixtures->group('API cache readers ' . $id, 's,g');
    $editor_group = $fixtures->group('API cache editors ' . $id, 's,g,e0');
    $reader = get_user($fixtures->user('api_reader_' . $id, $reader_group));
    $editor = get_user($fixtures->user('api_editor_' . $id, $editor_group));
    expect($reader)->toBeArray()->and($editor)->toBeArray();
    $resource = $fixtures->resource(1, 0);

    // Editors retain full effective access to restricted resources. Check both reads as the same reader.
    setup_user($reader);
    expect(get_edit_access($resource))->toBeFalse()
        ->and((int) get_resource_data($resource)['access'])->toBe(RESOURCE_ACCESS_FULL)
        ->and(get_resource_access($resource))->toBe(RESOURCE_ACCESS_FULL);

    setup_user($editor);
    expect(api_put_resource_data($resource, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();

    setup_user($reader);
    expect((int) get_resource_data($resource)['access'])->toBe(RESOURCE_ACCESS_RESTRICTED)
        ->and(get_resource_access($resource))->toBe(RESOURCE_ACCESS_RESTRICTED);
});

it('keeps dynamic keyword edits inside the authorised field', function () use (&$fixtures): void {
    $server = $_SERVER;
    $fixtures->onCleanup(static function () use ($server): void {
        $_SERVER = $server;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $id = generateRandomTestID(10);
    $dynamic = $fixtures->field('Dynamic API ' . $id, 1, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $managed = $fixtures->field('Managed API ' . $id, 1, FIELD_TYPE_CHECK_BOX_LIST);
    $protected = set_node(null, $managed, 'Protected ' . $id, null, 10);
    $resource = $fixtures->resource(1, 0);
    add_resource_nodes($resource, [$protected]);
    $group = $fixtures->group('Dynamic editors ' . $id, 's,g,e0,f*');
    setup_user(get_user($fixtures->user('dynamic_api_' . $id, $group)));

    expect(api_set_node($protected, $dynamic, 'Hijacked ' . $id))->toBeFalse();
    $original = [];
    expect(get_node($protected, $original, false))->toBeTrue()
        ->and((int) $original['resource_type_field'])->toBe($managed)
        ->and($original['name'])->toBe('Protected ' . $id)
        ->and(get_resource_nodes($resource))->toContain($protected);

    $created = api_set_node('NULL', $dynamic, 'Allowed ' . $id);
    expect($created)->toBeInt()->toBeGreaterThan(0);
    expect(api_set_node($created, $dynamic, 'Renamed ' . $id))->toBeFalse();
    $created_node = [];
    expect(get_node($created, $created_node, false))->toBeTrue()
        ->and($created_node['name'])->toBe('Allowed ' . $id);
    $GLOBALS['userpermissions'][] = 'bdk' . $dynamic;
    expect(api_set_node('NULL', $dynamic, 'Denied ' . $id))->toBeFalse();

    setup_user(get_user($fixtures->user('node_admin_' . $id, 3)));
    expect(api_set_node($created, $dynamic, 'Renamed ' . $id))->toBe($created);
});

it('limits keyword creation to editable dynamic fields on the target resource', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $dynamic = $fixtures->field('Editable keywords ' . $id, 1, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $managed = $fixtures->field('Managed options ' . $id, 1, FIELD_TYPE_CHECK_BOX_LIST);
    $other_type = $fixtures->field('Other type keywords ' . $id, 2, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $resource = $fixtures->resource(1, 0);
    $group = $fixtures->group('Keyword endpoint editors ' . $id, 's,g,e0,f*');
    $user = $fixtures->user('keyword_endpoint_' . $id, $group);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $headers = $server->signInFixtureUser($user);
    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], '');
    $token = generateCSRFToken($session, 'selectKeyword_test');
    $endpoint = '/pages/edit_fields/9_ajax/add_keyword.php';
    $data = [
        'resource' => $resource,
        'keyword' => 'New option ' . $id,
        'ajax' => 'true',
        $GLOBALS['CSRF_token_identifier'] => $token,
    ];
    $get = $server->request($endpoint . '?' . http_build_query($data + ['field' => $dynamic]), headers: $headers);
    expect($get['status'])->toBe(405);
    foreach ([$managed, $other_type] as $field) {
        expect($server->request($endpoint, $data + ['field' => $field], $headers)['status'])->toBe(403);
        expect(ps_value('SELECT COUNT(*) AS value FROM node WHERE resource_type_field = ? AND name = ?', [
            'i', $field, 's', 'New option ' . $id,
        ], 0))->toBe(0);
    }
    $created = $server->request($endpoint, $data + ['field' => $dynamic], $headers);
    expect($created['status'])->toBe(200)
        ->and((int) (json_decode($created['body'], true)['new_node_id'] ?? 0))->toBeGreaterThan(0);
});

it('requires an upload-share POST token and an editable keyword field', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $dynamic = $fixtures->field('Share keywords ' . $id, 1, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $managed = $fixtures->field('Share managed options ' . $id, 1, FIELD_TYPE_CHECK_BOX_LIST);
    $group = $fixtures->group('Upload keyword group ' . $id, 's,g,e0,c,exup,f*');
    $owner = $fixtures->user('keyword_share_' . $id, $group);
    $collection = $fixtures->collection($owner, 'Keyword upload ' . $id);
    $resource = $fixtures->resource(1, 0, $owner);
    $outside_resource = $fixtures->resource(1, 0, $owner);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    setup_user(get_user($owner));
    $keys = create_upload_link($collection, [
        'usergroup' => $group,
        'user' => $owner,
        'expires' => date('Y-m-d', strtotime('+3 days')),
    ]);
    expect($keys)->toBeArray()->not->toBeEmpty();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $server->signInFixtureUser($owner);
    $headers = array_map(
        static fn (string $header): string => str_starts_with($header, 'Cookie:')
            ? $header . '; upload_share_active=' . $collection
            : $header,
        $server->sessionHeaders('')
    );
    $endpoint = '/pages/edit_fields/9_ajax/add_keyword.php?k=' . rawurlencode($keys[0]);
    $data = ['field' => $dynamic, 'resource' => $resource, 'keyword' => 'Shared ' . $id, 'ajax' => 'true'];
    expect($server->request($endpoint, $data, $headers)['status'])->toBe(403);
    $data[$GLOBALS['CSRF_token_identifier']] = generateCSRFToken(null, 'share_keyword_test');
    expect($server->request($endpoint, array_replace($data, ['field' => $managed]), $headers)['status'])->toBe(403);
    expect($server->request($endpoint, array_replace($data, ['resource' => $outside_resource]), $headers)['status'])
        ->toBe(403);
    $created = $server->request($endpoint, $data, $headers);
    expect($created['status'])->toBe(200)
        ->and((int) (json_decode($created['body'], true)['new_node_id'] ?? 0))->toBeGreaterThan(0);
});

it('checks copy permissions and omits inaccessible metadata from API copies', function () use (&$fixtures): void {
    $server = $_SERVER;
    $fixtures->onCleanup(static function () use ($server): void {
        $_SERVER = $server;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $id = generateRandomTestID(10);
    $ref = $fixtures->resource(1, 0);
    $private = $fixtures->resource(1, 0);
    expect(put_resource_data($private, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $visible = $fixtures->field('Visible ' . $id);
    $hidden = $fixtures->field('Hidden ' . $id);
    $errors = [];
    foreach ([$visible, $hidden] as $field) {
        expect(update_field($ref, $field, "Value {$field}", $errors))->toBeTrue();
    }
    $group = $fixtures->group('Copy group ' . $id, "s,g,f*,f-{$hidden}");
    setup_user(get_user($fixtures->user('api_copy_' . $id, $group)));
    unset($GLOBALS['get_resource_data_cache'][$private]);
    $GLOBALS['resource_access_cache'] = [];
    expect(api_copy_resource($ref))->toBeFalse();
    $GLOBALS['userpermissions'][] = 'c';
    $GLOBALS['userpermissions'][] = 'XU2';
    expect(api_copy_resource($private))->toBeFalse()
        ->and(api_copy_resource($ref, '02'))->toBeFalse()
        ->and(api_copy_resource($ref, 999999))->toBeFalse();
    $copy = api_copy_resource((string) $ref, '-1');
    expect($copy)->toBeInt()->toBeGreaterThan(0);
    $fixtures->trackResource($copy);
    $values = array_column(get_resource_field_data($copy, false, false), 'value', 'ref');
    expect($values)->toHaveKey($visible, "Value {$visible}")
        ->and($values[$hidden])->toBeNull();
});

it('smoke tests the declared API binding contracts against the test installation', function () use (&$fixtures): void {
    $cwd = getcwd();
    $server = $_SERVER;
    $response = http_response_code();
    $fixtures->onCleanup(static function () use ($cwd, $server, $response): void {
        chdir($cwd);
        $_SERVER = $server;
        http_response_code($response ?: 200);
    });
    chdir(RESOURCESPACE_BASE_PATH . '/api');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['CONTENT_TYPE'] = 'multipart/form-data';
    $GLOBALS['enable_related_resources'] = true;
    $GLOBALS['comments_resource_enable'] = true;
    $GLOBALS['valid_upload_paths'] = [];
    $id = generateRandomTestID(10);
    $original = (int) $GLOBALS['userref'];
    $admin = $fixtures->user('api_smoke_admin_' . $id, 3);
    setup_user(get_user($admin));
    $resource = $fixtures->resource(1, 0);
    require_once RESOURCESPACE_BASE_PATH . '/include/comment_functions.php';
    $post = $_POST;
    try {
        $_POST = ['resource_ref' => $resource, 'body' => 'API smoke comment'];
        comments_submit();
    } finally {
        $_POST = $post;
    }
    $comment = (int) ps_value('SELECT ref AS value FROM comment WHERE resource_ref = ?', ['i', $resource], 0);
    expect($comment)->toBeGreaterThan(0);
    expect(api_delete_comment(0))->toBeFalse();
    $other = $fixtures->resource(1, 0);
    $collection = $fixtures->collection($admin, 'API smoke ' . $id);
    $foreign_collection = $fixtures->collection($original, 'API foreign ' . $id);
    $field = $fixtures->field('API text ' . $id);
    $list_field = $fixtures->field('API nodes ' . $id, 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
    $node = set_node(null, $list_field, 'Smoke node', null, 10);
    $alternative = add_alternative_file($resource, 'Smoke alternative');
    ps_query('INSERT INTO tab (name, order_by) VALUES (?, ?)', ['s', 'API smoke ' . $id, 'i', 100]);
    $tab = sql_insert_id();
    $fixtures->onCleanup(static fn () => delete_tabs([$tab]));
    ps_query('INSERT INTO report (name, query) VALUES (?, ?)', ['s', 'API smoke ' . $id, 's', 'SELECT 1 AS smoke_result']);
    $report = sql_insert_id();
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM report WHERE ref = ?', ['i', $report]));

    $array = 'is_array';
    $bool = 'is_bool';
    $true = static fn (mixed $value): bool => $value === true;
    $false = static fn (mixed $value): bool => $value === false;
    $positive = static fn (mixed $value): bool => is_numeric($value) && $value > 0;
    $success = static fn (mixed $value): bool => is_array($value) && ($value['status'] ?? '') === 'success';
    $cases = [
        'create_resource' => [[1, 0], $positive],
        'copy_resource' => [[$resource], $positive],
        'do_search' => [['!resource' . $resource], static fn($v) => is_array($v) && in_array($resource, array_column($v, 'ref'))],
        'search_get_previews' => [['!resource' . $resource], $array],
        'get_resource_field_data' => [[$resource], $array],
        'update_field' => [[$resource, $field, 'API smoke value'], $true],
        'get_data_by_field' => [[$resource, $field], static fn($v) => $v === 'API smoke value'],
        'get_resource_log' => [[$resource], $array],
        'update_resource_type' => [[$resource, 1], $bool],
        'get_resource_path' => [[(string) $resource, null, '', false], 'is_string'],
        'get_resource_data' => [[$resource], static fn($v) => is_array($v) && (int) $v['ref'] === $resource],
        'put_resource_data' => [[$resource, ['access' => 0]], $bool],
        'get_alternative_files' => [[$resource], $array],
        'get_resource_types' => [[], static fn($v) => is_array($v) && count($v) > 0],
        'add_alternative_file' => [[$resource, 'API alternative'], $positive],
        'delete_access_keys' => [['smoke-nonexistent-key', (string) $resource, '-'], $false],
        'delete_alternative_file' => [[$resource, $alternative], $bool],
        'upload_file' => [[$resource, true, false, false, '/api-smoke-invalid/file.txt'], $false],
        'upload_file_by_url' => [[$resource, true, false, false, 'invalid-url'], $false],
        'get_related_resources' => [[$resource], $array],
        'get_field_options' => [[$list_field], $array],
        'get_nodes' => [[$list_field], $array],
        'update_resource_lock' => [[$resource, 0], $true],
        'get_user_collections' => [[], $array],
        'add_resource_to_collection' => [[$resource, $collection], $bool],
        'collection_add_resources' => [[$collection, (string) $other], $bool],
        'get_resource_collections' => [[$resource], $array],
        'get_collections_resource_count' => [[(string) $collection], $array],
        'remove_resource_from_collection' => [[$resource, $collection], $bool],
        'collection_remove_resources' => [[$collection, (string) $other], $bool],
        'create_collection' => [['API created ' . $id], $positive],
        'search_public_collections' => [[], $array],
        'set_node' => [['NULL', $list_field, 'API added node'], $positive],
        'add_resource_nodes' => [[$resource, (string) $node], $true],
        'add_resource_nodes_multi' => [[(string) $other, (string) $node], $true],
        'resource_log_last_rows' => [[], $array],
        'get_resource_all_image_sizes' => [[$resource], $array],
        'get_node_id' => [['Smoke node', $list_field], static fn($v) => (int) $v === (int) $node],
        'replace_resource_file' => [[$resource, '/api-smoke-invalid/file.txt'], static fn($v) => is_array($v) && $v['Status'] === 'FAILED'],
        'update_related_resource' => [[$resource, (string) $other], $bool],
        'get_users' => [[], $array],
        'save_collection' => [[$collection, ['name' => 'API renamed ' . $id]], $true],
        'get_collection' => [[$collection], static fn($v) => is_array($v) && $v['name'] === 'API renamed ' . $id],
        'send_user_message' => [['api_missing_' . $id, 'Smoke message'], static fn($v) => $v === $GLOBALS['lang']['error_invalid_user']],
        'get_profile_image' => [[$GLOBALS['userref']], 'is_string'],
        'get_system_status' => [[true], $array],
        'relate_all_resources' => [[$resource . ',' . $other], $bool],
        'show_hide_collection' => [[$collection, true, $GLOBALS['userref']], $bool],
        'send_collection_to_admin' => [[$foreign_collection], $false],
        'reorder_featured_collections' => [[[]], $bool],
        'get_dash_search_data' => [['pages/search.php?search=!resource' . $resource, 0], $array],
        'reorder_tabs' => [[[$tab]], $true],
        'save_tab' => [[['ref' => $tab, 'name' => 'API renamed tab']], $success],
        'delete_tabs' => [[[$tab]], $true],
        'mark_email_as_invalid' => [[''], $false],
        'get_user_message' => [[0], static fn($v) => $v === false || is_array($v)],
        'get_users_by_permission' => [['a'], $array],
        'upload_multipart' => [[$resource, true, false], static fn($v) => is_array($v) && ($v['status'] ?? '') === 'fail'],
        'get_resource_type_fields' => [[], static fn($v) => is_array($v) && count($v) > 0],
        'create_resource_type_field' => [['API created ' . $id, '0', FIELD_TYPE_TEXT_BOX_SINGLE_LINE], $success],
        'get_featured_collections' => [[0], $array],
        'get_edit_access' => [[$resource], $true],
        'toggle_active_state_for_nodes' => [[[$node]], $array],
        'get_processing_message' => [[], static fn($v) => $v === false || is_array($v)],
        'checkperm' => [['a'], $true],
        'get_resource_access' => [[$resource], static fn($v) => $v === 0],
        'resource_file_readonly' => [[$resource], $success],
        'new_user' => [['api_smoke_user_' . $id, 2], $success],
        'save_user' => [[$GLOBALS['userref'], json_encode(['fullname' => 'API smoke admin'])], $success],
        'get_resource_comments' => [[$resource], $array],
        'delete_comment' => [[$comment], $true],
        'get_reports' => [[], $array],
        'do_report' => [[$report, '2026-01-01', '2026-01-02'], static fn($v) => is_array($v) && (int) ($v[0]['smoke_result'] ?? 0) === 1],
        'delete_resources_in_collection' => [[$collection], $bool],
        'delete_collection' => [[$collection], static fn($v) => $v === null && get_collection($collection) === false],
        'delete_resource' => [[$other], $bool],
    ];

    $bindings = [];
    foreach (get_defined_functions()['user'] as $function) {
        $reflection = new ReflectionFunction($function);
        if ($reflection->getFileName() === RESOURCESPACE_BASE_PATH . '/include/api_bindings.php') {
            $bindings[] = substr($function, 4);
        }
    }
    expect($bindings)->toEqualCanonicalizing(array_keys($cases));
    foreach ($cases as $binding => [$arguments, $validate]) {
        http_response_code(200);
        $result = ('api_' . $binding)(...$arguments);
        if (in_array($binding, ['create_resource', 'copy_resource'], true) && is_numeric($result)) {
            $fixtures->trackResource((int) $result);
        } elseif ($binding === 'create_collection' && is_numeric($result)) {
            $fixtures->trackCollection((int) $result);
        } elseif ($binding === 'create_resource_type_field' && isset($result['data']['ref'])) {
            $fixtures->onCleanup(static fn () => delete_resource_type_field($result['data']['ref']));
        } elseif ($binding === 'new_user' && isset($result['data']['ref'])) {
            $fixtures->onCleanup(static function () use ($result): void {
                $post = $_POST;
                try {
                    $_POST = ['deleteme' => 'yes'];
                    save_user($result['data']['ref']);
                } finally {
                    $_POST = $post;
                }
            });
        }
        expect($validate($result))->toBeTrue('Unexpected return value from API binding ' . $binding);
    }
    expect(ps_query('SELECT ref FROM comment WHERE ref = ?', ['i', $comment]))->toBe([]);
});

it('validates resource lock arguments and enforces lock ownership', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    $administrator = get_user($GLOBALS['userref']);
    $admin = (int) $administrator['ref'];
    $editor = $fixtures->user('api_lock_editor_' . generateRandomTestID(10));
    setup_user(get_user($editor));
    $GLOBALS['userpermissions'] = ['e0'];
    $assert_lock = static function (array $arguments, bool $result, int $owner) use ($resource): void {
        unset($GLOBALS['get_resource_data_cache'][$resource]);
        expect(api_update_resource_lock(...$arguments))->toBe($result)
            ->and((int) ps_value('SELECT lock_user AS value FROM resource WHERE ref = ?', ['i', $resource], -1))
            ->toBe($owner);
    };
    $assert_lock([$resource, 1], true, $editor);
    $assert_lock([$resource, 0], true, 0);
    $assert_lock([$resource, 1, null], true, $editor);
    $assert_lock([$resource, 0], true, 0);

    foreach ([['e0', 'nolock'], []] as $permissions) {
        $GLOBALS['userpermissions'] = $permissions;
        $assert_lock([$resource, 1], false, 0);
    }
    $GLOBALS['userpermissions'] = ['e0'];
    $assert_lock([$resource, 1, $admin], true, $admin);
    $assert_lock([$resource, 0], false, $admin);
    $assert_lock([$resource, 1, $editor], false, $admin);
    setup_user($administrator);
    $assert_lock([$resource, 0], true, 0);
    $assert_lock([(string) $resource, '1', (string) $editor], true, $editor);
    $assert_lock([$resource, 0], true, 0);

    foreach (['username', '', '1.5', [], new stdClass(), true, 1.5] as $invalid) {
        $assert_lock([$invalid, 1], false, 0);
        $assert_lock([$resource, $invalid], false, 0);
        $assert_lock([$resource, 1, $invalid], false, 0);
    }
    $assert_lock([0, 1], false, 0);
    $assert_lock([-1, 1], false, 0);
    $assert_lock([$resource, 2], false, 0);
});

it('validates every share creator before revocation through the API and management page', function () use (
    &$fixtures,
): void {
    $initial = $_SERVER;
    $fixtures->onCleanup(static function () use ($initial): void {
        $_SERVER = $initial;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Sharers ' . $id, 's,g,f*');
    $owner = $fixtures->user('creator_' . $id, $group);
    $reader = $fixtures->user('reader_' . $id, $group);
    $resource = $fixtures->resource(1, 0);
    $collection = $fixtures->collection($owner, 'Shared ' . $id);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    setup_user(get_user($owner));
    $shared = generate_collection_access_key($collection, 0, '', RESOURCE_ACCESS_FULL);
    setup_user(get_user($reader));
    $own = generate_resource_access_key($resource, $reader, RESOURCE_ACCESS_FULL, '', '');
    $fixtures->onCleanup(static fn () => delete_resource_access_key($resource, $own));
    $exists = static fn ($key) => (bool) ps_value(
        'SELECT 1 AS value FROM external_access_keys WHERE access_key = ? LIMIT 1',
        ['s', $key],
        0
    );
    expect($exists($own))->toBeTrue()->and($exists($shared))->toBeTrue();
    expect(api_delete_access_keys("$own,$shared", "$resource,-", "-,$collection"))->toBeFalse()
        ->and(api_delete_access_keys($shared, '-', '0'))->toBeFalse()
        ->and(api_delete_access_keys($own, (string) ($resource + 1), '-'))->toBeFalse()
        ->and(api_delete_access_keys("$own,$shared", (string) $resource, '-'))->toBeFalse()
        ->and($exists($own))->toBeTrue()->and($exists($shared))->toBeTrue();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    foreach ([$reader, $owner] as $user) {
        $headers = $server->signInFixtureUser($user);
        $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], '');
        $response = $server->request('/pages/manage_external_shares.php', [
            'delete_collection' => $collection,
            'delete_access_key' => $shared,
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'delete_access_key'),
        ], $headers);
        expect($response['status'])->toBe(200)
            ->and(json_decode($response['body'], true))->toBe(['success' => $user === $owner])
            ->and($exists($shared))->toBe($user !== $owner);
    }
    setup_user(get_user($owner));
    expect(api_delete_access_keys($own, $resource, '-'))->toBeFalse();
    $GLOBALS['userpermissions'][] = 'ex';
    expect(api_delete_access_keys($own, $resource, '-'))->toBeTrue()->and($exists($own))->toBeFalse();

    $expiring = substr(generateSecureKey(20), 0, 10);
    ps_query(
        'INSERT INTO external_access_keys (resource, access_key, user, access, expires, date)
         VALUES (?, ?, ?, ?, ?, NOW())',
        ['i', $resource, 's', $expiring, 'i', $reader, 'i', RESOURCE_ACCESS_FULL, 's', '2099-12-31']
    );
    expect(api_delete_access_keys($expiring, $resource, '-'))->toBeFalse()
        ->and(api_delete_access_keys($expiring, '-', '0'))->toBeFalse()
        ->and($exists($expiring))->toBeTrue();
    $GLOBALS['userpermissions'][] = 'a';
    expect(api_delete_access_keys($expiring, $resource, '-'))->toBeTrue()
        ->and($exists($expiring))->toBeFalse();
});

it('checks original and alternative file permissions independently', function () use (&$fixtures): void {
    $initial = $_SERVER;
    $fixtures->onCleanup(static function () use ($initial): void {
        $_SERVER = $initial;
    });
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $resource = $fixtures->resource(1, 0);
    $alternative = add_alternative_file($resource, 'Existing');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    foreach (['s,g,c,A', 's,g,c,e0,A', 's,g,c,e0'] as $i => $permissions) {
        $group = $fixtures->group('File editors ' . generateRandomTestID(10), $permissions);
        $user = $fixtures->user('file_' . generateRandomTestID(12), $group);
        setup_user(get_user($user));
        $headers = $server->signInFixtureUser($user);
        $page = $server->request('/pages/alternative_files.php?ref=' . $resource, headers: $headers);
        expect(str_contains($page['body'], 'id="fileform"'))->toBe($i === 2)
            ->and(api_can_replace_original($resource))->toBe($i !== 0)
            ->and(api_add_alternative_file(-($user + 1), 'Foreign template'))->toBeFalse();
        if ($i === 0) {
            expect(api_upload_file($resource, file_path: testFixture('Images/image_1.jpg')))->toBeFalse()
                ->and(api_upload_file_by_url($resource, url: 'https://example.invalid/test.jpg'))->toBeFalse()
                ->and(api_replace_resource_file($resource, 'input.jpg')['Status'])->toBe('FAILED');
        }
        if ($i !== 2) {
            expect(api_add_alternative_file($resource, 'Blocked'))->toBeFalse()
                ->and(api_delete_alternative_file($resource, $alternative))->toBeFalse()
                ->and(get_alternative_file($resource, $alternative))->toBeArray();
        } else {
            expect(api_add_alternative_file($resource, 'Allowed'))->toBeInt()
                ->and(api_delete_alternative_file($resource, $alternative))->toBeTrue();
        }
    }
});

it('returns only related resources visible in the resource view', function () use (&$fixtures): void {
    $GLOBALS['enable_related_resources'] = true;
    $source = $fixtures->resource(1, 0);
    $visible = $fixtures->resource(1, 0);
    $private = $fixtures->resource(1, 0);
    $filtered = $fixtures->resource(1, 0);
    expect(update_related_resource($source, [$visible, $private, $filtered]))->toBeTrue()
        ->and(put_resource_data($private, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue()
        ->and(api_get_related_resources($source))->toEqualCanonicalizing([$visible, $private, $filtered]);

    $id = generateRandomTestID(10);
    $field = $fixtures->field('Filter ' . $id, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $node = set_node(null, $field, $id, null, 1);
    add_resource_nodes_multi([$source, $visible, $private], [$node], false);
    $filter = save_filter(0, $id, (string) RS_FILTER_ALL);
    $fixtures->onCleanup(static fn () => delete_filter($filter));
    save_filter_rule(0, $filter, [[RS_FILTER_NODE_IN, [$node]]]);
    $group = $fixtures->group('Related readers ' . $id, 's,g,f*');
    setup_user(get_user($fixtures->user('related' . $id, $group)));
    $GLOBALS['resource_access_cache'] = [];
    expect(api_get_related_resources($source))->toEqualCanonicalizing([$visible, $filtered]);
    $GLOBALS['anonymous_login'] = 'related' . $id;
    $GLOBALS['usersearchfilter'] = $filter;
    $GLOBALS['resource_access_cache'] = [];
    expect(api_get_related_resources((string) $source))->toBe([$visible])
        ->and(api_get_related_resources($private))->toBe([])
        ->and(api_get_related_resources(0))->toBe([]);
});
