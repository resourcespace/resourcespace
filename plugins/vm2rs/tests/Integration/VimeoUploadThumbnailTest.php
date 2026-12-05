<?php

declare(strict_types=1);

namespace Montala\ResourceSpace\Plugins\Vm2rs\Tests;

use Montala\ResourceSpace\Tests\Support\IntegrationFixtures;
use Montala\ResourceSpace\Tests\Support\LocalTestServer;

/** Read-only replay of the Vimeo oEmbed response used by the upload hook. */
final class VimeoThumbnailResponse
{
    /** @var resource|null PHP supplies the stream context when opening the wrapper. */
    public $context;
    private int $offset = 0;
    private const RESPONSE = '{"thumbnail_url":"https://i.vimeocdn.com/video/fixture-cover.jpg"}';

    // PHP defines the method names for user-space stream wrappers.
    // phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    /** Accept the oEmbed request for the fixture video only. */
    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        return $path === 'http://vimeo.com/api/oembed.json?url=https://vimeo.com/92066943' && $mode === 'rb';
    }

    /** Return up to the requested number of bytes from the provider response. */
    public function stream_read(int $count): string
    {
        $chunk = substr(self::RESPONSE, $this->offset, $count);
        $this->offset += strlen($chunk);
        return $chunk;
    }

    /** Report when the replay has been consumed. */
    public function stream_eof(): bool
    {
        return $this->offset >= strlen(self::RESPONSE);
    }

    /** This response has no filesystem metadata. */
    public function stream_stat(): array
    {
        return [];
    }
    // phpcs:enable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
}

it('renders the Vimeo thumbnail returned for the URL entered before upload', function (): void {
    require_once dirname(__DIR__, 2) . '/hooks/upload_batch.php';
    $fixtures = new IntegrationFixtures(['userref', 'lang', 'vm2rs_field_id']);
    try {
        $user = $fixtures->user('vimeopath' . generateRandomTestID(12), 3);
        $upload = $fixtures->trackResource(-$user);
        $field = $fixtures->field('Vimeo URL');
        $server = new LocalTestServer();
        $fixtures->onCleanup($server->close(...));
        $server->configure(['baseurl' => $server->url, 'upload_then_edit' => false]);
        $headers = $server->signInFixtureUser($user);
        $edit = $server->request('/pages/edit.php?ref=' . $upload . '&uploader=batch&resource_type=1', headers: $headers);
        expect($edit['status'])->toBe(200);
        register_plugin_language('vm2rs');
        $GLOBALS['userref'] = $user;
        $GLOBALS['vm2rs_field_id'] = $field;
        $errors = [];
        expect(update_field($upload, $field, 'https://vimeo.com/92066943', $errors))->toBeTrue();
        stream_wrapper_unregister('http');
        try {
            expect(stream_wrapper_register('http', VimeoThumbnailResponse::class))->toBeTrue();
            $thumbnail = cast_echo_to_string(Hookvm2rsUpload_batchUpload_page_bottom(...));
            expect($thumbnail)->toContain('Thumbnail Path', 'https://i.vimeocdn.com/video/fixture-cover.jpg');
        } finally {
            if (in_array('http', stream_get_wrappers(), true)) {
                stream_wrapper_unregister('http');
            }
            stream_wrapper_restore('http');
        }
    } finally {
        $fixtures->cleanUp();
    }
});
