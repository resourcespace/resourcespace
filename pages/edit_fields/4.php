<?php /* -------- Date ---------------------------- */

global $reset_date_upload_template, $reset_date_field, $blank_date_upload_template,$date_d_m_y,$date_validation_js;

# Start with a null date
$dy = "";
$dm = $dd = $dh = $di = -1;

$y = getval("$name-y", "");
$m = getval("$name-m", "");
$d = getval("$name-d", "");
$h = getval("$name-h", "");
$i = getval("$name-i", "");
$resetform =  getval("resetform","");

if (
    (
        !$blank_date_upload_template
        || $ref > 0
        || '' != getval('submitted', '')
    )
    && !empty(array_filter([$value ?? '', $y, $m, $d, $h, $i], 'strlen'))
    && $resetform == ''
) {
    if ($value != "") {
        #fetch the date parts from the value
        $sd = explode(" ", $value);
        if (count($sd) >= 2) {
            # Attempt to extract hours and minutes from second part.
            $st = explode(":", $sd[1]);
            if (count($st) >= 2) {
                $dh = intval($st[0]);
                $di = intval($st[1]);
            }
        }

        # Extract date parts taking account of BCE dates which have a leading -
        $value = $sd[0];
        $sd = explode("-", $value);

        if (substr($value, 0, 1) === "-") {
            if (count($sd) >= 2) {
                $dy = "-" . $sd[1];
            }
            if (count($sd) >= 3) {
                $dm = intval($sd[2]);
            }
            if (count($sd) >= 4) {
                $dd = intval($sd[3]);
            }
        } else {
            if (count($sd) >= 1) {
                $dy = $sd[0];
            }
            if (count($sd) >= 2) {
                $dm = intval($sd[1]);
            }
            if (count($sd) >= 3) {
                $dd = intval($sd[2]);
            }
        }
    } else {
        # values from incomplete uploads may be present even if no value is set
        $dy = $y;
        $dm = $m;
        $dd = $d;
        $dh = $h;
        $di = $i;
    }
} elseif (
    $resetform != ""
    && $reset_date_upload_template
    && "field_$reset_date_field" == $name) {
    $dy = date('Y');
    $dm = date('m');
    $dd = date('d');
    $dh = date('H');
    $di = date('i');
}

$date_parts_layout = !empty($field['field_input']);
$date_parts = [
    'd' => [$lang['day'], 1, 31, $dd],
    'm' => [$lang['month'], 1, 12, $dm],
    'y' => [$lang['year'], -9999, 9999, $dy],
    'h' => [$lang['hour'], 0, 23, $dh],
    'i' => [$lang['date_minute'], 0, 59, $di],
];
$part_order = $date_d_m_y ? ['d', 'm', 'y'] : ['m', 'd', 'y'];
if ($field['type'] != FIELD_TYPE_DATE) {
    $part_order = array_merge($part_order, ['h', 'i']);
}
if ($date_parts_layout) {
    $required = !$is_template && (int) $field['required'] === 1;
    $patterns = [
        'd' => '0?[1-9]|[12][0-9]|3[01]',
        'm' => '0?[1-9]|1[0-2]',
        'h' => '[01]?[0-9]|2[0-3]',
        'i' => '[0-5]?[0-9]',
    ];
    ?>
    <div class="resource-date-parts" data-resource-date-parts="<?php echo escape($name); ?>"
        <?php echo $required ? 'data-resource-date-required' : ''; ?>>
        <?php foreach ($part_order as $part) {
            [$label, $minimum, $maximum, $part_value] = $date_parts[$part];
            $year = $part === 'y';
            if (!$year && $part_value !== '' && $part_value >= $minimum && $part_value <= $maximum) {
                $part_value = sprintf('%02d', $part_value);
            } elseif (!$year && (int) $part_value < $minimum) {
                $part_value = '';
            }
            ?>
            <label class="resource-date-part<?php echo $year ? ' resource-date-year' : ''; ?>">
                <span><?php echo escape($label); ?></span>
                <input type="text" id="<?php echo escape($name . '-' . $part); ?>"
                    name="<?php echo escape($name . '-' . $part); ?>"
                    value="<?php echo escape((string) $part_value); ?>"
                    <?php if ($year) { ?>
                        pattern="-?[0-9]{1,4}" maxlength="5"
                    <?php } else { ?>
                        inputmode="numeric" pattern="<?php echo escape($patterns[$part]); ?>" maxlength="2"
                    <?php } ?>>
            </label>
            <?php if ($year) { ?>
                <div class="resource-date-calendar">
                    <button type="button" class="resource-date-calendar-button">
                        <i class="icon-calendar" aria-hidden="true"></i>
                        <?php echo escape($lang['show_calendar']); ?>
                    </button>
                    <input type="date" class="resource-date-picker" tabindex="-1"
                        aria-label="<?php echo escape($lang['show_calendar']); ?>">
                </div>
            <?php } ?>
        <?php } ?>
    </div>
    <?php
} else {
    foreach ($part_order as $part) {
        [$label, $minimum, $maximum, $part_value] = $date_parts[$part];
        if ($part === 'y') {
            ?>
            <label class="accessibility-hidden" for="<?php echo escape($name); ?>-y">
                <?php echo escape($label); ?>
            </label>
            <input type="text" id="<?php echo escape($name); ?>-y" name="<?php echo escape($name); ?>-y"
                value="<?php echo escape($dy); ?>" size="5">
            <?php
            continue;
        }
        if ($part === 'h') {
            echo '&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;';
        }
        $label = match ($part) {
            'h' => $lang['hour-abbreviated'],
            'i' => $lang['minute-abbreviated'],
            default => $label,
        };
        ?>
        <select id="<?php echo escape($name . '-' . $part); ?>" name="<?php echo escape($name . '-' . $part); ?>">
            <option value=""><?php echo escape($label); ?></option>
            <?php for ($option = $minimum; $option <= $maximum; $option++) {
                $option_value = sprintf('%02d', $option);
                ?>
                <option value="<?php echo escape($option_value); ?>"
                    <?php echo $option == $part_value ? 'selected' : ''; ?>>
                    <?php echo escape($part === 'm' ? $lang['months_list'][$option - 1] : $option_value); ?>
                </option>
            <?php } ?>
        </select>
        <?php
    }
}
?>

<script>
    jQuery(document).ready(function() {
        const field = <?php echo encode_js_value($name); ?>;
        const parts = jQuery('[id^="' + field + '-"]');
        const dateValues = () => parts.map((index, part) => part.value).get();
        let lastValidValues = dateValues();
        parts.on('change', function() {
            // The sheet validates the complete draft on Save or departure.
            const required = this.closest('[data-resource-date-required]');
            if (this.closest('.sheet-editor') || !sufficientDateParts(field)
                || (required && required.querySelector('.resource-date-year input').value === '')) {
                return;
            }
            if (!validate_date_field(field)) {
                parts.each((index, part) => { part.value = lastValidValues[index]; });
                return;
            }
            lastValidValues = dateValues();
            <?php if ($edit_autosave) { ?>
                AutoSave(<?php echo encode_js_value((string) $field['ref']); ?>);
            <?php } ?>
        });
    });

    <?php
    if ($date_validation_js) {
        ?>
        function validate_date_field(field_ref, showError = true) {
            const invalidDate = () => {
                if (showError) {
                    styledalert(
                        <?php echo encode_js_value($lang['error']); ?>,
                        <?php echo encode_js_value($lang['invalid_date_generic']); ?>
                    );
                }
                return false;
            };
            let day   = jQuery('#'+field_ref+'-d').val();
            let month = jQuery('#'+field_ref+'-m').val();
            let year  = jQuery('#'+field_ref+'-y').val(); 
            <?php
            // If using Date and optional time, validate hour and minute
            if ($field["type"] != 10) {
                ?>
                let hour = jQuery('#'+field_ref+'-h').val();
                let minute = jQuery('#'+field_ref+'-i').val();
                hour_is_valid = false;
                minute_is_valid = false;

                if ((hour >= 0 && hour <= 23) || (!hour)) {
                    hour_is_valid=true;
                }
                if ((minute >= 0 && minute <= 59) || (!minute)) {
                    minute_is_valid=true;
                }
                if (!hour_is_valid || !minute_is_valid) {
                    return invalidDate();
                }

            <?php
            } ?>
            // Day and month viability check
            let day_is_valid=false;
            let month_is_valid=false;
            if ((day >= 1 && day <= 31) || !day) {
                day_is_valid=true;
            }
            if ((month >= 1 && month <= 12) || !month) {
                month_is_valid=true;
            }
            if (!day_is_valid || !month_is_valid) {
                return invalidDate();
            }

            // The minimum viable non-blank date must have a valid year which can be CE or BCE
            let year_formatted="";
                if (year != "" && year!=undefined) {
                    let year_is_valid=false;
                    if (isNumericValue(year)) {
                        if (year >=-9999 && year <=9999) {
                            year_is_valid=true;
                            // Refresh year to ensure it is in the correct format yyyy or -yyyy
                            if (year>=0) {
                                year_formatted = year.toString().padStart(4,'0');
                            } else {
                                year_formatted = "-"+(0-year).toString().padStart(4,'0');
                            }
                            jQuery('#'+field_ref+'-y').val(year_formatted);
                        }
                    }
                    if (!year_is_valid) {
                        return invalidDate();
                    }
                } else {
                    jQuery('#'+field_ref+'-y').val("");
                }
                year =jQuery('#'+field_ref+'-y').val();

            // Partial date viability check  
            let year_numeric=isNumericValue(year);
            let month_numeric=isNumericValue(month);
            let day_numeric=isNumericValue(day);
            let date_is_valid=true;

            if (year_numeric) {
                if (month_numeric && day_numeric) {
                    date_is_valid=true; // All present
                } else  {
                    if (day_numeric) {  
                        date_is_valid=false; // Year and day without month
                    }
                }
            } else {
                // Year absent
                if (day_numeric && !month_numeric) {  
                    date_is_valid=true; // Allow day only
                } else {
                    if (!day_numeric && month_numeric) {  
                        date_is_valid=true; // Allow month only
                    }
                }
            }
            
            if (!date_is_valid) {
                return invalidDate();
            }

            // Fully entered date viability check  
            if (year_numeric && month_numeric && day_numeric) {
                // For CE dates only, check the viability of the entered date we must convert the date object back to ISO format
                // BCE dates are accepted as-is because this technique does not work for them due to known limitations of the Date class
                if (year>=0) {
                    // Construct an ISO date string formatted as yyyy-mm-dd (or -yyyy-mm-dd for BCE date)
                    let date_entered_iso = year + '-' + month.padStart(2, '0') + '-' + day.padStart(2, '0');
                    // When the whole date is entered then date object creation allows the presence of additional days 
                    let date_entered_obj = new Date(date_entered_iso);
                    if (Number.isNaN(date_entered_obj.getTime())) {
                        return invalidDate();
                    }
                    const date_viable_iso = date_entered_obj.toISOString().split('T')[0];
                    // So an entered ISO date of 2021-02-30 will convert back into 2021-03-02
                    // If the entered ISO date matches its converted back counterpart then it's a viable date  
                    if (date_entered_iso !== date_viable_iso) {
                        return invalidDate();
                    }
                }
            }
            return date_is_valid;
        }
        <?php
        $date_validation_js = false;
    }
    ?>
</script>
