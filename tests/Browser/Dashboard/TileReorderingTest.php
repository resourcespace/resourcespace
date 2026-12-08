<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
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

test('default tile order and dashboard removals apply to the intended users', function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    try {
        setTestConfiguration('$home_dash = true; $managed_home_dash = false;');
        $suffix = generateRandomTestID(10);
        $admin = (int) $GLOBALS['userref'];
        $group = $fixtures->group('Managed dashboard ' . $suffix, 's,g,dtu');
        $before = $fixtures->user('before' . $suffix, $group);
        $initial_order = ps_query('SELECT ref, default_order_by FROM dash_tile');
        $admin_order = ps_query('SELECT ref, order_by FROM user_dash_tile WHERE user = ?', ['i', $admin]);
        $fixtures->onCleanup(static function () use ($initial_order, $admin_order, $admin): void {
            foreach ($initial_order as $tile) {
                update_default_dash_tile_order($tile['ref'], $tile['default_order_by']);
            }
            foreach ($admin_order as $tile) {
                update_user_dash_tile_order($admin, $tile['ref'], $tile['order_by']);
            }
        });
        $tiles = [];
        foreach (['first', 'second', 'personal'] as $label) {
            $tile = create_dash_tile(
                'pages/ajax/dash_tile.php?tltype=ftxt',
                'pages/home.php',
                $label . $suffix,
                0,
                $label !== 'personal',
                'append',
                false,
                $label
            );
            $fixtures->onCleanup(static fn () => delete_dash_tile($tile, true, true));
            $tiles[$label] = $tile;
        }
        ['first' => $first, 'second' => $second, 'personal' => $personal] = $tiles;
        add_user_dash_tile($admin, $personal, 1000, false);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $managed_home = static function (int $user) use ($server, $first, $second): array {
            $headers = $server->signInFixtureUser($user);
            $home = $server->request('/pages/home.php', headers: $headers);
            expect($home['status'])->toBe(200);
            $document = new DOMDocument();
            $document->loadHTML($home['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $cards = "//*[@id='HomePanelContainer']//a[@id='tile{$first}' or @id='tile{$second}']";
            expect($xpath->evaluate("count({$cards}//*[contains(@class,'DashTileActions')])"))->toBe(0.0);
            return array_map(
                static fn (DOMElement $card): string => $card->getAttribute('id'),
                iterator_to_array($xpath->query($cards))
            );
        };
        expect($managed_home($before))->toBe(["tile{$first}", "tile{$second}"]);
        $page = $this->loginAsAdmin();
        $browser = new BrowserPage($page);
        $default_admin = $this->browserUrl('/pages/team/team_dash_admin.php');
        $default_tiles = $this->browserUrl('/pages/team/team_dash_tile.php');
        $view_tiles = '#CentralSpace .BasicsBox p a[href$="team_dash_tile.php"]';
        $browser->openAndWaitFor($default_admin, $view_tiles)->click($view_tiles)->waitForAjax();
        $left = "#HomePanelContainer #tile{$first}";
        $right = "#HomePanelContainer #tile{$second}";
        $page->page()->locator($right)->dragTo($page->page()->locator($left), ['targetPosition' => ['x' => 5, 'y' => 8]]);
        $browser->waitForAjax();
        $browser->openAndWaitFor($default_tiles, "#HomePanelContainer #tile{$second} ~ #tile{$first}");
        $after = $fixtures->user('after' . $suffix, $group);
        expect($managed_home($before))->toBe(["tile{$second}", "tile{$first}"])
            ->and($managed_home($after))->toBe(["tile{$second}", "tile{$first}"]);

        $personal_admin = $this->browserUrl('/pages/user/user_dash_admin.php');
        $shared_check = "#dashtilelist #tile{$first} .tilecheck";
        $personal_check = "#dashtilelist #tile{$personal} .tilecheck";
        $browser->openAndWaitFor($personal_admin, $shared_check);
        $page->uncheck($shared_check);
        $browser->waitForAjax();
        $browser->openAndWaitFor($personal_admin, $personal_check);
        $page->uncheck($personal_check);
        $dialog = '.ui-dialog:visible';
        $page->assertSeeIn($dialog, $GLOBALS['lang']['dashtiledeleteusertile']);
        $contrast = $page->page()->evaluate(<<<'JS'
            () => {
                const buttons = document.querySelector('.ui-dialog:not([style*="display: none"]) .ui-dialog-buttonpane');
                const luminance = colour => {
                    const [r, g, b] = colour.match(/[\d.]+/g).slice(0, 3).map(channel => {
                        const c = Number(channel) / 255;
                        return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
                    });
                    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
                };
                return Array.from(buttons.querySelectorAll('button'), button => {
                    const style = getComputedStyle(button);
                    if (style.backgroundImage !== 'none') {
                        throw new Error('A theme image obscures the dialog button background');
                    }
                    const values = [luminance(style.color), luminance(style.backgroundColor)];
                    return (Math.max(...values) + 0.05) / (Math.min(...values) + 0.05);
                });
            }
            JS);
        expect(min($contrast))->toBeGreaterThanOrEqual(4.5);
        $page->page()->locator($dialog)->getByRole('button', ['name' => $GLOBALS['lang']['confirmdashtiledelete']])->click();
        $browser->waitForAjax();
        $browser->openAndWaitFor($this->browserUrl('/pages/home.php'), "a.DashTile[tile='{$second}']");
        $page->assertNotPresent("a.DashTile[tile='{$first}']")->assertNotPresent("a.DashTile[tile='{$personal}']");
        expect(get_tile($personal))->toBeFalse()
            ->and($managed_home($before))->toBe(["tile{$second}", "tile{$first}"]);

        $browser->openAndWaitFor($default_admin, $shared_check);
        $page->uncheck($shared_check);
        $page->page()->locator($dialog)->getByRole('button', ['name' => $GLOBALS['lang']['confirmdefaultdashtiledelete']])->click();
        $browser->waitForAjax();
        expect($managed_home($before))->toBe(["tile{$second}"])
            ->and($managed_home($after))->toBe(["tile{$second}"]);
    } finally {
        setTestConfiguration('');
        $fixtures->cleanUp();
    }
});
