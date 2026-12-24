<?php

declare(strict_types=1);

$cleanup = null;
afterEach(function () use (&$cleanup): void {
    if ($cleanup !== null) {
        $cleanup();
        $cleanup = null;
    }
});

it('deletes alternative files only for authorised editors with access to the parent resource', function () use (&$cleanup): void {
    include_once __DIR__ . '/../../include/api_functions.php';
    include_once __DIR__ . '/../../include/api_bindings.php';

    global $userref, $userpermissions, $fstemplate_alt_threshold;

    $saved = [$userpermissions, $fstemplate_alt_threshold];
    $resource = create_resource(1, 0);
    $other = create_resource(1, 0);
    $alternative = add_alternative_file($resource, 'Delete access fixture', '', 'fixture.txt', 'txt', 7);
    $path = get_resource_path($resource, true, '', true, 'txt', true, 1, false, '', $alternative);
    file_put_contents($path, 'fixture');
    $check_denied = static function ($result, string $message) use ($resource, $alternative, $path): void {
        expect($result)->toBeFalse($message);
        expect(get_alternative_file($resource, $alternative))->not->toBeFalse($message);
        expect($path)->toBeFile($message);
    };
    $cleanup = static function () use (&$userpermissions, &$fstemplate_alt_threshold, &$saved, &$resource, &$other): void {
        [$userpermissions, $fstemplate_alt_threshold] = $saved;
        delete_resource($resource);
        delete_resource($other);
    };

    $userpermissions = ['s', 'g', 'e0'];
    ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $userref + 1000, 'i', $resource]);
    $check_denied(
        api_delete_alternative_file($resource, $alternative),
        'API deleted an alternative under another lock'
    );
    ps_query('UPDATE resource SET lock_user = 0 WHERE ref = ?', ['i', $resource]);
    $fstemplate_alt_threshold = $resource + 1;
    $check_denied(api_delete_alternative_file($resource, $alternative), 'API deleted a read-only alternative');
    $fstemplate_alt_threshold = 0;
    ps_query('UPDATE resource SET access = ? WHERE ref = ?', ['i', RESOURCE_ACCESS_CONFIDENTIAL, 'i', $resource]);
    unset($GLOBALS['resource_access_cache'][$resource]);
    $check_denied(api_delete_alternative_file($resource, $alternative), 'API deleted a confidential alternative');
    ps_query('UPDATE resource SET access = 0 WHERE ref = ?', ['i', $resource]);
    unset($GLOBALS['resource_access_cache'][$resource]);
    $check_denied(api_delete_alternative_file($other, $alternative), 'API deleted another resource\'s alternative');
    foreach ([$resource . '.5', (float) $resource, [$resource], 0] as $invalid_resource) {
        $check_denied(
            api_delete_alternative_file($invalid_resource, $alternative),
            'API accepted an invalid resource ID'
        );
    }
    foreach ([$alternative . '.5', (float) $alternative, [$alternative], 0] as $invalid_alternative) {
        $check_denied(
            api_delete_alternative_file($resource, $invalid_alternative),
            'API accepted an invalid alternative ID'
        );
    }
    $userpermissions = ['s', 'g'];
    $check_denied(api_delete_alternative_file($resource, $alternative), 'API deleted without edit permission');
    $userpermissions = ['s', 'g', 'A'];
    $check_denied(api_delete_alternative_file($resource, $alternative), 'API treated A as edit permission');
    $userpermissions = ['s', 'g', 'e0', 'A'];
    $check_denied(api_delete_alternative_file($resource, $alternative), 'API ignored A for an editor');

    $userpermissions = ['s', 'g', 'e0'];
    ps_query('UPDATE resource SET lock_user = ? WHERE ref = ?', ['i', $userref, 'i', $resource]);
    expect(api_delete_alternative_file($resource, $alternative))->toBeTrue();
    expect(get_alternative_file($resource, $alternative))->toBeFalse();
    expect($path)->not->toBeFile();
});
