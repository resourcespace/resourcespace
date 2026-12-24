<?php

/**
 * Render per-resource charts from the view and download events visible to the caller.
 * User groups are current memberships. External and unidentifiable actors share an unattributed bucket.
 *
 * @param int $ref Authorised resource.
 * @param bool $include_views Whether the viewer may see general resource log events.
 * @return void
 */
function render_resource_activity_charts(int $ref, bool $include_views): void
{
    global $lang;

    $types = $include_views ? [LOG_CODE_VIEWED, LOG_CODE_DOWNLOADED] : [LOG_CODE_DOWNLOADED];
    $where = 'WHERE l.resource = ? AND l.type IN (' . ps_param_insert(count($types)) . ')';
    $params = array_merge(['i', $ref], ps_param_fill($types, 's'));
    $groups = ps_query(
        "SELECT l.type, g.name, COUNT(*) AS total
           FROM resource_log AS l
      LEFT JOIN user AS u ON u.ref = l.user AND COALESCE(l.access_key, '') = ''
      LEFT JOIN usergroup AS g ON g.ref = u.usergroup
         $where
       GROUP BY l.type, g.ref, g.name
       ORDER BY total DESC, g.name, g.ref",
        $params
    );
    if (!$groups) {
        return;
    }

    $start = new DateTimeImmutable('monday this week -7 weeks');
    $weeks = [];
    for ($i = 0; $i < 8; $i++) {
        $week = $start->modify("+$i weeks");
        $weeks[$week->format('Y-m-d')] = ['label' => $week->format('d/m'), 'count' => 0];
    }
    $weekly = ps_query(
        "SELECT l.type, DATE_SUB(DATE(l.date), INTERVAL WEEKDAY(l.date) DAY) AS week_start, COUNT(*) AS total
           FROM resource_log AS l
         $where
            AND l.date >= ? AND l.date < ?
       GROUP BY l.type, week_start",
        array_merge($params, ['s', $start->format('Y-m-d'), 's', $start->modify('+8 weeks')->format('Y-m-d')])
    );
    foreach ($types as $type) {
        $distribution = [];
        foreach ($groups as $row) {
            if ($row['type'] === $type) {
                $distribution[] = [
                    'label' => $row['name'] === null ? $lang['analytics_unattributed']
                        : lang_or_i18n_get_translated($row['name'], 'usergroup-'),
                    'count' => (int) $row['total'],
                ];
            }
        }
        if (!$distribution) {
            continue;
        }
        $label = $type === LOG_CODE_VIEWED ? 'analytics_views' : 'analytics_downloads';
        render_resource_analytics_chart($lang[$label . '_by_group'], 'doughnut', $distribution);
        $series = $weeks;
        foreach ($weekly as $row) {
            if ($row['type'] === $type) {
                $series[$row['week_start']]['count'] = (int) $row['total'];
            }
        }
        render_resource_analytics_chart($lang[$label . '_over_time'], 'line', $series);
    }
}

/**
 * Render a chart and its accessible values. The shared viewer enhances the list with Chart.js.
 *
 * @param string $title Localised chart heading.
 * @param string $type Chart.js doughnut or line type.
 * @param array $values Ordered label/count pairs.
 * @return void
 */
function render_resource_analytics_chart(string $title, string $type, array $values): void
{
    global $lang;
    ?>
    <section class="resource-analytics-card">
        <h3><?php echo escape($title); ?></h3>
        <?php if ($type === 'line') { ?>
            <p><?php echo escape($lang['analytics_weeks']); ?></p>
        <?php } ?>
        <resource-analytics-chart data-type="<?php echo escape($type); ?>">
            <div class="resource-chart-plot" hidden><canvas aria-hidden="true"></canvas></div>
            <ul aria-label="<?php echo escape($title); ?>">
                <?php foreach ($values as $value) { ?>
                    <li><span><?php echo escape($value['label']); ?></span> (<data
                        value="<?php echo (int) $value['count']; ?>"><?php echo (int) $value['count']; ?></data>)</li>
                <?php } ?>
            </ul>
        </resource-analytics-chart>
    </section>
    <?php
}

/**
 * Render all logged downloads and the configured purposes with recorded counts.
 *
 * @param int $ref Authorised resource.
 * @return void
 */
function render_resource_download_summary(int $ref): void
{
    global $lang, $download_usage, $download_usage_options;

    $rows = download_summary($ref);
    $purposes = [];
    if ($download_usage) {
        foreach ($rows as $row) {
            if (isset($download_usage_options[$row['usageoption']])) {
                $purposes[] = [
                    'label' => i18n_get_translated($download_usage_options[$row['usageoption']]),
                    'count' => (int) $row['c'],
                ];
            }
        }
    }
    ?>
    <section class="resource-analytics-card">
        <h3><?php echo escape($lang['usagetotal']); ?></h3>
        <p class="resource-download-count"><?php echo (int) array_sum(array_column($rows, 'c')); ?></p>
    </section>
    <?php
    if ($purposes) {
        render_resource_analytics_chart($lang['usagebreakdown'], 'doughnut', $purposes);
    }
}
