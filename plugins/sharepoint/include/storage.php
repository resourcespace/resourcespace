<?php

declare(strict_types=1);

/** Return the deployment's per-file ceiling in bytes, independently of the batch budget. */
function sharepoint_file_limit(): int
{
    $limit = filter_var(getenv('RS_SHAREPOINT_MAX_FILE_BYTES'), FILTER_VALIDATE_INT);
    return $limit > 0 ? $limit : SHAREPOINT_DEFAULT_FILE_LIMIT;
}

/** Return the rule with decoded settings/checkpoint, using the primary for read-after-write consistency. */
function sharepoint_rule(int $ref): ?array
{
    $row = ps_query(
        'SELECT *, (next_run IS NULL OR next_run <= NOW()) AS due FROM sharepoint_rule WHERE ref = ?',
        ['i', $ref],
        logthis: 0
    )[0] ?? null;
    if ($row !== null) {
        foreach (['config', 'state'] as $key) {
            $row[$key] = json_decode($row[$key] ?? '[]', true, 512, JSON_THROW_ON_ERROR);
        }
    }
    return $row;
}

/** Save only a worker's resumable checkpoint under its per-rule lock. */
function sharepoint_save_state(int $ref, array $state): void
{
    ps_query(
        'UPDATE sharepoint_rule SET state = ? WHERE ref = ?',
        ['s', json_encode($state, JSON_THROW_ON_ERROR), 'i', $ref]
    );
}

/** Decode the provider-specific details for a single mapped file. */
function sharepoint_decode_mapping(array $rows): ?array
{
    if (!$rows) {
        return null;
    }
    $row = $rows[0];
    $row['data'] = json_decode($row['data'], true, 512, JSON_THROW_ON_ERROR);
    return $row;
}

/** Find a source item by its case-sensitive drive item identifier within a rule. */
function sharepoint_mapping(int $rule_id, string $item_id): ?array
{
    return sharepoint_decode_mapping(ps_query(
        'SELECT * FROM sharepoint_map WHERE rule_id = ? AND item_id = ?',
        ['i', $rule_id, 's', $item_id],
        logthis: 0
    ));
}

/** Find the managed item for a ResourceSpace resource within a rule. */
function sharepoint_resource_mapping(int $rule_id, int $resource): ?array
{
    return sharepoint_decode_mapping(ps_query(
        'SELECT * FROM sharepoint_map WHERE rule_id = ? AND resource = ?',
        ['i', $rule_id, 'i', $resource],
        logthis: 0
    ));
}

/** Save a file relationship under the rule lock. Never transfer ownership between resources. */
function sharepoint_put_mapping(int $rule_id, int $resource, string $item_id, array $data): void
{
    if ($resource <= 0 || $item_id === '' || strlen($item_id) > 255) {
        throw new UnexpectedValueException('Invalid file mapping');
    }
    $owner = sharepoint_mapping($rule_id, $item_id);
    if ($owner !== null && (int) $owner['resource'] !== $resource) {
        throw new UnexpectedValueException('File already belongs to another resource');
    }
    $existing = $owner ?? sharepoint_resource_mapping($rule_id, $resource);
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    if ($existing === null) {
        ps_query(
            'INSERT INTO sharepoint_map (rule_id, resource, item_id, data) VALUES (?, ?, ?, ?)',
            ['i', $rule_id, 'i', $resource, 's', $item_id, 's', $json]
        );
    } else {
        ps_query(
            'UPDATE sharepoint_map SET item_id = ?, data = ? WHERE ref = ?',
            ['s', $item_id, 's', $json, 'i', $existing['ref']]
        );
    }
}

/** Forget a mapping after a confirmed managed removal. */
function sharepoint_drop_mapping(int $ref): void
{
    ps_query('DELETE FROM sharepoint_map WHERE ref = ?', ['i', $ref]);
}

/** Record bounded operational messages. Callers must pass local summaries, never response bodies or URLs. */
function sharepoint_log(int $ref, string $level, string $message): void
{
    ps_query(
        'INSERT INTO sharepoint_activity (rule_id, created_at, level, message) VALUES (?, NOW(), ?, ?)',
        ['i', $ref, 's', $level, 's', mb_substr($message, 0, 512)]
    );
}

/** Execute exclusively on the primary. Connection-scoped locks release automatically if a worker exits. */
function sharepoint_locked(string $key, callable $callback): mixed
{
    $name = 'rs_sp_' . sha1($GLOBALS['mysql_db'] . ':' . $key);
    $params = ['s', $name];
    db_set_connection_mode('read_write');
    $lock = ps_query('SELECT GET_LOCK(?, 0) AS acquired', $params, logthis: 0, reconnect: false);
    if ((int) ($lock[0]['acquired'] ?? 0) !== 1) {
        throw new RuntimeException('sharepoint_busy');
    }
    try {
        return $callback();
    } finally {
        db_set_connection_mode('read_write');
        ps_query('SELECT RELEASE_LOCK(?)', $params, logthis: 0, reconnect: false);
    }
}

/** Commit a complete administrative change, including its queue and tracking records, or roll it back. */
function sharepoint_change(callable $operation): mixed
{
    if (!db_begin_transaction('sharepoint_change', true)) {
        throw new RuntimeException('sharepoint_worker_error');
    }
    try {
        $result = $operation();
        if (!db_end_transaction('sharepoint_change', true)) {
            throw new RuntimeException('sharepoint_worker_error');
        }
        return $result;
    } catch (Throwable $error) {
        db_rollback_transaction('sharepoint_change', true);
        throw $error;
    }
}

/** Remove old activity in bounded batches, including after the last rule has been retired. */
function sharepoint_prune_activity(): void
{
    ps_query('DELETE FROM sharepoint_activity WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY) LIMIT 10000');
}

/** Return activity and rule records for the administration page, without exposing private delta links. */
function sharepoint_overview(): array
{
    return [
        'rules' => ps_query('SELECT r.ref, r.name, r.direction, r.enabled, r.status,
             r.last_attempt, r.last_success, r.next_run,
             (SELECT COUNT(*) FROM sharepoint_map m WHERE m.rule_id = r.ref) AS assets
             FROM sharepoint_rule r ORDER BY r.direction, r.name, r.ref'),
        'events' => ps_query('SELECT a.level, a.message, a.created_at, r.name FROM sharepoint_activity a
             LEFT JOIN sharepoint_rule r ON a.rule_id = r.ref ORDER BY a.ref DESC LIMIT 100'),
    ];
}
