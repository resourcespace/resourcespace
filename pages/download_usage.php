<?php
include "../include/boot.php";

# External access support (authenticate only if no key provided, or if invalid access key provided)
$k           = getval('k', '');
$ref         = getval('ref', '', true);
$col         = getval('collection', getval('col', -1, true), true);
$size        = getval('size', '');
$ext         = getval('ext', '');
$alternative = getval('alternative', -1);
$iaccept     = getval('iaccept', 'off');
$url         = getval('url', '');

$email       = getval('email', '');
$usage       = getval("usage", '', true);
$usagecomment = getval("usagecomment", '');

$error = array();

// The destination parameters override the form fields on redirect. Check the same file on GET and POST.
parse_str((string) parse_url($url, PHP_URL_QUERY), $url_parts);

if (-1 != $col) {
    $need_to_authenticate = !check_access_key_collection($col, $k);
} else {
    $ref = $url_parts['ref'] ?? $ref;
    $size = $url_parts['size'] ?? $size;
    $alternative = $url_parts['alternative'] ?? $alternative;
    if (!is_positive_int_loose($ref) || ($url_parts['k'] ?? $k) !== $k) {
        http_response_code(400);
        exit(escape($lang['error_invalid_input']));
    }
    $need_to_authenticate = !check_access_key($ref, $k);
}

if ('' == $k || $need_to_authenticate) {
    include '../include/authenticate.php';
}

if ($col == -1) {
    $resource = get_resource_view_resource((int) $ref);
    if (!resource_download_allowed($ref, $size, $resource['resource_type'], $alternative)) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
}

hook("pageevaluation");

$download_url_suffix = hook("addtodownloadquerystring");

if (getval("save", '') != '' && enforcePostRequest(false)) {
    $fields["usage"] = $usage;
    $fields["usagecomment"] = $usagecomment;
    $fields["email"] = $email;

    // validate input fields
    $error = validate_input_download_usage($fields);

    if (count($error) === 0) {
        $download_url_suffix_params = [];
        $download_url_suffix .= ($download_url_suffix == '') ? '?' : '&';
        if ($download_usage && -1 != $col) {
            $download_url_suffix_params["collection"] = $col;
            $redirect_url = "pages/collection_download.php";
            $download_url_suffix_params = array_merge($download_url_suffix_params, array("email" => $email));
        } else {
            $download_url_suffix_params["ref"] = $ref;
            $redirect_url = "pages/download_progress.php";
        }
        $download_url_suffix_params = array_merge(
            $download_url_suffix_params,
            [
                "size"          => $size,
                "ext"           => $ext,
                "k"             => $k,
                "alternative"   => $alternative,
                "iaccept"       => $iaccept,
                "usage"         => $usage,
                "usagecomment"  => $usagecomment,
                "offset"        => getval("saved_offset", getval("offset", 0, true)),
                "order_by"      => getval("saved_order_by", getval("order_by", '')),
                "sort"          => getval("saved_sort", getval("sort", '')),
                "archive"       => getval("saved_archive", getval("archive", '')),
                "email"         => $email
            ]
        );

        if (str_ends_with((string) parse_url($url, PHP_URL_PATH), '/download.php') && !empty($url_parts['noattach'])) {
            // generateURL adds the original query parameters below, together with the submitted usage.
            $redirect_url = 'pages/download.php';
        } elseif (strpos($url, 'download.php') !== false && (strpos($url, $baseurl_short) !== false || strpos($url, $baseurl) !== false)) {
            $download_url_suffix_params['url'] = $url;
        }
        redirect(generateURL($redirect_url, $download_url_suffix_params, $url_parts));
    }
}

$files_panel = ($_SERVER['HTTP_X_RESOURCE_CONTENT'] ?? '') === '1' && $col == -1;
if (!$files_panel) {
    include "../include/header.php";
}

if (isset($download_usage_prevent_options)) { ?>
    <script>
        function checkvalidusage(select) {
            const blockedOptions = <?php echo encode_js_value(array_values($download_usage_prevent_options)); ?>;
            const blocked = blockedOptions.includes(select.selectedOptions[0].text);
            select.form.elements.namedItem('submit').disabled = blocked;
            if (blocked) {
                alert(<?php echo encode_js_value($lang['download_usage_option_blocked']); ?>);
            }
        }
    </script>   
    <?php
} ?>

<div class="<?php echo $files_panel ? 'resource-content resource-content-manager resource-plugin-form' : 'BasicsBox'; ?>">
    <?php if ($files_panel) {
        render_resource_files_back_link((int) $ref);
    } ?>
    <h1><?php echo escape($lang["usage"]); ?></h1>
    <p><?php echo strip_tags_and_attributes($lang["indicateusage"], array('a'), array('href', 'target')); ?></p>
    <form method="post" action="<?php echo escape($baseurl_short . 'pages/download_usage.php' . $download_url_suffix); ?>"
        <?php if ($files_panel) { ?>data-resource-content-form<?php } ?>>
        <?php
        generateFormToken("download_usage");

        if ($download_usage) { ?>
            <input type="hidden" name="url" value="<?php echo escape($url); ?>" />
            <?php if ($col != -1) { ?>
                <input type="hidden" name="col" value="<?php echo escape($col); ?>" />
            <?php }
        } ?>
        <input type="hidden" name="ref" value="<?php echo escape($ref) ?>" />
        <input type="hidden" name="size" value="<?php echo escape($size) ?>" />
        <input type="hidden" name="ext" value="<?php echo escape($ext) ?>" />
        <input type="hidden" name="alternative" value="<?php echo escape($alternative) ?>" />
        <input type="hidden" name="k" value="<?php echo escape($k) ?>" />
        <input type="hidden" name="save" value="true" />
        <input type="hidden" name="iaccept" value="<?php echo escape($iaccept) ?>" />

        <?php if ($download_usage_email) { ?>
            <div class="<?php echo $files_panel ? 'field-input' : 'Question'; ?>">
                <label for="download-usage-email"><?php echo escape($lang['emailaddress']); ?></label>
                <input name="email" id="download-usage-email" type="text" class="stdwidth" value="<?php echo escape($email); ?>"
                    <?php if (isset($error['email'])) { ?>aria-invalid="true" aria-describedby="download-email-error"<?php } ?>>
                <?php if (isset($error['email'])) { ?>
                    <span class="<?php echo $files_panel ? 'FormIncorrect' : 'error'; ?>" role="alert" id="download-email-error">
                        <?php echo escape($error['email']); ?>
                    </span>
                <?php } ?>
                <?php if (!$files_panel) { ?><div class="clearerleft"></div><?php } ?>
            </div>
        <?php }

        if (!$remove_usage_textbox && !$usage_textbox_below) {
            echo html_usagecomments($usagecomment, $error, $files_panel);
        } ?>

        <div class="<?php echo $files_panel ? 'field-input' : 'Question'; ?>">
            <label for="usage"><?php echo escape($lang["indicateusagemedium"]); ?></label>
            <select class="stdwidth" name="usage" id="usage"
                <?php if (isset($error['usage'])) { ?>aria-invalid="true" aria-describedby="download-usage-error"<?php } ?>
                <?php if (isset($download_usage_prevent_options)) { ?>onchange="checkvalidusage(this);"<?php } ?>>
                <option value=""><?php echo escape($lang["select"]); ?></option>
                <?php
                foreach ($download_usage_options as $option_id => $option_label) {
                    $selected = (string) $option_id === (string) $usage ? 'selected' : '';
                    ?>
                    <option <?php echo $selected; ?> value="<?php echo escape((string) $option_id); ?>">
                        <?php echo escape(i18n_get_translated($option_label)); ?>
                    </option>
                    <?php
                } ?>
            </select>
            <?php if (isset($error['usage'])) { ?>
                <span class="<?php echo $files_panel ? 'FormIncorrect' : 'error'; ?>" role="alert" id="download-usage-error">
                    <?php echo escape($error['usage']); ?>
                </span>
            <?php } ?>
            <?php if (!$files_panel) { ?><div class="clearerleft"></div><?php } ?>
        </div>

        <?php if ($usage_textbox_below && !$remove_usage_textbox) {
            echo html_usagecomments($usagecomment, $error, $files_panel);
        } ?>

        <div class="<?php echo $files_panel ? 'resource-form-actions' : 'QuestionSubmit'; ?>">
            <input name="submit" type="submit" id="submit" value="<?php echo escape($lang["action-download"]); ?>" />
        </div>
    </form>
</div>

<?php
if (!$files_panel) {
    include "../include/footer.php";
}

/**
 * HTML for usage comments input field
 *
 * @param string $usagecomment  - submitted value for field
 * @param array $error          - array of form field validation error messages
 * @param bool $files_panel Use the resource overlay field layout.
 *
 * @return string $html         - HTML string to display
 */

function html_usagecomments($usagecomment, $error, bool $files_panel = false)
{
    global $lang;

    ob_start();
    ?>
    <div class="<?php echo $files_panel ? 'field-input' : 'Question'; ?>">
        <label for="usagecomment"><?php echo escape($lang['usagecomments']); ?></label>
        <textarea rows="5" name="usagecomment" id="usagecomment" class="stdwidth"
            <?php if (isset($error['usagecomment'])) { ?>aria-invalid="true" aria-describedby="usagecomment-error"<?php } ?>
        ><?php echo escape($usagecomment); ?></textarea>
        <?php if (isset($error['usagecomment'])) { ?>
            <span class="<?php echo $files_panel ? 'FormIncorrect' : 'error'; ?>" role="alert" id="usagecomment-error">
                <?php echo escape($error['usagecomment']); ?>
            </span>
        <?php } ?>
        <?php if (!$files_panel) { ?><div class="clearerleft"></div><?php } ?>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Validate download usage form field values. Uses config var $usage_comment_blank to determine whether to validate usagecomment
 *
 * @param array $fields - list of fields to validate
 *
 * @return array $error - list of fields with error messages
 */

function validate_input_download_usage($fields)
{
    global $lang, $usage_comment_blank, $download_usage_email, $remove_usage_textbox, $download_usage_options;
    $error = array();
    $error["usage"] = isset($download_usage_options[$fields["usage"]]) ? "" : $lang["usageincorrect"];

    if (!$remove_usage_textbox) {
        $error["usagecomment"] = $fields["usagecomment"] == "" && !$usage_comment_blank ? $lang["usageincorrect"] : "";
    }

    if ($download_usage_email) {
        $error["email"] = !filter_var($fields["email"], FILTER_VALIDATE_EMAIL) ? $lang["error_invalid_email"] : "";
    }

    $error = array_filter($error);

    return $error;
}

?>
