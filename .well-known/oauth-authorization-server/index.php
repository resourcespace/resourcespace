<?php

require dirname(__DIR__, 2) . '/api/mcp/bootstrap.php';
mcp_json([
    'issuer' => $baseurl,
    'authorization_response_iss_parameter_supported' => true,
    'client_id_metadata_document_supported' => $mcp_clients === [],
    'authorization_endpoint' => $baseurl . '/api/mcp/authorise.php',
    'token_endpoint' => $baseurl . '/api/mcp/token.php',
    'response_types_supported' => ['code'],
    'grant_types_supported' => ['authorization_code'],
    'code_challenge_methods_supported' => ['S256'],
    'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
    'scopes_supported' => ['resources.read'],
]);
