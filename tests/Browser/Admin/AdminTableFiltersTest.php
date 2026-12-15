<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

it('keeps table filters in the management header and combines them with search', function (bool $dark): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    $config = getTestConfiguration();
    try {
        setTestConfiguration('$user_pref_appearance = "device";');
        $suffix = generateRandomTestID(10);
        $parent = $fixtures->group('Parent ' . $suffix, 's');
        $child = $fixtures->group('Child ' . $suffix, 's,g');
        expect(save_usergroup($child, ['parent' => $parent]))->not->toBeFalse();
        $fixtures->user('member' . $suffix, $child);
        $fixtures->user('other' . $suffix, $parent);

        $login = visit($this->browserUrl('/login.php'));
        $page = $this->loginAsAdmin($dark ? $login->inDarkMode() : $login);
        $browser = new BrowserPage($page);
        $header = '#CentralSpace .admin-page-controls';
        $search = $header . ' input[name=find]';
        $filters = [
            'admin/admin_group_management.php' => '#filterbyparent',
            'team/team_user.php' => '#group',
            'team/team_dash_admin.php' => '#select_user_group',
        ];
        foreach ($filters as $path => $selector) {
            $browser->openAndWaitFor($this->browserUrl('/pages/' . $path), $header . ' ' . $selector);
            foreach ([1440, 601, 600, 390] as $width) {
                $page->page()->setViewportSize($width, 900);
                $page->assertScript(<<<'JS'
                    (() => {
                        const header = document.querySelector('#CentralSpace .admin-page-controls');
                        return [...header.querySelectorAll('input:not([type=hidden]), select, label')].every(el => {
                            const rect = el.getBoundingClientRect();
                            return rect.width > 0 && rect.left >= 0 && rect.right <= window.innerWidth;
                        });
                    })()
                    JS, true);
            }
            $control = $page->page()->locator($header . ' ' . $selector);
            $control->hover();
            $control->focus();
            $page->assertScript("document.activeElement.matches('$selector')", true);
            if ($selector === '#filterbyparent') {
                $page->assertVisible($header . ' #filterbypermissions')
                    ->assertVisible('#newusergroupname')
                    ->assertScript(<<<'JS'
                        (() => {
                            const bounds = selector => document.querySelector('#CentralSpace ' + selector)
                                .getBoundingClientRect();
                            const table = bounds('.ListviewStyle');
                            return table.top - bounds('.page-title').bottom < 55
                                && bounds('#newusergroupname').top - table.bottom < 75;
                        })()
                        JS, true);
                $page->fill($search, $suffix)->fill('#filterbypermissions', 's,g')
                    ->select($selector, (string) $parent);
                $browser->waitForAjax();
                $page->assertValue($search, $suffix)->assertValue('#filterbypermissions', 's,g')
                    ->assertSeeIn('.ListviewStyle', 'Child ' . $suffix);
                $browser->click($header . ' .admin-header-search a')->waitForAjax();
                $page->assertValue($search, '')->assertValue('#filterbypermissions', '');
            } elseif ($selector === '#group') {
                $page->fill($search, $suffix)->select($selector, (string) $child);
                $page->assertSee('member' . $suffix)->assertDontSee('other' . $suffix)->assertValue($search, $suffix);
            } else {
                $page->select($selector, (string) $child);
                $browser->waitForAjax();
                $page->assertVisible("a[href*='team_dash_tile.php?'][href*='selected_user_group={$child}']");
            }
        }
    } finally {
        $fixtures->cleanUp();
        setTestConfiguration($config, false);
    }
})->with(['light' => false, 'dark' => true]);
