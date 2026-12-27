<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

require_once dirname(__DIR__, 2) . '/include/access.php';

$guide_fixtures = null;

beforeEach(function () use (&$guide_fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $guide_fixtures = new IntegrationFixtures();
    $guide_fixtures->plugin('resourcebot');
    CheckDBStruct(RESOURCESPACE_BASE_PATH . '/plugins/resourcebot/dbstruct');
    set_plugin_config('resourcebot', [
        'resourcebot_key' => 'offline-test',
        'resourcebot_site_limit' => 0, 'resourcebot_user_limit' => 0,
    ]);
    setTestConfiguration(<<<'PHP'
        $user_pref_appearance = 'device';
        require RESOURCESPACE_BASE_PATH . '/plugins/resourcebot/tests/Fixtures/provider.php';
        PHP);
});

afterEach(function () use (&$guide_fixtures): void {
    setTestConfiguration('');
    $guide_fixtures?->cleanUp();
});

test('ResourceBot waits for a user save after menu and page transitions', function () use (&$guide_fixtures): void {
    $user = (int) $GLOBALS['userref'];
    $previous = (int) get_user($user)['current_collection'];
    $guide_fixtures->onCleanup(fn () => set_user_collection($user, $previous));
    $name = 'PRIVATE_FIXTURE' . generateRandomTestID(10);
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $page->click('.guide-ask')->click('.guide-start')
        ->assertVisible('.guide-log .guide-loading')->assertNotPresent('.guide-start')
        ->assertSeeIn('.guide-log .guide-answer:not(.guide-loading)', 'What will you use')
        ->fill('#resourcebot textarea', 'Organise photos')->click('.guide-send')
        ->assertSee('Collections group resources')->assertVisible('.guide-show')
        ->assertAttribute('.guide-source', 'href', 'https://www.resourcespace.com/knowledge-base/user/collections')
        ->assertScript("document.querySelector('.guide-ring').hidden")
        ->click('.guide-show')->assertSee('open your account menu.')
        ->assertScript(<<<'JS'
            Math.abs(document.querySelector('.guide-ring').getBoundingClientRect().left
                - document.querySelector('#user-menu-toggle').getBoundingClientRect().left) < 2
            JS)
        ->click('#user-menu-toggle')->assertSee('Choose Your collections.')
        ->assertVisible('#MyCollectionsUserMenuItem a[aria-describedby="guide-instruction"]')
        ->click('#MyCollectionsUserMenuItem a')->assertVisible('#newcollection')->assertSee('Manage collections here.')
        ->fill('#newcollection', $name);
    $page->page()->locator('#newcollection')->press('Tab');
    $page->assertSee('Create saves the new collection.')
        ->assertValue('#newcollection', $name)->assertNotPresent('.guide-complete');
    expect(ps_value('SELECT COUNT(*) AS value FROM collection WHERE name = ?', ['s', $name], -1))->toEqual(0);
    $page->page()->locator('form:has(#newcollection) input[type=submit]')->click(['noWaitAfter' => true]);
    $page->page()->locator('#collectionform input[name=name]')->waitFor(['state' => 'visible']);
    parse_str((string) parse_url($page->page()->url(), PHP_URL_QUERY), $params);
    $guide_fixtures->trackCollection((int) $params['ref']);
    $page->assertSee('Review the collection settings here.')
        ->assertSeeIn('.guide-answer .guide-complete', 'Guide complete!')
        ->assertScript("document.querySelector('.guide-ring').hidden");
});

test('ResourceBot keeps the featured header reachable even when the drawer is closed', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1882, 655);
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor($this->browserUrl('/pages/collections_featured.php'), '#fc-hierarchy-toggle');
    foreach ([null, '.guide-ask', '.guide-close'] as $control) {
        if ($control !== null) {
            $page->click($control);
        }
        $page->assertScript(<<<'JS'
            () => {
                const centre = document.getElementById('UICenter');
                const header = document.querySelector('header');
                centre.scrollTop = centre.scrollHeight;
                window.scrollTo(0, 35);
                document.body.scrollTop = 35;
                return header.getBoundingClientRect().top === 0 && window.scrollY === 0;
            }
            JS);
    }
});

test('ResourceBot points to Featured collections and leaves navigation and creation to the user', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $page->click('.guide-ask')->fill('#resourcebot textarea', 'How do I create a featured collection?')
        ->click('.guide-send')->assertVisible('.guide-answer .guide-show .icon-mouse-pointer-2')
        ->assertVisible('.guide-source .icon-book-open')
        ->assertAttribute(
            '.guide-source',
            'href',
            'https://www.resourcespace.com/knowledge-base/user/create-featured-collection'
        )
        ->assertScript(<<<'JS'
            location.pathname.endsWith('/home.php') && document.querySelectorAll('.guide-source').length === 1
            JS)
        ->click('.guide-show')->assertVisible('.guide-ring')
        ->assertNotPresent('.guide-card')->assertNotPresent('.guide-next')
        ->assertVisible('.guide-drawer .guide-stop')
        ->assertScript("location.pathname.endsWith('/home.php')")
        ->click('header [aria-describedby="guide-instruction"]');
    if ($page->script("location.pathname.endsWith('/home.php') && !!document.querySelector('nav.is-open')")) {
        $page->click('nav.is-open a[aria-describedby="guide-instruction"]');
    }
    $page->assertVisible('#fc-hierarchy-toggle')
        ->assertSee('This is the Featured collections page')
        ->click('a.featured-collection-action-tile[aria-describedby="guide-instruction"]')
        ->assertVisible('#modal #new_collection_form')->assertSee('This form lets you name')
        ->assertScript(<<<'JS'
            document.querySelector('#modal').getBoundingClientRect().right
                <= document.querySelector('.guide-drawer').getBoundingClientRect().left
            JS)
        ->assertValue('#modal #newcollection', '');
});

test('ResourceBot follows the real Admin menu tabs', function (string $question, string $tab, string $path): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $pointed = '[aria-describedby="guide-instruction"]';
    $page->click('.guide-ask')->fill('#resourcebot textarea', $question)
        ->click('.guide-send')->click('.guide-show')
        ->click('#admin-menu-toggle' . $pointed)
        ->click('#admin-menu-tab-' . $tab . $pointed)
        ->click('a[href$="' . $path . '"]' . $pointed);
    if ($tab === 'system') {
        $page->assertVisible('input[name=newfield]' . $pointed)->assertSee('Enter the field name.')
            ->assertScript(<<<'JS'
                document.querySelector('input[name=newfield]').getBoundingClientRect().bottom <= innerHeight
                    && document.querySelector('header').getBoundingClientRect().top === 0
                JS);
    } else {
        $page->assertVisible('#pluginsearch')->assertSee('Find a plugin under Available plugins')
            ->assertNotPresent('.guide-show')->assertNotPresent('.guide-resume')
            ->assertNotPresent('.guide-source')->assertDontSee('No live article verified');
    }
})->with([
    ['How do I enable a plugin?', 'config', 'team/team_plugins.php'],
    ['How do I create a new field?', 'system', 'admin/admin_resource_type_fields.php'],
]);

test('ResourceBot settings protect the key, reject bad requests and honour disablement', function (): void {
    set_plugin_config('resourcebot', []);
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login);
    $browser = new BrowserPage($page);
    $page->click('.guide-ask')->assertSee('Add an OpenAI API key')->assertScript(<<<'JS'
        document.querySelector('.guide-form').hidden
        JS);
    $setup = $this->browserUrl('/plugins/resourcebot/pages/setup.php');
    $browser->openAndWaitFor($setup, '#resourcebot_key');
    $page->assertAttribute('#resourcebot_key', 'type', 'password')->assertValue('#resourcebot_key', '')
        ->fill('#resourcebot_key', 'offline-fixture-only')->click('#resourcebot_model')
        ->assertValue('#resourcebot_key', '')->click('.guide-ask')->assertVisible('#resourcebot textarea');
    $saved = get_plugin_config('resourcebot')['resourcebot_key'];
    expect($saved)->toBe('offline-fixture-only');
    $browser->openAndWaitFor($setup, '#resourcebot_key');
    $page->assertValue('#resourcebot_key', '')->assertSee('A key is saved');
    expect($page->script('document.documentElement.outerHTML'))->not->toContain($saved);
    $page->assertValue('#resourcebot_model', RESOURCEBOT_DEFAULT_MODEL)
        ->assertValue('#resourcebot_user_limit', '1000')->assertValue('#resourcebot_site_limit', '4000')
        ->fill('#resourcebot_tokens', '1500')->click('#resourcebot_model')
        ->assertSeeIn('.AutoSaveStatus [data-plugin-setup-form]', $GLOBALS['lang']['saved']);
    expect(get_plugin_config('resourcebot')['resourcebot_tokens'])->toEqual(1500);
    $logged = ps_query(
        'SELECT value_old, value_new, value_diff FROM activity_log WHERE remote_table = ? AND remote_ref = ?',
        ['s', 'plugins', 's', 'resourcebot']
    );
    expect(json_encode($logged))->toContain('resourcebot_tokens')->not->toContain($saved);
    $statuses = $page->page()->evaluate(<<<'JS'
        async () => {
            const codes = [];
            for (const name of ['ask', 'setup']) {
                const path = '/plugins/resourcebot/pages/' + name + '.php';
                codes.push((await fetch(path + '?save=1')).status);
                for (const token of ['', 'bad']) {
                    const body = new URLSearchParams({save: '1', resourcebot_key: 'REMOVE', ajax: 'true'});
                    if (token) body.set('CSRFToken', token);
                    codes.push((await fetch(path, {method: 'POST', body})).status);
                }
            }
            return codes;
        }
        JS);
    expect($statuses)->toBe([405, 400, 400, 405, 400, 400])
        ->and(get_plugin_config('resourcebot')['resourcebot_key'])->toBe($saved);
    deactivate_plugin('resourcebot');
    $browser->openAndWaitFor($this->browserUrl('/pages/home.php'), '#HomePanelContainer');
    $page->assertNotPresent('#resourcebot');
});

test('ResourceBot gives answer-only help to a restricted user', function () use (&$guide_fixtures): void {
    $guide_fixtures->plugin('refineresults');
    $guide_fixtures->plugin('news');
    $username = 'guide' . generateRandomTestID(10);
    $password = 'Member2!' . generateRandomTestID(10);
    $user = $guide_fixtures->user($username, $guide_fixtures->group($username, 's,b'));
    expect(save_user($user, ['approved' => 1, 'fullname' => $username, 'password' => $password]))->toBeTrue();
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAs($username, $password, $login);
    $page->click('.guide-ask')->assertNotPresent('.guide-admin')->assertNotPresent('.guide-upload')
        ->click('.guide-example')->assertSee('Collections are unavailable')
        ->fill('#resourcebot textarea', 'How do I create a featured collection?')->click('.guide-send')
        ->assertSee('This account cannot create featured collections')->assertNotPresent('.guide-show')
        ->fill('#resourcebot textarea', 'How do I enable a plugin?')->click('.guide-send')
        ->assertSee('Ask an administrator')->assertNotPresent('.guide-show')
        ->fill('#resourcebot textarea', 'How do I refine results?')->click('.guide-send')
        ->click('.guide-show')->assertVisible('#ssearchbox[aria-describedby~="guide-instruction"]')
        ->click('.guide-stop')->fill('#resourcebot textarea', 'Is there a dark mode?')->click('.guide-send')
        ->click('.guide-show');
    $pointed = '[aria-describedby~="guide-instruction"]';
    $page->click('#user-menu-toggle' . $pointed)->click('#user_preferences_link' . $pointed)
        ->click('a[href*="UserPreferenceUserInterfaceSection"]' . $pointed)
        ->assertVisible('select#user_pref_appearance' . $pointed)->assertVisible('.guide-complete')
        ->assertValue('#user_pref_appearance', 'device')->click('.guide-stop');
    expect($page->page()->evaluate("fetch('/plugins/resourcebot/pages/setup.php').then(r => r.status)"))->toBe(403);
});

test('ResourceBot drawer, stale target and keyboard controls', function (bool $dark): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'), ['colorScheme' => $dark ? 'dark' : 'light']);
    $page = $this->loginAsAdmin($login);
    foreach ([1440, 1366, 960, 959, 768, 360] as $width) {
        $page->resize($width, 780)->hover('.guide-ask')->assertScript(<<<'JS'
            () => {
                const tab = document.querySelector('.guide-ask').getBoundingClientRect();
                return innerWidth === tab.right && Math.abs(innerHeight - tab.bottom - 16) < 1;
            }
            JS);
        $page->page()->locator('.guide-ask')->press('Enter');
        $page->assertVisible('#resourcebot textarea:focus')->assertSee('What would you like to do?')
            ->assertNotPresent('.guide-source');
        $overlap = $page->page()->evaluate(<<<'JS'
            async () => {
                const drawer = document.querySelector('.guide-drawer');
                await Promise.all(drawer.getAnimations().map(animation => animation.finished));
                const bounds = drawer.getBoundingClientRect();
                const errors = [];
                // #CollectionDiv clips the translated, closed portion of the collection bar.
                for (const selector of ['header', '#UICenter', '#CollectionDiv', '.collection-bar-toggle-button',
                    '#user-menu-toggle']) {
                    const box = document.querySelector(selector).getBoundingClientRect();
                    const overlap = innerWidth >= 960 ? box.right - bounds.left : box.bottom - bounds.top;
                    if (overlap > 1) errors.push([selector, innerWidth, overlap]);
                }
                if (bounds.right > innerWidth + 1 || bounds.left < -1) errors.push('drawer outside viewport');
                if (drawer.scrollWidth > drawer.clientWidth) errors.push('drawer overflow');
                if (document.body.scrollWidth > innerWidth) errors.push('body overflow');
                return errors;
            }
            JS);
        expect($overlap)->toBe([]);
        $page->page()->locator('#resourcebot textarea')->press('Escape');
        $page->assertVisible('.guide-ask:focus-visible');
    }
    $page->click('.guide-ask')->hover('.guide-start')->assertScript(<<<'JS'
        () => {
            const light = window.guideTestLight = value => {
                const [r, g, b] = value.match(/\d+/g).slice(0, 3).map(v => {
                    const c = Number(v) / 255;
                    return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
                });
                return 0.2126 * r + 0.7152 * g + 0.0722 * b;
            };
            const surface = getComputedStyle(document.querySelector('.guide-drawer')).backgroundColor;
            return ['.guide-start', '.guide-privacy', '.guide-send', '#resourcebot textarea'].every(selector => {
                const style = getComputedStyle(document.querySelector(selector));
                const background = style.backgroundColor === 'rgba(0, 0, 0, 0)' ? surface : style.backgroundColor;
                const a = light(style.color), b = light(background);
                return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05) >= 4.5;
            });
        }
        JS);
    $page->click('.guide-example')->assertVisible('.guide-show')
        ->assertVisible('.guide-answer .guide-source .icon-book-open')
        ->assertVisible('.guide-source .icon-external-link')
        ->assertSeeIn('.guide-source-label', 'Knowledge Base')
        ->assertAttribute('.guide-source', 'rel', 'noopener noreferrer')
        ->assertScript(<<<'JS'
            () => ['.guide-question', '.guide-answer'].every(selector => {
                const style = getComputedStyle(document.querySelector(selector));
                return style.backgroundColor !== 'rgba(0, 0, 0, 0)' && style.color !== style.backgroundColor;
            })
            JS)
        ->hover('.guide-source')->assertScript(<<<'JS'
            () => {
                const card = document.querySelector('.guide-source');
                const background = window.guideTestLight(getComputedStyle(card).backgroundColor);
                const contrast = [...card.querySelectorAll('span, i')].every(el => {
                    const text = window.guideTestLight(getComputedStyle(el).color);
                    return (Math.max(text, background) + 0.05) / (Math.min(text, background) + 0.05) >= 4.5;
                });
                return contrast && getComputedStyle(card.querySelector('i')).textDecorationLine === 'none'
                    && getComputedStyle(card.querySelector('.guide-source-title')).textDecorationLine === 'underline'
                    && card.scrollWidth <= card.clientWidth;
            }
            JS);
    $page->page()->locator('.guide-show')->press('Tab');
    $page->assertVisible('.guide-source:focus-visible')->resize(1440, 780)
        ->assertVisible('.guide-source')->resize(360, 780)
        ->click('.guide-show')->assertVisible('.guide-ring');
    $page->script(<<<'JS'
        () => {
            const old = document.getElementById('user-menu-toggle');
            const replacement = old.cloneNode(true);
            replacement.removeAttribute('aria-describedby');
            old.replaceWith(replacement);
        }
        JS);
    $page->assertVisible('#user-menu-toggle[aria-describedby="guide-instruction"]')
        ->assertNotPresent('.guide-resume')->click('.guide-stop')
        ->assertVisible('.guide-resume')->click('.guide-reset')->assertVisible('.guide-start')
        ->fill('#resourcebot textarea', 'Timeout')->click('.guide-send')->assertSee('The request timed out')
        ->fill('#resourcebot textarea', 'Rejected key')->click('.guide-send')->assertSee('OpenAI rejected the API key')
        ->assertDontSee('PRIVATE_FIXTURE')
        ->fill('#resourcebot textarea', 'Plain text')->click('.guide-send')->assertSee('Follow the instructions.')
        ->assertNotPresent('.guide-answer img')->assertNotPresent('.guide-show')
        ->assertDontSee('No live article verified');
})->with([false, true]);

test('ResourceBot replans when the user takes the AJAX link instead', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1200, 660);
    $browser = new BrowserPage($page);
    $browser->startAjaxTracking();
    $page->script(<<<'JS'
        () => {
            window.originalGuide = document.getElementById('resourcebot');
            // A named field can shadow HTMLFormElement.title. Its value and label must stay local.
            const form = document.createElement('form');
            const field = document.createElement('input');
            field.name = 'title';
            field.value = 'PRIVATE_FIXTURE';
            field.setAttribute('aria-label', 'PRIVATE_FIXTURE');
            form.append(field);
            document.getElementById('CentralSpace').append(form);
        }
        JS);
    $page->click('.guide-ask')->click('.guide-example')->click('.guide-show')
        ->assertVisible('.guide-ring')->click('#user-menu-toggle')->assertSee('Choose Your collections.')
        ->click('#MyCollectionsUserMenuItem a');
    $browser->waitForAjax();
    $page->assertVisible('#newcollection')->assertSee('Manage collections here.')
        ->assertScript("window.originalGuide === document.getElementById('resourcebot')")
        ->assertScript(<<<'JS'
            () => {
                const rect = document.querySelector('#newcollection').getBoundingClientRect();
                const ring = document.querySelector('.guide-ring').getBoundingClientRect();
                return rect.top >= 0 && rect.bottom <= innerHeight && Math.abs(ring.top - rect.top) < 2;
            }
            JS)
        ->click('.guide-stop')->assertVisible('.guide-resume');
});

test('ResourceBot keeps the pointer visible between account and Profile and loads replies in chat', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $page->script(<<<'JS'
        () => {
            const fetch = window.fetch;
            window.fetch = async (...args) => {
                if (String(args[0]).endsWith('/resourcebot/pages/ask.php')) {
                    await new Promise(resolve => { window.releaseGuide = resolve; });
                    window.releaseGuide = null;
                }
                return fetch(...args);
            };
        }
        JS);
    $page->click('.guide-ask')->fill('#resourcebot textarea', 'How do I change my profile image?')
        ->click('.guide-send')->assertVisible('.guide-log .guide-loading:last-child .guide-dots')
        ->assertNotPresent('.guide-stop')->assertScript('!!window.releaseGuide');
    $page->script('window.releaseGuide()');
    $page->click('.guide-show')->assertScript('!!window.releaseGuide');
    $page->script('window.releaseGuide()');
    $page->assertVisible('#user-menu-toggle[aria-describedby="guide-instruction"]');
    $page->page()->evaluate(<<<'JS'
        async () => {
            const cursor = document.querySelector('.guide-ring i');
            await Promise.all(cursor.getAnimations().map(animation => animation.finished));
            window.originalTip = cursor.getBoundingClientRect();
        }
        JS);
    $page->click('#user-menu-toggle')->assertScript('!!window.releaseGuide')
        ->assertVisible('.guide-waiting .icon-mouse-pointer-2')->assertScript(<<<'JS'
            () => {
                const cursor = document.querySelector('.guide-ring i');
                const tip = cursor.getBoundingClientRect();
                return Math.abs(window.originalTip.left - tip.left) < 2
                    && Math.abs(window.originalTip.top - tip.top) < 2
                    && getComputedStyle(cursor).scale === 'none' && getComputedStyle(cursor).transform === 'none';
            }
            JS);
    $page->script('window.releaseGuide()');
    $page->assertVisible('#profile_link[aria-describedby="guide-instruction"]')
        ->assertNotPresent('#user_preferences_link[aria-describedby="guide-instruction"]')
        ->click('#profile_link')->assertScript('!!window.releaseGuide');
    $page->script('window.releaseGuide()');
    $page->assertVisible('#profile_image[aria-describedby~="guide-instruction"]')
        ->assertSee('choose a JPG or JPEG')->click('.guide-stop')
        ->assertAttribute('#profile_image', 'aria-describedby', 'profile_image_validate')
        ->assertScript("document.querySelector('.guide-ring').hidden");
});

test('ResourceBot creates a text tile guide without visiting collections', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $pointed = '[aria-describedby="guide-instruction"]';
    $page->click('.guide-ask')->fill('#resourcebot textarea', 'How do I create a dash tile?')
        ->click('.guide-send')->click('.guide-show')
        ->click('#user-menu-toggle' . $pointed)->click('#user_dash_edit_link' . $pointed)
        ->assertSee('Choose Create text only dash tile.')
        ->click('#CentralSpace a' . $pointed)
        ->assertVisible('#previewtitle' . $pointed)->fill('#previewtitle', 'PRIVATE_FIXTURE')
        ->assertVisible('#previewtext' . $pointed)->fill('#previewtext', 'PRIVATE_FIXTURE')
        ->assertVisible('#create_dash input[type=submit]' . $pointed)
        ->assertDontSee('Choose Your collections.')->click('.guide-stop');
});

test('ResourceBot uses plugin guides only while the plugin is enabled', function () use (&$guide_fixtures): void {
    $guide_fixtures->plugin('news');
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $question = 'How do I manage the news?';
    $pointed = '[aria-describedby="guide-instruction"]';
    $page->click('.guide-ask')->fill('#resourcebot textarea', $question)
        ->click('.guide-send')->click('.guide-show')
        ->assertSee('Click the cog')->click('#admin-menu-toggle' . $pointed);
    $page->page()->locator('a[href$="/plugins/news/pages/news_edit.php"]' . $pointed)
        ->click(['noWaitAfter' => true]);
    $page->page()->locator('.guide-answer .guide-complete')->waitFor(['state' => 'visible']);
    $page->assertSee('Add, edit or delete news items')->assertNotPresent('.guide-stop');
    deactivate_plugin('news');
    (new BrowserPage($page))->openAndWaitFor($this->browserUrl('/pages/home.php'), '#HomePanelContainer');
    $page->assertVisible('.guide-complete')->click('.guide-reset')->fill('#resourcebot textarea', $question)
        ->click('.guide-send')->assertSee('No matching guide.')->assertNotPresent('.guide-show');
});

test('ResourceBot follows a new report into Query without returning to the cog', function () use (
    &$guide_fixtures,
): void {
    $name = 'PRIVATE_FIXTURE' . generateRandomTestID(10);
    $guide_fixtures->onCleanup(fn () => ps_query('DELETE FROM report WHERE name = ?', ['s', $name]));
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $pointed = '[aria-describedby="guide-instruction"]';
    $page->click('.guide-ask')->fill('#resourcebot textarea', 'Can I create a new report?')
        ->click('.guide-send')->click('.guide-answer .guide-show')
        ->click('#admin-menu-toggle' . $pointed)->click('#admin-menu-tab-system' . $pointed)
        ->click('a[href$="admin_report_management.php"]' . $pointed)
        ->assertVisible('input[name=newreportname]' . $pointed)
        ->fill('input[name=newreportname]', $name);
    $page->page()->locator('input[name=newreportname]')->press('Enter');
    $page->assertVisible('textarea[name=query]' . $pointed)->assertSee('Enter your SQL in Query')
        ->assertNotPresent('#admin-menu-toggle' . $pointed)
        ->fill('textarea[name=query]', 'SELECT 1')->assertVisible('input[name=buttonsave]' . $pointed)
        ->click('.guide-stop')
        ->fill('#resourcebot textarea', 'Draft a monthly downloads report')->click('.guide-send')
        ->assertSeeIn('.guide-answer .guide-sql', 'COUNT(*) AS total')
        ->assertSeeIn('.guide-review', 'Review this draft')
        ->assertValue('textarea[name=query]', 'SELECT 1');
});

test('ResourceBot shows how to compose a message and waits at Send', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $pointed = '[aria-describedby~="guide-instruction"]';
    $page->click('.guide-ask')->fill('#resourcebot textarea', 'How do I message someone?')
        ->click('.guide-send')->click('.guide-answer .guide-show')
        ->assertSee('Click the envelope')->click('[aria-controls=messages-menu-panel]' . $pointed)
        ->click('.message-compose' . $pointed)
        ->assertVisible('#message_autocomplete' . $pointed)->fill('#message_autocomplete', 'PRIVATE_FIXTURE')
        ->assertVisible('#messagetext' . $pointed)->fill('#messagetext', 'PRIVATE_FIXTURE')
        ->assertVisible('#user_message_form input[name=send]' . $pointed)
        ->assertValue('#messagetext', 'PRIVATE_FIXTURE')->click('.guide-stop');
});

test('ResourceBot follows the sliders through the Advanced search link', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $pointed = '[aria-describedby~="guide-instruction"]';
    $page->click('.guide-ask')->fill('#resourcebot textarea', 'How do I do an advanced search?')
        ->click('.guide-send')->assertVisible('.guide-answer:not(.guide-loading)');
    expect($page->script("!!document.querySelector('.guide-show')"))->toBeTrue();
    $page->click('.guide-show')->assertSee('Click the sliders')
        ->click('button[aria-controls="search-filters-panel"]' . $pointed)
        ->assertSee('Open Advanced search.')->assertNotPresent('.guide-complete')
        ->click('#search-filters-panel a[href$="/search_advanced.php"]' . $pointed)
        ->assertVisible('#advancedform')->assertSeeIn('.guide-complete', 'Guide complete!')
        ->assertSee('Combine criteria')->assertNotPresent('.guide-stop');
});

test('ResourceBot switches from user groups to personal language in the same chat', function () use (
    &$guide_fixtures,
): void {
    $group = $guide_fixtures->group('A-' . generateRandomTestID(8), 's');
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $pointed = '[aria-describedby~="guide-instruction"]';
    $page->click('.guide-ask')->fill('#resourcebot textarea', 'How do I change a user group?')
        ->click('.guide-send')->click('.guide-show')->click('#admin-menu-toggle' . $pointed)
        ->click('#admin-menu-tab-system' . $pointed)
        ->click('a[href$="admin_group_management.php"]' . $pointed)
        ->assertSee('Choose the group you want to edit')->assertNotPresent('.guide-complete')
        ->click(".ListTools a[href*='admin_group_management_edit.php?ref={$group}']")
        ->assertVisible('#permissions_area input[type=button]' . $pointed)
        ->assertNotPresent('.guide-complete')
        ->click('#permissions_area input[type=button]' . $pointed)
        ->assertVisible('form#permissions')->assertVisible('.guide-complete')
        ->fill('#resourcebot textarea', 'How to change my language')->click('.guide-send')
        ->assertSee('You can change your language from your account menu.')
        ->click('.guide-show')->assertNotPresent('#admin-menu-toggle' . $pointed)
        ->click('#user-menu-toggle' . $pointed)->click('#language_link' . $pointed)
        ->assertVisible('#language' . $pointed)->assertSee('Choose your preferred language from the list.')
        ->click('.guide-stop')->fill('#resourcebot textarea', 'Timeout')->click('.guide-send')
        ->assertSee('The request timed out')->assertNotPresent('.guide-resume')->assertNotPresent('.guide-show');
});

test('ResourceBot builds the home catalogue from live menus and settings', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $page->click('.guide-ask')->fill('#resourcebot textarea', 'Catalogue check')
        ->click('.guide-send')->assertSee('advanced_search');
    $ids = explode(' ', $page->script("document.querySelector('.guide-answer').innerText"));
    expect($ids)->toContain(
        'manage_users',
        'create_user',
        'create_user_group',
        'create_metadata_field',
        'create_resource_type',
        'create_filter',
        'create_report',
        'create_download_size',
        'enable_plugin',
        'view_reports',
        'configure_systemconfig_security',
        'preferences_userpreference_user_interface',
        'manage_collections',
        'send_message',
        'read_messages',
        'change_profile_image',
        'change_language',
        'create_personal_dash_tile',
        'browse_featured_collections',
        'create_featured_collection',
        'search_resources',
        'upload_files'
    );
});

test('ResourceBot moves an existing featured collection via Edit without choosing a tile', function () use (
    &$guide_fixtures,
): void {
    $user = (int) $GLOBALS['userref'];
    $parent = $guide_fixtures->collection($user, 'PRIVATE_FIXTURE' . generateRandomTestID(10));
    $first = $guide_fixtures->collection($user, 'PRIVATE_FIXTURE' . generateRandomTestID(10));
    $second = $guide_fixtures->collection($user, 'PRIVATE_FIXTURE' . generateRandomTestID(10));
    foreach ([$parent => 0, $first => $parent, $second => $parent] as $ref => $category) {
        save_collection($ref, ['featured_collections_changes' => [
            'update_parent' => $category, 'force_featured_collection_type' => true,
        ]]);
    }
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $tile = '#FeaturedSimpleTile_' . md5('fc_' . $second);
    $url = $this->browserUrl('/pages/collections_featured.php?parent=' . $parent);
    (new BrowserPage($page))->openAndWaitFor($url, $tile);
    $pointed = '[aria-describedby~="guide-instruction"]';
    $page->click('.guide-ask')
        ->fill('#resourcebot textarea', 'How do I move a featured collection to a new place in the tree?')
        ->click('.guide-send')->click('.guide-show')->assertSee('Click the three dots')
        ->assertNotPresent('.featured-collection-action-tile' . $pointed)
        ->click('.guide-choices ' . $tile . ' .top-right-menu i')
        ->click($tile . ' .menu-item' . $pointed . ' .icon-square-pen')
        ->assertVisible('#modal #selected_featured_collection_category_0' . $pointed)
        ->assertSee('The change takes effect as soon as you select it.')
        ->assertValue('#selected_featured_collection_category_0', (string) $parent)
        ->assertNotPresent('.guide-complete')->click('.guide-stop');
});

test('ResourceBot waits across a user search and resumes at Group then Save', function () use (&$guide_fixtures): void {
    $username = 'guide' . generateRandomTestID(10);
    $group = $guide_fixtures->group('PRIVATE_FIXTURE' . generateRandomTestID(10), 's');
    $user = $guide_fixtures->user($username, $group);
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $pointed = '[aria-describedby~="guide-instruction"]';
    $page->click('.guide-ask')->fill('#resourcebot textarea', 'How do I move a user to another group?')
        ->click('.guide-send')->click('.guide-show')->click('#admin-menu-toggle' . $pointed)
        ->click('a[href$="/team/team_user.php"]' . $pointed)
        ->assertSee('I’ll wait while you choose.')->assertNotPresent('.guide-complete')
        ->assertScript("document.querySelector('.guide-ring').hidden")->fill('#find', $username);
    $page->page()->locator('#find')->press('Enter');
    $page->assertVisible('.user-directory-list')->assertVisible('.guide-stop')
        ->assertSee('I’ll wait while you choose.')
        ->click('.ListTitle a[href*="team_user_edit.php?ref=' . $user . '&"]')
        ->assertVisible('select[name=usergroup]' . $pointed)->assertSee('Choose the new group')
        ->assertValue('select[name=usergroup]', (string) $group);
    // Real keyboard input, so the document receives a trusted change event.
    $page->page()->locator('select[name=usergroup]')->press('Home');
    $page->assertVisible('#user_edit_save' . $pointed)->assertNotPresent('.guide-complete')->click('.guide-stop');
    expect((int) get_user($user)['usergroup'])->toBe($group);
});

test('ResourceBot resumes after a user selects any resource from search results', function () use (
    &$guide_fixtures,
): void {
    $resource = $guide_fixtures->resource(1, 0);
    $other = $guide_fixtures->resource(1, 0);
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $page->click('.guide-ask')->fill('#resourcebot textarea', 'How do I edit resource metadata?')
        ->click('.guide-send')->click('.guide-show')->assertSee('Search or browse')
        ->assertScript("document.querySelector('.guide-ring').hidden");
    $url = $this->browserUrl('/pages/search.php?search=' . urlencode("!list{$resource}:{$other}"));
    (new BrowserPage($page))->openAndWaitFor($url, "#ResourceShell$other");
    $page->assertVisible('.guide-stop')->assertNotPresent('.guide-complete')
        ->click("#ResourceShell$other a.resource-card-image")
        ->assertVisible('#viewoverlay .resource-metadata-edit[aria-describedby~="guide-instruction"]')
        ->assertSee('Choose Edit metadata')->click('.guide-stop');
});

test('ResourceBot keeps search results visible with a closed, open or guiding drawer', function () use (
    &$guide_fixtures,
): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1882, 680);
    foreach (['closed', 'open', 'enter', 'guiding'] as $mode) {
        $term = 'resourcebot' . generateRandomTestID(8);
        $match = $guide_fixtures->resource(1, 0);
        $errors = [];
        expect(update_field($match, $GLOBALS['view_title_field'], $term, $errors))->toBeTrue();
        if ($mode === 'open') {
            $page->click('.guide-ask');
        } elseif (in_array($mode, ['enter', 'guiding'], true)) {
            $page->fill('#resourcebot textarea', 'How do I search for a resource?')
                ->click('.guide-send')->click('.guide-show')
                ->assertVisible('#ssearchbox[aria-describedby~="guide-instruction"]');
        }
        $page->fill('#ssearchbox', $term);
        if ($mode === 'guiding') {
            $page->assertSee('Select the magnifying glass');
            $page->script(<<<'JS'
                () => {
                    jQuery.ajaxPrefilter(options => {
                        if (options.type.toUpperCase() === 'POST' && options.url.includes('/pages/search.php?')) {
                            options.data += '&css_reload_key=999999';
                        }
                    });
                }
                JS);
        }
        if ($mode === 'enter') {
            // Submit before the guide advances to the button, while already on a search results page.
            $page->page()->locator('#ssearchbox')->press('Enter');
        } else {
            $page->click('#simple_search_form .input-wrapper button[type=submit]');
        }
        $selector = "#CentralSpace #ResourceShell{$match}";
        $page->page()->locator($selector)->waitFor(['state' => 'visible', 'timeout' => 6000]);
        $page->assertScript("document.querySelector('$selector').getBoundingClientRect().top < innerHeight");
        if ($mode === 'enter') {
            $page->assertVisible('.guide-complete')->assertNotPresent('.guide-stop');
        }
    }
    $page->assertVisible('.guide-complete')->assertNotPresent('.guide-stop');
});

test('ResourceBot guides a batch edit into the real editor', function (string $scope) use (&$guide_fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $user = (int) $GLOBALS['userref'];
    $selection = get_user_selection_collection($user);
    $previous = get_collection_resources($selection);
    $guide_fixtures->onCleanup(static function () use ($selection, $previous): void {
        remove_all_resources_from_collection($selection);
        collection_add_resources($selection, $previous);
    });
    remove_all_resources_from_collection($selection);
    $refs = [$guide_fixtures->resource(1, 0), $guide_fixtures->resource(1, 0)];
    $title = (int) $GLOBALS['view_title_field'];
    $original = get_data_by_field($refs[0], $title);
    $question = 'How do I batch edit?';
    if ($scope === 'collection') {
        $question = 'How do I edit every resource in a collection?';
        $collection = $guide_fixtures->collection($user, 'PRIVATE_FIXTURE' . generateRandomTestID(10));
        collection_add_resources($collection, $refs);
    }
    $login = visit($this->browserUrl("/login.php"));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $pointed = '[aria-describedby~="guide-instruction"]';
    $page->click('.guide-ask')->fill('#resourcebot textarea', $question)
        ->click('.guide-send')->click('.guide-show')->assertDontSee('Show me can guide');
    $browser = new BrowserPage($page);
    if ($scope === 'collection') {
        $page->click('#user-menu-toggle' . $pointed)->click('#MyCollectionsUserMenuItem a' . $pointed)
            ->assertSeeIn('#guide-instruction', 'and choose Edit all resources.');
        $menu = "select.collectionactions.guide-row-choice[data-col-id='{$collection}']";
        $page->hover($menu);
        $page->page()->locator($menu)->selectOption('edit_all_in_collection');
    } else {
        $page->fill('#ssearchbox' . $pointed, '!list' . implode(':', $refs));
        $page->page()->locator('#ssearchbox')->press('Enter');
        $actions = '#CentralSpace .ActionsContainer select' . $pointed;
        $page->assertVisible("#ResourceShell{$refs[1]}")->assertVisible($actions);
        if ($scope === 'selection') {
            foreach ($refs as $ref) {
                $page->page()->locator("label:has(input#check{$ref})")->click(['noWaitAfter' => true]);
                $browser->waitForAjax();
            }
            $page->click('#EditSelectedResourcesBtn' . $pointed);
        } else {
            $page->page()->locator($actions)->selectOption('editsearchresults');
        }
    }
    $page->assertVisible('#editmultipleresources')->assertSee('Check the number of resources')
        ->assertNotPresent('.guide-complete')->check("input[name=editthis_field_{$title}]")
        ->assertVisible("select[name=modeselect_{$title}]" . $pointed)
        ->fill("#field_{$title}", 'PRIVATE_FIXTURE')->assertVisible('#edit_save_button' . $pointed)
        ->assertNotPresent('.guide-complete')->click('.guide-stop');
    expect(get_data_by_field($refs[0], $title))->toBe($original);
})->with(['selection', 'results', 'collection']);

test('ResourceBot shares the chosen collection and waits before sending', function (string $method) use (
    &$guide_fixtures,
): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $user = (int) $GLOBALS['userref'];
    $other = $guide_fixtures->collection($user, 'PRIVATE_FIXTURE' . generateRandomTestID(10));
    $chosen = $guide_fixtures->collection($user, 'PRIVATE_FIXTURE' . generateRandomTestID(10));
    foreach ([$other, $chosen] as $collection) {
        expect(add_resource_to_collection($guide_fixtures->resource(1, 0), $collection))->toBeTrue();
    }
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $pointed = '[aria-describedby~="guide-instruction"]';
    $question = match ($method) {
        'email' => 'How do I email a collection?',
        'link' => 'How do I make a link to a collection?',
        default => 'How do I share a collection?',
    };
    $page->click('.guide-ask')->fill('#resourcebot textarea', $question)
        ->click('.guide-send')->click('.guide-show')->assertVisible('#user-menu-toggle' . $pointed);
    $page->page()->locator('#user-menu-toggle' . $pointed)->click(['noWaitAfter' => true]);
    $page->page()->locator('#MyCollectionsUserMenuItem a' . $pointed)->click(['noWaitAfter' => true]);
    $page->assertSeeIn('#guide-instruction', 'and choose Share.')
        ->assertDontSee('Search or browse')->assertNotPresent('.guide-complete');
    $actions = "select.collectionactions.guide-row-choice[data-col-id='{$chosen}']";
    $page->assertVisible($actions)->assertNotPresent('#CollectionDiv ' . $pointed);
    $menu = $page->page()->locator($actions);
    if ($method === 'email') {
        $menu->focus();
    } else {
        $menu->hover();
    }
    $menu->selectOption('share_collection');
    $page->assertVisible('#collectionform')->assertNotPresent('.guide-complete');
    if ($method === 'email') {
        $page->click('#collectionform a[href*="collection_email.php"]' . $pointed)
            ->fill('#collectionform #message' . $pointed, 'PRIVATE_FIXTURE')
            ->assertVisible('#collectionform #autocomplete' . $pointed);
    } else {
        $link = '#collectionform a[href*="generateurl="]';
        if ($method === 'choose') {
            $page->assertSee('Choose E-mail collection')->click($link);
        } else {
            $page->click($link . $pointed);
        }
        $page->assertVisible('#collectionform #access' . $pointed);
        $page->page()->locator('#access')->press('End');
        $page->assertVisible('#collectionform #share-expiry' . $pointed);
        $page->page()->locator('#share-expiry')->press('End');
        $page->assertVisible('#collectionform [name=generateurl]' . $pointed);
    }
    $page->assertNotPresent('.guide-complete')->click('.guide-stop');
    expect(get_external_shares(['share_collection' => $chosen]))->toBeEmpty()
        ->and(get_external_shares(['share_collection' => $other]))->toBeEmpty();
})->with(['choose', 'email', 'link']);

test('ResourceBot hands off to the matching live setting', function (string $goal, string $control): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $pointed = '[aria-describedby~="guide-instruction"]';
    $page->click('.guide-ask');
    if ($goal === 'onboarding') {
        $page->click('.guide-start')->click('.guide-branding');
    } else {
        $page->fill('#resourcebot textarea', $goal)->click('.guide-send');
    }
    $page->click('.guide-show')->assertVisible('#admin-menu-toggle' . $pointed);
    $page->page()->locator('#admin-menu-toggle' . $pointed)->click(['noWaitAfter' => true]);
    $page->page()->locator('#admin-menu-tab-config' . $pointed)->click(['noWaitAfter' => true]);
    $page->click('a[href*="SystemConfigUserInterfaceSection"]' . $pointed);
    $page->assertVisible($control . $pointed)->assertVisible('.guide-complete')
        ->assertSee('highlighted the matching field')->click('.guide-stop')->assertNotPresent($control . $pointed);
})->with([
    'admin onboarding' => ['onboarding', 'input[name=linkedheaderimgsrc]'],
    'slideshow delay' => ['How do I slow down the home slideshow?', 'input[name=slideshow_photo_delay]'],
    'site cookies' => ['I want to show a cookie warning', 'input[name=cookies_notification]'],
    'model caption' => ['How do I change our colour theme?', 'select[name=colour_theme]'],
]);

test('ResourceBot locates a personal API key on Profile without revealing it', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($login)->resize(1440, 900);
    $pointed = '[aria-describedby~="guide-instruction"]';
    $page->click('.guide-ask')->assertVisible('.guide-reset .icon-message-square-plus')
        ->assertAttribute('.guide-reset', 'aria-label', 'New chat')
        ->fill('#resourcebot textarea', 'How do I find my API key?')->click('.guide-send')
        ->click('.guide-show')->assertNotPresent('#admin-menu-toggle' . $pointed)
        ->click('#user-menu-toggle' . $pointed)->click('#profile_link' . $pointed)
        ->assertVisible('button.show-hidden-btn' . $pointed)->assertSee('When your screen is private')
        ->assertScript("getComputedStyle(document.querySelector('.show-hidden-btn + span')).display === 'none'")
        ->click('.guide-stop')->assertVisible('button.show-hidden-btn')
        ->click('.guide-reset')->assertVisible('.guide-start')->assertNotPresent('.guide-answer');
});
