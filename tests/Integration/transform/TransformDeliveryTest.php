<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('delivers the cropped image to the selected destination', function (
    string $action,
    string $extension,
    string $mime
) use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/slideshow_functions.php';
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Transform requires ImageMagick.');
    }
    $fixtures->coreFeature('transform');
    expect(set_core_feature_options('transform', [
        'cropper_transform_original' => true, 'cropper_formatarray' => ['JPG', 'PNG', 'TIF', 'GIF'],
    ]))->toBeTrue();
    $id = generateRandomTestID(12);
    $user = $fixtures->user('crop' . $id, 3);
    $ref = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
    $original = get_resource_path($ref, true, '', true, 'jpg');
    $source = testFixture('Images/simple_with_embedded_metadata.jpg');
    expect(copy($source, $original))->toBeTrue()
        ->and(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
    $temp = get_temp_dir(false, 'transform-' . $id);
    $fixtures->onCleanup(static fn () => rcRmdir($temp));
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure([
        'baseurl' => $server->url, 'session_autologout' => false,
        'download_usage' => false, 'tempdir' => $temp,
    ]);
    $headers = $server->signInFixtureUser($user);
    $path = '/pages/transform/crop.php?ref=' . $ref;
    $page = $server->request($path, headers: $headers);
    expect($page['status'])->toBe(200);
    $document = new DOMDocument();
    $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//select[@name="new_ext"]/option[@value="GIF"]')->length)->toBe(1);
    $form = LocalTestServer::hiddenFields($page['body'], '//form[@id="imagetools_form"]');
    expect($form)->toHaveKey($GLOBALS['CSRF_token_identifier']);
    $data = [
        'saveaction' => $action, 'new_ext' => $extension, 'tfactions' => 'x,r90', 'gamma' => 60,
        'width' => 120, 'height' => 80, 'new_width' => 60, 'new_height' => 40,
        'filename' => 'Catalogue crop', 'description' => 'Cropped detail',
    ];
    if ($action === 'slideshow') {
        $slide = set_slideshow(null, $ref);
        $fixtures->onCleanup(static fn () => delete_slideshow($slide));
        $data['sequence'] = $slide;
    }
    $saved = $server->request($path, array_replace($form, $data), $headers);
    expect($saved['status'])->toBe(302);
    $download = '/pages/download.php?' . http_build_query(['ref' => $ref, 'ext' => $extension]);
    switch ($action) {
        case 'download':
            parse_str(parse_url($saved['headers']['location'], PHP_URL_QUERY), $terms);
            parse_str(parse_url($terms['url'], PHP_URL_QUERY), $progress);
            $download = $progress['url'];
            break;
        case 'alternative':
            $alts = get_alternative_files($ref);
            expect($alts)->toHaveCount(1)->and($alts[0]['name'])->toBe('Catalogue crop')
                ->and($alts[0]['description'])->toContain('Cropped detail', '60 x 40');
            $download .= '&alternative=' . $alts[0]['ref'];
            break;
        case 'slideshow':
            $download = '/pages/download.php?slideshow=' . $slide;
            break;
        case 'preview':
            $download .= '&size=pre';
            break;
    }
    if ($action === 'original') {
        expect(array_slice(getimagesize($original), 0, 2))->toBe([60, 40]);
    } else {
        expect(hash_file('sha256', $original))->toBe(hash_file('sha256', $source));
    }
    $url = parse_url($download);
    $result = $server->request('/' . ltrim($url['path'], '/') . '?' . $url['query'], headers: $headers);
    expect($result['status'])->toBe(200);
    $size = getimagesizefromstring($result['body']);
    expect($size)->toBeArray()->and($size['mime'])->toBe($mime);
    if ($action === 'preview') {
        expect($size[0] / $size[1])->toEqualWithDelta(1.5, 0.02);
    } else {
        expect(array_slice($size, 0, 2))->toBe([60, 40]);
    }
})->with([
    'JPEG download' => ['download', 'jpg', 'image/jpeg'],
    'PNG download' => ['download', 'png', 'image/png'],
    'TIFF download' => ['download', 'tif', 'image/tiff'],
    'named alternative' => ['alternative', 'png', 'image/png'],
    'replace original' => ['original', 'jpg', 'image/jpeg'],
    'replace preview' => ['preview', 'jpg', 'image/jpeg'],
    'slideshow image' => ['slideshow', 'jpg', 'image/jpeg'],
]);

it('creates, recrops and replaces a managed slideshow image at its original sequence', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    require_once RESOURCESPACE_BASE_PATH . '/include/slideshow_functions.php';
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Transform requires ImageMagick.');
    }
    $fixtures->coreFeature('transform');
    expect(set_core_feature_options('transform', ['cropper_enable_replace_slideshow' => true]))->toBeTrue();
    $admin = $fixtures->user('slidemanager' . generateRandomTestID(12), 3);
    $refs = [];
    foreach (['Images/image_1.jpg', 'Images/simple_with_embedded_metadata.jpg'] as $source) {
        $ref = $fixtures->resource(1, 0, $admin, file_extension: 'jpg');
        expect(copy(testFixture($source), get_resource_path($ref, true, '', true, 'jpg')))->toBeTrue()
            ->and(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue();
        $refs[] = $ref;
    }
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($admin);
    $crop = '/pages/transform/crop.php';
    $sequence = null;
    foreach (['new', 'recrop', 'replace'] as $index => $action) {
        $ref = $refs[(int) ($action === 'replace')];
        $form_id = match ($action) {
            'new' => 'new_slideshow_form',
            'recrop' => 'RecropSlideshowImage_' . $sequence,
            'replace' => 'replace_slideshow_image_form_' . $sequence,
        };
        $manage = $server->request('/pages/admin/admin_manage_slideshow.php', headers: $headers);
        $fields = LocalTestServer::hiddenFields($manage['body'], "//form[@id='{$form_id}']");
        expect($fields)->toHaveKey('manage_slideshow_id');
        if ($sequence === null) {
            $sequence = (int) $fields['manage_slideshow_id'];
            $fixtures->onCleanup(static fn () => delete_slideshow($sequence));
        }
        expect((int) $fields['manage_slideshow_id'])->toBe($sequence);
        $editor = $server->request($crop, $fields + ['ref' => $ref], $headers);
        $form = LocalTestServer::hiddenFields($editor['body'], '//form[@id="imagetools_form"]');
        expect($form['saveaction'])->toBe('slideshow');
        $width = 60 + $index * 10;
        $saved = $server->request($crop . '?ref=' . $ref, array_replace($form, [
            'saveaction' => 'slideshow', 'sequence' => $sequence, 'new_ext' => 'jpg',
            'width' => 140, 'height' => 90, 'new_width' => $width, 'new_height' => 40,
        ]), $headers);
        expect($saved['status'])->toBe(302);
        $slides = array_column(get_slideshow_files_data(), 'resource_ref', 'ref');
        expect((int) $slides[$sequence])->toBe($ref);
        $image = $server->request('/pages/download.php?slideshow=' . $sequence, headers: $headers);
        expect(array_slice(getimagesizefromstring($image['body']), 0, 2))->toBe([$width, 40]);
    }
});
