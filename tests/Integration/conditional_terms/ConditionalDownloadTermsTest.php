<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('routes downloads through terms only when a resource has the configured metadata value', function (
    string $label,
    string $other_label
): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->systemSwitch('conditional_terms');
        $id = generateRandomTestID(10);
        $user = $fixtures->user('conditional_terms_' . $id, 3);
        $session = generateSecureKey(32);
        ps_query('UPDATE user SET approved = 1, accepted_terms = 0, session = ?, last_active = NOW() WHERE ref = ?', [
            's', $session, 'i', $user,
        ]);
        $field = $fixtures->field('Custom download terms ' . $id, 1, FIELD_TYPE_CHECK_BOX_LIST);
        $match = set_node(null, $field, $label, null, 10);
        $other = set_node(null, $field, $other_label, null, 20);
        expect($match)->toBeInt()->and($other)->toBeInt();
        $resources = [];
        foreach ([$match, $other] as $node) {
            $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
            expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($resource, true, '', true, 'jpg')))
                ->toBeTrue();
            add_resource_nodes($resource, [$node]);
            $resources[] = $resource;
        }
        [$required, $standard] = $resources;

        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure([
            'baseurl' => $server->url, 'session_autologout' => false, 'terms_download' => false,
            'download_usage' => false,
        ]);
        $headers = $server->sessionHeaders($session);
        $setup = '/pages/admin/admin_system_config.php?section=SystemConfigDownloadsSection';
        $form = $server->request($setup, headers: $headers);
        $hidden = LocalTestServer::hiddenFields($form['body'], '//form[@id="SearchSystemPages"]');
        expect($hidden)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $settings = ['conditional_terms_field' => (string) $field, 'conditional_terms_value' => $label];
        foreach ($settings as $key => $value) {
            $saved = $server->request($setup, $hidden + [
                'ajax' => 'true', 'autosave' => 'true',
                'autosave_option_name' => $key, 'autosave_option_value' => $value,
            ], $headers);
            expect(json_decode($saved['body'], true, flags: JSON_THROW_ON_ERROR)['success'])->toBeTrue();
        }

        $download_link = static function (int $ref) use ($server, $headers): DOMElement {
            $response = $server->request('/pages/view/files.php?ajax=true&modal=true&ref=' . $ref, headers: $headers);
            expect($response['status'])->toBe(200);
            $document = new DOMDocument();
            $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $links = (new DOMXPath($document))->query('//a[@id="resource-download-original"]');
            $link = $links->item(0);
            expect($link)->toBeInstanceOf(DOMElement::class);

            return $link;
        };
        $plain = $download_link($standard);
        expect($plain->getAttribute('onclick'))->toContain('/pages/download_progress.php');
        $link = parse_url($download_link($required)->getAttribute('href'));
        expect($link['path'])->toBe('/pages/terms.php');
        $terms = $server->request($link['path'] . '?' . $link['query'], headers: $headers);
        expect($terms['status'])->toBe(200)->and($terms['body'])->toContain('id="iaccept"');
        $accept = LocalTestServer::hiddenFields($terms['body'], '//form[contains(@action, "/pages/terms.php")]');
        expect($accept)->toHaveKey($GLOBALS['CSRF_token_identifier']);
        $unchecked = $server->request('/pages/terms.php', $accept + ['save' => 'yes'], $headers);
        expect($unchecked['status'])->toBe(200)
            ->and($unchecked['body'])->toContain('id="iaccept"')
            ->and($unchecked['cookies'])->not->toHaveKey('dl_key')
            ->and(ps_value('SELECT accepted_terms AS value FROM user WHERE ref = ?', ['i', $user], null))->toBe(0);
        $accepted = $server->request('/pages/terms.php', $accept + ['iaccept' => 'on', 'save' => 'yes'], $headers);
        expect($accepted['status'])->toBe(302);
        $redirect = parse_url($accepted['headers']['location']);
        parse_str($redirect['query'], $query);
        expect($redirect['path'])->toBe('/pages/download_progress.php')
            ->and($query)->toMatchArray(['ref' => (string) $required, 'iaccept' => 'on']);
        expect(ps_value('SELECT accepted_terms AS value FROM user WHERE ref = ?', ['i', $user], 0))->toBe(1);
    } finally {
        $fixtures->cleanUp();
    }
})->with([
    'text' => ['Requires agreement', 'No agreement needed'],
    'decimal' => ['1.5', '1'],
    'leading zero' => ['01', '1'],
]);
