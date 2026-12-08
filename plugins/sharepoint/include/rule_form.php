<?php

declare(strict_types=1);

/** Render a draft or existing rule in the normal admin form layout. Preserve input after validation errors. */
function sharepoint_render_rule_form(string $url, string $section, ?array $rule, array $location, array $posted): void
{
    global $lang, $baseurl_short;
    $data = ($rule ?? []) + ($rule['config'] ?? []) + [
        'ref' => 0, 'name' => '', 'enabled' => false, 'site_id' => $location['site'],
        'drive_id' => $location['drive'], 'folder_id' => $location['folder'], 'interval_minutes' => 60,
        'include_subfolders' => false, 'update_existing' => true, 'collection' => 0, 'saved_search' => 0,
        'source' => 'collection', 'filter' => 0,
        'initial_state' => -2, 'resource_type' => 1, 'removal_state' => '', 'removed' => 'remove',
        'ineligible' => 'remove', 'rendition' => '', 'defaults' => [], 'columns' => [],
    ];
    foreach (['defaults', 'columns'] as $field) {
        $data[$field] = json_encode((object) $data[$field], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }
    if ($posted !== []) {
        foreach (['enabled', 'include_subfolders', 'update_existing'] as $flag) {
            $data[$flag] = isset($posted[$flag]);
        }
        foreach (array_intersect_key($posted, $data) as $key => $value) {
            if (is_string($value)) {
                $data[$key] = $value;
            }
        }
    }
    $text = static fn(string $field, bool $area = false, int $width = 420) => config_text_input(
        $field,
        $lang['sharepoint_' . $field],
        $data[$field],
        width: $width,
        textarea: $area,
        title: ''
    );
    $select = static fn(string $field, array $options) => config_single_select(
        $field,
        $lang['sharepoint_' . $field],
        $data[$field] ?? '',
        $options,
        title: ''
    );
    $checkbox = static function (string $field) use ($lang, $data): void { ?>
        <div class="Question">
            <label for="<?php echo escape($field); ?>"><?php echo escape($lang['sharepoint_' . $field]); ?></label>
            <input type="checkbox" id="<?php echo escape($field); ?>" name="<?php echo escape($field); ?>"
                   value="1" <?php echo $data[$field] ? 'checked' : ''; ?>>
            <div class="clearerleft"></div>
        </div>
    <?php };
    $action = generateURL($url, ['section' => $section, 'edit' => 1, 'ref' => $data['ref']]);
    ?>
    <p><?php echo escape($lang['sharepoint_rule_help']); ?></p>
    <p>
        <a href="<?php echo escape(generateURL($url, ['section' => 'connection'])); ?>">
            <i class="icon-globe" aria-hidden="true"></i>
            <?php echo escape($lang['sharepoint_browse']); ?>
        </a>
    </p>
    <form method="post" action="<?php echo escape($action); ?>">
        <?php
        generateFormToken('sharepoint-rule');
        render_hidden_input('direction', $section);
        render_hidden_input('ref', (string) ($rule['ref'] ?? 0));
        $text('name');
        $checkbox('enabled');
        foreach (['site_id', 'drive_id', 'folder_id'] as $key) {
            if ($rule) {
                render_hidden_input($key, (string) $rule[$key]);
                echo '<p><strong>' . escape($lang['sharepoint_' . $key]) . '</strong> ' . escape($rule[$key]) . '</p>';
            } else {
                $text($key, width: 640);
            }
        }
        config_integer_input(
            'interval_minutes',
            $lang['sharepoint_interval_minutes'],
            (string) $data['interval_minutes'],
            1,
            525600
        );
        $collections = sharepoint_collection_choices((int) $data['collection']);
        if ($section === 'import') {
            config_single_select(
                'collection',
                $lang['sharepoint_import_collection'],
                $data['collection'],
                [0 => $lang['sharepoint_no_collection']] + $collections,
                title: ''
            );
            $states = get_workflow_state_names();
            unset($states[3], $states[$GLOBALS['resource_deletion_state'] ?? 3]);
            $select('resource_type', array_column(get_resource_types(), 'name', 'ref'));
            $select('initial_state', $states);
            $checkbox('include_subfolders');
            $checkbox('update_existing');
            $archive_states = array_filter($states, static fn($id) => $id > 0, ARRAY_FILTER_USE_KEY);
            $select('removal_state', ['' => $lang['sharepoint_retain']] + $archive_states);
            $text('defaults', true);
        } else {
            $select('source', [
                'collection' => $lang['sharepoint_collection'],
                'filter' => $lang['sharepoint_filter'],
                'all' => $lang['sharepoint_source_all'],
            ]);
            ?>
            <div data-sharepoint-source="collection" <?php echo $data['source'] === 'collection' ? '' : 'hidden'; ?>>
                <?php $select('collection', [0 => $lang['selectcollection']] + $collections); ?>
                <?php config_integer_input(
                    'saved_search',
                    $lang['sharepoint_saved_search'],
                    (string) $data['saved_search'],
                    0,
                    PHP_INT_MAX
                ); ?>
            </div>
            <div data-sharepoint-source="filter" <?php echo $data['source'] === 'filter' ? '' : 'hidden'; ?>>
                <?php
                $filters = array_column(get_filters('name'), 'name', 'ref');
                if ($data['filter'] && !isset($filters[$data['filter']])) {
                    $filters[(int) $data['filter']] = $lang['sharepoint_filter_unavailable'];
                }
                $select('filter', [0 => $lang['sharepoint_select_filter']] + $filters);
                ?>
                <p>
                    <a href="<?php echo escape($baseurl_short . 'pages/admin/admin_filter_manage.php'); ?>"
                       target="_blank" rel="noopener">
                        <i class="icon-funnel" aria-hidden="true"></i>
                        <?php echo escape($lang['sharepoint_manage_filters']); ?>
                    </a>
                </p>
            </div>
            <script>
                (() => {
                    const source = document.getElementById('source');
                    source.addEventListener('change', () => {
                        source.form.querySelectorAll('[data-sharepoint-source]').forEach(section => {
                            section.hidden = section.dataset.sharepointSource !== source.value;
                        });
                    });
                })();
            </script>
            <?php
            $sizes = array_column(get_all_image_sizes(), 'name', 'id');
            $select('rendition', ['' => $lang['sharepoint_original']] + $sizes);
            $choices = ['remove' => $lang['sharepoint_remove'], 'retain' => $lang['sharepoint_retain']];
            $select('removed', $choices);
            $select('ineligible', $choices);
        }
        $text('columns', true);
        ?>
        <button type="submit" name="action" value="save"><?php echo escape($lang['sharepoint_save']); ?></button>
    </form>
    <?php
}
