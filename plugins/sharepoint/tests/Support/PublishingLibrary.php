<?php

declare(strict_types=1);

namespace Montala\ResourceSpace\Plugins\SharePoint\Tests;

use Montala\ResourceSpace\Plugins\SharePoint\GraphClient;
use Montala\ResourceSpace\Plugins\SharePoint\GraphException;

/** In-memory document library. Item IDs are independent of filenames, as in Microsoft Graph. */
class PublishingLibrary extends GraphClient
{
    public array $files = [];
    public array $fields = [];
    public int $uploads = 0;
    public bool $interrupt = false;
    private int $counter = 0;

    public function __construct()
    {
    }

    /** Accept a create-only reservation or replace a known ID with an eTag precondition. */
    public function upload(
        string $drive,
        string $folder,
        string $name,
        string $source,
        ?string $item = null,
        ?string $etag = null
    ): array {
        if ($item === null && in_array($name, array_column($this->files, 'name'), true)) {
            throw new GraphException('Conflict.', 409);
        }
        if ($item !== null && $etag !== ($this->files[$item]['eTag'] ?? null)) {
            throw new GraphException('Stale precondition.', 412);
        }
        ++$this->counter;
        $id = $item ?? 'item-' . $this->counter;
        $this->files[$id] = [
            'id' => $id, 'eTag' => 'etag' . $this->counter, 'cTag' => 'ctag' . $this->counter,
            'name' => $name, 'size' => filesize($source), 'file' => [], 'contents' => file_get_contents($source),
            'sharepointIds' => ['listId' => 'library', 'listItemId' => $id], 'parentReference' => ['id' => $folder],
        ];
        ++$this->uploads;
        if ($item === null && $this->interrupt) {
            $this->interrupt = false;
            throw new GraphException('Throttled after committing.', 429, 30);
        }
        return $this->files[$id];
    }

    /** Download only a bounded marker for ownership comparison. */
    public function download(string $drive, string $item, string $destination, int $max_bytes): void
    {
        expect(strlen($this->files[$item]['contents']))->toBeLessThanOrEqual($max_bytes);
        file_put_contents($destination, $this->files[$item]['contents']);
    }

    /** Apply stable ID reads, metadata updates and conditional deletes to the fixture library. */
    public function request(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $route = explode('?', $path)[0];
        if (str_ends_with($route, '/fields') && $method === 'PATCH') {
            $this->fields[basename(dirname($route))] = $body;
            return $body;
        }
        $id = rawurldecode(basename($route));
        if (str_contains($route, ':/')) {
            $id = array_search($id, array_column($this->files, 'name', 'id'), true);
        }
        if (!isset($this->files[$id])) {
            throw new GraphException('Missing.', 404);
        }
        if ($method === 'DELETE') {
            expect($headers)->toBe(['If-Match: ' . $this->files[$id]['eTag']]);
            unset($this->files[$id]);
            return [];
        }
        expect($method)->toBe('GET');
        return $this->files[$id];
    }
}
