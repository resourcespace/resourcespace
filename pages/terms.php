<?php
include_once "../include/boot.php";

# External access support (authenticate only if no key provided)
$k = getval("k", "");
$k_shares_collection = getval("collection", "");
$k_shares_ref = getval("ref", "");
$ref = getval("ref", "");
$upload = (getval("upload", "") != "");

# Check access key because we need to honor terms requirement at user group override level
if ($k != "") {
    if ($k_shares_collection != "") {
        if (!check_access_key_collection(getval("collection", "", true), $k)) {
            include "../include/authenticate.php";
        }
    } elseif ($k_shares_ref != "") {
        if (!check_access_key(getval("ref", ""), $k)) {
            include "../include/authenticate.php";
        }
    }
} else {
    include "../include/authenticate.php";
}

// Ensure any resource type overrides are applied
if ($ref != '' && is_array($resource_data = get_resource_data($ref))) {
    resource_type_config_override($resource_data['resource_type']);
}

$url = getval("url", "pages/home.php?login=true");
$newurl = hook("beforeredirectchangeurl");

if (is_string($newurl)) {
    $url = $newurl;
}

$terms_save = getval('save', '');
if ('' != $terms_save && enforcePostRequest(false) && getval('iaccept', '') === 'on') {
    ps_query("UPDATE user SET accepted_terms = 1 WHERE ref = ?", array("i",$userref));
    $url .= (str_contains($url, '?') ? '&' : '?') . 'iaccept=on';

    if (strpos($url, 'download_progress.php') !== false || strpos($url, 'download.php') !== false) {
        $temp_download_key = download_link_generate_key((isset($userref) ? $userref : $k), $ref);
        rs_setcookie("dl_key", $temp_download_key, 1, $baseurl_short, "", substr($baseurl, 0, 5) == "https", true);

        global $download_usage;
        if ($download_usage && strpos($url, 'download_usage.php') === false) {
            $params = array();
            if (($pos = strpos($url, '?')) !== false) {
                parse_str(substr($url, $pos + 1), $params);
            }
            $url = generateURL($baseurl_short . 'pages/download_usage.php', array_merge(['url' => $url], $params));
        }
    }

    if (strpos($url, 'upload_batch.php') !== false || strpos($url, 'edit.php') !== false) {
        rs_setcookie("acceptedterms", true, 1);
    }

    redirect($url);
}

if (
    $terms_save === ''
    && !(
        (
            $terms_upload 
            && 
            (
                strpos($url, 'edit.php') !== false
                || strpos($url, 'upload_batch.php') !== false
            )
        )
        || 
        (
            $terms_download 
            && strpos($url, 'download') !== false
        )
        || getval("noredir", "") !== ""
    )
) {
    redirect($url);
}

$files_panel = ($_SERVER['HTTP_X_RESOURCE_CONTENT'] ?? '') === '1' && !$upload;
global $useracceptedterms;
if ($useracceptedterms || trim($k) !== '') {
    $decline_link = $files_panel
        ? "this.closest('.single-resource').querySelector('.tabs-container #files').click();"
        : "window.history.go(-1)";
} else {
    $decline_link = "window.location='" . generateURL($baseurl . '/login.php', ['logout' => true, 'nc' => time()]) . "'";
}

if (!$files_panel) {
    include "../include/header.php";
}
?>

<div class="<?php echo $files_panel ? 'resource-content resource-content-manager resource-plugin-form' : 'BasicsBox'; ?>">
    <?php if ($files_panel) {
        render_resource_files_back_link((int) $ref);
    } ?>
    <h1><?php echo escape($lang["termsandconditions"]); ?></h1>
    <p><?php echo escape(text("introtext")); ?></p>
  
    <div class="<?php echo $files_panel ? 'field-text-only' : 'Question'; ?>">
        <?php if (!$files_panel) { ?><label><?php echo escape($lang["termsandconditions"]); ?></label><?php } ?>
        <div class="<?php echo $files_panel ? 'resource-form-value' : 'Terms'; ?>">
            <?php
            $termstext = text(($upload ? "upload_terms" : "terms"));
            $modified_termstext = hook('modified_termstext');

            if ($modified_termstext != '') {
                $termstext = $modified_termstext;
            }

            if (is_html($termstext)) {
                echo strip_tags_and_attributes($termstext);
            } else {
                echo escape($termstext);
            }
            ?>
        </div>
        <?php if (!$files_panel) { ?><div class="clearerleft"></div><?php } ?>
    </div>
    
    <form method="post" action="<?php echo $baseurl_short?>pages/terms.php?k=<?php echo urlencode($k); ?>&collection=<?php echo urlencode($k_shares_collection); ?>" 
        <?php if ($files_panel) { ?>data-resource-content-form<?php } ?>
        onsubmit="if (!this.elements.iaccept.checked) {alert(<?php echo escape(encode_js_value($lang['mustaccept'])); ?>);return false;}">
        <?php generateFormToken("terms"); ?>
        <?php if ($files_panel) { ?>
            <input type="hidden" name="save" value="true">
        <?php } ?>
        <input type=hidden name="url" value="<?php echo escape($url)?>">
        <input type=hidden name="ref" value="<?php echo escape($ref)?>">
        <?php if ($upload) { ?>
            <input type="hidden" name="upload" value="1">
        <?php } ?>
        
        <?php if ($files_panel) { ?>
            <div class="field-input">
                <label class="resource-form-choice">
                    <input type="checkbox" class="form-checkbox" name="iaccept" id="iaccept" required>
                    <?php echo escape($lang['iaccept']); ?>
                </label>
            </div>
        <?php } else { ?>
            <div class="Question">
                <label for="iaccept"><?php echo escape($lang['iaccept']); ?></label>
                <input type="checkbox" name="iaccept" id="iaccept">
                <div class="clearerleft"></div>
            </div>
        <?php } ?>
        
        <div class="<?php echo $files_panel ? 'resource-form-actions' : 'QuestionSubmit'; ?>">
            <input
                <?php if (!$files_panel) { ?>name="save"<?php } ?>
                type="submit"
                value="<?php echo escape($lang["proceed"]); ?>"
            />
            <?php if ($files_panel) { ?>
                <button type="button" name="decline" onclick="<?php echo escape($decline_link); ?>">
                    <?php echo escape($lang['idecline']); ?>
                </button>
            <?php } else { ?>
                <input type="button" name="decline" onclick="<?php echo escape($decline_link); ?>"
                    value="<?php echo escape($lang['idecline']); ?>">
            <?php } ?>
        </div>
    </form>
</div>

<?php
if (!$files_panel) {
    include "../include/footer.php";
}
?>
