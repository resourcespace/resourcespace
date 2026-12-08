<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\ResourceSpaceBootTestCase;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['userpermissions', 'restricted_full_download', 'open_access_for_contributor', 'get_resource_data_cache', 'resource_access_cache', 'download_access_cache']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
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
        foreach (['/pages/resource_share.php?ref=' . $candidate, '/pages/collection_share.php?ref=' . $collection] as $url) {
            $page = $server->request($url, headers: $headers);
            expect($page['status'])->toBe(200);
            $doc = new DOMDocument();
            $doc->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $links = (new DOMXPath($doc))->query(
                '//a[contains(@href,"generateurl=")] | //input[@type="button" and @name="generateurl"]'
            );
            expect($links->length > 0)->toBe($offers_external);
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
        $view = $server->request('/pages/view.php?ref=' . $ref, headers: $identity);
        expect($view['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($view['body'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $download = (new DOMXPath($document))->query(
            '//table[@id="ResourceDownloadOptions"]//a[@id="downloadlink" and contains(@onclick,"&size=&ext=jpg")]'
        );
        expect($document->getElementById('previewimage') !== null)->toBe($available)
            ->and($download->length > 0)->toBe($available, 'Original download action');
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
        $page = $server->request('/pages/view.php?ref=' . $resource, headers: $admin_headers);
        expect($page['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $picker = '//table[@id="ResourceDownloadOptions"]//tr[td[@class="DownloadButton"]/a]'
            . '/td[contains(@class, "Picker")]';
        $labels = (new DOMXPath($document))->query($picker . '/select/option | ' . $picker . '/h2');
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
    $view = $server->request('/pages/view.php?ref=' . $ref, headers: $headers);
    expect($view['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $link = (new DOMXPath($document))->query("//td[contains(@class,'DownloadButton')]/a[@id='downloadlink']")->item(0);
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
        ->and(preg_match("~document\.location='([^']+)'~", $progress['body'], $match))->toBe(1);
    expect(parse_url($match[1], PHP_URL_PATH))->toBe('/pages/download.php');
    $file = $server->request($path_from($match[1]), headers: $headers);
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
    expect($server->request($download, headers: $reader)['body'])->not->toBe($bytes)
        ->and($server->request($view, headers: $reader)['body'])->not->toContain($marker)
        ->and($server->request($download, headers: $elevated)['body'])->toBe($bytes)
        ->and($server->request($view, headers: $elevated)['body'])->toContain($marker);
});
