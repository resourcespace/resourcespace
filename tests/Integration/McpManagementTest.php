<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

require_once dirname(__DIR__, 2) . '/include/mcp_functions.php';

it('scopes account and administrative reporting to the current administrator', function (): void {
    $fixtures = new IntegrationFixtures(['userpermissions']);
    try {
        $GLOBALS['userpermissions'] = ['a', 'u', 't', 'R', 'Ra', 's', 'g', 'f*'];
        $group = $fixtures->group('MCP directory', 's,g,f*');
        $account = $fixtures->user('mcp' . generateRandomTestID(10), $group);
        $users = mcp_management_read('search_users', ['group' => $group, 'account' => $account])['structuredContent'];
        expect($users['total'])->toBe(1)->and((int) $users['rows'][0]['ref'])->toBe($account)
            ->and($users['rows'][0])->not->toHaveKeys(['password', 'email', 'session', 'comments']);
        $counts = mcp_management_read('get_user_statistics', ['group' => $group])['structuredContent'];
        expect((int) $counts['rows'][0]['accounts'])->toBe(1);
        foreach (['get_user_groups', 'get_resource_requests', 'get_storage_statistics', 'list_reports'] as $tool) {
            expect(mcp_management_read($tool, [])['structuredContent'])->toHaveKeys(['total', 'rows']);
        }
        $stats = mcp_management_read('get_activity_statistics', ['date_from' => '2020-12-01', 'date_to' => '2020-12-31']);
        expect($stats['structuredContent']['unit'])->toBe('recorded_events');
        $logins = mcp_management_read('get_activity_statistics', ['date_from' => '2020-12-01',
            'date_to' => '2020-12-31', 'group_by' => 'account', 'metric' => 'logins']);
        expect($logins['structuredContent']['unit'])->toBe('recorded_login_events');
        ps_query(
            "INSERT INTO daily_stat (year, month, day, activity_type, object_ref, count, usergroup)
            VALUES (2020, 12, 10, 'User session', ?, 3, ?), (2020, 12, 11, 'User session', ?, 4, ?)",
            ['i', $account, 'i', $group, 'i', $account, 'i', $group]
        );
        $fixtures->onCleanup(static fn() => ps_query('DELETE FROM daily_stat WHERE usergroup = ?', ['i', $group]));
        $active = mcp_management_read('get_activity_statistics', ['group' => $group, 'metric' => 'active_users',
            'date_from' => '2020-12-01', 'date_to' => '2020-12-31'])['structuredContent'];
        expect($active['rows'][0]['accounts'])->toBe(1)->and($active['unit'])->toBe('distinct_session_accounts');
        expect(fn() => mcp_management_read('get_activity_statistics', ['date_from' => '2010-01-01', 'date_to' => '2020-01-01']))
            ->toThrow(DomainException::class);
        expect(fn() => mcp_event_dates(['date_from' => '']))->toThrow(DomainException::class);
        $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
        expect(mcp_management_read('search_users', ['account' => $account])['structuredContent']['error']['code'])
            ->toBe('permission_denied');
    } finally {
        $fixtures->cleanUp();
    }
});

it('returns only authorised native rights records and minimises consent information', function (): void {
    $fixtures = new IntegrationFixtures(['plugins', 'userpermissions']);
    try {
        $GLOBALS['userpermissions'] = ['a', 't', 's', 'g', 'f*', 'cm', 'lm'];
        foreach (['licensemanager', 'consentmanager'] as $plugin) {
            CheckDBStruct(dirname(__DIR__, 2) . '/plugins/' . $plugin . '/dbstruct');
            $GLOBALS['plugins'][] = $plugin;
        }
        ps_query(
            "INSERT INTO consent (name, email, consent_usage, expires) VALUES (?, ?, ?, '2000-01-01')",
            ['s', 'Fixture', 's', 'private@example.invalid', 's', 'Staff training']
        );
        $consent = sql_insert_id();
        $fixtures->onCleanup(static fn() => ps_query('DELETE FROM consent WHERE ref = ?', ['i', $consent]));
        ps_query(
            "INSERT INTO license (holder, description, expires) VALUES (?, ?, '2000-01-01')",
            ['s', 'Fixture', 's', 'Internal use']
        );
        $licence = sql_insert_id();
        $fixtures->onCleanup(static fn() => ps_query('DELETE FROM license WHERE ref = ?', ['i', $licence]));
        foreach (['get_consent' => $consent, 'get_licences' => $licence] as $tool => $ref) {
            $row = mcp_management_read($tool, ['record' => $ref, 'status' => 'expired'])['structuredContent']['rows'][0];
            expect($row['status'])->toBe('expired')->and($row)->not->toHaveKeys(['email', 'notes', 'file', 'address']);
            $unlinked = mcp_management_read($tool, ['record' => $ref, 'association' => 'unlinked', 'query' => 'Fixture']);
            expect($unlinked['structuredContent']['total'])->toBe(1);
            $summary = mcp_management_read($tool, ['record' => $ref, 'result' => 'summary'])['structuredContent'];
            expect((int) $summary['rows'][0]['records'])->toBe(1);
        }
        $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
        expect(mcp_management_read('get_consent', [])['structuredContent']['error']['code'])->toBe('permission_denied');
        $GLOBALS['plugins'] = [];
        expect(mcp_management_read('get_licences', [])['structuredContent']['error']['code'])->toBe('feature_unavailable');
    } finally {
        $fixtures->cleanUp();
    }
});

it('lists stored audio previews according to download and watermark policy', function (): void {
    $fixtures = new IntegrationFixtures(['userpermissions', 'mp3_player', 'ffmpeg_audio_extensions', 'terms_download',
        'download_usage', 'watermark', 'watermark_open', 'access', 'pagename']);
    try {
        $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'w'];
        $GLOBALS['mp3_player'] = true;
        $GLOBALS['ffmpeg_audio_extensions'] = ['wav'];
        $GLOBALS['terms_download'] = $GLOBALS['download_usage'] = false;
        $GLOBALS['watermark'] = 'test';
        $GLOBALS['watermark_open'] = false;
        $ref = $fixtures->resource(1, 0);
        ps_query("UPDATE resource SET file_extension = 'wav' WHERE ref = ?", ['i', $ref]);
        $row = get_resource_data($ref, false);
        $path = get_resource_path($ref, true, '', true, 'mp3');
        copy(testFixture('Audio/simple_short.mp3'), $path);
        expect(mcp_downloadable_media_preview($row))->toBe(['size' => '', 'ext' => 'mp3']);
        $denied = mcp_management_read('get_resources', ['refs' => [$ref], 'inspection' => 'storage']);
        expect($denied['structuredContent']['error']['code'])->toBe('permission_denied');
        $GLOBALS['watermark_open'] = true;
        expect(mcp_downloadable_media_preview($row))->toBeNull();
        $GLOBALS['watermark_open'] = false;
        $GLOBALS['terms_download'] = true;
        expect(mcp_downloadable_media_preview($row))->toBeNull();
    } finally {
        $fixtures->cleanUp();
    }
});

it('counts and pages only accessible vector candidates after applying the similarity threshold', function (): void {
    require_once dirname(__DIR__, 2) . '/include/api_bindings.php';
    $fixtures = new IntegrationFixtures(['userpermissions']);
    try {
        $source = $fixtures->resource(1, 0);
        $visible = $fixtures->resource(1, 0);
        $secret = $fixtures->resource(1, 0);
        $weak = $fixtures->resource(1, 0);
        expect(put_resource_data($secret, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
        $group = $fixtures->group('MCP similarity viewer', 's,g,f*');
        $viewer = $fixtures->user('viewer' . generateRandomTestID(10), $group);
        $custom = $fixtures->resource(1, 0);
        expect(put_resource_data($custom, ['access' => RESOURCE_ACCESS_RESTRICTED]))->toBeTrue();
        ps_query('INSERT INTO resource_custom_access (resource, user, access) VALUES (?, ?, ?)',
            ['i', $custom, 'i', $viewer, 'i', RESOURCE_ACCESS_CONFIDENTIAL]);
        $fixtures->onCleanup(static fn() => ps_query('DELETE FROM resource_custom_access WHERE resource = ?', ['i', $custom]));
        setup_user(get_user($viewer));
        $native = mcp_native_search('!list' . $visible . ':' . $custom, '', 'resourceid', 0, 0, 1, 'asc');
        expect($native['total'])->toBe(1)->and((int) $native['data'][0]['ref'])->toBe($visible);
        unset($GLOBALS['resource_access_cache'][$secret]);
        get_resource_data($secret, false);
        expect((int) get_resource_access($secret))->toBe(RESOURCE_ACCESS_CONFIDENTIAL);
        $candidates = [
            ['resource' => $source, 'score' => 1], ['resource' => $secret, 'score' => 0.99],
            ['resource' => $visible, 'score' => 0.95], ['resource' => $weak, 'score' => 0.3],
        ];
        $page = mcp_visible_vector_matches($candidates, ['ref' => $source, 'limit' => 1], 0.9, 100)['structuredContent'];
        expect($page['total'])->toBe(1)->and(array_column($page['rows'], 'ref'))->toBe([$visible]);
        $beyond = mcp_visible_vector_matches($candidates, ['ref' => $source, 'offset' => 1], 0.9, 100)['structuredContent'];
        expect($beyond['total'])->toBe(1)->and($beyond['rows'])->toBe([]);
    } finally {
        $fixtures->cleanUp();
    }
});
