<?php

declare(strict_types=1);

/**
 * Build a report editor example from fixed expressions, never arbitrary user or provider SQL.
 * This is display text. It is never passed to a database or written to a form by ResourceBot.
 *
 * @param array $args Validated metric, grouping and date range.
 * @return string|null A reviewable SELECT draft or null for incompatible choices.
 */
function resourcebot_report_draft(array $args): ?string
{
    $metric = $args['metric'];
    $resources = ['resource_type' => 'r.resource_type', 'file_extension' => 'r.file_extension',
        'workflow_state' => 'r.archive'];
    $events = ['downloads' => 'd', 'views' => 'v', 'edits' => 'e'];
    if (isset($events[$metric])) {
        $from = 'resource_log l INNER JOIN resource r ON r.ref = l.resource';
        $where = "r.ref > 0 AND l.type = '" . $events[$metric] . "'";
        $date = 'l.date';
        $groups = $resources;
    } elseif ($metric === 'resources') {
        $from = 'resource r';
        $where = 'r.ref > 0';
        $date = 'r.creation_date';
        $groups = $resources;
    } elseif ($metric === 'accounts') {
        $from = 'user u';
        $where = 'u.ref > 0';
        $date = 'u.created';
        $groups = ['user_group' => 'u.usergroup', 'approval' => 'u.approved'];
    } elseif ($metric === 'collections') {
        $from = 'collection c';
        $where = 'c.ref > 0';
        $date = 'c.created';
        $groups = [];
    } else {
        return null;
    }
    $groups['month'] = "DATE_FORMAT($date, '%Y-%m')";
    $group = $groups[$args['group_by']] ?? null;
    if ($group === null && $args['group_by'] !== 'total') {
        return null;
    }
    if ($args['period'] === 'report_dates') {
        $where .= "\n  AND $date >= DATE('[from-y]-[from-m]-[from-d]')"
            . "\n  AND $date < DATE('[to-y]-[to-m]-[to-d]') + INTERVAL 1 DAY";
    }
    return 'SELECT ' . ($group === null ? '' : "$group AS category, ")
        . "COUNT(*) AS total\nFROM $from\nWHERE $where"
        . ($group === null ? '' : "\nGROUP BY $group\nORDER BY category");
}
