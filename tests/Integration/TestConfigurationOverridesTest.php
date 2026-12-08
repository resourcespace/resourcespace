<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Symfony\Component\Process\Process;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures();
    $previous = getTestConfiguration();
    $fixtures->onCleanup(static fn () => setTestConfiguration($previous, false));
    setTestConfiguration('');
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('loads appended and replaced overrides in a fresh PHP process and clears them on reset', function (): void {
    $tracked = RESOURCESPACE_BASE_PATH . '/include/config.test.php';
    $hash = hash_file('sha256', $tracked);
    $read_settings = static function (): array {
        $script = <<<'PHP'
            require 'tests/Support/bootstrap-resourcespace-test-env.php';
            echo json_encode([$pest_first_setting ?? null, $pest_second_setting ?? null], JSON_THROW_ON_ERROR);
            PHP;
        $process = new Process([PHP_BINARY, '-r', $script], RESOURCESPACE_BASE_PATH, ['RS_TEST_MODE' => '1']);
        return json_decode($process->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    };

    $first = '$pest_first_setting = 1;';
    $second = '$pest_second_setting = 2;';
    setTestConfiguration($first);
    setTestConfiguration($second);
    expect(getTestConfiguration())->toContain($first, $second)
        ->and($read_settings())->toBe([1, 2])
        ->and(hash_file('sha256', $tracked))->toBe($hash);

    setTestConfiguration($second, false);
    expect(getTestConfiguration())->toBe($second)
        ->and($read_settings())->toBe([null, 2])
        ->and(hash_file('sha256', $tracked))->toBe($hash);

    setTestConfiguration('');
    expect(getTestConfiguration())->toBe('')
        ->and($read_settings())->toBe([null, null])
        ->and(hash_file('sha256', $tracked))->toBe($hash);
});

it('restores each enclosing server configuration and the original empty overrides', function () use (&$fixtures): void {
    $outer = new LocalTestServer();
    $fixtures->onCleanup($outer->close(...));
    $outer->configure(['baseurl' => $outer->url, 'applicationname' => 'Outer test catalogue']);
    $outer_config = getTestConfiguration();

    $inner = new LocalTestServer();
    $fixtures->onCleanup($inner->close(...));
    $inner->configure(['baseurl' => $inner->url, 'applicationname' => 'Inner test catalogue']);
    $inner->configure(['applicationname' => 'Updated inner test catalogue']);
    $response = $inner->request('/login.php', headers: $inner->sessionHeaders(''));
    expect($response['status'])->toBe(200)
        ->and($response['body'])->toContain('Updated inner test catalogue');

    $inner->close();
    $response = $outer->request('/login.php', headers: $outer->sessionHeaders(''));
    expect(getTestConfiguration())->toBe($outer_config)
        ->and($response['status'])->toBe(200)
        ->and($response['body'])->toContain('Outer test catalogue')
        ->and($response['body'])->not->toContain('Updated inner test catalogue');

    $outer->close();
    expect(getTestConfiguration())->toBe('');
});
