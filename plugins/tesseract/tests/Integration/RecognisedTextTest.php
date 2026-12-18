<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBootTestCase;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestScript;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

it('extracts legible text into the configured field and honours the extension filter', function (): void {
    /** @var ResourceSpaceBootTestCase $this */
    $binary = (new ExecutableFinder())->find('tesseract');
    if ($binary === null) {
        $this->markTestSkipped('Text recognition requires Tesseract.');
    }
    $help = new Process([$binary, '--help']);
    expect($help->mustRun()->getOutput())->toContain('--list-langs');

    $fixtures = new IntegrationFixtures(['tesseract_extensions', 'tesseract_field']);
    try {
        $fixtures->plugin('tesseract');
        register_plugin_language('tesseract');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        require_once RESOURCESPACE_BASE_PATH . '/plugins/tesseract/hooks/all.php';
        $id = generateRandomTestID(12);
        $field = $fixtures->field('Extracted text ' . $id);
        $second_field = $fixtures->field('Alternative OCR field ' . $id);
        $GLOBALS['tesseract_field'] = $field;
        $GLOBALS['tesseract_extensions'] = 'jpg';
        $image = imagecreatetruecolor(660, 120);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagettftext(
            $image,
            42,
            0,
            15,
            84,
            imagecolorallocate($image, 0, 0, 0),
            RESOURCESPACE_BASE_PATH . '/gfx/fonts/vera.ttf',
            'Catalogue Sample'
        );
        foreach (['jpg', 'png'] as $extension) {
            $ref = $fixtures->resource(1, 0, file_extension: $extension);
            $original = get_resource_path($ref, true, '', true, $extension);
            if ($extension === 'png') {
                expect(imagepng($image, $original))->toBeTrue();
                expect(imagejpeg($image, get_resource_path($ref, true, 'scr', true, 'jpg')))->toBeTrue();
                HookTesseractAllAfterpreviewcreation($ref, -1);
                expect(trim((string) get_data_by_field($ref, $field)))->toBe('');
                $GLOBALS['tesseract_extensions'] = 'png';
                $GLOBALS['tesseract_field'] = $second_field;
            } else {
                expect(imagejpeg($image, $original))->toBeTrue();
            }
            HookTesseractAllAfterpreviewcreation($ref, -1);
            // Tesseract 4 also emits a form feed at the end of each page.
            $text = get_data_by_field($ref, $GLOBALS['tesseract_field']);
            expect(trim($text, " \t\r\n\f"))->toBe('Catalogue Sample');
        }
        // The standalone batch should also pick up an existing image that missed the upload hook.
        $existing = $fixtures->resource(1, 0, file_extension: 'png');
        expect(imagepng($image, get_resource_path($existing, true, '', true, 'png')))->toBeTrue()
            ->and(imagejpeg($image, get_resource_path($existing, true, 'scr', true, 'jpg')))->toBeTrue();
        $options = ['tesseract_extensions' => 'png', 'tesseract_field' => $second_field,
            'userref' => 1, 'userpermissions' => ['e0', 'f*']];
        LocalTestScript::run('plugins/tesseract/scripts/process.php', $options);
        expect(trim(get_data_by_field($existing, $second_field), " \t\r\n\f"))->toBe('Catalogue Sample');
        expect((int) ps_value('SELECT tesseract_processed AS value FROM resource WHERE ref = ?', ['i', $existing], 0))->toBe(1);
    } finally {
        $fixtures->cleanUp();
    }
});

it('recognises both pages of a scanned PDF through the ordinary upload and preview hooks', function (): void {
    if (!(new ExecutableFinder())->find('tesseract') || !get_utility_path('ghostscript') || !get_utility_path('im-convert')) {
        $this->markTestSkipped('Scanned PDF recognition requires Tesseract, Ghostscript and ImageMagick.');
    }
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $fixtures = new IntegrationFixtures([
        'plugins', 'hook_cache', 'lang', 'tesseract_field', 'tesseract_extensions', 'pdf_pages',
        'enable_thumbnail_creation_on_upload', 'upload_then_process', 'offline_job_queue',
        'non_image_types_generate_preview_only', 'dUseCIEColor',
    ]);
    try {
        $directory = $fixtures->temporaryFilestore();
        $fixtures->plugin('tesseract');
        CheckDBStruct(dirname(__DIR__, 2) . '/dbstruct');
        register_plugin_language('tesseract');
        register_plugin('tesseract');
        if (!in_array('tesseract', $GLOBALS['plugins'], true)) {
            $GLOBALS['plugins'][] = 'tesseract';
        }
        $GLOBALS['hook_cache'] = [];
        $field = $fixtures->field('OCR ' . generateRandomTestID(12));
        $GLOBALS['tesseract_field'] = $field;
        $GLOBALS['tesseract_extensions'] = 'pdf';
        $GLOBALS['pdf_pages'] = 2;
        $GLOBALS['enable_thumbnail_creation_on_upload'] = true;
        $GLOBALS['offline_job_queue'] = false;
        $GLOBALS['upload_then_process'] = false;
        $GLOBALS['non_image_types_generate_preview_only'] = false;

        // Embed raster pages only, so indexed PDF text cannot satisfy the OCR assertion.
        $pdf = new TCPDF('L', 'mm', [180, 60]);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false);
        $labels = ['Catalogue cover', 'Archive index'];
        foreach ($labels as $page => $label) {
            $raster = imagecreatetruecolor(900, 260);
            imagefill($raster, 0, 0, imagecolorallocate($raster, 255, 255, 255));
            imagettftext(
                $raster,
                48,
                0,
                60,
                150,
                imagecolorallocate($raster, 0, 0, 0),
                RESOURCESPACE_BASE_PATH . '/gfx/fonts/vera.ttf',
                $label
            );
            $path = $directory . '/scan-' . $page . '.png';
            expect(imagepng($raster, $path))->toBeTrue();
            $pdf->AddPage();
            $pdf->Image($path, 5, 5, 165, 48);
        }
        $source = $directory . '/scanned-document.pdf';
        $pdf->Output($source, 'F');
        $ref = $fixtures->resource(2, 0);
        expect(upload_file($ref, no_exif: true, file_path: $source, deletesource: false))->toBeTrue();
        expect(get_resource_path($ref, true, 'scr', false, 'jpg', page: 2))->toBeFile();
        $text = preg_replace('/\s+/', ' ', (string) get_data_by_field($ref, $field));
        expect(trim($text))->toBe(implode(' ', $labels))
            ->and((int) ps_value('SELECT tesseract_processed AS value FROM resource WHERE ref = ?', ['i', $ref], 0))->toBe(1);
    } finally {
        $fixtures->cleanUp();
    }
});
