<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

it('delivers the generated password reset email over authenticated TLS to a local SMTP receiver', function (): void {
    $openssl = (new ExecutableFinder())->find('openssl');
    if ($openssl === null || !extension_loaded('openssl')) {
        $this->markTestSkipped('Authenticated TLS email requires OpenSSL.');
    }
    $fixtures = new IntegrationFixtures(['rs_test_mail_outbox']);
    try {
        $dir = $fixtures->temporaryFilestore();
        $address = 'reset' . generateRandomTestID(10) . '@example.invalid';
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM mail_log WHERE mail_to = ?', ['s', $address]));
        $user = $fixtures->user('smtprecovery' . generateRandomTestID(12));
        expect(save_user($user, ['approved' => 1, 'email' => $address, 'fullname' => 'Recovery test']))->toBeTrue();
        ps_query('UPDATE user SET last_active = NOW() WHERE ref = ?', ['i', $user]);
        unset($GLOBALS['udata_cache'][$user]);
        $outbox = $dir . '/composed.json';
        expect(touch($outbox))->toBeTrue();
        $GLOBALS['rs_test_mail_outbox'] = $outbox;
        expect(save_user($user, ['approved' => 1, 'email' => $address, 'emailresetlink' => 'yes']))->toBeTrue();
        $record = json_decode(trim(file_get_contents($outbox)), true, flags: JSON_THROW_ON_ERROR);
        expect($record['email'])->toBe($address)->and($record['templatevars']['url'])->toContain('/?rp=' . $user);
        $cert = $dir . '/certificate.pem';
        $key = $dir . '/key.pem';
        (new Process([
            $openssl, 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1', '-subj', '/CN=127.0.0.1',
            '-addext', 'subjectAltName=IP:127.0.0.1', '-keyout', $key, '-out', $cert,
        ]))->mustRun();

        $message = $dir . '/received.eml';
        $password = generateSecureKey(24);
        $receiver = new Process([PHP_BINARY, RESOURCESPACE_BASE_PATH . '/tests/Support/receive-test-smtp.php',
            $cert, $key, $message], env: ['RS_TEST_SMTP_SECRET' => $password, 'RS_TEST_SMTP_RECIPIENT' => $address]);
        $fixtures->onCleanup(static fn () => $receiver->stop(0.1));
        $receiver->start();
        expect($receiver->waitUntil(static fn ($type, $data): bool => str_contains($data, "\n")))->toBeTrue();
        $endpoint = trim($receiver->getOutput());
        expect($endpoint)->toMatch('/^127\.0\.0\.1:\d+$/');
        // Use the normal mail transport in its own PHP process, trusting only this receiver's certificate.
        // The normal test entry point continues capturing all application emails.
        $send = <<<'MAILER'
            require 'tests/Support/bootstrap-resourcespace-test-env.php';
            [$record, $port, $secret] = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
            $use_smtp = true;
            $smtp_host = '127.0.0.1';
            $smtp_port = $port;
            $smtp_auth = true;
            $smtp_username = 'fixture';
            $smtp_password = $secret;
            $smtp_secure = 'tls';
            $smtpautotls = false;
            $smtp_debug_lvl = 0;
            $email_from = 'mailer@example.invalid';
            send_mail_phpmailer($record['email'], $record['subject'], $record['message'],
                html_template: $record['html_template'], templatevars: $record['templatevars']);
            MAILER;
        $port = (int) substr(strrchr($endpoint, ':'), 1);
        $client = new Process([PHP_BINARY, '-d', 'openssl.cafile=' . $cert, '-r', $send], RESOURCESPACE_BASE_PATH);
        $client->setInput(json_encode([$record, $port, $password], JSON_THROW_ON_ERROR));
        $client->mustRun();
        expect($receiver->wait())->toBe(0, $receiver->getErrorOutput());
        $delivered = file_get_contents($message);
        expect(str_contains($delivered, 'To: ' . $address))->toBeTrue('The reset email reached the selected account.')
            ->and(str_contains($delivered, 'Subject: ' . $record['subject']))->toBeTrue();
        // PHPMailer can send plain text as 8bit or encode longer HTML parts as quoted-printable.
        $url = $record['templatevars']['url'];
        $linked = str_contains($delivered, $url)
            || (stripos($delivered, 'Content-Transfer-Encoding: quoted-printable') !== false
                && str_contains(quoted_printable_decode($delivered), $url));
        expect($linked)->toBeTrue('The received message must contain the generated password-reset link.');
    } finally {
        $fixtures->cleanUp();
    }
});
