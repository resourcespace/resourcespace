<?php

declare(strict_types=1);

use Montala\ResourceSpace\Plugins\SharePoint\GraphClient;

/** Resolve a known site without requesting tenant-wide site enumeration. Accept an ID or SharePoint site URL. */
function sharepoint_site(GraphClient $graph, string $location): array
{
    if (preg_match('/^[A-Za-z0-9.-]+,[A-Fa-f0-9-]{36},[A-Fa-f0-9-]{36}$/D', $location)) {
        $path = '/sites/' . rawurlencode($location);
    } else {
        $url = parse_url($location);
        if (
            !$url || ($url['scheme'] ?? '') !== 'https'
            || !preg_match('/^[a-z0-9-]+\.sharepoint\.com$/iD', $url['host'] ?? '')
            || array_diff(array_keys($url), ['scheme', 'host', 'path'])
        ) {
            throw new InvalidArgumentException('sharepoint_invalid_location');
        }
        $parts = explode('/', trim($url['path'] ?? '', '/'));
        foreach ($parts as &$part) {
            $decoded = rawurldecode($part);
            if ($decoded === '.' || $decoded === '..' || strpbrk($decoded, "/\\?#") !== false) {
                throw new InvalidArgumentException('sharepoint_invalid_location');
            }
            $part = rawurlencode($decoded);
        }
        unset($part);
        $path = '/sites/' . $url['host'] . ':/' . implode('/', $parts);
    }
    return $graph->request('GET', $path . '?$select=id,displayName');
}

/** Enumerate the site's libraries, following only provider-validated continuation links. */
function sharepoint_libraries(GraphClient $graph, string $site): array
{
    $next = '/sites/' . rawurlencode($site) . '/drives?$select=id,name';
    $drives = [];
    $seen = [];
    do {
        if (isset($seen[$next])) {
            throw new UnexpectedValueException('sharepoint_invalid_location');
        }
        $seen[$next] = true;
        $page = $graph->request('GET', $next);
        if (!is_array($page['value'] ?? null)) {
            throw new UnexpectedValueException('sharepoint_invalid_location');
        }
        foreach ($page['value'] as $drive) {
            $drives[$drive['id']] = $drive['name'];
        }
        $next = $page['@odata.nextLink'] ?? '';
    } while ($next !== '');
    return $drives;
}

/** Reject a mismatched site, library or folder before any transfer or withdrawal. */
function sharepoint_verify_location(GraphClient $graph, array $rule): string
{
    if (!array_key_exists($rule['drive_id'], sharepoint_libraries($graph, $rule['site_id']))) {
        throw new InvalidArgumentException('sharepoint_invalid_location');
    }
    $base = '/drives/' . rawurlencode($rule['drive_id']);
    $path = $base . ($rule['folder_id'] === 'root' ? '/root' : '/items/' . rawurlencode($rule['folder_id']));
    $folder = $graph->request('GET', $path . '?$select=id,folder');
    if (!isset($folder['id'], $folder['folder'])) {
        throw new InvalidArgumentException('sharepoint_invalid_location');
    }
    return $path;
}

/** Browse one page of children. Keep continuation requests tied to the chosen folder. */
function sharepoint_preview(GraphClient $graph, string $site, string $drive, string $folder, string $token): array
{
    $base = sharepoint_verify_location($graph, ['site_id' => $site, 'drive_id' => $drive, 'folder_id' => $folder]);
    $params = ['$select' => 'id,name,folder,file', '$top' => 20];
    if ($token !== '') {
        $params['$skiptoken'] = $token;
    }
    $page = $graph->request('GET', $base . '/children?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    parse_str((string) parse_url($page['@odata.nextLink'] ?? '', PHP_URL_QUERY), $next);
    return ['items' => $page['value'] ?? [], 'next' => $next['$skiptoken'] ?? ''];
}
