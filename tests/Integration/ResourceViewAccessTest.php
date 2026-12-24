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

it('renders only accessible resource details and respects individual grants', function () use (&$cleanup): void {
    global $access, $open_access_for_contributor, $sizes_always_allowed, $lang;

    $saved_user = get_user((int) $GLOBALS['userref']);
    expect($saved_user)->toBeArray();
    $saved_access = $access ?? null;
    $saved_contributor_access = $open_access_for_contributor;
    $saved_sizes = $sizes_always_allowed;
    $saved_lang = $lang;
    $display_settings = [];
    foreach (['show_resourceid', 'show_access_field', 'show_contributed_by'] as $setting) {
        $display_settings[$setting] = $GLOBALS[$setting];
    }
    $render_globals = [];
    foreach (['ref', 'extra', 'display_check_data'] as $name) {
        $render_globals[$name] = $GLOBALS[$name] ?? null;
    }
    $resource = create_resource(1, 0);
    $id = generateRandomTestID(16);
    $group = save_usergroup(0, ['name' => 'View access ' . $id, 'permissions' => 's,g,f*']);
    $reader = new_user('viewreader' . $id, $group);
    $paths = [];

    $cleanup = static function () use (
        &$saved_user,
        &$access,
        &$saved_access,
        &$open_access_for_contributor,
        &$saved_contributor_access,
        &$sizes_always_allowed,
        &$saved_sizes,
        &$lang,
        &$saved_lang,
        &$display_settings,
        &$render_globals,
        &$resource,
        &$reader,
        &$group,
        &$paths,
    ): void {
        setup_user($saved_user);
        $access = $saved_access;
        $open_access_for_contributor = $saved_contributor_access;
        $sizes_always_allowed = $saved_sizes;
        $lang = $saved_lang;
        foreach ($display_settings as $setting => $value) {
            $GLOBALS[$setting] = $value;
        }
        foreach ($render_globals as $name => $value) {
            if ($value === null) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = $value;
            }
        }
        ps_query('DELETE FROM resource_custom_access WHERE resource = ? AND user = ?', ['i', $resource, 'i', $reader]);
        $GLOBALS['get_resource_data_cache'] = [];
        $GLOBALS['resource_access_cache'] = [];
        $GLOBALS['download_access_cache'] = [];
        foreach ($paths as $path) {
            unlink($path);
        }
        delete_resource($resource);
        ps_query('DELETE FROM user WHERE ref = ?', ['i', $reader]);
        delete_usergroup($group);
    };

    // Supply real previews so denying access cannot pass just because no file exists.
    $image = imagecreatetruecolor(1, 1);
    foreach (['scr', 'thm'] as $size) {
        $path = get_resource_path($resource, true, $size, true, 'jpg');
        imagejpeg($image, $path);
        $paths[] = $path;
    }
    imagedestroy($image);
    ps_query(
        'UPDATE resource SET preview_extension = ?, has_image = ? WHERE ref = ?',
        ['s', 'jpg', 'i', RESOURCE_PREVIEWS_ALL, 'i', $resource]
    );

    setup_user(get_user($reader));
    $open_access_for_contributor = false;
    $sizes_always_allowed = ['thm'];
    foreach (['resourceid', 'access', 'access0', 'access1', 'contributedby'] as $key) {
        $lang[$key] .= ' <translated & "quoted">';
    }

    $data = get_resource_data($resource);
    foreach (array_keys($display_settings) as $setting) {
        $GLOBALS[$setting] = false;
    }
    $summary = cast_echo_to_string('render_tab_row', [$data]);
    expect($summary)->toContain('single-resource-header-card-status');
    $hidden_details = $summary . cast_echo_to_string('render_info_tab', [$data]);
    foreach (['resourceid', 'access', 'contributedby'] as $key) {
        if (str_contains($hidden_details, escape($lang[$key]))) {
            expect(false)->toBeTrue('Hidden resource detail was displayed: ' . $key);
        }
    }
    foreach (array_keys($display_settings) as $setting) {
        $GLOBALS[$setting] = true;
    }

    foreach ([RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED, RESOURCE_ACCESS_CONFIDENTIAL] as $level) {
        ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', $level, 'i', $resource]);
        $GLOBALS['get_resource_data_cache'] = [];
        $GLOBALS['resource_access_cache'] = [];
        $GLOBALS['download_access_cache'] = [];
        $data = get_resource_data($resource);

        ob_start();
        render_preview_container($data);
        $output = ob_get_clean();
        if ($level == RESOURCE_ACCESS_CONFIDENTIAL) {
            ob_start();
            render_resource_header($data, []);
            render_tab_row($data);
            $header = ob_get_clean();
            if ($output !== '' || $header !== '') {
                expect(false)->toBeTrue('Denied resource emitted a header or preview');
            }
            continue;
        }

        $summary = cast_echo_to_string('render_tab_row', [$data, 'info', ['info', 'workflow']]);
        expect($summary)->toContain('data-resource-workflow-open', 'single-resource-header-card-status')
            ->not->toContain('icon-chevron-down');
        $read_only = cast_echo_to_string('render_tab_row', [$data, 'info', ['info']]);
        expect($read_only)->toContain('single-resource-header-card-status')
            ->not->toContain('data-resource-workflow-open');
        ob_start();
        render_info_tab($data);
        $details = ob_get_clean();
        foreach (['resourceid', 'access', 'access' . $level] as $key) {
            if (
                !str_contains($summary, escape($lang[$key]))
                || !str_contains($details, escape($lang[$key]))
                || str_contains($summary . $details, $lang[$key])
            ) {
                expect(false)->toBeTrue('Resource labels are incorrect or unescaped: ' . $key);
            }
        }
        if (!str_contains($details, escape($lang['contributedby']))) {
            expect(false)->toBeTrue('Contributor label is not escaped');
        }

        $size = $level == RESOURCE_ACCESS_FULL ? 'scr' : 'thm';
        $url = get_resource_path(
            $resource,
            false,
            $size,
            false,
            'jpg',
            true,
            1,
            false,
            (string) $data['file_modified']
        );
        if (!str_contains($output, 'src="' . escape($url) . '"')) {
            expect(false)->toBeTrue('Resource preview did not respect access level ' . $level);
        }
    }

    // A specific user grant must override the stored confidential access label.
    ps_query(
        'INSERT INTO resource_custom_access (resource, user, access) VALUES (?, ?, ?)',
        ['i', $resource, 'i', $reader, 'i', RESOURCE_ACCESS_FULL]
    );
    $GLOBALS['resource_access_cache'] = [];
    ob_start();
    render_tab_row($data);
    $summary = ob_get_clean();
    if (!str_contains($summary, escape($lang['access0']))) {
        expect(false)->toBeTrue('Resource summary ignored a user access grant');
    }
});

it('honours title visibility in the overlay and on the shared landing page', function () use (&$cleanup): void {
    $fixtures = new IntegrationFixtures();
    $cleanup = $fixtures->cleanUp(...);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url,
        'session_autologout' => false,
        'external_share_view_as_internal' => false,
        'show_resource_title_in_titlebar' => true,
    ]);

    $field = (int) $GLOBALS['view_title_field'];
    $original = get_resource_type_field($field);
    $fixtures->onCleanup(static function () use ($field, $original): void {
        ps_query(
            'UPDATE resource_type_field SET hide_when_restricted = ?, external_user_access = ? WHERE ref = ?',
            ['i', $original['hide_when_restricted'], 'i', $original['external_user_access'], 'i', $field]
        );
        clear_query_cache('schema');
    });
    ps_query(
        'UPDATE resource_type_field SET hide_when_restricted = 1, external_user_access = 0 WHERE ref = ?',
        ['i', $field]
    );
    clear_query_cache('schema');

    $id = generateRandomTestID(16);
    $ref = $fixtures->resource(1, 0);
    $title = 'Private title ' . $id;
    expect(update_field($ref, $field, $title))->toBeTrue();
    $path = '/pages/view.php?ref=' . $ref;
    $modal = '&ajax=true&modal=true';
    foreach (['s,g,f*' => true, 's,f*' => false, "s,g,f*,f-$field" => false] as $permissions => $visible) {
        $name = 'reader' . generateRandomTestID(12);
        $user = $fixtures->user($name, $fixtures->group($name, $permissions));
        $response = $server->request($path . $modal, headers: $server->signInFixtureUser($user));
        expect($response['status'])->toBe(200)
            ->and($response['body'])->toContain('single-resource-header-text')
            ->and(str_contains($response['body'], $title))->toBe($visible);
    }

    $key = generate_resource_access_key($ref, $GLOBALS['userref'], RESOURCE_ACCESS_FULL, '', '');
    expect($key)->toBeString()->not->toBeEmpty();
    $fixtures->onCleanup(static fn () => delete_resource_access_key($ref, $key));
    foreach (['' => 'resource-view-loading', $modal => 'single-resource-header-text'] as $suffix => $marker) {
        $response = $server->request($path . '&k=' . urlencode($key) . $suffix, headers: $server->sessionHeaders(''));
        expect($response['status'])->toBe(200)
            ->and($response['body'])->toContain($marker)->not->toContain($title);
    }
});
