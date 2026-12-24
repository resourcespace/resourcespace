<?php

/**
 * Render this resource's usage records and permitted actions.
 *
 * @param array $resource Authorised resource.
 * @param bool $in_panel Use the Rights table and in-panel navigation instead of classic links.
 * @return void
 */
function render_resource_usage_list(array $resource, bool $in_panel): void
{
    global $lang, $baseurl_short;

    $ref = (int) $resource['ref'];
    $records = ps_query(
        'SELECT ref, usage_location, usage_medium, description, usage_date
           FROM resource_usage
          WHERE resource = ?
       ORDER BY ref',
        ['i', $ref]
    );
    $create = resource_usage_can_write($resource, true);
    if (!$create && !$records) {
        return;
    }
    $edit = $records && resource_usage_can_write($resource, false);
    $url = $baseurl_short . 'plugins/resource_usage/pages/';
    $columns = ['usage_ref', 'usage_location', 'usage_medium', 'description', 'usage_date'];
    $tools = ['edit' => 'square-pen', 'delete' => 'trash-2'];
    $params = $in_panel ? resource_view_context() : [];
    $params['resource'] = $ref;
    $params['rights_panel'] = 'usage';
    ?>
    <div class="resource-usage-records<?php echo $in_panel ? ' resource-rights-list' : ''; ?>">
        <div class="resource-rights-heading">
            <h5 class="single-resource-section-heading">
                <?php echo escape($lang['resource_usage']); ?>
                <?php render_help_link('plugins/resource-usage'); ?>
            </h5>
            <?php if ($create) { ?>
                <a href="<?php echo escape(generateURL(
                    $url . 'edit.php',
                    $params,
                    $in_panel ? ['ref' => 'new', 'rights_create' => '1'] : []
                )); ?>"
                    <?php if ($in_panel) { ?>
                        data-resource-content-link data-resource-content-transition="open"
                        data-resource-rights-create="usage"
                    <?php } else { ?>
                        onclick="return CentralSpaceLoad(this, true);"
                    <?php } ?>>
                    <i class="icon-plus" aria-hidden="true"></i>
                    <?php echo escape($lang['create_new_usage']); ?>
                </a>
            <?php } ?>
        </div>
        <?php if (!$records) { ?>
            <p><?php echo escape($lang['resource_usage_empty']); ?></p>
        <?php } else { ?>
            <?php if ($in_panel) {
                render_resource_rights_table_controls();
            } ?>
            <div class="table">
                <div class="Listview">
                    <table class="ListviewStyle rights-table">
                        <tr class="ListviewTitleStyle">
                            <?php foreach ($columns as $label) { ?>
                                <th scope="col"><?php echo escape($lang[$label]); ?></th>
                            <?php } ?>
                            <?php if ($edit) { ?>
                                <th scope="col"><div class="ListTools"><?php echo escape($lang['tools']); ?></div></th>
                            <?php } ?>
                        </tr>
                        <?php foreach ($records as $record) { ?>
                            <tr>
                                <td><?php echo (int) $record['ref']; ?></td>
                                <td class="rights-table-text"><?php echo escape($record['usage_location']); ?></td>
                                <td class="rights-table-text"><?php echo escape($record['usage_medium']); ?></td>
                                <td class="rights-table-text"><?php echo escape($record['description']); ?></td>
                                <td><?php echo escape(nicedate($record['usage_date'])); ?></td>
                                <?php if ($edit) { ?>
                                    <td>
                                        <div class="ListTools resource-table-tools">
                                            <?php foreach ($tools as $action => $icon) { ?>
                                                <a href="<?php echo escape(generateURL(
                                                    $url . $action . '.php',
                                                    $params,
                                                    ['ref' => (int) $record['ref']]
                                                )); ?>"
                                                    <?php if ($in_panel) { ?>
                                                        data-resource-content-link
                                                        data-resource-content-transition="open"
                                                    <?php } else { ?>
                                                        onclick="return CentralSpaceLoad(this, true);"
                                                    <?php } ?>
                                                    title="<?php echo escape($lang[$action . '_usage']); ?>"
                                                    aria-label="<?php echo escape($lang[$action . '_usage']); ?>">
                                                    <i class="icon-<?php echo escape($icon); ?>" aria-hidden="true"></i>
                                                </a>
                                            <?php } ?>
                                        </div>
                                    </td>
                                <?php } ?>
                            </tr>
                        <?php } ?>
                    </table>
                </div>
            </div>
        <?php } ?>
    </div>
    <?php
}
