<?php

declare(strict_types=1);

use Montala\ResourceSpace\Plugins\SharePoint\GraphClient;
use Montala\ResourceSpace\Plugins\SharePoint\GraphException;
use Montala\ResourceSpace\Plugins\SharePoint\SyncException;

/** Choose due work fairly and cap the number of rules per invocation. */
function sharepoint_due(array $skip = []): array
{
    $exclude = $skip === [] ? '' : ' AND ref NOT IN (' . ps_param_insert(count($skip)) . ')';
    return array_column(ps_query(
        'SELECT ref FROM sharepoint_rule WHERE enabled = 1 AND (next_run IS NULL OR next_run <= NOW())
         ' . $exclude . ' ORDER BY next_run, ref LIMIT 4',
        ps_param_fill($skip, 'i'),
        logthis: 0
    ), 'ref');
}

/** Set up the configured worker identity in the isolated CLI process. */
function sharepoint_service_identity(): bool
{
    $query = new PreparedStatementQuery();
    $query->sql = 'u.ref = ?';
    $query->parameters = ['i', (int) ($GLOBALS['sharepoint_service_user'] ?? 0)];
    $users = validate_user($query);
    $user = $users[0] ?? null;
    if ($user === null || $user['username'] === ($GLOBALS['anonymous_login'] ?? '')) {
        return false;
    }
    $GLOBALS['offline_job_in_progress'] = true;
    $GLOBALS['userdata'] = $users;
    if (!setup_user($user) || !in_array('sharepoint', $GLOBALS['plugins'], true)) {
        return false;
    }
    // Apply the same group and personal settings as an authenticated page before evaluating asset rights.
    process_config_options(['usergroup' => $GLOBALS['usergroup']]);
    process_config_options(['user' => $GLOBALS['userref']]);
    if (
        trim((string) ($GLOBALS['ip_restrict_user'] ?: $GLOBALS['ip_restrict_group'])) !== ''
        || (!empty($GLOBALS['terms_login']) && empty($GLOBALS['useracceptedterms']))
    ) {
        return false;
    }
    if (empty($GLOBALS['disable_geocoding'])) {
        require_once dirname(__DIR__, 3) . '/include/map_functions.php';
    }
    hook('handleuserref', '', [$GLOBALS['userref']]);
    return true;
}

/** Invalidate a stale connection result when the app or effective credential changes. */
function sharepoint_connection_identity(): string
{
    return hash_hmac('sha256', implode("\0", [
        'sharepoint_connection_test',
        $GLOBALS['sharepoint_tenant_id'] ?? '',
        $GLOBALS['sharepoint_client_id'] ?? '',
        sharepoint_client_secret(),
    ]), $GLOBALS['scramble_key']);
}

/** Retrieve the last explicit credential test only if it applies to the current application. */
function sharepoint_last_connection_test(): ?array
{
    $result = json_decode((string) get_sysvar('sharepoint_last_connection_test', ''), true);
    return ($result['app'] ?? '') === sharepoint_connection_identity() ? $result : null;
}

/** Test application authentication and retain a sanitised, time-stamped result for administrators. */
function sharepoint_test_connection(GraphClient $graph): void
{
    $result = ['app' => sharepoint_connection_identity(), 'time' => date('Y-m-d H:i:s'), 'ok' => false];
    try {
        $graph->authenticate();
        $result['ok'] = true;
        $result['message'] = $GLOBALS['lang']['sharepoint_connected'];
    } catch (Throwable $error) {
        $result['message'] = sharepoint_diagnostic($error);
        throw $error;
    } finally {
        set_sysvar('sharepoint_last_connection_test', json_encode($result, JSON_THROW_ON_ERROR));
    }
}

/** A safe diagnostic for logs and browser responses. Never forward transport or system exception messages. */
function sharepoint_diagnostic(Throwable $error): string
{
    if ($error instanceof GraphException) {
        return $error->getMessage();
    }
    if ($error instanceof SyncException) {
        return $error->getMessage();
    }
    if (isset($GLOBALS['lang'][$error->getMessage()]) && str_starts_with($error->getMessage(), 'sharepoint_')) {
        return $GLOBALS['lang'][$error->getMessage()];
    }
    return $GLOBALS['lang']['sharepoint_worker_error']
        ?? 'Synchronisation failed. Check the rule settings and service account.';
}

/** Run one bounded batch if still due after acquiring its lock; record failures and honour Retry-After. */
function sharepoint_dispatch(int $ref, bool $identity_ready, GraphClient $graph): void
{
    sharepoint_locked("rule-$ref", static function () use ($ref, $identity_ready, $graph): void {
        $rule = sharepoint_rule($ref);
        if (!$rule || !$rule['enabled'] || !$rule['due']) {
            return;
        }
        $params = ['i', $ref];
        ps_query("UPDATE sharepoint_rule SET last_attempt = NOW(), status = 'running' WHERE ref = ?", $params);
        if ($rule['status'] !== 'continuing') {
            sharepoint_log($ref, 'info', 'Synchronisation started');
        }
        try {
            if (!$identity_ready) {
                throw new RuntimeException('sharepoint_identity');
            }
            sharepoint_verify_location($graph, $rule);
            $done = $rule['direction'] === 'import'
                ? sharepoint_run_import($rule, $graph)
                : sharepoint_run_publish($rule, $graph);
            if ($done) {
                ps_query("UPDATE sharepoint_rule SET status = 'complete', last_success = NOW(),
                    next_run = DATE_ADD(NOW(), INTERVAL interval_minutes MINUTE) WHERE ref = ?", $params);
                sharepoint_log($ref, 'info', 'Synchronisation completed');
            } else {
                ps_query("UPDATE sharepoint_rule SET status = 'continuing', next_run = NOW() WHERE ref = ?", $params);
            }
        } catch (Throwable $error) {
            $delay = $error instanceof GraphException ? max(60, $error->retryAfter) : 300;
            sharepoint_log($ref, 'error', sharepoint_diagnostic($error));
            ps_query("UPDATE sharepoint_rule SET status = 'error', next_run = DATE_ADD(NOW(), INTERVAL ? SECOND)
                WHERE ref = ?", ['i', $delay, ...$params]);
        }
    });
}
