<?php
// Geographic Map Search for Resources Using Leaflet.js and Various Leaflet Plugins

include '../include/boot.php';
include '../include/authenticate.php';
$repair_watch = (int) getval('repair_watch', 0, false, 'is_int_loose');
$area = getval('area', '');
$initial_bounds = null;
if ($repair_watch || $area !== '') {
    include_once '../include/rse_search_notifications/search_notifications_functions.php';
    $initial_bounds = search_notification_geo_bounds($area);
}
if ($repair_watch) {
    require_core_feature('rse_search_notifications');
    $all_users = getval('allusers', '') === '1';
    $list_params = array_filter([
        'allusers' => (int) $all_users,
        'find' => getval('find', ''),
        'orderby' => getval('orderby', '', false, 'is_int_loose'),
        'offset' => getval('offset', '', false, 'is_int_loose'),
    ], 'strlen');
    $return_url = generateURL($watched_searches_url, $list_params);
    $repair_url = generateURL($baseurl . '/pages/geo_search.php', ['repair_watch' => $repair_watch] + $list_params);
    if (getval('save_area', '') !== '') {
        if (!enforcePostRequest(getval('ajax', false))) {
            exit;
        }
        if (!search_notification_repair_map($repair_watch, $area)) {
            http_response_code(400);
            exit(escape($lang['error_invalid_input']));
        }
        redirect($return_url);
    }
    if (!search_notification_repairable_map($repair_watch)) {
        http_response_code(403);
        exit(escape($lang['error-permissiondenied']));
    }
}
$show_saved_area = $initial_bounds !== null && !$repair_watch;
include '../include/header.php';

if ($geo_search_heatmap) { ?>
    <script src="<?php echo $baseurl?>/lib/heatmap.js/heatmap.js"></script>
    <script src="<?php echo $baseurl?>/lib/heatmap.js/leaflet-heatmap.js"></script>
    <?php
}

render_page_header(
    $lang['geographicsearch'],
    [
        ['title' => $lang['searchbutton'], 'href' => $baseurl_short . 'pages/search.php'],
        ['title' => $lang['geographicsearch'], 'help' => 'user/geographic-search'],
    ],
    description: $lang[$repair_watch ? 'watched_search_select_area' : 'geographicsearch_help']
);
?>
<div class="main-content">
    <?php
    // Setup initial map variables.
    $zoomslider = 'false';
    $zoomcontrol = 'true';

    // Set Leaflet map search view height and layer control container height based on $mapheight.
    if (isset($mapsearch_height)) {
        $map1_height = $mapsearch_height;
        $layer_controlheight = $mapsearch_height - 40;
    } else  {
        // Default values.
        $map1_height = 500;
        $layer_controlheight = 460;
    }

    // Show zoom slider instead of default Leaflet zoom control?
    if ($map_zoomslider) {
        $zoomslider = 'true';
        $zoomcontrol = 'false';
    }
    ?>

    <!-- Drag mode selector -->
    <div id="GeoDragMode">
        <?php echo escape($lang['geodragmode']); ?>:&nbsp;
        <input type="radio" name="dragmode" id="dragmodepan" <?php echo $show_saved_area ? 'checked' : ''; ?> onclick="map1.editTools.stopDrawing();" />
        <label for="dragmodepan"><?php echo escape($lang['geodragmodepan']); ?></label>&nbsp;
        <input type="radio" name="dragmode" id="dragmodearea" <?php echo $show_saved_area ? '' : 'checked'; ?> onClick="map1.editTools.startRectangle();" />
        <label for="dragmodearea"><?php echo escape($lang['geodragmodeareaselect']); ?></label>
    </div>

    <?php if ($repair_watch) { ?>
        <form id="repair-watched-area" method="post" action="<?php echo escape($repair_url); ?>">
            <?php generateFormToken('repair_watched_area'); ?>
            <input type="hidden" name="save_area" value="1">
            <input type="hidden" name="area">
            <button type="submit" disabled><?php echo escape($lang['save']); ?></button>
            <a href="<?php echo escape($return_url); ?>"><?php echo escape($lang['cancel']); ?></a>
        </form>
    <?php } ?>
    <!--Setup Leaflet map container with sizing-->
    <div id="search_map" style="height: <?php echo (int) $map1_height; ?>px;"></div>

    <script>
        <?php set_geo_map_centerview(); ?>
        // Setup and define the Leaflet map with the initial view using leaflet.js and L.Control.Zoomslider.js.

        if (typeof map1 !== 'undefined') {
            map1.remove();
        }

        var map1 = new L.map('search_map', {
            editable: true,
            preferCanvas: true,
            renderer: L.canvas(),
            zoomsliderControl: <?php echo $zoomslider; ?>,
            zoomControl: <?php echo $zoomcontrol; ?>
        }).setView(mapcenterview,mapdefaultzoom);

        // Load available Leaflet basemap groups, layers, and attribute definitions.
        <?php include '../include/map_processing.php'; ?>

        // Define default Leaflet basemap layer using leaflet.js, leaflet.providers.js, and L.TileLayer.PouchDBCached.js
        var defaultLayer = new L.tileLayer.provider('<?php echo $map_default;?>', {
            useCache: '<?php echo $map_default_cache;?>', // Use browser caching of tiles (recommended)?
            detectRetina: '<?php echo $map_retina;?>', // Use retina high resolution map tiles?
            attribution: default_attribute
        }).addTo(map1);

        // Load Leaflet basemap definitions.
        <?php include '../include/map_basemaps.php'; ?>

        // Set styled layer control options for basemaps and add to the Leaflet map using styledLayerControl.js
        var options = {
            container_maxHeight: '<?php echo $layer_controlheight; ?>px',
            group_maxHeight: '380px',
            exclusive: false
        };

        var control = L.Control.styledLayerControl(baseMaps,options);
        map1.addControl(control);

        // Add geocoder search bar using control.geocoder.min.js
        L.Control.geocoder().addTo(map1);

        // Show zoom history navigation bar and add to Leaflet map using Leaflet.NavBar.min.js
        <?php if ($map_zoomnavbar) { ?>
            L.control.navbar().addTo(map1);
        <?php } ?>

        // Add a scale bar to the Leaflet map using leaflet.min.js
        new L.control.scale().addTo(map1);

        // Add a KML overlay to the Leaflet map using leaflet-omnivore.min.js
        <?php if ($map_kml) { ?>
            omnivore.kml('<?php echo $baseurl_short . $map_kml_file?>').addTo(map1);
            <?php
        }

        //Add heatmap to aid searching
        if ($geo_search_heatmap) {
            $heatmapfile = get_temp_dir() . "/heatmap_" . md5("heatmap" . $scramble_key);
            if (file_exists($heatmapfile)) {
                echo file_get_contents($heatmapfile);
                ?>
                var cfg = {
                    // radius should be small ONLY if scaleRadius is true (or small radius is intended)
                    // if scaleRadius is false it will be the constant radius used in pixels
                    "radius": 15,
                    "maxOpacity": .5,
                    // scales the radius based on map zoom
                    "scaleRadius": false,
                    // if set to false the heatmap uses the global maximum for colorization
                    // if activated: uses the data maximum within the current map boundaries
                    // (there will always be a red spot with useLocalExtremas true)
                    "useLocalExtrema": true,
                    latField: 'lat',
                    lngField: 'lng',
                    valueField: 'count'
                };  

                var heatmapLayer = new HeatmapOverlay(cfg).addTo(map1);
                heatmapLayer.setData(heatpoints);
                <?php
            }
        } ?>

        // Fix for Microsoft Edge and Internet Explorer browsers
        map1.invalidateSize(true);

        // Add an Area of Interest (AOI) selection box to the Leaflet map using leaflet-shades.js
        var shades = new L.LeafletShades().addTo(map1);

        <?php if ($show_saved_area) { ?>
            var savedBounds = L.latLngBounds(<?php echo encode_js_value($initial_bounds); ?>);
            L.rectangle(savedBounds, {interactive: false}).addTo(map1);
            map1.fitBounds(savedBounds, {padding: [12, 12]});
        <?php } ?>

        // Get AOI coordinates
        shades.on('shades:bounds-changed', function(e) {
            // Get AOI box coordinates in World Geodetic System of 1984 (WGS84, EPSG:4326)
            var trLat = e['bounds']['_northEast']['lat'];
            var trLon = e['bounds']['_northEast']['lng'];
            var blLat = e['bounds']['_southWest']['lat'];
            var blLon = e['bounds']['_southWest']['lng'];

            // Create specially encoded geocoordinate search string to avoid keyword splitting
            var query = '!geo' + (blLat + "b" + blLon + "t" + trLat + "b" + trLon).replace(/\-/gi,'m').replace(/\./gi,'p');
            <?php if ($repair_watch) { ?>
                var form = document.getElementById('repair-watched-area');
                form.elements.area.value = query;
                form.querySelector('button').disabled = !(blLat < trLat && blLon < trLon);
            <?php } else { ?>
                CentralSpaceLoad(<?php echo encode_js_value($baseurl_short . 'pages/search.php?search='); ?> + encodeURIComponent(query), true);
            <?php } ?>
        });

        <?php if (!$show_saved_area) { ?>
            jQuery(document).ready(function() {
                map1.editTools.startRectangle();
            });
        <?php } ?>
    </script>
</div>

<?php
include '../include/footer.php';
