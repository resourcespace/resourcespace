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
    $browser->openAndWaitFor($this->browserUrl('/pages/collection_manage.php'), '#newcollection');
    $page->fill('#newcollection', $name);
    $page->page()->locator('form:has(#newcollection) input[type=submit]')->click(['noWaitAfter' => true]);
    $page->page()->locator('#collectionform input[name=name]')->waitFor(['state' => 'visible']);
    parse_str((string) parse_url($page->page()->url(), PHP_URL_QUERY), $params);
    $collection = (int) ($params['ref'] ?? 0);
    expect($collection)->toBeGreaterThan(0);
    $fixtures->trackCollection($collection);
    $page->assertValue('#collectionform input[name=name]', $name)->fill('#collectionform input[name=name]', $renamed);
    $browser->click('#collectionform input[name=save]')->waitForAjax();
    expect(get_collection($collection)['name'])->toBe($renamed);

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
    set_user_collection($user, $first);
    $ref = $fixtures->resource(1, 0);
    $page = $this->loginAsAdmin();
    $browser = new BrowserPage($page);
    $card = "#CentralSpace #ResourceShell{$ref}";
    $browser->openAndWaitFor($this->browserUrl('/pages/search.php?search=!list' . $ref), $card);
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
    expect(get_collection_resources($first))->toEqual([$ref]);

    $page->page()->locator('#CollectionDiv select[name=collection]')->selectOption($second);
    $browser->waitForAjax();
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
