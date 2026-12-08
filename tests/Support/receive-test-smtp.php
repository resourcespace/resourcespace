<?php

declare(strict_types=1);

// Accept a single password-reset message from the local test mailer.
if (PHP_SAPI !== 'cli' || getenv('RS_TEST_MODE') !== '1' || $argc !== 4) {
    exit(1);
}

[, $certificate, $private_key, $message_path] = $argv;
$context = stream_context_create(['ssl' => ['local_cert' => $certificate, 'local_pk' => $private_key]]);
$server = stream_socket_server('tcp://127.0.0.1:0', $code, $reason, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if ($server === false) {
    throw new RuntimeException('The loopback mail receiver could not start.');
}
echo stream_socket_get_name($server, false) . PHP_EOL;
flush();
$client = stream_socket_accept($server, 12);
if ($client === false) {
    throw new RuntimeException('The local SMTP client did not connect.');
}
stream_set_timeout($client, 8);
$reply = static fn (string $line) => fwrite($client, $line . "\r\n");
$command = static function (string $pattern) use ($client): void {
    $line = fgets($client, 2048);
    if ($line === false || preg_match($pattern, rtrim($line, "\r\n")) !== 1) {
        throw new RuntimeException('Unexpected command in the test SMTP exchange.');
    }
};

$reply('220 localhost ready');
$command('/^EHLO /i');
$reply("250-localhost\r\n250 STARTTLS");
$command('/^STARTTLS$/i');
$reply('220 Begin TLS');
if (!stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
    throw new RuntimeException('SMTP did not negotiate TLS.');
}
$command('/^EHLO /i');
$reply("250-localhost\r\n250 AUTH PLAIN");
$command('/^AUTH PLAIN$/i');
$reply('334 ');
$auth = fgets($client, 2048);
$expected = "\0fixture\0" . getenv('RS_TEST_SMTP_SECRET');
if ($auth === false || !hash_equals($expected, (string) base64_decode(trim($auth), true))) {
    throw new RuntimeException('SMTP authentication failed.');
}
$reply('235 Authenticated');
$command('/^MAIL FROM:<mailer@example\.invalid>$/i');
$reply('250 OK');
$recipient = preg_quote((string) getenv('RS_TEST_SMTP_RECIPIENT'), '/');
$command('/^RCPT TO:<' . $recipient . '>$/i');
$reply('250 OK');
$command('/^DATA$/i');
$reply('354 Send message');
$body = '';
while (($line = fgets($client, 2048)) !== false && $line !== ".\r\n") {
    $body .= str_starts_with($line, '..') ? substr($line, 1) : $line;
    if (strlen($body) > 131072) {
        throw new RuntimeException('Unexpected size for a password-reset message.');
    }
}
if ($line === false || file_put_contents($message_path, $body) === false) {
    throw new RuntimeException('The test SMTP message was incomplete.');
}
$reply('250 Message received');
$command('/^QUIT$/i');
$reply('221 Bye');
fclose($client);
fclose($server);
