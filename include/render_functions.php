<?php
/**
* Functions used to render HTML & Javascript
*
*/

use Montala\ResourceSpace\UserInterfaceComponents\Icon;
use Montala\ResourceSpace\UserInterfaceComponents\IconSize;

/**
* Renders the HTML for the provided $field for inclusion in a search form, for example the
* advanced search page. Standard field titles are translated using $lang.  Custom field titles are i18n translated.
*
* $field    the field being rendered as an associative array of field data, i.e. one row from the resource_type_field table.
* $fields   the array of fields data, i.e. multiple rows from the resource_type_field table.
* $name     the input name to use in the form (post name)
* $value    the default value to set for this field, if any
* $reset    is non-blank if the caller requires the field to be reset
* @param array $searched_nodes Array of all the searched nodes previously
*/
function render_search_field(
    $field,
    $fields,
    $value="",
    $autoupdate=false,
    $class="stdwidth",
    $forsearchbar=false,
    $limit_keywords=array(), 
    $searched_nodes = array(),
    $reset="",
    $simpleSearchFieldsAreHidden=false
) {
    global $auto_order_checkbox, $auto_order_checkbox_case_insensitive, $lang, $category_tree_open, $minyear, $daterange_search, $searchbyday, 
        $is_search, $values, $n, $simple_search_show_dynamic_as_dropdown, $clear_function, $simple_search_display_condition, $autocomplete_search, 
        $baseurl, $fields, $baseurl_short, $extrafooterhtml,$FIXED_LIST_FIELD_TYPES, $maxyear_extends_current, $DATE_FIELD_TYPES;

    node_field_options_override(
        $field,
        selected_nodes: $forsearchbar && $simple_search_show_dynamic_as_dropdown ? null : $searched_nodes
    );

    # Certain edit_fields/x.php functions check for bulk edit which must be defined as false prior to rendering the search field  
    $multiple=false;
    $field['ref'] = escape($field['ref']);
?>
<!-- RENDERING FIELD=<?php echo $field['ref'] . " " . escape($field['name']);?> -->
<?php

    // set this to zero since this does not apply to collections
    if (!isset($field['field_constraint'])){$field['field_constraint']=0;}

    $name="field_" . ($forsearchbar ? escape($field["name"]) : $field["ref"]);
    $id="field_" . $field["ref"];

    # An array of conditions spanning all governed fields and all governing fields
    $scriptconditions=array();

    # Assume the field being rendered should be displayed
    $displaycondition=true;

    # If the field being rendered has a display condition
    #  For advanced search, always check the display condition
    #  For simple search, only check the display condition if the field is included in the simple_search_display_condition config array 
    if ( $field["display_condition"]!="" 
    && ( !$forsearchbar || ($forsearchbar && !empty($simple_search_display_condition) && in_array($field['ref'],$simple_search_display_condition)) ) )
        {
        # Split the display condition of the field being rendered into an array of tests (if there are more than one, they are separated by a ";")
        # Each test is in the form governing field = governing field value 
        #   If the field being rendered is itself a governing field then "On Change" code must be generated for the governing field
        #   If the field being rendered is a governed field then "Checking" code must be generated for each governing field
        $s=explode(";",$field["display_condition"]);
        $condref=0;
        foreach ($s as $condition) # Check each individual test
            {
            # Assume that the current test does not need to be checked
            $displayconditioncheck=false;
            $s=explode("=",$condition);

            # Process each field to see if it is being referenced in the current test
            if (!is_array($fields))
                {
                return false;
                }
            for ($cf=0;$cf<count($fields);$cf++) # Check each field to see if it is a governing field whose value needs to be checked
                {
                # If the field being processed is referenced in the current test, then it is a governing field 
                if ($s[0]==$fields[$cf]["name"]) 
                    {
                    # The script conditions array contains an entry for each governing field
                    $scriptconditions[$condref]["field"]               = $fields[$cf]["ref"];  # governing field
                    $scriptconditions[$condref]["governedfield"]       = $field["ref"];  # governed field

                    $scriptconditions[$condref]["name"]                = $fields[$cf]["name"];
                    $scriptconditions[$condref]['type']                = $fields[$cf]['type'];
                    $scriptconditions[$condref]['display_as_dropdown'] = $fields[$cf]['display_as_dropdown'];
                    $scriptconditions[$condref]['resource_types']      = $fields[$cf]['resource_types'];
                    # Get the node references of the governing field
                    $scriptconditionnodes = get_nodes($fields[$cf]['ref'], null, (FIELD_TYPE_CATEGORY_TREE == $fields[$cf]['type'] ? true : false));

                    $checkvalues=$s[1];
                    # Prepare an array of values present in the test
                    $validvalues=explode("|",strtoupper($checkvalues));
                    $validvalues = array_map("i18n_get_translated", $validvalues);
                    $scriptconditions[$condref]['valid'] = array();
                    $scriptconditions[$condref]['validtext'] = array();
                    foreach($validvalues as $validvalue)
                        {
                        # The validtext array is for checking input values instead of their corresponding node references
                        $scriptconditions[$condref]['validtext'][] = strtolower($validvalue);

                        # Convert the value name into a node entry if it is a valid node within the governing field
                        $found_validvalue = get_node_by_name($scriptconditionnodes, $validvalue);

                        # If there is a node which corresponds to that value name then append its node reference to a list of valid nodes
                        if(0 != count($found_validvalue))
                            {
                            $scriptconditions[$condref]['valid'][] = (string)$found_validvalue['ref'];

                            # Is the node present in search result list of nodes
                            if(in_array($found_validvalue['ref'],$searched_nodes))
                                {
                                # Value being tested is present in the searched nodes array
                                $displayconditioncheck = true;
                                }
                            }
                        }

                    # Suppress this field if none of the nodes (of the values) in the test match the searched nodes array
                    if (!$displayconditioncheck)
                        {
                        $displaycondition=false; # Do not render field
                        }


                // Certain fixed list types allow for multiple nodes to be passed at the same time

                // Generate a javascript function specific to the field being rendered
                // This function will be invoked whenever any governing field changes
                if(in_array($fields[$cf]['type'], $FIXED_LIST_FIELD_TYPES))
                    {
                        if(FIELD_TYPE_CATEGORY_TREE == $fields[$cf]['type'])
                            {
                            ?>
                            <!-- SETUP HANDLER FOR GOVERNOR=<?php echo $fields[$cf]['ref']; ?> GOVERNED=<?php echo $field['ref']; ?>-->
                            <script type="text/javascript">
                            var wto;
                            jQuery(document).ready(function()
                                {
                                jQuery('#<?php echo $forsearchbar ? "SearchBox" : "CentralSpace" ?>').on('categoryTreeChanged', function(e,node)
                                    {
                                    // Debounce multiple events fired by the category tree
                                    clearTimeout(wto);
                                    wto=setTimeout(function() {
                                        // Reflect the change of the governing field into the following governed field condition checker
                                        console.debug("<?php echo "DISPCOND CATTREE CHANGEGOVERNOR=".$fields[$cf]['ref']; ?>");
                                        for (i = 0; i<categoryTreeChecksArray.length; i++) {
                                            categoryTreeChecksArray[i]();
                                        }
                                    }, 200);
                                    });
                                });
                            </script>
                            <?php
                            }
                        elseif(FIELD_TYPE_DYNAMIC_KEYWORDS_LIST == $fields[$cf]['type'])
                            {
                            if ($forsearchbar) {
                                if ($simple_search_show_dynamic_as_dropdown) {
                                    $checkname       = "nodes_searched[{$fields[$cf]['ref']}]";
                                    $jquery_selector = "select[name=\"{$checkname}\"]";
                                }
                                else {
                                    $jquery_selector = "input[name=\"field_{$fields[$cf]["name"]}\"]";
                                }
                            ?>
                            <!-- SETUP HANDLER FOR GOVERNOR=<?php echo $fields[$cf]['ref']; ?> GOVERNED=<?php echo $field['ref']; ?>-->
                            <script type="text/javascript">
                            jQuery(document).ready(function()
                                {
                                jQuery('<?php echo $jquery_selector; ?>').change(function ()
                                    {
                                    // Reflect the change of the governing field into the following governed field condition checker
                                    console.debug("<?php echo "DISPCOND DYNAMKKD CHANGEGOVERNOR=".$fields[$cf]['ref']." CHECK GOVERNED=".$field['ref']; ?>");
                                    checkSearchDisplayCondition<?php echo $field['ref']; ?>();
                                    });
                                });
                            </script>
                            <?php
                            }
                            else { # Advanced search
                            ?>
                            <!-- SETUP HANDLER FOR GOVERNOR=<?php echo $fields[$cf]['ref']; ?> GOVERNED=<?php echo $field['ref']; ?>-->
                            <script type="text/javascript">
                            jQuery(document).ready(function()
                                {
                                jQuery('#CentralSpace').on('dynamicKeywordChanged', function(e,node)
                                    {
                                    // Reflect the change of the governing field into the following governed field condition checker
                                    console.debug("<?php echo "DISPCOND DYNAMKWD CHANGEGOVERNOR=".$fields[$cf]['ref']." CHECK GOVERNED=".$field['ref']; ?>");
                                    checkSearchDisplayCondition<?php echo $field['ref']; ?>();
                                    });
                                });
                            </script>
<?php
                            }
                            }
                        else
                            {
                            # Otherwise FIELD_TYPE_CHECK_BOX_LIST or FIELD_TYPE_DROP_DOWN_LIST or FIELD_TYPE_RADIO_BUTTONS

                            # Simple search will always display these types as dropdowns
                            if ($forsearchbar) {
                                $checkname       = "nodes_searched[{$fields[$cf]['ref']}]";
                                $jquery_selector = "select[name=\"{$checkname}\"]";
                            }
                            # Advanced search will display these as dropdowns if marked as such, otherwise they are displayed as checkbox lists to allow OR selection
                            else {
                                # Prepare selector on the assumption that its an input element (ie. a checkbox list or a radio button or a dropdown displayed as checkbox list)
                                $checkname = "nodes_searched[{$fields[$cf]['ref']}][]";
                                $jquery_selector = "input[name=\"{$checkname}\"]";

                                # If however its a drop down list then we should be processing select elements
                                if ($fields[$cf]['display_as_dropdown'])
                                    {
                                    $checkname       = "nodes_searched[{$fields[$cf]['ref']}]";
                                    $jquery_selector = "select[name=\"{$checkname}\"]";
                                    }
                            } 
                            ?>
                            <!-- SETUP HANDLER FOR GOVERNOR=<?php echo $fields[$cf]['ref']; ?> GOVERNED=<?php echo $field['ref']; ?>-->
                            <script type="text/javascript">
                            jQuery(document).ready(function()
                                {
                                jQuery('<?php echo $jquery_selector; ?>').change(function ()
                                    {
                                    // Reflect the change of the governing field into the following governed field condition checker
                                    console.debug("<?php echo "DISPCOND CHANGEGOVERNOR=".$fields[$cf]['ref']." CHECK GOVERNED=".$field['ref']; ?>");
                                    checkSearchDisplayCondition<?php echo $field['ref']; ?>();
                                    });
                                });
                            </script>
                            <?php
                            }
                        } 
                    else
                        { # Not one of the FIXED_LIST_FIELD_TYPES
                        ?>
                        <!-- SETUP HANDLER FOR GOVERNOR=<?php echo $fields[$cf]['ref']; ?> GOVERNED=<?php echo $field['ref']; ?>-->
                        <script type="text/javascript">
                        jQuery(document).ready(function()
                            {
                            jQuery('#field_<?php echo $fields[$cf]["ref"]; ?>').change(function ()
                                {
                                // Reflect the change of the governing field into the following governed field condition checker
                                checkSearchDisplayCondition<?php echo $field['ref']; ?>();
                                });
                            });
                        </script>
<?php
                        }
                    }
                } # see if next field needs to be checked

            $condref++;
            } # check next condition

        ?>
        <?php echo "<!-- CHECK CONDITIONS FOR GOVERNED FIELD ".$field['name']." [".$field['ref']."] -->";
        $function_has_category_tree_check=false;
        ?>
        <script type="text/javascript">

        checkSearchDisplayCondition<?php echo $field["ref"];?> = function ()   
            {
            // Is the governed field resource type ok; if not then no checking necessary as its already hidden
            const conditionalquestion = document.getElementById("question_<?php echo $n ?>");
            if (conditionalquestion != null && conditionalquestion.dataset?.resource_type_ok != "1") { return; }

            // Check the node passed in from the changed governing field
            var idname<?php echo $field['ref']; ?>     = "<?php echo $forsearchbar?"#simplesearch_".$field['ref']:"#question_".$n; ?>";
            var ixThisField;
            // Finish any preceding transition before applying the user's latest selection.
            const governedField = jQuery(idname<?php echo $field['ref']; ?>).stop(true, true);
            field<?php echo $field['ref']; ?>status    = governedField.css('display') === 'none' ? 'none' : 'block';
            newfield<?php echo $field['ref']; ?>status = 'none';

            // Assume visibility is false by default
            field<?php echo $field['ref']; ?>visibility = false;

            <?php
            foreach($scriptconditions as $scriptcondition)
                {
                echo "// Checking values on field ".$scriptcondition['field']."\n";
                # Example of $scriptconditions: [{"field":"73","type":"3","display_as_dropdown":"0","valid":["267","266"]}] 
                if ($scriptcondition['type'] == FIELD_TYPE_CATEGORY_TREE) {
                    $function_has_category_tree_check=true;
                }
            ?>

            field<?php echo $field['ref']; ?>valuefound = false;
            fieldokvalues<?php echo $scriptcondition['field']; ?> = <?php echo json_encode($scriptcondition['valid']); ?>;

            <?php
            if (
                $scriptcondition['type'] == FIELD_TYPE_DYNAMIC_KEYWORDS_LIST
                && $forsearchbar
                && !$simple_search_show_dynamic_as_dropdown
                ) {
                    ?>
                        // When a dynamic keyword list is rendered as regular input field on simple search, the valid values to check against are the text values (not nodes) 
                        fieldokvalues<?php echo $scriptcondition['field']; ?> = <?php echo json_encode($scriptcondition['validtext']); ?>;
                    <?php
                }
            ?>

            <?php echo "// CHECK IF GOVERNING ".$scriptcondition['name']." [".$scriptcondition['field']."] VALUE(S) ENABLE DISPLAY";?>

            <?php

            # Generate the javascript code necessary to condition the rendered field based on value(s) present in the governing field

            # Prepare base name for selector 
            $checkname = "nodes_searched[{$scriptcondition['field']}]";
            $js_conditional_statement  = "fieldokvalues{$scriptcondition['field']}.indexOf(element.value) != -1";

            # Prepare fallback selector 
            $jquery_condition_selector = "input[name=\"{$checkname}\"]";

            if(in_array($scriptcondition['type'], $FIXED_LIST_FIELD_TYPES))
                {
                # Append additional brackets rendered on category tree and dynamic keyword list hidden inputs
                if (in_array($scriptcondition['type'], array(FIELD_TYPE_CATEGORY_TREE, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST)) ) {
                    $jquery_condition_selector = "input[name=\"{$checkname}[]\"]";
                }

                # Prepare selector for a checkbox list or a radio button or a dropdown list
                if (in_array($scriptcondition['type'], array(FIELD_TYPE_CHECK_BOX_LIST, FIELD_TYPE_RADIO_BUTTONS, FIELD_TYPE_DROP_DOWN_LIST))) {

                    # Simple search will always display these types as dropdowns, so search for selected option
                    if ($forsearchbar) {
                        $jquery_condition_selector = "select[name=\"{$checkname}\"] option:selected";
                    }
                    # Advanced search will display these as dropdowns if marked as such, otherwise they are displayed as checkbox lists to allow OR selection
                    else {
                        # Prepare selector on the assumption that its an input element (ie. a checkbox list or a radio button or a dropdown displayed as checkbox list)
                        #   so search for checked boxes
                        $jquery_condition_selector = "input[name=\"{$checkname}[]\"]:checked:enabled";

                        # If however its a drop down list then we should be searching for selected option
                        if ($scriptcondition['display_as_dropdown'])
                            {
                            $jquery_condition_selector = "select[name=\"{$checkname}\"] option:selected";
                            }
                    }                    

                }

                # Prepare selector for unusual dynamic keyword list configurations
                if (
                    $scriptcondition['type'] == FIELD_TYPE_DYNAMIC_KEYWORDS_LIST
                    && $forsearchbar
                    ) {
                        if($simple_search_show_dynamic_as_dropdown) {
                            # Prepare selector for a dynamic keyword list configured to display as a dropdown list on simple search
                            $jquery_condition_selector = "select[name=\"{$checkname}\"] option:selected";
                        } else {
                            # Prepare selector for a dynamic keyword list rendered as regular input field
                            $jquery_condition_selector = "input[name=\"field_{$scriptcondition['name']}\"]";
                        }
                    }

                ?>
                    jQuery('<?php echo $jquery_condition_selector; ?>').each(function(index, element)
                    {
                        if(<?php echo $js_conditional_statement; ?>)
                        {
                        // The governing node is in the list of qualifying node(s) which enable this governed field
                        field<?php echo $field['ref']; ?>valuefound = true;
                        }
                    });

                <?php
                }?>

                if (
                    field<?php echo escape($field['ref']); ?>valuefound
                    && (<?php echo escape(empty($scriptcondition['resource_types'])) ? 'true' : 'false'; ?>
                    || <?php if ($forsearchbar) { ?>
                        !(ssearchhiddenfieldsarray.includes("<?php echo escape("simplesearch_{$scriptcondition['field']}") ?>"))
                    <?php } else { ?>
                        (selectedtypes.every(resource_type => (<?php echo encode_js_value($scriptcondition['resource_types']); ?>.split(',')).includes(resource_type)))
                    <?php } ?> )
                ) {
                    field<?php echo escape($field['ref']); ?>visibility = true;
                }

            <?php
                echo "// End of checking values on field ".$scriptcondition['field']."\n\n            ";
                }
            ?>

                // If not yet defined, initialise an array of governed fields to be hidden when resetting simple search
                if(typeof fieldsToHideOnClear == "undefined")
                    {
                    fieldsToHideOnClear = new Array();
                    }

                // If the governed field is enabled then set it to display
                if(field<?php echo $field['ref']; ?>visibility)
                    {
                    newfield<?php echo $field['ref']; ?>status = 'block';
                    // This governed field will be shown, so remove it from array of fields to hide when resetting simple search
                    ixThisField = fieldsToHideOnClear.indexOf('<?php echo $field["ref"]; ?>');
                    fieldsToHideOnClear.splice(ixThisField,1);
                    }
                else
                    {
                    // This governed field will be hidden, so add it to array of fields to hide when resetting simple search
                    ixThisField = fieldsToHideOnClear.indexOf('<?php echo $field["ref"]; ?>');
                    if (ixThisField < 0) 
                        { 
                        fieldsToHideOnClear.push('<?php echo $field["ref"]; ?>'); 
                        }
                    }

                // If the governed field display state has changed then enact the change by sliding
                if ( newfield<?php echo $field['ref']; ?>status != field<?php echo $field['ref']; ?>status )
                    {
                    console.debug("IDNAME " + idname<?php echo $field['ref']; ?>);
                    console.debug("   FIELD <?php echo $field['ref']; ?> STATUS '" + field<?php echo $field['ref']; ?>status+"'");
                    console.debug("NEWFIELD <?php echo $field['ref']; ?> STATUS '" + newfield<?php echo $field['ref']; ?>status+"'");
                    governedField.slideToggle(function()
                        {
                        console.debug("SLIDETOGGLE FIELD <?php echo $field['ref']; ?>");
 
                        // If field is being made visible, check if section is visible and trigger the parent slide if not
                        if(newfield<?php echo $field['ref']; ?>status == 'block' && jQuery(this).parent().css('display') == 'none') {
                            jQuery(this).parent().prev('h1').click();
                        }
                        <?php 
                        if ($forsearchbar) {
                            if ($field['type'] == FIELD_TYPE_CATEGORY_TREE) { ?>
                                jQuery('.search_tree_<?php echo $field['ref']; ?>_nodes').each(function(i, element){    
                                    jQuery('#'+element.value+'_anchor').click();
                                });
                            <?php } elseif (in_array($field['type'], $DATE_FIELD_TYPES)) { ?>
                                jQuery('#field_<?php echo $field['ref']; ?>-y').val('');
                                jQuery('#field_<?php echo $field['ref']; ?>-m').val('');
                                jQuery('#field_<?php echo $field['ref']; ?>-d').val('');
                            <?php } else { ?>
                                jQuery(idname<?php echo $field['ref']; ?> + ' #field_<?php echo $field['ref']; ?>').val('');
                            <?php 
                                }
                        } ?>
                        });

                    // Adjust the border accordingly
                    if(jQuery(idname<?php echo $field['ref']; ?>).css('display') == 'block')
                        {
                        jQuery(idname<?php echo $field['ref']; ?>).css('border-top', '');
                        }
                    else
                        {
                        jQuery(idname<?php echo $field['ref']; ?>).css('border-top', 'none');
                        }
                    }
        }

        <?php 
        if ($function_has_category_tree_check) {
        ?>
        categoryTreeChecksArray.push(checkSearchDisplayCondition<?php echo $field["ref"];?>);
        <?php
        }
        ?>

        </script>
        <?php
        if($forsearchbar)
            {
            // add the display condition check to the clear function
            $clear_function.="checkSearchDisplayCondition".$field['ref']."();";
            }

        } // Endif rendered field with a display condition

    $is_search = true;

    if (!$forsearchbar)
        {
        ?>
        <div class="Question ConditionalVisibility" data-resource_type_ok="" data-for_resource_types="<?php 
        // Add class for each supported resource type to allow showing/hiding on advanced search
        if($field["resource_types"] == "Collections")
            {
            echo "Collections";
            }
        elseif($field["global"] == 1)
            {
            echo "Global";
            }
        else
            {
            echo (string)$field["resource_types"];
            }
        ?>" id="question_<?php echo $n ?>" data-has_display_condition="<?php echo !$displaycondition ? '1' : '0'; ?>" data-question_field_ref="<?php echo $field['ref']; ?>"<?php
        if (strlen((string) $field["tooltip_text"])>=1)
            {
            echo "title=\"" . escape(lang_or_i18n_get_translated($field["tooltip_text"], "fieldtooltip-")) . "\"";
            }
        ?>>
        <label><?php echo escape(lang_or_i18n_get_translated($field["title"], "fieldtitle-")) ?></label>
        <?php
        }
    else
        {
        hook("modifysearchfieldtitle");
        ?>
        <div class="field-input" id="simplesearch_<?php echo $field["ref"]; ?>" <?php if (!$displaycondition || $simpleSearchFieldsAreHidden) {?>style="display:none;"<?php } if (strlen($field["tooltip_text"] ?? "" ) >= 1){ echo "title=\"" . escape(lang_or_i18n_get_translated($field["tooltip_text"], "fieldtooltip-")) . "\"";} ?> >
            <label for="<?php echo escape($id); ?>"><?php echo escape(lang_or_i18n_get_translated($field["title"], "fieldtitle-")); ?></label>
        <?php
        #hook to modify field type in special case. Returning zero (to get a standard text box) doesn't work, so return 1 for type 0, 2 for type 1, etc.
        if(hook("modifyfieldtype")){$fields[$n]["type"]=hook("modifyfieldtype")-1;}
        }

    # Generate markup for field
    switch ($field["type"]) {
        case FIELD_TYPE_TEXT_BOX_SINGLE_LINE:
        case FIELD_TYPE_TEXT_BOX_MULTI_LINE:
        case FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE:
        case FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE:
        case $forsearchbar && $field["type"]==FIELD_TYPE_DYNAMIC_KEYWORDS_LIST && !$simple_search_show_dynamic_as_dropdown:
        case FIELD_TYPE_WARNING_MESSAGE:
        # Dynamic keyword list behaviour replaced with regular input field under these circumstances
        if ((int)$field['field_constraint']==0)
            {
            ?><input class="<?php echo escape($class) ?>" type=text name="<?php echo escape($name) ?>" id="<?php echo escape($id) ?>" value="<?php echo escape((string)$value)?>" <?php if ($autoupdate) { ?>onChange="UpdateResultCount();"<?php } if(!$forsearchbar){ ?> onKeyPress="if (!(updating)) {setTimeout('UpdateResultCount()',2000);updating=true;}"<?php } if($forsearchbar){?>onKeyUp="if('' != jQuery(this).val()){FilterBasicSearchOptions('<?php echo escape((string)$field["name"]) ?>',[<?php echo escape((string)$field["resource_types"]) ?>]);}"<?php } ?>><?php 
            # Add to the clear function so clicking 'clear' clears this box.
            $clear_function.="document.getElementById('field_" . ($forsearchbar? $field["ref"] : escape((string)$field["name"])) . "').value='';";
            }
        // number view - manipulate the form value (don't send these but send a compiled numrange value instead
        elseif ((int)$field['field_constraint']==1)
            {
             // parse value for to/from simple search
            $minmax = explode('|', str_replace("numrange", "", $value));
            $minvalue = $minmax[0] == '' ? '' : str_replace("neg", "-", $minmax[0]);
            $maxvalue = isset($minmax[1]) ? str_replace("neg", "-", $minmax[1]) : '';
            ?>
            <span>
                <span>
                    <span><?php echo escape($lang["from"]); ?></span>
                    <input
                        id="<?php echo escape($name); ?>_min"
                        class="NumberSearchWidth"
                        type="number"
                        value="<?php echo escape($minvalue); ?>"
                        onchange="jQuery('#<?php echo escape($name); ?>').val(
                            'numrange'
                            + jQuery(this).val().replace('-', 'neg')
                            + '|'
                            + jQuery('#<?php echo escape($name); ?>_max').val().replace('-', 'neg')
                        );"
                    >
                </span>
                <span>
                    <span><?php echo escape($lang["to"]); ?></span>
                    <input
                        id="<?php echo escape($name); ?>_max"
                        class="NumberSearchWidth"
                        type="number"
                        value="<?php echo escape($maxvalue); ?>"
                        onchange="jQuery('#<?php echo escape($name); ?>').val(
                            'numrange'
                            + jQuery('#<?php echo escape($name); ?>_min').val().replace('-', 'neg')
                            + '|'
                            + jQuery(this).val().replace('-', 'neg')
                        );"
                    >
                </span>
                <input id="<?php echo escape($name) ?>" name="<?php echo escape($name) ?>" type="hidden" value="<?php echo escape($value) ?>">
            </span>
            <?php 
            # Add to the clear function so clicking 'clear' clears this box.
             $clear_function.="document.getElementById('".$name."_max').value='';";
             $clear_function.="document.getElementById('".$name."_min').value='';";
             $clear_function.="document.getElementById('".$name."').value='';";
            }

        if ($forsearchbar && $autocomplete_search) { 
            ?>
            <script type="text/javascript">
            jQuery(document).ready(function () { 

                jQuery("#field_<?php echo escape($field["ref"])?>").autocomplete( { source: "<?php echo $baseurl?>/pages/ajax/autocomplete_search.php?field=<?php echo escape($field["name"]) ?>&fieldref=<?php echo escape($field["ref"]) ?>"} );
                })

            </script>
        <?php
        }

        break;

        case FIELD_TYPE_CHECK_BOX_LIST: 
        case FIELD_TYPE_DROP_DOWN_LIST:
        case $forsearchbar && $field["type"]==FIELD_TYPE_DYNAMIC_KEYWORDS_LIST && $simple_search_show_dynamic_as_dropdown:
       if(!hook("customchkboxes", "", array($field, $value, $autoupdate, $class, $forsearchbar, $limit_keywords)))
            {
            global $checkbox_ordered_vertically;

            # -------- Show a check list or dropdown for dropdowns and check lists?
            # By default show a checkbox list for both (for multiple selections this enabled OR functionality)

            # Translate all options
            $adjusted_dropdownoptions=hook("adjustdropdownoptions");
            if ($adjusted_dropdownoptions){$options=$adjusted_dropdownoptions;}

            $node_options = array_column($field["node_options"], "name");

            if((bool) $field['automatic_nodes_ordering'])
                {
                $field['node_options'] = reorder_nodes($field['node_options']);
                }

            $order_by_resetter = 0;
            foreach($field['node_options'] as $node_index => $node)
                {
                // Special case for vertically ordered checkboxes.
                // Order by needs to be reset as per the new order so that we can reshuffle them using the order by as a reference
                if($checkbox_ordered_vertically)
                    {
                    $field['node_options'][$node_index]['order_by'] = $order_by_resetter++;
                    }
                }

            if ($field["display_as_dropdown"] || $forsearchbar)
                {
                # Show as a dropdown box
                $name = "nodes_searched[{$field['ref']}]";
                ?>
                <select class="<?php echo escape($class) ?>" name="<?php echo escape($name) ?>" id="<?php echo escape($id) ?>"
                    <?php if ($autoupdate) { ?>onChange="UpdateResultCount();"<?php } 
                          if($forsearchbar){ ?>onChange="FilterBasicSearchOptions('<?php echo escape($field["name"]) ?>',<?php echo escape(($field["global"] == 1 ? "[0]" : "[" . escape((string)$field["resource_types"]) . "]")) ?>);" <?php } ?>>
                    <option value=""></option>
                <?php
                foreach($field['node_options'] as $node)
                    {
                    if('' != trim($node['name']))
                        {
                        ?>
                        <option value="<?php echo escape(trim($node['ref'])); ?>" <?php if (0 < count($searched_nodes) && in_array($node['ref'], $searched_nodes)) { ?>selected<?php } ?>><?php echo escape(trim(i18n_get_translated($node['name']))); ?></option>
                        <?php
                        }
                    }
                ?></select><?php
                if($forsearchbar)
                    {
                    // Add to the clear function so clicking 'clear' clears this box.
                    $clear_function .= "document.getElementById('{$id}').selectedIndex = -1;";
                    }
                }
            else
                {
                # Show as a checkbox list (default)
                $setnames=trim_array(explode(";",$value));
                $wrap=0;

                $l    = average_length($node_options);
                switch($l)
                    {
                    case $l > 40: $cols = 1; break; 
                    case $l > 25: $cols = 2; break;
                    case $l > 15: $cols = 3; break;
                    case $l > 10: $cols = 4; break;
                    case $l > 5:  $cols = 5; break;
                    default:       $cols = 10;
                    }

                $height = ceil(count($field['node_options']) / $cols);

                global $checkbox_ordered_vertically, $checkbox_vertical_columns;
                if($checkbox_ordered_vertically)
                    {
                    if(!hook('rendersearchchkboxes'))
                        {
                        # ---------------- Vertical Ordering (only if configured) -----------
                        ?>
                        <table cellpadding=4 cellspacing=0>
                            <tbody>
                                <tr>
                                <?php
                                for($i = 0; $i < $height; $i++)
                                    {
                                    for($j = 0; $j < $cols; $j++)
                                        {
                                        $order_by = ($height * $j) + $i;

                                        $node_index_to_be_reshuffled = array_search($order_by, array_column($field['node_options'], 'order_by', 'ref'));

                                        if(false === $node_index_to_be_reshuffled)
                                            {
                                            continue;
                                            }

                                        $node = $field['node_options'][$node_index_to_be_reshuffled];
                                        ?>
                                        <td valign=middle>
                                            <input id="nodes_searched_<?php echo $node['ref']; ?>" class="nodes_input_checkbox" type="checkbox" name="nodes_searched[<?php echo $field['ref']; ?>][]" value="<?php echo $node['ref']; ?>" <?php if((0 < count($searched_nodes) && in_array($node['ref'], $searched_nodes)) || in_array(i18n_get_translated($node['name']),$setnames)) { ?>checked<?php } ?> <?php if($autoupdate) { ?>onClick="UpdateResultCount();"<?php } ?>>
                                            <label class="customFieldLabel" for="nodes_searched_<?php echo $node['ref']; ?>">
                                                <?php echo escape(i18n_get_translated($node['name'])); ?>
                                            </label>
                                        </td>
                                        <?php
                                        }
                                        ?>
                                    </tr>
                                    <tr>
                                    <?php
                                    }
                                    ?>
                            </tbody>
                        </table>
<?php
                        }
                    }
                else
                    {
                    # ---------------- Horizontal Ordering (Standard) ---------------------             
                    ?>
                    <table cellpadding=4 cellspacing=0>
                        <tr>
                    <?php
                    foreach($field['node_options'] as $node)
                        {
                        $wrap++;

                        if($wrap > $cols)
                            {
                            $wrap = 1;
                            ?>
                            </tr>
                            <tr>
                            <?php
                            }

                        if('' != $node['name'])
                            {
                            ?>
                            <td valign=middle>
                                <input id="nodes_searched_<?php echo $node['ref']; ?>" class="nodes_input_checkbox" type="checkbox" name="nodes_searched[<?php echo $field['ref']; ?>][]" value="<?php echo $node['ref']; ?>" <?php if ((0 < count($searched_nodes) && in_array($node['ref'], $searched_nodes)) || in_array(i18n_get_translated($node['name']),$setnames)) {?>checked<?php } ?> <?php if ($autoupdate) { ?>onClick="UpdateResultCount();"<?php } ?>>
                                <label class="customFieldLabel" for="nodes_searched_<?php echo $node['ref']; ?>">
                                    <?php echo escape(i18n_get_translated($node['name'])); ?>
                                </label>
                            </td>
                            <?php
                            }
                        }
                        ?>
                        </tr>
                    </table>
<?php
                    }

                }
            }
        break;

        case FIELD_TYPE_DATE_AND_OPTIONAL_TIME:
        case FIELD_TYPE_EXPIRY_DATE: 
        case FIELD_TYPE_DATE: 
        case FIELD_TYPE_DATE_RANGE: 
        $found_year='';$found_month='';$found_day='';$found_start_year='';$found_start_month='';$found_start_day='';$found_end_year='';$found_end_month='';$found_end_day='';
        if ($daterange_search) {
            // Note: the "$clear_function" logic for date range fields is done generically in ResetTicks().
            render_date_range_field($name, $value, true, $autoupdate, array(), $reset);
        } else {
            $s=explode("|",$value);
            if(is_array($s))
                {
                $found_year  = $s[0];
                $found_month = (array_key_exists(1, $s)) ? $s[1] : '';
                $found_day   = (array_key_exists(2, $s)) ? $s[2] : '';
                }
            ?>      
            <select name="<?php echo escape($name);?>-y" id="<?php echo $id?>-y" class="SearchWidth<?php if ($forsearchbar){ echo "Half";} else { echo " SearchWidthDate";} ?>" <?php if ($autoupdate) { ?>onChange="UpdateResultCount();"<?php } ?>>
              <option value=""><?php echo escape($lang["anyyear"])?></option>
              <?php
              $y=date("Y");
              $y += $maxyear_extends_current;
              for ($d=$y;$d>=$minyear;$d--)
                {
                ?><option <?php if ($d==$found_year) { ?>selected<?php } ?>><?php echo $d?></option><?php
                }
              ?>
            </select>
            <select name="<?php echo escape($name);?>-m" id="<?php echo $id?>-m" class="SearchWidth<?php if ($forsearchbar){ echo "Half SearchWidthRight";} else { echo " SearchWidthDate";}  ?>" <?php if ($autoupdate) { ?>onChange="UpdateResultCount();"<?php } ?>>
              <option value=""><?php echo escape($lang["anymonth"])?></option>
              <?php
              for ($d=1;$d<=12;$d++)
                {
                $m=str_pad($d,2,"0",STR_PAD_LEFT);
                ?><option <?php if ($d==$found_month) { ?>selected<?php } ?> value="<?php echo $m?>"><?php echo escape($lang["months_list"][$d-1]); ?></option><?php
                }
              ?>
            </select>

            <?php if (!$forsearchbar || ($forsearchbar && $searchbyday)) 
                { 
                ?>
                <select name="<?php echo escape($name);?>-d" id="<?php echo $id?>-d" class="SearchWidth<?php if ($forsearchbar){ echo "Half";} else { echo " SearchWidthDate";}  ?>" <?php if ($autoupdate) { ?>onChange="UpdateResultCount();"<?php } ?>>
                  <option value=""><?php echo escape($lang["anyday"])?></option>
                  <?php
                  for ($d=1;$d<=31;$d++)
                    {
                    $m=str_pad($d,2,"0",STR_PAD_LEFT);
                    ?><option <?php if ($d==$found_day) { ?>selected<?php } ?> value="<?php echo $m?>"><?php echo $m?></option><?php
                    }
                  ?>
                </select>
                <?php 
                }
            if($forsearchbar)
                {
                # Add to the clear function so clicking 'clear' clears this box.
                $clear_function.="
					document.getElementById('field_" . $field["ref"] . "-y').selectedIndex=0;
					document.getElementById('field_" . $field["ref"] . "-m').selectedIndex=0;
					";
                if($searchbyday)
                    {
                    $clear_function.="document.getElementById('field_" . $field["ref"] . "-d').selectedIndex=0;";
                    }
                }
            }

        break;

        case FIELD_TYPE_CATEGORY_TREE:
        global $category_tree_add_parents, $category_tree_search_use_and;

        $set  = preg_split('/[;\|]/', cleanse_string($value, true));
        $name = "nodes_searched[{$field['ref']}][]";

        /*
        For search, category trees work slightly different than the intended behaviour shown in edit_fields/7.php:
        Intended behaviour:
        1. Selecting a sub (child) node will automatically select all parent nodes up to and including the root level,
        unless the option $category_tree_add_parents is set to false

        On search this should work like this:
        Selecting a sub (child) node will NOT select all parent nodes unless the system is configured to search using AND
        */
        $category_tree_add_parents = $category_tree_search_use_and;

        if($forsearchbar)
            {
            $original_category_tree_open = $category_tree_open;
            $category_tree_open          = true;
            $treeonly                    = true;
            $status_box_elements         = '';

            ?>
            <script type="text/javascript">
                jQuery(document).ready(function()
                {
                    jQuery('#SearchBox').on('categoryTreeChanged', function(e,node)
                    {
                        FilterBasicSearchOptions('<?php echo escape($field["name"]) ?>',[<?php echo escape((string)$field["resource_types"]) ?>]);
                    });
                });
            </script>
            <?php

            foreach($searched_nodes as $node)
                {
                $n_details = array();

                if(get_node($node, $n_details)===false)
                    {
                    continue;
                    }

                if($n_details["resource_type_field"] != $field["ref"])
                    {
                    continue;
                    }

                // Show previously searched options on the status box
                $status_box_elements .= "
                <div id=\"searchbar_tree_{$field['ref']}_selected_{$n_details['ref']}\" class=\"searchbar_tree_{$field['ref']}_options_status\">
                    <span id=\"searchbar_nodes_searched_{$field['ref']}_statusbox_option_{$n_details['ref']}\">{$n_details['name']}</span><br />
                </div>";
                }
            ?>
            <div id="field_<?php echo escape($field['name']); ?>">
                <div id="searchbar_nodes_searched_<?php echo $field['ref']; ?>_statusbox" class="MiniCategoryBox">
                    <?php echo $status_box_elements; ?>
                </div> 
                <a href="#"
                   onClick="
                        jQuery('#cattree_<?php echo $field['name']; ?>').slideToggle();

                        return false;"><?php echo escape($lang['showhidetree']); ?></a>
                        <div id="cattree_<?php echo $field['name']; ?>" class="RecordPanel PopupCategoryTree">
                    <?php
                    include __DIR__ . '/../pages/edit_fields/7.php';

                    // Reset category_tree_open because normally searchbar occurs before edit/ advanced search page
                    $category_tree_open = $original_category_tree_open;
                    ?>
                </div>

            </div>
            <?php
            $id_prefix = $forsearchbar ? 'searchbar_' : '';
            # Add to clear function
            $clear_function .= "
                jQuery('#{$id_prefix}search_tree_{$field['ref']}').jstree({
                    'core' : {
                        'themes' : {
                            'name' : 'default-dark',
                            'icons': false
                        }
                    }
                }).deselect_all();

                /* remove the hidden inputs */
                var elements = document.getElementsByName('nodes_searched[{$field['ref']}][]');
                while(elements[0])
                    {
                    elements[0].parentNode.removeChild(elements[0]);
                    }

                /* update status box */
                var node_statusbox = document.getElementById('{$id_prefix}nodes_searched_{$field['ref']}_statusbox');
                while(node_statusbox.lastChild)
                    {
                    node_statusbox.removeChild(node_statusbox.lastChild);
                    }
                ";
            }
        else
            {
            # For advanced search and elsewhere, include the category tree.
            include __DIR__ . "/../pages/edit_fields/7.php";
            }
        break;

        case FIELD_TYPE_DYNAMIC_KEYWORDS_LIST:
            include __DIR__ . '/../pages/edit_fields/9.php';
        break;      

        case FIELD_TYPE_RADIO_BUTTONS:
            // auto save is not needed when searching
            $edit_autosave           = false;
            $display_as_radiobuttons = false;
            $display_as_checkbox     = true;
            $name                    = "nodes_searched[{$field['ref']}][]";

            if($forsearchbar || $field['display_as_dropdown'])
                {
                $display_as_dropdown = true;
                $display_as_checkbox = false;
                $name                = "nodes_searched[{$field['ref']}]";

                $clear_function .= "document.getElementsByName('{$name}')[0].selectedIndex = -1;";
                }

            include __DIR__ . '/../pages/edit_fields/12.php';
        break;
    }
    ?>
    <div class="clearerleft"> </div>
    </div>
    <!-- ************************************************ -->
<?php
    } # End of render_search_field

/**
 * Render the result sort control.
 * @param array $order_fields Available sort options.
 * @param string $default_sort_order Default option for the current search.
 * @param array|null $featured_search_params Search context to carry across Featured Collections sorting.
 * @return void
 */
function render_sort_order(array $order_fields, $default_sort_order, ?array $featured_search_params = null)
    {
    global $order_by, $baseurl_short, $lang, $search, $archive, $restypes, $k, $sort, $date_field;

    // use query strings here as this is used to render elements and sometimes it
    // can depend on other params
    $modal  = ('true' == getval('modal', ''));
    $access  = getval('access', '');
    $sort = validate_sort_value($sort) ? mb_strtoupper($sort) : 'DESC';
    ?>
    <select id="sort_order_selection" onChange="UpdateResultOrder();" aria-label="<?php echo escape($lang["sortorder"]) ?>">
    
    <?php
    $options = '';
    foreach($order_fields as $name => $label)
        {
        // date shows as 'field'.$date_field rather than 'date' for collection searches so let's fix it
        if($name=='field'.$date_field)
            {
            $name='date';
            }
        
        // Are we constructing the option for the default order (ie. the first entry in the order_fields array)
        $current_is_default = ($name == $default_sort_order);

        // Is the currently set order that of the current field
        $selected = ($order_by == $name || ($name=='date' && $order_by=='field'.$date_field));
        
        // Build the option:
        $option = '<option value="' . $name . '"';

        // Set selection attribute if necessary
        if(($selected && $current_is_default) || $selected)
            {
            $option .= ' selected';
            }

        if ($featured_search_params !== null) {
            $option .= ' data-url="' . escape(generateURL($baseurl_short . 'pages/search.php', $featured_search_params, [
                'order_by' => $name, 'offset' => 0,
            ])) . '"';
        } else {
            $option .= sprintf('
                data-url="%spages/search.php?search=%s&amp;order_by=%s&amp;archive=%s&amp;k=%s&amp;restypes=%s&amp;access=%s"
                ',
                $baseurl_short,
                urlencode($search),
                $name,
                urlencode($archive),
                urlencode($k),
                urlencode($restypes),
                urlencode($access)
            );
        }

        $option .= '>';
        $option .= $label;
        $option .= '</option>';

        // Add option to the options list
        $options .= $option;
        }

        hook('render_sort_order_add_option', '', array($options));
        echo $options;
    ?>
    </select>
    &nbsp;
    <a href="#" class="update_result_order_button" onClick="UpdateResultOrder(true);" aria-label="<?php echo escape($sort === "ASC" ? $lang['sortorder-asc'] : $lang['sortorder-desc']) ?>">
        <i id="sort_selection_toggle"
            class="icon-<?php echo mb_strtolower($sort) == 'desc' ? 'arrow-down-wide-narrow' : 'arrow-up-narrow-wide'; ?> "></i>
    </a>

    <script>
    function UpdateResultOrder(toggle_order)
        {
        var selected_option = jQuery('#sort_order_selection :selected');
        var option_url      = selected_option.data('url');
        var sort_by         = jQuery('#sort_order_selection').find(":selected").val();

        if (toggle_order)
            {
            var selected_sort_option='<?php echo $sort == 'ASC' ? 'DESC' : 'ASC'; ?>';
            }
        else
            {
            if(sort_by == 'resourcetype' || sort_by == 'collection')
                {
                // The default sort should be ascending when sorting by resource type
                var selected_sort_option = 'ASC';
                }
            else
                {
                var selected_sort_option = 'DESC';
                }
            }
        option_url += '&sort=' + selected_sort_option;
         <?php echo $modal ? 'Modal' : 'CentralSpace'; ?>Load(option_url);
        }
    </script>
    <?php
    }

/**
* Renders a dropdown option
* 
*/
function render_dropdown_option($value, $label, array $data_attr = array(), $extra_tag_attributes  = '')
    {
    $result = '<option value="' . escape($value) . '"';

    // Add any extra tag attributes
    if(trim($extra_tag_attributes) !== '')
        {
        $result .= ' ' . $extra_tag_attributes;
        }

    // Add any data attributes you may need
    foreach($data_attr as $data_attr_key => $data_attr_value)
        {
        $data_attr_key = str_replace(' ', '_', $data_attr_key);

        $result .= ' data-' . $data_attr_key . '="' . $data_attr_value . '"';
        }

    $result .= '>' . escape($label) . '</option>';

    return $result;
    }


/**
* Renders search actions functionality as a dropdown box
* 
* @param array   $collection_data  Collection data
* @param boolean $top_actions      Set to true if actions are to be rendered in the search filter bar (above results)
* @param boolean $two_line         Display on two lines
* @param string  $id               Selector HTML ID
* @param array   $resource_data    Resource data
* @param boolean $optionsonly      Render only options
* @param string  $forpage          Specifically target for which page actions apply
* 
* @return void
*/
function render_actions(array $collection_data, $top_actions = true, $two_line = true, $id = '',$resource_data=array(),$optionsonly=false, $forpage="")
    {
    if(hook('prevent_running_render_actions'))
        {
        return;
        }

    global $baseurl, $lang, $k, $pagename, $order_by, $sort, $USER_SELECTION_COLLECTION;

    $is_selection_collection = isset($collection_data['ref']) && $collection_data['ref'] == $USER_SELECTION_COLLECTION;
    
    // globals that could also be passed as a reference
    global $result /*search result*/;

    $action_selection_id = ($forpage!=""?$forpage:$pagename) . '_action_selection' . $id;
    if(!$top_actions)
        {
        $action_selection_id .= '_bottom';
        }
    if(isset($collection_data['ref']))
        {
        $action_selection_id .= '_' . str_replace("-","_",$collection_data['ref']);
        }
    

    if(!$optionsonly)
            {?>
    
            <div class="ActionsContainer  <?php if($top_actions) { echo 'InpageNavLeftBlock'; } ?>"
                data-actions-loaded="<?php echo (int) $is_selection_collection; ?>"
            >
                <?php
        
                if($two_line)
                    {
                    ?>
                    <br />
                    <?php
                    }
                    ?>
                <select onchange="action_onchange_<?php echo escape($action_selection_id); ?>(this.value);"
                    id="<?php echo escape($action_selection_id); ?>"
                    <?php if(!$top_actions) { ?>
                        class="SearchWidth"
                    <?php } else { ?>
                        accesskey="A"
                    <?php } ?>
                    aria-label="<?php echo escape($lang["actions"]) ?>">
            <?php } ?>
            <option class="SelectAction" selected disabled hidden value=""><?php echo escape($lang["actions-select"])?></option>
            <?php

            // Collection Actions
            $collection_actions_array = compile_collection_actions($collection_data, $top_actions, $resource_data);
            // Usual search actions
            $search_actions_array = compile_search_actions($top_actions);

            // Remove certain actions that apply only to searches
            if(!$top_actions)
                {
                $action_index_to_remove = array_search('search_items_disk_usage', array_column($search_actions_array, 'value'));
                unset($search_actions_array[$action_index_to_remove]);
                $search_actions_array = array_values($search_actions_array);
                
                $action_index_to_remove = array_search('save_search_items_to_collection', array_column($search_actions_array, 'value'));
                unset($search_actions_array[$action_index_to_remove]);
                $search_actions_array = array_values($search_actions_array);

                if($forpage === "themes")
                    {
                    $action_index_to_remove = array_search('remove_collection', array_column($collection_actions_array, 'value'));
                    unset($collection_actions_array[$action_index_to_remove]);
                    $collection_actions_array = array_values($collection_actions_array);
                    }
                }
    
            /**
            * @var A global variable that allows other parts in ResourceSpace to append extra options to the actions 
            * unified dropdown (plugins can use existing hooks).
            */
            $render_actions_extra_options = array();
            if(
                isset($GLOBALS["render_actions_extra_options"])
                && is_array($GLOBALS["render_actions_extra_options"])
                && !empty($GLOBALS["render_actions_extra_options"]))
                {
                $render_actions_extra_options = $GLOBALS["render_actions_extra_options"];
                }

            $actions_array = array_merge($collection_actions_array, $search_actions_array, $render_actions_extra_options);
            unset($render_actions_extra_options);

            $modify_actions_array = hook('modify_unified_dropdown_actions_options', '', array($actions_array,$top_actions));

            if(!empty($modify_actions_array))
                {
                $actions_array = $modify_actions_array;
                }

            /**
            * @var A global variable that allows other parts in ResourceSpace to filter actions options (plugins can use 
            * existing hooks).
            */
            if(isset($GLOBALS["render_actions_filter"]) && is_callable($GLOBALS["render_actions_filter"]))
                {
                $actions_array = array_filter($actions_array, $GLOBALS["render_actions_filter"]);
                unset($GLOBALS["render_actions_filter"]);
                }

            // Sort array into category groups
            usort($actions_array, function($a, $b){
               if(isset($a['category']) && isset($b['category']))
                    {
                    if($a['category'] == $b['category'])
                        {
                        // Same category, check for order_by. If no order_by add to end of category
                        if(isset($a['order_by']) && (!isset($b['order_by']) || ($b['order_by'] > $a['order_by'])))
                            {
                            return -1;
                            }
                        return 1;
                        }
                    else
                        {
                        return  $a['category'] - $b['category'];
                        }
                    }
                else
                    {
                    return isset($a['category']) ? -1 : 1;
                    }
                });
                                    
            // loop and display
            $options='';
            $lastcategory = 0;
            for($a = 0; $a < count($actions_array); $a++)
                {
                // Is this a new category?
                if(!isset($actions_array[$a]['category']))
                    {
                    $actions_array[$a]['category'] = 999;  
                    }
                if($lastcategory != $actions_array[$a]['category'])
                    {
                    if($a > 0)
                        {
                        $options .= "</optgroup>\n";
                        }
                    $options .= "<optgroup label='" . escape($lang["collection_actiontype_" . $actions_array[$a]['category']]) . "'>\n";
                    }

                if(!isset($actions_array[$a]['data_attr']))
                    {
                    $actions_array[$a]['data_attr'] = array();
                    }

                if(!isset($actions_array[$a]['extra_tag_attributes']))
                    {
                    $actions_array[$a]['extra_tag_attributes'] = '';
                    }

                $options .= render_dropdown_option($actions_array[$a]['value'], $actions_array[$a]['label'], $actions_array[$a]['data_attr'], $actions_array[$a]['extra_tag_attributes']);

                $add_to_options = hook('after_render_dropdown_option', '', array($actions_array, $a));
                if($add_to_options != '')
                    {
                    $options .= $add_to_options;
                    }
                if($a == count($actions_array))
                    {
                    $options .= "\n</optgroup>\n";
                    }
                $lastcategory = $actions_array[$a]['category'];
                }

            echo $options;
            
            if(!$optionsonly)
                { ?>
                </select>
                <?php } ?>
        <script>
        function action_onchange_<?php echo escape($action_selection_id); ?>(v)
            {
            if(v == '')
                {
                return false;
                }

            v = v.match(/^[^~]*/i)[0]; // Remove unique value identifier: ~id

            switch(v)
                {
            <?php
            if(0 !== count($collection_data) && collection_readable($collection_data['ref']))
                {
                ?>
                case 'select_collection':
                    ChangeCollection(<?php echo $collection_data['ref']; ?>, '');
                    break;

                case 'remove_collection':
                    if(confirm("<?php echo escape($lang['removecollectionareyousure']); ?>")) {
                        // most likely will need to be done the same way as delete_collection
                        var post_data = {
                            ajax: true,
                            dropdown_actions: true,
                            remove: <?php echo urlencode($collection_data['ref']); ?>,
                            <?php echo generateAjaxToken("remove_collection"); ?>
                        };

                        jQuery.post('<?php echo $baseurl; ?>/pages/collection_manage.php', post_data, 'json')
                        .always(function(){
                            CollectionDivLoad('<?php echo $baseurl; ?>/pages/collections.php');
                        }); 
                        
                    }
                    break;

                case 'purge_collection':
                    if(confirm('<?php echo escape($lang["purgecollectionareyousure"]); ?>'))
                        {
                        document.getElementById('collectionpurge').value='".urlencode($collections[$n]["ref"])."';
                        document.getElementById('collectionform').submit();
                        }
                    break;

                case 'relate_all':
                    var collection = <?php echo urlencode($collection_data['ref']);?>;
                    jQuery.ajax({
                        type: 'POST',
                        url: baseurl_short + 'pages/ajax/relate_resources.php?collection=' + collection,
                        data: {<?php echo generateAjaxToken("relate_resources"); ?>},
                        success: function(data) {
                            if (data.trim() == "SUCCESS") {
                                styledalert('<?php echo escape($lang["complete"])?>', '<?php echo escape($lang['relateallresources_confirmation'])?>');
                            }
                        },
                        error: function (err) {
                            console.log("AJAX error : " + JSON.stringify(err, null, 2));
                        }
                    }); 
                    break;

                case 'unrelate_all':
                    var collection = <?php echo urlencode($collection_data['ref']);?>;
                    jQuery.ajax({
                        type: 'POST',
                        url: baseurl_short + 'pages/ajax/unrelate_resources.php?collection=' + collection,
                        data: {<?php echo generateAjaxToken("unrelate_resources"); ?>},
                        success: function(data) {
                            if (data.trim() == "SUCCESS") {
                                styledalert('<?php echo escape($lang["complete"])?>', '<?php echo escape($lang['unrelateallresources_confirmation'])?>');
                            }
                        },
                        error: function (err) {
                            console.log("AJAX error : " + JSON.stringify(err, null, 2));
                        }
                    }); 
                    break;
                <?php
                }

            if((!$top_actions || !empty($collection_data)) &&  $collection_data['type'] != COLLECTION_TYPE_REQUEST)
                {
                global $search;
                $search_collection='';
                if(substr($search,0,11)=='!collection')
                    {
                    $search_trimmed = substr($search,11); // The collection search must always be the first part of the search string
                    $search_elements = split_keywords($search_trimmed, false, false, false, false, true);
                    $search_collection = (int)$search_elements[0];
                    }
                ?>
                case 'delete_collection':
                    if(confirm('<?php echo escape($lang["collectiondeleteconfirm"]); ?>')) {
                        var post_data = {
                            ajax: true,
                            dropdown_actions: true,
                            delete: <?php echo urlencode($collection_data['ref']); ?>,
                            <?php echo generateAjaxToken("delete_collection"); ?>
                        };

                        jQuery.post('<?php echo $baseurl; ?>/pages/collection_manage.php', post_data, function(response) {
                            if(response.success === 'Yes')
                                {
                                CollectionDivLoad('<?php echo $baseurl; ?>/pages/collections.php?collection=' + response.redirect_to_collection + '&k=' + response.k + '&nc=' + response.nc);

                                if(basename(document.URL).substr(0, 17) === 'collection_manage')
                                    {
                                    CentralSpaceLoad(document.URL);
                                    }
                                else if(basename(document.URL).substr(0, 6) === 'search' && '<?php echo $search_collection?>'=='<?php echo $collection_data["ref"]; ?>')
                                    {
                                    CentralSpaceLoad('<?php echo $baseurl; ?>/pages/search.php?search=!collection' + response.redirect_to_collection, true);
                                    }
                                else if(basename(document.URL).substr(0, 20) === 'collections_featured'){
                                    CentralSpaceLoad(document.URL);
                                    }
                                }
                        }, 'json');    
                    }
                    break;
                <?php
                }

            // Add extra collection actions javascript case through plugins
            // Note: if you are just going to a different page, it should be easily picked by the default case
            render_workflow_action_js($action_selection_id);
            echo watched_search_action_js($action_selection_id);
            $extra_options_js_case = hook('render_actions_add_option_js_case', '', array($action_selection_id));
            if(trim($extra_options_js_case) !== '')
                {
                echo $extra_options_js_case;
                }
            ?>

                case 'save_search_to_collection':
                    var option_url = jQuery('#<?php echo escape($action_selection_id); ?> option:selected').data('url');
                    CollectionDivLoad(option_url);
                    break;

                case 'save_search_to_dash':
                    var option_url  = jQuery('#<?php echo escape($action_selection_id); ?> option:selected').data('url');
                    var option_link = jQuery('#<?php echo escape($action_selection_id); ?> option:selected').data('link');
                    
                    // Dash requires to have some search parameters (even if they are the default ones)
                    if((basename(option_link).substr(0, 10)) != 'search.php')
                        {
                        option_link = (window.location.href).replace(window.baseurl, '');
                        }

                    option_url    += '&link=' + option_link;

                    CentralSpaceLoad(option_url);
                    break;

                case 'save_search_smart_collection':
                    var option_url = jQuery('#<?php echo escape($action_selection_id); ?> option:selected').data('url');
                    CollectionDivLoad(option_url);
                    break;

                case 'save_search_items_to_collection':
                    var option_url = jQuery('#<?php echo escape($action_selection_id); ?> option:selected').data('url');
                    CollectionDivLoad(option_url);
                    break;

                <?php if (isset($collection_data['ref'])) { ?>
                case 'empty_collection':
                    if(!confirm('<?php echo escape($lang["emptycollectionareyousure"]); ?>'))
                        {
                        break;
                        }

                    var option_url = jQuery('#<?php echo escape($action_selection_id); ?> option:selected').data('url');
                    CollectionDivLoad(option_url, false, false, {
                        emptycollection: <?php echo (int) $collection_data['ref']; ?>,
                        removeall: 'true',
                        submitted: 'removeall',
                        <?php echo generateAjaxToken('empty_collection'); ?>
                    });
                    break;

                <?php } ?>
                case 'copy_collection':
                    var option_url = jQuery('#<?php echo escape($action_selection_id); ?> option:selected').data('url');
                    ModalLoad(option_url, false, true);
                    break;

            <?php
            if(!$top_actions || $is_selection_collection)
                {
                ?>
                case 'delete_all_in_collection':
                    if(confirm('<?php echo escape($lang["deleteallsure"]); ?>'))
                        {
                        api('delete_resources_in_collection',
                            {'collection': '<?php echo (int) $collection_data["ref"]; ?>'},
                            function(response)
                                {
                                console.debug('Deleted resources in collection');
                                if (response) {
                                    <?php
                                    if ($is_selection_collection)
                                        {
                                        ?>
                                        CentralSpaceLoad(window.location.href, null, null, false);
                                        <?php
                                        }
                                    else
                                        {
                                        ?>
                                        CollectionDivLoad('<?php echo $baseurl; ?>/pages/collections.php?collection=<?php echo (int) $collection_data["ref"]; ?>');
                                        <?php
                                        }
                                        ?>
                                    }
                                else
                                    {
                                    styledalert("<?php echo escape($lang["error"]); ?>", "<?php echo escape($lang["error-editpermissiondenied"]); ?>");
                                    }
                                },
                            <?php echo generate_csrf_js_object('delete_all_in_collection'); ?>
                        );
                        }
                    break;
                <?php
                }
                ?>

            <?php
            if(!$top_actions)
                {
                ?>
                    case 'hide_collection':
                        var action = 'hidecollection';
                        var collection = <?php echo urlencode($collection_data['ref']);?>;
                        var mycol = jQuery('#<?php echo escape($action_selection_id); ?> option:selected').data('mycol');

                        jQuery.ajax({
                            type: 'POST',
                            url: baseurl_short + 'pages/ajax/showhide_collection.php?action=' + action + '&collection=' + collection,
                            data: {<?php echo generateAjaxToken("hide_collection"); ?>},
                            success: function(data) {
                                if (data.trim() == "HIDDEN") {
                                    CollectionDivLoad('<?php echo $baseurl; ?>/pages/collections.php?collection='+mycol);
                                }
                            },
                            error: function (err) {
                                console.log("AJAX error : " + JSON.stringify(err, null, 2));
                            }
                        }); 
                        break;
                <?php
                }
                ?>

                default:
                    var option_url = jQuery('#<?php echo escape($action_selection_id); ?> option:selected').data('url');
                    var option_callback = jQuery('#<?php echo escape($action_selection_id); ?> option:selected').data('callback');
                    var option_no_ajax = jQuery('#<?php echo escape($action_selection_id); ?> option:selected').data('no-ajax');

                    // If action option has a defined data-callback attribute, then we can call it
                    // IMPORTANT: never allow callback data attribute to be input/saved by user. Only ResourceSpace should
                    // generate the callbacks - key point is "generate"
                    if(typeof option_callback !== "undefined")
                        {
                        eval(option_callback);
                        }

                    // If action option has a defined data-url attribute, then we can CentralSpaceLoad it
                    if(typeof option_url !== "undefined")
                        {
                        if (typeof option_no_ajax == "undefined")
                            {
                            CentralSpaceLoad(option_url, true);
                            }
                        else
                            {
                            window.location.href = option_url;
                            }
                        }
    
                    break;
                }
                
                // Go back to no action option
                jQuery('#<?php echo escape($action_selection_id); ?> option[value=""]').prop('selected', true);
                

        }
        </script>
        
    <?php if (!$optionsonly)
        {?>
        </div>
        <?php
        }
    }



/**
* @param string $name
* @param array  $current  Current selected values (eg. array(1, 3) for Admins and Super admins user groups selected)
* @param int    $size     How many options to show before user has to scroll
*/
function render_user_group_multi_select($name, array $current = array(), $size = 10, $style = '')
    {
    ?>
    <select id="<?php echo escape($name); ?>" class="MultiSelect" name="<?php echo escape($name); ?>[]" multiple="multiple" size="<?php echo $size; ?>" style="<?php echo $style; ?>">
    <?php
    foreach(get_usergroups() as $usergroup)
        {
        ?>
        <option value="<?php echo (int) $usergroup['ref']; ?>"<?php echo in_array($usergroup['ref'], $current) ? ' selected' : ''; ?>><?php echo escape($usergroup['name']); ?></option>
        <?php
        }
        ?>
    </select>
    <?php
    }


/**
* Renders a list of user groups
* 
* @param string $name
* @param array  $current  Current selected values (eg. array(1, 3) for Admins and Super admins user groups selected)
* @param string $style    CSS styling that will apply to the outer container (ie. table element)
*
* @return void
*/
function render_user_group_checkbox_select($name, array $current = array(), $style = '')
    {
    ?>
    <table id="<?php echo escape($name); ?>"<?php if('' !== $style) { ?>style="<?php echo $style; ?>"<?php } ?>>
        <tbody>
    <?php
    foreach(get_usergroups(true) as $group)
        {
        ?>
        <tr>
            <td><input id="<?php echo escape($name . '_' . $group['ref']); ?>" type="checkbox" name="<?php echo escape($name); ?>[]" value="<?php echo $group['ref']; ?>"<?php if(in_array($group['ref'], $current)) { ?> checked<?php } ?> /></td>
            <td><label for="<?php echo escape($name . '_' . $group['ref']); ?>"><?php echo $group['name']; ?></label></td>
        </tr>
        <?php
        }
        ?>
        </tbody>
    </table>
    <?php
    }

/**
* render_text_input_question - Used to display a question with simple text input
* 
* @param string $label          Label of question
* @param string $input          Name of input field
* @param string $additionaltext Text to to display after input
* @param boolean $numeric       Set to true to force numeric input
* @param array  $ctx            Rendering context. Should be used to inject different elements (e.g set the div class)
* 
* @return void
*/
function render_text_question($label, $input, $additionaltext="", $numeric=false, $extra="", $current="", array $ctx = array())
    {
    $div_class = array("Question");
    if(isset($ctx["div_class"]) && is_array($ctx["div_class"]) && !empty($ctx["div_class"]))
        {
        $div_class = array_merge($div_class, $ctx["div_class"]);
        }
    ?>
    <div id="question_<?php echo $input; ?>" class="<?php echo implode(" ", $div_class); ?>" >
        <label for="<?php echo escape($input); ?>_input"><?php echo $label; ?></label>
        <?php
        printf('<input name="%s" id="%s_input" type="%s" value="%s"%s/>',
            escape($input),
            escape($input),
            $numeric ? "number" : "text",
            escape((string) $current),
            $extra
        );
            
        echo $additionaltext;
        ?>
        <div class="clearerleft"> </div>
    </div>
    <?php
    }
    
/**
 * Render labelled lower and upper bounds with a shared unit.
 *
 * @param string $label Range title
 * @param array $inputs Input names mapped to their labels
 * @param string $additionaltext Unit displayed beside the range
 * @param bool $numeric Use a numeric keyboard for whole-number bounds
 * @param string $extra Trusted input attributes supplied by the caller
 * @param array $currentvals Values keyed by input name
 * @return void
 */
function render_split_text_question($label, $inputs = array(), $additionaltext = "", $numeric = false, $extra = "", $currentvals = array())
{
    $title_id = 'range-' . array_key_first($inputs);
    ?>
    <div class="Question" role="group" aria-labelledby="<?php echo escape($title_id); ?>">
        <span id="<?php echo escape($title_id); ?>"><?php echo escape($label); ?></span>
        <div class="search-range">
            <?php foreach ($inputs as $name => $caption) { ?>
                <label>
                    <span><?php echo escape($caption); ?></span>
                    <input type="text" name="<?php echo escape($name); ?>"
                        <?php if ($numeric) { ?>inputmode="numeric"<?php } ?>
                        value="<?php echo escape((string) ($currentvals[$name] ?? '')); ?>" <?php echo $extra; ?>>
                </label>
            <?php } ?>
            <span><?php echo escape($additionaltext); ?></span>
        </div>
    </div>
    <?php
}

/**
* render_dropdown_question - Used to display a question with a dropdown selector
*
* IMPORTANT: careful when having to handle untrusted data! If you have to pass it to elements, make sure they're encoded
* accordingly.
* 
* @param string $label     Label of question
* @param string $inputname Name of input field
* @param array  $options   Array of options (value and text pairs) (eg. array('pixelwidthmin'=>'From','pixelwidthmin'=>'To')
* @param string|list<int> $current The current selected value. For a multiple selector, a list of currently selected values.
* @param string $extra     Extra attributes used on the selector element
* @param array{
*   no_div_class_question?: bool,
*   div_class?: list<string>,
*   div_content?: string,
*   div_extra_attr?: string,
*   input_class?: string,
*   onchange?: string,
* } $ctx Rendering context. Should be used to inject different elements (e.g set the div class, add onchange for select).
*/
function render_dropdown_question($label, $inputname, $options = array(), string|array $current="", $extra="", array $ctx = array()): void
    {
    $input_name_escaped = escape($inputname);
    $div_class = isset($ctx["no_div_class_question"]) ? [] : ["Question"];
    if(isset($ctx["div_class"]) && is_array($ctx["div_class"]) && !empty($ctx["div_class"]))
        {
        $div_class = array_merge($div_class, $ctx["div_class"]);
        }
    $div_content = $ctx["div_content"] ?? "";
    $div_extra_attr = $ctx["div_extra_attr"] ?? "";
    $input_class = isset($ctx["input_class"]) ? $ctx["input_class"] : "stdwidth";

    $onchange = (isset($ctx["onchange"]) && trim($ctx["onchange"]) != "" ? trim($ctx["onchange"]) : "");
    $onchange = ($onchange != "" ? sprintf("onchange=\"%s\"", $onchange) : "");

    $extra .= " {$onchange}";

    $is_option_selected = static fn (string $option): bool => is_array($current)
        ? in_array($option, $current)
        : trim((string) $option) === trim((string) $current);
    ?>
    <div class="<?php echo escape(implode(" ", $div_class)); ?>" <?php echo $div_extra_attr; ?>>
        <label for="<?php echo $input_name_escaped; ?>"><?php echo escape($label); ?></label>
        <select  name="<?php echo $input_name_escaped; ?>" class="<?php echo escape($input_class); ?>" id="<?php echo $input_name_escaped; ?>" <?php echo $extra; ?>>
        <?php
        foreach ($options as $optionvalue=>$optiontext)
            {
            ?>
            <option value="<?php echo escape(trim((string)$optionvalue))?>" <?php if ($is_option_selected($optionvalue)) {?>selected<?php } ?>><?php echo escape(trim((string)$optiontext))?></option>
            <?php
            }
        ?>
        </select>
        <?php echo $div_content; ?>
        <div class="clearerleft"></div>
    </div>
    <?php
    }

/**
* Render a table row (tr) for a single access key
* 
* @param array $record Access key record details
* 
* @return void
*/
function render_access_key_tr(array $record)
    {
    global $baseurl, $baseurl_short, $lang;
    $link      = '';
    $type      = '';
    $edit_link = '';

    // Set variable dependent on type (ie. Resource / Collection)
    if('' == $record['collection'] && '' != $record['resource'])
        {
        // For resource
        $link      = $baseurl . '?r=' . urlencode($record['resource']) . '&k=' . urlencode($record['access_key']);
        $type      = $lang['share-resource'];
        $edit_link = sprintf('%spages/resource_share.php?ref=%s&editaccess=%s&editexpiration=%s&editaccesslevel=%s&editgroup=%s&backurl=%s',
            $baseurl_short,
            urlencode($record['resource']),
            urlencode($record['access_key']),
            urlencode($record['expires']),
            urlencode($record['access']),
            urlencode($record['usergroup']),
            urlencode("/pages/team/team_external_shares.php")
        );
        }
    else
        {
        // For collection
        $link      = $baseurl . '?c=' . urlencode($record['collection']) . '&k=' . urlencode($record['access_key']);
        $type      = $lang['sharecollection'];
        $edit_link = sprintf('%spages/collection_share.php?ref=%s&editaccess=%s&editexpiration=%s&editaccesslevel=%s&editgroup=%s&backurl=%s',
            $baseurl_short,
            urlencode($record['collection']),
            urlencode($record['access_key']),
            urlencode($record['expires']),
            urlencode($record['access']),
            urlencode($record['usergroup']),
            urlencode("/pages/team/team_external_shares.php")
        );
        }
        ?>


    <tr id="access_key_<?php echo $record['access_key']; ?>">
        <td>
            <div class="ListTitle">
                <a href="<?php echo $link; ?>" target="_blank"><?php echo escape($record['access_key']); ?></a>
            </div>
        </td>
        <td><?php echo escape($type); ?></td>
        <td><?php echo escape(resolve_users($record['users'])); ?></td>
        <td><?php echo escape($record['emails']); ?></td>
        <td><?php echo escape(nicedate($record['maxdate'], true, true, true)); ?></td>
        <td><?php echo escape(nicedate($record['lastused'], true, true, true)); ?></td>
        <td><?php echo escape(('' == $record['expires']) ? $lang['never'] : nicedate($record['expires'], false)); ?></td>
        <td><?php echo escape((-1 == $record['access']) ? '' : $lang['access' . $record['access']]); ?></td>
        <td>
            <div class="ListTools">
                <a href="#" onClick="delete_access_key('<?php echo $record['access_key']; ?>', '<?php echo $record['resource']; ?>', '<?php echo $record['collection']; ?>');"><?php echo LINK_CARET ?><?php echo escape($lang['action-delete']); ?></a>
                <a href="<?php echo $edit_link; ?>"><?php echo LINK_CARET ?><?php echo escape($lang['action-edit']); ?></a>
            </div>
        </td>
    </tr>
    <?php
    }

/**
 * Checks whether a specified field should be displayed based on various conditions.
 *
 * This function evaluates several criteria to determine if a field is visible in the resource editing interface.
 * It takes into account the field's active status, permissions for viewing and editing, upload conditions, 
 * and any custom hooks that may hide the field.
 *
 * @param array $field The field configuration array containing information about the field's settings.
 * @return bool Returns true if the field should be displayed; false otherwise.
 */
function is_field_displayed($field)
    {
    global $ref, $resource, $upload_review_mode;

    # Conditions under which the field is not displayed
    return !(
        ($field['active']==0)
        # Field does not have individual write access allowed; and does not have edit access allowed on upload
        || (checkperm("F*") && !checkperm("F-" . $field["ref"]) && !($ref < 0 && checkperm("P" . $field["ref"])))
        # Field has write access denied directly
        || checkperm("F" . $field["ref"])
        # Field is hidden on upload
        || (($ref < 0 || $upload_review_mode) && $field["hide_when_uploading"])
        # Other field conditions
        || hook('edithidefield', '', array('field' => $field))
        || hook('edithidefield2', '', array('field' => $field)));
    }

/**
 * Displays a field in the resource edit interface.
 *
 * This function handles the rendering of various types of fields based on their configurations and context.
 * It supports multiple modes, such as batch editing, and adjusts the display based on user permissions,
 * errors from previous saves, and whether the field is being copied from another resource.
 *
 * @param int $n The index of the field in the form.
 * @param array $field Field settings and metadata. Set field_input to true for the vertical input layout.
 * @param bool $newtab Indicates if the field should be displayed in a new tab.
 * @param bool $modal Indicates if the field is part of a modal dialog.
 */
function display_field($n, $field, $newtab=false,$modal=false)
  {
  debug_function_call(__FUNCTION__, [$n, $field['ref'], $newtab, $modal]);

  global $use, $ref, $original_fields, $multiple, $lastglobal,$is_template, $language, $lang,
  $blank_edit_template, $edit_autosave, $errors, $tabs_on_edit, $collapsible_sections, $ctrls_to_save,
  $embedded_data_user_select, $embedded_data_user_select_fields, $show_error, $save_errors, $baseurl, $is_search,
  $all_selected_nodes,$original_nodes, $FIXED_LIST_FIELD_TYPES, $TEXT_FIELD_TYPES, $DATE_FIELD_TYPES, $upload_review_mode, $check_edit_checksums, $locked_fields, $lastedited, $copyfrom, $fields;

  // Set $is_search to false in case page request is not an ajax load and $is_search hs been set from the searchbar
  $is_search=false;
  
  if(!isset($locked_fields))
    {
    $locked_fields = explode(",",getval("lockedfields",""));
    }

  if(!isset($copyfrom))
    {
    $copyfrom = getval('copyfrom', '');
    }

  $name="field_" . $field["ref"];
  $value=$field["value"];
  $value=trim((string) $value);
  $use_copyfrom=true;
  $omit_when_copying_enacted=false;
  if ($use != $ref && ($field["omit_when_copying"]))
        {
        debug("display_field: reverting copied value for field " . $field["ref"] . " as omit_when_copying is enabled");
        # Return this field value back to the original value, instead of using the value from the copied resource/metadata template
        # This is triggered if field has the 'omit_when_copying' flag set
        reset($original_fields);
        $use_copyfrom=false;
        foreach ($original_fields as $original_field)
            {
            if ($original_field["ref"]==$field["ref"])
                {
                $value = (string) $original_field["value"];
                }
            }
        $selected_nodes = $original_nodes;
        $omit_when_copying_enacted=true;
        }
    elseif(($ref<0 || $upload_review_mode) && isset($locked_fields) && in_array($field["ref"], $locked_fields) && $lastedited > 0)
        {
        // Get value from last edited resource 
        debug("display_field: locked field " . $field['ref'] . ". Using nodes from last resource edited - " . $lastedited);
        $selected_nodes = get_resource_nodes($lastedited,$field["ref"]);
        }
    else
        {
        $selected_nodes = $all_selected_nodes;
        if (in_array($field["type"], $DATE_FIELD_TYPES) && !$GLOBALS['use_native_input_for_date_field'])
            {
            $submitted_val = sanitize_date_field_input($field["ref"], false);
            }
        else
            {
            $submitted_val = getval("field_" . $field['ref'], "");
            }
        if(!empty($save_errors) && $submitted_val != "")
            {
            // Set to the value that was submitted 
            $value = $submitted_val;
            }
        }

    $displaycondition=true;
    if ($field["display_condition"] != "") {
        // Check if field has a display condition set and render the client side check display condition functions
        $displaycondition = check_display_condition($n, $field, $fields, true, $use);
        debug(sprintf('$displaycondition = %s', json_encode($displaycondition)));
    }

    if ($multiple && 
    ( (getval("copyfrom","") == "" && getval('metadatatemplate', '') == "") 
      || str_replace(array(" ",","),"",(string)$value)=="") ) 
        {
        debug('Blank the value for multi-edits unless copying data from resource');
        $value="";
        }

    if ($field["global"] == 0 && $lastglobal && $collapsible_sections) { ?>
        </div>
        <h2 class="CollapsibleSectionHead" id="resource_type_properties"><?php echo escape($lang["typespecific"]); ?></h2>
        <div class="CollapsibleSection" id="ResourceProperties<?php if ($ref<0) {echo "Upload";} ?>TypeSpecificSection">
        <?php
    }

    // Both the edit page and sheet editor resolve copy and lock selections before loading options.
    if ($field['type'] == FIELD_TYPE_DYNAMIC_KEYWORDS_LIST) {
        $submitted = getval('nodes', [], false, 'is_array')[$field['ref']] ?? [];
        $stored = $omit_when_copying_enacted ? [] : explode(',', $field['nodes'] ?? '');
        node_field_options_override(
            $field,
            selected_nodes: array_merge($selected_nodes, $stored, (array) $submitted)
        );
    } else {
        node_field_options_override($field);
    }

    # Blank form if 'reset form' has been clicked
    if('' != getval('resetform', ''))
        {
        $value = '';

        if(in_array($field['type'], $FIXED_LIST_FIELD_TYPES))
            {
            $selected_nodes = array();
            }
        $user_set_values = array();
        }
    // Copy from resource should only show values from the resource we are copying from
    elseif($ref != $use && $copyfrom != '')
        {
        $user_set_values = array();

        if(in_array($field['type'], $FIXED_LIST_FIELD_TYPES))
            {
            $field['node_options'] = array_filter($field['node_options'], 'node_is_active');
            }
        }
    else
        {
        debug("display_field: getting all user selected values from form data for field " . $field['ref']);
        $user_set_values = getval('nodes', [], false, 'is_array');
        debug(sprintf('$user_set_values = %s', json_encode($user_set_values)));
        }

    /****************************** Errors on saving ***************************************/
    $field_save_error = false;
    if (
        isset($show_error) 
        && isset($save_errors)
        && array_key_exists($field['ref'], $save_errors)
        ) {
        $field_save_error = true;
        }
     
    if ($multiple && !hook("replace_edit_all_checkbox","",array($field["ref"])))
      {
      # Multiple items, a toggle checkbox appears which activates the question
      ?>
      <div class="Question edit_multi_checkbox">
        <input name="editthis_<?php echo escape($name) ?>"
               id="editthis_<?php echo $n?>"
               type="checkbox"
               value="yes"
               <?php if($field_save_error){?> checked<?php } ?>
               onClick="batch_edit_toggle_edit_multi_checkbox_question(<?php echo (int) $n; ?>);" <?php if(getval("copyfrom","")!="" && $use_copyfrom && $value!=""){echo " checked" ;} ?>>&nbsp;
            <label for="editthis<?php echo $n?>"><?php echo escape($field["title"]) ?>
                <?php if(!$is_template && $field["required"]==1){ echo "<sup>*</sup>"; } ?>
            </label>
            <div class="clearerleft"></div>
        </div>
        <!-- End of edit_multi_checkbox -->
<?php
      }
  if ($multiple && !hook("replace_edit_all_mode_select","",array($field["ref"])))
      {
      # When editing multiple, give option to select Replace All Text or Find and Replace
      $onchangejs = '';
      if (in_array($field['type'], $FIXED_LIST_FIELD_TYPES))
          {
          $onchangejs = 'setActionPromptText(' . (int) $n . '); ';
          }
      $onchangejs .= "var fr = document.getElementById('findreplace_" . (int) $n . "');\n";
      $onchangejs .= "var q =  document.getElementById('question_" . (int) $n . "');\n";
      if ($field["type"] == FIELD_TYPE_CATEGORY_TREE)
        {
        $onchangejs .= "if (this.value=='RM'){branch_limit_field['field_" . $field["ref"] . "']=1;}else{branch_limit_field['field_" . $field["ref"] . "']=0;}";
        }
      elseif (in_array($field["type"], $TEXT_FIELD_TYPES ))
        {
        $onchangejs .= "
        var cf  = document.getElementById('copy_from_field_" . $field["ref"] . "');";

        if ($field["type"] == FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE) {
            $onchangejs .= "
            var rff = document.getElementById('remove_from_field_" . (int) $n . "');
            
            if (this.value == 'CF') {
                cf.style.display  = 'block';
                fr.style.display  = 'none';
                q.style.display   = 'none';
                rff.style.display = 'none';
            } else if (this.value == 'FR') {
                fr.style.display  = 'block';
                cf.style.display  = 'none';
                q.style.display   = 'none';
                rff.style.display = 'none';
            } else if (this.value == 'RM') {
                fr.style.display  = 'none';
                cf.style.display  = 'none';
                q.style.display   = 'none';
                rff.style.display = 'block';
            } else {
                fr.style.display  = 'none';
                cf.style.display  = 'none';
                q.style.display   = 'block';
                rff.style.display = 'none';
            }";
        } else {
            $onchangejs .= "
            if (this.value == 'CF') {
                cf.style.display  = 'block';
                fr.style.display  = 'none';
                q.style.display   = 'none';
            } else if (this.value == 'FR') {
                fr.style.display  = 'block';
                cf.style.display  = 'none';
                q.style.display   = 'none';
            } else {
                fr.style.display  = 'none';
                cf.style.display  = 'none';
                q.style.display   = 'block';
            }";
        }          

        }
      ?>
      <div class="Question" id="modeselect_<?php echo $n?>" style="<?php if($value=="" && !$field_save_error ){echo "display:none;";} ?>padding-bottom:0;margin-bottom:0;">
      <label for="modeselectinput"><?php echo escape($lang["editmode"])?></label>
      <select id="modeselectinput_<?php echo $n?>" name="modeselect_<?php echo $field["ref"]; ?>" class="stdwidth" onChange="<?php echo $onchangejs;
        if (($GLOBALS['pagename'] ?? '') === 'edit') {
            render_revert_mode_js();
        }
        hook("edit_all_mode_js"); ?>">
      <option value="RT"><?php echo escape($lang["replacealltext"])?></option>
      <?php
      if (in_array($field["type"], $TEXT_FIELD_TYPES ))
        {
        # 'Find and replace', prepend and 'copy from field' options apply to text boxes only.
        ?>
        <option value="FR"<?php if(getval("modeselect_" . $field["ref"],"")=="FR"){?> selected<?php } ?>><?php echo escape($lang["findandreplace"])?></option>
        <option value="CF"<?php if(getval("modeselect_" . $field["ref"],"")=="CF"){?> selected<?php } ?>><?php echo escape($lang["edit_copy_from_field"])?></option>
        <option value="PP"<?php if(getval("modeselect_" . $field["ref"],"")=="PP"){?> selected<?php } ?>><?php echo escape($lang["prependtext"])?></option>
        <?php  
        }
      if((in_array($field['type'], $TEXT_FIELD_TYPES)) || in_array($field['type'], [FIELD_TYPE_CHECK_BOX_LIST, FIELD_TYPE_CATEGORY_TREE, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST]))
        {
        # Append applies to text boxes, checkboxes ,category tree and dynamic keyword fields onl.
        ?>
        <option value="AP"<?php if(getval("modeselect_" . $field["ref"],"")=="AP"){?> selected<?php } ?>><?php echo escape($lang["appendtext"])?></option>
<?php
        }
      if (
        # Remove applies to text boxes, checkboxes, dropdowns, category trees and dynamic keywords only. 
        in_array($field['type'], array_merge($TEXT_FIELD_TYPES, array(FIELD_TYPE_CHECK_BOX_LIST, FIELD_TYPE_DROP_DOWN_LIST, FIELD_TYPE_CATEGORY_TREE, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST)))
        # And it only applies if the field is optional
        && $field['required'] == 0 
        ) {
            ?> 
            <option value="RM"<?php if(getval("modeselect_" . $field["ref"],"")=="RM"){?> selected<?php } ?>><?php echo escape($lang["removetext"])?></option>
            <?php
        }
        if (($GLOBALS['pagename'] ?? '') === 'edit') {
            render_revert_mode($field);
        }
        hook ("edit_all_extra_modes","",[$field]);
        ?>
        </select>
      </div><!-- End of modeselect_<?php echo $n?> -->

      <?php
      if (in_array($field["type"], $TEXT_FIELD_TYPES))
        {
        render_field_selector_question("","copy_from_field_" . $field["ref"], array(), "stdwidth", true);
        }
        ?>

      <div class="Question" id="findreplace_<?php echo $n?>" style="display:none;border-top:none;">
        <label>&nbsp;</label>
        <?php echo escape($lang["find"])?> <input type="text" name="find_<?php echo $field["ref"]; ?>" class="shrtwidth">
        <?php echo escape($lang["andreplacewith"])?> <input type="text" name="replace_<?php echo $field["ref"]; ?>" class="shrtwidth">
      </div><!-- End of findreplace_<?php echo $n?> -->

    <?php 
    if ($field['type'] == FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE && $field['required'] == 0) {
    ?>
      <div class="Question" id="remove_from_field_<?php echo $n?>" style="display:none;border-top:none;">
        <label>&nbsp;</label>
        <textarea
            class="stdwidth MultiLine"
            rows=6
            cols=50
            name="remove_<?php echo $field["ref"]; ?>"
            id="remove_<?php echo $field["ref"]; ?>"
         ></textarea>
      </div><!-- End of remove_from_field_<?php echo $n?> -->
    <?php
    }?>

        <?php if (($GLOBALS['pagename'] ?? '') === 'edit') {
            render_revert_date($field, $n);
        }
        hook("edit_all_after_findreplace", "", [$field, $n]);
      }

      if ($multiple && in_array($field['type'], $FIXED_LIST_FIELD_TYPES))
          {
          ?>
          <div class="Question" class="stdwidth" style="display:none;" id="displayexisting_<?php echo (int) $n; ?>" data-rtfid="<?php echo (int) $field['ref']; ?>">
            <div class="questionSpacer"></div>
            <p><?php echo escape($lang["edit_multiple_existing_values"]) . ':'; ?></p>
            <div class="questionSpacer"></div>
            <div>
              <div class="displayexisting_options" id="displayexisting_options_<?php echo (int) $n; ?>" data-questionid="<?php echo (int) $n; ?>"></div>
              <div class="questionSpacer"></div>
              <input type="button" id="displayexisting_options_more_<?php echo (int) $n; ?>" style="display:none;" value="+ <?php echo escape($lang["edit_multiple_show_more"]); ?>" onclick="showMoreSelectedOptions(<?php echo (int) $n; ?>);">
              </div>
          </div>
          <?php
          }
          ?>
      <div class="Question <?php
        if (!empty($field['field_input'])) {
            echo 'field-input ';
        }
        if ($upload_review_mode && in_array($field['ref'], $locked_fields)) {
            echo 'lockedQuestion ';
        }
        if ($field_save_error) {
            echo 'FieldSaveError';
        }
        ?>" id="question_<?php echo $n . ($multiple ? '' : '_' . $use); ?>"<?php
      if (($multiple && !$field_save_error) || !$displaycondition || $newtab)
        {?>style="border-top:none;<?php 
        if (($multiple && $value=="") || !$displaycondition)
        {
        debug('Hide this');
        ?>
        display:none;
        <?php
        }
        ?>"<?php
        }
     ?>>
     <?php
     if ($multiple && in_array($field['type'], $FIXED_LIST_FIELD_TYPES))
        {
        ?>
        <div id="ActionPrompt_<?php echo (int) $n; ?>">
          <div class="questionSpacer"></div>
          <p id="ActionPromptText_<?php echo (int) $n; ?>"></p>
       </div>
     <?php
        }
     $labelname = $name;
      
     // Add _selector to label so it will keep working:
     if($field['type'] == 9)
      {
      $labelname .= '_selector';
      }

        // Date-part controls use suffixed IDs instead of the base field name.
        if (
            $field['type'] == FIELD_TYPE_DATE_AND_OPTIONAL_TIME
            || (!empty($field['field_input']) && ($field['type'] == FIELD_TYPE_EXPIRY_DATE
                || ($field['type'] == FIELD_TYPE_DATE && !$GLOBALS['use_native_input_for_date_field'])))
        ) {
            $labelname .= '-d';
        }
        ?>
     <?php if (!empty($field['field_input'])) { ?>
         <div class="Label">
     <?php } ?>
     <label for="<?php echo escape($labelname); ?>" class="<?php
        echo !empty($field['field_input']) ? 'form-input-label ' : '';
        echo $field['type'] == FIELD_TYPE_DATE_RANGE ? 'daterangelabel' : ''; ?>">
     <?php 
     if (!$multiple) 
        {
        echo escape($field["title"]);
            if (!$is_template && $field["required"] == 1) {
                echo !empty($field['field_input'])
                    ? '<span class="required">' . escape(ucfirst($lang['required'])) . '</span>'
                    : '<sup>*</sup>';
            }
        } 
     if ($upload_review_mode)
        {
        renderLockButton($field["ref"], $locked_fields);
        }
        ?>
     </label>
     <?php if (!empty($field['field_input'])) { ?>
         <?php if (trim((string) $field['help_text']) !== '') { ?>
             <label class="form-input-help-text" for="<?php echo escape($labelname); ?>"
                 id="help_<?php echo (int) $field['ref']; ?>">
                 <?php echo strip_tags_and_attributes(nl2br(trim(i18n_get_translated($field['help_text'])))); ?>
             </label>
         <?php } ?>
         </div>
         <div class="field">
     <?php } ?>

     <?php
    # Autosave display
     if ($edit_autosave || $ctrls_to_save)
      {
      ?>
      <div class="AutoSaveStatus">
      <span id="AutoSaveStatus<?php echo $field["ref"]; ?>" style="display:none;"></span>
      </div>
      <?php
      } 

    #hook to modify field type in special case. Returning zero (to get a standard text box) doesn't work, so return 1 for type 0, 2 for type 1, etc.
     $modified_field_type="";
     $modified_field_type=(hook("modifyfieldtype"));
     if ($modified_field_type){$field["type"]=$modified_field_type-1;}

     hook("addfieldextras");
    # ----------------------------  Show field -----------------------------------
    $type = $field['type'];

    // Default to text type.
    if('' == $type)
        {
        $type = 0;
        }

    // The visibility status (block/none) will be sent to the server for validation purposes
    echo "<input id='field_" . (int) $field['ref']  . "_displayed' name='" . "field_" . (int) $field['ref']  . "_displayed' type='hidden' value='block'>";

    if(!hook('replacefield', '', array($field['type'], $field['ref'], $n)))
        {
        global $auto_order_checkbox, $auto_order_checkbox_case_insensitive, $FIXED_LIST_FIELD_TYPES, $is_search;
        
        // Establish the full set of selected nodes to be rendered for this field
        // Do this only if the field's selected nodes haven't previously been adjusted to take account of omit_when_copying

        if (!$omit_when_copying_enacted && isset($field['nodes'])) {
            $selected_nodes = array_unique(array_merge($selected_nodes, explode(",", $field['nodes'])));
        }

        debug(sprintf('$selected_nodes = %s', json_encode($selected_nodes)));

        if(in_array($field['type'], $FIXED_LIST_FIELD_TYPES))
            {
            $name = "nodes[{$field['ref']}]";

            // Sometimes we need to pass multiple options
            if(in_array($field['type'], array(FIELD_TYPE_CHECK_BOX_LIST, FIELD_TYPE_CATEGORY_TREE)))
                {
                $name = "nodes[{$field['ref']}][]";
                }
            elseif(FIELD_TYPE_DYNAMIC_KEYWORDS_LIST == $field['type'])
                {
                $name = "field_{$field['ref']}";
                }

            $field_nodes = [];
            foreach ($selected_nodes as $selected_node) {
                // Check node is valid                
                if (!isset($field['node_options'][$selected_node])) {
                    continue;
                }
                $field_nodes[] = $selected_node;
            }
            sort($field_nodes);
            debug(sprintf('$field_nodes = %s', json_encode($field_nodes)));
            if(!$multiple && getval("copyfrom","") == "" && getval('metadatatemplate', '') == "" && $check_edit_checksums)
                {
                echo "<input id='field_" . (int) $field['ref']  . "_checksum' name='" . "field_" . (int) $field['ref']  . "_checksum' type='hidden' value='" . get_resource_field_checksum($field, $field_nodes) . "'>";
                echo "<input id='field_" . (int) $field['ref']  . "_currentval' name='" . "field_" . (int) $field['ref']  . "_currentval' type='hidden' value='" . implode(",",$field_nodes) . "'>";
                }
            }
        elseif($field['type']==FIELD_TYPE_DATE_RANGE && getval("copyfrom","") == "" && getval('metadatatemplate', '') == "" && $check_edit_checksums)
            {
            $field['node_options'] = array_filter(
                get_nodes_by_refs($selected_nodes),
                function ($node) use ($field) {
                    return $node['resource_type_field'] == $field['ref'];
                }
            );
            $field_nodes = array_column($field['node_options'], 'ref');
            sort($field_nodes);         
            debug(sprintf('$field_nodes = %s', json_encode($field_nodes)));
            echo "<input id='field_" . (int) $field['ref']  . "_checksum' name='" . "field_" . (int) $field['ref']  . "_checksum' type='hidden' value='" . get_resource_field_checksum($field, $field_nodes) . "'>";
            }
        elseif(!$multiple && getval("copyfrom","")=="" && getval('metadatatemplate', '') == "" && $check_edit_checksums)
            {
            echo "<input id='field_" . (int) $field['ref']  . "_checksum' name='" . "field_" . (int) $field['ref']  . "_checksum' type='hidden' value='" . get_resource_field_checksum($field) . "'>";
            }
        elseif ($field['type'] === FIELD_TYPE_DATE && $GLOBALS['use_native_input_for_date_field'])
            {
            if ($GLOBALS['blank_date_upload_template'] && $value !== '' && $ref <= 0)
                {
                $value = '';
                }
            }

        $is_search = false;

        include __DIR__ . "/../pages/edit_fields/{$type}.php";
        $lastglobal = $field['global']==1;
        }
        
    # ----------------------------------------------------------------------------

    # Display any error messages from previous save
    if (array_key_exists($field["ref"],$errors))
      {
       ?>
       <div class="FormError">!! <?php echo $errors[$field["ref"]]; ?> !!</div>
       <?php
      }

    if (empty($field['field_input']) && trim($field["help_text"]!=""))
     {
        # Show inline help for this field.
        # For certain field types that have no obvious focus, the help always appears
       ?>
       <div class="FormHelp" style="padding:0; clear:left;" id="help_<?php echo (int)$field["ref"]; ?>"><div class="FormHelpInner"><?php echo strip_tags_and_attributes(nl2br(trim(i18n_get_translated($field["help_text"]))))?></div></div>
<?php
     }
    if(($embedded_data_user_select || (isset($embedded_data_user_select_fields) && in_array($field["ref"],$embedded_data_user_select_fields))) && ($ref<0 && !$multiple))
    {
      ?>
      <table id="exif_<?php echo $field["ref"]; ?>" class="ExifOptions" cellpadding="3" cellspacing="3" <?php if ($embedded_data_user_select){?> style="display: none;" <?php } ?>>                    
         <tbody>
           <tr>        
             <td>
                <?php echo "&nbsp;&nbsp;" . escape($lang["embeddedvalue"]) . ": " ?>
             </td>
             <td width="10" valign="middle">
               <input type="radio" id="exif_extract_<?php echo $field["ref"]; ?>" name="exif_option_<?php echo $field["ref"]; ?>" value="yes" checked>
            </td>
            <td align="left" valign="middle">
               <label class="customFieldLabel" for="exif_extract_<?php echo $field["ref"]; ?>"><?php echo escape($lang["embedded_metadata_extract_option"]) ?></label>
            </td>


            <td width="10" valign="middle">
               <input type="radio" id="no_exif_<?php echo $field["ref"]; ?>" name="exif_option_<?php echo $field["ref"]; ?>" value="no">
            </td>
            <td align="left" valign="middle">
               <label class="customFieldLabel" for="no_exif_<?php echo $field["ref"]; ?>"><?php echo escape($lang["embedded_metadata_donot_extract_option"]) ?></label>
            </td>


            <td width="10" valign="middle">
               <input type="radio" id="exif_append_<?php echo $field["ref"]; ?>" name="exif_option_<?php echo $field["ref"]; ?>" value="append">
            </td>
            <td align="left" valign="middle">
               <label class="customFieldLabel" for="exif_append_<?php echo $field["ref"]; ?>"><?php echo escape($lang["embedded_metadata_append_option"]) ?></label>
            </td>


            <td width="10" valign="middle">
               <input type="radio" id="exif_prepend_<?php echo $field["ref"]; ?>" name="exif_option_<?php echo $field["ref"]; ?>" value="prepend">
            </td>
            <td align="left" valign="middle">
               <label class="customFieldLabel" for="exif_prepend_<?php echo $field["ref"]; ?>"><?php echo escape($lang["embedded_metadata_prepend_option"]) ?></label>
            </td>

         </tr>
      </tbody>
   </table>        
   <?php
  }
  ?>
  <div class="clearerleft"> </div>
  <?php if (!empty($field['field_input'])) { ?>
      </div><!-- end of field -->
  <?php } ?>
  </div><!-- end of question_<?php echo $n?> div -->
  <?php     
  
  hook('afterfielddisplay', '', array($n, $field));
  }

/**
 * Renders a date range input field for resource editing.
 *
 * This function creates a set of input fields for selecting a start and end date. It supports EDTF format
 * and includes validation for the entered dates. It also provides functionality for handling multiple edit modes
 * and integrates with the autosave feature.
 *
 * @param string $name The base name for the input fields.
 * @param string $value The value of the date range (in a specific format).
 * @param bool $forsearch Indicates if the field is being used for a search query.
 * @param bool $autoupdate Indicates if the field should trigger an update on change.
 * @param array $field The field configuration array containing settings and metadata for the field.
 * @param string $reset An optional parameter indicating if the form should be reset.
 */
function render_date_range_field($name,$value,$forsearch=true,$autoupdate=false,$field=array(),$reset="")
    {
    $found_year='';$found_month='';$found_day='';$found_start_year='';$found_start_month='';$found_start_day='';$found_end_year='';$found_end_month='';$found_end_day=''; 
    global $daterange_edtf_support,$lang, $minyear,$date_d_m_y, $edit_autosave,$forsearchbar, $maxyear_extends_current;
    if($forsearch)
        {
        // Get the start/end date from the string
        $startpos   = strpos($value,"start");
        $endpos     = strpos($value,"end");
        $startvalue = $startpos !== false ? substr($value,$startpos+5,($endpos ? ($endpos - ($startpos + 5)) : null)) : "";
        $endvalue   = $endpos !== false ? substr($value,strpos($value,"end")+3,10) : "";
        }
    else
        {
        if($value!="" && strpos($value,",")!==false)
            {
            // Extract the start date from the value obtained from get_resource_field_data
            $rangevalues = explode(",",$value);
            $startvalue = $rangevalues[0];
            $endvalue = $rangevalues[1];
            }
        elseif(strlen($value)==10 && strpos($value,"-") !==  false)
            {
            $startvalue = $value;
            $endvalue = "";
            }
        else
            {
            $startvalue = "";
            $endvalue = "";
            }
        }

    $startvalue = trim($startvalue);
    $endvalue = trim($endvalue);

    $ss=explode("-",$startvalue);
    if (count($ss)>=1)
        {
        $found_start_year   = $ss[0] ?? "";
        $found_start_month  = $ss[1] ?? "";
        $found_start_day    = $ss[2] ?? "";
        }
    $se=explode("-",$endvalue);
    if (count($se)>=1)
        {
        $found_end_year     = $se[0] ?? "";
        $found_end_month    = $se[1] ?? "";
        $found_end_day      = $se[2] ?? "";
        }
        
    // If the form has been submitted (but not reset) but data was not saved get the submitted values   
    if($reset == "") 
        {
        foreach(array("start_y", "start-m","start-d","end-y","end-m","end-d") as $subpart)
            {
            if(getval($name . "_" . $subpart,"") != "")
                {
                ${"found_" . $subpart} = escape(getval($name . "_" . $subpart,""));
                }
            }
        }
    
    if($daterange_edtf_support)
        {
        // Use EDTF format for date input
        ?>      
        <input class="<?php echo $forsearch?"SearchWidth":"stdwidth"; ?>"  name="<?php echo escape($name); ?>_edtf" id="<?php echo escape($name); ?>_edtf" type="text" value="<?php echo escape(($startvalue != "" | $endvalue !="") ? $startvalue . "/" . $endvalue : ""); ?>" style="display:none;" disabled <?php if ($forsearch && $autoupdate) { ?>onChange="UpdateResultCount();"<?php } if($forsearch && !$forsearchbar){ ?> onKeyPress="if (!(updating)) {setTimeout('UpdateResultCount()',2000);updating=true;}"<?php } elseif (!$forsearch  && $edit_autosave){?>onChange="AutoSave('<?php echo (int) $field["ref"]; ?>');"<?php } ?>>
<?php
        }?>
    <!--  date range search start -->
    <!--- start date -->
    <div id="<?php echo escape($name); ?>_start" class="stdwidth indent <?php echo escape($name); ?>_range date-range-search">
    <label class="InnerLabel"><?php echo escape($lang["fromdate"])?></label>

        <?php
        if($date_d_m_y)
            {
            ?>
            <label class="accessibility-hidden" for="<?php echo escape($name) ?>_start-d"><?php echo escape($lang["day"]); ?></label>
            <select name="<?php echo escape($name); ?>_start-d" id="<?php echo escape($name); ?>_start-d"
             <?php
            if ($forsearch && $autoupdate)
                    { ?>onChange="UpdateResultCount();"<?php }
            elseif (!$forsearch  && $edit_autosave)
            {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_start')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } ?>
              >
              <option value=""><?php echo escape($lang["day"]); ?></option>
              <?php
              for ($d=1;$d<=31;$d++)
                {
                $m=str_pad($d,2,"0",STR_PAD_LEFT);
                ?><option <?php if ($d==$found_start_day) { ?>selected<?php } ?> value="<?php echo $m?>"><?php echo $m?></option><?php
                }
              ?>
            </select>
            <label class="accessibility-hidden" for="<?php echo escape($name) ?>_start-m"><?php echo escape($lang["month"]); ?></label>
            <select name="<?php echo escape($name); ?>_start-m" id="<?php echo escape($name); ?>_start-m"
                <?php
                if ($forsearch && $autoupdate)
                    { ?>onChange="UpdateResultCount();"<?php }
                elseif (!$forsearch  && $edit_autosave)
                    {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_start')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } ?>
                    >
                <option value=""><?php echo escape($lang["month"]); ?></option>
                <?php
                for ($d=1;$d<=12;$d++)
                    {
                    $m=str_pad($d,2,"0",STR_PAD_LEFT);
                    ?><option <?php if ($d==$found_start_month) { ?>selected<?php } ?> value="<?php echo $m?>"><?php echo escape($lang["months_list"][$d-1]); ?></option><?php
                    }?>
            </select>
            <?php
            }
        else
            {
            ?>
            <label class="accessibility-hidden" for="<?php echo escape($name) ?>_start-m"><?php echo escape($lang["month"]); ?></label>
            <select name="<?php echo escape($name); ?>_start-m" id="<?php echo escape($name); ?>_start-m"
                <?php 
                if ($forsearch && $autoupdate) 
                    { ?>onChange="UpdateResultCount();"<?php }
                elseif (!$forsearch  && $edit_autosave)
                    {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_start')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } ?>
                    >
                <option value=""><?php echo escape($lang["month"]); ?></option>
                <?php
                for ($d=1;$d<=12;$d++)
                    {
                    $m=str_pad($d,2,"0",STR_PAD_LEFT);
                    ?><option <?php if ($d==$found_start_month) { ?>selected<?php } ?> value="<?php echo $m?>"><?php echo escape($lang["months_list"][$d-1]); ?></option><?php
                    }?>
            </select>
            <label class="accessibility-hidden" for="<?php echo escape($name) ?>_start-d"><?php echo escape($lang["day"]); ?></label>
            <select name="<?php echo escape($name); ?>_start-d"  id="<?php echo escape($name); ?>_start-d"
              <?php
                if ($forsearch && $autoupdate)
                    { ?>onChange="UpdateResultCount();"<?php }
                elseif (!$forsearch  && $edit_autosave)
                    {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_start')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } ?>
                    >
              <option value=""><?php echo escape($lang["day"]); ?></option>
              <?php
              for ($d=1;$d<=31;$d++)
                {
                $m=str_pad($d,2,"0",STR_PAD_LEFT);
                ?><option <?php if ($d==$found_start_day) { ?>selected<?php } ?> value="<?php echo $m?>"><?php echo $m?></option><?php
                }
              ?>
            </select>
            <?php
            }
        if($forsearch)
            {?>
            <label class="accessibility-hidden" for="<?php echo escape($name) ?>_start-y"><?php echo escape($lang["year"]); ?></label>
            <select name="<?php echo escape($name) ?>_start-y" id="<?php echo escape($name); ?>_start-y"
                <?php
                if ($forsearch && $autoupdate)
                        { ?>onChange="UpdateResultCount();"<?php }
                elseif (!$forsearch  && $edit_autosave)
                {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_start')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } ?>
                >
                <option value=""><?php echo escape($lang["year"]); ?></option>
                <?php
                $y=date("Y");
                $y += $maxyear_extends_current;
                for ($d=$y;$d>=$minyear;$d--)
                    {
                    ?><option <?php if ($d==$found_start_year) { ?>selected<?php } ?>><?php echo $d?></option><?php
                    }?>
            </select>
            <?php
            }
        else
            {?>
            <label class="accessibility-hidden" for="<?php echo escape($name) ?>_end-y"><?php echo escape($lang["year"]); ?></label>
            <input size="5" name="<?php echo escape($name) ?>_start-y" id="<?php echo escape($name) ?>_start-y" type="text" value="<?php echo escape($found_start_year) ?>"
                <?php 
                if ($forsearch && $autoupdate)
                    { ?>onChange="UpdateResultCount();"<?php }
                if($forsearch && !$forsearchbar)
                    { ?> onKeyPress="if (!(updating)) {setTimeout('UpdateResultCount()',2000);updating=true;}"<?php }
                elseif (!$forsearch  && $edit_autosave)
                    {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_start')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } ?>>
            <?php
            }?>
    </div>

    <div class="clearerleft"> </div>

    <!--- to date -->
    <label  class='daterangelabel'></label>

    <div id="<?php echo escape($name); ?>_to" class="stdwidth indent <?php echo escape($name); ?>_range date-range-search">
    <label class="InnerLabel"><?php echo escape($lang["todate"])?></label>
    <?php
        if($date_d_m_y)
            {
            ?>
            <label class="accessibility-hidden" for="<?php echo escape($name) ?>_end-d"><?php echo escape($lang["day"]); ?></label>
            <select name="<?php echo escape($name); ?>_end-d" id="<?php echo escape($name); ?>_end-d"
              <?php
                if ($forsearch && $autoupdate)
                    { ?>onChange="UpdateResultCount();"<?php }
                elseif (!$forsearch  && $edit_autosave)
                    {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_end')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } ?>
                    >
                <option value=""><?php echo escape($lang["day"]); ?></option>
                <?php
                for ($d=1;$d<=31;$d++)
                    {
                    $m=str_pad($d,2,"0",STR_PAD_LEFT);
                    ?><option <?php if ($d==$found_end_day) { ?>selected<?php } ?> value="<?php echo $m?>"><?php echo $m?></option><?php
                    }?>
            </select>
            <label class="accessibility-hidden" for="<?php echo escape($name) ?>_end-m"><?php echo escape($lang["month"]); ?></label>
            <select name="<?php echo escape($name); ?>_end-m"  id="<?php echo escape($name); ?>_end-m"
                <?php
                if ($forsearch && $autoupdate)
                    { ?>onChange="UpdateResultCount();"<?php }
                elseif (!$forsearch  && $edit_autosave)
                    {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_end')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } ?>
                    >
                <option value=""><?php echo escape($lang["month"]); ?></option>
                <?php
                for ($d=1;$d<=12;$d++)
                    {
                    $m=str_pad($d,2,"0",STR_PAD_LEFT);
                    ?><option <?php if ($d==$found_end_month) { ?>selected<?php } ?> value="<?php echo $m?>"><?php echo escape($lang["months_list"][$d-1]); ?></option><?php
                    }?>
            </select>
            <?php
            }
        else
            {
            ?>
            <label class="accessibility-hidden" for="<?php echo escape($name) ?>_end-m"><?php echo escape($lang["month"]); ?></label>
            <select name="<?php echo escape($name); ?>_end-m" id="<?php echo escape($name); ?>_end-m" <?php
                if (!$forsearch  && $edit_autosave)
                    {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_end')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } 
                else
                    {?>onChange="UpdateResultCount();"<?php } ?>
                    >
                <option value=""><?php echo escape($lang["month"]); ?></option>
                <?php
                for ($d=1;$d<=12;$d++)
                    {
                    $m=str_pad($d,2,"0",STR_PAD_LEFT);
                    ?><option <?php if ($d==$found_end_month) { ?>selected<?php } ?> value="<?php echo $m?>"><?php echo escape($lang["months_list"][$d-1]); ?></option><?php
                    }?>
            </select>
            <label class="accessibility-hidden" for="<?php echo escape($name) ?>_end-d"><?php echo escape($lang["day"]); ?></label>
            <select name="<?php echo escape($name); ?>_end-d" id="<?php echo escape($name); ?>_end-d"
              <?php
                if ($forsearch && $autoupdate)
                    { ?>onChange="UpdateResultCount();"<?php }
                elseif (!$forsearch  && $edit_autosave)
                    {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_end')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } ?>
                    >
              <option value=""><?php echo escape($lang["day"]); ?></option>
              <?php
              for ($d=1;$d<=31;$d++)
                {
                $m=str_pad($d,2,"0",STR_PAD_LEFT);
                ?><option <?php if ($d==$found_end_day) { ?>selected<?php } ?> value="<?php echo $m?>"><?php echo $m?></option><?php
                }
              ?>
            </select>
            <?php
            }
        if($forsearch)
            {?>
            <label class="accessibility-hidden" for="<?php echo escape($name) ?>_end-y"><?php echo escape($lang["year"]); ?></label>
            <select name="<?php echo escape($name); ?>_end-y" id="<?php echo escape($name); ?>_end-y"
            <?php
            if ($forsearch && $autoupdate) { ?>onChange="UpdateResultCount();"<?php }
                elseif (!$forsearch  && $edit_autosave)
                    {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_end')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } ?>
                    >
              <option value=""><?php echo escape($lang["year"]); ?></option>
              <?php
              $y=date("Y");
              $y += $maxyear_extends_current;
              for ($d=$y;$d>=$minyear;$d--)
                {
                ?><option <?php if ($d==$found_end_year ) { ?>selected<?php } ?>><?php echo $d?></option><?php
                }
              ?>
            </select>
             <?php
                }
            else
                {?>
                <label class="accessibility-hidden" for="<?php echo escape($name) ?>_end-y"><?php echo escape($lang["year"]); ?></label>
                <input size="5" name="<?php echo escape($name) ?>_end-y" id="<?php echo escape($name) ?>_end-y" type="text" value="<?php echo escape($found_end_year) ?>"
                    <?php

                    if ($forsearch && $autoupdate)
                        { ?>onChange="UpdateResultCount();"<?php }
                    if($forsearch && !$forsearchbar)
                        { ?> onKeyPress="if (!(updating)) {setTimeout('UpdateResultCount()',2000);updating=true;}"<?php }
                    elseif (!$forsearch  && $edit_autosave)
                        {?>onChange="if(sufficientDateParts('<?php echo escape($name); ?>_end')){AutoSave('<?php echo $field["ref"]; ?>');}"<?php } ?>>
                <?php
                }

            if($forsearch !== true)
                {
                ?>
        <script>
            // Get value of the date element before the change
            jQuery('[name^=<?php echo escape($name); ?>]').on('focus', function(){
                jQuery.data(this, 'current', jQuery(this).val());
            });
            //Check the value of the date after the change
            jQuery('[name^=<?php echo escape($name); ?>_start]').on('change', function(){
                let day   = jQuery('[name=<?php echo escape($name); ?>_start-d]').val().trim();
                let month = jQuery('[name=<?php echo escape($name); ?>_start-m]').val().trim();
                let year  = jQuery('[name=<?php echo escape($name); ?>_start-y]').val().trim(); 
                if (year != "" && !isNumericValue(year))
                    {
                    styledalert(<?php echo "'" . escape($lang["error"]) . "','" . escape($lang["invalid_date_generic"]) . "'" ?>);
                    jQuery(this).val(jQuery.data(this, 'current'));
                    }
                if(isNumericValue(year) && isNumericValue(day) && isNumericValue(month)){
                    //format date string into yyyy-mm-dd
                    let date_string = year + '-' + month + '-' + day;
                    //get a timestamp from the date string and then convert that back to yyyy-mm-dd
                    let date        = new Date(date_string).toISOString().split('T')[0];
                    //check if the before and after are the same, if a date like 2021-02-30 is selected date would be 2021-03-02
                    if(date_string !== date){
                        styledalert(<?php echo "'" . escape($lang["error"]) . "','" . escape($lang["invalid_date_generic"]) . "'" ?>);
                        jQuery(this).val(jQuery.data(this, 'current'))
                    }
                }
            })
            //Same again but for the end of the date range
            jQuery('[name^=<?php echo escape($name); ?>_end]').on('change', function(){
                let day   = jQuery('[name=<?php echo escape($name); ?>_end-d]').val().trim();
                let month = jQuery('[name=<?php echo escape($name); ?>_end-m]').val().trim();
                let year  = jQuery('[name=<?php echo escape($name); ?>_end-y]').val().trim();
                if (year != "" && !isNumericValue(year))
                    {
                    styledalert(<?php echo "'" . escape($lang["error"]) . "','" . escape($lang["invalid_date_generic"]) . "'" ?>);
                    jQuery(this).val(jQuery.data(this, 'current'));
                    }
                if(isNumericValue(year) && isNumericValue(day) && isNumericValue(month)){
                    //format date string into yyyy-mm-dd
                    let date_string = year + '-' + month + '-' + day;
                    //get a timestamp from the date string and then convert that back to yyyy-mm-dd
                    let date        = new Date(date_string).toISOString().split('T')[0];
                    //check if the before and after are the same, if a date like 2021-02-30 is selected date would be 2021-03-02
                    if(date_string !== date){
                        styledalert(<?php echo "'" . escape($lang["error"]) . "','" . escape($lang["invalid_date_generic"]) . "'" ?>);
                        jQuery(this).val(jQuery.data(this, 'current'))
                    }
                }
            })
        </script>
        <?php } ?>
    <!--  date range search end date-->
    </div>
    <div class="clearerleft"></div>
    <?php if($daterange_edtf_support)
        {?>
        <a href="#" onclick="if(jQuery('#<?php echo escape($name); ?>_edtf').prop('disabled')){jQuery('#<?php echo escape($name); ?>_edtf').prop('disabled',false);jQuery('#<?php echo escape($name); ?>_edtf').show();jQuery('.<?php echo escape($name); ?>_range').hide();}else{jQuery('#<?php echo escape($name); ?>_edtf').prop('disabled',true);jQuery('#<?php echo escape($name); ?>_edtf').hide();jQuery('.<?php echo escape($name); ?>_range').show();}return false;">
            <i aria-hidden="true" class="icon-chevron-right"></i>
            <?php echo "EDTF"; ?>
        </a>
        <?php
        }
    }

/**
 * Display the site or group logo for the active appearance, following device changes live.
 *
 * @param string $alt Alternative text for the logo.
 * @param string $class Optional image class used by the surrounding layout.
 * @return void
 */
function render_header_logo(string $alt, string $class = ''): void
{
    global $linkedheaderimgsrc, $linkedheaderimgsrc_dark, $user_pref_appearance;

    $device = $user_pref_appearance === 'device';
    $src = sanitise_url(get_header_image(false, true, $device ? 'light' : ''));
    $dark_src = $device ? sanitise_url(get_header_image(false, true, 'dark')) : $src;
    if (trim($linkedheaderimgsrc) !== '' && trim($linkedheaderimgsrc_dark) === '') {
        $class = trim($class . ' header-logo-dark-fallback');
    }
    ?>
    <picture>
        <?php if ($dark_src !== $src) { ?>
            <source media="(prefers-color-scheme: dark)" srcset="<?php echo escape($dark_src); ?>">
        <?php } ?>
        <img src="<?php echo escape($src); ?>" class="<?php echo escape($class); ?>" alt="<?php echo escape($alt); ?>">
    </picture>
    <?php
}

/**
 * Render the heading, optional page controls and breadcrumb trail for a page.
 *
 * @param string $title Translated page title
 * @param array $breadcrumbs Links accepted by renderBreadcrumbs()
 * @param callable|null $controls Renders the page's existing search or actions
 * @param string|null $description Optional introductory text
 * @param bool $formatted_description Allow site-text formatting and links in the introduction
 * @param bool $formatted_title Allow permitted markup in plugin-supplied headings
 * @return void
 */
function render_page_header(
    string $title,
    array $breadcrumbs = [],
    ?callable $controls = null,
    ?string $description = null,
    bool $formatted_description = false,
    bool $formatted_title = false
): void {
    ?>
    <div class="page-title">
        <div class="config-banner-content">
            <div class="config-title-row">
                <h1><?php echo $formatted_title
                    ? strip_paragraph_tags(strip_tags_and_attributes($title, ['a'], ['href', 'target']))
                    : escape($title); ?></h1>
                <?php if ($controls !== null) { ?>
                    <div class="admin-page-controls">
                        <?php $controls(); ?>
                    </div>
                <?php } ?>
            </div>
            <?php if ($breadcrumbs !== []) {
                renderBreadcrumbs($breadcrumbs);
            }
            if ($description !== null && $description !== '') { ?>
                <p><?php echo $formatted_description
                    ? strip_paragraph_tags(strip_tags_and_attributes($description, ['a'], ['href', 'target', 'rel']))
                    : escape($description); ?></p>
            <?php } ?>
        </div>
    </div>
    <?php
}

/**
 * Render a management page using the shared page header.
 *
 * @param string $title Translated page title
 * @param array $breadcrumbs Links accepted by renderBreadcrumbs()
 * @param callable|null $controls Renders the page's search or actions
 * @param string|null $description Optional introductory text
 * @param bool $formatted_description Preserve permitted markup and links in the introduction
 * @return void
 */
function render_admin_page_header(
    string $title,
    array $breadcrumbs = [],
    ?callable $controls = null,
    ?string $description = null,
    bool $formatted_description = false
): void {
    render_page_header($title, $breadcrumbs, $controls, $description, $formatted_description);
}

/**
 * Render a User menu destination with a breadcrumb back to the account page.
 *
 * @param string $title Translated page title
 * @param callable|null $controls Renders the page's search or actions
 * @param string|null $description Optional introductory text
 * @param string|null $help Optional Knowledge Base path for the current page
 * @param array $parents Intermediate breadcrumb links between the account page and the current page
 * @param bool $formatted_description Allow site-text formatting and links in the introduction
 * @return void
 */
function render_user_page_header(
    string $title,
    ?callable $controls = null,
    ?string $description = null,
    ?string $help = null,
    array $parents = [],
    bool $formatted_description = false
): void {
    global $baseurl_short, $userfullname, $username;

    render_page_header($title, [
        ['title' => $userfullname ?: $username, 'href' => $baseurl_short . 'pages/user/user_home.php'],
        ...$parents,
        ['title' => $title, 'help' => $help],
    ], $controls, $description, $formatted_description);
}

/**
 * Render an autocomplete filter for a single user, submitting the selected user's reference.
 *
 * @param string $name Reference field name
 * @param int $ref Currently selected user, or zero for all users
 * @param string $label Translated filter label
 * @return void
 */
function render_single_user_filter(string $name, int $ref, string $label): void
{
    global $baseurl_short, $lang;

    $username = $ref > 0 ? (get_user($ref)['username'] ?? '') : '';
    $source = generateURL($baseurl_short . 'pages/ajax/autocomplete_user.php', ['nogroups' => 1, 'getrefs' => 1]);
    ?>
    <label for="<?php echo escape($name . '-search'); ?>"><?php echo escape($label); ?></label>
    <input type="text" id="<?php echo escape($name . '-search'); ?>" autocomplete="off"
        placeholder="<?php echo escape($lang['searchusers']); ?>" value="<?php echo escape($username); ?>">
    <input type="hidden" name="<?php echo escape($name); ?>" id="<?php echo escape($name); ?>"
        value="<?php echo $username === '' ? '' : $ref; ?>">
    <script>
        jQuery(function () {
            const search = document.getElementById(<?php echo encode_js_value($name . '-search'); ?>);
            const ref = search.form.elements[<?php echo encode_js_value($name); ?>];
            const selectUser = <?php echo encode_js_value($lang['select_user_suggestion']); ?>;
            jQuery(search).on('input', function () {
                ref.value = '';
                this.setCustomValidity(this.value ? selectUser : '');
            }).autocomplete({
                source: <?php echo encode_js_value($source); ?>,
                classes: {'ui-autocomplete': 'userselect'},
                select: function (event, ui) {
                    ref.value = ui.item.ref;
                    search.setCustomValidity('');
                }
            });
        });
    </script>
    <?php
}

/**
 * Render a navigation card, or a compact link for the account dropdown.
 *
 * @param string $url Destination URL
 * @param string $icon Icon class
 * @param string $title Translated link text
 * @param string $description Optional translated description
 * @param array $options Optional compact layout, anchor id, item_id, item_class, pill class
 *                       and navigation mode (central, modal or direct).
 * @return void
 */
function render_admin_page_link(
    string $url,
    string $icon,
    string $title,
    string $description = '',
    array $options = []
): void {
    $compact = $options['compact'] ?? false;
    $onclick = match ($options['navigation'] ?? 'central') {
        'direct' => null,
        'modal' => 'return ModalLoad(this, true);',
        default => 'return CentralSpaceLoad(this, true);',
    };
    ?>
    <li
        <?php if ($compact && $description !== '') { ?>title="<?php echo escape($description); ?>"<?php } ?>
        <?php if (isset($options['item_id'])) { ?>id="<?php echo escape($options['item_id']); ?>"<?php } ?>
        <?php if (isset($options['item_class'])) { ?>class="<?php echo escape($options['item_class']); ?>"<?php } ?>>
        <a href="<?php echo escape($url); ?>"
            <?php if (isset($options['id'])) { ?>id="<?php echo escape($options['id']); ?>"<?php } ?>
            <?php if ($onclick !== null) { ?>onclick="<?php echo escape($onclick); ?>"<?php } ?>>
            <?php if ($compact) { ?>
                <i aria-hidden="true" class="<?php echo escape($icon); ?>"></i>
                <?php echo escape($title); ?>
            <?php } else { ?>
                <span class="admin-page-link-icon"><i aria-hidden="true" class="<?php echo escape($icon); ?>"></i></span>
                <span class="admin-page-link-title"><?php echo escape($title); ?></span>
                <?php if ($description !== '') { ?>
                    <span class="admin-page-link-description"><?php echo escape($description); ?></span>
                <?php } ?>
            <?php }
            if (isset($options['pill'])) { ?>
                <span class="<?php echo escape($options['pill']); ?> Pill"></span>
            <?php } ?>
        </a>
    </li>
    <?php
}

/**
 * Display the workflow state and action editors in the administration grid.
 *
 * @return void
 */
function render_workflow_admin_links(): void
{
    global $baseurl_short, $lang;
    ?>
    <ul class="admin-page-link-grid">
        <?php
        render_admin_page_link(
            generateURL($baseurl_short . 'pages/rse_workflow/edit_workflow_states.php'),
            'icon-list-tree',
            $lang['rse_workflow_manage_states']
        );
        render_admin_page_link(
            generateURL($baseurl_short . 'pages/rse_workflow/edit_workflow_actions.php'),
            'icon-workflow',
            $lang['rse_workflow_manage_actions']
        );
        ?>
    </ul>
    <?php
}

/**
* Renders a full breadcrumbs trail.
* 
* @param array  $links     List of link "objects" that create the trail
* @param string $pre_links Pre-rendered links in HTML form
* @param string $class     Extra classes for the main container div
* 
* @return void
*/
function renderBreadcrumbs(array $links, $pre_links = '', $class = '')
{
    global $lang;
    /*
    NOTE: implemented as seen on themes and search. There is a lot of room for improvement UI wise

    TODO: search_title_processing.php is using it intensively and at the moment there are differences in terms of 
    rendered HTML between themes/ search and search_title_processing.php. We should refactor all places were breadcrumbs
    are being created and make sure they all use this function (or any future related functions - like generateBreadcrumb() ).
    */

    if (count($links) === 0) {
        return;
    }

    ?>
    <div class="BreadcrumbsBox <?php echo $class; ?>">
        <div class="SearchBreadcrumbs">
        <?php
        if ($pre_links !== '' && $pre_links !== strip_tags($pre_links)) {
            echo $pre_links . '&nbsp;' . LINK_CHEVRON_RIGHT;
        }

        for ($i = 0; $i < count($links); $i++) {
            $anchor = isset($links[$i]['href']);
            $anchor_attrs = (isset($links[$i]["attrs"]) && is_array($links[$i]["attrs"]) && !empty($links[$i]["attrs"]) ? $links[$i]["attrs"] : array());
            $anchor_attrs = join(" ", $anchor_attrs);

            // search_title_processing.php is building spans with different class names. We need to allow HTML in link titles.
            $title = get_inner_html_from_tag(strip_tags_and_attributes($links[$i]['title']), "p");

            if ($i >= 1) {
                echo LINK_CHEVRON_RIGHT;
            }
                
            if ($anchor) {
                ?><a href="<?php echo escape($links[$i]['href']); ?>"
                    <?php if (isset($links[$i]["menu"]) && $links[$i]["menu"]) { ?>
                        onclick="ModalClose(); return ModalLoad(this, true, true, 'right');"
                    <?php } else { ?>
                        onclick="return CentralSpaceLoad(this, true);"
                    <?php }
                    echo escape($anchor_attrs); ?>><?php
            }
            
            ?><span><?php echo escape($title); ?></span><?php
            
            if ($anchor) {
                ?></a><?php
            }

            if (isset($links[$i]['help'])) {
                render_help_link($links[$i]['help']);
            }

            if (isset($links[$i]['context_menu'])) {
                ?>
                <div>
                    <?php
                    render_top_right_menu_btn($links[$i]['context_menu']);
                    render_featured_collection_context_menu("BreadCrumb{$i}", $links[$i]['context_menu']);
                    ?>
                </div>
                <?php
            }
        }
        ?>
        </div>
    </div>
    <?php
}


/**
* Render a blank tile used for call to actions (e.g: on featured collections, a tile for creating new collections)
* 
* @param string $url URL
* @param array  $ctx Rendering options determined by the outside context
* 
* @return void
*/
function render_new_featured_collection_cta(string $url, array $ctx)
    {
    if('' === $url)
        {
        return;
        }

    $centralspaceload = (isset($ctx["centralspaceload"]) && $ctx["centralspaceload"]);
    $tile_icon_class = (isset($ctx["html_h2_span_class"]) && trim($ctx["html_h2_span_class"]) != "" ? trim($ctx["html_h2_span_class"]) : "icon-plus");
    $html_classes = ["FeaturedSimpleTile", "HomePanel"];
    if (isset($ctx["html_container_class"]) && is_string($ctx["html_container_class"])) {
        $html_classes[] = $ctx["html_container_class"];
    }
    $hidden = !empty($ctx["hidden"]);

    $onclick_fn = ($centralspaceload ? "CentralSpaceLoad(this, true);" : "ModalLoad(this, true, true);");
    ?>
    <a
        class="<?php echo escape(implode(" ", $html_classes)); ?>"
        href="<?php echo escape($url); ?>"
        onclick="return <?php echo $onclick_fn; ?>"
        <?php echo $hidden ? "hidden" : ""; ?>
    >
        <div id="FeaturedSimpleTile" class="HomePanel featured-tile">
            <div class="tile-special-content">
                <div class="tile-special-icon">
                    <i class="<?php echo escape($tile_icon_class); ?>"></i>
                </div>
            </div>
            <div class="tile-desc">
                <h2><?php echo escape($ctx["h2_text"] ?? ""); ?></h2>
            </div>
        </div>
    </a>
    <?php
    }

/**
* Renders social media links in order to share a particular link
* 
* @param string $url The URL to be shared on social media networks
* 
* @return void
*/
function renderSocialMediaShareLinksForUrl($url)
{
    global $social_media_links;

    if (in_array("facebook", $social_media_links)) { ?>
        <!-- Facebook -->
        <a target="_blank" href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode($url); ?>"><i class="icon-facebook lucide-lg" aria-hidden="true"></i></a>
        <?php
    }

    if (in_array("twitter", $social_media_links)) { ?>
        <!-- Twitter -->
        <a target="_blank" href="https://twitter.com/intent/tweet?url=<?php echo urlencode($url); ?>"><span class="x-twitter-icon">𝕏</span></a>
        <?php
    }

    if (in_array("linkedin", $social_media_links)) { ?>
        <!-- LinkedIn -->
        <a target="_blank" href="https://www.linkedin.com/shareArticle?mini=true&url=<?php echo urlencode($url); ?>"><i class="icon-linkedin lucide-lg" aria-hidden="true"></i></a>
        <?php
    }
}
    
/**
* Renders a lock button for a field - used to 'lock' metadata in upload_review_mode
* 
* @param string $name  The field identifier e.g. 'resource_type', '18'
* @param array $locked_fields - Array of locked field identifiers
* 
* @return void
*/
function renderLockButton($name, $locked_fields=array())
    {
    global $lang;
    ?>
    <button type="submit" class="lock_icon" id="lock_icon_<?php echo escape($name) ; ?>" onClick="toggleFieldLock('<?php echo escape($name) ; ?>');return false;" title="<?php echo escape($lang['lock-tooltip']); ?>">
        <i aria-hidden="true" class="icon-<?php if (in_array($name, $locked_fields)) {echo "lock";} else {echo "lock-open";} ?>"></i>
    </button>
    <?php    
    }

/**
* Renders an image, with width and height specified for centering in div
* 
* @param array  $resource  An array of resource data from search results
* @param string $img_url   URL to image file
* @param string $display   size to use - from search results
* @param string|null $blurhash Hash from the selected preview, if supplied.
* 
* @return void
*/
function render_resource_image($resource, $img_url, $display = "thumbs", $blurhash = null)
    {
    global $view_title_field;
    
    list($width, $height, $margin) = calculate_image_display($resource, $img_url, $display);

    // Produce a 'softer' colour for the loading preview (extracted colours tend to have a very high saturation)
    if (  (isset($resource["image_red"]) && isset($resource["image_green"]) && isset($resource["image_blue"]))
       && (is_int_loose($resource["image_red"]) && is_int_loose($resource["image_green"]) && is_int_loose($resource["image_blue"]))  )
        {
        $preview_red=100+($resource["image_red"]/1000)*156;
        $preview_green=100+($resource["image_green"]/1000)*156;
        $preview_blue=100+($resource["image_blue"]/1000)*156;
        }
    else
        {
        $preview_red=$preview_green=$preview_blue=255;
        }
    $blurhash ??= !isset($resource['thm_url']) && !check_use_watermark() ? ($resource['blurhash'] ?? '') : '';
    ?>
    <div class="ImageColourWrapper"
    style="background-color: rgb(<?php echo $preview_red ?>,<?php echo $preview_green ?>,<?php echo $preview_blue ?>);
    width:<?php echo $width; ?>px;height:<?php echo $height; ?>px;
    <?php 
    $blurbleedstopper = hook("stopblurbleed"); 
    if ($blurbleedstopper) { echo $blurbleedstopper; }
    ?>">
    <?php echo render_preview_image($img_url, [
        'border' => 0, 'width' => $width, 'height' => $height,
        'alt' => i18n_get_translated(strip_tags(strip_tags_and_attributes($resource['field' . $view_title_field] ?? ''))),
    ], $blurhash); ?></div>
    <?php
    }

/**
 * Render a preview whose request starts when it becomes visible, with a no-JavaScript fallback.
 * The preview loader assigns its source on intersection and reveals it after a successful load.
 *
 * @param string $url Preview URL, after the caller's existing resource access checks.
 * @param array $attributes Presentation attributes and optional data-preview-fallback URL (empty for no retry).
 * @param string $blurhash Eligible BlurHash for this preview.
 * @return string Image HTML, including a noscript fallback. Attribute values are escaped.
 */
function render_preview_image(string $url, array $attributes, string $blurhash = ''): string
{
    $html_attributes = '';
    $attributes += ['alt' => ''];
    foreach (['alt', 'title', 'class', 'width', 'height', 'border'] as $name) {
        if (isset($attributes[$name])) {
            $html_attributes .= ' ' . $name . '="' . escape((string) $attributes[$name]) . '"';
        }
    }
    $url = escape($url);
    $placeholder = render_preview_placeholder_attribute(
        $blurhash,
        (int) ($attributes['width'] ?? 0),
        (int) ($attributes['height'] ?? 0)
    );
    return '<img' . $html_attributes . $placeholder
        . (isset($attributes['data-preview-fallback'])
            ? ' data-preview-fallback="' . escape($attributes['data-preview-fallback']) . '"' : '')
        . ' decoding="async" style="display:none;opacity:0" data-preview-src="' . $url . '">'
        . '<noscript><img' . $html_attributes . ' decoding="async" src="' . $url . '"></noscript>';
}

/**
 * Render a resource-backed tile image with a BlurHash loading placeholder.
 *
 * @param string $url Permitted resource preview URL.
 * @param string $alt Alternative text.
 * @param string $blurhash BlurHash of the resource thumbnail, if available.
 * @return string Tile preview HTML.
 */
function render_tile_preview_image(string $url, string $alt, string $blurhash = ''): string
{
    return '<span class="thmbs-tile-img tile-preview">'
        . render_preview_image($url, ['alt' => $alt], $blurhash)
        . '</span>';
}

/**
 * Render a placeholder for an image whose URL was built directly with get_resource_path().
 *
 * @param array $resource Resource data for the primary image.
 * @param string $size Requested preview size.
 * @param bool $watermarked Whether the displayed image uses a watermark.
 * @return string Optional placeholder attribute, after checking access to this size.
 */
function render_resource_placeholder_attribute(array $resource, string $size, bool $watermarked = false): string
{
    if (
        empty($resource['blurhash']) || $watermarked || check_use_watermark()
        || !resource_download_allowed($resource['ref'], $size, $resource['resource_type'])
    ) {
        return '';
    }
    return render_preview_placeholder_attribute(
        $resource['blurhash'],
        (int) ($resource['thumb_width'] ?? 0),
        (int) ($resource['thumb_height'] ?? 0)
    );
}

/**
 * Render the optional loading placeholder attribute for an authorised preview image.
 *
 * @param string $blurhash Hash for the displayed preview.
 * @param int $width Intrinsic display width, when known.
 * @param int $height Intrinsic display height, when known.
 * @return string Escaped HTML attribute including its leading space, or an empty string.
 */
function render_preview_placeholder_attribute(string $blurhash, int $width = 0, int $height = 0): string
{
    $placeholder = get_blurhash_placeholder($blurhash);
    if ($placeholder === '') {
        return '';
    }
    // Supply the real intrinsic size so object-fit, max-height and responsive layouts apply while loading.
    if ($width > 0 && $height > 0) {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '">'
            . '<image width="100%" height="100%" preserveAspectRatio="none" href="' . $placeholder . '"/></svg>';
        $placeholder = 'data:image/svg+xml,' . rawurlencode($svg);
    }
    return ' data-preview-placeholder="' . escape($placeholder) . '"';
}

/**
 * Render a BlurHash as an inline PNG, cached by hash in temporary storage.
 * The cached image is independent of resource paths and requires no browser request.
 *
 * @param string $hash BlurHash to decode (any supported component count).
 * @return string PNG data URI, or an empty string for a missing or invalid hash.
 */
function get_blurhash_placeholder(string $hash): string
{
    static $cache = [];
    if ($hash === '' || strlen($hash) > 166) {
        return '';
    }
    if (isset($cache[$hash])) {
        return $cache[$hash];
    }
    $cache_file = null;
    $png = false;
    $previous_error_exception = $GLOBALS['use_error_exception'] ?? false;
    $GLOBALS['use_error_exception'] = true;
    try {
        $cache_dir = get_temp_dir(false, 'blurhash-placeholders');
        $cache_file = $cache_dir . '/' . hash('sha256', '20x20-v1:' . $hash) . '.png';
        if (is_readable($cache_file)) {
            $png = file_get_contents($cache_file);
        }
    } catch (Throwable $e) {
        debug('Unable to read BlurHash placeholder cache: ' . $e->getMessage());
    } finally {
        $GLOBALS['use_error_exception'] = $previous_error_exception;
    }
    if ($png === false || !str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
        try {
            $pixels = \kornrunner\Blurhash\Blurhash::decode($hash, 20, 20);
        } catch (InvalidArgumentException $e) {
            return $cache[$hash] = '';
        }
        $image = imagecreatetruecolor(20, 20);
        foreach ($pixels as $y => $row) {
            foreach ($row as $x => $rgb) {
                imagesetpixel($image, $x, $y, ($rgb[0] << 16) | ($rgb[1] << 8) | $rgb[2]);
            }
        }
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        if (!is_string($png) || $png === '') {
            return $cache[$hash] = '';
        }
        // Atomic replacement prevents another request reading a partly written PNG.
        $temporary = false;
        $GLOBALS['use_error_exception'] = true;
        try {
            if ($cache_file !== null) {
                $temporary = tempnam(dirname($cache_file), 'blurhash-');
                if ($temporary === false || file_put_contents($temporary, $png) !== strlen($png)) {
                    throw new RuntimeException('Unable to write the complete placeholder PNG.');
                }
                if (!rename($temporary, $cache_file)) {
                    throw new RuntimeException('Unable to publish the placeholder cache file.');
                }
            }
        } catch (Throwable $e) {
            debug('Unable to write BlurHash placeholder cache: ' . $e->getMessage());
        } finally {
            if ($temporary !== false && file_exists($temporary)) {
                try_unlink($temporary);
            }
            $GLOBALS['use_error_exception'] = $previous_error_exception;
        }
    }
    return $cache[$hash] = 'data:image/png;base64,' . base64_encode($png);
}


/**
 * Calculations width, height and margin-top property for resource image to display in ResourcePanel
 * 
 * @param array{'thumb_width': positive-int, 'thumb_height': positive-int} $imagedata
 * @param string $img_url
 * @param string $display
 * 
 * @return  array Returns a tuple of width, height and margin
 */
function calculate_image_display(array $imagedata, string $img_url, string $display="thumbs"): array
    {
    if(
        '' != $imagedata['thumb_width']
        && '' != $imagedata['thumb_height']
        && $imagedata['thumb_width'] > 0
        && $imagedata['thumb_height'] > 0
    )
        {
        $ratio = $imagedata["thumb_width"] / $imagedata["thumb_height"];   
        }
    else
        {
        $size = $img_url != "" ? getimagesize($img_url) : [];
        $ratio = isset($size[0]) ? $size[0] / $size[1] : 1;
        }
    
    switch($display)
        {
        case "xlthumbs":
            $defaultwidth = 320;
            $defaultheight = 320;
            break;

        case "thumbs":
            $defaultwidth = 202;
            $defaultheight = 202;
            break;

        case "list":
            $defaultwidth = 40;
            $defaultheight = 40;
            break;

        case "col":
            $defaultwidth = $imagedata['thumb_width'];
            $defaultheight = $imagedata['thumb_height'];
            break;

        default:
            $defaultwidth = 75;
            $defaultheight = 75;
            break;
        }

    if ($ratio > 1)
        {
        $width = $defaultwidth;
        $height = round($defaultwidth / $ratio);
        $margin = floor(($defaultheight - $height ) / 2);
        }
    elseif ($ratio < 1)
        {
        # portrait image dimensions
        $height = $defaultheight;
        $width = round($defaultheight * $ratio);
        $margin = floor(($defaultheight - $height ) / 2);
        }
    else
        {
        # square image or no image dimensions
        $height = $defaultheight;
        $width = $defaultwidth;
        $margin = "auto";
        }

    return array($width, $height, $margin);
    }

/**
 * Render the share options (used on collection_share.php and resource_share.php)
 *
 * @param  array $shareopts     Array of share options. If not set will use the old getval() methods
 *                  "password" bool             Has a password been set for this share? (password will not actually be displayed)
 *                  "editaccesslevel" int       Current access level of share
 *                  "editexpiration" string     Current expiration date
 *                  "id_prefix" string          Optional prefix when multiple share forms appear on one page
 *                  "editgroup" int             ID of existing share group
 * @return void
 */
function render_share_options($shareopts=array())
    {
    global $lang, $usergroup,$minaccess,$allowed_external_share_groups,$resource_share_expire_never;
    global $resource_share_expire_days,$resource_share_expire_days_default;

    $id_prefix = $shareopts['id_prefix'] ?? '';
    $password = $shareopts['password'] ?? getval('password', '');
    $editaccesslevel = $shareopts['editaccesslevel'] ?? getval('editaccesslevel', '');
    $editexpiration = $shareopts['editexpiration'] ?? getval('editexpiration', null);
    $editgroup = $shareopts['editgroup'] ?? getval('editgroup', '');

    if (
        ($editexpiration ?? '') === '' && $resource_share_expire_days_default > 0
        || $editexpiration != "" && date('Y-m-d', strtotime($editexpiration)) < date('Y-m-d',time())
        ) {
        $editexpiration = date('Y-m-d',time() + (60*60*24*$resource_share_expire_days_default));
    }

    if(!hook('replaceemailaccessselector'))
        {?>
        <div class="Question" id="<?php echo escape($id_prefix); ?>question_access">
            <label for="<?php echo escape($id_prefix); ?>access"><?php echo escape($lang["access"]) ?></label>
            <select class="stdwidth" name="access" id="<?php echo escape($id_prefix); ?>access">
            <?php
            # List available access levels. The highest level must be the minimum user access level.
            for ($n=$minaccess;$n<=1;$n++) 
                { 
                $selected = $editaccesslevel == $n;
                ?>
                <option value="<?php echo $n?>" <?php if ($selected) {echo "selected";} ?>><?php echo escape($lang["access" . $n])?></option>
                <?php 
                } 
                ?>
            </select>
            <div class="clearerleft"> </div>
        </div><?php
        } #hook replaceemailaccessselector
    
    if(!hook('replaceemailexpiryselector'))
        {
        ?>
        <div class="Question">
            <label for="<?php echo escape($id_prefix); ?>share-expiry"><?php echo escape($lang["expires"]) ?></label>
            <select id="<?php echo escape($id_prefix); ?>share-expiry" name="expires" class="stdwidth">
            <?php
            if($resource_share_expire_never) 
                { ?>
                <option value=""><?php echo escape($lang["never"])?></option><?php 
                } 
            for ($n=1;$n<=$resource_share_expire_days;$n++)
                {
                $date       = time() + (60*60*24*$n);
                $ymd_date   = date('Y-m-d', $date);
                $selected   = (substr($editexpiration  ?? "",0,10) == $ymd_date);
                $date_text  = nicedate($ymd_date,false,true);
                $option_class = '';
                $day_date = date('D', $date);
                if (($day_date == "Sun") || ($day_date == "Sat"))
                    {
                    $option_class = 'optionWeekend';
                    }
                ?>
                <option class="<?php echo $option_class ?>" value="<?php echo $ymd_date ?>" <?php if ($selected) {echo "selected";} ?>><?php echo $date_text ?></option>
                <?php
                } ?>
            </select>
            <div class="clearerleft"> </div>
        </div>
        <?php 
        }
    if (checkperm("x")) 
        {
        # Allow the selection of a user group to inherit permissions from 
        # for this share (the default is to use the current user's user group).
        ?>
        <div class="Question">
            <label for="<?php echo escape($id_prefix); ?>groupselect"><?php echo escape($lang["share_using_permissions_from_user_group"]); ?></label>
            <select id="<?php echo escape($id_prefix); ?>groupselect" name="usergroup" class="stdwidth">
            <?php $grouplist = get_usergroups(true);
            foreach ($grouplist as $group)
                {
                if(!empty($allowed_external_share_groups) && !in_array($group['ref'], $allowed_external_share_groups))
                    {
                    continue;
                    }

                $selected = $editgroup == $group["ref"] || ($editgroup == "" && $usergroup == $group["ref"]);
                ?>
                <option value="<?php echo $group["ref"]; ?>" <?php if ($selected) {echo "selected";} ?>><?php echo escape($group["name"]); ?></option>
                <?php
                }
                ?>
            </select>
            <div class="clearerleft"> </div>
        </div>
<?php 
        }
    elseif(!checkperm("x") && !empty($allowed_external_share_groups) && in_array($usergroup, $allowed_external_share_groups))
        {
        ?>
        <input type="hidden" name="usergroup" value="<?php echo $usergroup; ?>">
        <?php
        }
        render_share_password_question(!$password, $id_prefix);
        hook("additionalresourceshare");
        ?>
    <?php        
    }
    
/**
* Renders a metadata field selector
* 
* @param string     $label      label for the field
* @param string     $name       name of form select
* @param array      $ftypes     Array of integer field type ids to include. See definitions.php. Will return all types if incorrect value or empty array supplied.
* @param string     $class      array CSS class to apply
* @param boolean    $hidden     optionally hide the question usng CSS display:none
* @param array      $current    Current selected value
* 
* @return void
*/
function render_field_selector_question($label, $name, $ftypes, $class = "stdwidth", $hidden = false, $current = 0)
    {
    global $lang;
    $fieldtypefilter = "";
    $parameters = array();

    // Check only valid field types supplied. An empty array is valid i.e. return all types.
    $ftypes = array_filter($ftypes, function($t) {global $field_types; return is_int($t) && in_array($t, array_keys($field_types));});
        
    if(count($ftypes)>0)
        {
        $fieldtypefilter = " WHERE type IN (" . ps_param_insert(count($ftypes)) . ")";
        $parameters = ps_param_fill($ftypes, "i");
        }

    $fields = ps_query("SELECT " . columns_in("resource_type_field") . " from resource_type_field " .  (($fieldtypefilter=="")?"":$fieldtypefilter) . " ORDER BY title, name", $parameters, "schema");

    echo "<div class='Question' id='" . escape($name) . "'" . ($hidden ? " style='display:none;border-top:none;'" : "") . ">";
    echo "<label for='" . escape($name) . "' >" . escape($label) . "</label>";
    echo "<select name='" . escape($name) . "' id='" . escape($name) . "' class='" . $class . "'>";
    echo "<option value='' selected >" . escape($lang["select"]) . "</option>";
    foreach($fields as $field)
        {
        $selected = ($field["ref"] == $current ? "selected" : "");
        echo "<option value='{$field['ref']}' {$selected}>" . lang_or_i18n_get_translated($field['title'],'fieldtitle-') . "</option>";
        }
    echo "</select>";
    echo "<div class='clearerleft'></div>";
    echo "</div>";
    }


/**
* Render a filter bar button
* 
* @param string $text Button text
* @param string $attr Button attributes
* @param string $icon HTML for icon element (e.g "<i aria-hidden="true" class="icon-upload"></i>")
* 
* @return void
*/
function render_filter_bar_button($text, $attr, $icon)
    {
    ?>
    <div class="InpageNavLeftBlock">
        <button type="button" <?php echo $attr; ?>><?php echo $icon . escape($text); ?></button>
    </div>
    <?php
    }


/**
* Render "Upload here" button.
*
* This applies to search results that are either a special search "!collection" and/or consist of purely the following:
* - Nodes
* - Resource type
* - Workflow (archive) state
* 
* For free text searches this SHOULD NOT work!
* 
* @param array{search: string, restypes: string, archive: string, advsearch?: 'true'|''} $search_params
* @param boolean $return_params_only Exception to the rule! Rather than render, return the upload here params
* 
* @return void|array
*/
function render_upload_here_button(array $search_params, $return_params_only = false)
    {
    if(!(checkperm('c') || checkperm('d')))
        {
        return;
        }

    if(!isset($search_params['search']) || !isset($search_params['restypes']) || !isset($search_params['archive']))
        {
        return;
        }

    if(
        isset($search_params['search'])
        && (
            mb_substr($search_params['search'], 0, 11) != '!collection'
            && empty(resolve_nodes_from_string($search_params['search']))
        )
    )
        {
        return;
        }

    $upload_here_params = array();

    $upload_endpoint = 'pages/upload_batch.php';
    if(!$GLOBALS['upload_then_edit'])
        {
        $upload_endpoint = 'pages/edit.php';
        $upload_here_params['ref'] = 0 - $GLOBALS['userref'];
        $upload_here_params['uploader'] = $GLOBALS['top_nav_upload_type'];
        }

    $upload_here_params['upload_here'] = true;
    $upload_here_params['search'] = $search_params['search'];

    // Special search !collection
    if (mb_substr($search_params['search'], 0, 11) == '!collection') {
        $collection = explode(' ', $search_params['search']);
        $collection = str_replace('!collection', '', $collection[0]);
        $collection = explode(',', $collection);
        $collection = (int) $collection[0];

        //Check the user is able to upload to this collection before continuing
        if(!collection_writeable($collection)) {return;}

        $smart_collection = get_saved_searches($collection)[0] ?? [];
        if ($smart_collection !== []) {
            $search_params = array_merge(
                $search_params,
                array_intersect_key($smart_collection, array_flip(['search', 'restypes', 'archive']))
            );
            $upload_here_params['search'] = $search_params['search'];
        } else {
            $upload_here_params['collection_add'] = $collection;
            $col_data = get_collection($collection);
            $upload_here_params['entercolname'] = $col_data['name'];
        }
    }

    if (isset($search_params['advsearch']) && $search_params['advsearch'] == 'true')
        {
        $upload_here_params['advsearch'] = 'true';
        }

    // If resource types is a list then always select the first resource type the user has access to
    $resource_types = explode(',', $search_params['restypes']);
    foreach($resource_types as $resource_type)
        {
        if(!checkperm("XU{$resource_type}"))
            {
            $upload_here_params['resource_type'] = $resource_type;
            break;
            }
        }

    // Archive can be a list (e.g from advanced search) so always select the first archive state user access to, 
    // favouring the Active one
    $search_archive = explode(',', $search_params['archive']);
    $use_default = false;

    if (count($search_archive) == 1 && $search_archive[0] == "")
        {
        $search_archive = array();
        $use_default = true;
        }

    // Check access to Active state
    if(in_array(0, $search_archive) && checkperm("e0"))
        {
        $upload_here_params['status'] = 0;
        $search_archive = array();
        }
    // Check remaining states
    foreach($search_archive as $archive)
        {
        if($archive == '' || !is_numeric($archive))
            {
            continue;
            }

        if(checkperm("e{$archive}"))
            {
            $upload_here_params['status'] = $archive;
            $search_archive = array();
            break;
            }
        }

    if (count($search_archive) != 0 || $use_default)
        {
        // None of the supplied archive states were accessible with e permission so use default.
        $upload_here_params['status'] = get_default_archive_state();
        }

    // Option to return out just the upload params
    if ($return_params_only)
        {
        return $upload_here_params;
        }
        
    $upload_here_url = generateURL("{$GLOBALS['baseurl']}/{$upload_endpoint}", $upload_here_params);
    $attributes = "onclick=\"CentralSpaceLoad('{$upload_here_url}');\"";

    render_filter_bar_button($GLOBALS['lang']['upload_here'], $attributes, UPLOAD_ICON);
    }

/**
* Renders the trash bin. This is used to delete dash tiles and remove resources from collections
* 
* @param string $type   type of trash_bin
* 
* @return string|void
*/ 

function render_trash($type, $deletetext,$forjs=false)
    {
    $trash_html = '<div id="' . $type . '_bin" class="trash_bin ui-droppable ui-droppable-active ui-state-hover"><span class="trash_bin_text"><i class="icon-trash-2" aria-hidden="true"></i></span></div>
    <div id="trash_bin_delete_dialog" style="display:none;"></div>
    <div id="delete_permanent_dialog" style="display:none;text-align:left;">'  . $deletetext . '</div>
';
    if($forjs)
        {
        return str_replace(array("\r","\n"),"",$trash_html);
        }
    else
        {
        echo $trash_html;
        }
    }

/**
* Generates a help icon that opens the relevant Knowledge Base article in a modal
* 
* @param string  $page              Knowledge Base article to display, leave blank to show the Knowledge Base homepage
* @param boolean $return_string     Set to true to return the html as a single line string, False will cause the function to echo the html
* 
* @return mixed  if $return_string=true return is string, else void
*/
function render_help_link($page='',$return_string=false)
    {
    global $lang,$help_modal,$baseurl;

    // Build html for link into a string
    $help_link_html  =      '<a ';
    $help_link_html .=          'href="' . $baseurl . '/pages/help.php?page=' . escape($page) . '" ';
    $help_link_html .=          'title="' . escape($lang["help-tooltip"]) . '" ';
    $help_link_html .=          'class="HelpLink" ';
    if ($help_modal) 
        { $help_link_html .=    'onClick="return ModalLoad(this, true);" ';}
    else
        { $help_link_html .=    'target="_blank" ';}
    $help_link_html .=      '>';
    $help_link_html .=      '<i aria-hidden="true" class="icon-circle-question-mark"></i>';
    $help_link_html .=      '</a>';

    if ($return_string===false) {echo $help_link_html;}
    else {return $help_link_html;}
    }


/**
* Render generic Question div (including clearleft)
* 
* @var  string    $id              Div ID if required. Set to empty string if not needed.
* @var  callable  $render_content  Content renderer
* 
* @return void
*/
function render_question_div($id, callable $render_content)
    {
    $id = (trim($id) !== "" ? 'id="' . escape(trim($id)) . '"' : "");
    ?>
    <div <?php echo $id; ?> class="Question">
        <?php $render_content(); ?>
        <div class="clearerleft"></div>
    </div>
    <?php
    }


/**
* Render custom fields (NOT metadata fields)
* 
* @param  array  $cfs  Custom fields information (as returned by process_custom_fields_submission function)
* 
* @return true
*/
function render_custom_fields(array $cfs)
    {
    return array_walk($cfs, function($field, $i)
        {
        render_question_div("Question_{$field["html_properties"]["id"]}", function() use ($field)
            {
            $field_id    = $field["html_properties"]["id"];
            $field_name  = $field["html_properties"]["name"];
            $field_value = $field["value"];

            $show_help_text = isset($field['help_text']) && trim($field['help_text'] !== '');

            global $FIXED_LIST_FIELD_TYPES;
            $selected_options_hashes = array_map(function($opt) use ($field_id)
                {
                return md5("{$field_id}_{$opt}");
                }, (in_array($field["type"], $FIXED_LIST_FIELD_TYPES) ? $field["selected_options"] : array()));

            $required_html = ($field["required"] ? "<sup>*</sup>" : "");
            ?>
            <label for="<?php echo escape($field_id); ?>"><?php echo escape(i18n_get_translated($field["title"])) . $required_html; ?></label>
            <?php
            switch($field["type"])
                {
                case FIELD_TYPE_TEXT_BOX_MULTI_LINE:
                    ?>
                    <textarea id="<?php echo escape($field_id); ?>"
                              class="stdwidth MultiLine"
                              name="<?php echo escape($field_name); ?>"
                              rows=6
                              cols=50><?php echo escape($field_value); ?></textarea>
                    <?php
                    break;

                case FIELD_TYPE_DROP_DOWN_LIST:
                    ?>
                    <select id="<?php echo escape($field_id); ?>" class="stdwidth" name="<?php echo escape($field_name); ?>">
                    <?php
                    foreach($field["options"] as $f_option)
                        {
                        $computed_value = md5("{$field_id}_{$f_option}");
                        $label = escape(i18n_get_translated($f_option));
                        $extra_attributes = (in_array($computed_value, $selected_options_hashes) ? " selected" : "");

                        echo render_dropdown_option($computed_value, $label, array(), $extra_attributes);
                        }
                    ?>
                    </select>
                    <?php
                    break;

                case FIELD_TYPE_CHECK_BOX_LIST:
                    ?>
                    <div>
                    <?php
                    foreach($field["options"] as $f_option)
                        {
                        $computed_value = md5("{$field_id}_{$f_option}");
                        $label = escape(i18n_get_translated($f_option));
                        $checked = (in_array($computed_value, $selected_options_hashes) ? " checked" : "");
                        ?>
                        <div class="Inline">
                            <input type="checkbox" name="<?php echo escape($field_name); ?>" value="<?php echo $computed_value; ?>"<?php echo $checked; ?>>&nbsp;<?php echo $label; ?>
                        </div>
                        <?php
                        }
                        ?>
                        <div class="clearerleft"></div>
                    </div>
                    <?php
                    break;

                case FIELD_TYPE_TEXT_BOX_SINGLE_LINE:
                default:
                    // Allow plugins to render (their own) custom field types
                    if (hook('render_custom_fields_default_case_override', '', [$field]) !== false) {
                        break;
                    }
                    ?>
                    <input type=text
                           id="<?php echo escape($field_id); ?>"
                           class="stdwidth"
                           name="<?php echo escape($field_name); ?>"
                           value="<?php echo escape($field_value); ?>"
                    >
                    <?php
                    break;
                }

            if ($show_help_text) {
                ?>
                <div id="help_<?php echo escape($field_id); ?>" class="FormHelp" style="clear: left;">
                    <div class="FormHelpInner"><?php echo escape($field['help_text']); ?></div>
                </div>
                <?php
            }

            if(isset($field["error"]) && trim($field["error"]) != "")
                {
                ?>
                <div class="FormError"><?php echo escape($field["error"]); ?></div>
                <?php
                }
            });
        });
    }


/**
* Generates HTML for the "X Selected" in the search results found part pointing to the special collection COLLECTION_TYPE_SELECTION
* 
* @param integer $i Counter to display
* 
* @return string  Returns HTML
*/
function render_selected_resources_counter($i)
    {
    global $baseurl, $lang, $USER_SELECTION_COLLECTION;

    $url = generateURL("{$baseurl}", array("c" => $USER_SELECTION_COLLECTION));

    $x_selected = '<span class="Selected">' . number_format($i) . "</span> {$lang["selected"]}";
    return "<a href=\"{$url}\" class=\"SelectionCollectionLink\" onclick=\"return CentralSpaceLoad(this, true);\">{$x_selected}</a>";
    }


/**
* Renders the "Edit selected" button. This is using the special 'COLLECTION_TYPE_SELECTION' collection
* 
* @return void
*/
function render_edit_selected_btn()
    {
    global $baseurl_short, $lang, $USER_SELECTION_COLLECTION, $restypes, $archive;

    $search = "!collection{$USER_SELECTION_COLLECTION}";
    if (!selection_allows_edit((int) $USER_SELECTION_COLLECTION, (string) $restypes, (string) $archive)) {
        return;
    }

    $batch_edit_url = generateURL(
        "{$baseurl_short}pages/edit.php",
        array(
            "search"            =>  $search,
            "collection"        =>  $USER_SELECTION_COLLECTION,
            "restypes"          =>  $restypes,
            "order_by"          =>  "resourceid",
            "archive"           =>  $archive,
            "sort"              =>  "desc",
            "daylimit"          =>  "",
            "editsearchresults" => "true",
            "modal"             => "true",
        ));

    $attributes  = " id=\"EditSelectedResourcesBtn\"";
    $attributes .= " onclick=\"ModalLoad('{$batch_edit_url}', true);\"";

    render_filter_bar_button($lang["edit_selected"], $attributes, ICON_EDIT);
    }


/**
* Renders the "Clear selected" button. This is using the special 'COLLECTION_TYPE_SELECTION' collection
* 
* @return void
*/
function render_clear_selected_btn()
    {
    global $lang, $USER_SELECTION_COLLECTION, $CSRF_token_identifier, $usersession;

    $attributes  = " id=\"ClearSelectedResourcesBtn\" class=\"ClearSelectedButton\"";
    $attributes .= " onclick=\"ClearSelectionCollection(this);\"";
    $attributes .= " data-csrf-token-identifier=\"{$CSRF_token_identifier}\"";
    $attributes .= " data-csrf-token=\"" . generateCSRFToken($usersession, "clear_selected_btn_{$USER_SELECTION_COLLECTION}") . "\"";

    render_filter_bar_button($lang["clear_selected"], $attributes, ICON_REMOVE);
    }


/**
* Render the actions specific to when a user selected resources (using the special "COLLECTION_TYPE_SELECTION" collection)
*
* @param int|null $selection_count Known membership count, or null on standalone AJAX requests.
* @return void
*/
function render_selected_collection_actions(?int $selection_count = null)
    {
    global $USER_SELECTION_COLLECTION, $usercollection, $usersession, $lang, $CSRF_token_identifier, $search,
           $render_actions_extra_options, $render_actions_filter, $resources_count, $result;

    $collection_data = get_collection($USER_SELECTION_COLLECTION);
    if (!$collection_data) {
        return;
    }

    $orig_resources_count = $resources_count;
    $orig_search = $search;
    $search = "!collection{$USER_SELECTION_COLLECTION}";

    $orig_result = $result;
    $result = [];
    $resources_count = $selection_count ?? (int) get_collection_resources($USER_SELECTION_COLLECTION, count_only: true);
    $collection_data['c'] = $resources_count;

    $valid_selection_collection_actions = array(
        "relate_all",
        "save_search_items_to_collection",
        "remove_selected_from_collection",
        "search_items_disk_usage",
        "csv_export_results_metadata",
        "share_collection",
        "download_collection",
        "license_batch",
        'delete_all_in_collection',
        'link_consent_batch',
        'unlink_consent_batch'
    );

    if (
        $resources_count > 0
        && selection_overlaps_collection((int) $USER_SELECTION_COLLECTION, (int) $usercollection)
    ) {
        $callback_csrf_token = generateCSRFToken($usersession, "collection_remove_resources");
        $render_actions_extra_options = array(
            array(
                "value" => "remove_selected_from_collection",
                "label" => $lang["remove_selected_from_collection"],
                "data_attr" => array(
                    "callback" => "RemoveSelectedFromCollection('{$CSRF_token_identifier}', '{$callback_csrf_token}');",
                ),
                "category" => ACTIONGROUP_COLLECTION,
            ),
        );
    }
    $render_actions_filter = function($action) use ($valid_selection_collection_actions)
        {
        return in_array($action["value"], $valid_selection_collection_actions);
        };

    // override the language for actions as it's now specific to a selection of resources
    $lang["relateallresources"] = $lang["relate_selected_resources"];
    $lang["savesearchitemstocollection"] = $lang["add_selected_to_collection"];
    $lang["searchitemsdiskusage"] = $lang["selected_items_disk_usage"];
    $lang["share"] = $lang["share_selected"];
    $lang['deleteallresourcesfromcollection'] = $lang['deleteselectedfromcollection'];
    $lang["deleteallsure"] = $lang['deleteallselectedsure'];

    render_actions($collection_data, true, false);

    $search = $orig_search;
    $result = $orig_result;
    $resources_count = $orig_resources_count;
    }


// Render a select input for a user's collections
function render_user_collection_select($name = "collection", $collections=array(), $selected=0, $classes = "", $onchangejs = "")
    {
    global $userref,$hidden_collections,$active_collections,$lang;
    if(count($collections) == 0)
        {
        $collections = get_user_collections($userref);   
        }
    
    echo "<select name=\"" . $name . "\" id=\"" . $name . "\" " . ($onchangejs != "" ? (" onchange=\"" . escape($onchangejs) . "\"") : "") . ($classes != "" ? (" class=\"" . escape($classes) . "\"") : "")  . ">";
    echo "<option value=\"0\">" . escape($lang["select"]) . "</option>";
    for ($n=0;$n<count($collections);$n++)
        {
        if(in_array($collections[$n]['ref'],$hidden_collections))
            {
            continue;
            }
        
        #show only active collections if a start date is set for $active_collections 
        if (strtotime($collections[$n]['created']) > ((isset($active_collections))?strtotime($active_collections):1))
            {
            echo "<option value=\"" . $collections[$n]["ref"] . "\" " . ($selected==$collections[$n]["ref"] ? "selected" : "") . ">" . i18n_get_collection_name($collections[$n]) . "</option>";
            }
        }
           
    echo "</select>";
    }


/**
* Render CSRF information as data attributes. Useful to allow JS to run state changing operations
*/
function render_csrf_data_attributes($ident)
    {
    global $CSRF_token_identifier, $usersession;

    $token = generateCSRFToken($usersession, $ident);
    return "data-csrf-token-identifier=\"{$CSRF_token_identifier}\" data-csrf-token=\"{$token}\"";
    }


/**
* Check display condition for a field. 
* 
* @uses get_nodes()
* @uses extract_node_options()
* @uses get_resource_nodes()
* @uses get_node_by_name()
* 
* @param  integer   $n              Question sequence number on the rendered form
* @param  array     $field          Field on which we check display conditions
* @param  array     $fields         Resource field data and properties as returned by get_resource_field_data()
* @param  boolean   $render_js      Set to TRUE to render the client side code for checking display conditions or FALSE otherwise
* @param  integer   $resource_ref   Resource reference for which the display condition applies
* @param  bool      $use_submitted_values Allow edit-form values to override stored selections.
* 
* @return boolean Returns TRUE if no display condition or if field should be displayed or FALSE if field should not be displayed.
*/
function check_display_condition($n, array $field, array $fields, $render_js, int $resource_ref, bool $use_submitted_values = true)
    {
    debug_function_call(__FUNCTION__, [$n, $field['ref'], ['ignored on purpose - too verbose'], $render_js]);
    global $required_fields_exempt, $blank_edit_template, $ref, $use, $FIXED_LIST_FIELD_TYPES;

    if(trim((string) $field['display_condition']) == "")
        {
        return true;  # This field does not have a display condition, so it should be displayed
        }

    debug(sprintf('$use = %s', json_encode($use)));

    // Assume the candidate field is to be displayed    
    $displaycondition = true;
    // Break down into array of conditions
    $conditions       = explode(';', $field['display_condition']);
    $condref          = 0;
    $scriptconditions = array();
    
    // Need all field data to check display conditions
    if ($use_submitted_values) {
        global $display_check_data;
        if (!is_array($display_check_data)) {
            $display_check_data = get_resource_field_data($use, false, false);
            debug('Loaded $display_check_data');
        }
    } else {
        $display_check_data = $fields;
    }

    // On upload, check against the posted nodes as save_resource_data() saves nodes after going through all the fields
    $user_set_values = $use_submitted_values ? getval('nodes', [], false, 'is_array') : [];
    debug(sprintf('$user_set_values = %s', json_encode($user_set_values)));

    foreach ($conditions as $condition) # Check each condition
        {
        debug(sprintf('field #%s - checking condition "%s"', $field['ref'], $condition));
        $displayconditioncheck = false;

        // Break this condition down into fieldname $s[0] and value(s) $s[1]
        $s = explode('=', $condition);

        // Process all fields which are referenced by display condition(s) on the candidate field
        // For each referenced field, render javascript to trigger when the referenced field changes
        for ($cf=0;$cf<count($display_check_data);$cf++) # Check each field to see if needs to be checked
            {
            // Work out nodes submitted by user, if any
            $ui_selected_node_values = array();
            if(
                isset($user_set_values[$display_check_data[$cf]['ref']])
                && !is_array($user_set_values[$display_check_data[$cf]['ref']])
                && $user_set_values[$display_check_data[$cf]['ref']] != ''
                && is_numeric($user_set_values[$display_check_data[$cf]['ref']])
            )
                {
                $ui_selected_node_values[] = $user_set_values[$display_check_data[$cf]['ref']];
                debug(sprintf('$ui_selected_node_values = %s', json_encode($ui_selected_node_values)));
                }
            elseif(isset($user_set_values[$display_check_data[$cf]['ref']]) && is_array($user_set_values[$display_check_data[$cf]['ref']]))
                {
                $ui_selected_node_values = $user_set_values[$display_check_data[$cf]['ref']];
                debug(sprintf('$ui_selected_node_values = %s', json_encode($ui_selected_node_values)));
                }

            // Does the fieldname on this condition match the field being processed
            if($s[0] == $display_check_data[$cf]['name']) # this field needs to be checked
                {
                $display_check_data[$cf]['nodes'] = get_nodes($display_check_data[$cf]['ref'], null, (FIELD_TYPE_CATEGORY_TREE == $display_check_data[$cf]['type'] ? true : false));

                $scriptconditions[$condref]['field'] = $display_check_data[$cf]['ref'];
                $scriptconditions[$condref]['type']  = $display_check_data[$cf]['type'];

                $checkvalues=$s[1];
                debug("\$checkvalues = {$checkvalues}");
                // Break down values delimited with pipe characters
                $validvalues = explode("|",$checkvalues);
                $validvalues = array_map("i18n_get_translated",$validvalues);
                debug(sprintf('$validvalues = %s', json_encode($validvalues)));
                $scriptconditions[$condref]['valid'] = array();

                // Use submitted values if field was shown and user has edit access to it
                if($use_submitted_values && getval("field_" . $fields[$n]['ref'] . "_displayed","") == "block"
                    && metadata_field_edit_access($fields[$n]['ref']))
                    {
                    $v = $ui_selected_node_values;
                    }
                else
                    {
                    $v = trim_array(get_resource_nodes(
                        $use_submitted_values ? $ref : $resource_ref,
                        $display_check_data[$cf]['ref']
                    ));
                    }

                // If blank edit template is used, on upload form the dependent fields should be hidden
                if($use_submitted_values && $blank_edit_template && $ref < 0 && $use == $ref)
                    {
                    $v = array();
                    }

                foreach($validvalues as $validvalue)
                    {
                    $found_validvalue = get_node_by_name($display_check_data[$cf]['nodes'], $validvalue);

                    if(0 != count($found_validvalue))
                        {
                        $scriptconditions[$condref]['valid'][] = (string)$found_validvalue['ref'];

                        if(in_array($found_validvalue['ref'], $v))
                            {
                            $displayconditioncheck = true;
                            }
                        }
                    }

                 if(!$displayconditioncheck)
                    {
                    $displaycondition = false;
                    if ($use_submitted_values) {
                        $required_fields_exempt[] = $field['ref'];
                    }
                    }

                // Skip rendering the JS calls to checkDisplayCondition functions
                // Skip if user does not have access to the master (parent) field 
                if(!$render_js || !in_array($display_check_data[$cf]['ref'], array_column($fields,"ref")))
                    {
                    continue;
                    }

                // Check display conditions
                // Certain fixed list types allow for multiple nodes to be passed at the same time

                // Generate a javascript function specific to the field with the display condition
                // This function will be invoked whenever a field referenced by the display condition changes
                if(in_array($display_check_data[$cf]['type'], $FIXED_LIST_FIELD_TYPES))
                    {
                    if(FIELD_TYPE_CATEGORY_TREE == $display_check_data[$cf]['type'])
                        {
                        ?>
                        <script>
                        jQuery(document).ready(function()
                            {
                            <?php
                            if($GLOBALS["multiple"] === false)
                                {
                                ?>
                                checkDisplayCondition<?php echo (int) $field['ref']; ?>();
                                <?php
                                }
                            ?>
                            jQuery('#CentralSpace').on('categoryTreeChanged', function(e,node)
                                {
                                checkDisplayCondition<?php echo (int) $field['ref']; ?>();
                                });
                            });
                        </script>
                        <?php

                        // Move on to the next field now
                        continue;
                        }
                    elseif(FIELD_TYPE_DYNAMIC_KEYWORDS_LIST == $display_check_data[$cf]['type'])
                        {
                        ?>
                        <script>
                        jQuery(document).ready(function()
                            {
                            <?php
                            if($GLOBALS["multiple"] === false)
                                {
                                ?>
                                console.debug('[document.ready] Going to call checkDisplayCondition<?php echo (int) $field['ref']; ?>()');
                                checkDisplayCondition<?php echo (int) $field['ref']; ?>();
                                <?php
                                }
                            ?>
                            jQuery('#CentralSpace').on('dynamicKeywordChanged', function(e,node)
                                {
                                console.debug('#CentralSpace-on-dynamicKeywordChanged for field #<?php echo (int) $field['ref']; ?>');
                                checkDisplayCondition<?php echo (int) $field['ref']; ?>();
                                });
                            });
                        </script>
                        <?php

                        // Move on to the next field now
                        continue;
                        }

                    $checkname = "nodes[{$display_check_data[$cf]['ref']}][]";

                    if(FIELD_TYPE_RADIO_BUTTONS == $display_check_data[$cf]['type'])
                        {
                        $checkname = "nodes[{$display_check_data[$cf]['ref']}]";
                        }

                    $jquery_selector = "input[name=\"{$checkname}\"]";

                    if(FIELD_TYPE_DROP_DOWN_LIST == $display_check_data[$cf]['type'])
                        {
                        $checkname       = "nodes[{$display_check_data[$cf]['ref']}]";
                        $jquery_selector = "select[name=\"{$checkname}\"]";
                        }
                    ?>
                    <script type="text/javascript">
                    jQuery(document).ready(function()
                        {
                        <?php
                        if($GLOBALS["multiple"] === false)
                            {
                            ?>
                            checkDisplayCondition<?php echo (int) $field['ref']; ?>();
                            <?php
                            }
                        ?>
                        jQuery('<?php echo $jquery_selector; ?>').change(function ()
                            {
                            checkDisplayCondition<?php echo (int) $field['ref']; ?>();
                            });
                        });
                    </script>
                    <?php
                    }
                else
                    {
                    ?>
                    <script type="text/javascript">
                    jQuery(document).ready(function()
                        {
                        <?php
                        if($GLOBALS["multiple"] === false)
                            {
                            ?>
                            checkDisplayCondition<?php echo (int) $field['ref']; ?>();
                            <?php
                            }
                        ?>
                        jQuery('#field_<?php echo (int) $display_check_data[$cf]["ref"]; ?>').change(function ()
                            {
                            checkDisplayCondition<?php echo (int) $field['ref']; ?>();
                            });
                        });
                    </script>
                    <?php
                    }
                }

            } # see if next field needs to be checked
        $condref++;

        } # check next condition

    if($render_js)
        {
        $question_id = '#question_' . $n . ($GLOBALS["multiple"] === true ? '' : '_' . $resource_ref);
        ?>
        <script type="text/javascript">
        function checkDisplayCondition<?php echo (int) $field["ref"];?>()
            {
            console.debug('(<?php echo str_replace(dirname(__DIR__), '', __FILE__) . ':' . __LINE__?>) checkDisplayCondition<?php echo (int) $field["ref"]; ?>()');

            if (jQuery('#field_<?php echo (int) $field["ref"]; ?>_displayed').length === 0)
                {
                console.debug('Skipping - field <?php echo (int) $field["ref"]; ?> not found on form');
                return;
                }

            // Get current display state for governed field ("block" or "none")
            field<?php echo (int) $field['ref']; ?>status    = jQuery('<?php echo escape($question_id); ?>').css('display');
            newfield<?php echo (int) $field['ref']; ?>status = 'none';

            // Assume visible by default
            field<?php echo (int) $field['ref']; ?>visibility = true;
            <?php
            foreach($scriptconditions as $scriptcondition)
                {
                if(is_field_displayed(get_field($scriptcondition['field']))) {
                    /* Example of $scriptconditions:
                        [{"field":"73","type":"3","display_as_dropdown":"0","valid":["267","266"]}]
                    */
                    ?>

                    field<?php echo (int) $field['ref']; ?>valuefound = false;
                    fieldokvalues<?php echo (int) $scriptcondition['field']; ?> = <?php echo json_encode($scriptcondition['valid']); ?>;
                    console.debug('[checkDisplayCondition<?php echo (int) $field["ref"]; ?>] fieldokvalues<?php echo (int) $scriptcondition['field']; ?> = %o', fieldokvalues<?php echo (int) $scriptcondition['field']; ?>);

                    <?php
                    ############################
                    ### Field type specific
                    ############################
                    if(in_array($scriptcondition['type'], $FIXED_LIST_FIELD_TYPES))
                        {
                        $jquery_condition_selector = "input[name=\"nodes[{$scriptcondition['field']}][]\"]";
                        $js_conditional_statement  = "fieldokvalues{$scriptcondition['field']}.indexOf(element.value) != -1";

                        if(FIELD_TYPE_CHECK_BOX_LIST == $scriptcondition['type'])
                            {
                            $js_conditional_statement = "element.checked && {$js_conditional_statement}";
                            }

                        if(FIELD_TYPE_DROP_DOWN_LIST == $scriptcondition['type'])
                            {
                            $jquery_condition_selector = "select[name=\"nodes[{$scriptcondition['field']}]\"] option:selected";
                            }

                        if(FIELD_TYPE_RADIO_BUTTONS == $scriptcondition['type'])
                            {
                            $jquery_condition_selector = "input[name=\"nodes[{$scriptcondition['field']}]\"]:checked";
                            }
                        ?>
                            jQuery('<?php echo $jquery_condition_selector; ?>').each(function(index, element)
                                {
                                if(<?php echo $js_conditional_statement; ?>)
                                    {
                                    field<?php echo (int) $field['ref']; ?>valuefound = true;
                                    }
                                });

                        <?php
                        }
                    ?>
                    if(!field<?php echo (int) $field['ref']; ?>valuefound)
                        {
                        field<?php echo (int) $field['ref']; ?>visibility = false;
                        }
    <?php
                    } else {
                        $current_nodes = get_resource_nodes($resource_ref, $scriptcondition['field'], false);
                        echo count(array_intersect($current_nodes, $scriptcondition['valid'])) > 0 ? '' : "field{$field['ref']}visibility = false;";
                    }
                }
                ?>

                // Is field to be displayed
                if(field<?php echo (int) $field['ref']; ?>visibility)
                    {
                    newfield<?php echo (int) $field['ref']; ?>status = 'block';
                    }

                // If display status changed then toggle the visibility
                if(newfield<?php echo (int) $field['ref']; ?>status != field<?php echo (int) $field['ref']; ?>status)
                    {
                    jQuery('<?php echo escape($question_id); ?>').css("display", newfield<?php echo (int) $field['ref']; ?>status); 
                    // The visibility status (block/none) will be sent to the server in the following field
                    jQuery('#field_<?php echo (int) $field['ref']; ?>_displayed').attr("value",newfield<?php echo (int) $field['ref']; ?>status);

                <?php
                // Batch edit mode
                if($GLOBALS["multiple"] === true)
                    {
                    ?>
                    var batch_edit_editthis = jQuery("#<?php echo "editthis_{$n}"; ?>");
                    batch_edit_editthis.prop("checked", !batch_edit_editthis.prop("checked"));
                    batch_edit_toggle_edit_multi_checkbox_question(<?php echo (int) $n; ?>);
                    <?php
                    }
                    ?>

                    if(jQuery('<?php echo escape($question_id); ?>').css('display') == 'block')
                        {
                        jQuery('<?php echo escape($question_id); ?>').css('border-top', '');
                        }
                    else
                        {
                        jQuery('<?php echo escape($question_id); ?>').css('border-top', 'none');
                        }
                    }
            }
        </script>
        <?php
        }

    return $displaycondition;
    }

/**
* Utility to if collapsable upload options should be displayed
*  
* @return boolean
*/   
function display_upload_options()
    {
    global $metadata_read, $enable_add_collection_on_upload, $relate_on_upload, $camera_autorotation;
    return $metadata_read || $enable_add_collection_on_upload || $relate_on_upload || $camera_autorotation;
    }
    

function display_field_data(array $field,$valueonly=false,$fixedwidth=452)
    {
    debug_function_call(__FUNCTION__, [$field['ref'], $valueonly, $fixedwidth]);
    global $ref, $show_expiry_warning, $access, $search, $extra, $lang, $FIXED_LIST_FIELD_TYPES, $force_display_template_orderby;

    $value = (string) $field["value"];
    $title=escape($field["title"]);
    $modified_field=hook("beforeviewdisplayfielddata_processing","",array($field));
    if($modified_field)
        {
        $field=$modified_field;
        debug(sprintf('$field #%s was modified by beforeviewdisplayfielddata_processing hook', $field['ref']));
        }

    $warningtext="";
    $dismisstext="";
    $dismisslink="";
    # Handle expiry date warning messages
    if (!$valueonly && $field["type"] == FIELD_TYPE_EXPIRY_DATE && $value != "" && $value <= date("Y-m-d H:i") && $show_expiry_warning) 
        {
        debug('Handle expiry date warning messages');
        $title = escape($lang["warningexpired"]);
        $warningtext = escape($lang["warningexpiredtext"]);
        $dismisstext = LINK_CARET . escape($lang["warningexpiredok"]);
        $dismisslink = "<p id=\"WarningOK\">
        <a href=\"#\" onClick=\"document.getElementById('RecordDownloadTabContainer').style.display='block';document.getElementById('WarningOK').style.display='none';\">{$dismisstext}</a></p>";
        $extra.="<style>#RecordDownloadTabContainer {display:none;}</style>";

        # If there is no display template then prepare the full markup here
        if (trim((string) $field["display_template"]) == "") 
            {
            $extra.="<div class=\"clearerleft\"></div><div class=\"RecordStory\"><h1>{$title}</h1>
            <p>{$value}</p><p>{$warningtext}</p>{$dismisslink}</div>";
            }
        }
    
    # Handle general warning messages
    if (!$valueonly && $field["type"] == FIELD_TYPE_WARNING_MESSAGE && trim($value) != "") 
        {
        debug('Handle general warning messages');
        $warningtext = $value;
        $dismisstext = LINK_CARET . escape($lang["warningexpiredok"]);
        $dismisslink = "<p id=\"WarningOK_{$field['ref']}\">
        <a href=\"#\" onClick=\"document.getElementById('RecordDownloadTabContainer').style.display='block';document.getElementById('WarningOK_{$field['ref']}').style.display='none';\">{$dismisstext}</a></p>";
        $extra.="<style>#RecordDownloadTabContainer {display:none;}</style>";

        # If there is no display template then prepare the full markup here
        if (trim((string) $field["display_template"]) == "") 
            {
            $extra.="<div class=\"clearerleft\"></div><div class=\"RecordStory\"><h1>{$title}</h1>
            <p>".nl2br(escape(i18n_get_translated($warningtext)))."</p>{$dismisslink}</div>";
            }
        }

    if ($field['value_filter']!="")
        {
        if ($field["type"] != FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE) {
            $value = nl2br(escape($value));
        }
        debug('Calling value_filter...');
        eval(eval_check_signed($field['value_filter']));
        }
    elseif ($field["type"] == FIELD_TYPE_DATE_AND_OPTIONAL_TIME && strpos($value,":") !== false)
        {
        // Show the time as well as date if entered
        $value=nicedate($value,true,true);
        }
    elseif ($field["type"]==FIELD_TYPE_DATE_AND_OPTIONAL_TIME || $field["type"]==FIELD_TYPE_EXPIRY_DATE || $field["type"]==FIELD_TYPE_DATE)
        {
        $value=nicedate($value,false,true);
        }
    elseif ($field["type"]==FIELD_TYPE_DATE_RANGE)
        {
        $rangedates = explode(",",$value);
        natsort($rangedates);
        $value=implode(DATE_RANGE_SEPARATOR,$rangedates);
        }
    
    if ($field['type'] == FIELD_TYPE_CATEGORY_TREE) {
        // The field loader already returned the selected IDs. Keep full paths from the complete tree.
        $resource_nodes = !$modified_field && isset($field['nodes_values'])
            ? $field['nodes_values']
            : array_fill_keys(get_resource_nodes($ref, $field['ref']), true);
        $treenodenames = [];
        if ($resource_nodes) {
            foreach (get_nodes($field['ref'], recursive: true) as $treenode) {
                if (array_key_exists($treenode['ref'], $resource_nodes)) {
                    $treenodenames[] = ['ref' => $treenode['ref'], 'name' => $treenode['translated_path']];
                }
            }
        }

        // Unauthenticated users cannot follow the search links on the pills.
        $value = is_authenticated()
            ? render_fixed_list_as_pills($treenodenames)
            : implode(', ', array_column($treenodenames, 'name'));
    }

    if (($value!="") && ($value!=",") && ($field["display_field"]==1) && ($access==0 || ($access==1 && !$field["hide_when_restricted"])))
        {
        debug('Field can display...');
        if (!$valueonly)
            {
            debug('Showing title');
            $title=escape(str_replace("Keywords - ","",$field["title"]));
            }
        else
            {
            debug('Blanking title');
            $title="";
            }

        # Value formatting
        # Optimised to use the value as is if there are no "~" characters present in the value
        if (is_i18n_language_string($value) && $field['type'] != FIELD_TYPE_CATEGORY_TREE) {
            $field_value = $value;
            debug('value formatting due to ~ character...');
            # The field value may be a list of comma separated language encoded values, so process the nodes
            $field_nodes_in_value = explode(",", $field["nodes"]);
            if (count($field_nodes_in_value) > 1) {
                $field_nodes = get_nodes($field['ref'], refs: $field_nodes_in_value);
                $node_names_in_value = extract_node_options($field_nodes, true, true);
                $value = implode(', ', $node_names_in_value);
                $field_nodes_translated = array_map(function($node_value, $node_id) 
                        {
                        return ['name' => $node_value, 'ref' => $node_id];
                        }
                        , $node_names_in_value, array_keys($node_names_in_value));
            }

            # Not a node list so translate the raw value or something went wrong trying to resolve the node values 
            # so attempt to translate the raw value to display instead
            if (count($field_nodes_in_value) == 1 || trim($value) == "") {
                # Translate the single value
                $value=i18n_get_translated($field_value);
                $field_nodes_translated = [['name' => $value, 'ref' => $field['nodes']]];
            }
        }

        // Handle the rest of the fixed list fields, category trees have their own section
        // Only render the pills view if the user is authenticated as unauthenticated users will not be able to perform the node searches
        if (in_array($field['type'], $FIXED_LIST_FIELD_TYPES) && $field['type'] != FIELD_TYPE_CATEGORY_TREE && is_authenticated()) {
            $nodes = $field_nodes_translated ?? array_map(function($ref, $name) {
                return ['ref' => $ref, 'name' => $name];
            }, array_keys($field['nodes_values']), $field['nodes_values']);
            $value = render_fixed_list_as_pills($nodes);
        }

        # Do not convert HTML formatted fields (that are already HTML) to HTML. Added check for extracted fields set to 
        # TinyMCE that have not yet been edited.
        if(
            ($field["type"] != FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE && !(in_array($field['type'], $FIXED_LIST_FIELD_TYPES) && is_authenticated()) && (eval_check_signed((string) $field['value_filter'])==''))
            || ($field["type"] == FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE && $value == strip_tags($value))
            )
            {
            $value = nl2br(escape($value));
            }
        elseif($field["type"] == FIELD_TYPE_TEXT_BOX_FORMATTED_AND_TINYMCE && $value != strip_tags($value))
            {
            $value = strip_tags_and_attributes($value, ['a'], ['href', 'target', 'rel', 'title']);
            }

        $modified_value = hook('display_field_modified_value', '', array($field));
        if($modified_value)
            {       
            $value = $modified_value['value'];
            debug('field value modified by display_field_modified_value hook');
            }
        # Final stages of rendering

        # Include display template when necessary
        if (!$valueonly && trim($field["display_template"] ?? "")!="")
            {
            debug('Include display_template');
            $value_for_url=$value;
           
            if (($GLOBALS['pagename'] ?? '') === 'view' && $GLOBALS['track_field_history']) {
                $value = append_field_history_link($field, $value);
            }
            $value_mod_after_highlight=hook('value_mod_after_highlight', '', array($field,$value));
            if($value_mod_after_highlight)
                {
                $value=$value_mod_after_highlight;
                }

            # Use a display template to render this field
            $template = $field['display_template'];
            $template = str_replace(['[url]', '%5Burl%5D'], $value_for_url, $template); # prevent sanitising the placeholder (within strip_tags_and_attributes)
            $template = strip_tags_and_attributes($template, array("a"), ['href', 'target', 'rel', 'title']);
            $template = str_replace('[title]', $title, $template);
            $template = str_replace('[value]', $value, $template);
            $template = str_replace('[warning]', escape($warningtext), $template);
            $template = str_replace('[ref]', (int) $ref, $template);
            $template = str_replace('[link]', strip_tags_and_attributes($dismisslink, array("a"), array("href", "onclick")), $template);

            /*Language strings
            Format: [lang-language-name_here]
            Example: [lang-resourcetype-photo]
            */
            preg_match_all('/\[lang-(.+?)\]/', $template, $template_language_matches);
            $i = 0;
            foreach($template_language_matches[0] as $template_language_match_placeholder)
                {
                $placeholder_value = $template_language_match_placeholder;

                if(isset($lang[$template_language_matches[1][$i]]))
                    {
                    $placeholder_value = $lang[$template_language_matches[1][$i]];
                    }

                $template = str_replace($template_language_match_placeholder, $placeholder_value, $template);

                $i++;
                }

            $extra   .= $template;
            }
        else
            {
            debug('No display template');
            # There is a value in this field, but we also need to check again for a current-language value after the i18n_get_translated() function was called, to avoid drawing empty fields
            if ($value!="")
                {
                debug('Draw this field normally...');
                # Draw this field normally. - value has already been sanitized by htmlspecialchars
                if (($GLOBALS['pagename'] ?? '') === 'view' && $GLOBALS['track_field_history']) {
                    $value = append_field_history_link($field, $value);
                }
                $value_mod_after_highlight=hook('value_mod_after_highlight', '', array($field,$value));
                if($value_mod_after_highlight)
                    {
                    $value=$value_mod_after_highlight;
                    }
                
                ?><div 
                <?php
                if (!$valueonly)
                    {
                    if ($field["full_width"])
                        {
                        echo "class=\"clearerleft item itemType".$field['type']."\"";
                        }
                    else
                        {
                        echo "class=\"itemNarrow itemType".$field['type']."\"";
                        }
                    }
                elseif (isset($fixedwidth))
                    {
                    echo "style=\"width:" . $fixedwidth . "px\"";
                    } ?>>
                <h3><?php echo $title?></h3><p><?php echo $value; ?></p></div><?php
                }
            }
            
        if($force_display_template_orderby)
            {
            echo $extra;
            $extra='';
            }
        }
    }

/**
 * Render selected fixed-list values using the standard metadata pill style.
 *
 * @param array $nodes Node names, with references if linking to search.
 * @param bool $link Link each pill to a search for that node.
 * @return string HTML for the selected values.
 */
function render_fixed_list_as_pills($nodes, bool $link = true): string
{
    global $baseurl;
    $display_html = "";
    if (count($nodes) > 0) {
        foreach ($nodes as $nodedata) {
            // Add zero width spaces to break up strings on non alphanumeric characters to allow for text wrapping
            $nodedata["name"] = preg_replace_callback('/[^a-zA-Z0-9]/u', function($matches) {
                return $matches[0] . "\u{200B}";
            }, $nodedata["name"]);
            if ($link) {
                $search_url = generateURL($baseurl . '/pages/search.php', [
                    'search' => NODE_TOKEN_PREFIX . $nodedata['ref'],
                ]);
                $display_html .= '<a href="' . escape($search_url) . '" onclick="return CentralSpaceLoad(this)">';
                $display_html .= '<div class="fixedlistnodepill">' . escape($nodedata['name']) . '</div></a>';
            } else {
                $display_html .= '<span class="fixedlistnodepill">' . escape($nodedata['name']) . '</span> ';
            }
        }
        return "<div>" . $display_html . "</div>";
    }
    return '';
}

/*
* Render the resource lock/unlock link for resource tools
* 
* @param  int       $ref         Resource ID
* @param  int       $lock_user   ID of the user that locked the resource
* @param  boolean   $editaccess  Does the user have edit access to the resource?
* 
* @return void
*/
function render_resource_lock_link($ref,$lockuser,$editaccess)
    {
    global $userref, $lang;
    
    $resource_locked = (int)$lockuser > 0;

    $edit_lock_option = false;
    if(checkperm("a") 
        ||
        $userref == $lockuser
        ||
        (!$resource_locked && !checkperm("nolock") && $editaccess)
        )
        {
        $edit_lock_option = true;
        }

    if(!$resource_locked && !$edit_lock_option)
        {
        // User is not permitted to lock resource
        return;
        }    
    
    $lock_details = get_resource_lock_message($lockuser);

    echo "<li>";
    if($edit_lock_option)
        {
        echo "<a href='#' id='lock_link_" . $ref . "' onclick='return updateResourceLock(" . $ref . ",!resource_lock_status);' ";
        echo "title='" .  $lock_details . "'";
        echo "class='LockedResourceAction " . ($resource_locked ? "ResourceLocked" : "ResourceUnlocked" ). "'>&nbsp;";
        if($resource_locked)
            {
            $locktext = (checkperm("a") || ($lockuser == $userref)) ? $lang["action_unlock"] : $lang["status_locked"];
            }
        else
            {
            $locktext = $lang["action_lock"];
            }
        echo $locktext . "</a>";
        }
    else
        {
        echo "<div  class='ResourceLocked' title='" .  escape($lock_details) . "' >" . $lang["status_locked"] . "</div>";
        }

    echo "<a id='lock_details_link' href='#' " . ($resource_locked ? "" : "style='display:none;'") . " onclick='if(resource_lock_status){styledalert(\"" . escape($lang["status_locked"]) . "\",lockmessage[" . escape($ref) . "]);}'>&nbsp;<i class='icon-info'></i></a> </li>";
    }

/**
 * EditNav - render html for next/back browsing on the resource edit page. Called by SaveAndClearButtons()
 *
 * @return void
 */
function EditNav() 
   {
    global $baseurl_short,$ref,$search,$offset,$order_by,$sort,$archive,$lang,$modal,$restypes,$disablenavlinks,$upload_review_mode, $urlparams;
    ?>
    <div class="BackToResultsContainer"><div class="backtoresults">
    <?php
    if(!$disablenavlinks && !$upload_review_mode)
        {?>
        <a class="prevLink icon-arrow-left" onClick="return <?php echo $modal ? "Modal" : "CentralSpace"; ?>Load(this,true);" href="<?php echo generateURL($baseurl_short . "pages/edit.php",$urlparams, array("go"=>"previous")); ?>" title="<?php echo escape($lang["previous"]); ?>"></a>
   
        <a class="upLink" onClick="return CentralSpaceLoad(this,true);" href="<?php echo generateURL($baseurl_short . "pages/search.php",$urlparams, array("go"=>"previous")); ?>"><?php echo escape($lang["viewallresults"])?></a>
   
        <a class="nextLink icon-arrow-right" onClick="return <?php echo $modal ? "Modal" : "CentralSpace"; ?>Load(this,true);" href="<?php echo generateURL($baseurl_short . "pages/edit.php",$urlparams, array("go"=>"next")); ?>" title="<?php echo escape($lang["next"]); ?>"></a>
   
        <?php
        }
    if ($modal)
        { ?>
        &nbsp;&nbsp;<a class="maxLink icon-maximize-2" href="<?php echo generateURL($baseurl_short . "pages/edit.php",$urlparams); ?>" onClick="return CentralSpaceLoad(this);" title="<?php echo escape($lang["maximise"]); ?>"></a>
        &nbsp;<a href="#"  class="closeLink icon-x" onClick="ModalClose();" title="<?php echo escape($lang["close"]); ?>"></a>
        <?php
        } ?>
    </div></div><?php
  }
 
/**
 * Render the 'QuestionSubmit' div with the 'Save', 'Clear' and 'Save all with values' locked Buttons - used by the resource edit page
 *
 * @param  string   $extraclass   - Additional CSS classes to add to the Question div
 * @param  bool     $requiredfields - to indicate the input is required
 * @param  bool     $backtoresults - Show the next/back links using EditNav()
 * @return void
 */
function SaveAndClearButtons($extraclass="",$requiredfields=false,$backtoresults=false)
    {
    global $lang, $multiple, $ref, $upload_review_mode, $noupload, $is_template,
    $modal, $edit_selection_collection_resources, $locked_fields;

    $save_btn_value = ($ref > 0 ? ($upload_review_mode ? $lang["saveandnext"] : $lang["save"]) : $lang["next"]);
    if($ref < 0 && $noupload)
        {
        $save_btn_value = $lang['create'];
        }

    $confirm_text = $lang["confirmeditall"];
    if($edit_selection_collection_resources)
        {
        $confirm_text = $lang["confirm_edit_all_selected_resources"];
        }
    ?>
    <div class="QuestionSubmit <?php echo $extraclass ?>">
        <?php
        if($ref < 0 || $upload_review_mode)
            {
            echo "<input id='edit_reset_button' name='resetform' class='resetform' type='submit' value='" . escape($lang["clearbutton"]) . "' />&nbsp;";
            }
            ?>
        <input 
        <?php 
        if ($multiple) 
            { ?>onclick="return confirm('<?php echo $confirm_text; ?>');"
            <?php 
            } 
            ?>
               name="save"
               id="edit_save_button"
               class="editsave"
               type="submit"
               value="<?php echo escape($save_btn_value); ?>" />
        <?php
        if($upload_review_mode)
            {
            ?>&nbsp;<input id="edit_save_auto_button" name="save_auto_next" <?php if(count($locked_fields) == 0){echo "style=\"display:none;\"";} ?>class="editsave save_auto_next" type="submit" value="&nbsp;&nbsp;<?php echo escape($lang["save_and_auto"]) ?>&nbsp;&nbsp;" />
            <?php
            }

        if(!$is_template && $requiredfields)
            {
            ?>
            <div class="RequiredFieldLabel"><sup>*</sup> <?php if($multiple){echo escape($lang["requiredfield_multiple"]); } else {echo escape($lang['requiredfield']); } ?></div>
            <?php
            }

        hook("extra_edit_buttons");
        
        # Duplicate navigation
       if (!$multiple && !$modal && $ref>0 && !hook("dontshoweditnav") && $backtoresults)
            {
            EditNav();
            }
            ?>
        <br />
        <div class="clearerleft"> </div>
    </div>
    <?php
    }


/**
 * display_size_option
 *
 * @param  mixed $sizeID
 * @param  mixed $sizeName
 * @param  mixed $fordropdown
 * @return void
 */
function display_size_option($sizeID, $sizeName, $fordropdown=true, $selected=false)
    {
    global $available_sizes, $lang, $result;
    if(!hook('replace_display_size_option','',array($sizeID, $sizeName, $fordropdown))){
        if ($fordropdown)
            {
            ?><option value="<?php echo escape($sizeID) ?>" <?php echo ($selected) ? 'selected' : ''; ?>><?php
            echo $sizeName;
            }
        if(isset($available_sizes[$sizeID]))
            {
            $availableCount = count($available_sizes[$sizeID]);
            }
        else
            {
            $availableCount=0;
            }
        $resultCount = count($result);
        if ($availableCount != $resultCount && $sizeID != "largest")
            {
            echo " (" . escape($availableCount . " " . $lang["of"] . " " . $resultCount) . " ";
            switch ($availableCount)
                {
                case 0:
                    echo escape($lang["are_available-0"]);
                    break;
                case 1:
                    echo escape($lang["are_available-1"]);
                    break;
                default:
                    echo escape($lang["are_available-2"]);
                    break;
                }
            echo ")";
            }
             if ($fordropdown)
                {
            ?></option><?php
            }
        }
    }


/**
* Render the featured collection category selector
* 
* @param integer $parent   Parent collection ref
* @param array   $context  Contextual data (e.g depth level to render or the current branch path)
* 
* @return void
*/
function render_featured_collection_category_selector(int $parent, array $context)
    {
    global $lang;

    // If this information is missing, that's an unrecoverable error, the developer should really make sure this information is provided
    $collection = $context["collection"]; # as returned by get_collection()
    $depth = (int) $context["depth"];
    $current_branch_path = $context["current_branch_path"]; # as returned by get_featured_collection_category_branch_by_leaf()
    $modal = (isset($context["modal"]) && is_bool($context["modal"]) ? $context["modal"] : false);

    $featured_collection_categories = get_featured_collection_categories($parent, array());
    if(empty($featured_collection_categories) && $depth>0)
        {
        return;
        }

    $html_selector_name = "selected_featured_collection_category_{$depth}";
    $html_question_label_txt = $lang["themecategory"] . ($depth == 0 ? "" : " {$depth}");
    ?>
    <div class="Question">
        <label for="<?php echo $html_selector_name; ?>"><?php echo $html_question_label_txt; ?></label>
        <?php
        $next_level_parent = null;
        ?>
        <select id="<?php echo $html_selector_name; ?>" class="stdwidth" name="<?php echo $html_selector_name; ?>"
                onchange="featured_collection_category_select_onchange(this, document.getElementById('collectionform'));
                <?php echo $modal ? "Modal" : "CentralSpace"; ?>Post(document.getElementById('collectionform'));">                
            <option value="0"><?php echo escape($lang["select"]); ?></option>
        <?php
        // Allow user to move FC category to the root. Because we don't expose the collection type to the user, this will
        // give users the ability to convert between public collection and featured category at root level without access
        // to the collection type.
        if($depth == 0)
            {
            $dummy_root_lvl_selected = ($collection["type"] == COLLECTION_TYPE_FEATURED && $parent == 0 ? "selected" : "");
            ?>
            <option value="root" <?php echo $dummy_root_lvl_selected; ?>><?php echo escape($lang["featured_collection_root_category"]); ?></option>
            <?php
            }
        foreach($featured_collection_categories as $fc_category)
            {
            // Never show as an option the FC you're editing
            if($fc_category["ref"] == $collection["ref"])
                {
                continue;
                }

            $html_attr_selected = "";
            if(isset($current_branch_path[$depth]) && $fc_category["ref"] == $current_branch_path[$depth]["ref"])
                {
                $html_attr_selected = "selected";
                $next_level_parent = $fc_category["ref"];
                }
            ?>
            <option value="<?php echo $fc_category["ref"]; ?>" <?php echo $html_attr_selected; ?>><?php echo escape(i18n_get_translated($fc_category["name"])); ?></option>
            <?php
            }
            ?>
        </select>
        <div class="clearerleft"></div>
    </div>
    <?php
    if(is_null($next_level_parent))
        {
        return;
        }

    $context["depth"] = ++$depth;
    render_featured_collection_category_selector($next_level_parent, $context);
    }

/**
 * Generate the HTML used to display images on a featured collection tile.
 *
 * @param array $theme_images Featured collection image data.
 * @param array $fc Featured collection data.
 *
 * @return string HTML for the featured collection tile image area.
 */
function generate_featured_collection_image_html(array $theme_images, array $fc): string
    {
    global $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS;
    $render_image = static fn(array $image): string => render_tile_preview_image(
        $image['path'],
        $image['alt_text'] ?? '',
        $image['blurhash'] ?? ''
    );

    if (
        isset($fc['thumbnail_selection_method']) 
        && $fc['thumbnail_selection_method'] == $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS['most_popular_images']
    ) {
        $theme_images = array_pad($theme_images, 3, null);
    }

    // Ensure two images use the multi-image layout rather than falling back to a placeholder.
    if (count($theme_images) === 2) {
        $theme_images = array_pad($theme_images, 3, null);
    }

    if (count($theme_images) === 0) {
        $image_html = "<div class=\"tile-placeholder\">
                                <div class=\"thumbs-tile-image\"></div>
                           </div>";
    } elseif (count($theme_images) === 1 && $theme_images[0] !== null) {
        $image_html = $render_image($theme_images[0]);
    } elseif (count($theme_images) >= 3) {
        if ($theme_images[0] === null) {
            $image_html = "<div class=\"tile-placeholder\">
                                <div class=\"thumbs-tile-image\"></div>
                           </div>
                           <div class=\"tile-sub-multi\">
                               <div></div>
                               <div></div>
                           </div> 
                           ";
        } else {
            $image_html = $render_image($theme_images[0]);
            $image_html .= "<div class=\"tile-sub-multi\">";
            $image_html .= $theme_images[1] === null ? '<div></div>' : $render_image($theme_images[1]);
            $image_html .= $theme_images[2] === null ? '<div></div>' : $render_image($theme_images[2]);
            $image_html .= "</div>";
        }
        
        $image_html = sprintf("<div class=\"tile-multi\">%s</div>", $image_html);
    } else {
        $image_html = "<div class=\"tile-placeholder\">
                           <div class=\"thumbs-tile-image\"></div>
                       </div>";
    }

    return $image_html;
}

/**
* Render featured collections (as tiles on the collections_featured.php page)
* 
* @param array $ctx    Context data to allow caller code to decide rendering requirements
* @param array $items  List of items to render (featured collection category, actual collection or smart collection)
*/
function render_featured_collections(array $ctx, array $items)
    {
    global $baseurl_short, $lang, $k, $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS,$show_theme_collection_stats;

    $is_smart_featured_collection = (isset($ctx["smart"]) ? (bool) $ctx["smart"] : false);
    $general_url_params = (isset($ctx["general_url_params"]) && is_array($ctx["general_url_params"]) ? $ctx["general_url_params"] : array());
    $all_fcs = (isset($ctx["all_fcs"]) && is_array($ctx["all_fcs"]) ? $ctx["all_fcs"] : array());
    $inline_image_limit = (int) ($ctx['inline_image_limit'] ?? 0);
    $tile_index = 0;

    foreach($items as $fc)
        {
        $render_ctx = $ctx;
        $render_ctx['inline_images'] = $tile_index++ < $inline_image_limit;
        $is_featured_collection_category = is_featured_collection_category($fc);
        $is_featured_collection = (!$is_featured_collection_category && !$is_smart_featured_collection);

        $tool_edit = array(
            "href" => generateURL("{$baseurl_short}pages/collection_edit.php",
                array(
                    "ref" => $fc["ref"],
                    "redirection_endpoint" => urlencode(
                        generateURL(
                            "{$baseurl_short}pages/collections_featured.php",
                            $general_url_params,
                            array("parent" => $fc["parent"])
                        )
                    )
                )
            ),
            "icon" => 'icon-square-pen',
            "text" => $lang['action-edit'],
            "modal_load" => true,
            "redirect" => true
        );
        $tool_select = array(
            "icon" => 'icon-circle-check',
            "text" => $lang['action-select'],
            'custom_onclick' => "jQuery('#CollectionDiv .state-closed .show-thumbs-button').triggerHandler('click');"
                . sprintf("return ChangeCollection(%d, '');", $fc['ref']),
        );
        $tool_upload_to_collection = [
            'href' => $GLOBALS['upload_then_edit']
                ? generateURL(
                    "{$baseurl_short}pages/upload_batch.php", 
                    [
                        'collection_add' => $fc['ref'], 
                        'entercolname' => $fc['name']
                    ]
                )
                : generateURL(
                    "{$baseurl_short}pages/edit.php",
                    [
                        'uploader' => $GLOBALS['upload_then_edit'],
                        'ref' => -$GLOBALS['userref'],
                        'collection_add' => $fc['ref']
                    ]
                ),
            'icon' => 'icon-upload',
            'text' => $lang["action-upload-to-collection"],
        ];

        // Prepare FC images
        $thumbnail_selection_method = $fc["thumbnail_selection_method"];
        $show_images = (in_array($thumbnail_selection_method, $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS) && $thumbnail_selection_method != $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["no_image"]);

        // Featured collection default tools
        if ($is_featured_collection && checkPermission_dashmanage()) {
            $render_ctx["tools"][] = array(
                "href" => generateURL(
                    "{$baseurl_short}pages/dash_tile.php",
                    array(
                        'create'            => 'true',
                        'tltype'            => 'srch',
                        'tlstyle'           => $fc['thumbnail_selection_method'] 
                                                    == $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS['most_popular_images'] ? 'multi' : 'thmbs',
                        'title'             => "{$fc['name']}",
                        'freetext'          => 'true',
                        'tile_audience'     => 'false',
                        'all_users'         => 1,
                        'promoted_resource' => ($show_images ? 'true' : ""),
                        'link'              => "{$baseurl_short}pages/search.php?search=!collection{$fc['ref']}",
                    )
                ),
                "icon" => 'icon-layout-dashboard',
                "text" => $lang['add_to_dash'],
            );
        }
        if($is_featured_collection && allow_featured_collection_share($fc))
            {
            $render_ctx["tools"][] = array(
                "href" => generateURL("{$baseurl_short}pages/collection_share.php", array("ref" => $fc["ref"])),
                "icon" => 'icon-share-2',
                "text" => $lang["share"]);
            }
        if($is_featured_collection && collection_readable($fc['ref']) && !checkperm('b'))
            {
            $render_ctx["tools"][] = $tool_select;
            }
        if($is_featured_collection && collection_writeable($fc['ref']))
            {
            $render_ctx["tools"][] = $tool_edit;
            }
        if($is_featured_collection && $show_theme_collection_stats)
            {
            $render_ctx['show_resources_count'] = true;
            }
        if (
            $is_featured_collection
            && !$is_smart_featured_collection
            && ($collection_data = get_collection($fc['ref'], true))
            && allow_upload_to_collection(is_array($collection_data) ? $collection_data : [])
        ) {
            $render_ctx['tools'][] = $tool_upload_to_collection;
        }


        if ($is_featured_collection_category && !$is_smart_featured_collection) {
            $fc_category_url = featured_collection_navigation_url($fc, $general_url_params);
            $fc_category_has_children = (isset($fc["has_children"]) ? (bool) $fc["has_children"] : false);

            $render_ctx["href"] = $fc_category_url;
            $render_ctx["tools"] = array();

            if (
                trim($k) === ''
                && checkPermission_dashmanage()
                && !empty(get_featured_collection_categ_sub_fcs($fc, ['all_fcs' => $all_fcs]))
            ) {
                $render_ctx["tools"][] = array(
                    "href" => generateURL(
                        "{$baseurl_short}pages/dash_tile.php",
                        array(
                            'create'            => 'true',
                            'tltype'            => 'fcthm',
                            'tlstyle'           => 'thmbs',
                            'title'             => "{$fc['name']}",
                            'freetext'          => 'true',
                            'tile_audience'     => 'false',
                            'promoted_resource' => ($show_images ? 'true' : ""),
                            'link'              => $fc_category_url
                        )
                    ),
                    "icon" => 'icon-layout-dashboard',
                    "text" => $lang["add_to_dash"]);
            }

            $render_ctx["tools"][] = array(
                "href" => generateURL("{$baseurl_short}pages/collection_share.php", array("ref" => $fc["ref"])),
                "icon" => 'icon-share-2',
                "text" => $lang["share"],
            );


            if(!$fc_category_has_children && collection_readable($fc['ref']) && !checkperm('b'))
                {
                $render_ctx["tools"][] = $tool_select;
                }

            if(can_edit_featured_collection_category())
                {
                $render_ctx["tools"][] = $tool_edit;
                }

            if (
                !$fc_category_has_children
                && ($collection_data = get_collection($fc['ref'], true))
                && allow_upload_to_collection(is_array($collection_data) ? $collection_data : [])
            ) {
                $render_ctx['tools'][] = $tool_upload_to_collection;
            }
        }

        if($is_smart_featured_collection)
            {
            $search = NODE_TOKEN_PREFIX . $fc["ref"];
            $render_ctx["href"] = generateURL("{$baseurl_short}pages/search.php", array("search" => $search, "resetrestypes" => "true"));

            $node_is_parent = (isset($fc["node_is_parent"]) ? $fc["node_is_parent"] : true);
            if($node_is_parent)
                {
                $render_ctx["href"] = generateURL(
                    "{$baseurl_short}pages/collections_featured.php",
                    array(
                        "smart_rtf" => $fc["resource_type_field"],
                        "smart_fc_parent" => $fc["parent"],
                    ));
                }
            $render_ctx["tools"] = array();
            }
            
        // Don't show the tools for external shares
        if (trim($k) != "")
            {
            $render_ctx["tools"] = array();
            }

        render_featured_collection($render_ctx, $fc);
        }
    }


/**
 * Render the single/double width selector for a dashboard or Featured Collection tile.
 *
 * @param string $size Selected width, empty for single width.
 * @param bool $preview Update the live dashboard preview on change.
 * @return void
 */
function render_tile_size(string $size, bool $preview = false): void
{
    global $lang;
    ?>
    <div class="Question">
        <label for="DashTileSize"><?php echo escape($lang['size']); ?></label>
        <select id="DashTileSize" class="stdwidth" name="tlsize"
            <?php if ($preview) { ?>onchange="updateDashTilePreview();"<?php } ?>>
            <option value=""><?php echo escape($lang['single_width']); ?></option>
            <option value="double" <?php if ($size === 'double') { ?>selected<?php } ?>>
                <?php echo escape($lang['double_width']); ?>
            </option>
        </select>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
 * Render tile style radio buttons, selecting the first style by default.
 *
 * @param string $label Group label.
 * @param array<string,string> $styles Style keys and translated labels.
 * @param string|null $selected Existing style, if set.
 * @return void
 */
function render_tile_style(string $label, array $styles, ?string $selected): void
{
    $selected ??= array_key_first($styles);
    ?>
    <div class="Question" role="radiogroup" aria-label="<?php echo escape($label); ?>">
        <label><?php echo escape($label); ?></label>
        <table>
            <tbody>
                <tr>
                    <?php foreach ($styles as $style => $text) { ?>
                        <td width="10" valign="middle">
                            <input type="radio" class="tlstyle" id="tile_style_<?php echo escape($style); ?>"
                                name="tlstyle" value="<?php echo escape($style); ?>"
                                <?php if ($selected === $style) { ?>checked<?php } ?>>
                        </td>
                        <td align="left" valign="middle">
                            <label class="customFieldLabel nowrap" for="tile_style_<?php echo escape($style); ?>">
                                <?php echo escape($text); ?>
                            </label>
                        </td>
                    <?php } ?>
                </tr>
            </tbody>
        </table>
        <div class="clearerleft"></div>
    </div>
    <?php
}

/**
* Render a featured collection (as tiles on the collections_featured.php page)
* 
* @param array $ctx Context data to allow caller code to decide rendering requirements
* @param array $fc  Featured collection data structure
* 
* @return void
*/
function render_featured_collection(array $ctx, array $fc)
{
    if(empty($fc))
        {
        return;
        }

    global $baseurl_short, $lang, $flag_new_themes, $flag_new_themes_age, $view_title_field, $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS;

    $is_smart_featured_collection = (isset($ctx["smart"]) ? (bool) $ctx["smart"] : false);

    $text_only = !$is_smart_featured_collection && !empty($fc['tile_text_only']);
    $has_cover_selection = !$text_only && (
        (!$is_smart_featured_collection || !is_null($fc["parent"]))
        && (
            $is_smart_featured_collection
            || $fc["thumbnail_selection_method"] != $FEATURED_COLLECTION_BG_IMG_SELECTION_OPTIONS["no_image"]
        )
    );
    $inline_images = $has_cover_selection && ($ctx['inline_images'] ?? false);
    $load_fc_image = $has_cover_selection && !$inline_images;

    $featured_tile_hash = md5(($is_smart_featured_collection ? "smart_" : "fc_") . $fc["ref"]);
    $general_url_params = (isset($ctx["general_url_params"]) && is_array($ctx["general_url_params"]) ? $ctx["general_url_params"] : array());
    $show_resources_count = (isset($ctx["show_resources_count"]) ? (bool) $ctx["show_resources_count"] : false);
    $reorder = (bool) ($ctx['reorder'] ?? false);

    $html_container_class = array("FeaturedSimpleTile", "HomePanel");
    $html_container_data_items = [];

    if (!$is_smart_featured_collection && !empty($fc['tile_double'])) {
        $html_container_class[] = 'fc-double-width';
    }

    // Make featured collection tile sortable
    if($reorder && !$is_smart_featured_collection)
        {
        $html_container_class[] = 'SortableItem';
        $html_container_data_items['data-fc-ref'] = $fc['ref'];
        }

    // Set main featured collection URL (e.g for collections it's the !collection[ID], for categories it's for collection_featured.php)
    $html_fc_a_href = isset($ctx['href']) && trim($ctx['href']) !== ''
        ? $ctx['href']
        : featured_collection_navigation_url($fc, $general_url_params);

    $fc_display_name = strip_prefix_chars(i18n_get_collection_name($fc),"*");

    if ($text_only) {
        $html_container_data_items['aria-label'] = $fc_display_name;
        $tile_text = i18n_get_translated((string) $fc['description']);
        if (preg_match('/^\s*$/u', $tile_text)) {
            $tile_text = $fc_display_name;
        }
    }
    $html_contents_h2 = $fc_display_name;
    $counter_html = "";
    if (
        !$text_only
        && !$is_smart_featured_collection
        && $flag_new_themes
        && (time() - strtotime((string)$fc["created"])) < (60 * 60 * 24 * $flag_new_themes_age)
        && !$show_resources_count
    ) {
        $counter_html = "<p class=\"tile_corner_box\">" . escape($lang['newflag']) . "</p>";
    } elseif (!$text_only && $show_resources_count && !is_anonymous_user() && !is_authenticated()) {
        $counter_html = "<p data-tag=\"resources_count\" 
                            data-fc-ref=\"{$fc['ref']}\"
                            class=\"tile_corner_box\">" . escape($lang['counting_resources']) . "</p>";
    }

    if ($inline_images) {
        $theme_images = get_featured_collection_tile_images($fc, $is_smart_featured_collection);
    } else {
        $theme_images = array_map(
            static function ($theme_image) use ($view_title_field, $lang) {
                if (!is_array($theme_image)) {
                    return null;
                }
                if (!isset($theme_image['ref'])) {
                    return $theme_image;
                }
                $ref = $theme_image['ref'];
                $resource_data = get_resource_data($ref);
                if ($resource_data === false) {
                    return $theme_image;
                }
                $theme_image['alt_text'] = $resource_data['field' . $view_title_field] ?? $lang['resource-1'] . ' ' . $ref;
                if (
                    !isset($theme_image['blurhash'])
                    && resource_download_allowed($ref, 'thm', $resource_data['resource_type'], -1, true)
                ) {
                    $theme_image['blurhash'] = $resource_data['blurhash'] ?? '';
                }
                return $theme_image;
            },
            $ctx['images'] ?? []
        );
    }

    $html_container_data = '';
    foreach($html_container_data_items as $name => $value)
        {
        $html_container_data .= sprintf(' %s="%s"', $name, escape($value));
        }

    $tools = (isset($ctx["tools"]) && is_array($ctx["tools"]) ? $ctx["tools"] : array());

    $image_html = $text_only ? '' : generate_featured_collection_image_html($theme_images, $fc);

    // DEVELOPER NOTE: anything past this point should be set. All logic is handled above
    ?>
    <a class="<?php echo implode(' ', $html_container_class); ?>" 
        href="<?php echo $html_fc_a_href; ?>" 
        onclick="return CentralSpaceLoad(this, true);" 
        id="FeaturedSimpleTile_<?php echo $featured_tile_hash; ?>"
        <?php echo $html_container_data; ?> >
        <div 
            class="HomePanel featured-tile<?php echo $load_fc_image ? ' featured-collection-ajax-load' : ''; ?>"
            id="featured_tile_<?php echo $featured_tile_hash; ?>"
            <?php if ($load_fc_image) { ?>
                data-fc-ref="<?php echo (int) $fc["ref"]; ?>"
                data-fc-smart="<?php echo $is_smart_featured_collection ? 1 : 0; ?>"
            <?php } ?>
            <?php echo $html_container_data; ?> >
            <?php if ($text_only) { ?>
                <div class="tile-desc tile-freetext">
                    <p><?php echo escape($tile_text); ?></p>
                    <?php render_top_right_menu_btn($tools); ?>
                </div>
            <?php } else { ?>
                <div class="featured-tile-image-container">
                    <?php echo $image_html; ?>
                    <?php if ($load_fc_image) { ?>
                        <div class="featured-collection-image-loading">
                            <?php echo escape($lang["loading"]); ?>
                        </div>
                    <?php } ?>
                </div>
                <div class="tile-desc">
                    <h2><?php echo $html_contents_h2; ?></h2>
                    <?php
                    render_top_right_menu_btn($tools);
                    ?>
                </div>
            <?php } ?>
            <?php echo $counter_html; ?>
        </div>
        <?php
        render_featured_collection_context_menu($featured_tile_hash, $tools);
        ?>
    </a>
    <?php
}

/**
 * Render the top right menu button ellipsis icon.
 * 
 * @param list<array{href: string, icon: string, text: string, ?modal_load: bool, ?custom_onclick: string}> $options The available menu options
 */
function render_top_right_menu_btn(array $options): void
{
    if ($options === []) {
        return;
    }

    ?>
    <div class="top-right-menu" onclick="return showContextMenu(this);">
        <i class="icon-ellipsis-vertical"></i>
    </div>
    <?php
}

/**
 * Render a featured collection (category) contextual menu
 *
 * @param string $id The HTML identifier for the menu container.
 * @param list<array{href: string, icon: string, text: string, ?modal_load: bool, ?custom_onclick: string}> $options The available menu options
 */
function render_featured_collection_context_menu(string $id, array $options): void
{
    if ($options === []) {
        return;
    }

    ?>
    <div id="<?php echo escape($id); ?>" class="featured-collection flyout-menu" style="display:none;">
        <div class="menu-items">
        <?php
        foreach ($options as $option) {
            if(isset($option['custom_onclick']) && trim($option['custom_onclick']) != '') {
                $onclick = "hideContextMenu(); {$option['custom_onclick']}";
            } else {
                $href = sanitise_url(isset($option['href']) && trim($option['href']) != '' ? $option['href'] : '#');
                $onclick = (isset($option['modal_load']) && $option['modal_load'])
                    ? "hideContextMenu(); return ModalLoad('{$href}', true);"
                    : "return CentralSpaceLoad('{$href}', true);";
            }
            ?>
            <div class="menu-item" onclick="<?php echo $onclick; ?>">
                <i class="<?php echo escape($option['icon']); ?>"></i>
                <span><?php echo escape($option['text']); ?></span>
            </div>
            <?php
        }
        ?>
        </div>
    </div>
    <?php
}


/**
* Renders an option in the Permission Manager (admin_group_permissions.php page) 
* 
* @param string  $permission   Permission identifier
* @param string  $description  User friendly description of the permission
* @param boolean $reverse      Reverse the permission
* @param boolean $reload       deprecated - Autosave changes done on this permission
* @param boolean $disabled     Disable this permission as another supersedes it (greys it out and checks it)
*/
function DrawOption(string $permission, string $description, bool $reverse = false, bool $reload = false, bool $disabled = false): void
    {
    global $permissions,$permissions_done;

    $description_escaped = strip_paragraph_tags(strip_tags_and_attributes($description));
    
    $checked = in_array($permission, $permissions);
    if ($reverse)
        {
        $checked = !$checked;
        }
    
    $input_value = $reverse ? "reverse" : "normal";
    $base64_perm = base64_encode($permission);

    // Other attributes - note: a disabled input also gets checked automatically (some plugins do it)
    $disabled_attr = '';
    $onchange_attr = " onchange=SavePermissions(['$base64_perm']);";
    if ($disabled)
        {
        $checked = true;
        $disabled_attr = ' disabled';
        $onchange_attr = '';
        }
    $checked_attr = $checked ? ' checked' : '';
    ?>
    <input type="hidden" name="permission_<?php echo $base64_perm; ?>" value="<?php echo $input_value; ?>">
    <tr class="<?php echo count($permissions_done) % 2 == 0 ? 'tableRowEven' : 'tableRowOdd'; ?>">
    <td><?php if ($reverse) {?><i><?php } ?><?php echo escape($permission) ?><?php if ($reverse) {?></i><?php } ?></td>
        <td><?php echo $description_escaped; ?></td>
        <td>
            <input
                type="checkbox"
                name="checked_<?php echo $base64_perm; ?>"
                data-reverse="<?php echo (int) $reverse; ?>"
                <?php echo $disabled_attr . $checked_attr . $onchange_attr; ?>>
        </td>
    </tr>
    <?php
    $permissions_done[] = $permission;
    }


/**
* Render featured collections options in the Permission Manager (admin_group_permissions.php page)
* 
* This function will generate and render the following permissions that target featured collection categories
*   # j[numeric ID of new collection]  - valid for FC categories at root level. These are normal permissions.
*   # -j[numeric ID of new collection] - valid for the rest of FC sub-categories. These permissions are reversed, {@see DrawOption()}!
* 
* @param array $ctx Context data to allow caller code to start from different tree levels. Supports the following
*                   properties: parent and depth
* 
* @return void
*/
function render_featured_collections_category_permissions(array $ctx)
    {
    global $lang;

    $permissions = (isset($ctx["permissions"]) && is_array($ctx["permissions"]) ? $ctx["permissions"] : array());
    $parent = (isset($ctx["parent"]) ? validate_collection_parent(array("parent" => $ctx["parent"])) : 0);
    $path_depth = (isset($ctx["depth"]) ? $ctx["depth"] : 0);
    $branch_path = (isset($ctx["branch_path"]) && is_array($ctx["branch_path"]) ? $ctx["branch_path"] : array());

    $current_depth = $path_depth;
    $current_branch_path = $branch_path;
    $reverse_permission = ($parent > 0);

    foreach(get_featured_collection_categories($parent, array("access_control" => false)) as $fc)
        {
        $branch_path = $current_branch_path;
        $branch_path[] = array(
            "ref"    => $fc["ref"],
            "name"   => $fc["name"],
            "parent" => validate_collection_parent($fc),
        );

        $fc_perm_id = (!$reverse_permission ? "" : "-") . "j{$fc["ref"]}";
        $description = sprintf("%s%s '%s'",
            ($path_depth == 0 ? "" : str_pad("", $path_depth * 7, "&mdash;") . " "),
            (!$reverse_permission ? $lang["can_see_theme_category"] : $lang["can_see_theme_sub_category"]),
            i18n_get_translated($fc["name"])
        );
        DrawOption($fc_perm_id, $description, $reverse_permission, true);

        // Root categories (ie that don't have a parent) get rendered as normal permissions. Sub-categories, get rendered
        // as reverse permissions
        debug(sprintf("render_featured_collections_category_permissions: Check if allowed to render sub-categories for FC category '%s'", $fc['ref']));
        $render_subcategories = array_reduce($branch_path, function($carry, $item) use ($permissions)
            {
            $root_node = is_null($item["parent"]);
            $perm_id = ($root_node ? "" : "-") . "j{$item["ref"]}";
            $allow_render = ($root_node ? in_array($perm_id, $permissions) : !in_array($perm_id, $permissions));
            debug(sprintf("render_featured_collections_category_permissions: For perm ID '%s': carry = %s; root_node = %s; allow_render = %s", $perm_id, json_encode($carry), json_encode($root_node), json_encode($allow_render)));

            // FALSE if at least one featured collection category parent is forbidden
            return !is_bool($carry) ? $allow_render : $carry && $allow_render;
            }, null);
        debug("render_featured_collections_category_permissions: render_subcategories = " . json_encode($render_subcategories));
        debug("render_featured_collections_category_permissions: ");

        if($render_subcategories)
            {
            render_featured_collections_category_permissions(
                array(
                    "permissions" => $permissions,
                    "parent" => $fc["ref"],
                    "depth" => ++$path_depth,
                    "branch_path" => $branch_path,
                ));

            // Step back to initial depth level
            $path_depth = $current_depth;
            }
        }
    }

/**
 * show_upgrade_in_progress message
 *
 * @param  bool $dbstructonly - Indicates whether this is a full upgrade with migration scripts or just a check_db_structs()
 * @return void
 */
function show_upgrade_in_progress($dbstructonly=false)
    {
    global $lang;
    $title = (isset($lang["upgrade_in_progress"])?$lang["upgrade_in_progress"]:"Upgrade in progress");
    $message="This system is currently being upgraded by another process. Delete filestore/tmp/process_locks/* if this process has stalled." . PHP_EOL;
    if(!$dbstructonly)
        {
        $upgrade_progress_overall=get_sysvar(SYSVAR_UPGRADE_PROGRESS_OVERALL);
        $upgrade_progress_script=get_sysvar(SYSVAR_UPGRADE_PROGRESS_SCRIPT);
        $message.=($upgrade_progress_overall===false ? '' : $upgrade_progress_overall . PHP_EOL);
        $message.=($upgrade_progress_script===false ? '' : 'Script status: ' . $upgrade_progress_script . PHP_EOL);
        }
    if(PHP_SAPI == 'cli')
        {
        echo $message;
        }
    else
        {
        echo "<h1>{$title}</h1>";
        echo nl2br($message);
        ?>
        <script>
        setTimeout(function()
            {
            window.location.reload(true);
            }, 5000);
        </script>
        <?php
        }
    }



/**
*  add link to mp3 preview file if resource is a wav file
* 
* @param array      $resource               - resource data
* @param int        $ref                    - resource ref
* @param string     $k                      - url param key
* @param array      $ffmpeg_audio_extensions - config var containing a list of extensions which will be ported to mp3 format for preview      
* @param string     $baseurl                - config base url
* @param array      $lang                   - array containing language strings         
 * 
 */
function render_audio_download_link($resource, $ref, $k, $ffmpeg_audio_extensions, $baseurl, $lang)
{

// if resource is a .wav file and user has permissions to download then allow user also to download the mp3 preview file if available
// resources with extension in $ffmpeg_audio_extensions will always create an mp3 preview file 
    
    $path                       = get_resource_path($resource['ref'],true,"",false,"mp3");
    $resource_download_allowed  = resource_download_allowed($ref,'',$resource["resource_type"]);
    $size_info                  = array('id' => '', 'extension' => 'mp3');

    if (in_array($resource['file_extension'], $ffmpeg_audio_extensions) && file_exists($path) && $resource_download_allowed)
        {
        ?>
        <tr class="DownloadDBlend">
            <td class="DownloadFileName">
                <h2><?php echo escape($lang['mp3_preview_file']); ?></h2>
                <p><?php echo formatfilesize(filesize_unlimited($path)); ?></p>
            </td>
            <?php add_download_column($ref,$size_info, true); ?>
        </tr>
        <?php
        }   
}


/**
 * Render a table based on ResourceSpace data to include sorting by various columns
 *
 * @param  array $tabledata - This must be constructed as detailed below
 * 
 * Required elements:-
 * 
 * "class"  Optional class to add to table div
 * "headers"  - Column headings using the identifier as the index,
 *  - name - Title to display
 *  - Sortable - can column be sorted?
 *  - width - Optional column width
 * 
 * "orderbyname"    - name of variable used on page to determine orderby (used to differentiate from standard search values)
 * "orderby"        - Current order by value
 * "sortbyname"     - name of variable used on page to determine sort
 * "sort"           - Current sort
 * "defaulturl"     - Default URL to construct links
 * "modal"          - Open links in modal? (false by default)
 * "params"         - Current parameters to use in URL
 * "actions"        - Optional trusted, server-rendered HTML controls to place beside the
 *                    page-size counter in a table-actions div. Requires "pager".
 * "pager"          - Pager settings 
 *  - current page
 *  - total pages
 * "data"          - Array of data to display in table, using header identifers as indexes
 *  - If "rowid" is specified this will be used as the id attribute for the <tr> element
 *  - "cell_links" maps header identifiers to URLs for linked plain text cells.
 *  - The "alerticon" can be used to specify a CSS class to use for a row status icon
 *  - An additional 'tools' element can be included to add custom action icons
 *  - "icon" - Lucide class to use for icon
 *  - "text" - title attribute
 *  - "url" - URl to link to
 *  - "url:class" - The styling classes for the URL. Type: string. This tool property is optional.
 *  - "modal" - (boolean) Open link in modal?
 *  - "onclick" - OnClick action to add to icon
 *  
 *   e.g.
 * 
 *   array(
 *       "icon"=>"icon-trash-2",
 *       "text"=>$lang["action-delete"],
 *       "url"=>"",
 *       "modal"=>false,
 *       "onclick"=>"delete_job(" . $jobs[$n]["ref"] . ");return false;"
 *       );
 *
 *   array(
 *       "icon"=>"icon-info",
 *       "text"=>$lang["job_details"],
 *       "url"=>generateURL($baseurl . "/pages/job_details.php",array("job" => $jobs[$n]["ref"])),
 *       "modal"=>true,
 *       );
 * 
 * @param string|null $empty_message Optional translated paragraph to show in place of an empty table.
 * @return void
 */
function render_table($tabledata, ?string $empty_message = null)
{
    global $list_display_array, $lang, $default_perpage_list;
    if ($tabledata['data'] === [] && $empty_message !== null) {
        echo '<p>' . escape($empty_message) . '</p>';
        return;
    }

    $modal = isset($tabledata["modal"]) && $tabledata["modal"];
    $alertcolumn = count(array_column($tabledata["data"],'alerticon')) > 0;
    if(isset($tabledata["pager"]))
        {          
        $pageroptions = array(
            "curpage" => $tabledata["pager"]["current"],
            "totalpages" => $tabledata["pager"]["total"],
            "per_page" => isset($tabledata["pager"]["per_page"]) ? $tabledata["pager"]["per_page"] : $default_perpage_list,
            "break" => isset($tabledata["pager"]["break"]) ? $tabledata["pager"]["break"] : true,
            "scrolltotop" => isset($tabledata["pager"]["scrolltotop"]) ? $tabledata["pager"]["scrolltotop"] : true,
            "url" => $tabledata["defaulturl"],
            "url_params" => $tabledata["params"],
            );
        echo '<div class="TopInpageNav TableNav">';
        if (isset($tabledata['actions'])) {
            echo '<div class="table-actions">';
        }
        echo '<div class="InpageNavLeftBlock' . (isset($tabledata['actions']) ? ' count' : '') . '">'
            . escape($lang["resultsdisplay"]) . ': ';
        // Show per page options
        $list_display_array["all"] = 99999;
        $pplinks = array();
        foreach($list_display_array as $ldopt => $ldnum)
            {
            $lpp_name = isset($lang[$ldopt]) ? $lang[$ldopt] : $ldnum;
            if ($pageroptions["per_page"] == $ldnum)
                {
                $pplinks[] =  "<span class='Selected'>" . escape($lpp_name) . "</span>";
                }
            else
                {
                if(isset($tabledata["params"]["search_go"]))
                    {
                    $tabledata["params"]["search_go"] = "";
                    }
                $perpageurl = generateURL($pageroptions["url"],$tabledata["params"], array("per_page"=>$ldnum));
                $pplinks[] = "<a onclick='return " . ($modal ? "Modal" : "CentralSpace") . "Load(this, true);' href='" . 
                $perpageurl . "'>" . $lpp_name . "</a>";
                }
            }
        echo implode("&nbsp;|&nbsp;", $pplinks);
        echo "</div> <!-- End of InpageNavLeftBlock per page div -->";
        if (isset($tabledata['actions'])) {
            echo '<div class="responsive-controls">' . $tabledata['actions'] . '</div></div>';
        }
        echo "<div class='TablePagerHolder'>";
        pager(false, true,$pageroptions);
        echo "</div></div>";
        }
    echo "<div class='Listview " . (isset($tabledata["class"]) ? escape($tabledata["class"]) : "") . "'>\n";
    echo "<table border='0' cellspacing='0' cellpadding='0' class='ListviewStyle'>\n";
    echo "<tbody><tr class='ListviewTitleStyle'>\n";
    if($alertcolumn)
        {
        echo "<th id='RowAlertStatus' style='width: 10px;'></th>";
        }
    foreach($tabledata["headers"] as $header=>$headerdetails)
        {
        echo "<th " . ($headerdetails["name"]==$lang["tools"] ? "class='ListTools'" : "") . (isset($headerdetails["width"]) ? ("style='width:" . escape($headerdetails["width"]) . "'") : "") . ">";
        if (!empty($headerdetails["sortable"]))
            {
            $revsort = ($tabledata["sort"]=="ASC") ? "DESC" : "ASC";
            echo "<a href='" . generateURL($tabledata["defaulturl"],$tabledata["params"],array($tabledata["orderbyname"]=>$header,$tabledata["sortname"]=>($tabledata["orderby"] == $header ? $revsort : $tabledata["sort"]))) . "' onclick='return " . ($modal ? "Modal" : "CentralSpace") . "Load(this, true);'>" . escape($headerdetails["name"]);
            if($tabledata["orderby"] == $header)
                {
                // Currently sorted by this column
                echo "<span class='" . $revsort . "'></span>";
                }
            echo "</a>";
            }
        else
            {
            echo escape($headerdetails["name"]);
            }
        
        
        echo "</th>";
        }
    echo "</tr>\n"; // End of table header row

    if(count($tabledata["data"]) == 0)
        {
        echo "<tr><td colspan='" . (strval(count($tabledata["headers"]))) . "'>" . escape($lang["no_results_found"]) . "</td></tr>\n";
        }
    else
        {
        foreach($tabledata["data"] as $rowdata)
            {
            $rowid = isset($rowdata["rowid"]) ? " id='" . escape($rowdata["rowid"])  . "'" : "";
            if(isset($rowdata["rowlink"]))
                {
                $rowid .=  " class='row_clickable' data-link='" . escape($rowdata["rowlink"]) . "'";
                }
            echo "<tr" . $rowid . ">";

            if(isset($rowdata['alerticon']))
                {
                echo "<td><i class='" . escape($rowdata['alerticon']) . "' title = '" . escape($rowdata['alerticontitle'] ?? "") . "'></i></td>";
                }
            elseif($alertcolumn)
                {
                echo "<td></td>";
                }
            foreach($tabledata["headers"] as $header=>$headerdetails)
                {
                if(isset($rowdata[$header]))
                    {
                    echo "<td>";
                    // Data is present
                    if (isset($rowdata['cell_links'][$header])) {
                        echo '<a href="' . escape($rowdata['cell_links'][$header]) . '">'
                            . escape($rowdata[$header]) . '</a>';
                    } elseif ($header == "tools") {
                        echo "<div class='ListTools'>";
                        foreach($rowdata["tools"] as $toolitem)
                            {
                            echo "<a href='" . escape($toolitem["url"]) . "' class=\"" . escape($toolitem['url:class'] ?? '') . "\" onclick='";
                            if(isset($toolitem["onclick"]))
                                {
                                echo escape($toolitem["onclick"]);
                                }
                            else
                                {
                                echo "return " . ($toolitem["modal"] ? "Modal" : "CentralSpace") . "Load(this,true);";
                                }
                            echo "' title='" . escape($toolitem["text"]) . "'><i aria-hidden='true' class='" . escape($toolitem["icon"]) . "'></i>&nbsp;" . escape($toolitem["text"]) . "</a>";
                            }
                        echo "</div>";
                        }
                    else
                        {
                        echo (isset($headerdetails["html"]) && (bool)$headerdetails["html"]) 
                                ? strip_tags_and_attributes($rowdata[$header], array("a","input"), array("href", "target", "type", "class", "onclick", 'name', 'value', 'title')) 
                                : escape($rowdata[$header]);
                        }
                    echo "</td>";
                    }
                else
                    {
                    echo "<td></td>\n";
                    }
                }
            echo "</tr>\n";
            }
        }
    echo '</tbody>
    </table>
    </div>
    
    <script>
    jQuery(document).ready(function()
        {
        jQuery(".row_clickable").click(function (e, row, $element)
            {
            return ModalLoad(jQuery(this).data(\'link\'), true);
            });
        });
    </script>';
    }

/**
 * Render multimensional array or object to display within table cells
 *
 * @param  array $array
 * @return void
 */
function render_array_in_table_cells($array)
    {
    foreach($array as $name => $value)
        {
        echo '<table class="TableArray">';
        echo "<tr><td width='50%'>";
        echo escape($name);
        echo "</td><td width='50%'>";

        if(is_array($value))
            {
            render_array_in_table_cells($value);
            }
        elseif(is_bool($value))
            {
            echo $value ? "TRUE" : "FALSE";
            }
        else
            {
            echo escape((string)$value);
            }
                
        echo "</td></tr>";
        echo "</table>";
        }
    }

/**
* Render the top page error style version
* 
* @param string $err_msg Error message
*/
function render_top_page_error_style(string $err_msg): void
    {
    if(trim($err_msg) === '')
        {
        return;
        }

    ?><div class="PageInformal"><?php echo escape($err_msg); ?></div><?php
    }


/**
* Render a FormHelper. These are used in forms, to provide extra information to the user to a question.
* 
* @param string $txt Help text
* @param string $id  Div ID
* @param array  $ctx Contextual data
*/
function render_question_form_helper(string $txt, string $id, array $ctx)
    {
    $txt = trim($txt);
    $id = trim($id);

    if($txt === '' || $id === '')
        {
        return;
        }

    $ctx_class = (isset($ctx['class']) && is_array($ctx['class']) ? $ctx['class'] : array());
    $ctx_style = (isset($ctx['style']) && is_string($ctx['style']) ? $ctx['style'] : ''); # Use a class if possible!


    $class = escape(join(' ', array_merge(array('FormHelp'), $ctx_class)));
    $style = (trim($ctx_style) !== '' ? sprintf(' style="%s"', escape($ctx_style)) : '');
    ?>
    <div id="help_<?php echo escape($id); ?>" class="<?php echo $class; ?>"<?php echo $style; ?>>
        <div class="FormHelpInner"><?php echo escape($txt); ?></div>
    </div>
    <?php
    }


/**
* Render an HTML hidden input
* 
* @param string $name  Input name
* @param string $value Input value
*/
function render_hidden_input(string $name, string $value)
    {
    ?>
    <input type="hidden" name="<?php echo escape($name); ?>" value="<?php echo escape($value); ?>">
    <?php
    }

/**
 * Renders a dropdown for selecting the workflow state of a resource.
 *
 * This function generates a dropdown menu with various workflow states, 
 * allowing the user to select the current state of the resource. 
 * The available options are based on permission checks and additional states defined globally.
 *
 * @param int|null $current The currently selected state, if any.
 * @param bool $checkaccess Indicates whether to check user permissions for each state.
 */
function render_workflow_state_question($current=null, $checkaccess=true)
    {
    global $additional_archive_states, $lang;
    $statusoptions = array();
    for ($n=-2;$n<=3;$n++)
        {
        if (!$checkaccess || checkperm("e" . $n) || $n==$current)
            {
            $statusoptions[$n] =  isset($lang["status" . $n]) ?  $lang["status" . $n] : $n;
            }
        }
    foreach ($additional_archive_states as $additional_archive_state)
        {
        if (!$checkaccess || checkperm("e" . $additional_archive_state) || $additional_archive_state==$current)
            {
            $statusoptions[$additional_archive_state] =  isset($lang["status" . $additional_archive_state]) ?  $lang["status" . $additional_archive_state] : $additional_archive_state;
            }
        }
    
    render_dropdown_question($lang["status"], "share_status", $statusoptions, $current, " class=\"stdWidth\"");
    }

/**
 * Renders a question field for setting a share password.
 *
 * This function generates an HTML input field where users can set or change 
 * the password for shared access to a resource. It includes functionality to 
 * toggle password visibility and indicates if the password is required.
 *
 * @param bool $blank Indicates if the password field should be left blank (default is true).
 * @param string $id_prefix Prefix used to distinguish simultaneously mounted share forms.
 */
function render_share_password_question($blank=true, string $id_prefix = '')
    {
    global $lang, $share_password_required; 
    ?>
    <div class="Question share-password-question">
    <label for="<?php echo escape($id_prefix); ?>sharepassword"><?php echo strip_tags_and_attributes($lang["share-set-password"]); echo $share_password_required ? '<sup>*</sup>' : ''; ?></label>
    <input type="password" <?php echo $share_password_required ? 'required' : ''; ?> id="<?php echo escape($id_prefix); ?>sharepassword" name="sharepassword" autocomplete="new-password" maxlength="40" class="stdwidth" value="<?php echo $blank ? "" : escape($lang["password_unchanged"]); ?>">
    <span class="icon-eye-off infield-icon" id="<?php echo escape($id_prefix); ?>share-password-icon" onclick="togglePassword(this.previousElementSibling.id);"></span>
    <script>

    function togglePassword(pwdelement)
        {
        const input = jQuery(document.getElementById(pwdelement));
        if (input.attr("type") == "password")
            {
            input.attr("type", "text");
            input.next('.infield-icon').removeClass('icon-eye-off').addClass('icon-eye');
            }
        else
            {
            input.attr("type", "password");
            input.next('.infield-icon').removeClass('icon-eye').addClass('icon-eye-off');
            }
        }
    var passInput="";
    var passState="(unchanged)";
    var passHistory="";
    function pclick(id) 
        {
        // Set to password mode
        document.getElementById(id).type="password";
        document.getElementById(id).value=passState;
        document.getElementById(id).select();
        }
    function pblur(id) 
        {
        // Copy keyed input other than bracketed placeholders to hidden password
        passInput = document.getElementById(id).value;
        if(passInput!="(unchanged)" && passInput!="(changed)") 
            {
            document.getElementById("sharepassword").value=passInput; 
            passState="(changed)";
            }
        // Return to text mode showing the appropriate bracketed placeholder
        document.getElementById(id).value=passState;
        document.getElementById(id).type="text";
        }
    </script>
    </div>
    <?php
    }

    
/**
 * Get required rows and columns for use when displaying radio buttons in a table 
 *
 * @param  array $options   Array of text options
 * @return array            (Number of rows, number of columns)
 */
function radio_get_layout($options)
    {
    $l = average_length($options);
    
    $cols = 10;
    if($l > 5) 
        {
        $cols = 6;
        }

    if($l > 10)
        {
        $cols = 4;
        }

    if($l > 15)
        {
        $cols = 3;
        }

    if($l > 25)
        {
        $cols = 2;
        }

    $rows = ceil(count($options) / $cols);
    return array($rows, $cols);
    }


/**
* render_radio_buttons_question - Used to display a question with radio buttons
* 
* @param string $label     Label of question
* @param string $inputname Name of input field
* @param array  $options   Array of options (value and text pairs) (eg. array('pixelwidthmin'=>'From','pixelwidthmin'=>'To')
* @param string $current   The current selected value
* @param string $extra     Extra attributes used on the selector element
* @param bool   $listview  Show as vertical list? (false for table view)
* @param array  $ctx       Rendering context. Should be used to inject different elements (e.g set the div class, add onclick for select)
* 
* @return void
*/
function render_radio_buttons_question($label, $inputname, $options = array(), $current="", $extra="", $listview=false, array $ctx = array())
    {
    $div_class = array("Question");
    if(isset($ctx["div_class"]) && is_array($ctx["div_class"]) && !empty($ctx["div_class"]))
        {
        $div_class = array_merge($div_class, $ctx["div_class"]);
        }

    $onchange = (isset($ctx["onchange"]) && trim($ctx["onchange"]) != "" ? trim($ctx["onchange"]) : "");
    $onchange = ($onchange != "" ? sprintf("onchange=\"%s\"", $onchange) : "");

    $extra .= " {$onchange}";

    list($rows,$cols) = radio_get_layout(array_values($options));
    if($listview)
        {
        $cols=1;
        }
    ?>
    <div class="<?php echo implode(" ", $div_class); ?>">
        <label><?php echo $label; ?></label>
        
        <table id="<?php echo $inputname  . "_radio_table"; ?>" class="radioOptionTable" cellpadding="3" cellspacing="3">                    
            <tbody>
                <tr>
                <?php 
                $row = 1;
                $col = 1;

                foreach($options as $optionvalue=>$optiontext)
                    {
                    if($col > $cols) 
                        {
                        $col = 1;
                        $row++; ?>
                        </tr>
                        <tr>
                        <?php 
                        }
                    $col++;
                    ?>
                    <td width="10" valign="middle">
                        <input type="radio"
                            id="radio_<?php echo escape($optionvalue); ?>"
                            name="<?php echo $inputname; ?>"
                            value="<?php echo escape($optionvalue); ?>"
                        <?php
                        if($current == $optionvalue)
                                {
                                ?>
                                checked
                                <?php
                                }?>>
                    </td>
                    <td align="left" valign="middle">
                        <label class="customFieldLabel"
                            for="radio_<?php echo escape($optionvalue); ?>"
                            ><?php echo escape($optiontext); ?></label>
                    </td>
                    <?php 
                    } 
                    ?>
                </tr>
            </tbody>
        </table>
        <div class="clearerleft"></div>
    </div>
    <?php
    }
/**
 * Render a user message for use in conversation view
 *
 * @param array $message  Message data from message_get_conversation()
 * @return void
 */
function render_message($message="")
    {
    global $userref;
    $msgdata = array();
    if($message == "")
        {
        // Template
        $msgdata[] = "%%CLASSES%%"; // %%CLASSES%%
        $msgdata[] = ""; // EXTRA 
        $msgdata[] = "%%PROFILEIMAGE%%";  // %%PROFILEIMAGE%%
        $msgdata[] = "%%MESSAGE%%"; // %%MESSAGE%%
        }
    else
        {
        $udata = get_user($message["owner"]);
        if($udata["ref"] == $userref)
            {
            $msgdata[] = "user_message own_message"; // %%CLASSES%%
            }
        else
            {
            $msgdata[] = "user_message"; // %%CLASSES%%
            }
        $sendername = isset($udata["fullname"]) && trim($udata["fullname"]) != "" ? $udata["fullname"] : $udata["username"];

        $msgdata[] = ""; // EXTRA 

        $pimage = get_profile_image($message["owner"]);
        if($pimage == "")
            {
            $msgdata[] = "<i title='" . escape($sendername) . "' aria-hidden='true' class='icon-user lucide-lg ProfileImage'></i>";  // %%PROFILEIMAGE%%
            }
        else
            {
            $msgdata[] = "<img title='" . escape($sendername) . "' alt='" . escape($sendername) . "' class='ProfileImage' src='" . $pimage . "'>";  // %%PROFILEIMAGE%%
            }  
        $msgdata[] = escape($message["message"]);  // %%MESSAGE%%     
        }

    $messagehtml = "<div class='%%CLASSES%%' %%EXTRA%%>
        <div class='message_content'>
            <div class='profileimage'>
            %%PROFILEIMAGE%%
            </div>
            <div class='user_message_text'>%%MESSAGE%%</div>
        </div>
        <div class='clearerleft'></div>
    </div>";


    echo str_replace(array("%%CLASSES%%","%%EXTRA%%","%%PROFILEIMAGE%%","%%MESSAGE%%"),$msgdata,$messagehtml);
    }


/**
 * Render the antispam Question form section
 */
function render_antispam_question()
    {
    global $scramble_key, $lang;

    $rndword = array_merge(range('0', '9'), range('A', 'Z'));
    shuffle($rndword);
    $timestamp=time();
    $rndwordarray=  array_slice ($rndword , 0,6);
    $code = implode('', $rndwordarray);
    $rndcode= hash("SHA256", $code .  $scramble_key . $timestamp);
    $height = 50; //CAPTCHA image height
    $width = 160; //CAPTCHA image width
    $font_size = 25; //CAPTCHA Font size
    $font=__DIR__. "/../gfx/fonts/vera.ttf";

    $capimage = imagecreate($width, $height);
    imagecolorallocate($capimage, 245, 245, 245);
    $textcolor = imagecolorallocate($capimage, 34, 34, 34);
    $green = ImageColorAllocate($capimage, 121, 188, 65);

    ImageRectangle($capimage,0,0,$width-1,$height-1,$green); 
    imageline($capimage, 0, $height/2, $width, $height/2, $green); 
    imageline($capimage, $width*4/5, 2, $width*4/5, $height, $green);
    imageline($capimage, $width*3/5, 2, $width*3/5, $height, $green);
    imageline($capimage, $width*2/5, 2, $width*2/5, $height, $green);
    imageline($capimage, $width/5, 2, $width/5, $height, $green);
    
    $n=0;
    foreach($rndwordarray as $rndletter)
        {
        imagefttext($capimage, $font_size,rand(-20, 20), 10 + (24*$n), rand(25, 45), $textcolor, $font, $rndletter);
        $n++;
        }
        
    ob_start();
    imagegif($capimage);
    $imagedata = ob_get_contents();
    ob_end_clean();

    $test_env_data_code = defined('RS_TEST_MODE') ? sprintf('data-test-antispam-code="%s"', escape($code)) : '';
    ?>
    <div class="field-input">
        <input type="hidden" name="antispamcode" value="<?php echo $rndcode; ?>">
        <input type="hidden" name="antispamtime" value="<?php echo $timestamp; ?>">
        <label for="antispam"><?php echo escape($lang["antispam"]); ?><br></label> 
        <div class="field-hint-text"><?php echo escape($lang["enterantispamcode"]); ?></div>
        <div 
            id="AntiSpamImage"
            title="Anti-spam image"
            style="
                margin: 4px 0 0 0;
                background: url(data:image/gif;base64,<?php echo base64_encode($imagedata); ?>) top left no-repeat;
                height: <?php echo $height; ?>px;
                width: <?php echo $width; ?>px;
                display: inline-block;
        ">
        </div>
        <input type="text" name="antispam_user_code" value="" <?php echo $test_env_data_code; ?>>
        <input type=text name="antispam" id="antispam" value="" required>     
    </div>
    <?php
    }

/**
 * Renders a 'fixed' text question - not an input but to display information or values that cannot be changed
 *
 * @param  string $label        Question label
 * @param  string $text         Fixed text
 * @param  string $helptext     Optional help text
 * @param  string $helptext     Optional div identifier
 *
 */
function render_fixed_text_question(string $label, string $text, string $helptext = "", string $divid = ""): void
{
    $fixed_html = '
        <div class="Question" %identifier>
            <label>%label</label>
            <div class="Fixed">%text</div>
            <div class="clearerleft"></div>
            %helptextdiv
        </div>';

    $help_html = '
        <div class="FormHelp" style="padding:0; clear:left;" >
            <div class="FormHelpInner">%helptext</div>
        </div>';

    $replace = [
        "%identifier" => (trim($divid) != '' ? ' id="' . escape($divid) . '"' : ''),
        "%label" => escape($label),
        "%text" => escape($text),
        "%helptextdiv" => (trim($helptext) != "" ? str_replace("%helptext", escape($helptext), $help_html) : ""),
    ];

     echo str_replace(array_keys($replace),$replace,$fixed_html);
}


/**
 * Output encoding for HTML context when unsafe input is rendered inside it
 * 
 * @return string
 */
function escape(string $unsafe): string
{
    return htmlspecialchars($unsafe, ENT_QUOTES | ENT_SUBSTITUTE);
}

/**
 * Output encoding for Javascript (JS) context. Allows PHP code to embed data as a JS value by producing a JS-compatible
 * literal for the common JSON types.
 * IMPORTANT: encoding failures result in NULL. 
 *
 * @example echo 'const x = ' . encode_js_value($value) . ';';
 * @see https://www.resourcespace.com/knowledge-base/developers/security/injection
 */
function encode_js_value(mixed $unsafe): string
{
    $use_error_exception_cache = $GLOBALS['use_error_exception'] ?? false;
    $GLOBALS['use_error_exception'] = true;
    try {
        $encoded_val = json_encode(
            $unsafe,
            JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_QUOT
            | JSON_HEX_APOS
            | JSON_UNESCAPED_SLASHES
            | JSON_INVALID_UTF8_SUBSTITUTE
            | JSON_THROW_ON_ERROR
        );
    } catch (\JsonException $e) {
        debug("Failed to encode value for JS context. Reason: {$e}");
        $encoded_val = 'null';
    }
    $GLOBALS['use_error_exception'] = $use_error_exception_cache;

    return $encoded_val;
}


/**
 * HTML aware function to break up long words onto multiple lines for
 * PDF generation where CSS text wrapping can't be used
 * 
 * @param  string $html     HTML/text to be processed
 * @param  int    $length   Maximum word length
 * @return string 
 * 
 */
function html_break_long_words(string $html, int $length): string {
    
    // Regex to match tags and text separately
    preg_match_all('/<[^>]+>|[^<]+/', $html, $matches);

    $output = '';

    foreach ($matches[0] as $part) {
        if ($part[0] === '<') {
            // If it's an HTML tag, add it to the output as-is
            $output .= $part;
        } else {
            // If it's plain text, process it for long words
            $words = preg_split('/(\s+)/', $part, -1, PREG_SPLIT_DELIM_CAPTURE);

            foreach ($words as $word) {
                if (strlen($word) > $length) {
                    // Insert <br> tags between chunks only
                    $word = wordwrap($word, $length, '<br>', true);
                }
                $output .= $word;
            }
        }
    }

    return $output;
}


/**
 * Renders a Lucide icon selector question
 * Requires lib/lucide/icon_classes.php to be included in the page using the function
 *
 * @param  string $label
 * @param  string $name     Input name
 * @param  string $current  Current value
 * 
 * @return void
 */
function render_lucide_icon_selector(string $label="",string $name="icon",string $current="")
{
    global $lang, $lucide_icons;

    if (trim($label) == "") {
        $label = $lang["property-icon"];
    }

    ?>
    <div class="Question">
        <label><?php echo escape($label) ?></label>
        <?php $blank_icon = ($current == "" || !in_array($current, $lucide_icons)); ?>
        <div id="iconpicker-question">
            <input name="<?php echo escape($name) ?>" type="text" id="iconpicker-input" value="<?php echo escape($current)?>" /><span id="iconpicker-button"><i class="icon-<?php echo $blank_icon ? 'chevron-down' : escape($current)?>" id="iconpicker-button-lucide"></i></span>
        </div>
        <div id="iconpicker-container">
            <div class="iconpicker-title">
                <input type="text" id="iconpicker-filter" placeholder="<?php echo escape($lang['icon_picker_placeholder']) ?>" onkeyup="filterIcons()">
            </div>
            <div class="iconpicker-content">
                <?php foreach ($lucide_icons as $icon_name)
                    {
                    ?>
                    <div class="iconpicker-content-icon" data-icon="<?php echo escape(trim($icon_name)) ?>" title="<?php echo escape(trim($icon_name)) ?>">
                        <i class="icon-<?php echo escape(trim($icon_name)) ?>"></i>
                    </div>
                    <?php
                    } ?>
            </div>
        </div>
        <div class="clearerleft"> </div>
    </div>

    <script type="text/javascript">

    jQuery("#iconpicker-button").click(function() {
        jQuery("#iconpicker-container").toggle();
    });

    jQuery("#iconpicker-input").focus(function() {
        jQuery("#iconpicker-container").show();
    });

    jQuery(".iconpicker-content-icon").click(function() {
        var icon_name = jQuery(this).data("icon");
        jQuery("#iconpicker-input").val(icon_name);
        jQuery("#iconpicker-button i").attr("class","icon-" + icon_name);
    });

    jQuery(document).mouseup(function(e) {
        var container = jQuery("#iconpicker-container");
        var question = jQuery("#iconpicker-question");

        if (!container.is(e.target) && container.has(e.target).length === 0
            && !question.is(e.target) && question.has(e.target).length === 0) {
            container.hide();
        }
    });

    function filterIcons() {
        filter_text = document.getElementById("iconpicker-filter");
        var filter_upper = filter_text.value.toLowerCase();

        container = document.getElementById("iconpicker-container");
        icon_divs = container.getElementsByClassName("iconpicker-content-icon");

        for (i = 0; i < icon_divs.length; i++) {
            icon_short_name = icon_divs[i].getAttribute("data-icon");
            if (icon_short_name.toLowerCase().indexOf(filter_upper) > -1) {
                icon_divs[i].style.display = "inline-block";
            } else {
                icon_divs[i].style.display = "none";
            }
        }
    }

    </script>
    <?php
    }


/**
 * Render all related resources on view page
 *
 * @param array $context Array with all required info from the view page
 *
 * @return void
 *
 */
function display_related_resources($context)
{
    $ref                        =  $context["ref"] ?? 0;
    $k                          =  $context["k"] ?? "";
    $userref                    =  $context["userref"] ?? 0;
    $arr_related                =  $context["relatedresources"] ?? [];
    $internal_share_access      =  $context["internal_share_access"] ?? false;
    $related_restypes           =  $context["related_restypes"] ?? [];
    $relatedtypes_shown         =  $context["relatedtypes_shown"] ?? [];
    $edit_access                =  $context["edit_access"] ?? false;
    $urlparams                  =  $context["urlparams"] ?? ["ref" => $ref];

    global $baseurl, $baseurl_short, $lang, $view_title_field, $sort_relations_by_filetype, $related_resources_title_trim, $sort_relations_by_restype, $metadata_template_title_field, $metadata_template_resource_type;

    $allrestypes = get_resource_types();
    $allrestypes_names = array_column($allrestypes, 'name', 'ref');
    $render_related = checkperm("s") && ($k == "" || $internal_share_access);
    if (
        $ref == 0
        || (
            (
                !$render_related                // Do you have permission to see the related resources
                || !is_array($arr_related)      // Would there be any resources to populate it with
                || count(array_diff(array_column($arr_related, "resource_type"), $relatedtypes_shown)) === 0
            )
            && !$edit_access                    // If there aren't resources but you have access to add
        )                                       // related resource you still need to be able to see the div
    ) {
        return;
    }

    $use_watermark = check_use_watermark();
    ?>
    <!--Display panel for related resources-->
    <div class="RecordBox">
        <div class="RecordPanel">
            <div id="RelatedResources">
                <div class="RecordResource">
                    <div class="Title"><?php echo escape($lang["relatedresources"]); ?></div>
                    <?php
                    if ($render_related) {
                        if (count(array_diff(array_column($arr_related, "resource_type"), $relatedtypes_shown)) > 0) {
                            ?>
                            <a href="<?php echo generateURL($baseurl . '/pages/search.php', ['search' => "!related$ref", 'restypes' => '']); ?>"
                                onClick="return CentralSpaceLoad(this,true);">
                                <?php echo LINK_CARET . escape($lang["clicktoviewasresultset"]); ?>
                            </a>
                            <div class="clearerleft"></div>
                            <?php
                        }
                        if ($sort_relations_by_filetype) {
                            // Sort by file extension
                            $related_file_extensions = array_unique(array_column($arr_related, "file_extension"));
                            foreach ($related_file_extensions as $rext) {
                                ?>
                                <h4><?php echo escape((string) $rext); ?></h4>
                                <?php
                                // loop and display the results by file extension
                                for ($n = 0; $n < count($arr_related); $n++) {
                                    if (in_array($arr_related[$n]["resource_type"], $relatedtypes_shown)) {
                                        // Don't show this type again.
                                        continue;
                                    }
                                    if ($arr_related[$n]["file_extension"] == $rext) {
                                        $rref = $arr_related[$n]["ref"];
                                        $title = $arr_related[$n]["field" . $view_title_field];
                                        $access = get_resource_access($rref);
                                        $safeviewlink = generateURL(
                                            $baseurl . "/pages/view.php",
                                            ["ref"  => (int) $rref, "search" => "!related" . $ref]
                                        );
                                        // Swap title fields if necessary
                                        if (
                                            isset($metadata_template_title_field)
                                            && isset($metadata_template_resource_type)
                                            && $arr_related[$n]['resource_type'] == $metadata_template_resource_type
                                        ) {
                                            $title = $arr_related[$n]["field" . $metadata_template_title_field];
                                        }
                                        ?>
                                        <div class="CollectionPanelShell">
                                            <table border="0" class="CollectionResourceAlign">
                                                <tr>
                                                    <td>
                                                        <a href="<?php echo $safeviewlink; ?>"
                                                            onClick="return CentralSpaceLoad(this,true);">
                                                            <?php
                                                            $thumbnail = get_resource_preview($arr_related[$n], ["col"], $access, $use_watermark);
                                                            if ($thumbnail !== false) {
                                                                render_resource_image(
                                                                    $arr_related[$n],
                                                                    $thumbnail['url'],
                                                                    'collection',
                                                                    $thumbnail['blurhash']
                                                                );
                                                            } else {
                                                                echo get_nopreview_html((string) $arr_related[$n]["file_extension"], $arr_related[$n]['resource_type']);
                                                            } ?>
                                                        </a>
                                                    </td>
                                                </tr>
                                            </table>
                                        <div class="CollectionPanelInfo">
                                            <a href="<?php echo $safeviewlink; ?>"
                                                onClick="return CentralSpaceLoad(this,true);">
                                                <?php echo escape(tidy_trim(i18n_get_translated($title), $related_resources_title_trim)); ?>
                                            </a>&nbsp;
                                        </div>
                                        <?php hook("relatedresourceaddlink"); ?>
                                        </div>
                                        <?php
                                    }
                                }
                                ?>
                                <div class="clearerleft"> </div>
                                <?php
                            } // End of display loop by resource extension
                        // End of IF sorted relations by extension
                        } elseif ($sort_relations_by_restype) {
                            foreach ($related_restypes as $rtype) {
                                if (in_array($rtype, $relatedtypes_shown)) {
                                    // Don't show this type again.
                                    continue;
                                }
                                ?>
                                <h4><?php echo escape($allrestypes_names[$rtype]); ?></h4>
                                <?php
                                // Loop and display the results by file extension
                                for ($n = 0; $n < count($arr_related); $n++) {
                                    if ($arr_related[$n]["resource_type"] == $rtype) {
                                        $rref = $arr_related[$n]["ref"];
                                        $title = $arr_related[$n]["field" . $view_title_field];
                                        $access = get_resource_access($rref);
                                        $safeviewlink = generateURL(
                                            $baseurl . "/pages/view.php",
                                            ["ref"  => (int) $rref, "search" => "!related" . $ref]
                                        );
                                        // Swap title fields if necessary
                                        if (
                                            isset($metadata_template_title_field)
                                            && isset($metadata_template_resource_type)
                                            && $arr_related[$n]['resource_type'] == $metadata_template_resource_type
                                        ) {
                                            $title = $arr_related[$n]["field" . $metadata_template_title_field];
                                        }
                                        ?>
                                        <!--Resource Panel-->
                                        <div class="CollectionPanelShell">
                                            <table border="0" class="CollectionResourceAlign">
                                                <tr>
                                                    <td>
                                                        <a href="<?php echo $safeviewlink; ?>"
                                                            onClick="return CentralSpaceLoad(this,true);">
                                                            <?php
                                                            $thumbnail = get_resource_preview($arr_related[$n], ["col"], $access, $use_watermark);
                                                            if ($thumbnail !== false) {
                                                                render_resource_image(
                                                                    $arr_related[$n],
                                                                    $thumbnail['url'],
                                                                    'collection',
                                                                    $thumbnail['blurhash']
                                                                );
                                                            } else {
                                                                echo get_nopreview_html((string) $arr_related[$n]["file_extension"], $arr_related[$n]['resource_type']);
                                                            } ?>
                                                        </a>
                                                    </td>
                                                </tr>
                                            </table>
                                        <div class="CollectionPanelInfo">
                                            <a href="<?php echo $safeviewlink; ?>" onClick="return CentralSpaceLoad(this,true);">
                                                <?php echo escape(tidy_trim(i18n_get_translated($title), $related_resources_title_trim)); ?>
                                            </a>&nbsp;
                                        </div>
                                        <?php hook("relatedresourceaddlink"); ?>
                                        </div>
                                        <?php
                                    } // End of this resource type
                                } // End of $arr_related
                                ?>
                                <div class="clearerleft"> </div>
                                <?php
                            } // End of display loop by resource extension
                        // End of IF sorted relations
                        } else {
                            // Related resources (default view)
                            for ($n = 0; $n < count($arr_related); $n++) {
                                if (in_array($arr_related[$n]["resource_type"], $relatedtypes_shown)) {
                                    // Don't show this type again.
                                    continue;
                                }
                                $rref = $arr_related[$n]["ref"];
                                $title = $arr_related[$n]["field" . $view_title_field];
                                $access = get_resource_access($rref);
                                $safeviewlink = generateURL(
                                    $baseurl . "/pages/view.php",
                                    ["ref"  => (int) $rref, "search" => "!related" . $ref]
                                );
                                // Swap title fields if necessary
                                if (
                                    isset($metadata_template_title_field)
                                    && isset($metadata_template_resource_type)
                                    && $arr_related[$n]["resource_type"] == $metadata_template_resource_type
                                ) {
                                    $title = $arr_related[$n]["field" . $metadata_template_title_field];
                                }
                                ?>
                                <div class="CollectionPanelShell">
                                    <table border="0" class="CollectionResourceAlign">
                                        <tr>
                                            <td>
                                                <a href="<?php echo $safeviewlink; ?>"
                                                    onClick="return CentralSpaceLoad(this,true);">
                                                    <?php
                                                    $thumbnail = get_resource_preview($arr_related[$n], ["col"], $access, $use_watermark);
                                                    if ($thumbnail !== false) {
                                                        render_resource_image(
                                                            $arr_related[$n],
                                                            $thumbnail['url'],
                                                            'collection',
                                                            $thumbnail['blurhash']
                                                        );
                                                    } else {
                                                        echo get_nopreview_html((string) $arr_related[$n]["file_extension"], $arr_related[$n]['resource_type']);
                                                    }
                                                    ?>
                                                </a>
                                            </td>
                                        </tr>
                                    </table>
                                    <div class="CollectionPanelInfo">
                                        <a href="<?php echo $safeviewlink; ?>" onClick="return CentralSpaceLoad(this,true);">
                                            <?php echo escape(tidy_trim(i18n_get_translated($title), $related_resources_title_trim)); ?>
                                        </a>&nbsp;
                                    </div>
                                    <?php hook("relatedresourceaddlink"); ?>
                                </div>
                            <?php
                            } // End of $arr_related
                        } // End related resources default display
                    } // End of if any related resources exist
                    ?>
                </div><!-- End of RecordResource -->
                <?php if ($edit_access) {
                    // Add link to create new related resource and view as result set
                    $add_related_params = [
                        "ref" => -$userref,
                        "relateto" => $ref,
                        "noupload" => "true",
                        "recordonly" => "true",
                        "collection_add" => "false",
                        "redirecturl" => generateURL($baseurl . "/pages/view.php", $urlparams),
                        ];
                    $addrelated_url = generateURL($baseurl_short . "pages/edit.php", $add_related_params);
                    ?>
                    <div class="clearerleft"></div>
                    <a href="<?php echo $addrelated_url; ?>"
                        onclick="return CentralSpaceLoad(this, true);">
                        <?php echo LINK_PLUS  . escape($lang['related_resource_create']); ?>
                    </a>
                    <?php
                }?>
            </div><!-- End of RelatedResources -->
        </div><!-- End of RecordPanel -->
        </div><!-- End of RecordBox -->
    <?php
}

/**
 * Display appropriate field constraint for use on admin_resource_type_field_edit.php e.g. single select/Number
 *
 * @param int   Metadata field ID
 * @param int   Current field type    
 * 
 * @return void
 * 
 */
function admin_resource_type_field_constraint(int $ref, int $currentvalue): void
    {
    global $lang;
    $constraint=ps_value("SELECT field_constraint value FROM resource_type_field WHERE ref=?",array("i",$ref),0, "schema");
    ?>
        <div class="clearerleft"></div>
    </div> <!-- end question -->
    <div class="Question">
        <label><?php  echo escape($lang["property-field_constraint"]) ?></label>
        <select id="field_constraint" name="field_constraint" class="stdwidth" onchange="CentralSpacePost(this.form);">

            <option value="0" <?php if ($constraint==0) { echo " selected"; } ?>><?php echo escape($lang["property-field_constraint-none"]) ?></option>
            <option value="1" <?php if ($constraint==1) { echo " selected"; } ?>><?php echo escape(($currentvalue==FIELD_TYPE_TEXT_BOX_SINGLE_LINE ? $lang["property-field_constraint-number"] : $lang["property-field_constraint-singlekeyword"]))?></option>
        </select>
        <?php
    }
    
/**
 * Render metadata field option input on admin_resource_type_field_edit.php
 *
 * @param string $propertyname          Field property/column name
 * @param string $propertytitle         Title 
 * @param string $helptext              Help text
 * @param mixed $type                   Input type (0=text,1=boolean,2=text area)
 * @param mixed $currentvalue           Current field setting
 * @param int   $fieldtype              Field type. See definitions.php
 * @param bool  $system_date_field      Is this field set as the system $date_field?
 * 
 * @return void
 * 
 */
function admin_resource_type_field_option(string $propertyname,string $propertytitle, string $helptext, $type,$currentvalue,int $fieldtype, bool $system_date_field) : void
    {
    debug_function_call("admin_resource_type_field_option",func_get_args());

    global $ref,$lang, $baseurl_short,$FIXED_LIST_FIELD_TYPES, $daterange_edtf_support, $allfields, $newfield,
    $resource_type_array, $existingrestypes, $regexp_slash_replace, $resource_type_array;
    if($propertyname=="linked_data_field")
        {
        if($fieldtype==FIELD_TYPE_DATE_RANGE && $daterange_edtf_support)
            {
            // The linked_data_field column is is only used for date range fields at present
            $propertytitle = $lang["property-field_raw_edtf"];
            }
        else
            {
            return;
            }
        }
    $resource_types=get_resource_types("",true,false,true);
    foreach($resource_types as $resource_type)
        {
        $resource_type_array[$resource_type["ref"]]=$resource_type["name"];
        }
    
    if($propertyname == 'regexp_filter')
        {
        $currentvalue = str_replace($regexp_slash_replace, '\\', (string) $currentvalue);
        }
        
    $alt_helptext=hook('rtfieldedithelptext', 'admin_resource_type_field_edit', array($propertyname));
    if($alt_helptext!==false){
        $helptext=$alt_helptext;
    }
    
    ?>
    <div class="Question" >
        <label><?php echo ($propertytitle!="") ? escape((string) $propertytitle) : escape((string) $propertyname); ?></label>
        <?php
        if($propertyname=="global")
            { 
            // Special case - new global/resource type selector
            ?>
            <table>
                <tr>
                    <td>
                        <input type="checkbox" 
                            name="global" 
                            id="globalfield" 
                            value="1"
                            <?php if($currentvalue == 1) { ?> checked="checked"<?php } ?>s
                            onchange="showHideResTypeSelector();">
                        <?php echo escape($lang["resourcetype-global_field"]) ?>
                    </td>
                </tr>
                <?php
                foreach($resource_type_array as $resource_type=>$restypename)
                    {
                    ?>
                    <tr>
                        <td>
                            <input type="checkbox"
                                name="field_restype_select_<?php echo escape($resource_type); ?>"
                                id="field_restype_select_<?php echo escape($resource_type); ?>" 
                                class="field_restype_select"
                                value="1"
                                <?php if($currentvalue == 1) { ?> disabled="true"<?php } ?>
                                <?php if(in_array($resource_type,$existingrestypes)) { ?> checked="checked"<?php } ?>>
                            <?php echo escape($restypename) ?>
                        </td>
                    </tr>
                    <?php
                    }
                ?>
            </table>
            <script>
            function showHideResTypeSelector() {
                if(jQuery("#globalfield").prop("checked")){
                    jQuery(".field_restype_select").display = 'none';
                    jQuery(".field_restype_select").prop('checked',false);
                    jQuery(".field_restype_select").prop('disabled',true);
                }
                else {                    
                    jQuery(".field_restype_select").display = 'block';
                    jQuery(".field_restype_select").prop('disabled',false);
                }
            }
            </script>
<?php
            }
        elseif($propertyname=="type")
            {
            global $field_types;

            // Sort  so that the display order makes some sense
            //natsort($field_types);
            ?>
                <select id="field_edit_<?php echo escape((string) $propertyname); ?>"
                        name="<?php echo escape((string) $propertyname); ?>"
                        class="stdwidth"
                        onchange="
                                <?php if(!$newfield)
                                {?>
                                newval=parseInt(this.value);
                                if((jQuery.inArray(newval,fixed_list_fields) > -1) && (jQuery.inArray(current_type,text_fields) > -1))
                                    {
                                    jQuery('input[name=\'keywords_index\']')[0].checked = true;

                                    if(confirm('<?php echo escape($lang["admin_resource_type_field_migrate_data_prompt"]) ?>'))
                                        {
                                        jQuery('#migrate_data').val('yes');
                                        }
                                    else
                                        {
                                        jQuery('#migrate_data').val('');
                                        }

                                    this.form.submit();
                                    }

                                    else if ((jQuery.inArray(newval,text_fields) > -1) && (jQuery.inArray(current_type,fixed_list_fields) > -1)) 
                                {
                                    if(confirm('<?php echo escape($lang["admin_resource_type_field_cannot_migrate_data_prompt"]) ?>'))
                                        {
                                            this.form.submit(); 
                                        } else {
                                            jQuery('#field_edit_type').val(current_type);
                                        }
                                }
                                else
                                    {
                                    this.form.submit();
                                    }
                                <?php
                                }
                            else
                                {
                                ?>
                                this.form.submit();
                                <?php
                                }
                                ?>
                ">
                <?php
                foreach($field_types as $field_type=>$field_type_description)
                    {
                    ?>
                    <option value="<?php echo $field_type ?>"<?php if ($currentvalue == $field_type) { echo " selected"; } ?>><?php echo escape($lang[$field_type_description])  ; ?></option>
                    <?php
                    }
                ?>
                </select>
            <?php
            if (in_array($currentvalue, $FIXED_LIST_FIELD_TYPES))
                {
                ?>
                <div class="clearerleft"></div>
                </div> <!-- end question -->

                <div class="Question">
                    <label><?php  echo escape($lang['options']) ; ?></label>
                    <span><a href="<?php echo $baseurl_short ?>pages/admin/admin_manage_field_options.php?field=<?php echo $ref ?>" onClick="return CentralSpaceLoad(this,true);"><?php  echo escape($lang['property-options_edit_link']) ; ?></a></span>
                    <div class="clearerleft"></div>

                <?php
                if(FIELD_TYPE_CATEGORY_TREE != $currentvalue)
                    {
                    ?>
                    </div>
                    <?php
                    $field_index              = array_search($ref, array_column($allfields, 'ref'));
                    $automatic_nodes_ordering = (false !== $field_index ? $allfields[$field_index]['automatic_nodes_ordering'] : 0);
                    ?>
                    <div class="Question">
                        <label><?php  echo escape($lang['property-automatic_nodes_ordering_label']) ; ?></label>
                        <input type="checkbox" name="automatic_nodes_ordering" value="1"<?php if(1 == $automatic_nodes_ordering) { ?> checked="checked"<?php } ?>>
                    <?php
                    // create constraints selector
                    admin_resource_type_field_constraint($ref, (int)$currentvalue);
                    }
                }
            elseif (in_array($currentvalue, array(FIELD_TYPE_TEXT_BOX_SINGLE_LINE)))
                { 
                // create constraints selector
                admin_resource_type_field_constraint($ref, (int)$currentvalue);
                }
            }
        elseif($propertyname=="linked_data_field")
            {
            if ($fieldtype==FIELD_TYPE_DATE_RANGE && $daterange_edtf_support)
                {
                // The linked_data_field column is is only used for date range fields at present            
                // Used to store the raw EDTF string submitted
                ?>
                <input id="linked_data_field" name="linked_data_field" type="text" class="stdwidth" value="<?php echo escape((string) $currentvalue)?>">
<?php
                }
            }
        elseif($propertyname === 'tab')
            {
            ?>
            <select class="stdwidth" name="<?php echo escape($propertyname); ?>">
            <?php
            foreach(get_tab_name_options() as $tab_ref => $tab_name)
                {
                $selected = $tab_ref === (int) $currentvalue ? 'selected' : '';
                ?>
                <option value="<?php echo (int) $tab_ref; ?>" <?php echo $selected; ?>><?php echo escape((string) $tab_name); ?></option>
                <?php
                }
            ?>
            </select>
            <?php
            }
        elseif($propertyname == 'partial_index')
            {
            ?>
            <input 
                id="field_edit_<?php echo escape((string) $propertyname); ?>"
                name="<?php echo escape((string) $propertyname); ?>"
                type="checkbox"
                value="1"
                <?php if ($currentvalue==1) { ?> checked="checked"<?php } ?>
                onchange='handleIndexOptions(this, "field_edit_complete_index")'
                >
            <?php
            }
        elseif ($propertyname == 'complete_index')
            {
            ?>
            <input 
                id="field_edit_<?php echo escape((string) $propertyname); ?>"
                name="<?php echo escape((string) $propertyname); ?>"
                type="checkbox"
                value="1"
                <?php if ($currentvalue==1) { ?> checked="checked"<?php } ?>
                onchange="handleIndexOptions(this, 'field_edit_partial_index')"
                >
            <?php
        } elseif ($propertyname == 'sort_method') {
            ?>
            <select class="stdwidth" name="<?php echo escape($propertyname); ?>">
            <?php 
            foreach(FIELD_SORT_METHODS as $method => $value) {
                $selected = $value === $currentvalue ? 'selected' : '';
                ?>
                <option
                    value="<?php echo (int) $value; ?>" <?php echo $selected; ?>
                    ><?php echo escape($lang["sort-method_$method"]); ?>
                </option>
            <?php }
            ?>
            </select>
            <?php
        } elseif ($propertyname == 'geomapping') {
            $geo_location_fields = ps_array("SELECT geomapping value FROM resource_type_field WHERE geomapping !=0 ORDER BY geomapping", []);
            $disabled_options = [];
            if (!empty($geo_location_fields) && [$currentvalue] != $geo_location_fields) {
                // At least one other field is using geo mapping
                if (in_array(FIELD_GEO_LOCATION::both->value, $geo_location_fields)) {
                    // A field is set to both, no options here except none
                    $disabled_options = [
                        FIELD_GEO_LOCATION::both,
                        FIELD_GEO_LOCATION::latitude,
                        FIELD_GEO_LOCATION::longitude
                    ];
                } else {
                    // At least one field is lat or long, only allow one of these if not set elsewhere
                    $disabled_options[] = FIELD_GEO_LOCATION::both;
                    if (in_array(FIELD_GEO_LOCATION::latitude->value, $geo_location_fields)
                        && $currentvalue != FIELD_GEO_LOCATION::latitude->value) {
                        $disabled_options[] = FIELD_GEO_LOCATION::latitude;
                    }
                    if (in_array(FIELD_GEO_LOCATION::longitude->value, $geo_location_fields)
                        && $currentvalue !=FIELD_GEO_LOCATION::longitude->value) {
                        $disabled_options[] = FIELD_GEO_LOCATION::longitude;
                    }
                }
            }
            ?>
            <select 
                class="stdwidth"
                id="field_edit_geomapping"
                name="geomapping"
                <?php if (count($disabled_options) == 3) {?>
                    disabled
                    title="<?php echo escape($lang["disabled-geomapping-title"]);?>"
                <?php } ?>
                >
            <?php 
            foreach(FIELD_GEO_LOCATION::cases() as $case) {
                $selected = $case->value === $currentvalue ? 'selected' : '';
                $disabled = in_array($case, $disabled_options) ? 'disabled' : '';
                $value = "\"$case->value\" $selected $disabled";
                ?>
                <option
                    value=<?php echo $value; ?>
                    ><?php echo escape($case->i18n($lang)); ?>
                </option>
            <?php }
            ?>
            </select>
            <script>
                jQuery(document).ready(function()  {
                    var selectedValue = jQuery('#field_edit_type').val();
                    var geoSelect = jQuery('#field_edit_<?php echo escape((string) $propertyname); ?>');

                    if (selectedValue !== '<?php echo FIELD_TYPE_TEXT_BOX_SINGLE_LINE; ?>') {
                        geoSelect.prop('disabled', true).val(0);
                    }
                });
            </script>
            <?php
        }
        elseif($type==1)
            {
            if ($propertyname=="advanced_search" && $system_date_field)
                {
                ?><input id="field_edit_<?php echo escape((string) $propertyname); ?>" name="<?php echo escape((string) $propertyname); ?>" type="checkbox" value="1" checked="checked" onclick="return false;"><?php
                $helptext=$lang["property-system_date_help_text"];
                }
            else
                {
                ?><input id="field_edit_<?php echo escape((string) $propertyname); ?>" name="<?php echo escape((string) $propertyname); ?>" type="checkbox" value="1" <?php if ($currentvalue==1) { ?> checked="checked"<?php } ?>><?php
                }
            }
        elseif($type==2)
            {
            ?>
            <textarea class="stdwidth" rows="5" id="field_edit_<?php echo escape((string) $propertyname); ?>" name="<?php echo escape((string) $propertyname); ?>"><?php echo escape((string) $currentvalue)?></textarea>
            <?php
            }
        else
            {
            ?>
            <input id="field_edit_<?php echo escape((string) $propertyname); ?>" name="<?php echo escape((string) $propertyname); ?>" type="text" class="stdwidth" value="<?php echo escape((string) $currentvalue)?>">
            <?php
            }

        if($helptext!="")
                {
                ?>
                <div class="FormHelp" style="padding:0;clear:left;" >
                    <div class="FormHelpInner"><?php echo strip_tags_and_attributes(str_replace("%ref",$ref,$helptext), ["a"], ["href", "target"]) ?>
                    </div>
                </div>
                <?php
                }

    if($propertyname == "name")
        {
        ?>
        <div id="shortname_err_msg" class="FormHelp DisplayNone" style="padding:0;clear:left;" >
            <div class="FormHelpInner PageInformal"><?php echo escape($lang["warning_duplicate_shortname_fields"]) ; ?></div>
        </div>
        <script>
        var validate_shortname_in_progress = false;
        jQuery("input[name='name']").keyup(function(event)
            {
            if(validate_shortname_in_progress)
                {
                return;
                }

            validate_shortname_in_progress = true;

            jQuery.get(
                baseurl + "/pages/admin/ajax/validate_rtf_shortname.php",
                {
                ref: "<?php echo escape($ref); ?>",
                new_shortname: event.target.value
                },
                function (response)
                    {
                    var err_msg_el = jQuery("#shortname_err_msg");
                    if(err_msg_el.hasClass("DisplayNone") === false)
                        {
                        err_msg_el.addClass("DisplayNone");
                        }

                    if(typeof response.data !== "undefined" && !response.data.valid)
                        {
                        err_msg_el.removeClass("DisplayNone");
                        }

                    validate_shortname_in_progress = false;
                    },
                "json");

            return;
            });
        </script>
        <?php
        }
        ?>
        <div class="clearerleft"></div>
    </div>
    <?php
    }

  
/**
* Renders a resource type selection dropdown
* 
* @param string     $label      label for the field
* @param string     $name       name of form select
* @param string     $class      array CSS class to apply
* @param boolean    $hidden     optionally hide the question usng CSS display:none
* @param int        $current    Current selected value
* 
* @return void
*/
function render_resource_type_selector_question(string $label, string $name, string $class = "stdwidth", bool $hidden = false, $current = 0) : void
    {
    global $lang;
    $resource_types = get_resource_types('',true,false,true);

    echo "<div class='Question' id='" . escape($name) . "'" . ($hidden ? " style='display:none;border-top:none;'" : "") . ">";
    echo "<label for='" . escape($name) . "' >" . escape($label) . "</label>";
    echo "<select name='" . escape($name) . "' id='" . escape($name) . "' class='" . $class . "'>";
    echo "<option value='' selected >" . escape($lang["select"]) . "</option>";
    foreach($resource_types as $resource_type)
        {
        $selected = ($resource_type["ref"] == $current ? "selected" : "");
        echo "<option value='{$resource_type['ref']}' {$selected}>" . escape(lang_or_i18n_get_translated($resource_type['name'],'fieldtitle-')) . "</option>";
        }
    echo "</select>";
    echo "<div class='clearerleft'></div>";
    echo "</div>";
    }

/**
 * Output the attributes of an authorised file link, including the site's download forms and plugin overrides.
 * The caller supplies the same resource and navigation globals as the Files tab.
 *
 * @param int $ref Resource reference.
 * @param array $size_info File entry from get_image_sizes().
 * @param bool $view_in_browser Whether to open the file inline.
 * @return void
 */
function render_download_link_attributes(int $ref, array $size_info, bool $view_in_browser = false): void
{
    global $baseurl, $k, $urlparams, $terms_download, $save_as, $download_usage, $iOS_save, $lang;

    $size = ['size' => $size_info['id'], 'ext' => $size_info['extension']];
    if (isset($size_info['alternative'])) {
        $size['alternative'] = $size_info['alternative'];
    }
    $params = ['ref' => $ref, 'k' => $k] + $size;
    $terms = $terms_download || ($save_as && !$view_in_browser);
    $args = [http_build_query($params)];
    if ($view_in_browser || $terms || !$download_usage) {
        $args[] = $view_in_browser;
    }

    $conditional = ($GLOBALS['pagename'] ?? '') === 'view' && $GLOBALS['conditional_terms'];
    if (
        !($conditional && render_conditional_download_link($params, $view_in_browser))
        && !hook('downloadlink', '', $args)
    ) {
        if ($terms || $download_usage) {
            $destination = $view_in_browser
                ? generateURL($baseurl . '/pages/download.php', $urlparams, $size + ['direct' => 1, 'noattach' => true])
                : generateURL($baseurl . '/pages/download_progress.php', $urlparams, $size);
            $form = $terms ? '/pages/terms.php' : '/pages/download_usage.php';
            ?>href="<?php echo escape(generateURL($baseurl . $form, $urlparams, ['url' => $destination])); ?>"<?php
        } elseif ($view_in_browser) {
            $url = generateURL($baseurl . '/pages/download.php', $params, ['direct' => 1, 'noattach' => true]);
            ?>href="<?php echo escape($url); ?>"<?php
        } else {
            // Format Chooser recognises the single-quoted URL in this handler.
            $url = generateURL($baseurl . '/pages/download_progress.php', ['ref' => $ref] + $size + ['k' => $k]);
            ?>href="#" onclick="directDownload('<?php echo escape(str_replace("'", '%27', $url)); ?>', this);
                toastNotification(<?php echo escape(encode_js_value($lang['action-download'])); ?>,
                    <?php echo escape(encode_js_value($lang['downloadinprogress'])); ?>);
                return false;"<?php
        }
    }

    if ($view_in_browser) {
        echo ' target="_blank" rel="noopener"';
    } elseif ($terms || $download_usage) {
        echo $iOS_save ? ' target="_blank"' : ' onclick="return CentralSpaceLoad(this,true);"';
    }
}

/**
 * Render the Download info for the resource tool (on view page)
 *
 * @param int $ref Resource ref
 * @param array $size_info Preview size information
 * @param bool $downloadthissize Should the size be downloadable or requested?
 * @param bool $view_in_browser Allow the size to be viewed directly in the browser
 * @return bool Whether the standard download button was rendered.
 */
function add_download_column($ref, $size_info, $downloadthissize, $view_in_browser=false): bool
    {
    global $lang, $baseurl, $k, $request_adds_to_collection, $internal_share_access, $urlparams;
    $standard_download = false;
    if ($downloadthissize)
        {
        ?>
        <td class="DownloadButton">
            <?php
            global $size_info_array;
            $size_info_array = $size_info;
            if (!hook('downloadbuttonreplace')) {
                $standard_download = true;
                ?>
                <a id="downloadlink"
                    <?php render_download_link_attributes((int) $ref, $size_info, $view_in_browser); ?>>
                    <?php echo escape($view_in_browser ? $lang['view_in_browser'] : $lang['action-download']); ?>
                </a>
                <?php
                unset($size_info_array);
            }
            ?>
        </td>
        <?php
        }
    elseif (checkperm("q"))
        {
        if (!hook("resourcerequest"))
            {
            ?>
            <td class="DownloadButton">
                <?php
                if ($request_adds_to_collection && ($k=="" || $internal_share_access) && !checkperm('b')) // We can't add to a collection if we are accessing an external share, unless we are a logged in user
                    {
                    if (isset($size_info["id"])) 
                        {
                        echo add_to_collection_link($ref,"alert('" . escape($lang["requestaddedtocollection"]) . "');",$size_info["id"]);
                        }
                    else
                        {
                        echo add_to_collection_link($ref);
                        }
                    }
                else
                    {
                    ?><a href="<?php echo generateURL($baseurl . "/pages/resource_request.php",$urlparams) ?>" onClick="return CentralSpaceLoad(this,true);"><?php
                    }
                echo escape($lang["action-request"]) ?>
                </a>
            </td>
            <?php
            }
        }
    else
        {
        # No access to this size, and the request functionality has been disabled. Show just 'restricted'.
        ?><td class="DownloadButton DownloadDisabled"><?php echo escape($lang["access1"])?></td><?php
        }
    return $standard_download;
    }

/**
 * Render image on view.php
 *
 * @param array $resource   Resource data
 * @param array  $context   Array with following named elements
 *                              "access"    - Resource access 
 *                              "edit_access" - Resource edit access 
 * 
 * @return void
 * 
 */
function render_resource_view_image(array $resource, array $context)
    {
    global $lang;
    $imageurl="";   

    $preview_title = get_data_by_field($resource["ref"],$GLOBALS["view_title_field"]);
    if ($preview_title == "") {
        $preview_title = $lang["fullscreenpreview"];
        }
    $use_watermark = check_use_watermark();
    $access = $context["access"] ?? 1; // Default to restricted
    $edit_access = $context["edit_access"] ?? 0;

    // Set the preview sizes to look for. Access will be checked by get_resource_preview()
    // Retina mode uses 'scr' size
    $viewsizes = (($GLOBALS["retina_mode"] || !$GLOBALS["resource_view_use_pre"]) && $access === 0) ? ["scr"]: [];
    $viewsizes[] = "pre";
    $viewsizes[] = "thm";

    $imagepre = get_resource_preview($resource,$viewsizes, $access, $use_watermark);
    if($imagepre)
        {
        $imageurl = $imagepre["url"];
        $imagepath = $imagepre["path"];
        $image_width = $imagepre["width"];
        $image_height = $imagepre["height"];
        $validimage = true;
        }
    else
        {
        ?>
        <div id="previewimagewrapper">
        <?php echo get_nopreview_html((string) $resource["file_extension"], $resource["resource_type"]); ?>
        </div>
        <?php 
        return true;
        }

    $previewimagelink = generateURL("{$GLOBALS["baseurl"]}/pages/preview.php", $GLOBALS["urlparams"], array("ext" => $resource["preview_extension"])) . "&" . hook("previewextraurl");
    $previewimagelink_onclick = 'return CentralSpaceLoad(this);';

    if (!hook("replacepreviewlink","",[$preview_title]))
        {
        ?>
        <div id="previewimagewrapper">
            <a id="previewimagelink"
                class="enterLink"
                href="<?php echo $previewimagelink; ?>"
                title="<?php echo escape($preview_title); ?>"
                style="position:relative;"
                onclick="<?php echo $previewimagelink_onclick; ?>">
        <?php
        }
    ?>
    <img id="previewimage"
        <?php echo render_preview_placeholder_attribute($imagepre['blurhash'], $image_width, $image_height); ?>
        class="Picture"
        src="<?php echo $imageurl; ?>" 
        alt="<?php echo escape($preview_title); ?>" 
        onload="jQuery('.DownloadDBlend').css('pointer-events','auto')"
        GALLERYIMG="no"
    <?php
    if($GLOBALS["annotate_enabled"])
        {
        ?>
        data-original="<?php echo "{$GLOBALS["baseurl"]}/annotation/resource/" . (int) $resource["ref"]; ?>"
        <?php
        }

    if($GLOBALS["retina_mode"])
        {
        ?>
        onload="this.width/=1.8;this.onload=null;"
        <?php
        }
        ?>/>
    </a>

    <?php
    if (($GLOBALS['pagename'] ?? '') === 'view') {
        render_lightbox_image();
    }
    hook('aftersearchimg', '', array($resource["ref"]));
    hook('previewextras'); ?>
        
    <?php
    if (is_null($resource['preview_tweaks'])) {
        $GLOBALS["image_preview_zoom"] = false;
    }

    if($validimage)
        {
        if ($GLOBALS["image_preview_zoom"])
            {
            $GLOBALS["image_preview_zoom"] = false;
            $tile_region_support = false;
            $not_jpg = strtolower((string)$resource['file_extension']) != "jpg";
            $fulljpgsize = $not_jpg ? "hpr" : "";
            $fulljpgext = $not_jpg ? 'jpg' : $resource['file_extension'];
            $zoom_image_path = get_resource_path($resource["ref"], true, $fulljpgsize, false, $fulljpgext, true, 1, $use_watermark);

            if($GLOBALS["preview_tiles"] && file_exists($zoom_image_path) && resource_download_allowed($resource["ref"], '', $resource['resource_type']))
                {
                $image_size = get_original_imagesize($resource["ref"], $zoom_image_path);
                $image_width = (int) $image_size[1];
                $image_height = (int) $image_size[2];

                $tiles = compute_tiles_at_scale_factor(1, $image_width, $image_height);
                $first_tile = (isset($tiles[0]['id']) ? $tiles[0]['id'] : '');
                $last_tile = (isset($tiles[count($tiles) - 1]['id']) ? $tiles[count($tiles) - 1]['id'] : '');
                if(
                    $first_tile !== '' && $last_tile !== ''
                    && file_exists(get_resource_path($resource["ref"], true, $first_tile, false))
                    && file_exists(get_resource_path($resource["ref"], true, $last_tile, false))
                )
                    {
                    $tile_region_support = true;
                    }
                }

            if ($tile_region_support)
                {
                // Force $hide_real_filepath temporarily to get the download URL
                $orig_hrfp = $GLOBALS["hide_real_filepath"];
                $GLOBALS["hide_real_filepath"] = true;
                $tile_url = get_resource_path($resource["ref"], false, '', false, $resource['file_extension'], true, 1, $use_watermark);
                $GLOBALS["hide_real_filepath"] = $orig_hrfp;

                // Generate the custom tile source object for OpenSeadragon
                ?>
                <script>
                var openseadragon_custom_tile_source = {
                    height: <?php echo $image_height; ?>,
                    width:  <?php echo $image_width; ?>,
                    tileSize: <?php echo (int) $GLOBALS["preview_tile_size"]; ?>,
                    minLevel: 11,
                    getTileUrl: function(level, x, y)
                        {
                        var scale_factor = Math.pow(2, this.maxLevel - level);
                        var tile_url = '<?php echo $tile_url; ?>';
                            tile_url += '&tile_region=1';
                            tile_url += '&tile_scale=' + scale_factor;
                            tile_url += '&tile_row=' + y;
                            tile_url += '&tile_col=' + x;

                        console.info('[OpenSeadragon] level = %o, x (column) = %o, y (row) = %o, scale_factor = %o', level, x, y, scale_factor);
                        console.debug('[OpenSeadragon] tile_url = %o', tile_url);
                        return tile_url;
                        }
                };
                </script>
                <?php
                $GLOBALS["image_preview_zoom"] = true;
                }
            else
                {
                // Use static image of a higher resolution (lpr/scr) preview
                foreach(['lpr', 'scr'] as $hrs)
                    {
                    $zoom_image_path = get_resource_path($resource["ref"], true, $hrs, false, $resource['preview_extension'], true, 1, $use_watermark);
                    $allowed_static_image_size = resource_download_allowed($resource["ref"], $hrs, $resource['resource_type']);
                    if(file_exists($zoom_image_path) && !resource_has_access_denied_by_RT_size($resource['resource_type'], $hrs) && $allowed_static_image_size)
                        {
                        $preview_url = get_resource_path($resource["ref"], false, $hrs, false, $resource['preview_extension'], true, 1, $use_watermark);

                        // Generate the custom tile source object for OpenSeadragon
                        $GLOBALS["image_preview_zoom_lib_required"] = true;
                        ?>
                        <script>
                        var openseadragon_custom_tile_source = { type: 'image', url: '<?php echo $preview_url; ?>' };
                        </script>
                        <?php
                        $GLOBALS["image_preview_zoom"] = true;
                        break;
                        }
                    }
                }
            }

        if ($GLOBALS["annotate_enabled"]) {
            include_once RESOURCESPACE_BASE_PATH . '/include/annotation_functions.php';
        }

        if (canSeePreviewTools($resource))
            {
            ?>
            <!-- Available tools to manipulate previews -->
            <div id="PreviewTools" >
                <script>
                function is_another_tool_option_enabled(element)
                    {
                    var current_selected_tool = jQuery(element);
                    var tool_options_enabled = jQuery('#PreviewToolsOptionsWrapper')
                        .find('.ToolsOptionLink.Enabled')
                        .not(current_selected_tool);

                    if(tool_options_enabled.length === 0)
                        {
                        return false;
                        }

                    styledalert('<?php echo escape($lang['not_allowed']); ?>', '<?php echo escape($lang['error_multiple_preview_tools']); ?>');
                    return true;
                    }

                function toggleMode(element)
                    {
                    jQuery(element).toggleClass('Enabled');
                    }
                </script>

                <div id="PreviewToolsOptionsWrapper">
                    <?php
                    if($GLOBALS["annotate_enabled"] && file_exists($imagepath) && canSeeAnnotationsFields())
                        {
                        ?>
                        <a class="ToolsOptionLink AnnotationsOption" href="#" onclick="toggleAnnotationsOption(this); return false;">
                            <i class='icon-square-pen' aria-hidden="true"></i>
                        </a>

                        <script>
                        var rs_tagging_plugin_added = false;

                        function toggleAnnotationsOption(element)
                            {
                            var option             = jQuery(element);
                            var preview_image      = jQuery('#previewimage');
                            var preview_image_link = jQuery('#previewimagelink');
                            var img_copy_id        = 'previewimagecopy';
                            var img_src            = preview_image.attr('src');

                            // Setup Annotorious (has to be done only once)
                            if(!rs_tagging_plugin_added)
                                {
                                anno.addPlugin('RSTagging',
                                    {
                                    annotations_endpoint: '<?php echo generateURL("{$GLOBALS['baseurl']}/pages/ajax/annotations.php", ['k' => $GLOBALS['k']]); ?>',
                                    nodes_endpoint      : '<?php echo $GLOBALS["baseurl"]; ?>/pages/ajax/get_nodes.php',
                                    resource            : <?php echo (int) $resource["ref"]; ?>,
                                    read_only: <?php
                                        echo (
                                            $edit_access
                                            || (
                                                !$edit_access
                                                && $GLOBALS['annotate_text_adds_comment']
                                                && !checkPermission_anonymoususer()
                                            )
                                        )
                                            ? 'false'
                                            : 'true';
                                    ?>,
                                    lang: <?php echo json_encode(get_annotorious_lang($lang)); ?>,
                                    rs_config: <?php echo json_encode(get_annotorious_resourcespace_config()); ?>,
                                    // We pass CSRF token identifier separately in order to know what to get in the Annotorious plugin file
                                    csrf_identifier: '<?php echo $GLOBALS["CSRF_token_identifier"]; ?>',
                                    <?php echo generateAjaxToken('RSTagging'); ?>
                                    });

                                <?php if ($GLOBALS["facial_recognition"]) { ?>
                                    anno.addPlugin('RSFaceRecognition',
                                        {
                                        annotations_endpoint: '<?php echo $GLOBALS["baseurl"]; ?>/pages/ajax/annotations.php',
                                        facial_recognition_endpoint: '<?php echo $GLOBALS["baseurl"]; ?>/pages/ajax/facial_recognition.php',
                                        resource: <?php echo (int) $resource["ref"]; ?>,
                                        facial_recognition_tag_field: <?php echo (int) $GLOBALS["facial_recognition_tag_field"]; ?>,
                                        // We pass CSRF token identifier separately in order to know what to get in the Annotorious plugin file
                                        fr_csrf_identifier: '<?php echo $GLOBALS["CSRF_token_identifier"]; ?>',
                                        <?php echo generateAjaxToken('RSFaceRecognition'); ?>
                                        });
                                <?php } ?>

                                rs_tagging_plugin_added = true;

                                // We have to wait for initialisation process to finish as this does ajax calls
                                // in order to set itself up
                                setTimeout(function ()
                                    {
                                    toggleAnnotationsOption(element);
                                    }, 
                                    1000);

                                return false;
                                }

                            // Feature enabled? Then disable it.
                            if(option.hasClass('Enabled'))
                                {
                                anno.destroy(preview_image.data('original'));

                                // Remove the copy and show the linked image again
                                jQuery('#' + img_copy_id).remove();
                                preview_image_link.show();

                                toggleMode(element);

                                return false;
                                }

                            // Always check no other conflicting preview tool option is enabled
                            if(is_another_tool_option_enabled(element))
                                {
                                return false;
                                }

                            // Enable feature
                            // Hide the linked image for now and use a copy of it to annotate
                            var preview_image_copy = preview_image.clone(true);
                            preview_image_copy.prop('id', img_copy_id);
                            preview_image_copy.prop('src', img_src);

                            // Set the width and height of the image otherwise if the source of the file
                            // is fetched from download.php, Annotorious will not be able to determine its
                            // size
                            var preview_image_width=preview_image.width();
                            var preview_image_height=preview_image.height();
                            preview_image_copy.width( preview_image_width );
                            preview_image_copy.height( preview_image_height );

                            preview_image_copy.insertAfter(preview_image_link);
                            preview_image_link.hide();

                            anno.makeAnnotatable(document.getElementById(img_copy_id));

                            toggleMode(element);

                            return false;
                            }
                        </script>
                        <?php
                        }

                    if($GLOBALS["image_preview_zoom"])
                        {
                        # Process rotation from preview tweaks and use it to display the openseadragon preview in the correct orientation.
                        $osd_preview_rotation = 0;
                        if (isset($resource['preview_tweaks']))
                            {
                            $preview_tweak_parts = explode('|', $resource['preview_tweaks']);
                            if ($preview_tweak_parts[0] > 0 && is_numeric($preview_tweak_parts[0]))
                                {
                                $osd_preview_rotation = 360 - $preview_tweak_parts[0];
                                }
                            } ?>

                        <a class="ToolsOptionLink ImagePreviewZoomOption" href="#" onclick="return toggleImagePreviewZoomOption(this);">
                            <i class='icon-zoom-in' aria-hidden="true"></i>
                        </a>

                        <script>
                        var openseadragon_viewer = null;
                        function toggleImagePreviewZoomOption(element)
                            {
                            var zoom_option_enabled = jQuery(element).hasClass('Enabled');

                            if(!zoom_option_enabled && is_another_tool_option_enabled(element))
                                {
                                // Don't enable the tool while a conflicting preview tool is enabled
                                return false;
                                }
                            else if(!zoom_option_enabled)
                                {
                                console.debug('Enabling image zoom with OpenSeadragon');

                                jQuery('#previewimagewrapper').prepend('<div id="openseadragon_viewer"></div>');

                                // Hide the usual preview image of the resource
                                jQuery('#previewimagelink').toggleClass('DisplayNone');

                                openseadragon_viewer = OpenSeadragon({
                                    id: "openseadragon_viewer",
                                    prefixUrl: "<?php echo $GLOBALS["baseurl"] . LIB_OPENSEADRAGON; ?>/images/",
                                    degrees: <?php echo (int) $osd_preview_rotation; ?>,
                                    // debugMode: true,
                                    // debugGridColor: ['red'],

                                    tileSources: openseadragon_custom_tile_source
                                });
                                }
                            else if(zoom_option_enabled)
                                {
                                console.debug('Disabling image zoom with OpenSeadragon');
                                openseadragon_viewer.destroy();
                                openseadragon_viewer = null;
                                jQuery('#openseadragon_viewer').remove();

                                // Show the usual preview image of the resource
                                jQuery('#previewimagelink').toggleClass('DisplayNone');
                                }
                            else
                                {
                                console.error('Something went wrong with toggleImagePreviewZoomOption');
                                }

                            toggleMode(element);

                            return false;
                            }
                        </script>
                        <?php
                        }
                        ?>
                </div>
            </div>
            <?php
            } /* end of canSeePreviewTools() */
        }
        ?>
    </div>
    <?php
    }

/**
 * Render the resource tools for preview sizes
 * @param array $resource Resource data - {@see get_resource_data()} 
 * @param array{'download_multisize': bool, "sizes"?: array, 'urlparams': array} $ctx Contextual information.
 */
function render_resource_tools_size_download_options(array $resource, array $ctx): void
{
    $ref = $resource['ref'];
    $download_multisize = $ctx['download_multisize'];
    $sizes = $ctx['sizes'] ?? get_image_sizes($resource['ref'], false, $resource['file_extension'], false);
    $urlparams = $ctx['urlparams'];
    
    /** @var string Client side namespace to prevent clashes */
    $ns = "Resource{$ref}{$ctx['context']}";

    if (!(($resource['has_image'] !== RESOURCE_PREVIEWS_NONE) && $download_multisize)) {
        return;
    }

    $allowed_sizes = [];
    foreach ($sizes as $size) {
        if ($size['id'] === '') {
            continue;
        }

        $downloadthissize = resource_download_allowed($ref, $size['id'], $resource['resource_type']);
        if (!$downloadthissize && !checkperm('q')) {
            continue;
        }

        // Fake $size key entry used in JS land
        $size['download_allowed'] = $downloadthissize;
        $size['html'] = [
            // to display the preview size info to the user when selecting a size
            'size_info' => get_size_info($size),
            // to update the download button when selecting a size
            'download_column' => cast_echo_to_string('add_download_column', [$ref, $size, $downloadthissize]),
        ];

        if (
            $downloadthissize 
            && $size['allow_preview'] == 1 
            && !hook('previewlinkbar')
            && file_exists($size['path'])
        ) {
            $GLOBALS['data_viewsize'] = $size['id']; # relied upon by some plugins (e.g lightbox)

            // Fake $size key entry used in JS land to update the View button before showing it to the user
            $size['html']['view_btn'] = [
                'viewsizeurl' => (string) (hook('getpreviewurlforsize') ?: (
                    ($GLOBALS['pagename'] ?? '') === 'view'
                        ? get_lightbox_size_url() : ''
                )),
                'href' => generateURL(
                        "{$GLOBALS['baseurl']}/pages/preview.php",
                        $urlparams,
                        ['ext' => $resource['file_extension'], 'size' => $size['id']]
                    )
                    . '&' . hook('previewextraurl'),
            ];
        }

        $allowed_sizes[$size['id']] = $size;
    }

    if ($allowed_sizes === []) {
        return;
    }
    $modified_sizes = hook('modifyallowed_sizes', 'view', [$resource, $allowed_sizes]);
    if ($modified_sizes !== false) {
        $allowed_sizes = $modified_sizes;
    }

    $use_selector = count($allowed_sizes) > 1;
    $files_tab = !empty($ctx['files_tab']);
    $render = function(bool $show_selector) use ($ns, $allowed_sizes, $resource, $files_tab): void {
        $first_size = $allowed_sizes[array_key_first($allowed_sizes)];
        if ($show_selector) {
            ?>
            <select id="<?php echo escape($ns); ?>size" aria-label="<?php echo escape($GLOBALS['lang']['size']); ?>">
                <?php
                foreach ($allowed_sizes as $allowed_size) {
                    echo render_dropdown_option($allowed_size['id'], $allowed_size['name']);
                }
                ?>
            </select>
            <?php
        } else {
            ?>
            <h2><?php echo escape($first_size['name']); ?></h2>
            <?php
        }
        hook('append_to_download_filename_td', '', [$resource, $ns]);
        ?>
        <div id="<?php echo escape($ns); ?>sizeInfo"<?php if ($files_tab) { ?> class="resource-content-meta"<?php } ?>>
            <?php echo $first_size['html']['size_info']; ?>
        </div>
        <?php
    };
    if ($files_tab) {
        ?>
        <div class="resource-content-row" id="<?php echo escape($ns); ?>Picker">
            <div class="resource-content-details field-input"><?php $render($use_selector); ?></div>
            <?php foreach ($allowed_sizes as $id => $size) { ?>
                <div class="resource-content-actions" data-picker-size="<?php echo escape($id); ?>"
                    <?php if ($id !== array_key_first($allowed_sizes)) { ?>hidden<?php } ?>>
                    <?php if (isset($size['html']['view_btn'])) { ?>
                        <a class="resource-content-button icon-eye"
                            href="<?php echo escape($size['html']['view_btn']['href']); ?>"
                            onclick="return ModalLoad(this, true);"
                            title="<?php echo escape($GLOBALS['lang']['preview']); ?>"
                            aria-label="<?php echo escape($GLOBALS['lang']['preview']); ?>"></a>
                    <?php } ?>
                    <table class="resource-content-download" data-download-allowed="<?php echo (int) $size['download_allowed']; ?>"><tr>
                        <?php echo str_replace('id="downloadlink"', 'data-picker-download', $size['html']['download_column']); ?>
                    </tr></table>
                </div>
            <?php } ?>
        </div>
        <script>
        (() => {
            const ns = <?php echo encode_js_value($ns); ?>;
            const picker = document.getElementById(ns + 'Picker');
            const sizes = <?php echo encode_js_value(array_map(static fn($s) => $s['html']['size_info'], $allowed_sizes)); ?>;
            const update = () => {
                const id = picker.querySelector('select[id="' + ns + 'size"]')?.value ?? Object.keys(sizes)[0];
                document.getElementById(ns + 'sizeInfo').innerHTML = DOMPurify.sanitize(sizes[id], {ALLOWED_TAGS: ['p']});
                const actions = Array.from(picker.querySelectorAll('[data-picker-size]'));
                actions.forEach(row => row.hidden = row.dataset.pickerSize !== id);
                const download_btn = jQuery(actions.find(row => !row.hidden)).find('[data-picker-download]');
                if (download_btn.length) {
                    <?php hook('append_to_updateDownloadLink_js', 'view', [$resource]); ?>
                }
            };
            picker.addEventListener('change', update);
            update();
        })();
        </script>
        <?php
        return;
    }
    $render_js_picker = function(bool $show_selector) use ($ns, $allowed_sizes) {
        if ($show_selector) {
            ?>
            const picker = jQuery('select#<?php echo escape($ns); ?>size');
            const selected_size = picker.val();
            updateSizeInfo('<?php echo escape($ns); ?>', selected_size);
            updatePreviewLink('<?php echo escape($ns); ?>', selected_size, picker);
            updateDownloadLink('<?php echo escape($ns); ?>', selected_size, picker);
            <?php
            return;
        }

        // If only one size is available, there's no "size" to select from so ensure functions get called correctly to
        // the context.
        $allowed_size = $allowed_sizes[array_key_first($allowed_sizes)];
        ?>
        const picker = jQuery('.Picker #<?php echo escape($ns); ?>sizeInfo');
        updatePreviewLink('<?php echo escape($ns); ?>', '<?php echo escape($allowed_size['id']); ?>', picker);
        updateDownloadLink('<?php echo escape($ns); ?>', '<?php echo escape($allowed_size['id']); ?>', picker);
        <?php
    };
    ?>
    <tr class="DownloadDBlend">
        <td class="DownloadFileName Picker"><?php $render($use_selector); ?></td>
        <td class="DownloadButton">
            <?php
            if(!hook("downloadbuttonreplace"))  {?> 
            <a id="<?php echo escape($ns); ?>downloadlink" onclick="return CentralSpaceLoad(this, true);"><?php
                echo escape($GLOBALS['lang']['action-download']);
            ?></a>
            <a
                id="<?php echo escape($ns); ?>previewlink"
                class="enterLink previewsizelink DisplayNone"
                href="#"
                data-viewsize=""
                data-viewsizeurl=""
            ><?php echo escape($GLOBALS['lang']["action-view"]); ?></a>
            <?php
        }?>
        </td>
    </tr>
    <script>
    function <?php echo escape($ns); ?>_get_preview_size_info()
    {
        return <?php
            echo json_encode(
                array_map(
                    get_sub_array_with(
                        [
                            'allow_preview',
                            'html',
                        ]
                    ),
                    $allowed_sizes
                ),
                JSON_NUMERIC_CHECK
            );
        ?>;
    }

    jQuery(document).ready(function() {
        <?php $render_js_picker($use_selector); ?>
    });

    jQuery('select#<?php echo escape($ns); ?>size').change(function() {
        const picker = jQuery(this);
        const selected_size = picker.val();
        updateSizeInfo('<?php echo escape($ns); ?>', selected_size);
        updatePreviewLink('<?php echo escape($ns); ?>', selected_size, picker);
        updateDownloadLink('<?php echo escape($ns); ?>', selected_size, picker);
    });
    <?php hook('append_to_resource_tools_size_download_options_script', '', [$ns, $allowed_sizes, $resource]); ?>
    </script>
<?php
}


/**
 * Adds script to display toast notification. Note: Must be included after header.php.
 *
 * @param  ToastNotificationType  $type      Options are: 'success', 'error' or 'download'. Determines toast notification icon.
 * @param  string                 $message   Notification text to display.
 */

function toast_notification(ToastNotificationType $type, string $message): void
{
    $message_escaped = escape($message);
    ?>
    <script>
    toastNotification(<?php echo "'{$type->name}', '{$message_escaped}'"; ?>);
    </script>
    <?php
}

// phpcs:disable
enum ToastNotificationType
{
    case Success;
    case Download;
    case Error;
}
// phpcs:enable

function render_icon_wrapper_component(Icon $name, IconSize $size = IconSize::Default): void
{
    $class = [
        $name->value,
        "{$size->value}-icon-size",
    ];

    printf('<i class="%s" aria-hidden="true"></i>', escape(join(' ', $class)));
}

/**
 * Render the header's primary navigation. In responsive mode, all the nav links are being overflown.
 *
 * @param array{button: Icon, force_overflow?: bool} $ctx Change behaviour based on context (e.g. normal vs responsive)
 */
function render_header_links(array $ctx): void
{
    global $pagename, $terms_login, $baseurl, $nav2contact_link, $advanced_search_nav, $search_results_link,
    $enable_themes, $theme_direct_jump, $themes_navlink, $public_collections_top_nav, $mycollections_link, $recent_link,
    $recent_search_by_days, $recent_search_by_days_default, $recent_search_quantity, $myrequests_link,
    $mycontributions_link, $research_request, $custom_top_nav, $lang, $search, $help_link, $help_modal, $useracceptedterms;

    if (
        $pagename == 'terms'
        && isset($_SERVER['HTTP_REFERER'])
        && strpos($_SERVER['HTTP_REFERER'], 'login') !== false
        && $terms_login
    ) {
        return;
    }

    /**
     * Nav link list. Each link follows the $custom_top_nav structure for consistency reasons.
     *
     * @var list<array{title: string, link: string, modal?: bool}>
     */
    $nav_links = [];
    $contact_us_link = $nav2contact_link ? [['title' => '(lang)contactus', 'link' => "{$baseurl}/pages/contact.php"]] : [];

    if ($advanced_search_nav) {
        $nav_links[] = [
            'title' => '(lang)advancedsearch',
            'link' => "{$baseurl}/pages/search_advanced.php",
        ];
    }

    if ($search_results_link) {
        if (
            checkperm("s")
            && (
                isset($_COOKIE["search_form_submit"])
                || (isset($_COOKIE["search"]) && strlen($_COOKIE["search"]) > 0)
                || (isset($search) && strlen($search) > 0 && strpos($search, "!") === false)
            )
        ) {
            $nav_links[] = [
                'title' => '(lang)searchresults',
                'link' => "{$baseurl}/pages/search.php",
            ];
        } else {
            $nav_links[] = [
                'title' => '(lang)searchresults',
                'link' => '#',
            ];
        }
    }

    if (checkperm("s") && $enable_themes && !$theme_direct_jump && $themes_navlink) {
        $nav_links[] = [
            'title' => '(lang)themes',
            'link' => "{$baseurl}/pages/collections_featured.php",
        ];
    }

    if (checkperm("s") && ($public_collections_top_nav)) {
        $nav_links[] = [
            'title' => '(lang)publiccollections',
            'link' => "{$baseurl}/pages/collection_public.php",
        ];
    }

    if (checkperm("s") && $mycollections_link && !checkperm("b")) {
        $nav_links[] = [
            'title' => '(lang)mycollections',
            'link' => "{$baseurl}/pages/collection_manage.php",
        ];
    }

    if (checkperm("s") && $recent_link) {
        $recent_url_params = $recent_search_by_days
            ? [
                "search" => "",
                "recentdaylimit" => $recent_search_by_days_default,
            ]
            : ["search" => "!last{$recent_search_quantity}"];
        $recent_url_params["order_by"]  = "resourceid";
        $recent_url_params["sort"]      = "desc";
        $recenturl = generateURL("$baseurl/pages/search.php", $recent_url_params);

        $nav_links[] = [
            'title' => '(lang)recent',
            'link' => $recenturl,
        ];
    }

    if (checkperm("s") && $myrequests_link && checkperm("q")) {
        $nav_links[] = [
            'title' => '(lang)myrequests',
            'link' => "{$baseurl}/pages/requests.php",
        ];
    }

    if (checkperm("d") || ($mycontributions_link && checkperm("c"))) {
        $nav_links[] = [
            'title' => '(lang)mycontributions',
            'link' => "{$baseurl}/pages/contribute.php",
        ];
    }

    if ($research_request && checkperm("s") && checkperm("q")) {
        $nav_links[] = [
            'title' => '(lang)researchrequest',
            'link' => "{$baseurl}/pages/research_request.php",
        ];
    }

    $nav_links = array_merge($nav_links, $custom_top_nav ?? [], $contact_us_link);
    if ($help_link && ($useracceptedterms == 1 || !$terms_login)) {
        $nav_links[] = [
            'title' => text('helpandadvice'),
            'link' => "{$baseurl}/pages/help.php",
            'modal' => $help_modal,
        ];
    }

    // Group links into primary and overflown. For the responsive mode, all the links will be overflown by design.
    // (note: the overflow menu logic is handled by the MenuOverlay module in JS)
    $force_overflow = $ctx['force_overflow'] ?? false;
    $max_links_to_show = 6;
    $nav_groupings = !$force_overflow && count($nav_links) > $max_links_to_show
        ? [array_slice($nav_links, 0, $max_links_to_show), array_slice($nav_links, $max_links_to_show)]
        : [$nav_links];
    ?>
    <nav class="primary-navigation menu" aria-label="<?php echo escape(text('mainmenu')); ?>" data-menu>
        <ul>
        <?php
            foreach ($nav_groupings as $idx => $nav_group_links) {
                $overflow = $force_overflow ?: $idx === 1;
                $li_class = '';
                $role_menuitem = '';

                if ($overflow) {
                    echo '<li class="menu-overflow"><ul class="menu-panel" data-menu-panel role="menu" hidden>';
                    $li_class = 'menu-item';
                    $role_menuitem = ' role="menuitem"';
                }

                foreach ($nav_group_links as $nav) {
                    if (!url_starts_with($baseurl, $nav['link'])) {
                        // External links always open in a new tab
                        $on_click = '';
                        $target   = ' target="_blank" rel="noopener noreferrer"';
                    } else {
                        if (isset($nav['modal']) && $nav['modal']) {
                            $on_click = ' onClick="return ModalLoad(this, true);"';
                            $target   = '';
                        } elseif (!isset($nav['modal']) || (isset($nav['modal']) && !$nav['modal'])) {
                            $on_click = ' onClick="return CentralSpaceLoad(this, true);"';
                            $target   = '';
                        }
                    }

                    if (strpos($nav['title'], '(lang)') !== false) {
                        $custom_top_nav_title = str_replace("(lang)", "", $nav["title"]);
                        $nav["title"] = $lang[$custom_top_nav_title];
                    }
                    ?>
                    <li class="<?php echo $li_class; ?>">
                        <a href="<?php echo sanitise_url($nav["link"]); ?>"<?php echo $target . $on_click . $role_menuitem; ?>><?php
                            echo escape(i18n_get_translated($nav["title"]));
                        ?></a>
                    </li>
                    <?php
                }

                if ($overflow) {
                    echo '</ul></li>';
                }
            }
        ?>
        </ul>
        <button type="button" class="<?php echo escape($ctx['button']->value); ?>" data-menu-trigger aria-haspopup="menu" aria-expanded="false"></button>
    </nav>
    <?php
}

/**
 * Helper function for smart featured collections to update $branch_trail with all parent nodes of the selected node
 * 
 * @param  int      $node                  Node selected
 * @param  int      $tree_node_level       Current level of node in tree
 * @param  array    $field_data            Array of the smart featured collections field data
 * @param  array    $general_url_params    URL parameters to use with generated href links
 * @param  array    $branch_trail          Partial array of links to use for renderBreadcrumbs(), only includes the highest level link
 * 
 * @return array    $branch_trail          Full array of parent nodes and field links
 * 
 */
function get_smart_fc_branch_trail(int $node, int $tree_node_level, array $field_data, array $general_url_params, array $branch_trail) : array
{
    global $baseurl_short;

    $all_node_parents = get_all_ancestors_for_node($node, $tree_node_level);
    $opened_nodes = array();
    
    if (is_array($all_node_parents)) {
        foreach ($all_node_parents[0] as $p_key => $p_ref) {
            $opened_nodes[] = $p_ref;
        }

        foreach (array_reverse($opened_nodes) as $opened_node) {
            $subnodedata = array();
            get_node($opened_node, $subnodedata);
            $extra_trail = array(
                array(
                    "title" => i18n_get_translated($subnodedata['name']),
                    "href"  => generateURL(
                        "{$baseurl_short}pages/collections_featured.php",
                        $general_url_params,
                        array("smart_rtf" => $field_data['ref'], "smart_fc_parent" => $opened_node)
                    ),
                )
            );
            $branch_trail = array_merge($branch_trail, $extra_trail);
        }
    }
    return $branch_trail;
}

/**
 * Output accessible tabs for resource content panels. Outputs nothing for fewer than two tabs.
 *
 * @param array $tabs Panel IDs mapped to translated labels.
 * @param string $label Accessible label for the tab list.
 * @param string|null $selected Selected panel ID; defaults to the first valid panel.
 * @param array $urls Optional panel IDs mapped to navigation URLs; defaults to fragment links.
 * @return void
 */
function render_segmented_control(array $tabs, string $label, ?string $selected = null, array $urls = []): void
{
    if (count($tabs) < 2) {
        return;
    }
    $selected = isset($tabs[$selected]) ? $selected : (string) array_key_first($tabs);
    ?>
    <div class="segmented-control-container">
        <div class="segmented-control" role="tablist" aria-label="<?php echo escape($label); ?>">
            <?php foreach ($tabs as $panel => $name) { $active = (string) $panel === $selected; ?>
                <a href="<?php echo escape($urls[$panel] ?? '#' . $panel); ?>" role="tab" data-segmented-tab
                    id="<?php echo escape($panel . '-tab'); ?>" aria-controls="<?php echo escape($panel); ?>"
                    aria-selected="<?php echo $active ? 'true' : 'false'; ?>" tabindex="<?php echo $active ? '0' : '-1'; ?>"
                ><?php echo escape($name); ?></a>
            <?php } ?>
        </div>
    </div>
    <?php
}


/**
 * Render the CSV download form with the filters of the current log view.
 *
 * @param array $filters Scope and current filter values.
 * @return void
 */
function render_log_export_form(array $filters): void
{
    global $lang, $baseurl_short, $k;
    if (is_anonymous_user() || !empty($k)) {
        return;
    }
    ?>
    <form method="post" action="<?php echo escape($baseurl_short . 'pages/log_export.php'); ?>">
        <?php generateFormToken('log_export'); ?>
        <?php foreach ($filters as $name => $value) {
            if ($value !== null) { ?>
                <input type="hidden" name="<?php echo escape($name); ?>" value="<?php echo escape($value); ?>">
            <?php }
        } ?>
        <button type="submit" class="log-download-button">
            <span class="icon-download" aria-hidden="true"></span>
            <span><?php echo escape($lang['download_log_csv']); ?></span>
        </button>
    </form>
    <?php
}

/**
 * Display one main filter bar and download the applied selection.
 *
 * @param array $filters Validated active scope and filters.
 * @param string $url Log view URL.
 * @param array $navigation Navigation parameters retained when applying filters.
 * @param array $tables Available system log table names.
 * @return void
 */
function render_log_filters(array $filters, string $url, array $navigation = [], array $tables = []): void
{
    global $lang;
    $hidden = $navigation + array_diff_key($filters, array_flip(['from', 'to', 'log_search']));
    if ($tables && !$filters['table_reference']) {
        unset($hidden['table']);
    }
    $modal = ($navigation['modal'] ?? '') === 'true' || ($navigation['context'] ?? '') === 'Modal';
    ?>
    <div class="log-filter-bar">
        <form class="log-filter-fields" method="get" action="<?php echo escape($url); ?>"
            onsubmit="return <?php echo $modal ? 'ModalLoad' : 'CentralSpaceLoad'; ?>(this.action + '?' + jQuery(this).serialize(), true);">
            <?php foreach ($hidden as $key => $value) {
                if ($value !== null) { ?>
                    <input type="hidden" name="<?php echo escape($key); ?>" value="<?php echo escape($value); ?>">
                <?php }
            } ?>
            <?php foreach (['from' => 'fromdate', 'to' => 'todate'] as $key => $label) { ?>
                <label>
                    <?php echo escape($lang[$label]); ?>
                    <input type="date" name="<?php echo escape($key); ?>" value="<?php echo escape($filters[$key]); ?>">
                </label>
            <?php } ?>
            <?php if ($tables && !$filters['table_reference']) { ?>
                <select name="table" aria-label="<?php echo escape($lang['filter_by_table']); ?>">
                    <option value=""><?php echo escape($lang['filter_by_table']); ?></option>
                    <?php foreach ($tables as $table) { ?>
                        <option value="<?php echo escape($table); ?>" <?php echo $filters['table'] === $table ? 'selected' : ''; ?>>
                            <?php echo escape($table); ?>
                        </option>
                    <?php } ?>
                </select>
            <?php } ?>
            <?php if (isset($filters['log_search'])) { ?>
                <input type="text" name="log_search" aria-label="<?php echo escape($lang['searchbutton']); ?>"
                    placeholder="<?php echo escape($lang['searchbutton']); ?>" value="<?php echo escape($filters['log_search']); ?>">
            <?php } ?>
            <button type="submit"><?php echo escape($lang['filterbutton']); ?></button>
        </form>
        <?php render_log_export_form($filters); ?>
    </div>
    <?php
}

/**
 * Render the hierarchy toggle directly below the page heading.
 * @param bool $open Whether the hierarchy starts open.
 * @return void
 */
function render_featured_collection_hierarchy_toggle(bool $open): void
{
    global $lang;
    ?>
    <button type="button" id="fc-hierarchy-toggle" class="fc-hierarchy-link"
        aria-controls="fc-hierarchy-panel" aria-expanded="<?php echo $open ? 'true' : 'false'; ?>">
        <i class="icon-list-tree" aria-hidden="true"></i>
        <span><?php echo escape($lang[$open ? 'featured-hierarchy-hide' : 'featured-hierarchy-show']); ?></span>
    </button>
    <span id="fc-hierarchy-error" role="status"></span>
    <?php
}

/**
 * Start the shared layout for the Featured Collections tiles or a collection's search results.
 * @param int $current Current collection or category reference, or zero at the root.
 * @param bool $open Whether the hierarchy starts open.
 * @return void The caller closes the content and layout divs after rendering its usual content.
 */
function render_featured_collection_hierarchy_layout(int $current, bool $open): void
{
    global $baseurl_short, $featured_collections_root_collection, $lang, $userpermissions, $userref, $language;
    $root = (int) $featured_collections_root_collection;
    $account = (int) $userref . '-' . $root;
    $cache_key = hash('sha256', serialize([$account, $userpermissions, $language]));
    ?>
    <div id="fc-hierarchy-layout" class="fc-hierarchy-layout<?php echo $open ? ' is-open' : ''; ?>">
        <nav id="fc-hierarchy-panel" aria-label="<?php echo escape($lang['featured-hierarchy']); ?>"
            <?php echo $open ? '' : 'hidden'; ?>>
            <div class="fc-hierarchy-actions">
                <strong><?php echo escape($lang['collections']); ?></strong>
                <button type="button" class="fc-hierarchy-link" data-fc-action="toggle-all" hidden>
                    <?php echo escape($lang['featured-hierarchy-expand']); ?>
                </button>
            </div>
            <p class="fc-hierarchy-status" role="status"></p>
            <span class="fc-hierarchy-current" role="status" aria-atomic="true"></span>
            <ul class="fc-hierarchy-tree"></ul>
        </nav>
        <script>
            jQuery(function () {
                initFeaturedCollectionHierarchy({
                    url: <?php echo encode_js_value($baseurl_short . 'pages/ajax/featured_collection_hierarchy.php'); ?>,
                    current: <?php echo $current; ?>,
                    currentLabel: <?php echo encode_js_value($lang['currentcollection']); ?>,
                    root: <?php echo $root; ?>,
                    account: <?php echo encode_js_value($account); ?>,
                    cacheKey: <?php echo encode_js_value($cache_key); ?>,
                    open: <?php echo $open ? 'true' : 'false'; ?>,
                    userPreference: <?php echo featured_collection_hierarchy_has_user_preference() ? 'true' : 'false'; ?>,
                    token: {<?php echo generateAjaxToken('featured_collection_hierarchy'); ?>},
                    show: <?php echo encode_js_value($lang['featured-hierarchy-show']); ?>,
                    hide: <?php echo encode_js_value($lang['featured-hierarchy-hide']); ?>,
                    expandAll: <?php echo encode_js_value($lang['featured-hierarchy-expand']); ?>,
                    collapseAll: <?php echo encode_js_value($lang['featured-hierarchy-collapse']); ?>,
                    branch: <?php echo encode_js_value($lang['featured-hierarchy-branch']); ?>,
                    empty: <?php echo encode_js_value($lang['featured-hierarchy-empty']); ?>,
                    loading: <?php echo encode_js_value($lang['loading']); ?>,
                    error: <?php echo encode_js_value($lang['featured-hierarchy-error']); ?>
                });
            });
        </script>
        <div class="fc-hierarchy-content">
    <?php
}

/** Display the CSV import link for users with upload permission. */
function render_csv_upload_link()
{
    global $baseurl,$lang;

    if (checkperm("c")) {
        render_admin_page_link(
            $baseurl . '/pages/csv_upload/csv_upload.php',
            'icon-upload',
            $lang['csv_upload_nav_link'],
            $lang['csv_upload_intro']
        );
    }
}

/**
 * Append the history link to a displayed field where the viewer has access.
 *
 * @param array $field Displayed field definition.
 * @param string $value Rendered field value.
 * @return string Field markup with the optional history link.
 */
function append_field_history_link(array $field, string $value): string
{
    global $ref, $baseurl, $search, $lang;

    if (!can_view_field_history((int) $field['ref'])) {
        return $value;
    }
    $url = generateURL($baseurl . '/pages/track_field_history/field_history_log.php', [
        'ref' => $ref,
        'field' => $field['ref'],
        'field_title' => $field['title'],
        'search' => $search,
    ]);
    return $value . '<a href="' . escape($url) . '" style="margin-left: var(--space-20);">&gt;&nbsp;'
        . escape($lang['systemconfig_switch_track_field_history']) . '</a>';
}
