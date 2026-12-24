<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;

require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';

$fixtures = null;
beforeEach(function () use (&$fixtures): void {
    $fixtures = new IntegrationFixtures([
        'valid_upload_paths', 'enable_thumbnail_creation_on_upload', 'replace_resource_preserve_option',
        'notify_on_resource_change_days', 'alternative_file_previews', 'offline_job_queue', 'upload_then_process',
        'minimal_preview_creation_exclude_extensions', 'unoconv_path',
        'file_checksums', 'file_checksums_offline', 'file_checksums_50k', 'file_upload_block_duplicates',
    ]);
});
afterEach(function () use (&$fixtures): void {
    $fixtures?->cleanUp();
});

it('stores text from an uploaded PDF in the configured extracted text field', function () use (&$fixtures): void {
    expect(get_utility_path('pdftotext'))->not->toBeFalse('PDF text extraction requires pdftotext.');
    $text_field = (int) ($GLOBALS['extracted_text_field'] ?? 0);
    expect($text_field)->toBeGreaterThan(0, 'PDF text extraction requires $extracted_text_field.');

    $GLOBALS['offline_job_queue'] = false;
    $GLOBALS['upload_then_process'] = false;
    $GLOBALS['enable_thumbnail_creation_on_upload'] = false;
    $GLOBALS['minimal_preview_creation_exclude_extensions'] = ['pdf'];
    unset($GLOBALS['unoconv_path']);
    $GLOBALS['valid_upload_paths'][] = RESOURCESPACE_BASE_PATH . '/tests/Fixtures/Files';
    $resource = $fixtures->resource(2, 0);
    expect(upload_file(
        $resource,
        no_exif: true,
        file_path: testFixture('Documents/text_extraction.pdf'),
        deletesource: false
    ))->toBeTrue();

    $extracted_text = get_data_by_field($resource, $text_field);
    expect(preg_replace('/\s+/u', ' ', trim($extracted_text)))
        ->toBe('ResourceSpace PDF text extraction regression fixture. The uploaded document contains searchable text.');
});

it('creates and preserves the correct files for each upload mode', function (
    string $mode,
    bool $source_exists,
    bool $destination_exists,
) use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $source = sys_get_temp_dir() . "/rs_upload_{$id}.txt";
    $destination = get_temp_dir(false) . "/rs_upload_destination_{$id}.txt";
    $content = "Pest upload bytes\n";
    $fixtures->onCleanup(static function () use ($source, $destination): void {
        foreach ([$source, $destination] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    });
    expect(file_put_contents($source, $content))->toBe(strlen($content));

    $result = process_file_upload(new SplFileInfo($source), new SplFileInfo($destination), ['file_move' => $mode]);
    expect($result['success'] ?? false)->toBeTrue()
        ->and(is_file($source))->toBe($source_exists)
        ->and(is_file($destination))->toBe($destination_exists);
    if ($source_exists) {
        expect(file_get_contents($source))->toBe($content);
    }
    if ($destination_exists) {
        expect(file_get_contents($destination))->toBe($content);
    }
})->with([
    'copy' => ['copy', true, true],
    'dry run' => ['dry_run', true, false],
    'rename' => ['rename', false, true],
]);

it('preserves the existing destination when a replacement is rejected', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $source = sys_get_temp_dir() . "/rs_upload_{$id}.txt";
    $destination = get_temp_dir(false) . "/rs_upload_destination_{$id}.txt";
    $fixtures->onCleanup(static function () use ($source, $destination): void {
        foreach ([$source, $destination] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    });
    expect(file_put_contents($source, ''))->toBe(0)
        ->and(file_put_contents($destination, 'Existing bytes'))->toBeInt();

    $result = process_file_upload(new SplFileInfo($source), new SplFileInfo($destination), ['file_move' => 'rename']);
    expect($result)->toBe(['success' => false, 'error' => ProcessFileUploadErrorCondition::EmptySourceFile])
        ->and($source)->toBeFile()
        ->and(file_get_contents($destination))->toBe('Existing bytes');
});

it('keeps the original when a staged version copy is incomplete', function () use (&$fixtures): void {
    $directory = $fixtures->temporaryFilestore();
    $file = $directory . '/current.jpg';
    $source = $directory . '/previous.jpg';
    expect(file_put_contents($file, 'current'))->toBe(7)
        ->and(file_put_contents($source, 'partial'))->toBe(7)
        ->and(store_resource_file($source, $file, expected_size: 100, atomic: true))->toBeFalse()
        ->and(file_get_contents($file))->toBe('current')
        ->and(glob($file . '.*'))->toBeEmpty();
});

it('restores the backed-up file after replacement and logs the reverted version', function () use (&$fixtures): void {
    require_once dirname(__DIR__, 2) . '/include/image_processing.php';
    $GLOBALS['valid_upload_paths'][] = RESOURCESPACE_BASE_PATH . '/tests/Fixtures/Files';
    $GLOBALS['enable_thumbnail_creation_on_upload'] = false;
    $GLOBALS['replace_resource_preserve_option'] = true;
    $GLOBALS['alternative_file_previews'] = false;
    $GLOBALS['notify_on_resource_change_days'] = 0;

    $resource = $fixtures->resource(1, 0);
    $first = testFixture('Images/image_1.jpg');
    $second = testFixture('Images/simple_with_embedded_metadata.jpg');
    $first_hash = hash_file('sha256', $first);
    $second_hash = hash_file('sha256', $second);
    $replacement = get_temp_dir(false) . '/replacement_' . generateRandomTestID(12) . '.jpg';
    $fixtures->onCleanup(static function () use ($replacement): void {
        if (is_file($replacement)) {
            unlink($replacement);
        }
    });
    expect(copy($second, $replacement))->toBeTrue()
        ->and($second_hash)->not->toBe($first_hash)
        ->and(upload_file($resource, true, file_path: $first, deletesource: false))->toBeTrue();

    $path = get_resource_path($resource, true, '', false, 'jpg');
    expect(hash_file('sha256', $path))->toBe($first_hash);
    expect(replace_resource_file($resource, $replacement, true))->toBeTrue();
    expect(hash_file('sha256', $path))->toBe($second_hash);
    $alternatives = get_alternative_files($resource);
    expect($alternatives)->toHaveCount(1)
        ->and(array_column(get_resource_log($resource)['data'], 'type'))->toContain(LOG_CODE_REPLACED);

    expect(revert_resource_file($resource, ['previous_file_alt_ref' => $alternatives[0]['ref']], false))->toBeTrue();
    expect(hash_file('sha256', $path))->toBe($first_hash);
    $revert = ps_query(
        'SELECT previous_file_alt_ref FROM resource_log WHERE resource = ? AND type = ? AND notes = ?',
        ['i', $resource, 's', LOG_CODE_UPLOADED, 's', $GLOBALS['lang']['revert_log_note']]
    );
    expect($revert)->toHaveCount(1);
    $backed_up = get_resource_path($resource, true, '', false, 'jpg', alternative: $revert[0]['previous_file_alt_ref']);
    expect(hash_file('sha256', $backed_up))->toBe($second_hash);
});

it('finds duplicates from uploaded file contents regardless of filename', function () use (&$fixtures): void {
    $id = generateRandomTestID(12);
    $contents = "Upload checksum {$id}";
    $GLOBALS['file_checksums'] = true;
    $GLOBALS['file_checksums_offline'] = false;
    $GLOBALS['file_checksums_50k'] = false;
    $GLOBALS['file_upload_block_duplicates'] = false;
    $GLOBALS['offline_job_queue'] = false;
    $GLOBALS['enable_thumbnail_creation_on_upload'] = true;
    $GLOBALS['upload_then_process'] = false;
    $GLOBALS['valid_upload_paths'][] = get_temp_dir(false);

    $refs = [];
    foreach (['original' => $contents, 'renamed' => $contents, 'different' => $contents . '!'] as $name => $bytes) {
        $path = get_temp_dir(false) . "/{$name}_{$id}.txt";
        $fixtures->onCleanup(static function () use ($path): void {
            if (is_file($path)) {
                unlink($path);
            }
        });
        expect(file_put_contents($path, $bytes))->toBe(strlen($bytes));
        $ref = $fixtures->resource(2, 0);
        expect(upload_file($ref, no_exif: true, file_path: $path, deletesource: false))->toBeTrue()
            ->and(get_resource_data($ref, false)['file_checksum'])->toBe(md5($bytes));
        $refs[$name] = $ref;
    }
    $expected = [$refs['original'], $refs['renamed']];
    foreach ($expected as $ref) {
        expect(array_column(do_search("!duplicates{$ref}", return_refs_only: true), 'ref'))
            ->toEqualCanonicalizing($expected);
    }
    $all = array_column(do_search('!duplicates', return_refs_only: true), 'ref');
    expect(array_values(array_intersect($refs, $all)))->toEqualCanonicalizing($expected);
});
