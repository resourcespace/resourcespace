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

it('uses only permitted images for collection feedback lightbox links', function () use (
    &$fixtures,
    &$server,
): void {
    $id = generateRandomTestID(10);
    $restricted = $fixtures->user(
        'feedbackrestricted' . $id,
        $fixtures->group('Feedback restricted ' . $id, 's,g,f*,X1_')
    );
    $allowed = $fixtures->user(
        'feedbackallowed' . $id,
        $fixtures->group('Feedback allowed ' . $id, 's,g,f*')
    );
    $without_images = $fixtures->user(
        'feedbacknoimages' . $id,
        $fixtures->group('Feedback no images ' . $id, 's,g,f*,X1_,X1_scr,X1_pre,X1_thm')
    );
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Feedback ' . $id);
    foreach ([$restricted, $allowed, $without_images] as $user) {
        expect(add_collection($user, $collection))->toBeTrue();
        ps_query('UPDATE user_collection SET request_feedback = 1 WHERE user = ? AND collection = ?', [
            'i', $user, 'i', $collection,
        ]);
    }
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    ps_query('UPDATE resource SET has_image = 1, file_path = NULL WHERE ref = ?', ['i', $resource]);
    unset($GLOBALS['get_resource_path_fpcache'][$resource]);
    expect(copy(testFixture('Images/image_1.jpg'), get_resource_path($resource, true, '', true, 'jpg')))->toBeTrue()
        ->and(copy(testFixture('Images/image_1.jpg'), get_resource_path($resource, true, 'thm', true, 'jpg')))
        ->toBeTrue();
    $server->configure([
        'baseurl' => $server->url,
        'feedback_resource_select' => true,
        'hide_real_filepath' => false,
    ]);
    $path = '/pages/collection_feedback.php?collection=' . $collection;
    $lightbox = static function (int $user) use ($server, $path): string {
        $response = $server->request($path, headers: $server->signInFixtureUser($user));
        expect($response['status'])->toBe(200);
        $document = new DOMDocument();
        $document->loadHTML($response['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        return (string) (new DOMXPath($document))->evaluate('string(//a[contains(@class,"lightbox-feedback")]/@href)');
    };
    $restricted_url = $lightbox($restricted);
    $allowed_url = $lightbox($allowed);
    parse_str((string) parse_url($restricted_url, PHP_URL_QUERY), $restricted_args);
    parse_str((string) parse_url($allowed_url, PHP_URL_QUERY), $allowed_args);
    expect($restricted_url)->not->toBeEmpty()
        ->and(parse_url($restricted_url, PHP_URL_PATH))->toBe('/pages/download.php')
        ->and($restricted_args)->toMatchArray(['ref' => (string) $resource, 'size' => 'thm'])
        ->and(parse_url($allowed_url, PHP_URL_PATH))->toBe('/pages/download.php')
        ->and($allowed_args)->toMatchArray(['ref' => (string) $resource, 'size' => ''])
        ->and($lightbox($without_images))->toBe('');
});

it('limits metadata downloads to visible resources and valid shares', function () use (&$fixtures, &$server): void {
    $id = generateRandomTestID(12);
    $group = $fixtures->group('Metadata reader ' . $id, 's,g,f*');
    $reader = $fixtures->user('metadata_reader_' . $id, $group);
    $guest_name = 'metadata_guest_' . $id;
    $fixtures->user($guest_name, $group);
    $server->configure([
        'baseurl' => $server->url,
        'anonymous_login' => $guest_name,
        'metadata_download' => true,
    ]);
    $private = $fixtures->resource(1, 0);
    $public = $fixtures->resource(1, 0);
    $private_title = 'Private metadata ' . $id;
    $public_title = 'Public metadata ' . $id;
    $errors = [];
    expect(update_field($private, (int) $GLOBALS['view_title_field'], $private_title, $errors))->toBeTrue();
    expect(update_field($public, (int) $GLOBALS['view_title_field'], $public_title, $errors))->toBeTrue();
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_CONFIDENTIAL, 'i', $private]);

    $download = static fn (int $ref, string $file_type = 'text'): string =>
        '/pages/metadata_download.php?' . http_build_query([
            'ref' => $ref,
            'download' => '1',
            'fileType_option' => $file_type,
        ]);
    foreach ([$server->signInFixtureUser($reader), $server->sessionHeaders('')] as $headers) {
        foreach (['text', 'pdf'] as $file_type) {
            $denied = $server->request($download($private, $file_type), headers: $headers);
            expect($denied['status'])->toBe(403)->and($denied['body'])->not->toContain($private_title);
        }
        $allowed = $server->request($download($public), headers: $headers);
        expect($allowed['status'])->toBe(200)->and($allowed['body'])->toContain($public_title);
        expect($server->request($download(999999999), headers: $headers)['status'])->toBe(404);
    }

    $key = generate_resource_access_key($private, (int) $GLOBALS['userref'], RESOURCE_ACCESS_FULL, '', '');
    expect($key)->toBeString()->not->toBeEmpty();
    $fixtures->onCleanup(static fn () => delete_resource_access_key($private, $key));
    $shared = $server->request($download($private) . '&k=' . urlencode($key), headers: $server->sessionHeaders(''));
    expect($shared['status'])->toBe(200)->and($shared['body'])->toContain($private_title);
});

it('renders metadata PDF field values as text without loading local images', function () use (
    &$fixtures,
    &$server
): void {
    $field = $fixtures->field('PDF local image probe ' . generateRandomTestID(8));
    $resource = $fixtures->resource(1, 0);
    $image_path = tempnam(sys_get_temp_dir(), 'rs-pdf-image-');
    $fixtures->onCleanup(static fn () => try_unlink($image_path));
    $image = imagecreatetruecolor(8, 8);
    imagepng($image, $image_path);
    imagedestroy($image);
    $value = '<img src="' . $image_path . '"> PDF marker';
    $errors = [];
    expect(update_field($resource, $field, $value, $errors))->toBeTrue();

    $server->configure(['baseurl' => $server->url, 'metadata_download' => true]);
    $headers = $server->signInFixtureUser($fixtures->user('pdfprobe' . generateRandomTestID(8), 3));
    $pdf = $server->request(
        '/pages/metadata_download.php?' . http_build_query([
            'ref' => $resource, 'download' => '1', 'fileType_option' => 'pdf',
        ]),
        headers: $headers
    );
    expect($pdf['status'])->toBe(200)->and($pdf['body'])->toStartWith('%PDF-');
    $images = new Symfony\Component\Process\Process(['pdfimages', '-list', '-']);
    $images->setInput($pdf['body']);
    $images->mustRun();
    expect($images->getOutput())->not->toMatch('/\s8\s+8\s/');
    $text = new Symfony\Component\Process\Process(['pdftotext', '-', '-']);
    $text->setInput($pdf['body']);
    $text->mustRun();
    expect($text->getOutput())->toContain('PDF marker');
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

/**
 * Create a tracked JPEG with a readable original and previews for the editor.
 *
 * @param IntegrationFixtures $fixtures Fixtures for the current test.
 * @return int Source resource reference.
 */
$create_image_source = static function (IntegrationFixtures $fixtures): int {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';

    $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    expect(copy(testFixture('Images/image_1.jpg'), $original))->toBeTrue()
        ->and(put_resource_data($ref, ['no_file' => 0]))->toBeTrue()
        ->and(create_previews($ref, thumbonly: true, ingested: true, checksum_required: false))->toBeTrue()
        ->and((int) get_resource_data($ref, false)['has_image'])->not->toBe(RESOURCE_PREVIEWS_NONE);
    return $ref;
};

it('validates PNG masks before generation and applies editor permissions first', function () use (
    &$fixtures,
    &$server,
    $create_image_source,
): void {
    $fixtures->plugin('openai_gpt');
    $fixtures->plugin('openai_image_edit');
    $server->configure(['baseurl' => $server->url]);
    $id = generateRandomTestID(12);
    $ref = $create_image_source($fixtures);
    $path = '/plugins/openai_image_edit/pages/edit.php?ref=' . $ref;
    foreach (['s,g,f*' => 403, 's,g,f*,e0' => 400] as $permissions => $status) {
        $group = $fixtures->group("Image {$status} {$id}", $permissions);
        $user = $fixtures->user("image{$status}{$id}", $group);
        $session = generateSecureKey(32);
        ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
            's', $session, 'i', $user,
        ]);
        $response = $server->request($path, [
            'prompt' => 'Remove the background',
            'mask' => 'invalid',
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'openai_image_edit'),
        ], $server->sessionHeaders($session));
        expect($response['status'])->toBe($status);
        if ($status === 400) {
            expect(json_decode($response['body'], true)['error']['message'] ?? '')->not->toBeEmpty();
        }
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

it('limits image edit save endpoints to authorised plugin users and target types', function () use (
    &$fixtures,
    &$server,
    $create_image_source,
): void {
    $id = generateRandomTestID(12);
    $source = $create_image_source($fixtures);
    $data = 'data:image/jpeg;base64,' . base64_encode(file_get_contents(testFixture('Images/image_1.jpg')));
    $alternative_path = '/plugins/openai_image_edit/pages/save_alternative.php?ref=' . $source;
    $new_path = '/plugins/openai_image_edit/pages/save_new.php?ref=' . $source;
    $server->configure(['baseurl' => $server->url]);
    $admin = $fixtures->user('imageadmin' . $id, 3);
    $admin_headers = $server->signInFixtureUser($admin);
    $admin_session = (string) ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $admin], '');
    $payload = [
        'imageData' => $data, 'imageType' => 'image/jpeg',
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($admin_session, 'openai_image_edit'),
    ];
    $alt_count = static fn (): int => (int) ps_value(
        'SELECT COUNT(*) AS value FROM resource_alt_files WHERE resource = ?', ['i', $source], 0
    );
    $before = $alt_count();
    expect($server->request($alternative_path, $payload, $admin_headers)['status'])->not->toBe(200)
        ->and($alt_count())->toBe($before);

    $fixtures->plugin('openai_gpt');
    $fixtures->plugin('openai_image_edit');
    $denied_group = $fixtures->group('Image alternative denied ' . $id, 's,g,f*,e0,c,A');
    $denied = $fixtures->user('imagenoalt' . $id, $denied_group);
    $denied_headers = $server->signInFixtureUser($denied);
    $denied_payload = [
        'imageData' => $data, 'imageType' => 'image/jpeg',
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken(
            (string) ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $denied], ''),
            'openai_image_edit'
        ),
    ];
    expect($server->request($alternative_path, $denied_payload, $denied_headers)['status'])->toBe(403)
        ->and($alt_count())->toBe($before);

    $type_group = $fixtures->group('Image type denied ' . $id, 's,g,f*,e0,c,XU1');
    $type_denied = $fixtures->user('imagenotype' . $id, $type_group);
    $type_headers = $server->signInFixtureUser($type_denied);
    $type_payload = [
        'imageData' => $data, 'imageType' => 'image/jpeg',
        $GLOBALS['CSRF_token_identifier'] => generateCSRFToken(
            (string) ps_value('SELECT session AS value FROM user WHERE ref = ?', ['i', $type_denied], ''),
            'openai_image_edit'
        ),
    ];
    $type_before = (int) ps_value('SELECT COUNT(*) AS value FROM resource WHERE created_by = ?', ['i', $type_denied], 0);
    expect($server->request($new_path, $type_payload, $type_headers)['status'])->toBe(403)
        ->and((int) ps_value(
            'SELECT COUNT(*) AS value FROM resource WHERE created_by = ?', ['i', $type_denied], 0
        ))->toBe($type_before);

    $tiny_image = imagecreatetruecolor(1, 1);
    ob_start();
    imagepng($tiny_image);
    $tiny_data = 'data:image/png;base64,' . base64_encode(ob_get_clean());
    imagedestroy($tiny_image);
    expect($server->request(
        $new_path . '&' . http_build_query(['imageData' => $tiny_data, 'imageType' => 'image/png']),
        headers: $admin_headers
    )['status'])->toBe(405);
    expect($server->request($alternative_path, [
        'imageData' => $data, 'imageType' => 'image/jpeg',
    ], $admin_headers)['status'])->toBe(400);

    $server->configure(['baseurl' => $server->url, 'fstemplate_alt_threshold' => $source + 1]);
    expect($server->request($alternative_path, $payload, $admin_headers)['status'])->toBe(403)
        ->and($alt_count())->toBe($before);

    $server->configure(['baseurl' => $server->url, 'fstemplate_alt_threshold' => 0]);
    $saved_alternative = $server->request($alternative_path, $payload, $admin_headers);
    expect($saved_alternative['status'])->toBe(200)
        ->and($alt_count())->toBe($before + 1);
    $saved_new = $server->request($new_path, $payload, $admin_headers);
    $new_ref = (int) (json_decode($saved_new['body'], true)['data']['resource'] ?? 0);
    expect($saved_new['status'])->toBe(200)->and($new_ref)->toBeGreaterThan(0);
    $fixtures->trackResource($new_ref);
});

it('reassigns resources only through a valid workflow deletion form with a real destination', function () use (
    &$fixtures,
    &$server,
): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/workflow_functions.php';
    $server->configure(['baseurl' => $server->url]);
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
    expect($page['status'])->toBe(200)
        ->and(ps_value('SELECT ref AS value FROM resource WHERE ref = ?', ['i', $template], 0))->toBe($template);
    $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="mainform"]');
    $token = $GLOBALS['CSRF_token_identifier'];
    $other_page = $server->request('/pages/edit.php?ref=' . $ref, headers: $other_headers);
    $other_form = LocalTestServer::hiddenFields($other_page['body'], '//form[@id="mainform"]');
    $previous_user = get_user($GLOBALS['userref']);
    setup_user(get_user($editor));
    try {
        expect(update_field($template, $field, 'Keep template', $errors))->toBeTrue();
    } finally {
        setup_user($previous_user);
    }
    expect(get_data_by_field($template, $field))->toBe('Keep template');
    $reset = ['resetform' => 'true'];
    expect($server->request($path . '&resetform=true', headers: $headers)['status'])->toBe(405)
        ->and($server->request($path, $reset + [$token => 'invalid'], $headers)['status'])->toBe(400)
        ->and($server->request($path, $reset + [$token => $other_form[$token]], $other_headers)['status'])->toBe(403)
        ->and(get_data_by_field($template, $field))->toBe('Keep template')
        ->and($server->request($path, $reset + $form, $headers)['status'])->toBe(200)
        ->and(get_data_by_field($template, $field))->toBeEmpty();
});

it('requires both edit and original access to prepare an image editing canvas', function () use (
    &$fixtures,
    &$server,
    $create_image_source,
): void {
    $fixtures->plugin('openai_gpt');
    $fixtures->plugin('openai_image_edit');
    $server->configure(['baseurl' => $server->url]);
    $ref = $create_image_source($fixtures);
    $path = '/plugins/openai_image_edit/pages/get_png.php?ref=' . $ref;
    foreach (['s,g,f*', 's,g,f*,e0,c,X1_', 's,g,f*,e0,c'] as $permissions) {
        $id = generateRandomTestID(12);
        $group = $fixtures->group('Canvas ' . $id, $permissions);
        $user = $fixtures->user('canvas' . $id, $group);
        $result = $server->request($path, headers: $server->signInFixtureUser($user));
        if ($permissions === 's,g,f*,e0,c') {
            expect($result['status'])->toBe(200)->and($result['body'])->toStartWith("\x89PNG");
        } else {
            expect($result['status'])->toBe(403)->and($result['body'])->toBeEmpty();
        }
    }
});

it('keeps image edit inputs in memory even if the multipart request fails', function () use (&$server): void {
    $image = imagecreatetruecolor(2, 1);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagesetpixel($image, 0, 0, 0x00ff0000);
    imagesetpixel($image, 1, 0, 0x7fffffff);
    $canvas = 'data:image/png;base64,' . base64_encode(cast_echo_to_string(imagepng(...), [$image]));
    $parts = Montala\ResourceSpace\Plugins\OpenAiImageEdit\prepare_edit_images($canvas);
    expect($parts['image'])->toBeInstanceOf(CURLStringFile::class)
        ->and($parts['mask'])->toBeInstanceOf(CURLStringFile::class);
    $request = curl_init($server->url . '/__rs_test_image_edit');
    curl_setopt_array($request, [CURLOPT_POSTFIELDS => $parts, CURLOPT_RETURNTRANSFER => true]);
    curl_exec($request);
    expect(curl_getinfo($request, CURLINFO_HTTP_CODE))->toBe(503);
    $mask = imagecreatefromstring($parts['mask']->data);
    expect(imagecolorat(imagecreatefromstring($parts['image']->data), 0, 0))->toBe(0x00ff0000)
        ->and(imagecolorat($mask, 0, 0))->toBe(0)
        ->and(imagecolorat($mask, 1, 0))->toBe(0x7f000000);
});
