<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\ResourceSpaceBootTestCase;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'restricted_full_download', 'open_access_for_contributor',
        'get_resource_data_cache', 'resource_access_cache', 'download_access_cache',
        'download_alternative_membership_cache', 'querycount',
        'watermark', 'watermark_open', 'watermark_open_search', 'ffmpeg_snapshot_frames', 'terms_download',
        'hide_real_filepath', 'access',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('routes stored SVG resources through an attachment download', function () use (&$fixtures): void {
    expect(is_banned_extension('svg'))->toBeFalse()
        ->and(is_banned_extension('svgz'))->toBeFalse();
    $resource = $fixtures->resource(1, 0, file_extension: 'svg');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>void 0</script></svg>';
    $original = get_resource_path($resource, true, '', true, 'svg');
    expect($original)->toEndWith('.bin')
        ->and(file_put_contents($original, $svg))->toBe(strlen($svg));
    $url = get_resource_path($resource, false, '', true, 'svg');
    expect(parse_url($url, PHP_URL_PATH))->toBe('/pages/download.php');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'save_as' => false]);
    $viewer = $fixtures->user('svgviewer' . generateRandomTestID(12), 3);
    $headers = $server->signInFixtureUser($viewer);
    $path = parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);
    $response = $server->request($path, headers: $headers);
    expect($response['status'])->toBe(200)
        ->and($response['headers']['content-type'])->toBe('application/octet-stream')
        ->and($response['headers']['content-disposition'] ?? '')->toContain('attachment')
        ->and($response['headers']['content-security-policy'] ?? '')->toBe('sandbox');

    $original_hide_real_filepath = $GLOBALS['hide_real_filepath'];
    try {
        $GLOBALS['hide_real_filepath'] = false;
        $api_url = api_get_resource_path((string) $resource, size: '', extension: 'svg');
        expect($api_url)->toContain('access_key=');
        $api_path = parse_url($api_url, PHP_URL_PATH) . '?' . parse_url($api_url, PHP_URL_QUERY);
        $api_response = $server->request($api_path);
        expect($api_response['status'])->toBe(200)
            ->and($api_response['body'])->toBe($svg);

        $compressed_resource = $fixtures->resource(1, 0, file_extension: 'svgz');
        $compressed_svg = gzencode($svg);
        expect(file_put_contents(
            get_resource_path($compressed_resource, true, '', true, 'svgz'),
            $compressed_svg
        ))->toBe(strlen($compressed_svg));
        $compressed_url = api_get_resource_path((string) $compressed_resource, size: '', extension: 'svgz');
        expect($compressed_url)->toContain('access_key=');
        $compressed_path = parse_url($compressed_url, PHP_URL_PATH) . '?'
            . parse_url($compressed_url, PHP_URL_QUERY);
        $compressed_response = $server->request($compressed_path);
        expect($compressed_response['status'])->toBe(200)
            ->and($compressed_response['headers']['content-disposition'])->toContain('attachment')
            ->and($compressed_response['headers']['content-type'])->toBe('application/octet-stream')
            ->and($compressed_response['body'])->toBe($compressed_svg);
    } finally {
        $GLOBALS['hide_real_filepath'] = $original_hide_real_filepath;
    }
});

it('keeps download progress redirects inside the application and out of script source', function () use (&$fixtures): void {
    $viewer = $fixtures->user('progressviewer' . generateRandomTestID(12));
    $resource = $fixtures->resource(1, 0);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'save_as' => false, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($viewer);
    $path = '/pages/download_progress.php?ref=' . $resource . '&url=';
    $safe = $server->url . '/pages/download.php?ref=' . $resource;
    $ordinary = $server->request($path . rawurlencode($safe), headers: $headers);
    expect($ordinary['status'])->toBe(200)
        ->and($ordinary['body'])->toContain('document.location = ', 'pages/download.php')
        ->not->toContain('window.setTimeout("document.location=');

    foreach ([
        $server->url . '/\\x27);window.rsMarker=1;//',
        $server->url . '/\\\\example.invalid/path',
        'https://example.invalid/pages/download.php',
    ] as $hostile) {
        $response = $server->request($path . rawurlencode($hostile), headers: $headers);
        expect($response['status'])->toBe(200)
            ->and($response['body'])->toContain('document.location = "#";')
            ->not->toContain('window.rsMarker');
    }
});

it('reuses alternative ownership checks and invalidates them on deletion', function () use (&$fixtures): void {
    $resource = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    $alternative = add_alternative_file($resource, 'Download', '', 'download.txt', 'txt');
    $foreign = add_alternative_file($other, 'Foreign', '', 'foreign.txt', 'txt');
    unset($GLOBALS['download_alternative_membership_cache']);

    expect(resource_download_allowed($resource, '', 1, $foreign))->toBeFalse();
    $GLOBALS['querycount'] = 0;
    expect(resource_download_allowed($resource, '', 1, $foreign))->toBeFalse()
        ->and($GLOBALS['querycount'])->toBe(0);

    expect(resource_download_allowed($resource, '', 1, $alternative, true))->toBeTrue();
    $GLOBALS['querycount'] = 0;
    expect(resource_download_allowed($resource, '', 1, $alternative, true))->toBeTrue()
        ->and($GLOBALS['querycount'])->toBe(0);

    unset($GLOBALS['download_alternative_membership_cache']);
    expect(array_column(get_alternative_files($resource), 'ref'))->toContain($alternative);
    expect($GLOBALS['download_alternative_membership_cache'][$resource][$alternative])->toBeTrue();

    expect(delete_alternative_file($resource, $alternative))->toBeTrue();
    expect(resource_download_allowed($resource, '', 1, $alternative, true))->toBeFalse();
});

it('enforces download size and access policy together with user grants', function () use (&$fixtures): void {
    global $userref, $restricted_full_download, $open_access_for_contributor;

    $resource = $fixtures->resource(1, 0);
    $id = generateRandomTestID(8);
    $group = $fixtures->group('Download access ' . $id, 's,g,f*');
    $reader = $fixtures->user('downloadreader' . $id, $group);
    $admin_data = get_user($userref);
    $reader_data = get_user($reader);

    $fixtures->onCleanup(static function () use ($reader, $resource): void {
        ps_query('DELETE FROM resource_custom_access WHERE resource = ? AND user = ?', ['i', $resource, 'i', $reader]);
    });
    $open_access_for_contributor = false;
    $cases = [
        [RESOURCE_ACCESS_FULL, false, '', true],
        [RESOURCE_ACCESS_RESTRICTED, false, '', false],
        [RESOURCE_ACCESS_RESTRICTED, true, '', true],
        [RESOURCE_ACCESS_RESTRICTED, false, 'thm', true],
        [RESOURCE_ACCESS_CONFIDENTIAL, true, '', false],
        [RESOURCE_ACCESS_CONFIDENTIAL, true, 'thm', false],
    ];
    foreach ($cases as [$access, $allow_original, $size, $expected]) {
        setup_user($admin_data);
        if ((int) get_resource_data($resource, false)['access'] !== $access) {
            expect(put_resource_data($resource, ['access' => $access]))->toBeTrue();
        }
        setup_user($reader_data);
        $GLOBALS['get_resource_data_cache'] = [];
        $GLOBALS['resource_access_cache'] = [];
        $GLOBALS['download_access_cache'] = [];
        $restricted_full_download = $allow_original;
        expect(resource_download_allowed($resource, $size, 1))->toBe(
            $expected,
            "Unexpected download access for state {$access}, size '{$size}', full download enabled " . (int) $allow_original
        );
    }

    // A specific user grant opens a confidential original; expiration removes that access.
    ps_query(
        'INSERT INTO resource_custom_access (resource, user, access, user_expires) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 DAY))',
        ['i', $resource, 'i', $userref, 'i', RESOURCE_ACCESS_FULL]
    );
    $GLOBALS['resource_access_cache'] = [];
    expect(resource_download_allowed($resource, '', 1) !== true)->toBeFalse('Valid user grant did not allow download - ');
    ps_query(
        'UPDATE resource_custom_access SET user_expires = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE resource = ? AND user = ?',
        ['i', $resource, 'i', $userref]
    );
    $GLOBALS['resource_access_cache'] = [];
    expect(resource_download_allowed($resource, '', 1) !== false)->toBeFalse('Expired user grant still allowed download - ');
});

it('blocks the configured preview size for a specific resource type', function () use (&$fixtures): void {
    $ref = $fixtures->resource(1, 0);
    $group = $fixtures->group('Preview size ' . generateRandomTestID(8), 's,g,f*,T1_scr');
    $reader = $fixtures->user('previewreader' . generateRandomTestID(8), $group);
    setup_user(get_user($reader));

    expect(resource_download_allowed($ref, 'scr', 1, -1))->toBeFalse()
        ->and(resource_download_allowed($ref, 'thm', 1, -1))->toBeTrue();
});

it('does not resolve noncanonical download parameters to a denied original', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $resource = $fixtures->resource(1, 0, file_extension: 'txt');
    $original = 'Restricted original ' . $id;
    expect(file_put_contents(get_resource_path($resource, true, '', true, 'txt'), $original))
        ->toBe(strlen($original));
    $alternative = add_alternative_file($resource, 'Allowed alternative', '', 'alternative.txt', 'txt');
    expect($alternative)->toBeInt()->toBeGreaterThan(0);
    $alternative_bytes = 'Allowed alternative ' . $id;
    expect(file_put_contents(
        get_resource_path($resource, true, '', true, 'txt', alternative: $alternative),
        $alternative_bytes
    ))->toBe(strlen($alternative_bytes));
    $preview_bytes = 'Blocked preview ' . $id;
    expect(file_put_contents(get_resource_path($resource, true, 'pre', true, 'txt'), $preview_bytes))
        ->toBe(strlen($preview_bytes));
    $other_resource = $fixtures->resource(1, 0);
    $foreign_alternative = add_alternative_file($other_resource, 'Foreign alternative', '', 'foreign.txt', 'txt');
    expect($foreign_alternative)->toBeInt()->toBeGreaterThan(0);

    $group = $fixtures->group('No original ' . $id, 's,g,f*,X1_,X1_pre');
    $viewer = $fixtures->user('nooriginal' . $id, $group);
    $original_user = (int) $GLOBALS['userref'];
    $fixtures->onCleanup(static function () use ($original_user): void {
        setup_user(get_user($original_user));
    });
    setup_user(get_user($viewer));
    expect(resource_download_allowed($resource, '', 1, 0))->toBeFalse()
        ->and(resource_download_allowed($resource, '', 1, -2))->toBeFalse()
        ->and(resource_download_allowed($resource, '.', 1))->toBeFalse()
        ->and(resource_download_allowed($resource, 'p.re', 1))->toBeFalse()
        ->and(resource_download_allowed($resource, '', 1, $foreign_alternative))->toBeFalse()
        ->and(resource_download_allowed($resource, '', 1, $alternative))->toBeTrue();
    require_once RESOURCESPACE_BASE_PATH . '/include/api_bindings.php';
    expect(api_get_resource_path((string) $resource, size: '.', extension: 'txt'))->toBe('')
        ->and(api_get_resource_path((string) $resource, size: '', extension: 'txt', alternative: 0))->toBe('')
        ->and(api_get_resource_path((string) $resource, size: '', extension: 'txt', alternative: $foreign_alternative))
        ->toBe('');
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false,
        'terms_download' => false, 'download_usage' => false, 'save_as' => false,
    ]);
    $headers = $server->signInFixtureUser($viewer);
    $download = static function (array $params) use ($server, $headers, $resource): array {
        return $server->request('/pages/download.php?' . http_build_query([
            'ref' => $resource, 'ext' => 'txt',
        ] + $params), headers: $headers);
    };
    foreach ([
        ['size' => ''],
        ['size' => '', 'alternative' => 0],
        ['size' => '', 'alternative' => -2],
        ['size' => '.'],
        ['size' => 'p.re'],
        ['size' => '', 'alternative' => $foreign_alternative],
    ] as $params) {
        expect($download($params)['body'])->not->toContain($original, $alternative_bytes, $preview_bytes);
    }
    expect($download(['size' => '', 'alternative' => $alternative])['body'])->toBe($alternative_bytes);
});

it('does not serve original audio or video through the videojs preview size', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $audio = $fixtures->resource(4, 0, file_extension: 'mp3');
    $audio_bytes = file_get_contents(testFixture('Audio/simple_short.mp3'));
    expect(file_put_contents(get_resource_path($audio, true, '', true, 'mp3'), $audio_bytes))
        ->toBe(strlen($audio_bytes));
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $audio]);
    $video = $fixtures->resource(3, 0, file_extension: 'mp4');
    $video_bytes = file_get_contents(testFixture('Videos/short_5seconds.mp4'));
    expect(file_put_contents(get_resource_path($video, true, '', true, 'mp4'), $video_bytes))
        ->toBe(strlen($video_bytes));
    expect(copy(testFixture('Videos/short_5seconds.mp4'), get_resource_path($video, true, 'pre', true, 'mp4')))
        ->toBeTrue();

    $restricted = $fixtures->user('restrictedmedia' . $id, $fixtures->group('Restricted media ' . $id, 's,g,f*'));
    $no_original = $fixtures->user('nooriginalmedia' . $id, $fixtures->group('No media original ' . $id, 's,g,f*,X3_'));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false,
        'hide_real_filepath' => true, 'ffmpeg_preview_extension' => 'mp4',
        'video_preview_original' => true, 'restricted_full_download' => false,
        'terms_download' => false, 'download_usage' => false,
    ]);
    foreach ([
        [$restricted, $audio, 'mp3', $audio_bytes],
        [$no_original, $video, 'mp4', $video_bytes],
    ] as [$user, $ref, $extension, $original_bytes]) {
        $headers = $server->signInFixtureUser($user);
        $files = $server->request("/pages/view/files.php?ref=$ref", headers: [...$headers, 'X-Modal-Request: 1']);
        expect($files['status'])->toBe(200)->and($files['body'])->not->toContain('data-view-media=');
        foreach (['', 'videojs'] as $size) {
            $response = $server->request('/pages/download.php?' . http_build_query([
                'ref' => $ref, 'size' => $size, 'ext' => $extension, 'noattach' => '1',
            ]), headers: $headers);
            expect($response['body'])->not->toBe($original_bytes)
                ->and($response['headers']['content-disposition'] ?? '')->toBe('');
        }
    }

    $overlay = static function (int $ref, int $user) use ($server): DOMXPath {
        $response = $server->request(
            "/pages/view.php?ref=$ref",
            headers: [...$server->signInFixtureUser($user), 'X-Modal-Request: 1']
        );
        expect($response['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($document);
    };
    expect($overlay($audio, $restricted)->query('//audio/source')->length)->toBe(0);
    $source = $overlay($video, $no_original)->evaluate('string((//video/source)[1]/@src)');
    expect($source)->not->toBe('')->toContain('pre');

    $server->configure(['hide_real_filepath' => false]);
    $direct_source = $overlay($video, $no_original)->evaluate('string((//video/source)[1]/@src)');
    expect($direct_source)->not->toBe('')->toContain('pre');

    $alternative = add_alternative_file($video, 'Large rendition', '', 'large.mp4', 'mp4');
    expect($alternative)->toBeInt()->toBeGreaterThan(0);
    expect(copy(
        testFixture('Videos/short_5seconds.mp4'),
        get_resource_path($video, true, '', true, 'mp4', alternative: $alternative)
    ))->toBeTrue();
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $video]);
    $server->configure(['videojs_resolution_selection' => [
        ['label' => 'Main', 'name' => ''], ['label' => 'Large', 'name' => 'Large rendition'],
    ]]);
    $sources = $overlay($video, $restricted)->query('//video/source');
    expect($sources->length)->toBe(1)
        ->and($sources->item(0)->getAttribute('src'))->toContain('pre');
});

it('resolves the resource type and size permission independently', function (
    array $permissions,
    int $type,
    string $size,
    bool $denied,
): void {
    $GLOBALS['userpermissions'] = $permissions;
    expect(resource_has_access_denied_by_RT_size($type, $size))->toBe($denied);
})->with([
    'unrestricted' => [[], 1, 'scr', false],
    'type blocked' => [['T1'], 1, 'scr', true],
    'original blocked' => [['T1_'], 1, '', true],
    'preview blocked' => [['T1_scr'], 1, 'scr', true],
    'different preview' => [['T1_scr'], 1, 'thm', false],
    'different type' => [['T1_scr'], 2, 'scr', false],
]);

it('blocks downloads at the group limit and permits them after logged downloads age out', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Download quota ' . $id, 's,g,d,q,n,f*');
    expect(save_usergroup($group, ['download_limit' => 3, 'download_log_days' => 10]))->not->toBeFalse();
    $user = $fixtures->user('download_quota_' . $id, $group);
    $downloads = [$fixtures->resource(1, 0), $fixtures->resource(1, 0), $fixtures->resource(2, 0)];
    $candidate = $fixtures->resource(2, 0);
    $fixtures->onCleanup(static function () use ($user): void {
        ps_query('DELETE FROM resource_log WHERE user = ? AND type = ?', ['i', $user, 's', LOG_CODE_DOWNLOADED]);
    });
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $unlimited_group = $fixtures->group('Unlimited ' . $id, 's,g,d,q,n,f*');
    $unlimited = $fixtures->user('noquota' . $id, $unlimited_group);
    foreach ([[$user, false], [$unlimited, true]] as [$account, $offers_external]) {
        $headers = $server->signInFixtureUser($account);
        $collection = $fixtures->collection($account, 'Quota check ' . $id);
        expect(add_resource_to_collection($candidate, $collection))->toBeTrue();
        $drawer = "/pages/view/share.php?ref=$candidate";
        $routes = [
            "/pages/resource_share.php?ref=$candidate" => $headers,
            "/pages/collection_share.php?ref=$collection" => $headers,
            $drawer => [...$headers, 'X-Modal-Request: 1'],
        ];
        foreach ($routes as $url => $request_headers) {
            $page = $server->request($url, headers: $request_headers);
            expect($page['status'])->toBe(200);
            $doc = new DOMDocument();
            $doc->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $links = (new DOMXPath($doc))->query(
                '//a[contains(@href,"generateurl=")] | //button[@type="submit" and @name="generateurl"]'
            );
            expect($links->length > 0)->toBe($offers_external, $url);
            if ($url === $drawer) {
                expect($doc->getElementById('share-external-tab') !== null)->toBe($offers_external);
            }
        }
    }
    setup_user(get_user($user));

    resource_log($downloads[0], LOG_CODE_DOWNLOADED, 0, 'Within quota');
    resource_log($downloads[1], LOG_CODE_DOWNLOADED, 0, 'Within quota');
    expect(get_user_downloads($user, 10))->toBe(2)
        ->and(resource_download_allowed($candidate, '', 1, -1))->toBeTrue();

    resource_log($downloads[2], LOG_CODE_DOWNLOADED, 0, 'Quota reached');
    expect(get_user_downloads($user, 10))->toBe(3)
        ->and(resource_download_allowed($candidate, '', 1, -1))->toBeFalse();

    ps_query(
        'UPDATE resource_log SET date = DATE_SUB(NOW(), INTERVAL 11 DAY) WHERE user = ? AND type = ?',
        ['i', $user, 's', LOG_CODE_DOWNLOADED]
    );
    expect(get_user_downloads($user, 10))->toBe(0)
        ->and(resource_download_allowed($candidate, '', 1, -1))->toBeTrue();
});

it('serves the original bytes and the stored Screen and Preview sizes through the download route', function () use (
    &$fixtures,
): void {
    /** @var ResourceSpaceBootTestCase $this */
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('ImageMagick is required to create download previews.');
    }
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    $image = imagecreatetruecolor(1600, 800);
    expect($image)->toBeInstanceOf(GdImage::class);
    expect(imagejpeg($image, $original))->toBeTrue();
    $original_hash = hash_file('sha256', $original);
    expect(put_resource_data($ref, ['no_file' => 0]))->toBeTrue()
        ->and(create_previews(
            $ref,
            extension: 'jpg',
            ingested: true,
            checksum_required: false,
            onlysizes: ['col', 'thm', 'pre', 'scr']
        ))->toBeTrue()
        ->and((int) get_resource_data($ref, false)['has_image'])->not->toBe(RESOURCE_PREVIEWS_NONE);

    $user = $fixtures->user('download_browser_' . generateRandomTestID(12), 3);
    $session = generateSecureKey(32);
    ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
        's', $session, 'i', $user,
    ]);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'terms_download' => false,
        'save_as' => false, 'download_usage' => false,
    ]);
    $headers = $server->sessionHeaders($session);
    $dimensions = [];
    foreach (['', 'scr', 'pre'] as $size) {
        $download = '/pages/download.php?' . http_build_query(['ref' => $ref, 'ext' => 'jpg', 'size' => $size]);
        $response = $server->request($download, headers: $headers);
        expect($response['status'])->toBe(200);
        expect($response['headers']['content-disposition'])->toContain('attachment', '.jpg');
        $actual = getimagesizefromstring($response['body']);
        expect($actual)->toBeArray();
        expect($actual[2])->toBe(IMAGETYPE_JPEG);
        $dimensions[$size] = $actual[0];
        $file = $size === '' ? $original : get_resource_path($ref, true, $size, false, 'jpg');
        expect($response['body'])->toBe(file_get_contents($file));
        if ($size === '') {
            expect([$actual[0], $actual[1]])->toBe([1600, 800])
                ->and(hash('sha256', $response['body']))->toBe($original_hash);
        } else {
            expect(abs($actual[0] / $actual[1] - 2))->toBeLessThan(0.02);
        }
    }

    $suffix = generateRandomTestID(8);
    $limited_group = $fixtures->group('Limited sizes ' . $suffix, 's,g,f*,T1_,T1_scr,T1_pre,T1_thm,T1_col');
    $limited = $server->signInFixtureUser($fixtures->user('limitedsizes' . $suffix, $limited_group));
    foreach ([[$headers, true], [$limited, false]] as [$identity, $available]) {
        $landing = $server->request('/pages/view.php?ref=' . $ref, headers: $identity);
        expect($landing['status'])->toBe(302)
            ->and($landing['headers']['location'])->toContain('open_resource=' . $ref);
        $modal = [...$identity, 'X-Modal-Request: 1'];
        $view = $server->request('/pages/view.php?ref=' . $ref, headers: $modal);
        expect($view['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($view['body'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->query('//div[@class="preview-image-container"]/img')->length > 0)->toBe($available)
            ->and($xpath->query('//div[@class="preview-image-container"]/img[@data-preview-placeholder]')->length > 0)
            ->toBe($available);
        $files = $server->request('/pages/view/files.php?ref=' . $ref, headers: $modal);
        expect($files['status'])->toBe(200);
        $document->loadHTML($files['body'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        expect($document->getElementById('resource-download-original') !== null)->toBe($available);
    }
    foreach (['', 'pre', 'scr'] as $size) {
        $denied = $server->request('/pages/download.php?' . http_build_query([
            'ref' => $ref, 'ext' => 'jpg', 'size' => $size,
        ]), headers: $limited);
        expect($denied['headers'])->not->toHaveKey('content-disposition')
            ->and($denied['body'])->toContain($GLOBALS['lang']['error-permissiondenied']);
    }

    expect($dimensions['scr'])->toBeLessThan($dimensions[''])
        ->and($dimensions['pre'])->toBeLessThan($dimensions['scr'])
        ->and(hash_file('sha256', $original))->toBe($original_hash);
});

it('recreates a configured custom image size and honours its restricted download setting', function () use (&$fixtures): void {
    /** @var ResourceSpaceBootTestCase $this */
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Custom image sizes require ImageMagick.');
    }
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $suffix = generateRandomTestID(12);
    $admin = $fixtures->user('sizeadmin' . $suffix, 3);
    $group = $fixtures->group('Size readers ' . $suffix, 's,g,f*');
    $reader = $fixtures->user('sizereader' . $suffix, $group);
    $sessions = [$admin => generateSecureKey(32), $reader => generateSecureKey(32)];
    foreach ($sessions as $user => $session) {
        ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', ['s', $session, 'i', $user]);
    }
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    expect(put_resource_data($resource, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
    $original = get_resource_path($resource, true, '', true, 'jpg');
    $image = imagecreatetruecolor(800, 400);
    expect($image)->toBeInstanceOf(GdImage::class);
    expect(imagejpeg($image, $original))->toBeTrue();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'terms_download' => false,
        'restricted_full_download' => false, 'open_access_for_contributor' => false,
    ]);
    $admin_headers = $server->sessionHeaders($sessions[$admin]);
    $reader_headers = $server->sessionHeaders($sessions[$reader]);
    $size = 'qzx';
    expect(ps_value('SELECT ref AS value FROM preview_size WHERE id = ?', ['s', $size], 0))->toBe(0);
    $edit = '/pages/admin/admin_size_management_edit.php';
    $created = $server->request($edit, [
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($sessions[$admin], 'admin_size_management_edit'),
        'newsizeid' => $size,
    ], $admin_headers);
    expect($created['status'])->toBe(302);
    $size_ref = ps_value('SELECT ref AS value FROM preview_size WHERE id = ?', ['s', $size], 0);
    expect($size_ref)->toBeGreaterThan(0);
    $fixtures->onCleanup(static function () use ($size_ref): void {
        ps_query('DELETE FROM preview_size WHERE ref = ?', ['i', $size_ref]);
        clear_query_cache('schema');
    });
    $edit .= '?ref=' . $size_ref;
    $form = $server->request($edit, headers: $admin_headers);
    expect($form['status'])->toBe(200);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="mainform"]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $name = 'Catalogue delivery ' . $suffix;
    $download = '/pages/download.php?' . http_build_query(['ref' => $resource, 'ext' => 'jpg', 'size' => $size]);
    $view_sizes = static function () use ($server, $resource, $admin_headers): array {
        $page = $server->request(
            "/pages/view/files.php?ref=$resource",
            headers: [...$admin_headers, 'X-Modal-Request: 1']
        );
        expect($page['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $labels = (new DOMXPath($document))->query(
            '//div[@class="resource-content-row"][.//a[starts-with(@id, "resource-download-")]]//h3'
        );
        return array_map(
            static fn (DOMElement $label): string => trim($label->textContent),
            iterator_to_array($labels)
        );
    };
    $preview = get_resource_path($resource, true, $size, false, 'jpg');
    $fixtures->onCleanup(static function () use ($preview): void {
        if (is_file($preview)) {
            unlink($preview);
        }
    });
    foreach ([[240, 120, false], [320, 160, true]] as [$width, $height, $restricted]) {
        $options = $fields + ['name' => $name, 'width' => $width, 'height' => $height, 'allowpreview' => '1'];
        if ($restricted) {
            $options['allowrestricted'] = '1';
        }
        expect($server->request($edit, $options, $admin_headers)['status'])->toBe(302);
        clear_query_cache('schema');
        create_previews(
            $resource,
            extension: 'jpg',
            ingested: true,
            checksum_required: false,
            onlysizes: [...$GLOBALS['minimal_previews_sizes'], $size]
        );
        expect((int) get_resource_data($resource, false)['has_image'])->not->toBe(RESOURCE_PREVIEWS_NONE);
        expect($preview)->toBeFile();
        expect(array_slice(getimagesize($preview), 0, 2))->toBe([$width, $height]);
        $available = array_column(get_image_sizes($resource), 'name', 'id');
        expect($available[$size] ?? null)->toBe($name);
        expect($view_sizes())->toContain($name);
        $received = $server->request($download, headers: $reader_headers);
        if ($restricted) {
            expect($received['headers']['content-disposition'])->toContain('attachment');
            expect($received['body'])->toBe(file_get_contents($preview));
        } else {
            expect($received['headers'])->not->toHaveKey('content-disposition');
        }
    }
    expect($server->request($edit, $fields + ['deleteme' => '1'], $admin_headers)['status'])->toBe(302);
    clear_query_cache('schema');
    expect(array_column(get_image_sizes($resource), 'id'))->not->toContain($size);
    expect($view_sizes())->not->toContain($name);
});

it('uses terms and usage in the View download link according to signed overrides', function (
    string $scope,
    bool $terms,
    bool $usage,
    string $expected,
) use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Download route ' . $id, 's,g,f*,v');
    $user = $fixtures->user('download_route_' . $id, $group);
    $session = generateSecureKey(32);
    ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
        's', $session, 'i', $user,
    ]);
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue();

    $code = '$terms_download = ' . var_export($terms, true) . ';' . "\n"
        . '$download_usage = ' . var_export($usage, true) . ';';
    $signed = '//SIG' . sign_code($code) . "\n" . $code;
    if ($scope === 'group') {
        expect(save_usergroup($group, ['config_options' => $signed]))->toBeTrue();
    } elseif ($scope === 'resource type') {
        $prior = ps_value('SELECT config_options AS value FROM resource_type WHERE ref = ?', ['i', 1], '');
        $fixtures->onCleanup(static fn () => save_resource_type(1, ['config_options' => $prior]));
        expect(save_resource_type(1, ['config_options' => $signed]))->toBeTrue();
    }

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url,
        'session_autologout' => false,
        'execution_lockout' => false,
        'terms_download' => $scope !== 'system',
        'exiftool_write' => false, 'save_as' => false, 'usage_comment_blank' => false,
        'download_usage' => $scope === 'system' ? $usage : $scope === 'resource type',
    ]);
    if ($scope !== 'resource type') {
        $stored = null;
        $was_set = get_config_option([], 'terms_download', $stored);
        $fixtures->onCleanup(static fn () => $was_set
            ? set_config_option(null, 'terms_download', $stored)
            : delete_config_option([], 'terms_download'));
        $admin = $fixtures->user('downloadadmin' . $id, 3);
        $admin_headers = $server->signInFixtureUser($admin);
        $section = '/pages/admin/admin_system_config.php?section=SystemConfigUserAccountsSection';
        $admin_form = $server->request($section, headers: $admin_headers);
        $fields = LocalTestServer::hiddenFields($admin_form['body'], '//form[@id="SearchSystemPages"]');
        $enabled = $scope === 'system';
        $save = $server->request($section, $fields + [
            'ajax' => 'true', 'autosave' => 'true', 'autosave_option_name' => 'terms_download',
            'autosave_option_value' => $enabled ? '1' : '0',
        ], $admin_headers);
        expect(json_decode($save['body'], true, flags: JSON_THROW_ON_ERROR)['success'])->toBeTrue();
        $document = new DOMDocument();
        $reopened = $server->request($section, headers: $admin_headers);
        $document->loadHTML($reopened['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $setting = (new DOMXPath($document))->query('//input[@id="terms_download"]')->item(0);
        expect($setting)->toBeInstanceOf(DOMElement::class)->and($setting->hasAttribute('checked'))->toBe($enabled);
    }

    $headers = $server->sessionHeaders($session);
    $view = $server->request("/pages/view/files.php?ref=$ref", headers: [...$headers, 'X-Modal-Request: 1']);
    expect($view['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $link = $document->getElementById('resource-download-original');
    expect($link)->toBeInstanceOf(DOMElement::class);
    $url = $link->getAttribute('href');
    if (!$terms && !$usage) {
        expect(preg_match("~directDownload\('([^']+)'~", $link->getAttribute('onclick'), $match))->toBe(1);
        $url = $match[1];
    }
    expect(parse_url($url, PHP_URL_PATH))->toBe('/pages/' . $expected);
    $path_from = static function (string $url) use ($server): string {
        expect($url)->toStartWith($server->url . '/');
        return substr($url, strlen($server->url));
    };
    if ($terms) {
        $form = $server->request($path_from($url), headers: $headers);
        expect($form['status'])->toBe(200)->and($form['body'])->toContain('id="iaccept"');
        $inputs = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action, "pages/terms.php")]');
        $unchecked = $server->request('/pages/terms.php', $inputs + ['save' => 'yes'], $headers);
        expect($unchecked['status'])->toBe(200)->and($unchecked['body'])->toContain('id="iaccept"')
            ->and((int) ps_value('SELECT accepted_terms AS value FROM user WHERE ref = ?', ['i', $user], 0))->toBe(0);
        $accepted = $server->request('/pages/terms.php', $inputs + ['save' => 'yes', 'iaccept' => 'on'], $headers);
        expect($accepted['status'])->toBe(302)
            ->and((int) ps_value('SELECT accepted_terms AS value FROM user WHERE ref = ?', ['i', $user], 0))->toBe(1);
        $url = $accepted['headers']['location'];
    }
    $comment = 'Catalogue reproduction ' . $id;
    if ($usage) {
        expect(parse_url($url, PHP_URL_PATH))->toBe('/pages/download_usage.php');
        $form = $server->request($path_from($url), headers: $headers);
        expect($form['status'])->toBe(200)->and($form['body'])->toContain('name="usage"');
        $inputs = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action, "pages/download_usage.php")]');
        $incomplete = $server->request('/pages/download_usage.php', $inputs, $headers);
        expect($incomplete['status'])->toBe(200)
            ->and($incomplete['body'])->toContain($GLOBALS['lang']['usageincorrect']);
        $submitted = $server->request('/pages/download_usage.php', $inputs + [
            'usage' => '1', 'usagecomment' => $comment,
        ], $headers);
        expect($submitted['status'])->toBe(302);
        $url = $submitted['headers']['location'];
    }

    expect(parse_url($url, PHP_URL_PATH))->toBe('/pages/download_progress.php');
    $progress = $server->request($path_from($url), headers: $headers);
    expect($progress['status'])->toBe(200)
        ->and(preg_match('~document\.location\s*=\s*("[^"]+")~', $progress['body'], $match))->toBe(1);
    $download_url = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    expect(parse_url($download_url, PHP_URL_PATH))->toBe('/pages/download.php');
    $file = $server->request($path_from($download_url), headers: $headers);
    expect($file['status'])->toBe(200)
        ->and($file['headers']['content-disposition'] ?? '')->toContain('attachment')
        ->and(hash('sha256', $file['body']))->toBe(hash_file('sha256', testFixture('Images/image_1.jpg')));
    if ($usage) {
        expect(ps_value(
            'SELECT usageoption AS value FROM resource_log WHERE resource = ? AND type = ? AND notes = ?',
            ['i', $ref, 's', LOG_CODE_DOWNLOADED, 's', $comment],
            null
        ))->toBe(1);
    }
})->with([
    'system terms' => ['system', true, false, 'terms.php'],
    'group enables terms' => ['group', true, false, 'terms.php'],
    'resource type keeps both enabled' => ['resource type', true, true, 'terms.php'],
    'resource type keeps only terms' => ['resource type', true, false, 'terms.php'],
    'resource type keeps only usage' => ['resource type', false, true, 'download_usage.php'],
    'resource type disables both' => ['resource type', false, false, 'download_progress.php'],
]);

it('serves restricted originals and opens confidential records only to the group with full access', function () use (
    &$fixtures,
): void {
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'terms_download' => false,
        'restricted_full_download' => false, 'open_access_for_contributor' => false,
    ]);
    $id = generateRandomTestID(12);
    $ordinary_group = $fixtures->group('Readers ' . $id, 's,g,q,f*');
    $elevated_group = $fixtures->group('Full access ' . $id, 's,g,q,f*,v');
    $reader = $server->signInFixtureUser($fixtures->user('normal' . $id, $ordinary_group));
    $elevated = $server->signInFixtureUser($fixtures->user('full' . $id, $elevated_group));
    $restricted = $fixtures->resource(2, 0, file_extension: 'txt');
    $confidential = $fixtures->resource(2, 0);
    $marker = 'Confidential index ' . $id;
    $errors = [];
    expect(update_field($confidential, $GLOBALS['view_title_field'], $marker, $errors))->toBeTrue()
        ->and(put_resource_data($restricted, ['access' => RESOURCE_ACCESS_RESTRICTED, 'no_file' => 0]))->toBeTrue()
        ->and(put_resource_data($confidential, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $bytes = 'Restricted original ' . $id;
    expect(file_put_contents(get_resource_path($restricted, true, '', true, 'txt'), $bytes))->toBe(strlen($bytes));
    $download = '/pages/download.php?ref=' . $restricted . '&ext=txt';
    $view = '/pages/view.php?ref=' . $confidential;
    $denied = $server->request($view, headers: [...$reader, 'X-Modal-Request: 1']);
    $allowed = $server->request($view, headers: [...$elevated, 'X-Modal-Request: 1']);
    expect($server->request($download, headers: $reader)['body'])->not->toBe($bytes)
        ->and($denied['status'])->toBe(403)
        ->and($denied['body'])->not->toContain($marker)
        ->and($server->request($download, headers: $elevated)['body'])->toBe($bytes)
        ->and($allowed['status'])->toBe(200)
        ->and($allowed['body'])->toContain($marker);
});

it('withholds raw video frames when search previews require watermarks', function () use (&$fixtures): void {
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $ref = $fixtures->resource(3, 0, file_extension: 'mp4');
    $frame = str_replace('snapshot', 'snapshot_1', get_resource_path($ref, true, 'snapshot', true));
    expect(copy(testFixture('Images/image_1.jpg'), $frame))->toBeTrue();
    $settings = [
        'watermark' => 'gfx/watermark.png', 'watermark_open' => true, 'watermark_open_search' => true,
        'ffmpeg_snapshot_frames' => 2, 'terms_download' => false,
    ];
    $server->configure($settings + ['baseurl' => $server->url, 'hide_real_filepath' => true]);
    foreach ($settings as $name => $value) {
        $GLOBALS[$name] = $value;
    }
    foreach (['s,g,f*', 's,g,f*,w'] as $permissions) {
        $group = $fixtures->group('Frames ' . generateRandomTestID(10), $permissions);
        $user = $fixtures->user('frames' . generateRandomTestID(10), $group);
        $headers = $server->signInFixtureUser($user);
        setup_user(get_user($user));
        $marked = checkperm('w');
        foreach ([false, true] as $guarded) {
            $GLOBALS['hide_real_filepath'] = $guarded;
            expect(get_video_snapshots($ref, false, true))->toBe($marked ? 0 : 1)
                ->and(get_video_snapshots($ref))->toHaveCount($marked ? 0 : 1)
                ->and(get_video_snapshots($ref, true))->toBe([1 => $frame]);
        }
        $url = "/pages/download.php?ref={$ref}&size=snapshot&ext=jpg&snapshot_frame=1&noattach=true";
        $response = $server->request($url, headers: $headers);
        expect($response['body'] === file_get_contents($frame))->toBe(!$marked);
    }
});
