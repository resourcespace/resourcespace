<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Symfony\Component\Process\Process;

it('connects an OAuth MCP client to search, inspect and download accessible assets', function (bool $discovery): void {
    $fixtures = new IntegrationFixtures([]);
    try {
        $app = new LocalTestServer();
        $fixtures->onCleanup($app->close(...));
        $id = generateRandomTestID(12);
        $custom = create_resource_type('Museum object ' . $id);
        $fixtures->onCleanup(static function () use ($custom): void {
            ps_query('DELETE FROM resource_type WHERE ref = ?', ['i', $custom]);
            clear_query_cache('schema');
        });
        $custom_field = $fixtures->field('Accession ' . $id, $custom, FIELD_TYPE_TEXT_BOX_SINGLE_LINE);
        $hidden = $fixtures->field('Private vocabulary', 1, FIELD_TYPE_DROP_DOWN_LIST, 'private' . $id, true);
        $group = $fixtures->group('MCP ' . $id, 's,g,f*,w,T2_thm,z3,f-' . $hidden);
        $name = 'mcp' . $id;
        $user = $fixtures->user($name, $group);
        $display = 'Contributor ' . $id;
        ps_query('UPDATE user SET fullname = ? WHERE ref = ?', ['s', $display, 'i', $user]);
        $headers = $app->signInFixtureUser($user);
        $fixtures->onCleanup(static function () use ($user, $name): void {
            ps_query('DELETE FROM user_api_session_code WHERE user = ?', ['i', $user]);
            ps_query('DELETE FROM mcp_access_token WHERE user = ?', ['i', $user]);
            ps_query('DELETE FROM api_log WHERE user = ?', ['s', $name]);
        });
        $callback = $discovery ? 'https://chatgpt.com/connector_platform_oauth_redirect' : $app->url . '/callback';
        $app->configure([
            'baseurl' => $app->url, 'enable_remote_apis' => true,
            'header_favicon' => $app->url . '/gfx/titles/logo.png',
            'mcp_clients' => $discovery ? [] : ['pest-client' => ['name' => 'Test MCP client', 'url' => $callback]],
            'disable_geocoding' => false, 'watermark' => 'fixture', 'watermark_open' => true, 'watermark_open_search' => false,
            'terms_download' => false, 'download_usage' => false, 'terms_login' => false,
            'use_db_transaction' => false, 'anonymous_login' => null, 'session_autologout' => false,
        ]);
        $ref = $fixtures->resource(1, 0);
        $private = $fixtures->resource(1, 0);
        put_resource_data($private, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]);
        ps_query('UPDATE resource SET file_extension = ?, geo_lat = 51.5, geo_long = -1.2 WHERE ref = ?', ['s', 'txt', 'i', $ref]);
        update_field($ref, $GLOBALS['view_title_field'], $name);
        $blocked = $fixtures->resource(2, 0);
        update_field($blocked, $GLOBALS['view_title_field'], $name);
        $thumbnail = testFixture('Images/image_1.jpg');
        foreach ([$ref, $blocked] as $candidate) {
            ps_query("UPDATE resource SET preview_extension = 'jpg', has_image = 1 WHERE ref = ?", ['i', $candidate]);
            copy($thumbnail, get_resource_path($candidate, true, 'thm', true, 'jpg'));
        }
        $restricted = $fixtures->resource(1, 0);
        put_resource_data($restricted, ['access' => RESOURCE_ACCESS_RESTRICTED]);
        update_field($restricted, $GLOBALS['view_title_field'], 'watermark' . $id);
        ps_query("UPDATE resource SET preview_extension = 'jpg', has_image = 1 WHERE ref = ?", ['i', $restricted]);
        // Only a clean thumbnail exists. A search requiring a watermark must omit it.
        copy($thumbnail, get_resource_path($restricted, true, 'thm', true, 'jpg'));
        copy($thumbnail, get_resource_path($restricted, true, 'thm', page: 2, watermarked: true));
        $field = $fixtures->field("MCP metadata", 1);
        ps_query("UPDATE resource_type_field SET display_field = 1 WHERE ref = ?", ["i", $field]);
        update_field($ref, $field, $name);
        $category = $fixtures->field('MCP category', 1, FIELD_TYPE_CATEGORY_TREE, 'mcpcategory' . $id, true);
        $option = set_node(null, $category, 'Shoreline', null, 10);
        $child = set_node(null, $category, 'Pebbles', $option, 20);
        $inactive = set_node(null, $category, 'Withdrawn', $option, 30);
        ps_query('UPDATE node SET active = 0 WHERE ref = ?', ['i', $inactive]);
        add_resource_nodes($ref, [$option, $child]);
        $secret = set_node(null, $hidden, 'Private option', null, 10);
        add_resource_nodes($ref, [$secret]);
        $app->configure(['mcp_search_filter_fields' => [$category, $hidden], 'thumbs_display_fields' => [$field],
            'mcp_rights_fields' => [$field, $hidden], 'mcp_duration_field' => $field]);
        ps_query('INSERT INTO resource_dimensions (resource, width, height) VALUES (?, 1000, 800)', ['i', $ref]);
        update_field($ref, $GLOBALS['date_field'], '2025-09-01');
        $screen = testFixture('Images/simple_with_embedded_metadata.jpg');
        copy($thumbnail, get_resource_path($ref, true, 'pre', true, 'jpg'));
        copy($thumbnail, get_resource_path($blocked, true, 'pre', true, 'jpg'));
        copy($screen, get_resource_path($ref, true, 'pre', watermarked: true));
        copy($screen, get_resource_path($ref, true, 'thm', watermarked: true));
        $alt = (int) add_alternative_file($ref, 'Large alternative', '', 'alternative.txt', 'txt', 1048577);
        $original = 'Original MCP file';
        $large = str_repeat('a', 1048577);
        file_put_contents(get_resource_path($ref, true, '', true, 'txt'), $original);
        file_put_contents(get_resource_path($ref, true, '', true, 'txt', alternative: $alt), $large);
        $collection = $fixtures->collection($user, 'MCP collection ' . $id);
        $review_group = $fixtures->group('MCP history ' . $id, 's,g,v,w,f*,f-' . $hidden . ',T' . $custom);
        $other = $fixtures->user('other' . $id, $review_group);
        $fixtures->onCleanup(static function () use ($other, $id): void {
            ps_query('DELETE FROM mcp_access_token WHERE user = ?', ['i', $other]);
            ps_query('DELETE FROM user_api_session_code WHERE user = ?', ['i', $other]);
            ps_query('DELETE FROM api_log WHERE user = ?', ['s', 'other' . $id]);
        });
        $unshared = $fixtures->collection($other, 'Private collection ' . $id);
        add_resource_to_collection($ref, $collection);
        add_resource_to_collection($private, $collection);
        update_related_resource($ref, [$blocked, $private]);
        $timestamp = '2024-06-08 12:13:14';
        ps_query('UPDATE resource SET created_by = ?, creation_date = ? WHERE ref = ?', ['i', $user, 's', $timestamp, 'i', $ref]);
        ps_query('UPDATE resource SET file_checksum = ? WHERE ref IN (?, ?, ?)', ['s', md5($id), 'i', $ref, 'i', $blocked, 'i', $private]);
        update_field($private, $GLOBALS['view_title_field'], $name);
        $featured = $fixtures->collection($user, 'Featured ' . $id);
        update_collection_type($featured, COLLECTION_TYPE_FEATURED);
        ps_query('UPDATE usergroup SET permissions = CONCAT(permissions, ?) WHERE ref = ?', ['s', ',j' . $featured, 'i', $group]);
        $fixture_comment = 'Discussion ' . $id;
        foreach ([0, 1] as $hide) {
            ps_query('INSERT INTO comment (resource_ref, body, hide, created) VALUES (?, ?, ?, NOW())',
                ['i', $ref, 's', $hide ? 'Removed' : $fixture_comment, 'i', $hide]);
        }
        $fixtures->onCleanup(static fn() => ps_query('DELETE FROM comment WHERE resource_ref = ?', ['i', $ref]));
        $snapshot = static fn(): array => [
            ps_query('SELECT ref, access, archive, created_by, file_checksum FROM resource WHERE ref IN (?, ?)', ['i', $ref, 'i', $private]),
            get_resource_nodes($ref), get_collection_resources($collection),
            ps_query('SELECT permissions FROM usergroup WHERE ref = ?', ['i', $group]),
        ];
        $before = $snapshot();
        $client = new Process(['node', __DIR__ . '/../Support/mcp-client.mjs']);
        $payload = compact('custom', 'custom_field', 'featured', 'fixture_comment', 'child', 'display', 'timestamp', 'collection', 'unshared', 'hidden', 'category', 'option', 'field', 'restricted', 'id', 'blocked', 'discovery', 'headers', 'callback', 'ref', 'alt', 'private', 'name', 'original')
            + ['server' => $app->url, 'digest' => hash('sha256', $large), 'screenDigest' => hash_file('sha256', $screen), 'thumbDigest' => hash_file('sha256', $thumbnail)];
        // The SDK exercises the complete catalogue over separate authenticated HTTP requests.
        $client->setTimeout(180);
        $client->setInput(json_encode($payload, JSON_THROW_ON_ERROR));
        $client->run();
        expect($client->getExitCode())->toBe(0, $client->getErrorOutput());
        expect($snapshot())->toBe($before);
        $app->configure(['show_contributed_by' => false, 'watermark_open_search' => true]);
        $reviewer = new Process(['node', __DIR__ . '/../Support/mcp-client.mjs']);
        $reviewer->setInput(json_encode(['reviewer' => true, 'headers' => $app->signInFixtureUser($other)] + $payload, JSON_THROW_ON_ERROR));
        $reviewer->run();
        expect($reviewer->getExitCode())->toBe(0, $reviewer->getErrorOutput());

        $bearer = ['Authorization: Bearer ' . $client->getOutput()];
        $audio = $fixtures->resource(1, 0);
        ps_query("UPDATE resource SET file_extension = 'wav' WHERE ref = ?", ['i', $audio]);
        $audio_file = testFixture('Audio/simple_short.mp3');
        copy($audio_file, get_resource_path($audio, true, '', true, 'mp3'));
        $media_url = '/api/mcp/file.php?ref=' . $audio . '&rendition=media';
        expect($app->request($media_url, headers: $bearer)['status'])->toBe(404);
        $app->configure(['watermark_open' => false, 'mp3_player' => true, 'ffmpeg_audio_extensions' => ['wav']]);
        $response = $app->request($media_url, headers: $bearer);
        expect($response['status'])->toBe(200)->and(hash('sha256', $response['body']))->toBe(hash_file('sha256', $audio_file));
        $file = '/api/mcp/file.php?ref=' . $ref;
        expect($app->request($file, headers: $bearer)['status'])->toBe(200);
        ps_query("UPDATE user SET session = '' WHERE ref = ?", ['i', $user]);
        expect($app->request($file, headers: $bearer)['status'])->toBe(401);
    } finally {
        $fixtures->cleanUp();
    }
})->with(static function (): array {
    $cases = ['registered client' => [false]];
    // The optional interoperability check fetches ChatGPT's real public document over verified TLS.
    if (getenv('RS_TEST_MCP_LIVE_METADATA') === '1') {
        $cases['ChatGPT client metadata'] = [true];
    }
    return $cases;
});
