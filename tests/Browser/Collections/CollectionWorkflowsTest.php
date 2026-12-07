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
            expect($created)->toBeGreaterThan(0);
            $page->assertSelected('#CollectionDiv #collection', (string) $created);
        }
    }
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
    $browser->openAndWaitFor(generateURL($this->browserUrl('/pages/collection_manage.php'), ['find' => $prefix]), '#check_' . $ids[0]);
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
    $user = (int) $GLOBALS['userref'];
    $previous = (int) get_user($user)['current_collection'];
    $fixtures->onCleanup(static fn () => set_user_collection($user, $previous));
    $collection = $fixtures->collection($user, 'Drop ' . generateRandomTestID(12));
    set_user_collection($user, $collection);
    $resource = $fixtures->resource(1, 0);
    $other = $fixtures->resource(1, 0);
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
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
});

test('collection manager public and shared links list collections with the corresponding visibility', function () use (&$fixtures): void {
    setTestConfiguration('$enable_public_collections = true;');
    $user = (int) $GLOBALS['userref'];
    $id = generateRandomTestID(12);
    $public = $fixtures->collection($user, 'Public ' . $id, public: true);
    $shared = $fixtures->collection($user, 'Shared ' . $id);
    $private = $fixtures->collection($user, 'Private ' . $id);
    $recipient = $fixtures->user('recipient' . $id);
    expect(add_collection($recipient, $shared))->toBeTrue();
    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $manage = $this->browserUrl('/pages/collection_manage.php');
    $public_link = '#CentralSpace a[href$="/pages/collection_public.php"]';
    $browser->openAndWaitFor($manage, $public_link)->click($public_link)->waitForAjax();
    $browser->fill('#pc_searchform #find', $id)->click('#pc_searchform input[type=submit]')->waitForAjax();
    $page->assertSeeIn('#CentralSpace', 'Public ' . $id)
        ->assertDontSeeIn('#CentralSpace', 'Shared ' . $id)
        ->assertDontSeeIn('#CentralSpace', 'Private ' . $id);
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
    chooseManagedCollectionAction($browser, generateURL($this->browserUrl('/pages/collection_manage.php'), ['find' => $name]), $collection, 'edit_previews');
    $browser->select('#tweak', 'rotateclock')->waitForAjax();
    expect(array_slice(getimagesize($preview), 0, 2))->toBe(array_reverse($dimensions));
    $browser->select('#tweak', 'gammaplus')->waitForAjax();
    expect($brightness())->toBeGreaterThan($initial);
    $browser->select('#tweak', 'restore')->waitForAjax();
    expect(array_slice(getimagesize($preview), 0, 2))->toBe($dimensions)
        ->and($brightness())->toEqualWithDelta($initial, 2)
        ->and(hash_file('sha256', $original))->toBe($hash);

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
