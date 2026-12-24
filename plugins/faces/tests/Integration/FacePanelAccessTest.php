<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('shows only permitted face-panel images through a guarded download URL', function (): void {
    $fixtures = new IntegrationFixtures(['watermark', 'watermark_open', 'pagename', 'access']);
    try {
        $fixtures->plugin('faces');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        $field = $fixtures->field('Face panel names', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
        expect(set_plugin_config('faces', ['faces_tag_field' => $field]))->toBeTrue();
        $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
        $original = get_resource_path($resource, true, '', true, 'jpg');
        $screen = get_resource_path($resource, true, 'scr', true, 'jpg');
        // Keep the annotation canvas available when the face panel cannot use the screen image.
        $preview = get_resource_path($resource, true, 'pre', true, 'jpg');
        expect(copy(testFixture('Images/image_1.jpg'), $original))->toBeTrue()
            ->and(copy($original, $preview))->toBeTrue()
            ->and(copy(testFixture('Images/image_1.jpg'), $screen))->toBeTrue();
        ps_query('UPDATE resource SET has_image = ? WHERE ref = ?', ['i', RESOURCE_PREVIEWS_ALL, 'i', $resource]);
        ps_query('INSERT INTO resource_face (resource, bbox, det_score, vector_blob) VALUES (?, ?, ?, ?)', [
            'i', $resource, 's', '[10,10,80,90]', 'd', 0.99, 's', pack('f', 0.5),
        ]);
        $face = sql_insert_id();
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM resource_face WHERE ref = ?', ['i', $face]));

        $id = generateRandomTestID(10);
        $screen_viewer = $fixtures->user(
            'facescreen' . $id,
            $fixtures->group('Face screen only ' . $id, 's,g,f*,X1_')
        );
        $denied_viewer = $fixtures->user(
            'facedenied' . $id,
            $fixtures->group('Face denied ' . $id, 's,g,f*,X1_,X1_scr')
        );
        $administrator = $fixtures->user('faceadmin' . $id, 3);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure([
            'baseurl' => $server->url,
            'hide_real_filepath' => false,
            'annotate_enabled' => true,
            'annotate_text_adds_comment' => true,
        ]);
        $view = static function (int $user) use ($server, $resource): array {
            $response = $server->request(
                '/plugins/faces/pages/tag.php?ref=' . $resource,
                headers: $server->signInFixtureUser($user)
            );
            expect($response['status'])->toBe(200);
            return $response;
        };
        $panel_sources = static function (string $html): array {
            $document = new DOMDocument();
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $nodes = (new DOMXPath($document))->query('//div[contains(@style, "background-image:url(")]');
            $sources = [];
            foreach ($nodes as $node) {
                $sources[] = $node->getAttribute('style');
            }
            return $sources;
        };

        $allowed = $view($screen_viewer);
        $styles = $panel_sources($allowed['body']);
        expect($styles)->toHaveCount(1)
            ->and($styles[0])->toContain('/pages/download.php', 'size=scr');
        expect($panel_sources($view($denied_viewer)['body']))->toBe([]);

        expect(unlink($screen))->toBeTrue();
        expect($panel_sources($view($screen_viewer)['body']))->toBe([]);
        $styles = $panel_sources($view($administrator)['body']);
        expect($styles)->toHaveCount(1)
            ->and($styles[0])->toContain('/pages/download.php', 'size=');

        require_once dirname(__DIR__, 2) . '/include/faces_functions.php';
        $watermarked_viewer = $fixtures->user(
            'facewatermark' . $id,
            $fixtures->group('Face watermark ' . $id, 's,g,f*,w')
        );
        $original_user = (int) $GLOBALS['userref'];
        $fixtures->onCleanup(static fn () => setup_user(get_user($original_user)));
        $private = $fixtures->resource(1, 0);
        expect(put_resource_data($private, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
        setup_user(get_user($watermarked_viewer));
        unset($GLOBALS['get_resource_data_cache'][$private], $GLOBALS['resource_access_cache'][$private]);
        require_once dirname(__DIR__, 2) . '/hooks/all.php';
        $search = static fn () => HookFacesAllAddspecialsearch(
            '!face' . $face,
            new PreparedStatementQuery('r.ref'),
            new PreparedStatementQuery(),
            new PreparedStatementQuery()
        );
        $GLOBALS['userpermissions'][] = 'faces-v';
        $query = $search();
        expect(ps_query($query->sql, $query->parameters))->toBeEmpty();
        array_pop($GLOBALS['userpermissions']);
        ps_query('UPDATE resource_face SET resource = ? WHERE ref = ?', ['i', $private, 'i', $face]);
        $query = $search();
        expect(ps_query($query->sql, $query->parameters))->toBeEmpty();
        ps_query('UPDATE resource_face SET resource = ? WHERE ref = ?', ['i', $resource, 'i', $face]);
        $GLOBALS['access'] = RESOURCE_ACCESS_FULL;
        $GLOBALS['watermark'] = testFixture('Images/image_1.jpg');
        $GLOBALS['watermark_open'] = true;
        $GLOBALS['pagename'] = 'view';
        expect(copy(testFixture('Images/image_1.jpg'), $screen))->toBeTrue()
            ->and(faces_panel_image($resource))->toBeFalse();
        $watermarked_screen = get_resource_path($resource, true, 'scr', true, 'jpg', watermarked: true);
        expect(copy(testFixture('Images/image_1.jpg'), $watermarked_screen))->toBeTrue()
            ->and(faces_panel_image($resource)['path'])->toBe($watermarked_screen);
    } finally {
        $fixtures->cleanUp();
    }
});

it('binds face tagging to the edited resource and permitted tag field', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('faces');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        $tag_field = $fixtures->field('Face tag names', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
        $other_field = $fixtures->field('Private names', 0, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST);
        expect(set_plugin_config('faces', ['faces_tag_field' => $tag_field]))->toBeTrue();
        $tag_node = set_node(null, $tag_field, 'Face tag ' . generateRandomTestID(8), null, 0);
        $other_node = set_node(null, $other_field, 'Other tag ' . generateRandomTestID(8), null, 0);
        $own = $fixtures->resource(1, 0);
        $protected = $fixtures->resource(1, 2);
        foreach ([$own, $protected] as $resource) {
            ps_query('INSERT INTO resource_face (resource, bbox, det_score, vector_blob) VALUES (?, ?, ?, ?)', [
                'i', $resource, 's', '[10,10,80,90]', 'd', 0.99, 's', pack('f', 0.5),
            ]);
            $faces[$resource] = sql_insert_id();
        }
        $fixtures->onCleanup(static function () use ($faces): void {
            foreach ($faces as $face) {
                ps_query('DELETE FROM resource_face WHERE ref = ?', ['i', $face]);
            }
        });
        $id = generateRandomTestID(10);
        $name = 'facetagger' . $id;
        $group = $fixtures->group('Face tagger ' . $id, 's,g,e0,f*,F' . $other_field);
        $user = $fixtures->user($name, $group);
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]));
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'enable_remote_apis' => true]);
        $key = get_api_key($name);
        $call = static function (int $resource, int $face, int $node) use ($server, $name, $key): array {
            $query = http_build_query([
                'user' => $name, 'function' => 'faces_set_node',
                'resource' => $resource, 'face' => $face, 'node' => $node,
            ]);
            return $server->request('/api/index.php?' . $query . '&sign=' . hash('sha256', $key . $query));
        };

        expect(json_decode($call($own, $faces[$protected], $tag_node)['body'], true))->toBeFalse()
            ->and((int) ps_value('SELECT node AS value FROM resource_face WHERE ref = ?', [
                'i', $faces[$protected],
            ], 0))->toBe(0);
        expect(json_decode($call($own, 0, $other_node)['body'], true))->toBeFalse()
            ->and(json_decode($call($own, $faces[$own], $other_node)['body'], true))->toBeFalse()
            ->and(array_map('intval', get_resource_nodes($own, $other_field)))->not->toContain($other_node);
        expect(json_decode($call($own, $faces[$own], $tag_node)['body'], true))->toBeTrue()
            ->and((int) ps_value('SELECT node AS value FROM resource_face WHERE ref = ?', [
                'i', $faces[$own],
            ], 0))->toBe($tag_node);
        $headers = $server->signInFixtureUser($user);
        $server->request('/api/index.php?' . http_build_query([
            'authmode' => 'native', 'function' => 'faces_set_node',
            'resource' => $own, 'face' => $faces[$own], 'node' => '0',
        ]), headers: $headers);
        expect((int) ps_value('SELECT node AS value FROM resource_face WHERE ref = ?', [
            'i', $faces[$own],
        ], 0))->toBe($tag_node);
        expect(json_decode($call($own, $faces[$own], 0)['body'], true))->toBeTrue()
            ->and((int) ps_value('SELECT node AS value FROM resource_face WHERE ref = ?', [
                'i', $faces[$own],
            ], 0))->toBe(0);
    } finally {
        $fixtures->cleanUp();
    }
});
