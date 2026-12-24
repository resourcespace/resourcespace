<?php
/**
 * Adds a custom panel to the resource view page displaying detected faces and tagging options.
 *
 * The dedicated tagging page and the legacy resource view both call this hook.
 * It queries the `resource_face` table for any faces detected in the current resource, and if found,
 * renders a table showing cropped face previews along with a dropdown to tag the face with a named person.
 * It also includes a link to perform a face similarity search (`!face<ID>`).
 *
 * Image dimensions are used to correctly crop and scale face previews for display using CSS background properties.
 * Tagging actions call the `faces_set_node` API to save the selected name for each face.
 *
 * @return bool  Returns false to allow further custom panels to be rendered after this one.
 *
 * @global array  $lang              Global language strings.
 * @global int    $ref               Resource ID being viewed.
 * @global string $baseurl           Base URL of the ResourceSpace installation.
 * @global int    $faces_tag_field   The metadata field used to tag faces with person names.
 *
 * @uses ps_query()
 * @uses faces_panel_image()
 * @uses try_getimagesize()
 * @uses get_resource_nodes()
 * @uses generateURL()
 * @uses generate_csrf_js_object()
 */
function HookFacesViewCustompanels()
{
    global $lang, $ref, $baseurl, $faces_tag_field;

    if (
        ($GLOBALS['display'] ?? '') === 'resource_preview'
        || checkperm('faces-v')
        || !metadata_field_view_access($faces_tag_field)
    ) {
        return false;
    }

    $faces = ps_query(
        'SELECT ref, det_score, bbox, node FROM resource_face WHERE resource = ? ORDER BY ref',
        ['i', $ref]
    );
    if ($faces === []) {
        return false;
    }

    $panel_image = faces_panel_image((int) $ref);
    if ($panel_image === false) {
        return false;
    }

    $dimensions = try_getimagesize($panel_image['path']);
    if ($dimensions === false) {
        return false;
    }
    [$image_width, $image_height] = $dimensions;
    $face_url = $panel_image['url'];

    $can_edit_tag = get_edit_access($ref) && metadata_field_edit_access($faces_tag_field);
    $field = $can_edit_tag ? get_resource_type_field($faces_tag_field) : false;
    if (!$can_edit_tag) {
        $nodes = get_resource_nodes($ref, $faces_tag_field, true);
    } elseif ($field && (int) $field['type'] === FIELD_TYPE_DYNAMIC_KEYWORDS_LIST) {
        $field['field_constraint'] = 1;
        $nodes = get_nodes($field['ref'], active_only: true, refs: array_column($faces, 'node'));
    } else {
        $field = false;
        $nodes = [];
    }
    $nodes = array_column($nodes, null, 'ref');
    ?>
    <div class="RecordBox">
        <div class="RecordPanel">
            <div class="Title"><?php echo escape($lang["faces-detected-faces"]); ?></div>
            <div class="Listview">
                <table class="ListviewStyle">
                    <tr>
                        <th><?php echo escape($lang["faces-detected-face"]); ?></th>
                        <th><?php echo escape($lang["faces-confidence"]); ?></th>
                        <th><?php echo escape($lang["faces-name"]); ?></th>
                        <th><?php echo escape($lang["actions"]); ?></th>
                    </tr>
                    <?php
                    foreach ($faces as $face) {
                        $bbox = json_decode($face["bbox"], true);
                        if (!is_array($bbox) || count($bbox) !== 4) {
                            continue;
                        }

                        list($x1, $y1, $x2, $y2) = $bbox;

                        // Clamp and calculate face box size
                        $x1 = max(0, min($image_width, $x1));
                        $y1 = max(0, min($image_height, $y1));
                        $x2 = max(0, min($image_width, $x2));
                        $y2 = max(0, min($image_height, $y2));

                        $face_width = $x2 - $x1;
                        $face_height = $y2 - $y1;

                        if ($face_width <= 0 || $face_height <= 0) {
                            continue;
                        }

                        // Ensure the DISPLAYED face is at least 100px wide and at most 200px wide
                        $min_display_width = 100;
                        $max_display_width = 200;
                        $scale = min($max_display_width / $face_width, max($min_display_width / $face_width, 1.0));

                        // Scaled face box size
                        $crop_width = $face_width * $scale;
                        $crop_height = $face_height * $scale;

                        // Background properties
                        $bg_pos_x = -$x1 * $scale;
                        $bg_pos_y = -$y1 * $scale;
                        $bg_size_x = $image_width * $scale;
                        $bg_size_y = $image_height * $scale;

                        $style = sprintf(
                            "width:%.0fpx;height:%.0fpx;background-image:url('%s');background-position:%.0fpx %.0fpx;background-size:%.0fpx %.0fpx;background-repeat:no-repeat;border:1px solid #ccc;",
                            $crop_width,
                            $crop_height,
                            $face_url,
                            $bg_pos_x,
                            $bg_pos_y,
                            $bg_size_x,
                            $bg_size_y
                        );

                        // Compare edits with the displayed value so hidden or inactive names are not cleared.
                        $node = $nodes[$face['node']] ?? null;
                        ?>
                        <tr data-face="<?php echo (int) $face['ref']; ?>"
                            data-node="<?php echo (int) ($node['ref'] ?? 0); ?>">
                            <td>
                                <div style="<?php echo escape($style); ?>"></div>
                            </td>
                            <td><?php echo round($face["det_score"] * 100, 2) ?>%</td>
                            <td>
                                <?php
                                if (!$can_edit_tag) {
                                    echo escape($node['translated_name'] ?? '');
                                } elseif (!$field) {
                                    echo escape($lang['faces-tag-field-not-set']);
                                } else {
                                    $name = 'face_' . (int) $face['ref'];
                                    $field['node_options'] = $node === null ? [] : [$node];
                                    $selected_nodes = [$face['node']];
                                    $multiple = false;
                                    include dirname(__FILE__, 4) . '/pages/edit_fields/9.php';
                                }
                                ?>
                            </td>
                            <td>
                                <?php $search_url = generateURL("{$baseurl}/pages/search.php", array("search" => "!face" . $face["ref"])); ?>
                                <a href="<?php echo escape($search_url) ?>" onClick="return CentralSpaceLoad(this,true);">
                                    <i class="icon-search"></i>&nbsp;<?php echo escape($lang["faces-find-matching"]); ?>
                                </a>
                            </td>
                        </tr>
                    <?php } ?>
                </table>
            </div>
        </div>
    </div>

    <?php
    if (!$field) {
        return false;
    }
    ?>
    <script>
        // Save just the changed face. An unrelated name in the metadata field must survive a correction.
        function AutoSave() {
            document.querySelectorAll('tr[data-face]').forEach(row => {
                const node = Number(row.querySelector('.keywordselected')?.id.replace('nodeselected', '') || 0);
                if (row.inert || node === Number(row.dataset.node)) return;
                row.inert = true;
                const failed = () => styledalert(errortext, <?php echo encode_js_value($lang['error']); ?>);
                api('faces_set_node', {resource: <?php echo (int) $ref; ?>, face: row.dataset.face, node},
                    saved => {
                        if (saved === true) row.dataset.node = String(node);
                        else failed();
                    },
                    <?php echo generate_csrf_js_object('faces_tag'); ?>,
                    {onError: failed, onEnd: () => { row.inert = false; }});
            });
        }
    </script>
    <?php
    return false; # Allow further custom panels
}
