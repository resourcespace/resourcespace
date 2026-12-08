<?php

declare(strict_types=1);

namespace Montala\ResourceSpace\Plugins\SharePoint;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\LimitStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/** Microsoft Graph v1.0, public cloud. Credentials and upload session URLs stay in process memory. */
class GraphClient
{
    private const BASE = 'https://graph.microsoft.com/v1.0';
    private const CHUNK_BYTES = 10 * 320 * 1024;
    private string $token = '';
    private int $expires = 0;

    /** @param ClientInterface $http HTTP transport, replaceable by the Guzzle mock handler in tests. */
    public function __construct(
        private readonly string $tenant,
        private readonly string $client,
        #[\SensitiveParameter] private readonly string $secret,
        private readonly ClientInterface $http = new Client()
    ) {
    }

    /** Test or renew the application token. Never return it to callers. */
    public function authenticate(): void
    {
        if ($this->token !== '' && $this->expires > time()) {
            return;
        }
        $guid = '/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD';
        if (!preg_match($guid, $this->tenant) || !preg_match($guid, $this->client) || $this->secret === '') {
            throw new GraphException('Configure the tenant ID, application ID and client secret.');
        }
        $response = $this->exchange('POST', "https://login.microsoftonline.com/{$this->tenant}/oauth2/v2.0/token", [
            'form_params' => [
                'grant_type' => 'client_credentials',
                'client_id' => $this->client,
                'client_secret' => $this->secret,
                'scope' => 'https://graph.microsoft.com/.default',
            ],
        ]);
        if ($response->getStatusCode() === 400 || $response->getStatusCode() === 401) {
            throw new GraphException(
                'Microsoft Entra rejected the application credentials.',
                $response->getStatusCode()
            );
        }
        $data = $this->decode($response);
        if (!is_string($data['access_token'] ?? null) || $data['access_token'] === '') {
            throw new GraphException('Microsoft Entra did not return an access token.');
        }
        $this->token = $data['access_token'];
        $this->expires = time() + max(0, (int) ($data['expires_in'] ?? 0) - 60);
    }

    /** Send an authenticated Graph request. Absolute continuation links are restricted to Graph v1.0. */
    public function request(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $options = $body === null ? [] : ['json' => $body];
        foreach ($headers as $key => $header) {
            [$name, $value] = is_int($key) ? array_pad(explode(':', $header, 2), 2, '') : [$key, $header];
            $allowed = ['if-match', 'if-none-match', 'prefer', 'deltaexcludeparent'];
            if (!in_array(strtolower($name), $allowed, true) || preg_match('/[\r\n]/', $value)) {
                throw new GraphException('Invalid Graph request header.');
            }
            $options['headers'][$name] = trim($value);
        }
        return $this->decode($this->authenticated($method, $path, $options));
    }

    /** Download protected content to a temporary file. Remove incomplete content following a failure. */
    public function download(string $drive, string $item, string $destination, int $max_bytes): void
    {
        $path = '/drives/' . rawurlencode($drive) . '/items/' . rawurlencode($item) . '/content';
        $response = $this->authenticated('GET', $path, ['stream' => true]);
        for ($redirect = 0; $response->getStatusCode() === 302 && $redirect < 3; $redirect++) {
            $url = $this->transferUrl($response->getHeaderLine('Location'));
            $response->getBody()->close();
            $response = $this->exchange('GET', $url, ['stream' => true]);
        }
        $this->checkStatus($response);
        $length = $response->getHeaderLine('Content-Length');
        if ($response->getStatusCode() !== 200 || $max_bytes < 0 || ($length !== '' && (int) $length > $max_bytes)) {
            throw new GraphException('Download exceeds the transfer limit or is incomplete.');
        }
        $output = fopen($destination, 'wb');
        if ($output === false) {
            throw new GraphException('Unable to open the local download file.');
        }
        $complete = false;
        try {
            $count = 0;
            $body = $response->getBody();
            while (!$body->eof()) {
                $chunk = $body->read(65536);
                $count += strlen($chunk);
                if (
                    $count > $max_bytes || ($chunk === '' && !$body->eof())
                    || fwrite($output, $chunk) !== strlen($chunk)
                ) {
                    throw new GraphException('Download interrupted or transfer limit exceeded.');
                }
            }
            if ($length !== '' && $count !== (int) $length) {
                throw new GraphException('Download ended before the complete file arrived.');
            }
            $complete = fflush($output);
            if (!$complete) {
                throw new GraphException('Unable to flush the local download file.');
            }
        } catch (RuntimeException $e) {
            throw new GraphException('Download interrupted, incomplete or over the transfer limit.');
        } finally {
            fclose($output);
            $response->getBody()->close();
            if (!$complete && file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    /**
     * Upload a local file in bounded ranges. Create by name only with conflict behaviour fail.
     * Replace by stable ID only. The caller owns the durable mapping and reconciles ambiguous final responses.
     * @return array Committed driveItem with id and server change tags.
     */
    public function upload(
        string $drive,
        string $folder,
        string $name,
        string $source,
        ?string $item = null,
        ?string $etag = null
    ): array {
        $size = filesize($source);
        if ($size === false || $size < 1) {
            throw new GraphException('The publishing source is empty or unreadable.');
        }
        $base = '/drives/' . rawurlencode($drive);
        $parent = $folder === 'root' ? '/root' : '/items/' . rawurlencode($folder);
        $target = $item === null ? $parent . ':/' . rawurlencode($name) . ':' : '/items/' . rawurlencode($item);
        $attributes = ['@microsoft.graph.conflictBehavior' => $item === null ? 'fail' : 'replace'];
        $session = $this->request(
            'POST',
            $base . $target . '/createUploadSession',
            ['item' => $attributes],
            $etag === null ? [] : ['If-Match: ' . $etag]
        );
        $url = $this->transferUrl($session['uploadUrl'] ?? '');
        $file = Utils::streamFor(Utils::tryFopen($source, 'rb'));
        try {
            $start = 0;
            $recoveries = 0;
            while ($start < $size) {
                $bytes = min(self::CHUNK_BYTES, $size - $start);
                $last = $start + $bytes - 1;
                try {
                    $response = $this->exchange('PUT', $url, [
                        'headers' => [
                            'Content-Length' => (string) $bytes,
                            'Content-Range' => "bytes {$start}-{$last}/{$size}",
                        ],
                        'body' => new LimitStream($file, $bytes, $start),
                    ]);
                    $data = $this->decode($response);
                } catch (GraphException $error) {
                    if ($recoveries >= 2 || !in_array($error->getCode(), [0, 416], true)) {
                        throw $error;
                    }
                    // A fragment can be accepted even when its acknowledgement never arrives.
                    $status = $this->decode($this->exchange('GET', $url, []));
                    $next = $this->nextUploadOffset($status);
                    if ($next !== $start && $next !== $last + 1) {
                        throw new GraphException('Microsoft could not confirm the next upload range.');
                    }
                    $start = $next;
                    $recoveries++;
                    continue;
                }
                $status = $response->getStatusCode();
                if ($last === $size - 1 && in_array($status, [200, 201], true)) {
                    return $this->confirmUpload($drive, $item, $data);
                }
                if ($status !== 202 || $this->nextUploadOffset($data) !== $last + 1) {
                    throw new GraphException('Microsoft returned an unexpected upload range.');
                }
                $start += $bytes;
            }
        } finally {
            $file->close();
        }
        throw new GraphException('Microsoft did not confirm the uploaded item.');
    }

    /** Return the start of the first missing range. Graph can return either a bounded or an open range. */
    private function nextUploadOffset(array $status): ?int
    {
        $range = $status['nextExpectedRanges'][0] ?? null;
        return is_string($range) && preg_match('/^([0-9]+)-[0-9]*$/D', $range, $match)
            ? (int) $match[1]
            : null;
    }

    /**
     * A successful upload can omit the eTag or file facet. Read missing properties by the returned ID,
     * checking that replacements and follow-up reads always refer to the same managed file.
     *
     * @param string $drive Drive containing the completed upload.
     * @param string|null $expected Existing managed item ID, or null on creation.
     * @param array $item Graph's final upload response.
     * @return array Confirmed driveItem with a file facet and revision.
     */
    private function confirmUpload(string $drive, ?string $expected, array $item): array
    {
        $id = $item['id'] ?? null;
        if (!is_string($id) || $id === '' || ($expected !== null && $id !== $expected)) {
            throw new GraphException('Microsoft did not confirm the expected upload identifier.');
        }
        if (empty($item['eTag']) || !isset($item['file'])) {
            $path = '/drives/' . rawurlencode($drive) . '/items/' . rawurlencode($id);
            $item = $this->request('GET', $path . '?$select=id,name,size,file,eTag,cTag,parentReference,sharepointIds');
        }
        if (
            ($item['id'] ?? null) !== $id || !is_string($item['eTag'] ?? null)
            || $item['eTag'] === '' || !is_array($item['file'] ?? null)
        ) {
            throw new GraphException('Microsoft did not confirm the completed file and revision.');
        }
        return $item;
    }

    /** Attach credentials only to the canonical Graph host and reauthenticate once on expiry. */
    private function authenticated(string $method, string $path, array $options): ResponseInterface
    {
        $url = str_starts_with($path, '/') ? self::BASE . $path : $path;
        if (!str_starts_with($url, self::BASE . '/') || preg_match('/[\x00-\x20\\\\#]/', $url)) {
            throw new GraphException('Invalid Graph request or continuation link.');
        }
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->authenticate();
            $options['headers']['Authorization'] = 'Bearer ' . $this->token;
            $response = $this->exchange($method, $url, $options);
            if ($response->getStatusCode() !== 401 || $attempt === 1) {
                return $response;
            }
            $this->token = '';
        }
        throw new GraphException('Graph authentication failed.', 401);
    }

    /** Accept only public-cloud Microsoft transfer endpoints. Signed URLs never receive a bearer header. */
    private function transferUrl(#[\SensitiveParameter] string $url): string
    {
        $parts = parse_url($url);
        if (
            !is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || ($parts['port'] ?? 443) !== 443 || preg_match('/[\x00-\x20\\\\]/', $url)
            || !preg_match('/^[a-z0-9.-]+\.(sharepoint\.com|sharepointonline\.com|1drv\.com)$/iD', $parts['host'] ?? '')
        ) {
            throw new GraphException('Microsoft returned an unsupported file transfer host.');
        }
        return $url;
    }

    /** Bound retries and defer longer Microsoft backoffs to the rule scheduler. */
    private function exchange(
        string $method,
        #[\SensitiveParameter] string $url,
        #[\SensitiveParameter] array $options
    ): ResponseInterface {
        $options += ['timeout' => 120, 'connect_timeout' => 10, 'read_timeout' => 60, 'http_errors' => false,
            'allow_redirects' => false, 'debug' => false, 'decode_content' => false, 'cookies' => false];
        for ($attempt = 0;; $attempt++) {
            try {
                $response = $this->http->request($method, $url, $options);
            } catch (GuzzleException $e) {
                // Guzzle exception messages may contain an OAuth form, signed URL or request data.
                throw new GraphException('Network or TLS failure contacting Microsoft.', 0, 30);
            }
            if (!in_array($response->getStatusCode(), [429, 500, 502, 503, 504], true)) {
                return $response;
            }
            $after = $response->getHeaderLine('Retry-After');
            $delay = ctype_digit($after) ? (int) $after : max(1 << $attempt, (int) strtotime($after) - time());
            if ($delay > 4 || $attempt >= 2 || ($method !== 'GET' && $response->getStatusCode() !== 429)) {
                throw new GraphException(
                    'Microsoft throttled the request or is temporarily unavailable.',
                    $response->getStatusCode(),
                    max(1, $delay)
                );
            }
            $response->getBody()->close();
            if (isset($options['body']) && $options['body'] instanceof LimitStream) {
                $options['body']->rewind();
            }
            sleep($delay);
        }
    }

    /** Map status only, never Microsoft error text or headers that can contain private data. */
    private function checkStatus(ResponseInterface $response): void
    {
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            $reason = match ($status) {
                401 => 'Microsoft rejected the access token.',
                403 => 'Access denied. Check the Graph application permission and the site-specific grant.',
                404 => 'Microsoft could not find the selected location or item.',
                409, 412 => 'A conflicting file or a newer version already exists.',
                410 => 'Microsoft expired the synchronisation cursor or upload session.',
                default => 'Microsoft rejected the request.',
            };
            throw new GraphException($reason . " (HTTP {$status})", $status);
        }
    }

    /** Decode a successful JSON object. A successful no-content response returns an empty array. */
    private function decode(ResponseInterface $response): array
    {
        $this->checkStatus($response);
        $body = $response->getBody();
        $json = Utils::copyToString($body, 16 * 1024 * 1024);
        if (!$body->eof()) {
            throw new GraphException('Microsoft returned an oversized response.');
        }
        if ($json === '') {
            return [];
        }
        $result = json_decode($json, true);
        if (!is_array($result)) {
            throw new GraphException('Microsoft returned an invalid JSON response.');
        }
        return $result;
    }
}
