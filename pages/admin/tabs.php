<?php
include '../../include/boot.php';
include '../../include/authenticate.php';

if (!acl_can_manage_tabs()) {
    exit($lang['error-permissiondenied']);
}

// [Sorting functionality]
$tab_orderby = getval('tab_orderby', 'order_by');
$tab_sort = (strtoupper(getval('tab_sort', 'ASC')) === 'DESC') ? 'DESC' : 'ASC';

// [URL]
$admin_tabs_management_page = "{$baseurl}/pages/admin/tabs.php";
$request_params = [
    'tab_orderby'  => $tab_orderby,
    'tab_sort' => $tab_sort,
];
$admin_tabs_management_page_url = generateURL($admin_tabs_management_page, $request_params);

// [Action] Create new record
$new_tab_name = trim(getval('new_tab_name', ''));
if ($new_tab_name !== '' && enforcePostRequest(false)) {
    $new_tab_ref = create_tab(['name' => $new_tab_name]);
    if ($new_tab_ref !== false) {
        redirect($admin_tabs_management_page_url);
    }

    $admin_tabs_management_error = "{$lang['error_fail_save']} -- $new_tab_name";
}

$tab_records = get_tabs_with_usage_count([
    'order_by' => [$tab_orderby, $tab_sort],
    'limit' => ['per_page' => -1, 'offset' => 0],
]);

$table_info = [
    'class' => 'SystemTabs',
    'headers' => [
        'reorder_handle' => ['name' => '', 'sortable' => false, 'html' => true],
        'ref' => ['name' => $lang['property-reference'], 'sortable' => true],
        'name' => ['name' => $lang['name'], 'sortable' => false, 'html' => true, 'width' => '50%'],
        'usage' => ['name' => $lang['usage'], 'sortable' => false],
        'tools' => ['name' => $lang['tools'], 'sortable' => false, 'width' => '20%']
    ],

    'orderbyname' => 'tab_orderby',
    'orderby' => $tab_orderby,
    'sortname' => 'tab_sort',
    'sort' => $tab_sort,

    'defaulturl' => $admin_tabs_management_page,
    'params' => $request_params,
    'data' => [],
];

foreach ($tab_records['data'] as $tab_record) {
    $tab_record['reorder_handle'] = $tab_orderby === 'order_by' && $tab_sort === 'ASC'
        ? '<i class="icon-arrow-down-up"></i>'
        : '';
    $tab_record['name'] = sprintf(
        '<span>%s</span><input name="tab_name_inline_edit_%s" type="text" class="DisplayNone" value="%s">',
        escape(i18n_get_translated($tab_record['name'])),
        escape($tab_record['ref']),
        escape($tab_record['name'])
    );
    $tab_record['usage'] = sprintf(
        '%s %s, %s %s',
        $tab_record['usage_rtf'],
        mb_strtolower($lang['admin_resource_type_fields']),
        $tab_record['usage_rt'],
        mb_strtolower($lang['resourcetypes'])
    );

    // Allow users to delete tabs except the Default one which is always ID #1 (created by dbstruct).
    if ($tab_record['ref'] > 1) {
        $tab_record['tools'] = [
            [
                'icon' => 'icon-trash-2',
                'text' => $lang['action-delete'],
                'url' => '#',
                'modal' => false,
                'onclick' => "return delete_tabs(this, [{$tab_record['ref']}]);",
            ],
        ];
    }

    $tab_record['tools'][] = [
        'icon' => 'icon-square-pen',
        'text' => $lang['action-edit'],
        'url' => '#',
        'modal' => false,
        'onclick' => "return update_tab(this, {$tab_record['ref']}, \"init_edit\");"
    ];

    // Save & Cancel buttons for when editing a tab record
    $tab_record['tools'][] = [
        'icon' => 'icon-x',
        'text' => $lang['cancel'],
        'url' => '#',
        'url:class' => 'DisplayNone',
        'modal' => false,
        'onclick' => "return update_tab(this, {$tab_record['ref']}, \"cancel\");"
    ];
    $tab_record['tools'][] = [
        'icon' => 'icon-save',
        'text' => $lang['save'],
        'url' => '#',
        'url:class' => 'DisplayNone',
        'modal' => false,
        'onclick' => "return update_tab(this, {$tab_record['ref']}, \"save\");"
    ];

    $table_info['data'][] = $tab_record;
}

include '../../include/header.php';
?>

<?php
render_admin_page_header($lang["system_tabs"], [
        ['title' => $lang['systemsetup'], 'href' => "{$baseurl_short}pages/admin/admin_home.php"],
        ['title' => $lang['system_tabs'], 'help' => 'systemadmin/manage-tabs'],
    ], description: $lang['manage_tabs_instructions']);
?>
<div class="main-content BasicsBox">
    <?php render_top_page_error_style($admin_tabs_management_error ?? ''); ?>

    <?php render_table($table_info, $lang['no_results_found']); ?>

    <!-- Create new tab form -->
    <form method="post" action="<?php echo $admin_tabs_management_page_url; ?>" onsubmit="return CentralSpacePost(this, false);">
        <?php generateFormToken('admin_tabs'); ?>
        <div class="Question">
            <label for="new_tab_name"><?php echo escape($lang['tabs_create_new']); ?></label>
            <div class="tickset">
                <div class="Inline">
                    <input name="new_tab_name" type="text" value="" id="new_tab_name" class="shrtwidth">
                </div>
                <div class="Inline">
                    <input
                        name="action_create"
                        type="submit"
                        value="<?php echo escape($lang['create']); ?>"
                        onclick="return (this.form.elements[0].value != '');"
                    >
                </div>
            </div>
            <div class="clearerleft"></div>
        </div>
    </form>
</div>

<script>
    // Re-order capability
    jQuery(function() {
        // Disable for touch screens
        if (is_touch_device()) {
            return false;
        }

        // Make all table rows sortable (except the header)
        jQuery('.BasicsBox .Listview.SystemTabs > table').sortable({
            items: 'tr:not(:first-child)',
            handle: 'td > i.icon-arrow-down-up',
            containment: 'div.SystemTabs > table',
            distance: 20,
            update: function(event, ui) {
                let tabs_new_order = jQuery(event.target)
                    .find('tr:not(:first-child) > td:nth-child(2)')
                    .map((i, val) => parseInt(jQuery(val).text())).get();
                console.debug('[Re-ordering tabs] tabs_new_order = %o', tabs_new_order);
                api('reorder_tabs', {'refs': tabs_new_order}, null, <?php echo generate_csrf_js_object('reorder_tabs'); ?>);
            }
        });
    });

    function delete_tabs(el, refs) {
        console.debug('Called delete_tabs(refs = %o)', refs);
        if (confirm('<?php echo escape($lang["confirm-deletion"]); ?>')) {
            api('delete_tabs', {'refs': refs}, function(successful) {
                if (successful) {
                    // Remove row from table
                    jQuery(el).parents('tr').remove();
                } else {
                    styledalert("<?php echo escape($lang["error"]); ?>", "<?php echo escape($lang["error-failed-to-delete"]); ?>");
                }
            },
            <?php echo generate_csrf_js_object('delete_tabs'); ?>
            );
        };

        return false;
    }

    function update_tab(el, ref, action) {
        console.debug('Called update_tab(ref = %o, action = %o)', ref, action);

        let el_obj = jQuery(el);
        let record = el_obj.parents('tr');
        let tools = el_obj.parents('div.ListTools');
        let tools_edit_save_cancel = tools.find('a i.icon-square-pen, a i.icon-save, a i.icon-x').parents('a');

        let record_name_inline_edit = record.find('input[name="tab_name_inline_edit_' + ref + '"');
        let record_name_translated = record_name_inline_edit.siblings().first();

        if (action === 'init_edit') {
            // Hide the translated tab name and show the inline edit input
            record_name_translated.toggleClass('DisplayNone');
            record_name_inline_edit.toggleClass('DisplayNone');

            // Hide the edit tool and show the Save & Cancel ones
            tools_edit_save_cancel.toggleClass('DisplayNone');
        } else if (action === 'save') {
            api(
                'save_tab',
                {
                    tab: {
                        ref: ref,
                        name: record_name_inline_edit.val()
                    }
                },
                function(response) {
                    if (response.status === 'success') {
                        record_name_translated.text(response.data.name_translated);
                    } else {
                        styledalert("<?php echo escape($lang["error"]); ?>", response.data.message);
                    }
                },
                <?php echo generate_csrf_js_object('save_tab'); ?>
            );


            // Show the translated tab name and hide the inline edit input
            record_name_translated.toggleClass('DisplayNone');
            record_name_inline_edit.toggleClass('DisplayNone');

            // Show the edit tool and hide the Save & Cancel ones
            tools_edit_save_cancel.toggleClass('DisplayNone');
        } else if (action === 'cancel') {
            // Show the translated tab name and hide the inline edit input
            record_name_translated.toggleClass('DisplayNone');
            record_name_inline_edit.toggleClass('DisplayNone');

            // Show the edit tool and hide the Save & Cancel ones
            tools_edit_save_cancel.toggleClass('DisplayNone');
        }
    }
</script>

<?php
include '../../include/footer.php';
