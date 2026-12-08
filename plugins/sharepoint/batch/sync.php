<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/include/boot.php';
command_line_only();
// Access decisions and checkpoints must reflect current primary data throughout this isolated worker.
$GLOBALS['read_only_db_username'] = '';
if (!in_array('sharepoint', $plugins, true)) {
    exit(1);
}
require_once dirname(__DIR__) . '/include/bootstrap.php';

if ($argc > 1) {
    if ($argc !== 2 || !preg_match('/^--preview=([1-9][0-9]*)$/D', $argv[1], $match)) {
        exit(2);
    }
    try {
        $rule = sharepoint_rule((int) $match[1]);
        if (!$rule || !sharepoint_service_identity()) {
            throw new RuntimeException('sharepoint_identity');
        }
        $items = sharepoint_rule_preview($rule, sharepoint_graph());
        echo json_encode(['items' => $items], JSON_THROW_ON_ERROR) . PHP_EOL;
        exit(0);
    } catch (Throwable $error) {
        fwrite(STDERR, sharepoint_diagnostic($error) . PHP_EOL);
        exit(1);
    }
}
$ref = sharepoint_due()[0] ?? null;
if ($ref !== null) {
    $identity_ready = sharepoint_service_identity();
    $graph = sharepoint_graph();
    $started = microtime(true);
    $busy = [];
    // Refill from the due index between batches. A single large rule can use spare capacity.
    for ($batch = 0; $batch < 4 && $ref !== null; $batch++) {
        try {
            sharepoint_dispatch((int) $ref, $identity_ready, $graph);
        } catch (RuntimeException $error) {
            if ($error->getMessage() !== 'sharepoint_busy') {
                throw $error;
            }
            $busy[] = (int) $ref;
        }
        if (microtime(true) - $started >= SHAREPOINT_BATCH_SECONDS) {
            break;
        }
        $ref = sharepoint_due($busy)[0] ?? null;
    }
}
sharepoint_prune_activity();
