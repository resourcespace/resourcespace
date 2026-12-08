<?php

declare(strict_types=1);

use Montala\ResourceSpace\Plugins\SharePoint\GraphClient;

/** Return the optional server override. An empty environment value leaves the saved secret in use. */
function sharepoint_secret_override(): string
{
    return (string) getenv('RS_SHAREPOINT_CLIENT_SECRET');
}

/** Report whether an encrypted secret has been saved, without decrypting it for the setup page. */
function sharepoint_has_saved_secret(): bool
{
    return (string) get_sysvar('sharepoint_client_credential', '') !== '';
}

/** Read the effective credential on the server for both interactive requests and scheduled work. */
function sharepoint_client_secret(): string
{
    $override = sharepoint_secret_override();
    if ($override !== '') {
        return $override;
    }
    $stored = (string) get_sysvar('sharepoint_client_credential', '');
    if ($stored === '') {
        return '';
    }
    $secret = rsDecrypt($stored, 'sharepoint_client_credential');
    return $secret === false ? '' : $secret;
}

/** Build one client per effective connection per process. */
function sharepoint_graph(): GraphClient
{
    global $sharepoint_tenant_id, $sharepoint_client_id;
    static $key, $graph;
    $secret = sharepoint_client_secret();
    $current = hash('sha256', implode("\0", [$sharepoint_tenant_id ?? '', $sharepoint_client_id ?? '', $secret]));
    if ($current !== $key) {
        $graph = new GraphClient(
            (string) ($sharepoint_tenant_id ?? ''),
            (string) ($sharepoint_client_id ?? ''),
            $secret
        );
        $key = $current;
    }
    return $graph;
}
