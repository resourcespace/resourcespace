<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

$fixtures = null;
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('shows verified LDAP connection requirements beside the server settings', function (int $width) use (
    &$fixtures
): void {
    $fixtures = new IntegrationFixtures();
    $login = visit($this->browserUrl('/login.php'));
    $page = new BrowserPage($this->loginAsAdmin($width < 600 ? $login->inDarkMode() : $login));
    $fixtures->plugin('simpleldap');
    $page->page()->setViewportSize($width, 900);
    $page->openAndWaitFor($this->browserUrl('/plugins/simpleldap/pages/setup.php'), '#form1 .PageInformal')
        ->assertSeeIn('#form1 .PageInformal', 'StartTLS')
        ->assertNotPresent('input[name=LDAPTLS_REQCERT_never]')
        ->assertScript(<<<'JS'
            () => {
                const notice = document.querySelector('#form1 .PageInformal');
                const rect = notice.getBoundingClientRect();
                return rect.left >= 0 && rect.right <= window.innerWidth && notice.scrollWidth <= notice.clientWidth;
            }
            JS);
})->with([390, 1280]);
