<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/include/tms_link_functions.php';

it('decodes each TMS column using its own mapping before displaying its value', function (): void {
    $module = ['tms_rs_mappings' => [
        ['tms_column' => 'Title', 'encoding' => 'UTF-8'],
        ['tms_column' => 'Description', 'encoding' => 'UTF-16LE'],
        ['tms_column' => 'Material', 'encoding' => 'Windows-1252'],
        ['tms_column' => 'Credit', 'encoding' => 'AUTODETECT'],
    ]];

    expect(tms_convert_value('Crème', 'Title', $module))->toBe('Crème')
        ->and(tms_convert_value("C\0a\0f\0\xe9\0", 'Description', $module))->toBe('Café')
        ->and(tms_convert_value("Artist\x92s oil", 'Material', $module))->toBe('Artist’s oil')
        ->and(tms_convert_value('東京', 'Credit', $module))->toBe('東京');
});
