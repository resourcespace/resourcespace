<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;

test('user can log out', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $page = $this
        ->loginAsAdmin(fresh: true)
        ->click('#user-menu-toggle')
        ->assertNoJavaScriptErrors();

    $panel = $page->page()->locator('#user-menu-panel');
    $first_link = $panel->locator('a')->first();
    $first_link->press('Escape');
    $panel->waitFor(['state' => 'hidden']);
    $page->assertVisible('#user-menu-toggle:focus')->click('#user-menu-toggle');

    $page->page()->locator('#user-menu-panel a[href*="logout=true"]')
        ->click(['noWaitAfter' => true, 'timeout' => 15_000]);
    $page->page()->locator('#loginform input[name="username"]')->waitFor(['state' => 'visible', 'timeout' => 15_000]);
    $page->assertPathIs('/login.php');
});
