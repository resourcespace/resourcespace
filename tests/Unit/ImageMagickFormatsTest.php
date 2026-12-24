<?php

declare(strict_types=1);

it('reads ImageMagick format capabilities with or without a module column', function (): void {
    $listing = <<<'FORMATS'
   Format  Module    Mode  Description
      JPE* JPEG      rw-   Joint Photographic Experts Group
      MPO* JPEG      r--   Multi-picture format
   Format  Mode  Description
      JPG* rw-   Joint Photographic Experts Group
     TIFF* rw+   Tagged Image File Format
     INFO  -w+   Format and characteristics
FORMATS;

    expect(parse_imagemagick_formats($listing))->toBe([
        'readable' => ['jpe' => 'jpeg', 'mpo' => 'jpeg', 'jpg' => 'jpg', 'tiff' => 'tiff'],
        'writable' => ['jpe' => 'jpeg', 'jpg' => 'jpg', 'tiff' => 'tiff', 'info' => 'info'],
    ]);
});
