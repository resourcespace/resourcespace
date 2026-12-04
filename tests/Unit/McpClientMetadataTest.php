<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/include/mcp_functions.php';

it('validates public OAuth client metadata before trusting its callbacks', function (): void {
    $id = 'https://assistant.example/oauth/client.json';
    $doc = [
        'client_id' => $id,
        'client_name' => 'Assistant',
        'redirect_uris' => ['https://assistant.example/callback'],
        'token_endpoint_auth_method' => 'private_key_jwt',
        'token_endpoint_auth_methods_supported' => ['none', 'private_key_jwt'],
    ];
    expect(mcp_metadata_client($id, $doc))->toBe(['name' => 'Assistant', 'url' => $doc['redirect_uris']]);
    foreach ([
        ['client_id' => $id . 'x'], ['redirect_uris' => []], ['redirect_uris' => ['https://example.org/#fragment']],
        ['token_endpoint_auth_methods_supported' => ['private_key_jwt']], ['client_name' => []],
        ['grant_types' => ['client_credentials']], ['response_types' => ['token']],
    ] as $invalid) {
        expect(mcp_metadata_client($id, $invalid + $doc))->toBeFalse();
    }
});

it('only discovers public HTTPS client identifiers when the allowlist is empty', function (): void {
    $original = $GLOBALS['mcp_clients'] ?? null;
    try {
        $GLOBALS['mcp_clients'] = [];
        $id = 'https://assistant.example/oauth/client.json';
        expect(mcp_automatic_client($id))->toBeTrue();
        foreach (['http://assistant.example/client', 'https://127.0.0.1/client', 'https://assistant.example/',
            'https://user:pass@assistant.example/client', $id . '#fragment', 'https://assistant.example:8443/client'] as $bad) {
            expect(mcp_automatic_client($bad))->toBeFalse();
        }
        $GLOBALS['mcp_clients'] = ['manual' => ['url' => 'https://example.org/callback']];
        expect(mcp_resolve_client($id))->toBeFalse()
            ->and(mcp_resolve_client('manual'))->toBe($GLOBALS['mcp_clients']['manual']);
    } finally {
        $GLOBALS['mcp_clients'] = $original;
    }
});
