<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;
use Symfony\Component\Process\ExecutableFinder;

it('adds and removes page ranges before splitting a PDF into the selected alternatives', function (): void {
    if (!(new ExecutableFinder())->find('pdfinfo') || !get_utility_path('ghostscript')) {
        $this->markTestSkipped('PDF splitting requires Poppler and Ghostscript.');
    }
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    $fixtures = new IntegrationFixtures(['lang']);
    try {
        $fixtures->plugin('pdf_split');
        register_plugin_language('pdf_split');
        $store = $fixtures->temporaryFilestore();
        $previous = getTestConfiguration();
        $fixtures->onCleanup(static fn () => setTestConfiguration($previous, false));
        setTestConfiguration('$storagedir = ' . var_export($store, true) . '; $alternative_file_previews = false;');
        $ref = $fixtures->resource(1, 0, file_extension: 'pdf');
        $pdf = new TCPDF();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        foreach (['One', 'Two', 'Three'] as $title) {
            $pdf->AddPage();
            $pdf->Write(10, $title);
        }
        $original = get_resource_path($ref, true, '', true, 'pdf');
        expect(file_put_contents($original, $pdf->Output('fixture.pdf', 'S')))->toBeGreaterThan(0);
        expect(put_resource_data($ref, ['no_file' => 0]))->toBeTrue();
        $hash = hash_file('sha256', $original);

        $login = visit($this->browserUrl('/login.php'));
        $page = $this->loginAsAdmin($login);
        $browser = new BrowserPage($page);
        $url = generateURL($this->browserUrl('/plugins/pdf_split/pages/pdf_split.php'), ['ref' => $ref]);
        $browser->openAndWaitFor($url, '#range0_from');
        $link = 'a[onclick^="AddRange"]';
        $page->assertValue('#ranges', '1:3')->click($link)->assertValue('#ranges', '1:3,1:3')
            ->click($link)->assertValue('#ranges', '1:3,1:3,1:3');
        $first_end = $page->page()->locator('#range0_to');
        $first_end->fill('1');
        $first_end->press('Tab');
        $last_start = $page->page()->locator('#range2_from');
        $last_start->fill('2');
        $last_start->press('Tab');
        $page->click('a[onclick^="RemoveRange(1)"]')->assertValue('#ranges', '1:1,2:3')
            ->assertValue('#range1_from', '2')->assertNotPresent('#range2_from');
        $page->click('form:has(#ranges) input[type="submit"]')->assertPathIs('/pages/view.php');
        $alternatives = get_alternative_files($ref);
        expect(array_column($alternatives, 'name'))->toEqualCanonicalizing([
            $GLOBALS['lang']['pages'] . ' 1 - 1', $GLOBALS['lang']['pages'] . ' 2 - 3',
        ])->and(hash_file('sha256', $original))->toBe($hash);
    } finally {
        $fixtures->cleanUp();
    }
});
