<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

require_once dirname(__DIR__, 2) . '/include/csv_functions.php';

$fixtures = null;
$import_file = null;
beforeEach(function () use (&$fixtures, &$import_file): void {
    $fixtures = new IntegrationFixtures([
        'lang', 'userpermissions', 'usergroup', 'can_set_admin_usergroup_perms_array',
    ]);
    unset($GLOBALS['can_set_admin_usergroup_perms_array']);
    register_plugin_language('csv_user_import');
    $import_file = tmpfile();
    expect($import_file)->not->toBeFalse();
});
afterEach(function () use (&$fixtures, &$import_file): void {
    if (is_resource($import_file)) {
        fclose($import_file);
    }
    $fixtures?->cleanUp();
});

it('validates and imports users with required, optional and extended CSV columns', function (string $columns) use (&$fixtures, &$import_file): void {
    $id = generateRandomTestID(10);
    $group = $fixtures->group('Imported accounts ' . $id, 's,g');
    $headers = ['username', 'email'];
    $names = ['csv_a_' . $id, 'csv_b_' . $id];
    $emails = [$names[0] . '@example.invalid', $names[1] . '@example.invalid'];
    $password = 'CsvTest-' . generateSecureKey(18) . '!7';
    $rows = [[$names[0], $emails[0]], [$names[1], $emails[1]]];

    if ($columns !== 'minimum') {
        $headers = [...$headers, 'password', 'fullname'];
        $rows[0] = [...$rows[0], $password, 'Shared example name'];
        $rows[1] = [...$rows[1], $password, 'Shared example name'];
        $rows[] = ['csv_c_' . $id, 'csv_c_' . $id . '@example.invalid', '', ''];
    }
    if ($columns === 'extended') {
        $headers = [...$headers, 'account_expires', 'comments', 'ip_restrict', 'lang'];
        $rows[0] = [...$rows[0], '2099-12-31', 'Imported IPv4 account', '192.0.2.*', 'fr'];
        $rows[1] = [...$rows[1], '2099-12-31', 'Imported IPv6 account', '2001:db8::*', ''];
        $rows[2] = [...$rows[2], '', '', '', ''];
    }
    foreach ([$headers, ...$rows] as $row) {
        fputcsv($import_file, $row, escape: '');
    }
    fflush($import_file);
    $path = stream_get_meta_data($import_file)['uri'];
    $messages = [];
    expect(csv_user_import_process($path, $group, $messages))->toBeTrue();
    $usernames = array_column($rows, 0);
    foreach ($usernames as $username) {
        expect(get_user_by_username($username))->toBeFalse();
    }

    $imported = csv_user_import_process($path, $group, $messages, true);
    $refs = array_map('get_user_by_username', $usernames);
    foreach (array_filter($refs) as $ref) {
        $fixtures->trackUser($ref);
    }
    expect($imported)->toBeTrue();
    foreach ($refs as $index => $ref) {
        expect($ref)->toBeInt();
        $user = get_user($ref);
        expect($user)->toMatchArray(['username' => $rows[$index][0], 'email' => $rows[$index][1], 'usergroup' => $group]);
        $secret = ps_value('SELECT password AS value FROM user WHERE ref = ?', ['i', $ref], '');
        expect($secret !== '')->toBeTrue();
        if (!empty($rows[$index][2])) {
            expect(rs_password_verify($password, $secret, ['username' => $user['username']]))->toBeTrue();
            expect($user['fullname'])->toBe('Shared example name');
        }
        if ($columns === 'extended' && $index < 2) {
            expect($user['account_expires'])->toStartWith('2099-12-31');
            expect($user)->toMatchArray([
                'comments' => $rows[$index][5], 'ip_restrict_user' => $rows[$index][6],
                'lang' => $rows[$index][7] ?: $GLOBALS['defaultlanguage'],
            ]);
        }
    }
    if ($columns !== 'minimum') {
        expect(trim((string) get_user($refs[2])['fullname']))->toBe('');
    }
})->with(['minimum', 'selected', 'extended']);

it('reports missing, duplicate and malformed user CSV values before writing any accounts', function () use (&$fixtures, &$import_file): void {
    $id = generateRandomTestID(10);
    $existing_name = 'csv_existing_' . $id;
    $existing_email = $existing_name . '@example.invalid';
    $existing = $fixtures->user($existing_name);
    ps_query('UPDATE user SET email = ? WHERE ref = ?', ['s', $existing_email, 'i', $existing]);
    $unused = 'csv_unused_' . $id;
    $rows = [
        ['username', 'email', 'account_expires', 'ip_restrict', 'lang'],
        ['', $unused . '@example.invalid', '', '', ''],
        [$unused, '', '', '', ''],
        [$existing_name, $unused . '@example.invalid', '', '', ''],
        [$unused, $existing_email, '', '', ''],
        [$unused, $unused . '@example.invalid', '31/12/2099', '192.0.2.999', 'invalid-language'],
        [$unused, $unused . '@example.invalid', '', '2001:db8::gg', ''],
    ];
    foreach ($rows as $row) {
        fputcsv($import_file, $row, escape: '');
    }
    fflush($import_file);
    $messages = [];
    expect(csv_user_import_process(stream_get_meta_data($import_file)['uri'], 2, $messages))->toBeFalse();
    expect(implode("\n", $messages))->toContain(
        'Mandatory column "username" cannot be empty', 'Mandatory column "email" cannot be empty',
        'Username "' . $existing_name . '" exists', 'Email "' . $existing_email . '" exists',
        '"31/12/2099" is not a valid date', '"192.0.2.999" is not a valid IP',
        '"2001:db8::gg" is not a valid IP', '"invalid-language" is not a valid language ID',
    );
    expect(get_user_by_username($unused))->toBeFalse();
});

it('flags repeated usernames and emails in one upload before any accounts are created', function (
    bool $optional
) use (&$import_file): void {
    $id = generateRandomTestID(12);
    $username = 'csvreader' . $id;
    $email = $username . '@example.invalid';
    $columns = ['username', 'email'];
    $rows = [[$username, $email], [strtoupper($username), 'other' . $email], ['another' . $id, strtoupper($email)]];
    if ($optional) {
        $columns = [...$columns, 'password', 'fullname'];
    }
    fputcsv($import_file, $columns, escape: '');
    $password = 'Csv7!' . $id;
    foreach ($rows as $row) {
        fputcsv($import_file, $optional ? [...$row, $password, 'Shared full name'] : $row, escape: '');
    }
    fflush($import_file);
    $messages = [];
    $file = stream_get_meta_data($import_file)['uri'];
    expect(csv_user_import_process($file, 2, $messages))->toBeFalse()
        ->and($messages)->toContain('Line 3 repeats the username from line 2.', 'Line 4 repeats the email from line 2.')
        ->and(get_user_by_username($username))->toBeFalse()
        ->and(get_user_by_username('another' . $id))->toBeFalse();
    $messages = [];
    expect(csv_user_import_process($file, 2, $messages, true))->toBeFalse()
        ->and(get_user_by_username($username))->toBeFalse()
        ->and(get_user_by_username('another' . $id))->toBeFalse();
})->with(['minimum columns' => [false], 'selected columns' => [true]]);

it('rejects out-of-scope destinations and security columns before creating an account', function () use (
    &$fixtures,
    &$import_file
): void {
    $id = generateRandomTestID(12);
    $manager = $fixtures->group('Import manager ' . $id, 'u,U');
    $allowed = $fixtures->group('Import child ' . $id, 's');
    $outside = $fixtures->group('Import outside ' . $id, 's');
    expect(save_usergroup($allowed, ['parent' => $manager]))->not->toBeFalse();
    $username = 'csv_denied_' . $id;
    fputcsv($import_file, ['username', 'email', 'password', 'approved'], escape: '');
    fputcsv($import_file, [$username, $username . '@example.invalid', 'CsvTest7!' . $id, '1'], escape: '');
    fflush($import_file);
    $path = stream_get_meta_data($import_file)['uri'];

    $GLOBALS['userpermissions'] = ['u', 'U'];
    $GLOBALS['usergroup'] = $manager;
    foreach ([$outside, 1, $allowed] as $destination) {
        $messages = [];
        expect(csv_user_import_process($path, $destination, $messages))->toBeFalse();
        expect(csv_user_import_process($path, $destination, $messages, true))->toBeFalse();
        expect(get_user_by_username($username))->toBeFalse();
    }

    rewind($import_file);
    ftruncate($import_file, 0);
    fputcsv($import_file, ['username', 'email', 'password'], escape: '');
    fputcsv($import_file, [$username, $username . '@example.invalid', 'CsvTest7!' . $id], escape: '');
    fflush($import_file);
    $messages = [];
    expect(csv_user_import_process($path, $allowed, $messages))->toBeTrue();
    expect(csv_user_import_process($path, $allowed, $messages, true))->toBeTrue();
    $created = get_user_by_username($username);
    expect($created)->toBeInt()->and(get_user($created)['usergroup'])->toBe($allowed);
    $fixtures->trackUser($created);
});

it('renders unsupported CSV headers as text in the preview', function () use (&$fixtures): void {
    $fixtures->plugin('csv_user_import');
    $manager = $fixtures->user('csvpreview' . generateRandomTestID(10), 3);
    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
    $headers = $server->signInFixtureUser($manager);
    $path = '/plugins/csv_user_import/pages/csv_user_import.php';
    $form = $server->request($path, headers: $headers);
    expect($form['status'])->toBe(200)
        ->and($form['body'])->not->toBeEmpty();
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[@id="upload_csv_form"]');

    $csv = tempnam(sys_get_temp_dir(), 'rs_csv_preview_');
    expect($csv)->not->toBeFalse();
    $fixtures->onCleanup(static function () use ($csv): void {
        if (is_file($csv)) {
            unlink($csv);
        }
    });
    $stream = fopen($csv, 'w');
    expect($stream)->not->toBeFalse();
    $malicious_header = '</textarea><b data-csv-marker="unsafe">';
    fputcsv($stream, ['username', 'email', $malicious_header], escape: '');
    fclose($stream);

    $upload = $server->request($path, [
        'user_' . $manager . '_csv_user_batch_uploaded_data' => new CURLFile($csv, 'text/csv', 'preview.csv'),
        'user_group_selector' => 2,
    ] + $fields, $headers);
    $document = new DOMDocument();
    $document->loadHTML($upload['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($upload['status'])->toBe(200)
        ->and($xpath->query('//b[@data-csv-marker="unsafe"]')->length)->toBe(0)
        ->and($xpath->evaluate('string(//textarea)'))->toContain($malicious_header);
});
