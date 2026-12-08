<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;

test('installation Check page (system menu) reads all OK', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $this
        ->loginAsAdmin()
        ->click('#admin-menu-toggle')
        ->assertSeeIn('#admin-menu-tab-system', 'System')
        ->click('#admin-menu-tab-system')
        ->assertSeeIn('#admin-menu-system', 'Installation check')
        ->click('#admin-menu-system a[href$="/pages/check.php"]')
        ->wait(1)
        ->assertPathIs('/pages/check.php')
        ->assertDontSeeIn('.InfoTable', 'Fail');
});
