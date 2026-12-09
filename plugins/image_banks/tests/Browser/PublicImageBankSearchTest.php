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
    $page->assertVisible('.image-bank-attribution a[href*="/@example?utm_source=resourcespace"]')
        ->assertVisible('.image-bank-attribution a[href*="unsplash.com/?utm_source=resourcespace"]')
        ->assertNotPresent('.ImageBanksResourcePanel .icon-copy')
        ->assertNotPresent('.ImageBanksResourcePanel .icon-download');
    $page->assertScript("!document.documentElement.innerHTML.includes('browser-test-key')");
    expect($page->script("getComputedStyle(document.querySelector('.image-bank-attribution')).whiteSpace"))
        ->toBe('normal');
})->with(['desktop light' => 1280, 'mobile dark' => 390]);

it('offers Openverse imports from Wikimedia Commons and two page sizes', function () use (&$fixtures): void {
    $term = 'Commons photo ' . generateRandomTestID(12);
    $file = 'https://upload.wikimedia.org/wikipedia/commons/a/ab/Example.jpg';
    $cache_dir = get_temp_dir(false, 'ImageBanks-Openverse');
    $query = ['q' => $term, 'page_size' => 10, 'page' => 1, 'source' => 'wikimedia'];
    $endpoint = 'https://api.openverse.org/v1/images/';
    $cache = $cache_dir . '/' . hash('sha256', serialize([$endpoint, $query]));
    file_put_contents($cache, json_encode(['result_count' => 1, 'page_count' => 1, 'results' => [[
        'id' => 'f4e3679a-2e35-4f67-b651-2a769099ef65', 'title' => $term, 'url' => $file,
        'creator' => 'Example photographer', 'license' => 'by', 'license_version' => '4.0',
        'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
    ]]], JSON_THROW_ON_ERROR));
    $fixtures->onCleanup(static fn () => unlink($cache));

    $page = $this->loginAsAdmin(visit($this->browserUrl('/login.php')));
    $browser = new BrowserPage($page);
    $path = '/plugins/image_banks/pages/search.php?' . http_build_query([
        'search' => $term, 'image_bank_provider_id' => 5, 'per_page' => 10, 'openverse_source' => 'wikimedia',
    ]);
    $browser->openAndWaitFor($this->browserUrl($path), '.image-bank-import');
    $page->assertVisible('.image-bank-import[href="' . $file . '"]');
    $thumbnail = '/thumb/a/ab/Example.jpg/330px-Example.jpg';
    $page->assertPresent('img[data-preview-src$="' . $thumbnail . '"], img[src$="' . $thumbnail . '"]');
    $page->assertScript("document.querySelector('.image-bank-import').textContent.trim() === 'Import'");
    $page->assertScript("document.querySelector('select[name=per_page]').options.length === 2");
    $page->assertScript("document.querySelector('select[name=per_page]').value.includes('per_page=10')");
    $page->assertScript("document.querySelector('select[name=openverse_source]').value.includes('source=wikimedia')");
});
