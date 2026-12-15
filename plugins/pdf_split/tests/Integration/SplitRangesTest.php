<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

it('splits multiple page ranges into readable PDFs for the requested destination', function (string $method): void {
    $text_reader = (new ExecutableFinder())->find('pdftotext');
    if (!$text_reader || !(new ExecutableFinder())->find('pdfinfo') || !get_utility_path('ghostscript')) {
        $this->markTestSkipped('The PDF split regression requires Ghostscript and Poppler utilities.');
    }
    $fixtures = new IntegrationFixtures(['storagedir']);
    // Use a disposable filestore accessible to system-packaged PDF utilities.
    $root = sys_get_temp_dir() . '/rs-split-' . generateRandomTestID(12);
    expect(mkdir($root, 0700))->toBeTrue();
    $GLOBALS['storagedir'] = $root;
    try {
        $fixtures->plugin('pdf_split');
        $admin = $fixtures->user('pdfeditor' . generateRandomTestID(12), 3);
        $ref = $fixtures->resource(1, 0, $admin, file_extension: 'pdf');
        $source = get_resource_path($ref, true, '', true, 'pdf');
        $pdf = new TCPDF();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        foreach (['First', 'Second', 'Third'] as $label) {
            $pdf->AddPage();
            $pdf->Write(10, $label);
        }
        $pdf->Output($source, 'F');
        $hash = hash_file('sha256', $source);
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'session_autologout' => false, 'alternative_file_previews' => false, 'storagedir' => $root]);
        $headers = $server->signInFixtureUser($admin);
        $path = '/plugins/pdf_split/pages/pdf_split.php?ref=' . $ref;
        $id = generateRandomTestID(12);
        $group = $fixtures->group('PDF readers ' . $id, 's,g,f*');
        $reader = $fixtures->user('pdfreader' . $id, $group);
        $session = generateSecureKey(32);
        ps_query('UPDATE user SET approved = 1, session = ?, last_active = NOW() WHERE ref = ?', [
            's', $session, 'i', $reader,
        ]);
        $denied = $server->request($path, [
            'method' => $method,
            'ranges' => '1:1',
            $GLOBALS['CSRF_token_identifier'] => generateCSRFToken($session, 'pdf_split'),
        ], $server->sessionHeaders($session));
        expect($denied['status'])->toBe(403)
            ->and(get_alternative_files($ref))->toBeEmpty();
        $page = $server->request($path, headers: $headers);
        $form = LocalTestServer::hiddenFields($page['body'], '//form[input[@name="ranges"]]');
        expect($form['ranges'])->toBe('1:3');
        $saved = $server->request($path, array_replace($form, ['method' => $method, 'ranges' => '2:3,1:1']), $headers);
        $children = ps_array('SELECT ref AS value FROM resource WHERE created_by = ? AND ref > 0 AND ref <> ? ORDER BY ref', [
            'i', $admin, 'i', $ref,
        ]);
        foreach ($children as $child) {
            $fixtures->trackResource($child);
        }
        expect($saved['status'])->toBe(302)->and(hash_file('sha256', $source))->toBe($hash);
        $alts = get_alternative_files($ref);
        if ($method === 'resource') {
            expect($children)->toHaveCount(2)->and($alts)->toBeEmpty();
            $paths = array_map(static fn ($child) => get_resource_path($child, true, '', false, 'pdf'), $children);
        } else {
            expect($children)->toBeEmpty()->and($alts)->toHaveCount(2);
            $alts = array_column($alts, null, 'ref');
            ksort($alts, SORT_NUMERIC);
            $paths = array_map(static fn ($alt) => get_resource_path($ref, true, '', false, 'pdf', alternative: $alt['ref']), $alts);
        }
        $texts = array_values(array_map(static fn ($path) => (new Process([$text_reader, $path, '-']))->mustRun()->getOutput(), $paths));
        expect($texts[0])->toContain('Second', 'Third')->not->toContain('First')
            ->and($texts[1])->toContain('First')->not->toContain('Second', 'Third');
    } finally {
        rcRmdir($root);
        $fixtures->cleanUp();
    }
})->with(['separate resources' => ['resource'], 'alternative files' => ['alternativefile']]);
