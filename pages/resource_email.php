<?php
require_once __DIR__ . '/../include/boot.php';
require_once __DIR__ . '/../include/authenticate.php';

$share_drawer = $share_drawer ?? false;

$ref = getval("ref", "", true);
// Fetch resource data
$resource = get_resource_data($ref);

if ($resource === false) {
    exit($lang['resourcenotfound']);
}

// fetch the current search
$search = getval("search", "");
$order_by = getval("order_by", "relevance");
$offset = getval("offset", 0, true);
$restypes = getval("restypes", "");

if (strpos($search, "!") !== false) {
    $restypes = "";
}

$archive = getval("archive", 0, true);
$modal = (getval("modal", "") == "true");
$default_sort_direction = "DESC";

if (substr($order_by, 0, 5) == "field") {
    $default_sort_direction = "ASC";
}

$sort = getval("sort", $default_sort_direction);
$minaccess = get_resource_access($ref);

// Check if sharing permitted
if (!$email_sharing || !can_share_resource($ref, $minaccess) || is_anonymous_user()) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}

$user_select_internal = checkperm("noex") ||  intval($user_dl_limit) > 0;
$errors = "";

if (getval("save", "") != "" && enforcePostRequest(getval("ajax", false))) {
    // Build a new list and insert
    $users = getval($share_drawer ? 'shareEmailusers' : 'users', '');
    $message = getval("message", "");
    $access = (int) getval('access', $user_select_internal ? $minaccess : -1, false, 'is_int_loose');
    $add_internal_access = getval('grant_internal_access', '') !== ''
        && $minaccess == RESOURCE_ACCESS_FULL && get_edit_access($ref, $resource['archive'], $resource);
    $expires = getval("expires", "");
    $group = (int) getval('usergroup', $usergroup, false, 'is_positive_int_loose');
    $sharepwd = getval('sharepassword', '');
    $include_recipients = getval('list_recipients', '') !== '';

    $user_email = "";
    $from_name = $userfullname;

    if (getval("ccme", false)) {
        $cc = $useremail;
    } else {
        $cc = "";
    }

    if (!$user_select_internal) {
        if (!resource_share_options_allowed($minaccess, $access, $expires, $group) || $sharepwd === '(unchanged)') {
            http_response_code(403);
            exit(escape($lang['error-permissiondenied']));
        }
        enforceSharePassword($sharepwd);
    }

    // Email single resource
    $errors = email_resource($ref, i18n_get_translated($resource["field" . $view_title_field]), $userfullname, $users, $message, $access, $expires, $sharepwd, $user_email, $from_name, $cc, $include_recipients, $add_internal_access, $minaccess, $group);

    if ($errors === false) {
        $errors = $lang['share-email-failed'];
    }
    if ($errors === '') {
        // Log this
        daily_stat("E-mailed resource", $ref);
        if (!hook("replaceresourceemailredirect") && !$share_drawer) {
            $params = get_search_params();
            $params["text"]     = "resource_email";
            $params["resource"] = $ref;
            redirect(generateURL($baseurl_short . "pages/done.php", $params));
        }
    }
}

$default_url_qs = [
    'search' => $search,
    'offset' => $offset,
    'order_by' => $order_by,
    'sort' => $sort,
    'archive' => $archive,
];

$prefix = $share_drawer ? 'share-email-' : '';
$action = generateURL($baseurl_short . ($share_drawer ? 'pages/view/share.php' : 'pages/resource_email.php'), $default_url_qs, ['ref' => $ref]);
if (!$share_drawer) {
    include __DIR__ . '/../include/header.php';
?>

<div class="BasicsBox">
    <p>
        <a onclick="return <?php echo $modal ? 'ModalLoad' : 'CentralSpaceLoad';?>(this,true);" href="<?php
            echo generateURL("{$baseurl_short}pages/resource_share.php", $default_url_qs, ['ref' => $ref]);
        ?>">
            <?php echo LINK_CARET_BACK . escape($lang["backtoshareresource"]); ?>
        </a>
    </p>

    <h1><?php echo escape($lang["emailresourcetitle"])?></h1>

    <p>
        <?php
        echo escape(text("introtext"));
        render_help_link("user/sharing-resources");
        ?>
    </p>

    <?php } ?>
    <form method="post" id="<?php echo $share_drawer ? 'resource-view-email-form' : 'resourceform'; ?>"
        <?php if ($share_drawer) { ?>data-resource-share-form<?php } ?> action="<?php echo escape($action); ?>">
        <?php if ($share_drawer && getval('save', '') !== '' && $errors === '') { ?>
            <p role="status"><?php echo escape($lang['done__resource_email']); ?></p>
        <?php } ?>
        <input type=hidden name=ref value="<?php echo escape($ref)?>">
        <?php generateFormToken("resourceform"); ?>

        <div class="Question">
            <label><?php echo escape($lang["resourcetitle"])?></label>
            <div class="Fixed"><?php echo escape(i18n_get_translated($resource["field" . $view_title_field]))?></div>
            <div class="clearerleft"></div>
        </div>

        <div class="Question">
            <label><?php echo escape($lang["resourceid"])?></label>
            <div class="Fixed"><?php echo escape($resource["ref"]); ?></div>
            <div class="clearerleft"></div>
        </div>

        <div class="Question">
            <label for="<?php echo $prefix; ?>message"><?php echo escape($lang["message"])?></label>
            <textarea class="stdwidth" rows=6 cols=50 name="message" id="<?php echo $prefix; ?>message"><?php echo $errors !== '' ? escape(getval('message', '')) : ''; ?></textarea>
            <div class="clearerleft"></div>
        </div>

        <div class="Question">
            <label for="<?php echo $share_drawer ? 'shareEmailautocomplete' : 'autocomplete'; ?>">
                <?php echo $share_drawer ? escape($lang['share-email-to-users'])
                    : strip_tags_and_attributes($user_select_internal ? $lang['emailtousers_internal'] : $lang['emailtousers']); ?>
            </label>
            <?php
            if ($share_drawer) { ?>
                <p class="share-field-hint"><?php echo escape($lang[$user_select_internal
                    ? 'share-search-internal-hint' : 'share-search-hint']); ?></p>
            <?php }
            $autocomplete_user_scope = $share_drawer ? 'shareEmail' : '';
            if ($share_drawer) {
                $user_select_placeholder = $lang['share-recipient-search'];
            }
            $userstring = $errors !== '' ? $users : '';
            include __DIR__ . '/../include/user_select.php';
            ?>
            <div class="clearerleft"></div>
            <?php if ($errors !== '') { ?>
                <div class="FormError" role="alert"><?php echo escape($errors); ?></div>
            <?php } ?>
        </div>

        <?php if ($list_recipients) { ?>
            <div class="Question">
                <label for="<?php echo $prefix; ?>list_recipients"><?php echo escape($lang["list-recipients-label"]); ?></label>
                <input type=checkbox id="<?php echo $prefix; ?>list_recipients" name="list_recipients">
                <div class="clearerleft"></div>
            </div>
        <?php } ?>

        <?php
        if ($minaccess == 0) {

            if (get_edit_access($ref, $resource['archive'], $resource)) { ?>
                <div class="Question share-grant-access">
                    <?php if ($share_drawer) { ?><strong><?php echo escape($lang['share-open-access']); ?></strong><?php } ?>
                    <label for="<?php echo $prefix; ?>grant_internal_access"><?php echo escape($lang["internal_share_grant_access"]) ?></label>
                    <input type="checkbox" id="<?php echo $prefix; ?>grant_internal_access" name="grant_internal_access"
                        <?php if ($share_drawer) { ?>class="form-checkbox"<?php } ?>
                        onclick="if(this.checked){jQuery('#question_internal_access').slideDown();}else{jQuery('#question_internal_access').slideUp()};">
                    <?php if (!$share_drawer) { ?><div class="clearerleft"></div><?php } ?>
                </div>
                <?php
            }
        }

        if (!$user_select_internal) {
            ?>
            <h2 class="<?php echo $share_drawer ? 'share-email-heading' : 'CollapsibleSectionHead collapsed'; ?>"><?php echo escape($lang['external_shares_options']);?></h2>
            <div class="<?php echo $share_drawer ? 'share-email-options' : 'CollapsibleSection'; ?>" id="<?php echo $prefix; ?>ExternalShareOptionsSection">
                <p><?php echo escape($lang['email_shares_options_summary']);?></p>
                <?php render_share_options(['id_prefix' => $prefix]); ?>
            </div>
            <?php
        }

        if ($cc_me && $useremail != "") {
            ?>
            <div class="Question">
                <label for="<?php echo $prefix; ?>ccme"><?php echo escape(str_replace("%emailaddress", $useremail, $lang["cc-emailaddress"])); ?></label>
                <input type=checkbox checked id="<?php echo $prefix; ?>ccme" name="ccme">
                <div class="clearerleft"></div>
            </div>
            <?php
        }

        hook("additionalemailfield");
        ?>

        <div class="QuestionSubmit">        
            <input
                name="save"
                type="submit"
                onclick="<?php
                if (!$share_drawer && !$user_select_internal && $share_password_required) {
                    echo 'if (!enforceSharePassword(\'' . escape($lang['share-password-not-set']) . '\')) { return false; }; ';
                } ?>"
                value="<?php echo escape($lang["emailresourcetitle"])?>"
            />
        </div>
    </form>
<?php if (!$share_drawer) { ?>
</div>

<script>
    jQuery('document').ready(function() {
        registerCollapsibleSections(true)
    });
</script>

<?php
include __DIR__ . '/../include/footer.php';
}
