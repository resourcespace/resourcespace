<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'userpermissions', 'upload_share_active', 'edit_access_for_contributor', 'rs_session', 'k',
    ]);
});

it('discards only the temporary review list of the active upload session', function () use (&$fixtures): void {
    $owner = (int) $GLOBALS['userref'];
    $id = generateRandomTestID(16);
    $other_owner = $fixtures->user('other_' . $id);
    $destination = $fixtures->collection($owner, 'Destination ' . $id);
    $resource = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $destination))->toBeTrue();

    $GLOBALS['upload_share_active'] = $destination;
    $session = random_int(1, 1000000000);
    $GLOBALS['rs_session'] = $session;
    $review = $fixtures->collection(
        $owner,
        'Review ' . $id,
        cant_delete: 1,
        extraparams: ['type' => COLLECTION_TYPE_SHARE_UPLOAD]
    );
    $ordinary = $fixtures->collection($owner, 'Ordinary ' . $id);
    $other = $fixtures->collection(
        $other_owner,
        'Other review ' . $id,
        cant_delete: 1,
        extraparams: ['type' => COLLECTION_TYPE_SHARE_UPLOAD]
    );
    expect(add_resource_to_collection($resource, $review))->toBeTrue();
    $GLOBALS['k'] = generateSecureKey(16);
    $GLOBALS['rs_session'] = $session + 1;
    expect(cleanup_upload_review_collection($review))->toBeFalse();
    $GLOBALS['rs_session'] = $session;
    expect(delete_collection($review))->toBeFalse()
        ->and(cleanup_upload_review_collection($destination))->toBeFalse()
        ->and(cleanup_upload_review_collection($ordinary))->toBeFalse()
        ->and(cleanup_upload_review_collection($other))->toBeFalse()
        ->and(cleanup_upload_review_collection($review))->toBeTrue()
        ->and(get_collection($review))->toBeFalse()
        ->and(get_collection_resources($review))->toBeEmpty()
        ->and(get_collection_resources($destination))->toBe([$resource])
        ->and(get_collection($ordinary))->not->toBeFalse();
});

it('confines contributor edits and original replacement to the upload collection', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $owner = $fixtures->user('uploadscope' . $id, 3);
    $inside = $fixtures->resource(1, 0, $owner);
    $outside = $fixtures->resource(1, 0, $owner);
    $collection = $fixtures->collection($owner, 'Upload scope ' . $id);
    expect(add_resource_to_collection($inside, $collection))->toBeTrue();

    $original_user = (int) $GLOBALS['userref'];
    $fixtures->onCleanup(static function () use ($original_user): void {
        setup_user(get_user($original_user));
    });
    setup_user(get_user($owner));
    $GLOBALS['edit_access_for_contributor'] = true;
    $GLOBALS['upload_share_active'] = $collection;
    expect(get_edit_access($inside))->toBeTrue()
        ->and(resource_file_replace_allowed($inside))->toBeTrue()
        ->and(get_edit_access($outside))->toBeFalse()
        ->and(resource_file_replace_allowed($outside))->toBeFalse();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('requires share permission and collection upload access to create a link', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $owner = $fixtures->user('uploadowner' . $id);
    $other = $fixtures->user('uploadother' . $id);
    $own = get_collection($fixtures->collection($owner, 'Own upload collection ' . $id));
    $foreign = get_collection($fixtures->collection($other, 'Other upload collection ' . $id));
    setup_user(get_user($owner));

    $GLOBALS['userpermissions'] = ['s', 'a', 'c', 'd'];
    expect(can_share_upload_link($foreign))->toBeTrue();
    $GLOBALS['userpermissions'] = ['s', 'exup', 'c', 'd'];
    expect(can_share_upload_link($foreign))->toBeFalse()->and(can_share_upload_link($own))->toBeTrue();
    $GLOBALS['userpermissions'] = ['s', 'c', 'd'];
    expect(can_share_upload_link($own))->toBeFalse();
});

it('issues TUS tokens only for upload-enabled collection shares', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $owner = $fixtures->user('upload_token_owner_' . $id, 3);
    $resource = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    $collection = $fixtures->collection($owner, 'Upload token collection ' . $id);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $expires = date('Y-m-d', strtotime('+3 days'));
    $read_key = generate_collection_access_key($collection, 0, '', RESOURCE_ACCESS_FULL, $expires);
    $upload_keys = create_upload_link($collection, ['usergroup' => 3, 'user' => $owner, 'expires' => $expires]);
    expect($read_key)->toBeString()->and($upload_keys)->toBeArray();
    $upload_key = $upload_keys[0];
    $fixtures->onCleanup(static function () use ($collection, $read_key, $upload_key): void {
        delete_collection_access_key($collection, $read_key);
        delete_collection_access_key($collection, $upload_key);
    });
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $headers = $server->sessionHeaders('');
    $url = '/pages/upload_batch.php?collection_add=' . $collection . '&k=';
    $read_page = $server->request($url . rawurlencode($read_key), headers: $headers);
    expect($read_page['body'])->not->toContain('uppy-auth-token');
    $read_edit = $server->request(
        '/pages/edit.php?ref=' . $outside . '&upload_share_active=' . $collection . '&k=' . rawurlencode($read_key),
        headers: $headers
    );
    expect($read_edit['body'])->not->toContain('id="mainform"');
    $upload_page = $server->request($url . rawurlencode($upload_key), headers: $headers);
    expect($upload_page['status'])->toBe(200)
        ->and($upload_page['body'])->toContain('uppy-auth-token');

    $edit_url = '/pages/edit.php?upload_share_active=' . $collection . '&k=' . rawurlencode($upload_key);
    $inside_edit = $server->request($edit_url . '&ref=' . $resource, headers: $headers);
    $outside_edit = $server->request($edit_url . '&ref=' . $outside, headers: $headers);
    expect($inside_edit['body'])->toContain('id="mainform"')
        ->and($outside_edit['body'])->not->toContain('id="mainform"');

    $forged_headers = array_map(
        static fn (string $header): string => str_starts_with($header, 'Cookie:')
            ? $header . '; upload_share_active=' . $outside
            : $header,
        $headers
    );
    $forged_edit = $server->request($edit_url . '&ref=' . $outside, headers: $forged_headers);
    expect($forged_edit['body'])->not->toContain('id="mainform"');

    $owned_inside = $fixtures->resource(1, 0, $owner);
    $owned_outside = $fixtures->resource(1, 0, $owner);
    expect(add_resource_to_collection($owned_inside, $collection))->toBeTrue();
    $server->configure(['edit_access_for_contributor' => true]);
    $contributor_inside = $server->request($edit_url . '&ref=' . $owned_inside, headers: $headers);
    $contributor_outside = $server->request($edit_url . '&ref=' . $owned_outside, headers: $headers);
    expect($contributor_inside['body'])->toContain('id="mainform"')
        ->and($contributor_outside['body'])->not->toContain('id="mainform"');

    $read_only_with_cookie = $server->request(
        '/pages/edit.php?ref=' . $owned_outside . '&k=' . rawurlencode($read_key),
        headers: array_map(
            static fn (string $header): string => str_starts_with($header, 'Cookie:')
                ? $header . '; upload_share_active=' . $collection
                : $header,
            $headers
        )
    );
    expect($read_only_with_cookie['body'])->not->toContain('id="mainform"');
});

it('checks upload share ownership and purges only expired shares in scope', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $owner = $fixtures->user('shareowner' . $id);
    $other = $fixtures->user('shareother' . $id);
    $own = $fixtures->collection($owner, 'Own upload shares ' . $id);
    $foreign = $fixtures->collection($other, 'Other upload shares ' . $id);
    $group = (int) $GLOBALS['usergroup'];
    $future = date('Y-m-d', strtotime('+3 days'));
    $first = create_upload_link($own, ['usergroup' => $group, 'user' => $owner, 'expires' => $future]);
    $second = create_upload_link($own, ['usergroup' => $group, 'user' => $owner, 'expires' => $future]);
    $third = create_upload_link($foreign, ['usergroup' => $group, 'user' => $other, 'expires' => $future]);
    expect($first)->toBeArray()->and($second)->toBeArray()->and($third)->toBeArray();

    setup_user(get_user($owner));
    $GLOBALS['userpermissions'] = ['s', 'c', 'd'];
    expect(can_edit_upload_share($own, $first[0]))->toBeTrue()
        ->and(can_edit_upload_share($foreign, $third[0]))->toBeFalse();
    $GLOBALS['userpermissions'][] = 'a';
    expect(can_edit_upload_share($foreign, $third[0]))->toBeTrue();

    expect(edit_collection_external_access($third[0], -1, '', $group))->toBeTrue();
    $GLOBALS['userpermissions'] = ['s', 'c', 'd', 'ex'];
    expect(can_edit_upload_share($foreign, $third[0]))->toBeTrue();

    $filter = ['share_user' => $owner, 'share_type' => 1, 'share_collection' => $own];
    expect(get_external_shares($filter))->toHaveCount(2);
    expect(edit_collection_external_access($second[0], -1, date('Y-m-d', strtotime('-3 days')), $group))
        ->toBeTrue();
    expect((int) purge_expired_shares($filter))->toBe(1);
    expect(array_column(get_external_shares($filter), 'access_key'))->toBe([$first[0]]);
});

it('lists resource and collection shares and filters the management table', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $admin = $fixtures->user('shareadmin' . $id, 3);
    $owner = $fixtures->user('shareowner' . $id, 3);
    $group = $fixtures->group('External readers ' . $id, 's,g');
    $ref = $fixtures->resource(1, 0);
    $collection = $fixtures->collection($owner, 'Shared set ' . $id);
    expect(add_resource_to_collection($ref, $collection))->toBeTrue();
    setup_user(get_user($owner));
    $GLOBALS['userpermissions'][] = 'x';
    $resource_key = generate_resource_access_key($ref, $owner, RESOURCE_ACCESS_FULL, '', '', $group);
    $fixtures->onCleanup(static fn () => delete_resource_access_key($ref, $resource_key));
    $collection_key = generate_collection_access_key($collection, 0, '', RESOURCE_ACCESS_FULL, '', $group);
    $upload = create_upload_link($collection, ['usergroup' => 3, 'user' => $admin, 'expires' => date('Y-m-d', strtotime('+3 days'))]);
    expect($resource_key)->toBeString()->and($collection_key)->toBeString()->and($upload)->toBeArray();
    $all = [$resource_key, $collection_key, $upload[0]];
    expect(array_unique($all))->toHaveCount(3);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($admin);
    foreach (
        [
        [[], $all],
        [['share_collection' => $collection], [$collection_key, $upload[0]]],
        [['share_group' => $group], [$resource_key, $collection_key]],
        [['share_user' => $owner], [$resource_key, $collection_key]],
        [['share_type' => 1], [$upload[0]]],
        [['share_type' => 0], [$resource_key, $collection_key]],
        ] as [$filter, $expected]
    ) {
        $page = $server->request('/pages/manage_external_shares.php?' . http_build_query($filter + ['per_page' => 99999]), headers: $headers);
        expect($page['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        foreach ($all as $key) {
            expect($xpath->query("//tr[@id='access_key_{$key}']")->length)->toBe((int) in_array($key, $expected, true));
        }
    }
});

it('blocks foreign upload link creation at the form and helper', function () use (&$fixtures): void {
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Upload links ' . $id, 's,g,f*,c,exup');
    $owner = $fixtures->user('shares_' . $id, $group);
    $other = $fixtures->user('other_' . $id, $group);
    $own = $fixtures->collection($owner, 'Mine ' . $id);
    $foreign = $fixtures->collection($other, 'Private ' . $id);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'share_password_required' => false]);
    $headers = $server->signInFixtureUser($owner);
    $path = '/pages/share_upload.php?share_collection=';
    $form = $server->request($path . $own, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="shareuploadform"]');
    $payload = ['shareexpires' => date('Y-m-d', strtotime('+3 days')), 'usergroup' => $group] + $fields;
    $denied = $server->request($path . $foreign, headers: $headers);
    expect($denied['status'])->toBe(403)->and($denied['body'])->not->toContain('Private ' . $id)
        ->and($server->request($path . $foreign, $payload, $headers)['status'])->toBe(403)
        ->and($server->request($path . $own . '&submitted=true', headers: $headers)['status'])->toBe(405);
    setup_user(get_user($owner));
    expect(create_upload_link($foreign, ['usergroup' => $group, 'expires' => $payload['shareexpires']]))->toBeString()
        ->and(ps_query('SELECT collection FROM external_access_keys WHERE collection = ?', ['i', $foreign]))
        ->toBeEmpty();
    $server->request($path . $own, $payload, $headers);
    expect(ps_query('SELECT collection FROM external_access_keys WHERE collection = ?', ['i', $own]))->toHaveCount(1);
});
