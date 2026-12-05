<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

beforeEach(function (): void {
    $this->fixtures = new IntegrationFixtures(['lang']);
    $this->server = new LocalTestServer();
    $this->fixtures->onCleanup($this->server->close(...));
    $this->server->configure([
        'baseurl' => $this->server->url,
        'session_autologout' => false,
        'research_request' => true,
        'allow_password_change' => true,
        'show_language_chooser' => true,
        'disable_languages' => false,
        'user_preferences' => true,
        'actions_on' => true,
        'offline_job_queue' => true,
        'home_dash' => true,
        'managed_home_dash' => false,
        'allow_share' => true,
        'system_download_config' => true,
        'mysql_bin_path' => '/usr/bin',
        'enable_remote_apis' => true,
        'core_feature_rse_workflow' => true,
        'core_feature_rse_search_notifications' => true,
    ]);
    $id = generateRandomTestID(12);
    $group = $this->fixtures->group('Navigation ' . $id, 'a,t,c,o,i,R,r,s,g,u,h,e0');
    $this->headers = $this->server->signInFixtureUser($this->fixtures->user('nav' . $id, $group));
});

afterEach(function (): void {
    $this->fixtures->cleanUp();
});

it('pairs each management menu destination with its translated description', function (
    string $path,
    array $plugins,
    array $descriptions
): void {
    foreach ($plugins as $plugin) {
        $this->fixtures->plugin($plugin);
        register_plugin_language($plugin);
    }
    $response = $this->server->request($path, headers: $this->headers);
    expect($response['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $user_menu = str_contains($path, 'user_home');
    $menu = $user_menu ? '//nav[@class="user-menu-links"]' : '//ul[@class="admin-page-link-grid"]';
    foreach ($descriptions as $destination => $key) {
        $links = $xpath->query($menu . '//li/a[contains(@href,"' . $destination . '")]');
        expect($links->length)->toBe(1, $destination);
        $link = $links->item(0);
        $description = $user_menu
            ? $link->parentNode->getAttribute('title')
            : $xpath->evaluate('string(.//span[@class="admin-page-link-description"])', $link);
        expect(trim($description))->toBe($GLOBALS['lang'][$key . '-tooltip'], $destination);
    }
})->with([
    'admin' => ['/pages/team/team_home.php', ['news', 'consentmanager', 'licensemanager', 'offline_archive'], [
        'pages/team/team_resource.php' => 'manageresources',
        'pages/team/team_request.php' => 'managerequestsorders',
        'pages/team/team_research.php' => 'manageresearchrequests',
        'pages/team/team_user.php' => 'manageusers',
        'pages/team/team_dash_admin.php' => 'manage_dash_tiles',
        'pages/manage_external_shares.php' => 'manage_external_shares',
        'pages/team/team_analytics.php' => 'rse_analytics',
        'pages/team/team_report.php' => 'viewreports',
        'plugins/news/pages/news_edit.php' => 'news_manage',
        'plugins/consentmanager/pages/list.php' => 'manageconsent',
        'plugins/licensemanager/pages/list.php' => 'managelicenses',
        'plugins/offline_archive/pages/administer_archive.php' => 'offline_archive_administer_archive',
    ]],
    'system' => ['/pages/admin/admin_home.php', ['system_reset'], [
        'pages/admin/admin_group_management.php' => 'page-title_user_group_management',
        'pages/admin/admin_resource_types.php' => 'resource_types_manage',
        'pages/admin/admin_resource_type_fields.php' => 'admin_resource_type_fields',
        'pages/admin/admin_filter_manage.php' => 'filter_manage',
        'pages/admin/admin_report_management.php' => 'page-title_report_management',
        'pages/admin/admin_size_management.php' => 'page-title_size_management',
        'pages/admin/admin_content.php' => 'managecontent',
        'pages/team/team_plugins.php' => 'pluginssetup',
        'pages/admin/admin_manage_slideshow.php' => 'manage_slideshow',
        'pages/manage_jobs.php' => 'manage_jobs',
        'pages/admin/admin_download_config.php' => 'exportdata',
        'pages/api_test.php' => 'api-test-tool',
        'pages/admin/tabs.php' => 'system_tabs',
        'pages/check.php' => 'installationcheck',
        'pages/admin/admin_system_log.php' => 'systemlog',
        'pages/admin/admin_system_performance.php' => 'system_performance',
        'plugins/system_reset/pages/reset.php' => 'system_reset',
        'pages/rse_workflow/edit_workflow.php' => 'rse_workflow_manage_workflow',
    ]],
    'user' => ['/pages/user/user_home.php', [], [
        'pages/user/user_profile_edit.php' => 'profile',
        'pages/user/user_change_password.php' => 'password',
        'pages/change_language.php' => 'languageselection',
        'pages/user/user_preferences.php' => 'userpreferences',
        'pages/contribute.php' => 'mycontributions',
        'pages/collection_manage.php' => 'mycollections',
        'pages/user/user_actions.php' => 'actions_myactions',
        'pages/manage_jobs.php' => 'my_jobs',
        'pages/manage_external_shares.php' => 'my_shares',
        'pages/user/user_dash_admin.php' => 'dash',
        '/login.php' => 'logout',
        'pages/user/watched_searches.php' => 'search_notifications_watched_searches',
    ]],
]);

it('opens the API test tool help link at its Knowledge Base article', function (): void {
    $page = $this->server->request('/pages/api_test.php', headers: $this->headers);
    $document = new DOMDocument();
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $href = $xpath->evaluate('string(//a[@class="HelpLink" and contains(@href,"page=api/")]/@href)');
    expect($href)->toBe($this->server->url . '/pages/help.php?page=api/');
    $article = $this->server->request(substr($href, strlen($this->server->url)), headers: $this->headers);
    expect($article['status'])->toBe(200);
    $document->loadHTML($article['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->evaluate('string(//iframe[@id="knowledge_base"]/@src)'))
        ->toBe('https://www.resourcespace.com/knowledge-base/api/?from_rs=true');
});

it('keeps the user directory page size independent of external share pagination', function (): void {
    $id = generateRandomTestID(12);
    $group = $this->fixtures->group('Paged directory ' . $id, 's,g');
    $owners = [];
    foreach (['a', 'b', 'c'] as $prefix) {
        $owners[] = $this->fixtures->user($prefix . $id, $group);
    }
    $this->server->configure([
        'baseurl' => $this->server->url, 'session_autologout' => false, 'list_display_array' => [1, 2, 3],
        'default_perpage' => 2, 'default_perpage_list' => 2,
    ]);
    $headers = $this->headers;
    $directory = '/pages/team/team_user.php?group=' . $group;
    $second = $this->server->request($directory . '&per_page_list=1&offset=1', headers: $headers);
    $directory_names = static function (string $html): array {
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $links = (new DOMXPath($document))->query('//div[@class="ListTitle"]/a[contains(@href,"team_user_edit.php")]');
        return array_map(static fn (DOMElement $a): string => trim($a->textContent), iterator_to_array($links));
    };
    expect($directory_names($second['body']))->toBe(['b' . $id]);
    expect($second['cookies'])->toHaveKey('pager');
    $cookie = 'pager=' . $second['cookies']['pager'];
    foreach ($headers as &$header) {
        if (str_starts_with($header, 'Cookie:')) {
            $header .= '; ' . $cookie;
        }
    }
    unset($header);
    $admin = $this->fixtures->user('shares' . $id, 3);
    foreach ($owners as $owner) {
        $collection = $this->fixtures->collection($owner, 'Share for ' . $owner);
        $keys = create_upload_link($collection, [
            'user' => $admin, 'usergroup' => $GLOBALS['usergroup'], 'expires' => date('Y-m-d', strtotime('+1 week')),
        ]);
        expect($keys)->toHaveCount(1);
    }
    $shares = $this->server->request('/pages/manage_external_shares.php?share_user=' . $admin, headers: $headers);
    $document = new DOMDocument();
    $document->loadHTML($shares['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    expect((new DOMXPath($document))->query('//tr[starts-with(@id,"access_key_")]')->length)->toBe(2);
    $first = $this->server->request($directory, headers: $headers);
    expect($directory_names($first['body']))->toBe(['a' . $id]);
});
