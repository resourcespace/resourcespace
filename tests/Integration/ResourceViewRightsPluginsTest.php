<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('renders consent and licence controls only for permitted users', function () use (&$cleanup): void {
    $names = [
        'plugins', 'hook_cache', 'pagename', 'resource', 'ref', 'access', 'edit_access', 'k', 'lang',
        'userpermissions', 'open_access_for_contributor', 'edit_access_for_contributor',
        'get_resource_data_cache', 'resource_access_cache', 'consent_usage_mediums',
    ];
    $saved = [];
    foreach ($names as $name) {
        if (array_key_exists($name, $GLOBALS)) {
            $saved[$name] = $GLOBALS[$name];
        }
    }
    $get = $_GET;
    $post = $_POST;
    $fixtures = new IntegrationFixtures();
    $resource = $consent = $license = 0;
    $created_tables = [];
    $check = static function (bool $condition, string $message): void {
        expect((bool) $condition)->toBeTrue($message);
    };
    $render = static function (array $record): string {
        ob_start();
        try {
            render_resource_view_rights($record);
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    };
    $cleanup = static function () use (
        $fixtures,
        &$resource,
        &$consent,
        &$license,
        &$created_tables,
        &$get,
        &$post,
        &$names,
        &$saved
    ): void {
        $GLOBALS['plugins'] = [];
        if ($resource > 0) {
            ps_query('DELETE FROM resource_consent WHERE resource = ?', ['i', $resource]);
        }
        if ($consent > 0) {
            ps_query('DELETE FROM consent WHERE ref = ?', ['i', $consent]);
        }
        if ($license > 0) {
            ps_query('DELETE FROM resource_license WHERE license = ?', ['i', $license]);
            ps_query('DELETE FROM license WHERE ref = ?', ['i', $license]);
        }
        $fixtures->cleanUp();
        // Only drop tables created by this fixture, from the static allowlist above.
        foreach ($created_tables as $table) {
            ps_query('DROP TABLE ' . $table);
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
    $GLOBALS['plugins'] = [];
    $GLOBALS['pagename'] = 'rights';
    $GLOBALS['open_access_for_contributor'] = false;
    $GLOBALS['edit_access_for_contributor'] = false;
    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0', 'cm', 'lm'];
    foreach (['consent', 'resource_consent', 'license', 'resource_license'] as $table) {
        if (
            ps_query(
                'SELECT TABLE_NAME FROM information_schema.TABLES'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                ['s', $table]
            ) === []
        ) {
            $created_tables[] = $table;
        }
    }
    foreach (['consentmanager', 'licensemanager'] as $plugin) {
        CheckDBStruct(__DIR__ . '/../../plugins/' . $plugin . '/dbstruct');
        register_plugin($plugin);
        register_plugin_language($plugin);
    }
    $resource = $fixtures->resource(1, 0);
    $protected = $fixtures->resource(1, -2);
    $record = get_resource_data($resource);
    ps_query(
        'INSERT INTO consent (name, consent_usage, created_by) VALUES (?, ?, ?)',
        ['s', 'Consent <test & name>', 's', 'Consent <usage>', 'i', $GLOBALS['userref']]
    );
    $consent = sql_insert_id();
    ps_query('INSERT INTO resource_consent (resource, consent) VALUES (?, ?)', ['i', $resource, 'i', $consent]);
    ps_query(
        'INSERT INTO license (holder, license_usage, description) VALUES (?, ?, ?)',
        ['s', 'Licence <test & holder>', 's', 'Licence <usage>', 's', 'Licence <description>']
    );
    $license = sql_insert_id();
    ps_query('INSERT INTO resource_license (resource, license) VALUES (?, ?)', ['i', $resource, 'i', $license]);
    $GLOBALS['pagename'] = 'info';
    $GLOBALS['resource'] = null;

    // Exercise actual plugin hooks, including both plugins adding the same tab.
    foreach ([[], ['consentmanager'], ['licensemanager'], ['consentmanager', 'licensemanager']] as $plugins) {
        $GLOBALS['plugins'] = $plugins;
        $GLOBALS['hook_cache'] = [];
        $tabs = get_resource_view_tabs($record);
        $check(
            count(array_keys($tabs, 'rights', true)) === (int) ($plugins !== [])
            && !in_array('analytics', $tabs, true) && resource_view_tab('analytics') === 'analytics',
            'Rights/Analytics tab availability is inconsistent'
        );
        // Disabled/denied HTTP status handling is covered by test 002120.
        $html = $plugins === [] ? '' : $render($record);
        $check(
            str_contains($html, 'Consent &lt;test &amp; name&gt;') === in_array('consentmanager', $plugins)
            && str_contains($html, 'Licence &lt;test &amp; holder&gt;') === in_array('licensemanager', $plugins),
            'Rights did not render exactly the enabled plugin content'
        );
        $check(
            substr_count($html, 'role="tablist"') === (int) (count($plugins) === 2)
            && substr_count($html, 'data-segmented-panel') === count($plugins),
            'Rights segmented-control or empty-state contract failed'
        );
    }
    $check(
        !str_contains($html, 'Licence <usage>') && str_contains($html, 'Licence &lt;usage&gt;')
        && !str_contains($html, 'Consent <usage>') && str_contains($html, 'Consent &lt;usage&gt;'),
        'Plugin usage output was not escaped'
    );
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check(
        $xpath->query('//*[@role="tabpanel" and not(@hidden)]')->length === 1
        && $xpath->query('//*[@role="tabpanel" and @hidden]')->length === 1,
        'Rights must include both panels with only one initially visible'
    );
    foreach ($xpath->query('//*[@role="tab"]') as $tab) {
        $check(
            $xpath->query('//*[@id="' . $tab->getAttribute('aria-controls')
                . '" and @aria-labelledby="' . $tab->getAttribute('id') . '"]')->length === 1,
            'Rights tab and panel accessible names are disconnected'
        );
    }
    $_GET['rights_panel'] = 'licenses';
    $selected_license = $render($record);
    $document->loadHTML($selected_license, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check(
        $xpath->query('//*[@id="resource-rights-' . $resource . '-licenses" and not(@hidden)]')->length === 1
        && $xpath->query('//*[@id="resource-rights-' . $resource . '-licenses-tab" and @aria-selected="true"]')
            ->length === 1,
        'Rights did not reopen the requested licence segment'
    );
    foreach (['unsupported', ['licenses']] as $invalid_panel) {
        $_GET['rights_panel'] = $invalid_panel;
        $document->loadHTML($render($record), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $check(
            $xpath->query('//*[@id="resource-rights-' . $resource . '-consents" and not(@hidden)]')->length === 1,
            'Invalid Rights segment did not fall back to the first permitted panel'
        );
    }
    $_GET = [];

    ob_start();
    try {
        render_resource_view_custom_panels($record);
        $custom_panels = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $check(
        !str_contains($custom_panels, 'Consent &lt;test') && !str_contains($custom_panels, 'Licence &lt;test'),
        'Rights plugin records were duplicated below ordinary tabs'
    );

    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $readonly = $render($record);
    $check(
        str_contains($readonly, 'Consent &lt;test') && str_contains($readonly, 'Licence &lt;test')
        && !str_contains($readonly, '/pages/edit.php') && !str_contains($readonly, '/pages/unlink.php'),
        'Read-only Rights lost content or exposed editing controls'
    );

    $actions = static function (string $html) use ($document, $resource, $check): array {
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $actions = [];
        foreach (['consentmanager', 'licensemanager'] as $plugin) {
            $links = $xpath->query('//a[contains(@href, "/plugins/' . $plugin . '/pages/")]');
            foreach ($links as $link) {
                $url = parse_url($link->getAttribute('href'));
                parse_str($url['query'], $params);
                $check($params['resource'] === (string) $resource, 'Rights action targeted the wrong resource');
                $actions[] = [$plugin, basename($url['path']), $params['ref']];
            }
        }
        return $actions;
    };

    $GLOBALS['userpermissions'] = ['s', 'g', 'f*', 'e0'];
    $local_actions = [
        ['consentmanager', 'unlink.php', (string) $consent],
        ['licensemanager', 'edit.php', 'new'],
        ['licensemanager', 'unlink.php', (string) $license],
    ];
    expect($actions($render($record)))->toEqualCanonicalizing([
        ...$local_actions,
        ['licensemanager', 'edit.php', (string) $license],
    ]);

    // Editing a shared licence requires write access to every linked resource.
    ps_query('INSERT INTO resource_license (resource, license) VALUES (?, ?)', ['i', $protected, 'i', $license]);
    expect($actions($render($record)))->toEqualCanonicalizing($local_actions);
    $_GET['k'] = 'external';
    $check(!in_array('rights', get_resource_view_tabs($record), true), 'External share gained a Rights tab');
    $_GET = [];
    ps_query('DELETE FROM resource_consent WHERE resource = ?', ['i', $resource]);
    ps_query('DELETE FROM resource_license WHERE resource = ?', ['i', $resource]);
    $licenses_only = $render($record);
    $check(
        in_array('rights', get_resource_view_tabs($record), true)
        && str_contains($licenses_only, 'data-resource-rights-create="licenses"')
        && !str_contains($licenses_only, 'resource-rights-' . $resource . '-consents')
        && !str_contains($licenses_only, 'role="tablist"'),
        'An editor without linked records should see licence creation alone'
    );
    expect($actions($licenses_only))->toBe([['licensemanager', 'edit.php', 'new']]);

    $GLOBALS['userpermissions'] = ['s', 'g', 'f*'];
    $check(
        !in_array('rights', get_resource_view_tabs($record), true),
        'Empty plugins displayed Rights without a permitted record or creation action'
    );
    ob_start();
    try {
        render_tab_row($record, 'rights');
        $row = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $check(
        !str_contains($row, 'id="rights"') && str_contains($row, 'data-resource-tab="info"'),
        'The resource view included an empty Rights tab or selected a hidden destination'
    );
    $GLOBALS['userpermissions'][] = 'cm';
    $consents_only = $render($record);
    $check(
        in_array('rights', get_resource_view_tabs($record), true)
        && str_contains($consents_only, 'plugins/consentmanager/pages/edit.php')
        && !str_contains($consents_only, 'resource-rights-' . $resource . '-licenses')
        && !str_contains($consents_only, 'role="tablist"'),
        'Plugin availability did not include its own creation controls or exclude the empty licence panel'
    );
    $check(
        $GLOBALS['pagename'] === 'info' && $GLOBALS['resource'] === null,
        'Rights rendering leaked page/resource context'
    );
});
