<?php

declare(strict_types=1);

namespace Montala\ResourceSpace\Plugins\SharePoint\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Montala\ResourceSpace\Plugins\SharePoint\GraphClient;

/** Build the production Graph client with a recorded sequence of offline HTTP responses. */
function sharepoint_mock_graph(array $responses, array &$history): GraphClient
{
    $handlers = HandlerStack::create(new MockHandler($responses));
    $handlers->push(Middleware::history($history));
    return new GraphClient(
        '11111111-1111-1111-1111-111111111111',
        '22222222-2222-2222-2222-222222222222',
        'unit-test-secret',
        new Client(['handler' => $handlers])
    );
}

/** Make an expiring token response for offline tests. */
function sharepoint_mock_token(string $token = 'mock-bearer', int $expiry = 3600): Response
{
    return new Response(200, [], json_encode(['access_token' => $token, 'expires_in' => $expiry], JSON_THROW_ON_ERROR));
}
