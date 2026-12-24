<?php

declare(strict_types=1);

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('selects permitted audio and document previews and fallback controls', function () use (&$cleanup): void {
    $names = [
        'plugins', 'hook_cache', 'userpermissions', 'access', 'resource_access_cache',
        'get_resource_data_cache', 'download_access_cache', 'ffmpeg_supported_extensions',
        'ffmpeg_audio_extensions', 'mp3_player', 'hide_real_filepath', 'sizes_always_allowed',
        'open_access_for_contributor', 'video_view_play_hover', 'alternative', 'display', 'context',
    ];
    $saved = [];
    foreach ($names as $name) {
        $saved[$name] = $GLOBALS[$name] ?? null;
    }
    $paths = [];
    $request = [$_GET, $_POST, $_COOKIE];
    $check = static function (bool $condition, string $message): void {
        expect((bool) $condition)->toBeTrue($message);
    };
    $render = static function (array $resource): string {
        $GLOBALS['resource_access_cache'] = [];
        $GLOBALS['download_access_cache'] = [];
        ob_start();
        try {
            render_preview_container($resource);
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    };
    $ref = null;
    $docref = null;
    $cleanup = static function () use (&$request, &$paths, &$saved, &$docref, &$ref): void {
        [$_GET, $_POST, $_COOKIE] = $request;
        foreach ($paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        foreach ($saved as $name => $value) {
            if ($value === null) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = $value;
            }
        }
        if ($ref !== null) {
            delete_resource($ref);
        }
        if ($docref !== null) {
            delete_resource($docref);
        }
    };

    $GLOBALS['plugins'] = [];
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $GLOBALS['ffmpeg_supported_extensions'] = ['mp4'];
    $GLOBALS['ffmpeg_audio_extensions'] = ['wav'];
    $GLOBALS['mp3_player'] = true;
    $GLOBALS['hide_real_filepath'] = true;
    $GLOBALS['sizes_always_allowed'] = ['pre', 'thm', 'videojs'];
    $GLOBALS['open_access_for_contributor'] = false;
    $GLOBALS['video_view_play_hover'] = true;
    $ref = create_resource(4, 0);
    ps_query('UPDATE resource SET file_extension = ? WHERE ref = ?', ['s', 'mp3', 'i', $ref]);
    $GLOBALS['get_resource_data_cache'] = [];
    $resource = get_resource_data($ref);
    $resource['is_transcoding'] = 0;
    $check(get_resource_view_preview_type($resource) === 'image', 'Missing MP3 selected as playable');
    $mp3 = get_resource_path($ref, true, '', true, 'mp3');
    $paths[] = $mp3;
    file_put_contents($mp3, 'audio preview fixture');
    $check(get_resource_view_preview_type($resource) === 'audio', 'Original MP3 not selected');
    $html = $render($resource);
    $check(str_contains($html, '<audio'), 'Shared audio player missing');
    $check(str_contains($html, 'size=videojs'), 'Audio did not use protected preview URL');
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $audio = $document->getElementsByTagName('audio')->item(0);
    $options = json_decode($audio->getAttribute('data-setup'), true, 512, JSON_THROW_ON_ERROR);
    $check($options['audioOnlyMode'] === true, 'Missing poster did not select audio-only mode');
    $check($audio->getAttribute('poster') === '', 'Missing preview exposed an unavailable poster');

    $resource['file_extension'] = 'wav';
    $check(get_resource_view_preview_type($resource) === 'audio', 'Generated MP3 preview not selected');
    $resource['is_transcoding'] = 1;
    $check(get_resource_view_preview_type($resource) === 'image', 'Transcoding audio selected as playable');
    $resource['is_transcoding'] = 0;
    $GLOBALS['mp3_player'] = false;
    $check(get_resource_view_preview_type($resource) === 'image', 'Disabled audio player still selected');
    $GLOBALS['mp3_player'] = true;
    foreach (['T4_', 'T4_videojs'] as $permission) {
        $GLOBALS['userpermissions'][] = $permission;
        $check(!str_contains($render($resource), '<audio'), 'Denied audio player shown: ' . $permission);
        array_pop($GLOBALS['userpermissions']);
    }

    $poster = get_resource_path($ref, true, 'pre', true, 'jpg');
    $paths[] = $poster;
    $image = imagecreatetruecolor(3, 2);
    imagejpeg($image, $poster);
    imagedestroy($image);
    $resource['preview_extension'] = 'jpg';
    $html = $render($resource);
    $check(str_contains($html, 'resource-audio-preview-image'), 'Available audio image not included');
    ob_start();
    render_resource_view_audio($resource, false);
    $without_image = ob_get_clean();
    $check(!str_contains($without_image, 'resource-audio-preview-image'), 'Optional poster could not be disabled');
    $GLOBALS['userpermissions'][] = 'T4_pre';
    $check(!str_contains($render($resource), 'resource-audio-preview-image'), 'Denied poster included');
    array_pop($GLOBALS['userpermissions']);

    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $ref]);
    $GLOBALS['get_resource_data_cache'] = [];
    $check(str_contains($render($resource), '<audio'), 'Permitted restricted audio preview missing');
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_CONFIDENTIAL, 'i', $ref]);
    $GLOBALS['get_resource_data_cache'] = [];
    $check($render($resource) === '', 'Confidential audio preview shown');

    $docref = create_resource(2, 0);
    $document_resource = get_resource_data($docref);
    $document_resource['preview_extension'] = 'jpg';
    foreach (['pdf', 'docx'] as $extension) {
        $document_resource['file_extension'] = $extension;
        $check(get_resource_view_preview_type($document_resource) === 'document', 'Document not selected');
    }
    $missing_document = $render($document_resource);
    $check(
        str_contains($missing_document, 'resource-preview-placeholder'),
        'Missing document has no icon'
    );
    $check(!str_contains($missing_document, 'resource-document-preview'), 'Missing document image is linked');
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    foreach ([1, 2] as $page) {
        $path = get_resource_path($docref, true, 'pre', true, 'jpg', true, $page);
        $paths[] = $path;
        $image = imagecreatetruecolor(3, 4);
        imagejpeg($image, $path);
        if ($page === 1) {
            $document_resource['blurhash'] = get_image_blurhash($image);
        }
        imagedestroy($image);
    }
    $_GET = ['search' => 'Document & pages', 'offset' => '12', 'go' => 'next', 'k' => 'preview-share'];
    $_POST = $_COOKIE = [];
    $html = $render($document_resource);
    $first_page = get_resource_path($docref, false, 'pre', false, 'jpg', true, 1);
    $second_page = get_resource_path($docref, false, 'pre', false, 'jpg', true, 2);
    $check(str_contains($html, escape($first_page)), 'First document page missing');
    $check(!str_contains($html, escape($second_page)), 'Document unexpectedly rendered a later page');
    $document = new DOMDocument();
    $document->loadHTML($html);
    $xpath = new DOMXPath($document);
    $link = $xpath->query('//a[@class="resource-document-preview"]')->item(0);
    $check($link !== null, 'Document preview is not clickable');
    $check($xpath->query('img[@data-preview-placeholder]', $link)->length === 1, 'Document placeholder missing');
    $later_page = get_resource_view_preview_image($document_resource, 2);
    $check($later_page['blurhash'] === '', 'Later page used the first page hash');
    $check(
        str_ends_with(parse_url($link->getAttribute('href'), PHP_URL_PATH), '/pages/preview.php'),
        'Wrong viewer'
    );
    parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $params);
    $check((int) $params['ref'] === (int) $docref && (int) $params['page'] === 1, 'Wrong resource or initial page');
    $check($params['ext'] === 'jpg' && !isset($params['go']), 'Preview extension or navigation action incorrect');
    foreach (['search', 'offset', 'k'] as $name) {
        $check($params[$name] === $_GET[$name], 'Viewer lost context: ' . $name);
    }
    $check($link->getAttribute('aria-label') !== '', 'Document viewer link is not labelled');
    $check(
        $link->getAttribute('onclick') === 'return CentralSpaceLoad(this);',
        'Document did not use the existing preview navigation'
    );
    $document_resource['file_extension'] = 'jpg';
    $check(
        !str_contains($render($document_resource), 'resource-document-preview'),
        'Ordinary image gained a document link'
    );
});
