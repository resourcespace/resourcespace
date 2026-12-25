<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/api_functions.php';
require_once RESOURCESPACE_BASE_PATH . '/include/api_bindings.php';

$fixtures = null;
$server = null;
beforeAll(function () use (&$server): void {
    $server = new LocalTestServer();
});
afterAll(function () use (&$server): void {
    $server?->close();
});
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('applies group and user IP restrictions to web sessions and signed API calls', function () use (
    &$fixtures,
    &$server,
): void {
    $id = generateRandomTestID(12);
    $name = 'iprestricted' . $id;
    $password = 'LocalPassword1';
    $group = $fixtures->group('IP restricted ' . $id, 's,g,f*');
    expect(save_usergroup($group, ['ip_restrict' => '198.51.100.1']))->toBeTrue();
    $user = $fixtures->user($name, $group);
    $fixtures->onCleanup(static function () use ($name): void {
        ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]);
    });
    $session = generateSecureKey(32);
    ps_query('UPDATE user SET password = ?, approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
        's', rs_password_hash('RS' . $name . $password), 's', $session, 'i', $user,
    ]);
    unset($GLOBALS['udata_cache'][$user]);
    $server->configure([
        'baseurl' => $server->url, 'enable_remote_apis' => true,
        'session_autologout' => false, 'terms_login' => false,
    ]);
    $query = http_build_query(['user' => $name, 'function' => 'do_search', 'search' => '!list0']);
    $user_key = get_api_key($name);
    $signed = static fn (): array => $server->request(
        '/api/index.php?' . $query . '&sign=' . hash('sha256', $user_key . $query)
    );
    $session_key = get_session_api_key($user);
    $session_signed = static fn (): array => $server->request(
        '/api/index.php?' . $query . '&authmode=sessionkey&sign=' . hash('sha256', $session_key . $query)
    );
    $login = static fn (): array => $server->request('/api/index.php?' . http_build_query([
        'function' => 'login', 'username' => $name, 'password' => $password,
    ]));

    expect($server->request('/pages/home.php', headers: $server->sessionHeaders($session))['status'])->toBe(403)
        ->and($signed()['status'])->toBe(403)
        ->and($session_signed()['status'])->toBe(403)
        ->and(json_decode($login()['body'], true))->toBeFalse()
        ->and(ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], ''))->toBe($session);

    expect(save_usergroup($group, ['ip_restrict' => '127.0.0.1']))->toBeTrue();
    expect($server->request('/pages/home.php', headers: $server->sessionHeaders($session))['status'])->toBe(200)
        ->and($signed()['status'])->toBe(200)
        ->and($session_signed()['status'])->toBe(200)
        ->and(json_decode($login()['body'], true))->toBeString();

    ps_query('UPDATE user SET ip_restrict = ? WHERE ref = ?', ['s', '198.51.100.1', 'i', $user]);
    expect($signed()['status'])->toBe(403)
        ->and(json_decode($login()['body'], true))->toBeFalse();
    expect(save_usergroup($group, ['ip_restrict' => '198.51.100.1']))->toBeTrue();
    ps_query('UPDATE user SET ip_restrict = ? WHERE ref = ?', ['s', '127.0.0.1', 'i', $user]);
    expect($signed()['status'])->toBe(200);
});

it('runs API test-tool requests and renders optional arguments, results and the matching documentation link', function () use (
    &$fixtures,
    &$server,
): void {
    $suffix = generateRandomTestID(12);
    $admin = $fixtures->user('apitool' . $suffix, 3);
    $session = generateSecureKey(32);
    ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', ['s', $session, 'i', $admin]);
    $photo = $fixtures->resource(1, 0);
    $document = $fixtures->resource(2, 0);
    $server->configure(['baseurl' => $server->url, 'enable_remote_apis' => true, 'session_autologout' => false]);
    $headers = $server->sessionHeaders($session);
    $path = '/pages/api_test.php';
    $form = $server->request($path . '?api_function=do_search', headers: $headers);
    expect($form['status'])->toBe(200);
    $hidden = LocalTestServer::hiddenFields($form['body'], '//form[@id="api-form"]');
    expect($hidden)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $dom = new DOMDocument();
    $dom->loadHTML($form['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    expect($xpath->evaluate('count(//input[@name="restypes" and @disabled])'))->toBe(1.0)
        ->and($xpath->evaluate('count(//input[@name="send_restypes" and @type="checkbox"])'))->toBe(1.0)
        ->and($xpath->evaluate('count(//a[@href="https://www.resourcespace.com/knowledge-base/api/do_search"])'))
        ->toBe(1.0);

    $call = static function (string $function, array $arguments) use ($server, $path, $headers, $hidden, $dom): array {
        $request = array_replace($hidden, ['api_function' => $function, 'submitting' => 'true'], $arguments);
        $response = $server->request($path, $request, $headers);
        expect($response['status'])->toBe(200);
        $dom->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $output = $xpath->evaluate('string(//pre[@class="codeoutput"])');
        expect($output)->toContain('Query: function=' . $function, "Response:\n");
        expect($xpath->evaluate('count(//pre[@class="codeexample"])'))->toBeGreaterThan(0);

        [$query, $json] = explode("Response:\n", $output, 2);
        return [$query, json_decode(trim($json), true, flags: JSON_THROW_ON_ERROR)];
    };
    $search = ['search' => '!list' . $photo . ':' . $document];
    [, $all_results] = $call('do_search', $search);
    expect(array_column($all_results, 'ref'))->toEqualCanonicalizing([$photo, $document]);
    [$query, $narrow_results] = $call('do_search', $search + ['send_restypes' => 'yes', 'restypes' => '2']);
    expect($query)->toContain('&restypes=2');
    expect(array_column($narrow_results, 'ref'))->toBe([$document]);

    [, $created] = $call('create_resource', ['resource_type' => '1']);
    expect($created)->toBeInt()->toBeGreaterThan(0);
    $fixtures->trackResource($created);
    $title = 'Created and edited by the API tool ' . $suffix;
    [, $updated] = $call('update_field', [
        'resource' => $created, 'field' => $GLOBALS['view_title_field'], 'value' => $title,
    ]);
    expect($updated)->toBeTrue();
    expect(get_data_by_field($created, (int) $GLOBALS['view_title_field'], true))->toBe($title);
    [, $invalid] = $call('get_resource_data', ['resource' => 'unknown-resource']);
    expect($invalid)->toBeFalse();
});

it('authenticates, dispatches and audits GET and POST calls to the API', function (bool $post) use (&$fixtures, &$server): void {
    $name = 'api_http_' . generateRandomTestID(12);
    $unknown = $name . '_missing';
    $user = $fixtures->user($name, 3);
    ps_query('UPDATE user SET approved = 1, session = ? WHERE ref = ?', ['s', generateSecureKey(32), 'i', $user]);
    unset($GLOBALS['udata_cache'][$user]);
    $fixtures->onCleanup(static function () use ($name, $unknown): void {
        ps_query('DELETE FROM api_log WHERE user IN (?, ?)', ['s', $name, 's', $unknown]);
    });
    $key = get_api_key($name);
    $request = static function (string $query, string $sign, string $username) use ($post, &$server): array {
        $path = '/api/index.php';
        if ($post) {
            return $server->request($path, ['user' => $username, 'sign' => $sign, 'query' => $query . '&sign=' . $sign]);
        }

        return $server->request($path . '?' . $query . '&sign=' . $sign);
    };
    $latest_log = static fn (string $username): mixed => ps_value(
        'SELECT `function` AS value FROM api_log WHERE `user` = ? ORDER BY ref DESC LIMIT 1',
        ['s', $username],
        null
    );

    foreach ([$name, $unknown] as $username) {
        $query = http_build_query(['user' => $username, 'function' => 'do_search', 'search' => '!list0']);
        $response = $request($query, str_repeat('0', 64), $username);
        expect($response['status'])->toBe(401)->and($latest_log($username))->toBe('do_search');
    }
    $create = http_build_query(['user' => $name, 'function' => 'create_resource', 'resource_type' => 1, 'archive' => 0]);
    $response = $request($create, hash('sha256', $key . $create), $name);
    expect($response['status'])->toBe(200)->and($latest_log($name))->toBe('create_resource');
    $ref = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($ref)->toBeInt()->toBeGreaterThan(0);
    $fixtures->trackResource($ref);

    $search = http_build_query(['user' => $name, 'function' => 'do_search', 'search' => "!list{$ref}"]);
    $response = $request($search, hash('sha256', $key . $search), $name);
    expect($response['status'])->toBe(200)->and($latest_log($name))->toBe('do_search');
    expect(array_column(json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR), 'ref'))->toBe([$ref]);

    $prefix = http_build_query(['user' => $name, 'function' => 'get_resource_data']);
    $argument = $post ? 'param1' : 'resource';
    $query = $prefix . '&' . $argument . '=' . $ref;
    $signature = hash('sha256', $key . $query);
    $with_transport = $post
        ? 'ajax=true&' . $query . '&pretty=true'
        : $prefix . '&ajax=true&' . $argument . '=' . $ref;
    $response = $request($with_transport, $signature, $name);
    expect($response['status'])->toBe(200);
    expect((int) (json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR)['ref'] ?? 0))->toBe($ref);
    $response = $request($with_transport, hash('sha256', $key . $prefix), $name);
    expect($response['status'])->toBe(401);
    foreach (['&' . $argument . '=0', '&funct%69on=get_resource_data'] as $invalid) {
        $ambiguous = $query . $invalid;
        $response = $request($ambiguous, hash('sha256', $key . $ambiguous), $name);
        expect($response['status'])->toBe(400);
    }

    $update = http_build_query([
        'user' => $name, 'function' => 'put_resource_data', 'resource' => $ref,
        'data' => ['access' => RESOURCE_ACCESS_RESTRICTED, 'archive' => 0],
    ]);
    $response = $request($update, hash('sha256', $key . $update), $name);
    expect($response['status'])->toBe(200)
        ->and(json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR))->toBeTrue()
        ->and((int) get_resource_data($ref, false)['access'])->toBe(RESOURCE_ACCESS_RESTRICTED);

    foreach (['userkey' => $key, 'sessionkey' => get_session_api_key($user)] as $mode => $signing_key) {
        $query = $prefix . '&resource=' . $ref;
        expect(check_api_key($name, $query . '&ajax=true', hash('sha256', $signing_key . $query), $mode))->toBeTrue();
        expect(check_api_key($name, $query, hash('sha256', $signing_key . $prefix), $mode))->toBeFalse();
        $duplicate = $query . '&resource=0';
        expect(check_api_key($name, $duplicate, hash('sha256', $signing_key . $duplicate), $mode))->toBeFalse()
            ->and(execute_api_call($duplicate))->toBeFalse();
    }
})->with(['GET' => false, 'POST' => true]);

it('uploads an original through the signed multipart API and preserves it on invalid replacement', function () use (
    &$fixtures,
    &$server,
): void {
    $name = 'api_multipart_' . generateRandomTestID(12);
    $user = $fixtures->user($name, 3);
    ps_query('UPDATE user SET approved = 1 WHERE ref = ?', ['i', $user]);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
    $resource = $fixtures->resource(1, 0, $user);
    $query = http_build_query([
        'user' => $name, 'function' => 'upload_multipart', 'ref' => $resource, 'no_exif' => 1, 'revert' => 0,
    ]);
    $path = '/api/index.php?' . $query . '&sign=' . hash('sha256', get_api_key($name) . $query);
    $input = testFixture('Images/image_1.jpg');
    $upload = ['file' => new CURLFile($input, 'image/jpeg', 'multipart.jpg')];

    $get = $server->request($path);
    expect($get['status'])->toBe(405);
    $empty = $server->request($path, ['placeholder' => new CURLFile($input)]);
    expect($empty['status'])->toBe(400)
        ->and(json_decode($empty['body'], true, flags: JSON_THROW_ON_ERROR)['status'])->toBe('fail');
    $response = $server->request($path, $upload);
    expect($response['status'])->toBe(204);
    $original = get_resource_path($resource, true, '', false, 'jpg');
    expect($original)->toBeFile();
    expect(hash_file('sha256', $original))->toBe(hash_file('sha256', $input))
        ->and(get_data_by_field($resource, $GLOBALS['filename_field']))->toBe('multipart.jpg');


    $invalid = tempnam(sys_get_temp_dir(), 'rs_empty_upload_');
    expect($invalid)->toBeString();
    $fixtures->onCleanup(static fn () => unlink($invalid));
    $log_before = get_resource_log($resource)['data'];

    $response = $server->request($path, ['file' => new CURLFile($invalid, 'image/jpeg', 'empty.jpg')]);
    expect($response['status'])->toBe(500)
        ->and(json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR)['status'])->toBe('fail')
        ->and($original)->toBeFile();
    expect(hash_file('sha256', $original))->toBe(hash_file('sha256', $input))
        ->and(get_resource_log($resource)['data'])->toBe($log_before)
        ->and(get_alternative_files($resource))->toBe([]);
});

it('uses the API URL and key displayed in the user profile to retrieve a resource', function () use (&$fixtures, &$server): void {
    $name = 'profileapi' . generateRandomTestID(12);
    $user = $fixtures->user($name, 3);
    $ref = $fixtures->resource(1, 0, $user);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
    $server->configure(['baseurl' => $server->url, 'enable_remote_apis' => true, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($user);
    $page = $server->request('/pages/user/user_profile_edit.php', headers: $headers);
    $document = new DOMDocument();
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $key = $xpath->evaluate('normalize-space(//button[@class="show-hidden-btn"]/following-sibling::span)');
    expect(strlen($key))->toBeGreaterThan(0);
    $endpoint = $xpath->evaluate('normalize-space(//div[@class="Fixed" and contains(text(),"/api/")])');
    expect($endpoint)->toBe($server->url . '/api/');
    $query = http_build_query(['user' => $name, 'function' => 'get_resource_data', 'resource' => $ref]);
    $result = $server->request(parse_url($endpoint, PHP_URL_PATH) . 'index.php?' . $query . '&sign=' . hash('sha256', $key . $query));
    expect($result['status'])->toBe(200)
        ->and((int) json_decode($result['body'], true, flags: JSON_THROW_ON_ERROR)['ref'])->toBe($ref);

    $admin = '/pages/admin/admin_home.php';
    $enabled = $server->request($admin, headers: $headers);
    expect($enabled['status'])->toBe(200)->and($enabled['body'])->toContain('pages/api_test.php');
    $server->configure(['baseurl' => $server->url, 'enable_remote_apis' => false, 'session_autologout' => false]);
    $disabled = $server->request($admin, headers: $headers);
    $profile = $server->request('/pages/user/user_profile_edit.php', headers: $headers);
    expect($disabled['status'])->toBe(200)->and($disabled['body'])->not->toContain('pages/api_test.php')
        ->and($profile['status'])->toBe(200);
    // Compare booleans so diagnostics cannot print the key or the response containing it.
    expect(str_contains($profile['body'], $key))->toBeFalse()
        ->and(str_contains($profile['body'], 'class="show-hidden-btn"'))->toBeFalse();
});

it('enforces resource permissions on signed metadata and type requests', function (
    string $permissions,
    bool $allowed,
) use (
    &$fixtures,
    &$server,
): void {
    $name = 'resourceapi' . generateRandomTestID(12);
    $group = $fixtures->group($name, $permissions);
    $user = $fixtures->user($name, $group);
    ps_query('UPDATE user SET approved = 1 WHERE ref = ?', ['i', $user]);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
    $ref = $fixtures->resource(1, 0);
    $field = $fixtures->field('API field ' . $name);
    $errors = [];
    expect(update_field($ref, $field, 'Test value', $errors))->toBeTrue();
    expect(put_resource_data($ref, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $server->configure(['enable_remote_apis' => true]);
    $key = get_api_key($name);
    $call = static function (string $function, array $params = []) use ($server, $name, $key, $ref) {
        $query = http_build_query(['user' => $name, 'function' => $function, 'resource' => $ref] + $params);
        $signature = hash('sha256', $key . $query);
        $response = $server->request('/api/index.php', [
            'user' => $name, 'sign' => $signature, 'query' => $query . '&sign=' . $signature,
        ]);
        expect($response['status'])->toBe(200);
        return json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    };

    $fields = $call('get_resource_field_data');
    if ($allowed) {
        expect(array_column($fields, 'value', 'ref'))->toHaveKey($field, 'Test value');
    } else {
        expect($fields)->toBeFalse();
    }
    expect($call('update_resource_type', ['type' => 2]))->toBe($allowed)
        ->and((int) get_resource_data($ref, false)['resource_type'])->toBe($allowed ? 2 : 1);
})->with([
    'reader without access' => ['s,g,f*', false],
    'editor with access' => ['s,g,f*,v,e0', true],
]);

it('rejects the entire signed API update when the current access level is read-only', function () use (
    &$fixtures,
    &$server,
): void {
    $name = 'accessapi' . generateRandomTestID(12);
    $group = $fixtures->group($name, 's,g,e0,ea0');
    $server->configure(['enable_remote_apis' => true]);
    $server->signInFixtureUser($fixtures->user($name, $group));
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
    $ref = $fixtures->resource(1, 0);
    $update = static function (array $data) use ($server, $name, $ref): bool {
        $query = http_build_query([
            'user' => $name, 'function' => 'put_resource_data', 'resource' => $ref, 'data' => $data,
        ]);
        $signature = hash('sha256', get_api_key($name) . $query);
        $response = $server->request('/api/index.php', [
            'user' => $name, 'sign' => $signature, 'query' => $query . '&sign=' . $signature,
        ]);
        expect($response['status'])->toBe(200);
        return json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    };

    expect($update(['geo_lat' => 50]))->toBeTrue();
    $before = get_resource_data($ref, false);
    expect((int) $before['access'])->toBe(RESOURCE_ACCESS_FULL)
        ->and((float) $before['geo_lat'])->toBe(50.0)
        ->and($update(['geo_lat' => 51.5, 'access' => RESOURCE_ACCESS_RESTRICTED]))->toBeFalse();

    $after = get_resource_data($ref, false);
    expect($after['access'])->toBe($before['access'])
        ->and($after['geo_lat'])->toBe($before['geo_lat']);
});

it('enforces deletion permissions for editors through the resource API', function (
    string $permissions,
    bool $allowed,
) use (&$fixtures, &$server): void {
    $name = 'deleteuser' . generateRandomTestID(12);
    $group = $fixtures->group($name, $permissions);
    $user = $fixtures->user($name, $group);
    ps_query('UPDATE user SET approved = 1 WHERE ref = ?', ['i', $user]);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
    $ref = $fixtures->resource(1, 0);
    $server->configure(['enable_remote_apis' => true, 'resource_deletion_state' => 3]);
    $query = http_build_query(['user' => $name, 'function' => 'delete_resource', 'resource' => $ref]);
    $signature = hash('sha256', get_api_key($name) . $query);
    $response = $server->request('/api/index.php', [
        'user' => $name, 'sign' => $signature, 'query' => $query . '&sign=' . $signature,
    ]);
    expect($response['status'])->toBe(200)
        ->and(json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR))->toBe($allowed)
        ->and((int) get_resource_data($ref, false)['archive'])->toBe($allowed ? 3 : 0);
})->with([
    'editor' => ['s,g,e0,f*', true],
    'editor prohibited from deleting' => ['s,g,e0,f*,D', false],
    'user without edit access' => ['s,g,f*', false],
]);

it('exposes only downloadable sizes and denies replacement by a non-editor', function () use (
    &$fixtures,
    &$server,
): void {
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    ps_query("UPDATE resource SET preview_extension = 'jpg' WHERE ref = ?", ['i', $ref]);
    $source = testFixture('Images/image_1.jpg');
    foreach (['', 'scr', 'pre'] as $size) {
        expect(copy($source, get_resource_path($ref, true, $size, true, 'jpg')))->toBeTrue();
    }
    $path = get_resource_path($ref, true, '', false, 'jpg');
    $before = hash_file('sha256', $path);
    $server->configure(['enable_remote_apis' => true, 'hide_real_filepath' => false, 'baseurl' => $server->url]);
    foreach (['s,g,c,f*,X1_,X1_scr', 's,g,c,f*'] as $index => $permissions) {
        $name = 'size_' . generateRandomTestID(10);
        $group = $fixtures->group('Size ' . $name, $permissions);
        $user = $fixtures->user($name, $group);
        ps_query('UPDATE user SET approved = 1 WHERE ref = ?', ['i', $user]);
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
        $key = get_api_key($name);
        $url = static function (string $method, array $args) use ($name, $key): string {
            $query = http_build_query(['user' => $name, 'function' => $method] + $args);
            return '/api/index.php?' . $query . '&sign=' . hash('sha256', $key . $query);
        };
        $response = $server->request($url('get_resource_all_image_sizes', ['resource' => $ref]));
        $sizes = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
        $codes = array_column($sizes, 'size_code');
        expect($codes)->toContain('pre')
            ->and(in_array('original', $codes, true))->toBe($index === 1)
            ->and(in_array('scr', $codes, true))->toBe($index === 1);
        foreach ($sizes as $size) {
            parse_str(parse_url($size['url'], PHP_URL_QUERY), $params);
            expect($size)->not->toHaveKey('path')
                ->and(parse_url($size['url'], PHP_URL_PATH))->toBe('/pages/download.php')
                ->and($params['size'])->toBe($size['size_code'] === 'original' ? '' : $size['size_code'])
                ->and($params['access_key'])->not->toBeEmpty();
        }
        $upload = $url('upload_multipart', ['ref' => $ref, 'no_exif' => 1, 'revert' => 0]);
        $denied = $server->request($upload, ['file' => new CURLFile($source, 'image/jpeg', 'replacement.jpg')]);
        expect(json_decode($denied['body'], true, flags: JSON_THROW_ON_ERROR)['status'])->toBe('fail')
            ->and(hash_file('sha256', $path))->toBe($before);
    }
});

it('writes legacy SVG replacements to binary paths through the signed multipart API', function (bool $alternative) use (
    &$fixtures,
    &$server,
): void {
    $name = 'api_svg_' . generateRandomTestID(12);
    $user = $fixtures->user($name, 3);
    ps_query('UPDATE user SET approved = 1 WHERE ref = ?', ['i', $user]);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
    $resource = $fixtures->resource(1, 0, $user, file_extension: $alternative ? 'jpg' : 'svg');
    $alt = $alternative ? add_alternative_file($resource, 'Drawing', '', 'drawing.svg', 'svg') : -1;
    $binary = get_resource_path($resource, true, extension: 'svg', alternative: $alt);
    $legacy = str_replace('_svg.bin', '.svg', $binary);
    file_put_contents($legacy, 'legacy');
    $source = tempnam(sys_get_temp_dir(), 'rs_svg_upload_');
    $fixtures->onCleanup(static fn () => unlink($source));
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"><circle r="4"/></svg>';
    file_put_contents($source, $svg);
    $query = http_build_query([
        'user' => $name, 'function' => 'upload_multipart', 'ref' => $resource,
        'no_exif' => 1, 'revert' => 0, 'alternative' => max(0, $alt),
    ]);
    $path = '/api/index.php?' . $query . '&sign=' . hash('sha256', get_api_key($name) . $query);
    $response = $server->request($path, ['file' => new CURLFile($source, 'image/svg+xml', 'drawing.svg')]);
    clearstatcache();
    expect($response['status'])->toBe(204)
        ->and(file_exists($legacy))->toBeFalse()
        ->and(file_get_contents($binary))->toBe($svg);
})->with(['original' => false, 'alternative' => true]);

it('batches custom access lookups while redacting API search rows', function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['resource_access_cache', 'get_resource_data_cache']);
    $field = (int) $GLOBALS['view_title_field'];
    $old = get_resource_type_field($field)['hide_when_restricted'];
    $fixtures->onCleanup(static function () use ($field, $old): void {
        ps_query('UPDATE resource_type_field SET hide_when_restricted = ? WHERE ref = ?', ['i', $old, 'i', $field]);
        clear_query_cache('schema');
    });
    ps_query('UPDATE resource_type_field SET hide_when_restricted = 1 WHERE ref = ?', ['i', $field]);
    clear_query_cache('schema');
    $group = $fixtures->group('API batch ' . generateRandomTestID(8), 's,g,f*,X2');
    $user = $fixtures->user('api_batch_' . generateRandomTestID(8), $group);
    $rows = [];
    foreach (range(1, 24) as $_) {
        $ref = $fixtures->resource(2, 0);
        $rows[] = ['ref' => $ref, 'field' . $field => "Title {$ref}"];
    }
    setup_user(get_user($user));
    get_resource_data_batch([$rows[0]['ref']]);
    $GLOBALS['resource_access_cache'] = [];
    $GLOBALS['get_resource_data_cache'] = [];
    $questions = static fn (): int => (int) ps_query("SHOW SESSION STATUS LIKE 'Questions'")[0]['Value'];
    $before = $questions();
    $result = prepare_api_resource_rows($rows);
    $query_count = $questions() - $before;
    expect($result)->toHaveCount(24)
        ->and($result[0])->not->toHaveKey('field' . $field)
        ->and($query_count)->toBeLessThan(15);
});

it('redacts restricted joined fields and applies effective preview access per API result', function () use (
    &$fixtures,
    &$server,
): void {
    $name = 'api_access_' . generateRandomTestID(10);
    $group = $fixtures->group('API ' . $name, 's,g,f*,X2,w');
    $user = $fixtures->user($name, $group);
    $server->signInFixtureUser($user);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
    $key = get_api_key($name);
    $call = static function (string $method, array $parameters) use ($name, $key, $server) {
        $query = http_build_query(['user' => $name, 'function' => $method] + $parameters);
        $response = $server->request('/api/index.php?' . $query . '&sign=' . hash('sha256', $key . $query));
        expect($response['status'])->toBe(200);
        return json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
    };

    $field = (int) $GLOBALS['view_title_field'];
    $old = get_resource_type_field($field)['hide_when_restricted'];
    $fixtures->onCleanup(static function () use ($field, $old): void {
        ps_query('UPDATE resource_type_field SET hide_when_restricted = ? WHERE ref = ?', ['i', $old, 'i', $field]);
        clear_query_cache('schema');
    });
    ps_query('UPDATE resource_type_field SET hide_when_restricted = 1 WHERE ref = ?', ['i', $field]);
    clear_query_cache('schema');
    $full = $fixtures->resource(1, 0, file_extension: 'jpg');
    $restricted = $fixtures->resource(2, 0, file_extension: 'pdf');
    $private = $fixtures->resource(1, 0);
    foreach ([$full, $restricted, $private] as $ref) {
        expect(update_field($ref, $field, "Title {$ref}"))->toBeTrue();
        ps_query('UPDATE resource SET preview_extension = ? WHERE ref = ?', ['s', 'jpg', 'i', $ref]);
    }
    expect(put_resource_data($private, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $config = [
        'baseurl' => $server->url, 'enable_remote_apis' => true, 'watermark' => 'gfx/watermark.png',
        'watermark_open' => false, 'open_access_for_contributor' => false,
    ];
    $server->configure($config);
    foreach (['do_search', 'search_get_previews'] as $method) {
        foreach (['-1', '0,10'] as $window) {
            $results = $call($method, ['search' => "!list{$restricted}:{$full}:{$private}", 'fetchrows' => $window]);
            $rows = array_column($results['data'] ?? $results, null, 'ref');
            expect($rows)->toHaveCount(2)->not->toHaveKey($private)
                ->and($rows[$full]['field' . $field])->toBe("Title {$full}")
                ->and($rows[$restricted])->not->toHaveKey('field' . $field);
        }
    }
    ps_query(
        'INSERT INTO resource_custom_access (resource, user, access) VALUES (?, ?, ?)',
        ['i', $restricted, 'i', $user, 'i', RESOURCE_ACCESS_FULL]
    );
    $overridden = $call('do_search', ['search' => "!list{$restricted}:{$full}", 'fetchrows' => '-1']);
    $override_rows = array_column($overridden['data'] ?? $overridden, null, 'ref');
    expect($override_rows[$restricted]['field' . $field])->toBe("Title {$restricted}");
    ps_query('DELETE FROM resource_custom_access WHERE resource = ? AND user = ?', ['i', $restricted, 'i', $user]);
    ps_query(
        'INSERT INTO resource_custom_access (resource, usergroup, access) VALUES (?, ?, ?)',
        ['i', $restricted, 'i', $group, 'i', RESOURCE_ACCESS_FULL]
    );
    $group_override = $call('do_search', ['search' => "!list{$restricted}:{$full}", 'fetchrows' => '-1']);
    $group_rows = array_column($group_override['data'] ?? $group_override, null, 'ref');
    expect($group_rows[$restricted]['field' . $field])->toBe("Title {$restricted}");
    ps_query(
        'DELETE FROM resource_custom_access WHERE resource = ? AND usergroup = ?',
        ['i', $restricted, 'i', $group]
    );

    $params = ['ref' => (string) $restricted, 'size' => 'pre', 'page' => 2];
    foreach ([false, true] as $guarded) {
        $settings = $config + ['hide_real_filepath' => $guarded];
        $server->configure($settings + ['restricted_document_page_previews' => false]);
        expect($call('get_resource_path', $params))->toBe('');
        $paths = $call('get_resource_path', ['ref' => json_encode([$restricted, $full]), 'size' => 'pre']);
        foreach ([$restricted => true, $full => false] as $ref => $marked) {
            if ($guarded) {
                parse_str(parse_url($paths[$ref], PHP_URL_QUERY), $query);
                expect((bool) $query['watermarked'])->toBe($marked);
            } else {
                $expected = get_resource_path($ref, true, 'pre', false, watermarked: $marked);
                expect(basename(parse_url($paths[$ref], PHP_URL_PATH)))->toBe(basename($expected));
            }
        }
        $server->configure($settings + ['restricted_document_page_previews' => true]);
        expect($call('get_resource_path', $params))->not->toBeEmpty()
            ->and($call('get_resource_path', $params + ['extension' => 'pdf']))->toBe('');
    }
});

it('requires authorised POST requests for schema creation and comment deletion', function () use (
    &$server,
    &$fixtures,
): void {
    $id = generateRandomTestID(10);
    $server->configure(['baseurl' => $server->url, 'enable_remote_apis' => true, 'comments_resource_enable' => true]);
    $admin = 'apiadmin' . $id;
    $reader = 'apireader' . $id;
    $server->signInFixtureUser($fixtures->user($admin, 3));
    $server->signInFixtureUser($fixtures->user($reader, $fixtures->group('Readers ' . $id, 's,g,f*')));
    $ref = $fixtures->resource(1, 0);
    ps_query('INSERT INTO comment (resource_ref, body) VALUES (?, ?)', ['i', $ref, 's', 'Test comment']);
    $comment = sql_insert_id();
    $fixtures->onCleanup(static function () use ($comment, $admin, $reader): void {
        ps_query('DELETE FROM comment WHERE ref = ?', ['i', $comment]);
        ps_query('DELETE FROM api_log WHERE user IN (?, ?)', ['s', $admin, 's', $reader]);
    });
    $request = static function (string $user, string $method, string $function, array $args) use ($server): array {
        $query = http_build_query(['user' => $user, 'function' => $function] + $args);
        $sign = hash('sha256', get_api_key($user) . $query);
        $signed = $query . '&sign=' . $sign;
        return $method === 'POST'
            ? $server->request('/api/index.php', ['user' => $user, 'sign' => $sign, 'query' => $signed])
            : $server->request('/api/index.php?' . $signed);
    };
    $field = ['name' => 'Schema' . $id, 'resource_types' => '0', 'type' => FIELD_TYPE_TEXT_BOX_SINGLE_LINE];
    $delete = ['comment_ref' => $comment];
    $existing = static fn () => ps_value('SELECT ref AS value FROM comment WHERE ref = ?', ['i', $comment], 0);
    foreach ([[$admin, 'GET'], [$reader, 'POST']] as [$user, $method]) {
        $create = $request($user, $method, 'create_resource_type_field', $field);
        $remove = $request($user, $method, 'delete_comment', $delete);
        expect($create['status'])->toBe($method === 'GET' ? 405 : 403)
            ->and($remove['status'])->toBe($method === 'GET' ? 405 : 200)
            ->and($existing())->toBe($comment)
            ->and(ps_value('SELECT ref AS value FROM resource_type_field WHERE title = ?', ['s', $field['name']], 0))
            ->toBe(0);
    }
    $create = $request($admin, 'POST', 'create_resource_type_field', $field);
    $created = json_decode($create['body'], true, flags: JSON_THROW_ON_ERROR)['data']['ref'];
    $fixtures->onCleanup(static fn () => delete_resource_type_field($created));
    expect($created)->toBeGreaterThan(0)
        ->and($request($admin, 'POST', 'delete_comment', $delete)['status'])->toBe(200)
        ->and($existing())->toBe(0);
});
