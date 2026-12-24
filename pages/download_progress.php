<?php
include "../include/boot.php";

# External access support (authenticate only if no key provided, or if invalid access key provided)
$k = getval("k", "");
if (($k == "") || (!check_access_key(getval("ref", "", true), $k))) {
    include "../include/authenticate.php";
}

$ref = getval("ref", "");
$size = getval("size", "");
$ext = getval("ext", "");

if (is_banned_extension($ext)) {
    $ext = 'jpg';
}

$alternative = getval("alternative", -1);
$iaccept = getval("iaccept", "off");
$usage = getval("usage", "-1");
$usagecomment = getval("usagecomment", "");
$email = getval('email', '');
$url = getval('url', '');
$files_panel = ($_SERVER['HTTP_X_RESOURCE_CONTENT'] ?? '') === '1';

if ($url == '') {
    $download_url_suffix = "?ref=" . urlencode($ref)  . "&size=" . urlencode($size) . "&ext=" . urlencode($ext)
        . "&k=" . urlencode($k) . "&alternative=" . urlencode($alternative) . "&iaccept=" . urlencode($iaccept);
    $download_url_suffix .= hook("addtodownloadquerystring");

    // Ensure any resource type overrides are applied
    if ($ref != '' && is_array($resource_data = get_resource_data($ref))) {
        resource_type_config_override($resource_data['resource_type']);
    }

    if ($download_usage && getval("usage", "") === "" && ($terms_download || $files_panel)) {
        redirect($baseurl_short . "pages/download_usage.php" . $download_url_suffix);
    }

    if (!($url = hook("getdownloadurl", "", array($ref, $size, $ext, 1, $alternative, $usage, $usagecomment, $email)))) { // used in remotedownload-plugin
        $download_url_suffix .= "&usage=" . urlencode($usage) . "&usagecomment=" . urlencode($usagecomment) . "&email=" . urlencode($email);
        $url = $baseurl . "/pages/download.php" . $download_url_suffix;
    }
} else {
    $url = sanitise_url($url);
    if (is_internal_url($url) && preg_match('/[\x00-\x1F\x7F]/', $url) !== 1) {
        $link_parts = parse_url(convert_to_absolute_url($url));
        // check that the download redirect is complete i.e. contains, usage, email 
        $url_parts = [];
        parse_str($link_parts['query'] ?? '', $url_parts);
        $url = generateURL($link_parts['path'], $url_parts, ['usage' => $usage, 'usagecomment' => $usagecomment, 'email' => $email]);
    } else {
        $url = '#';
    }
}

if (!$files_panel) {
    include "../include/header.php";
}

if (!$save_as) {
    ?>
    <script type="text/javascript">
        <?php if ($files_panel) { ?>
        directDownload(<?php echo encode_js_value($url); ?>);
        <?php } else { ?>
        window.setTimeout(function () {
            document.location = <?php echo encode_js_value($url); ?>;
        }, 1000);
        <?php } ?>
    </script>
    <?php
}
?>

<div class="<?php echo $files_panel ? 'resource-content resource-content-manager resource-plugin-form' : 'BasicsBox'; ?>">
    <?php if ($save_as) {
        # $save_as set or Opera browser? Provide a download link instead. Opera blocks any attempt to send it a download (meta/js redirect) ?>
        <h1><?php echo escape($lang["downloadresource"]); ?></h1>
        <p<?php if (!$files_panel) { ?> style="font-weight:bold;"<?php } ?>>
            <?php if (!$files_panel) { echo LINK_CARET; } ?>
            <a href="<?php echo escape($url); ?>"><?php echo escape($lang["rightclicktodownload"]); ?></a>
        </p>
    <?php } else {
        # Any other browser - standard 'your download will start shortly' text.
        ?>
        <h1><?php echo escape($lang["downloadinprogress"]); ?></h1>
        <p><?php echo escape(text($files_panel ? 'files_introtext' : 'introtext')); ?></p>
    <?php }

    if ($files_panel) { ?>
        <div class="resource-form-actions">
            <button type="button" onclick="this.closest('.single-resource').querySelector('.tabs-container #files').click();">
                <?php echo escape($lang['backtofilesoverview']); ?>
            </button>
        </div>
        </div>
        <?php return;
    }

    $offset = getval("saved_offset", getval("offset", 0, true));
    $order_by = getval("saved_order_by", getval("order_by", ""));
    $sort = getval("saved_sort", getval("sort", ""));
    $archive = getval("saved_archive", getval("archive", ""));

    // Set parameters for links
    $url_parameters = array(
        "ref" => $ref,
        "k" => $k,
        "search" => getval("search", ""),
        "offset" => $offset,
        "order_by" => $order_by,
        "sort" => $sort,
        "archive" => $archive
    );
    ?>
    <p>
        <a onclick="return CentralSpaceLoad(this,true);" href="<?php echo generateURL($baseurl_short . "pages/view.php", $url_parameters) ?>">
            <?php echo LINK_CARET_BACK . escape($lang["backtoresourceview"]); ?>
        </a>
    </p>

    <?php if (strpos($url_parameters["search"], "!collection") !== false) { ?>
        <p>
            <a onclick="return CentralSpaceLoad(this,true);" href="<?php echo generateURL($baseurl_short . "pages/search.php", $url_parameters) ?>">
                <?php echo LINK_CARET_BACK . escape($lang["backtoresults"]); ?>
            </a>
        </p>
        <?php
    }

    if ($k == "") { ?>
        <p>
            <a onclick="return CentralSpaceLoad(this,true);" href="<?php echo generateURL($baseurl_short . "pages/home.php") ?>">
                <?php echo LINK_CARET_BACK . escape($lang["backtohome"]); ?>
            </a>
        </p>
        <?php
    }
    ?>
</div>

<?php
include "../include/footer.php";
