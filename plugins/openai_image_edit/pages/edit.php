<?php

use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\decode_edit_mask;
use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\can_save_alternative;
use function Montala\ResourceSpace\Plugins\OpenAiImageEdit\can_save_new;

include "../../../include/boot.php";
include "../../../include/authenticate.php";

if (!in_array("openai_gpt" ,$plugins) || !in_array("openai_image_edit", $plugins)) {
    exit("The OpenAI/Ollama metadata processing and OpenAI Image Editing plugins must be enabled and configured.");
}

require_once __DIR__ . '/../include/openai_image_edit_functions.php';

$ref = (int) getval('ref', 0, false, 'is_positive_int_loose');
if (
    !$ref
    || get_resource_access($ref) !== RESOURCE_ACCESS_FULL
    || !get_edit_access($ref)
    || resource_file_readonly($ref)
) {
    http_response_code(403);
    exit;
}

$curlprogress = static function ($resource, $download_size, $downloaded, $upload_size, $uploaded) {
    // Give an estimate of completion based on the % of upload. There is also the DALL-E 2 processing time but the bulk of the time seems to be the upload due to using PNG for images.
    global $lang;
    if ($uploaded > 0) {
        $percent = floor(($uploaded / $upload_size) * 100);
        // It lags behind a lot, after experimentation, this gives a more reasonable estimate of completion time.
        $percent *= 7;
        $percent += 10;
        if ($percent>=100) {
            set_processing_message($lang["openai_image_edit__completing"]);
        } else {
            set_processing_message($lang["openai_image_edit__sending"] . " (" . $percent . "%)");
        }
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mask = decode_edit_mask(getval('mask', ''));
    if (!$mask) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['error' => $lang['openai_image_edit_error_invalid_image']]);
        exit;
    }

    set_processing_message($lang["openai_image_edit__preparing_images"]);
    $prompt = getval('prompt', '');
    $tmp_dir = get_temp_dir(false, 'openai_image_edit');
    $tmp_image = $tmp_dir . DIRECTORY_SEPARATOR . "{$userref}_{$ref}_edit.png";
    imagesavealpha($mask, true);
    if (!imagepng($mask, $tmp_image)) {
        http_response_code(500);
        exit;
    }

    // Prepare the OpenAI API request using multipart/form-data
    $url = 'https://api.openai.com/v1/images/edits';
    $model = "gpt-image-2";
    $content_type = "multipart/form-data";
        
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 20);
    curl_setopt($ch, CURLOPT_TIMEOUT, 300);
    curl_setopt($ch, CURLOPT_HEADER, false);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, $curlprogress);
    curl_setopt($ch, CURLOPT_NOPROGRESS, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $openai_gpt_api_key"
    ]);

    // Improve the mask by replacing non transparent areas with black. This significantly reduces the time to send the mask to OpenAI as the compression is much better.

    // Set blending mode off to preserve transparency
    imagealphablending($mask, false);
    imagesavealpha($mask, true);

    // Get image dimensions
    $width = imagesx($mask);
    $height = imagesy($mask);

    // Loop through each pixel
    for ($x = 0; $x < $width; $x++) {
        for ($y = 0; $y < $height; $y++) {
            // Get the color and alpha of the current pixel
            $rgba = imagecolorat($mask, $x, $y);
            $alpha = ($rgba & 0x7F000000) >> 24;

            // Set the pixel to black with the same alpha
            $black = imagecolorallocatealpha($mask, 0, 0, 0, $alpha);
            imagesetpixel($mask, $x, $y, $black);
        }
    }

    // Prepare the data array using CURLFile for both image and mask
    $data = [
        'model' => $model,  // Specify model (if applicable)
        'n' => 1,
        'size' => 'auto'
    ];
    $data['image'] = new CURLFile($tmp_image, 'image/png');
    $data['prompt'] = $prompt;
    $maskDataSimplified = $tmp_dir . DIRECTORY_SEPARATOR . "{$userref}_{$ref}_edit_maskDataSimplified.png";

    if (imagepng($mask, $maskDataSimplified)) {
        $data['mask'] = new CURLFile($maskDataSimplified, 'image/png');
    }

    // Attach the form data
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    
    // Execute the request and get the response
    $response = curl_exec($ch);

    $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($response === false) {
        error_log("OpenAI curl error: " . curl_error($ch));
        echo "OpenAI curl error: " . curl_error($ch);
        exit;
    }

    if ($httpcode < 200 || $httpcode >= 300) {
        error_log("OpenAI HTTP $httpcode response: " . $response);
        echo $response;
        exit;
    }

    // Check for errors in the cURL request
    if (curl_errno($ch)) {
        echo 'Error:' . curl_error($ch);
    } else {
        $json = json_decode($response, true);

        if (isset($json["data"][0]["b64_json"])) {
            daily_stat("OpenAI Image Edit", $userref, 1);
            header('Content-Type: application/json');
            echo json_encode(["image_base64" => $json["data"][0]["b64_json"]]);
        } elseif (isset($json["data"][0]["url"])) {
            daily_stat("OpenAI Image Edit", $userref, 1);
            header('Content-Type: application/json');
            echo json_encode(["image_base64" => base64_encode(file_get_contents($json["data"][0]["url"]))]);
        } else {
            header('Content-Type: application/json');
            echo $response;
        }
        try_unlink($tmp_image);
        try_unlink($maskDataSimplified);
    }

    unset($ch);
    exit();
}

include "../../../include/header.php";
?>

<div class="BasicsBox">
    <?php
    renderBreadcrumbs([
        [
            "title" => $lang["backtoview"],
            "href"  => generateURL($baseurl_short . "pages/view.php", ["ref" => $ref])
        ], 
        [
            "title" => $lang["openai_image_edit__edit_with_ai"],
            "help"  => "plugins/openai_image_edit"
        ]
    ]);
    ?>
    <p class="PageIntroText"><?php echo escape($lang["openai_image_edit__introtext"]); ?></p>
    <img id="image" src="get_png.php?ref=<?php echo (int) $ref ?>" alt="" hidden>
    <div id="canvas-container" class="canvas-container" style="position: relative;visibility:hidden;">
        <canvas id="canvas"></canvas>
        <canvas id="overlayCanvas" style="position: absolute; top: 0; left: 0; pointer-events: none;"></canvas>
    </div>

    <div id="toolbox" class="toolbox openai-image-edit" style="visibility:hidden;">
        <div id="tools">    
            <label for="penSize"><?php echo escape($lang["openai_image_edit__pensize"]); ?></label>
            <br>
            <input type="range" id="penSize" min="10" max="200" value="75">
            <br>
            <br>
            <label for="prompt"><?php echo escape($lang["openai_image_edit__prompt"]); ?></label>
            <br>
            <textarea id="prompt" rows="5" required placeholder="Prompt for regeneration">Complete only the transparent masked area. Preserve every unmasked part of the image exactly, including composition, scale, position, lighting, colours, faces, text, borders and background.</textarea>
            <br>
            <button id="clearBtn" onclick="window.location.reload();"><?php echo escape($lang["openai_image_edit__reset"]); ?></button>
            <button id="submitBtn"><?php echo escape($lang["openai_image_edit__generate"]); ?></button>
            <br>
            <br>
            <br>
            <div id="downloadOptions" style="visibility: hidden;">
                <label for="downloadType"><?php echo escape($lang["openai_image_edit__exportoptions"]); ?></label><br>
                <select id="downloadType">
                    <option value="image/jpeg">JPEG</option>
                    <option value="image/png">PNG</option>
                    <option value="image/webp">WEBP</option>
                </select>
                <br>
                <select id="downloadAction">
                    <option value="download"><?php echo escape($lang["openai_image_edit__download"]); ?></option>
                    <?php if (can_save_alternative($ref)) { ?>
                    <option value="alternative"><?php echo escape($lang["openai_image_edit__alternative"]); ?></option>
                    <?php } ?>
                    <?php if (can_save_new($ref, 1, get_default_archive_state())) { ?>
                        <option value="new"><?php echo escape($lang["openai_image_edit__new"]); ?></option>
                    <?php } ?>
                </select>
                <br>
                <button id="downloadBtn"><?php echo escape($lang["openai_image_edit__export"]); ?></button>
            </div>
        </div>
    </div>
</div>

<script>
CentralSpaceShowProcessing();
submit_url='<?php echo generateURL($baseurl . "/plugins/openai_image_edit/pages/edit.php",[],["ref"=>$ref]); ?>';
alternative_url='<?php echo generateURL($baseurl . "/plugins/openai_image_edit/pages/save_alternative.php",[],["ref"=>$ref]); ?>';
save_new_url='<?php echo generateURL($baseurl . "/plugins/openai_image_edit/pages/save_new.php",[] ,["ref"=>$ref]); ?>';
view_url='<?php echo generateURL($baseurl . "/pages/view.php",[],["ref"=>$ref]); ?>';
view_new_url='<?php echo $baseurl ?>/pages/view.php?ref=';
csrf_pair={<?php echo generateAjaxToken("openai_image_edit"); ?>};
defaultLoadingMessage=<?php echo json_encode($lang["openai_image_edit__preparing_images"]) ?>;
</script>
<script src="../js/edit.js"></script>
<?php
include "../../../include/footer.php";

