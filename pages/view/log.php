<?php

include_once __DIR__ . '/../../include/boot.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
require_resource_view($ref, 'log', getval('share', '') === '1');

include_once __DIR__ . '/../../include/authenticate.php';

$resource = get_resource_view_resource($ref, 'log');
$filter_by_type = trim(getval("filter_by_type", ""));
$filter_by_usageoption = getval("filter_by_usageoption", null, true);
$filter_url_params = array(
    "filter_by_type" => $filter_by_type,
    "filter_by_usageoption" => $filter_by_usageoption,
);
// Only the authorised download-only log reaches this point without the general permission.
$log_permissions = checkperm('v') ? [] : ['v'];

$filters = [];
if ($filter_by_type !== '') {
    $filters['r.type'] = $filter_by_type;
}
if ($filter_by_usageoption !== null && $filter_by_usageoption >= 0) {
    $filters['r.usageoption'] = (int) $filter_by_usageoption;
}

$available_columns = [
    'date' => $lang['date'],
    'action' => $lang['action'],
    'field' => $lang['field'],
    'user' => $lang['user'],
];
$columns = getval('log_columns', ['date', 'action', 'field'], false, 'is_array');
$columns = array_keys(array_intersect_key($available_columns, array_flip(array_filter($columns, 'is_string'))));
if ($columns === []) {
    $columns = ['date', 'action', 'field'];
}
$page_sizes = array_values(array_unique(array_filter(
    array_map('intval', $list_display_array),
    fn($size) => $size > 0
)));
if ($page_sizes === []) {
    $page_sizes = [15, 30, 60];
}
$per_page = (int) getval('per_page', $page_sizes[0], true);
if (!in_array($per_page, array_merge($page_sizes, [99999]), true)) {
    $per_page = $page_sizes[0];
}
$offset = max(0, (int) getval('offset', 0, true));
$offset = intdiv($offset, $per_page) * $per_page;
$params = resource_view_context();
unset($params['go'], $params['curpos'], $params['offset']);
$params = array_merge($params, $filter_url_params, [
    'ref' => $ref,
    'log_columns' => $columns,
    'per_page' => $per_page,
]);
// generateURL() accepts scalar parameters, so encode each selected column separately.
$table_params = $params;
unset($table_params['log_columns']);
foreach ($columns as $index => $column) {
    $table_params['log_columns[' . $index . ']'] = $column;
}
$url = $baseurl_short . 'pages/view/log.php';
$log_ref = (int) getval('log_ref', 0, false, 'is_positive_int_loose');
if ($log_ref > 0) {
    // Keep the original detail page context for page-specific plugin hooks.
    $pagename = 'log_entry';
    foreach ($plugins as $plugin) {
        register_plugin($plugin);
    }
    [$log_entry, $change] = get_resource_log_entry($log_ref, $resource);
    if (getval('revert_action', '') !== '') {
        $return = resource_view_context();
        unset($return['go'], $return['curpos'], $return['offset'], $return['per_page']);
        if (isset($change['alternative'])) {
            $return['refresh_preview'] = 'true';
        }
        submit_resource_log_revert($log_entry, $change, generateURL('pages/view.php', $return, [
            'ref' => $ref,
            'tab' => 'log',
        ]));
    }
    $table_params['offset'] = $offset;
    $back = generateURL($url, $table_params);
    $confirm = generateURL($url, $table_params, ['log_ref' => $log_ref]);
    ?>
    <section class="resource-content resource-content-manager" data-resource-log-entry>
        <p>
            <a href="<?php echo escape($back); ?>" data-log-back="<?php echo $log_ref; ?>"
                data-resource-content-link data-resource-content-transition="close">
                <i class="icon-arrow-left" aria-hidden="true"></i>
                <?php echo escape($lang['log-back']); ?>
            </a>
        </p>
        <h1 class="single-resource-section-heading" tabindex="-1">
            <?php echo escape($lang['log-reference'] . ' ' . $log_ref); ?>
        </h1>
        <table>
            <tbody>
                <?php render_resource_log_entry_rows($log_entry, false); ?>
            </tbody>
        </table>
        <?php if ($change) { ?>
            <details class="resource-plugin-form">
                <summary><?php echo escape($lang['revert']); ?></summary>
                <?php render_resource_log_revert($log_entry, $change, $confirm, true); ?>
            </details>
        <?php } ?>
    </section>
    <?php
    exit;
}

$log = bypass_permissions(
    $log_permissions,
    'get_resource_log',
    [$ref, $offset + $per_page, $filters]
);
$total = (int) $log['total'];
// Reset a stale page offset when log entries have been removed.
if ($offset > 0 && $offset >= $total) {
    $offset = 0;
    $log = bypass_permissions(
        $log_permissions,
        'get_resource_log',
        [$ref, $per_page, $filters]
    );
}
$headers = [];
foreach ($columns as $column) {
    $headers[$column] = ['name' => $available_columns[$column], 'sortable' => false];
}
$rows = [];
foreach (array_slice($log['data'], $offset, $per_page) as $entry) {
    $user = trim((string) $entry['fullname']) !== '' ? $entry['fullname'] : $lang['system_user_default'];
    if ($entry['access_key'] !== '') {
        $user = $lang['externalusersharing'] . ': ' . $entry['access_key'] . ' ' . $lang['viauser'] . ' '
            . (empty($entry['shared_by']) ? $entry['fullname'] : $entry['shared_by']);
    }
    $row = [
        'date' => nicedate($entry['date'], true, true, true),
        'action' => ($lang['log-' . $entry['type']] ?? '') . ' ' . $entry['notes'],
        'field' => $entry['title'],
        'user' => hook('userdisplay', '', [$entry]) ? '' : $user,
    ];
    if (!$log_permissions && $k === '' && resource_log_entry_visible($entry, $access)) {
        $first = $columns[0];
        $row['rowid'] = 'resource-log-' . $entry['ref'];
        $row['cell_links'][$first] = generateURL($url, $table_params, [
            'offset' => $offset,
            'log_ref' => $entry['ref'],
        ]);
        if (trim((string) $row[$first]) === '') {
            $row[$first] = $lang['log-reference'] . ' ' . $entry['ref'];
        }
    }
    $rows[] = $row;
}
?>
<section class="resource-content" data-resource-log>
    <h5 class="single-resource-section-heading">
        <?php
        echo escape($lang['resourcelog']);
        render_help_link('user/logs');
        ?>
    </h5>
    <?php ob_start(); ?>
    <form action="<?php echo escape($url); ?>" method="get" data-resource-content-form>
        <?php foreach ($params as $name => $value) {
            if ($name === 'log_columns' || $value === null) {
                continue;
            } ?>
            <input type="hidden" name="<?php echo escape($name); ?>" value="<?php echo escape($value); ?>">
        <?php } ?>
        <div class="table-action-controls">
            <button type="button" class="table-action-button" data-resource-log-display-all>
                <?php echo escape($lang['displayall']); ?>
            </button>
            <details class="resource-log-columns">
                <summary class="table-action-button">
                    <span>
                        <?php echo escape($lang['select_columns']); ?>
                        <i class="icon-chevron-down" aria-hidden="true"></i>
                    </span>
                </summary>
                <div class="resource-log-columns-menu">
                    <?php foreach ($available_columns as $column => $label) { ?>
                        <label>
                            <input
                                type="checkbox"
                                name="log_columns[]"
                                value="<?php echo escape($column); ?>"
                                <?php echo in_array($column, $columns, true) ? 'checked' : ''; ?>
                            >
                            <?php echo escape($label); ?>
                        </label>
                    <?php } ?>
                    <button type="submit" class="table-action-button">
                        <?php echo escape($lang['action-title_apply']); ?>
                    </button>
                </div>
            </details>
        </div>
    </form>
    <?php $table_actions = ob_get_clean(); ?>
    <div class="table">
    <?php render_table([
        'class' => 'LogTable',
        'actions' => $table_actions,
        'headers' => $headers,
        'data' => $rows,
        'defaulturl' => $url,
        'params' => $table_params,
        'pager' => [
            'current' => intdiv($offset, $per_page) + 1,
            'total' => (int) ceil($total / $per_page),
            'per_page' => $per_page,
            'break' => false,
            'scrolltotop' => false,
        ],
    ]); ?>
    </div>
</section>
