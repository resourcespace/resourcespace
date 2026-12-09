<?php

declare(strict_types=1);

namespace ImageBanks;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use SplFileInfo;

class Openverse extends Provider
{
    private const API = 'https://api.openverse.org/v1/images/';
    private const COMMONS_THUMBNAIL_WIDTH = 330;
    private ClientInterface $client;

    /**
     * Initialise the Openverse provider.
     * @param array $lang Translated labels.
     * @param string $temp_dir_path Provider cache directory.
     * @param ClientInterface|null $client Optional HTTP client for tests.
     */
    public function __construct(array $lang, string $temp_dir_path, ?ClientInterface $client = null)
    {
        $this->id = 5;
        $this->name = 'Openverse';
        $this->download_endpoint = 'https://upload.wikimedia.org/wikipedia/commons/';
        $this->configs = [];
        $this->warning = '';
        $this->lang = $lang;
        $this->temp_dir_path = $temp_dir_path;
        $this->client = $client ?? new Client();
    }

    /** @inheritdoc */
    public function checkDependencies(): array
    {
        return [];
    }

    /** @inheritdoc */
    public function buildConfigPageDefinition(array $page_def): array
    {
        $page_def[] = \config_add_html('<p>' . \escape($this->lang['image_banks_openverse_setup']) . '</p>');
        return $page_def;
    }

    /** @inheritdoc */
    public function getSearchPageSize(int $per_page): int
    {
        return $per_page <= 10 ? 10 : 20;
    }

    /** @inheritdoc */
    protected function runSearch(
        string $keywords,
        int $per_page = 24,
        int $page = 1,
        array $ctx = []
    ): ProviderSearchResults {
        $results = new ProviderSearchResults();
        if (trim($keywords) === '') {
            return $results;
        }
        $query = [
            'q' => trim($keywords), 'page_size' => $this->getSearchPageSize($per_page), 'page' => max(1, $page),
        ];
        if (($ctx['openverse_source'] ?? '') === 'wikimedia') {
            $query['source'] = 'wikimedia';
        }
        $error = '';
        $data = $this->request(self::API, $query, $error);
        if ($data === null || !is_array($data['results'] ?? null) || !is_int($data['result_count'] ?? null)) {
            $results->setError($error ?: $this->lang['image_banks_openverse_unavailable']);
            return $results;
        }
        foreach ($data['results'] as $photo) {
            if (!is_array($photo) || !$this->isImageId($photo['id'] ?? '')) {
                continue;
            }
            $id = $photo['id'];
            $page_url = 'https://openverse.org/image/' . $id;
            $license = $this->license($photo);
            $width = max(1, (int) ($photo['width'] ?? 400));
            $height = max(1, (int) ($photo['height'] ?? 400));
            $title = $photo['title'] ?? $this->name;
            $author = $photo['creator'] ?? $this->lang['unknown'];
            $result = (new ProviderResult($id, $this))
                ->setTitle(is_string($title) ? $title : $this->name)
                ->setProviderUrl($page_url)
                ->setPreviewUrl($this->previewUrl($id, $photo['url'] ?? '', (int) ($photo['width'] ?? 0)))
                ->setPreviewWidth(min(400, $width))
                ->setPreviewHeight(max(1, (int) round($height * (min(400, $width) / $width))))
                ->setAttribution([
                    'author' => is_string($author) ? $author : $this->lang['unknown'],
                    'author_url' => $this->httpsUrl($photo['creator_url'] ?? '') ?: $page_url,
                    'source' => $this->name,
                    'source_url' => $page_url,
                    'license' => $license['name'] ?? '',
                    'license_url' => $license['url'] ?? '',
                ]);
            if ($this->allowsImport($photo)) {
                $result->setOriginalFileUrl($photo['url']);
            }
            $results[] = $result;
        }
        $page_count = max(0, (int) ($data['page_count'] ?? 0));
        $results->total = min($data['result_count'], $page_count * $query['page_size']);
        return $results;
    }

    /**
     * Use a standard-width Wikimedia thumbnail for Commons raster originals.
     * @param string $id Openverse image identifier.
     * @param mixed $url Original file URL supplied by Openverse.
     * @param int $width Original width, or zero when unknown.
     * @return string Preview URL to load in the browser.
     */
    private function previewUrl(string $id, mixed $url, int $width): string
    {
        if (\url_starts_with($this->download_endpoint, $url)) {
            $path = (string) parse_url(substr($url, strlen($this->download_endpoint)), PHP_URL_PATH);
            if (preg_match('~\A[0-9a-f]/[0-9a-f]{2}/([^/]+\.(?:jpe?g|png|webp))\z~i', $path, $matches)) {
                if ($width > 0 && $width <= self::COMMONS_THUMBNAIL_WIDTH) {
                    return $url;
                }
                // Openverse's proxy can request sizes Wikimedia no longer serves.
                return $this->download_endpoint . 'thumb/' . $path
                    . '/' . self::COMMONS_THUMBNAIL_WIDTH . 'px-' . $matches[1];
            }
        }
        return self::API . $id . '/thumb/';
    }

    /** @inheritdoc */
    public function getDownloadFileInfo(string $file): SplFileInfo
    {
        return new SplFileInfo(basename((string) parse_url($file, PHP_URL_PATH)));
    }

    /** @inheritdoc */
    public function getFileStreamContext()
    {
        return stream_context_create(['http' => [
            'user_agent' => 'ResourceSpace-ImageBanks/1.0 (+https://www.resourcespace.com/)',
            'timeout' => 15,
            'follow_location' => 0,
        ]]);
    }

    /** @inheritdoc */
    public function prepareImport(string $id, string $file, bool $record_licenses): ?array
    {
        if (!$this->isImageId($id)) {
            return null;
        }
        $error = '';
        $photo = $this->request(self::API . $id . '/', [], $error);
        if (
            $photo === null || ($photo['id'] ?? '') !== $id || ($photo['url'] ?? '') !== $file
            || !$this->allowsImport($photo)
        ) {
            return null;
        }
        $license = $this->license($photo);
        $text = static fn ($value): string => is_string($value)
            ? trim(strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')))
            : '';
        $credit = $text($photo['creator'] ?? null);
        $source = $this->httpsUrl($photo['foreign_landing_url'] ?? '') ?: 'https://openverse.org/image/' . $id;
        $attribution = $text($photo['attribution'] ?? null);
        $rights = implode("\n", array_filter([$license['name'], $license['url'], $attribution, $source]));
        $tags = [];
        foreach (is_array($photo['tags'] ?? null) ? $photo['tags'] : [] as $tag) {
            $name = is_array($tag) ? $text($tag['name'] ?? null) : '';
            if ($name !== '') {
                $tags[] = $name;
            }
        }
        $import = ['metadata' => [
            'title' => $text($photo['title'] ?? null),
            'caption' => $text($photo['description'] ?? null),
            'credit' => $credit,
            'notes' => $rights,
            'keywords' => $tags,
        ]];
        if ($record_licenses) {
            $import['licenses'] = [['holder' => $credit, 'description' => $rights]];
        }
        return $import;
    }

    /**
     * Fetch Openverse JSON with bounded timeouts and a short cache.
     * @param string $url Fixed API endpoint.
     * @param array $query Public API query parameters.
     * @param string $error Localised error when the service is unavailable.
     * @return array|null Decoded response or null on failure.
     */
    private function request(string $url, array $query, string &$error): ?array
    {
        $cache_id = hash('sha256', serialize([$url, $query]));
        $cached = $this->getCache($cache_id, 1);
        if ($cached !== false) {
            return json_decode($cached, true);
        }
        try {
            $response = $this->client->request('GET', $url, [
                'headers' => ['Accept' => 'application/json'],
                'query' => $query, 'timeout' => 10, 'connect_timeout' => 5,
                'allow_redirects' => false, 'http_errors' => false,
            ]);
        } catch (GuzzleException $exception) {
            return null;
        }
        if ($response->getStatusCode() !== 200) {
            if ($response->getStatusCode() === 429) {
                $error = $this->lang['image_banks_try_again_later'];
            }
            return null;
        }
        $body = (string) $response->getBody();
        $data = json_decode($body, true);
        if (is_array($data)) {
            $this->setCache($cache_id, $body);
            return $data;
        }
        return null;
    }

    /**
     * Check that an Openverse identifier can safely be used as an API path segment.
     * @param mixed $id API identifier.
     * @return bool Whether the value is a UUID.
     */
    private function isImageId(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id);
    }

    /**
     * Accept absolute HTTPS attribution and licence links.
     * @param mixed $url URL supplied by Openverse.
     * @return string Validated URL or an empty string.
     */
    private function httpsUrl(mixed $url): string
    {
        return \url_starts_with('https://', $url) && !str_contains($url, '\\') ? $url : '';
    }

    /**
     * Read the provider's licence metadata.
     * @param array $photo Openverse record.
     * @return array|null Licence name and authoritative URL when supplied.
     */
    private function license(array $photo): ?array
    {
        $url = $photo['license_url'] ?? '';
        if (
            !\url_starts_with('https://creativecommons.org/', $url)
            && !\url_starts_with('http://creativecommons.org/', $url)
        ) {
            return null;
        }
        if (!is_string($photo['license'] ?? null)) {
            return null;
        }
        $version = $photo['license_version'] ?? '';
        return ['name' => trim(strtoupper($photo['license']) . ' ' . $version), 'url' => $url];
    }

    /**
     * Allow server-side transfer only from a known image host and a record with licence information.
     * @param array $photo Openverse record.
     * @return bool Whether the image can be imported.
     */
    private function allowsImport(array $photo): bool
    {
        $url = $photo['url'] ?? '';
        return \url_starts_with($this->download_endpoint, $url) && $this->license($photo) !== null
            && in_array(
                strtolower($this->getDownloadFileInfo($url)->getExtension()),
                ['jpg', 'jpeg', 'png', 'webp'],
                true
            );
    }
}
