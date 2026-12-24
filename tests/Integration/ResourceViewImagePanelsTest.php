<?php

declare(strict_types=1);

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('renders permitted image navigation and image tool panels', function () use (&$cleanup): void {
    $names = [
        'plugins', 'hook_cache', 'userpermissions', 'k', 'access', 'resource_access_cache',
        'external_share_view_as_internal', 'get_resource_data_cache', 'download_access_cache',
        'edit_access_for_contributor', 'open_access_for_contributor',
    ];
    $saved = [];
    foreach ($names as $name) {
        $saved[$name] = $GLOBALS[$name] ?? null;
    }
    $check = static function (bool $condition, string $message): void {
        expect((bool) $condition)->toBeTrue($message);
    };
    $render = static function (array $resource): string {
        ob_start();
        try {
            render_preview_container($resource);
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    };
    $ref = null;
    $cleanup = static function () use (&$saved, &$ref): void {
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

    $GLOBALS['plugins'] = [];
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0', 'c'];
    $GLOBALS['k'] = '';
    $GLOBALS['external_share_view_as_internal'] = false;
    $GLOBALS['edit_access_for_contributor'] = false;
    $GLOBALS['open_access_for_contributor'] = false;
    $ref = create_resource(1, 0);
    $resource = get_resource_data($ref);
    $html = $render($resource);
    foreach (['replace', 'upload', 'edit'] as $name) {
        $check(str_contains($html, 'data-resource-image-panel="' . $name . '"'), 'Missing panel: ' . $name);
    }
    foreach (['replace', 'upload'] as $name) {
        $check(
            str_contains($html, 'data-resource-image-panel-target="' . $name . '"'),
            'Toolbar did not target ' . $name
        );
    }
    $document = new DOMDocument();
    $document->loadHTML($html);
    $xpath = new DOMXPath($document);
    $overlay_panels = $xpath->query(
        '//*[contains(@class, "resource-image-panels")]//*[@data-resource-image-panel]'
    );
    $check(
        $overlay_panels->length === 3,
        'Tool panels are not contained in the overlay'
    );
    foreach (['upload' => 'upload_preview.php', 'replace' => 'replace.php'] as $name => $page) {
        $button = $xpath->query('//*[@data-resource-image-panel-target="' . $name . '"]')->item(0);
        $check(
            str_contains($button->getAttribute('data-resource-image-panel-url'), 'pages/view/' . $page),
            'Tool did not use its dedicated panel page: ' . $name
        );
    }
    $check(
        $xpath->query('//*[@data-resource-image-panel and @hidden]')->length === 3,
        'Panels not initially hidden'
    );
    $check(!str_contains($html, '<iframe'), 'Inactive panels eagerly loaded pages');

    $GLOBALS['plugins'] = ['image_panel_test'];
    // Supply a plugin callback through the established hook cache without installing a test plugin.
    $GLOBALS['hook_cache'] = ['image_toolbar_panels|view' => [static function (
        array &$panels,
        array &$buttons,
        array $resource,
        array $params
    ): void {
        $panels['pdf-annotations'] = ['label' => 'Annotations "<test>"', 'mode' => 'inline'];
        $buttons[] = [
            'icon' => 'icon-pencil',
            'label' => 'Annotations',
            'href' => generateURL('/annotations.php', $params, ['ref' => (int) $resource['ref']]),
            'panel' => 'pdf-annotations',
        ];
    }]];
    $html = $render($resource);
    $check(str_contains($html, 'data-resource-image-panel="pdf-annotations"'), 'Plugin panel missing');
    $check(
        str_contains($html, 'data-resource-image-panel-target="pdf-annotations"'),
        'Plugin button not connected'
    );
    $check(str_contains($html, 'Annotations &quot;&lt;test&gt;&quot;'), 'Plugin panel label not escaped');
    $GLOBALS['plugins'] = [];
    $GLOBALS['hook_cache'] = [];
    $check(!str_contains($render($resource), 'pdf-annotations'), 'Disabled plugin added a panel');

    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $check(
        !str_contains($render($resource), 'data-resource-image-panel-target='),
        'Editing controls shown without access'
    );
    ob_start();
    render_resource_image_panels(['bad" onclick="bad' => ['label' => 'Unsafe']]);
    $check(ob_get_clean() === '', 'Unsafe panel name accepted');
});
