<?php

declare(strict_types=1);

test('file size reflects changes to an already measured file', function (): void {
    $this->stream = tmpfile();
    expect($this->stream)->toBeResource();
    $path = stream_get_meta_data($this->stream)['uri'];

    expect(filesize_unlimited($path))->toBe(0);
    expect(fwrite($this->stream, 'abc'))->toBe(3);
    fflush($this->stream);
    expect(filesize_unlimited($path))->toBe(3);
})->skip(PHP_INT_SIZE < 8)->after(function (): void {
    if (is_resource($this->stream ?? null)) {
        fclose($this->stream);
    }
});
