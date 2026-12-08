<?php

declare(strict_types=1);

use Montala\ResourceSpace\Plugins\SharePoint\GraphClient;

/** Sample the first page under the service identity without advancing the rule or transferring any files. */
function sharepoint_rule_preview(array $rule, GraphClient $graph): array
{
    $sample = [];
    if ($rule['direction'] === 'import') {
        $path = sharepoint_verify_location($graph, $rule);
        $page = $graph->request('GET', $path . '/children?$select=id,name,file,folder,remoteItem&$top=20');
        foreach ($page['value'] ?? [] as $item) {
            $mapping = sharepoint_mapping((int) $rule['ref'], $item['id']);
            if (isset($item['remoteItem'])) {
                $action = 'skip';
            } elseif (isset($item['folder'])) {
                $action = $rule['config']['include_subfolders'] ? 'scan' : 'skip';
            } elseif ($mapping) {
                $action = $rule['config']['update_existing'] ? 'check' : 'skip';
            } else {
                $action = isset($item['file']) ? 'import' : 'skip';
            }
            $sample[] = [$item['name'], $action];
        }
    } else {
        [$rows, $known] = sharepoint_publish_candidates($rule, 0, 20);
        if (!$known) {
            throw new UnexpectedValueException('sharepoint_source_unknown');
        }
        foreach ($rows as $row) {
            $ref = (int) $row['ref'];
            $previous_type = $GLOBALS['resource_type_config_override_last'] ?? 0;
            try {
                $allowed = sharepoint_publish_eligible($ref, $rule['config']) !== null;
            } finally {
                resource_type_config_override($previous_type);
            }
            $mapping = sharepoint_resource_mapping((int) $rule['ref'], $ref);
            if ($allowed && $row['member']) {
                $action = $mapping ? 'check' : 'publish';
            } elseif ($mapping) {
                $action = $rule['config'][$allowed ? 'removed' : 'ineligible'];
            } else {
                $action = 'skip';
            }
            $sample[] = ['#' . $ref, $action];
        }
    }
    return $sample;
}

/** Run the read-only preview under the configured service identity outside the administrator's PHP request. */
function sharepoint_admin_preview(int $ref): array
{
    $php = get_utility_path('php');
    if (!$php || $ref < 1) {
        throw new RuntimeException('sharepoint_preview_cli');
    }
    $output = run_command($php . ' ' . escapeshellarg(dirname(__DIR__) . '/batch/sync.php')
        . ' --preview=' . $ref, timeout: 45);
    $preview = json_decode(trim($output), true);
    if (!is_array($preview) || !isset($preview['items'])) {
        throw new RuntimeException('sharepoint_preview_failed');
    }
    return $preview['items'];
}
