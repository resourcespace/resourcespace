<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('records and removes a resource usage using a configured medium', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $plugin = 'resource_usage';
        $fixtures->plugin($plugin);
        $id = generateRandomTestID(10);
        $resource = $fixtures->resource(1, 0);
        $admin = $fixtures->user('usage_admin_' . $id, 3);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'download_summary' => true]);
        $headers = $server->signInFixtureUser($admin);
        $panel_headers = [...$headers, 'X-Modal-Request: 1', 'X-Resource-Content: 1'];
        $medium = 'Exhibition projection ' . $id;
        $description = 'Artwork used in a temporary exhibition ' . $id;
        $location = 'Museum entrance';
        $config = get_plugin_config($plugin) ?? [];
        $config['resource_usage_mediums'] = ['Press', $medium];
        expect(set_plugin_config($plugin, $config))->toBeTrue();

        $usage = static function () use ($server, $panel_headers, $resource): string {
            $response = $server->request('/pages/view/rights.php?ref=' . $resource, headers: $panel_headers);
            expect($response['status'])->toBe(200)
                ->and(substr_count($response['body'], 'id="resource-rights-' . $resource . '-usage"'))->toBe(1);
            return $response['body'];
        };
        $edit = '/plugins/resource_usage/pages/edit.php';
        expect($usage())->toContain('data-resource-rights-create="usage"');
        // Standalone links and the original three date fields remain supported.
        $form = $server->request($edit . '?resource=' . $resource, headers: $headers);
        expect($form['status'])->toBe(200)
            ->and($form['body'])->toContain('name="usage_medium[]" value="' . $medium . '"');
        $hidden = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action, "' . $edit . '")]');
        expect($hidden)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $fixtures->onCleanup(static fn () => ps_query(
            'DELETE FROM resource_usage WHERE resource = ?',
            ['i', $resource]
        ));

        $created = $server->request($edit, $hidden + [
            'usage_medium' => [$medium], 'description' => $description, 'usage_location' => $location,
            'usage_date_year' => '2024', 'usage_date_month' => '04', 'usage_date_day' => '19',
        ], $headers);
        expect($created['status'])->toBe(302);
        $stored = ps_query('SELECT * FROM resource_usage WHERE resource = ?', ['i', $resource]);
        expect($stored)->toHaveCount(1)->and($stored[0])->toMatchArray([
            'usage_medium' => $medium, 'description' => $description, 'usage_location' => $location,
            'usage_date' => '2024-04-19',
        ]);
        $analytics = $server->request('/pages/view/analytics.php?ref=' . $resource, headers: $panel_headers);
        expect($analytics['status'])->toBe(200)
            ->and($analytics['body'])->not->toContain('resource-usage-records', $edit, $medium, $description);

        $group = $fixtures->group('Usage readers ' . $id, 's,g,f*,z0');
        $reader = $fixtures->user('usage_reader_' . $id, $group);
        $reader_headers = $server->signInFixtureUser($reader);
        $other = $fixtures->resource(1, 1);
        $path = $edit . '?ref=' . $stored[0]['ref'] . '&resource=' . $other;
        $denied = $server->request($path, headers: $reader_headers);
        expect($denied['status'])->toBe(403)
            ->and($denied['body'])->not->toContain($description, $location)
            ->and($server->request($edit . '?resource=' . $resource, headers: $reader_headers)['status'])->toBe(403);
        $allowed = $server->request($edit . '?ref=' . $stored[0]['ref'], headers: $headers);
        expect($allowed['status'])->toBe(200)->and($allowed['body'])->toContain($description);

        $plain = '<b>Press & "archive"</b>';
        ps_query(
            'UPDATE resource_usage SET usage_location = ?, usage_medium = ?, description = ? WHERE ref = ?',
            ['s', $plain, 's', $plain, 's', $plain, 'i', $stored[0]['ref']]
        );
        $rendered = $server->request($edit . '?ref=' . $stored[0]['ref'], headers: $headers);
        expect($rendered['status'])->toBe(200);
        foreach ([$usage(), $rendered['body']] as $html) {
            expect($html)->not->toContain($plain)
                ->and(substr_count($html, escape($plain)))->toBeGreaterThanOrEqual(3);
        }
        ps_query(
            'UPDATE resource_usage SET usage_location = ?, usage_medium = ?, description = ? WHERE ref = ?',
            ['s', $location, 's', $medium, 's', $description, 'i', $stored[0]['ref']]
        );
        $delete = '/plugins/resource_usage/pages/delete.php';
        $delete_link = $delete . '?ref=' . $stored[0]['ref'] . '&resource=' . $resource;
        expect($usage())->toContain($description, $medium, $location, $delete);
        $form = $server->request($delete_link, headers: $headers);
        $hidden = LocalTestServer::hiddenFields($form['body'], '//form[contains(@action, "' . $delete . '")]');
        expect($hidden)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        expect($server->request($delete, $hidden, $headers)['status'])->toBe(302);
        expect(ps_query('SELECT ref FROM resource_usage WHERE resource = ?', ['i', $resource]))->toBeEmpty();
        expect($usage())->not->toContain($description);
    } finally {
        $fixtures->cleanUp();
    }
});

$rights = null;
it('manages usage in Rights with separate download and edit permissions', function () use (&$rights): void {
    $rights = new IntegrationFixtures();
    $rights->plugin('resource_usage');
    $id = generateRandomTestID(16);
    $resource = $rights->resource(1, 0);
    $other = $rights->resource(1, 0);
    $group = $rights->group('Usage contributors ' . $id, 's,g,f*');
    $author = $rights->user('usageauthor' . $id, $group);
    $editors = $rights->group('Usage editors ' . $id, 's,g,f*,e0');
    $editor = $rights->user('usageeditor' . $id, $editors);
    $server = new LocalTestServer();
    $rights->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'CSRF_enabled' => true]);
    $panel = ['X-Modal-Request: 1', 'X-Resource-Content: 1'];
    $create_headers = [...$server->signInFixtureUser($author), ...$panel];
    $edit_headers = [...$server->signInFixtureUser($editor), ...$panel];
    $list = "/pages/view/rights.php?ref=$resource&rights_panel=usage&search=Rights+%26+return";
    $edit = '/plugins/resource_usage/pages/edit.php';
    $delete = '/plugins/resource_usage/pages/delete.php';
    $records = static fn (): array => ps_query(
        'SELECT * FROM resource_usage WHERE resource IN (?, ?) ORDER BY ref',
        ['i', $resource, 'i', $other]
    );
    $rights->onCleanup(static fn () => ps_query(
        'DELETE FROM resource_usage WHERE resource IN (?, ?)',
        ['i', $resource, 'i', $other]
    ));

    $xpath = static function (array $page): DOMXPath {
        expect($page['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($document);
    };
    $form = static function (array $page, string $action) use ($resource): array {
        expect($page['status'])->toBe(200);
        $selector = '//form[@data-resource-content-form and contains(@action, "' . $action . '")]';
        $hidden = LocalTestServer::hiddenFields($page['body'], $selector);
        expect($hidden)->toHaveKey('resource', (string) $resource)
            ->and($hidden[$GLOBALS['CSRF_token_identifier']] ?? '')->not->toBeEmpty();
        return $hidden;
    };
    $check_return = static function (array $response) use ($resource): void {
        expect($response['status'])->toBe(302);
        $url = parse_url($response['headers']['location']);
        parse_str($url['query'] ?? '', $params);
        expect($url['path'])->toBe('/pages/view/rights.php')
            ->and($params)->toMatchArray([
                'ref' => (string) $resource, 'rights_panel' => 'usage', 'search' => 'Rights & return',
            ]);
    };
    $check_post = static function (string $path, array $fields, array $headers) use ($server, $records): void {
        $before = $records();
        $csrf = $GLOBALS['CSRF_token_identifier'];
        unset($fields[$csrf]);
        $get = $server->request($path . '?' . http_build_query($fields), headers: $headers);
        expect($get['status'])->toBe(405);
        foreach ([$fields, [$csrf => 'invalid'] + $fields] as $post) {
            expect($server->request($path, $post, $headers)['status'])->toBe(400);
        }
        expect($records())->toBe($before);
    };

    $medium = 'Exhibition ' . $id;
    expect(set_plugin_config('resource_usage', ['resource_usage_mediums' => ['Print', $medium]]))->toBeTrue();
    $empty = $xpath($server->request($list, headers: $create_headers));
    $link = $empty->evaluate('string(//a[@data-resource-rights-create="usage"]/@href)');
    expect(parse_url($link, PHP_URL_PATH))->toBe($edit);
    parse_str(parse_url($link, PHP_URL_QUERY), $params);
    expect($params)->toMatchArray([
        'resource' => (string) $resource, 'ref' => 'new', 'rights_panel' => 'usage', 'rights_create' => '1',
    ]);
    $create = $server->request($link, headers: $create_headers);
    $fields = $form($create, $edit) + [
        'usage_location' => '<em>Exhibition</em> ' . $id, 'description' => 'Catalogue',
        'usage_medium' => [$medium], 'usage_date' => '2024-02-29',
    ];
    $check_post($edit, $fields, $create_headers);
    $invalid_fields = [
        ['usage_date' => '2023-02-29'],
        ['usage_medium' => ['Unknown']],
        ['usage_medium' => [$medium, ['Print']]],
    ];
    foreach ($invalid_fields as $bad) {
        expect($server->request($edit, $bad + $fields, $create_headers)['status'])->toBe(400);
    }
    $server->configure(['system_read_only' => true]);
    expect($server->request($edit, $fields, $create_headers)['status'])->toBe(403);
    $server->configure(['system_read_only' => false]);
    expect(save_usergroup($group, ['permissions' => 's,g,f*,X1_']))->toBeTrue()
        ->and($server->request($edit, $fields, $create_headers)['status'])->toBe(403)
        ->and($records())->toBeEmpty();
    expect(save_usergroup($group, ['permissions' => 's,g,f*']))->toBeTrue();
    $check_return($server->request($edit, $fields, $create_headers));
    $stored = $records();
    expect($stored)->toHaveCount(1)->and($stored[0])->toMatchArray([
        'usage_location' => $fields['usage_location'], 'usage_date' => '2024-02-29', 'usage_medium' => $medium,
    ]);
    $ref = (int) $stored[0]['ref'];
    $reader = $server->request($list, headers: $create_headers);
    expect($reader['body'])->toContain(escape($fields['usage_location']), $medium)
        ->not->toContain($fields['usage_location'], $delete);
    $link = "$edit?resource=$resource&ref=$ref";
    expect($server->request($link, headers: $create_headers)['status'])->toBe(403);

    // A configured medium can be retired while the original record still uses it.
    expect(set_plugin_config('resource_usage', ['resource_usage_mediums' => ['Print']]))->toBeTrue();
    $table = $xpath($server->request($list, headers: $edit_headers));
    $action = static fn (string $path): string =>
        $table->evaluate('string(//a[contains(@href, "' . $path . '") and not(@data-resource-rights-create)]/@href)');
    $editing = $server->request($action($edit), headers: $edit_headers);
    $update = $form($editing, $edit) + [
        'usage_location' => 'Gallery', 'description' => 'Reprint',
        'usage_medium' => [$medium, 'Print'], 'usage_date' => '2024-03-01',
    ];
    expect($xpath($editing)->evaluate('string(//input[@name="usage_medium[]" and @checked]/@value)'))->toBe($medium);
    $remove = $form($server->request($action($delete), headers: $edit_headers), $delete);
    foreach ([$edit => $update, $delete => $remove] as $path => $post) {
        expect($post)->toHaveKey('ref', (string) $ref);
        $check_post($path, $post, $edit_headers);
        expect($server->request($path, ['resource' => $other] + $post, $edit_headers)['status'])->toBe(403);
    }
    expect(save_usergroup($editors, ['permissions' => 's,g,f*']))->toBeTrue();
    foreach ([$edit => $update, $delete => $remove] as $path => $post) {
        expect($server->request($path, $post, $edit_headers)['status'])->toBe(403);
    }
    expect(save_usergroup($editors, ['permissions' => 's,g,f*,e0']))->toBeTrue();
    expect(update_resource_lock($resource, 1))->toBeTrue()
        ->and($server->request($edit, $update, $edit_headers)['status'])->toBe(403)
        ->and($server->request($delete, $remove, $edit_headers)['status'])->toBe(403)
        ->and(update_resource_lock($resource, 0))->toBeTrue();
    $key = generate_resource_access_key($resource, (int) $GLOBALS['userref'], RESOURCE_ACCESS_FULL, '', '');
    expect($key)->not->toBeEmpty();
    $rights->onCleanup(static fn () => delete_resource_access_key($resource, $key));
    $shared = $server->request($list . '&k=' . $key, headers: [...$server->sessionHeaders(''), ...$panel]);
    expect($shared['status'])->toBe(403)
        ->and($shared['body'])->not->toContain($medium, 'data-resource-rights-create="usage"')
        ->and($server->request($edit, ['k' => $key] + $update, $edit_headers)['status'])->toBe(403)
        ->and($records())->toBe($stored);

    $check_return($server->request($edit, $update, $edit_headers));
    $saved = $records();
    expect($saved)->toHaveCount(1)->and($saved[0])->toMatchArray([
        'usage_location' => 'Gallery', 'description' => 'Reprint', 'usage_date' => '2024-03-01',
    ])->and(explode(', ', $saved[0]['usage_medium']))->toEqualCanonicalizing([$medium, 'Print']);
    $check_return($server->request($delete, $remove, $edit_headers));
    expect($records())->toBeEmpty();
    deactivate_plugin('resource_usage');
    $disabled = $server->request($list, headers: $create_headers);
    // Authentication redirects disabled plugin URLs to the site root before dispatch.
    $denied = $server->request($edit, $fields, $create_headers);
    expect($disabled['body'])->not->toContain('data-resource-rights-create="usage"')
        ->and($denied['status'])->toBe(302)
        ->and(rtrim($denied['headers']['location'], '/'))->toBe(rtrim($server->url, '/'))
        ->and($records())->toBeEmpty();
})->after(function () use (&$rights): void {
    $rights?->cleanUp();
});
