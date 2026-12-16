<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures(['valid_upload_paths']);
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
});
afterEach(function () use (&$fixtures): void {
    setTestConfiguration('');
    $fixtures?->cleanUp();
});

test('the collection bar shows its loading status in the current display mode', function (
    int $width,
    bool $dark_mode,
    string $thumbs_display,
    bool $reject_load = false
) use (&$fixtures): void {
    setTestConfiguration(sprintf(<<<'PHP'
        $thumbs_default = %s;
        $user_pref_appearance = 'device';
        PHP, var_export($thumbs_display, true)));

    // Use a collection with one known resource to verify the loaded content.
    $user = (int) $GLOBALS['userref'];
    $previous = (int) get_user($user)['current_collection'];
    $collection = $fixtures->collection($user, 'Loading ' . generateRandomTestID(12));
    $fixtures->onCleanup(static fn () => set_user_collection($user, $previous));
    $resource = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    set_user_collection($user, $collection);

    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($dark_mode ? $login->inDarkMode() : $login->inLightMode());
    $page->resize($width, 800);

    // Hold the collection request so the loading state can be inspected before it completes.
    $page->page()->context()->addInitScript(<<<'JS'
        (() => {
            const { open, send } = XMLHttpRequest.prototype;
            const collectionRequests = new WeakSet();
            XMLHttpRequest.prototype.open = function (method, url, ...args) {
                if (new URL(url, location.href).pathname.endsWith('/pages/collections.php')) {
                    collectionRequests.add(this);
                }
                open.call(this, method, url, ...args);
            };
            XMLHttpRequest.prototype.send = function (...args) {
                if (collectionRequests.has(this)) {
                    window.finishCollectionLoad = () => send.apply(this, args);
                    window.rejectCollectionLoad = () => this.dispatchEvent(new ProgressEvent('error'));
                    return;
                }
                send.apply(this, args);
            };
        })();
        JS);
    $page->page()->goto($this->browserUrl('/pages/home.php'));

    // Each display mode puts its loading status in a different part of the bar.
    $state = match ($thumbs_display) {
        'show' => 'state-thumbs',
        'actions' => 'state-actions',
        'hide' => 'state-closed',
    };
    $holder = "#CollectionDiv .collection-bar-holder.{$state}";
    $section = match ($thumbs_display) {
        'show' => 'collection-bar-thumbs-section',
        'actions' => 'collection-bar-actions-section',
        'hide' => 'collection-bar-toggle-button',
    };
    $status = "{$holder} .{$section} [role=\"status\"]";
    $card = "#CollectionDiv #ResourceShell{$resource}";
    $page->assertVisible("{$holder} .collection-bar-toggle-button")
        ->assertVisible($status)
        ->assertNotPresent($card);
    if ($thumbs_display === 'hide') {
        $spinner = "{$status} .icon-loader-circle";
        $page->assertVisible($spinner)
            ->assertNotPresent("{$holder} .collection-bar-actions-section");

        // Check that the tab's spinner is on-screen and has not been clipped away.
        $spinner_selector = encode_js_value($spinner);
        $page->assertScript(<<<JS
            () => new Promise(resolve => {
                const observer = new IntersectionObserver(([entry]) => {
                    observer.disconnect();
                    resolve(entry.intersectionRatio > 0);
                });
                observer.observe(document.querySelector({$spinner_selector}));
            })
            JS);
    } else {
        $page->assertSeeIn($status, $GLOBALS['lang']['loading']);
    }
    if ($thumbs_display !== 'show') {
        $page->assertNotPresent("{$holder} .collection-bar-thumbs-section");
    }
    if ($reject_load) {
        // A failed request replaces the spinner with an alert and accessible error text in the tab.
        $page->assertScript('typeof window.rejectCollectionLoad', 'function');
        $page->script('window.rejectCollectionLoad()');
        $alert = "{$status} .icon-circle-alert";
        $page->page()->locator($alert)->waitFor(['state' => 'visible']);
        $page->assertNotPresent("{$status} .icon-loader-circle, {$status} .lucide--spin");
        $error = $page->page()->locator("{$status} .ui-helper-hidden-accessible")->textContent();
        expect($error)->toBe($GLOBALS['lang']['collection-bar-load-error']);
        return;
    }

    // A successful request replaces the loading status with the controls for the selected mode.
    $page->assertScript('typeof window.finishCollectionLoad', 'function');
    $page->script('window.finishCollectionLoad()');
    $loaded = match ($thumbs_display) {
        'show' => $card,
        'actions' => "{$holder} .collection-bar-actions-section select[name=collection]",
        'hide' => "{$holder} .collection-bar-toggle-button .icon-layout-dashboard",
    };
    $page->page()->locator($loaded)->waitFor(['state' => 'visible']);
    $page->assertVisible($loaded)->assertNotPresent('#CollectionDiv [role="status"]');
})->with([
    // Expanded views show the message in the thumbnail or actions panel.
    'desktop light mode with thumbnails' => [1440, false, 'show'],
    'phone dark mode with thumbnails' => [360, true, 'show'],
    'desktop light mode with actions only' => [1440, false, 'actions'],
    'phone dark mode with actions only' => [360, true, 'actions'],
    // The minimised view keeps both the loading spinner and the loaded icon in the tab.
    'minimised desktop light mode' => [1440, false, 'hide'],
    'minimised phone dark mode' => [360, true, 'hide'],
    // A failed load keeps the error indicator inside the minimised tab.
    'minimised desktop light mode with a failed request' => [1440, false, 'hide', true],
    'minimised phone dark mode with a failed request' => [360, true, 'hide', true],
]);

test('a collection can be created and renamed and its resource membership can be changed', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $user = (int) $GLOBALS['userref'];
    $previous = (int) get_user($user)['current_collection'];
    $fixtures->onCleanup(fn () => set_user_collection($user, $previous));
    $resource = $fixtures->resource(1, 0);
    $name = 'Collection ' . generateRandomTestID(16);
    $renamed = $name . ' renamed';

    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $browser->click('#user-menu-toggle')->click('#user-menu-panel #MyCollectionsUserMenuItem a');
    $page->assertVisible('#newcollection');
    $page->fill('#newcollection', $name);
    $page->page()->locator('form:has(#newcollection) input[type=submit]')->click(['noWaitAfter' => true]);
    $page->page()->locator('#collectionform input[name=name]')->waitFor(['state' => 'visible']);
    parse_str((string) parse_url($page->page()->url(), PHP_URL_QUERY), $params);
    $collection = (int) ($params['ref'] ?? 0);
    expect($collection)->toBeGreaterThan(0);
    $fixtures->trackCollection($collection);
    $page->assertValue('#collectionform input[name=name]', $name)->fill('#collectionform input[name=name]', $renamed);
    $browser->click('#collectionform input[name=save]')->waitForAjax();
    expect(get_collection($collection))->toMatchArray(['name' => $renamed, 'type' => COLLECTION_TYPE_STANDARD]);

    $view = generateURL($this->browserUrl('/pages/view.php'), ['ref' => $resource]);
    $browser->openAndWaitFor($view, 'a.addToCollection');
    $page->script("document.querySelector('a.addToCollection').click()");
    $browser->waitForAjax();
    expect(array_map('intval', get_collection_resources($collection)))->toContain($resource);

    $collection_view = generateURL($this->browserUrl('/pages/view.php'), [
        'ref' => $resource, 'search' => '!collection' . $collection,
    ]);
    $browser->openAndWaitFor($collection_view, 'a.removeFromCollection');
    $page->script('window.confirm = () => true');
    $page->script("document.querySelector('a.removeFromCollection').click()");
    $browser->waitForAjax();
    expect(array_map('intval', get_collection_resources($collection)))->not->toContain($resource);
});

test('the collection bar can view, empty and delete collections', function () use (&$fixtures): void {
    setTestConfiguration('$thumbs_default = "actions"; $default_display = "thumbs";');
    $user = (int) $GLOBALS['userref'];
    $previous = (int) get_user($user)['current_collection'];
    $fixtures->onCleanup(static fn () => set_user_collection($user, $previous));
    $target = $fixtures->collection($user, 'Empty ' . generateRandomTestID(12));
    $other = $fixtures->collection($user, 'Delete ' . generateRandomTestID(12));
    $first = $fixtures->resource(1, 0);
    $shared = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($first, $target))->toBeTrue()
        ->and(add_resource_to_collection($shared, $target))->toBeTrue()
        ->and(add_resource_to_collection($shared, $other))->toBeTrue()
        ->and(add_resource_to_collection($outside, $other))->toBeTrue();
    set_user_collection($user, $target);

    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $menu = "#CollectionDiv #collections_action_selection_bottom_{$target}";
    $browser->select($menu, 'view_all_resources_in_collection')->waitForAjax();
    $page->assertVisible("#CentralSpace #ResourceShell{$first}")
        ->assertVisible("#CentralSpace #ResourceShell{$shared}")
        ->assertNotPresent("#CentralSpace #ResourceShell{$outside}");
    parse_str((string) parse_url($page->page()->url(), PHP_URL_QUERY), $query);
    expect($query['search'] ?? null)->toBe('!collection' . $target);

    $page->script('window.confirm = message => { window.collectionPrompt = message; return false; }');
    $browser->select($menu, 'empty_collection')->waitForAjax();
    expect($page->script('window.collectionPrompt'))->toBe($GLOBALS['lang']['emptycollectionareyousure'])
        ->and(get_collection_resources($target))->toEqualCanonicalizing([$first, $shared]);

    $page->script('window.confirm = () => true');
    $browser->select($menu, 'empty_collection')->waitForAjax();
    $page->assertSeeIn('#CollectionDiv #col-item-count', '0 ' . $GLOBALS['lang']['items']);
    expect(get_collection($target))->toBeArray()
        ->and(get_collection_resources($target))->toBe([])
        ->and(get_collection_resources($other))->toEqualCanonicalizing([$shared, $outside]);

    $browser->select('#CollectionDiv #collection', (string) $other)->waitForAjax();
    $other_menu = "#CollectionDiv #collections_action_selection_bottom_{$other}";
    $browser->select($other_menu, 'delete_collection')->waitForAjax();
    expect(get_collection($other))->toBeFalse()
        ->and(get_collection($target))->toBeArray();
    foreach ([$first, $shared, $outside] as $ref) {
        expect(get_resource_data($ref, false))->toMatchArray(['archive' => 0]);
    }
});

test('the collection bar deletes only the confirmed collection members', function () use (&$fixtures): void {
    setTestConfiguration('$thumbs_default = "actions"; $resource_deletion_state = 3;');
    $user = (int) $GLOBALS['userref'];
    $previous = (int) get_user($user)['current_collection'];
    $fixtures->onCleanup(static fn () => set_user_collection($user, $previous));
    $target = $fixtures->collection($user, 'Delete members ' . generateRandomTestID(12));
    $first = $fixtures->resource(1, 0);
    $second = $fixtures->resource(1, 0);
    $outside = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($first, $target))->toBeTrue()
        ->and(add_resource_to_collection($second, $target))->toBeTrue();
    set_user_collection($user, $target);

    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $menu = "#CollectionDiv #collections_action_selection_bottom_{$target}";
    $page->script('window.confirm = message => { window.collectionPrompt = message; return false; }');
    $browser->select($menu, 'delete_all_in_collection')->waitForAjax();
    expect($page->script('window.collectionPrompt'))->toBe($GLOBALS['lang']['deleteallsure']);
    foreach ([$first, $second] as $ref) {
        expect(get_resource_data($ref, false))->toMatchArray(['archive' => 0]);
    }

    $page->script('window.confirm = () => true');
    $browser->select($menu, 'delete_all_in_collection')->waitForAjax();
    expect(get_collection($target))->toBeArray()
        ->and(get_resource_data($first, false))->toMatchArray(['archive' => 3])
        ->and(get_resource_data($second, false))->toMatchArray(['archive' => 3])
        ->and(get_resource_data($outside, false))->toMatchArray(['archive' => 0]);
});

test('collection bar thumbnails display their BlurHash until the preview loads', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $user = (int) $GLOBALS['userref'];
    $previous = (int) get_user($user)['current_collection'];
    $collection = $fixtures->collection($user, 'Thumbnails ' . generateRandomTestID(16));
    $fixtures->onCleanup(fn () => set_user_collection($user, $previous));
    $resource = $fixtures->resource(1, 0);
    $GLOBALS['valid_upload_paths'][] = RESOURCESPACE_BASE_PATH . '/tests/Fixtures/Files';
    expect(upload_file($resource, no_exif: true, file_path: testFixture('Images/image_1.jpg'), deletesource: false))
        ->toBeTrue();
    add_resource_to_collection($resource, $collection);
    set_user_collection($user, $collection);

    $page = $this->loginAsAdmin();
    $url = encode_js_value($this->browserUrl('/pages/collections.php'));
    $selector = encode_js_value("#ResourceShell{$resource} .collection-bar-resource-card-image img");
    $state = $page->script(<<<JS
        async () => {
            const response = await fetch({$url});
            const template = document.createElement('template');
            template.innerHTML = await response.text();
            const image = template.content.querySelector({$selector});
            image.style.position = 'fixed';
            image.style.inset = '0';
            const loaded = new Promise((resolve, reject) => {
                image.addEventListener('load', resolve, {once: true});
                image.addEventListener('error', reject, {once: true});
            });
            document.body.append(image);
            await Promise.resolve();
            const placeholder = getComputedStyle(image).content;
            await loaded;
            const result = [placeholder.startsWith('url("data:image/'), image.naturalWidth > 0, image.style.content];
            image.remove();
            return result;
        }
        JS);
    expect($state)->toBe([true, true, '']);
});

test('a visitor loses access when an administrator revokes a collection share', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration('$share_password_required = false;');
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Shared ' . generateRandomTestID(16));
    $resource = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();

    $admin = $this->loginAsAdmin();
    $browser = new BrowserPage($admin);
    $share = generateURL($this->browserUrl('/pages/collection_share.php'), [
        'ref' => $collection,
        'generateurl' => 'true',
    ]);
    $generate = '#collectionform input[name=generateurl]';
    $url_input = '#collectionform input.URLDisplay[value*="k="]';
    $browser->openAndWaitFor($share, $generate);
    $admin->page()->locator($generate)->click(['noWaitAfter' => true]);
    $admin->page()->locator($url_input)->waitFor(['state' => 'visible']);
    $link = $admin->page()->locator($url_input)->getAttribute('value');
    expect($link)->toBeString()->not->toBeEmpty();
    parse_str((string) parse_url($link, PHP_URL_QUERY), $params);
    $key = $params['k'] ?? '';
    expect($key)->not->toBeEmpty();
    $fixtures->onCleanup(fn () => delete_collection_access_key($collection, $key));

    $visitor = visit($link);
    $resource_result = "#CentralSpace #ResourceShell{$resource}";
    $visitor->assertVisible($resource_result);

    $shares = generateURL($this->browserUrl('/pages/manage_external_shares.php'), ['share_collection' => $collection]);
    $browser->openAndWaitFor($shares, "#access_key_{$key}")
        ->click('.SearchBreadcrumbs a[href$="/pages/team/team_home.php"]')
        ->assertVisible('#CentralSpace .admin-page-link-grid')
        ->assertPathIs('/pages/team/team_home.php');

    $manage = generateURL($this->browserUrl('/pages/collection_share.php'), ['ref' => $collection]);
    $revoke = 'a[onclick*="deleteaccess"][onclick*="' . $key . '"]';
    $browser->openAndWaitFor($manage, $revoke);
    $admin->script('window.confirm = () => true');
    $admin->page()->locator($revoke)->click(['noWaitAfter' => true]);
    $admin->page()->locator($revoke)->waitFor(['state' => 'detached']);
    expect(check_access_key($resource, $key))->toBeFalse();

    $visitor->page()->goto($link, ['waitUntil' => 'domcontentloaded']);
    $visitor->assertNotPresent($resource_result);
});

test('a visitor can download a resource from a shared featured collection category', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    setTestConfiguration(<<<'PHP'
        $resource_view_modal = false;
        $default_display = 'thumbs';
        $download_usage = true;
        $terms_download = false;
        $save_as = false;
        $exiftool_write = false;
        PHP);

    $owner = (int) $GLOBALS['userref'];
    $suffix = generateRandomTestID(12);
    $category = $fixtures->collection($owner, 'Category ' . $suffix);
    $collection = $fixtures->collection($owner, 'Featured collection ' . $suffix);
    foreach ([$category => 0, $collection => $category] as $ref => $parent) {
        save_collection($ref, ['featured_collections_changes' => [
            'update_parent' => $parent,
            'force_featured_collection_type' => true,
        ]]);
    }
    $resource = $fixtures->resource(1, 0, file_extension: 'jpg');
    $image = testFixture('Images/image_1.jpg');
    expect(copy($image, get_resource_path($resource, true, '', true, 'jpg')))->toBeTrue()
        ->and(add_resource_to_collection($resource, $collection))->toBeTrue();
    $key = generate_collection_access_key($category, access: RESOURCE_ACCESS_FULL);
    expect($key)->toBeString()->not->toBeEmpty();
    $fixtures->onCleanup(static fn () => delete_collection_access_key($category, $key));

    $share = generateURL($this->browserUrl('/'), ['c' => $category, 'k' => $key]);
    $page = visit($share)->assertPathIs('/pages/collections_featured.php');
    $browser = new BrowserPage($page);
    $tile = '#FeaturedSimpleTile_' . md5('fc_' . $collection);
    $download = '#ResourceDownloadOptions a#downloadlink[href*="/pages/download_usage.php"]';
    $browser->click($tile)->waitForAjax()
        ->click("#ResourceShell{$resource} a.resource-card-image")->waitForAjax()
        ->click($download)->waitForAjax()
        ->select('#usage', '0')
        ->fill('textarea[name="usagecomment"]', 'Browser download regression');
    $page->page()->locator('form:has(#usage) input[type="submit"]')->click(['noWaitAfter' => true]);

    $return_to_results = '#CentralSpace a[href^="/pages/search.php?"]';
    $page->page()->locator($return_to_results)->waitFor(['state' => 'visible']);
    $page->assertPathIs('/pages/download_progress.php')->assertNotPresent('#CollectionDiv');
    foreach ([$return_to_results, '#CentralSpace a[href^="/pages/view.php?"]'] as $link) {
        $page->assertAttributeContains($link, 'href', 'search=' . urlencode('!collection' . $collection))
            ->assertAttributeContains($link, 'href', 'k=' . $key);
    }

    // Read the attachment in the visitor's browser session since Pest does not expose the download event.
    $file = $page->script(<<<'JS'
        async () => {
            const redirect = document.querySelector('#CentralSpace').innerHTML.match(/document\.location\s*=\s*("[^"]+")/);
            if (!redirect) throw new Error('Download progress page did not provide a download URL');
            const response = await fetch(JSON.parse(redirect[1]));
            const digest = await crypto.subtle.digest('SHA-256', await response.arrayBuffer());
            return {
                path: new URL(response.url).pathname,
                status: response.status,
                disposition: response.headers.get('content-disposition'),
                hash: Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('')
            };
        }
        JS);
    expect($file['path'])->toBe('/pages/download.php')
        ->and($file['status'])->toBe(200)
        ->and($file['disposition'] ?? '')->toContain('attachment')
        ->and($file['hash'])->toBe(hash_file('sha256', $image));
});

test('search card membership controls stay in sync when switching collections and on mobile', function () use (
    &$fixtures,
): void {
    setTestConfiguration('$thumbs_default = "actions";');
    $user = (int) $GLOBALS['userref'];
    $previous = (int) get_user($user)['current_collection'];
    $fixtures->onCleanup(static fn () => set_user_collection($user, $previous));
    $id = generateRandomTestID(12);
    $first = $fixtures->collection($user, 'First ' . $id);
    $second = $fixtures->collection($user, 'Second ' . $id);
    $ref = $fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $card = "#CentralSpace #ResourceShell{$ref}";
    $browser->openAndWaitFor($this->browserUrl('/pages/search.php?search=!list' . $ref), $card);
    $collection_selector = '#CollectionDiv select[name=collection]';
    $browser->waitForAjax();
    $page->page()->locator($collection_selector)->selectOption($first);
    $browser->waitForAjax();
    $page->assertSelected($collection_selector, (string) $first);
    $page->script('window.confirm = () => true');
    $state = static function (bool $in_collection) use ($page, $card): void {
        $show = $in_collection ? 'remove' : 'add';
        $hide = $in_collection ? 'add' : 'remove';
        $classes = ['add' => 'addToCollection', 'remove' => 'removeFromCollection'];
        foreach ([".{$classes[$show]}:not(.DisplayNone)", ".{$classes[$hide]}.DisplayNone",
            "[data-action={$show}]:not(.DisplayNone)", "[data-action={$hide}].DisplayNone"] as $selector) {
            $page->page()->locator($card . ' ' . $selector)->waitFor(['state' => 'attached']);
        }
    };
    $state(false);
    $browser->click($card . ' a.addToCollection')->waitForAjax();
    $state(true);
    $page->assertSeeIn('#CollectionDiv #col-item-count', '1 ' . $GLOBALS['lang']['item']);
    $browser->click($card . ' a.removeFromCollection')->waitForAjax();
    $state(false);
    $page->assertSeeIn('#CollectionDiv #col-item-count', '0 ' . $GLOBALS['lang']['items']);
    $browser->click($card . ' a.addToCollection')->waitForAjax();
    $state(true);
    expect(get_collection_resources($first))->toEqual([$ref]);

    $page->page()->locator($collection_selector)->selectOption($second);
    $browser->waitForAjax();
    $page->assertSelected($collection_selector, (string) $second);
    $state(false);
    expect(get_collection_resources($second))->toBeEmpty();
    $page->page()->setViewportSize(360, 780);
    foreach (['add', 'remove'] as $action) {
        $trigger = $card . ' .resource-card-action-menu';
        $item = $card . ' [data-action=' . $action . ']';
        if (!$page->page()->locator($item)->isVisible()) {
            $browser->click($trigger);
        }
        $browser->click($item)->waitForAjax();
        $state($action === 'add');
        expect(get_collection_resources($second))->toEqual($action === 'add' ? [$ref] : []);
    }
    expect(get_collection_resources($first))->toEqual([$ref]);
});

test('collection bar creates a named collection with Enter or the tick and restores the selection on cancel', function () use (&$fixtures): void {
    $user = (int) $GLOBALS['userref'];
    $previous = (int) get_user($user)['current_collection'];
    $fixtures->onCleanup(static fn () => set_user_collection($user, $previous));
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    if ($page->page()->locator('.collection-bar-holder.state-closed')->count()) {
        $browser->click('.collection-bar-toggle-button');
    }
    foreach (['Enter', 'tick', 'cancel'] as $action) {
        $name = 'Bar ' . generateRandomTestID(16);
        $before = $page->script('document.querySelector("#CollectionDiv #collection").value');
        $browser->click('.collection-bar-create-new')->fill('#collection_name_input', $name);
        if ($action === 'Enter') {
            $page->page()->locator('#collection_name_input')->press('Enter');
        } else {
            $browser->click($action === 'tick' ? '#accept_creating_collection_button' : '#cancel_creating_collection_button');
        }
        $browser->waitForAjax();
        $created = (int) ps_value('SELECT ref AS value FROM collection WHERE user = ? AND name = ?', ['i', $user, 's', $name], 0);
        if ($created > 0) {
            $fixtures->trackCollection($created);
        }
        if ($action === 'cancel') {
            expect($created)->toBe(0);
            $page->assertSelected('#CollectionDiv #collection', $before);
        } else {
            expect($created)->toBeGreaterThan(0)
                ->and(get_collection($created)['type'])->toBe(COLLECTION_TYPE_STANDARD);
            $page->assertSelected('#CollectionDiv #collection', (string) $created);
        }
    }
});

test('the reduced collection bar and management checkbox hide and restore the chosen collection', function () use (
    &$fixtures,
): void {
    setTestConfiguration('$thumbs_default = "hide";');
    $id = generateRandomTestID(12);
    $username = 'collectionbar' . $id;
    $password = 'Collection1!' . $id;
    $user = $fixtures->user($username, 3);
    expect(save_user($user, ['fullname' => 'Collection editor', 'password' => $password, 'approved' => 1]))
        ->toBeTrue();
    $default = (int) get_user($user)['current_collection'];
    $target = $fixtures->collection($user, 'Hide ' . $id);
    expect(add_resource_to_collection($fixtures->resource(1, 0), $target))->toBeTrue();

    $page = $this->loginAs($username, $password, visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $page->assertPresent('.collection-bar-holder.state-closed');
    $browser->click('.collection-bar-toggle-button')->assertVisible('.collection-bar-holder.state-actions');
    $selector = '#CollectionDiv #collection';
    $option = $selector . " option[value='{$target}']";
    $browser->select($selector, (string) $target)->waitForAjax();
    $menu = "#CollectionDiv #collections_action_selection_bottom_{$target}";
    $page->assertSelected($selector, (string) $target)->assertVisible($menu);
    $browser->select($menu, 'hide_collection')->waitForAjax();
    $page->assertNotPresent($option)->assertSelected($selector, (string) $default);

    $browser->click('#user-menu-toggle')->click('#user-menu-panel #MyCollectionsUserMenuItem a')->waitForAjax();
    $checkbox = "#CentralSpace tr:has(select[data-col-id='{$target}']) .collectionin input";
    $page->assertVisible($checkbox)->assertNotChecked($checkbox);
    $browser->click($checkbox)->waitForAjax();
    $page->assertChecked($checkbox)->assertPresent($option);

    $browser->select($selector, (string) $target)->waitForAjax();
    $page->assertSelected($selector, (string) $target);
    $browser->click($checkbox)->waitForAjax();
    $page->assertNotChecked($checkbox)->assertNotPresent($option);
});

test('collection manager trash deletes a single checked collection and then multiple checked collections', function () use (&$fixtures): void {
    $user = (int) $GLOBALS['userref'];
    $prefix = 'Trash ' . generateRandomTestID(12);
    $ids = [];
    foreach (['single', 'first', 'second', 'keep'] as $suffix) {
        $ids[] = $fixtures->collection($user, $prefix . ' ' . $suffix);
    }
    $resource = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($resource, $ids[0]))->toBeTrue();
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $control = $fixtures->collection($user, 'Unrelated ' . generateRandomTestID(12));
    $browser->openAndWaitFor($this->browserUrl('/pages/collection_manage.php'), '#find');
    $page->type('#find', $prefix)->click('form:has(#find) input[name="Submit"]')
        ->assertValue('#find', $prefix)->assertPresent('#check_' . $ids[0])
        ->assertPresent('#check_' . $ids[3])->assertNotPresent('#check_' . $control);
    $page->script('window.confirm = () => true');
    foreach ([[$ids[0]], [$ids[1], $ids[2]]] as $selection) {
        foreach ($selection as $id) {
            $browser->click('#check_' . $id);
        }
        $browser->click('#collection_delete')->waitForAjax();
        foreach ($selection as $id) {
            expect(get_collection($id))->toBeFalse();
            $page->assertMissing('#check_' . $id);
        }
        $page->assertPresent('#check_' . $ids[3]);
    }
    expect(get_collection($ids[3])['name'])->toBe($prefix . ' keep')
        ->and(get_resource_data($resource, false))->toBeArray();
});

test('dragging a search result onto the open collection bar adds just that resource', function () use (&$fixtures): void {
    setTestConfiguration('$default_collection_sort = "collection"; $default_display = "thumbs";');
    $suffix = generateRandomTestID(12);
    $group = $fixtures->group('Collection editor ' . $suffix, 's,g,f*');
    $username = 'collector_' . $suffix;
    $password = 'Editor!' . $suffix;
    $user = $fixtures->user($username, $group);
    expect(save_user($user, ['fullname' => $username, 'approved' => 1, 'password' => $password]))->toBeTrue();
    $collection = $fixtures->collection((int) $GLOBALS['userref'], 'Drop ' . $suffix, allowchanges: 1, public: true);
    expect(add_collection($user, $collection))->toBeTrue();
    set_user_collection($user, $collection);
    $resource = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    $page = $this->loginAs($username, $password, visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $card = "#CentralSpace #ResourceShell{$resource}.ui-draggable";
    $browser->openAndWaitFor($this->browserUrl("/pages/search.php?search=!list{$resource}:{$other}&display=thumbs"), $card);
    if ($page->page()->locator('.collection-bar-holder.state-closed')->count()) {
        $browser->click('.collection-bar-toggle-button');
    }
    if (!$page->page()->locator('.collection-bar-holder.state-thumbs')->count()) {
        $browser->click('.show-thumbs-button');
    }
    $page->page()->locator($card)->dragTo($page->page()->locator('#CollectionDiv'));
    $browser->waitForAjax();
    $page->assertPresent("#CollectionDiv #ResourceShell{$resource}")
        ->assertMissing("#CollectionDiv #ResourceShell{$other}");
    expect(array_map('intval', get_collection_resources($collection)))->toBe([$resource]);

    $last = $fixtures->resource(1, 0);
    expect(add_resource_to_collection($other, $collection))->toBeTrue()
        ->and(add_resource_to_collection($last, $collection))->toBeTrue();
    update_collection_order([$resource, $other, $last], $collection);
    $list = $this->browserUrl("/pages/search.php?search=!collection{$collection}&display=thumbs&sort=ASC&order_by=");
    $row = '#CollectionDiv .collection-bar-thumbnail-row';
    $results = '#CentralSpaceResources';
    $drag_before = static function (string $container, int $from, int $before) use ($page): void {
        $source = $page->page()->locator("{$container} #ResourceShell{$from}");
        $destination = $page->page()->locator("{$container} #ResourceShell{$before}");
        $source->dragTo($destination, ['targetPosition' => ['x' => 8, 'y' => 15]]);
    };
    $browser->openAndWaitFor($list . 'collection', $row . '.ui-sortable');
    $drag_before($row, $last, $resource);
    $browser->waitForAjax();
    expect(get_collection_resources($collection))->toBe([$last, $resource, $other]);
    $browser->select("#CollectionDiv #collections_action_selection_bottom_{$collection}", 'view_all_resources_in_collection')
        ->waitForAjax();
    $tile_ids = "Array.from(document.querySelectorAll('#CentralSpaceResources .resource-card'), card => card.id)";
    $page->assertScript($tile_ids, ["ResourceShell{$last}", "ResourceShell{$resource}", "ResourceShell{$other}"]);
    $thumbnail = "{$row} #ResourceShell{$other}";
    $page->page()->locator($thumbnail)->hover();
    $browser->click($thumbnail . ' a.removeFromCollection')->waitForAjax();
    expect(get_collection_resources($collection))->toBe([$last, $resource]);
    $page->assertMissing($thumbnail);

    $browser->openAndWaitFor($list . 'collection', $results . '.ui-sortable');
    $drag_before($results, $resource, $last);
    $browser->waitForAjax();
    expect(get_collection_resources($collection))->toBe([$resource, $last]);
    $browser->openAndWaitFor($list . 'resourceid', $results . '.ui-sortable');
    $drag_before($results, $last, $resource);
    $page->assertSeeIn('.toastify-Error', $GLOBALS['lang']['reorder_invalid']);
    expect(get_collection_resources($collection))->toBe([$resource, $last]);

    save_collection($collection, ['allow_changes' => 0]);
    $browser->openAndWaitFor($list . 'collection', "{$results} #ResourceShell{$last}");
    $page->assertNotPresent($results . '.ui-sortable');
    $drag_before($results, $last, $resource);
    $page->assertScript($tile_ids, ["ResourceShell{$resource}", "ResourceShell{$last}"]);
    expect(get_collection_resources($collection))->toBe([$resource, $last]);
});

test('collection manager public and shared links list collections with the corresponding visibility', function () use (&$fixtures): void {
    setTestConfiguration('$enable_public_collections = true;');
    $user = (int) $GLOBALS['userref'];
    $id = generateRandomTestID(12);
    $public = $fixtures->collection($user, 'Zebra ' . $id, public: true);
    $fixtures->collection($user, 'Alpine ' . $id, public: true);
    $shared = $fixtures->collection($user, 'Shared ' . $id);
    $private = $fixtures->collection($user, 'Private ' . $id);
    $recipient = $fixtures->user('recipient' . $id);
    expect(add_collection($recipient, $shared))->toBeTrue();
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $manage = $this->browserUrl('/pages/collection_manage.php');
    $public_link = '#CentralSpace a[href$="/pages/collection_public.php"]';
    $browser->click('#user-menu-toggle')->click('#user-menu-panel #MyCollectionsUserMenuItem a')
        ->click($public_link)->waitForAjax();
    $browser->fill('#pc_searchform #find', $id)->click('#pc_searchform input[type=submit]')->waitForAjax();
    $table = '#CentralSpace #collectionform';
    $page->assertSeeIn($table, 'Zebra ' . $id)->assertSeeIn($table, 'Alpine ' . $id)
        ->assertDontSeeIn($table, 'Shared ' . $id)->assertDontSeeIn($table, 'Private ' . $id);
    $total = str_replace('%number', '2', strip_tags($GLOBALS['lang']['total-collections-2']));
    $page->assertSeeIn($table, $total);
    $browser->click('#CentralSpace .TopInpageNav a[href*="&find=Z&"]')->waitForAjax();
    $page->assertValue('#pc_searchform #find', 'Z')->assertSeeIn($table, 'Zebra ' . $id)
        ->assertDontSeeIn($table, 'Alpine ' . $id);
    $shared_link = '#CentralSpace a[href$="/pages/view_shares.php"]';
    $browser->openAndWaitFor($manage, $shared_link)->click($shared_link)->waitForAjax();
    foreach ([$public, $shared] as $visible) {
        $page->assertPresent(".shared_collection_title a[href$='!collection{$visible}']");
    }
    $page->assertMissing(".shared_collection_title a[href$='!collection{$private}']");
});

/**
 * Open one collection's Actions menu and choose a lazily populated action.
 *
 * @param BrowserPage $browser Authenticated browser session.
 * @param string $url Collection management URL, filtered to the fixture.
 * @param int $collection Collection reference.
 * @param string $action Option value.
 * @return void
 */
function chooseManagedCollectionAction(BrowserPage $browser, string $url, int $collection, string $action): void
{
    $menu = "select.collectionactions[data-col-id='{$collection}']";
    $browser->openAndWaitFor($url, $menu)->hover($menu);
    $browser->page()->locator($menu . " option[value='{$action}']")->waitFor(['state' => 'attached']);
    $browser->select($menu, $action)->waitForAjax();
}

test('collection preview actions rotate and brighten the image and recreate thumbnails with or without the original', function () use (&$fixtures): void {
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    setTestConfiguration('$offline_job_queue = false; $enable_thumbnail_creation_on_upload = true; unset($preview_generate_max_file_size);');
    $user = (int) $GLOBALS['userref'];
    $name = 'Correction ' . generateRandomTestID(12);
    $collection = $fixtures->collection($user, $name);
    $resource = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
    expect(add_resource_to_collection($resource, $collection))->toBeTrue();
    $original = get_resource_path($resource, true, '', true, 'jpg');
    $image = imagecreatetruecolor(800, 400);
    imagefill($image, 0, 0, imagecolorallocate($image, 80, 80, 80));
    expect(imagejpeg($image, $original))->toBeTrue();
    $hash = hash_file('sha256', $original);
    create_previews($resource, false, 'jpg');
    $preview = get_resource_path($resource, true, 'pre', false, 'jpg');
    $thumb = get_resource_path($resource, true, 'thm', false, 'jpg');
    $dimensions = array_slice(getimagesize($preview), 0, 2);
    $brightness = static fn () => imagecolorat(imagecreatefromjpeg($preview), 0, 0) & 255;
    $initial = $brightness();
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $check_corrections = static function () use ($browser, $preview, $dimensions, $brightness, $initial, $original, $hash): void {
        $browser->select('#tweak', 'rotateclock')->waitForAjax();
        expect(array_slice(getimagesize($preview), 0, 2))->toBe(array_reverse($dimensions));
        $browser->select('#tweak', 'gammaplus')->waitForAjax();
        expect($brightness())->toBeGreaterThan($initial);
        $browser->select('#tweak', 'restore')->waitForAjax();
        expect(array_slice(getimagesize($preview), 0, 2))->toBe($dimensions)
            ->and($brightness())->toEqualWithDelta($initial, 2)
            ->and(hash_file('sha256', $original))->toBe($hash);
    };
    $browser->openAndWaitFor($this->browserUrl('/pages/edit.php?ref=' . $resource), '#question_imagecorrection #tweak');
    $check_corrections();
    chooseManagedCollectionAction($browser, generateURL($this->browserUrl('/pages/collection_manage.php'), ['find' => $name]), $collection, 'edit_previews');
    $check_corrections();

    // Keep the larger previews as the only possible source for the deleted thumbnail.
    expect(unlink($original))->toBeTrue()->and(unlink($thumb))->toBeTrue();
    $browser->select('#tweak', 'restore')->waitForAjax();
    clearstatcache();
    expect(is_file($original))->toBeFalse()->and($thumb)->toBeFile()
        ->and(getimagesize($thumb)[2])->toBe(IMAGETYPE_JPEG)
        ->and(imagecolorat(imagecreatefromjpeg($thumb), 0, 0) & 255)->toEqualWithDelta($initial, 3);
});

test('collection contact sheet action generates a PDF containing the collection resources', function () use (&$fixtures): void {
    $fixtures->plugin('consentmanager');
    $user = (int) $GLOBALS['userref'];
    $id = generateRandomTestID(12);
    $directory = sys_get_temp_dir() . '/rs-contactsheet-' . $id;
    expect(mkdir($directory, 0700))->toBeTrue();
    $fixtures->onCleanup(static function () use ($directory): void {
        $previous = $GLOBALS['tempdir'] ?? null;
        $GLOBALS['tempdir'] = $directory;
        try {
            expect(rcRmdir($directory))->toBeTrue();
        } finally {
            if ($previous === null) {
                unset($GLOBALS['tempdir']);
            } else {
                $GLOBALS['tempdir'] = $previous;
            }
        }
    });
    setTestConfiguration(
        '$contact_sheet = true; $contact_sheet_link_on_collection_bar = true; $contact_sheet_previews = true;'
        . PHP_EOL . '$tempdir = ' . var_export($directory, true) . ';'
    );
    $name = 'Contact sheet ' . $id;
    $collection = $fixtures->collection($user, $name);
    $titles = [];
    foreach (['first', 'second', 'outside'] as $index => $label) {
        $resource = $fixtures->resource(1, 0);
        $titles[$index] = $label . $id;
        expect(update_field($resource, $GLOBALS['view_title_field'], $titles[$index]))->toBeTrue();
        if ($label !== 'outside') {
            expect(add_resource_to_collection($resource, $collection))->toBeTrue();
        }
    }
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    chooseManagedCollectionAction($browser, generateURL($this->browserUrl('/pages/collection_manage.php'), ['find' => $name]), $collection, 'contact_sheet');
    $page->assertSeeIn('#contact-sheet--collectionname', $name);
    $browser->select('#sheetstyle', 'list')->waitForAjax();
    $page->page()->locator('#contact-sheet--previewimage')->waitFor(['state' => 'visible', 'timeout' => 10_000]);
    expect($page->script(<<<'JS'
        async () => {
            const image = document.getElementById('contact-sheet--previewimage');
            await image.decode();
            return image.naturalWidth;
        }
        JS))->toBeGreaterThan(0);
    $bytes = downloadCollectionForm($browser, '#contactsheetform');
    expect($bytes)->toStartWith('%PDF-');
    $extract = new Symfony\Component\Process\Process(['pdftotext', '-', '-']);
    $extract->setInput($bytes)->mustRun();
    expect($extract->getOutput())->toContain($titles[0], $titles[1])->not->toContain($titles[2]);
});

/**
 * Submit a rendered collection form in the signed-in browser and retrieve its binary response.
 *
 * @param BrowserPage $browser Authenticated browser session.
 * @param string $selector Form selector.
 * @return string Downloaded file contents.
 */
function downloadCollectionForm(BrowserPage $browser, string $selector): string
{
    $selector_js = encode_js_value($selector);
    $encoded = $browser->script(<<<JS
        async () => {
            const form = document.querySelector({$selector_js});
            const response = await fetch(form.action, {method: 'POST', body: new FormData(form)});
            if (!response.ok) {
                throw new Error('Download HTTP ' + response.status);
            }
            const bytes = new Uint8Array(await response.arrayBuffer());
            return btoa(Array.from(bytes, byte => String.fromCharCode(byte)).join(''));
        }
        JS);
    return base64_decode($encoded, true);
}

test('search selection download action delivers an archive containing only the checked resources', function () use (&$fixtures): void {
    if (!class_exists(ZipArchive::class)) {
        $this->markTestSkipped('The archive membership check requires ZipArchive.');
    }
    setTestConfiguration(<<<'CONFIG'
        $collection_download = true;
        $collection_download_original = true;
        $use_zip_extension = true;
        $offline_job_queue = false;
        $download_usage = false;
        $terms_download = false;
        $exiftool_write = false;
        $download_filename_format = '%resource.%extension';
        $thumbs_default = 'actions';
        CONFIG);
    $user = (int) $GLOBALS['userref'];
    $selection = get_user_selection_collection($user);
    $previous = get_collection_resources($selection);
    $fixtures->onCleanup(static function () use ($selection, $previous): void {
        remove_all_resources_from_collection($selection);
        collection_add_resources($selection, $previous);
    });
    remove_all_resources_from_collection($selection);
    $refs = [];
    foreach ([60, 120, 180] as $colour) {
        $ref = $fixtures->resource(1, 0, $user, file_extension: 'jpg');
        $refs[] = $ref;
        $path = get_resource_path($ref, true, '', true, 'jpg');
        $image = imagecreatetruecolor(60, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, $colour, 0, 0));
        expect(imagejpeg($image, $path))->toBeTrue();
    }
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $browser->openAndWaitFor(generateURL($this->browserUrl('/pages/search.php'), [
        'search' => '!list' . implode(':', $refs), 'display' => 'thumbs',
    ]), '#CentralSpace #ResourceShell' . $refs[0]);
    foreach (array_slice($refs, 0, 2) as $ref) {
        $browser->click("label:has(input#check{$ref})")->waitForAjax();
    }
    $page->assertNotChecked('#check' . $refs[2]);
    $browser->select('#CentralSpace select:has(option[value=download_collection])', 'download_collection')->waitForAjax();
    $page->assertValue('#collection_download_form input[name=collection]', (string) $selection);
    $browser->select('#downloadsize', 'original');
    $archive_bytes = downloadCollectionForm($browser, '#collection_download_form');
    expect($archive_bytes)->toStartWith('PK');
    $file = tempnam(sys_get_temp_dir(), 'rs-selected-zip-');
    $fixtures->onCleanup(static fn () => unlink($file));
    expect(file_put_contents($file, $archive_bytes))->toBe(strlen($archive_bytes));
    $archive = new ZipArchive();
    expect($archive->open($file))->toBeTrue();
    try {
        expect($archive->numFiles)->toBe(2);
        foreach (array_slice($refs, 0, 2) as $ref) {
            expect($archive->getFromName($ref . '.jpg'))->toBe(file_get_contents(get_resource_path($ref, true, '', false, 'jpg')));
        }
        expect($archive->locateName($refs[2] . '.jpg'))->toBeFalse();
    } finally {
        $archive->close();
    }
});
