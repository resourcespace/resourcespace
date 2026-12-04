<?php

require __DIR__ . '/bootstrap.php';
mcp_json([
    'resource' => $baseurl . '/api/mcp/',
    'authorization_servers' => [$baseurl],
    'scopes_supported' => ['resources.read'],
    'bearer_methods_supported' => ['header'],
]);
