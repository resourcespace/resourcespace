<?php

declare(strict_types=1);

const RESOURCEBOT_API = 'https://api.openai.com/v1/responses';

/**
 * Reserve one turn before network I/O. The site row serialises reservations across web servers.
 *
 * @param int $user Authenticated account.
 * @param int $personal Daily account limit, zero disables.
 * @param int $site Daily installation limit, zero disables.
 * @return bool Whether the request fits both budgets.
 */
function resourcebot_reserve(int $user, int $personal, int $site): bool
{
    if ($personal === 0 && $site === 0) {
        return true;
    }
    if (!db_begin_transaction('resourcebot', true)) {
        return false;
    }
    try {
        foreach ([0 => $site, $user => $personal] as $account => $limit) {
            if ($limit === 0) {
                continue;
            }
            ps_query(
                'INSERT INTO resourcebot_usage (account, usage_date, turns) VALUES (?, CURRENT_DATE, 1)
                 ON DUPLICATE KEY UPDATE turns = IF(usage_date = CURRENT_DATE, turns + 1, 1),
                    usage_date = CURRENT_DATE',
                ['i', $account]
            );
            $used = ps_value(
                'SELECT turns AS value FROM resourcebot_usage WHERE account = ?',
                ['i', $account],
                $limit + 1
            );
            if ($used > $limit) {
                db_rollback_transaction('resourcebot', true);
                return false;
            }
        }
        return db_end_transaction('resourcebot', true);
    } catch (Throwable $error) {
        db_rollback_transaction('resourcebot', true);
        throw $error;
    }
}

/**
 * @param int $status HTTP status from OpenAI.
 * @param int $errno Local cURL result.
 * @param string $body Untrusted provider body. Never include free text in diagnostics.
 * @return RuntimeException Safe category and numeric HTTP status.
 */
function resourcebot_provider_error(int $status, int $errno, #[SensitiveParameter] string $body): RuntimeException
{
    $code = json_decode($body, true, 12)['error']['code'] ?? '';
    $reason = match (true) {
        $errno === CURLE_OPERATION_TIMEDOUT || $status === 408 => 'timeout',
        $errno !== 0 => 'connection',
        $status === 401 => 'authentication',
        $code === 'model_not_found' || $status === 404 => 'model_access',
        $status === 403 => 'forbidden',
        $code === 'insufficient_quota' => 'quota',
        $status === 429 => 'rate',
        $code === 'context_length_exceeded' => 'response_limit',
        $status === 400 => 'request',
        default => 'provider',
    };
    return new RuntimeException($reason, $status);
}

/**
 * @param string $key Project key, used only on the Responses endpoint.
 * @return Closure Transport sharing one wall-clock deadline across the turn. Throws on HTTP or size errors.
 */
function resourcebot_transport(#[SensitiveParameter] string $key): Closure
{
    $deadline = microtime(true) + 45;
    return static function (string $url, ?array $payload) use ($key, $deadline): string {
        $api = $payload !== null;
        $remaining = (int) ($deadline - microtime(true));
        if ($remaining < 1) {
            throw new RuntimeException('timeout');
        }
        if (
            connection_aborted() || defined('RS_TEST_MODE')
            || ($api ? $url !== RESOURCEBOT_API : !resourcebot_public_url($url))
        ) {
            throw new RuntimeException();
        }
        $body = '';
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => min($api ? 30 : 5, $remaining),
            CURLOPT_WRITEFUNCTION => static function ($handle, string $bytes) use (&$body): int {
                if (strlen($body) + strlen($bytes) > 600000) {
                    return 0;
                }
                $body .= $bytes;
                return strlen($bytes);
            },
        ]);
        if ($api) {
            curl_setopt_array($curl, [
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
            ]);
        }
        $ok = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if (!$ok || $status !== 200) {
            throw $api
                ? resourcebot_provider_error($status, curl_errno($curl), $body)
                : new RuntimeException('', $status);
        }
        return $body;
    };
}
