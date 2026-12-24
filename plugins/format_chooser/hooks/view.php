<?php
function HookFormat_chooserViewAppend_to_download_filename_td(array $resource, string $ns)
{
    if (failed_format_chooser_checks($resource)) {
        return false;
    }

    // IMPORTANT: the namespace variables (i.e. "ns") exist in both PHP and JS worlds and are generated
    // by render_resource_tools_size_download_options() which are then relied upon on the view page.
    ?>
    <select id="<?php echo escape($ns); ?>format" aria-label="<?php echo escape($GLOBALS['lang']['downloadformat']); ?>"><?php
    foreach ($GLOBALS['format_chooser_output_formats'] as $format) {
        echo render_dropdown_option(
            $format,
            str_replace_formatted_placeholder('%extension', $format, $GLOBALS['lang']['field-fileextension']),
            [],
            $format === getDefaultOutputFormat($resource['file_extension']) ? 'selected' : ''
        );
    }
    ?></select>
    <?php
    showProfileChooser('', '', $ns);
}

function HookFormat_chooserViewAppend_to_resource_tools_size_download_options_script(string $ns, array $allowed_sizes, array $resource)
{
    if (failed_format_chooser_checks($resource)) {
        return false;
    }

    // IMPORTANT: Directly within Javascript world on the view page (via render_resource_tools_size_download_options())!

    if (count($allowed_sizes) > 1) {
        // Size selector available
        ?>
        jQuery('select#<?php echo escape($ns); ?>format').change(function() {
            const picker = jQuery('select#<?php echo escape($ns); ?>size');
            updateDownloadLink('<?php echo escape($ns); ?>', picker.val(), picker);
        });
        jQuery('select#<?php echo escape($ns); ?>_downloadprofile').change(function() {
            const picker = jQuery('select#<?php echo escape($ns); ?>size');
            updateDownloadLink('<?php echo escape($ns); ?>', picker.val(), picker);
        });
        <?php
        return;
    }

    // If only one size is available, there's no "size" to select from so ensure functions get called correctly to
    // the context.
    $selected_size = $allowed_sizes[array_key_first($allowed_sizes)]['id'];
    ?>
    jQuery('select#<?php echo escape($ns); ?>format').change(function() {
        updateDownloadLink(
            '<?php echo escape($ns); ?>',
            '<?php echo escape($selected_size); ?>',
            jQuery('.Picker #<?php echo escape($ns); ?>sizeInfo')
        );
    });
    jQuery('select#<?php echo escape($ns); ?>_downloadprofile').change(function() {
        updateDownloadLink(
            '<?php echo escape($ns); ?>',
            '<?php echo escape($selected_size); ?>',
            jQuery('.Picker #<?php echo escape($ns); ?>sizeInfo')
        );
    });
    <?php
}

function HookFormat_chooserViewAppend_to_updateDownloadLink_js(array $resource)
{
    if (failed_format_chooser_checks($resource)) {
        return false;
    }
    ?>
    const format = document.getElementById(ns + 'format')?.value.toLowerCase();
    const profile = document.getElementById(ns + '_downloadprofile')?.value;
    const setFormat = url => {
        url.searchParams.set('ext', format);
        if (profile !== undefined && profile !== '') url.searchParams.set('profile', profile);
        else url.searchParams.delete('profile');
        return url.href;
    };
    const href = download_btn.attr('href');
    if (format && href === '#') {
        const onclick = download_btn.attr('onclick') || '';
        download_btn.attr('onclick', onclick.replace(/directDownload\('([^']+)'/, (call, target) =>
            "directDownload('" + setFormat(new URL(target, location.href)).replace(/'/g, '%27') + "'"
        ));
    } else if (format && href) {
        const url = new URL(href, location.href);
        if (url.origin === location.origin && [
            baseurl_short + 'pages/download_usage.php', baseurl_short + 'pages/terms.php'
        ].includes(url.pathname) && url.searchParams.has('url')) {
            url.searchParams.set('url', setFormat(new URL(url.searchParams.get('url'), location.href)));
            download_btn.attr('href', url.href);
        }
    }
    <?php
}

function HookFormat_chooserViewModifySizesArray ($resource, $sizes) : array|false 
    {
        global $format_chooser_input_formats;
        if (in_array($resource['file_extension'], $format_chooser_input_formats) && !failed_format_chooser_checks($resource)) {
            return get_image_sizes($resource['ref'],false,$resource['file_extension'],false);
        }
        return false;
    }

function HookFormat_chooserViewModifyAllowed_Sizes ($resource, $sizes) : array|false 
    {
    if (failed_format_chooser_checks($resource)) {
        return false;
    }

    global $lang, $ffmpeg_supported_extensions;    
        
    $original_size = get_original_imagesize($resource['ref'], get_resource_path($resource['ref'], true, '', true, $resource['file_extension']));
    $original_width = (int) ($original_size[1] ?? 0);
    $original_height = (int) ($original_size[2] ?? 0);
    if ($original_width <= 0 || $original_height <= 0) {
        return $sizes;
    }

    $sizes_info = get_all_image_sizes();
    $preview_sizes = [];
    foreach ($sizes_info as $size_info) {
        $preview_sizes[$size_info['id']] = ['width' => $size_info['width'], 'height' => $size_info['height']];
    }

    foreach ($sizes as $id => $size_data) {
        // File has not been generated for this size already so it will be missing data on the dimensions
        if($size_data['width'] == 0 && $size_data['height'] == 0) {
            if ($preview_sizes[$id]['width'] >= $original_width && $preview_sizes[$id]['height'] >= $original_height) {
                $sizes[$id]['width'] = $original_width;
                $sizes[$id]['height'] = $original_height;
            } else {
                $widthsf = $preview_sizes[$id]['width'] / $original_width;
                $heightsf = $preview_sizes[$id]['height'] / $original_height;
                $scale_factor = min($widthsf, $heightsf);
                $sizes[$id]['width']  = round($original_width * $scale_factor);
                $sizes[$id]['height'] =  round($original_height * $scale_factor); 
            }
            $mp = compute_megapixel($sizes[$id]['width'], $sizes[$id]['height']);
            $sizes[$id]['html']['size_info']  = "<p>{$sizes[$id]['width']} &times; {$sizes[$id]['height']} " . escape($lang['pixels']) . " ({$mp} " . escape($lang['megapixel-short']) . ")</p>";

            if (!isset($resource['extension']) || !in_array(strtolower($resource['extension']), $ffmpeg_supported_extensions)) {
                compute_dpi($sizes[$id]['width'], $sizes[$id]['height'], $dpi, $dpi_unit, $dpi_w, $dpi_h);
                $sizes[$id]['html']['size_info'] .= sprintf(
                    '<p>%1$s %2$s &times; %3$s %2$s %4$s %5$s %6$s</p>',
                    (int) $dpi_w,
                    escape($dpi_unit),
                    (int) $dpi_h,
                    escape($lang['at-resolution']),
                    (int) $dpi,
                    escape($lang['ppi'])
                );
            }
        }
    }

    return $sizes;
    }

function HookFormat_chooserViewModifycheckifexists(array $resource): bool
{
    if (failed_format_chooser_checks($resource)) {
        return false;
    }
    
    return true;
}
