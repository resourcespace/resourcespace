<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

it('requires a verified LDAP transport before login and setup can bind', function (): void {
    // Use an isolated PHP process with no LDAP extension or network traffic.
    $process = new Process([PHP_BINARY, '-n'], dirname(__DIR__, 2));
    $process->setInput(<<<'STUB'
        <?php
        namespace LDAP {
            if (extension_loaded('ldap')) {
                exit(77);
            }
            if (!class_exists(Connection::class)) {
                class Connection {}
            }
        }
        namespace {
            if (!function_exists('ldap_connect')) {
                define('LDAP_OPT_X_TLS_REQUIRE_CERT', 0);
                define('LDAP_OPT_X_TLS_DEMAND', 1);
                define('LDAP_OPT_NETWORK_TIMEOUT', 2);
                define('LDAP_OPT_PROTOCOL_VERSION', 3);
                define('LDAP_OPT_REFERRALS', 4);
                define('LDAP_ESCAPE_DN', 2);
                function debug($message) {}
                if (!function_exists('mb_strtolower')) {
                    function mb_strtolower($str) { return strtolower($str); }
                }
                function ldap_escape($user, $ignore, $flags) { return $user; }
                function ldap_bind($connection, $user, $password)
                {
                    $GLOBALS['events'][] = 'bind';
                    return false;
                }
                function ldap_set_option($connection, $option, $value)
                {
                    if ($option === LDAP_OPT_X_TLS_REQUIRE_CERT) {
                        $GLOBALS['verified'] = $connection === null && $value === LDAP_OPT_X_TLS_DEMAND;
                        return $GLOBALS['verified'] && $GLOBALS['permit_cert_check'];
                    }
                    return true;
                }
                function ldap_connect($url)
                {
                    $GLOBALS['events'][] = $url;
                    return new LDAP\Connection();
                }
                function ldap_start_tls($connection)
                {
                    $GLOBALS['events'][] = 'StartTLS';
                    return $GLOBALS['permit_tls'];
                }
                function ldap_unbind($connection)
                {
                    $GLOBALS['events'][] = 'unbind';
                }
                function ldap_read($connection, $base, $filter, $attributes, $attributes_only, $size, $time)
                {
                    $GLOBALS['events'][] = 'read';
                    return $GLOBALS['permit_read'];
                }
            }
            require 'include/simpleldap_functions.php';
            $GLOBALS['use_error_exception'] = false;
            $results = [];
            foreach ([
                ['ldap.example.org', 389, true, false],
                ['ldap://directory.example.org:1389', 636, true, true],
                ['directory.example.org', 636, true, false],
                ['ldaps://directory.example.org:1636', 389, false, false],
                ['ldaps://directory.example.org:1636', 389, true, false],
            ] as [$host, $port, $permit_cert_check, $permit_tls]) {
                $events = [];
                $verified = false;
                $connection = simpleldap_connect_secure([
                    'ldapserver' => $host, 'port' => $port, 'LDAPTLS_REQCERT_never' => true,
                ]);
                $results[] = [$connection !== false, $verified, $events, $GLOBALS['use_error_exception']];
            }
            foreach ([false, true] as $permit_read) {
                $permit_cert_check = true;
                $events = [];
                $results[] = [
                    simpleldap_test_connection(['ldapserver' => 'directory.example.org', 'port' => 636]),
                    $events,
                    $GLOBALS['use_error_exception'],
                ];
            }
            require 'config/config.php';
            $simpleldap['ldapserver'] = 'directory.example.org';
            $simpleldap['port'] = 389;
            $permit_cert_check = true;
            foreach ([false, true] as $permit_tls) {
                $events = [];
                simpleldap_authenticate('fixture', 'example', $bound);
                $results[] = [in_array('bind', $events, true), $bound];
            }
            echo json_encode($results);
        }
        STUB);
    $process->run();
    if ($process->getExitCode() === 77) {
        $this->markTestSkipped('The LDAP extension is built into this PHP binary.');
    }
    expect($process->isSuccessful())->toBeTrue($process->getOutput() . $process->getErrorOutput());
    expect(json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR))->toBe([
        [false, true, ['ldap://ldap.example.org:389', 'StartTLS', 'unbind'], false],
        [true, true, ['ldap://directory.example.org:1389', 'StartTLS'], false],
        [true, true, ['ldaps://directory.example.org:636'], false],
        [false, true, [], false],
        [true, true, ['ldaps://directory.example.org:1636'], false],
        [false, ['ldaps://directory.example.org:636', 'read', 'unbind'], false],
        [true, ['ldaps://directory.example.org:636', 'read', 'unbind'], false],
        [false, false],
        [true, false],
    ]);
});
