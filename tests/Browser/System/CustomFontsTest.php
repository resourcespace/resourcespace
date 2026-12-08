<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

require_once RESOURCESPACE_BASE_PATH . '/include/config_functions.php';

test('loads uploaded body and heading fonts and applies the heading override independently', function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    try {
        $suffix = generateRandomTestID(12);
        $directory = get_temp_dir(false, 'font-upload-' . $suffix);
        $fixtures->onCleanup(static fn () => rcRmdir($directory));
        foreach (['custom_font', 'custom_heading_font'] as $setting) {
            $previous = null;
            $had_value = get_config_option([], $setting, $previous);
            $fixtures->onCleanup(static fn () => $had_value
                ? set_config_option(null, $setting, $previous)
                : delete_config_option([], $setting));
            if ($had_value) {
                delete_config_option([], $setting);
            }
        }

        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure([
            'baseurl' => $server->url, 'storagedir' => $directory,
            'storageurl' => $server->url . substr($directory, strlen(RESOURCESPACE_BASE_PATH)),
            'session_autologout' => false,
        ]);
        $headers = $server->signInFixtureUser($fixtures->user('fontadmin' . $suffix, 3));
        $upload = static function (string $setting, string $file) use ($server, $headers): void {
            $path = '/pages/admin/admin_system_config.php?section=SystemConfigUserInterfaceSection';
            $form = $server->request($path, headers: $headers);
            $fields = LocalTestServer::hiddenFields($form['body'], "//*[@id='question_{$setting}']/form");
            expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
            $response = $server->request($path, $fields + [
                'upload_' . $setting => 'Upload',
                $setting => new CURLFile($file, mime_content_type($file), basename($file)),
            ], $headers);
            expect($response['status'])->toBe(302);
        };
        $page = $this->loginAsAdmin(visit($server->url . '/login.php'));
        $browser = new BrowserPage($page);
        $styles = static function (array $families) use ($page, $browser, $server): array {
            $browser->openAndWaitFor($server->url . '/pages/user/user_preferences.php', '#CentralSpace h1');
            return $page->page()->evaluate(<<<'JS'
                async families => {
                    const loaded = await Promise.all(Object.values(families).map(async family => {
                        const faces = await document.fonts.load('16px ' + family, 'ResourceSpace');
                        return faces.length > 0 && faces.every(face => face.status === 'loaded');
                    }));
                    const firstFamily = element => getComputedStyle(element)
                        .fontFamily.split(',')[0].trim().replace(/^["']|["']$/g, '');
                    const body = document.body;
                    const central = document.querySelector('#CentralSpace');
                    const examples = document.createElement('div');
                    examples.hidden = true;
                    central.append(examples);
                    const sample = tag => {
                        const element = document.createElement(tag);
                        examples.append(element);
                        return element;
                    };
                    try {
                        const title = sample('div');
                        title.className = 'Title';
                        const headings = [...central.querySelectorAll('h1,h2'), title,
                            ...['h3', 'h4', 'h5', 'h6'].map(sample)];
                        const controls = [body, document.querySelector('#header-container #SearchBox input[name=search]'),
                            ...['p', 'textarea', 'select', 'button'].map(sample)];
                        return { loaded, copy: controls.map(firstFamily), headings: [...new Set(headings.map(firstFamily))] };
                    } finally {
                        examples.remove();
                    }
                }
                JS, $families);
        };

        $baseline = $styles([]);
        expect($baseline['copy'])->not->toContain('custom_font');
        $custom_copy = array_fill(0, count($baseline['copy']), 'custom_font');
        $upload('custom_heading_font', RESOURCESPACE_BASE_PATH . '/gfx/fonts/vera.ttf');
        expect($styles(['custom_heading_font']))->toBe([
            'loaded' => [true], 'copy' => $baseline['copy'], 'headings' => ['custom_heading_font'],
        ]);
        $upload('custom_font', RESOURCESPACE_BASE_PATH . '/lib/fonts/Space_Grotesk/SpaceGrotesk-VariableFont_wght.ttf');
        expect($styles(['custom_font', 'custom_heading_font']))->toBe([
            'loaded' => [true, true], 'copy' => $custom_copy, 'headings' => ['custom_heading_font'],
        ]);
        delete_config_option([], 'custom_heading_font');
        expect($styles(['custom_font']))->toBe([
            'loaded' => [true], 'copy' => $custom_copy, 'headings' => ['custom_font'],
        ]);
    } finally {
        $fixtures->cleanUp();
    }
});
