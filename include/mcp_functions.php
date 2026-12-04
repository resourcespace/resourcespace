<?php

require_once __DIR__ . '/mcp_browse_functions.php';
require_once __DIR__ . '/mcp_report_functions.php';

const MCP_GALLERY_URI = 'ui://resourcespace/gallery-v1.html';
const MCP_ATTACHMENT_LIMIT = 8 * 1024 * 1024;
const MCP_INLINE_FILE_LIMIT = 1048576;

/** Check that a configured MCP service URL uses TLS, allowing HTTP on loopback for development. */
function mcp_secure_url(string $url): bool
{
    $parts = parse_url($url);
    return ($parts['scheme'] ?? '') === 'https' || (($parts['scheme'] ?? '') === 'http'
        && in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true));
}

/**
 * Can this client ID identify a public metadata document under the current site policy?
 * @param string $id Exact OAuth client ID supplied by the client.
 * @return bool Whether an HTTPS metadata lookup is permitted.
 */
function mcp_automatic_client(string $id): bool
{
    if ($GLOBALS['mcp_clients'] !== [] || strlen($id) > 2048 || !filter_var($id, FILTER_VALIDATE_URL)
        || str_contains($id, '\\')) {
        return false;
    }
    $parts = parse_url($id);
    return ($parts['scheme'] ?? '') === 'https' && ($parts['port'] ?? 443) === 443
        && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['fragment']) && !isset($parts['query'])
        && strlen($parts['path'] ?? '') > 1
        && preg_match('/\A[a-z0-9.-]+\.[a-z]{2,63}\z/iD', $parts['host'] ?? '') === 1;
}

/**
 * Read a public HTTPS document with TLS verification and DNS pinning.
 * @param string $id Validated client metadata URL.
 * @return array|null Decoded metadata, or null for unavailable or invalid documents.
 */
function mcp_fetch_client_metadata(string $id): ?array
{
    if (!mcp_automatic_client($id)) {
        return null;
    }
    $host = parse_url($id, PHP_URL_HOST);
    $addresses = gethostbynamel($host . '.') ?: [];
    if (!$addresses) {
        return null;
    }
    foreach ($addresses as $address) {
        if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            || \Symfony\Component\HttpFoundation\IpUtils::checkIp($address, [
                '0.0.0.0/8', '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24',
                '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4',
            ])) {
            return null;
        }
    }
    $body = '';
    $curl = curl_init($id);
    curl_setopt_array($curl, [
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_RESOLVE => ["{$host}:443:{$addresses[0]}"], CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 5,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 16384) {
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    if (!curl_exec($curl) || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200
        || strtolower(trim(explode(';', (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE))[0])) !== 'application/json') {
        return null;
    }
    $document = json_decode($body, true, 16);
    return is_array($document) ? $document : null;
}

/**
 * Validate a fetched public client's identity, callbacks and supported OAuth flow.
 * @param string $id Requested HTTPS client identifier.
 * @param array $doc Decoded client metadata.
 * @return array|false Client settings in ResourceSpace format, or false on invalid metadata.
 */
function mcp_metadata_client(string $id, array $doc): array|false
{
    $methods = $doc['token_endpoint_auth_methods_supported'] ?? [$doc['token_endpoint_auth_method'] ?? 'none'];
    $urls = $doc['redirect_uris'] ?? [];
    if (($doc['client_id'] ?? null) !== $id || !is_string($doc['client_name'] ?? null)
        || trim($doc['client_name']) === '' || strlen($doc['client_name']) > 200
        || !is_array($urls) || !array_is_list($urls) || !$urls
        || !is_array($methods) || !in_array('none', $methods, true)) {
        return false;
    }
    foreach (['grant_types' => 'authorization_code', 'response_types' => 'code'] as $key => $required) {
        if (isset($doc[$key]) && (!is_array($doc[$key]) || !in_array($required, $doc[$key], true))) {
            return false;
        }
    }
    foreach ($urls as $url) {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL) || !mcp_secure_url($url)
            || str_contains($url, '\\') || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_FRAGMENT) !== null) {
            return false;
        }
    }
    return ['name' => $doc['client_name'], 'url' => $urls];
}

/**
 * Resolve a manual registration or fetch public client metadata once per request.
 * @param string $id Exact client identifier.
 * @return array|false Settings with registered callbacks, or false for unsupported clients.
 */
function mcp_resolve_client(string $id): array|false
{
    if (!mcp_automatic_client($id)) {
        return $GLOBALS['mcp_clients'][$id] ?? false;
    }
    static $resolved = [];
    if (!array_key_exists($id, $resolved)) {
        $resolved[$id] = mcp_metadata_client($id, mcp_fetch_client_metadata($id) ?? []);
    }
    return $resolved[$id];
}

/** Send an OAuth or MCP JSON response with the given HTTP status and finish the request. */
function mcp_json(array $response, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($response, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

/** Validate the OAuth request and resolve its exact registered callback before displaying consent. */
function mcp_authorisation_request(array $query): array|false
{
    foreach (['client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'resource'] as $key) {
        if (!is_string($query[$key] ?? null)) {
            return false;
        }
    }
    $client = get_api_session_destination($query['client_id'], $query['redirect_uri'], true);
    if (!$client || $query['redirect_uri'] !== $client['url'] || $query['response_type'] !== 'code'
        || $query['code_challenge_method'] !== 'S256' || !preg_match('/\A[\w-]{43}\z/D', $query['code_challenge'])
        || ($query['scope'] ?? 'resources.read') !== 'resources.read' || $query['resource'] !== $GLOBALS['baseurl'] . '/api/mcp/'
        || !is_string($query['state'] ?? '') || strlen($query['state'] ?? '') > 1024) {
        return false;
    }
    return ['name' => $client['name'] ?? $query['client_id']] + $query;
}

/** Complete approved or declined browser consent, returning only a single-use code through the browser. */
function mcp_consent_redirect(array $request, int $user, #[\SensitiveParameter] string $session, bool $allow): never
{
    $code = $allow && $session !== '' ? create_api_session_code(
        $user, $request['client_id'], $request['redirect_uri'], $request['code_challenge'], $session, true
    ) : false;
    $params = $code === false ? ['error' => 'access_denied'] : ['code' => $code];
    $params['iss'] = $GLOBALS['baseurl'];
    if (isset($request['state'])) {
        $params['state'] = $request['state'];
    }
    $uri = $request['redirect_uri'];
    header('Referrer-Policy: no-referrer');
    header('Location: ' . $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query($params), true, 303);
    exit;
}

/** Exchange a PKCE code for an opaque, audience-bound access token. Only its hash is stored. */
function mcp_exchange_token(#[\SensitiveParameter] array $post): never
{
    $id = $post['client_id'] ?? '';
    $secret = $post['client_secret'] ?? null;
    if (isset($_SERVER['PHP_AUTH_USER'])) {
        if ($secret !== null || ($id !== '' && $id !== $_SERVER['PHP_AUTH_USER'])) {
            mcp_json(['error' => 'invalid_client'], 401);
        }
        $id = urldecode($_SERVER['PHP_AUTH_USER']);
        $secret = urldecode($_SERVER['PHP_AUTH_PW'] ?? '');
    }
    $client = is_string($id) ? ($GLOBALS['mcp_clients'][$id] ?? null) : null;
    $automatic = is_string($id) && mcp_automatic_client($id);
    if ((!is_array($client) && !$automatic) || (isset($post['client_assertion']) || isset($post['client_assertion_type']))
        || (isset($client['secret_hash'])
        ? !is_string($secret) || !password_verify($secret, $client['secret_hash'])
        : $secret !== null)) {
        mcp_json(['error' => 'invalid_client'], 401);
    }
    if (($post['grant_type'] ?? '') !== 'authorization_code') {
        mcp_json(['error' => 'unsupported_grant_type'], 400);
    }
    if (($post['resource'] ?? '') !== $GLOBALS['baseurl'] . '/api/mcp/') {
        mcp_json(['error' => 'invalid_target'], 400);
    }
    foreach (['code', 'code_verifier', 'redirect_uri'] as $key) {
        if (!is_string($post[$key] ?? null)) {
            mcp_json(['error' => 'invalid_request'], 400);
        }
    }
    $owner = redeem_api_session_code($id, $post['code'], $post['code_verifier'], $post['redirect_uri'], true);
    if (!$owner) {
        mcp_json(['error' => 'invalid_grant'], 400);
    }
    $token = bin2hex(random_bytes(32));
    ps_query('DELETE FROM mcp_access_token WHERE expires <= UNIX_TIMESTAMP()');
    ps_query(
        'INSERT INTO mcp_access_token (token_hash, user, client_id, session_hash, expires)
         VALUES (?, ?, ?, ?, UNIX_TIMESTAMP() + 3600)',
        ['s', hash('sha256', $post['resource'] . ':' . $token), 'i', $owner['user'], 's', $id, 's', $owner['session_hash']]
    );
    mcp_json(['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => 3600, 'scope' => 'resources.read']);
}

/** Authenticate the MCP bearer token and apply the owner's current permissions for this request. */
function mcp_authenticate(int|string|null $tool_call_id = null): void
{
    $uri = $GLOBALS['baseurl'] . '/api/mcp/';
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($auth === '' && function_exists('getallheaders')) {
        $headers = array_change_key_case(getallheaders(), CASE_LOWER);
        $auth = $headers['authorization'] ?? '';
    }
    if (preg_match('/\ABearer ([a-f0-9]{64})\z/i', $auth, $matches)) {
        $rows = ps_query(
            'SELECT user, client_id, session_hash FROM mcp_access_token WHERE token_hash = ? AND expires > UNIX_TIMESTAMP()',
            ['s', hash('sha256', $uri . ':' . $matches[1])], '', -1, true, 0
        );
        $grant = $rows[0] ?? null;
        if ($grant && (isset($GLOBALS['mcp_clients'][$grant['client_id']]) || mcp_automatic_client($grant['client_id']))) {
            $owner = get_api_session_code_user((int) $grant['user']);
            if ($owner && hash_equals($grant['session_hash'], hash('sha256', $owner['session']))) {
                $user = get_user($owner['ref']);
                if ($user && is_approved_user($user) && setup_user($user)) {
                    $restriction = $user['ip_restrict_user'] ?: $user['ip_restrict_group'];
                    if (empty($restriction) || (!hook('iprestrict') && ip_matches(get_ip(), $restriction))) {
                        // Older group filters can trigger automatic permission migrations during a read.
                        foreach (['usersearchfilter', 'usereditfilter', 'userderestrictfilter'] as $setting) {
                            $filter = trim((string) ($GLOBALS[$setting] ?? ''));
                            if ($filter !== '' && !is_numeric($filter)) {
                                $message = 'Ask an administrator to migrate the legacy group filter before using MCP.';
                                if ($tool_call_id !== null) {
                                    mcp_tool_error($tool_call_id, $message);
                                }
                                mcp_json(['error' => $message], 403);
                            }
                        }
                        return;
                    }
                }
            }
        }
    }
    $challenge = 'Bearer resource_metadata="' . $uri . 'metadata.php", scope="resources.read"';
    if ($auth !== '') {
        $challenge .= ', error="invalid_token"';
    }
    debug($auth === '' ? 'MCP: No bearer credential received.' : 'MCP: Bearer credential rejected.');
    header('WWW-Authenticate: ' . $challenge);
    if ($tool_call_id !== null) {
        mcp_json(['jsonrpc' => '2.0', 'id' => $tool_call_id, 'result' => [
            'isError' => true,
            '_meta' => ['mcp/www_authenticate' => [$challenge]],
            'content' => [['type' => 'text', 'text' => 'Sign in to ResourceSpace to use this tool.']],
        ]], 401);
    }
    mcp_json(['error' => 'invalid_token'], 401);
}

/** Describe the complete read-only MCP tool surface. Schemas also drive server-side validation. */
function mcp_tools(): array
{
    $ref = ['type' => 'integer', 'minimum' => 1, 'maximum' => 2147483647];
    $definitions = [
        'search_resources' => [
            'Search accessible assets by keyword, multiple terms (dog beach), quoted phrase ("summer holiday"), field shorthand (caption:beach), or a special search such as !collection123. An empty query browses resources. Use resource_type and workflow_state IDs, date_from/date_to (YYYY-MM-DD), order_by and sort for structured searches. Use mode=schema for resource types, add resource_type for visible fields, then field for paged fixed-list options. Filter with a resource_type and option ID, orientation or inclusive metadata dates. Rights are recorded metadata, not a grant of permission.',
            ['mode' => ['type' => 'string', 'enum' => ['search', 'schema']],
             'metadata_fields' => ['type' => 'array', 'items' => $ref, 'maxItems' => 25],
             'workflow_state' => ['type' => 'integer', 'minimum' => -2147483648, 'maximum' => 2147483647],
             'order_by' => ['type' => 'string', 'enum' => ['relevance', 'resourceid', 'date', 'title', 'modified', 'popularity', 'extension', 'resourcetype']],
             'sort' => ['type' => 'string', 'enum' => ['asc', 'desc']],
             'resource_type' => $ref, 'field' => $ref, 'option' => $ref,
             'orientation' => ['type' => 'string', 'enum' => ['landscape', 'portrait', 'square']],
             'date_from' => ['type' => 'string', 'maxLength' => 10],
             'date_to' => ['type' => 'string', 'maxLength' => 10],
             'query' => ['type' => 'string', 'maxLength' => 2048],
             'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 2147483647],
             'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]], [],
        ],
        'get_resource' => ['View metadata and alternatives. Request preview=screen to inspect a stored preview without downloading the original.', ['ref' => $ref, 'preview' => ['type' => 'string', 'enum' => ['screen']],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 2147483647],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]], ['ref']],
        'download_resource' => [
            'Retrieve an original file or its alternative. Small files are embedded. Large files have an authenticated download URL.',
            ['ref' => $ref, 'alternative' => $ref, 'delivery' => ['type' => 'string', 'enum' => ['attachment']]], ['ref'],
        ],
    ];
    $tools = [];
    $security_schemes = [['type' => 'oauth2', 'scopes' => ['resources.read']]];
    $descriptions = [
        'mode' => 'Search assets or discover the site schema.',
        'metadata_fields' => 'Up to 25 additional metadata field IDs from schema discovery.',
        'query' => 'ResourceSpace search expression, or an option name fragment when discovering a field.',
        'ref' => 'Resource reference returned by search_resources.',
        'field' => 'Fixed-list field ID from schema discovery. Supply its resource_type.',
        'resource_type' => 'Resource type ID from schema discovery.',
        'option' => 'Active option ID belonging to field.',
        'orientation' => 'Orientation of the original image.',
        'workflow_state' => 'Workflow state ID, subject to the user’s search permissions.',
        'order_by' => 'Sort key. Defaults to relevance.',
        'sort' => 'Sort direction. Defaults to descending.',
        'date_from' => 'Inclusive lower bound for the configured search date (YYYY-MM-DD).',
        'date_to' => 'Inclusive upper bound for the configured search date (YYYY-MM-DD).',
        'offset' => 'Zero-based first result or schema entry. Defaults to zero.',
        'limit' => 'Maximum entries per page. Defaults to 25.',
        'preview' => 'Request a viewable screen preview for visual analysis.',
        'alternative' => 'Alternative file ID from get_resource. Omit for the original.',
        'delivery' => 'Widget attachment transfer. Omit for normal MCP downloads.',
    ];
    $array = ['type' => 'array', 'items' => ['type' => 'object']];
    $outputs = [
        'search_resources' => ['total' => ['type' => 'integer'], 'resources' => $array, 'fields' => $array,
            'resource_types' => $array, 'workflow_states' => $array, 'options' => $array, 'field' => $ref],
        'get_resource' => ['ref' => $ref, 'resource_type' => $ref, 'metadata' => $array, 'alternatives' => $array],
        'download_resource' => ['ref' => $ref, 'alternative' => ['type' => 'integer'], 'uri' => ['type' => 'string'],
            'name' => ['type' => 'string'], 'size' => ['type' => 'integer'], 'mimeType' => ['type' => 'string']],
    ];
    $string = ['type' => 'string'];
    $integer = ['type' => 'integer'];
    $field_values = ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
        'field' => $integer, 'label' => $string, 'value' => $string,
    ]]];
    $outputs['get_resource']['metadata_total'] = $integer;
    $outputs['get_resource']['alternatives_total'] = $integer;
    $outputs['get_resource']['metadata']['items']['properties'] = ['field' => $integer, 'title' => $string, 'value' => $string];
    $outputs['download_resource']['resource_url'] = $string;
    $outputs['download_resource']['attachment_limit'] = $integer;
    $outputs['search_resources']['resources']['items']['properties'] = [
        'ref' => $integer, 'resource_type' => $integer, 'resource_type_name' => $string,
        'file_extension' => ['type' => ['string', 'null']], 'title' => $string,
        'thumbnail_fields' => $field_values, 'metadata' => $field_values, 'rights' => $field_values,
        'width' => $integer, 'height' => $integer, 'orientation' => $string,
        'duration' => $string + ['description' => 'Duration in the format recorded by the installation.'],
        'url' => $string, 'preview_url' => $string + ['description' => 'An authenticated preview endpoint.'],
        'access' => $integer + ['description' => 'Effective ResourceSpace access level.'],
        'workflow_state' => $integer, 'thumbnail_content_index' => $integer,
    ];
    $search_params = $definitions['search_resources'][1];
    $extra_inputs = $search_params + ['ref' => $ref, 'collection' => $ref, 'parent' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 2147483647],
        'size' => ['type' => 'string', 'enum' => ['thumbnail', 'screen']]];
    $extra_descriptions = [
        'collection' => 'Accessible collection reference.',
        'parent' => 'Parent reference. Zero selects the root. Omit in option discovery to search every level.',
        'size' => 'Use screen (default) for analysis or thumbnail for a smaller result.',
        'group_by' => 'Aggregate using the specified grouping.',
        'sort_by' => 'Order by resource frequency or by display value.',
    ];
    foreach (mcp_extended_tools() as $name => [$description, $keys, $required, $output, $enums]) {
        $properties = array_intersect_key($extra_inputs, array_flip($keys));
        foreach ($enums as $key => $choices) {
            $properties[$key] = ['type' => 'string', 'enum' => $choices];
        }
        $definitions[$name] = [$description, $properties, $required];
        $outputs[$name] = $output;
    }
    foreach (['get_related_resources', 'get_collection_resources'] as $name) {
        $outputs[$name]['resources'] = $outputs['search_resources']['resources'];
    }
    $field_info = ['ref' => $integer, 'title' => $string, 'shortname' => ['type' => ['string', 'null']],
        'type_id' => $integer, 'type' => $string, 'resource_types' => ['type' => 'array', 'items' => $integer]];
    foreach (['required', 'searchable', 'hierarchical', 'multiple', 'predefined_options', 'options_available', 'global'] as $flag) {
        $field_info[$flag] = ['type' => 'boolean'];
    }
    $outputs['get_resource_type_fields']['fields']['items']['properties'] = $field_info;
    $outputs['get_resource_types']['resource_types']['items']['properties'] = ['ref' => $integer, 'name' => $string];
    $outputs['get_field_options']['options']['items']['properties'] = [
        'ref' => $integer, 'name' => $string, 'parent' => ['type' => ['integer', 'null']],
    ];
    foreach (['search_collections', 'get_featured_collections'] as $name) {
        $outputs[$name]['collections']['items']['properties'] = [
            'ref' => $integer, 'name' => $string, 'resource_count' => $integer, 'type' => $integer,
            'parent' => ['type' => ['integer', 'null']], 'description' => ['type' => ['string', 'null']],
        ];
    }
    $outputs['get_resource_comments']['comments']['items']['properties'] = ['ref' => $integer, 'created' => $string, 'body' => $string];
    $outputs['get_resource_log']['events']['items']['properties'] = ['date' => $string, 'type' => $string, 'action' => $string];
    $outputs['get_field_statistics']['percentage_populated'] = ['type' => ['number', 'null']];
    $outputs['get_field_value_counts']['values']['items']['properties'] = ['value' => $string, 'resources' => $integer];
    $group_value = ['type' => ['string', 'integer']];
    $outputs['get_resource_counts']['groups']['items']['properties'] = ['value' => $group_value, 'count' => $integer];
    $outputs['get_download_statistics']['groups']['items']['properties'] = ['value' => $group_value, 'downloads' => $integer];
    $outputs['find_duplicate_resources']['groups']['items']['properties'] = [
        'basis' => $string, 'count' => $integer, 'resources' => $outputs['search_resources']['resources'],
    ];
    $descriptions += $extra_descriptions;
    $outputs['get_resource']['creation_date'] = ['type' => ['string', 'null'], 'description' => 'Stored installation date and time.'];
    $outputs['get_resource']['created_by'] = $string + ['description' => 'Visible contributor display name.'];
    foreach ($definitions as $name => [$description, $properties, $required]) {
        foreach (array_keys($properties) as $key) {
            $properties[$key]['description'] = $descriptions[$key];
            if (in_array($name, ['get_resource_usage', 'get_resource_log', 'get_download_statistics'])
                && in_array($key, ['date_from', 'date_to'])) {
                $properties[$key]['description'] = 'Inclusive event date boundary (YYYY-MM-DD).';
            }
        }
        $tools[$name] = [
            'outputSchema' => ['type' => 'object', 'properties' => $outputs[$name]],
            'name' => $name, 'description' => $description,
            'inputSchema' => ['type' => 'object', 'properties' => $properties ?: (object) [], 'required' => $required, 'additionalProperties' => false],
            'securitySchemes' => $security_schemes,
            '_meta' => ['securitySchemes' => $security_schemes],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'openWorldHint' => false],
        ];
    }
    foreach (['search_resources', 'download_resource'] as $name) {
        $tools[$name]['_meta']['ui'] = ['resourceUri' => MCP_GALLERY_URI, 'visibility' => ['model', 'app']];
        $tools[$name]['_meta']['openai/widgetAccessible'] = true;
        $tools[$name]['_meta']['openai/outputTemplate'] = MCP_GALLERY_URI;
    }
    return $tools;
}

/** Check the arguments accepted by the tools against the published schema. */
function mcp_valid_arguments(array $schema, array $args): bool
{
    if (array_diff_key($args, (array) $schema['properties']) || array_diff($schema['required'], array_keys($args))) {
        return false;
    }
    foreach ($args as $key => $value) {
        $rule = $schema['properties'][$key];
        if ($rule['type'] === 'array') {
            if (!is_array($value) || count($value) > $rule['maxItems']) {
                return false;
            }
            foreach ($value as $id) {
                if (!is_int($id) || $id < 1 || $id > 2147483647) {
                    return false;
                }
            }
            continue;
        }
        if (
            $rule['type'] === 'integer' ? !is_int($value) || $value < $rule['minimum'] || $value > $rule['maximum']
            : !is_string($value) || mb_strlen($value) > ($rule['maxLength'] ?? 2048) || (isset($rule['enum']) && !in_array($value, $rule['enum'], true))
        ) {
            return false;
        }
    }
    return true;
}

/** Format an existing API value for both structured and text-only tool clients. */
function mcp_result(array $data): array
{
    return ['structuredContent' => $data, 'content' => [
        ['type' => 'text', 'text' => json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES)],
    ]];
}

/** Get a visible resource in its resource-type configuration, or reject inaccessible and nonexistent references alike. */
function mcp_visible_resource(int $ref): array
{
    $row = get_resource_data($ref);
    if (!$row || checkperm('T' . $row['resource_type'])) {
        throw new DomainException('Resource unavailable.');
    }
    resource_type_config_override($row['resource_type']);
    if (!in_array((int) get_resource_access($ref), [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true)) {
        throw new DomainException('Resource unavailable.');
    }
    $visible = do_search('!list' . $ref, fetchrows: [0, 1], stats_logging: false);
    if (!is_array($visible) || !in_array($ref, array_column($visible['data'] ?? [], 'ref'))) {
        throw new DomainException('Resource unavailable.');
    }
    return $row;
}

/**
 * Read a stored thumbnail through the search preview permission and watermark checks.
 * @param array $row Search result for the current user.
 * @param bool $screen Prefer the configured screen preview over the thumbnail.
 * @return array|null MCP image block, or null when no suitable thumbnail is available.
 */
function mcp_preview_image(array $row, bool $screen = false): ?array
{
    global $access, $use_error_exception;

    if (isset($row['thm_url']) || checkperm('T' . $row['resource_type'])) {
        return null;
    }
    resource_type_config_override($row['resource_type']);
    $access = get_resource_access($row['ref']);
    if (!in_array((int) $access, [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true)) {
        return null;
    }
    $preview = get_resource_preview($row, $screen ? ['pre', 'thm'] : ['thm'], (int) $access, try_pulled_resource: false);
    if (empty($preview['path']) || !is_readable($preview['path'])) {
        return null;
    }

    // Bound the response even if a site has unusually large thumbnail files.
    $max_bytes = $screen ? 2 * 1024 * 1024 : 128 * 1024;
    $previous = $use_error_exception ?? false;
    $use_error_exception = true;
    try {
        $bytes = file_get_contents($preview['path'], false, null, 0, $max_bytes + 1);
        if ($bytes === false || $bytes === '' || strlen($bytes) > $max_bytes) {
            return null;
        }
        $mime = getimagesizefromstring($bytes)['mime'] ?? '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            return null;
        }
        return ['type' => 'image', 'mimeType' => $mime, 'data' => base64_encode($bytes)];
    } catch (Exception $e) {
        debug('MCP: Unable to read thumbnail for resource ' . (int) $row['ref']);
        return null;
    } finally {
        $use_error_exception = $previous;
    }
}

/**
 * Describe searchable metadata for one accessible resource type.
 * @param int $type Resource type reference.
 * @return array Visible fields keyed by reference, including their option discovery policy.
 */
function mcp_search_fields(int $type): array
{
    resource_type_config_override($type);
    $fields = [];
    foreach (get_resource_type_fields((string) $type) as $field) {
        $id = (int) $field['ref'];
        if (!metadata_field_view_access($id) || !$field['display_field']) {
            continue;
        }
        $fields[$id] = [
            'ref' => $id, 'title' => lang_or_i18n_get_translated($field['title'], 'fieldtitle-'),
            'required' => (bool) $field['required'], 'searchable' => (bool) $field['keywords_index'] && !empty($field['name']),
            'global' => (bool) $field['global'], 'help' => i18n_get_translated((string) $field['help_text']),
            'hierarchical' => (int) $field['type'] === FIELD_TYPE_CATEGORY_TREE,
            'multiple' => in_array($field['type'], [FIELD_TYPE_CHECK_BOX_LIST, FIELD_TYPE_CATEGORY_TREE, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST]),
            'predefined_options' => in_array($field['type'], $GLOBALS['FIXED_LIST_FIELD_TYPES']),
            'search_syntax' => $field['name'] && $field['keywords_index'] ? $field['name'] . ':value' : null,
            'shortname' => $field['name'], 'type_id' => (int) $field['type'],
            'type' => $GLOBALS['lang'][$GLOBALS['field_types'][$field['type']]] ?? (string) $field['type'],
            'options_available' => $field['advanced_search'] && !$field['hide_when_restricted']
                && in_array($field['type'], $GLOBALS['FIXED_LIST_FIELD_TYPES'])
                && ($GLOBALS['mcp_search_filter_fields'] === null || in_array($id, $GLOBALS['mcp_search_filter_fields'])),
        ];
    }
    return $fields;
}

/**
 * Page through visible schema entries or the active vocabulary of an authorised field.
 * @param array $types Accessible resource type names keyed by ID.
 * @param array $states Accessible workflow names keyed by ID.
 * @param array $fields Viewable field definitions for the requested type.
 * @param int $offset First entry to return.
 * @param int $limit Maximum entries per list.
 * @return array MCP structured result.
 */
function mcp_search_schema(array $types, array $states, array $fields, int $offset, int $limit): array
{
    $catalogue = [];
    foreach ($types as $id => $label) {
        $catalogue[] = ['ref' => (int) $id, 'name' => $label];
    }
    $workflow = [];
    foreach ($states as $id => $label) {
        $workflow[] = ['ref' => (int) $id, 'name' => $label];
    }
    return mcp_result([
        'resource_types' => array_slice($catalogue, $offset, $limit),
        'fields' => array_slice(array_values($fields), $offset, $limit),
        'workflow_states' => array_slice($workflow, $offset, $limit),
    ]);
}

/**
 * Build the native search expression from validated, permission-scoped filters.
 * @param array $args Search arguments.
 * @param int|null $field Authorised vocabulary field.
 * @param string $query Native ResourceSpace search.
 * @return string Search expression suitable for api_do_search().
 * @throws DomainException When a filter is unavailable or incompatible.
 */
function mcp_search_expression(array $args, ?int $field, string $query): string
{
    if (isset($args['option']) || $field !== null) {
        $node = [];
        if (
            !$field || !isset($args['option']) || !get_node($args['option'], $node)
            || (int) $node['resource_type_field'] !== $field || !$node['active']
        ) {
            throw new DomainException('Invalid option for the selected filter field.');
        }
    }
    $terms = $query === '' ? [] : [$query];
    if (isset($args['option'])) {
        $terms[] = NODE_TOKEN_PREFIX . $args['option'];
    }
    $range = '';
    foreach (['date_from' => 'start', 'date_to' => 'end'] as $key => $prefix) {
        if (isset($args[$key])) {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $args[$key])
                ? DateTimeImmutable::createFromFormat('!Y-m-d', $args[$key]) : false;
            if (!$date || $date->format('Y-m-d') !== $args[$key] || !metadata_field_view_access($GLOBALS['date_field'])) {
                throw new DomainException('Invalid or unavailable metadata date.');
            }
            $range .= $prefix . $args[$key];
        }
    }
    if ($range !== '') {
        $date_field = get_resource_type_field($GLOBALS['date_field']);
        if (
            !$date_field || !$date_field['name'] || !$date_field['active'] || $date_field['hide_when_restricted']
            || !in_array($date_field['type'], $GLOBALS['DATE_FIELD_TYPES'])
        ) {
            throw new DomainException('Metadata date filtering is unavailable on this site.');
        }
        $terms[] = $date_field['name'] . ':range' . $range;
    }
    if (isset($args['date_from'], $args['date_to']) && $args['date_from'] > $args['date_to']) {
        throw new DomainException('The end date precedes the start date.');
    }
    if (str_starts_with(ltrim($query), '!') && (count($terms) > 1 || isset($args['orientation']))) {
        throw new DomainException('Use keywords with structured filters.');
    }
    $search = implode(', ', $terms);
    if (isset($args['orientation'])) {
        $search = '!propertiesorientation:' . $args['orientation'] . ';wmin:1;hmin:1' . ($search === '' ? '' : ' ,' . $search);
    }
    if (
        isset($args['workflow_state']) && ($GLOBALS['search_all_workflow_states'] || !empty($GLOBALS['archive_standard'])
        || str_starts_with(ltrim($query), '!'))
    ) {
        throw new DomainException('Explicit workflow filtering is unavailable in this search context.');
    }
    return $search;
}

/**
 * Search as the authenticated user and attach labelled thumbnails for the first five results.
 * @param array $args Validated search query and pagination arguments.
 * @return array MCP tool result containing structured matches and available image blocks.
 */
function mcp_search(array $args): array
{
    $limit = $args['limit'] ?? 25;
    $offset = $args['offset'] ?? 0;
    $GLOBALS['pagename'] = 'search';
    foreach ($GLOBALS['plugins'] as $plugin) {
        register_plugin($plugin);
    }
    $type = $args['resource_type'] ?? 0;
    $query = $args['query'] ?? '';
    $types = array_column(get_resource_types(), 'name', 'ref');
    if (!checkperm('s') || ($type && !isset($types[$type]))) {
        throw new DomainException('Search unavailable.');
    }
    $discover = ($args['mode'] ?? '') === 'schema';
    $fields = $type && ($discover || isset($args['field'])) ? mcp_search_fields($type) : [];
    $field = $args['field'] ?? null;
    if ($field !== null && empty($fields[$field]['options_available'])) {
        throw new DomainException('Select an available resource type and filter field.');
    }
    $states = array_filter(get_workflow_state_names(), static fn ($id) => !checkperm('z' . $id), ARRAY_FILTER_USE_KEY);
    if (isset($args['workflow_state']) && !array_key_exists($args['workflow_state'], $states)) {
        throw new DomainException('Choose an available workflow state from schema discovery.');
    }
    if ($discover) {
        if ($field !== null) {
            return mcp_field_options($args);
        }
        return mcp_search_schema($types, $states, $fields, $offset, $limit);
    }
    mcp_check_search_source($query);
    $search = mcp_search_expression($args, $field, $query);
    $results = mcp_native_search(
        $search,
        (string) ($type ?: ''),
        $args['order_by'] ?? 'relevance',
        $args['workflow_state'] ?? 0,
        $offset,
        $limit,
        $args['sort'] ?? 'desc'
    );
    $rows = array_slice($results['data'] ?? [], 0, $limit);
    if (!$rows) {
        return mcp_result(['total' => (int) ($results['total'] ?? 0), 'resources' => []]);
    }
    return mcp_search_page($rows, (int) $results['total'], $args['metadata_fields'] ?? []);
}

/**
 * Render a page of permission-filtered search rows, with optional inline thumbnails.
 * @param array $rows Native search results.
 * @param int $total Accessible matches before pagination.
 * @param array $requested Additional field references.
 * @param bool $images Include preview image content for interactive searches.
 * @return array Structured and textual MCP result.
 */
function mcp_search_page(array $rows, int $total, array $requested = [], bool $images = true): array
{
    $items = [];
    $thumbnails = [];
    $types = array_column(get_resource_types(), 'name', 'ref');
    if (!$rows) {
        return mcp_result(['total' => $total, 'resources' => []]);
    }
    $refs = array_column($rows, 'ref');
    $dimensions = array_column(ps_query(
        'SELECT resource, width, height FROM resource_dimensions WHERE preview_size IS NULL
         AND resource IN (' . ps_param_insert(count($refs)) . ')',
        ps_param_fill($refs, 'i')
    ), null, 'resource');
    $definitions = array_column(get_resource_type_fields(), null, 'ref');
    $field_types = get_resource_type_field_resource_types(array_values($definitions));
    $duration_fields = [];
    foreach ($definitions as $id => $definition) {
        if (strcasecmp(trim((string) $definition['exiftool_field']), 'duration') === 0) {
            $duration_fields[] = $id;
        }
    }
    $field_ids = [];
    foreach (array_unique(array_column($rows, 'resource_type')) as $resource_type) {
        resource_type_config_override($resource_type);
        $field_ids = array_merge(
            $field_ids,
            $requested,
            $GLOBALS['thumbs_display_fields'],
            $GLOBALS['mcp_rights_fields'],
            [$GLOBALS['view_title_field'], $GLOBALS['metadata_template_title_field'] ?? null],
            $GLOBALS['mcp_duration_field'] ? [$GLOBALS['mcp_duration_field']] : $duration_fields
        );
    }
    $field_ids = array_unique(array_filter($field_ids));
    $values = $field_ids ? get_resource_nodes_batch($refs, $field_ids, true, SORT_ASC) : [];
    foreach ($rows as $index => $row) {
        $ref = (int) $row['ref'];
        $item = ['ref' => $ref, 'resource_type' => (int) $row['resource_type'], 'file_extension' => $row['file_extension']];
        $item['resource_type_name'] = $types[$row['resource_type']] ?? '';
        $item['workflow_state'] = (int) $row['archive'];
        $item['url'] = generateURL($GLOBALS['baseurl'] . '/pages/view.php', ['ref' => $ref]);
        resource_type_config_override($row['resource_type']);
        $access = (int) get_resource_access($row);
        $item['access'] = $access;
        if (!checkperm('T' . $row['resource_type']) && in_array($access, [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true)) {
            foreach ($values[$ref] ?? [] as $id => $nodes) {
                $info = $definitions[$id] ?? null;
                if (
                    !$info || !$info['active'] || !metadata_field_view_access($id)
                    || (!$info['global'] && !in_array($row['resource_type'], $field_types[$id] ?? []))
                    || ($access === RESOURCE_ACCESS_RESTRICTED && $info['hide_when_restricted'])
                ) {
                    continue;
                }
                $value = implode(', ', array_map('i18n_get_translated', array_column($nodes, 'name')));
                $title_field = ($row['resource_type'] == ($GLOBALS['metadata_template_resource_type'] ?? null))
                    ? ($GLOBALS['metadata_template_title_field'] ?? $GLOBALS['view_title_field']) : $GLOBALS['view_title_field'];
                if ($id == $title_field) {
                    $item['title'] = $value;
                }
                $entry = ['field' => $id, 'label' => lang_or_i18n_get_translated($info['title'], 'fieldtitle-'), 'value' => $value];
                if (in_array($id, $GLOBALS['thumbs_display_fields'])) {
                    $item['thumbnail_fields'][] = $entry;
                }
                if ($info['display_field'] && in_array($id, $requested)) {
                    $item['metadata'][] = $entry;
                }
                if (
                    $info['display_field'] && ($GLOBALS['mcp_duration_field']
                    ? $id == $GLOBALS['mcp_duration_field'] : in_array($id, $duration_fields))
                ) {
                    $item['duration'] = $value;
                }
                if ($info['display_field'] && in_array($id, $GLOBALS['mcp_rights_fields'])) {
                    $item['rights'][] = $entry;
                }
            }
            $width = (int) ($dimensions[$ref]['width'] ?? 0);
            $height = (int) ($dimensions[$ref]['height'] ?? 0);
            if ($width > 0 && $height > 0) {
                $item += ['width' => $width, 'height' => $height, 'orientation' => match ($width <=> $height) {
                    -1 => 'portrait', 0 => 'square', 1 => 'landscape'
                }];
            }
            if (!empty($row['has_image']) && !isset($row['thm_url'])) {
                $item['preview_url'] = generateURL($GLOBALS['baseurl'] . '/api/mcp/file.php', ['ref' => $ref, 'preview' => 'screen']);
            }
        }
        $items[] = $item;
        if ($images && $index < 5) {
            $image = mcp_preview_image($row);
            if ($image !== null) {
                $thumbnails[] = ['type' => 'text', 'text' => 'Thumbnail for resource ' . (int) $row['ref']];
                $items[$index]['thumbnail_content_index'] = count($thumbnails) + 1;
                $thumbnails[] = $image;
            }
        }
    }
    $result = mcp_result(['total' => $total, 'resources' => $items]);
    $result['content'] = array_merge($result['content'], $thumbnails);
    return $result;
}

/** Return viewable metadata and the alternative IDs belonging to this resource. */
function mcp_get_resource(int $ref, int $offset = 0, ?int $limit = null): array
{
    $row = mcp_visible_resource($ref);
    $restricted = (int) get_resource_access($ref) === RESOURCE_ACCESS_RESTRICTED;
    $fields = [];
    foreach (get_resource_field_data($ref) ?: [] as $field) {
        if (
            (!$field['display_field'] && (int) $field['fref'] !== (int) $GLOBALS['view_title_field'])
            || ($restricted && $field['hide_when_restricted'])
        ) {
            continue;
        }
        $fields[] = ['field' => (int) $field['fref'], 'title' => $field['title'], 'value' => $field['value'] ?? ''];
    }
    $alternatives = [];
    foreach (api_get_alternative_files($ref) ?: [] as $alt) {
        $alternatives[] = array_intersect_key($alt, array_flip(['ref', 'name', 'description', 'file_extension', 'file_size']));
    }
    $properties = ['creation_date' => $row['creation_date']];
    if ($GLOBALS['show_contributed_by'] && !empty($row['created_by'])) {
        $creator = get_user($row['created_by']);
        if (!empty($creator['fullname'])) {
            $properties['created_by'] = $creator['fullname'];
        }
    }
    return $properties + ['ref' => $ref, 'resource_type' => (int) $row['resource_type'], 'metadata_total' => count($fields),
        'alternatives_total' => count($alternatives), 'metadata' => array_slice($fields, $offset, $limit),
        'alternatives' => array_slice($alternatives, $offset, $limit)];
}

/** Prepare only server-selected inputs for the normal download pipeline, including current policy and plugin hooks. */
function mcp_prepare_download(int $ref, int $alternative): void
{
    $GLOBALS['pagename'] = 'download';
    foreach ($GLOBALS['plugins'] as $plugin) {
        register_plugin($plugin);
    }
    $row = mcp_visible_resource($ref);
    if (!resource_download_allowed($ref, '', $row['resource_type'], $alternative)) {
        throw new DomainException('File unavailable.');
    }
    if ($alternative !== -1) {
        $alternatives = array_column(api_get_alternative_files($ref) ?: [], null, 'ref');
        $row = $alternatives[$alternative] ?? null;
        if (!$row) {
            throw new DomainException('File unavailable.');
        }
    }
    // MCP cannot accept terms or supply usage information on someone's behalf.
    if ($GLOBALS['terms_download'] || $GLOBALS['download_usage']) {
        throw new DomainException('Complete the download in ResourceSpace to supply usage information or accept terms.');
    }
    $_GET = $_REQUEST = ['ref' => (string) $ref, 'alternative' => (string) $alternative, 'ext' => $row['file_extension']];
    define('RS_MCP_DOWNLOAD', true);
}

/**
 * Format a recoverable tool error for both structured and text-only clients.
 * @param string $message Explanation appropriate for the caller.
 * @param string $code Stable error identifier.
 * @return array MCP tool result.
 */
function mcp_error_result(string $message, string $code): array
{
    return ['isError' => true, 'structuredContent' => ['error' => ['code' => $code, 'message' => $message]],
        'content' => [['type' => 'text', 'text' => $message]]];
}

/** Send a tool error without disclosing underlying paths or inaccessible metadata. */
function mcp_tool_error(int|string $id, string $message, string $code = 'unavailable'): never
{
    mcp_json(['jsonrpc' => '2.0', 'id' => $id, 'result' => mcp_error_result($message, $code)]);
}

/** Return a JSON-RPC protocol error. */
function mcp_rpc_error(int|string|null $id, int $code, string $message, int $http_status = 200): never
{
    mcp_json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]], $http_status);
}

/** Return file data through MCP following ordinary download processing. Large files use the streaming endpoint. */
function mcp_file_result(string $filename, string $mime, int $size, $handle): array
{
    $uri = generateURL($GLOBALS['baseurl'] . '/api/mcp/file.php', [
        'ref' => $_GET['ref'], 'alternative' => $_GET['alternative'],
    ]);
    $data = ['uri' => $uri, 'name' => $filename, 'mimeType' => $mime, 'size' => $size];
    $data['attachment_limit'] = MCP_ATTACHMENT_LIMIT;
    $data['resource_url'] = generateURL($GLOBALS['baseurl'] . '/pages/view.php', ['ref' => (int) $_GET['ref']]);
    $data['ref'] = (int) $_GET['ref'];
    $data['alternative'] = (int) $_GET['alternative'];
    $result = mcp_result($data);
    if (defined('RS_MCP_ATTACHMENT') && RS_MCP_ATTACHMENT) {
        if ($size > MCP_ATTACHMENT_LIMIT) {
            return mcp_error_result('This file exceeds the 8 MiB chat attachment limit. Open the resource in ResourceSpace.', 'attachment_too_large');
        }
        $bytes = stream_get_contents($handle, MCP_ATTACHMENT_LIMIT + 1);
        if ($bytes === false || strlen($bytes) !== $size) {
            return mcp_error_result('Could not read the file.', 'read_failed');
        }
        $result['_meta']['fileData'] = base64_encode($bytes);
        return $result;
    }
    if ($size <= MCP_INLINE_FILE_LIMIT) {
        $bytes = stream_get_contents($handle, MCP_INLINE_FILE_LIMIT + 1);
        if ($bytes === false || strlen($bytes) !== $size) {
            return mcp_error_result('Could not read the file.', 'read_failed');
        }
        $payload = base64_encode($bytes);
        $result['content'][] = str_starts_with($mime, 'image/')
            ? ['type' => 'image', 'mimeType' => $mime, 'data' => $payload]
            : ['type' => 'resource', 'resource' => ['uri' => $uri, 'mimeType' => $mime, 'blob' => $payload]];
    } else {
        $result['content'][] = ['type' => 'resource_link', 'uri' => $uri, 'name' => $filename, 'mimeType' => $mime, 'size' => $size];
    }
    return $result;
}

/** Reject cross-origin browser requests. Native MCP clients generally omit Origin. */
function mcp_check_origin(): void
{
    $base = parse_url($GLOBALS['baseurl']);
    $origin = $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
    if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== $origin) {
        mcp_json(['error' => 'Origin not allowed.'], 403);
    }
}
