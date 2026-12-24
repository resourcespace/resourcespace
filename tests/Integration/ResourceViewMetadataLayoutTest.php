<?php

declare(strict_types=1);

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('groups visible metadata fields and honours the selected tab', function () use (&$cleanup): void {
    $saved = [];
    foreach (['ref', 'access', 'extra', 'display_check_data', 'force_display_template_orderby'] as $name) {
        $saved[$name] = $GLOBALS[$name] ?? null;
    }
    $get = $_GET;
    $post = $_POST;
    $fields = [];
    $resource = 0;
    $first_tab = $tab = 0;
    $cleanup = static function () use (&$get, &$post, &$saved, &$fields, &$first_tab, &$tab, &$resource): void {
        $_GET = $get;
        $_POST = $post;
        foreach ($saved as $name => $value) {
            $GLOBALS[$name] = $value;
        }
        foreach ($fields as $field) {
            delete_resource_type_field($field);
        }
        foreach (array_filter([$first_tab, $tab]) as $tab_ref) {
            delete_tabs([$tab_ref]);
        }
        if ($resource > 0) {
            delete_resource($resource);
        }
    };

    $_GET = [];
    $_POST = [];
    $GLOBALS['force_display_template_orderby'] = false;
    $resource = create_resource(1, 0);
    $first_tab = create_tab(['name' => 'Metadata layout primary tab']);
    $tab = create_tab(['name' => 'Metadata layout secondary tab']);
    expect($first_tab)->toBeGreaterThan(0);
    expect($tab)->toBeGreaterThan(0)->not->toBe($first_tab);
    for ($index = 0; $index < 8; $index++) {
        $field = create_resource_type_field('Metadata layout ' . $index);
        $fields[] = $field;
        update_field($resource, $field, 'Layout value ' . $index);
    }
    $data = array_values(array_filter(
        get_resource_field_data($resource),
        static fn($field) => in_array($field['ref'], $fields)
    ));
    $by_ref = array_column($data, null, 'ref');
    $data = [];
    foreach ($fields as $index => $field) {
        $data[$index] = $by_ref[$field];
        $data[$index]['display_field'] = 1;
        $data[$index]['full_width'] = $index === 3;
        $data[$index]['tab'] = $index === 5 ? $tab : $first_tab;
    }
    $data[6]['display_field'] = 0;
    $data[7]['value'] = '';
    $data[5]['display_template'] = '[title]: [value]';
    $record = get_resource_data($resource);
    ob_start();
    render_metadata_tabs($data, $record);
    $html = ob_get_clean();
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check = static function (bool $condition, string $message): void {
        expect((bool) $condition)->toBeTrue($message);
    };
    $module = '//div[@class="metadata-tab-module"]';
    $group = $module . '/div[contains(@class,"metadata-groups")]';
    $check($xpath->query($group)->length === 2, 'Metadata tabs are missing their group wrappers');
    $check(
        $xpath->query($module . '/div[@class="segmented-control-container"]')->length === 1,
        'Segmented controls are outside the metadata module'
    );
    $check($xpath->query($group . '[@hidden]')->length === 1, 'Inactive metadata tab is visible');
    $check(
        $xpath->query($group . '/div[@class="metadata-row"]/div[@class="metadata"]')->length === 5,
        'Narrow metadata fields did not share wrapping rows'
    );
    $check(
        $xpath->query($group . '/div[@class="metadata"][@data-metadata-field="' . $fields[3] . '"]')->length === 1,
        'Full-width metadata was placed inside a row'
    );
    $check(
        $xpath->query($group . '/div[@class="metadata-row"][count(div)=3]')->length === 1,
        'Consecutive narrow fields were split into separate rows'
    );
    $check(
        !str_contains($html, 'Layout value 6') && !str_contains($html, 'Layout value 7'),
        'Empty or hidden metadata was rendered'
    );
    $check(str_contains($html, 'Layout value 5'), 'Deferred display template was lost');
    $_GET['metadata_tab'] = $tab;
    ob_start();
    render_metadata_tabs($data, $record);
    $selected = ob_get_clean();
    $document->loadHTML($selected, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $selected_group = $group . '[@id="resource-metadata-' . $resource . '-' . $tab . '"][not(@hidden)]';
    $check(
        $xpath->query($selected_group)->length === 1,
        'Requested metadata tab was not selected'
    );
    ob_start();
    render_metadata_tabs([], $record);
    $empty = ob_get_clean();
    $check(!str_contains($empty, 'metadata-groups'), 'Empty metadata created a tab group');
});
