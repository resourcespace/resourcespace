<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\decode_edit_mask;

require_once RESOURCESPACE_BASE_PATH . '/plugins/openai_image_edit/include/openai_image_edit_functions.php';

$fixtures = null;
$server = null;
beforeEach(function () use (&$fixtures, &$server): void {
    $fixtures = new IntegrationFixtures();
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
});
afterEach(function () use (&$fixtures): void {
    $fixtures->cleanUp();
});

it('checks location and media permissions for readers and anonymous sessions', function () use (
    &$fixtures,
    &$server,
): void {
    $fixtures->plugin('video_bookend');
    $fixtures->plugin('pdf_split');
    $name = 'georeader' . generateRandomTestID(10);
    $group = $fixtures->group('Map ' . $name, 's,g,f*');
    $reader = $fixtures->user($name, $group);
    $guest = $fixtures->user('guest' . $name, $group);
    ps_query('UPDATE user SET approved = 1 WHERE ref = ?', ['i', $guest]);
    $server->configure(['baseurl' => $server->url, 'anonymous_login' => 'guest' . $name, 'allow_share' => true]);
    $private = $fixtures->resource(3, 0, file_extension: 'mp4');
    $pdf = $fixtures->resource(1, 0, file_extension: 'pdf');
    $public = $fixtures->resource(1, 0);
    foreach ([$private, $pdf, $public] as $ref) {
        ps_query('UPDATE resource SET geo_lat = ?, geo_long = ?, access = ? WHERE ref = ?', [
            'd', 51.2468, 'd', -1.1234, 'i', $ref === $public ? RESOURCE_ACCESS_FULL : RESOURCE_ACCESS_CONFIDENTIAL,
            'i', $ref,
        ]);
    }

    $path = '/pages/ajax/geolocation_loader.php?ref=';
    $guest_headers = $server->sessionHeaders('');
    foreach ([$server->signInFixtureUser($reader), $guest_headers] as $headers) {
        $denied = $server->request($path . $private, headers: $headers);
        expect($denied['status'])->toBe(403)->and($denied['body'])->not->toContain('51.2468');
        $allowed = $server->request($path . $public, headers: $headers);
        expect($allowed['status'])->toBe(200)->and($allowed['body'])->toContain('51.2468');
        $urls = ['video_bookend/pages/bookend.php?ref=' . $private, 'pdf_split/pages/pdf_split.php?ref=' . $pdf];
        foreach ($urls as $url) {
            expect($server->request('/plugins/' . $url, headers: $headers)['status'])->toBe(403);
        }
    }

    $key = generate_resource_access_key($private, $GLOBALS['userref'], RESOURCE_ACCESS_FULL, '', '');
    $fixtures->onCleanup(static fn () => delete_resource_access_key($private, $key));
    $shared = $server->request($path . $private . '&k=' . urlencode($key), headers: $guest_headers);
    expect($shared['status'])->toBe(200)->and($shared['body'])->toContain('51.2468')
        ->and($server->request($path . $pdf . '&k=' . urlencode($key), headers: $guest_headers)['status'])->toBe(403);
});

it('polls only the current user’s existing progress files without creating any', function () use (
    &$fixtures,
    &$server,
): void {
    $id = generateRandomTestID(12);
    $reader = $fixtures->user('poll' . $id, 3);
    $headers = $server->signInFixtureUser($reader);
    $server->configure(['baseurl' => $server->url, 'anonymous_login' => null]);
    $job = "rs_{$reader}_{$id}";
    $dir = get_temp_dir() . '/' . md5($job);
    $fixtures->onCleanup(static fn () => is_dir($dir) && rcRmdir($dir));
    $path = '/pages/ajax/collection_download_progress.php?id=' . $id . '&user=';
    $server->request($path . $reader, headers: $server->sessionHeaders(''));
    $server->request($path . $reader, headers: $headers);
    clearstatcache();
    expect(is_dir($dir))->toBeFalse();
    file_put_contents(get_temp_dir(false, $job) . '/progress_file.txt', 'nothing_to_download');
    expect($server->request($path . $reader, headers: $headers)['body'])->toBe('nothing_to_download')
        ->and($server->request($path . ($reader + 1), headers: $headers)['status'])->toBe(403);
});

it('validates PNG masks before generation and applies editor permissions first', function () use (
    &$fixtures,
    &$server,
): void {
    $fixtures->plugin('openai_gpt');
    $fixtures->plugin('openai_image_edit');
    $server->configure(['baseurl' => $server->url]);
    $id = generateRandomTestID(12);
    $ref = $fixtures->resource(1, 0);
    $path = '/plugins/openai_image_edit/pages/edit.php?ref=' . $ref;
    foreach (['s,g,f*' => 403, 's,g,f*,e0' => 400] as $permissions => $status) {
        $group = $fixtures->group("Image {$status} {$id}", $permissions);
        $user = $fixtures->user("image{$status}{$id}", $group);
        $session = generateSecureKey(32);
        ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
            's', $session, 'i', $user,
        ]);
        $response = $server->request($path, [
            'mask' => 'invalid',
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'openai_image_edit'),
        ], $server->sessionHeaders($session));
        expect($response['status'])->toBe($status);
    }
    $prefix = 'data:image/png;base64,';
    expect(decode_edit_mask($prefix . str_repeat('A', 6 * 1024 * 1024 + 1)))->toBeFalse()
        ->and(decode_edit_mask($prefix . '%%%'))->toBeFalse()
        ->and(decode_edit_mask($prefix . base64_encode("\x89PNG\r\n\x1a\n")))->toBeFalse();
    foreach ([[1024, 1], [1, 1025], [1025, 1]] as [$width, $height]) {
        ob_start();
        imagepng(imagecreatetruecolor($width, $height));
        $mask = decode_edit_mask($prefix . base64_encode(ob_get_clean()));
        expect($mask instanceof GdImage)->toBe(max($width, $height) <= 1024);
    }
});

it('reassigns resources only through a valid workflow deletion form with a real destination', function () use (
    &$fixtures,
    &$server,
): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/rse_workflow/rse_workflow_functions.php';
    $fixtures->coreFeature('rse_workflow');
    $server->configure(['baseurl' => $server->url, 'rse_workflow' => true]);
    $admin = $fixtures->user('workflow_' . generateRandomTestID(12), 3);
    $headers = $server->signInFixtureUser($admin);
    $code = max(100, (int) ps_value('SELECT MAX(code) AS value FROM archive_states', [], 0) + 1);
    expect(rse_workflow_create_state(['code' => $code, 'name' => 'Temporary workflow']))->toBeArray();
    clear_query_cache('workflow');
    $fixtures->onCleanup(static function () use ($code): void {
        ps_query('DELETE FROM archive_states WHERE code = ?', ['i', $code]);
        clear_query_cache('workflow');
    });
    $resource = $fixtures->resource(1, $code);
    $path = '/pages/rse_workflow/edit_workflow_states.php';
    $page = $server->request($path, headers: $headers);
    $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="form_delete_state"]');
    $params = ['delete' => $code, 'deletenewstate' => 0];
    expect($server->request($path . '?' . http_build_query($params), headers: $headers)['status'])->toBe(405)
        ->and($server->request($path, $params, $headers)['status'])->toBe(400);
    foreach ([$code, $code + 100] as $invalid) {
        $server->request($path, ['deletenewstate' => $invalid] + $params + $form, $headers);
        expect((int) get_resource_data($resource, false)['archive'])->toBe($code);
    }
    $response = $server->request($path, $params + $form, $headers);
    expect($response['status'])->toBe(200)
        ->and((int) get_resource_data($resource, false)['archive'])->toBe(0)
        ->and(ps_query('SELECT ref FROM archive_states WHERE code = ?', ['i', $code]))->toBeEmpty();
});

it('sends one restore request for a visible offline resource and denies ineligible requests', function () use (
    &$fixtures,
    &$server,
): void {
    $fixtures->plugin('offline_archive');
    CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/offline_archive/dbstruct');
    $id = generateRandomTestID(10);
    $reader = $fixtures->user('restore_' . $id, $fixtures->group('Restore ' . $id, 's,g,f*'));
    $archive = $fixtures->resource(1, 2);
    $active = $fixtures->resource(1, 0);
    $private = $fixtures->resource(1, 2);
    expect(put_resource_data($private, ['access' => RESOURCE_ACCESS_CONFIDENTIAL]))->toBeTrue();
    $outbox = tempnam(sys_get_temp_dir(), 'rs-restore-');
    $fixtures->onCleanup(static fn () => try_unlink($outbox));
    $server->configure(['baseurl' => $server->url, 'rs_test_mail_outbox' => $outbox]);
    $headers = $server->signInFixtureUser($reader);
    $path = '/plugins/offline_archive/pages/restore_request.php?ref=';
    $form = $server->request($path . $archive, headers: $headers);
    expect($form['status'])->toBe(200);
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="request_restore_form"]');
    $post = ['save' => 'yes', 'request' => 'Fixture restore'];
    $get = $server->request($path . $archive . '&' . http_build_query($post), headers: $headers);
    expect($get['status'])->toBe(405)
        ->and($server->request($path . $archive, $post, $headers)['status'])->toBe(400);
    foreach ([$active, $private] as $invalid) {
        $response = $server->request($path . $invalid, ['ref' => $invalid] + $post + $fields, $headers);
        expect($response['status'])->toBe(403);
    }
    expect(file($outbox))->toBeEmpty();
    $sent = $server->request($path . $archive, $post + $fields, $headers);
    expect($sent['status'])->toBe(200)->and(file($outbox))->toHaveCount(1);
    $repeat = $server->request($path . $archive, $post + $fields, $headers);
    expect($repeat['status'])->toBe(429)->and(file($outbox))->toHaveCount(1);
    ps_query('UPDATE resource SET pending_restore = 1 WHERE ref = ?', ['i', $archive]);
    expect($server->request($path . $archive, headers: $headers)['status'])->toBe(403);
});

it('renders directory phone values as plain text in user management', function (): void {
    require_once RESOURCESPACE_BASE_PATH . '/plugins/simpleldap/hooks/team_user_edit.php';
    $settings = new IntegrationFixtures(['user', 'lang']);
    try {
        register_plugin_language('simpleldap');
        $number = '<em>Directory & telephone</em>';
        $GLOBALS['user'] = ['telephone' => $number];
        $html = cast_echo_to_string(HookSimpleldapTeam_user_editAdditionaluserfields(...));
        expect($html)->toContain(escape($number))->not->toContain($number);
    } finally {
        $settings->cleanUp();
    }
});

it('requires POST for edits and limits form resets to the uploader’s own template', function () use (
    &$fixtures,
    &$server,
): void {
    $server->configure(['upload_then_edit' => false, 'blank_edit_template' => false, 'CSRF_enabled' => true]);
    $editor = $fixtures->user('editor_' . generateRandomTestID(10), 3);
    $other = $fixtures->user('other_' . generateRandomTestID(10), 3);
    $headers = $server->signInFixtureUser($editor);
    $other_headers = $server->signInFixtureUser($other);
    $field = (int) $GLOBALS['view_title_field'];
    $ref = $fixtures->resource(1, 0);
    $errors = [];
    expect(update_field($ref, $field, 'Keep title', $errors))->toBeTrue();
    $path = '/pages/edit.php?ref=' . $ref;
    foreach (['submitted=true', 'autosave=true', 'editsearchresults=true&submitted=true'] as $action) {
        expect($server->request($path . '&' . $action, headers: $headers)['status'])->toBe(405);
    }
    expect($server->request($path, ['submitted' => 'true'], $headers)['status'])->toBe(400)
        ->and(get_data_by_field($ref, $field))->toBe('Keep title');
    $template = $fixtures->trackResource(-$editor);
    $path = '/pages/edit.php?uploader=batch&resource_type=1&ref=' . $template;
    $page = $server->request($path, headers: $headers);
    $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="mainform"]');
    $token = $GLOBALS['CSRF_token_identifier'];
    $other_page = $server->request('/pages/edit.php?ref=' . $ref, headers: $other_headers);
    $other_form = LocalTestServer::hiddenFields($other_page['body'], '//form[@id="mainform"]');
    expect(update_field($template, $field, 'Keep template', $errors))->toBeTrue();
    $reset = ['resetform' => 'true'];
    expect($server->request($path . '&resetform=true', headers: $headers)['status'])->toBe(405)
        ->and($server->request($path, $reset + [$token => 'invalid'], $headers)['status'])->toBe(400)
        ->and($server->request($path, $reset + [$token => $other_form[$token]], $other_headers)['status'])->toBe(403)
        ->and(get_data_by_field($template, $field))->toBe('Keep template')
        ->and($server->request($path, $reset + $form, $headers)['status'])->toBe(200)
        ->and(get_data_by_field($template, $field))->toBeEmpty();
});
