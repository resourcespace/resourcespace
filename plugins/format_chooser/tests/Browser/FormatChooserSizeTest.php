<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\Support\Browser\BrowserPage;
use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\ResourceSpaceTestEnvironment;

it('downloads the dimensions chosen from the resource view size and format selectors', function (): void {
    ResourceSpaceTestEnvironment::setUpDefaultTestUser();
    if (!get_utility_path('im-convert')) {
        $this->markTestSkipped('Format Chooser requires ImageMagick.');
    }
    require_once RESOURCESPACE_BASE_PATH . '/include/image_processing.php';
    $fixtures = new IntegrationFixtures();
    try {
        $fixtures->plugin('format_chooser');
        set_plugin_config('format_chooser', [
            'format_chooser_input_formats' => ['JPG'], 'format_chooser_output_formats' => ['JPG', 'PNG'],
        ]);
        $config = getTestConfiguration();
        $fixtures->onCleanup(static fn () => setTestConfiguration($config, false));
        setTestConfiguration(
            '$terms_download = false; $download_usage = false; $exiftool_write = false; $save_as = false;'
        );
        // Preview is an internal size by default. Offer it alongside the normal public sizes for this test.
        $internal = (int) ps_value('SELECT internal AS value FROM preview_size WHERE id = ?', ['s', 'pre'], -1);
        expect($internal)->not->toBe(-1);
        $fixtures->onCleanup(static function () use ($internal): void {
            ps_query('UPDATE preview_size SET internal = ? WHERE id = ?', ['i', $internal, 's', 'pre']);
            clear_query_cache('schema');
        });
        ps_query('UPDATE preview_size SET internal = 0 WHERE id = ?', ['s', 'pre']);
        clear_query_cache('schema');

        $ref = $fixtures->resource(1, 0, file_extension: 'jpg');
        $original = get_resource_path($ref, true, '', true, 'jpg');
        $image = imagecreatetruecolor(2400, 1200);
        expect(imagejpeg($image, $original))->toBeTrue()
            ->and(put_resource_data($ref, ['no_file' => 0]))->toBeTrue()
            ->and(create_previews($ref, extension: 'jpg', ingested: true, checksum_required: false))->toBeTrue()
            ->and((int) get_resource_data($ref, false)['has_image'])->toBe(RESOURCE_PREVIEWS_ALL);

        $login = visit($this->browserUrl('/login.php'));
        $browser = new BrowserPage($this->loginAsAdmin($login));
        $row = '#ResourceDownloadOptions tr.DownloadDBlend:has(select[id$="size"])';
        $browser->openAndWaitFor($this->browserUrl('/pages/view.php?ref=' . $ref), '#ResourceDownloadOptions');
        $choices = $browser->script(<<<'JS'
            () => {
                const table = document.querySelector('#ResourceDownloadOptions');
                const row = table.querySelector('tr.DownloadDBlend:has(select[id$="size"])');
                const values = (suffix) => {
                    const options = row?.querySelectorAll('select[id$="' + suffix + '"] option') ?? [];
                    return Array.from(options, (option) => option.value);
                };
                return {sizes: values('size'), formats: values('format')};
            }
            JS);
        expect($choices['sizes'])->toContain('pre', 'scr', 'lpr')->and($choices['formats'])->toContain('PNG');
        $browser->select($row . ' select[id$="format"]', 'PNG');
        foreach (['pre', 'scr', 'lpr'] as $size) {
            $browser->select($row . ' select[id$="size"]', $size)
                ->click($row . ' a[id$="downloadlink"]')
                ->assertAttributeContains('#dlIFrm', 'src', 'size=' . $size);
            $response = $browser->script(<<<'JS'
                async () => {
                    const progress = await fetch(document.querySelector('#dlIFrm').src);
                    const link = (await progress.text()).match(/document\.location\s*=\s*("[^"]+")/);
                    if (!progress.ok || !link) throw new Error('Missing the download progress redirect');
                    const file = await fetch(new URL(JSON.parse(link[1]), progress.url));
                    const bytes = await file.blob();
                    const image = await createImageBitmap(bytes);
                    const signature = Array.from(new Uint8Array(await bytes.slice(0, 8).arrayBuffer()));
                    return {status: file.status, width: image.width, height: image.height, signature};
                }
                JS);
            $expected = getimagesize(get_resource_path($ref, true, $size, false, 'jpg'));
            expect($response['status'])->toBe(200)
                ->and($response['signature'])->toBe([137, 80, 78, 71, 13, 10, 26, 10])
                ->and([$response['width'], $response['height']])->toBe(array_slice($expected, 0, 2));
        }
    } finally {
        $fixtures->cleanUp();
    }
});
