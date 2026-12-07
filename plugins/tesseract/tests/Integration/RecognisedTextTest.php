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
            expect(trim(get_data_by_field($ref, $GLOBALS['tesseract_field'])))->toBe('Catalogue Sample');
        }
        // The standalone batch should also pick up an existing image that missed the upload hook.
        $existing = $fixtures->resource(1, 0, file_extension: 'png');
        expect(imagepng($image, get_resource_path($existing, true, '', true, 'png')))->toBeTrue()
            ->and(imagejpeg($image, get_resource_path($existing, true, 'scr', true, 'jpg')))->toBeTrue();
        $options = ['tesseract_extensions' => 'png', 'tesseract_field' => $second_field,
            'userref' => 1, 'userpermissions' => ['e0', 'f*']];
        LocalTestScript::run('plugins/tesseract/scripts/process.php', $options);
        expect(trim(get_data_by_field($existing, $second_field)))->toBe('Catalogue Sample');
        expect((int) ps_value('SELECT tesseract_processed AS value FROM resource WHERE ref = ?', ['i', $existing], 0))->toBe(1);
    } finally {
        $fixtures->cleanUp();
    }
});
