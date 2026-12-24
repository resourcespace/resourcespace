<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

test('an administrator can switch to a TOTP-enabled account while its own login requires TOTP', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        ResourceSpaceTestEnvironment::setUpDefaultTestUser();
        $id = generateRandomTestID(12);
        $group = $fixtures->group('Second factor ' . $id, 's,g');
        $username = 'secondfactor' . $id;
        $user = $fixtures->user($username, $group);
        $fullname = 'Second factor member ' . $id;
        $password = 'Member2!' . $id;
        expect(save_user($user, ['approved' => 1, 'fullname' => $fullname, 'password' => $password]))->toBeTrue();
        $fixtures->plugin('totp');
        $previous = ps_value("SELECT enabled_groups AS value FROM plugins WHERE name = 'totp'", [], '');
        $fixtures->onCleanup(static function () use ($previous): void {
            ps_query("UPDATE plugins SET enabled_groups = ? WHERE name = 'totp'", ['s', $previous]);
            clear_query_cache('plugins');
        });
        ps_query("UPDATE plugins SET enabled_groups = ? WHERE name = 'totp'", ['s', (string) $group]);
        clear_query_cache('plugins');

        $login = visit($this->browserUrl('/login.php'));
        $login->fill('#loginform [name=username]', $username)->fill('#loginform [name=password]', $password);
        $login->page()->locator('#loginform input[type=submit]')->click(['noWaitAfter' => true]);
        $login->page()->locator('form[action*="totp.php"]')->waitFor(['state' => 'visible', 'timeout' => 15000]);
        expect($login->page()->url())->toContain('/plugins/totp/pages/totp.php');

        $admin = $this->loginAsAdmin(fresh: true);
        $browser = new BrowserPage($admin);
        $selector = 'a[href*="loginas=true"]';
        $browser->openAndWaitFor($this->browserUrl('/pages/team/team_user_edit.php?ref=' . $user), $selector);
        $admin->page()->locator($selector)->click(['noWaitAfter' => true]);
        $admin->page()->locator('#HomePanelContainer')->waitFor(['state' => 'visible', 'timeout' => 15000]);
        $heading = '#CentralSpace .page-title h1';
        $browser->openAndWaitFor($this->browserUrl('/pages/user/user_home.php'), $heading);
        $admin->assertSeeIn($heading, $fullname);
    } finally {
        $fixtures->cleanUp();
    }
});
