<?php

include_once __DIR__ . '/../../include/boot.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if ($ref <= 0) {
    http_response_code(404);
    exit(escape($lang['resourcenotfound']));
}
require_resource_view($ref, 'analytics', getval('share', '') === '1');
$k = getval('k', '');
if ($k === '' || !check_access_key($ref, $k)) {
    include_once __DIR__ . '/../../include/authenticate.php';
}
$resource = get_resource_view_resource($ref, 'analytics');
require_once __DIR__ . '/../../include/resource_analytics_functions.php';
?>
<section class="resource-content resource-analytics">
    <h2 class="single-resource-section-heading"><?php echo escape($lang['analytics']); ?></h2>
    <div class="resource-analytics-grid">
        <?php
        if ($k === '' && is_authenticated() && !is_anonymous_user()) {
            render_resource_activity_charts($ref, checkperm('v'));
        }
        if ($download_summary) {
            render_resource_download_summary($ref);
        }
        hook('resource_analytics', 'all', [$resource]);
        ?>
    </div>
</section>
