<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'configs_overwritten', 'system_wide_config_options', 'user_pref_resource_notifications',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('filters system configuration and personal preferences by label and stored changes', function () use (&$fixtures): void {
    $user = $fixtures->user('configsearch' . generateRandomTestID(12), 3);
    $session = generateSecureKey(32);
    ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', ['s', $session, 'i', $user]);
    $system_settings = ['upload_then_edit' => true, 'upload_review_in_sheet' => false, 'upload_add_to_new_collection' => true];
    $fixtures->onCleanup(static function () use ($user): void {
        ps_query('DELETE FROM user_preferences WHERE user = ?', ['i', $user]);
        clear_query_cache('preferences');
    });
    foreach ($system_settings as $parameter => $value) {
        $before = null;
        $had_value = get_config_option([], $parameter, $before);
        $fixtures->onCleanup(static function () use ($parameter, $had_value, $before): void {
            if ($had_value) {
                set_config_option(null, $parameter, $before);
            } else {
                ps_query('DELETE FROM user_preferences WHERE user IS NULL AND usergroup IS NULL AND parameter = ?', [
                    's', $parameter,
                ]);
                clear_query_cache('preferences');
            }
        });
        expect(set_config_option(null, $parameter, $value))->toBeTrue();
    }
    expect(set_config_option($user, 'upload_then_edit', false))->toBeTrue();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->sessionHeaders($session);
    $upload_section = '/pages/admin/admin_system_config.php?section=SystemConfigUploadingSection';
    foreach ([
        $upload_section => ['upload_add_to_new_collection', 'upload_collection_name_required', '1'],
        '/pages/user/user_preferences.php' => ['keyboard_navigation', 'keyboard_navigation', '0'],
    ] as $path => [$unrelated, $unmodified, $upload_value]) {
        $all = $server->request($path, headers: $headers);
        expect($all['status'])->toBe(200);
        $form = LocalTestServer::hiddenFields($all['body'], '//form[@id="SearchSystemPages"]');
        expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $search = $server->request($path, $form + ['filter' => 'pload sequence', 'only_modified' => 'yes'], $headers);
        expect($search['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($search['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->evaluate('string(//select[@name="upload_then_edit"]/option[@selected]/@value)'))->toBe($upload_value)
            ->and($xpath->evaluate('count(//input[@type="checkbox" and @name="' . $unrelated . '"])'))->toBe(0.0)
            ->and($xpath->evaluate('count(//input[@name="clear_search"])'))->toBe(1.0);

        $clear = $server->request($path, $form + ['filter' => '', 'only_modified' => 'no'], $headers);
        expect($clear['status'])->toBe(200);
        $document->loadHTML($clear['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->evaluate('count(//input[@name="clear_search"])'))->toBe(0.0);
        if ($path !== $upload_section) {
            $link = $xpath->evaluate('string(//a[contains(@href,"section=UserPreferenceUserInterfaceSection")]/@href)');
            $section_path = parse_url($link, PHP_URL_PATH) . '?' . parse_url($link, PHP_URL_QUERY);
            $section = $server->request($section_path, headers: $headers);
            $document->loadHTML($section['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
        }
        expect($xpath->evaluate('count(//select[@name="upload_then_edit"])'))->toBe(1.0)
            ->and($xpath->evaluate('count(//input[@type="checkbox" and @name="' . $unrelated . '"])'))->toBe(1.0);
        if ($path === $upload_section) {
            $setting = '//input[@type="checkbox" and @name="upload_review_in_sheet"]';
            expect($xpath->query($setting)->length)->toBe(1)
                ->and($xpath->query($setting . '[@checked]')->length)->toBe(0);
            $saved = $server->request($path, $form + [
                'ajax' => 'true',
                'autosave' => 'true',
                'autosave_option_name' => 'upload_review_in_sheet',
                'autosave_option_value' => '1',
            ], $headers);
            expect(json_decode($saved['body'], true)['success'])->toBeTrue();
            clear_query_cache('preferences');
            expect(get_config_option([], 'upload_review_in_sheet', $stored))->toBeTrue()
                ->and($stored)->toBe('1');
        }

        $modified = $server->request($path, $form + ['filter' => '', 'only_modified' => 'yes'], $headers);
        expect($modified['status'])->toBe(200);
        $document->loadHTML($modified['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->evaluate('count(//select[@name="upload_then_edit"])'))->toBe(1.0)
            ->and($xpath->evaluate('count(//input[@type="checkbox" and @name="' . $unmodified . '"])'))->toBe(0.0);
        if ($unrelated !== $unmodified) {
            expect($xpath->evaluate('count(//input[@type="checkbox" and @name="' . $unrelated . '"])'))->toBe(1.0);
        }
    }
});

it('resolves the user preference ahead of the group preference and uses the configured fallback', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Preference group ' . $id, 's');
    $user = $fixtures->user('preferenceowner' . $id, $group);
    $config = ['user' => $user, 'usergroup' => $group];
    $name = 'pest_preference_' . $id;
    $GLOBALS[$name] = 'Runtime setting';
    $fixtures->onCleanup(static function () use ($name): void {
        unset($GLOBALS[$name]);
        ps_query('DELETE FROM user_preferences WHERE parameter = ?', ['s', $name]);
        clear_query_cache('preferences');
    });

    $value = null;
    expect(get_config_option($config, '', $value))->toBeFalse()->and($value)->toBeNull();
    expect(get_config_option([], $name, $value))->toBeFalse()->and($value)->toBe('Runtime setting');
    expect(get_config_option($config, $name, $value, 'Explicit fallback'))->toBeFalse()
        ->and($value)->toBe('Explicit fallback');

    expect(set_config_option(null, $name, 'System preference'))->toBeTrue();
    expect(get_config_option([], $name, $value))->toBeTrue()->and($value)->toBe('System preference');

    expect(set_usergroup_config_option($group, $name, 'Group preference'))->toBeTrue();
    expect(get_config_option($config, $name, $value))->toBeTrue()->and($value)->toBe('Group preference');

    expect(set_config_option($user, $name, 'Personal preference'))->toBeTrue();
    expect(get_config_option($config, $name, $value))->toBeTrue()->and($value)->toBe('Personal preference');
    expect(get_config_option(['usergroup' => $group], $name, $value))->toBeTrue()
        ->and($value)->toBe('Group preference');
});

it('falls back to the signed group configuration after setting up a group member', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Signed notification preferences ' . $id, 's');
    $GLOBALS['user_pref_resource_notifications'] = false;
    $GLOBALS['system_wide_config_options']['user_pref_resource_notifications'] = false;
    $code = '$user_pref_resource_notifications = true;';
    expect(save_usergroup($group, ['config_options' => '//SIG' . sign_code($code) . "\n" . $code]))->not->toBeFalse();
    $user = $fixtures->user('notificationmember' . $id, $group);
    setup_user(get_user($user));

    $value = null;
    expect(get_config_option(['user' => $user, 'usergroup' => $group], 'user_pref_resource_notifications', $value))
        ->toBeFalse()
        ->and($value)->toBeTrue();
});

it('keeps the group override separate from the member and administrator preferences', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Group layouts ' . $id, 's,g,f*');
    $reader = $fixtures->user('layoutreader' . $id, $group);
    $admin = $fixtures->user('layoutadmin' . $id, 3);
    $fixtures->onCleanup(static function () use ($reader, $admin, $group): void {
        remove_config_option($reader, 'default_display');
        remove_config_option($admin, 'default_display');
        delete_config_option(['usergroup' => $group], 'default_display');
    });
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $member = $server->signInFixtureUser($reader);
    $manager = $server->signInFixtureUser($admin);
    $system_page = '/pages/admin/admin_system_config.php?section=SystemConfigSearchSection';
    $group_page = '/pages/admin/admin_group_config_edit.php?ref=' . $group;
    $user_page = '/pages/user/user_preferences.php?section=UserPreferenceResultsDisplaySection';
    $selected = static function (string $path, array $headers) use ($server): string {
        $page = $server->request($path, headers: $headers);
        expect($page['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        return (new DOMXPath($document))->evaluate('string(//select[@name="default_display"]/option[@selected]/@value)');
    };
    $save = static function (string $path, string $layout, array $headers) use ($server): void {
        $page = $server->request($path, headers: $headers);
        $fields = LocalTestServer::hiddenFields($page['body'], '//form[@id="SearchSystemPages"]');
        expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $result = $server->request($path, $fields + [
            'ajax' => 'true', 'autosave' => 'true', 'autosave_option_name' => 'default_display',
            'autosave_option_value' => $layout,
        ], $headers);
        expect(json_decode($result['body'], true, flags: JSON_THROW_ON_ERROR)['success'])->toBeTrue();
    };
    $search = '/pages/search.php?search=' . urlencode('!list' . $fixtures->resource(1, 0));
    $applied = static fn (array $headers): string => $server->request($search, headers: $headers)['cookies']['display'];
    $default = $selected($system_page, $manager);
    expect($default)->not->toBeEmpty()
        ->and($selected($user_page, $member))->toBe($default)
        ->and($applied($member))->toBe($default);
    [$group_layout, $personal_layout] = array_values(array_diff(['thumbs', 'list', 'strip'], [$default]));

    $save($group_page, $group_layout, $manager);
    expect($selected($group_page, $manager))->toBe($group_layout)
        ->and($selected($user_page, $member))->toBe($group_layout)
        ->and($applied($member))->toBe($group_layout);

    $save($user_page, $personal_layout, $member);
    $save($user_page, $personal_layout, $manager);
    expect($selected($user_page, $member))->toBe($personal_layout)
        ->and($applied($member))->toBe($personal_layout)
        ->and($selected($user_page, $manager))->toBe($personal_layout)
        ->and($selected($group_page, $manager))->toBe($group_layout)
        ->and($selected($system_page, $manager))->toBe($default);
});
