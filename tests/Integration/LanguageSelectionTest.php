<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

beforeEach(function (): void {
    $this->fixtures = new IntegrationFixtures();
    $this->server = new LocalTestServer();
    $this->fixtures->onCleanup($this->server->close(...));
    $this->server->configure([
        'baseurl' => $this->server->url, 'session_autologout' => false, 'defaultlanguage' => 'en',
        'upload_then_edit' => true, 'disable_languages' => false, 'show_language_chooser' => true,
    ]);
    $user = $this->fixtures->user('polyglot' . generateRandomTestID(12), 3);
    $this->user = $user;
    $this->headers = $this->server->signInFixtureUser($user);
});
afterEach(function (): void {
    $this->fixtures->cleanUp();
});

it('applies every language offered in the chooser to the next request', function (): void {
    $path = '/pages/change_language.php';
    $first = $this->server->request($path, headers: $this->headers);
    $form = LocalTestServer::hiddenFields($first['body'], '//form[.//select[@name="language"]]');
    $document = new DOMDocument();
    $document->loadHTML($first['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $options = (new DOMXPath($document))->query('//select[@name="language"]/option/@value');
    expect($options->length)->toBeGreaterThan(1);
    foreach ($options as $option) {
        $language = $option->value;
        $saved = $this->server->request($path, $form + ['save' => 'yes', 'language' => $language], $this->headers);
        expect($saved['status'])->toBe(302, $language);
        expect($saved['cookies']['language'] ?? null)->toBe($language);
        $cookie = 'language=' . $language;
        $headers = $this->headers;
        foreach ($headers as &$header) {
            if (str_starts_with($header, 'Cookie:')) {
                $header .= '; ' . $cookie;
            }
        }
        unset($header);
        $page = $this->server->request($path, headers: $headers);
        $translated = new DOMDocument();
        $translated->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($translated);
        expect($xpath->evaluate('string(/html/@lang)'))->toBe($language)
            ->and($xpath->evaluate('string(//select[@name="language"]/option[@selected]/@value)'))->toBe($language);
        $heading = trim($xpath->evaluate('string(//*[@id="CentralSpace"]//h1)'));
        expect($heading)->not->toBeEmpty();
        if ($language === 'fr') {
            expect($heading)->toBe('Sélection de la langue');
        }
    }
});

it('renders search, resource, edit, upload and administration in the chosen language', function (): void {
    $title = 'Photothèque ' . generateRandomTestID(12);
    $headers = array_map(
        static fn (string $h): string => str_starts_with($h, 'Cookie:') ? $h . '; language=fr' : $h,
        $this->headers
    );
    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $this->user], '');
    $upload_session = generateSecureKey(64);
    $source = testFixture('Images/image_1.jpg');
    $filename = 'phototheque.jpg';
    $staged = $this->fixtures->tusUploadPath($upload_session, $filename, 2);
    expect(copy($source, $staged))->toBeTrue();
    $upload = $this->server->request('/pages/upload_batch.php', [
        'ajax' => 'true', 'processupload' => 'true', 'upload_session' => $upload_session, 'file_name' => $filename,
        'key' => 2, 'status' => 0, 'no_exif' => 'yes',
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'upload_batch'),
    ], $headers);
    $result = json_decode($upload['body'], true, flags: JSON_THROW_ON_ERROR);
    expect($result['status'])->toBeTrue();
    $ref = $this->fixtures->trackResource((int) $result['id']);
    expect(sha1_file(get_resource_path($ref, true, '', false, 'jpg')))->toBe(sha1_file($source));
    $field = $GLOBALS['view_title_field'];
    $edit = '/pages/edit.php?ref=' . $ref;
    $editor = $this->server->request($edit, headers: $headers);
    $token = LocalTestServer::hiddenFields($editor['body'], '//form[@id="mainform"]');
    $this->server->request($edit, array_replace($token, [
        'autosave' => 'true', 'autosave_field' => $field, 'field_' . $field => $title,
    ]), $headers);
    expect(get_data_by_field($ref, $field))->toBe($title);
    $setting = 'searchbyday';
    $stored = null;
    $present = get_config_option([], $setting, $stored);
    $this->fixtures->onCleanup(static fn () => $present
        ? set_config_option(null, $setting, $stored)
        : remove_config_option(null, $setting));
    $section = '/pages/admin/admin_system_config.php?section=SystemConfigSearchSection';
    $form = $this->server->request($section, headers: $headers);
    $token = LocalTestServer::hiddenFields($form['body'], '//form[@id="SearchSystemPages"]');
    $value = !$stored;
    $saved = $this->server->request($section, $token + [
        'ajax' => 'true', 'autosave' => 'true', 'autosave_option_name' => $setting,
        'autosave_option_value' => $value ? '1' : '0',
    ], $headers);
    expect(json_decode($saved['body'], true, flags: JSON_THROW_ON_ERROR)['success'])->toBeTrue();
    clear_query_cache('preferences');
    $readback = null;
    get_config_option([], $setting, $readback);
    expect((bool) $readback)->toBe($value);
    $search = generateURL('/pages/search.php', ['search' => $title, 'display' => 'thumbs']);
    $view = '/pages/view.php?ref=' . $ref;
    $redirect = $this->server->request($view, headers: $headers);
    expect($redirect['status'])->toBe(302)
        ->and($redirect['headers']['location'])->toContain('open_resource=' . $ref);
    $landing = parse_url($redirect['headers']['location']);
    $pages = [
        [$search, '//*[@id="ResourceShell' . $ref . '"]'],
        [$landing['path'] . '?' . $landing['query'], '//*[@id="viewoverlay"]'],
        ['/pages/edit.php?ref=' . $ref, '//form[@id="mainform"]'],
        ['/pages/upload_batch.php', '//*[@id="uploader"]'],
        ['/pages/admin/admin_system_config.php', '//a[contains(@href,"section=SystemConfig")]'],
        ['/pages/team/team_plugins.php', '//input[@id="pluginsearch"]'],
    ];
    foreach ($pages as [$path, $selector]) {
        $page = $this->server->request($path, headers: $headers);
        expect($page['status'])->toBe(200, $path);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        expect($xpath->evaluate('string(/html/@lang)'))->toBe('fr')
            ->and($xpath->query($selector)->length)->toBeGreaterThan(0, $path);
    }

    $overlay = $this->server->request($view, headers: [...$headers, 'X-Modal-Request: 1']);
    expect($overlay['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($overlay['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->evaluate('string(//button[@data-resource-close]/@aria-label)'))->toBe('Fermer')
        ->and($xpath->query('//a[@data-download-size=""]')->length)->toBe(1);
});
