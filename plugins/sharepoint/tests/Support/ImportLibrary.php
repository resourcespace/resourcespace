<?php

declare(strict_types=1);

namespace Montala\ResourceSpace\Plugins\SharePoint\Tests;

use Montala\ResourceSpace\Plugins\SharePoint\GraphClient;
use Montala\ResourceSpace\Plugins\SharePoint\GraphException;

/** Simulate a drive by ID, including partial failures and changes to the source while the worker is stopped. */
final class ImportLibrary extends GraphClient
{
    public array $pages = [];
    public array $items = [];
    public array $fail = [];
    public array $calls = [];
    public int $downloads = 0;
    public string $caption = 'Library caption';
    private array $sources = [];

    /** The fixture uses no network or credentials. */
    public function __construct()
    {
    }

    /** Return a named page or item. Raise the same sanitised Graph errors as the live client. */
    public function request(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $this->calls[] = $path;
        if (isset($this->pages[$path]) || str_contains($path, '/root/delta?')) {
            $page = $this->pages[$path] ?? $this->pages['initial'];
            if (is_int($page)) {
                throw new GraphException('Invalid cursor.', $page);
            }
            return $page;
        }
        if (str_starts_with($path, '/sites/')) {
            return ['fields' => ['Caption' => $this->caption]];
        }
        $id = basename(explode('?', $path)[0]);
        if (!isset($this->items[$id])) {
            throw new GraphException('Missing item.', 404);
        }
        return $this->items[$id];
    }

    /** Stage the fixture image or simulate an interrupted transfer before completing the copy. */
    public function download(string $drive, string $item, string $destination, int $max_bytes): void
    {
        $this->downloads++;
        if (in_array($item, $this->fail, true)) {
            throw new GraphException('Interrupted transfer.', 502);
        }
        copy($this->sources[$item], $destination);
    }

    /** Create a drive file with distinct content and metadata revision identifiers. */
    public function addFile(
        string $id,
        string $folder = 'source',
        ?string $source = null,
        string $extension = 'jpg'
    ): void {
        $this->sources[$id] = $source ?? testFixture('Images/image_1.jpg');
        $this->items[$id] = [
            'id' => $id, 'name' => $id . '.' . $extension,
            'parentReference' => ['id' => $folder, 'driveId' => 'test-drive'],
            'file' => [], 'eTag' => 'rev1', 'cTag' => 'bytes1', 'size' => filesize($this->sources[$id]),
            'sharepointIds' => ['listId' => 'library', 'listItemId' => $id],
        ];
    }
}
