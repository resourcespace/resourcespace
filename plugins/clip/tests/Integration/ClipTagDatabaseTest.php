<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

it('uses only configured CLIP databases even on cache hits and refuses redirects', function (): void {
    $python = (new ExecutableFinder())->find('python3');
    if ($python === null) {
        $this->markTestSkipped('The optional CLIP service requires Python 3.');
    }
    require dirname(__DIR__, 2) . '/config/config.php';
    $process = new Process([$python, '-B', '-', $clip_keyword_url, $clip_title_url], dirname(__DIR__, 2) . '/scripts', [
        'CLIP_KEYWORD_URL' => false,
        'CLIP_TITLE_URL' => false,
    ]);
    $process->setInput(<<<'PY'
        import os
        import sys
        import tempfile
        from types import SimpleNamespace
        from unittest import TestCase
        from unittest.mock import Mock, patch

        get = Mock()
        sys.modules["requests"] = SimpleNamespace(get=get, HTTPError=RuntimeError)
        from clip_tag_database import tag_database_path, UnapprovedTagDatabase

        check = TestCase()
        keyword, title = sys.argv[1:]
        with tempfile.TemporaryDirectory() as directory, patch.object(tempfile, "gettempdir", return_value=directory):
            get.return_value = SimpleNamespace(status_code=200, text="fixture")
            path = tag_database_path(keyword)
            check.assertEqual(path.read_text(), "fixture")
            check.assertEqual(tag_database_path(keyword), path)
            get.assert_called_once_with(keyword, allow_redirects=False, timeout=(5, 60))

            custom = "https://example.invalid/custom.tagdb"
            os.environ["CLIP_KEYWORD_URL"] = custom
            for url in (keyword, custom + "?other", ""):
                with check.assertRaises(UnapprovedTagDatabase):
                    tag_database_path(url)
            check.assertEqual(get.call_count, 1)
            check.assertNotEqual(tag_database_path(custom), path)

            get.return_value.status_code = 302
            with check.assertRaises(RuntimeError):
                tag_database_path(title)
            get.return_value.status_code = 200
            check.assertEqual(tag_database_path(title).read_text(), "fixture")
            check.assertEqual(get.call_count, 4)
        PY);
    $process->run();
    expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
});

it('applies only valid CLIP title and keyword suggestions', function (): void {
    require_once dirname(__DIR__, 2) . '/include/clip_functions.php';
    $fixtures = new IntegrationFixtures([
        'clip_service_url', 'clip_keyword_field', 'clip_title_field', 'clip_title_url',
        'clip_keyword_url', 'clip_keyword_count',
    ]);
    try {
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $directory = get_temp_dir(false, 'clip-title-' . generateRandomTestID(12));
        $fixtures->onCleanup(static fn () => rcRmdir($directory));
        $GLOBALS['clip_service_url'] = $server->url . substr($directory, strlen(RESOURCESPACE_BASE_PATH));
        $GLOBALS['clip_keyword_field'] = 0;
        $GLOBALS['clip_title_url'] = 'https://example.invalid/titles.tagdb';
        $field = $GLOBALS['clip_title_field'] = $fixtures->field('Test title ' . generateRandomTestID(8));
        $ref = $fixtures->resource(1, 0);
        update_field($ref, $field, 'Original title');
        expect(clip_tag($ref))->toBeFalse()->and(get_data_by_field($ref, $field))->toBe('Original title');
        $normal_url = $GLOBALS['clip_service_url'];
        foreach ([403, 502, 200] as $status) {
            $GLOBALS['clip_service_url'] = $server->url
                . '/plugins/clip/tests/Fixtures/tag.php?status=' . $status . '&path=';
            expect(clip_tag($ref))->toBeFalse()
                ->and(get_data_by_field($ref, $field))->toBe('Original title');
        }
        $GLOBALS['clip_service_url'] = $normal_url;
        file_put_contents($directory . '/tag', '[]');
        expect(clip_tag($ref))->toBeFalse()->and(get_data_by_field($ref, $field))->toBe('Original title');
        file_put_contents($directory . '/tag', '[{"tag":"New%20title"}]');
        expect(clip_tag($ref))->toBeTrue()->and(get_data_by_field($ref, $field))->toBe('New title');

        $GLOBALS['clip_title_field'] = 0;
        $GLOBALS['clip_keyword_count'] = 2;
        $GLOBALS['clip_keyword_url'] = 'https://example.invalid/keywords.tagdb';
        $keywords = $fixtures->field('Keywords ' . generateRandomTestID(8), 0, FIELD_TYPE_CHECK_BOX_LIST);
        $GLOBALS['clip_keyword_field'] = $keywords;
        file_put_contents($directory . '/tag', '[{"tag":"first"},{}]');
        expect(clip_tag($ref))->toBeFalse()->and(get_nodes($keywords))->toBeEmpty();
        file_put_contents($directory . '/tag', '[{"tag":"first"},{"tag":"second"}]');
        expect(clip_tag($ref))->toBeTrue()->and(get_resource_nodes($ref, $keywords))->toHaveCount(2);
    } finally {
        $fixtures->cleanUp();
    }
});
