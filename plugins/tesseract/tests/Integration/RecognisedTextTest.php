<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Symfony\Component\Process\ExecutableFinder;

it('extracts legible text into the configured field and honours the extension filter', function (): void {
    if (!(new ExecutableFinder())->find('tesseract')) {
        $this->markTestSkipped('Text recognition requires Tesseract.');
    }
    $fixtures = new IntegrationFixtures(['tesseract_extensions', 'tesseract_field']);
    try {
        $fixtures->plugin('tesseract');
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
            expect(trim(get_data_by_field($ref, $GLOBALS['tesseract_field'])))->toBe('Catalogue Sample');
        }
    } finally {
        $fixtures->cleanUp();
    }
});
