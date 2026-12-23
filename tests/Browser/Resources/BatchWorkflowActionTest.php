<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

$fixtures = null;

beforeEach(function () use (&$fixtures): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
});

afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

test('a GET request cannot perform a batch workflow action', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $resource = $fixtures->resource(1, -1);
    $page = $this->loginAsAdmin();
    $url = generateURL($this->browserUrl('/pages/rse_workflow/batch_action.php'), [
        'ajax' => 'true',
        'process_action' => 'true',
        'action' => 3,
        'search' => '!list' . $resource,
        'archive' => -1,
    ]);
    $response_status = $page->script(
        '(async () => (await fetch(' . encode_js_value($url) . ')).status)()'
    );

    expect($response_status)->toBe(405);
    expect((int) get_resource_data($resource, false)['archive'])->toBe(-1);
});

test('batch workflow actions require a valid CSRF token on POST', function () use (&$fixtures): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $resource = $fixtures->resource(1, -1);
    $page = $this->loginAsAdmin();
    $url = generateURL($this->browserUrl('/pages/rse_workflow/batch_action.php'), [
        'action' => 3,
        'search' => '!list' . $resource,
        'archive' => -1,
    ]);
    (new BrowserPage($page))->openAndWaitFor($url, 'button[data-csrf-token]');
    $page->assertSee('Affected resources: 1');
    $statuses = $page->script(<<<'JS'
        (async () => {
            const button = document.querySelector('button[data-csrf-token]');
            const url = new URL(location.href);
            url.searchParams.set('ajax', 'true');
            url.searchParams.set('process_action', 'true');
            const missing = await fetch(url, {method: 'POST'});
            const invalid = new URLSearchParams({[button.dataset.csrfTokenIdentifier]: 'invalid'});
            const rejected = await fetch(url, {method: 'POST', body: invalid});
            return [missing.status, rejected.status];
        })()
        JS);

    expect($statuses)->toBe([400, 400]);
    expect((int) get_resource_data($resource, false)['archive'])->toBe(-1);

    $accepted_status = $page->script(<<<'JS'
        (async () => {
            const button = document.querySelector('button[data-csrf-token]');
            const url = new URL(location.href);
            url.searchParams.set('ajax', 'true');
            url.searchParams.set('process_action', 'true');
            const body = new URLSearchParams({[button.dataset.csrfTokenIdentifier]: button.dataset.csrfToken});
            return (await fetch(url, {method: 'POST', body})).status;
        })()
        JS);

    expect($accepted_status)->toBe(200);
    expect((int) get_resource_data($resource, false)['archive'])->toBe(-2);
});
