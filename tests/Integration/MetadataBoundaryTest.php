<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/api_functions.php';

$fixtures = null;
$server = null;
beforeEach(function () use (&$fixtures, &$server): void {
    $fixtures = new IntegrationFixtures();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('checks field permissions before creating API resources and projects public user and comment data', function () use (
    &$fixtures,
    &$server,
): void {
    $id = generateRandomTestID(10);
    $allowed = $fixtures->field('Allowed ' . $id);
    $denied = $fixtures->field('Denied ' . $id, 0, FIELD_TYPE_TEXT_BOX_SINGLE_LINE, 'denied' . $id);
    $group = $fixtures->group('Metadata ' . $id, 's,g,f*,c,e0,F' . $denied);
    $name = 'author' . $id;
    $user = $fixtures->user($name, $group);
    $server->signInFixtureUser($user);
    $other_name = 'peer' . $id;
    $other = $fixtures->user($other_name, 3);
    ps_query('UPDATE user SET approved = 1, comments = ? WHERE ref = ?', ['s', 'Private note', 'i', $other]);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
    $server->configure([
        'enable_remote_apis' => true,
        'comments_resource_enable' => true, 'comments_show_anonymous_email_address' => false,
    ]);
    $key = get_api_key($name);
    $api = static function (string $function, array $args) use ($server, $key, $name) {
        $query = http_build_query(['user' => $name, 'function' => $function] + $args);
        $response = $server->request('/api/index.php?' . $query . '&sign=' . hash('sha256', $key . $query));
        return json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    };
    $count = static fn () => ps_value('SELECT COUNT(*) AS value FROM resource WHERE created_by = ?', ['i', $user], -1);
    $before = $count();
    foreach ([$denied, 'denied' . $id] as $field) {
        $values = json_encode([$allowed => 'Allowed', $field => 'Denied'], JSON_THROW_ON_ERROR);
        $api('create_resource', ['resource_type' => 1, 'metadata' => $values]);
        expect($count())->toBe($before);
    }
    $date = $fixtures->field('Date ' . $id, 0, FIELD_TYPE_DATE);
    $server->configure(['use_native_input_for_date_field' => true]);
    $api('create_resource', [
        'resource_type' => 1,
        'metadata' => json_encode([$allowed => 'Rolled back', $date => 'Not a date'], JSON_THROW_ON_ERROR),
    ]);
    expect($count())->toBe($before);

    $ref = $api('create_resource', [
        'resource_type' => 1, 'metadata' => json_encode([$allowed => 'Allowed'], JSON_THROW_ON_ERROR),
    ]);
    expect($ref)->toBeInt()->toBeGreaterThan(0);
    $fixtures->trackResource($ref);
    expect(get_data_by_field($ref, $allowed))->toBe('Allowed');
    $users = $api('get_users', ['find' => $other_name]);
    expect($users[0]['username'])->toBe($other_name)
        ->and(array_keys($users[0]))->toEqualCanonicalizing(['ref', 'username', 'fullname', 'email', 'usergroup']);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $ref]));
    foreach (['Visible', 'Removed'] as $hide => $body) {
        ps_query('INSERT INTO comment (resource_ref, hide, body, email) VALUES (?, ?, ?, ?)', [
            'i', $ref, 'i', $hide, 's', $body, 's', 'private@example.invalid',
        ]);
    }
    $comments = $api('get_resource_comments', ['resource_ref' => $ref]);
    expect(array_column($comments, 'body'))->toBe(['Visible'])->and($comments[0])->not->toHaveKey('email');
});

it('limits annotation, tree and multi-edit lookups to visible fields', function () use (&$fixtures, &$server): void {
    $id = generateRandomTestID(10);
    $list = $fixtures->field('List ' . $id, 0, FIELD_TYPE_CHECK_BOX_LIST);
    $tree = $fixtures->field('Tree ' . $id, 0, FIELD_TYPE_CATEGORY_TREE);
    $visible = set_node(null, $list, 'Visible item', null, 10);
    $hidden = set_node(null, $tree, 'Tree item', null, 10);
    $ref = $fixtures->resource(1, 0);
    add_resource_nodes($ref, [$visible, $hidden]);
    $group = $fixtures->group('Editor ' . $id, 's,g,e0,c,f*,f-' . $tree);
    $editor = $server->signInFixtureUser($fixtures->user('editor' . $id, $group));
    $owner = $fixtures->user('admin' . $id, 3);
    $admin = $server->signInFixtureUser($owner);
    $server->configure(['annotate_fields' => [$list], 'annotate_enabled' => true, 'annotate_exclude_restypes' => []]);
    $url = '/pages/ajax/get_nodes.php?resource_type_field=' . $list . '&node=';
    expect($server->request($url . $visible, headers: $editor)['body'])->toContain('Visible item')
        ->and($server->request($url . $hidden, headers: $editor)['body'])->not->toContain('Tree item');
    $tree_url = '/pages/ajax/category_tree_lazy_load.php?field=' . $tree;
    expect($server->request($tree_url, headers: $admin)['body'])->toContain('Tree item')
        ->and($server->request($tree_url, headers: $editor)['status'])->toBe(403)
        ->and($server->request($tree_url . '0', headers: $editor)['status'])->toBe(403);
    $multi = '/pages/ajax/current_resource_nodes.php?ajax=true&question=1&search=!list' . $ref . '&field=';
    expect($server->request($multi . $list, headers: $editor)['body'])->toContain('Visible item')
        ->and($server->request($multi . $tree, headers: $editor)['body'])->toBeEmpty();

    $collection = $fixtures->collection($owner, 'Upload tree ' . $id);
    $keys = create_upload_link($collection, [
        'usergroup' => 3, 'user' => $owner, 'expires' => date('Y-m-d', strtotime('+2 days')),
    ]);
    expect($keys)->toBeArray();
    $fixtures->onCleanup(static fn () => delete_collection_access_key($collection, $keys[0]));
    $guest = $server->sessionHeaders('');
    $share = $tree_url . '&upload_share_active=' . $collection . '&k=' . rawurlencode($keys[0]);
    expect($server->request($share, headers: $guest)['body'])->toContain('Tree item');
    ps_query('UPDATE resource_type_field SET hide_when_uploading = 1 WHERE ref = ?', ['i', $tree]);
    clear_query_cache('schema');
    expect($server->request($share, headers: $guest)['status'])->toBe(403);
});

it('binds ratings and message status updates to the session user', function () use (&$fixtures, &$server): void {
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Readers ' . $id, 's,g,f*');
    $a = $fixtures->user('readerA' . $id, $group);
    $b = $fixtures->user('readerB' . $id, $group);
    $headers = $server->signInFixtureUser($a);
    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $a], '');
    $token = [$GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'UserRatingSet')];
    $server->configure(['user_rating' => true, 'user_rating_only_once' => true]);
    $ref = $fixtures->resource(1, 0);
    $denied = $fixtures->resource(1, 0);
    expect(put_resource_data($denied, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $rate = static fn (int $resource, string $rating) => $server->request('/pages/ajax/user_rating_save.php', [
        'ref' => $resource, 'rating' => $rating, 'userref' => $b,
    ] + $token, $headers)['status'];
    expect($rate($denied, '5'))->toBe(403)->and($rate($ref, '6'))->toBe(403)
        ->and($rate($ref, '1.5'))->toBe(403)->and($rate($ref, '4'))->toBe(200)
        ->and(ps_value('SELECT user AS value FROM user_rating WHERE ref = ?', ['i', $ref], 0))->toBe($a)
        ->and($rate($ref, '0'))->toBe(200);
    message_add([$a, $b], 'Acknowledgement ' . $id);
    $rows = ps_query('SELECT ref, user, message FROM user_message WHERE user IN (?, ?)', ['i', $a, 'i', $b]);
    $fixtures->onCleanup(static fn () => message_remove($rows[0]['message']));
    $refs = array_column($rows, 'ref', 'user');
    $seen = static fn (int $user) => (int) ps_value(
        'SELECT seen AS value FROM user_message WHERE ref = ?',
        ['i', $refs[$user]],
        -1
    );
    foreach (['seen' => $refs[$b], 'allseen' => $b] as $key => $value) {
        $server->request('/pages/ajax/message.php', [$key => $value] + $token, $headers);
        expect($seen($b))->toBe(0);
    }
    $server->request('/pages/ajax/message.php', ['seen' => $refs[$a]] + $token, $headers);
    expect($seen($a))->toBeGreaterThan(0);
    $server->request('/pages/ajax/message.php', ['unseen' => $refs[$a]] + $token, $headers);
    expect($seen($a))->toBe(0);
});

it('requires a visible matching target for text annotations', function () use (&$fixtures, &$server): void {
    $id = generateRandomTestID(10);
    $reader = $fixtures->user('annotator' . $id, $fixtures->group('Annotators ' . $id, 's,g,f*'));
    $headers = $server->signInFixtureUser($reader);
    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $reader], '');
    $server->configure([
        'annotate_enabled' => true, 'annotate_text_adds_comment' => true, 'annotate_exclude_restypes' => [],
    ]);
    $visible = $fixtures->resource(1, 0);
    $private = $fixtures->resource(1, 0);
    expect(put_resource_data($private, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $fixtures->onCleanup(static function () use ($visible, $private): void {
        ps_query('DELETE FROM comment WHERE resource_ref IN (?, ?)', ['i', $visible, 'i', $private]);
        ps_query('DELETE FROM annotation WHERE resource IN (?, ?)', ['i', $visible, 'i', $private]);
    });
    $path = '/pages/ajax/annotations.php';
    $read = static fn (int $ref) => $server->request(
        $path . '?action=get_resource_annotations&resource=' . $ref,
        headers: $headers
    )['body'];
    ps_query(
        'INSERT INTO annotation (resource, user, resource_type_field, x, y, width, height)
         VALUES (?, ?, 0, 0, 0, 1, 1)',
        ['i', $private, 'i', $reader]
    );
    expect(json_decode($read($private), true)['data'])->toBe([]);
    foreach ([[$visible, $private], [$private, $private], [$visible, $visible]] as [$outer, $inner]) {
        $server->request($path, [
            'resource' => $outer, 'action' => 'create',
            'annotation' => [
                'resource' => $inner, 'resource_type_field' => 0, 'text' => 'Visible annotation',
                'shapes' => [['geometry' => ['x' => 0.2, 'y' => 0.2, 'width' => 0.1, 'height' => 0.1]]],
            ],
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'annotations'),
        ], $headers);
    }
    expect($read($visible))->toContain('Visible annotation')
        ->and(ps_value('SELECT COUNT(*) AS value FROM annotation WHERE resource = ?', ['i', $private], -1))->toBe(1)
        ->and(ps_value('SELECT COUNT(*) AS value FROM comment WHERE resource_ref = ?', ['i', $private], -1))->toBe(0);
});

it('limits original metadata reports to authorised downloads and visible fields', function () use (
    &$fixtures,
    &$server,
): void {
    if (!get_utility_path('exiftool')) {
        $this->markTestSkipped('The original metadata report requires ExifTool.');
    }
    $id = generateRandomTestID(10);
    $field = $fixtures->field('Image width ' . $id);
    ps_query('UPDATE resource_type_field SET exiftool_field = ? WHERE ref = ?', ['s', 'ImageWidth', 'i', $field]);
    clear_query_cache('schema');
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue();
    $server->configure(['metadata_report' => true, 'exiftool_write' => false]);
    $route = '/pages/ajax/metadata_report.php?ref=' . $ref;
    foreach (['s,g,f*', 's,g,f*,X1_', 's,g,f*,f-' . $field] as $index => $permissions) {
        $group = $fixtures->group('Report ' . $id . $index, $permissions);
        $user = $fixtures->user('report' . $id . $index, $group);
        $result = $server->request($route, headers: $server->signInFixtureUser($user));
        expect(str_contains($result['body'], 'imagewidth'))->toBe($index === 0)
            ->and(str_contains($result['body'], 'imageheight'))->toBe($index !== 1);
    }
});
