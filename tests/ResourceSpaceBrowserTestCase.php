<?php

declare(strict_types=1);

namespace Montala\ResourceSpace\Tests;

use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\PendingAwaitablePage;
use Pest\Browser\Playwright\Playwright;
use PHPUnit\Framework\TestCase;

abstract class ResourceSpaceBrowserTestCase extends TestCase
{
    private static string $admin_session = '';

    protected function setUp(): void
    {
        parent::setUp();

        logTestStart($this);
    }

    public function browserUrl(string $path): string
    {
        return 'http://' . get_test_browser_address() . '/' . ltrim($path, '/');
    }

    /**
     * Log in to ResourceSpace through the browser using the supplied credentials.
     *
     * Configures the browser to use the Europe/London timezone and English locale, submits the login form, and verifies
     * that authentication succeeded by checking the redirect to the home page, absence of an error panel and presence
     * of the ResourceSpace text.
     *
     * @param string $username Account username/email to log in as
     * @param string $password Account password
     * @param PendingAwaitablePage|null $login_page Login page from visit(), when called in the test body
     *
     * @return AwaitableWebpage Authenticated browser page for further interactions
     */
    public function loginAs(
        string $username,
        string $password,
        ?PendingAwaitablePage $login_page = null
    ): AwaitableWebpage {
        expect($username)->not()->toBeEmpty();
        expect($password)->not()->toBeEmpty();

        $page = ($login_page ?? visit($this->browserUrl('/login.php')))
            ->withTimezone('Europe/London')
            ->withLocale('en');

        // Issue the click once and wait for the login outcome separately from page assets.
        Playwright::usingTimeout(15_000, function () use ($page, $username, $password): void {
            $browser = $page->page();
            $browser->locator('#loginform input[name="username"]')->fill($username);
            $browser->locator('#loginform input[name="password"]')->fill($password);
            $browser->locator('#loginform input[type="submit"]')->click(['noWaitAfter' => true]);
            $browser->locator('#HomePanelContainer, #login-errors')->waitFor(['state' => 'visible']);
        });

        return $this->assertHomePage($page);
    }

    /**
     * Check that authentication reached the dashboard without an application error.
     *
     * @param PendingAwaitablePage $page Browser context used for authentication.
     * @return AwaitableWebpage Dashboard ready for the test.
     */
    private function assertHomePage(PendingAwaitablePage $page): AwaitableWebpage
    {
        return $page->assertPathIs('/pages/home.php')
            ->assertNotPresent('.error-panel-details')
            ->assertSee('ResourceSpace');
    }

    /**
     * Open a fresh browser context with only this run's administrator session.
     * Sign in normally on first use or if the application redirects back to login.
     *
     * @param PendingAwaitablePage|null $login_page Custom login pages always use the form.
     * @param bool|null $dark Optional device appearance for the default browser.
     * @param bool $fresh Force a form submission for authentication tests.
     * @return AwaitableWebpage Authenticated browser page
     */
    public function loginAsAdmin(
        ?PendingAwaitablePage $login_page = null,
        ?bool $dark = null,
        bool $fresh = false
    ): AwaitableWebpage {
        if ($login_page !== null) {
            return $this->loginAs('admin', 'admin123', $login_page);
        }

        ResourceSpaceTestEnvironment::guardDatabaseName($GLOBALS['mysql_db']);
        $options = $dark === null ? [] : ['colorScheme' => $dark ? 'dark' : 'light'];
        if (!$fresh && self::$admin_session !== '') {
            $home = visit($this->browserUrl('/pages/home.php'), $options + [
                'storageState' => ['cookies' => [[
                    'name' => 'user',
                    'value' => self::$admin_session,
                    'url' => $this->browserUrl('/'),
                    'httpOnly' => true,
                    'sameSite' => 'Lax',
                ]]],
            ])->withTimezone('Europe/London')->withLocale('en');
            if (parse_url($home->page()->url(), PHP_URL_PATH) !== '/login.php') {
                $home->assertVisible('#HomePanelContainer');
                return $this->assertHomePage($home);
            }
        }

        self::$admin_session = '';
        $page = $this->loginAs('admin', 'admin123', visit($this->browserUrl('/login.php'), $options));
        self::$admin_session = (string) ps_value(
            'SELECT session AS value FROM user WHERE ref = ? AND username = ?',
            ['i', 1, 's', 'admin'],
            ''
        );
        return $page;
    }

    public function expectResourceIdByNodeName(string $name): int
    {
        $id = (int) ps_value(
            'SELECT r.ref AS `value`
               FROM `resource` r
               JOIN resource_node rn ON rn.resource = r.ref
               JOIN node n ON n.ref = rn.node
              WHERE n.name = ?
                AND r.ref > 0',
            ['s', $name],
            0,
        );

        expect($id)->toBeGreaterThan(0);

        return $id;
    }

    public function expectResourceIdsByNodeName(string $name): array
    {
        $ids = ps_array(
            'SELECT r.ref AS `value`
               FROM `resource` r
               JOIN resource_node rn ON rn.resource = r.ref
               JOIN node n ON n.ref = rn.node
              WHERE n.name = ?
                AND r.ref > 0',
            ['s', $name],
        );

        expect($ids)->not()->toBeEmpty();

        return $ids;
    }
}
