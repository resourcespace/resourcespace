<?php

/**
 * Load watched searches for the given owner, or for all owners when omitted.
 *
 * @param array $results Receives the matching watches in display order.
 * @param int|string $user Optional owner reference.
 * @param bool $enabled_only Include only enabled watches.
 * @param string $search Optional title or username filter.
 * @param int $orderby List column to sort by.
 * @param string $orderbydirection ASC or DESC.
 * @return bool Whether any searches matched.
 */
function search_notifications_get(
    &$results,
    $user = '',
    $enabled_only = true,
    $search = '',
    $orderby = 2,
    $orderbydirection = 'DESC'
) {
    $conditions = [];
    $parameters = [];
    if ($user !== '') {
        $conditions[] = 's.owner = ?';
        $parameters = ['i', $user];
    }
    if ($enabled_only) {
        $conditions[] = 's.enabled = 1';
    }

    $columns = [
        1 => 's.ref',
        2 => 's.created',
        3 => 'u.username',
        4 => 's.title',
        8 => 's.enabled',
        11 => 's.checksum_matches',
    ];
    $column = $columns[$orderby] ?? 's.created';
    $direction = strtoupper($orderbydirection) === 'ASC' ? 'ASC' : 'DESC';
    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
    $results = ps_query(
        "SELECT s.ref, s.created, s.owner, s.title, s.display_name, s.search, s.restypes, s.archive, s.enabled,
                s.checksum, s.checksum_when, s.checksum_matches, s.checksum_data, s.checksum_data_previous, u.username
           FROM search_saved s JOIN user u ON s.owner = u.ref
           {$where} ORDER BY {$column} {$direction}, s.ref DESC",
        $parameters
    );
    // Resolve translated labels for filtering and title sorting. The usual date order
    // only needs descriptions for the visible page.
    if ($search !== '' || $orderby === 4) {
        $description_context = [];
        foreach ($results as &$watch) {
            $watch['description'] = search_notification_description($watch, $description_context);
            $description = implode(' ', array_merge($watch['description']['criteria'], $watch['description']['types']));
            $watch['sort_title'] = $watch['display_name'] ?? $description;
            $watch['filter_text'] = $watch['username'] . ' ' . $watch['display_name'] . ' ' . $description;
        }
        unset($watch);
        if ($search !== '') {
            $results = array_values(array_filter($results, static fn($watch) => mb_stripos($watch['filter_text'], $search) !== false));
        }
        if ($orderby === 4) {
            usort($results, static function ($a, $b) use ($direction) {
                $order = strnatcasecmp($a['sort_title'], $b['sort_title']);
                return ($direction === 'DESC' ? -$order : $order) ?: ($b['ref'] <=> $a['ref']);
            });
        }
    }
    return $results !== [];
}

function search_notification_add($search, $restypes, $archive)
{
    global $userref;
    if (ps_value("SELECT COUNT(*) AS value FROM search_saved WHERE owner = ? AND search = ? AND restypes = ?", array("i", $userref, "s", $search, "s", $restypes), 0) != 0) {
        return;     // we do not want dupes or empty searches
    }
    if ($archive == "") {
        $archive = 0;
    }
    $restypes_names = ps_query("SELECT name FROM resource_type WHERE ref IN (" .
    ps_param_insert(count(explode(",", $restypes))) . ")", ps_param_fill(explode(",", $restypes), "i"), "");

    // Because search can contain direct node IDs searches like @@257
    // We resolve them back into node names
    $rebuilt_search  = $search;
    $node_bucket     = array();
    $node_bucket_not = array();
    $searched_nodes  = resolve_given_nodes($rebuilt_search, $node_bucket, $node_bucket_not);

    foreach ($node_bucket as $searched_nodes) {
        $searched_node_data = array();

        foreach ($searched_nodes as $searched_node) {
            if (!get_node($searched_node, $searched_node_data)) {
                continue;
            }

            $rebuilt_search .= rebuild_specific_field_search_from_node($searched_node_data);
        }
    }
    $rebuilt_search = str_replace('"', '', $rebuilt_search);

    $title = '"' . $rebuilt_search . '"';
    $title .= ($restypes_names == "") ? "" : " (" . implode(',', array_map('i18n_get_translated', array_column($restypes_names, 'name'))) . ")";
    $title = mb_strcut($title, 0, 500);

    ps_query("INSERT INTO search_saved(created,owner,title,search,restypes,archive,enabled) VALUES (
			NOW(), ?, ?, ?, ? ,?, 1)", array("i", $userref, "s", $title, "s", $search, "s", $restypes, "s", $archive));
    search_notification_process($userref, sql_insert_id());
}

/**
 * Set the current user's display name for a watch, or clear it to use its description.
 *
 * @param int $ref Watch reference.
 * @param string $name Plain text entered by the owner.
 * @return bool Whether the submitted name is valid.
 */
function search_notification_rename(int $ref, string $name): bool
{
    $name = trim($name);
    if (mb_strlen($name) > 150 || $ref < 1) {
        return false;
    }
    ps_query(
        "UPDATE search_saved SET display_name = NULLIF(?, '') WHERE ref = ? AND owner = ?",
        ['s', $name, 'i', $ref, 'i', $GLOBALS['userref']]
    );
    return true;
}

function search_notification_delete($ref, $force = false)
{
    if ($force) {
        ps_query("DELETE FROM search_saved WHERE ref = ?", array("i", $ref));
    } else {
        global $userref;
        ps_query("DELETE FROM search_saved WHERE ref = ? AND owner = ?", array("i", $ref, "i", $userref));
    }
}

function search_notification_enable($ref, $force = false)
{
    if ($force) {
        ps_query("UPDATE search_saved SET enabled = 1 WHERE ref = ?", array("i", $ref));
    } else {
        global $userref;
        ps_query("UPDATE search_saved SET enabled = 1 WHERE ref = ? AND owner = ?", array("i", $ref, "i", $userref));
    }
}

function search_notification_disable($ref, $force = false)
{
    if ($force) {
        ps_query("UPDATE search_saved SET enabled = 0 WHERE ref = ?", array("i", $ref));
    } else {
        global $userref;
        ps_query("UPDATE search_saved SET enabled = 0 WHERE ref = ? AND owner = ?", array("i", $ref, "i", $userref));
    }
}

function search_notification_enable_all($force = false)
{
    if ($force) {
        ps_query("UPDATE search_saved SET enabled = 1", array());
    } else {
        global $userref;
        ps_query("UPDATE search_saved SET enabled = 1 WHERE owner = ?", array("i", $userref));
    }
}

function search_notification_disable_all($force = false)
{
    if ($force) {
        ps_query("UPDATE search_saved SET enabled = 0", array());
    } else {
        global $userref;
        ps_query("UPDATE search_saved SET enabled = 0 WHERE owner = ?", array("i", $userref));
    }
}

/**
 * Compare enabled watches with current search results and notify their owners of changes.
 *
 * @param int|string $owner Owner ref or -1 for all owners.
 * @param int|string $search_saved Watch ref or -1 for all watches.
 * @return void Writes new checksums and stores the previous match list on changes.
 */
function search_notification_process($owner = -1, $search_saved = -1)
{
    global $lang, $baseurl, $search_notification_max_thumbnails;

    $sql_and = "";
    $parameters = array();
    if ($owner != -1) {
        $sql_and = " AND owner = ?";
        $parameters = array("i", $owner);
    }
    if ($search_saved != -1) {
        $sql_and .= " AND ref = ?";
        $parameters = array_merge($parameters, array("i", $search_saved));
    }

    // Avoid loading two potentially large ID histories for every watch owned by this user.
    $saved_searches = ps_query(
        'SELECT ref, owner, title, display_name, search, restypes, archive, checksum
               FROM search_saved WHERE enabled = 1' . $sql_and . ' ORDER BY owner',
        $parameters
    );

    // Preserve provider ordering, full row callbacks and zero-result handling.
    $full_results = false;
    $result_hooks = [
        'external_search', 'search_provider_select', 'search_provider', 'alternativeresults',
        'modifyfetchrows', 'modifyselect',
        'modifyselect2', 'beforereturnresults', 'zero_search_results', 'search_pipeline_setup',
    ];
    foreach ($result_hooks as $hook_name) {
        if (get_hook_functions($hook_name) !== []) {
            $full_results = true;
            break;
        }
    }
    foreach ($saved_searches as $search) {
        // Special searches can order reduced columns differently.
        if ($full_results || str_contains((string) $search['search'], '!')) {
            $results = do_search($search['search'], $search['restypes'], 'resourceid', $search['archive']);
            $resources_found = is_array($results) ? array_column($results, 'ref') : [];
            unset($results);
        } else {
            $resources_found = search_resource_ids($search['search'], $search['restypes'], $search['archive']);
        }

        $checksum_data = implode(',', $resources_found);
        $checksum = sha1('#' . $checksum_data);
        $checksum_matches = count($resources_found);
        if ($checksum === $search['checksum']) {
            unset($resources_found, $checksum_data);
            continue;
        }

        if ($search['checksum'] != '') {
            // Do not send changes against a watch that was disabled or replaced during the search.
            $history = ps_query(
                'SELECT checksum_data FROM search_saved
                      WHERE ref = ? AND owner = ? AND enabled = 1 AND checksum = ? AND BINARY search = ?',
                ['i', $search['ref'], 'i', $search['owner'], 's', $search['checksum'], 's', $search['search']]
            );
            if ($history === []) {
                unset($resources_found, $checksum_data);
                continue;
            }
            $search['checksum_data'] = $history[0]['checksum_data'] ?? '';
            unset($history);
            $resources_existing = $search['checksum_data'] === '' ? [] : explode(',', $search['checksum_data']);
            $resources_subtracted_count = count(array_diff($resources_existing, $resources_found));
            $resources_added = array_diff($resources_found, $resources_existing);
            $resources_added_count = count($resources_added);
            unset($resources_existing, $resources_found);

            $changes = [];
            if ($resources_added_count > 0) {
                $label = $resources_added_count === 1
                    ? $lang['search_notifications_new match_found']
                    : $lang['search_notifications_new matches_found'];
                $changes[] = "{$resources_added_count} {$label}";
            }
            if ($resources_subtracted_count > 0) {
                $label = $resources_subtracted_count === 1
                    ? $lang['search_notifications_resource_no_longer_matches']
                    : $lang['search_notifications_resources_no_longer_match'];
                $changes[] = "{$resources_subtracted_count} {$label}";
            }
            $message = implode(" {$lang['and']} ", $changes)
                . " {$lang['search_notifications_for_watch_search']} "
                . escape($search['display_name'] ?? $search['title']) . "<br />";

            $added_to_message_count = 0;

            foreach ($resources_added as $resource_added) {
                if ($added_to_message_count == $search_notification_max_thumbnails) {
                    break;
                }

                $thumb_file = get_resource_path($resource_added, true, 'col');
                if (file_exists($thumb_file)) {
                    $thumb_url = get_resource_path($resource_added, false, 'col');
                    $message .= "<a href='{$baseurl}/pages/view.php?ref={$resource_added}"
                        . "&search={$search['search']}&restypes={$search['restypes']}&archive={$search['archive']}'";
                    $message .= " onclick='return ModalLoad(this,true);'>";
                    $message .= "<img src='{$thumb_url}' >";
                    $message .= "</a>";
                    $added_to_message_count++;
                }
            }

            $search['checksum_data_previous'] = $search['checksum_data'];
            $search['checksum_data'] = $checksum_data;

            message_add(
                $search['owner'],
                $message,
                search_notification_make_url($search)
            );
            unset($resources_added);
        }

        // finally update with the new checksum, timestamp and resources
        ps_query(
            'UPDATE search_saved SET checksum = ?, checksum_matches = ?, checksum_when = NOW(),
                    checksum_data_previous = checksum_data, checksum_data = ?
                  WHERE ref = ? AND BINARY search = ?',
            ['s', $checksum, 'i', $checksum_matches, 's', $checksum_data, 'i', $search['ref'], 's', $search['search']]
        );

        unset($resources_found, $checksum_data);
    }
}

function search_notification_make_url($watched_search)
{
    global $baseurl, $only_show_changes;

    $url = $baseurl . "/pages/search.php?restypes=" . urlencode($watched_search['restypes']) . "&archive=" . $watched_search['archive'] . "&search=";

    if ($only_show_changes) {
        $current = explode(',', $watched_search['checksum_data']);
        $previous = explode(',', $watched_search['checksum_data_previous']);

        $additions = array_diff($current, $previous);
        $removals = array_diff($previous, $current);

        $changes = array_merge($additions, $removals);
        if (count($changes) > 0) {
            $url .= urlencode('!list' . implode(':', $changes));
        }
    } else {
        $url .= urlencode($watched_search['search']);
    }

    return $url;
}

 /**
  * Delete all watched searches by user
  *
  * @param int  $user User ID
  *
  * @return void
  */
function search_notification_delete_by_owner($user): void
{
    ps_query("DELETE FROM search_saved WHERE owner = ?", array("i", $user));
}

/**
 * Render a watched-search mutation as a token-protected form.
 *
 * @param string $url Account page URL, including any current list filters.
 * @param array $params Callback parameters submitted in the POST body.
 * @param string $label Translated button text.
 * @param string $icon Optional icon class for a row action.
 * @return void
 */
function render_watched_search_action(string $url, array $params, string $label, string $icon = ''): void
{
    if ($GLOBALS['system_read_only']) {
        return;
    }
    ?>
    <form class="Inline" method="post" action="<?php echo escape($url); ?>"
        onsubmit="return CentralSpacePost(this, true);">
        <?php generateFormToken('watched_searches'); ?>
        <?php foreach ($params as $name => $value) { ?>
            <input type="hidden" name="<?php echo escape($name); ?>" value="<?php echo escape($value); ?>">
        <?php } ?>
        <button type="submit">
            <?php if ($icon !== '') { ?>
                <i aria-hidden="true" class="<?php echo escape($icon); ?>"></i>
            <?php } ?>
            <?php echo escape($label); ?>
        </button>
    </form>
    <?php
}

/**
 * Decode a geographic search into Leaflet south-west and north-east bounds.
 *
 * @param string $query Stored geographic search.
 * @return array|null Two latitude/longitude pairs, or null for a malformed or empty rectangle.
 */
function search_notification_geo_bounds(string $query): ?array
{
    $coordinate = '(m?\d+(?:p\d+)?(?:e[+m]?\d+)?)';
    if (!preg_match("/^!geo{$coordinate}b{$coordinate}t{$coordinate}b{$coordinate}$/D", trim($query), $matches)) {
        return null;
    }

    [$south, $west, $north, $east] = array_map(
        static fn(string $value): float => (float) strtr($value, ['m' => '-', 'p' => '.']),
        array_slice($matches, 1)
    );
    if ($south < -90 || $north > 90 || $south >= $north || $west < -180 || $east > 180 || $west >= $east) {
        return null;
    }
    return [[$south, $west], [$north, $east]];
}

/**
 * Load an invalid geographic watch the current user may repair.
 *
 * @param int $ref Watch reference.
 * @return array|null Current watch identity and query, or null if unavailable for repair.
 */
function search_notification_repairable_map(int $ref): ?array
{
    if ($GLOBALS['system_read_only'] || $GLOBALS['disable_geocoding'] || is_anonymous_user()) {
        return null;
    }
    $watch = ps_query(
        'SELECT owner, search FROM search_saved WHERE ref = ? AND owner = ?',
        ['i', $ref, 'i', $GLOBALS['userref']]
    )[0] ?? null;
    if (!$watch) {
        return null;
    }
    [$area, $remaining] = split_special_search(trim($watch['search']));
    if ($area === null || !str_starts_with($area, '!geo') || $remaining !== '') {
        return null;
    }
    return search_notification_geo_bounds($area) === null ? $watch : null;
}

/**
 * Replace an invalid geographic watch and start a new notification baseline.
 *
 * @param int $ref Watch reference.
 * @param string $query Newly selected geographic search.
 * @return bool Whether the replacement was saved.
 */
function search_notification_repair_map(int $ref, string $query): bool
{
    $watch = search_notification_repairable_map($ref);
    if (!$watch || search_notification_geo_bounds($query) === null) {
        return false;
    }
    ps_query(
        'UPDATE search_saved SET search = ?, checksum = NULL, checksum_when = NULL, checksum_matches = NULL,
            checksum_data = NULL, checksum_data_previous = NULL WHERE ref = ? AND owner = ? AND BINARY search = ?',
        ['s', $query, 'i', $ref, 'i', $watch['owner'], 's', $watch['search']]
    );
    return sql_affected_rows() === 1;
}

/**
 * Describe a watched search using the current user's visible fields and resource types.
 *
 * @param array $watch Saved search, resource type list and workflow states.
 * @param array $context Optional display cache shared between rows for the same viewer.
 * @return array{criteria: list<string>, types: list<string>} Plain text for the list, translated at display time.
 */
function search_notification_description(array $watch, array &$context = []): array
{
    global $lang;

    $query = trim((string) $watch['search'], " \t\r\n,");
    $criteria = [];
    $types = [];
    $selected = (string) $watch['restypes'];
    if ($selected !== '' && !str_starts_with($selected, 'Global') && !str_starts_with($query, '!collection')) {
        $context['types'] ??= array_column(get_resource_types('', true, false, true), 'name', 'ref');
        $available = $context['types'];
        $matches = array_intersect_key($available, array_flip(explode(',', $selected)));
        if ($matches !== $available) {
            $types = $matches ? array_values($matches) : [$lang['watched_search_unavailable_filter']];
        }
    }

    [$special, $remaining] = split_special_search($query);
    if ($special !== null) {
        if (str_starts_with($special, '!geo')) {
            $bounds = search_notification_geo_bounds($special);
            if ($bounds === null) {
                $criteria[] = $lang['watched_search_invalid_map_area'];
            } else {
                [[$south, $west], [$north, $east]] = $bounds;
                $latitude = ($south + $north) / 2;
                $longitude = ($west + $east) / 2;
                $centre = sprintf(
                    '%.2f°%s, %.2f°%s',
                    abs($latitude),
                    $latitude < 0 ? 'S' : 'N',
                    abs($longitude),
                    $longitude < 0 ? 'W' : 'E'
                );
                $criteria[] = sprintf($lang['watched_search_map_area'], $centre);
            }
        } elseif (preg_match('/^!last(\d+)$/D', $special, $parts)) {
            $count = (int) $parts[1];
            $criteria[] = $count === 1 ? $lang['watched_search_most_recent'] : sprintf($lang['watched_search_recent'], $count);
        } elseif (preg_match('/^!(collection|resource|related)(\d+)$/D', $special, $parts)) {
            $labels = ['collection' => 'collection', 'resource' => 'resourceid', 'related' => 'relatedresources'];
            $criteria[] = $lang[$labels[$parts[1]]] . ' #' . $parts[2];
        } elseif (preg_match('/^!(empty|hasdata)(\d+)$/D', $special, $parts)) {
            $field = metadata_field_view_access($parts[2]) ? get_resource_type_field($parts[2]) : false;
            $criteria[] = $field
                ? $lang['search_title_' . $parts[1]] . ' ' . lang_or_i18n_get_translated($field['title'], 'fieldtitle-')
                : $lang['watched_search_unavailable_filter'];
        } else {
            $labels = ['!unused' => 'uncollectedresources',
                '!nopreview' => 'nopreviewresources', '!nodownloads' => 'nodownloads',
                '!archivepending' => 'resourcespendingarchive',
                '!userpending' => 'userpending', '!integrityfail' => 'file_integrity_fail_search',
                '!locked' => 'locked_resource_search'];
            $label = isset($labels[$special])
                ? $lang[$labels[$special]]
                : hook('watchedsearchdescription', '', [$special], true);
            $criteria[] = is_string($label) && $label !== '' ? $label : $special;
        }
    }
    // Retain quoted phrases and commas within them, including legacy quoted field conditions.
    preg_match_all('/(?:[^\s,"]+|"(?:\\\\.|[^"\\\\])*")+/u', $remaining, $words);
    if (!isset($context['by_name']) && (str_contains($remaining, ':') || str_contains($remaining, NODE_TOKEN_PREFIX))) {
        $fields = array_filter(get_resource_type_fields(), static fn($field) => metadata_field_view_access($field['ref']));
        $context['by_name'] = array_column($fields, null, 'name');
        $context['by_ref'] = array_column($fields, null, 'ref');
    }
    preg_match_all('/@@!?(\d+)/', $remaining, $node_refs);
    $nodes = array_column(get_nodes_by_refs(array_unique($node_refs[1])), null, 'ref');
    $previous_text = false;
    foreach ($words[0] as $word) {
        $term = trim($word, '"');
        if ($term === '' || $term === '*') {
            continue;
        }
        if (preg_match('/^(?:@@!?\d+)+$/D', $term)) {
            preg_match_all('/@@(!?)(\d+)/', $term, $parts, PREG_SET_ORDER);
            $values = [];
            foreach ($parts as [, $negated, $ref]) {
                $node = $nodes[$ref] ?? [];
                $field = $context['by_ref'][$node['resource_type_field'] ?? 0] ?? null;
                $values[] = $field
                    ? lang_or_i18n_get_translated($field['title'], 'fieldtitle-')
                        . ($negated === '!' && count($parts) === 1 ? ' ' . trim($lang['filter_is_not_in']) . ' ' : ': ')
                        . i18n_get_translated($node['name'])
                    : $lang['watched_search_unavailable_filter'];
            }
            $logic = $GLOBALS['category_tree_search_use_and_logic'] ? 'filter_and' : 'filter_or';
            $criteria[] = implode(' ' . $lang[$logic] . ' ', $values);
        } elseif (str_contains($term, ':')) {
            [$name, $value] = explode(':', $term, 2);
            $field = $context['by_name'][ltrim($name, '-')] ?? null;
            $labels = ['basicyear' => 'year', 'basicmonth' => 'month', 'basicday' => 'day',
                'startdate' => 'fromdate', 'enddate' => 'todate', FULLTEXT_SEARCH_PREFIX => 'search_full_text'];
            $label = $field
                ? lang_or_i18n_get_translated($field['title'], 'fieldtitle-')
                : ($lang[$labels[$name] ?? ''] ?? '');
            if ($label === '') {
                $criteria[] = $lang['watched_search_unavailable_filter'];
            } elseif ($value !== '') {
                if (
                    $field && in_array($field['type'], $GLOBALS['DATE_FIELD_TYPES'])
                    && preg_match('/^range(?:start([\d-]+))?(?:end([\d-]+))?$/D', $value, $range)
                ) {
                    $from = !empty($range[1]) ? $lang['from'] . ' ' . $range[1] : '';
                    $to = !empty($range[2]) ? $lang['to'] . ' ' . $range[2] : '';
                    $value = trim($from . ' ' . $to);
                } else {
                    $options = array_filter(explode(';', trim($value, '"')), 'strlen');
                    if ($field && in_array($field['type'], $GLOBALS['FIXED_LIST_FIELD_TYPES'])) {
                        $ids = resolve_search_node_names($field, $options);
                        $names = array_column(get_nodes_by_refs(array_filter($ids)), 'name', 'ref');
                        foreach ($options as &$option) {
                            $option = $names[$ids[$option]] ?? $option;
                        }
                        unset($option);
                    }
                    $value = implode(' ' . $lang['filter_or'] . ' ', array_map('i18n_get_translated', $options));
                }
                $separator = str_starts_with($name, '-') ? ' ' . trim($lang['filter_is_not_in']) . ' ' : ': ';
                $criteria[] = $label . $separator . $value;
            }
        } else {
            $term = str_replace(';', ' ' . $lang['filter_or'] . ' ', $term);
            if ($previous_text) {
                $criteria[array_key_last($criteria)] .= ' ' . $term;
            } else {
                $criteria[] = $term;
            }
            $previous_text = true;
            continue;
        }
        $previous_text = false;
    }
    $states = array_filter(explode(',', (string) $watch['archive']), 'strlen');
    if ($states && $states !== ['0']) {
        $names = array_intersect_key(get_workflow_state_names(), array_flip($states));
        $criteria[] = $lang['status'] . ': ' . ($names
            ? implode(', ', array_map('i18n_get_translated', $names))
            : $lang['watched_search_unavailable_filter']);
    }
    if (!$criteria && $types) {
        $criteria[] = implode(', ', $types);
        $types = [];
    }
    return ['criteria' => $criteria ?: [$lang['allresources']], 'types' => $types];
}

function add_watch_search_action($options)
{
    global $lang, $watched_searches_url, $search, $restypes, $archive, $k, $system_read_only, $anonymous_login, $username;



    if (isset($anonymous_login) && $username == $anonymous_login) {
        return $options;
    }

    if ($k != '' || $system_read_only) {
        return false;
    }

    // Prevent watch if search criteria are absent
    if (
        (!isset($search)   || $search == '')
        && (!isset($restypes) || $restypes == '')
        && (!isset($archive)  || $archive == '')
    ) {
        return array();
    }

    $option = array(
        'value'     => 'watch_this_search',
        'label'     => $lang['search_notifications_watch_this_search'],
        'data_attr' => array(
            'url' => escape($watched_searches_url),
            'params' => escape(encode_js_value([
                'callback' => 'add', 'search' => $search, 'restypes' => $restypes, 'archive' => $archive,
            ])),
        ),
        'category' => ACTIONGROUP_ADVANCED
    );

    array_push($options, $option);

    return $options;
}

/**
 * Submit the search or collection action with the same token as the account form.
 *
 * @param string $id Search actions dropdown ID.
 * @return string JavaScript switch case for the shared action handler.
 */
function watched_search_action_js(string $id): string
{
    $selector = encode_js_value('#' . $id . ' option:selected');
    $token = generate_csrf_js_object('watched_searches');
    return <<<JS
    case 'watch_this_search': {
        const option = jQuery({$selector});
        const form = jQuery('<form>', {method: 'post', action: option.data('url')});
        const fields = {...option.data('params'), ...{$token}};
        Object.entries(fields).forEach(([name, value]) => {
            jQuery('<input>', {type: 'hidden', name: name, value: value}).appendTo(form);
        });
        CentralSpacePost(form[0], true);
        break;
    }
    JS;
}

function render_watch_search_hint()
{
    global $lang, $search, $restypes, $archive, $watched_searches_url, $k;

    if ($k === '' && !is_anonymous_user() && !$GLOBALS['system_read_only']) {
        render_watched_search_action(
            $watched_searches_url,
            ['callback' => 'add', 'search' => $search, 'restypes' => $restypes, 'archive' => $archive],
            $lang['search_notifications_notify_me']
        );
    }
}

function render_watched_searches_link()
{
    global $lang, $watched_searches_url;

    render_admin_page_link(
        $watched_searches_url,
        'icon-eye',
        $lang['search_notifications_watched_searches'],
        $lang['search_notifications_watched_searches-tooltip'],
        ['compact' => getval('menu_only', '') === 'true']
    );
}
