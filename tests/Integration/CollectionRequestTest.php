<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once RESOURCESPACE_BASE_PATH . '/include/request_functions.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'lang', 'resource_request_reason_required', 'resource_type_request_emails',
        'admin_resource_access_notifications', 'custom_request_fields', 'custom_request_required',
        'themes_in_my_collections', 'userpermissions', 'user_is_anon',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('keeps an email request collection searchable to its limited requester and snapshots its members', function () use (
    &$fixtures,
): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Request readers ' . $id, 's,g,t,h,r,i,v,q,R,Ra,x,f*');
    $user = $fixtures->user('requestreader' . $id, $group);
    $original = $fixtures->collection($user, 'Request originals ' . $id);
    $first = $fixtures->resource(1, 0, $user);
    $later = $fixtures->resource(1, 0, $user);
    expect(add_resource_to_collection($first, $original))->toBeTrue();

    setup_user(get_user($user));
    $GLOBALS['resource_request_reason_required'] = false;
    $GLOBALS['resource_type_request_emails'] = [];
    $GLOBALS['admin_resource_access_notifications'] = false;
    $GLOBALS['custom_request_fields'] = 'Purpose';
    $GLOBALS['themes_in_my_collections'] = true;
    unset($GLOBALS['custom_request_required']);
    $request_name = 'Request snapshot ' . $id;
    $GLOBALS['lang']['requestcollection'] = $request_name;
    $fixtures->onCleanup(static function () use ($user, $request_name): void {
        foreach (ps_array('SELECT message AS value FROM user_message WHERE user = ?', ['i', $user]) as $id) {
            message_remove($id);
        }
        $ref = (int) ps_value('SELECT ref AS value FROM collection WHERE name = ?', ['s', $request_name], 0);
        if ($ref > 0) {
            delete_collection($ref);
        }
    });

    expect(email_collection_request($original, '', ''))->toBeTrue();
    $copy = (int) ps_value('SELECT ref AS value FROM collection WHERE name = ?', ['s', $request_name], 0);
    expect($copy)->toBeGreaterThan(0)->not->toBe($original);
    expect(add_resource_to_collection($later, $original))->toBeTrue();
    expect(get_collection_resources($original))->toEqualCanonicalizing([$first, $later])
        ->and(array_column(do_search('!collection' . $copy), 'ref'))->toBe([$first]);
});

it('fulfils a managed collection request and serves the approved originals from My Requests', function () use (
    &$fixtures,
): void {
    $id = generateRandomTestID(10);
    $manager = $fixtures->user('approving' . $id, 3);
    $reader = $fixtures->user('requesting' . $id, 6);
    $source = $fixtures->collection($reader, 'Requested originals ' . $id);
    $resources = [];
    for ($n = 0; $n < 3; $n++) {
        $ref = $fixtures->resource(1, 0, $manager, file_extension: 'txt');
        $bytes = 'Approved original ' . $id . ' ' . $n;
        expect(file_put_contents(get_resource_path($ref, true, '', true, 'txt'), $bytes))->toBe(strlen($bytes))
            ->and(put_resource_data($ref, ['access' => RESOURCE_ACCESS_RESTRICTED, 'no_file' => 0]))->toBeTrue();
        $resources[$ref] = $bytes;
    }
    [$first, $second, $later] = array_keys($resources);
    expect(add_resource_to_collection($first, $source))->toBeTrue()
        ->and(add_resource_to_collection($second, $source))->toBeTrue();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false, 'themes_in_my_collections' => true,
        'terms_download' => false, 'email_notify_usergroups' => [], 'admin_resource_access_notifications' => false,
        'email_user_notifications' => false, 'manage_request_admin' => [], 'resource_type_request_emails' => [],
    ]);
    $headers = $server->signInFixtureUser($reader);
    $staff = $server->signInFixtureUser($manager);
    $fixtures->onCleanup(static function () use ($reader, $manager): void {
        foreach (
            ps_array('SELECT DISTINCT message AS value FROM user_message WHERE user IN (?, ?)', [
            'i', $reader, 'i', $manager,
            ]) as $message
        ) {
            message_remove($message);
        }
    });

    $download = static fn (int $ref): string => '/pages/download.php?' . http_build_query(['ref' => $ref, 'ext' => 'txt']);
    expect($server->request($download($first), headers: $headers)['body'])->not->toBe($resources[$first]);
    $path = '/pages/collection_request.php';
    $form = $server->request($path . '?ref=' . $source, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[.//textarea[@name="request"]]');
    expect($fields)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $submitted = $server->request($path, $fields + ['request' => 'Publication ' . $id], $headers);
    expect($submitted['status'])->toBe(200)->and($submitted['body'])->toContain('done.php?text=resource_request');
    $request = (int) ps_value('SELECT ref AS value FROM request WHERE user = ?', ['i', $reader], 0);
    expect($request)->toBeGreaterThan(0);
    $fixtures->onCleanup(static fn () => ps_query('DELETE FROM request WHERE ref = ?', ['i', $request]));
    $row = get_request($request);
    $snapshot = $fixtures->trackCollection((int) $row['collection']);
    expect($snapshot)->not->toBe($source)
        ->and((int) $row['request_mode'])->toBe(1)
        ->and((int) $row['status'])->toBe(0)
        ->and(add_resource_to_collection($later, $source))->toBeTrue();
    $page = $server->request('/pages/requests.php', headers: $headers);
    $doc = new DOMDocument();
    $doc->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $link = (new DOMXPath($doc))->evaluate(
        'string(//tr[td[1]="' . $request . '"]//a[contains(@href,"pages/search.php?search=")]/@href)'
    );
    expect($link)->toContain(urlencode('!collection' . $snapshot));
    $results = $server->request($link, headers: $headers);
    expect($results['status'])->toBe(200);
    // DOMDocument can interpret closing tags in inline JavaScript as the end of CentralSpace.
    $markup = preg_replace('~<script\b[^>]*>.*?</script\s*>~is', '', $results['body']);
    $doc->loadHTML($markup, LIBXML_NOERROR | LIBXML_NOWARNING);
    $cards = (new DOMXPath($doc))->query('//*[@id="CentralSpace"]//*[starts-with(@id, "ResourceShell")]');
    $found = [];
    foreach ($cards as $card) {
        $found[] = $card->getAttribute('id');
    }
    expect($found)->toEqualCanonicalizing(['ResourceShell' . $first, 'ResourceShell' . $second]);

    $edit = '/pages/team/team_request_edit.php?ref=' . $request;
    $form = $server->request($edit, headers: $staff);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[input[@name="submitted"]]');
    $saved = $server->request($edit, $fields + [
        'status' => 1, 'reasonapproved' => 'Publication approved', 'expires' => '',
    ], $staff);
    expect($saved['status'])->toBe(302)->and((int) get_request($request)['status'])->toBe(1);
    foreach ([$first, $second] as $ref) {
        $delivered = $server->request($download($ref), headers: $headers);
        expect($delivered['status'])->toBe(200)->and($delivered['body'])->toBe($resources[$ref]);
    }
    expect($server->request($download($later), headers: $headers)['body'])->not->toBe($resources[$later])
        ->and(get_custom_access_user($later, $reader))->toBeFalse();
});
