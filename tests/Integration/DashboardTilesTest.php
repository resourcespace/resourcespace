<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/dash_functions.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['userpermissions']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('isolates personal tiles and persists ordering and deletion of shared tiles', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $a = $fixtures->user("dashtile_a_{$id}");
    $b = $fixtures->user("dashtile_b_{$id}");
    $personal = create_dash_tile('pages/dash_tile.php?search=test', '', "Personal {$id}", 0, false, 90, false);
    expect($personal)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_dash_tile($personal, true, true));
    add_user_dash_tile($a, $personal, 90, false);
    $GLOBALS['userpermissions'] = [];
    expect(can_edit_tile($personal, 0, $a))->toBeTrue()
        ->and(can_edit_tile($personal, 0, $b))->toBeFalse()
        ->and(can_edit_tile($personal, 1, $a))->toBeFalse();

    $shared = create_dash_tile('pages/dash_tile.php?search=all', '', "Shared {$id}", 0, true, 20, false);
    expect($shared)->toBeInt();
    $fixtures->onCleanup(static fn () => delete_dash_tile($shared, true, true));
    $membership = static fn (int $user): array => ps_array(
        'SELECT dash_tile AS value FROM user_dash_tile WHERE user = ? ORDER BY order_by',
        ['i', $user]
    );
    expect($membership($a))->toContain($shared, $personal)
        ->and($membership($b))->toContain($shared)->not->toContain($personal);

    reorder_user_dash($a);
    $order = $membership($a);
    expect(array_search($shared, $order, true))->toBeLessThan(array_search($personal, $order, true));
    $positions = ps_array(
        'SELECT order_by AS value FROM user_dash_tile WHERE user = ? ORDER BY order_by',
        ['i', $a]
    );
    expect(array_map('intval', $positions))->toBe(range(10, count($positions) * 10, 10));

    delete_dash_tile($shared);
    expect(ps_value('SELECT ref AS value FROM dash_tile WHERE ref = ?', ['i', $shared], null))->toBeNull()
        ->and($membership($a))->toContain($personal)->not->toContain($shared)
        ->and($membership($b))->not->toContain($shared)
        ->and(can_edit_tile($personal, 0, $a))->toBeTrue();
});

it('confines tile rendering and deletion to its dashboard audience', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Tile audience ' . $id, 's,g');
    $owner = $fixtures->user('tileowner' . $id, $group);
    $other = $fixtures->user('tileother' . $id, $group);
    $admin = $fixtures->user('tileadmin' . $id, 3);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'home_dash' => true, 'managed_home_dash' => false]);

    $url = 'pages/ajax/dash_tile.php?tltype=ftxt&tlstyle=ftxt'
        . '&extra=</script><svg onload="globalThis.rsTileProbe=true">';
    $private = create_dash_tile($url, '', 'Private ' . $id, 0, false, 10, false, 'Private text');
    $fixtures->onCleanup(static fn () => delete_dash_tile($private, true, true));
    add_user_dash_tile($owner, $private, 10, false);

    $owner_headers = $server->signInFixtureUser($owner);
    $other_headers = $server->signInFixtureUser($other);
    $admin_headers = $server->signInFixtureUser($admin);
    $path = '/pages/ajax/dash_tile.php?tltype=ftxt&tlstyle=ftxt&tile=' . $private;
    $denied = $server->request($path, headers: $other_headers);
    expect($denied['status'])->toBe(403)
        ->and($denied['body'])->not->toContain('Private text');

    foreach ([$owner_headers, $admin_headers] as $headers) {
        $rendered = $server->request($path, headers: $headers);
        expect($rendered['body'])->toContain('Private text')
            ->not->toContain('</script><svg');
    }

    $token = static fn (int $user): array => [
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken(
            ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], ''),
            'deleteDefaultDashTile'
        ),
    ];
    $forbidden_delete = $server->request(
        '/pages/ajax/dash_tile.php',
        ['tile' => $private, 'delete' => 'true'] + $token($other),
        $other_headers
    );
    expect($forbidden_delete['status'])->toBe(403)
        ->and(get_tile($private))->not->toBeFalse();

    $shared = create_dash_tile('pages/ajax/dash_tile.php?tltype=ftxt', '', 'Shared ' . $id, 0, true, 20, false);
    $fixtures->onCleanup(static fn () => delete_dash_tile($shared, true, true));
    $forbidden_shared_delete = $server->request(
        '/pages/ajax/dash_tile.php',
        ['tile' => $shared, 'delete' => 'true'] + $token($owner),
        $owner_headers
    );
    expect($forbidden_shared_delete['status'])->toBe(403)
        ->and(get_tile($shared))->not->toBeFalse();

    $protected = create_dash_tile(
        'pages/ajax/dash_tile.php?tltype=ftxt',
        '',
        'Protected ' . $id,
        0,
        false,
        30,
        false,
        '',
        0
    );
    $fixtures->onCleanup(static fn () => delete_dash_tile($protected, true, true));
    add_user_dash_tile($owner, $protected, 30, false);
    $protected_delete = $server->request(
        '/pages/ajax/dash_tile.php',
        ['tile' => $protected, 'delete' => 'true'] + $token($owner),
        $owner_headers
    );
    expect($protected_delete['status'])->toBe(403)
        ->and(get_tile($protected))->not->toBeFalse()
        ->and((int) ps_value(
            'SELECT COUNT(*) AS value FROM user_dash_tile WHERE dash_tile = ? AND user = ?',
            ['i', $protected, 'i', $owner],
            0
        ))->toBe(1);

    $allowed_delete = $server->request(
        '/pages/ajax/dash_tile.php',
        ['tile' => $private, 'delete' => 'true'] + $token($owner),
        $owner_headers
    );
    expect($allowed_delete['body'])->toContain('Deleted ' . $private)
        ->and(get_tile($private))->toBeFalse();
});

it('canonicalises saved tile URLs while retaining ordinary query values', function (): void {
    $value = 'Report "v2" </script><svg>';
    $url = validate_build_url('pages/ajax/dash_tile.php?tltype=ftxt&extra=' . rawurlencode($value));
    expect($url)->not->toContain('<', '>');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
    expect($params['extra'])->toBe($value)
        ->and(validate_build_url('pages/ajax/dash_tile.php?tltype[]=ftxt'))->toBe('');
});

it('applies dashboard management permissions to shared and personal tile creation', function () use (&$fixtures): void {
    $suffix = generateRandomTestID(12);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'home_dash' => true, 'managed_home_dash' => false]);
    $members = [];
    foreach (['manager' => 's,g,dta', 'personal' => 's,g', 'viewer' => 's,g,dtu'] as $role => $permissions) {
        $group = $fixtures->group('Dashboard ' . $role . ' ' . $suffix, $permissions);
        $members[$role] = $fixtures->user($role . $suffix, $group);
    }
    $create = '/pages/dash_tile.php?create=true&tltype=ftxt';
    $heading = '<h1>' . escape($GLOBALS['lang']['manage_dash_tiles']) . '</h1>';
    foreach ($members as $role => $user) {
        $headers = $server->signInFixtureUser($user);
        $own = $server->request('/pages/user/user_dash_admin.php', headers: $headers);
        $default = $server->request('/pages/team/team_dash_admin.php', headers: $headers);
        $page = $server->request($create, headers: $headers);
        $managed = $role === 'manager';
        if ($managed) {
            expect($default['status'])->toBe(200)->and($default['body'])->toContain($heading);
        } else {
            expect(trim($default['body']))->toBe($GLOBALS['lang']['error-permissiondenied']);
        }
        if ($role === 'viewer') {
            expect($own['status'])->toBe(302)
                ->and($own['headers']['location'])->toContain('/pages/user/user_home.php')
                ->and(trim($page['body']))->toBe($GLOBALS['lang']['error-permissiondenied']);
            continue;
        }

        expect($own['status'])->toBe(200)->and($own['body'])->toContain($heading)
            ->and(str_contains($page['body'], 'id="all_users_true"'))->toBe($managed);
        $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="create_dash"]');
        expect($form)->toHaveKeys(['submitdashtile', $GLOBALS['CSRF_token_identifier']]);
        $title = $role . ' tile ' . $suffix;
        $fixtures->onCleanup(static function () use ($title): void {
            foreach (ps_array('SELECT ref AS value FROM dash_tile WHERE title = ?', ['s', $title]) as $tile) {
                delete_dash_tile($tile, true, true);
            }
        });
        $saved = $server->request($create, array_replace($form, [
            'title' => $title, 'freetext' => $title, 'default_order_by' => 'append',
            'tile_audience' => $managed ? 'true' : 'false',
        ]), $headers);
        expect($saved['status'])->toBe(302);
        $tiles = ps_query('SELECT ref, all_users FROM dash_tile WHERE title = ?', ['s', $title]);
        expect($tiles)->toHaveCount(1)->and((bool) $tiles[0]['all_users'])->toBe($managed);
        $assigned = array_map('intval', ps_array(
            'SELECT user AS value FROM user_dash_tile WHERE dash_tile = ?',
            ['i', $tiles[0]['ref']]
        ));
        foreach ($members as $member) {
            expect(in_array($member, $assigned, true))->toBe($managed || $member === $user);
        }
    }
});

it('rejects shared dashboard reorders outside the caller’s management scope', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $manager_group = $fixtures->group('Tile manager ' . $id, 's,g,dta');
    $other_group = $fixtures->group('Other tile manager ' . $id, 's,g,dta');
    $reader_group = $fixtures->group('Tile reader ' . $id, 's,g');
    $manager = $fixtures->user('tile_manager_' . $id, $manager_group);
    $other = $fixtures->user('other_manager_' . $id, $other_group);
    $reader = $fixtures->user('tile_reader_' . $id, $reader_group);
    $tiles = [];
    foreach ([10, 20] as $position) {
        $tile = create_dash_tile('pages/home.php', '', 'Order tile ' . $position . $id, 0, true, $position, false);
        $fixtures->onCleanup(static fn () => delete_dash_tile($tile, true, true));
        add_usergroup_dash_tile($manager_group, $tile, $position);
        $tiles[] = $tile;
    }
    [$first, $second] = $tiles;
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'home_dash' => true, 'managed_home_dash' => false]);
    $path = '/pages/ajax/dash_tile.php';
    $default_order = static fn (): int => (int) ps_value(
        'SELECT default_order_by AS value FROM dash_tile WHERE ref = ?',
        ['i', $first],
        0
    );
    $group_order = static fn (): int => (int) ps_value(
        'SELECT default_order_by AS value FROM usergroup_dash_tile WHERE usergroup = ? AND dash_tile = ?',
        ['i', $manager_group, 'i', $first],
        0
    );
    $csrf = static fn (int $user): array => [
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken(
            ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $user], ''),
            'dash_tile_reorder'
        ),
    ];

    $reader_headers = $server->signInFixtureUser($reader);
    foreach (
        [
            ['tile' => $first, 'new_index' => 20],
            ['tile' => $first, 'new_index' => 20, 'selected_user_group' => $manager_group],
        ] as $post
    ) {
        $response = $server->request($path, $post + $csrf($reader), $reader_headers);
        expect(trim($response['body']))->toBe($GLOBALS['lang']['error-permissiondenied']);
    }
    $other_headers = $server->signInFixtureUser($other);
    $wrong_group = $server->request(
        $path,
        ['tile' => $first, 'new_index' => 20, 'selected_user_group' => $manager_group] + $csrf($other),
        $other_headers
    );
    expect(trim($wrong_group['body']))->toBe($GLOBALS['lang']['error-permissiondenied'])
        ->and($default_order())->toBe(10)
        ->and($group_order())->toBe(10);

    $headers = $server->signInFixtureUser($manager);
    $default = $server->request($path, ['tile' => $first, 'new_index' => 20] + $csrf($manager), $headers);
    expect($default['body'])->toContain('Tile ' . $first)->and($default_order())->toBe(20);
    $group = $server->request(
        $path,
        ['tile' => $first, 'new_index' => 20, 'selected_user_group' => $manager_group] + $csrf($manager),
        $headers
    );
    expect($group['body'])->toContain('Tile ' . $first)->and($group_order())->toBe(20);
});
