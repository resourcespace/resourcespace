<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;
use Pest\Browser\Enums\BrowserType;
use Pest\Browser\Playwright\Playwright;
use Symfony\Component\Process\Process;

test('Chromium prints the saved analytics totals on a single report page', function (): void {
    if (Playwright::defaultBrowserType() !== BrowserType::CHROME) {
        $this->markTestSkipped('Print-to-PDF requires Chromium.');
    }
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    try {
        $suffix = generateRandomTestID(12);
        $group = $fixtures->group('Print totals ' . $suffix, 't,s,g');
        $username = 'printreport' . $suffix;
        $password = 'Test-print8!' . $suffix;
        $user = $fixtures->user($username, $group);
        expect(save_user($user, [
            'fullname' => 'Print report reader', 'email' => $username . '@example.invalid',
            'approved' => 1, 'password' => $password,
        ]))->toBeTrue();
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM daily_stat WHERE usergroup = ?', ['i', $group]));
        ps_query(
            "INSERT INTO daily_stat (year, month, day, usergroup, activity_type, object_ref, count, `external`)
             VALUES (2020, 3, 4, ?, 'User session', 0, 12, 0), (2020, 3, 5, ?, 'User session', 0, 25, 0)",
            ['i', $group, 'i', $group]
        );
        $params = [
            'name' => 'March totals ' . $suffix, 'graph_types' => ['summary'], 'activity_type' => 'User session',
            'from-y' => '2020', 'from-m' => '3', 'from-d' => '4', 'to-y' => '2020', 'to-m' => '3', 'to-d' => '5',
            'period' => '-1', 'groupselect' => 'select', 'groups' => [(string) $group],
        ];
        $fixtures->onCleanup(static fn () => ps_query('DELETE FROM user_report WHERE user = ?', ['i', $user]));
        ps_query('INSERT INTO user_report (name, user, params) VALUES (?, ?, ?)', [
            's', $params['name'], 'i', $user, 's', serialize($params),
        ]);
        $ref = (int) sql_insert_id();
        $process = new Process(['node', 'tests/Support/Browser/analytics-print.mjs'], RESOURCESPACE_BASE_PATH);
        $process->setInput(json_encode([$this->browserUrl('/'), $username, $password, $ref], JSON_THROW_ON_ERROR));
        $process->setTimeout(45);
        $process->run();
        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
    } finally {
        $fixtures->cleanUp();
    }
});
