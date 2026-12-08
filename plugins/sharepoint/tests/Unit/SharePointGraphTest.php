<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Montala\ResourceSpace\Plugins\SharePoint\GraphException;
use PHPUnit\Framework\Assert;
use Psr\Http\Message\RequestInterface;

use function Montala\ResourceSpace\Plugins\SharePoint\Tests\sharepoint_mock_graph;
use function Montala\ResourceSpace\Plugins\SharePoint\Tests\sharepoint_mock_token;

require_once dirname(__DIR__, 2) . '/include/bootstrap.php';
require_once dirname(__DIR__) . '/Support/graph_fixtures.php';

it('caches client credentials tokens while traversing opaque delta pages and returns the checkpoint', function () {
    $history = [];
    $next = 'https://graph.microsoft.com/v1.0/drives/drive/root/delta?token=a%2Bb';
    $graph = sharepoint_mock_graph([
        sharepoint_mock_token(),
        new Response(200, [], json_encode(['value' => [], '@odata.nextLink' => $next])),
        new Response(200, [], '{"value":[],"@odata.deltaLink":"checkpoint"}'),
    ], $history);
    $page = $graph->request('GET', '/drives/drive/root/delta', null, ['deltaExcludeParent' => 'true']);
    $end = $graph->request('GET', $page['@odata.nextLink']);
    parse_str((string) $history[0]['request']->getBody(), $form);

    expect($form['grant_type'])->toBe('client_credentials')
        ->and($form['scope'])->toBe('https://graph.microsoft.com/.default')
        ->and($history[1]['request']->getHeaderLine('deltaExcludeParent'))->toBe('true')
        ->and($history)->toHaveCount(3)
        ->and((string) $history[2]['request']->getUri())->toBe($next)
        ->and($history[2]['request']->getHeaderLine('Authorization'))->toBe('Bearer mock-bearer')
        ->and($end['@odata.deltaLink'])->toBe('checkpoint');
});

it('renews tokens before expiry and refreshes a rejected token once', function () {
    $history = [];
    $graph = sharepoint_mock_graph([
        sharepoint_mock_token('short', 15), new Response(200, [], '{}'),
        sharepoint_mock_token('revoked'), new Response(401),
        sharepoint_mock_token('renewed'), new Response(200, [], '{}'),
    ], $history);
    $graph->request('GET', '/sites/site');
    $graph->request('GET', '/sites/site');
    expect($history)->toHaveCount(6)
        ->and($history[5]['request']->getHeaderLine('Authorization'))->toBe('Bearer renewed');
});

it('rejects a foreign continuation before acquiring a token', function (string $url) {
    $history = [];
    $graph = sharepoint_mock_graph([], $history);
    expect(fn() => $graph->request('GET', $url))->toThrow(GraphException::class)
        ->and($history)->toBeEmpty();
})->with([
    'https://graph.microsoft.com.example.test/v1.0/drives',
    'https://example.test/cursor',
    'http://graph.microsoft.com/v1.0/',
]);

it('reports authentication and site-grant failures without returning private response data', function () {
    $history = [];
    $graph = sharepoint_mock_graph([
        new Response(400, [], '{"error_description":"private-data"}'),
        sharepoint_mock_token(), new Response(403, [], 'private-data'),
    ], $history);
    expect(fn() => $graph->authenticate())
        ->toThrow(GraphException::class, 'Microsoft Entra rejected the application credentials.')
        ->and(fn() => $graph->request('GET', '/sites/site'))->toThrow(
            GraphException::class,
            'Access denied. Check the Graph application permission and the site-specific grant. (HTTP 403)'
        );
});

it('retries short throttles and returns the server delay to the scheduler for longer waits', function () {
    $history = [];
    $graph = sharepoint_mock_graph([
        sharepoint_mock_token(), new Response(429, ['Retry-After' => '0']), new Response(200, [], '{}'),
        new Response(503, ['Retry-After' => '120']),
    ], $history);
    expect($graph->request('GET', '/sites/site'))->toBe([]);
    try {
        $graph->request('GET', '/sites/site');
        Assert::fail('The scheduler must defer a throttled rule');
    } catch (GraphException $error) {
        expect($error->getCode())->toBe(503)->and($error->retryAfter)->toBe(120);
    }
    expect($history)->toHaveCount(4);
});

it('distinguishes an expired delta checkpoint from a missing item', function () {
    $history = [];
    $graph = sharepoint_mock_graph([
        sharepoint_mock_token(),
        new Response(
            410,
            ['Location' => 'https://graph.microsoft.com/v1.0/drives/drive/root/delta?token=new'],
            '{"error":{"code":"resyncRequired"}}'
        ),
        new Response(404, [], '{"error":{"code":"itemNotFound"}}'),
    ], $history);
    foreach ([410, 404] as $expected) {
        try {
            $graph->request('GET', '/drives/drive/root/delta');
            Assert::fail('Expected an HTTP error');
        } catch (GraphException $error) {
            expect($error->getCode())->toBe($expected);
        }
    }
});

it('downloads within the cap and never forwards the bearer token to a signed URL', function () {
    $history = [];
    $graph = sharepoint_mock_graph([
        sharepoint_mock_token(), new Response(302, ['Location' => 'https://example.sharepoint.com/signed']),
        new Response(200, [], 'valid contents'),
        new Response(302, ['Location' => 'https://example.sharepoint.com/oversized']),
        new Response(200, [], 'more than the limit'),
        new Response(302, ['Location' => 'https://example.invalid/signed']),
    ], $history);
    $path = tempnam(sys_get_temp_dir(), 'sp-');
    try {
        $graph->download('drive', 'item', $path, 100);
        expect(file_get_contents($path))->toBe('valid contents')
            ->and($history[2]['request']->hasHeader('Authorization'))->toBeFalse();
        expect(fn() => $graph->download('drive', 'item', $path, 3))->toThrow(GraphException::class)
            ->and(is_file($path))->toBeFalse();
        expect(fn() => $graph->download('drive', 'item', $path, 100))->toThrow(GraphException::class)
            ->and($history)->toHaveCount(6);
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

it('recovers an acknowledged fragment after a lost response and preserves name conflicts on create', function () {
    $history = [];
    $session = ['uploadUrl' => 'https://example.up.1drv.com/signed'];
    $graph = sharepoint_mock_graph([
        sharepoint_mock_token(), new Response(200, [], json_encode($session)),
        new Response(416), new Response(200, [], '{"nextExpectedRanges":["3276800-3276841"]}'),
        new Response(201, [], '{"id":"created","file":{},"eTag":"rev1"}'),
    ], $history);
    $path = tempnam(sys_get_temp_dir(), 'sp-');
    try {
        $tmp = fopen($path, 'wb');
        ftruncate($tmp, 3276800 + 42);
        fclose($tmp);
        $result = $graph->upload('drive', 'parent', 'image.jpg', $path);
        $attributes = json_decode((string) $history[1]['request']->getBody(), true);
        expect($result['id'])->toBe('created')
            ->and($attributes['item']['@microsoft.graph.conflictBehavior'])->toBe('fail')
            ->and($history[2]['request']->hasHeader('Authorization'))->toBeFalse()
            ->and($history[2]['request']->getHeaderLine('Content-Range'))->toBe('bytes 0-3276799/3276842')
            ->and($history[3]['request']->getMethod())->toBe('GET')
            ->and($history[3]['request']->hasHeader('Authorization'))->toBeFalse()
            ->and($history[4]['request']->getHeaderLine('Content-Range'))->toBe('bytes 3276800-3276841/3276842');
    } finally {
        unlink($path);
    }
});

it('resolves a completed upload with missing fields by its stable item ID', function () {
    $history = [];
    $graph = sharepoint_mock_graph([
        sharepoint_mock_token(),
        new Response(200, [], '{"uploadUrl":"https://example.up.1drv.com/signed"}'),
        new Response(201, [], '{"id":"stored","file":{},"name":"fixture.jpg"}'),
        new Response(200, [], '{"id":"stored","file":{},"eTag":"confirmed-tag","cTag":"content-tag"}'),
    ], $history);
    $result = $graph->upload('drive', 'folder', 'fixture.jpg', testFixture('Images/image_1.jpg'));
    expect($result['eTag'])->toBe('confirmed-tag')
        ->and($result['cTag'])->toBe('content-tag')
        ->and($history[3]['request']->getMethod())->toBe('GET')
        ->and($history[3]['request']->getUri()->getPath())->toBe('/v1.0/drives/drive/items/stored')
        ->and($history[3]['request']->getHeaderLine('Authorization'))->toBe('Bearer mock-bearer');
});

it('sends a file above the old cap in bounded upload-session fragments', function () {
    $history = [];
    $size = SHAREPOINT_BATCH_BYTES + 1;
    $chunk_size = 10 * 320 * 1024;
    $responses = [
        sharepoint_mock_token(),
        new Response(200, [], '{"uploadUrl":"https://example.up.1drv.com/signed"}'),
    ];
    for ($start = 0; $start < $size; $start += $chunk_size) {
        $length = min($chunk_size, $size - $start);
        $end = $start + $length - 1;
        $responses[] = static function (RequestInterface $request) use ($start, $end, $size, $length): Response {
            expect($request->getHeaderLine('Content-Range'))->toBe("bytes {$start}-{$end}/{$size}")
                ->and($request->getBody()->getSize())->toBe($length);
            return $end === $size - 1
                ? new Response(201, [], '{"id":"video","file":{},"eTag":"video-tag"}')
                : new Response(202, [], json_encode(['nextExpectedRanges' => [($end + 1) . '-']]));
        };
    }
    $path = tempnam(sys_get_temp_dir(), 'sp-');
    $file = fopen($path, 'wb');
    try {
        expect(ftruncate($file, $size))->toBeTrue();
        $graph = sharepoint_mock_graph($responses, $history);
        expect($graph->upload('drive', 'folder', 'video.mp4', $path)['id'])->toBe('video');
    } finally {
        fclose($file);
        unlink($path);
    }
});

it('keeps the configurable per-file ceiling independent of the worker batch budget', function () {
    $key = 'RS_SHAREPOINT_MAX_FILE_BYTES';
    $previous = getenv($key);
    try {
        putenv($key);
        expect(sharepoint_file_limit())->toBe(8 * 1024 * 1024 * 1024);
        putenv($key . '=1073741824');
        expect(sharepoint_file_limit())->toBe(1024 * 1024 * 1024)
            ->and(SHAREPOINT_BATCH_BYTES)->toBe(256 * 1024 * 1024);
    } finally {
        putenv($previous === false ? $key : $key . '=' . $previous);
    }
});

it('rejects an upload response that identifies another file during a managed update', function () {
    $history = [];
    $graph = sharepoint_mock_graph([
        sharepoint_mock_token(),
        new Response(200, [], '{"uploadUrl":"https://example.up.1drv.com/signed"}'),
        new Response(200, [], '{"id":"unrelated","file":{},"eTag":"other-tag"}'),
    ], $history);
    $source = testFixture('Images/image_1.jpg');
    expect(fn() => $graph->upload('drive', 'folder', 'fixture.jpg', $source, 'managed', 'old-tag'))
        ->toThrow(GraphException::class)
        ->and($history)->toHaveCount(3)
        ->and($history[1]['request']->getHeaderLine('If-Match'))->toBe('old-tag');
});
