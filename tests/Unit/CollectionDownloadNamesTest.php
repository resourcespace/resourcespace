<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/include/collections_functions.php';

it('reserves generated archive names and skips collisions with existing suffixes', function () {
    $previous = $GLOBALS['lang']['_dupe'] ?? null;
    $GLOBALS['lang']['_dupe'] = '-copy';
    try {
        $files = ['photo-copy2.jpg'];
        $index = [];
        foreach (['photo.jpg', 'photo.jpg', 'photo.jpg', 'photo-copy1.jpg', 'photo.png', 'Photo.jpg'] as $name) {
            set_unique_filename($name, $files, $index);
        }
        expect($files)->toBe([
            'photo-copy2.jpg', 'photo.jpg', 'photo-copy1.jpg', 'photo-copy3.jpg',
            'photo-copy1-copy1.jpg', 'photo.png', 'Photo.jpg',
        ]);
        $name = 'photo.jpg';
        expect(set_unique_filename($name, $files))->toBe('photo-copy4.jpg');
    } finally {
        if ($previous === null) {
            unset($GLOBALS['lang']['_dupe']);
        } else {
            $GLOBALS['lang']['_dupe'] = $previous;
        }
    }
});
