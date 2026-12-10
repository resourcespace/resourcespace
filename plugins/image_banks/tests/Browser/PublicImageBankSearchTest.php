<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    $fixtures->plugin('image_banks');
    set_plugin_config('image_banks', [
        'image_banks_selected_providers' => ['Unsplash', 'Openverse'],
        'unsplash_access_key' => rsEncrypt('browser-test-key', 'unsplash_access_key'),
    ]);
    $previous = getTestConfiguration();
    $fixtures->onCleanup(static fn () => setTestConfiguration($previous, false));
    setTestConfiguration('$user_pref_appearance = "device";');
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('renders external image credits without exposing the Unsplash application key', function (int $width) use (
    &$fixtures
): void {
    $term = 'Photo ' . generateRandomTestID(12);
    $cache_dir = get_temp_dir(false, 'ImageBanks-Unsplash');
    $query = ['query' => $term, 'per_page' => 24, 'page' => 1, 'content_filter' => 'high'];
    $cache = $cache_dir . '/' . hash('sha256', serialize(['browser-test-key', $query]));
    file_put_contents($cache, json_encode(['total' => 1, 'total_pages' => 1, 'results' => [[
        'id' => 'test-image', 'description' => $term, 'width' => 800, 'height' => 600,
        'urls' => ['small' => 'https://images.unsplash.com/test-image?ixid=test'],
        'links' => ['html' => 'https://unsplash.com/photos/test-image'],
        'user' => ['name' => 'Example photographer', 'links' => ['html' => 'https://unsplash.com/@example']],
    ]]], JSON_THROW_ON_ERROR));
    $fixtures->onCleanup(static fn () => unlink($cache));
    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($width < 600 ? $login->inDarkMode() : $login);
    $page->page()->setViewportSize($width, 900);
    $browser = new BrowserPage($page);
    $path = '/plugins/image_banks/pages/search.php?' . http_build_query([
        'search' => $term, 'image_bank_provider_id' => 4, 'per_page' => 24,
    ]);
    $browser->openAndWaitFor($this->browserUrl($path), '.image-bank-attribution');
    $page->assertVisible('.resource-card.ImageBanksResourcePanel .resource-card-title');
    $page->assertVisible('.image-bank-attribution a[href*="/@example?utm_source=resourcespace"]')
        ->assertVisible('.image-bank-attribution a[href*="unsplash.com/?utm_source=resourcespace"]')
        ->assertNotPresent('.ImageBanksResourcePanel .icon-copy')
        ->assertNotPresent('.ImageBanksResourcePanel .icon-download');
    $page->assertScript("!document.documentElement.innerHTML.includes('browser-test-key')");
    expect($page->script("getComputedStyle(document.querySelector('.image-bank-attribution')).whiteSpace"))
        ->toBe('normal');
    $page->assertScript(<<<'JS'
        (async () => {
            const grid = document.querySelector('.image-bank-results');
            const preview = grid.querySelector('.resource-card-image');
            const original = preview.querySelector('img');
            const image = original.cloneNode();
            const portrait = document.createElement('canvas');
            portrait.width = 60;
            portrait.height = 240;
            image.hidden = false;
            image.removeAttribute('src');
            image.removeAttribute('data-preview-failed');
            image.dataset.previewSrc = 'data:image/png;base64,invalid';
            image.dataset.previewFallback = portrait.toDataURL();
            const loaded = new Promise(resolve => image.addEventListener('load', resolve, {once: true}));
            original.replaceWith(image);
            await loaded;

            const bounds = preview.getBoundingClientRect();
            const fits = image.naturalHeight === 240 && grid.scrollWidth <= grid.clientWidth
                && Math.abs(bounds.width - bounds.height) < 1 && getComputedStyle(image).objectFit === 'contain';
            const failed = new Promise(resolve => image.addEventListener('error', resolve, {once: true}));
            image.src = 'data:image/png;base64,invalid';
            await failed;
            return fits && image.hidden
                && getComputedStyle(preview.querySelector('.image-bank-preview-placeholder')).display !== 'none';
        })()
        JS);
    $page->assertScript(<<<'JS'
        (() => {
            const count = document.querySelector('.image-bank-toolbar #SearchResultFound');
            const label = document.querySelector('label[for="image-bank-provider"]');
            const bank = document.querySelector('#image-bank-provider');
            const pageSize = document.querySelector('.image-bank-toolbar select[name="per_page"]');
            const bounds = element => element.getBoundingClientRect();
            const centre = rect => (rect.top + rect.bottom) / 2;
            const countText = document.createRange();
            countText.selectNodeContents(count);
            const offset = Math.abs(centre(countText.getBoundingClientRect()) - centre(bounds(label)));
            const pageSizeOnNextRow = bounds(pageSize).top >= bounds(label).bottom;
            return offset < 1 && Math.abs(centre(bounds(label)) - centre(bounds(bank))) < 1
                && (pageSizeOnNextRow || Math.abs(centre(bounds(label)) - centre(bounds(pageSize))) < 1);
        })()
        JS);
})->with(['desktop light' => 1280, 'mobile dark' => 390]);

it('offers Openverse imports and lets users switch sources and image banks', function (int $width) use (&$fixtures): void {
    $term = 'commons' . generateRandomTestID(12);
    $file = 'https://upload.wikimedia.org/wikipedia/commons/a/ab/Example.jpg';
    $second_file = 'https://upload.wikimedia.org/wikipedia/commons/a/ab/Second.svg';
    $import = '.image-bank-import[href="' . $file . '"]';
    $second_import = '.image-bank-import[href="' . $second_file . '"]';
    $cache_dir = get_temp_dir(false, 'ImageBanks-Openverse');
    $endpoint = 'https://api.openverse.org/v1/images/';
    $write_cache = static function (string $url, array $query, array $data) use ($cache_dir, &$fixtures): void {
        $cache = $cache_dir . '/' . hash('sha256', serialize([$url, $query]));
        $previous = is_file($cache) ? file_get_contents($cache) : null;
        file_put_contents($cache, json_encode($data, JSON_THROW_ON_ERROR));
        $fixtures->onCleanup(static fn () => $previous === null ? unlink($cache) : file_put_contents($cache, $previous));
    };
    $write_cache($endpoint . 'stats/', [], [['source_name' => 'flickr', 'display_name' => 'Flickr']]);
    $query = ['q' => $term, 'page_size' => 10, 'page' => 1, 'license_type' => 'commercial'];
    $commons = ['result_count' => 2, 'page_count' => 1, 'results' => [[
        'id' => 'f4e3679a-2e35-4f67-b651-2a769099ef65', 'title' => $term, 'url' => $file,
        'creator' => 'Example photographer', 'license' => 'by', 'license_version' => '4.0',
        'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
    ]]];
    $commons['results'][] = array_replace($commons['results'][0], [
        'id' => 'f4e3679a-2e35-4f67-b651-2a769099ef67', 'title' => 'Second Commons image', 'url' => $second_file,
    ]);
    $flickr = ['result_count' => 1, 'page_count' => 1, 'results' => [[
        'id' => 'e4e3679a-2e35-4f67-b651-2a769099ef66', 'title' => 'Flickr example',
        'url' => 'https://live.staticflickr.com/example.jpg', 'creator' => 'Example photographer',
    ]]];
    $write_cache($endpoint, $query + ['source' => 'wikimedia'], $commons);
    $write_cache($endpoint, $query + ['excluded_source' => 'wikimedia'], $flickr);
    $write_cache($endpoint, $query + ['source' => 'flickr'], $flickr);
    $write_cache($endpoint, array_replace($query, ['page_size' => 20]) + ['source' => 'wikimedia'], $commons);
    $write_cache($endpoint, array_replace($query, ['page_size' => 20]) + ['excluded_source' => 'wikimedia'], $flickr);
    $header_term = 'second' . $term;
    foreach ([10, 20] as $size) {
        $header_query = array_replace($query, ['q' => $header_term, 'page_size' => $size]);
        $write_cache($endpoint, $header_query + ['source' => 'wikimedia'], $commons);
        $write_cache($endpoint, $header_query + ['excluded_source' => 'wikimedia'], $flickr);
    }
    $nc_query = array_diff_key($query, ['license_type' => true]) + ['license' => 'by-nc', 'source' => 'flickr'];
    $nc = $flickr;
    $nc['results'][0]['title'] = 'Non-commercial Flickr example';
    $write_cache($endpoint, $nc_query, $nc);
    $unsplash_query = ['query' => $term, 'per_page' => 10, 'page' => 1, 'content_filter' => 'high'];
    $unsplash_cache = get_temp_dir(false, 'ImageBanks-Unsplash') . '/'
        . hash('sha256', serialize(['browser-test-key', $unsplash_query]));
    file_put_contents($unsplash_cache, json_encode(['total' => 1, 'total_pages' => 1, 'results' => [[
        'id' => 'test-image', 'description' => 'Unsplash example', 'width' => 800, 'height' => 600,
        'urls' => ['small' => 'https://images.unsplash.com/test-image?ixid=test'],
        'links' => ['html' => 'https://unsplash.com/photos/test-image'],
        'user' => ['name' => 'Example photographer', 'links' => ['html' => 'https://unsplash.com/@example']],
    ]]], JSON_THROW_ON_ERROR));
    $fixtures->onCleanup(static fn () => unlink($unsplash_cache));

    $login = visit($this->browserUrl('/login.php'));
    $page = $this->loginAsAdmin($width < 600 ? $login->inDarkMode() : $login);
    $page->page()->setViewportSize($width, 900);
    $browser = new BrowserPage($page);
    $path = '/plugins/image_banks/pages/search.php?' . http_build_query([
        'search' => $term, 'image_bank_provider_id' => 5, 'per_page' => 10,
    ]);
    $browser->openAndWaitFor($this->browserUrl($path), $import);
    $page->assertVisible($import);
    $thumbnail = 'https://thumb.wikimedia.org/wikipedia/commons/thumb/a/ab/Example.jpg/330px-Example.jpg';
    $page->assertScript("Array.from(document.querySelectorAll('.resource-card-image noscript'))"
        . ".some(preview => preview.textContent.includes('{$thumbnail}'))");
    $svg_thumbnail = '/330px-Second.svg.png';
    $page->assertScript("Array.from(document.querySelectorAll('.resource-card-image noscript'))"
        . ".some(preview => preview.textContent.includes('{$svg_thumbnail}'))");
    $page->assertVisible('a[href*="download.php"][href*="Second.svg"]')->assertVisible($second_import);
    $page->assertScript("document.querySelector('.image-bank-import').textContent.trim() === 'Import'");
    $page->assertScript("document.querySelector('select[name=per_page]').options.length === 2");
    $page->assertScript("document.querySelector('select[name=per_page]').value.includes('per_page=10')");
    $page->assertScript("document.querySelector('.resource-card').querySelector('.image-bank-import') !== null");
    $page->assertScript("document.querySelector('[name=openverse_licence]').selectedOptions[0].text === 'Commercial use allowed'");
    $page->select('select[name=openverse_source]', 'Flickr');
    $page->page()->locator('.resource-card-title:has-text("Flickr example")')->waitFor(['state' => 'visible']);
    $page->assertNotPresent('.image-bank-import');
    $page->select('select[name=openverse_licence]', 'CC BY-NC');
    $page->page()->locator('.resource-card-title:has-text("Non-commercial Flickr example")')->waitFor(['state' => 'visible']);
    $browser->openAndWaitFor($page->script('location.href'), '.resource-card-title:has-text("Non-commercial Flickr example")');
    $page->select('#image-bank-provider', 'Unsplash');
    $page->page()->locator('.resource-card-title:has-text("Unsplash example")')->waitFor(['state' => 'visible']);
    $page->assertNotPresent('select[name=openverse_source]')->assertNotPresent('#image-bank-import-all');
    $page->assertScript("document.getElementById('SearchImageBanks').value === '4'");
    $page->assertScript("document.querySelector('select[name=per_page]').value.includes('per_page=10')");
    $page->select('#image-bank-provider', 'Openverse');
    $page->page()->locator($import)->waitFor(['state' => 'visible']);
    $page->assertScript("document.querySelector('#image-bank-provider').selectedOptions[0].text === 'Openverse'");
    $page->assertScript("document.getElementById('SearchImageBanks').value === '5'");

    $page->fill('#ssearchbox', $header_term);
    $page->script("document.querySelector('#simple_search_form').requestSubmit()");
    $page->page()->locator('#image-bank-provider option[value*="search=' . $header_term . '"]')->first()
        ->waitFor(['state' => 'attached']);
    $page->assertScript(<<<'JS'
        location.pathname.endsWith('/plugins/image_banks/pages/search.php')
            && new URLSearchParams(location.search).get('image_bank_provider_id') === '5'
        JS);
    $browser->openAndWaitFor($page->script('location.href'), $import);

    $page->script(<<<'JS'
        (() => {
            window.imageBankImportRequests = 0;
            const resourceSpaceApi = window.api;
            window.api = function(name, params, callback, extra, options) {
                if (name === 'get_processing_message') {
                    callback(['Resource 42: Creating previews']);
                    options.onEnd();
                    return;
                }
                return resourceSpaceApi(name, params, callback, extra, options);
            };
            jQuery.ajaxTransport('+json', function(settings) {
                if (!settings.url.endsWith('/plugins/image_banks/pages/ajax.php')) {
                    return;
                }
                return {
                    send(_headers, complete) {
                        window.imageBankImportRequests++;
                        window.imageBankDialogAtDispatch = jQuery('#image-bank-import-progress').is(':visible');
                        window.finishImageBankImport = complete;
                    },
                    abort() {}
                };
            });
        })()
        JS);
    $page->click($import)->assertVisible('#image-bank-import-progress');
    $dialog = '.ui-dialog:has(#image-bank-import-progress)';
    $page->assertSeeIn($dialog, 'Importing resource')->assertSeeIn($dialog, 'Please wait');
    $page->page()->locator('#image-bank-processing-status:has-text("Resource 42: Creating previews")')
        ->waitFor(['state' => 'visible']);
    $page->assertScript("!jQuery('#ProcessingBox').is(':visible')");
    $page->page()->locator($dialog)->press('Escape');
    $page->assertVisible('#image-bank-import-progress')->assertScript(<<<'JS'
        (() => {
            const bankPicker = document.querySelector('#image-bank-provider').getBoundingClientRect();
            const backgroundClick = document.elementFromPoint(bankPicker.left + 2, bankPicker.top + 2);
            document.querySelector('.image-bank-import').click();
            return window.imageBankDialogAtDispatch && window.imageBankImportRequests === 1
                && backgroundClick.classList.contains('ui-widget-overlay')
                && document.activeElement.closest('[aria-modal="true"]') !== null;
        })()
        JS);

    $page->script("window.finishImageBankImport(502, 'Bad Gateway', {text: 'Bad Gateway'})");
    $page->assertNotPresent('#image-bank-import-progress')->assertSeeIn('#modal_dialog', 'there has been an error');
    $page->page()->locator('.ui-dialog:has(#modal_dialog) .ui-dialog-buttonpane button')->click();
    $resource = $fixtures->resource(1, 0);
    $page->click('#image-bank-import-all')->assertSeeIn($dialog, 'Importing image 1 of 2');
    $page->script("window.finishImageBankImport(200, 'OK', {json: {data: {new_resource_ref: {$resource}}}})");
    $page->assertSeeIn($dialog, 'Importing image 2 of 2');
    $page->script("window.finishImageBankImport(502, 'Bad Gateway', {text: 'Bad Gateway'})");
    $page->assertSeeIn('#modal_dialog', 'Imported: 1. Failed: 1.')->assertNotPresent($import);
    $page->assertScript('window.imageBankImportRequests === 3');
    $page->page()->locator('.ui-dialog:has(#modal_dialog) .ui-dialog-buttonpane button')->click();
    $page->click($second_import)->assertVisible('#image-bank-import-progress');
    $page->script("window.finishImageBankImport(200, 'OK', {json: {data: {new_resource_ref: {$resource}}}})");
    $page->page()->locator('#CentralSpace .RecordHeader')->waitFor(['state' => 'visible']);
    $page->assertNotPresent('#image-bank-import-progress');
})->with(['desktop light' => 1280, 'mobile dark' => 390]);
