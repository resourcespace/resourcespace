<?php

declare(strict_types=1);

namespace ImageBanks;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use SplFileInfo;

class Unsplash extends Provider
{
    private ClientInterface $client;

    /**
     * Initialise the search provider. API requests run on the server.
     *
     * @param array $lang Translated labels.
     * @param string $temp_dir_path Provider cache directory.
     * @param ClientInterface|null $client Optional HTTP client for tests.
     */
    public function __construct(array $lang, string $temp_dir_path, ?ClientInterface $client = null)
    {
        $this->id = 4;
        $this->name = 'Unsplash';
        $this->download_endpoint = '';
        $this->configs = ['unsplash_access_key' => ''];
        $this->warning = '';
        $this->lang = $lang;
        $this->temp_dir_path = $temp_dir_path;
        $this->client = $client ?? new Client();
    }

    /** @inheritdoc */
    public function checkDependencies(): array
    {
        return isProviderActive($this->name) && $this->accessKey() === ''
            ? [$this->lang['image_banks_unsplash_key_required']]
            : [];
    }

    /** @inheritdoc */
    public function buildConfigPageDefinition(array $page_def): array
    {
        $page_def[] = \config_add_text_input('unsplash_access_key', $this->lang['image_banks_unsplash_key'], true);
        $page_def[] = \config_add_html('<p>' . \escape($this->lang['image_banks_unsplash_setup']) . '</p>');
        return $page_def;
    }

    /** @inheritdoc */
    public function getSearchPageSize(int $per_page): int
    {
        return min(30, parent::getSearchPageSize($per_page));
    }

    /** @inheritdoc */
    protected function runSearch(
        string $keywords,
        int $per_page = 24,
        int $page = 1,
        array $ctx = []
    ): ProviderSearchResults {
        $results = new ProviderSearchResults();
        $keywords = trim($keywords);
        if ($keywords === '') {
            return $results;
        }
        $key = $this->accessKey();
        if ($key === '') {
            $results->setError($this->lang['image_banks_unsplash_key_required']);
            return $results;
        }

        $query = [
            'query' => $keywords,
            'per_page' => $this->getSearchPageSize($per_page),
            'page' => max(1, $page),
            'content_filter' => 'high',
        ];
        $cache_id = hash('sha256', serialize([$key, $query]));
        $cached = $this->getCache($cache_id, 1);
        if ($cached === false) {
            try {
                $response = $this->client->request('GET', 'https://api.unsplash.com/search/photos', [
                    'headers' => ['Authorization' => 'Client-ID ' . $key, 'Accept-Version' => 'v1'],
                    'query' => $query,
                    'timeout' => 10,
                    'connect_timeout' => 5,
                    'allow_redirects' => false,
                    'http_errors' => false,
                ]);
            } catch (GuzzleException $error) {
                $results->setError($this->lang['image_banks_unsplash_unavailable']);
                return $results;
            }
            if ($response->getStatusCode() !== 200) {
                $label = match ($response->getStatusCode()) {
                    401 => 'image_banks_unsplash_key_required',
                    403 => $response->getHeaderLine('X-Ratelimit-Remaining') === '0'
                        ? 'image_banks_try_again_later' : 'image_banks_unsplash_unavailable',
                    429 => 'image_banks_try_again_later',
                    default => 'image_banks_unsplash_unavailable',
                };
                $results->setError($this->lang[$label]);
                return $results;
            }
            $body = (string) $response->getBody();
        } else {
            $body = $cached;
        }

        $data = json_decode($body, true);
        if (!is_array($data['results'] ?? null) || !is_int($data['total'] ?? null)) {
            $results->setError($this->lang['image_banks_unsplash_unavailable']);
            return $results;
        }
        if ($cached === false) {
            $this->setCache($cache_id, $body);
        }
        foreach ($data['results'] as $photo) {
            if (is_array($photo) && ($result = $this->photoResult($photo)) !== null) {
                $results[] = $result;
            }
        }
        $total = $data['total'];
        if (is_int($data['total_pages'] ?? null)) {
            $total = min($total, $data['total_pages'] * $query['per_page']);
        }
        $results->total = max(0, $total);
        return $results;
    }

    /** @inheritdoc */
    public function getDownloadFileInfo(string $file): SplFileInfo
    {
        return new SplFileInfo('');
    }

    /**
     * Return the configured server-side key. Reject malformed header values.
     *
     * @return string Access key or an empty string.
     */
    private function accessKey(): string
    {
        $stored = (string) $this->configs['unsplash_access_key'];
        $key = $stored === '' ? '' : (string) \rsDecrypt($stored, 'unsplash_access_key');
        return preg_match('/\A[A-Za-z0-9_-]+\z/D', $key) ? $key : '';
    }

    /**
     * Map a photo to a hotlinked search result with attribution and a link to its Unsplash page.
     *
     * @param array $photo Public search response item.
     * @return ProviderResult|null The result, or null if required fields are missing or invalid.
     */
    private function photoResult(array $photo): ?ProviderResult
    {
        $id = $photo['id'] ?? '';
        $preview = $photo['urls']['small'] ?? '';
        $page = $photo['links']['html'] ?? '';
        $profile = $photo['user']['links']['html'] ?? '';
        $author = $photo['user']['name'] ?? $photo['user']['username'] ?? '';
        if (
            !is_string($id) || $id === '' || !is_string($author) || trim($author) === ''
            || !\url_starts_with('https://images.unsplash.com/', $preview)
            || !\url_starts_with('https://unsplash.com/photos/', $page)
            || !\url_starts_with('https://unsplash.com/', $profile)
        ) {
            return null;
        }

        $width = max(1, (int) ($photo['width'] ?? 400));
        $height = max(1, (int) ($photo['height'] ?? 400));
        $preview_width = min($width, 400);
        $title = $photo['description'] ?? $photo['alt_description'] ?? $author;
        $tracking = ['utm_source' => 'resourcespace', 'utm_medium' => 'referral'];
        return (new ProviderResult($id, $this))
            ->setTitle(is_string($title) && trim($title) !== '' ? $title : $author)
            ->setPreviewUrl($preview)
            ->setPreviewWidth($preview_width)
            ->setPreviewHeight(max(1, (int) round($height * ($preview_width / $width))))
            ->setProviderUrl(\generateURL('https://unsplash.com' . parse_url($page, PHP_URL_PATH), $tracking))
            ->setAttribution([
                'author' => $author,
                'author_url' => \generateURL('https://unsplash.com' . parse_url($profile, PHP_URL_PATH), $tracking),
                'source' => $this->name,
                'source_url' => \generateURL('https://unsplash.com/', $tracking),
            ]);
    }
}
