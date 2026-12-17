<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
$server = null;
beforeEach(function () use (&$fixtures, &$server): void {
    $fixtures = new IntegrationFixtures();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'collection_commenting' => true]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures->cleanUp();
});

it('separates feedback permission from featured thumbnail management', function () use (&$fixtures, &$server): void {
    $id = generateRandomTestID(10);
    $manager = $fixtures->user('manager' . $id, $fixtures->group('Managers ' . $id, 's,g,f*,j*,h'));
    $reader = $fixtures->user('reader' . $id, $fixtures->group('Readers ' . $id, 's,g,f*,j*'));
    $collection = $fixtures->collection($manager, 'Feedback ' . $id, extraparams: ['type' => COLLECTION_TYPE_FEATURED]);
    $ref = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($ref, $collection))->toBeTrue();
    $owner = $server->signInFixtureUser($manager);
    $viewer = $server->signInFixtureUser($reader);
    $url = "/pages/collection_comment.php?ref={$ref}&collection={$collection}";
    $form = static function (array $headers) use ($server, $url): array {
        $response = $server->request($url, headers: $headers);
        expect($response['status'])->toBe(200);
        return LocalTestServer::hiddenFields($response['body'], '//form[contains(@action,"collection_comment.php")]');
    };
    $fields = $form($owner);
    $save = $server->request($url, ['comment' => 'Initial', 'use_as_theme_thumbnail' => 'yes'] + $fields, $owner);
    expect($save['status'])->toBe(302)
        ->and((int) get_collection_resource_comment($ref, $collection)['use_as_theme_thumbnail'])->toBe(1);

    $session = ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $reader], '');
    $fields[$GLOBALS['CSRF_token_identifier']] = generateCSRFToken($session, 'collection_comment');
    $post = ['comment' => 'Unauthorised', 'rating' => '5'] + $fields;
    expect($server->request($url, $post, $viewer)['status'])->toBe(403)
        ->and(get_collection_resource_comment($ref, $collection)['comment'])->toBe('Initial');

    ps_query('INSERT INTO user_collection (collection, user, request_feedback) VALUES (?, ?, 1)', [
        'i', $collection, 'i', $reader,
    ]);
    $feedback = ['comment' => 'Feedback', 'rating' => '3'] + $form($viewer);
    expect($server->request($url, $feedback, $viewer)['status'])->toBe(302);
    $data = get_collection_resource_comment($ref, $collection);
    expect($data['comment'])->toBe('Feedback')->and((int) $data['rating'])->toBe(3)
        ->and((int) $data['use_as_theme_thumbnail'])->toBe(1);
    expect($server->request($url, $form($owner), $owner)['status'])->toBe(302);
    expect($server->request($url, ['use_as_theme_thumbnail' => 'yes'] + $feedback, $viewer)['status'])->toBe(302)
        ->and((int) get_collection_resource_comment($ref, $collection)['use_as_theme_thumbnail'])->toBe(0);

    $server->configure(['baseurl' => $server->url, 'collection_commenting' => false]);
    expect($server->request($url, $post, $viewer)['status'])->toBe(403)
        ->and(get_collection_resource_comment($ref, $collection)['comment'])->toBe('Feedback');
});

it('binds comments and replies to one authorised target', function () use (&$fixtures, &$server): void {
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Commenters ' . $id, 's,g,f*');
    $owner = $fixtures->user('owner' . $id, $group);
    $viewer = $fixtures->user('viewer' . $id, $group);
    $ref = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    $private = $fixtures->collection($owner, 'Private ' . $id, ref: get_collection($ref) ? 0 : $ref);
    $fixtures->onCleanup(static function () use ($ref, $other, $private): void {
        ps_query('DELETE FROM comment WHERE resource_ref IN (?, ?) OR collection_ref = ?', [
            'i', $ref, 'i', $other, 'i', $private,
        ]);
    });
    ps_query('INSERT INTO comment (collection_ref, body) VALUES (?, ?)', ['i', $private, 's', 'Private thread']);
    ps_query('INSERT INTO comment (resource_ref, body) VALUES (?, ?)', ['i', $other, 's', 'Other thread']);
    $parent = sql_insert_id();
    $headers = $server->signInFixtureUser($viewer);
    $collection_url = "/pages/ajax/comments_handler.php?collection_mode=true&ref={$private}";
    $denied = $server->request($collection_url, headers: $headers);
    expect($denied['status'])->toBe(403)->and($denied['body'])->not->toContain('Private thread');
    $allowed = $server->request($collection_url, headers: $server->signInFixtureUser($owner));
    expect($allowed['body'])->toContain('Private thread');

    $url = '/pages/ajax/comments_handler.php?ref=' . $ref;
    $form = $server->request($url, headers: $headers);
    $fields = LocalTestServer::hiddenFields($form['body'], '//div[@id="comment_form"]/form');
    foreach ([['collection_ref' => $private], ['ref_parent' => $parent], ['resource_ref' => $other]] as $target) {
        $server->request($url, $target + ['body' => 'Wrong target'] + $fields, $headers);
    }
    expect(ps_value('SELECT COUNT(*) AS value FROM comment WHERE body = ?', ['s', 'Wrong target'], -1))->toBe(0);
    $submitted = $server->request($url, ['body' => 'Visible thread'] + $fields, $headers);
    expect($submitted['body'])->toContain('Visible thread');
    $flag = LocalTestServer::hiddenFields($submitted['body'], '//form[input[@name="comment_flag_ref"]]');
    expect($flag['resource_ref'])->toBe((string) $ref)->and($flag['collection_ref'])->toBe('');
    $root = ps_value('SELECT ref AS value FROM comment WHERE resource_ref = ?', ['i', $ref], 0);
    ps_query('INSERT INTO comment (resource_ref, ref_parent, body) VALUES (?, ?, ?)', [
        'i', $other, 'i', $root, 's', 'Mismatched child',
    ]);
    $reply = $server->request($url, ['body' => 'Allowed reply', 'ref_parent' => $root] + $fields, $headers);
    expect($reply['body'])->toContain('Allowed reply')->not->toContain('Mismatched child');
});
