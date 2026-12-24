<?php
$suppress_headers = true; # Suppress headers including the XFRAME limitation so that this page can be remotely embedded.

include_once dirname(__DIR__, 2) . '/include/boot.php';

include_once dirname(__DIR__, 2) . '/include/embed_functions.php';

# Get variables and check key is valid.
$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
$k = getval("k", "");
$downloadkey = getval("dk", "");
$ak = getval("ak", ""); // nonce

$resource = get_shared_embed_resource('embeddocument', $ref, $k);
if (!$resource || get_embed_document_size($resource, 1) === null) {
    http_response_code(403);
    exit(escape($lang['error-permissiondenied']));
}
$use_watermark = check_use_watermark();


?>
<html>
    <head>
        <link href="../../css/embeddocument/embeddocument.css" rel="stylesheet" type="text/css" media="screen,projection,print" /> 
    </head>
    <body>
        <div class="embeddocument_player">
            <div class="embeddocument_preview" id="embeddocument_preview">
                <a href="#" onclick="embeddocument_ShowPage(embeddocument_page + 1, false, false); return false;">
                    <img id="embeddocument_image" width="100%" alt="<?php echo escape($lang['preview']); ?>">
                </a>
            </div>

            <ul class="embeddocument_controls_standard">    
                <li class="embeddocument_begn" style="cursor: pointer;" onclick="embeddocument_auto=false;embeddocument_ShowPage(1,false,false);">
                    <span>|<</span>
                </li>
                <li class="embeddocument_prev" style="cursor: pointer;" onclick="embeddocument_auto=false;embeddocument_ShowPage(embeddocument_page-1,false,false);">
                    <span><</span>
                </li>
                <li class="embeddocument_auto" style="cursor: pointer;" onclick="embeddocument_auto=!embeddocument_auto;if (embeddocument_auto) {embeddocument_ShowPage(embeddocument_page,false,false);} else {clearTimeout(timer);}">
                    <span>||</span>
                </li>
                <li class="embeddocument_next" style="cursor: pointer;" onclick="embeddocument_auto=false;embeddocument_ShowPage(embeddocument_page+1,false,false);">
                    <span>></span>
                </li>
                <li class="embeddocument_end" style="cursor: pointer;" onclick="embeddocument_auto=false;embeddocument_ShowPage(embeddocument_pages.length-1,false,false);">
                    <span>>|</span>
                </li>
                <li class="embeddocument_jump" style="cursor: pointer;" onclick="embeddocument_auto=false;embeddocument_ShowPage(document.getElementById('embeddocument_page_box').value,false,true);">
                    <span><?php echo escape($lang["jump"]); ?></span>
                </li>
                <li class="embeddocument_jump-box">
                    <input type="text" id="embeddocument_page_box" size="1" /> / <span id="page-count">#</span>
                </li>

                <li>
                    <button type="button" onclick="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()">
                        <?php echo escape($lang['embeddocument_maximise']); ?>
                    </button>
                </li>
                <?php if ($downloadkey !== '' && resource_download_allowed($ref, '', $resource['resource_type'])) {
                    $keydata = rsDecrypt($downloadkey, $ak . $GLOBALS["scramble_key"]);
                    $arrkeydata = is_string($keydata) ? explode(":", $keydata) : [];

                    if ($arrkeydata === [$ak, $k, (string) $ref]) {
                        $pdf_file_path = get_resource_path($ref, true, "", false, "pdf");
                        if (file_exists($pdf_file_path)) {
                            $pdf_url_path = generateURL($baseurl . '/pages/download.php', ['ref' => $ref, 'k' => $k, 'ext' => 'pdf']);
                            ?>
                            <li class="embeddocument_download">
                                <a href="<?php echo escape($pdf_url_path); ?>" target="_top">
                                    <?php echo escape($lang["embeddocument_download_pdf"]); ?>
                                </a>
                            </li>
                            <?php
                        }
                    }
                }
                ?>
            </ul>

            <script type="text/javascript">
                // Load pages
                var embeddocument_page=1;
                var embeddocument_pages =  new Array();
                var embeddocument_auto=false;
                var timer;

                <?php
                $page = 1;
                while (($size = get_embed_document_size($resource, $page)) !== null) {
                    $preview_url = generateURL($baseurl . '/pages/download.php', [
                        'ref' => $ref, 'k' => $k, 'size' => $size, 'page' => $page,
                        'ext' => $resource['preview_extension'], 'watermarked' => $use_watermark, 'noattach' => true,
                    ]);
                    ?>
                    embeddocument_pages[<?php echo $page; ?>] = <?php echo encode_js_value($preview_url); ?>;
                    <?php
                    $page++;
                }
                ?>

                function embeddocument_ShowPage(page_set,from_auto,jump) {
                    if (!embeddocument_auto && from_auto) {
                        return false;
                    } // Auto switched off but timer still running. Terminate.
                    
                    if (embeddocument_page == page_set && jump) {
                        alert("<?php echo escape($lang["embeddocument_alreadyonpage"]); ?>");
                        return false;
                    }
                    
                    embeddocument_page = page_set;
                    if (embeddocument_page > (embeddocument_pages.length - 1)) {
                        embeddocument_page = embeddocument_pages.length - 1;
                    } // back to first page

                    if (embeddocument_page < 1) {
                        embeddocument_page = 1;
                    } // to last page
                    
                    document.getElementById("embeddocument_image").src = embeddocument_pages[embeddocument_page];
                    
                    if (embeddocument_auto) {
                        timer = setTimeout("embeddocument_ShowPage(embeddocument_page+1,true,false);",4000);
                    } else {
                        clearTimeout(timer);
                    }
                    
                    document.getElementById('embeddocument_page_box').value = embeddocument_page;
                }

                embeddocument_ShowPage(1, false, false);

                // publishes total page count after forward slash next to actual page
                function totalPages() {
                    var pagecount = embeddocument_pages.length - 1;
                    document.getElementById('page-count').innerHTML = pagecount;
                }

                totalPages();
            </script>
        </div>
    </body>
</html>
