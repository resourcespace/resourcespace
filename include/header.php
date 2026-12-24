<?php

use Montala\ResourceSpace\UserInterfaceComponents\Icon;

// Validate deep-link identifiers before any header or page output is sent.
// The presence check also accepts malformed arrays so validation can reject them.
if (getval('open_resource', null, false, static fn($value): bool => true) !== null) {
    if (
        (int) getval('open_resource', 0, false, 'is_positive_int_loose') <= 0
        || (resource_view_content_page(getval('open_content_page', '')) === 'alternative_file'
            && (int) getval('open_alternative_ref', 0, false, 'is_positive_int_loose') <= 0)
    ) {
        http_response_code(404);
        exit(escape($lang['resourcenotfound']));
    }
}

hook("preheaderoutput");

$k = getval("k", "");
if (!isset($internal_share_access)) {
    // Set a flag for logged in users if $external_share_view_as_internal is set and logged on user is accessing an external share
    $internal_share_access = internal_share_access();
}

$logout = getval("logout", "");
$loginas = getval("loginas", "");

# Do not display header / footer when dynamically loading CentralSpace contents.
$ajax = getval("ajax", "");

// Force full page reload if CSS or JS has been updated
$current_css_reload = getval("css_reload_key", 0, true);

if ($ajax != "" && $current_css_reload != 0 && $current_css_reload != $css_reload_key) {
    http_response_code(205);
    $return["error"] = array(
        "status" => 205,
        "title"  => escape($lang["error-reload-required"]),
    );
    echo json_encode($return);
    exit();
}

rs_setcookie("css_reload_key", $css_reload_key);

$noauth_page = in_array(
    $pagename,
    [
        "login",
        "user_change_password",
        "user_request",
        "user_password",
        "done",
    ]
);

if ($ajax == "") {
    if (!isset($thumbs) && ($pagename != "login") && ($pagename != "user_password") && ($pagename != "user_request")) {
        $thumbs = getval("thumbs", "unset");
        if ($thumbs == "unset") {
            $thumbs = $thumbs_default;
            rs_setcookie("thumbs", $thumbs, 1000, "", "", false, false);
        }
    }

$page_title = get_page_title($pagename, pluginname());
    ?>
    <!DOCTYPE html>
    <html lang="<?php echo $language; ?>" <?php if (isset($colour_theme) && $colour_theme != "") { echo 'class="mode-' . escape($colour_theme) . '"'; } ?>>   
    <!--
    ResourceSpace version <?php echo $productversion; ?>
    For copyright and license information see /documentation/licenses/resourcespace.txt
    https://www.resourcespace.com
    -->
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
        <meta http-equiv="X-UA-Compatible" content="IE=edge" />
        <meta http-equiv="CACHE-CONTROL" content="NO-CACHE">
        <meta http-equiv="PRAGMA" content="NO-CACHE">
        <?php if ($search_engine_noindex || (getval("k", "") != "" && $search_engine_noindex_external_shares)) { ?>
            <meta name="robots" content="noindex,nofollow">
        <?php } ?>
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="pagename" content="<?php echo escape($pagename); ?>" />
        <meta name="pluginname" content="<?php echo escape(pluginname()); ?>" />
        <?php hook('extra_meta'); ?>

        <title id="page-title"><?php echo escape($page_title); ?></title>

        <link rel="icon" type="image/png" href="<?php echo escape(get_favicon_url()); ?>" />

        <!-- Load jQuery and jQueryUI -->
        <script src="<?php echo $baseurl . $jquery_path; ?>?css_reload_key=<?php echo $css_reload_key; ?>"></script>
        <script src="<?php echo $baseurl . $jquery_ui_path; ?>?css_reload_key=<?php echo $css_reload_key; ?>" type="text/javascript"></script>
        <link type="text/css" href="<?php echo $baseurl; ?>/css/smoothness/jquery-ui.min.css?css_reload_key=<?php echo $css_reload_key; ?>" rel="stylesheet" />
        <script src="<?php echo $baseurl; ?>/lib/js/jquery.ui.touch-punch.min.js"></script>

        <?php if ($pagename == "login") { ?>
            <script type="text/javascript" src="<?php echo $baseurl; ?>/lib/js/jquery.capslockstate.js"></script>
        <?php } ?>

        <script type="text/javascript" src="<?php echo $baseurl; ?>/lib/js/jquery.tshift.min.js"></script>

        <?php if ($contact_sheet) { ?>
            <script type="text/javascript" src="<?php echo $baseurl; ?>/js/contactsheet.js"></script>
            <script>contactsheet_previewimage_prefix = '<?php echo escape($storageurl); ?>';</script>
            <script type="text/javascript">jQuery.noConflict();</script>
        <?php } ?>

        <script type="text/javascript">
            var ProcessingCSRF=<?php echo generate_csrf_js_object('processing'); ?>;
            var ajaxLoadingTimer=<?php echo $ajax_loading_timer; ?>;
        </script>

        <script src="<?php echo $baseurl; ?>/js/ajax_collections.js?css_reload_key=<?php echo $css_reload_key; ?>" type="text/javascript"></script>
        <script src="<?php echo $baseurl; ?>/lib/tinymce/tinymce.min.js?css_reload_key=<?php echo $css_reload_key; ?>" referrerpolicy="origin"></script>

        <!--  UPPY -->
        <script type="text/javascript" src="<?php echo $baseurl_short;?>lib/js/uppy.js?<?php echo $css_reload_key; ?>"></script>
        <link rel="stylesheet" href="<?php echo $baseurl; ?>/css/uppy.min.css?css_reload_key=<?php echo $css_reload_key; ?>">

        <?php if ($keyboard_navigation_video_search || $keyboard_navigation_video_view || $keyboard_navigation_video_preview) { ?>
            <script type="text/javascript" src="<?php echo $baseurl_short?>js/videojs-extras.js?<?php echo $css_reload_key; ?>"></script>
            <?php
        }
        ?>

        <!-- Chart.js for graphs -->
        <script language="javascript" type="module" src="<?php echo $baseurl_short; ?>lib/js/chart.umd.js?css_reload_key=<?php echo $css_reload_key; ?>"></script>
        <script language="javascript" type="module" src="<?php echo $baseurl_short; ?>lib/js/chartjs-adapter-date-fns.js?css_reload_key=<?php echo $css_reload_key; ?>"></script>

        <!-- jsTree -->
        <link rel="stylesheet" href="<?php echo $baseurl_short; ?>lib/jstree/themes/default-dark/style.min.css">
        <script src="<?php echo $baseurl_short; ?>lib/jstree/jstree.min.js"></script>
        <script src="<?php echo $baseurl_short; ?>js/category_tree.js?css_reload_key=<?php echo $css_reload_key; ?>"></script>

        <!-- DOMPurify -->
        <script src="<?php echo $baseurl; ?>/lib/js/purify.min.js?reload_key=<?php echo (int) $css_reload_key; ?>"></script>

        <!-- toastify-js -->
        <script src="<?php echo $baseurl; ?>/lib/toastify-js/src/toastify.js"></script>
        <link type="text/css" href="<?php echo $baseurl; ?>/lib/toastify-js/src/toastify.css" rel="stylesheet" />

        <?php
        global $not_authenticated_pages;
        $not_authenticated_pages = array('login', 'user_change_password','user_password','user_request');

        if (isset($GLOBALS['modify_header_not_authenticated_pages']) && is_array($GLOBALS['modify_header_not_authenticated_pages'])) {
            $not_authenticated_pages = array_filter($GLOBALS['modify_header_not_authenticated_pages']);
        }
        ?>

        <script type="text/javascript">
            var baseurl_short="<?php echo $baseurl_short; ?>";
            var baseurl="<?php echo $baseurl; ?>";
            var pagename="<?php echo $pagename; ?>";
            var errorpageload = "<h1><?php echo escape($lang["error"]); ?></h1><p><?php echo escape(str_replace(array("\r","\n"), '', nl2br($lang["error-pageload"]))); ?></p>";
            var errortext = "<?php echo escape($lang["error"]); ?>";
            var applicationname = "<?php echo $applicationname; ?>";
            var pagetitle = "<?php echo escape($page_title); ?>";
            var plugintitle = "<?php echo escape(pluginname()); ?>";
            var branch_limit=false;
            var branch_limit_field = new Array();
            var global_trash_html = '<!-- Global Trash Bin (added through CentralSpaceLoad) -->';
            var errornotloggedin = '<?php echo escape($lang["error_not_logged_in"]); ?>';
            var login = '<?php echo escape($lang["login"]); ?>';
            <?php echo "global_trash_html += '" . render_trash("trash", "", true) . "';\n"; ?>
            oktext="<?php echo escape($lang["ok"]) ?>";
            var scrolltopElementCentral='#UICenter';
            var scrolltopElementContainer='body';
            var scrolltopElementCollection='#CollectionDiv';
            var scrolltopElementModal='#modal';
        </script>

        <script src="<?php echo $baseurl_short?>js/global.js?css_reload_key=<?php echo $css_reload_key?>" type="text/javascript"></script>
        <script src="<?php echo escape($baseurl_short); ?>js/featured_collection_hierarchy.js?css_reload_key=<?php echo $css_reload_key; ?>"></script>
        <script src="<?php echo $baseurl_short?>lib/js/polyfills.js?css_reload_key=<?php echo $css_reload_key; ?>"></script>

        <?php
        if ($keyboard_navigation) {
            include __DIR__ . "/keyboard_navigation.php";
        }

        render_cropper_scripts();
        render_lightbox_scripts();
        hook("additionalheaderjs");

        echo $headerinsert;
        $extrafooterhtml = "";
        ?>

        <link href="<?php echo $baseurl; ?>/lib/select2/select2.min.css?css_reload_key=<?php echo $css_reload_key; ?>" rel="stylesheet">
        <script src="<?php echo $baseurl; ?>/lib/select2/select2.min.js?<?php echo $css_reload_key; ?>"></script>
        <!--- Lucide for icons-->
        <link rel="stylesheet" href="<?php echo $baseurl; ?>/lib/lucide/lucide.css?css_reload_key=<?php echo $css_reload_key; ?>">
        <!-- Structure Stylesheet -->
        <link href="<?php echo $baseurl; ?>/css/global.css?css_reload_key=<?php echo $css_reload_key; ?>" rel="stylesheet" type="text/css" media="screen,projection,print" />
        <!-- Colour stylesheet -->
        <link href="<?php echo $baseurl; ?>/css/light.css?css_reload_key=<?php echo $css_reload_key; ?>" rel="stylesheet" type="text/css" media="screen,projection,print" />
        <!-- Override stylesheet -->
        <link href="<?php echo $baseurl; ?>/css/css_override.php?k=<?php echo escape($k); ?>&css_reload_key=<?php echo $css_reload_key; ?>&noauth=<?php echo $noauth_page; ?>" rel="stylesheet" type="text/css" media="screen,projection,print" />
        <!-- Web app manifest -->
        <link rel="manifest" href="<?php echo $baseurl . escape($web_app_manifest_location); ?>">
        <!--Leaflet.js files-->
        <link rel="stylesheet" href="<?php echo $baseurl; ?>/lib/leaflet/leaflet.css?css_reload_key=<?php echo $css_reload_key; ?>"/>
        <script src="<?php echo $baseurl; ?>/lib/leaflet/leaflet.js?<?php echo $css_reload_key; ?>"></script>

        <?php
        if (!$disable_geocoding) {
            // Geocoding & leaflet maps
            // Load Leaflet and plugin files.
            ?>
            <?php
            if ($geo_leaflet_maps_sources) { ?>
                <!--Leaflet Providers v1.10.2 plugin files-->
                <script src="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-providers-1.10.2/leaflet-providers.js"></script>
                <?php
            } else {
                header_add_map_providers();
            }
            ?>

            <!--Leaflet PouchDBCached v1.0.0 plugin file with PouchDB v7.1.1 file-->
            <?php if ($map_default_cache || $map_layer_cache) { ?>
                <script src="<?php echo $baseurl; ?>/lib/leaflet_plugins/pouchdb-7.1.1/pouchdb-7.1.1.min.js"></script>
                <script src="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-PouchDBCached-1.0.0/L.TileLayer.PouchDBCached.min.js"></script>
            <?php } ?>

            <!--Leaflet MarkerCluster v1.4.1 plugin files-->
            <link rel="stylesheet" href="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-markercluster-1.4.1/dist/MarkerCluster.css"/>
            <link rel="stylesheet" href="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-markercluster-1.4.1/dist/MarkerCluster.Default.css"/>

            <!--Leaflet ColorMarkers v1.0.0 plugin file-->
            <script src="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-colormarkers-1.0.0/js/leaflet-color-markers.js"></script>

            <!--Leaflet NavBar v1.0.1 plugin files-->
            <link rel="stylesheet" href="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-NavBar-1.0.1/src/Leaflet.NavBar.css"/>
            <script src="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-NavBar-1.0.1/src/Leaflet.NavBar.min.js"></script>

            <!--Leaflet Omnivore v0.3.1 plugin file-->
            <?php if ($map_kml) { ?>
                <script src="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-omnivore-0.3.4/leaflet-omnivore.min.js"></script>
            <?php } ?>

            <link rel="stylesheet" href="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-StyledLayerControl-5-16-2019/css/styledLayerControl.css"/>
            <script src="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-StyledLayerControl-5-16-2019/src/styledLayerControl.js"></script>

            <!--Leaflet Zoomslider v0.7.1 plugin files-->
            <link rel="stylesheet" href="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-zoomslider-0.7.1/src/L.Control.Zoomslider.css"/>
            <script src="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-zoomslider-0.7.1/src/L.Control.Zoomslider.min.js"></script>

            <!--Leaflet Shades v1.0.2 plugin files-->
            <link rel="stylesheet" href="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-shades-1.0.2/src/css/leaflet-shades.css"/>
            <script src="<?php echo $baseurl; ?>/lib/leaflet_plugins/leaflet-shades-1.0.2/leaflet-shades.js"></script>

            <?php
        }

        echo get_plugin_css();
        // after loading these tags we change the class on them so a new set can be added before they are removed (preventing flickering of overridden theme)
        ?>

        <script>jQuery('.plugincss').attr('class','plugincss0');</script>
        
        <!-- ResourceSpace front-end bootstrap -->
        <script src="<?php echo $baseurl_short; ?>js/app.js?css_reload_key=<?php echo (int) $css_reload_key; ?>"></script>
        <script src="<?php echo $baseurl_short; ?>js/preview_images.js?css_reload_key=<?php echo (int) $css_reload_key; ?>"></script>
        <script src="<?php echo $baseurl_short; ?>js/header.js?css_reload_key=<?php echo (int) $css_reload_key; ?>" defer></script>
        <script src="<?php echo $baseurl_short; ?>js/menu_overlay.js?css_reload_key=<?php echo (int) $css_reload_key; ?>" defer></script>
        <script src="<?php echo $baseurl_short; ?>js/view.js?css_reload_key=<?php echo (int) $css_reload_key; ?>" defer></script>
    </head>

    <body lang="<?php echo escape($language); ?>">
        <a href="#UICenter" class="skip-to-main-content"><?php echo escape($lang["skip-to-main-content"]); ?></a>
        <?php
        if (isset($shared_resource_view)) {
            render_resource_view_loading($shared_resource_view, standalone: !internal_share_access());
        } else {
            render_resource_view_onload();
        }
        ?>
        <!-- Processing graphic -->
        <div id='ProcessingBox' style='display: none'>
            <i aria-hidden="true" class="icon-settings lucide--spin"></i>
            <p id="ProcessingStatus"></p>
        </div>

        <!--Global Header-->
        <?php
        if (($pagename == "terms") && (getval("url", "") == "index.php")) {
            $loginterms = true;
        } else {
            $loginterms = false;
        }

        if ($pagename != "preview") {
            // Standard header
            $homepage_url = $baseurl . "/pages/home.php";
            $homepage_name = $lang["home"];

            if ($use_theme_as_home) {
                $homepage_url = $baseurl . "/pages/collections_featured.php";
                $homepage_name = $lang["themes"];
            }

            if ($use_recent_as_home) {
                $homepage_url = $baseurl . "/pages/search.php?search=" . urlencode('!last' . $recent_search_quantity);
                $homepage_name = $lang["recent"];
            }

            if ($pagename == "login" || $pagename == "user_request" || $pagename == "user_password") {
                $homepage_url = $baseurl . "/index.php";
                $homepage_name = $lang["login_word"];
            }

            # Calculate Header Image Display
            if (isset($usergroup)) {
                //Get group logo value
                $curr_group = get_usergroup($usergroup);
                if (!empty($curr_group["group_specific_logo"])) {
                    $linkedheaderimgsrc = (isset($storageurl) ? $storageurl : $baseurl . "/filestore") . "/admin/groupheaderimg/group" . $usergroup . "." . $curr_group["group_specific_logo"];
                }
                if (!empty($curr_group["group_specific_logo_dark"])) {
                    $linkedheaderimgsrc_dark = (isset($storageurl) ? $storageurl : $baseurl . "/filestore") . "/admin/groupheaderimg/group" . $usergroup . "_dark." . $curr_group["group_specific_logo_dark"];
                }
            }

            $linkUrl = isset($header_link_url) ? $header_link_url : $homepage_url;
            ?>
            <header class="<?php echo in_array($pagename, $not_authenticated_pages) ? 'LoginHeader' : ''; ?>">
                <?php 
                hook("headertop"); # drop IF the feedback plugin is removed! We don't want a hook here.
                ?>
                <div id="header-container">
                    <div class="logo">
                        <a href="<?php echo sanitise_url($linkUrl); ?>"<?php
                        if ($k === '') {
                            ?> onclick="return CentralSpaceLoad(this, true);"<?php
                        }
                        ?>>
                            <?php render_header_logo($applicationname . " - " . $homepage_name); ?>
                        </a>
                    </div>

                <?php
                if (
                    isset($username)
                    && !in_array($pagename, $not_authenticated_pages)
                    && !$loginterms
                    && ($k == '' || $internal_share_access)
                ) {
                    if (checkperm('s')) {
                        include __DIR__ . '/searchbar.php';
                    }

                    render_header_links(['button' => Icon::EllipsisVertical]);
                    ?>

                    <div class="actions">
                        <?php
                        // This is ONLY for the responsive mode (tablet & mobile)
                        render_header_links([
                            'button' => Icon::Menu,
                            'force_overflow' => true,
                        ]);

                        if (checkPermission_anonymoususer()) {
                            if (!hook("replaceheadernav1anon")) {
                                ?>
                                <a class="LoginButton" href="<?php echo "{$baseurl}/login.php"; ?>">
                                    <span><?php echo escape(text('login')); ?></span>
                                </a>
                                <?php
                            }
                        } else {
                            if (checkperm('t') && ($useracceptedterms == 1 || !$terms_login)) { ?>
                                <div class="menu admin-menu" data-menu>
                                    <a
                                        id="admin-menu-toggle"
                                        class="get-menu-content" data-menu-trigger
                                        href="<?php echo $baseurl; ?>/pages/team/team_home.php"
                                        aria-expanded="false"
                                        aria-controls="admin-menu-panel"
                                        aria-label="<?php echo escape($lang['teamcentre']); ?>"
                                        title="<?php echo escape($lang['teamcentre']); ?>"
                                    >
                                        <span class="wrap-icon" aria-hidden="true">
                                            <?php
                                            render_icon_wrapper_component(Icon::Settings);
                                            ?>
                                            <span class="AdminMenuCountPill Pill"></span>
                                        </span>
                                    </a>
                                    <?php include __DIR__ . '/admin_megamenu.php'; ?>
                                </div>
                                <?php
                            }
                            ?>
                            <div class="menu messages-menu" data-menu>
                                <a class="get-menu-content" data-menu-trigger aria-expanded="false"
                                    aria-controls="messages-menu-panel" aria-label="<?php echo escape(text('mymessages-tooltip')); ?>"
                                    href="<?php echo $baseurl; ?>/pages/user/user_messages_quick.php"
                                    title="<?php echo escape(text('mymessages-tooltip')); ?>">
                                    <span class="wrap-icon" aria-hidden="true">
                                        <?php render_icon_wrapper_component(Icon::Mail); ?>
                                        <span class="MessageCountPill Pill"></span>
                                    </span>
                                </a>
                                <div id="messages-menu-panel" class="menu-panel" data-menu-panel data-menu-load hidden></div>
                            </div>
                            <div class="menu user-menu" data-menu>
                                <a class="get-menu-content" id="user-menu-toggle" data-menu-trigger aria-expanded="false"
                                    aria-controls="user-menu-panel" aria-label="<?php echo escape($lang['myaccount']); ?>"
                                    href="<?php echo $baseurl; ?>/pages/user/user_home.php"
                                    title="<?php echo escape($lang['myaccount']); ?>">
                                    <span class="wrap-icon" aria-hidden="true">
                                        <?php
                                        $user_profile_image = get_profile_image($userref, false);

                                        if ($user_profile_image != "") {
                                            ?>
                                            <img src="<?php echo sanitise_url($user_profile_image); ?>" id="UserProfileImage" class="ProfileImage" alt="<?php echo escape(text('profile_image')); ?>">
                                            <?php
                                        } else {
                                            render_icon_wrapper_component(Icon::User);
                                        }
                                        ?>
                                        <span class="UserMenuCountPill Pill"></span>
                                    </span>
                                </a>
                                <div id="user-menu-panel" class="menu-panel" data-menu-panel data-menu-load hidden></div>
                            </div>
                            <?php
                            if (
                                (
                                    ($top_nav_upload && checkperm("c"))
                                    || ($top_nav_upload_user && checkperm("d"))
                                )
                                && ($useracceptedterms == 1 || !$terms_login)
                            ) {
                                ?>
                                <a class="UploadButton" href="<?php echo sanitise_url(get_upload_url('', $k)); ?>" onclick="return CentralSpaceLoad(this, true);"><?php
                                    render_icon_wrapper_component(Icon::Upload);
                                    printf('<span>%s</span>', escape($lang['upload']));
                                ?></a>
                                <?php
                            }
                        }

                        include_once __DIR__ . '/../pages/ajax/message.php';
                        ?>
                    </div>
                <?php } ?>
                </div>


                <div id="search-panel-background" style="display: none;"></div>
            </header>
            <div id="MessageContainer" style="position:absolute; "></div>
        <?php
        }

        # Determine which content holder div to use
        if (
            $pagename == "login"
            || $pagename == "user_password"
            || $pagename == "user_request"
            || ($pagename == "user_change_password" && !is_authenticated())
        ) {
            $div = "CentralSpaceLogin";
            $uicenterclass = "NoSearch LoginPage";
            $uicenterclass .= is_login_slideshow_enabled() ? " slideshow-enabled" : '';
        } else {
            $div = "CentralSpace";
            $uicenterclass = "Search";
        }
        ?>

        <!--Main Part of the page-->

        <!-- Global Trash Bin -->
        <?php
        render_trash("trash", "");
        echo '<div id="UICenter" role="main" class="' . $uicenterclass . '">';
        if ($GLOBALS['cookies_notification']) {
            render_cookie_notice();
        }
        hook('afteruicenter');

        if (!in_array($pagename, $not_authenticated_pages)) {
            echo '<div id="CentralSpaceContainer">';
        }
        ?>

        <div id="<?php echo $div; ?>">

        <?php
} // end if !ajax

// Update header links to add a class that indicates current location
// We parse URL for systems that are one level deep under web root
$parsed_url = parse_url($baseurl);

$scheme = @$parsed_url['scheme'];
$host   = @$parsed_url['host'];
$port   = (isset($parsed_url['port']) ? ":{$parsed_url['port']}" : "");

$activate_header_link = "{$scheme}://{$host}{$port}" . urlencode($_SERVER["REQUEST_URI"]);

if (!$disable_geocoding) {
    get_geolibraries();
}
?>

<script>
    document.querySelector('.skip-to-main-content').addEventListener("click", function (e) {
        e.preventDefault();
        document.getElementById('UICenter').focus({preventScroll: true});
    });

    // Set some vars for this page to enable/disable functionality
    linkreload = <?php echo ($k != "" || $internal_share_access) ? "false" : "true"; ?>;
    b_progressmsgs = <?php echo $noauth_page ? "false" : "true"; ?>;

    jQuery(document).ready(function() {
        <?php if (!$ajax) { ?>
            setThemePreference();
        <?php } ?>
        
        jQuery(document).mouseup(function(e)  {
            var linksContainer = jQuery("#DropdownCaret");
            if (linksContainer.has(e.target).length === 0 && !linksContainer.is(e.target))  {
                jQuery('#OverFlowLinks').hide();
            }
        });

        <?php if (isset($user_pref_appearance) && $user_pref_appearance == "device" && !$ajax) { ?>
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', setThemePreference);
        <?php } ?>
    });
</script>

<?php

