<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;
use Pest\Browser\Enums\BrowserType;
use Pest\Browser\Playwright\Playwright;
use Symfony\Component\Process\Process;

require_once RESOURCESPACE_BASE_PATH . '/include/config_functions.php';

test('Chromium parses the app manifest and follows live device appearance changes', function (): void {
    if (Playwright::defaultBrowserType() !== BrowserType::CHROME) {
        $this->markTestSkipped('Manifest diagnostics use the Chromium DevTools Protocol.');
    }
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    try {
        $suffix = generateRandomTestID(10);
        $username = 'appearance' . $suffix;
        $password = 'Test-appearance8!' . $suffix;
        $user = $fixtures->user($username, 3);
        expect(save_user($user, [
            'fullname' => 'Appearance tester', 'email' => $username . '@example.invalid',
            'approved' => 1, 'password' => $password,
        ]))->toBeTrue();
        $fixtures->onCleanup(static fn () => delete_config_option(['user' => $user], 'user_pref_appearance'));
        $process = new Process(['node', 'tests/Support/Browser/chromium-appearance-manifest.mjs'], RESOURCESPACE_BASE_PATH);
        $resource = $fixtures->resource(1, 0, $user);
        $process->setInput(json_encode([$this->browserUrl('/'), $username, $password, $resource], JSON_THROW_ON_ERROR));
        $process->setTimeout(120);
        $process->run();
        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
    } finally {
        $fixtures->cleanUp();
    }
});
