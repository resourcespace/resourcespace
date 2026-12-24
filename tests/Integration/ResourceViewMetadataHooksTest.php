<?php

declare(strict_types=1);

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('preserves metadata display hook context and restores state after plugin errors', function () use (&$cleanup): void {
    $names = [
        'plugins', 'hook_cache', 'pagename', 'resource', 'ref', 'access', 'extra',
        'display_check_data', 'metadata_hooks_fixture', 'force_display_template_orderby',
        'userpermissions', 'open_access_for_contributor', 'get_resource_data_cache',
        'resource_access_cache',
    ];
    $saved = [];
    foreach ($names as $name) {
        if (array_key_exists($name, $GLOBALS)) {
            $saved[$name] = $GLOBALS[$name];
        }
    }
    $directory = $GLOBALS['storagedir'] . '/plugins/metadata_hooks_fixture';
    $resource = 0;
    $fields = [];
    $get = $_GET;
    $post = $_POST;
    $check = static function (bool $condition, string $message): void {
        expect((bool) $condition)->toBeTrue($message);
    };
    $render = static function (array $fields, array $resource): string {
        ob_start();
        try {
            render_metadata_tabs($fields, $resource);
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    };
    $cleanup = static function () use (&$resource, &$fields, &$directory, &$get, &$post, &$names, &$saved): void {
        $GLOBALS['plugins'] = [];
        if ($resource > 0) {
            delete_resource($resource);
        }
        foreach ($fields as $field) {
            delete_resource_type_field($field);
        }
        if (is_file($directory . '/hooks/view.php')) {
            unlink($directory . '/hooks/view.php');
            rmdir($directory . '/hooks');
            rmdir($directory);
        }
        $_GET = $get;
        $_POST = $post;
        foreach ($names as $name) {
            if (array_key_exists($name, $saved)) {
                $GLOBALS[$name] = $saved[$name];
            } else {
                unset($GLOBALS[$name]);
            }
        }
    };

    $_GET = $_POST = [];
    $GLOBALS['plugins'] = ['metadata_hooks_fixture', 'consentmanager'];
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['pagename'] = 'info';
    // Registering another page's hooks must not redeclare shared plugin functions.
    register_plugin('consentmanager');
    $GLOBALS['resource'] = null;
    $GLOBALS['force_display_template_orderby'] = false;
    $GLOBALS['open_access_for_contributor'] = false;
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0'];
    $resource = create_resource(1, 0);
    foreach (['replace', 'suppress', 'process', 'prefix', 'restricted', 'hidden'] as $name) {
        $fields[$name] = create_resource_type_field('Metadata hook ' . $name);
        update_field($resource, $fields[$name], 'Fixture ' . $name);
        $check(
            get_data_by_field($resource, $fields[$name], true) === 'Fixture ' . $name,
            'Metadata fixture value was not saved: ' . $name
        );
    }
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $data = array_values(array_filter(
        get_resource_field_data($resource),
        static fn(array $field): bool => in_array($field['ref'], $fields)
    ));
    foreach ($data as &$field) {
        $field['display_field'] = $field['ref'] != $fields['hidden'];
        $field['hide_when_restricted'] = $field['ref'] == $fields['restricted'];
    }
    unset($field);
    $GLOBALS['metadata_hooks_fixture'] = $fields + ['rendered' => [], 'processed' => []];
    mkdir($directory . '/hooks', 0700, true);
    copy(testFixture('metadata_hooks/hooks/view.php', 'ResourceView'), $directory . '/hooks/view.php');
    $record = get_resource_data($resource);
    $html = $render($data, $record);
    $check(
        function_exists('HookMetadata_hooks_fixtureViewRenderfield'),
        'AJAX metadata did not load the enabled view hook file'
    );
    $check($GLOBALS['pagename'] === 'info' && $GLOBALS['resource'] === null, 'Metadata context leaked');
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $replacement = '//*[@data-metadata-field="' . $fields['replace'] . '"]';
    $check(
        $xpath->query($replacement . '//*[@id="metadata-hook-replacement"]')->length === 1
        && !str_contains($html, 'Fixture replace') && !str_contains($html, 'Fixture suppress'),
        'Metadata replacement/suppression contract was lost: ' . json_encode([
            'replacement_count' => $xpath->query($replacement . '//*[@id="metadata-hook-replacement"]')->length,
            'original_replace' => str_contains($html, 'Fixture replace'),
            'original_suppress' => str_contains($html, 'Fixture suppress'),
            'rendered' => $GLOBALS['metadata_hooks_fixture']['rendered'],
        ])
    );
    $check(
        str_contains($html, 'Fixture process View hook processing')
        && str_contains($html, 'metadata-hook-prefix') && str_contains($html, 'Fixture prefix')
        && !str_contains($html, 'Fixture hidden'),
        'Processing/prefix hooks or base field visibility were lost'
    );
    $counts = array_count_values($GLOBALS['metadata_hooks_fixture']['rendered']);
    $check(
        !isset($counts[$fields['hidden']]) && max($counts) === 1
        && !in_array($fields['replace'], $GLOBALS['metadata_hooks_fixture']['processed'])
        && !in_array($fields['suppress'], $GLOBALS['metadata_hooks_fixture']['processed']),
        'Metadata hooks ran more than once or processed replaced/hidden fields'
    );

    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_RESTRICTED, 'i', $resource]);
    $GLOBALS['resource_access_cache'] = [];
    $GLOBALS['get_resource_data_cache'] = [];
    $GLOBALS['metadata_hooks_fixture']['rendered'] = [];
    $restricted = $render($data, $record);
    $check(
        !str_contains($restricted, 'Fixture restricted')
        && !in_array($fields['restricted'], $GLOBALS['metadata_hooks_fixture']['rendered']),
        'Restricted field reached a plugin hook'
    );

    $GLOBALS['plugins'] = [];
    $GLOBALS['hook_cache'] = [];
    $plain = $render($data, $record);
    $check(
        str_contains($plain, 'Fixture replace') && !str_contains($plain, 'metadata-hook-replacement'),
        'Disabled plugin still changed metadata'
    );
    $fields['controller'] = create_resource_type_field('Metadata controller', 0, FIELD_TYPE_CHECK_BOX_LIST);
    $controller = get_resource_type_field($fields['controller']);
    $enabled_node = set_node(null, $fields['controller'], 'Enabled for this resource', null, null);
    add_resource_nodes($resource, [$enabled_node], false);
    $dependent = get_resource_type_field($fields['prefix']);
    $dependent['display_condition'] = $controller['name'] . '=Enabled for this resource';
    $GLOBALS['ref'] = 0;
    $GLOBALS['display_check_data'] = [];
    $check(
        check_display_condition(0, $dependent, [$controller], false, $resource, use_submitted_values: false),
        'Stored metadata condition used the preceding resource’s context'
    );
    $GLOBALS['plugins'] = ['metadata_hooks_fixture'];
    $GLOBALS['hook_cache'] = [];
    $GLOBALS['metadata_hooks_fixture']['throw'] = true;
    $level = ob_get_level();
    try {
        $render($data, $record);
        $check(false, 'Metadata hook exception was swallowed');
    } catch (RuntimeException $exception) {
        $check($exception->getMessage() === 'Metadata hook fixture failure', 'Unexpected metadata failure');
    }
    $check(
        ob_get_level() === $level && $GLOBALS['pagename'] === 'info' && $GLOBALS['resource'] === null,
        'Failing metadata hook leaked its buffer or context'
    );
});
