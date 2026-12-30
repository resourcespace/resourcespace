<?php

/**
 * View resource page
 */

/**
 * Initialise page
 */
include_once "../include/boot.php";

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
$tab = resource_view_tab(getval('tab', 'info'));
$content_page = resource_view_content_page(getval('content_page', ''));
$alternative_ref = $content_page === 'alternative_file'
    ? (int) getval('alternative_ref', 0, false, 'is_positive_int_loose') : 0;
if ($content_page === 'alternative_file' && $alternative_ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
if ($content_page !== '') {
    $tab = in_array($content_page, ['edit', 'geo_edit'], true) ? 'info' : 'files';
}
$open_share = getval('share', '') === '1';
$open_comments = getval('comments', '') === '1';
$navigation_only = getval('navigation_only', '') === 'true';
$k = getval('k', '', false, 'is_string');
$shared_landing = $k !== '' && !$navigation_only && !resource_view_is_modal_request()
    && !str_starts_with(getval('search', '', false, 'is_string'), '!collection');
if (!$navigation_only && !$shared_landing) {
    require_resource_view($ref, $tab, $open_share, $open_comments, $content_page, $alternative_ref);
}

# External access support (authenticate only if no key provided, or if invalid access key provided)
if (($k == "") || (!check_access_key($ref, $k))) {
    include "../include/authenticate.php";
}

include_once "../include/image_processing.php";

# Set a flag when a logged-in user accesses an external share with internal access enabled.
$internal_share_access = internal_share_access();

$resource = get_resource_data($ref);
if ($resource === false) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
resource_type_config_override($resource['resource_type']);
// Restricted resources retain permitted previews; confidential resources are denied.
$access = get_resource_access($resource);
if ($access == RESOURCE_ACCESS_CONFIDENTIAL) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
if ($content_page === 'alternative_file' && get_alternative_file($ref, $alternative_ref) === false) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}

// The keyed landing page must not load a signed-in home page. Let the fragment count the view.
if ($shared_landing) {
    $shared_resource_view = resource_view_context() + [
        'ref' => $ref,
        'tab' => $tab,
        'content_page' => $content_page,
        'alternative_ref' => $alternative_ref,
    ];
    include __DIR__ . '/../include/header.php';
    include __DIR__ . '/../include/footer.php';
    exit;
}

// Uploads refresh only the authorised media, without counting another resource view.
if (getval('preview_only', '') === 'true') {
    header('Cache-Control: no-store');
    if (resource_view_previews_pending($resource)) {
        http_response_code(202);
    } else {
        $context = getval('modal', '') === 'true' ? 'Modal' : 'Root';
        header('X-Resource-Preview: ready');
        render_resource_view_media($resource);
    }
    exit;
}

# Search parameters
$search = getval("search", "");
$order_by = getval("order_by", "relevance");

# add order_by check to filter values prefixed by 'field'
if (
    preg_match("/^field(.*)/", $order_by, $matches)
    && !in_array($matches[1], $sort_fields) # check that field ref  is in config $sort_fields array
) {
    $order_by = "relevance"; # if not, then sort by relevance
}

$offset = getval("offset", 0, true);
$restypes = getval("restypes", "");
if (strpos($search, "!") !== false && substr($search, 0, 11) != "!properties" && !$special_search_honors_restypes) {
    $restypes = "";
}
$archive = getval("archive", "");
$per_page = getval("per_page", $default_perpage, true);
$default_sort_direction = "DESC";
if (substr($order_by, 0, 5) == "field") {
    $default_sort_direction = "ASC";
}
$sort = getval("sort", $default_sort_direction);
$modal = (getval("modal", "") == "true");
$context = ($modal ? "Modal" : "Root");

# next / previous resource browsing
$curpos = getval("curpos", "");
$go = getval("go", "");

if ($go !== '' || $navigation_only) {
    $neighbours = search_resource_neighbours(
        $ref,
        [
            'search' => $search,
            'restypes' => $restypes,
            'order_by' => $order_by,
            'archive' => $archive,
            'sort' => $sort,
            'go' => $go,
            'stats_logging' => false,
            'exclude_confidential_overrides' => true,
        ],
        (int) $offset,
        (int) $per_page,
        is_int_loose($curpos) && $curpos >= 0 ? (int) $curpos : null
    );
    if ($navigation_only) {
        header('Content-Type: application/json');
        echo json_encode(['previous' => isset($neighbours['previous']), 'next' => isset($neighbours['next'])]);
        exit;
    }

    $position = $neighbours['position'];
    if ($position === null) {
        error_alert($lang['resourcenotinresults'], false);
    } elseif (in_array($go, ['previous', 'next'], true) && isset($neighbours[$go])) {
        $target = $neighbours[$go];
        if ($k === '' || $internal_share_access || check_access_key($target, $k)) {
            $ref = $target;
            if ($go === 'previous' && $position - 1 < $offset) {
                $offset = max(0, $offset - $per_page);
            } elseif ($go === 'next' && $position + 1 >= $offset + $per_page) {
                $offset = $position + 1;
            }
        }
    }
}
# Load resource data
$resource = get_resource_data($ref);

if ($resource === false) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
resource_type_config_override($resource['resource_type']);
$access = get_resource_access($resource);
if ($access == RESOURCE_ACCESS_CONFIDENTIAL) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

// Only count an authorised resource view, after resolving navigation.
update_hitcount($ref);
if ($log_resource_views) {
    resource_log($ref, LOG_CODE_VIEWED, 0);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $go === '') {
    if ($tab === 'workflow' && ($_SERVER['HTTP_X_RESOURCE_CONTENT'] ?? '') === '1') {
        if (!resource_view_can_view_tab('workflow', $resource)) {
            http_response_code(403);
            exit(escape($lang['error-permissiondenied']));
        }
        $workflow_actions = rse_workflow_get_actions();
        $workflow_result = submit_resource_workflow_action($resource, $workflow_actions);
        $access = get_resource_access($resource);
    } elseif (getval('workflowaction', '') !== '' && resource_view_can_view_tab('workflow', $resource)) {
        process_workflow_action();
    }
}
hook('pageevaluation');
if (!empty($workflow_result['close'])) {
    echo '<p data-workflow-close>' . escape($workflow_result['message']) . '</p>';
    exit;
}
$tabs = get_resource_view_tabs($resource);
$render_content = null;
if ($tab === 'log' && ($_SERVER['HTTP_X_RESOURCE_CONTENT'] ?? '') === '1') {
    // The Log form redirects here to refresh the authorised overlay after a revert.
    header('X-Resource-View: 1');
}
if (isset($workflow_result)) {
    // Even a stale form may now refer to a restricted or deleted resource.
    header('X-Resource-View: 1');
    if (in_array('workflow', $tabs, true)) {
        $render_content = static fn() => render_resource_workflow_tab($resource, $workflow_actions, $workflow_result);
    }
}

/**
 * Render Page
 */

?>
<div class="single-resource"
    <?php if (isset($workflow_result) && $render_content === null) { ?>
        data-workflow-message="<?php echo escape($workflow_result['message']); ?>"
    <?php } ?>
    <?php if (getval('refresh_preview', '') === 'true') { ?>
        data-refresh-upload-preview
    <?php } ?>
    <?php if ($tab === 'rights' && getval('rights_create', '') === '1') { ?>
        data-resource-rights-create="<?php echo escape(getval('rights_panel', '', false, 'is_string')); ?>"
    <?php } ?>
    <?php if ($content_page !== '' && in_array($tab, $tabs, true)) { ?>
        data-resource-initial-content-url="<?php
            echo escape(resource_view_content_url((int) $ref, $content_page, $alternative_ref));
        ?>"
    <?php } ?>
>
<?php
render_resource_header(
    $resource,
    [
        "search"        => $search,
        "restypes"      => $restypes,
        "archive"       => $archive,
        "order_by"      => $order_by,
        "sort"          => $sort,
        "offset"        => $offset,
        "per_page"      => $per_page,
        "k"             => $k,
        "tab"           => $tab,
        "go"            => $go
    ] + array_intersect_key(resource_view_context(), ['featured_navigation' => true]),
    $tabs
);
?>
    <div class="single-resource-body">
        <?php
        render_tab_row($resource, $tab, $tabs);
        render_preview_container($resource, render_content: $render_content);
        render_resource_share_overlay($open_share);
        render_resource_comments_overlay($open_comments);
        ?>
    </div>
</div>

