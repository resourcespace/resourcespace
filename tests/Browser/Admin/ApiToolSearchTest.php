<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

test('toggling an optional API search parameter changes the submitted query and returned resources', function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures();
    $original = getTestConfiguration();
    try {
        setTestConfiguration('$enable_remote_apis = true;');
        $photo = $fixtures->resource(1, 0);
        $document = $fixtures->resource(2, 0);
        $page = $this->loginAsAdmin();
        $browser = new BrowserPage($page);
        $form = '#api-form';
        $toggle = "{$form} input[name=send_restypes]";
        $input = "{$form} input[name=restypes]";
        $browser->openAndWaitFor($this->browserUrl('/pages/api_test.php?api_function=do_search'), $toggle);
        $page->assertDisabled($input)->fill("{$form} input[name=search]", "!list{$photo}:{$document}")
            ->check($toggle)->assertEnabled($input)->fill($input, '2');
        foreach ([true, false] as $restrict_type) {
            if (!$restrict_type) {
                $page->uncheck($toggle)->assertDisabled($input);
            }
            $browser->startAjaxTracking()->click("{$form} input[type=submit]")->waitForAjax();
            $page->assertVisible('pre.codeoutput');
            $output = $page->page()->locator('pre.codeoutput')->textContent();
            [$query, $response] = explode("Response:\n", $output, 2);
            $refs = array_column(json_decode(trim($response), true, flags: JSON_THROW_ON_ERROR), 'ref');
            if ($restrict_type) {
                expect($query)->toContain('&restypes=2')->and($refs)->toBe([$document]);
            } else {
                expect($query)->not->toContain('restypes=');
                expect($refs)->toEqualCanonicalizing([$photo, $document]);
            }
        }
    } finally {
        setTestConfiguration($original, false);
        $fixtures->cleanUp();
    }
});
