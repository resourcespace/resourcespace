<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Pest\Browser\Playwright\Playwright;

test('user can log in', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $this->loginAsAdmin(fresh: true)->assertScript("!document.cookie.includes('browser_check_cookie=')", true);
});

test('accepting cookies on the mobile login page opens the dashboard and remembers the choice', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->systemSwitch('cookies_notification');
        $option = 'cookies_notification_allow_using_site_on_no_feedback';
        expect($fixtures->systemOptions([$option => false]))->toBeTrue();
        $login = visit($this->browserUrl('/login.php'))->withTimezone('Europe/London')->withLocale('en');
        $login->page()->setViewportSize(360, 780);
        $login->assertVisible('#CookiesUseWrapper');
        $fits = <<<'JS'
            (() => [...document.querySelectorAll('#CookieUseMessage, #CookiesUseActions input')].every(el => {
                const box = el.getBoundingClientRect();
                return box.width > 0 && box.left >= 0 && box.right <= document.documentElement.clientWidth + 1;
            }))()
            JS;
        $login->assertScript($fits, true)->click('#CookiesUseActions input[onclick*="accept"]')
            ->assertScript('getCookie("accepted_cookies_use")', '1');
        // Submit in the context that accepted cookies on the sign-in page.
        $login->type('#loginform input[name="username"]', 'admin')
            ->type('#loginform input[name="password"]', 'admin123')
            ->click('#loginform input[type="submit"]')
            ->assertVisible('#HomePanelContainer')->assertNotPresent('#CookiesUseWrapper');

        expect($fixtures->systemOptions([$option => true]))->toBeTrue();
        // A fresh browser context has no consent cookie and may sign in before choosing.
        $page = $this->loginAsAdmin(fresh: true);
        $page->page()->setViewportSize(360, 780);
        $page->assertVisible('#CookiesUseWrapper')->assertScript($fits, true);
        $page->click('#CookiesUseActions input[onclick*="accept"]');
        $page->page()->locator('#CookiesUseWrapper')->waitFor(['state' => 'hidden']);
    } finally {
        $fixtures->cleanUp();
    }
});

test('ensure required fields and anti-spam input need to be filled on "Apply for an account"', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $page = visit($this->browserUrl('/login.php'));
    $browser = Playwright::usingTimeout(15_000, function () use ($page) {
        $browser = $page->page();
        $browser->locator('#account_apply')->click(['noWaitAfter' => true]);
        $browser->locator('#user_submit')->waitFor(['state' => 'visible']);

        return $browser;
    });
    $page->assertScript('typeof submitForm === "function" && typeof CentralSpacePost === "function"');
    $page->assertPathIs('/pages/user_request.php');

    $submit = $browser->locator('#user_submit');
    $error = $browser->locator('.error-panel');
    $submit->click(['noWaitAfter' => true]);
    $error->waitFor(['state' => 'visible', 'timeout' => 15_000]);

    $email = 'application-' . generateRandomTestID(16) . '@example.test';
    $browser->locator('#name')->fill('Test account applicant');
    $browser->locator('#email')->fill($email);
    $browser->locator('#antispam')->fill('invalid');
    $consent = $browser->locator('label[for="login_opt_in"]');
    $consent->click();
    $submit->click(['noWaitAfter' => true]);
    $page->assertScript(<<<'JS'
        !!document.querySelector(".error-panel") && document.querySelector("#user_submit")?.disabled === false
        JS);
    $page->assertSeeIn('.error-panel', $GLOBALS['lang']['requiredantispam']);

    $challenge = $browser->locator('[data-test-antispam-code]')->getAttribute('data-test-antispam-code');
    expect($challenge)->toBeString()->not->toBeEmpty();
    $browser->locator('#antispam')->fill($challenge);
    $consent->click();
    $submit->click(['noWaitAfter' => true]);
    $page->assertPathIs('/pages/done.php');
});
