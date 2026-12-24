<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('offers only available and permitted sizes in the resource header', function () use (&$cleanup): void {
    $fixtures = new IntegrationFixtures(['userpermissions', 'download_access_cache', 'resource_access_cache']);
    $cleanup = $fixtures->cleanUp(...);
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $id = generateRandomTestID(16);
    $reader = $fixtures->user('downloads' . $id, $fixtures->group('Downloads ' . $id, 's,g,f*,q'));
    setup_user(get_user($reader));
    $resource = get_resource_data($ref, false);
    $header = static function (array $tabs = ['info', 'files']) use ($resource): string {
        $GLOBALS['download_access_cache'] = [];
        return cast_echo_to_string('render_resource_header', [$resource, [], $tabs]);
    };
    expect($header())->not->toContain('data-resource-download');

    // Leave the medium size missing, even though the reader may download it.
    foreach (['' => 192, 'hpr' => 144, 'scr' => 48] as $size => $width) {
        $path = get_resource_path($ref, true, $size, true, 'jpg');
        expect(imagejpeg(imagecreatetruecolor($width, 24), $path))->toBeTrue();
    }
    expect($header(['info']))->not->toContain('data-resource-download');
    expect($header())->toContain('aria-label="Download original"', 'data-download-size=""')
        ->not->toContain('data-download-size="lpr"');

    $GLOBALS['userpermissions'][] = 'X1_';
    expect($header())->toContain('aria-label="Download large"', 'data-download-size="hpr"', 'data-download-size="scr"')
        ->not->toContain('data-download-size=""');
    $GLOBALS['userpermissions'][] = 'X1_hpr';
    expect($header())->toContain('aria-label="Download small"', 'data-download-size="scr"')
        ->not->toContain('data-download-size="hpr"');
    $GLOBALS['userpermissions'][] = 'X1_scr';
    expect(checkperm('q'))->toBeTrue()
        ->and($header())->not->toContain('data-resource-download');
});

it('checks the usage form against the download destination on every request', function () use (&$cleanup): void {
    $fixtures = new IntegrationFixtures();
    $cleanup = $fixtures->cleanUp(...);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'download_usage' => true, 'terms_download' => false]);
    $id = generateRandomTestID(16);
    $group = $fixtures->group('Usage ' . $id, 's,g,f*,X1_scr');
    $headers = $server->signInFixtureUser($fixtures->user('usage' . $id, $group));
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $page = '/pages/download_usage.php';
    $destination = generateURL('/pages/download_progress.php', ['ref' => $ref, 'size' => 'scr']);
    $link = generateURL($page, ['ref' => $ref, 'url' => $destination]);
    $panel = [...$headers, 'X-Resource-Content: 1'];

    // The accessible original must not stand in for the denied Small download.
    expect($server->request($page . "?ref=$ref", headers: $headers)['status'])->toBe(200);
    foreach ([$page . "?ref=$ref&size=scr", $link] as $path) {
        $denied = $server->request($path, headers: $headers);
        expect($denied['status'])->toBe(403)->and($denied['body'])->not->toContain('id="usage"');
    }

    expect(save_usergroup($group, ['permissions' => 's,g,f*,X1_']))->toBeTrue();
    $alt = add_alternative_file($ref, 'Accessible alternative');
    $alt_link = generateURL($page, [
        'ref' => $ref, 'url' => generateURL('/pages/download_progress.php', ['ref' => $ref, 'alternative' => $alt]),
    ]);
    expect($server->request($alt_link, headers: $panel)['status'])->toBe(200);
    $allowed = $server->request($link, headers: $panel);
    expect($allowed['status'])->toBe(200)->and($allowed['body'])->toContain('id="usage"');
    $fields = LocalTestServer::hiddenFields($allowed['body'], '//form[@data-resource-content-form]');
    expect($fields['url'])->toBe($destination);
    expect(save_usergroup($group, ['permissions' => 's,g,f*,X1_,X1_scr']))->toBeTrue();
    $denied = $server->request($page, $fields + ['usage' => '0', 'usagecomment' => $id], $panel);
    expect($denied['status'])->toBe(403)->and($denied['headers'])->not->toHaveKey('location')
        ->and($denied['body'])->not->toContain('id="usage"');
});

it('limits View to permitted, browser-readable files and enabled preview sizes', function () use (&$cleanup): void {
    $fixtures = new IntegrationFixtures(['download_access_cache', 'resource_access_cache', 'userpermissions']);
    $cleanup = $fixtures->cleanUp(...);
    $id = generateRandomTestID(16);
    $user = $fixtures->user('view' . $id, $fixtures->group('View ' . $id, 's,g,f*,q'));
    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    foreach (['', 'scr', 'lpr'] as $size) {
        expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($ref, true, $size, true, 'jpg')))->toBeTrue();
    }
    $alt = add_alternative_file($ref, 'Document', '', 'document.pdf', 'pdf');
    expect(copy(testFixture('Documents/basic.pdf'), get_resource_path($ref, true, '', true, 'pdf', alternative: $alt)))
        ->toBeTrue();
    setup_user(get_user($user));
    $resource = get_resource_data($ref, false);
    $eyes = static function () use ($resource): array {
        $document = new DOMDocument();
        $document->loadHTML(cast_echo_to_string('render_resource_view_files', [$resource]));
        $links = (new DOMXPath($document))->query('//a[contains(@class, "icon-eye")]');
        $targets = [];
        foreach ($links as $link) {
            $href = $link->getAttribute('href');
            parse_str(parse_url($href, PHP_URL_QUERY) ?? '', $params);
            $targets[] = [basename(parse_url($href, PHP_URL_PATH)), $params['size'], $params['alternative'] ?? ''];
        }
        return $targets;
    };
    // Screen allows preview. Low resolution print does not.
    expect($eyes())->toBe([
        ['preview.php', '', ''],
        ['preview.php', 'scr', ''],
        ['download.php', '', (string) $alt],
    ]);
    $GLOBALS['userpermissions'][] = 'X1_';
    $GLOBALS['userpermissions'][] = 'X1_scr';
    expect($eyes())->toBe([['download.php', '', (string) $alt]]);
});

it('preserves the PDF and usage details through an inline download', function () use (&$cleanup): void {
    $fixtures = new IntegrationFixtures();
    $cleanup = $fixtures->cleanUp(...);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'download_usage' => true, 'terms_download' => false]);
    $id = generateRandomTestID(16);
    $group = $fixtures->group('View PDF ' . $id, 's,g,f*');
    $headers = $server->signInFixtureUser($fixtures->user('pdf' . $id, $group));
    $ref = $fixtures->resource(2, 0, file_extension: 'pdf');
    $path = get_resource_path($ref, true, '', true, 'pdf');
    expect(copy(testFixture('Documents/basic.pdf'), $path))->toBeTrue();
    $view = $server->request("/pages/view/files.php?ref=$ref", headers: [...$headers, 'X-Modal-Request: 1']);
    $document = new DOMDocument();
    $document->loadHTML($view['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $href = (new DOMXPath($document))->evaluate('string(//a[contains(@class,"icon-eye")]/@href)');
    expect($href)->toStartWith($server->url . '/pages/download_usage.php?');
    $usage = substr($href, strlen($server->url));
    $form = $server->request($usage, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action,"download_usage.php")]');
    $post = $server->request('/pages/download_usage.php', $fields + ['usage' => '0', 'usagecomment' => $id], $headers);
    expect($post['status'])->toBe(302);
    $url = $post['headers']['location'];
    parse_str(parse_url($url, PHP_URL_QUERY), $params);
    expect($url)->toStartWith($server->url . '/pages/download.php?')
        ->and($params)->toMatchArray(['usage' => '0', 'usagecomment' => $id, 'noattach' => '1']);
    $download = substr($url, strlen($server->url));
    $file = $server->request($download, headers: $headers);
    expect($file['headers']['content-disposition'])->toStartWith('inline')
        ->and($file['body'])->toBe(file_get_contents($path));
    expect(save_usergroup($group, ['permissions' => 's,g,f*,X2_']))->toBeTrue();
    expect($server->request($usage, headers: $headers)['status'])->toBe(403)
        ->and($server->request($download, headers: $headers)['body'])->not->toContain('%PDF-');
});

it('renders the allowed resource downloads and file hooks', function () use (&$cleanup): void {
    $names = [
        'plugins', 'hook_cache', 'pagename', 'ref', 'resource', 'urlparams', 'access', 'k',
        'internal_share_access', 'edit_access', 'altfiles', 'n', 'alt_access', 'size_info_array',
        'search', 'offset', 'order_by', 'sort', 'archive', 'resource_files_fixture',
        'userpermissions', 'terms_download', 'save_as', 'download_usage', 'download_access_cache',
    ];
    $saved = [];
    foreach ($names as $name) {
        if (array_key_exists($name, $GLOBALS)) {
            $saved[$name] = $GLOBALS[$name];
        }
    }
    $request = [$_GET, $_POST, $_COOKIE];
    $directory = $GLOBALS['storagedir'] . '/plugins/resource_files_fixture';
    $resource = 0;
    $render = static function (array $resource): string {
        ob_start();
        try {
            render_resource_view_files($resource);
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    };
    $cleanup = static function () use (&$resource, &$directory, &$request, &$names, &$saved): void {
        $GLOBALS['plugins'] = [];
        if ($resource > 0) {
            delete_resource($resource);
        }
        if (is_file($directory . '/hooks/view.php')) {
            unlink($directory . '/hooks/view.php');
            rmdir($directory . '/hooks');
            rmdir($directory);
        }
        [$_GET, $_POST, $_COOKIE] = $request;
        foreach ($names as $name) {
            if (array_key_exists($name, $saved)) {
                $GLOBALS[$name] = $saved[$name];
            } else {
                unset($GLOBALS[$name]);
            }
        }
    };

    $_GET = $_POST = $_COOKIE = [];
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0'];
    $GLOBALS['plugins'] = ['resource_files_fixture'];
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['pagename'] = 'files';
    $GLOBALS['resource'] = null;
    $GLOBALS['ref'] = -900;
    $GLOBALS['urlparams'] = ['old' => 'context'];
    $GLOBALS['terms_download'] = $GLOBALS['save_as'] = $GLOBALS['download_usage'] = false;
    $GLOBALS['resource_files_fixture'] = ['calls' => []];
    $resource = create_resource(1, 0);
    ps_query('UPDATE resource SET file_extension = ? WHERE ref = ?', ['s', 'txt', 'i', $resource]);
    file_put_contents(get_resource_path($resource, true, '', true, 'txt'), 'Files hook fixture');
    mkdir($directory . '/hooks', 0700, true);
    copy(testFixture('resource_files/hooks/view.php', 'ResourceView'), $directory . '/hooks/view.php');
    $record = get_resource_data($resource, false);
    $html = $render($record);
    if (
        !str_contains($html, '#fixture-download')
        || array_column($GLOBALS['resource_files_fixture']['calls'], 1) !== [false, true]
        || $GLOBALS['pagename'] !== 'files' || $GLOBALS['resource'] !== null
        || $GLOBALS['ref'] !== -900 || $GLOBALS['urlparams'] !== ['old' => 'context']
    ) {
        throw new RuntimeException('Files renderer lost hook output or leaked legacy context');
    }
    $header = cast_echo_to_string('render_resource_header', [$record, [], ['info', 'files']]);
    expect($header)->toContain('data-download-size=""', 'href="#fixture-download"')
        ->and(array_column($GLOBALS['resource_files_fixture']['calls'], 1))->toBe([false, true, false])
        ->and($GLOBALS['pagename'])->toBe('files')
        ->and($GLOBALS['urlparams'])->toBe(['old' => 'context']);
    $GLOBALS['resource_files_fixture']['throw'] = true;
    $level = ob_get_level();
    try {
        $render($record);
        throw new RuntimeException('Files hook exception was swallowed');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Files hook fixture failure') {
            throw $exception;
        }
    }
    if (
        ob_get_level() !== $level || $GLOBALS['pagename'] !== 'files'
        || $GLOBALS['resource'] !== null || $GLOBALS['ref'] !== -900
        || $GLOBALS['urlparams'] !== ['old' => 'context']
    ) {
        throw new RuntimeException('Failing Files hook leaked output buffers or legacy context');
    }
    $alternative = add_alternative_file($resource, 'Download access fixture');
    $GLOBALS['userpermissions'][] = 'X1_';
    $GLOBALS['download_access_cache'] = [];
    if (resource_download_allowed($resource, '', 1, -1, true)
        || !resource_download_allowed($resource, '', 1, $alternative, true)) {
        throw new RuntimeException('Original-file restriction incorrectly carried over to the alternative');
    }
    $GLOBALS['download_access_cache'] = [];
    if (!resource_download_allowed($resource, '', 1, $alternative, true)
        || resource_download_allowed($resource, '', 1, -1, true)) {
        throw new RuntimeException('Alternative-file permission incorrectly carried over to the original');
    }
});
