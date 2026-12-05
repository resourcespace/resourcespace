<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

it('narrows the original search when the refine results form is submitted', function (): void {
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('refineresults');
        $id = generateRandomTestID(12);
        $base = 'original' . $id;
        $extra = 'narrow' . $id;
        $admin = $fixtures->user('refiner' . $id, 3);
        $refs = [];
        foreach ([$base . ' ' . $extra, $base, $extra] as $title) {
            $ref = $fixtures->resource(1, 0);
            $errors = [];
            expect(update_field($ref, $GLOBALS['view_title_field'], $title, $errors))->toBeTrue();
            $refs[] = $ref;
        }
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'session_autologout' => false]);
        $headers = $server->signInFixtureUser($admin);
        $page = $server->request('/pages/search.php?display=thumbs&search=' . $base, headers: $headers);
        expect($page['status'])->toBe(200)
            ->and($page['body'])->toContain('id="ResourceShell' . $refs[0] . '"', 'id="ResourceShell' . $refs[1] . '"')
            ->not->toContain('id="ResourceShell' . $refs[2] . '"');
        $form = '//div[@id="RefineResults"]/form';
        $fields = LocalTestServer::hiddenFields($page['body'], $form);
        $document = new DOMDocument();
        $document->loadHTML($page['body'], LIBXML_NOERROR | LIBXML_NOWARNING);
        $action = (new DOMXPath($document))->evaluate('string(' . $form . '/@action)');
        expect($action)->toStartWith('search.php?');
        $refined = $server->request('/pages/' . $action, ['refine_keywords' => $extra] + $fields, $headers);
        expect($refined['status'])->toBe(200)
            ->and($refined['body'])->toContain('id="ResourceShell' . $refs[0] . '"')
            ->not->toContain('id="ResourceShell' . $refs[1] . '"')
            ->not->toContain('id="ResourceShell' . $refs[2] . '"');
    } finally {
        $fixtures->cleanUp();
    }
});
