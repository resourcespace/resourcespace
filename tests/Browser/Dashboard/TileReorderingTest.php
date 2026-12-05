<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

require_once RESOURCESPACE_BASE_PATH . '/include/dash_functions.php';

test('dragging a personal dashboard tile changes its order after a fresh page load', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        ResourceSpaceTestEnvironment::setUpDefaultTestUser();
        setTestConfiguration('$home_dash = true; $managed_home_dash = false;');
        $id = generateRandomTestID(12);
        $username = 'tiledrag' . $id;
        $password = 'Reorder3!' . $id;
        $user = $fixtures->user($username);
        expect(save_user($user, ['approved' => 1, 'fullname' => 'Dashboard editor', 'password' => $password]))
            ->toBeTrue();
        $selectors = [];
        foreach (['First', 'Second'] as $i => $label) {
            $tile = create_dash_tile(
                'pages/ajax/dash_tile.php?tltype=ftxt',
                '',
                $label . $id,
                0,
                false,
                'append',
                false,
                $label
            );
            $fixtures->onCleanup(static fn () => delete_dash_tile($tile, true, true));
            add_user_dash_tile($user, $tile, ($i + 1) * 10);
            $selectors[] = 'a.DashTile[tile="' . $tile . '"]';
        }

        [$first, $second] = $selectors;
        $page = $this->loginAs($username, $password);
        $browser = new BrowserPage($page);
        $home = $this->browserUrl('/pages/home.php');
        $browser->openAndWaitFor($home, $first . ' ~ ' . $second)->waitForAjax();
        $target = $page->page()->locator($first);
        $page->page()->locator($second)->dragTo($target, ['targetPosition' => ['x' => 5, 'y' => 8]]);
        $browser->waitForAjax();
        $browser->openAndWaitFor($home, $second . ' ~ ' . $first);
        $page->assertPresent($second . ' ~ ' . $first);
    } finally {
        setTestConfiguration('');
        $fixtures->cleanUp();
    }
});
