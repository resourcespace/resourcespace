<?php

/**
 * Verify legacy download context and optionally fail after writing attributes.
 *
 * @param string $params Legacy download query parameters.
 * @param bool $view_in_browser Whether this is an inline browser download.
 * @return bool Replaces the standard link attributes.
 */
function HookResource_files_fixtureViewDownloadlink(string $params, bool $view_in_browser = false): bool
{
    global $resource_files_fixture, $pagename, $ref, $resource, $urlparams;

    if ($pagename !== 'view' || $ref !== (int) $resource['ref'] || $urlparams['ref'] !== $ref) {
        throw new RuntimeException('Incorrect Files download hook context');
    }
    $resource_files_fixture['calls'][] = [$params, $view_in_browser];
    echo 'href="#fixture-download"';
    if (!empty($resource_files_fixture['throw'])) {
        throw new RuntimeException('Files hook fixture failure');
    }
    return true;
}
