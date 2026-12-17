<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['userref', 'username', 'userpassword', 'password_min_length', 'password_min_alpha', 'password_min_numeric', 'password_min_uppercase', 'password_min_special']);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('validates password changes and consumes reset credentials', function () use (&$fixtures): void {
    $username = 'password_lifecycle_' . generateRandomTestID(6);
    $user = $fixtures->user($username);
    $old = rs_password_hash('RS' . $username . 'OriginalPassword1');
    ps_query('UPDATE user SET password = ?, login_tries = 4 WHERE ref = ?', ['s', $old, 'i', $user]);
    $GLOBALS['userref'] = $user;
    $GLOBALS['username'] = $username;
    $GLOBALS['userpassword'] = $old;
    foreach (
        ['password_min_length' => 12, 'password_min_alpha' => 1, 'password_min_numeric' => 1,
        'password_min_uppercase' => 1, 'password_min_special' => 1] as $name => $value
    ) {
        $GLOBALS[$name] = $value;
    }
    $reset = create_password_reset_key($username);
    $row = ps_query('SELECT * FROM user WHERE ref = ?', ['i', $user])[0];
    expect(strlen($reset) === 15 && $row['password_reset_hash'] !== '')->toBeTrue('Reset key not issued');
    expect($reset === substr(hash('sha256', date('Ymd') . $row['password_reset_hash'] . $username . $GLOBALS['scramble_key']), 0, 15))->toBeTrue('Reset key does not match stored credential');
    $replacement = create_password_reset_key($username);
    expect($reset !== $replacement)->toBeTrue('Reset issuance reused previous key');
    foreach (['short', 'onlylowercaseletters', 'NoNumericOrSpecial', 'NoSpecialCharacter1'] as $invalid) {
        $before = ps_query('SELECT * FROM user WHERE ref = ?', ['i', $user]);
        expect(change_password($invalid) !== true)->toBeTrue('Password policy accepted invalid password');
        expect(ps_query('SELECT * FROM user WHERE ref = ?', ['i', $user]) === $before)->toBeTrue('Rejected password changed account');
    }
    expect(change_password('ReplacementPassword2!') === true)->toBeTrue('Valid password change rejected');
    $before_reuse = ps_query("SELECT * FROM user WHERE ref = ?", ["i", $user]);
    expect(change_password("ReplacementPassword2!"))->toBe($GLOBALS["lang"]["password_matches_existing"])
        ->and(ps_query("SELECT * FROM user WHERE ref = ?", ["i", $user]))->toBe($before_reuse);
    $row = ps_query('SELECT * FROM user WHERE ref = ?', ['i', $user])[0];
    expect(rs_password_verify('ReplacementPassword2!', $row['password'], ['username' => $username]))->toBeTrue('New password not persisted');
    expect(!rs_password_verify('OriginalPassword1', $row['password'], ['username' => $username]))->toBeTrue('Old password still verifies');
    expect($row['password_reset_hash'] === null && $row['login_tries'] == 0 && !empty($row['password_last_change']))->toBeTrue('Password change did not clear reset credential/lockout or set change date');
});

it('rejects numeric-looking reset codes without an issued secret', function () use (&$fixtures): void {
    $prefix = 'magic_reset_' . generateRandomTestID(8) . '_';
    $username = '';
    for ($n = 0; $n < 2000000; $n++) {
        $candidate = $prefix . $n;
        $derived = substr(
            hash('sha256', date('Ymd') . $candidate . $GLOBALS['scramble_key']),
            0,
            15
        );
        if (preg_match('/^0e[0-9]{13}$/', $derived) === 1) {
            $username = $candidate;
            break;
        }
    }
    expect($username)->not->toBe('');
    $user = $fixtures->user($username);
    $password = 'OriginalPassword1!';
    expect(save_user($user, [
        'fullname' => 'Reset code test account', 'password' => $password, 'approved' => 1,
    ]))->toBeTrue();
    expect(ps_value('SELECT password_reset_hash AS value FROM user WHERE ref = ?', ['i', $user], null))->toBeNull();

    $server = new LocalTestServer();
    $fixtures->onCleanup($server->close(...));
    $server->configure(['baseurl' => $server->url]);
    $guest = $server->sessionHeaders('');
    $path = '/pages/user/user_change_password.php?rp=' . $user . '0e0000000000000';
    $get = $server->request($path, headers: $guest);
    expect($get['status'])->toBe(302)
        ->and($get['headers']['location'])->toContain('passwordlinkexpired');
    $post = $server->request(
        '/pages/user/user_change_password.php',
        ['rp' => $user . '0e0000000000000', 'save' => 'yes',
            'password' => 'ReplacementPassword2!', 'password2' => 'ReplacementPassword2!'],
        $guest
    );
    expect($post['status'])->toBe(302)
        ->and($post['headers']['location'])->toContain('passwordlinkexpired');
    $stored = ps_value('SELECT password AS value FROM user WHERE ref = ?', ['i', $user], '');
    expect(rs_password_verify($password, $stored, ['username' => $username]))->toBeTrue();

    $valid_key = create_password_reset_key($username);
    $valid_path = '/pages/user/user_change_password.php?rp=' . $user . $valid_key;
    $form = $server->request($valid_path, headers: $guest);
    expect($form['status'])->toBe(200)
        ->and($form['body'])->toContain('id="resetkey"');
    $fields = LocalTestServer::hiddenFields($form['body'], '//form[.//input[@id="resetkey"]]');
    $changed = $server->request(
        '/pages/user/user_change_password.php',
        $fields + ['save' => 'yes', 'password' => 'ReplacementPassword2!',
            'password2' => 'ReplacementPassword2!'],
        $guest
    );
    expect($changed['status'])->toBe(302);
    $stored = ps_value('SELECT password AS value FROM user WHERE ref = ?', ['i', $user], '');
    expect(rs_password_verify('ReplacementPassword2!', $stored, ['username' => $username]))->toBeTrue();
    $replayed = $server->request($valid_path, headers: $guest);
    expect($replayed['status'])->toBe(302)
        ->and($replayed['headers']['location'])->toContain('passwordlinkexpired');
});
