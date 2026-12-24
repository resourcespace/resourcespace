<?php

declare(strict_types=1);

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('renders only the installed image toolbar actions that apply to the resource', function () use (&$cleanup): void {
    $plugin_names = [
        'openai_image_edit', 'pdf_split', 'video_splice', 'video_bookend',
        'video_tracks', 'panoramic_viewer',
    ];
    $names = [
        'plugins', 'hook_cache', 'lang', 'access', 'userpermissions', 'k', 'external_share_view_as_internal',
        'videosplice_allowed_extensions', 'video_tracks_permitted_video_extensions',
        'panoramic_viewer_restypes', 'panoramic_viewer_projection_field', 'edit_access_for_contributor', 'resource_access_cache',
        'open_access_for_contributor', 'annotate_enabled', 'image_toolbar_allowed_extensions',
        'get_resource_data_cache', 'download_access_cache', 'sizes_always_allowed',
        'ffmpeg_preview_extension', 'watermark', 'watermark_open', 'terms_download',
    ];
    $saved = [];
    foreach ($names as $name) {
        $saved[$name] = $GLOBALS[$name] ?? null;
    }
    $paths = [];
    $check = static function (bool $condition, string $message): void {
        expect((bool) $condition)->toBeTrue($message);
    };
    $toolbar = static function (array $resource, string $mime_type, array $params = []): array {
        $GLOBALS['resource_access_cache'] = [];
        $params = ['ref' => $resource['ref']] + $params;
        return resource_image_toolbar_buttons([], $resource, $params, $mime_type);
    };

    $ref = null;
    $cleanup = static function () use (&$paths, &$alternative, &$ref, &$saved): void {
        foreach ($paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        if (isset($alternative)) {
            delete_alternative_file($ref, $alternative);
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
    };

    foreach ($plugin_names as $plugin) {
        require_once __DIR__ . "/../../plugins/{$plugin}/hooks/view.php";
        $all_hooks = __DIR__ . '/../../plugins/' . $plugin . '/hooks/all.php';
        if (is_file($all_hooks)) {
            require_once $all_hooks;
        }
    }
    require_once __DIR__ . '/../../plugins/panoramic_viewer/include/panoramic_viewer_functions.php';
    $GLOBALS['plugins'] = array_merge($plugin_names, ['openai_gpt']);
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['lang'] += [
        'openai_image_edit__edit_with_ai' => 'Edit with AI', 'splitpdf' => 'Split PDF',
        'action-trim' => 'Trim', 'bookend' => 'Bookend', 'video_tracks_create_video_link' => 'Video tracks',
        'panoramic_viewer_title' => 'VR View',
    ];
    $GLOBALS['userpermissions'] = ['s', 'e0', 'c', 'g', 'f*'];
    $GLOBALS['k'] = '';
    $GLOBALS['external_share_view_as_internal'] = false;
    $GLOBALS['edit_access_for_contributor'] = false;
    $GLOBALS['open_access_for_contributor'] = false;
    $GLOBALS['annotate_enabled'] = false;
    $GLOBALS['sizes_always_allowed'] = ['thm'];
    $GLOBALS['ffmpeg_preview_extension'] = 'mp4';
    $GLOBALS['videosplice_allowed_extensions'] = ['mp4'];
    $GLOBALS['video_tracks_permitted_video_extensions'] = ['mp4'];
    $GLOBALS['panoramic_viewer_restypes'] = [];
    $GLOBALS['panoramic_viewer_projection_field'] = 0;

    $ref = create_resource(1, 0);
    $resource = get_resource_data($ref);
    $resource['file_extension'] = 'mp4';
    $resource['preview_extension'] = 'jpg';
    $resource['has_image'] = RESOURCE_PREVIEWS_ALL;
    $original = get_resource_path($ref, true, '', true, 'mp4');
    $paths[] = $original;
    $check(copy(testFixture('Videos/short_5seconds.mp4'), $original), 'Could not copy the video fixture');
    $image = imagecreatetruecolor(1, 1);
    foreach (['scr', 'pre'] as $size) {
        $path = get_resource_path($ref, true, $size, true, 'jpg');
        imagejpeg($image, $path);
        $paths[] = $path;
    }
    imagedestroy($image);
    $alternative = add_alternative_file($ref, 'Subtitles', '', 'toolbar.srt', 'srt', 0);

    $video_tools = static fn (): array => resource_image_edit_tools($resource, ['ref' => $ref]);
    $without_bookend = $video_tools();
    $check(
        array_column($without_bookend, 'name') === [
            $GLOBALS['lang']['action-trim'],
            $GLOBALS['lang']['video_tracks_create_video_link'],
        ],
        'Only Bookend should be hidden when the video preview is missing'
    );

    $preview = get_resource_path($ref, true, 'pre', true, 'mp4');
    $paths[] = $preview;
    $check(copy($original, $preview), 'Could not create the video preview');
    $video = $toolbar($resource, 'video/mp4');
    $check(array_column($video, 'panel') === ['edit'], 'Video actions missing or unrelated actions shown');
    $check($video[0]['label'] === $GLOBALS['lang']['action-edit-video'], 'Video editor label missing');
    $check(
        $toolbar($resource, 'application/octet-stream')[0]['label'] === $video[0]['label'],
        'Video extension fallback used an image label'
    );
    $tools = $video_tools();
    $check(array_column($tools, 'mode') === ['frame', 'frame', 'frame'], 'Video tools must support native downloads');
    $urls = implode(' ', array_column($tools, 'page'));
    $video_pages = [
        'video_splice/pages/trim.php', 'video_bookend/pages/bookend.php', 'video_tracks/pages/create_video.php',
    ];
    foreach ($video_pages as $page) {
        $check(str_contains($urls, $page), 'Missing action: ' . $page);
    }
    $fallback = resource_image_edit_tools($resource, ['ref' => $ref], '');
    $check(count($fallback) === 3, 'Video extension fallback failed: ' . json_encode($fallback));
    $check($toolbar($resource, 'audio/mp4') === [], 'Video buttons shown for audio MIME type');

    // A plain preview cannot stand in for a required watermarked download.
    $permissions = $GLOBALS['userpermissions'];
    $GLOBALS['userpermissions'][] = 'w';
    $GLOBALS['watermark'] = 'fixture';
    $GLOBALS['watermark_open'] = true;
    $GLOBALS['terms_download'] = true;
    $check($video_tools() === $without_bookend, 'Bookend offered without the required watermarked preview');
    $marked = get_resource_path($ref, true, 'pre', true, 'mp4', watermarked: true);
    $paths[] = $marked;
    $check(copy($original, $marked), 'Could not create the watermarked preview fixture');
    $check($video_tools() === $tools, 'Bookend missing with the required watermarked preview');
    $GLOBALS['userpermissions'] = $permissions;
    foreach (['watermark', 'watermark_open', 'terms_download'] as $name) {
        $GLOBALS[$name] = $saved[$name];
    }

    $pdf_resource = ['file_extension' => 'pdf'] + $resource;
    $pdf_path = get_resource_path($ref, true, '', true, 'pdf');
    $paths[] = $pdf_path;
    $check(copy(testFixture('Documents/basic.pdf'), $pdf_path), 'Could not copy the PDF fixture');
    $pdf_mime = resource_image_toolbar_mime($pdf_resource);
    $check($pdf_mime === 'application/pdf', 'PDF original was not detected');
    $pdf = $toolbar($pdf_resource, $pdf_mime);
    $check(
        count($pdf) === 2 && $pdf[0]['panel'] === 'edit' && isset($pdf[1]['data_attributes']['lightbox']),
        'PDF should offer splitting and lightbox preview'
    );
    $pdf_tools = resource_image_edit_tools($pdf_resource, ['ref' => $ref], $pdf_mime);
    $split_url = generateURL($GLOBALS['baseurl_short'] . 'plugins/pdf_split/pages/pdf_split.php', ['ref' => $ref]);
    $check(
        array_column($pdf_tools, 'mode') === ['frame']
        && array_column($pdf_tools, 'page') === [$split_url],
        'PDF should open the split form for this resource in a frame'
    );
    $mismatch = $toolbar($resource, $pdf_mime);
    $check(
        count($mismatch) === 1 && isset($mismatch[0]['data_attributes']['lightbox']),
        'PDF MIME with a video extension should allow only the lightbox'
    );

    $pdf_cases = [
        'alternative only' => [['e0'], true],
        'copy only' => [['c', 'A'], true],
        'alternative blocked' => [['e0', 'A'], false],
        'copy blocked' => [['c', 'XU1'], false],
        'original blocked' => [['e0', 'c', 'T1_'], false],
    ];
    foreach ($pdf_cases as $case => [$rights, $allowed]) {
        $GLOBALS['userpermissions'] = ['s', 'g', 'f*', ...$rights];
        $GLOBALS['resource_access_cache'] = [];
        $GLOBALS['download_access_cache'] = [];
        $tools = resource_image_edit_tools($pdf_resource, ['ref' => $ref], $pdf_mime);
        $check($tools === ($allowed ? $pdf_tools : []), 'Unexpected PDF split action for ' . $case);
    }
    $GLOBALS['userpermissions'] = $permissions;
    $GLOBALS['resource_access_cache'] = [];
    $GLOBALS['download_access_cache'] = [];

    $image_buttons = $toolbar($resource, 'image/png');
    $check(count($image_buttons) === 2, 'Image should offer AI editing and lightbox preview');
    $check(
        $image_buttons[0]['label'] === $GLOBALS['lang']['imagetools'],
        'Video file extension overrode the detected image type in the editor label'
    );
    $fixture_dir = getenv('RS_EDIT_LABEL_FIXTURE');
    if ($fixture_dir && is_dir($fixture_dir)) {
        foreach (['video' => $video, 'image' => $image_buttons] as $type => $buttons) {
            ob_start();
            render_image_toolbar($buttons);
            file_put_contents($fixture_dir . '/' . $type . '.html', ob_get_clean());
        }
    }
    $check($image_buttons[0]['panel'] === 'edit' && $image_buttons[0]['icon'] === 'icon-pencil-ruler'
        && str_contains($image_buttons[0]['href'], 'pages/view/image_tools.php'), 'Missing shared Edit Image launcher');
    $heic = ['file_extension' => 'heic'] + $resource;
    $check(
        resource_image_edit_tools($heic, ['ref' => $ref], 'image/heic')[0]['icon'] === 'icon-wand-sparkles',
        'Permitted HEIC tool missing from the rail'
    );
    $GLOBALS['plugins'] = $plugin_names;
    $without_ai = $toolbar($resource, 'image/png');
    $check(
        count($without_ai) === 1 && isset($without_ai[0]['data_attributes']['lightbox']),
        'Only Lightbox should remain without OpenAI GPT'
    );
    $GLOBALS['plugins'] = array_merge($plugin_names, ['openai_gpt']);
    $check(isset($image_buttons[1]['data_attributes']['lightbox']), 'Lightbox binding missing');

    $formats = $GLOBALS['image_toolbar_allowed_extensions'] ?? [];
    $GLOBALS['image_toolbar_allowed_extensions'] = ['JpG', 'DnG', 'mp4', 'pdf'];
    $check($toolbar($resource, 'image/png') === [], 'Removed PNG still offered AI editing or Lightbox');
    $check($toolbar($heic, '') === [], 'Removed HEIC still used the extension fallback');
    $check($toolbar($pdf_resource, $pdf_mime) === $pdf, 'A configured PDF was treated as an image');
    $check(resource_view_lightbox_button($resource, 'video/mp4') === null, 'Configured video offered Lightbox');
    $check(!image_toolbar_supports_image($resource, ''), 'Configured video passed the image fallback');
    $dng = ['file_extension' => 'DNG'] + $resource;
    $check(count($toolbar($dng, 'image/x-adobe-dng')) === 2, 'Added DNG missing preview or AI editing');
    $check(count($toolbar($dng, 'application/octet-stream')) === 2, 'Configured image fallback failed');
    $check(!image_toolbar_supports_image($dng, 'video/mp4'), 'Image extension overrode a detected video');
    $jpeg = ['file_extension' => 'jpeg'] + $resource;
    $check(!image_toolbar_supports_image($jpeg, 'image/jpeg'), 'JPG enabled a removed JPEG extension');
    $GLOBALS['image_toolbar_allowed_extensions'] = [];
    $check($toolbar($dng, 'image/x-adobe-dng') === [], 'Empty image list still offered actions');
    $GLOBALS['image_toolbar_allowed_extensions'] = $formats;

    // Rewriting the preview changes the timestamp in the PDF link compared above.
    $screen = get_resource_path($ref, true, 'scr', false, 'jpg');
    $image = imagecreatetruecolor(1, 1);
    $check(imagepng($image, $screen), 'Could not create an invalid AI source');
    $check(resource_image_edit_tools($resource, ['ref' => $ref], 'image/png') === [], 'AI accepted a renamed PNG');
    $check(imagejpeg($image, $screen), 'Could not restore the AI JPEG preview');
    imagedestroy($image);

    $titled = ['field' . $GLOBALS['view_title_field'] => '<b>Preview</b> & title'] + $resource;
    $check(
        $toolbar($titled, 'image/png')[1]['data_attributes']['title'] === 'Preview & title',
        'Lightbox should display the visible title as text'
    );
    $GLOBALS['userpermissions'][] = 'f-' . $GLOBALS['view_title_field'];
    $check($toolbar($titled, 'image/png')[1]['data_attributes']['title'] === '', 'Hidden title in Lightbox');
    array_pop($GLOBALS['userpermissions']);

    $GLOBALS['panoramic_viewer_restypes'] = [$resource['resource_type']];
    $vr = $toolbar($resource, 'image/png');
    $check(
        count($vr) === 2 && $vr[1]['icon'] === 'icon-rectangle-goggles',
        'VR did not replace lightbox preview'
    );
    $GLOBALS['image_toolbar_allowed_extensions'] = [];
    $check($toolbar($resource, 'image/png') === [], 'VR ignored the shared image list');
    $check($toolbar(['file_extension' => 'png'] + $resource, '') === [], 'VR used a disabled image fallback');
    $video_vr = $toolbar($resource, 'video/mp4');
    $check(($video_vr[1]['icon'] ?? '') === 'icon-rectangle-goggles', 'Disabling images blocked video VR');
    $GLOBALS['image_toolbar_allowed_extensions'] = $formats;
    $GLOBALS['panoramic_viewer_restypes'] = [];

    $locked = $resource;
    $locked['lock_user'] = (int) $GLOBALS['userref'] + 1;
    $check($toolbar($locked, 'video/mp4') === [], 'Editing actions shown for another user lock');
    $GLOBALS['k'] = 'external';
    $check($toolbar($resource, 'video/mp4', ['k' => 'external']) === [], 'Editing actions shown on external share');
    $GLOBALS['k'] = '';
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'A'];
    $restricted = $resource;
    $restricted['access'] = RESOURCE_ACCESS_RESTRICTED;
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $ref]);
    $GLOBALS['get_resource_data_cache'] = [];
    $GLOBALS['download_access_cache'] = [];
    $check($toolbar($restricted, 'video/mp4') === [], 'Video actions shown without edit/download access');
    $restricted_pdf = ['file_extension' => 'pdf'] + $restricted;
    $check($toolbar($restricted_pdf, $pdf_mime) === [], 'PDF actions shown without required access');
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_FULL, 'i', $ref]);
    $GLOBALS['get_resource_data_cache'] = [];
    $GLOBALS['download_access_cache'] = [];
    $GLOBALS['userpermissions'] = ['s', 'e0', 'c', 'g', 'f*'];
    $GLOBALS['resource_access_cache'] = [];
    $GLOBALS['videosplice_allowed_extensions'] = [];
    $GLOBALS['video_tracks_permitted_video_extensions'] = [];
    $check(count(resource_image_edit_tools($resource, ['ref' => $ref], 'video/mp4')) === 1, 'Configured format restrictions ignored');

    $file = ['file_extension' => 'PDF'];
    $check(image_toolbar_matches_file_type($file, '', ['pdf']), 'Case-insensitive fallback failed');
    $check(
        image_toolbar_matches_file_type($file, 'application/octet-stream', ['pdf']),
        'Generic MIME fallback failed'
    );
    $check(!image_toolbar_matches_file_type($file, 'image/png', ['pdf']), 'MIME mismatch fell back to extension');
    $check(image_toolbar_matches_file_type([], 'VIDEO/MP4; charset=binary', ['mp4']), 'MIME normalisation failed');
    $GLOBALS['plugins'] = [];
    $GLOBALS['hook_cache'] = [];
    $check($toolbar($resource, 'video/mp4') === [], 'Disabled plugins contributed buttons');

    // Read the real original's MIME type through the full render path.
    copy($paths[1], $original);
    $GLOBALS['plugins'] = array_merge($plugin_names, ['openai_gpt']);
    $GLOBALS['hook_cache'] = [];
    ob_start();
    render_preview_container($resource);
    $html = ob_get_clean();
    $check(str_contains($html, 'pages/view/image_tools.php') && !str_contains($html, 'icon-wand-sparkles'), 'Original image MIME not used during rendering');
    $check(!str_contains($html, 'icon-file-video-camera'), 'Extension overrode original image MIME');

    // Only the editor can use the screen JPEG when the requested PNG preview is missing.
    $check(
        $toolbar(['preview_extension' => 'png'] + $resource, 'image/png') === [$image_buttons[0]],
        'A missing PNG preview should leave only the image editor'
    );

    // A plugin needs only the Edit Image hook, including when it is the only contributor.
    $GLOBALS['hook_cache']['image_edit_tools|view'] = [static function (array &$tools) {
        $tools[] = ['name' => 'First', 'icon' => 'icon-pencil', 'page' => '/first'];
        $tools[] = ['name' => 'Second', 'icon' => 'icon-brush', 'page' => '/second'];
    }];
    $GLOBALS['plugins'] = [];
    $GLOBALS['hook_cache']['image_toolbar_buttons|view'] = [];
    $buttons = $toolbar($heic, 'image/heic');
    $check(
        count($buttons) === 2 && $buttons[0]['panel'] === 'edit' && isset($buttons[1]['data_attributes']['lightbox']),
        'Two tool pages should share one editor launcher alongside Lightbox'
    );
    $check(
        array_column(resource_image_edit_tools($heic, ['ref' => $ref]), 'page') === ['/first', '/second'],
        'Registered tool pages lost their order'
    );

    ob_start();
    render_image_toolbar([[
        'icon' => 'icon-maximize-2', 'label' => 'Preview', 'href' => '/preview',
        'data_attributes' => ['lightbox' => 'preview', 'title' => '"<Title>"', 'bad" onclick="bad' => 'bad'],
    ]]);
    $html = ob_get_clean();
    $check(str_contains($html, 'data-lightbox="preview"'), 'Lightbox data attribute missing');
    $check(str_contains($html, '&quot;&lt;Title&gt;&quot;'), 'Data attribute value not escaped');
    $check(!str_contains($html, 'onclick'), 'Unsafe data attribute name rendered');
});
