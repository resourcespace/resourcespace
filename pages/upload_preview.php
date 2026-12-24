<?php
include "../include/boot.php";
include "../include/authenticate.php";

if (checkperm("F*") && !$custompermshowfile) {
    exit("Permission denied.");
}

include_once "../include/image_processing.php";

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$status = "";
$error = false;
$resource = get_resource_data($ref);

if (resource_file_readonly($ref)) {
    error_alert($lang['error-permissiondenied']);
    exit();
} elseif (!is_array($resource)) {
    error_alert($lang['resourcenotfound']);
    exit();
} elseif (!get_edit_access($ref, $resource["archive"], $resource)) {
    error_alert($lang['error-permissiondenied']);
    exit();
}

if ($resource["lock_user"] > 0 && $resource["lock_user"] != $userref) {
    $error = get_resource_lock_message($resource["lock_user"]);
    http_response_code(403);
    exit($error);
}

# fetch the current search
$search = getval("search", "");
$order_by = getval("order_by", "relevance");
$offset = getval("offset", 0, true);
$restypes = getval("restypes", "");

if (strpos($search, "!") !== false) {
    $restypes = "";
}

$archive = getval("archive", "");
$per_page = getval("per_page", 0, true);
$default_sort_direction = "DESC";

if (substr($order_by, 0, 5) == "field") {
    $default_sort_direction = "ASC";
}

$sort = getval("sort", $default_sort_direction);
$previewresource = getval("previewref", 0, true);
$previewresourcealt = getval("previewalt", -1, true);
$default_sort_direction = "DESC";

if (substr($order_by, 0, 5) == "field") {
    $default_sort_direction = "ASC";
}

$sort = getval("sort", $default_sort_direction);
$curpos = getval("curpos", "");
$go = getval("go", "");

$urlparams = array(
    'ref'                       => $ref,
    'search'                    => $search,
    'order_by'                  => $order_by,
    'offset'                    => $offset,
    'restypes'                  => $restypes,
    'archive'                   => $archive,
    'default_sort_direction'    => $default_sort_direction,
    'sort'                      => $sort,
    'curpos'                    => $curpos,
    'refreshcollectionframe'    => 'true'
);

// The alternative-file manager can select an existing preview without uploading a file.
if ($previewresource > 0 && !isset($_FILES['userfile']) && $_SERVER['REQUEST_METHOD'] === 'POST' && enforcePostRequest(false)) {
    $status = replace_preview_from_resource($ref, $previewresource, $previewresourcealt);
    if ($status !== false) {
        redirect(generateURL($baseurl . "/pages/view.php", $urlparams));
        exit();
    }
    $error = true;
}

resource_type_config_override($resource['resource_type']);
if (
    !can_upload_preview_image($ref) || get_resource_access($resource) == RESOURCE_ACCESS_CONFIDENTIAL
    || (getval('k', '') !== '' && !internal_share_access())
) {
    error_alert($lang['error-permissiondenied']);
    exit();
}
if (overquota()) {
    error_alert($lang['overquota']);
    exit();
}

if (
    array_key_exists("userfile", $_FILES)
    && enforcePostRequest(false)
    && $_FILES['userfile']['error'] === UPLOAD_ERR_OK
) {
    $status = upload_preview($ref);
    if ($status !== false) {
        redirect(generateURL($baseurl . "/pages/view.php", $urlparams));
        exit();
    }
    $error = true;
}

$dashboard = get_resource_preview_uploader_config($ref);
include "../include/header.php";
?>

<div class="BasicsBox"> 
    <h1>
        <?php
        echo escape($lang["uploadpreview"]);
        render_help_link("user/edit-resource-preview");
        ?>
    </h1>

    <p><?php echo escape(text("introtext")); ?></p>

    <?php if ($error) { ?>
        <p role="alert" class="FormIncorrect">
            <?php
            echo escape(str_replace_formatted_placeholder(
                '%extensions',
                'JPG',
                $lang['invalidextension_mustbe-extensions']
            ));
            ?>
        </p>
    <?php } ?>
    <?php
    $upload_url = generateURL($baseurl_short . 'pages/upload_preview.php', $urlparams);
    if ($dashboard === []) {
        render_resource_preview_upload_form($upload_url);
    } else {
        $back_url = generateURL($baseurl_short . 'pages/view.php', $urlparams);
        ?>
        <div id="standalone-preview-upload">
            <div data-resource-content-uploader="<?php echo escape(json_encode($dashboard)); ?>">
                <div data-resource-upload-dashboard></div>
            </div>
        </div>
        <script>
            jQuery(() => ResourceSpace.Modules.ResourceView.InitializeResourceContentUploader(
                document.getElementById('standalone-preview-upload'),
                () => window.location.assign(<?php echo encode_js_value($back_url); ?>)
            ));
        </script>
        <noscript><?php render_resource_preview_upload_form($upload_url); ?></noscript>
    <?php } ?>
    <p>
        <a onclick="return ModalLoad(this,true);" href="view.php?ref=<?php echo urlencode($ref)?>">
            <?php echo LINK_CARET_BACK . escape($lang["backtoresourceview"]); ?>
        </a>
    </p>

</div>

<?php
include "../include/footer.php";
